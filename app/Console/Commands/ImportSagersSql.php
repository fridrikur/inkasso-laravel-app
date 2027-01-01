<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ImportSagersSql extends Command
{
    protected $signature = 'import:sager
        {file : Stien til SQL filen med sager}
        {--sync-pivot : Kør idempotent sager_debitor-sync efter import}
        {--drop-ref : Slet kun backup-referencetabellen efter import (rører aldrig sager_bak)}';

    protected $description = 'Importerer sager via RENAME-backup og MySQL rå-import til sagers';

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

        $backupTable = 'sager_bak_' . date('YmdHis') . '_' . getmypid();
        $hadExistingSager = false;
        $fkDisabled = false;

        try {
            $this->info('Trin 1: Forbereder rå SQL-import af sager...');

            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            $fkDisabled = true;

            if (Schema::hasTable('sager')) {
                $hadExistingSager = true;
                DB::statement("DROP TABLE IF EXISTS `{$backupTable}`");
                DB::statement("RENAME TABLE `sager` TO `{$backupTable}`");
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
                $this->error('Fejl under rå SQL-import af sager via terminal.');
                return self::FAILURE;
            }

            if (! Schema::hasTable('sager') || ! Schema::hasTable('sagers')) {
                $this->error("Manglende tabel: 'sager' eller 'sagers' findes ikke.");
                return self::FAILURE;
            }

            $this->info("Trin 2: Overfører sager fra 'sager' til 'sagers'...");
            $this->syncSagersFromLegacyTable();

            if ($this->option('sync-pivot')) {
                $this->syncSagerDebitorIfPossible();
            }

            if ($this->option('drop-ref')) {
                $this->warn('Trin 3: Sletter backup-referencetabellen (--drop-ref angivet)...');
                if ($hadExistingSager && Schema::hasTable($backupTable)) {
                    DB::statement("DROP TABLE IF EXISTS `{$backupTable}`");
                }
                $hadExistingSager = false;
            } else {
                $this->info('Trin 3: Gendanner oprindelig sager-referencetabel i finally.');
            }

            $this->info('Sager import fuldført!');
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Fejl ved import af sager: ' . $e->getMessage());
            return self::FAILURE;
        } finally {
            try {
                if ($hadExistingSager && Schema::hasTable($backupTable)) {
                    DB::statement('DROP TABLE IF EXISTS `sager`');
                    DB::statement("RENAME TABLE `{$backupTable}` TO `sager`");
                }
            } catch (Throwable $restoreError) {
                $this->error("Kunne ikke gendanne {$backupTable} til sager: " . $restoreError->getMessage());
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

    private function syncSagersFromLegacyTable(): void
    {
        $targetCols = Schema::getColumnListing('sagers');
        $sourceCols = Schema::getColumnListing('sager');

        $hasUnique = collect(DB::select("SHOW INDEX FROM `sagers` WHERE Column_name = 'sagsnr' AND Non_unique = 0"))->isNotEmpty();
        if (! $hasUnique) {
            $this->warn('Bemærk: `sagers.sagsnr` har intet UNIQUE-indeks (forretningskrav) — ON DUPLICATE KEY UPDATE vil ikke fange dubletter.');
        }

        $candidates = [
            'sagsnr'             => ['sagsnr'],
            'afsluttet'          => ['afsluttet'],
            'faktureret'         => ['faktureret'],
            'betalt'             => ['betalt'],
            'fakturadato'        => ['fakturadato'],
            'modtaget'           => ['modtaget'],
            'senesterapport'     => ['senesterapport'],
            'opgivet'            => ['opgivet'],
            'fakturanr'          => ['fakturanr'],
            'hovedstol'          => ['hovedstol'],
            'renter'             => ['renter'],
            'gebyr'              => ['gebyr'],
            'ialt'               => ['ialt'],
            'startgebyr'         => ['startgebyr'],
            'restgaeld_kreditor' => ['restgaeld', 'restgaeld_kreditor'],
            'restgaeld_dkg'      => ['statistik', 'restgaeld_dkg'],
            'indbetalt'          => ['indbetalt'],
            'n_mdlydelse'        => ['n_mdlydelse'],
            'stelnr'             => ['stelnr'],
            'aktiv'              => ['aktiv'],
            'kode'               => ['kode'],
        ];

        $dateCols = [
            'afsluttet',
            'faktureret',
            'betalt',
            'fakturadato',
            'modtaget',
            'senesterapport',
            'opgivet',
            'dato',
        ];

        $insertCols = [];
        $selectExprs = [];
        $updateExprs = [];

        foreach ($candidates as $targetCol => $sourceOptions) {
            if (! in_array($targetCol, $targetCols, true)) {
                continue;
            }

            foreach ($sourceOptions as $srcCol) {
                if (in_array($srcCol, $sourceCols, true)) {
                    $insertCols[] = "`{$targetCol}`";

                    if (in_array($targetCol, $dateCols, true)) {
                        $selectExprs[] = $this->sanitizeDateSelectExpr("old_s.`{$srcCol}`");
                    } else {
                        $selectExprs[] = "old_s.`{$srcCol}`";
                    }

                    if ($targetCol !== 'sagsnr') {
                        $updateExprs[] = "`{$targetCol}` = VALUES(`{$targetCol}`)";
                    }
                    break;
                }
            }
        }

        if (empty($insertCols) || ! in_array('`sagsnr`', $insertCols, true)) {
            $this->warn('Springer sager-overførsel over: mangler sagsnr eller fælles kolonner.');
            return;
        }

        $insertCols[] = '`created_at`';
        $insertCols[] = '`updated_at`';
        $selectExprs[] = 'NOW()';
        $selectExprs[] = 'NOW()';
        $updateExprs[] = '`updated_at` = NOW()';

        $affected = DB::affectingStatement(
            'INSERT INTO `sagers` (' . implode(', ', $insertCols) . ') ' .
            'SELECT ' . implode(', ', $selectExprs) . ' FROM `sager` old_s ' .
            "WHERE old_s.sagsnr IS NOT NULL AND old_s.sagsnr != '' " .
            'ON DUPLICATE KEY UPDATE ' . implode(', ', $updateExprs)
        );

        $this->info("sagers sync: {$affected} rækker indsat/opdateret.");
    }

    private function sanitizeDateSelectExpr(string $expr): string
    {
        return "CASE WHEN {$expr} IS NULL " .
            "OR CAST({$expr} AS CHAR) IN ('', '0', '0000-00-00', '0000-00-00 00:00:00', '1970-01-01', '1970-01-01 00:00:00') " .
            "OR DATE({$expr}) = '1970-01-01' " .
            "THEN NULL ELSE {$expr} END";
    }

    private function syncSagerDebitorIfPossible(): void
    {
        if (
            ! Schema::hasTable('sager')
            || ! Schema::hasTable('sagers')
            || ! Schema::hasTable('debitor')
            || ! Schema::hasTable('debitors')
            || ! Schema::hasTable('sager_debitor')
            || ! Schema::hasColumn('sagers', 'sagsnr')
        ) {
            $this->warn('Springer sager_debitor-sync over (manglende tabel eller kolonne).');
            return;
        }

        $sagerDebitorCol = Schema::hasColumn('sager', 'debitorID')
            ? 'debitorID'
            : (Schema::hasColumn('sager', 'debitorid') ? 'debitorid' : null);

        $refCol = Schema::hasColumn('debitor', 'debitorid')
            ? 'debitorid'
            : (Schema::hasColumn('debitor', 'debitorID') ? 'debitorID' : null);

        if (! $sagerDebitorCol || ! $refCol) {
            $this->warn('Springer sager_debitor-sync over (ingen debitorid/debitorID).');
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
            INNER JOIN `sager` old_s
                ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
            INNER JOIN `debitor` old_d
                ON old_d.`{$refCol}` = old_s.`{$sagerDebitorCol}`
            INNER JOIN debitors d
                ON d.id = old_d.`{$refCol}`
            WHERE old_s.`{$sagerDebitorCol}` IS NOT NULL
              AND old_s.`{$sagerDebitorCol}` != 0
              AND NOT EXISTS (
                  SELECT 1
                  FROM sager_debitor sd
                  WHERE sd.sag_id = s.id
                    AND sd.debitor_id = d.id
              )
        ");

        $this->info("sager_debitor sync: {$inserted} nye koblinger.");
    }
}