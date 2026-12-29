<?php

namespace App\Livewire\Imports;

use App\Models\SystemSetting;
use App\Services\ToastService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Component;
use Throwable;

class DataImporter extends Component
{
    public string $userFile = 'users.sql';
    public string $debitorFile = 'debitors.sql';
    public string $sagerFile = 'dkgsager.sql';
    public string $kreditorFile = 'kreditorer.sql';
    public string $konsulentFile = 'konsulenter.sql';
    public string $sagsbehandlerFile = 'sagsbehandlere.sql';
    public string $dialogFile = 'dialoger.sql';
    public string $dokumenterFile = 'file_records.sql';

    public bool $isImportingSystem = false;
    public string $systemImportMessage = '';
    public int $systemImportProgress = 0;

    public string $systemFlashMessage = '';
    public string $systemFlashType = 'success';

    public ?string $importError = null;
    public array $systemImportLog = [];
    public array $syncCounts = [];

    public bool $runSynchronously = false;

    public function runSystemImport(): void
    {
        $blockers = SystemSetting::getImportBlockers();
        if (! empty($blockers)) {
            $msg = "Fuld system-import er blokeret:\n- " . implode("\n- ", $blockers);
            $this->importError = $msg;
            $this->flashImportError($msg);
            return;
        }

        if ($this->runSynchronously) {
            $this->runSystemImportSync();
            return;
        }

        $this->importError = null;
        $this->systemImportLog = [];

        $statusFile = storage_path('app/system_import_status.json');
        $bgLogFile = storage_path('logs/system_import_bg.log');
        $artisanPath = base_path('artisan');

        $phpPath = (PHP_SAPI === 'cli' || (is_string(PHP_BINARY) && is_executable(PHP_BINARY) && ! str_contains(PHP_BINARY, 'fpm')))
            ? PHP_BINARY
            : null;

        if (! $phpPath) {
            foreach (['/usr/local/bin/php', '/usr/bin/php', '/opt/alt/php83/usr/bin/php', '/opt/alt/php82/usr/bin/php'] as $candidate) {
                if (is_executable($candidate)) {
                    $phpPath = $candidate;
                    break;
                }
            }
        }

        if (! $phpPath) {
            $this->isImportingSystem = false;
            $this->importError = 'Kunne ikke finde en kørbar PHP CLI-binary på serveren.';
            $this->systemFlashType = 'error';
            $this->systemFlashMessage = $this->importError;
            return;
        }

        $runId = (string) Str::uuid();
        $startedAt = now()->toIso8601String();

        File::ensureDirectoryExists(dirname($statusFile));
        File::put($statusFile, json_encode([
            'run_id'     => $runId,
            'started_at' => $startedAt,
            'status'     => 'running',
            'progress'   => 50,
            'message'    => 'Starter import:system...',
            'updated_at' => $startedAt,
        ]));

        $this->isImportingSystem = true;
        $this->systemImportMessage = 'Starter import:system...';
        $this->systemImportProgress = 50;

        $cmd = sprintf(
            '%s %s import:system --user=%s --kreditor=%s --konsulent=%s --sagsbehandler=%s --debitor=%s --sager=%s >> %s 2>&1 &',
            escapeshellarg($phpPath),
            escapeshellarg($artisanPath),
            escapeshellarg($this->userFile),
            escapeshellarg($this->kreditorFile),
            escapeshellarg($this->konsulentFile),
            escapeshellarg($this->sagsbehandlerFile),
            escapeshellarg($this->debitorFile),
            escapeshellarg($this->sagerFile),
            escapeshellarg($bgLogFile)
        );

        exec($cmd);
    }

