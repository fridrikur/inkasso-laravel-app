<?php

namespace App\Livewire\Imports;

use App\Models\ImportTemplate;
use App\Models\KreditorSagsImportSetting;
use App\Models\Sager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

class DataImporter extends Component
{
    use WithFileUploads;

    public string $userFile = 'users.sql';
    public string $debitorFile = 'debitors.sql';
    public string $sagerFile = 'dkgsager.sql';
    public string $kreditorFile = 'kreditorer.sql';
    public string $konsulentFile = 'konsulenter.sql';
    public string $sagsbehandlerFile = 'sagsbehandlere.sql';
    public string $dialogFile = 'dialoger.sql';
    public string $dokumenterFile = 'file_records.sql';

    public string $importType = 'sager';
    public $file;
    public array $sourceColumns = [];
    public array $previewRows = [];
    public array $targetFields = [];
    public array $mapping = [
        'sagsnr'             => 'sagsnr',
        'afsluttet'          => 'afsluttet',
        'faktureret'         => 'faktureret',
        'betalt'             => 'betalt',
        'fakturadato'        => 'fakturadato',
        'modtaget'           => 'modtaget',
        'senesterapport'     => 'senesterapport',
        'opgivet'            => 'opgivet',
        'fakturanr'          => 'fakturanr',
        'hovedstol'          => 'hovedstol',
        'renter'             => 'renter',
        'gebyr'              => 'gebyr',
        'ialt'               => 'ialt',
        'startgebyr'         => 'startgebyr',
        'restgaeld_dkg'      => 'statistik',
        'indbetalt'          => 'indbetalt',
        'n_mdlydelse'        => 'n_mdlydelse',
        'stelnr'             => 'stelnr',
        'aktiv'              => 'aktiv',
        'kode'               => 'kode',
        'restgaeld_kreditor' => 'restgaeld',
        'kreditor_id'        => 'kreditorID',
        'debitor_id'         => 'debitorid',
        'token_id'           => 'pnummer',
        'status_id'          => 'status',
        'sagsbehandler_id'   => 'sagsbehandler',
        'konsulent_id'       => 'konsulentid',
        'ktr_id'             => 'ktr',
        'afslutning_id'      => 'afleveret',
        'udlaeg_id'          => 'finanseringstypeID',
        'bemaerkning_id'     => 'bemaerkning',
    ];

    public ?int $selectedTemplateId = null;
    public string $templateName = '';
    public int $step = 1;
    public $importTemplateFile;
    public string $importNotes = '';

    public bool $mappingApproved = false;

    public bool $isImportingSystem = false;
    public string $systemImportMessage = '';
    public int $systemImportProgress = 0;

    public string $systemFlashMessage = '';
    public string $systemFlashType = 'success';

    public bool $showConfirmModal = false;

    public ?string $importError = null;
    public array $systemImportLog = [];
    public array $syncCounts = [];

    public bool $runSynchronously = false;

    public function mount(): void
    {
        $this->loadTargetFields();
    }

    public function confirmImport(): void
    {
        $this->showConfirmModal = true;
    }

    public function updatedImportType(): void
    {
        $this->loadTargetFields();
        $this->mapping = [];
    }

