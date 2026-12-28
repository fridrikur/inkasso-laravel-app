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
        {--sync-pivot : Kør idempotent sager_debitor-sync efter import (hvis sager-tabeller findes)}
        {--drop-ref : Slet debitor-referencetabellen efter import}';

    protected $description = 'Importerer debitorer via MySQL rå-import til debitors og evt. sager_debitor';

    public function handle(): int
    {
        $filePath = $this->argument('file');

        if (! is_file($filePath)) {
            $this->error("Filen blev ikke fundet: {$filePath}");
            return self::FAILURE;
        }

        $this->info('Trin 1: Importerer SQL-filen til den midlertidige/reference debitor-tabel...');

        $database = config('database.connections.mysql.database');
        $username = config('database.connections.mysql.username');
        $password = config('database.connections.mysql.password');
        $host     = config('database.connections.mysql.host');
        $port     = config('database.connections.mysql.port', 3306);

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

        try {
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
                FROM debitor
            ");
        } catch (Throwable $e) {
            $this->error('Fejl ved overførsel til debitors: ' . $e->getMessage());
            return self::FAILURE;
        }

        if ($this->option('sync-pivot')) {
            $this->syncSagerDebitorIfPossible();
        }

        if ($this->option('drop-ref')) {
            $this->warn("Trin 3: Sletter 'debitor'-referencetabellen (--drop-ref angivet)...");
            DB::statement('DROP TABLE IF EXISTS `debitor`');
        } else {
            $this->info("Trin 3: Bevarer 'debitor' som reference (brug --drop-ref for at slette).");
        }

        $this->info('Debitor import fuldført!');
        return self::SUCCESS;
    }

    private function syncSagerDebitorIfPossible(): void
    {
        if (
            ! Schema::hasTable('sager')
            || ! Schema::hasTable('sagers')
            || ! Schema::hasTable('sager_debitor')
            || ! Schema::hasColumn('sager', 'sagsnr')
            || ! Schema::hasColumn('sagers', 'sagsnr')
        ) {
            $this->warn('Springer sager_debitor-sync over (sager/sagers/sager_debitor mangler).');
            return;
        }

        $debitorCol = Schema::hasColumn('sager', 'debitorID')
            ? 'debitorID'
            : (Schema::hasColumn('sager', 'debitorid') ? 'debitorid' : null);

        $refCol = Schema::hasColumn('debitor', 'debitorID')
            ? 'debitorID'
            : (Schema::hasColumn('debitor', 'debitorid') ? 'debitorid' : 'id');

        if (! $debitorCol) {
            $this->warn('Springer sager_debitor-sync over (ingen debitorID/debitorid i sager).');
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
            INNER JOIN sager old_s
                ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
            INNER JOIN debitor old_d
                ON old_d.{$refCol} = old_s.{$debitorCol}
            INNER JOIN debitors d
                ON d.id = old_d.id
            WHERE old_s.{$debitorCol} IS NOT NULL
              AND old_s.{$debitorCol} != 0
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