    public function runSystemImportSync(): void
    {
        $blockers = SystemSetting::getImportBlockers();
        if (! empty($blockers)) {
            $msg = "Fuld system-import er blokeret:\n- " . implode("\n- ", $blockers);
            $this->importError = $msg;
            $this->flashImportError($msg);
            return;
        }

        $this->importError = null;
        $this->systemImportLog = [];
        $this->isImportingSystem = true;

        try {
            $exitCode = Artisan::call('import:system', [
                '--user'          => $this->userFile,
                '--kreditor'      => $this->kreditorFile,
                '--konsulent'     => $this->konsulentFile,
                '--sagsbehandler' => $this->sagsbehandlerFile,
                '--debitor'       => $this->debitorFile,
                '--sager'         => $this->sagerFile,
            ]);

            $this->checkSystemImportStatus(allowSync: false);

            if ($exitCode !== 0 && ! $this->importError) {
                $this->flashImportError("System-import afsluttede med kode {$exitCode}.");
                return;
            }

            if ($this->importError) {
                return;
            }

            $this->syncAfterSystemImport('sync-' . now()->timestamp);
        } catch (Throwable $e) {
            $this->isImportingSystem = false;
            $this->flashImportError('Synkron system-import fejlede: ' . $e->getMessage());
        }
    }

    public function checkSystemImportStatus(bool $allowSync = true): void
    {
        $statusFile = storage_path('app/system_import_status.json');
        if (! file_exists($statusFile)) {
            return;
        }

        $data = json_decode((string) file_get_contents($statusFile), true);
        if (! is_array($data)) {
            $this->isImportingSystem = false;
            $this->importError = 'Kunne ikke læse system_import_status.json.';
            return;
        }

        $status = $data['status'] ?? 'running';
        $runKey = (string) ($data['run_id'] ?? md5((string) ($data['started_at'] ?? @filemtime($statusFile))));
        $this->systemImportMessage = $data['message'] ?? '';
        $this->systemImportProgress = (int) ($data['progress'] ?? 0);
        $this->systemImportLog = is_array($data['log'] ?? null) ? $data['log'] : [];

        $ageSeconds = time() - (int) @filemtime($statusFile);
        if ($status === 'running' && $ageSeconds > 300) {
            $bgLogFile = storage_path('logs/system_import_bg.log');
            $tail = file_exists($bgLogFile) ? trim(implode("\n", array_slice(file($bgLogFile), -15))) : '';

            $this->isImportingSystem = false;
            $this->importError = "Baggrundsimporten ser ud til at være stoppet ved {$this->systemImportProgress}% (ingen opdatering i {$ageSeconds} sek.)."
                . ($tail !== '' ? "\n\n{$tail}" : '');
            $this->systemFlashType = 'error';
            $this->systemFlashMessage = $this->importError;
            return;
        }

        if ($status === 'completed') {
            $this->isImportingSystem = false;

            $hasErrors = collect($this->systemImportLog)->contains(
                fn ($line) => is_string($line) && (str_contains($line, '❌') || str_contains($line, '⚠️'))
            );

            if ($hasErrors) {
                $this->importError = "System-import afsluttede med advarsler/fejl:\n" . implode("\n", $this->systemImportLog);
                $this->systemFlashType = 'error';
                $this->systemFlashMessage = 'System-import afsluttede med fejl – se detaljerne.';
            } else {
                $this->importError = null;
                $this->systemFlashType = 'success';
                $this->systemFlashMessage = '🎉 Komplet system-import fuldført!';

                if ($allowSync) {
                    $this->syncAfterSystemImport($runKey);
                }
            }

            $this->dispatch('$refresh');
        } elseif ($status === 'error') {
            $this->isImportingSystem = false;
            $this->importError = 'Fejl ved system-import: ' . $this->systemImportMessage
                . (! empty($this->systemImportLog) ? "\n\n" . implode("\n", $this->systemImportLog) : '');
            $this->systemFlashType = 'error';
            $this->systemFlashMessage = $this->importError;
            $this->dispatch('$refresh');
        }
    }