    public function loadTargetFields(): void
    {
        $exclude = ['id', 'created_at', 'updated_at', 'deleted_at', 'user_id'];

        if ($this->importType === 'sager') {
            try {
                $fields = Sager::visibleFields();
            } catch (Throwable) {
                $fields = [];
            }

            if (empty($fields)) {
                $fields = Schema::getColumnListing('sagers');
            }

            $targetArray = collect($fields)
                ->reject(fn ($field) => in_array($field, $exclude, true))
                ->mapWithKeys(fn ($field) => [
                    $field => method_exists(Sager::class, 'alias')
                        ? Sager::alias($field)
                        : ucfirst(str_replace('_', ' ', $field)),
                ])
                ->toArray();

            $targetArray['kreditor_id']      = 'Kreditor (Lotus ID)';
            $targetArray['debitor_id']       = 'Debitor (ID)';
            $targetArray['token_id']         = 'Tokens (ID)';
            $targetArray['status_id']        = 'Status (Forkortelse, f.eks. I, D, S)';
            $targetArray['sagsbehandler_id'] = 'Sagsbehandler (ID)';
            $targetArray['konsulent_id']     = 'Konsulent (ID)';
            $targetArray['ktr_id']           = 'KTR (Forkortelse, f.eks. K, E, L)';
            $targetArray['afslutning_id']    = 'Afslutning (Forkortelse, f.eks. b, a, o)';
            $targetArray['udlaeg_id']        = 'Udlæg (ID)';
            $targetArray['bemaerkning_id']   = 'Bemærkning (Forkortelse, f.eks. I, M, D)';

            $this->targetFields = $targetArray;
        } else {
            $table = match ($this->importType) {
                'kreditorer' => 'kreditors',
                'debitorer'  => 'debitors',
                default      => 'kreditors',
            };

            $columns = Schema::hasTable($table) ? Schema::getColumnListing($table) : [];

            $this->targetFields = collect($columns)
                ->reject(fn ($field) => in_array($field, $exclude, true))
                ->mapWithKeys(fn ($field) => [$field => ucfirst(str_replace('_', ' ', $field))])
                ->toArray();
        }

        $this->sourceColumns = [
            'id', 'sagsnr', 'kreditorID', 'debitorid', 'afsluttet', 'faktureret',
            'betalt', 'sagsbehandler', 'hovedstol', 'renter', 'gebyr', 'ialt',
            'fakturadato', 'fakturanr', 'modtaget', 'startgebyr', 'restgaeld',
            'afdragsordning', 'boligkode', 'lejemaal', 'kode', 'konsulentid',
            'statistik', 'senesterapport', 'indbetalt', 'finanseringstypeID',
            'aktiv', 'afleveret', 'pnummer', 'mdlydelse', 'ktr', 'stelnr',
            'bogholderi', 'historik', 'klient_info', 'restance_info', 'opgivet',
            'n_mdlydelse', 'fuldmagt', 'aktivt', 'lukket', 'status', 'bemaerkning',
        ];

        if (empty($this->mapping)) {
            foreach ($this->targetFields as $targetKey => $label) {
                if (in_array($targetKey, $this->sourceColumns, true)) {
                    $this->mapping[$targetKey] = $targetKey;
                    continue;
                }

                $cleanTarget = str_replace('_id', 'id', $targetKey);
                foreach ($this->sourceColumns as $sourceCol) {
                    if (strtolower($cleanTarget) === strtolower($sourceCol)) {
                        $this->mapping[$targetKey] = $sourceCol;
                        break;
                    }
                }
            }
        }

        $this->mappingApproved = false;
    }

    public function updatedFile(): void
    {
        $this->validate([
            'file' => 'required|mimes:csv,txt|max:10240',
        ]);

        $path = $this->file->getRealPath();
        $stream = fopen($path, 'r');

        if (! $stream) {
            session()->flash('error', 'Kunne ikke åbne filen.');
            return;
        }

        $firstLine = fgets($stream);
        rewind($stream);

        $delimiter = str_contains((string) $firstLine, ';') ? ';' : ',';
        $header = fgetcsv($stream, 0, $delimiter);

        $preview = [];
        $count = 0;
        while (($row = fgetcsv($stream, 0, $delimiter)) !== false && $count < 3) {
            if (! empty(array_filter($row))) {
                $preview[] = $row;
                $count++;
            }
        }
        fclose($stream);

        $this->sourceColumns = $header ? array_filter(array_map('trim', $header)) : [];
        $this->previewRows = $preview;

        if (! empty($this->sourceColumns)) {
            if (empty($this->mapping)) {
                foreach ($this->targetFields as $fieldKey => $fieldLabel) {
                    foreach ($this->sourceColumns as $sourceCol) {
                        if (mb_strtolower(trim($sourceCol)) === mb_strtolower(trim($fieldKey))) {
                            $this->mapping[$fieldKey] = $sourceCol;
                        }
                    }
                }
            }
            $this->step = 2;
        } else {
            session()->flash('error', 'Kunne ikke læse kolonner fra filen.');
        }
    }

    public function loadTemplate(): void
    {
        if (! $this->selectedTemplateId) {
            return;
        }

        $template = ImportTemplate::find($this->selectedTemplateId);
        if ($template) {
            $this->mapping = $template->mapping;
            $this->importType = $template->import_type;
            $this->loadTargetFields();
            $this->mappingApproved = true;

            session()->flash('success', "Skabelon '{$template->name}' blev indlæst og godkendt.");
        }
    }

