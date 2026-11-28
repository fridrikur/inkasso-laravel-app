<?php

namespace App\Livewire\Admin\Breve;

use App\Models\Brev;
use App\Models\BrevType;
use App\Services\ToastService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;

class BrevManager extends Component
{
    public ?int $brevId = null;
    public ?Brev $brev = null;

    // Skabelon-felter
    public string $titel = '';
    public string $emne = '';
    public string $sub_emne = '';
    public string $tekst = '';
    public bool $beskyttet = false;
    public ?int $brevtype_id = null;
    public bool $visfirmabrevhoved = true;

    // Layout & marginer
    public string $navn_top_margin = '5.45';
    public string $dato_margin_top = '7.57';
    public string $emne_top_margin = '8.91';
    public string $sub_emne_top_margin = '0.40';
    public string $body_margin_top = '2';
    public string $brevhoved_top_margin = '1.50';
    public string $firma_left_margin = '11.80';
    public int $margin_left = 0;
    public int $margin_right = 0;

    // Skriftindstillinger
    public string $font_family = "'Century Schoolbook', Georgia, serif";
    public string $font_color = '#000000';
    public string $linjeafstand = '1.3';
    public string $navn_font_size = '9.5';
    public string $emne_font_size = '10.5';
    public string $body_font_size = '9.5';
    public string $firma_font_size = '8.5';

    // Firmaoplysninger i brevhoved
    public string $firma_navn = 'DANSK KONSULENT GRUPPE A/S';
    public string $firma_adresse = 'SCT. HANSGADE 9, 1 SAL, 4100 RINGSTED';
    public string $firma_telefon = '+45 22 22 68 94';
    public string $firma_mail = 'DKG@DKG-APS.DK';
    public string $firma_web = 'WWW.DKG-APS.DK';
    public string $firma_cvr = '21 24 72 86';

    // Filter for felter i top
    public array $filter = [
        'visalle'  => false,
        'skjulalle'=> false,
        'navn'     => true,
        'adresse'  => true,
        'dato'     => true,
        'sagsnr'   => true,
        'emne'     => true,
    ];

    // Lister og filtrering
    public array $breveList = [];
    public array $brevTyperList = [];
    public string $selectedBrevTypeFilter = '';
    public string $skabelonSearch = '';

    // Ren Livewire UI-tilstand
    public bool $settingsOpen = false;
    public bool $skabelonBoxOpen = true;
    public bool $felterBoxOpen = true;
    public bool $headerMenuOpen = false;
    public bool $editingEmne = false;
    public bool $editingSubEmne = false;

    // Modaler (Opret, Omdøb, Slet)
    public bool $showCreateModal = false;
    public string $newBrevTitle = '';

    public bool $showRenameModal = false;
    public string $editTitle = '';

    public bool $showDeleteBrevModal = false;
    public ?int $brevToDeleteId = null;
    public string $brevToDeleteTitle = '';

    // Storage Backup Modal
    public bool $showBackupModal = false;
    public string $exportScope = 'all';
    public array $serverBackups = [];
    public ?string $selectedStorageBackup = null;
    public bool $overwriteOnStorageImport = false;

    // Brevtyper Admin Modal
    public bool $showBrevTyperModal = false;
    public string $newBrevTypeName = '';
    public ?int $editingBrevTypeId = null;
    public string $editingBrevTypeName = '';

    // Bekræftelsesmodal (Nulstil marginer / Import fra Storage)
    public bool $showConfirmModal = false;
    public string $confirmAction = '';
    public string $confirmTitle = '';
    public string $confirmMessage = '';
    public string $confirmButtonText = 'Bekræft';
    public string $confirmVariant = 'danger';