    public function runDropdownSync(): void
    {
        $this->importError = null;

        try {
            $exitCode = Artisan::call('import:sync-sager-relations');
            $artisanOutput = trim(Artisan::output());

            if ($exitCode !== 0 || str_contains($artisanOutput, 'Sync fejlede:')) {
                $message = $artisanOutput !== ''
                    ? $artisanOutput
                    : "Synkronisering fejlede (kode {$exitCode}).";

                $this->importError = $message;
                $this->flashImportError($message);
                return;
            }

            $parsed = $this->parseRelationSyncOutput($artisanOutput);
            $counts = [];

            $pivotMap = [
                'sager_kreditor'      => 'kreditor',
                'sager_debitor'       => 'debitor',
                'sager_konsulent'     => 'konsulent',
                'sager_sagsbehandler' => 'sagsbehandler',
                'sager_status'        => 'status',
                'sager_afslutning'    => 'afslutning',
                'sager_bemaerkning'   => 'bemaerkning',
                'sager_ktr'           => 'ktr',
                'sager_udlaeg'        => 'udlaeg',
            ];

            foreach ($pivotMap as $table => $outputKey) {
                $newCount = $parsed[$outputKey] ?? 0;
                $total = Schema::hasTable($table) ? (int) DB::table($table)->count() : 0;
                $counts[$table] = ['new' => $newCount, 'total' => $total];
            }

            $this->syncCounts = $counts;

            $summary = 'Synkronisering fuldført: ' . collect($counts)
                ->map(fn ($row, $t) => "{$t}: +{$row['new']} (total {$row['total']})")
                ->implode(' · ');

            $this->flashImportSuccess($summary);
        } catch (Throwable $e) {
            $message = 'Fejl ved synkronisering af relationer: ' . $e->getMessage();
            $this->importError = $message;
            $this->flashImportError($message);
        }
    }

    private function parseRelationSyncOutput(string $output): array
    {
        $result = [
            'kreditor'      => 0,
            'sagsbehandler' => 0,
            'konsulent'     => 0,
            'debitor'       => 0,
            'status'        => 0,
            'afslutning'    => 0,
            'bemaerkning'   => 0,
            'ktr'           => 0,
            'udlaeg'        => 0,
        ];

        foreach (array_keys($result) as $key) {
            if (preg_match('/\b' . $key . ':\s*(\d+)/i', $output, $matches)) {
                $result[$key] = (int) $matches[1];
            }
        }

        return $result;
    }

    public function getSystemImportChecklistProperty(): array
    {
        $dropdownCount = $this->safeTableCount('status')
            + $this->safeTableCount('ktr')
            + $this->safeTableCount('afslutning')
            + $this->safeTableCount('bemaerkning')
            + $this->safeTableCount('udlaeg');

        $steps = [
            ['key' => 'users',          'label' => 'Brugere',          'count' => $this->safeTableCount('users'),          'required' => true],
            ['key' => 'kreditors',      'label' => 'Kreditorer',       'count' => $this->safeTableCount('kreditors'),      'required' => true],
            ['key' => 'konsulenters',   'label' => 'Konsulenter',      'count' => $this->safeTableCount('konsulenters'),   'required' => true],
            ['key' => 'sagsbehandlers', 'label' => 'Sagsbehandlere',   'count' => $this->safeTableCount('sagsbehandlers'), 'required' => true],
            ['key' => 'debitors',       'label' => 'Debitorer',        'count' => $this->safeTableCount('debitors'),       'required' => true],
            ['key' => 'sagers',         'label' => 'Sager',            'count' => $this->safeTableCount('sagers'),         'required' => true],
            ['key' => 'dialogs',        'label' => 'Dialoger',         'count' => $this->safeTableCount('dialogs'),        'required' => false],
            ['key' => 'dokumenter',     'label' => 'Dokumenter',       'count' => $this->safeTableCount('dokumenter'),     'required' => false],
            ['key' => 'dropdowns',      'label' => 'Dropdown-tekster', 'count' => $dropdownCount,                          'required' => false],
        ];

        $missingSteps = [];

        foreach ($steps as &$step) {
            $count = (int) ($step['count'] ?? 0);
            $step['count'] = $count;
            $step['done'] = $count > 0;

            if (! $step['done']) {
                $missingSteps[] = $step;
            }
        }
        unset($step);

        $requiredSteps     = array_values(array_filter($steps, fn ($s) => (bool) ($s['required'] ?? true)));
        $requiredCompleted = count(array_filter($requiredSteps, fn ($s) => (bool) ($s['done'] ?? false)));
        $requiredTotal     = count($requiredSteps);

        $requiredMissing = array_values(array_filter($missingSteps, fn ($s) => (bool) ($s['required'] ?? true)));
        $optionalMissing = array_values(array_filter($missingSteps, fn ($s) => ! ($s['required'] ?? true)));

        $pivotTables = [
            'sager_kreditor'      => $this->safeTableCount('sager_kreditor'),
            'sager_debitor'       => $this->safeTableCount('sager_debitor'),
            'sager_konsulent'     => $this->safeTableCount('sager_konsulent'),
            'sager_sagsbehandler' => $this->safeTableCount('sager_sagsbehandler'),
            'sager_status'        => $this->safeTableCount('sager_status'),
            'sager_bemaerkning'   => $this->safeTableCount('sager_bemaerkning'),
            'sager_afslutning'    => $this->safeTableCount('sager_afslutning'),
            'sager_ktr'           => $this->safeTableCount('sager_ktr'),
            'sager_udlaeg'        => $this->safeTableCount('sager_udlaeg'),
        ];

        $missingPivots = collect($pivotTables)
            ->filter(fn ($cnt) => $cnt === 0)
            ->keys()
            ->values()
            ->all();

        $totalPivots     = count($pivotTables);
        $completedPivots = $totalPivots - count($missingPivots);

        $totalAll     = $requiredTotal + $totalPivots;
        $completedAll = $requiredCompleted + $completedPivots;
        $percentage   = $totalAll > 0 ? (int) round(($completedAll / $totalAll) * 100) : 0;

        return [
            'steps'            => $steps,
            'completed_count'  => $requiredCompleted,
            'total_count'      => $requiredTotal,
            'percentage'       => $percentage,
            'is_complete'      => ($requiredCompleted === $requiredTotal) && ($missingPivots === []),
            'missing_steps'    => $requiredMissing,
            'optional_missing' => $optionalMissing,
            'pivot_tables'     => $pivotTables,
            'missing_pivots'   => $missingPivots,
        ];
    }