    public function saveTemplate(): void
    {
        $this->validate([
            'templateName' => 'required|string|max:255',
        ]);

        ImportTemplate::create([
            'user_id'     => auth()->id(),
            'name'        => $this->templateName,
            'import_type' => $this->importType,
            'mapping'     => $this->mapping,
        ]);

        session()->flash('success', 'Import-skabelon blev gemt!');
        $this->templateName = '';
    }

    public function deleteTemplate($id): void
    {
        ImportTemplate::where('id', $id)->where('user_id', auth()->id())->delete();
        session()->flash('success', 'Skabelonen blev slettet.');
    }

    public function updateTemplate($id, $newName): void
    {
        $template = ImportTemplate::where('id', $id)->where('user_id', auth()->id())->first();
        if ($template) {
            $template->update(['name' => $newName]);
            session()->flash('success', 'Skabelonen blev opdateret.');
        }
    }

    public function executeImport(): void
    {
        if ($this->importType === 'kreditorer') {
            $this->runKreditorerImport();
            return;
        }

        if ($this->importType === 'debitorer') {
            $this->runDebitorerImport();
            return;
        }

        $this->runSagerImport();
    }

    public function exportTemplate($id)
    {
        $template = ImportTemplate::where('id', $id)->where('user_id', auth()->id())->first();
        if (! $template) {
            return null;
        }

        $data = ['name' => $template->name, 'import_type' => $template->import_type, 'mapping' => $template->mapping];
        $filename = Str::slug($template->name) . '-template.json';

        return response()->streamDownload(
            fn () => print(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)),
            $filename
        );
    }

    public function importTemplate(): void
    {
        $this->validate(['importTemplateFile' => 'required|file|mimes:json,txt|max:2048']);

        try {
            $content = file_get_contents($this->importTemplateFile->getRealPath());
            $data = json_decode((string) $content, true);

            if (! isset($data['name'], $data['import_type'], $data['mapping'])) {
                session()->flash('error', 'Ugyldig skabelon-fil format.');
                return;
            }

            ImportTemplate::create([
                'user_id'     => auth()->id(),
                'name'        => $data['name'] . ' (Importeret)',
                'import_type' => $data['import_type'],
                'mapping'     => $data['mapping'],
            ]);

            $this->importTemplateFile = null;
            session()->flash('success', 'Skabelon importeret fra JSON!');
        } catch (Throwable $e) {
            session()->flash('error', 'Fejl: ' . $e->getMessage());
        }
    }

    public function generateNotes(): void
    {
        $activeMapping = array_filter($this->mapping);
        $this->importNotes = "Import-konfiguration for '{$this->importType}':\nParrede kolonner: " . count($activeMapping);
    }

    public function approveMapping(): void
    {
        $this->validate([
            'mapping' => 'required|array',
        ]);

        if (empty(array_filter($this->mapping))) {
            session()->flash('error', 'Du skal mindst parre én kolonne, før du kan godkende mappingen.');
            return;
        }

        $this->mappingApproved = true;
        session()->flash('success', 'Mapping er godkendt! Du kan nu fortsætte til import.');
    }

    public function resetMappingApproval(): void
    {
        $this->mappingApproved = false;
    }

    public function runSystemImport(): void
    {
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

    public function runDialogImportDirectly(): void
    {
        $this->showConfirmModal = false;
        set_time_limit(120);

        $filePath = $this->resolveStorageFile($this->dialogFile);
        if (! $filePath) {
            session()->flash('error', "Kunne ikke finde dialog-filen '{$this->dialogFile}'.");
            return;
        }

        try {
            $params = ['--file' => $filePath];
            if ($sagerFilePath = $this->resolveStorageFile($this->sagerFile)) {
                $params['--sager-file'] = $sagerFilePath;
            }

            $exitCode = Artisan::call('import:dialoger', $params);

            if ($exitCode === 0) {
                session()->flash('success', '🎉 Dialoger blev importeret succesfuldt!');
            } else {
                $output = trim(Artisan::output());
                session()->flash('error', 'Fejl under import af dialoger.' . ($output !== '' ? " ({$output})" : ''));
            }
        } catch (Throwable $e) {
            session()->flash('error', 'Databasefejl under import: ' . $e->getMessage());
        }
    }

    public function runDokumenterImport(): void
{
    set_time_limit(120);
    $res = $this->importDokumenterWithLegacyFallback();

    if ($res['ok']) {
        session()->flash('success', "🎉 Dokumenter importeret succesfuldt! {$res['inserted']} nye rækker tilføjet.");
    } else {
        session()->flash('error', 'Fejl ved import af dokumenter: ' . $res['message']);
    }
}


    public function runKreditorerImport(): void
    {
        set_time_limit(120);

        $filePath = $this->resolveStorageFile($this->kreditorFile);
        if (! $filePath) {
            $msg = "Kunne ikke finde filen '{$this->kreditorFile}' i storage-mappen.";
            Log::warning('runKreditorerImport: Fil ikke fundet', ['kreditorFile' => $this->kreditorFile]);
            $this->flashImportError($msg);
            return;
        }

        $fkDisabled = false;

        try {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            $fkDisabled = true;

            $sql = (string) file_get_contents($filePath);
            DB::unprepared($sql);

            if (! Schema::hasTable('kreditors')) {
                Schema::create('kreditors', function (Blueprint $table) {
                    $table->id();
                    $table->string('navn')->nullable();
                    $table->string('lotusID')->nullable()->unique();
                    $table->softDeletes();
                    $table->timestamps();
                });
            }

            if (Schema::hasTable('kreditor') && Schema::hasTable('kreditors')) {
                if (! Schema::hasColumn('kreditors', 'created_at')) {
                    Schema::table('kreditors', function (Blueprint $table) {
                        $table->timestamp('created_at')->nullable();
                        $table->timestamp('updated_at')->nullable();
                    });
                }

                foreach (DB::table('kreditor')->get() as $row) {
                    $navn = trim((string) ($row->firmanavn ?? ''));
                    $lotusId = isset($row->kreditorID) && trim((string) $row->kreditorID) !== ''
                        ? trim((string) $row->kreditorID)
                        : null;

                    if ($navn === '' && $lotusId === null) {
                        continue;
                    }

                    $existing = $lotusId !== null
                        ? DB::table('kreditors')->where('lotusID', $lotusId)->first()
                        : null;

                    if (! $existing && $navn !== '') {
                        $existing = DB::table('kreditors')->where('navn', $navn)->first();
                    }

                    if ($existing) {
                        DB::table('kreditors')->where('id', $existing->id)->update([
                            'navn'       => $navn !== '' ? $navn : $existing->navn,
                            'lotusID'    => $lotusId ?? $existing->lotusID,
                            'updated_at' => now(),
                        ]);
                    } else {
                        $newId = DB::table('kreditors')->insertGetId([
                            'navn'       => $navn,
                            'lotusID'    => $lotusId,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);

                        KreditorSagsImportSetting::setEnabled((int) $newId, false);
                    }
                }
            }

            $count = Schema::hasTable('kreditors') ? DB::table('kreditors')->count() : 0;
            $successMsg = "🎉 Kreditorer importeret fra {$this->kreditorFile} ({$count} kreditorer i kreditors-tabellen).";
            $this->flashImportSuccess($successMsg);
        } catch (Throwable $e) {
            Log::error('runKreditorerImport fejlede: ' . $e->getMessage(), ['file' => $filePath]);
            $this->flashImportError('Fejl ved import af kreditorer: ' . $e->getMessage());
        } finally {
            if ($fkDisabled) {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            }
        }
    }

    public function runKonsulenterImport(): void
    {
        set_time_limit(120);

        $filePath = $this->resolveStorageFile($this->konsulentFile);
        if (! $filePath) {
            $msg = "Kunne ikke finde filen '{$this->konsulentFile}' i storage-mappen.";
            Log::warning('runKonsulenterImport: Fil ikke fundet', ['konsulentFile' => $this->konsulentFile]);
            $this->flashImportError($msg);
            return;
        }

        try {
            $exitCode = Artisan::call('import:konsulenter', ['file' => $filePath]);
            $output = trim(Artisan::output());

            if ($exitCode === 0) {
                $msg = "🎉 Konsulenter importeret fra {$this->konsulentFile}." . ($output !== '' ? " ({$output})" : '');
                $this->flashImportSuccess($msg);
            } else {
                $this->flashImportError("Fejl ved import af konsulenter (kode {$exitCode}). " . $output);
            }
        } catch (Throwable $e) {
            Log::error('runKonsulenterImport fejlede: ' . $e->getMessage(), ['file' => $filePath]);
            $this->flashImportError('Fejl ved import af konsulenter: ' . $e->getMessage());
        }
    }

    public function runSagsbehandlereImport(): void
    {
        set_time_limit(120);

        $filePath = $this->resolveStorageFile($this->sagsbehandlerFile);
        if (! $filePath) {
            $msg = "Kunne ikke finde filen '{$this->sagsbehandlerFile}' i storage-mappen.";
            Log::warning('runSagsbehandlereImport: Fil ikke fundet', ['sagsbehandlerFile' => $this->sagsbehandlerFile]);
            $this->flashImportError($msg);
            return;
        }

        try {
            $exitCode = Artisan::call('import:sagsbehandlere', ['file' => $filePath]);
            $output = trim(Artisan::output());

            if ($exitCode === 0) {
                $msg = "🎉 Sagsbehandlere importeret fra {$this->sagsbehandlerFile}." . ($output !== '' ? " ({$output})" : '');
                $this->flashImportSuccess($msg);
            } else {
                $this->flashImportError("Fejl ved import af sagsbehandlere (kode {$exitCode}). " . $output);
            }
        } catch (Throwable $e) {
            Log::error('runSagsbehandlereImport fejlede: ' . $e->getMessage(), ['file' => $filePath]);
            $this->flashImportError('Fejl ved import af sagsbehandlere: ' . $e->getMessage());
        }
    }

    public function runDebitorerImport(): void
    {
        set_time_limit(120);

        $filePath = $this->resolveStorageFile($this->debitorFile);
        if (! $filePath) {
            $msg = "Kunne ikke finde filen '{$this->debitorFile}' i storage-mappen.";
            Log::warning('runDebitorerImport: Fil ikke fundet', ['debitorFile' => $this->debitorFile]);
            $this->flashImportError($msg);
            return;
        }

        $fkDisabled = false;
        $importedRows = 0;

        try {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            $fkDisabled = true;

            $sql = file_get_contents($filePath);
            if ($sql === false || trim($sql) === '') {
                throw new \RuntimeException("SQL-filen '{$filePath}' er tom eller ulæselig.");
            }

            DB::unprepared($sql);

            if (Schema::hasTable('debitor') && Schema::hasTable('debitors')) {
                $targetCols = Schema::getColumnListing('debitors');
                $hasLegacyDebitorId = Schema::hasColumn('debitor', 'debitorid');
                $now = now();

                DB::table('debitor')
                    ->orderBy(Schema::hasColumn('debitor', 'id') ? 'id' : DB::raw('1'))
                    ->chunk(500, function ($rows) use ($targetCols, $hasLegacyDebitorId, $now, &$importedRows) {
                        foreach ($rows as $row) {
                            $rowArr = (array) $row;
                            $payload = array_intersect_key($rowArr, array_flip($targetCols));

                            if (empty($payload['id']) && $hasLegacyDebitorId && ! empty($rowArr['debitorid'])) {
                                $payload['id'] = (int) $rowArr['debitorid'];
                            }

                            if (in_array('created_at', $targetCols, true) && empty($payload['created_at'])) {
                                $payload['created_at'] = $now;
                            }
                            if (in_array('updated_at', $targetCols, true)) {
                                $payload['updated_at'] = $now;
                            }

                            if (! empty($payload['id'])) {
                                DB::table('debitors')->updateOrInsert(['id' => (int) $payload['id']], $payload);
                                $importedRows++;
                            } elseif (! empty($payload)) {
                                DB::table('debitors')->insert($payload);
                                $importedRows++;
                            }
                        }
                    });
            }

            if (Schema::hasTable('debitors') && Schema::hasColumn('debitors', 'created_at')) {
                DB::table('debitors')->whereNull('created_at')->update([
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $count = Schema::hasTable('debitors') ? DB::table('debitors')->count() : 0;
            $successMsg = "🎉 Debitorer importeret fra {$this->debitorFile} ({$importedRows} rækker behandlet, {$count} i debitors).";
            $this->flashImportSuccess($successMsg);
        } catch (Throwable $e) {
            Log::error('runDebitorerImport fejlede: ' . $e->getMessage(), ['file' => $filePath]);
            $this->flashImportError('Fejl ved import af debitorer: ' . $e->getMessage());
        } finally {
            if ($fkDisabled) {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            }
        }
    }

    public function runSagerImport(): void
    {
        if (! $this->file || empty($this->mapping)) {
            session()->flash('error', 'Du skal vælge en fil og parre mindst ét felt før du kan importere.');
            return;
        }

        try {
            $absolutePath = $this->file->getRealPath();
            $stream = fopen($absolutePath, 'r');
            if (! $stream) {
                session()->flash('error', 'Kunne ikke åbne den uploadede fil.');
                return;
            }

            $firstLine = fgets($stream);
            rewind($stream);
            $delimiter = str_contains((string) $firstLine, ';') ? ';' : ',';

            $header = fgetcsv($stream, 0, $delimiter);
            $header = $header ? array_map('trim', $header) : [];

            $relationRules = [
                'kreditor_id'      => ['table' => 'sager_kreditor',      'lookup_table' => 'kreditors',      'lookup_col' => 'lotusID',     'foreign_key' => 'kreditor_id'],
                'debitor_id'       => ['table' => 'sager_debitor',       'lookup_table' => 'debitors',       'lookup_col' => 'id',          'foreign_key' => 'debitor_id'],
                'status_id'        => ['table' => 'sager_status',        'lookup_table' => 'status',         'lookup_col' => 'forkortelse', 'foreign_key' => 'status_id'],
                'bemaerkning_id'   => ['table' => 'sager_bemaerkning',   'lookup_table' => 'bemaerkning',    'lookup_col' => 'forkortelse', 'foreign_key' => 'bemaerkning_id'],
                'afslutning_id'    => ['table' => 'sager_afslutning',    'lookup_table' => 'afslutning',     'lookup_col' => 'forkortelse', 'foreign_key' => 'afslutning_id'],
                'ktr_id'           => ['table' => 'sager_ktr',           'lookup_table' => 'ktr',            'lookup_col' => 'forkortelse', 'foreign_key' => 'ktr_id'],
                'sagsbehandler_id' => ['table' => 'sager_sagsbehandler', 'lookup_table' => 'sagsbehandlers', 'lookup_col' => 'id',          'foreign_key' => 'sagsbehandler_id'],
                'konsulent_id'     => ['table' => 'sager_konsulent',     'lookup_table' => 'konsulenters',   'lookup_col' => 'id',          'foreign_key' => 'konsulent_id'],
            ];

            $importedCount = 0;
            $globalErrors = [];
            $rowNumber = 1;
            $lookupCache = [];

            DB::transaction(function () use ($stream, $delimiter, $header, $relationRules, &$importedCount, &$globalErrors, &$rowNumber, &$lookupCache) {
                while (($row = fgetcsv($stream, 0, $delimiter)) !== false) {
                    $rowNumber++;
                    if (empty(array_filter($row))) {
                        continue;
                    }

                    $dataToInsert = [];
                    $resolvedRelations = [];
                    $rowHasError = false;
                    $rowErrors = [];

                    foreach ($this->mapping as $targetField => $sourceColumnName) {
                        if (empty($sourceColumnName)) {
                            continue;
                        }

                        $sourceIndex = array_search($sourceColumnName, $header, true);
                        if ($sourceIndex !== false && isset($row[$sourceIndex])) {
                            $value = trim((string) $row[$sourceIndex]);
                            if ($value === '' || $targetField === 'token_id') {
                                continue;
                            }

                            if (isset($relationRules[$targetField])) {
                                $rule = $relationRules[$targetField];
                                $cacheKey = "{$rule['lookup_table']}_{$rule['lookup_col']}_{$value}";

                                if (! array_key_exists($cacheKey, $lookupCache)) {
                                    $lookupCache[$cacheKey] = DB::table($rule['lookup_table'])
                                        ->where($rule['lookup_col'], $value)
                                        ->first();
                                }

                                $relatedRecord = $lookupCache[$cacheKey];
                                if (! $relatedRecord) {
                                    $rowErrors[] = "Række {$rowNumber}: Kunne ikke finde match i '{$rule['lookup_table']}' for værdien '{$value}'.";
                                    $rowHasError = true;
                                    continue;
                                }

                                if ($targetField === 'kreditor_id') {
                                    $allowedCacheKey = "kreditor_import_allowed_{$relatedRecord->id}";
                                    if (! array_key_exists($allowedCacheKey, $lookupCache)) {
                                        $lookupCache[$allowedCacheKey] = KreditorSagsImportSetting::isEnabledFor((int) $relatedRecord->id);
                                    }

                                    if (! $lookupCache[$allowedCacheKey]) {
                                        $rowErrors[] = "Række {$rowNumber}: Sagsimport er blokeret for kreditor (Lotus ID '{$value}').";
                                        $rowHasError = true;
                                        continue;
                                    }
                                }

                                $resolvedRelations[$targetField] = [
                                    'table'       => $rule['table'],
                                    'foreign_key' => $rule['foreign_key'],
                                    'id'          => $relatedRecord->id,
                                ];
                            } else {
                                $dataToInsert[$targetField] = $value;
                            }
                        }
                    }

                    if ($rowHasError) {
                        if (count($globalErrors) < 10) {
                            $globalErrors = array_merge($globalErrors, $rowErrors);
                        }
                        continue;
                    }

                    $now = now();
                    $sagId = DB::table('sagers')->insertGetId(array_merge($dataToInsert, [
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]));

                    foreach ($resolvedRelations as $rel) {
                        $pivotPayload = [
                            'sag_id'            => $sagId,
                            $rel['foreign_key'] => $rel['id'],
                            'created_at'        => $now,
                        ];
                        if (Schema::hasColumn($rel['table'], 'updated_at')) {
                            $pivotPayload['updated_at'] = $now;
                        }
                        DB::table($rel['table'])->insertOrIgnore($pivotPayload);
                    }

                    $importedCount++;
                }
            });

            fclose($stream);

            if (! empty($globalErrors)) {
                session()->flash('error', 'Import gennemført med fejl:<br>' . implode('<br>', $globalErrors));
                if ($importedCount > 0) {
                    $this->step = 3;
                }
                return;
            }

            if ($importedCount > 0) {
                $this->step = 3;
                session()->flash('success', "Succes! {$importedCount} sager blev importeret.");
            } else {
                session()->flash('error', 'Ingen data blev importeret.');
            }
        } catch (Throwable $e) {
            session()->flash('error', 'Databasefejl under import: ' . $e->getMessage());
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

    public function runSystemImportSync(): void
    {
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

        $checklist = $this->getSystemImportChecklistProperty();
        $this->dropLegacyTablesIfComplete($checklist);

        $summary = session('success') ?? '';
        $parts = array_filter([$previousFlash, $dialogMsg, $dokMsg, $summary]);
        $this->systemFlashMessage = implode('<br>', array_map('e', $parts));
        $this->systemFlashType = $this->importError ? 'error' : ($previousType ?: 'success');
        $this->systemImportProgress = 100;
        $this->systemImportMessage  = 'System-import fuldført!';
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

    private function flashImportSuccess(string $message): void
    {
        $this->systemFlashType = 'success';
        $this->systemFlashMessage = $message;
        session()->flash('success', $message);
        app(\App\Services\ToastService::class)->success($message);
    }

    private function flashImportError(string $message): void
    {
        $this->systemFlashType = 'error';
        $this->systemFlashMessage = $message;
        session()->flash('error', $message);
        app(\App\Services\ToastService::class)->error($message);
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

    public function getSystemImportChecklistProperty(): array
    {
        $steps = [
            [
                'key'      => 'users',
                'label'    => 'Brugere',
                'tab'      => 'system-import',
                'count'    => $this->safeTableCount('users'),
                'required' => true,
            ],
            [
                'key'      => 'kreditors',
                'label'    => 'Kreditorer',
                'tab'      => 'kreditorer',
                'count'    => $this->safeTableCount('kreditors'),
                'required' => true,
            ],
            [
                'key'      => 'konsulenters',
                'label'    => 'Konsulenter',
                'tab'      => 'konsulenter',
                'count'    => $this->safeTableCount('konsulenters'),
                'required' => true,
            ],
            [
                'key'      => 'sagsbehandlers',
                'label'    => 'Sagsbehandlere',
                'tab'      => 'sagsbehandlere',
                'count'    => $this->safeTableCount('sagsbehandlers'),
                'required' => true,
            ],
            [
                'key'      => 'debitors',
                'label'    => 'Debitorer',
                'tab'      => 'debitorer',
                'count'    => $this->safeTableCount('debitors'),
                'required' => true,
            ],
            [
                'key'      => 'sagers',
                'label'    => 'Sager',
                'tab'      => 'csv-import',
                'count'    => $this->safeTableCount('sagers'),
                'required' => true,
            ],
        ];

        $completedSteps = [];
        $missingSteps   = [];

        foreach ($steps as &$step) {
            $count = (int) ($step['count'] ?? 0);
            $step['count'] = $count;
            $step['done'] = $count > 0;

            if ($step['done']) {
                $completedSteps[] = $step;
            } else {
                $missingSteps[] = $step;
            }
        }
        unset($step);

        $total      = count($steps);
        $completed  = count($completedSteps);
        $percentage = $total > 0 ? (int) round(($completed / $total) * 100) : 0;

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

        $totalAll     = $total + $totalPivots;
        $completedAll = $completed + $completedPivots;
        $percentage   = $totalAll > 0 ? (int) round(($completedAll / $totalAll) * 100) : 0;

        return [
            'steps'            => $steps,
            'completed_count'  => $completed,
            'total_count'      => $total,
            'percentage'       => $percentage,
            'is_complete'      => ($completed === $total) && ($missingPivots === []),
            'missing_steps'    => $missingSteps,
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

        $legacyCandidates = [
            'Sager', 'sager', 'Sagers',
            'debitor', 'Debitor',
        ];

        foreach ($legacyCandidates as $candidate) {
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
        if (! Schema::hasTable('file_records') || ! Schema::hasTable('dokumenter')) {
            return '⚠️ Dokumenter: `file_records` eller `dokumenter` mangler — sprunget over.';
        }

        $legacySager = $this->resolveLegacySagerTable();
        $fkDisabled = false;

        try {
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
                        AND d.file_name = file_records.file_name
                    )
                ");
            } elseif (Schema::hasColumn('sagers', 'pnummer')) {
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
                        ON sagers.pnummer COLLATE utf8mb4_unicode_ci = file_records.pnummer COLLATE utf8mb4_unicode_ci
                    WHERE NOT EXISTS (
                        SELECT 1
                        FROM dokumenter d
                        WHERE d.sag_id = sagers.id
                          AND d.file_name = file_records.file_name
                    )
                ");
            } else {
                return '⚠️ Dokumenter: Legacy `sager` mangler og `sagers.pnummer` findes ikke — sprunget over.';
            }

            return "✅ Dokumenter (synkron): {$inserted} nye rækker.";
        } catch (Throwable $e) {
            Log::error('importDokumenterSync fejlede: ' . $e->getMessage());
            return '❌ Dokumenter (synkron) fejl: ' . $e->getMessage();
        } finally {
            if ($fkDisabled) {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            }
        }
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
            // 1. Indlæs file_records.sql hvis tabellen mangler eller er tom
            $hasFileRecords = Schema::hasTable('file_records') && DB::table('file_records')->count() > 0;
            if (! $hasFileRecords) {
                $fileRecordsSql = $this->resolveStorageFile($this->dokumenterFile);
                if (! $fileRecordsSql) {
                    return ['ok' => false, 'message' => "Kunne ikke finde '{$this->dokumenterFile}' i storage/."];
                }

                $this->importSqlViaMysqlClient($fileRecordsSql, $cnfFile);
                $createdTempFileRecords = true;
            }

            // 2. Indlæs dkgsager.sql midlertidigt hvis legacy sager mangler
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
                        ON old_s.pnummer COLLATE utf8mb4_unicode_ci = file_records.pnummer COLLATE utf8mb4_unicode_ci
                    INNER JOIN sagers
                        ON sagers.sagsnr COLLATE utf8mb4_unicode_ci = old_s.sagsnr COLLATE utf8mb4_unicode_ci
                    WHERE NOT EXISTS (
                        SELECT 1
                        FROM dokumenter d
                        WHERE d.sag_id = sagers.id
                        AND d.file_name = file_records.file_name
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
                        ON sagers.pnummer COLLATE utf8mb4_unicode_ci = file_records.pnummer COLLATE utf8mb4_unicode_ci
                    WHERE NOT EXISTS (
                        SELECT 1
                        FROM dokumenter d
                        WHERE d.sag_id = sagers.id
                        AND d.file_name = file_records.file_name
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

    public function render()
    {
        return view('imports.data-importer', [
            'templates' => ImportTemplate::where('import_type', $this->importType)->get(),
            'checklist' => $this->getSystemImportChecklistProperty(),
        ]);
    }
}