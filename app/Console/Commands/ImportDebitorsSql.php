<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ImportDebitorsSql extends Command
{
    protected $signature = 'import:debitorer
        {file : Stien til SQL filen med debitorer}
        {--sync-pivot : Kør idempotent sager_debitor-sync efter import (hvis Sager/sager findes)}
        {--drop-ref : Slet kun backup-referencetabellen efter import (rører aldrig Sager)}
        {--include-orphans : Importér også debitorer der ikke er tilknyttet nogen sag}
        {--prune-orphans : Slet debitorer fra debitors der ikke findes i sager_debitor (efter sync)}';

    protected $description = 'Importerer debitorer via RENAME-backup og MySQL rå-import til debitors (som standard kun sags-tilknyttede)';

    public function handle(): int
    {
        $filePath = $this->argument('file');

        if (! is_file($filePath)) {
            $this->error("Filen blev ikke fundet: {$filePath}");
            return self::FAILURE;
        }

        $database = config('database.connections.mysql.database');
        $username = config('database.connections.mysql.username');
        $password = config('database.connections.mysql.password');
        $host     = config('database.connections.mysql.host');
        $port     = config('database.connections.mysql.port', 3306);

        $backupTable = 'debitor_bak_' . date('YmdHis') . '_' . getmypid();
        $hadExistingDebitor = false;
        $fkDisabled = false;

        try {
            $this->info('Trin 1: Forbereder rå SQL-import af debitorer...');

            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            $fkDisabled = true;

            if (Schema::hasTable('debitor')) {
                $hadExistingDebitor = true;
                DB::statement("DROP TABLE IF EXISTS `{$backupTable}`");
                DB::statement("RENAME TABLE `debitor` TO `{$backupTable}`");
            }

            $command = sprintf(
                'mysql -h %s -P %s -u %s %s %s < %s',
                escapeshellarg((string) $host),
                escapeshellarg((string) $port),
                escapeshellarg((string) $username),
                $password ? '-p' . escapeshellarg((string) $password) : '',
                escapeshellarg((string) $database),
                escapeshellarg((string) $filePath)
            );

            system($command, $resultCode);

            if ($resultCode !== 0) {
                $this->error('Fejl under rå SQL-import af debitorer via terminal.');
                return self::FAILURE;
            }

            if (! Schema::hasTable('debitor') || ! Schema::hasTable('debitors')) {
                $this->error("Manglende tabel: 'debitor' eller 'debitors' findes ikke.");
                return self::FAILURE;
            }

            $this->info("Trin 2: Overfører debitorer fra 'debitor' til 'debitors'...");

            $idCol = Schema::hasColumn('debitor', 'debitorid')
                ? 'debitorid'
                : (Schema::hasColumn('debitor', 'debitorID') ? 'debitorID' : 'id');

            $idSelect = $idCol === 'id' ? 'd.id' : "d.`{$idCol}` AS id";

            $legacySager = $this->resolveLegacySagerTable();
            $sagerDebitorCol = null;

            if ($legacySager) {
                $sagerDebitorCol = DB::selectOne("SHOW COLUMNS FROM {$legacySager} LIKE 'debitorID'")
                    ? 'debitorID'
                    : (DB::selectOne("SHOW COLUMNS FROM {$legacySager} LIKE 'debitorid'") ? 'debitorid' : null);
            }

            $includeOrphans = (bool) $this->option('include-orphans');
            $useLinkedFilter = ! $includeOrphans;

            if ($useLinkedFilter && (! $legacySager || ! $sagerDebitorCol || ! Schema::hasTable('sagers'))) {
                $this->warn('Kan ikke filtrere til sags-tilknyttede debitorer (legacy Sager/sager, debitorID/debitorid eller sagers mangler) — importerer alle debitorer.');
                $useLinkedFilter = false;
            }

            $joinSql = '';

            if ($useLinkedFilter) {
                $this->info("Undlader ulinkede debitorer: importerer kun debitorer koblet til sager via {$legacySager}.`{$sagerDebitorCol}`...");

                $joinSql = "
                    INNER JOIN (
                        SELECT DISTINCT CAST(old_s.`{$sagerDebitorCol}` AS UNSIGNED) AS deb_id
                        FROM {$legacySager} old_s
                        INNER JOIN sagers s
                            ON CONVERT(s.sagsnr USING utf8mb4) COLLATE utf8mb4_unicode_ci
                             = CONVERT(old_s.sagsnr USING utf8mb4) COLLATE utf8mb4_unicode_ci
                        WHERE old_s.`{$sagerDebitorCol}` IS NOT NULL
                          AND CAST(old_s.`{$sagerDebitorCol}` AS UNSIGNED) != 0
                    ) linked ON linked.deb_id = CAST(d.`{$idCol}` AS UNSIGNED)
                ";
            } else {
                $this->info('Importerer alle debitorer (--include-orphans aktiv eller manglende legacy-grundlag).');
            }

            $inserted = DB::affectingStatement("
                INSERT IGNORE INTO debitors (
                    id, navn, co, adresse, postnr, email, tlf, mobil, adropl, pnr, created_at, updated_at
                )
                SELECT
                    {$idSelect},
                    d.navn,
                    d.co,
                    d.adresse,
                    d.postnr,
                    d.email,
                    d.tlf,
                    d.mobil,
                    d.adropl,
                    d.pnr,
                    NOW(),
                    NOW()
                FROM `debitor` d
                {$joinSql}
            ");

            $rawCount = (int) DB::table('debitor')->count();
            $skippedCount = max(0, $rawCount - (int) $inserted);
            $this->info("Debitor-overførsel: {$inserted} indsat/berørt, {$skippedCount} udeladt/ignoreret (ud af {$rawCount} i rå SQL).");

            if ($this->option('sync-pivot')) {
                $this->syncSagerDebitorIfPossible();
            }

            if ($this->option('prune-orphans')) {
                $this->pruneUnlinkedDebitors();
            }

            if ($this->option('drop-ref')) {
                $this->warn('Trin 3: Sletter backup-referencetabellen (--drop-ref angivet)...');
                if ($hadExistingDebitor && Schema::hasTable($backupTable)) {
                    DB::statement("DROP TABLE IF EXISTS `{$backupTable}`");
                }
                $hadExistingDebitor = false;
            } else {
                $this->info('Trin 3: Gendanner oprindelig debitor-referencetabel i finally.');
            }

            $this->info('Debitor import fuldført!');
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Fejl ved import af debitorer: ' . $e->getMessage());
            return self::FAILURE;
        } finally {
            try {
                if ($hadExistingDebitor && Schema::hasTable($backupTable)) {
                    DB::statement('DROP TABLE IF EXISTS `debitor`');
                    DB::statement("RENAME TABLE `{$backupTable}` TO `debitor`");
                }
            } catch (Throwable $restoreError) {
                $this->error("Kunne ikke gendanne {$backupTable} til debitor: " . $restoreError->getMessage());
            }

            if ($fkDisabled) {
                try {
                    DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
                } catch (Throwable) {
                    // Ignorér oprydningsfejl ved lukning
                }
            }
        }
    }

    private function resolveLegacySagerTable(): ?string
    {
        $database = DB::getDatabaseName();

        foreach (['Sager', 'sager', 'Sagers'] as $candidate) {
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

    private function syncSagerDebitorIfPossible(): void
    {
        $legacySager = $this->resolveLegacySagerTable();

        if (
            ! $legacySager
            || ! Schema::hasTable('sagers')
            || ! Schema::hasTable('debitor')
            || ! Schema::hasTable('debitors')
            || ! Schema::hasTable('sager_debitor')
            || ! Schema::hasColumn('sagers', 'sagsnr')
        ) {
            $this->warn('Springer sager_debitor-sync over (Sager/sagers/debitor/sager_debitor mangler).');
            return;
        }

        $sagerDebitorCol = DB::selectOne("SHOW COLUMNS FROM {$legacySager} LIKE 'debitorID'")
            ? 'debitorID'
            : (DB::selectOne("SHOW COLUMNS FROM {$legacySager} LIKE 'debitorid'") ? 'debitorid' : null);

        $refCol = Schema::hasColumn('debitor', 'debitorid')
            ? 'debitorid'
            : (Schema::hasColumn('debitor', 'debitorID') ? 'debitorID' : null);

        if (! $sagerDebitorCol || ! $refCol) {
            $this->warn("Springer sager_debitor-sync over (ingen debitorid/debitorID i {$legacySager} eller debitor).");
            return;
        }

        $inserted = DB::affectingStatement("
            INSERT INTO sager_debitor (sag_id, debitor_id, created_at, updated_at)
            SELECT DISTINCT
                s.id,
                d.id,
                NOW(),
                NOW()
            FROM sagers s
            INNER JOIN {$legacySager} old_s
                ON CONVERT(old_s.sagsnr USING utf8mb4) COLLATE utf8mb4_unicode_ci
                 = CONVERT(s.sagsnr USING utf8mb4) COLLATE utf8mb4_unicode_ci
            INNER JOIN `debitor` old_d
                ON CAST(old_d.`{$refCol}` AS UNSIGNED) = CAST(old_s.`{$sagerDebitorCol}` AS UNSIGNED)
            INNER JOIN debitors d
                ON d.id = CAST(old_d.`{$refCol}` AS UNSIGNED)
            WHERE old_s.`{$sagerDebitorCol}` IS NOT NULL
              AND CAST(old_s.`{$sagerDebitorCol}` AS UNSIGNED) != 0
              AND NOT EXISTS (
                  SELECT 1
                  FROM sager_debitor sd
                  WHERE sd.sag_id = s.id
                    AND sd.debitor_id = d.id
              )
        ");

        $this->info("sager_debitor sync: {$inserted} nye koblinger.");
    }

    private function pruneUnlinkedDebitors(): int
    {
        if (! Schema::hasTable('debitors') || ! Schema::hasTable('sager_debitor')) {
            $this->warn('Springer --prune-orphans over (debitors eller sager_debitor mangler).');
            return 0;
        }

        $pivotCount = (int) DB::table('sager_debitor')->count();
        if ($pivotCount === 0) {
            $this->warn('Springer --prune-orphans over (sager_debitor er tom — forhindrer utilsigtet sletning).');
            return 0;
        }

        $fkDisabled = false;
        $deleted = 0;

        try {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            $fkDisabled = true;

            do {
                $batch = DB::affectingStatement("
                    DELETE d
                    FROM debitors d
                    LEFT JOIN sager_debitor sd ON sd.debitor_id = d.id
                    WHERE sd.debitor_id IS NULL
                    LIMIT 2000
                ");

                $deleted += (int) $batch;
            } while ($batch > 0);
        } finally {
            if ($fkDisabled) {
                try {
                    DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
                } catch (Throwable) {
                    // Ignorér oprydningsfejl ved lukning
                }
            }
        }

        $this->info("Orphan-oprydning (--prune-orphans): slettede {$deleted} debitorer uden kobling i sager_debitor.");

        return $deleted;
    }
}