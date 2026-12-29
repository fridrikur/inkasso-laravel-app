<?php

namespace App\Console\Commands;

use Database\Seeders\KonsulentSeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SyncSagerRelationsCommand extends Command
{
    protected $signature = 'import:sync-sager-relations';
    protected $description = 'Synkroniserer sager_kreditor, sager_konsulent, sager_sagsbehandler, sager_debitor og sager_status idempotent fra legacy sager';

    public function handle(): int
    {
        $legacySager = $this->resolveLegacySagerTable();
        if (! $legacySager) {
            $this->error('Kunne ikke finde legacy-tabellen `sager` eller `Sager`.');
            return self::FAILURE;
        }

        $legacyName = trim($legacySager, '`');

        if (! Schema::hasTable('sagers') || ! Schema::hasColumn('sagers', 'sagsnr')) {
            $this->error('Tabellen `sagers` eller kolonnen `sagsnr` mangler.');
            return self::FAILURE;
        }

        try {
            $k = 0;
            $sb = 0;
            $kn = 0;
            $db = 0;
            $st = 0;

            if (Schema::hasTable('sager_kreditor') && Schema::hasTable('kreditors') && Schema::hasColumn($legacyName, 'kreditorID')) {
                $lookupCol = Schema::hasColumn('kreditors', 'lotusID') ? 'lotusID' : 'id';

                $k = DB::affectingStatement("
                    INSERT INTO sager_kreditor (sag_id, kreditor_id, created_at, updated_at)
                    SELECT DISTINCT s.id, k.id, NOW(), NOW()
                    FROM sagers s
                    JOIN {$legacySager} old_s
                        ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
                    JOIN kreditors k
                        ON CAST(k.`{$lookupCol}` AS CHAR) COLLATE utf8mb4_unicode_ci
                         = CAST(old_s.kreditorID AS CHAR) COLLATE utf8mb4_unicode_ci
                    WHERE old_s.kreditorID IS NOT NULL
                      AND TRIM(CAST(old_s.kreditorID AS CHAR)) != ''
                      AND NOT EXISTS (
                          SELECT 1 FROM sager_kreditor sk
                          WHERE sk.sag_id = s.id AND sk.kreditor_id = k.id
                      )
                ");
            }

            if (Schema::hasTable('sager_sagsbehandler') && Schema::hasTable('sagsbehandlers') && Schema::hasColumn($legacyName, 'sagsbehandler')) {
                $sb = DB::affectingStatement("
                    INSERT INTO sager_sagsbehandler (sag_id, sagsbehandler_id, created_at, updated_at)
                    SELECT DISTINCT s.id, sb.id, NOW(), NOW()
                    FROM sagers s
                    JOIN {$legacySager} old_s
                        ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
                    JOIN sagsbehandlers sb
                        ON sb.id = old_s.sagsbehandler
                    WHERE old_s.sagsbehandler IS NOT NULL
                      AND old_s.sagsbehandler != 0
                      AND NOT EXISTS (
                          SELECT 1 FROM sager_sagsbehandler ssb
                          WHERE ssb.sag_id = s.id AND ssb.sagsbehandler_id = sb.id
                      )
                ");
            }

            if (Schema::hasTable('sager_konsulent') && Schema::hasTable('konsulenters') && Schema::hasColumn($legacyName, 'konsulentid')) {
                if (Schema::hasColumn('konsulenters', 'legacy_id')) {
                    if ($this->konsulenterMissingLegacyMapping()) {
                        (new KonsulentSeeder())->run();
                    }

                    $kn = DB::affectingStatement("
                        INSERT INTO sager_konsulent (sag_id, konsulent_id, created_at, updated_at)
                        SELECT DISTINCT s.id, kn.id, NOW(), NOW()
                        FROM sagers s
                        JOIN {$legacySager} old_s
                            ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
                        JOIN konsulenters kn
                            ON kn.legacy_id = old_s.konsulentid
                        WHERE old_s.konsulentid IS NOT NULL
                          AND old_s.konsulentid != 0
                          AND kn.legacy_id IS NOT NULL
                          AND NOT EXISTS (
                              SELECT 1 FROM sager_konsulent skn
                              WHERE skn.sag_id = s.id AND skn.konsulent_id = kn.id
                          )
                    ");
                } else {
                    $kn = DB::affectingStatement("
                        INSERT INTO sager_konsulent (sag_id, konsulent_id, created_at, updated_at)
                        SELECT DISTINCT s.id, kn.id, NOW(), NOW()
                        FROM sagers s
                        JOIN {$legacySager} old_s
                            ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
                        JOIN (
                            SELECT DISTINCT konsulentid,
                                CASE konsulentid
                                    WHEN 41  THEN 404
                                    WHEN 42  THEN 405
                                    WHEN 94  THEN 406
                                    WHEN 116 THEN 407
                                    WHEN 136 THEN 408
                                    WHEN 141 THEN 409
                                    WHEN 389 THEN 410
                                END AS target_id
                            FROM {$legacySager}
                            WHERE konsulentid IN (41, 42, 94, 116, 136, 141, 389)
                        ) mapped ON mapped.konsulentid = old_s.konsulentid
                        JOIN konsulenters kn ON kn.id = mapped.target_id
                        WHERE NOT EXISTS (
                            SELECT 1 FROM sager_konsulent skn
                            WHERE skn.sag_id = s.id AND skn.konsulent_id = kn.id
                        )
                    ");
                }
            }

            if (Schema::hasTable('sager_debitor') && Schema::hasTable('debitors') && Schema::hasColumn($legacyName, 'debitorID')) {
                $hasLegacyDebitorTable = Schema::hasTable('debitor');
                $debitorRefCol = ($hasLegacyDebitorTable && Schema::hasColumn('debitor', 'debitorid'))
                    ? 'debitorid'
                    : (($hasLegacyDebitorTable && Schema::hasColumn('debitor', 'debitorID')) ? 'debitorID' : null);

                if ($hasLegacyDebitorTable && $debitorRefCol) {
                    $db = DB::affectingStatement("
                        INSERT INTO sager_debitor (sag_id, debitor_id, created_at, updated_at)
                        SELECT DISTINCT s.id, d.id, NOW(), NOW()
                        FROM sagers s
                        JOIN {$legacySager} old_s
                            ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
                        JOIN debitor old_d
                            ON old_d.`{$debitorRefCol}` = old_s.debitorID
                        JOIN debitors d
                            ON d.id = old_d.`{$debitorRefCol}`
                        WHERE old_s.debitorID IS NOT NULL
                          AND old_s.debitorID != 0
                          AND NOT EXISTS (
                              SELECT 1 FROM sager_debitor sd
                              WHERE sd.sag_id = s.id AND sd.debitor_id = d.id
                          )
                    ");
                } else {
                    $db = DB::affectingStatement("
                        INSERT INTO sager_debitor (sag_id, debitor_id, created_at, updated_at)
                        SELECT DISTINCT s.id, d.id, NOW(), NOW()
                        FROM sagers s
                        JOIN {$legacySager} old_s
                            ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
                        JOIN debitors d
                            ON CAST(d.id AS CHAR) COLLATE utf8mb4_unicode_ci
                             = CAST(old_s.debitorID AS CHAR) COLLATE utf8mb4_unicode_ci
                        WHERE old_s.debitorID IS NOT NULL
                          AND TRIM(CAST(old_s.debitorID AS CHAR)) != ''
                          AND NOT EXISTS (
                              SELECT 1 FROM sager_debitor sd
                              WHERE sd.sag_id = s.id AND sd.debitor_id = d.id
                          )
                    ");
                }
            }

            if (Schema::hasTable('sager_status') && Schema::hasTable('status') && Schema::hasColumn($legacyName, 'status')) {
                try {
                    if ($this->statusMissingSeed()) {
                        (new StatusSeeder())->run();
                    }
                } catch (Throwable $e) {
                    $this->warn('Kunne ikke køre StatusSeeder: ' . $e->getMessage());
                }

                $lookupCol = Schema::hasColumn('status', 'forkortelse') ? 'forkortelse' : 'id';

                $st = DB::affectingStatement("
                    INSERT INTO sager_status (sag_id, status_id, created_at, updated_at)
                    SELECT DISTINCT s.id, st.id, NOW(), NOW()
                    FROM sagers s
                    JOIN {$legacySager} old_s
                        ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
                    JOIN status st
                        ON (
                            LOWER(TRIM(CAST(st.`{$lookupCol}` AS CHAR))) COLLATE utf8mb4_unicode_ci
                             = LOWER(TRIM(CAST(old_s.status AS CHAR))) COLLATE utf8mb4_unicode_ci
                            OR (
                                TRIM(CAST(old_s.status AS CHAR)) REGEXP '^[0-9]+$'
                                AND st.id = CAST(TRIM(CAST(old_s.status AS CHAR)) AS UNSIGNED)
                            )
                        )
                    WHERE old_s.status IS NOT NULL
                      AND TRIM(CAST(old_s.status AS CHAR)) != ''
                      AND NOT EXISTS (
                          SELECT 1 FROM sager_status ss
                          WHERE ss.sag_id = s.id AND ss.status_id = st.id
                      )
                ");
            }

            $this->info("kreditor: {$k}, sagsbehandler: {$sb}, konsulent: {$kn}, debitor: {$db}, status: {$st}");
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Sync fejlede: ' . $e->getMessage());
            return self::FAILURE;
        }
    }

    private function statusMissingSeed(): bool
    {
        $expectedIds = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11];

        $presentCount = DB::table('status')
            ->whereIn('id', $expectedIds)
            ->distinct()
            ->count('id');

        return $presentCount < count($expectedIds);
    }

    private function konsulenterMissingLegacyMapping(): bool
    {
        $expectedLegacyIds = [41, 42, 94, 116, 136, 141, 389];

        $presentCount = DB::table('konsulenters')
            ->whereIn('legacy_id', $expectedLegacyIds)
            ->distinct()
            ->count('legacy_id');

        return $presentCount < count($expectedLegacyIds);
    }

    private function resolveLegacySagerTable(): ?string
    {
        $database = DB::getDatabaseName();

        foreach (['sager', 'Sager', 'Sagers'] as $candidate) {
            $exists = DB::table('information_schema.TABLES')
                ->where('TABLE_SCHEMA', $database)
                ->whereRaw('BINARY TABLE_NAME = ?', [$candidate])
                ->exists();

            if ($exists) {
                return "`{$candidate}`";
            }
        }

        return null;
    }
}