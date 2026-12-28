<?php

namespace App\Livewire\Imports;

use App\Models\ImportTemplate;
use App\Models\Kreditorer;
use App\Models\KreditorSagsImportSetting;
use App\Models\Sager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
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
    public $mapping = [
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

    public bool $isImportingDialogs = false;
    public string $dialogImportMessage = '';
    public int $dialogImportProgress = 0;

    public bool $mappingApproved = false;

    public bool $isImportingSystem = false;
    public string $systemImportMessage = '';
    public int $systemImportProgress = 0;

    public string $systemFlashMessage = '';
    public string $systemFlashType = 'success';

    public bool $showConfirmModal = false;

    public ?string $importError = null;
    public array $systemImportLog = [];

    public function mount()
    {
        $this->loadTargetFields();
    }

    public function confirmImport()
    {
        $this->showConfirmModal = true;
    }

    public function updatedImportType()
    {
        $this->loadTargetFields();
        $this->mapping = [];
    }

    public function loadTargetFields()
    {
        $exclude = ['id', 'created_at', 'updated_at', 'deleted_at', 'user_id'];

        if ($this->importType === 'sager') {
            try {
                $fields = Sager::visibleFields();
            } catch (\Exception $e) {
                $fields = [];
            }

            if (empty($fields)) {
                $fields = Schema::getColumnListing('sagers');
            }

            $targetArray = collect($fields)
                ->reject(fn ($field) => in_array($field, $exclude))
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
                ->reject(fn ($field) => in_array($field, $exclude))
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
                if (in_array($targetKey, $this->sourceColumns)) {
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

    public function updatedFile()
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

        $delimiter = (str_contains($firstLine, ';')) ? ';' : ',';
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

    public function loadTemplate()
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

    public function saveTemplate()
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

    public function deleteTemplate($id)
    {
        ImportTemplate::where('id', $id)->where('user_id', auth()->id())->delete();
        session()->flash('success', 'Skabelonen blev slettet.');
    }

    public function updateTemplate($id, $newName)
    {
        $template = ImportTemplate::where('id', $id)->where('user_id', auth()->id())->first();
        if ($template) {
            $template->update(['name' => $newName]);
            session()->flash('success', 'Skabelonen blev opdateret.');
        }
    }

    public function executeImport()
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
            return;
        }

        $data = ['name' => $template->name, 'import_type' => $template->import_type, 'mapping' => $template->mapping];
        $filename = \Illuminate\Support\Str::slug($template->name) . '-template.json';

        return response()->streamDownload(fn () => print(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)), $filename);
    }

    public function importTemplate()
    {
        $this->validate(['importTemplateFile' => 'required|file|mimes:json,txt|max:2048']);

        try {
            $content = file_get_contents($this->importTemplateFile->getRealPath());
            $data = json_decode($content, true);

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
        } catch (\Exception $e) {
            session()->flash('error', 'Fejl: ' . $e->getMessage());
        }
    }

    public function generateNotes()
    {
        $activeMapping = array_filter($this->mapping);
        $this->importNotes = "Import-konfiguration for '{$this->importType}':\nParrede kolonner: " . count($activeMapping);
    }

    public function startBackgroundDialogImport()
    {
        $filePath = storage_path('app/' . $this->dialogFile);
        if (! file_exists($filePath)) {
            $filePath = storage_path($this->dialogFile);
        }

        $statusFile = storage_path('app/import_status.json');

        if (! file_exists(dirname($statusFile))) {
            mkdir(dirname($statusFile), 0755, true);
        }

        file_put_contents($statusFile, json_encode([
            'status'   => 'running',
            'progress' => 5,
            'message'  => 'Starter baggrundsimport...',
        ]));

        $this->isImportingDialogs = true;
        $this->dialogImportMessage = 'Starter import af dialoger i baggrunden...';
        $this->dialogImportProgress = 5;

        $artisanPath = base_path('artisan');
        $phpPath = PHP_BINARY;

        $cmd = sprintf(
            '%s %s import:dialoger --file=%s > /dev/null 2>&1 &',
            escapeshellarg($phpPath),
            escapeshellarg($artisanPath),
            escapeshellarg($filePath)
        );

        exec($cmd);
    }

    public function checkDialogImportStatus()
    {
        $statusFile = storage_path('app/import_status.json');
        if (! file_exists($statusFile)) {
            return;
        }

        $data = json_decode(file_get_contents($statusFile), true);
        $this->dialogImportMessage = $data['message'] ?? '';
        $this->dialogImportProgress = $data['progress'] ?? 0;

        if (($data['status'] ?? '') === 'completed') {
            $this->isImportingDialogs = false;
            session()->flash('success', '🎉 Dialoger blev importeret succesfuldt!');
        } elseif (($data['status'] ?? '') === 'error') {
            $this->isImportingDialogs = false;
            session()->flash('error', 'Fejl ved baggrundsimport: ' . $this->dialogImportMessage);
        }
    }

    public function approveMapping()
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

    public function resetMappingApproval()
    {
        $this->mappingApproved = false;
    }

public function runSystemImport()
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
    
    public function checkSystemImportStatus()
    {
        $statusFile = storage_path('app/system_import_status.json');
        if (! file_exists($statusFile)) {
            return;
        }

        $raw = file_get_contents($statusFile);
        $data = json_decode($raw, true);

        if (! is_array($data)) {
            $this->isImportingSystem = false;
            $this->importError = 'Kunne ikke læse system_import_status.json.';
            return;
        }

        $status = $data['status'] ?? 'running';
        $this->systemImportMessage = $data['message'] ?? '';
        $this->systemImportProgress = (int) ($data['progress'] ?? 0);
        $this->systemImportLog = is_array($data['log'] ?? null) ? $data['log'] : [];

        // Sikkerhedsnet: hvis filen ikke er opdateret i 5 minutter under "running", er processen sandsynligvis død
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

    public function runDialogImportDirectly()
    {
        $this->showConfirmModal = false;
        set_time_limit(120);

        $filePath = storage_path('app/' . $this->dialogFile);
        if (! file_exists($filePath)) {
            $filePath = storage_path($this->dialogFile);
        }

        try {
            $exitCode = Artisan::call('import:dialoger', [
                '--file' => $filePath,
            ]);

            if ($exitCode === 0) {
                session()->flash('success', '🎉 Dialoger blev importeret succesfuldt!');
            } else {
                session()->flash('error', 'Fejl under import af dialoger.');
            }
        } catch (\Throwable $e) {
            session()->flash('error', 'Databasefejl under import: ' . $e->getMessage());
        }
    }

    public function runDokumenterImport()
    {
        set_time_limit(120);

        try {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');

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
                JOIN sager ON sager.pnummer = file_records.pnummer
                JOIN sagers ON sagers.sagsnr COLLATE utf8mb4_unicode_ci = sager.sagsnr COLLATE utf8mb4_unicode_ci
            ");

            DB::statement('SET FOREIGN_KEY_CHECKS = 1;');

            session()->flash('success', '🎉 Dokumenter importeret succesfuldt! Rækker tilføjet.');
        } catch (\Throwable $e) {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            session()->flash('error', 'Fejl ved import af dokumenter: ' . $e->getMessage());
        }
    }

    public function runDropdownSync()
    {
        set_time_limit(120);

        $fkDisabled = false;

        try {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            $fkDisabled = true;

            $pivotTablesWithId = [
                'sager_ktr'        => 'ktr_id',
                'sager_status'     => 'status_id',
                'sager_bemaerkning'=> 'bemaerkning_id',
                'sager_afslutning' => 'afslutning_id',
                'sager_udlaeg'     => 'udlaeg_id',
            ];

            foreach ($pivotTablesWithId as $table => $fkCol) {
                if (Schema::hasTable($table) && Schema::hasColumn($table, 'id')) {
                    DB::statement("DELETE t1 FROM {$table} t1 JOIN {$table} t2 WHERE t1.id > t2.id AND t1.sag_id = t2.sag_id AND t1.{$fkCol} = t2.{$fkCol}");
                }
            }

            if (Schema::hasTable('sager_debitor') && Schema::hasColumn('sager_debitor', 'id')) {
                DB::statement('DELETE t1 FROM sager_debitor t1 JOIN sager_debitor t2 WHERE t1.id > t2.id AND t1.sag_id = t2.sag_id AND t1.debitor_id = t2.debitor_id');
            }

            $debitorInserted = 0;
            if (
                Schema::hasTable('sagers')
                && Schema::hasTable('sager')
                && Schema::hasTable('debitor')
                && Schema::hasTable('debitors')
                && Schema::hasTable('sager_debitor')
                && Schema::hasColumn('sagers', 'sagsnr')
                && Schema::hasColumn('sager', 'sagsnr')
                && Schema::hasColumn('sager', 'debitorID')
                && Schema::hasColumn('debitor', 'debitorID')
            ) {
                $debitorInserted = DB::affectingStatement("
                    INSERT INTO sager_debitor (sag_id, debitor_id, created_at, updated_at)
                    SELECT DISTINCT
                        sagers.id,
                        debitors.id,
                        NOW(),
                        NOW()
                    FROM sagers
                    JOIN sager
                        ON sager.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                    JOIN debitor
                        ON debitor.debitorID = sager.debitorID
                    JOIN debitors
                        ON debitors.id = debitor.debitorID
                    WHERE sager.debitorID IS NOT NULL
                      AND sager.debitorID != 0
                      AND NOT EXISTS (
                          SELECT 1
                          FROM sager_debitor sd
                          WHERE sd.sag_id = sagers.id
                            AND sd.debitor_id = debitors.id
                      )
                ");
            }

            DB::statement("
                INSERT INTO sager_ktr (sag_id, ktr_id, created_at, updated_at)
                SELECT DISTINCT sagers.id, ktr.id, NOW(), NOW()
                FROM sagers
                JOIN sager ON sager.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                JOIN ktr ON ktr.forkortelse COLLATE utf8mb4_unicode_ci = sager.ktr COLLATE utf8mb4_unicode_ci
                WHERE sager.ktr IS NOT NULL AND sager.ktr != ''
                AND NOT EXISTS (SELECT 1 FROM sager_ktr WHERE sager_ktr.sag_id = sagers.id AND sager_ktr.ktr_id = ktr.id)
            ");

            DB::statement("
                INSERT INTO sager_status (sag_id, status_id, created_at)
                SELECT DISTINCT sagers.id, status.id, NOW()
                FROM sagers
                JOIN sager ON sager.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                JOIN status ON status.forkortelse COLLATE utf8mb4_unicode_ci = sager.status COLLATE utf8mb4_unicode_ci
                WHERE sager.status IS NOT NULL AND sager.status != ''
                AND NOT EXISTS (SELECT 1 FROM sager_status WHERE sager_status.sag_id = sagers.id AND sager_status.status_id = status.id)
            ");

            DB::statement("
                INSERT INTO sager_bemaerkning (sag_id, bemaerkning_id, created_at)
                SELECT DISTINCT sagers.id, bemaerkning.id, NOW()
                FROM sagers
                JOIN sager ON sager.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                JOIN bemaerkning ON bemaerkning.forkortelse COLLATE utf8mb4_unicode_ci = sager.bemaerkning COLLATE utf8mb4_unicode_ci
                WHERE sager.bemaerkning IS NOT NULL AND sager.bemaerkning != ''
                AND NOT EXISTS (SELECT 1 FROM sager_bemaerkning WHERE sager_bemaerkning.sag_id = sagers.id AND sager_bemaerkning.bemaerkning_id = bemaerkning.id)
            ");

            DB::statement("
                INSERT INTO sager_afslutning (sag_id, afslutning_id, created_at)
                SELECT DISTINCT sagers.id, afslutning.id, NOW()
                FROM sagers
                JOIN sager ON sager.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                JOIN afslutning ON afslutning.forkortelse COLLATE utf8mb4_unicode_ci = sager.afleveret COLLATE utf8mb4_unicode_ci
                WHERE sager.afleveret IS NOT NULL AND sager.afleveret != ''
                AND NOT EXISTS (SELECT 1 FROM sager_afslutning WHERE sager_afslutning.sag_id = sagers.id AND sager_afslutning.afslutning_id = afslutning.id)
            ");

            DB::statement("
                INSERT INTO sager_udlaeg (sag_id, udlaeg_id, created_at)
                SELECT DISTINCT sagers.id, udlaeg.id, NOW()
                FROM sagers
                JOIN sager ON sager.sagsnr COLLATE utf8mb4_unicode_ci = sagers.sagsnr COLLATE utf8mb4_unicode_ci
                JOIN udlaeg ON udlaeg.id = sager.finanseringstypeID
                WHERE sager.finanseringstypeID IS NOT NULL AND sager.finanseringstypeID != ''
                AND NOT EXISTS (SELECT 1 FROM sager_udlaeg WHERE sager_udlaeg.sag_id = sagers.id AND sager_udlaeg.udlaeg_id = udlaeg.id)
            ");

            session()->flash(
                'success',
                "🎉 Dubletter blev ryddet op, og alle relationer blev synkroniseret ({$debitorInserted} nye debitor-koblinger)."
            );
        } catch (\Throwable $e) {
            session()->flash('error', 'Fejl ved synkronisering: ' . $e->getMessage());
        } finally {
            if ($fkDisabled) {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            }
        }
    }

    public function runKreditorerImport()
    {
        set_time_limit(120);

        $relativeFile = ltrim((string) ($this->kreditorFile ?? ''), '/\\');
        $filePath = $relativeFile !== '' ? storage_path($relativeFile) : '';

        if ($relativeFile === '' || ! file_exists($filePath)) {
            $appFallback = $relativeFile !== '' ? storage_path('app/' . $relativeFile) : '';
            if ($appFallback !== '' && file_exists($appFallback)) {
                $filePath = $appFallback;
            } else {
                $msg = "Kunne ikke finde filen '{$this->kreditorFile}' i storage-mappen.";
                \Illuminate\Support\Facades\Log::warning('runKreditorerImport: Fil ikke fundet', [
                    'kreditorFile' => $this->kreditorFile,
                    'checked'      => $filePath,
                    'fallback'     => $appFallback,
                ]);

                $this->systemFlashType = 'error';
                $this->systemFlashMessage = $msg;
                session()->flash('error', $msg);
                app(\App\Services\ToastService::class)->error($msg);

                return;
            }
        }

        try {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            DB::statement('SET NAMES utf8mb4;');

            DB::statement('DROP TABLE IF EXISTS `kreditor`;');

            $sql = file_get_contents($filePath);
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

                $rows = DB::table('kreditor')->get();
                foreach ($rows as $row) {
                    $navn = trim((string) ($row->firmanavn ?? ''));
                    $lotusId = isset($row->kreditorID) && trim((string) $row->kreditorID) !== ''
                        ? trim((string) $row->kreditorID)
                        : null;

                    if ($navn === '' && $lotusId === null) {
                        continue;
                    }

                    $existing = null;
                    if ($lotusId !== null) {
                        $existing = DB::table('kreditors')->where('lotusID', $lotusId)->first();
                    }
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

            DB::statement('SET FOREIGN_KEY_CHECKS = 1;');

            $count = Schema::hasTable('kreditors') ? DB::table('kreditors')->count() : 0;
            $successMsg = "🎉 Kreditorer importeret fra {$this->kreditorFile} ({$count} kreditorer i kreditors-tabellen).";

            $this->systemFlashType = 'success';
            $this->systemFlashMessage = $successMsg;
            session()->flash('success', $successMsg);
            app(\App\Services\ToastService::class)->success($successMsg);
        } catch (Throwable $e) {
            DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            \Illuminate\Support\Facades\Log::error('runKreditorerImport fejlede: ' . $e->getMessage(), [
                'file' => $filePath,
            ]);

            $errorMsg = 'Fejl ved import af kreditorer: ' . $e->getMessage();
            $this->systemFlashType = 'error';
            $this->systemFlashMessage = $errorMsg;
            session()->flash('error', $errorMsg);
            app(\App\Services\ToastService::class)->error($errorMsg);
        }
    }

    public function runDebitorerImport()
    {
        set_time_limit(120);

        $relativeFile = ltrim((string) ($this->debitorFile ?? ''), '/\\');
        $filePath = $relativeFile !== '' ? storage_path($relativeFile) : '';

        if ($relativeFile === '' || ! file_exists($filePath)) {
            $appFallback = $relativeFile !== '' ? storage_path('app/' . $relativeFile) : '';
            if ($appFallback !== '' && file_exists($appFallback)) {
                $filePath = $appFallback;
            } else {
                $msg = "Kunne ikke finde filen '{$this->debitorFile}' i storage-mappen.";
                \Illuminate\Support\Facades\Log::warning('runDebitorerImport: Fil ikke fundet', [
                    'debitorFile' => $this->debitorFile,
                    'checked'     => $filePath,
                    'fallback'    => $appFallback,
                ]);

                $this->systemFlashType = 'error';
                $this->systemFlashMessage = $msg;
                session()->flash('error', $msg);
                app(\App\Services\ToastService::class)->error($msg);

                return;
            }
        }

        $fkDisabled = false;
        $importedRows = 0;

        try {
            DB::statement('SET FOREIGN_KEY_CHECKS = 0;');
            $fkDisabled = true;
            DB::statement('SET NAMES utf8mb4;');

            DB::statement('DROP TABLE IF EXISTS `debitor`;');

            $sql = file_get_contents($filePath);
            if ($sql === false || trim($sql) === '') {
                throw new \RuntimeException("SQL-filen '{$filePath}' er tom eller ulæselig.");
            }

            DB::unprepared($sql);

            if (Schema::hasTable('debitor') && Schema::hasTable('debitors')) {
                $targetCols = Schema::getColumnListing('debitors');
                $hasLegacyDebitorId = Schema::hasColumn('debitor', 'debitorID');
                $now = now();

                DB::table('debitor')->orderBy(Schema::hasColumn('debitor', 'id') ? 'id' : DB::raw('1'))
                    ->chunk(500, function ($rows) use ($targetCols, $hasLegacyDebitorId, $now, &$importedRows) {
                        foreach ($rows as $row) {
                            $rowArr = (array) $row;
                            $payload = array_intersect_key($rowArr, array_flip($targetCols));

                            if (empty($payload['id']) && $hasLegacyDebitorId && ! empty($rowArr['debitorID'])) {
                                $payload['id'] = (int) $rowArr['debitorID'];
                            }

                            if (in_array('created_at', $targetCols, true) && empty($payload['created_at'])) {
                                $payload['created_at'] = $now;
                            }
                            if (in_array('updated_at', $targetCols, true)) {
                                $payload['updated_at'] = $now;
                            }

                            if (! empty($payload['id'])) {
                                DB::table('debitors')->updateOrInsert(
                                    ['id' => (int) $payload['id']],
                                    $payload
                                );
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

            $this->systemFlashType = 'success';
            $this->systemFlashMessage = $successMsg;
            session()->flash('success', $successMsg);
            app(\App\Services\ToastService::class)->success($successMsg);
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::error('runDebitorerImport fejlede: ' . $e->getMessage(), [
                'file' => $filePath,
            ]);

            $errorMsg = 'Fejl ved import af debitorer: ' . $e->getMessage();
            $this->systemFlashType = 'error';
            $this->systemFlashMessage = $errorMsg;
            session()->flash('error', $errorMsg);
            app(\App\Services\ToastService::class)->error($errorMsg);
        } finally {
            if ($fkDisabled) {
                DB::statement('SET FOREIGN_KEY_CHECKS = 1;');
            }
        }
    }

    public function toggleKreditorSagsImport(int $kreditorId): void
    {
        $kreditor = ($this->kreditor && (int) $this->kreditor->id === $kreditorId)
            ? $this->kreditor
            : Kreditorer::query()->find($kreditorId);

        if (! $kreditor) {
            $msg = 'Kreditor blev ikke fundet.';
            session()->flash('error', $msg);
            app(\App\Services\ToastService::class)->error($msg);
            return;
        }

        $enabled = $kreditor->toggleCaseImport();
        $this->loadKreditorData();

        $statusText = $enabled ? 'tilladt' : 'blokeret';
        $msg = "Import af sager er nu {$statusText} for {$kreditor->navn}.";

        session()->flash('success', $msg);
        app(\App\Services\ToastService::class)->success($msg);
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
            $delimiter = (str_contains($firstLine, ';')) ? ';' : ',';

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

                        $sourceIndex = array_search($sourceColumnName, $header);
                        if ($sourceIndex !== false && isset($row[$sourceIndex])) {
                            $value = trim((string) $row[$sourceIndex]);
                            if ($value === '') {
                                continue;
                            }

                            if ($targetField === 'token_id') {
                                continue;
                            }

                            if (isset($relationRules[$targetField])) {
                                $rule = $relationRules[$targetField];
                                $cacheKey = "{$rule['lookup_table']}_{$value}";

                                if (! isset($lookupCache[$cacheKey])) {
                                    $lookupCache[$cacheKey] = DB::table($rule['lookup_table'])
                                        ->where($rule['lookup_col'], $value)
                                        ->first();
                                }

                                $relatedRecord = $lookupCache[$cacheKey];

                                if (! $relatedRecord) {
                                    $rowErrors[] = "Række $rowNumber: Kunne ikke finde match i '{$rule['lookup_table']}' for værdien '$value'.";
                                    $rowHasError = true;
                                    continue;
                                }

                                if ($targetField === 'kreditor_id') {
                                    $allowedCacheKey = "kreditor_import_allowed_{$relatedRecord->id}";
                                    if (! isset($lookupCache[$allowedCacheKey])) {
                                        $lookupCache[$allowedCacheKey] = KreditorSagsImportSetting::isEnabledFor((int) $relatedRecord->id);
                                    }

                                    if (! $lookupCache[$allowedCacheKey]) {
                                        $rowErrors[] = "Række $rowNumber: Sagsimport er blokeret for kreditor (Lotus ID '$value').";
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

                    $sagId = DB::table('sagers')->insertGetId(array_merge($dataToInsert, [
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]));

                    foreach ($resolvedRelations as $rel) {
                        DB::table($rel['table'])->insert([
                            'sag_id'            => $sagId,
                            $rel['foreign_key'] => $rel['id'],
                            'created_at'        => now(),
                        ]);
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
                session()->flash('success', "Succes! $importedCount sager blev importeret.");
            } else {
                session()->flash('error', 'Ingen data blev importeret.');
            }
        } catch (Throwable $e) {
            session()->flash('error', 'Databasefejl under import: ' . $e->getMessage());
        }
    }

    public function runSystemImportSync()
    {
        try {
            $exitCode = Artisan::call('import:system', [
                '--user'          => $this->userFile,
                '--kreditor'      => $this->kreditorFile,
                '--konsulent'     => $this->konsulentFile,
                '--sagsbehandler' => $this->sagsbehandlerFile,
                '--debitor'       => $this->debitorFile,
                '--sager'         => $this->sagerFile,
            ]);

            session()->flash('success', "Kommando færdig med exit code: {$exitCode}");
        } catch (\Throwable $e) {
            dd($e->getMessage(), $e->getTraceAsString());
        }
    }

    public function render()
    {
        return view('imports.data-importer', [
            'templates' => ImportTemplate::where('import_type', $this->importType)->get(),
        ]);
    }
}