<?php


namespace App\Livewire\Admin\Breve;

use Livewire\Component;
use App\Models\Brev;
use App\Models\BrevFeltIndstilling;
use App\Services\ToastService;
use Livewire\WithFileUploads;
use App\Models\BrevFilter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Models\BrevType;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BrevManager extends Component
{
    use WithFileUploads;

    // Import / Export af brevskabeloner
    public bool $showBackupModal = false;
    public string $exportScope = 'all'; // 'all' eller 'protected'
    public $importJsonFile = null;
    public bool $overwriteExistingBreve = false;

    public ?int $brevId = null;
    public string $titel = '';
    public string $emne = '';
    public string $sub_emne = '';
    public string $tekst = '';
    
    // Layout marginaler og skriftstørrelser (i cm / pt)
    public $navn_top_margin = 5.45;
    public $dato_margin_top = 7.57;
    public $emne_top_margin = 8.91;
    public $sub_emne_top_margin = 0.05;
    public $body_margin_top = 1.00;
    
    public int $margin_left = 0;
    public int $margin_right = 0;

    public float $navn_font_size = 9.5;
    public float $emne_font_size = 10.5;
    public float $body_font_size = 9.5;
    public string $font_family = "Century Schoolbook, Georgia, serif";
    public string $font_color = '#000000';

    public array $breveList = [];
    public string $newBrevTitle = '';
    public $showDeleteBrevModal = false;
    public $brevToDeleteId = null;
    public $brevToDeleteTitle = '';
    public ?string $highlightedToken = null;
    public bool $beskyttet = false;

    public float $linjeafstand = 1.5; // Standard linjeafstand

    public bool $showCreateModal = false;
    public bool $showRenameModal = false;
    public string $editTitle = '';

    public bool $visfirmabrevhoved = false;
    public string $firma_navn = 'DANSK KONSULENT GRUPPE A/S';
    public string $firma_adresse = 'SCT. HANSGADE 9, 1 SAL, 4100 RINGSTED';
    public string $firma_telefon = '+45 22 22 68 94';
    public string $firma_mail = 'DKG@DKG-APS.DK';
    public string $firma_web = 'WWW.DKG-APS.DK';
    public string $firma_cvr = '21 24 72 86';
    public $brevhoved_top_margin = 1.50;
    
    public string|float $firma_font_size = 8.5;
    public string|float $firma_left_margin = 11.80;

    public bool $settingsOpen = true;

    public array $filter = [
        'adresse'   => true,
        'dato'      => true,
        'navn'      => true,
        'sagsnr'    => true,
        'emne'      => true,
        'skjulalle' => false,
        'visalle'   => false,
    ];

    public $brevtype_id = '';
    public string $selectedBrevTypeFilter = '';

    // Admin-modal til brevtyper fra databasen
    public bool $showBrevTyperModal = false;
    public string $newBrevTypeName = '';
    public ?int $editingBrevTypeId = null;
    public string $editingBrevTypeName = '';
    public array $brevTyperList = [];

    public bool $showConfirmModal = false;
    public string $confirmAction = '';
    public string $confirmTitle = '';
    public string $confirmMessage = '';
    public string $confirmButtonText = 'Bekræft';
    public string $confirmVariant = 'danger'; // 'danger' eller 'primary'

    public array $serverBackups = [];
    public ?string $selectedStorageBackup = null;
    public bool $overwriteOnStorageImport = false;

    public ?int $exportSingleBrevId = null;

    public array $availableBackupBreve = [];
    public string $selectedSingleImportTitel = '';

    public function getAllowedFontColorsProperty(): array
    {
        return [
            '#000000' => 'Ren sort (#000000)',
            '#111827' => 'Mørk kulsort (#111827)',
            '#1e293b' => 'Skifer-sort (#1e293b)',
            '#27272a' => 'Zink-sort (#27272a)',
            '#374151' => 'Koksgrå / mørk (#374151)',
        ];
    }

    protected function sanitizeFontColor(?string $color): string
    {
        $normalized = strtolower(trim((string) $color));
        $allowed = array_map('strtolower', array_keys($this->allowedFontColors));

        return in_array($normalized, $allowed, true) ? $normalized : '#000000';
    }

    public function mount()
    {
        $this->loadBrevTyperList();
        $this->loadBreveList();

        if (!empty($this->breveList)) {
            $this->loadBrev($this->breveList[0]['id']);
        }
    }

    public function loadBrev($id): void
    {
        $brev = Brev::find($id);
        if (!$brev) {
            return;
        }

        // Skjul top-indstillingerne automatisk, når der skiftes til en fane/skabelon
        $this->settingsOpen = false;

        if ($brev) {
            $this->brevId      = $brev->id;
            $this->brevtype_id = $brev->brevtype_id ? (int) $brev->brevtype_id : '';
            $this->titel               = $brev->titel ?? '';
            $this->editTitle           = $brev->titel ?? '';
            $this->emne                = $brev->emne ?? '';
            $this->sub_emne            = strip_tags($brev->sub_emne ?? '');
            $this->tekst               = $brev->tekst ?? '';  
            
            // Indlæs nye layout- og skriftværdier (med faste standarder som fallback)
            $this->navn_top_margin     = $brev->navn_top_margin ?? 5.45;
            $this->dato_margin_top     = $brev->dato_margin_top ?? 7.57;
            $this->emne_top_margin     = $brev->emne_top_margin ?? 8.91;
            $this->sub_emne_top_margin = $brev->sub_emne_top_margin ?? 0.40;
            $this->body_margin_top     = $brev->body_margin_top ?? 1.00;
            
            $this->margin_left         = $brev->margin_left ?? 0;
            $this->margin_right        = $brev->margin_right ?? 0;
            
            $this->navn_font_size      = $brev->navn_font_size ?? 9.5;
            $this->emne_font_size      = $brev->emne_font_size ?? 10.5;
            $this->body_font_size      = $brev->body_font_size ?? 9.5;
            $this->font_family         = $brev->font_family ?? "Century Schoolbook, Georgia, serif";
            $this->font_color          = $this->sanitizeFontColor($brev->font_color ?? '#000000');

            $this->beskyttet           = (bool) ($brev->beskyttet ?? 0);
            $this->linjeafstand        = $brev->linjeafstand ?? 1.5;

            $this->visfirmabrevhoved   = (bool) ($brev->visfirmabrevhoved ?? false);
            $this->firma_navn          = $brev->firma_navn ?? 'DANSK KONSULENT GRUPPE A/S';
            $this->firma_adresse       = $brev->firma_adresse ?? 'SCT. HANSGADE 9, 1 SAL, 4100 RINGSTED';
            $this->firma_telefon       = $brev->firma_telefon ?? '+45 22 22 68 94';
            $this->firma_mail          = $brev->firma_mail ?? 'DKG@DKG-APS.DK';
            $this->firma_web           = $brev->firma_web ?? 'WWW.DKG-APS.DK';
            $this->firma_cvr           = $brev->firma_cvr ?? '21 24 72 86';
            $this->brevhoved_top_margin = $brev->brevhoved_top_margin ?? 1.50;
            
            $this->firma_font_size     = $brev->firma_font_size ?? 8.5;
            $this->firma_left_margin   = $brev->firma_left_margin ?? 11.80;
            
            // Hent eller opret standard filter for dette brev
            $brevFilter = \App\Models\BrevFilter::where('brevID', $this->brevId)->first();
            if ($brevFilter) {
                $this->filter = [
                    'adresse'   => (bool) $brevFilter->adresse,
                    'dato'      => (bool) $brevFilter->dato,
                    'navn'      => (bool) $brevFilter->navn,
                    'sagsnr'    => (bool) $brevFilter->sagsnr,
                    'emne'      => (bool) $brevFilter->emne,
                    'skjulalle' => (bool) $brevFilter->skjulalle,
                    'visalle'   => (bool) $brevFilter->visalle,
                ];
            } else {
                // Standardværdier hvis der ikke findes et filter endnu
                $this->filter = [
                    'adresse' => true, 'dato' => true, 'navn' => true, 
                    'sagsnr' => true, 'emne' => true, 'skjulalle' => false, 'visalle' => false
                ];
            }
        }
    }

    public function saveTemplate(ToastService $toast): void
    {
        if (!$this->brevId) return;

        $brev = Brev::find($this->brevId);
        
        if ($brev && $brev->beskyttet && $this->beskyttet) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Fejl: Denne brevskabelon er beskyttet og kan ikke ændres!']);
            return;
        }

        $cleanSubEmne = strip_tags($this->sub_emne);
        $this->sub_emne = $cleanSubEmne;

        $cleanFontColor = $this->sanitizeFontColor($this->font_color);
        $this->font_color = $cleanFontColor;

        $cleanSubEmneMargin = (float) str_replace(',', '.', (string) ($this->sub_emne_top_margin ?: 0.40));

        $cleanBrevtypeId = ($this->brevtype_id !== '' && $this->brevtype_id !== null)
        ? (int) $this->brevtype_id
        : null;

        // Gem selve brevet inkl. alle nye layout- og skriftfelter
        Brev::where('id', $this->brevId)->update([
            'titel'               => $this->titel,
            'brevtype_id'         => $cleanBrevtypeId,
            'emne'                => $this->emne,
            'sub_emne'            => $cleanSubEmne,
            'tekst'               => $this->tekst,
            'navn_top_margin'     => $this->navn_top_margin,
            'dato_margin_top'     => $this->dato_margin_top,
            'emne_top_margin'     => $this->emne_top_margin,
            'sub_emne_top_margin' => $cleanSubEmneMargin,
            'body_margin_top'     => $this->body_margin_top,
            'margin_left'         => $this->margin_left,
            'margin_right'        => $this->margin_right,
            'navn_font_size'      => $this->navn_font_size,
            'emne_font_size'      => $this->emne_font_size,
            'body_font_size'      => $this->body_font_size,
            'font_family'         => $this->font_family,
            'font_color'          => $cleanFontColor,
            'beskyttet'           => $this->beskyttet ? 1 : 0, 
            'linjeafstand'        => $this->linjeafstand,
            'visfirmabrevhoved'   => $this->visfirmabrevhoved,
            'firma_navn'          => $this->firma_navn,
            'firma_adresse'       => $this->firma_adresse,
            'firma_telefon'       => $this->firma_telefon,
            'firma_mail'          => $this->firma_mail,
            'firma_web'           => $this->firma_web,
            'firma_cvr'           => $this->firma_cvr,
            'brevhoved_top_margin' => (float) str_replace(',', '.', (string) ($this->brevhoved_top_margin ?: 1.50)),
            'firma_font_size'     => (float) str_replace(',', '.', (string) ($this->firma_font_size ?: 8.5)),
            'firma_left_margin'   => (float) str_replace(',', '.', (string) ($this->firma_left_margin ?: 11.80)),
        ]);

        // Gem / Opdater BrevFilter i databasen
        \App\Models\BrevFilter::updateOrCreate(
            ['brevID' => $this->brevId],
            [
                'adresse'   => $this->filter['adresse'] ?? true,
                'dato'      => $this->filter['dato'] ?? true,
                'navn'      => $this->filter['navn'] ?? true,
                'sagsnr'    => $this->filter['sagsnr'] ?? true,
                'emne'      => $this->filter['emne'] ?? true,
                'skjulalle' => $this->filter['skjulalle'] ?? false,
                'visalle'   => $this->filter['visalle'] ?? false,
            ]
        );

        $this->loadBreveList();
        $this->loadBrevTyperList();
        $this->loadBrev($this->brevId);

        $this->dispatch('toast', $toast->success('Skabelonen og brevhoved blev gemt'));
    }

    public function confirmDeleteBrev($id)
    {
        $brev = Brev::find($id);
        if ($brev) {
            $this->brevToDeleteId = $brev->id;
            $this->brevToDeleteTitle = $brev->titel;
            $this->showDeleteBrevModal = true;
        }
    }

    public function cancelDeleteBrev()
    {
        $this->showDeleteBrevModal = false;
        $this->brevToDeleteId = null;
        $this->brevToDeleteTitle = '';
    }

    public function executeDeleteBrev()
    {
        if ($this->brevToDeleteId) {
            Brev::where('id', $this->brevToDeleteId)->delete();
            $this->showDeleteBrevModal = false;
            $this->brevToDeleteId = null;
            $this->brevToDeleteTitle = '';
            $this->loadBreveList();
            if (!empty($this->breveList)) {
                $this->loadBrev($this->breveList[0]['id']);
            }
        }
    }

    public function getValidTokensProperty(): array
    {
        if (class_exists(BrevFeltIndstilling::class)) {
            return BrevFeltIndstilling::where('aktiv', true)->pluck('felt_navn')->toArray();
        }

        return [
            'today', 'aktiv', 'firmanavn', 'debitor_navn', 'debitor_adresse', 
            'debitor_postnr', 'debitor_postnummer', 'debitor_by', 'debitor_email', 
            'ktr', 'dato', 'sagsnr', 'restgaeld_dkg', 'restgaeld_kreditor'
        ];
    }

    public function resetTemplateLayout(): void
    {
        if (!$this->brevId) return;

        $brev = Brev::find($this->brevId);
        if ($brev && $brev->beskyttet) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Denne skabelon er beskyttet og kan ikke nulstilles!']);
            return;
        }

        $tekstUdenAbsolut = preg_replace('/style="[^"]*?(position|top|left|right|bottom)[^"]*?"/i', '', $this->tekst);

        $this->tekst = $tekstUdenAbsolut;
        $this->navn_top_margin = 5.45;
        $this->dato_margin_top = 7.57;
        $this->emne_top_margin = 8.91;
        $this->sub_emne_top_margin = 0.40;
        $this->body_margin_top = 1.00;
        $this->font_color = '#000000';
        $this->margin_left = 0;
        $this->margin_right = 0;

        $this->dispatch('toast', ['type' => 'success', 'message' => 'Layout og marginaler blev nulstillet. Husk at gemme!']);
    }

    // Åbn/luk Opret-modal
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

    // Opret selve brevet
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
            'emne'                 => '',
            'sub_emne'             => '',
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

    // Åbn/luk Omdøb-modal
    public function openRenameModal(): void
    {
        if (!$this->brevId) return;

        $brev = Brev::find($this->brevId);
        if ($brev) {
            $this->editTitle = $brev->titel;
        }

        $this->showRenameModal = true;
    }

    public function closeRenameModal(): void
    {
        $this->showRenameModal = false;
    }

    public function updateBrevTitle(): void
    {
        if (!$this->brevId || empty(trim($this->editTitle))) return;

        $brev = Brev::find($this->brevId);
        if ($brev) {
            $brev->titel = $this->editTitle;
            $brev->save();
            $this->loadBreveList();
            $this->closeRenameModal();
        }
    }
    
    public function getSkjulAltProperty(): bool
    {
        return $this->filter['skjulalle'] ?? false;
    }

    public function getVisAltProperty(): bool
    {
        return $this->filter['visalle'] ?? false;
    }

    public function getVisNavnProperty(): bool
    {
        return $this->visAlt || (!$this->skjulAlt && ($this->filter['navn'] ?? true));
    }

    public function getVisAdresseProperty(): bool
    {
        return $this->visAlt || (!$this->skjulAlt && ($this->filter['adresse'] ?? true));
    }

    public function getVisDatoProperty(): bool
    {
        return $this->visAlt || (!$this->skjulAlt && ($this->filter['dato'] ?? true));
    }

    public function getVisSagsnrProperty(): bool
    {
        return $this->visAlt || (!$this->skjulAlt && ($this->filter['sagsnr'] ?? true));
    }

    public function getVisEmneProperty(): bool
    {
        return $this->visAlt || (!$this->skjulAlt && ($this->filter['emne'] ?? true));
    }

    public function getBrevVisningstilstandProperty(): array
    {
        $skjulAlt = $this->filter['skjulalle'] ?? false;
        $visAlt   = $this->filter['visalle'] ?? false;

        return [
            'skjulAlt' => $skjulAlt,
            'visAlt'   => $visAlt,
            'visNavn'    => $visAlt || (!$skjulAlt && ($this->filter['navn'] ?? true)),
            'visAdresse' => $visAlt || (!$skjulAlt && ($this->filter['adresse'] ?? true)),
            'visDato'    => $visAlt || (!$skjulAlt && ($this->filter['dato'] ?? true)),
            'visSagsnr'  => $visAlt || (!$skjulAlt && ($this->filter['sagsnr'] ?? true)),
            'visEmne'    => $visAlt || (!$skjulAlt && ($this->filter['emne'] ?? true)),
        ];
    }

    public function nulstilAlleMarginer()
    {
        // Opdaterer samtlige brevskabeloner i databasen på én gang
        Brev::query()->update([
            'navn_top_margin'     => 0,
            'dato_margin_top'     => 0,
            'emne_top_margin'     => 0,
            'sub_emne_top_margin' => 0,
            'body_margin_top'     => 0,
            'brevhoved_top_margin' => 0,
        ]);

        // Genindlæs det aktuelt valgte brev, så visningen opdateres med det samme
        if ($this->brevId) {
            $this->loadBrev($this->brevId);
        }

        session()->flash('message', 'Alle marginer er nulstillet til 0 for samtlig skabeloner.');
    }

    public function updatedNavnTopMargin($value)
    {
        $this->navn_top_margin = str_replace(',', '.', $value);
    }

    public function updatedDatoMarginTop($value)
    {
        $this->dato_margin_top = str_replace(',', '.', $value);
    }

    public function updatedEmneMarginTop($value)
    {
        $this->emne_top_margin = str_replace(',', '.', $value);
    }

    public function updatedSubEmneTopMargin($value)
    {
        $this->sub_emne_top_margin = str_replace(',', '.', $value);
    }

    public function updatedBodyMarginTop($value)
    {
        $this->body_margin_top = str_replace(',', '.', $value);
    }

    public function updatedFontColor(string $value): void
    {
        $this->font_color = $this->sanitizeFontColor($value);
    }

    public function updatedVisfirmabrevhoved(bool $value): void
    {
        if ($this->brevId) {
            Brev::whereKey($this->brevId)->update([
                'visfirmabrevhoved' => $value,
            ]);
        }
    }

    public function openBackupModal(): void
    {
        $this->exportScope = 'all';
        $this->exportSingleBrevId = $this->brevId
            ?? (!empty($this->breveList) ? (int) $this->breveList[0]['id'] : null);
        $this->importJsonFile = null;
        $this->overwriteExistingBreve = false;
        $this->loadServerBackups();
        $this->showBackupModal = true;
    }

    public function closeBackupModal(): void
    {
        $this->showBackupModal = false;
        $this->importJsonFile = null;
    }

    public function getAntalAlleBreveProperty(): int
    {
        return Brev::count();
    }

    public function getAntalBeskyttedeBreveProperty(): int
    {
        return Brev::where('beskyttet', 1)->count();
    }

    public function exportBreveJson()
    {
        $query = Brev::with('brevType')
            ->orderBy('brevpos')
            ->orderBy('id');

        if ($this->exportScope === 'protected') {
            $query->where('beskyttet', 1);
        }

        $breve = $query->get();

        if ($breve->isEmpty()) {
            $besked = $this->exportScope === 'protected'
                ? 'Der er ingen beskyttede breve at eksportere.'
                : 'Der er ingen breve at eksportere.';

            $this->dispatch('toast', ['type' => 'error', 'message' => $besked]);
            return null;
        }

        $filtersByBrevId = BrevFilter::whereIn('brevID', $breve->pluck('id'))
            ->get()
            ->keyBy('brevID');

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'scope'       => $this->exportScope,
            'count'       => $breve->count(),
            'breve'       => $breve->map(function (Brev $brev) use ($filtersByBrevId) {
                $data = $brev->toArray();
                unset($data['id'], $data['created_at'], $data['updated_at'], $data['brev_type']);

                $data['brevtype_navn'] = $brev->brevType?->navn;

                $filter = $filtersByBrevId->get($brev->id);
                $data['filter'] = $filter ? [
                    'adresse'   => (bool) $filter->adresse,
                    'dato'      => (bool) $filter->dato,
                    'navn'      => (bool) $filter->navn,
                    'sagsnr'    => (bool) $filter->sagsnr,
                    'emne'      => (bool) $filter->emne,
                    'skjulalle' => (bool) $filter->skjulalle,
                    'visalle'   => (bool) $filter->visalle,
                ] : null;

                return $data;
            })->values()->all(),
        ];

        $prefix = $this->exportScope === 'protected' ? 'beskyttede-breve' : 'alle-breve';
        $filename = $prefix . '-' . now()->format('Y-m-d-His') . '.json';

        return response()->streamDownload(
            function () use ($payload) {
                echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            },
            $filename,
            ['Content-Type' => 'application/json; charset=UTF-8']
        );
    }

    public function getAntalSkabelonerProperty(): int
    {
        return count($this->breveList);
    }

    public function getAntalBeskyttedeSkabelonerProperty(): int
    {
        return collect($this->breveList)->where('beskyttet', true)->count();
    }

    public function selectBrevTab(int $id): void
    {
        $this->settingsOpen = false;
        $this->loadBrev($id);
    }

    

    public function loadBrevTyperList(): void
    {
        $this->brevTyperList = BrevType::withCount('breve')
            ->orderBy('sorteringsorden')
            ->orderBy('navn')
            ->get()
            ->toArray();
    }

    public function openBrevTyperModal(): void
    {
        $this->newBrevTypeName = '';
        $this->editingBrevTypeId = null;
        $this->editingBrevTypeName = '';
        $this->loadBrevTyperList();
        $this->showBrevTyperModal = true;
    }

    public function closeBrevTyperModal(): void
    {
        $this->showBrevTyperModal = false;
        $this->newBrevTypeName = '';
        $this->editingBrevTypeId = null;
        $this->editingBrevTypeName = '';
    }

    public function createBrevType(ToastService $toast): void
    {
        $navn = trim($this->newBrevTypeName);

        if ($navn === '') {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Angiv et navn til brevtypen.']);
            return;
        }

        $findesAllerede = BrevType::whereRaw('LOWER(navn) = ?', [mb_strtolower($navn)])->exists();
        if ($findesAllerede) {
            $this->dispatch('toast', ['type' => 'error', 'message' => "Brevtypen '{$navn}' findes allerede."]);
            return;
        }

        $naesteSortering = ((int) BrevType::max('sorteringsorden')) + 1;

        BrevType::create([
            'navn'            => $navn,
            'sorteringsorden' => $naesteSortering,
            'aktiv'           => true,
        ]);

        $this->newBrevTypeName = '';
        $this->loadBrevTyperList();

        $this->dispatch('toast', $toast->success("Brevtypen '{$navn}' blev oprettet."));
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

    public function renameBrevType(ToastService $toast): void
    {
        if (!$this->editingBrevTypeId) {
            return;
        }

        $navn = trim($this->editingBrevTypeName);
        if ($navn === '') {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Brevtypen skal have et navn.']);
            return;
        }

        $type = BrevType::find($this->editingBrevTypeId);
        if (!$type) {
            return;
        }

        $dublet = BrevType::whereRaw('LOWER(navn) = ?', [mb_strtolower($navn)])
            ->where('id', '!=', $type->id)
            ->exists();

        if ($dublet) {
            $this->dispatch('toast', ['type' => 'error', 'message' => "En anden brevtype hedder allerede '{$navn}'."]);
            return;
        }

        $type->update(['navn' => $navn]);

        $this->editingBrevTypeId = null;
        $this->editingBrevTypeName = '';
        $this->loadBrevTyperList();

        $this->dispatch('toast', $toast->success("Brevtypen blev omdøbt til '{$navn}'."));
    }

    public function updatedSelectedBrevTypeFilter(): void
    {
        $this->loadBreveList();

        if (!empty($this->breveList)) {
            $ids = array_column($this->breveList, 'id');
            if (!in_array($this->brevId, $ids, true)) {
                $this->loadBrev($this->breveList[0]['id']);
            }
        }
    }

    public function loadBreveList(): void
    {
        $query = Brev::with('brevType')->orderBy('brevpos');

        if ($this->selectedBrevTypeFilter !== null && $this->selectedBrevTypeFilter !== '') {
            if ($this->selectedBrevTypeFilter === 'none') {
                $query->whereNull('brevtype_id');
            } else {
                $query->where('brevtype_id', (int) $this->selectedBrevTypeFilter);
            }
        }

        $this->breveList = $query->get()->toArray();
    }
    
    public function updatedBrevtypeId($value): void
    {
        $this->brevtype_id = ($value === '' || $value === null) ? '' : (int) $value;
    }

    public function getAktivBrevTypeNavnProperty(): ?string
    {
        if ($this->brevtype_id === '' || $this->brevtype_id === null) {
            return null;
        }

        $match = collect($this->brevTyperList)->firstWhere('id', (int) $this->brevtype_id);
        return $match['navn'] ?? null;
    }
    
    public function importBreveJson(ToastService $toast): void
    {
        $this->validate([
            'importJsonFile' => 'required|file|mimes:json,txt|max:10240',
        ]);

        try {
            $raw = file_get_contents($this->importJsonFile->getRealPath());
            $decoded = json_decode($raw, true);

            $items = is_array($decoded) && isset($decoded['breve']) && is_array($decoded['breve'])
                ? $decoded['breve']
                : (is_array($decoded) ? $decoded : null);

            if (!$items) {
                $this->dispatch('toast', ['type' => 'error', 'message' => 'Ugyldig JSON-fil: Kunne ikke læse brevskabeloner.']);
                return;
            }

            $columns = Schema::getColumnListing('breve');
            $feltMapping = [
                '{Statistik}' => '{restgaeld_dkg}',
                '{statistik}' => '{restgaeld_dkg}',
                '{restgaeld}'  => '{ialt}',
                '{email}'     => '{debitor_email}',
                '{Email}'     => '{debitor_email}',
            ];

            $oprettet = 0;
            $opdateret = 0;
            $sprungetOver = 0;
            $setTitlerIFil = [];
            $typeIdCache = [];

            DB::transaction(function () use (
                $items,
                $columns,
                $feltMapping,
                &$oprettet,
                &$opdateret,
                &$sprungetOver,
                &$setTitlerIFil,
                &$typeIdCache
            ) {
                foreach ($items as $item) {
                    $titel = trim((string) ($item['titel'] ?? ''));
                    if (!is_array($item) || $titel === '') {
                        continue;
                    }

                    // Bremse: spring dubletter med samme titel inden for selve JSON-filen over
                    $titelKey = mb_strtolower($titel);
                    if (isset($setTitlerIFil[$titelKey])) {
                        $sprungetOver++;
                        continue;
                    }
                    $setTitlerIFil[$titelKey] = true;

                    $filterData = is_array($item['filter'] ?? null) ? $item['filter'] : null;
                    $brevTypeNavn = trim((string) ($item['brevtype_navn'] ?? ''));

                    unset($item['id'], $item['created_at'], $item['updated_at'], $item['filter'], $item['brevtype_navn']);
                    $item['titel'] = $titel;

                    // Oversæt brevtype_navn til lokalt brevtype_id i dette miljø
                    $resolvedBrevTypeId = null;
                    if ($brevTypeNavn !== '') {
                        $typeKey = mb_strtolower($brevTypeNavn);

                        if (!array_key_exists($typeKey, $typeIdCache)) {
                            $existingType = BrevType::whereRaw('LOWER(navn) = ?', [$typeKey])->first();

                            if ($existingType) {
                                $typeIdCache[$typeKey] = (int) $existingType->id;
                            } else {
                                $nextSort = ((int) BrevType::max('sorteringsorden')) + 1;
                                $createdType = BrevType::create([
                                    'navn'            => $brevTypeNavn,
                                    'sorteringsorden' => $nextSort,
                                    'aktiv'           => true,
                                ]);
                                $typeIdCache[$typeKey] = (int) $createdType->id;
                            }
                        }

                        $resolvedBrevTypeId = $typeIdCache[$typeKey];
                    }

                    foreach (['tekst', 'emne', 'sub_emne'] as $felt) {
                        if (isset($item[$felt]) && is_string($item[$felt])) {
                            $item[$felt] = str_replace(
                                array_keys($feltMapping),
                                array_values($feltMapping),
                                $item[$felt]
                            );
                        }
                    }

                    if (isset($item['sub_emne'])) {
                        $item['sub_emne'] = strip_tags((string) $item['sub_emne']);
                    }

                    if (isset($item['font_color'])) {
                        $item['font_color'] = $this->sanitizeFontColor($item['font_color']);
                    }

                    $cleanRow = array_intersect_key($item, array_flip($columns));
                    $cleanRow['titel'] = $titel;
                    $cleanRow['tekst'] = (string) ($cleanRow['tekst'] ?? '');

                    if (in_array('brevtype_id', $columns, true)) {
                        $cleanRow['brevtype_id'] = $resolvedBrevTypeId;
                    }

                    if (in_array('emne', $columns, true) && (!array_key_exists('emne', $cleanRow) || $cleanRow['emne'] === null)) {
                        $cleanRow['emne'] = '';
                    }

                    if (in_array('sub_emne', $columns, true) && (!array_key_exists('sub_emne', $cleanRow) || $cleanRow['sub_emne'] === null)) {
                        $cleanRow['sub_emne'] = '';
                    }

                    $eksisterende = Brev::where('titel', $titel)->first();

                    if ($eksisterende) {
                        if (!$this->overwriteExistingBreve) {
                            $sprungetOver++;
                            continue;
                        }

                        $eksisterende->update($cleanRow);
                        $targetBrevId = $eksisterende->id;
                        $opdateret++;
                    } else {
                        $cleanRow['brevpos'] = $cleanRow['brevpos'] ?? (((int) Brev::max('brevpos')) + 1);
                        $cleanRow['brevtype'] = $cleanRow['brevtype'] ?? '0';

                        try {
                            $nyBrev = Brev::create($cleanRow);
                            $targetBrevId = $nyBrev->id;
                            $oprettet++;
                        } catch (\Illuminate\Database\QueryException $qe) {
                            // Hvis unik constraint (1062 / 23000) udløses, tæl som sprunget over
                            if (($qe->errorInfo[1] ?? null) === 1062 || str_contains($qe->getMessage(), '1062')) {
                                $sprungetOver++;
                                continue;
                            }
                            throw $qe;
                        }
                    }

                    if ($filterData && $targetBrevId) {
                        BrevFilter::updateOrCreate(
                            ['brevID' => $targetBrevId],
                            [
                                'adresse'   => (bool) ($filterData['adresse'] ?? true),
                                'dato'      => (bool) ($filterData['dato'] ?? true),
                                'navn'      => (bool) ($filterData['navn'] ?? true),
                                'sagsnr'    => (bool) ($filterData['sagsnr'] ?? true),
                                'emne'      => (bool) ($filterData['emne'] ?? true),
                                'skjulalle' => (bool) ($filterData['skjulalle'] ?? false),
                                'visalle'   => (bool) ($filterData['visalle'] ?? false),
                            ]
                        );
                    }
                }
            });

            $this->loadBrevTyperList();
            $this->loadBreveList();
            if ($this->brevId) {
                $this->loadBrev($this->brevId);
            } elseif (!empty($this->breveList)) {
                $this->loadBrev($this->breveList[0]['id']);
            }

            $this->closeBackupModal();

            $this->dispatch('toast', $toast->success(
                "Import fuldført: {$oprettet} oprettet, {$opdateret} opdateret, {$sprungetOver} sprunget over"
            ));
        } catch (\Throwable $e) {
            $this->dispatch('toast', ['type' => 'error', 'message' => 'Fejl ved import: ' . $e->getMessage()]);
        }
    }

    public function getAktivBrevTitelProperty(): string
    {
        if (trim($this->titel) !== '') {
            return $this->titel;
        }

        if ($this->brevId) {
            $match = collect($this->breveList)->firstWhere('id', $this->brevId);
            if (!empty($match['titel'])) {
                return $match['titel'];
            }
        }

        return 'Unavngivet skabelon';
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

        $msg = 'Eksporterede ' . count($items) . ' skabeloner til "' . $filename . '".';
        app(ToastService::class)->success($msg);
        $this->dispatch('toast', ['type' => 'success', 'message' => $msg]);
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

        DB::transaction(function () use ($records, &$imported, &$updated, &$skipped) {
            foreach ($records as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $titel = trim((string) ($row['titel'] ?? ''));
                if ($titel === '') {
                    continue;
                }

                $filterData = is_array($row['filter'] ?? null) ? $row['filter'] : null;
                $brevTypeNavn = trim((string) ($row['brev_type_navn'] ?? $row['brevtype_navn'] ?? ''));

                $brevTypeId = $row['brevtype_id'] ?? null;
                if ($brevTypeNavn !== '') {
                    $type = BrevType::firstOrCreate(['navn' => $brevTypeNavn]);
                    $brevTypeId = $type->id;
                }

                unset($row['brev_type_navn'], $row['brevtype_navn'], $row['filter'], $row['id'], $row['created_at'], $row['updated_at']);
                $row['titel'] = $titel;
                $row['brevtype_id'] = $brevTypeId;

                if (isset($row['font_color'])) {
                    $row['font_color'] = $this->sanitizeFontColor($row['font_color']);
                }

                $existing = Brev::where('titel', $titel)->first();

                if ($existing) {
                    if ($this->overwriteOnStorageImport) {
                        $existing->update($row);
                        $targetBrevId = $existing->id;
                        $updated++;
                    } else {
                        $skipped++;
                        continue;
                    }
                } else {
                    $row['brevpos'] = $row['brevpos'] ?? (((int) Brev::max('brevpos')) + 1);
                    $row['brevtype'] = $row['brevtype'] ?? '0';
                    $nyBrev = Brev::create($row);
                    $targetBrevId = $nyBrev->id;
                    $imported++;
                }

                if ($filterData && $targetBrevId) {
                    BrevFilter::updateOrCreate(
                        ['brevID' => $targetBrevId],
                        [
                            'adresse'   => (bool) ($filterData['adresse'] ?? true),
                            'dato'      => (bool) ($filterData['dato'] ?? true),
                            'navn'      => (bool) ($filterData['navn'] ?? true),
                            'sagsnr'    => (bool) ($filterData['sagsnr'] ?? true),
                            'emne'      => (bool) ($filterData['emne'] ?? true),
                            'skjulalle' => (bool) ($filterData['skjulalle'] ?? false),
                            'visalle'   => (bool) ($filterData['visalle'] ?? false),
                        ]
                    );
                }
            }
        });

        $this->loadBrevTyperList();
        $this->loadBreveList();

        if ($this->brevId) {
            $this->selectBrevTab($this->brevId);
        } elseif (!empty($this->breveList)) {
            $this->selectBrevTab((int) $this->breveList[0]['id']);
        }

        $msg = "Import gennemført: {$imported} oprettet, {$updated} opdateret, {$skipped} sprunget over.";
        app(ToastService::class)->success($msg);
        $this->dispatch('toast', ['type' => 'success', 'message' => $msg]);
    }
    
    public function cancelConfirmModal(): void
    {
        $this->showConfirmModal = false;
        $this->confirmAction = '';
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
            $this->confirmAction = 'export_storage';
            $this->confirmTitle = 'Bekræft Storage Export';
            $this->confirmMessage = $this->exportScope === 'protected'
                ? 'Er du sikker på, at du vil eksportere alle beskyttede brevskabeloner til Storage?'
                : 'Er du sikker på, at du vil eksportere alle brevskabeloner til Storage?';
            $this->confirmButtonText = 'Eksporter nu';
            $this->confirmVariant = 'primary';
            $this->showConfirmModal = true;
            return;
        }

        if ($action === 'import_storage') {
            if (empty($this->selectedStorageBackup)) {
                $this->dispatch('toast', [
                    'type' => 'warning',
                    'message' => 'Vælg en backup-fil før du importerer.',
                ]);
                return;
            }

            $this->confirmAction = 'import_storage';
            $this->confirmTitle = 'Bekræft Storage Import';
            $this->confirmMessage = 'Er du sikker på, at du vil importere skabeloner fra "' . $this->selectedStorageBackup . '"?';
            $this->confirmButtonText = 'Importer nu';
            $this->confirmVariant = 'primary';
            $this->showConfirmModal = true;
        }

        if ($action === 'export_single_brev') {
            if (!$this->exportSingleBrevId) {
                $this->dispatch('toast', [
                    'type' => 'warning',
                    'message' => 'Vælg en brevskabelon, der skal eksporteres.',
                ]);
                return;
            }

            $brevTitel = Brev::find($this->exportSingleBrevId)?->titel ?? 'valgt skabelon';
            $this->confirmAction = 'export_single_brev';
            $this->confirmTitle = 'Bekræft enkelt eksport';
            $this->confirmMessage = 'Er du sikker på, at du vil eksportere skabelonen "' . $brevTitel . '" til Storage?';
            $this->confirmButtonText = 'Eksporter skabelon';
            $this->confirmVariant = 'primary';
            $this->showConfirmModal = true;
        }
        if ($action === 'import_single_brev_storage') {
            if (empty($this->selectedStorageBackup) || empty($this->selectedSingleImportTitel)) {
                $this->dispatch('toast', [
                    'type' => 'warning',
                    'message' => 'Vælg både en backup-fil og en skabelon før import.',
                ]);
                return;
            }

            $this->confirmAction = 'import_single_brev_storage';
            $this->confirmTitle = 'Bekræft import af enkelt skabelon';
            $this->confirmMessage = 'Vil du importere skabelonen "' . $this->selectedSingleImportTitel . '" fra "' . $this->selectedStorageBackup . '"?';
            $this->confirmButtonText = 'Importer skabelon';
            $this->confirmVariant = 'primary';
            $this->showConfirmModal = true;
            return;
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
        elseif ($action === 'export_single_brev') {
            $this->exportSingleBrevToStorage();
        }
        elseif ($action === 'import_single_brev_storage') {
            $this->importSingleBrevFromStorage();
        }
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

    public function exportSingleBrevToStorage(): void
    {
        if (!$this->exportSingleBrevId) {
            app(ToastService::class)->warning('Ingen brevskabelon valgt til eksport.');
            return;
        }

        $brev = Brev::with('brevType')->find($this->exportSingleBrevId);

        if (!$brev) {
            app(ToastService::class)->error('Den valgte brevskabelon blev ikke fundet.');
            return;
        }

        $data = $brev->toArray();
        $data['brev_type_navn'] = $brev->brevType?->navn;
        unset($data['id'], $data['created_at'], $data['updated_at'], $data['brev_type']);

        $slug = Str::slug((string) $brev->titel) ?: 'skabelon';
        $filename = 'brev_single_' . $slug . '_' . now()->format('Y-m-d_His') . '.json';

        Storage::disk('local')->put(
            'brev_backups/' . $filename,
            json_encode([
                'exported_at' => now()->toIso8601String(),
                'scope'       => 'single',
                'brev_id'     => $brev->id,
                'count'       => 1,
                'breve'       => [$data],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        $this->loadServerBackups();
        $this->selectedStorageBackup = $filename;

        $msg = 'Eksporterede "' . $brev->titel . '" til "' . $filename . '".';
        app(ToastService::class)->success($msg);
        $this->dispatch('toast', ['type' => 'success', 'message' => $msg]);
    }

    public function updatedSelectedStorageBackup(): void
    {
        $this->loadBackupBreveOptions();
    }

    public function loadBackupBreveOptions(): void
    {
        $this->availableBackupBreve = [];
        $this->selectedSingleImportTitel = '';

        if (empty($this->selectedStorageBackup)) {
            return;
        }

        $path = 'brev_backups/' . basename($this->selectedStorageBackup);

        if (!Storage::disk('local')->exists($path)) {
            return;
        }

        $decoded = json_decode((string) Storage::disk('local')->get($path), true);
        $records = $decoded['breve'] ?? (is_array($decoded) ? $decoded : []);

        $titler = [];
        foreach ($records as $row) {
            if (!is_array($row)) {
                continue;
            }
            $titel = trim((string) ($row['titel'] ?? ''));
            if ($titel !== '') {
                $titler[$titel] = $titel;
            }
        }

        $this->availableBackupBreve = array_values($titler);
        if (!empty($this->availableBackupBreve)) {
            $this->selectedSingleImportTitel = $this->availableBackupBreve[0];
        }
    }

    public function importSingleBrevFromStorage(): void
    {
        if (empty($this->selectedStorageBackup)) {
            app(ToastService::class)->warning('Ingen backup-fil valgt.');
            return;
        }

        if (trim($this->selectedSingleImportTitel) === '') {
            app(ToastService::class)->warning('Vælg den brevskabelon, der skal importeres.');
            return;
        }

        $path = 'brev_backups/' . basename($this->selectedStorageBackup);

        if (!Storage::disk('local')->exists($path)) {
            app(ToastService::class)->error('Backup-filen blev ikke fundet på serveren.');
            return;
        }

        $decoded = json_decode((string) Storage::disk('local')->get($path), true);
        $records = $decoded['breve'] ?? (is_array($decoded) ? $decoded : []);

        $targetTitel = trim($this->selectedSingleImportTitel);
        $matchedRow = null;

        foreach ($records as $row) {
            if (is_array($row) && trim((string) ($row['titel'] ?? '')) === $targetTitel) {
                $matchedRow = $row;
                break;
            }
        }

        if (!$matchedRow) {
            app(ToastService::class)->error('Skabelonen "' . $targetTitel . '" blev ikke fundet i backup-filen.');
            return;
        }

        $statusText = '';

        DB::transaction(function () use ($matchedRow, $targetTitel, &$statusText) {
            $filterData = is_array($matchedRow['filter'] ?? null) ? $matchedRow['filter'] : null;
            $brevTypeNavn = trim((string) ($matchedRow['brev_type_navn'] ?? $matchedRow['brevtype_navn'] ?? ''));

            $brevTypeId = $matchedRow['brevtype_id'] ?? null;
            if ($brevTypeNavn !== '') {
                $type = BrevType::firstOrCreate(['navn' => $brevTypeNavn]);
                $brevTypeId = $type->id;
            }

            unset(
                $matchedRow['brev_type_navn'],
                $matchedRow['brevtype_navn'],
                $matchedRow['filter'],
                $matchedRow['id'],
                $matchedRow['created_at'],
                $matchedRow['updated_at']
            );

            $matchedRow['titel'] = $targetTitel;
            $matchedRow['brevtype_id'] = $brevTypeId;

            if (isset($matchedRow['font_color'])) {
                $matchedRow['font_color'] = $this->sanitizeFontColor($matchedRow['font_color']);
            }

            $existing = Brev::where('titel', $targetTitel)->first();

            if ($existing) {
                if (!$this->overwriteOnStorageImport) {
                    $statusText = 'sprunget over (findes allerede — slå overskriv til for at erstatte)';
                    return;
                }

                $existing->update($matchedRow);
                $targetBrevId = $existing->id;
                $statusText = 'opdateret';
            } else {
                $matchedRow['brevpos'] = $matchedRow['brevpos'] ?? (((int) Brev::max('brevpos')) + 1);
                $matchedRow['brevtype'] = $matchedRow['brevtype'] ?? '0';
                $nyBrev = Brev::create($matchedRow);
                $targetBrevId = $nyBrev->id;
                $statusText = 'oprettet';
            }

            if ($filterData && $targetBrevId) {
                BrevFilter::updateOrCreate(
                    ['brevID' => $targetBrevId],
                    [
                        'adresse'   => (bool) ($filterData['adresse'] ?? true),
                        'dato'      => (bool) ($filterData['dato'] ?? true),
                        'navn'      => (bool) ($filterData['navn'] ?? true),
                        'sagsnr'    => (bool) ($filterData['sagsnr'] ?? true),
                        'emne'      => (bool) ($filterData['emne'] ?? true),
                        'skjulalle' => (bool) ($filterData['skjulalle'] ?? false),
                        'visalle'   => (bool) ($filterData['visalle'] ?? false),
                    ]
                );
            }
        });

        $this->loadBrevTyperList();
        $this->loadBreveList();

        $importeretBrev = Brev::where('titel', $targetTitel)->first();
        if ($importeretBrev) {
            $this->selectBrevTab((int) $importeretBrev->id);
        }

        $msg = 'Skabelon "' . $targetTitel . '" ' . $statusText . '.';
        app(ToastService::class)->success($msg);
        $this->dispatch('toast', ['type' => 'success', 'message' => $msg]);
    }

    public function render()
    {
        return view('livewire.admin.breve.brev-manager');
    }
}