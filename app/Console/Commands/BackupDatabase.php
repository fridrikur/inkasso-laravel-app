<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class BackupDatabase extends Command
{
    protected $signature = 'db:backup';
    protected $description = 'Skaber en hurtig lokal SQL-dump af databasen i storage/app/backups';

    public function handle(): int
    {
        $this->info('📦 Starter database-backup...');

        $config = config('database.connections.mysql');
        $backupDir = storage_path('app/backups');

        if (! File::exists($backupDir)) {
            File::makeDirectory($backupDir, 0755, true);
        }

        $filename = 'db_backup_' . date('Y-m-d_H-i-s') . '.sql';
        $filePath = $backupDir . DIRECTORY_SEPARATOR . $filename;
        $errFile = $backupDir . DIRECTORY_SEPARATOR . '.mysqldump_' . uniqid('', true) . '.err';

        $env = ! empty($config['password'])
            ? 'MYSQL_PWD=' . escapeshellarg((string) $config['password']) . ' '
            : '';

        $command = sprintf(
            '%smysqldump --single-transaction --quick --no-tablespaces --add-drop-table --routines --triggers --events --default-character-set=utf8mb4 -u%s -h%s -P%s %s > %s 2>%s',
            $env,
            escapeshellarg((string) $config['username']),
            escapeshellarg((string) $config['host']),
            escapeshellarg((string) ($config['port'] ?? 3306)),
            escapeshellarg((string) $config['database']),
            escapeshellarg($filePath),
            escapeshellarg($errFile)
        );

        $returnVar = null;
        $output = [];
        exec($command, $output, $returnVar);

        $stderr = File::exists($errFile) ? trim((string) File::get($errFile)) : '';
        if (File::exists($errFile)) {
            File::delete($errFile);
        }

        if ($returnVar === 0 && File::exists($filePath) && File::size($filePath) > 0) {
            $this->info('✅ Backup gennemført!');
            $this->line("📍 Fil gemt i: <fg=yellow>storage/app/backups/{$filename}</>");
            return self::SUCCESS;
        }

        if (File::exists($filePath)) {
            File::delete($filePath);
        }

        Log::error('db:backup fejlede', [
            'exit_code' => $returnVar,
            'stderr' => $stderr,
            'stdout' => implode("\n", $output),
            'file' => $filename,
        ]);

        $this->error('❌ Der opstod en fejl ved udførelse af mysqldump. Tjek om mysqldump er installeret og se storage/logs/laravel.log.');
        return self::FAILURE;
    }
}