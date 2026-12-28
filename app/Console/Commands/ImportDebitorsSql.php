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

    protected $description = 'Importerer debitorer via staging-tabel til debitors og evt. sager_debitor';

    public function handle(): int
    {
        $filePath = $this->argument('file');

        if (! is_file($filePath)) {
            $this->error("Filen blev ikke fundet: {$filePath}");
            return self::FAILURE;
        }

        $sql = file_get_contents($filePath);
        if ($sql === false || trim($sql) === '') {
            $this->error("SQL-filen er tom eller ulæselig: {$filePath}");
            return self::FAILURE;
        }

        $stageTable = '__debitor_stage';

        // Sanitér DDL/DML i en temp-fil, så eksisterende `debitor`-referencetabel ikke udløser ERROR 1050
        $stagedSql = preg_replace(
            '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?debitor`?\s*\(/i',
            "CREATE TABLE IF NOT EXISTS `{$stageTable}` (",
            $sql,
            1
        );
        $stagedSql = preg_replace(
            '/DROP\s+TABLE\s+(?:IF\s+EXISTS\s+)?`?debitor`?\s*;/i',
            "DROP TABLE IF EXISTS `{$stageTable}`;",
            (string) $stagedSql
        );
        $stagedSql = preg_replace(
            '/INSERT\s+(?:IGNORE\s+)?INTO\s+`?debitor`?\b/i',
            "INSERT IGNORE INTO `{$stageTable}`",
            (string) $stagedSql
        );

        $tempSqlFile = storage_path('app/debitor_stage_' . uniqid() . '.sql');
        file_put_contents($tempSqlFile, (string) $stagedSql);

        $database = config('database.connections.mysql.database');
        $username = config('database.connections.mysql.username');
        $password = config('database.connections.mysql.password');
        $host     = config('database.connections.mysql.host');
        $port     = config('database.connections.mysql.port', 3306);

        $fkDisabled = false;

        try {
            $this->info("Trin 1: Importerer SQL-filen til staging-tabellen `{$stageTable}`...");

            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            $fkDisabled = true;
            DB::statement("DROP TABLE IF EXISTS `{$stageTable}`");

            $command = sprintf(
                'mysql -h %s -P %s -u %s %s %s < %s',
                escapeshellarg((string) $host),
                escapeshellarg((string) $port),
                escapeshellarg((string) $username),
                $password ? '-p' . escapeshellarg((string) $password) : '',
                escapeshellarg((string) $database),
                escapeshellarg($tempSqlFile)
            );

            system($command, $resultCode);

            if ($resultCode !== 0) {
                $this->error('Fejl under rå SQL-import af debitorer via terminal.');
                return self::FAILURE;
            }

            if (! Schema::hasTable($stageTable) || ! Schema::hasTable('debitors')) {
                $this->error("Manglende tabel: '{$stageTable}' eller 'debitors' findes ikke.");
                return self::FAILURE;
            }

            $this->info("Trin 2: Overfører debitorer fra `{$stageTable}` til `debitors`...");

            $idSelect = Schema::hasColumn($stageTable, 'debitorid')
                ? 'debitorid AS id'
                : (Schema::hasColumn($stageTable, 'debitorID') ? 'debitorID AS id' : 'id');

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
                FROM `{$stageTable}`
            ");

            if ($this->option('sync-pivot')) {
                $this->syncSagerDebitorIfPossible($stageTable);
            }

            if ($this->option('drop-ref')) {
                $this->warn("Trin 3: Sletter 'debitor'-referencetabellen (--drop-ref angivet)...");
                DB::statement('DROP TABLE IF EXISTS `debitor`');
            } else {
                $this->info("Trin 3: Bevarer 'debitor' som reference (brug --drop-ref for at slette).");
            }

            $this->info('Debitor import fuldført!');
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Fejl ved import af debitorer: ' . $e->getMessage());
            return self::FAILURE;
        } finally {
            DB::statement("DROP TABLE IF EXISTS `{$stageTable}`");
            if ($fkDisabled) {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            }
            if (is_file($tempSqlFile)) {
                @unlink($tempSqlFile);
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

    private function syncSagerDebitorIfPossible(string $stageTable): void
    {
        $legacySager = $this->resolveLegacySagerTable();

        if (
            ! $legacySager
            || ! Schema::hasTable('sagers')
            || ! Schema::hasTable('sager_debitor')
            || ! Schema::hasColumn('sagers', 'sagsnr')
            || ! Schema::hasColumn($legacySager, 'sagsnr')
        ) {
            $this->warn('Springer sager_debitor-sync over (Sagers/sagers/sager_debitor mangler).');
            return;
        }

        $sagerDebitorCol = Schema::hasColumn($legacySager, 'debitorID')
            ? 'debitorID'
            : (Schema::hasColumn($legacySager, 'debitorid') ? 'debitorid' : null);

        $stageRefCol = Schema::hasColumn($stageTable, 'debitorid')
            ? 'debitorid'
            : (Schema::hasColumn($stageTable, 'debitorID') ? 'debitorID' : null);

        if (! $sagerDebitorCol || ! $stageRefCol) {
            $this->warn("Springer sager_debitor-sync over (ingen debitorid/debitorID i {$legacySager} eller {$stageTable}).");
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
            INNER JOIN `{$stageTable}` stg_d
                ON stg_d.`{$stageRefCol}` = old_s.`{$sagerDebitorCol}`
            INNER JOIN debitors d
                ON d.id = stg_d.`{$stageRefCol}`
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