    private function safeTableCount(string $table): int
    {
        try {
            return Schema::hasTable($table) ? (int) DB::table($table)->count() : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    private function dropLegacyTablesIfComplete(array $checklist): void
    {
        $stepsComplete  = ($checklist['completed_count'] ?? 0) === ($checklist['total_count'] ?? 0);
        $pivotsComplete = empty($checklist['missing_pivots'] ?? []);

        if (! ($checklist['is_complete'] ?? false) || ! $stepsComplete || ! $pivotsComplete) {
            return;
        }

        $database = DB::getDatabaseName();
        $dropped  = [];

        foreach (['Sager', 'sager', 'Sagers', 'debitor', 'Debitor'] as $candidate) {
            $exists = DB::table('information_schema.TABLES')
                ->where('TABLE_SCHEMA', $database)
                ->whereRaw('BINARY TABLE_NAME = ?', [$candidate])
                ->exists();

            if ($exists) {
                $rowCount = (int) DB::table($candidate)->count();
                Schema::dropIfExists($candidate);
                $dropped[] = "{$candidate} ({$rowCount} rækker)";
            }
        }

        if ($dropped !== []) {
            Log::info('Legacy-tabeller slettet efter 100% import og alle 9 pivot-tabeller', [
                'tables' => $dropped,
            ]);

            $msg = '🧹 Legacy-tabeller slettet (' . implode(', ', $dropped) . '), da import og alle 9 pivot-tabeller er på 100%.';
            $this->systemFlashMessage = trim(
                ($this->systemFlashMessage ? $this->systemFlashMessage . '<br>' : '') . $msg
            );
        }
    }

    private function importDialogerSync(): string
    {
        $filePath = $this->resolveStorageFile($this->dialogFile);
        if (! $filePath) {
            return "⚠️ Dialoger: Fil ikke fundet ({$this->dialogFile}) — sprunget over.";
        }

        $params = ['--file' => $filePath];
        if ($sagerFilePath = $this->resolveStorageFile($this->sagerFile)) {
            $params['--sager-file'] = $sagerFilePath;
        }

        try {
            $exitCode = Artisan::call('import:dialoger', $params);
            $output   = trim(Artisan::output());

            if ($exitCode === 0) {
                return '✅ Dialoger (synkron): Fuldført' . ($output !== '' ? " ({$output})" : '');
            }

            return "❌ Dialoger (synkron): Fejlede med kode {$exitCode}" . ($output !== '' ? " ({$output})" : '');
        } catch (Throwable $e) {
            Log::error('importDialogerSync fejlede: ' . $e->getMessage());
            return '❌ Dialoger (synkron) fejl: ' . $e->getMessage();
        }
    }

    private function importDokumenterSync(): string
    {
        $res = $this->importDokumenterWithLegacyFallback();

        if ($res['ok']) {
            return "✅ Dokumenter (synkron): {$res['inserted']} nye rækker.";
        }

        return "⚠️ Dokumenter: {$res['message']} — sprunget over.";
    }

    private function importDokumenterWithLegacyFallback(): array
    {
        if (! Schema::hasTable('dokumenter')) {
            return ['ok' => false, 'message' => 'Tabellen `dokumenter` findes ikke.'];
        }

        $createdTempFileRecords = false;
        $createdTempLegacySager = false;
        $legacySager = $this->resolveLegacySagerTable();
        $fkDisabled = false;
        $cnfFile = null;

        try {
            $hasFileRecords = Schema::hasTable('file_records') && DB::table('file_records')->count() > 0;
            if (! $hasFileRecords) {
                $fileRecordsSql = $this->resolveStorageFile($this->dokumenterFile);
                if (! $fileRecordsSql) {
                    return ['ok' => false, 'message' => "Kunne ikke finde '{$this->dokumenterFile}' i storage/."];
                }

                $this->importSqlViaMysqlClient($fileRecordsSql, $cnfFile);
                $createdTempFileRecords = true;
            }

            if (! $legacySager && Schema::hasTable('sager')) {
                $legacySager = '`sager`';
            }

            if (! $legacySager) {
                $sagerSql = $this->resolveStorageFile($this->sagerFile);
                if (! $sagerSql) {
                    return ['ok' => false, 'message' => "Legacy `sager` mangler, og '{$this->sagerFile}' blev ikke fundet."];
                }

                DB::statement('DROP TABLE IF EXISTS `sager`');
                $this->importSqlViaMysqlClient($sagerSql, $cnfFile);
                $legacySager = $this->resolveLegacySagerTable() ?? (Schema::hasTable('sager') ? '`sager`' : null);
                $createdTempLegacySager = (bool) $legacySager;
            }

            if (! $legacySager && ! Schema::hasColumn('sagers', 'pnummer')) {
                return ['ok' => false, 'message' => 'Kan ikke mappe dokumenter: legacy `sager` mangler og `sagers.pnummer` findes ikke.'];
            }

            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            $fkDisabled = true;

            if ($legacySager) {
                $inserted = DB::affectingStatement("
                    INSERT INTO dokumenter (sag_id, file_name, file_path, file_size, uploaded_date, created_at, updated_at)
                    SELECT DISTINCT
                        sagers.id AS sag_id,
                        file_records.file_name,
                        CONCAT('/storage/', file_records.file_name) AS file_path,
                        file_records.file_size,
                        file_records.uploaded_date,
                        NOW() AS created_at,
                        NOW() AS updated_at
                    FROM file_records
                    INNER JOIN {$legacySager} old_s
                        ON CONVERT(old_s.pnummer USING utf8mb4) COLLATE utf8mb4_unicode_ci
                         = CONVERT(file_records.pnummer USING utf8mb4) COLLATE utf8mb4_unicode_ci
                    INNER JOIN sagers
                        ON CONVERT(sagers.sagsnr USING utf8mb4) COLLATE utf8mb4_unicode_ci
                         = CONVERT(old_s.sagsnr USING utf8mb4) COLLATE utf8mb4_unicode_ci
                    WHERE NOT EXISTS (
                        SELECT 1
                        FROM dokumenter d
                        WHERE d.sag_id = sagers.id
                          AND CONVERT(d.file_name USING utf8mb4) COLLATE utf8mb4_unicode_ci
                             = CONVERT(file_records.file_name USING utf8mb4) COLLATE utf8mb4_unicode_ci
                    )
                ");
            } else {
                $inserted = DB::affectingStatement("
                    INSERT INTO dokumenter (sag_id, file_name, file_path, file_size, uploaded_date, created_at, updated_at)
                    SELECT DISTINCT
                        sagers.id AS sag_id,
                        file_records.file_name,
                        CONCAT('/storage/', file_records.file_name) AS file_path,
                        file_records.file_size,
                        file_records.uploaded_date,
                        NOW() AS created_at,
                        NOW() AS updated_at
                    FROM file_records
                    INNER JOIN sagers
                        ON CONVERT(sagers.pnummer USING utf8mb4) COLLATE utf8mb4_unicode_ci
                         = CONVERT(file_records.pnummer USING utf8mb4) COLLATE utf8mb4_unicode_ci
                    WHERE NOT EXISTS (
                        SELECT 1
                        FROM dokumenter d
                        WHERE d.sag_id = sagers.id
                          AND CONVERT(d.file_name USING utf8mb4) COLLATE utf8mb4_unicode_ci
                             = CONVERT(file_records.file_name USING utf8mb4) COLLATE utf8mb4_unicode_ci
                    )
                ");
            }

            return ['ok' => true, 'inserted' => (int) $inserted];
        } catch (Throwable $e) {
            Log::error('importDokumenterWithLegacyFallback fejlede: ' . $e->getMessage());
            return ['ok' => false, 'message' => $e->getMessage()];
        } finally {
            if ($createdTempLegacySager && $legacySager) {
                $name = trim($legacySager, '`');
                try {
                    DB::statement("DROP TABLE IF EXISTS `{$name}`");
                } catch (Throwable) {
                    try { DB::statement("DROP VIEW IF EXISTS `{$name}`"); } catch (Throwable) {}
                }
            }

            if ($createdTempFileRecords) {
                try { DB::statement('DROP TABLE IF EXISTS `file_records`'); } catch (Throwable) {}
            }

            if ($fkDisabled) {
                try { DB::statement('SET FOREIGN_KEY_CHECKS = 1;'); } catch (Throwable) {}
            }

            if ($cnfFile && is_file($cnfFile)) {
                @unlink($cnfFile);
            }
        }
    }

    private function importSqlViaMysqlClient(string $sqlPath, ?string &$cnfFile): void
    {
        $db = config('database.connections.' . config('database.default'));
        $cnfFile = storage_path('app/mysql_doc_' . uniqid('', true) . '.cnf');

        $content = "[client]\n"
            . 'host="' . addslashes((string) ($db['host'] ?? '127.0.0.1')) . "\"\n"
            . 'user="' . addslashes((string) ($db['username'] ?? '')) . "\"\n"
            . 'password="' . addslashes((string) ($db['password'] ?? '')) . "\"\n"
            . 'database="' . addslashes((string) ($db['database'] ?? '')) . "\"\n";

        File::put($cnfFile, $content);

        $cmd = sprintf(
            'mysql --defaults-file=%s --default-character-set=utf8mb4 < %s 2>&1',
            escapeshellarg($cnfFile),
            escapeshellarg($sqlPath)
        );

        exec($cmd, $out, $code);
        if ($code !== 0) {
            throw new \RuntimeException('MySQL-import fejlede: ' . implode("\n", $out));
        }
    }

    private function resolveStorageFile(?string $file): ?string
    {
        $relative = ltrim((string) ($file ?? ''), '/\\');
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

    private function flashImportSuccess(string $message): void
    {
        $this->systemFlashType = 'success';
        $this->systemFlashMessage = $message;
        session()->flash('success', $message);
        app(ToastService::class)->success($message);
    }

    private function flashImportError(string $message): void
    {
        $this->systemFlashType = 'error';
        $this->systemFlashMessage = $message;
        session()->flash('error', $message);
        app(ToastService::class)->error($message);
    }

    private function pruneUnlinkedDebitorsAfterSync(): string
    {
        if (! Schema::hasTable('debitors') || ! Schema::hasTable('sager_debitor')) {
            return '⚠️ Orphan-oprydning: sprunget over (debitors eller sager_debitor mangler).';
        }

        $pivotCount = (int) DB::table('sager_debitor')->count();
        if ($pivotCount === 0) {
            return '⚠️ Orphan-oprydning: sprunget over (sager_debitor er tom).';
        }

        $fkDisabled = false;
        $deleted = 0;

        try {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            $fkDisabled = true;

            do {
                $ids = DB::table('debitors as d')
                    ->leftJoin('sager_debitor as sd', 'sd.debitor_id', '=', 'd.id')
                    ->whereNull('sd.debitor_id')
                    ->orderBy('d.id')
                    ->limit(2000)
                    ->pluck('d.id');

                if ($ids->isEmpty()) {
                    break;
                }

                $batch = DB::table('debitors')
                    ->whereIn('id', $ids->all())
                    ->delete();

                $deleted += (int) $batch;
            } while ($ids->count() === 2000);
        } catch (Throwable $e) {
            Log::error('pruneUnlinkedDebitorsAfterSync fejlede: ' . $e->getMessage());
            return '❌ Orphan-oprydning fejlede: ' . $e->getMessage();
        } finally {
            if ($fkDisabled) {
                try {
                    DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
                } catch (Throwable) {
                    // Ignorér oprydningsfejl ved lukning
                }
            }
        }

        return "🧹 Orphan-oprydning: slettede {$deleted} debitorer uden kobling i sager_debitor.";
    }

    private function syncAfterSystemImport(string $runKey): void
    {
        $previousFlash = $this->systemFlashMessage;
        $previousType  = $this->systemFlashType;

        $this->systemImportProgress = 88;
        $this->systemImportMessage  = 'Importerer dialoger...';
        $dialogMsg = $this->importDialogerSync();
        $this->systemImportLog[] = $dialogMsg;

        $this->systemImportProgress = 92;
        $this->systemImportMessage  = 'Importerer dokumenter...';
        $dokMsg = $this->importDokumenterSync();
        $this->systemImportLog[] = $dokMsg;

        $lockKey = "data_importer_synced_{$runKey}";
        if (Cache::add($lockKey, true, now()->addMinutes(30))) {
            $this->systemImportProgress = 96;
            $this->systemImportMessage  = 'Synkroniserer relationer...';
            $this->runDropdownSync();
        }

        // HÉR: efter import:sync-sager-relations (runDropdownSync), før tjekliste & dropLegacyTablesIfComplete
        $pruneMsg = null;
        if (! $this->importError) {
            $this->systemImportProgress = 98;
            $this->systemImportMessage  = 'Rydder ulinkede debitorer...';
            $pruneMsg = $this->pruneUnlinkedDebitorsAfterSync();
            $this->systemImportLog[] = $pruneMsg;
        }

        $checklist = $this->getSystemImportChecklistProperty();
        $this->dropLegacyTablesIfComplete($checklist);

        $summary = session('success') ?? '';
        $parts = array_filter([$previousFlash, $dialogMsg, $dokMsg, $pruneMsg, $summary]);
        $this->systemFlashMessage = implode('<br>', array_map('e', $parts));
        $this->systemFlashType = $this->importError ? 'error' : ($previousType ?: 'success');
        $this->systemImportProgress = 100;
        $this->systemImportMessage  = 'System-import fuldført!';

        if (! $this->importError) {
            SystemSetting::markSystemImportCompleted();
        }
    }

    private function pruneUnlinkedDebitorsAfterSync(): string
    {
        if (! Schema::hasTable('debitors') || ! Schema::hasTable('sager_debitor')) {
            return '⚠️ Orphan-oprydning: sprunget over (debitors eller sager_debitor mangler).';
        }

        $pivotCount = (int) DB::table('sager_debitor')->count();
        if ($pivotCount === 0) {
            return '⚠️ Orphan-oprydning: sprunget over (sager_debitor er tom).';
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
        } catch (Throwable $e) {
            Log::error('pruneUnlinkedDebitorsAfterSync fejlede: ' . $e->getMessage());
            return '❌ Orphan-oprydning fejlede: ' . $e->getMessage();
        } finally {
            if ($fkDisabled) {
                try {
                    DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
                } catch (Throwable) {
                    // Ignorér oprydningsfejl ved lukning
                }
            }
        }

        return "🧹 Orphan-oprydning: slettede {$deleted} debitorer uden kobling i sager_debitor.";
    }

    public function render()
    {
        return view('imports.data-importer', [
            'checklist'      => $this->getSystemImportChecklistProperty(),
            'importBlockers' => SystemSetting::getImportBlockers(),
        ]);
    }
}