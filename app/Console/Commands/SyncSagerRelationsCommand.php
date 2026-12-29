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
    protected $description = 'Synkroniserer sager_kreditor, sager_konsulent, sager_sagsbehandler, sager_debitor, sager_status, sager_afslutning, sager_bemaerkning, sager_ktr og sager_udlaeg idempotent fra legacy sager';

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
            $af = 0;
            $bm = 0;
            $ktr = 0;
            $ud = 0;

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

            // 6. sager_afslutning (via afleveret -> forkortelse eller id)
            $afleveretCol = $this->resolveColumn($legacyName, ['afleveret', 'afslutning']);
            $afFkCol = $this->resolveColumn('sager_afslutning', ['afslutning_id', 'afslutnings_id']);
            if ($afleveretCol && $afFkCol && Schema::hasTable('sager_afslutning') && Schema::hasTable('afslutning')) {
                $af = $this->syncLookupPivot(
                    legacyTable: $legacySager,
                    pivotTable: 'sager_afslutning',
                    pivotFkCol: $afFkCol,
                    lookupTable: 'afslutning',
                    legacyCol: $afleveretCol,
                    alias: 'sa'
                );
            }

            // 7. sager_bemaerkning (via bemærkning/bemaerkning -> forkortelse eller id)
            $bemCol = $this->resolveColumn($legacyName, ['bemaerkning', 'bemærkning']);
            $bmFkCol = $this->resolveColumn('sager_bemaerkning', ['bemaerkning_id', 'bemærkning_id', 'bemaerkninger_id']);
            if ($bemCol && $bmFkCol && Schema::hasTable('sager_bemaerkning') && Schema::hasTable('bemaerkning')) {
                $bm = $this->syncLookupPivot(
                    legacyTable: $legacySager,
                    pivotTable: 'sager_bemaerkning',
                    pivotFkCol: $bmFkCol,
                    lookupTable: 'bemaerkning',
                    legacyCol: $bemCol,
                    alias: 'sb'
                );
            }

            // 8. sager_ktr (via ktr -> forkortelse eller id)
            $ktrCol = $this->resolveColumn($legacyName, ['ktr']);
            $ktrFkCol = $this->resolveColumn('sager_ktr', ['ktr_id']);
            if ($ktrCol && $ktrFkCol && Schema::hasTable('sager_ktr') && Schema::hasTable('ktr')) {
                $ktr = $this->syncLookupPivot(
                    legacyTable: $legacySager,
                    pivotTable: 'sager_ktr',
                    pivotFkCol: $ktrFkCol,
                    lookupTable: 'ktr',
                    legacyCol: $ktrCol,
                    alias: 'sktr'
                );
            }

            // 9. sager_udlaeg (via finanseringstypeID/udlaeg -> forkortelse eller id)
            $udCol = $this->resolveColumn($legacyName, ['finanseringstypeID', 'finanseringstypeid', 'udlaeg', 'udlæg']);
            $udFkCol = $this->resolveColumn('sager_udlaeg', ['udlaeg_id', 'udlæg_id']);
            if ($udCol && $udFkCol && Schema::hasTable('sager_udlaeg') && Schema::hasTable('udlaeg')) {
                $ud = $this->syncLookupPivot(
                    legacyTable: $legacySager,
                    pivotTable: 'sager_udlaeg',
                    pivotFkCol: $udFkCol,
                    lookupTable: 'udlaeg',
                    legacyCol: $udCol,
                    alias: 'su'
                );
            }

            $this->info("kreditor: {$k}, sagsbehandler: {$sb}, konsulent: {$kn}, debitor: {$db}, status: {$st}, afslutning: {$af}, bemaerkning: {$bm}, ktr: {$ktr}, udlaeg: {$ud}");
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Sync fejlede: ' . $e->getMessage());
            return self::FAILURE;
        }
    }

    private function syncLookupPivot(
        string $legacyTable,
        string $pivotTable,
        string $pivotFkCol,
        string $lookupTable,
        string $legacyCol,
        string $alias
    ): int {
        $hasForkortelse = Schema::hasColumn($lookupTable, 'forkortelse');
        $forkortelseCondition = $hasForkortelse
            ? "LOWER(TRIM(CAST(ref.`forkortelse` AS CHAR))) COLLATE utf8mb4_unicode_ci
               = LOWER(TRIM(CAST(old_s.`{$legacyCol}` AS CHAR))) COLLATE utf8mb4_unicode_ci"
            : '1 = 0';

        $hasUpdatedAt = Schema::hasColumn($pivotTable, 'updated_at');
        $cols = $hasUpdatedAt
            ? 'sag_id, `' . $pivotFkCol . '`, created_at, updated_at'
            : 'sag_id, `' . $pivotFkCol . '`, created_at';
        $selectCols = $hasUpdatedAt
            ? 'DISTINCT s.id, ref.id, NOW(), NOW()'
            : 'DISTINCT s.id, ref.id, NOW()';

        return DB::affectingStatement("
            INSERT INTO `{$pivotTable}` ({$cols})
            SELECT {$selectCols}
            FROM sagers s
            JOIN {$legacyTable} old_s
                ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
            JOIN `{$lookupTable}` ref
                ON (
                    ({$forkortelseCondition})
                    OR (
                        TRIM(CAST(old_s.`{$legacyCol}` AS CHAR)) REGEXP '^[0-9]+$'
                        AND ref.id = CAST(TRIM(CAST(old_s.`{$legacyCol}` AS CHAR)) AS UNSIGNED)
                    )
                )
            WHERE old_s.`{$legacyCol}` IS NOT NULL
              AND TRIM(CAST(old_s.`{$legacyCol}` AS CHAR)) != ''
              AND NOT EXISTS (
                  SELECT 1 FROM `{$pivotTable}` {$alias}
                  WHERE {$alias}.sag_id = s.id AND {$alias}.`{$pivotFkCol}` = ref.id
              )
        ");
    }

    private function resolveColumn(string $table, array $candidates): ?string
    {
        $cleanTable = trim($table, '`');
        if (! Schema::hasTable($cleanTable)) {
            return null;
        }

        foreach ($candidates as $col) {
            if (Schema::hasColumn($cleanTable, $col)) {
                return $col;
            }
        }

        return null;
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