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
        {--sync-pivot : Kør idempotent sager_debitor-sync efter import (hvis Sagers/sager findes)}
        {--drop-ref : Slet debitor-referencetabellen efter import}';

    protected $description = 'Importerer debitorer via RENAME-backup og MySQL rå-import til debitors';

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

            $idSelect = Schema::hasColumn('debitor', 'debitorid')
                ? 'debitorid AS id'
                : (Schema::hasColumn('debitor', 'debitorID') ? 'debitorID AS id' : 'id');

            DB::statement("
                INSERT IGNORE INTO debitors (
                    id, navn, co, adresse, postnr, email, tlf, mobil, adropl, pnr, created_at, updated_at
                )
                SELECT
                    {$idSelect},
                    navn,
                    co,
                    adresse,
                    postnr,
                    email,
                    tlf,
                    mobil,
                    adropl,
                    pnr,
                    NOW(),
                    NOW()
                FROM `debitor`
            ");

            if ($this->option('sync-pivot')) {
                $this->syncSagerDebitorIfPossible();
            }

            if ($this->option('drop-ref')) {
                $this->warn("Trin 3: Sletter backup-referencetabellen (--drop-ref angivet)...");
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

        foreach (['Sagers', 'sager'] as $candidate) {
            $exists = DB::table('information_schema.TABLES')
                ->where('TABLE_SCHEMA', $database)
                ->whereRaw('BINARY TABLE_NAME = ?', [$candidate])
                ->exists();

            if ($exists) {
                return $candidate;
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
            || ! Schema::hasTable('sager_debitor')
            || ! Schema::hasColumn('sagers', 'sagsnr')
            || ! Schema::hasColumn($legacySager, 'sagsnr')
        ) {
            $this->warn('Springer sager_debitor-sync over (Sagers/sagers/debitor/sager_debitor mangler).');
            return;
        }

        $sagerDebitorCol = Schema::hasColumn($legacySager, 'debitorID')
            ? 'debitorID'
            : (Schema::hasColumn($legacySager, 'debitorid') ? 'debitorid' : null);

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
            INNER JOIN `{$legacySager}` old_s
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