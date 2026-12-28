<?php

namespace App\Livewire;

use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Livewire\Component;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupManager extends Component
{
    public bool $showRestoreModal = false;
    public ?string $selectedBackupForRestore = null;
    public ?string $restoreError = null;

    // Slette-modal state
    public bool $showDeleteModal = false;
    public ?string $selectedBackupForDelete = null;
    public ?string $deleteError = null;

    // Statistik-state efter fuldført restore
    public bool $showStatsModal = false;
    public ?array $restoreStats = null;

    public function runBackup(): void
    {
        try {
            Artisan::call('db:backup');
            $this->dispatch('toast', message: 'Ny database-backup blev oprettet!', type: 'success', icon: 'check');
        } catch (\Throwable $e) {
            Log::error('BackupManager::runBackup fejl: ' . $e->getMessage());
            $this->dispatch('toast', message: 'Fejl under backup: ' . $e->getMessage(), type: 'error', icon: 'error');
        }
    }

    public function confirmRestore(string $filename): void
    {
        $this->selectedBackupForRestore = basename($filename);
        $this->restoreError = null;
        $this->showRestoreModal = true;
    }

    public function cancelRestore(): void
    {
        $this->showRestoreModal = false;
        $this->selectedBackupForRestore = null;
        $this->restoreError = null;
    }

    public function confirmDelete(string $filename): void
    {
        $this->selectedBackupForDelete = basename($filename);
        $this->deleteError = null;
        $this->showDeleteModal = true;
    }

    public function cancelDelete(): void
    {
        $this->showDeleteModal = false;
        $this->selectedBackupForDelete = null;
        $this->deleteError = null;
    }

    public function restoreBackup(): void
    {
        if (! $this->selectedBackupForRestore) {
            return;
        }

        $this->restoreError = null;
        $safeFilename = basename($this->selectedBackupForRestore);
        $filePath = storage_path('app/backups/' . $safeFilename);

        if (! File::exists($filePath)) {
            $this->restoreError = 'Backupfilen blev ikke fundet: ' . $safeFilename;
            $this->dispatch('toast', message: $this->restoreError, type: 'error', icon: 'error');
            return;
        }

        $startTime = microtime(true);

        try {
            $config = config('database.connections.mysql');
            $env = ! empty($config['password'])
                ? 'MYSQL_PWD=' . escapeshellarg((string) $config['password']) . ' '
                : '';

            $command = sprintf(
                '%smysql -u%s -h%s -P%s %s < %s 2>&1',
                $env,
                escapeshellarg((string) $config['username']),
                escapeshellarg((string) $config['host']),
                escapeshellarg((string) ($config['port'] ?? 3306)),
                escapeshellarg((string) $config['database']),
                escapeshellarg($filePath)
            );

            $returnVar = null;
            $output = [];
            exec($command, $output, $returnVar);

            $executionTime = round(microtime(true) - $startTime, 2);

            if ($returnVar !== 0) {
                $details = trim(implode("\n", $output));

                Log::error('BackupManager::restoreBackup fejl via mysql CLI', [
                    'file' => $safeFilename,
                    'exit_code' => $returnVar,
                    'output' => $details,
                ]);

                $this->restoreError = "Fejl under importen via mysql CLI (exit {$returnVar})"
                    . ($details !== '' ? ": {$details}" : '. Tjek storage/logs/laravel.log.');

                $this->dispatch('toast', message: 'Fejl under importen via mysql CLI.', type: 'error', icon: 'error');
                return;
            }

            // Ryd cache så dashboard-stats og field-settings passer med den gendannede database
            Artisan::call('cache:clear');

            // Beregn statistik ud fra den nyligt importerede database
            $tables = DB::select('SHOW TABLES');
            $dbName = $config['database'];
            $tableColumnName = "Tables_in_{$dbName}";

            $totalRows = 0;
            $tableDetails = [];

            foreach ($tables as $tableObj) {
                $tableName = $tableObj->$tableColumnName ?? current((array) $tableObj);
                $rowCount = DB::table($tableName)->count();
                $totalRows += $rowCount;
                $tableDetails[] = [
                    'name' => $tableName,
                    'rows' => $rowCount,
                ];
            }

            $fileSize = File::size($filePath);

            // Gem statistik til visning i modal
            $this->restoreStats = [
                'filename' => $safeFilename,
                'file_size' => $this->formatSize($fileSize),
                'execution_time' => $executionTime . ' sek.',
                'table_count' => count($tables),
                'total_rows' => number_format($totalRows, 0, ',', '.'),
                'tables' => $tableDetails,
            ];

            $this->showRestoreModal = false;
            $this->selectedBackupForRestore = null;
            $this->restoreError = null;
            $this->showStatsModal = true;

            $this->dispatch(
                'toast',
                message: "Databasen blev gendannet! ({$totalRows} rækker importeret over " . count($tables) . ' tabeller)',
                type: 'success',
                icon: 'check'
            );
        } catch (\Throwable $e) {
            Log::error('BackupManager::restoreBackup exception: ' . $e->getMessage());
            $this->restoreError = 'Fejl ved gendannelse: ' . $e->getMessage();
            $this->dispatch('toast', message: $this->restoreError, type: 'error', icon: 'error');
        }
    }

    public function closeStatsModal(): void
    {
        $this->showStatsModal = false;
        $this->restoreStats = null;
    }

    public function downloadBackup(string $filename): ?BinaryFileResponse
    {
        $filePath = storage_path('app/backups/' . basename($filename));

        if (File::exists($filePath)) {
            return response()->download($filePath);
        }

        $this->dispatch('toast', message: 'Filen kunne ikke findes.', type: 'error', icon: 'error');
        return null;
    }

    public function deleteBackup(?string $filename = null): void
    {
        $target = $filename ?? $this->selectedBackupForDelete;

        if (! $target) {
            return;
        }

        $this->deleteError = null;
        $safeFilename = basename($target);
        $filePath = storage_path('app/backups/' . $safeFilename);

        if (! File::exists($filePath)) {
            $this->deleteError = 'Kunne ikke finde filen der skulle slettes: ' . $safeFilename;
            $this->dispatch('toast', message: $this->deleteError, type: 'error', icon: 'error');
            return;
        }

        try {
            File::delete($filePath);
            $this->showDeleteModal = false;
            $this->selectedBackupForDelete = null;
            $this->deleteError = null;
            $this->dispatch('toast', message: 'Backupfilen blev slettet.', type: 'success', icon: 'check');
        } catch (\Throwable $e) {
            Log::error('BackupManager::deleteBackup fejl: ' . $e->getMessage());
            $this->deleteError = 'Fejl ved sletning: ' . $e->getMessage();
            $this->dispatch('toast', message: $this->deleteError, type: 'error', icon: 'error');
        }
    }

    public function getBackupsProperty(): array
    {
        $directory = storage_path('app/backups');

        if (! File::exists($directory)) {
            return [];
        }

        $files = File::files($directory);
        $backups = [];

        foreach ($files as $file) {
            if ($file->getExtension() === 'sql') {
                $backups[] = [
                    'name' => $file->getFilename(),
                    'size' => $this->formatSize($file->getSize()),
                    'raw_size' => $file->getSize(),
                    'created_at' => Carbon::createFromTimestamp($file->getMTime()),
                ];
            }
        }

        usort($backups, fn ($a, $b) => $b['created_at']->timestamp <=> $a['created_at']->timestamp);

        return $backups;
    }

    private function formatSize(int $bytes): string
    {
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2, ',', '.') . ' GB';
        } elseif ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
        } elseif ($bytes >= 1024) {
            return number_format($bytes / 1024, 2, ',', '.') . ' KB';
        }

        return $bytes . ' bytes';
    }

    public function render()
    {
        return view('livewire.backup-manager', [
            'backups' => $this->backups,
        ]);
    }
}