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
    protected $signature = 'import:system {--user=} {--kreditor=} {--konsulent=} {--sagsbehandler=} {--debitor=} {--sager=}';
    protected $description = 'Kører komplet system-import af alle SQL-filer i baggrunden';

    public function handle(): int
    {
        $statusFile = storage_path('app/system_import_status.json');
        File::ensureDirectoryExists(dirname($statusFile));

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

        // Overfør/synkronisér legacy Sager -> sagers (læser kun fra Sager, rører den aldrig)
        $this->writeStatus($statusFile, 'running', 82, 'Synkroniserer Sager til sagers...', $outputLog);
        try {
            $sagerSyncLog = $this->syncSagerFromLegacy();
            if ($sagerSyncLog !== null) {
                $outputLog[] = $sagerSyncLog;
                $this->info($sagerSyncLog);
            }
        } catch (Throwable $e) {
            $failedTasks[] = 'Sager -> sagers';
            $msg = '❌ Sager -> sagers sync fejl: ' . $e->getMessage();
            $outputLog[] = $msg;
            $this->error($msg);
            Log::error('ImportSystemCommand: Sager -> sagers sync fejlede', [
                'error' => $e->getMessage(),
            ]);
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

    private function resolveImportFile(string $optionValue): ?string
    {
        $relative = ltrim($optionValue, '/\\');
        $candidates = [
            storage_path($relative),
            storage_path('app/' . $relative),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function writeStatus(string $statusFile, string $status, int $progress, string $message, array $log = []): void
    {
        File::put($statusFile, json_encode([
            'status'     => $status,
            'progress'   => $progress,
            'message'    => $message,
            'log'        => $log,
            'updated_at' => now()->toIso8601String(),
        ], JSON_UNESCAPED_UNICODE));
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

    private function syncSagerFromLegacy(): ?string
    {
        $legacySager = $this->resolveLegacySagerTable();

        if (! $legacySager || ! Schema::hasTable('sagers')) {
            return '⚠️ Sager -> sagers sync sprunget over: legacy Sager eller sagers mangler.';
        }

        $legacyTableName = trim($legacySager, '`');
        $targetCols = Schema::getColumnListing('sagers');
        $sourceCols = Schema::hasTable($legacyTableName) ? Schema::getColumnListing($legacyTableName) : [];

        $candidates = [
            'sagsnr'           => ['sagsnr'],
            'afsluttet'        => ['afsluttet'],
            'faktureret'       => ['faktureret'],
            'betalt'           => ['betalt'],
            'fakturadato'      => ['fakturadato'],
            'modtaget'         => ['modtaget'],
            'senesterapport'   => ['senesterapport'],
            'opgivet'          => ['opgivet'],
            'fakturanr'        => ['fakturanr'],
            'hovedstol'        => ['hovedstol'],
            'renter'           => ['renter'],
            'gebyr'            => ['gebyr'],
            'ialt'             => ['ialt'],
            'startgebyr'       => ['startgebyr'],
            'restgaeld_kreditor' => ['restgaeld', 'restgaeld_kreditor'],
            'restgaeld_dkg'    => ['statistik', 'restgaeld_dkg'],
            'indbetalt'        => ['indbetalt'],
            'n_mdlydelse'      => ['n_mdlydelse'],
            'stelnr'           => ['stelnr'],
            'aktiv'            => ['aktiv'],
            'kode'             => ['kode'],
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
                    $selectExprs[] = "old_s.`{$srcCol}`";
                    if ($targetCol !== 'sagsnr') {
                        $updateExprs[] = "`{$targetCol}` = VALUES(`{$targetCol}`)";
                    }
                    break;
                }
            }
        }

        if (empty($insertCols) || ! in_array('`sagsnr`', $insertCols, true)) {
            return '⚠️ Sager -> sagers sync sprunget over: mangler sagsnr eller fælles kolonner.';
        }

        $insertCols[] = '`created_at`';
        $insertCols[] = '`updated_at`';
        $selectExprs[] = 'NOW()';
        $selectExprs[] = 'NOW()';
        $updateExprs[] = '`updated_at` = NOW()';

        $affected = DB::affectingStatement(
            'INSERT INTO `sagers` (' . implode(', ', $insertCols) . ') ' .
            'SELECT ' . implode(', ', $selectExprs) . " FROM {$legacySager} old_s " .
            "WHERE old_s.sagsnr IS NOT NULL AND old_s.sagsnr != '' " .
            'ON DUPLICATE KEY UPDATE ' . implode(', ', $updateExprs)
        );

        return "✅ Sager -> sagers sync: {$affected} rækker indsat/opdateret (kilde: {$legacySager})";
    }
    
    private function syncSagerDebitorPivot(array $failedTasks): ?string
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
            return '⚠️ sager_debitor sync sprunget over: manglende tabel eller kolonne (' . ($legacySager ?? 'Sager/sagers') . '/debitor).';
        }

        $sagerDebitorCol = DB::selectOne("SHOW COLUMNS FROM {$legacySager} LIKE 'debitorID'")
            ? 'debitorID'
            : (DB::selectOne("SHOW COLUMNS FROM {$legacySager} LIKE 'debitorid'") ? 'debitorid' : null);

        $debitorRefCol = Schema::hasColumn('debitor', 'debitorid')
            ? 'debitorid'
            : (Schema::hasColumn('debitor', 'debitorID') ? 'debitorID' : null);

        if (! $sagerDebitorCol || ! $debitorRefCol) {
            return "⚠️ sager_debitor sync sprunget over: manglende debitorid/debitorID-kolonne i {$legacySager} eller debitor.";
        }

        $staleWarning = '';
        $relevantFailures = array_intersect($failedTasks, ['Debitorer', 'Sager']);
        if (! empty($relevantFailures)) {
            $staleWarning = ' (advarsel: kørt mens ' . implode(' og ', $relevantFailures) . ' fejlede)';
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
            INNER JOIN debitor old_d
                ON old_d.`{$debitorRefCol}` = old_s.`{$sagerDebitorCol}`
            INNER JOIN debitors d
                ON d.id = old_d.`{$debitorRefCol}`
            WHERE old_s.`{$sagerDebitorCol}` IS NOT NULL
              AND old_s.`{$sagerDebitorCol}` != 0
              AND NOT EXISTS (
                  SELECT 1
                  FROM sager_debitor sd
                  WHERE sd.sag_id = s.id
                    AND sd.debitor_id = d.id
              )
        ");

        return "✅ sager_debitor sync: {$inserted} nye koblinger{$staleWarning}";
    }

    private function syncSagerRelationPivots(): string
    {
        $legacySager = $this->resolveLegacySagerTable();
        if (! $legacySager || ! Schema::hasTable('sagers') || ! Schema::hasColumn('sagers', 'sagsnr')) {
            return '⚠️ Pivot-sync sprunget over: mangler sager/sagers.';
        }

        $legacyName = trim($legacySager, '`');
        $counts = [];

        if (Schema::hasTable('sager_kreditor') && Schema::hasTable('kreditors') && Schema::hasColumn($legacyName, 'kreditorID')) {
            $kreditorCol = Schema::hasColumn('kreditors', 'lotusID') ? 'lotusID' : 'id';
            $counts['kreditor'] = DB::affectingStatement("
                INSERT INTO sager_kreditor (sag_id, kreditor_id, created_at, updated_at)
                SELECT DISTINCT s.id, k.id, NOW(), NOW()
                FROM sagers s
                INNER JOIN {$legacySager} old_s ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
                INNER JOIN kreditors k ON CAST(k.`{$kreditorCol}` AS CHAR) COLLATE utf8mb4_unicode_ci = CAST(old_s.kreditorID AS CHAR) COLLATE utf8mb4_unicode_ci
                WHERE old_s.kreditorID IS NOT NULL AND old_s.kreditorID != ''
                AND NOT EXISTS (SELECT 1 FROM sager_kreditor sk WHERE sk.sag_id = s.id AND sk.kreditor_id = k.id)
            ");
        }

        if (
            Schema::hasTable('sager_konsulent')
            && Schema::hasTable('konsulenters')
            && Schema::hasColumn('konsulenters', 'legacy_id')
            && Schema::hasColumn($legacyName, 'konsulentid')
        ) {
            $counts['konsulent'] = DB::affectingStatement("
                INSERT INTO sager_konsulent (sag_id, konsulent_id, created_at, updated_at)
                SELECT DISTINCT s.id, kn.id, NOW(), NOW()
                FROM sagers s
                INNER JOIN {$legacySager} old_s ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
                INNER JOIN konsulenters kn ON kn.legacy_id = old_s.konsulentid
                WHERE old_s.konsulentid IS NOT NULL
                AND old_s.konsulentid != 0
                AND kn.legacy_id IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM sager_konsulent skn WHERE skn.sag_id = s.id AND skn.konsulent_id = kn.id)
            ");
        }

        if (Schema::hasTable('sager_sagsbehandler') && Schema::hasTable('sagsbehandlers') && Schema::hasColumn($legacyName, 'sagsbehandler')) {
            $counts['sagsbehandler'] = DB::affectingStatement("
                INSERT INTO sager_sagsbehandler (sag_id, sagsbehandler_id, created_at, updated_at)
                SELECT DISTINCT s.id, sb.id, NOW(), NOW()
                FROM sagers s
                INNER JOIN {$legacySager} old_s ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = s.sagsnr COLLATE utf8mb4_unicode_ci
                INNER JOIN sagsbehandlers sb ON sb.id = old_s.sagsbehandler
                WHERE old_s.sagsbehandler IS NOT NULL
                AND old_s.sagsbehandler != 0
                AND NOT EXISTS (SELECT 1 FROM sager_sagsbehandler ssb WHERE ssb.sag_id = s.id AND ssb.sagsbehandler_id = sb.id)
            ");
        }

        return '✅ Pivot-sync: ' . json_encode($counts);
    }
}