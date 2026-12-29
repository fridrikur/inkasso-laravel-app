<?php

namespace App\Console\Commands;

use Database\Seeders\DropdownDataSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ImportSystemCommand extends Command
{
    protected $signature = 'import:system
        {--user=}
        {--kreditor=}
        {--konsulent=}
        {--sagsbehandler=}
        {--debitor=}
        {--sager=}';

    protected $description = 'Kører komplet system-import uden dobbelt sager-sync eller automatisk sletning af dublerede sagsnumre';

    public function handle(): int
    {
        $statusFile = storage_path('app/system_import_status.json');
        File::ensureDirectoryExists(dirname($statusFile));

        $blockers = \App\Models\SystemSetting::getImportBlockers();

        if ($blockers !== []) {
            $message = "Fuld system-import er blokeret:\n- " . implode("\n- ", $blockers);
            $this->error($message);
            $this->writeStatus($statusFile, 'error', 0, $message, [
                '❌ ' . implode(' | ', $blockers),
            ]);

            return self::FAILURE;
        }
        
        $this->writeStatus($statusFile, 'running', 5, 'Starter system-import...');

        $tasks = [
            'Kreditorer'     => ['cmd' => 'import:kreditorer',     'opt' => $this->option('kreditor')],
            'Brugere'        => ['cmd' => 'import:users',         'opt' => $this->option('user')],
            'Konsulenter'    => ['cmd' => 'import:konsulenter',   'opt' => $this->option('konsulent')],
            'Sagsbehandlere' => ['cmd' => 'import:sagsbehandlere', 'opt' => $this->option('sagsbehandler')],
            'Debitorer'      => ['cmd' => 'import:debitorer',      'opt' => $this->option('debitor')],
            'Sager'          => ['cmd' => 'import:sager',          'opt' => $this->option('sager')],
        ];

        $outputLog = [];
        $failedTasks = [];
        $total = count($tasks);
        $current = 0;

        foreach ($tasks as $name => $task) {
            $current++;
            $progress = 5 + (int) (($current / $total) * 75);
            $optionValue = trim((string) ($task['opt'] ?? ''));

            if ($optionValue === '') {
                continue;
            }

            $filePath = $this->resolveImportFile($optionValue);
            $this->writeStatus($statusFile, 'running', $progress, "Importerer {$name}...", $outputLog);

            if (! $filePath) {
                $msg = "⚠️ {$name}: Fil ikke fundet i storage/ eller storage/app/ ({$optionValue})";
                $outputLog[] = $msg;
                $this->warn($msg);
                Log::warning('ImportSystemCommand: Fil ikke fundet', [
                    'task'   => $name,
                    'option' => $optionValue,
                ]);
                $failedTasks[] = $name;
                continue;
            }

            try {
                $exitCode = Artisan::call($task['cmd'], ['file' => $filePath]);
                $artisanOutput = trim(Artisan::output());

                if ($exitCode === 0) {
                    $outputLog[] = "✅ {$name}: Fuldført ({$optionValue})";
                    $this->info("{$name}: Fuldført");
                } else {
                    $failedTasks[] = $name;
                    $msg = "❌ {$name}: Fejlede med kode {$exitCode}";
                    $outputLog[] = $msg;
                    $this->error($msg);
                    Log::error('ImportSystemCommand: Underkommando fejlede', [
                        'task'      => $name,
                        'cmd'       => $task['cmd'],
                        'exit_code' => $exitCode,
                        'output'    => $artisanOutput,
                    ]);
                }
            } catch (Throwable $e) {
                $failedTasks[] = $name;
                $msg = "❌ {$name} exception: " . $e->getMessage();
                $outputLog[] = $msg;
                $this->error("Fejl i {$name}: " . $e->getMessage());
                $this->line($e->getTraceAsString());
                Log::error('ImportSystemCommand: Exception i underkommando', [
                    'task'  => $name,
                    'cmd'   => $task['cmd'],
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Idempotent sync af sager_debitor via legacy Sager og debitor-referencen (debitorid -> debitors.id)
        $this->writeStatus($statusFile, 'running', 85, 'Synkroniserer sager_debitor...', $outputLog);
        try {
            $syncLog = $this->syncSagerDebitorPivot($failedTasks);
            if ($syncLog !== null) {
                $outputLog[] = $syncLog;
                $this->info($syncLog);
            }
        } catch (Throwable $e) {
            $failedTasks[] = 'sager_debitor';
            $msg = '❌ sager_debitor sync fejl: ' . $e->getMessage();
            $outputLog[] = $msg;
            $this->error($msg);
            Log::error('ImportSystemCommand: sager_debitor sync fejlede', [
                'error' => $e->getMessage(),
            ]);
        }

        // Dropdown seeder
        $this->writeStatus($statusFile, 'running', 92, 'Kører dropdown seeder...', $outputLog);
        try {
            (new DropdownDataSeeder())->run();
            $outputLog[] = '✅ Dropdown data: Fuldført';
        } catch (Throwable $e) {
            $failedTasks[] = 'Dropdown data';
            $msg = '❌ Dropdown data fejl: ' . $e->getMessage();
            $outputLog[] = $msg;
            Log::error('System import Dropdown seeder fejl: ' . $e->getMessage());
        }

        if (! empty($failedTasks)) {
            $this->writeStatus(
                $statusFile,
                'error',
                100,
                'System-import afsluttede med fejl eller advarsler (' . implode(', ', array_unique($failedTasks)) . ').',
                $outputLog
            );

            return 1;
        }

        $this->writeStatus(
            $statusFile,
            'completed',
            100,
            'System-import fuldført succesfuldt!',
            $outputLog
        );

        return 0;
    }

    private function resolveImportFile(string $file): ?string
    {
        $relative = ltrim($file, '/\\');
        if ($relative === '') {
            return null;
        }

        foreach ([storage_path($relative), storage_path('app/' . $relative)] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function writeStatus(string $statusFile, string $status, int $progress, string $message, array $log = []): void
    {
        $existing = [];
        if (is_file($statusFile)) {
            $decoded = json_decode((string) file_get_contents($statusFile), true);
            if (is_array($decoded)) {
                $existing = $decoded;
            }
        }

        File::put($statusFile, json_encode(array_merge($existing, [
            'status'     => $status,
            'progress'   => $progress,
            'message'    => $message,
            'log'        => $log,
            'updated_at' => now()->toIso8601String(),
        ])));
    }

    private function syncSagerDebitorPivot(): ?string
    {
        $legacySager = $this->resolveLegacySagerTable();

        if (
            ! $legacySager
            || ! Schema::hasTable('sagers')
            || ! Schema::hasTable('debitors')
            || ! Schema::hasTable('sager_debitor')
            || ! Schema::hasColumn('sagers', 'sagsnr')
        ) {
            return '⚠️ sager_debitor sync sprunget over (manglende tabel eller kolonne).';
        }

        $legacySagerName = $this->stripBackticks($legacySager);
        $sagerDebitorCol = Schema::hasColumn($legacySagerName, 'debitorID')
            ? 'debitorID'
            : (Schema::hasColumn($legacySagerName, 'debitorid') ? 'debitorid' : null);

        if (! $sagerDebitorCol) {
            return '⚠️ sager_debitor sync sprunget over (ingen debitorid/debitorID i legacy sager).';
        }

        // Foretræk en eksplicit legacy-referencekolonne på debitors; fald kun tilbage til id hvis ingen findes
        $targetMatchCol = collect([
            'legacy_id',
            'debitorid',
            'debitorID',
            'old_id',
            'external_id',
            'ekstern_id',
        ])->first(fn (string $col): bool => Schema::hasColumn('debitors', $col));

        $hasLegacyDebitorTable = Schema::hasTable('debitor');
        $refCol = null;

        if ($hasLegacyDebitorTable) {
            $refCol = Schema::hasColumn('debitor', 'debitorid')
                ? 'debitorid'
                : (Schema::hasColumn('debitor', 'debitorID') ? 'debitorID' : null);
        }

        if ($targetMatchCol !== null) {
            $joinSql = "INNER JOIN debitors d ON d.`{$targetMatchCol}` = old_s.`{$sagerDebitorCol}`";
        } elseif ($hasLegacyDebitorTable && $refCol !== null) {
            $joinSql = "INNER JOIN debitor old_d ON old_d.`{$refCol}` = old_s.`{$sagerDebitorCol}`\n                INNER JOIN debitors d ON d.id = old_d.`{$refCol}`";
        } else {
            return '⚠️ sager_debitor sync sprunget over (intet match-felt på debitors og ingen debitor-tabel).';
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
                ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
            {$joinSql}
            WHERE old_s.`{$sagerDebitorCol}` IS NOT NULL
              AND old_s.`{$sagerDebitorCol}` != 0
              AND NOT EXISTS (
                  SELECT 1
                  FROM sager_debitor sd
                  WHERE sd.sag_id = s.id
                    AND sd.debitor_id = d.id
              )
        ");

        $matchedBy = $targetMatchCol ? "debitors.{$targetMatchCol}" : "debitor.{$refCol} -> debitors.id";

        return "✅ sager_debitor sync: {$inserted} nye koblinger (match: {$matchedBy}).";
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
}