    public function mount(?int $brevId = null): void
    {
        $this->loadBrevTyper();
        $this->loadBreveList();

        if ($brevId) {
            $this->selectBrevTab($brevId);
        } elseif (!empty($this->breveList)) {
            $this->selectBrevTab((int) $this->breveList[0]['id']);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Computed Properties
    |--------------------------------------------------------------------------
    */

    #[Computed]
    public function allowedFontColors(): array
    {
        return [
            '#000000' => 'Kulsort (#000000)',
            '#111827' => 'Dyb koks (#111827)',
            '#1e293b' => 'Mørk skifer (#1e293b)',
            '#334155' => 'Blød sort (#334155)',
        ];
    }

    #[Computed]
    public function validTokens(): array
    {
        return [
            'navn',
            'adresse',
            'postnr',
            'by',
            'dato',
            'sagsnr',
            'email',
            'telefon',
            'cpr',
            'cvr',
            'beloeb',
            'forfaldsdato',
            'sagsbehandler',
        ];
    }

    #[Computed]
    public function antalSkabeloner(): int
    {
        return count($this->breveList);
    }

    #[Computed]
    public function antalBeskyttedeSkabeloner(): int
    {
        return collect($this->breveList)->where('beskyttet', true)->count();
    }

    #[Computed]
    public function antalAlleBreve(): int
    {
        return Brev::count();
    }

    #[Computed]
    public function antalBeskyttedeBreve(): int
    {
        return Brev::where('beskyttet', true)->count();
    }

    #[Computed]
    public function aktivBrevTitel(): string
    {
        return $this->titel ?: 'Ingen skabelon valgt';
    }

    #[Computed]
    public function aktivBrevTypeNavn(): ?string
    {
        if (!$this->brevtype_id) {
            return null;
        }

        $found = collect($this->brevTyperList)->firstWhere('id', (int) $this->brevtype_id);

        return $found['navn'] ?? null;
    }

    /*
    |--------------------------------------------------------------------------
    | UI Toggles & Inline Redigering (Ren Livewire)
    |--------------------------------------------------------------------------
    */

    public function toggleSettingsOpen(): void
    {
        $this->settingsOpen = !$this->settingsOpen;
    }

    public function toggleSkabelonBox(): void
    {
        $this->skabelonBoxOpen = !$this->skabelonBoxOpen;
    }

    public function toggleFelterBox(): void
    {
        $this->felterBoxOpen = !$this->felterBoxOpen;
    }

    public function toggleHeaderMenu(): void
    {
        if ($this->beskyttet) {
            app(ToastService::class)->warning('Denne skabelon er beskyttet. Brevhovedet kan ikke ændres.');
            return;
        }

        $this->headerMenuOpen = !$this->headerMenuOpen;
    }

    public function insertTokenInEmne(string $token): void
    {
        $this->emne = trim(($this->emne ?? '') . ' {' . $token . '}');
    }

    public function insertTokenInSubEmne(string $token): void
    {
        $this->sub_emne = trim(strip_tags($this->sub_emne ?? '') . ' {' . $token . '}');
    }

    public function updatedSubEmne($value): void
    {
        $this->sub_emne = strip_tags((string) $value);
    }

    public function updatedSelectedBrevTypeFilter(): void
    {
        $this->loadBreveList();
    }

    /*
    |--------------------------------------------------------------------------
    | Indlæsning & Valg af Skabelon
    |--------------------------------------------------------------------------
    */

    public function loadBrevTyper(): void
    {
        $this->brevTyperList = BrevType::withCount('breve')
            ->orderBy('navn')
            ->get()
            ->toArray();
    }

    public function loadBreveList(): void
    {
        $query = Brev::with('brevType')->orderBy('titel');

        if ($this->selectedBrevTypeFilter === 'none') {
            $query->whereNull('brevtype_id');
        } elseif ($this->selectedBrevTypeFilter !== '') {
            $query->where('brevtype_id', (int) $this->selectedBrevTypeFilter);
        }

        $this->breveList = $query->get()->toArray();
    }

    public function selectBrevTab(int $id): void
    {
        $brev = Brev::find($id);

        if (!$brev) {
            app(ToastService::class)->error('Skabelonen blev ikke fundet.');
            return;
        }

        $this->brevId = $brev->id;
        $this->brev = $brev;

        $this->titel = (string) ($brev->titel ?? '');
        $this->emne = (string) ($brev->emne ?? '');
        $this->sub_emne = strip_tags((string) ($brev->sub_emne ?? ''));
        $this->tekst = (string) ($brev->tekst ?? '');
        $this->beskyttet = (bool) ($brev->beskyttet ?? false);
        $this->brevtype_id = $brev->brevtype_id ? (int) $brev->brevtype_id : null;
        $this->visfirmabrevhoved = (bool) ($brev->visfirmabrevhoved ?? true);

        $this->navn_top_margin = (string) ($brev->navn_top_margin ?? '5.45');
        $this->dato_margin_top = (string) ($brev->dato_margin_top ?? '7.57');
        $this->emne_top_margin = (string) ($brev->emne_top_margin ?? '8.91');
        $this->sub_emne_top_margin = (string) ($brev->sub_emne_top_margin ?? '0.40');
        $this->body_margin_top = (string) ($brev->body_margin_top ?? '2');
        $this->brevhoved_top_margin = (string) ($brev->brevhoved_top_margin ?? '1.50');
        $this->firma_left_margin = (string) ($brev->firma_left_margin ?? '11.80');
        $this->margin_left = (int) ($brev->margin_left ?? 0);
        $this->margin_right = (int) ($brev->margin_right ?? 0);

        $this->font_family = (string) ($brev->font_family ?? "'Century Schoolbook', Georgia, serif");
        $this->font_color = (string) ($brev->font_color ?? '#000000');
        $this->linjeafstand = (string) ($brev->linjeafstand ?? '1.3');
        $this->navn_font_size = (string) ($brev->navn_font_size ?? '9.5');
        $this->emne_font_size = (string) ($brev->emne_font_size ?? '10.5');
        $this->body_font_size = (string) ($brev->body_font_size ?? '9.5');
        $this->firma_font_size = (string) ($brev->firma_font_size ?? '8.5');

        $this->firma_navn = (string) ($brev->firma_navn ?? 'DANSK KONSULENT GRUPPE A/S');
        $this->firma_adresse = (string) ($brev->firma_adresse ?? 'SCT. HANSGADE 9, 1 SAL, 4100 RINGSTED');
        $this->firma_telefon = (string) ($brev->firma_telefon ?? '+45 22 22 68 94');
        $this->firma_mail = (string) ($brev->firma_mail ?? 'DKG@DKG-APS.DK');
        $this->firma_web = (string) ($brev->firma_web ?? 'WWW.DKG-APS.DK');
        $this->firma_cvr = (string) ($brev->firma_cvr ?? '21 24 72 86');

        $savedFilter = is_array($brev->filter) ? $brev->filter : (json_decode((string) $brev->filter, true) ?? []);
        $this->filter = array_merge([
            'visalle'   => false,
            'skjulalle' => false,
            'navn'      => true,
            'adresse'   => true,
            'dato'      => true,
            'sagsnr'    => true,
            'emne'      => true,
        ], $savedFilter);

        $this->editingEmne = false;
        $this->editingSubEmne = false;
        $this->headerMenuOpen = false;
    }

    /*
    |--------------------------------------------------------------------------
    | Gem, Opret, Omdøb & Slet Skabelon
    |--------------------------------------------------------------------------
    */

    public function saveTemplate(): void
    {
        if (!$this->brevId || !($brev = Brev::find($this->brevId))) {
            app(ToastService::class)->error('Ingen aktiv skabelon valgt.');
            return;
        }

        $brev->update([
            'emne'                 => $this->emne,
            'sub_emne'             => strip_tags($this->sub_emne),
            'tekst'                => $this->tekst,
            'beskyttet'            => $this->beskyttet,
            'brevtype_id'          => $this->brevtype_id ?: null,
            'visfirmabrevhoved'    => $this->visfirmabrevhoved,
            'navn_top_margin'      => str_replace(',', '.', $this->navn_top_margin),
            'dato_margin_top'      => str_replace(',', '.', $this->dato_margin_top),
            'emne_top_margin'      => str_replace(',', '.', $this->emne_top_margin),
            'sub_emne_top_margin'  => str_replace(',', '.', $this->sub_emne_top_margin),
            'body_margin_top'      => str_replace(',', '.', $this->body_margin_top),
            'brevhoved_top_margin' => str_replace(',', '.', $this->brevhoved_top_margin),
            'firma_left_margin'    => str_replace(',', '.', $this->firma_left_margin),
            'margin_left'          => $this->margin_left,
            'margin_right'         => $this->margin_right,
            'font_family'          => $this->font_family,
            'font_color'           => $this->font_color,
            'linjeafstand'         => $this->linjeafstand,
            'navn_font_size'       => str_replace(',', '.', $this->navn_font_size),
            'emne_font_size'       => str_replace(',', '.', $this->emne_font_size),
            'body_font_size'       => str_replace(',', '.', $this->body_font_size),
            'firma_font_size'      => str_replace(',', '.', $this->firma_font_size),
            'firma_navn'           => $this->firma_navn,
            'firma_adresse'        => $this->firma_adresse,
            'firma_telefon'        => $this->firma_telefon,
            'firma_mail'           => $this->firma_mail,
            'firma_web'            => $this->firma_web,
            'firma_cvr'            => $this->firma_cvr,
            'filter'               => $this->filter,
        ]);

        $this->brev = $brev->fresh();
        $this->loadBreveList();

        app(ToastService::class)->success('Skabelonen "' . $brev->titel . '" er gemt.');
    }

    public function openCreateModal(): void
    {
        $this->newBrevTitle = '';
        $this->showCreateModal = true;
    }

    public function closeCreateModal(): void
    {
        $this->showCreateModal = false;
        $this->newBrevTitle = '';
    }

    public function createNewBrev(): void
    {
        $title = trim($this->newBrevTitle);

        if ($title === '') {
            app(ToastService::class)->warning('Indtast venligst en titel på den nye skabelon.');
            return;
        }

        $nextPos = (string) (((int) Brev::max('brevpos')) + 1);

        $brev = Brev::create([
            'titel'                => $title,
            'brevtype_id'          => is_numeric($this->selectedBrevTypeFilter) ? (int) $this->selectedBrevTypeFilter : null,
            'brevpos'              => $nextPos !== '' ? $nextPos : '0',
            'emne'                 => null,
            'sub_emne'             => null,
            'tekst'                => '',
            'beskyttet'            => 0,
            'brevtype'             => 0,
            'navn_top_margin'      => '5.45',
            'margin_left'          => 0,
            'margin_right'         => 0,
            'linjeafstand'         => 1.5,
            'dato_margin_top'      => '7.57',
            'emne_top_margin'      => '8.91',
            'sub_emne_top_margin'  => '0.40',
            'body_margin_top'      => '1.00',
            'brevhoved_top_margin' => '1.50',
            'navn_font_size'       => '9.5',
            'emne_font_size'       => '10.5',
            'body_font_size'       => '9.5',
            'font_family'          => 'Century Schoolbook, Georgia, serif',
            'font_color'           => '#000000',
            'visfirmabrevhoved'    => true,
            'firma_navn'           => 'DANSK KONSULENT GRUPPE A/S',
            'firma_adresse'        => 'SCT. HANSGADE 9, 1 SAL, 4100 RINGSTED',
            'firma_telefon'        => '+45 22 22 68 94',
            'firma_mail'           => 'DKG@DKG-APS.DK',
            'firma_web'            => 'WWW.DKG-APS.DK',
            'firma_cvr'            => '21 24 72 86',
            'firma_font_size'      => '8.5',
            'firma_left_margin'    => '11.80',
        ]);

        $this->closeCreateModal();
        $this->loadBreveList();
        $this->selectBrevTab($brev->id);

        app(ToastService::class)->success('Skabelonen "' . $title . '" er oprettet.');
    }

    public function openRenameModal(): void
    {
        if (!$this->brevId) {
            return;
        }

        $this->editTitle = $this->titel;
        $this->showRenameModal = true;
    }

    public function closeRenameModal(): void
    {
        $this->showRenameModal = false;
        $this->editTitle = '';
    }

    public function updateBrevTitle(): void
    {
        $title = trim($this->editTitle);

        if (!$this->brevId || $title === '') {
            app(ToastService::class)->warning('Indtast en gyldig titel.');
            return;
        }

        $brev = Brev::find($this->brevId);
        if ($brev) {
            $brev->update(['titel' => $title]);
            $this->titel = $title;
            $this->brev = $brev->fresh();
        }

        $this->closeRenameModal();
        $this->loadBreveList();

        app(ToastService::class)->success('Skabelonen er omdøbt til "' . $title . '".');
    }

    public function confirmDeleteBrev(int $id): void
    {
        $brev = Brev::find($id);
        if (!$brev) {
            return;
        }

        if ($brev->beskyttet) {
            app(ToastService::class)->warning('Denne skabelon er beskyttet og kan ikke slettes.');
            return;
        }

        $this->brevToDeleteId = $brev->id;
        $this->brevToDeleteTitle = $brev->titel;
        $this->showDeleteBrevModal = true;
    }

    public function cancelDeleteBrev(): void
    {
        $this->showDeleteBrevModal = false;
        $this->brevToDeleteId = null;
        $this->brevToDeleteTitle = '';
    }

    public function executeDeleteBrev(): void
    {
        if (!$this->brevToDeleteId) {
            return;
        }

        $brev = Brev::find($this->brevToDeleteId);
        $deletedTitle = $this->brevToDeleteTitle;

        if ($brev && !$brev->beskyttet) {
            $brev->delete();
        }

        $this->cancelDeleteBrev();
        $this->loadBreveList();

        if (!empty($this->breveList)) {
            $this->selectBrevTab((int) $this->breveList[0]['id']);
        } else {
            $this->brevId = null;
            $this->brev = null;
            $this->titel = '';
        }

        app(ToastService::class)->success('Skabelonen "' . $deletedTitle . '" er slettet.');
    }

    /*
    |--------------------------------------------------------------------------
    | Bekræftelsesmodal (Nulstil marginer & Import fra Storage)
    |--------------------------------------------------------------------------
    */

    public function cancelConfirmModal(): void
    {
        $this->showConfirmModal = false;
        $this->confirmAction = '';
    }

    public function nulstilAlleMarginer(): void
    {
        Brev::query()->update([
            'navn_top_margin'      => 0,
            'dato_margin_top'      => 0,
            'emne_top_margin'      => 0,
            'sub_emne_top_margin'  => 0,
            'body_margin_top'      => 0,
            'brevhoved_top_margin' => 0,
            'firma_left_margin'    => 0,
            'margin_left'          => 0,
            'margin_right'         => 0,
        ]);

        if ($this->brevId) {
            $this->selectBrevTab($this->brevId);
        }

        app(ToastService::class)->success('Alle marginer er nulstillet til 0 på samtlige brevskabeloner.');
    }

    /*
    |--------------------------------------------------------------------------
    | Storage Backup: Export & Import
    |--------------------------------------------------------------------------
    */

    public function openBackupModal(): void
    {
        $this->loadServerBackups();
        $this->showBackupModal = true;
    }

    public function closeBackupModal(): void
    {
        $this->showBackupModal = false;
    }

    public function loadServerBackups(): void
    {
        $disk = Storage::disk('local');
        $dir = 'brev_backups';

        if (!$disk->exists($dir)) {
            $disk->makeDirectory($dir);
        }

        $files = collect($disk->files($dir))
            ->filter(fn (string $path) => Str::endsWith($path, '.json'))
            ->map(function (string $path) use ($disk) {
                return [
                    'filename'      => basename($path),
                    'last_modified' => date('d.m.Y H:i', $disk->lastModified($path)),
                    'timestamp'     => $disk->lastModified($path),
                    'size_kb'       => round($disk->size($path) / 1024, 1),
                ];
            })
            ->sortByDesc('timestamp')
            ->values()
            ->toArray();

        $this->serverBackups = $files;

        if (!empty($files)) {
            $filenames = array_column($files, 'filename');
            if (!$this->selectedStorageBackup || !in_array($this->selectedStorageBackup, $filenames, true)) {
                $this->selectedStorageBackup = $files[0]['filename'];
            }
        } else {
            $this->selectedStorageBackup = null;
        }
    }

    public function exportToStorage(): void
    {
        $query = Brev::with('brevType');

        if ($this->exportScope === 'protected') {
            $query->where('beskyttet', true);
        }

        $items = $query->get()->map(function (Brev $brev) {
            $data = $brev->toArray();
            $data['brev_type_navn'] = $brev->brevType?->navn;
            unset($data['id'], $data['created_at'], $data['updated_at'], $data['brev_type']);
            return $data;
        })->toArray();

        $suffix = $this->exportScope === 'protected' ? 'beskyttede' : 'alle';
        $filename = 'brev_backup_' . $suffix . '_' . now()->format('Y-m-d_His') . '.json';

        Storage::disk('local')->put(
            'brev_backups/' . $filename,
            json_encode([
                'exported_at' => now()->toIso8601String(),
                'scope'       => $this->exportScope,
                'count'       => count($items),
                'breve'       => $items,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        $this->loadServerBackups();
        $this->selectedStorageBackup = $filename;

        app(ToastService::class)->success('Eksporterede ' . count($items) . ' skabeloner til "' . $filename . '".');
    }

    public function importFromStorage(): void
    {
        if (empty($this->selectedStorageBackup)) {
            app(ToastService::class)->warning('Ingen backup-fil valgt.');
            return;
        }

        $path = 'brev_backups/' . basename($this->selectedStorageBackup);

        if (!Storage::disk('local')->exists($path)) {
            app(ToastService::class)->error('Backup-filen blev ikke fundet på serveren.');
            return;
        }

        $decoded = json_decode((string) Storage::disk('local')->get($path), true);
        $records = $decoded['breve'] ?? (is_array($decoded) ? $decoded : []);

        if (empty($records)) {
            app(ToastService::class)->warning('Backup-filen indeholder ingen skabeloner.');
            return;
        }

        $imported = 0;
        $updated = 0;
        $skipped = 0;

        foreach ($records as $row) {
            $titel = trim((string) ($row['titel'] ?? ''));
            if ($titel === '') {
                continue;
            }

            $brevTypeId = $row['brevtype_id'] ?? null;
            if (!empty($row['brev_type_navn'])) {
                $type = BrevType::firstOrCreate(['navn' => trim((string) $row['brev_type_navn'])]);
                $brevTypeId = $type->id;
            }

            unset($row['brev_type_navn'], $row['id'], $row['created_at'], $row['updated_at']);
            $row['brevtype_id'] = $brevTypeId;

            $existing = Brev::where('titel', $titel)->first();

            if ($existing) {
                if ($this->overwriteOnStorageImport) {
                    $existing->update($row);
                    $updated++;
                } else {
                    $skipped++;
                }
            } else {
                Brev::create($row);
                $imported++;
            }
        }

        $this->loadBrevTyper();
        $this->loadBreveList();

        if ($this->brevId) {
            $this->selectBrevTab($this->brevId);
        } elseif (!empty($this->breveList)) {
            $this->selectBrevTab((int) $this->breveList[0]['id']);
        }

        app(ToastService::class)->success("Import gennemført: {$imported} oprettet, {$updated} opdateret, {$skipped} sprunget over.");
    }

    /*
    |--------------------------------------------------------------------------
    | Administration af Brevtyper
    |--------------------------------------------------------------------------
    */

    public function openBrevTyperModal(): void
    {
        $this->loadBrevTyper();
        $this->newBrevTypeName = '';
        $this->editingBrevTypeId = null;
        $this->editingBrevTypeName = '';
        $this->showBrevTyperModal = true;
    }

    public function closeBrevTyperModal(): void
    {
        $this->showBrevTyperModal = false;
        $this->cancelEditBrevType();
    }

    public function createBrevType(): void
    {
        $navn = trim($this->newBrevTypeName);

        if ($navn === '') {
            app(ToastService::class)->warning('Indtast et navn på brevtypen.');
            return;
        }

        BrevType::firstOrCreate(['navn' => $navn]);

        $this->newBrevTypeName = '';
        $this->loadBrevTyper();

        app(ToastService::class)->success('Brevtypen "' . $navn . '" er oprettet.');
    }

    public function startEditBrevType(int $id): void
    {
        $type = BrevType::find($id);
        if (!$type) {
            return;
        }

        $this->editingBrevTypeId = $type->id;
        $this->editingBrevTypeName = $type->navn;
    }

    public function cancelEditBrevType(): void
    {
        $this->editingBrevTypeId = null;
        $this->editingBrevTypeName = '';
    }

    public function renameBrevType(): void
    {
        $navn = trim($this->editingBrevTypeName);

        if (!$this->editingBrevTypeId || $navn === '') {
            app(ToastService::class)->warning('Indtast et gyldigt navn.');
            return;
        }

        $type = BrevType::find($this->editingBrevTypeId);
        if ($type) {
            $type->update(['navn' => $navn]);
        }

        $this->cancelEditBrevType();
        $this->loadBrevTyper();
        $this->loadBreveList();

        app(ToastService::class)->success('Brevtypen er omdøbt til "' . $navn . '".');
    }

    public function openConfirmModal(string $action): void
    {
        if ($action === 'nulstil_marginer') {
            $this->confirmAction = 'nulstil_marginer';
            $this->confirmTitle = 'Nulstil alle marginer globalt';
            $this->confirmMessage = 'Er du sikker på, at du vil nulstille marginer til 0 på ALLE brevskabeloner?';
            $this->confirmButtonText = 'Nulstil alle';
            $this->confirmVariant = 'danger';
            $this->showConfirmModal = true;
            return;
        }

        if ($action === 'export_storage') {
            $scopeLabel = $this->exportScope === 'protected' ? 'kun beskyttede breve' : 'alle breve';
            $this->confirmAction = 'export_storage';
            $this->confirmTitle = 'Bekræft Storage Export';
            $this->confirmMessage = 'Er du sikker på, at du vil eksportere (' . $scopeLabel . ') til en backup-fil på serveren?';
            $this->confirmButtonText = 'Eksporter nu';
            $this->confirmVariant = 'primary';
            $this->showConfirmModal = true;
            return;
        }

        if ($action === 'import_storage') {
            if (empty($this->selectedStorageBackup)) {
                app(ToastService::class)->warning('Vælg en backup-fil før du importerer.');
                return;
            }

            $this->confirmAction = 'import_storage';
            $this->confirmTitle = 'Bekræft Storage Import';
            $this->confirmMessage = 'Er du sikker på, at du vil importere skabeloner fra "' . $this->selectedStorageBackup . '"?';
            $this->confirmButtonText = 'Importer nu';
            $this->confirmVariant = 'primary';
            $this->showConfirmModal = true;
        }
    }

    public function executeConfirmModal(): void
    {
        $action = $this->confirmAction;
        $this->cancelConfirmModal();

        if ($action === 'nulstil_marginer') {
            $this->nulstilAlleMarginer();
        } elseif ($action === 'export_storage') {
            $this->exportToStorage();
        } elseif ($action === 'import_storage') {
            $this->importFromStorage();
        }
    }

    public function closeHeaderMenu(): void
    {
        $this->headerMenuOpen = false;
    }

    public function insertTokenInTekst(string $token): void
    {
        $cleanToken = trim($token);
        if ($cleanToken === '') {
            return;
        }

        $this->tekst = ($this->tekst ?? '') . $cleanToken;
    }

    public function render()
    {
        return view('livewire.admin.breve.brev-manager');
    }
}