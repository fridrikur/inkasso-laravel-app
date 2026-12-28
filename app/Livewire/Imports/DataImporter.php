<?php

namespace App\Livewire\Imports;

use App\Models\ImportTemplate;
use App\Models\KreditorSagsImportSetting;
use App\Models\Sager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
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

        File::ensureDirectoryExists(dirname($statusFile));
        File::put($statusFile, json_encode([
            'status'     => 'running',
            'progress'   => 50,
            'message'    => 'Starter import:system...',
            'updated_at' => now()->toIso8601String(),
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

            $this->checkSystemImportStatus();

            if ($exitCode !== 0 && ! $this->importError) {
                $this->flashImportError("System-import afsluttede med kode {$exitCode}.");
            }
        } catch (Throwable $e) {
            $this->isImportingSystem = false;
            $this->flashImportError('Synkron system-import fejlede: ' . $e->getMessage());
        }
    }

    public function checkSystemImportStatus(): void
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
            $exitCode = Artisan::call('import:dialoger', ['--file' => $filePath]);

            if ($exitCode === 0) {
                session()->flash('success', '🎉 Dialoger blev importeret succesfuldt!');
            } else {
                session()->flash('error', 'Fejl under import af dialoger.');
            }
        } catch (Throwable $e) {
            session()->flash('error', 'Databasefejl under import: ' . $e->getMessage());
        }
    }

    public function runDokumenterImport(): void
    {
        set_time_limit(120);
        $fkDisabled = false;

        try {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            $fkDisabled = true;

            $legacySager = $this->resolveLegacySagerTable() ?? '`sager`';

            DB::statement("
                INSERT INTO dokumenter (sag_id, file_name, file_path, file_size, uploaded_date, created_at, updated_at)
                SELECT
                    sagers.id AS sag_id,
                    file_records.file_name,
                    CONCAT('/storage/', file_records.file_name) AS file_path,
                    file_records.file_size,
                    file_records.uploaded_date,
                    NOW() AS created_at,
                    NOW() AS updated_at
                FROM file_records
                JOIN {$legacySager} old_s ON old_s.pnummer = file_records.pnummer
                JOIN sagers ON sagers.sagsnr COLLATE utf8mb4_unicode_ci = old_s.sagsnr COLLATE utf8mb4_unicode_ci
            ");

            session()->flash('success', '🎉 Dokumenter importeret succesfuldt! Rækker tilføjet.');
        } catch (Throwable $e) {
            session()->flash('error', 'Fejl ved import af dokumenter: ' . $e->getMessage());
        } finally {
            if ($fkDisabled) {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            }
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

    public function render()
    {
        return view('imports.data-importer', [
            'templates' => ImportTemplate::where('import_type', $this->importType)->get(),
        ]);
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

    public function runDropdownSync(): void
    {
        set_time_limit(120);
        $fkDisabled = false;

        try {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            $fkDisabled = true;

            $pivotTablesWithId = [
                'sager_ktr'           => 'ktr_id',
                'sager_status'        => 'status_id',
                'sager_bemaerkning'   => 'bemaerkning_id',
                'sager_afslutning'    => 'afslutning_id',
                'sager_udlaeg'        => 'udlaeg_id',
                'sager_kreditor'      => 'kreditor_id',
                'sager_konsulent'     => 'konsulent_id',
                'sager_sagsbehandler' => 'sagsbehandler_id',
            ];

            foreach ($pivotTablesWithId as $table => $fkCol) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'id')) {
                    DB::statement("DELETE t1 FROM {$table} t1 JOIN {$table} t2 WHERE t1.id > t2.id AND t1.sag_id = t2.sag_id AND t1.{$fkCol} = t2.{$fkCol}");
                }
            }

            if (Schema::hasTable('sager_debitor') && Schema::hasColumn('sager_debitor', 'id')) {
                DB::statement('DELETE t1 FROM sager_debitor t1 JOIN sager_debitor t2 WHERE t1.id > t2.id AND t1.sag_id = t2.sag_id AND t1.debitor_id = t2.debitor_id');
            }

            $legacySager = $this->resolveLegacySagerTable();
            $legacyName = $legacySager ? trim($legacySager, '`') : null;

            $inserted = [
                'sager_debitor'       => 0,
                'sager_kreditor'      => 0,
                'sager_konsulent'     => 0,
                'sager_sagsbehandler' => 0,
            ];

            $sagerDebitorCol = null;
            if ($legacySager) {
                $sagerDebitorCol = DB::selectOne("SHOW COLUMNS FROM {$legacySager} LIKE 'debitorID'")
                    ? 'debitorID'
                    : (DB::selectOne("SHOW COLUMNS FROM {$legacySager} LIKE 'debitorid'") ? 'debitorid' : null);
            }

            $debitorRefCol = Schema::hasTable('debitor')
                ? (Schema::hasColumn('debitor', 'debitorid') ? 'debitorid' : (Schema::hasColumn('debitor', 'debitorID') ? 'debitorID' : null))
                : null;

            if (
                $legacySager
                && $sagerDebitorCol
                && $debitorRefCol
                && Schema::hasTable('sagers')
                && Schema::hasTable('debitors')
                && Schema::hasTable('sager_debitor')
                && Schema::hasColumn('sagers', 'sagsnr')
            ) {
                $inserted['sager_debitor'] = DB::affectingStatement("
                    INSERT INTO sager_debitor (sag_id, debitor_id, created_at, updated_at)
                    SELECT DISTINCT
                        sagers.id,
                        debitors.id,
                        NOW(),
                        NOW()
                    FROM sagers
                    JOIN {$legacySager} old_s
                        ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                    JOIN debitor
                        ON debitor.`{$debitorRefCol}` = old_s.`{$sagerDebitorCol}`
                    JOIN debitors
                        ON debitors.id = debitor.`{$debitorRefCol}`
                    WHERE old_s.`{$sagerDebitorCol}` IS NOT NULL
                      AND old_s.`{$sagerDebitorCol}` != 0
                      AND NOT EXISTS (
                          SELECT 1
                          FROM sager_debitor sd
                          WHERE sd.sag_id = sagers.id
                            AND sd.debitor_id = debitors.id
                      )
                ");
            }

            if ($legacySager && $legacyName) {
                if (Schema::hasTable('sager_kreditor') && Schema::hasTable('kreditors') && Schema::hasColumn($legacyName, 'kreditorID')) {
                    $kreditorCol = Schema::hasColumn('kreditors', 'lotusID') ? 'lotusID' : 'id';
                    $inserted['sager_kreditor'] = DB::affectingStatement("
                        INSERT INTO sager_kreditor (sag_id, kreditor_id, created_at, updated_at)
                        SELECT DISTINCT sagers.id, kreditors.id, NOW(), NOW()
                        FROM sagers
                        JOIN {$legacySager} old_s ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                        JOIN kreditors ON CAST(kreditors.`{$kreditorCol}` AS CHAR) COLLATE utf8mb4_unicode_ci = CAST(old_s.kreditorID AS CHAR) COLLATE utf8mb4_unicode_ci
                        WHERE old_s.kreditorID IS NOT NULL AND old_s.kreditorID != ''
                          AND NOT EXISTS (SELECT 1 FROM sager_kreditor WHERE sager_kreditor.sag_id = sagers.id AND sager_kreditor.kreditor_id = kreditors.id)
                    ");
                }

                if (Schema::hasTable('sager_konsulent') && Schema::hasTable('konsulenters') && Schema::hasColumn($legacyName, 'konsulentid')) {
                    $inserted['sager_konsulent'] = DB::affectingStatement("
                        INSERT INTO sager_konsulent (sag_id, konsulent_id, created_at, updated_at)
                        SELECT DISTINCT sagers.id, konsulenters.id, NOW(), NOW()
                        FROM sagers
                        JOIN {$legacySager} old_s ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                        JOIN konsulenters ON konsulenters.id = old_s.konsulentid
                        WHERE old_s.konsulentid IS NOT NULL AND old_s.konsulentid != 0
                          AND NOT EXISTS (SELECT 1 FROM sager_konsulent WHERE sager_konsulent.sag_id = sagers.id AND sager_konsulent.konsulent_id = konsulenters.id)
                    ");
                }

                if (Schema::hasTable('sager_sagsbehandler') && Schema::hasTable('sagsbehandlers') && Schema::hasColumn($legacyName, 'sagsbehandler')) {
                    $inserted['sager_sagsbehandler'] = DB::affectingStatement("
                        INSERT INTO sager_sagsbehandler (sag_id, sagsbehandler_id, created_at, updated_at)
                        SELECT DISTINCT sagers.id, sagsbehandlers.id, NOW(), NOW()
                        FROM sagers
                        JOIN {$legacySager} old_s ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                        JOIN sagsbehandlers ON sagsbehandlers.id = old_s.sagsbehandler
                        WHERE old_s.sagsbehandler IS NOT NULL AND old_s.sagsbehandler != 0
                          AND NOT EXISTS (SELECT 1 FROM sager_sagsbehandler WHERE sager_sagsbehandler.sag_id = sagers.id AND sager_sagsbehandler.sagsbehandler_id = sagsbehandlers.id)
                    ");
                }

                DB::statement("
                    INSERT INTO sager_ktr (sag_id, ktr_id, created_at, updated_at)
                    SELECT DISTINCT sagers.id, ktr.id, NOW(), NOW()
                    FROM sagers
                    JOIN {$legacySager} old_s ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                    JOIN ktr ON ktr.forkortelse COLLATE utf8mb4_unicode_ci = old_s.ktr COLLATE utf8mb4_unicode_ci
                    WHERE old_s.ktr IS NOT NULL AND old_s.ktr != ''
                    AND NOT EXISTS (SELECT 1 FROM sager_ktr WHERE sager_ktr.sag_id = sagers.id AND sager_ktr.ktr_id = ktr.id)
                ");

                DB::statement("
                    INSERT INTO sager_status (sag_id, status_id, created_at)
                    SELECT DISTINCT sagers.id, status.id, NOW()
                    FROM sagers
                    JOIN {$legacySager} old_s ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                    JOIN status ON status.forkortelse COLLATE utf8mb4_unicode_ci = old_s.status COLLATE utf8mb4_unicode_ci
                    WHERE old_s.status IS NOT NULL AND old_s.status != ''
                    AND NOT EXISTS (SELECT 1 FROM sager_status WHERE sager_status.sag_id = sagers.id AND sager_status.status_id = status.id)
                ");

                DB::statement("
                    INSERT INTO sager_bemaerkning (sag_id, bemaerkning_id, created_at)
                    SELECT DISTINCT sagers.id, bemaerkning.id, NOW()
                    FROM sagers
                    JOIN {$legacySager} old_s ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                    JOIN bemaerkning ON bemaerkning.forkortelse COLLATE utf8mb4_unicode_ci = old_s.bemaerkning COLLATE utf8mb4_unicode_ci
                    WHERE old_s.bemaerkning IS NOT NULL AND old_s.bemaerkning != ''
                    AND NOT EXISTS (SELECT 1 FROM sager_bemaerkning WHERE sager_bemaerkning.sag_id = sagers.id AND sager_bemaerkning.bemaerkning_id = bemaerkning.id)
                ");

                DB::statement("
                    INSERT INTO sager_afslutning (sag_id, afslutning_id, created_at)
                    SELECT DISTINCT sagers.id, afslutning.id, NOW()
                    FROM sagers
                    JOIN {$legacySager} old_s ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                    JOIN afslutning ON afslutning.forkortelse COLLATE utf8mb4_unicode_ci = old_s.afleveret COLLATE utf8mb4_unicode_ci
                    WHERE old_s.afleveret IS NOT NULL AND old_s.afleveret != ''
                    AND NOT EXISTS (SELECT 1 FROM sager_afslutning WHERE sager_afslutning.sag_id = sagers.id AND sager_afslutning.afslutning_id = afslutning.id)
                ");

                DB::statement("
                    INSERT INTO sager_udlaeg (sag_id, udlaeg_id, created_at)
                    SELECT DISTINCT sagers.id, udlaeg.id, NOW()
                    FROM sagers
                    JOIN {$legacySager} old_s ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                    JOIN udlaeg ON udlaeg.id = old_s.finanseringstypeID
                    WHERE old_s.finanseringstypeID IS NOT NULL AND old_s.finanseringstypeID != ''
                    AND NOT EXISTS (SELECT 1 FROM sager_udlaeg WHERE sager_udlaeg.sag_id = sagers.id AND sager_udlaeg.udlaeg_id = udlaeg.id)
                ");
            }

            $this->syncCounts = [
                'sager_debitor' => [
                    'new'   => $inserted['sager_debitor'],
                    'total' => Schema::hasTable('sager_debitor') ? DB::table('sager_debitor')->count() : 0,
                ],
                'sager_kreditor' => [
                    'new'   => $inserted['sager_kreditor'],
                    'total' => Schema::hasTable('sager_kreditor') ? DB::table('sager_kreditor')->count() : 0,
                ],
                'sager_konsulent' => [
                    'new'   => $inserted['sager_konsulent'],
                    'total' => Schema::hasTable('sager_konsulent') ? DB::table('sager_konsulent')->count() : 0,
                ],
                'sager_sagsbehandler' => [
                    'new'   => $inserted['sager_sagsbehandler'],
                    'total' => Schema::hasTable('sager_sagsbehandler') ? DB::table('sager_sagsbehandler')->count() : 0,
                ],
            ];

            $note = $legacySager ? " (kilde: {$legacySager})" : ' (ingen Sager/sager-tabel fundet til pivot-sync)';
            session()->flash(
                'success',
                "🎉 Dubletter blev ryddet op, og relationer blev synkroniseret ({$inserted['sager_debitor']} nye debitor-koblinger){$note}."
            );
        } catch (Throwable $e) {
            session()->flash('error', 'Fejl ved synkronisering: ' . $e->getMessage());
        } finally {
            if ($fkDisabled) {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            }
        }
    }

    private function syncSagerRelationPivots(string $legacySager): array
    {
        $legacyName = trim($legacySager, '`');
        $counts = [
            'sager_kreditor'      => 0,
            'sager_konsulent'     => 0,
            'sager_sagsbehandler' => 0,
        ];

        if (! Schema::hasTable('sagers') || ! Schema::hasColumn('sagers', 'sagsnr')) {
            return $counts;
        }

        // 1. Kreditorer (typisk kreditorID -> kreditors.lotusID)
        if (Schema::hasTable('sager_kreditor') && Schema::hasTable('kreditors') && Schema::hasColumn($legacyName, 'kreditorID')) {
            $lookupCol = Schema::hasColumn('kreditors', 'lotusID') ? 'lotusID' : 'id';

            $counts['sager_kreditor'] = DB::affectingStatement("
                INSERT INTO sager_kreditor (sag_id, kreditor_id, created_at, updated_at)
                SELECT DISTINCT
                    sagers.id,
                    kreditors.id,
                    NOW(),
                    NOW()
                FROM sagers
                INNER JOIN {$legacySager} old_s
                    ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                INNER JOIN kreditors
                    ON CAST(kreditors.`{$lookupCol}` AS CHAR) COLLATE utf8mb4_unicode_ci
                     = CAST(old_s.kreditorID AS CHAR) COLLATE utf8mb4_unicode_ci
                WHERE old_s.kreditorID IS NOT NULL
                  AND TRIM(CAST(old_s.kreditorID AS CHAR)) != ''
                  AND NOT EXISTS (
                      SELECT 1
                      FROM sager_kreditor sk
                      WHERE sk.sag_id = sagers.id
                        AND sk.kreditor_id = kreditors.id
                  )
            ");
        }

        // 2. Konsulenter (konsulentid -> konsulenters.id)
        if (Schema::hasTable('sager_konsulent') && Schema::hasTable('konsulenters') && Schema::hasColumn($legacyName, 'konsulentid')) {
            $counts['sager_konsulent'] = DB::affectingStatement("
                INSERT INTO sager_konsulent (sag_id, konsulent_id, created_at, updated_at)
                SELECT DISTINCT
                    sagers.id,
                    konsulenters.id,
                    NOW(),
                    NOW()
                FROM sagers
                INNER JOIN {$legacySager} old_s
                    ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                INNER JOIN konsulenters
                    ON konsulenters.id = old_s.konsulentid
                WHERE old_s.konsulentid IS NOT NULL
                  AND old_s.konsulentid != 0
                  AND NOT EXISTS (
                      SELECT 1
                      FROM sager_konsulent skn
                      WHERE skn.sag_id = sagers.id
                        AND skn.konsulent_id = konsulenters.id
                  )
            ");
        }

        // 3. Sagsbehandlere (sagsbehandler -> sagsbehandlers.id)
        if (Schema::hasTable('sager_sagsbehandler') && Schema::hasTable('sagsbehandlers') && Schema::hasColumn($legacyName, 'sagsbehandler')) {
            $counts['sager_sagsbehandler'] = DB::affectingStatement("
                INSERT INTO sager_sagsbehandler (sag_id, sagsbehandler_id, created_at, updated_at)
                SELECT DISTINCT
                    sagers.id,
                    sagsbehandlers.id,
                    NOW(),
                    NOW()
                FROM sagers
                INNER JOIN {$legacySager} old_s
                    ON old_s.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                INNER JOIN sagsbehandlers
                    ON sagsbehandlers.id = old_s.sagsbehandler
                WHERE old_s.sagsbehandler IS NOT NULL
                  AND old_s.sagsbehandler != 0
                  AND NOT EXISTS (
                      SELECT 1
                      FROM sager_sagsbehandler ssb
                      WHERE ssb.sag_id = sagers.id
                        AND ssb.sagsbehandler_id = sagsbehandlers.id
                  )
            ");
        }

        return $counts;
    }
}