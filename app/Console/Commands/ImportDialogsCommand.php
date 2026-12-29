<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ImportDialogsCommand extends Command
{
    protected $signature = 'import:dialoger
        {--file=storage/dialoger.sql}
        {--sager-file=storage/dkgsager.sql}';

    protected $description = 'Importerer rå dialoger og mapper dem til sagers.id via legacy sager.pnummer (indlæser og rydder dkgsager.sql ved behov)';

    public function handle(): int
    {
        $this->info('Starter direkte dialog-import...');

        $statusFile = storage_path('app/import_status.json');
        File::ensureDirectoryExists(dirname($statusFile));
        $dbConfig = config('database.connections.' . config('database.default'));

        $filePath = $this->resolveStorageFile((string) $this->option('file'));

        // 1. Tjek om den rå 'dialog'-tabel allerede findes med data
        $hasRawData = false;
        try {
            if (Schema::hasTable('dialog') && DB::table('dialog')->count() > 0) {
                $hasRawData = true;
            }
        } catch (Throwable) {
            $hasRawData = false;
        }

        if (! $hasRawData) {
            $this->info('Indlæser dialoger.sql-fil direkte i MySQL...');
            $this->writeStatus($statusFile, 'running', 20, 'Indlæser dialoger.sql-fil...');

            if (! $filePath) {
                $msg = 'dialoger.sql blev ikke fundet i storage/ eller storage/app/: ' . $this->option('file');
                $this->error($msg);
                $this->writeStatus($statusFile, 'error', 0, $msg);
                return 1;
            }

            $this->dropTableOrView('dialog');

            if (! $this->importSqlFile($filePath, $dbConfig, $err)) {
                $this->error($err);
                $this->writeStatus($statusFile, 'error', 0, $err);
                return 1;
            }

            if (! Schema::hasTable('dialog') || DB::table('dialog')->count() === 0) {
                $msg = 'Fejl under import: dialog-tabellen er tom eller blev ikke oprettet.';
                $this->error($msg);
                $this->writeStatus($statusFile, 'error', 0, $msg);
                return 1;
            }
        } else {
            $this->info('Rå dialog-tabel findes allerede. Springer fil-indlæsning over...');
        }

        // 2. Sikr legacy sager-tabel (genbrug eksisterende, ellers indlæs dkgsager.sql midlertidigt)
        $legacySager = $this->resolveLegacySagerTable();
        $createdTempLegacySager = false;

        if (! $legacySager && Schema::hasTable('sager')) {
            $legacySager = '`sager`';
        }

        if (! $legacySager) {
            $sagerSqlPath = $this->resolveStorageFile((string) $this->option('sager-file'));
            if (! $sagerSqlPath) {
                $msg = 'Legacy sager-tabel mangler, og dkgsager.sql blev ikke fundet: ' . $this->option('sager-file');
                $this->error($msg);
                $this->writeStatus($statusFile, 'error', 0, $msg);
                return 1;
            }

            $this->info("Legacy sager-tabel mangler. Indlæser midlertidigt {$sagerSqlPath}...");
            $this->writeStatus($statusFile, 'running', 30, 'Indlæser dkgsager.sql til pnummer-match...');

            // Sikrer mod 1050 hvis der ligger en rest eller et view fra et tidligere run
            $this->dropTableOrView('sager');

            if (! $this->importSqlFile($sagerSqlPath, $dbConfig, $err)) {
                $this->error($err);
                $this->writeStatus($statusFile, 'error', 0, $err);
                return 1;
            }

            $legacySager = $this->resolveLegacySagerTable() ?? (Schema::hasTable('sager') ? '`sager`' : null);
            $createdTempLegacySager = (bool) $legacySager;

            if (! $legacySager) {
                $msg = 'dkgsager.sql blev indlæst, men sager-tabellen kunne ikke findes bagefter.';
                $this->error($msg);
                $this->writeStatus($statusFile, 'error', 0, $msg);
                return 1;
            }
        }

        // 3. Opret nødvendige indekser for hurtige joins
        $this->info('Opretter indekser på rå dialog-, sager- og sagers-tabel...');
        $this->writeStatus($statusFile, 'running', 40, 'Opretter indekser...');

        try { DB::statement('ALTER TABLE `dialog` ADD INDEX idx_dialog_token (token(50))'); } catch (Throwable) {}
        try { DB::statement('ALTER TABLE `dialog` ADD INDEX idx_dialog_dialogid (dialogID)'); } catch (Throwable) {}
        try { DB::statement("ALTER TABLE {$legacySager} ADD INDEX idx_legacy_sager_pnummer (pnummer(50))"); } catch (Throwable) {}
        try { DB::statement("ALTER TABLE {$legacySager} ADD INDEX idx_legacy_sager_sagsnr (sagsnr(50))"); } catch (Throwable) {}
        try { DB::statement('ALTER TABLE `sagers` ADD INDEX idx_sagers_sagsnr (sagsnr(50))'); } catch (Throwable) {}

        // 4. Nulstil produktionstabeller og overfør dialoger
        $this->info('Nulstiller eksisterende dialog-tabeller...');
        $this->writeStatus($statusFile, 'running', 50, 'Nulstiller tabeller...');

        $fkDisabled = false;
        try {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            $fkDisabled = true;

            DB::table('dialog_participants')->truncate();
            DB::table('dialog_messages')->truncate();
            DB::table('dialogs')->delete();

            $this->info("Opretter hoved-dialoger via {$legacySager}.pnummer = dialog.token...");
            $this->writeStatus($statusFile, 'running', 70, 'Opretter hoved-dialoger...');

            DB::statement("
                INSERT IGNORE INTO dialogs (id, sag_id, type, created_at, updated_at)
                SELECT
                    d.dialogID AS id,
                    MIN(s.id) AS sag_id,
                    CASE MIN(d.typeID)
                        WHEN 1 THEN 'bogholderi'
                        WHEN 2 THEN 'historik'
                        ELSE 'klientinformation'
                    END AS type,
                    NOW(),
                    NOW()
                FROM dialog d
                INNER JOIN {$legacySager} old_s
                    ON old_s.pnummer COLLATE utf8mb4_unicode_ci = d.token COLLATE utf8mb4_unicode_ci
                INNER JOIN sagers s
                    ON s.sagsnr COLLATE utf8mb4_unicode_ci = old_s.sagsnr COLLATE utf8mb4_unicode_ci
                WHERE d.dialogID IS NOT NULL
                GROUP BY d.dialogID
            ");

            $this->info('Overfører relaterede dialog-beskeder...');
            $this->writeStatus($statusFile, 'running', 85, 'Overfører beskedindhold...');

            DB::statement("
                INSERT INTO dialog_messages (dialog_id, sender_id, tekst, dato, created_at, updated_at)
                SELECT
                    d.dialogID,
                    COALESCE(NULLIF(d.kreditorID, 0), 1),
                    d.tekst,
                    d.dato,
                    NOW(),
                    NOW()
                FROM dialog d
                INNER JOIN dialogs dg ON dg.id = d.dialogID
                WHERE d.tekst IS NOT NULL AND TRIM(d.tekst) != ''
            ");

            $this->info('Opretter dialog_participants...');
            $this->writeStatus($statusFile, 'running', 95, 'Opretter deltagere...');

            DB::statement("
                INSERT IGNORE INTO dialog_participants (dialog_id, user_type, user_id, created_at, updated_at)
                SELECT DISTINCT
                    d.dialogID AS dialog_id,
                    CASE WHEN d.kreditorID > 0 THEN 'kreditor' ELSE 'konsulent' END AS user_type,
                    COALESCE(
                        CASE WHEN d.kreditorID > 0 THEN d.kreditorID ELSE NULL END,
                        u.id,
                        1
                    ) AS user_id,
                    NOW(),
                    NOW()
                FROM dialog d
                INNER JOIN dialogs dg ON dg.id = d.dialogID
                LEFT JOIN users u ON u.name COLLATE utf8mb4_unicode_ci = d.brugernavn COLLATE utf8mb4_unicode_ci
                WHERE d.dialogID IS NOT NULL
            ");
        } catch (Throwable $e) {
            $msg = 'Databasefejl under dialog-import: ' . $e->getMessage();
            $this->error($msg);
            $this->writeStatus($statusFile, 'error', 0, $msg);
            return 1;
        } finally {
            if ($createdTempLegacySager && $legacySager) {
                $tableName = $this->stripBackticks($legacySager);
                try {
                    $this->dropTableOrView($tableName);
                    $this->info("Ryddede midlertidig legacy-tabel {$legacySager} op.");
                } catch (Throwable $e) {
                    $this->warn("Kunne ikke slette midlertidig {$legacySager}: " . $e->getMessage());
                }
            }

            if ($fkDisabled) {
                try {
                    DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
                } catch (Throwable) {
                }
            }
        }

        $this->info('Dialoger blev importeret og mappet succesfuldt!');
        $this->writeStatus($statusFile, 'completed', 100, 'Dialoger blev importeret succesfuldt!');
        return 0;
    }

    private function dropTableOrView(string $identifier): void
    {
        $clean = $this->stripBackticks($identifier);
        try {
            DB::statement("DROP TABLE IF EXISTS `{$clean}`");
        } catch (Throwable) {
            DB::statement("DROP VIEW IF EXISTS `{$clean}`");
        }
    }

    private function importSqlFile(string $filePath, array $dbConfig, ?string &$error): bool
    {
        $error = null;
        $cnfFile = storage_path('app/mysql_temp_' . uniqid('', true) . '.cnf');

        try {
            $content = "[client]\n"
                . 'host="' . addslashes((string) ($dbConfig['host'] ?? '127.0.0.1')) . "\"\n"
                . 'user="' . addslashes((string) ($dbConfig['username'] ?? '')) . "\"\n"
                . 'password="' . addslashes((string) ($dbConfig['password'] ?? '')) . "\"\n"
                . 'database="' . addslashes((string) ($dbConfig['database'] ?? '')) . "\"\n";

            File::put($cnfFile, $content);

            $command = sprintf(
                'mysql --defaults-file=%s --default-character-set=utf8mb4 < %s 2>&1',
                escapeshellarg($cnfFile),
                escapeshellarg($filePath)
            );

            exec($command, $outputLines, $exitCode);

            if ($exitCode !== 0) {
                $error = 'MySQL-import fejlede: ' . implode("\n", $outputLines);
                return false;
            }

            return true;
        } finally {
            @unlink($cnfFile);
        }
    }

    private function resolveStorageFile(string $file): ?string
    {
        if ($file !== '' && str_starts_with($file, '/') && is_file($file)) {
            return $file;
        }

        $relative = ltrim($file, '/\\');
        if ($relative === '') {
            return null;
        }

        foreach ([base_path($relative), storage_path($relative), storage_path('app/' . $relative)] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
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

    private function stripBackticks(string $identifier): string
    {
        return trim($identifier, '`');
    }

    private function writeStatus(string $statusFile, string $status, int $progress, string $message): void
    {
        File::put($statusFile, json_encode([
            'status'     => $status,
            'progress'   => $progress,
            'message'    => $message,
            'updated_at' => now()->toIso8601String(),
        ]));
    }
}