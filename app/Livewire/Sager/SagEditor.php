<?php

namespace App\Livewire\Sager;

use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\On;
use Livewire\Component;
use App\Models\Sager;
use App\Models\Konsulenter;
use Illuminate\Support\Facades\Storage;
use App\Models\Sagsbehandler;
use App\Models\Tokens;
use App\Models\Sagervalglistetype;
use App\Models\Sagervalgliste;
use App\Models\Kreditorer;
use App\Models\Debitorer;
use App\Models\Status;
use App\Models\Bemaerkning;
use App\Models\afslutning;
use App\Models\KTR;
use App\Models\udlaeg;
use App\Livewire\Forms\SagForm;
use Illuminate\Support\Facades\Auth;
use App\Models\SagerFieldSetting;
use App\Models\DebitorFieldSetting;
use DB;
use ReflectionClass;
use ReflectionProperty;
use Illuminate\Support\Collection;
use App\Models\Postnr;
use App\Models\Dialog;
use App\Models\SagActivity;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Hash;
use App\Models\SagLock;
use App\Models\SagEditRequest;
use Illuminate\Support\Facades\Broadcast;
use Livewire\WithFileUploads;
use App\Models\Dokument;
use Carbon\Carbon;
use App\Services\ToastService;
use App\Models\HovedKonsulent;
use App\Services\BelobService;

class SagEditor extends Component
{

    use WithFileUploads; // Gør det muligt at uploade filer med Livewire

    public ?int $sagId = null;

    public string $activeTab = 'stamdata';
    public bool $currentsagLocked = false;
    
    
    public $newDokument; // Binder til inputfeltet i formen
    
    public bool $showDeleteOptionsModal = false;
    public bool $showPermanentDeleteUnlockModal = false;
    public string $permanentDeleteUnlockCode = '';

    
    #[On('tab-changed')]
    public function setTab($tab): void
    {
        $this->activeTab = is_array($tab) ? ($tab['tab'] ?? 'stamdata') : $tab;
    }

    public ?Sager $sag = null;

    
    public bool $isSearchMode = false;

    public string $lockState = 'unlocked';

    public bool $hasLock = false;

    public bool $isLockedByOther = false;

    public bool $savedRecently = false;

    public string $reminderType = 'date'; // 'date' eller 'reason'

    public bool $showDeleteMessageModal = false;
    public ?int $messageToDeleteId = null;

    public ?int $selectedTargetUserId = null;

    public bool $showReopenModal = false;

    protected bool $ready = false;

    protected $listeners = [
        'kreditor-changed' => 'onKreditorChanged',
        'klientinformationUpdated' => 'refreshKlientinformation',
        'confirm-delete-message' => 'confirmDeleteMessage',
    ];

    protected bool $totalsReady = false;

    public bool $loading = true;
    
    public array $aliases = [];

    public Collection $financialFields;
    public Collection $relationFields;
    public Collection $generalFields;
    public float $restgaeldInk = 0; // restgæld inkl. inkassosalær
    
    public array $financialFieldNames = [];
    public array $selectOptions = [];

    public int $kreditorHighlightIndex = 0;
    public array $kreditorSuggestions = [];
    public bool $showKreditorDropdown = false;
    public string $kreditorSearch = '';
    public string $kreditor_navn_search = '';
    public array $debitorAliases = [];
    public array $debitorRequiredFields = [];

    public $sagerFieldSettings = [];
    public $debitorFieldSettings = [];

    public SagForm $form;
    public $isEditMode = false;
    public $message;
    public $token_id = '';

    // Calculation fields
    public float $hovedstol = 0;
    public float $renter = 0;
    public float $gebyr = 0;
    public float $ialt = 0;
    public float $indbetalt = 0;
    public float $restgaeld = 0;
    public $highlightIalt = false;
    public $highlightRestgaeld = false;
    public $visibleFields = [];
    public $requiredFields = [];
    public $fieldSettings = [];
    public $allDynamicFields = [];
    public $role;
    public array $columns = [];
    public array $readonlyFields = [];
    public $preparedFields = [];
    public array $renderFields = [];
    public array $bySuggestions = [];
    public bool $showByDropdown = false;
    public string $lastByValue = '';
    public $newMessages = 0;
    public $newKlientinformation = 0;
    public $klientinformationUnread = 0;
    public ?array $lock = null;

    public bool $showAfsluttetDateReminder = false;
    
    public bool $showUnlockModal = false;
    public string $unlock_code = '';
    
    public string $unlockCode = '';

    public bool $showTakeoverModal = false;

    public \Illuminate\Support\Collection $pendingRequests;

    public ?int $acceptedModalUntil = null;

    public ?\App\Models\SagEditRequest $myTakeoverRequest = null;

    public bool $showAcceptedModal = false;

    public function lockSag(): void
    {
        \App\Models\SagLock::updateOrCreate(
            ['sag_id' => $this->sag->id],
            [
                'user_id' => auth()->id(),
                'locked_at' => now(),
            ]
        );

        $this->syncLockState();
    }

    public function openUnlockModal(): void
    {
        $this->showUnlockModal = true;
    }

    public function unlockSag(): void
    {
        if (!$this->sag?->id) return;

        SagLock::where('sag_id', $this->sag->id)
            ->where('user_id', auth()->id())
            ->delete();

        $this->syncLockState();
    }

    public function refreshKlientinformation()
    {
        $this->dispatch('sager.klientinformation', 'updateUnreadCount');
    }
    
    protected function loadFormRelations()
    {
        if (!$this->sag) return;

        $this->form->sag = $this->sag;
        $this->form->sag_id = $this->sag->id;

        foreach (['status', 'bemaerkning', 'ktr', 'afslutning','konsulent','udlaeg'] as $relation) {
            $this->form->setRelation($relation, $this->sag);
        }
        
        $this->form->SetKreditor($this->sag);
        $this->form->SetSag($this->sag);
        $this->form->SetDebitor($this->sag);
    }

    protected function loadSelectOptions(): void
    {
        $this->selectOptions['konsulent'] = Konsulenter::query()
            ->leftJoin('skjult_konsulent', 'konsulenters.id', '=', 'skjult_konsulent_id')
            ->whereNull('skjult_konsulent_id')
            ->pluck('konsulenters.navn', 'konsulenters.id')
            ->toArray();

        if (!$this->sag->exists) {
            $this->form->konsulent = DB::table('hoved_konsulent')->value('hoved_konsulent_id');
        }

        $this->selectOptions['status']      = Cache::rememberForever('select.status', fn () => Status::pluck('tekst', 'id')->toArray());
        $this->selectOptions['bemaerkning'] = Cache::rememberForever('select.bemaerkning', fn () => Bemaerkning::pluck('tekst', 'id')->toArray());
        $this->selectOptions['afslutning']  = Cache::rememberForever('select.afslutning', fn () => Afslutning::pluck('tekst', 'id')->toArray());
        $this->selectOptions['ktr']         = Cache::rememberForever('select.ktr', fn () => Ktr::pluck('tekst', 'id')->toArray());
        $this->selectOptions['udlaeg']      = Cache::rememberForever('select.udlaeg', fn () => Udlaeg::pluck('tekst', 'id')->toArray());
    }

    public function updatedFormKreditorLotusID($lotusId)
    {
        if (!$lotusId) {
            $this->form->kreditor_navn = '';
            $this->form->sagsbehandler = null;
            $this->selectOptions['sagsbehandler'] = [];
            return;
        }

        $kreditor = Kreditorer::where('lotusID', $lotusId)
            ->with('hovedsagsbehandler')
            ->first();

        if (!$kreditor) {
            $this->form->kreditor_navn = '';
            $this->form->sagsbehandler = null;
            $this->selectOptions['sagsbehandler'] = [];
            return;
        }

        $this->form->kreditor_navn = $kreditor->navn;
        $this->selectOptions['sagsbehandler'] = Sagsbehandler::forKreditor($kreditor->id) ?? [];

        $firstHoved = $kreditor->hovedsagsbehandler->first();
        if ($firstHoved && array_key_exists($firstHoved->id, $this->selectOptions['sagsbehandler'])) {
            $this->form->sagsbehandler = $firstHoved->id;
            $this->form->kreditor = $kreditor->id;
        } else {
            $this->form->sagsbehandler = null;
        }
    }

    public function mount($sag = null, $isSearchMode = false)
    {
        $this->loading = true;

        // 🟢 Hvis sagen er slettet (ligger i papirkurven), skal den ikke kunne redigeres
        if ($sag instanceof Sager && $sag->trashed()) {
            abort(403, 'Denne sag er i papirkurven og kan ikke redigeres.');
        }

        // 🟢 Hvis sagen findes, sæt den, ellers opret en ny tom instans
        if ($sag instanceof Sager && $sag->exists) {
            $this->sag = $sag;
        } else {
            $this->sag = new Sager();
        }

        // 🟢 Kun load relationer hvis sagen rent faktisk findes i databasen!
        if ($this->sag->exists) {
            $this->sagId = $this->sag->id;
            $this->sag->load([
                'kreditor',
                'sagsbehandler',
                'debitor'
            ]);
        }

        $this->isEditMode = $this->sag->exists;

        // 🟢 ALT LÅSE- OG REDIGERINGSLOGIK KUN FOR EKSISTERENDE SAGER
        if ($this->isEditMode) {
            $lock = SagLock::where('sag_id', $this->sag->id)->first();

            if ($lock) {
                if ($lock->user_id === auth()->id()) {
                    $this->hasLock = true;
                    $this->isLockedByOther = false;
                } else {
                    $this->hasLock = false;
                    $this->isLockedByOther = true;
                    $this->lock = [
                        'user_name' => $lock->user?->name ?? 'Ukendt',
                    ];
                }
            } else {
                $this->hasLock = false;
                $this->isLockedByOther = false;
            }

            $kreditor = $this->sag->kreditor->first();
            if ($kreditor) {
                $this->hydrateFromKreditor($kreditor);
                $this->selectOptions['sagsbehandler'] = \App\Models\Sagsbehandler::forKreditor($kreditor->id) ?? [];
            } else {
                $this->selectOptions['sagsbehandler'] = [];
            }

            $this->acquireLock();
            $this->refreshBadge();

            SagActivity::updateOrCreate(
                [
                    'sag_id' => $this->sag->id,
                    'user_id' => auth()->id(),
                ],
                [
                    'last_viewed_at' => now(),
                    'heartbeat_at' => now(),
                    'is_editing' => true,
                ]
            );

            $this->syncLockState();
            $this->loadMyTakeoverRequest();

            $myLock = SagLock::where('sag_id', $this->sag->id)
                ->where('user_id', auth()->id())
                ->first();

            if ($myLock?->currentsag_locked) {
                $this->currentsagLocked = true;
            }
        } else {
            // Logik for NY sag (ingen låse, intet tjek på SagLock)
            $this->form->konsulent = null;
            $this->loadKonsulentOptions();
            $this->selectOptions['sagsbehandler'] = [];
        }

        // Fælles initialisering for både nye og eksisterende sager
        $this->loadFormRelations();
        $this->loadSelectOptions();

        // 🟢 Beregn og formater alle tal ved opstart
        $this->calculateTotals();
        $this->databaseValuePostnr();

        $this->kreditorSuggestions = [];
        $this->showKreditorDropdown = false;
        $this->isSearchMode = $isSearchMode;

        $this->loading = false;
        $this->pendingRequests = collect();
    }
    
    public function formatOnBlur(string $field): void
    {
        if (!property_exists($this->form, $field)) {
            return;
        }

        $value = $this->parseNumber($this->form->$field);
        $this->form->$field = $this->formatNumber($value);

        $this->calculateTotals();
    }

    public function updatedForm($value, $name): void
    {
        if ($name === 'postnr') {
            $postnr = trim((string) $value);

            if ($postnr === '') {
                return;
            }

            $by = \App\Models\Postnr::getByFromPostnr((int) $postnr);

            if (! empty($by)) {
                $this->form->by = $by;
            }

            return;
        }

        if (in_array($name, [
            'hovedstol',
            'renter',
            'gebyr',
            'indbetalt',
            'restgaeld_kreditor',
            'startgebyr',
            'n_mdlydelse',
        ])) {
            $this->calculateTotals();
            return;
        }

        if (in_array($name, ['afslutning', 'afsluttet', 'status'], true)) {
            if ($name === 'status') {
                $this->updateStatusHeader($value);
            }

            $this->validateClosingAndStatus(false);
            return;
        }
    }

    public function calculateTotals(): void
    {
        // Indtastede felter (A, B, C, F, G)
        $A_hovedstol = $this->parseNumber($this->form->hovedstol ?? 0);
        $B_renter    = $this->parseNumber($this->form->renter ?? 0);
        $C_gebyr     = $this->parseNumber($this->form->gebyr ?? 0);
        $F_indbetalt = $this->parseNumber($this->form->indbetalt ?? 0);
        $G_restKred  = $this->parseNumber($this->form->restgaeld_kreditor ?? 0);

        // Øvrige felter
        $startgebyr  = $this->parseNumber($this->form->startgebyr ?? 0);
        $n_mdlydelse  = $this->parseNumber($this->form->n_mdlydelse ?? 0);

        // 🟢 Formler jf. arket (D, E, H)
        $D_ialt          = $A_hovedstol + $B_renter + $C_gebyr;  // D = A + B + C
        $E_resterende    = $D_ialt - $F_indbetalt;               // E = D - F
        $H_restgaeldDkg  = $G_restKred + $C_gebyr;               // H = G + C

        // Gem formaterede tal i formularen
        $this->form->hovedstol          = $this->formatNumber($A_hovedstol);
        $this->form->renter             = $this->formatNumber($B_renter);
        $this->form->gebyr              = $this->formatNumber($C_gebyr);
        $this->form->indbetalt          = $this->formatNumber($F_indbetalt);
        $this->form->restgaeld_kreditor = $this->formatNumber($G_restKred);

        // Beregnede felter
        $this->form->ialt               = $this->formatNumber($D_ialt);
        $this->form->resterende         = $this->formatNumber($E_resterende);
        $this->form->restgaeld          = $this->formatNumber($E_resterende);
        $this->form->restgaeld_dkg      = $this->formatNumber($H_restgaeldDkg);

        // Øvrige felter
        $this->form->startgebyr         = $this->formatNumber($startgebyr);
        $this->form->n_mdlydelse        = $this->formatNumber($n_mdlydelse);
    }

    public function save(ToastService $toast)
    {
        try {
            // Validering og hentning af data
            $this->form->validate();
            $allData = $this->form->all();

            if (! ($this->sag instanceof Sager)) {
                $this->sag = new Sager();
                $isNew = true;
            } else {
                $isNew = ! $this->sag->exists;
            }

            // 🟢 SIKKER KONSULENT-GUARD (forhindrer SQL 1452 på sager_konsulent)
            $konsulentId = $this->form->konsulent;

            if (empty($konsulentId) && $isNew) {
                $hoved = HovedKonsulent::current();
                $konsulentId = $hoved?->konsulent_id ?? $hoved?->id;
            }

            if ($konsulentId && ! Konsulenter::whereKey($konsulentId)->exists()) {
                // Fallback til første eksisterende konsulent (eller null hvis tabellen er tom)
                $konsulentId = Konsulenter::query()->value('id');
            }

            $this->form->konsulent = $konsulentId ?: null;
            $allData['konsulent'] = $this->form->konsulent;

            // 🟢 AFSLUTTEDE SAGER MÅ IKKE BEHOLDE EN STATUS
            $isClosing = ! empty($this->form->afsluttet) || ! empty($this->form->afslutning);
            if ($isClosing) {
                $this->form->status = null;
                unset($allData['status']);
            }

            $this->sag->fill($allData);

            if (! $this->validateClosingAndStatus(true)) {
                return;
            }

            $this->sag->save();

            if ($isNew) {
                $token = Tokens::create([
                    'token'      => bin2hex(random_bytes(16)),
                    'created_at' => now(),
                ]);
                $this->sag->tokens()->sync([$token->id]);
            }

            if ($this->sag && $this->sag->exists) {
                if ($isClosing) {
                    $this->sag->status()->detach();
                } else {
                    $this->form->updateRelation('status', $this->sag->id);
                }

                // 'status' er bevidst udeladt her, så den ikke genindsættes på afsluttede sager
                $pivotRelations = ['bemaerkning', 'ktr', 'afslutning', 'udlaeg', 'sagsbehandler'];
                foreach ($pivotRelations as $relation) {
                    $this->form->updateRelation($relation, $this->sag->id);
                }

                // Håndtér konsulent-pivot sikkert efter foreign key-validering
                if ($this->form->konsulent && Konsulenter::whereKey($this->form->konsulent)->exists()) {
                    $this->sag->konsulent()->sync([$this->form->konsulent]);
                } else {
                    $this->sag->konsulent()->detach();
                }

                $debitorId = $this->form->UpdateDebitor($this->sag);
                if ($debitorId) {
                    $this->sag->debitor()->sync([$debitorId]);
                } else {
                    $this->sag->debitor()->detach();
                }

                // 🟢 KREDITOR RETTELSE: Slå kreditor op via lotusID og synkroniser korrekt
                $kreditorId = null;
                if (! empty($this->form->kreditor_lotusID)) {
                    $kreditor = Kreditorer::where('lotusID', $this->form->kreditor_lotusID)->first();
                    $kreditorId = $kreditor?->id;
                }

                if ($kreditorId) {
                    $this->sag->kreditor()->sync([$kreditorId]);
                } else {
                    $this->sag->kreditor()->detach();
                }

                $sagsbehandlerId = $this->form->UpdateSagsbehandler();
                if ($sagsbehandlerId) {
                    $this->sag->sagsbehandler()->sync([$sagsbehandlerId]);
                } else {
                    $this->sag->sagsbehandler()->detach();
                }
            }

            // Marker at sagen er gemt (Viser grøn knap)
            $this->savedRecently = true;
            $this->js('setTimeout(() => { $wire.savedRecently = false; }, 2500)');

            // Opdater aktivitet FØR eventuel nulstilling (så $this->sag ikke er null)
            if ($this->sag && $this->sag->id) {
                SagActivity::where('sag_id', $this->sag->id)
                    ->where('user_id', auth()->id())
                    ->update([
                        'last_edited_at' => now(),
                    ]);
            }

            // 🟢 NULSTILLING OG TOAST FOR NYE SAGER
            if ($isNew) {
                $this->sag = new Sager();
                $this->form->reset();

                session()->flash('toast', $toast->success('Sagen blev oprettet med succes!'));

                if (auth()->user()->hasRole('Admin')) {
                    return redirect()->route('sager.index');
                }

                return redirect()->route('medarbejder.sager.index');
            }

            // 🟢 TOAST-LOGIK FOR EKSISTERENDE SAGER (Edit)
            if ($this->sag->wasChanged('afsluttet')) {
                if (! empty($this->form->afsluttet)) {
                    $this->dispatch('toast', [
                        'message' => 'Sagen er gemt og markeret som AFSLUTTET.',
                        'type'    => 'success',
                    ]);
                } else {
                    $this->dispatch('toast', [
                        'message' => 'Afslutningsdatoen blev fjernet – sagen er nu aktiv igen.',
                        'type'    => 'warning',
                    ]);
                }
            } elseif (! empty($this->form->afsluttet)) {
                $this->dispatch('toast', [
                    'message' => 'Sagen er gemt (AFSLUTTET).',
                    'type'    => 'success',
                ]);
            } else {
                $this->dispatch('toast', $toast->success('Sagen er gemt.'));
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->dispatch('toast', [
                'message' => 'Tjek dine inputfelter! Fejlbeskrivelse: ' . $e->getMessage(),
                'type'    => 'error',
            ]);
        } catch (\Exception $e) {
            \Log::error('Sag save error: ' . $e->getMessage());
            $this->dispatch('toast', [
                'message' => $e->getMessage(),
                'type'    => 'error',
            ]);
        }
    }

    public function render()
    {
    // Sørg for at synkronisere låsetilstanden, hvis sagen eksisterer
    if ($this->sag?->exists && $this->sag->id) {
        $this->syncLockState();
    }

    if ($this->showAcceptedModal && $this->acceptedModalUntil) {
        if (now()->timestamp >= $this->acceptedModalUntil) {
            $this->showAcceptedModal = false;
            $this->acceptedModalUntil = null;
        }
    }

    if ($this->sag?->exists && $this->sag->isEligibleForGdprDeletion()) {
        abort(403, 'Adgang nægtet: Sagen har overskredet GDPR 5-års grænsen og er låst for visning indtil anonymisering/sletning.');
    }

    return view('livewire.sager.sag-editor');
}

    protected function loadKonsulentOptions(): void
    {
        $allKonsulenter = Konsulenter::all()->filter(function ($k) {
            return !$k->isSkjult();
        });

        $this->selectOptions['konsulent'] = $allKonsulenter->pluck('navn', 'id')->toArray();

        if (!$this->sag || !$this->sag->exists) {
            $hoved = Konsulenter::all()->firstWhere(fn($k) => $k->isHoved());
            if ($hoved) {
                $this->form->konsulent = $hoved->id;
            }
        }
    }

    protected function hydrateFromKreditor(Kreditorer $kreditor): void
    {
        $this->form->kreditor = $kreditor->id;
        $this->form->kreditor_navn = $kreditor->navn;
        $this->form->kreditor_lotusID = $kreditor->lotusID;

        $this->selectOptions['sagsbehandler'] = Sagsbehandler::forKreditor($kreditor->id) ?? [];

        $saved = $this->sag?->sagsbehandler->first()?->id;

        $this->form->sagsbehandler =
            ($saved && isset($this->selectOptions['sagsbehandler'][$saved]))
                ? $saved
                : null;
    }

    protected function getSagsbehandlerOptions(int $kreditorId): array
    {
        return Cache::remember(
            "sagsbehandler.kreditor.$kreditorId",
            3600,
            fn () => Sagsbehandler::forKreditor($kreditorId) ?? []
        );
    }

    public function initTotals()
    {
        if ($this->totalsReady) return;

        $this->calculateTotals();
        $this->totalsReady = true;
    }

    
    public function databaseValuePostnr(): void
    {
        $postnr = trim((string) ($this->form->postnr ?? ''));

        if ($postnr === '') {
            return;
        }

        $by = \App\Models\Postnr::getByFromPostnr((int) $postnr);

        if (! empty($by)) {
            $this->form->by = $by;
        }
    }

    public function updatedFormPostnr($value): void
    {
        $postnr = trim((string) $value);
        $placeholder = 'Tryk pil ned for at vælge by eller skriv en værdi i postnummer feltet!';
        $currentBy = trim((string) ($this->form->by ?? ''));

        if ($postnr === '') {
            return;
        }

        if ($currentBy === '' || $currentBy === $placeholder) {
            $by = \App\Models\Postnr::getByFromPostnr((int) $postnr);

            if (! empty($by)) {
                $this->form->by = $by;
            }
        }
    }

    public function updatedFormBy($value): void
    {
        // Ingen auto-overskrivning af postnr eller by, så manuel indtastning bevares.
        $this->bySuggestions = [];
        $this->showByDropdown = false;
    }

    public function selectBy(string $by, string $postnr): void
    {
        $this->form->by = $by;
        $this->form->postnr = $postnr;

        $this->bySuggestions = [];
        $this->showByDropdown = false;
    }

    protected function getPostnrIndex(): \Illuminate\Support\Collection
    {
        return \Illuminate\Support\Facades\Cache::remember('postnr.index', 86400, function () {
            return \App\Models\Postnr::select('by', 'postnr')
                ->get()
                ->map(fn ($r) => [
                    'by'     => $r->by,
                    'by_lc'  => mb_strtolower((string) $r->by),
                    'postnr' => (string) $r->postnr,
                ]);
        });
    }
    public function placeholder(array $params = [])
    {
        return view('livewire.sager.loading_sag');
    }


    public function updatedFormKreditorNavn($value): void
    {
        $term = trim(mb_strtolower($value));

        $this->kreditorSuggestions = [];
        $this->showKreditorDropdown = false;

        if (mb_strlen($term) < 1) {
            return;
        }

        $results = $this->getKreditorIndex()
            ->map(function ($row) use ($term) {
                $row['score'] = $this->fuzzyScore($term, $row['navn_lc']);
                return $row;
            })
            ->filter(fn ($row) => $row['score'] <= 25)
            ->sortBy('score')
            ->take(10)
            ->values();

        if ($results->isEmpty()) {
            return;
        }

        if ($results->count() === 1 && $results->first()['score'] <= 3) {
            $k = $results->first();

            $this->form->kreditor_navn    = $k['navn'];
            $this->form->kreditor_lotusID = $k['lotusID'];
            $this->form->kreditor         = $k['id'];

            $this->updatedFormKreditorLotusID($k['lotusID']);
            return;
        }

        $this->kreditorSuggestions = $results->toArray();
        $this->kreditorHighlightIndex = 0;
        $this->showKreditorDropdown = true;
    }

    public function selectKreditor(int $id): void
    {
        $k = collect($this->getKreditorIndex())
            ->firstWhere('id', $id);

        if (!$k) {
            return;
        }

        $this->form->kreditor          = $k['id'];
        $this->form->kreditor_navn     = $k['navn'];
        $this->form->kreditor_lotusID  = $k['lotusID'];

        $this->kreditorSuggestions = [];
        $this->showKreditorDropdown = false;

        $this->updatedFormKreditorLotusID($k['lotusID']);
    }

    protected function getKreditorIndex(): Collection
    {
        return Cache::rememberForever('kreditor.index', function () {
            return Kreditorer::query()
                ->select('id', 'navn', 'lotusID')
                ->get()
                ->map(fn ($k) => [
                    'id'        => $k->id,
                    'navn'      => $k->navn,
                    'navn_lc'   => mb_strtolower($k->navn),
                    'lotusID'   => $k->lotusID,
                ]);
        });
    }

    public function handleKreditorKeydown(string $key): void
    {
        if (!$this->showKreditorDropdown || empty($this->kreditorSuggestions)) {
            return;
        }

        $max = count($this->kreditorSuggestions) - 1;

        match ($key) {
            'ArrowDown' => $this->kreditorHighlightIndex = min(
                $this->kreditorHighlightIndex + 1,
                $max
            ),

            'ArrowUp' => $this->kreditorHighlightIndex = max(
                $this->kreditorHighlightIndex - 1,
                0
            ),

            'Enter' => $this->selectKreditor(
                $this->kreditorSuggestions[$this->kreditorHighlightIndex]['id']
            ),

            'Escape' => $this->closeKreditorDropdown(),

            default => null,
        };
    }

    public function closeKreditorDropdown(): void
    {
        $this->showKreditorDropdown = false;
        $this->kreditorSuggestions = [];
        $this->kreditorHighlightIndex = 0;
    }

    protected function fuzzyScore(string $needle, string $haystack): int
    {
        if (str_starts_with($haystack, $needle)) {
            return 0;
        }

        if (str_contains($haystack, $needle)) {
            return 5;
        }

        $distance = levenshtein($needle, $haystack);

        return $distance < 10 ? 10 + $distance : 100;
    }

    
    public function refreshBadge()
    {
        $dialog = Dialog::where('sag_id', $this->sag->id)
            ->where('type', 'klientinformation')
            ->first();

        if (!$dialog) {
            $this->klientinformationUnread = 0;
            return;
        }

        $this->klientinformationUnread = $dialog->unreadForUser(auth()->user());
    }

    public function releaseLock(): void
    {
        if (! $this->sag?->id || ! auth()->check()) {
            return;
        }

        app(SagLockService::class)->releaseForSagAndUser(
            sagId: (int) $this->sag->id,
            userId: (int) auth()->id(),
            respectCoffeeBreak: false
        );

        $this->hasLock = false;
        $this->isLockedByOther = false;
        $this->currentsagLocked = false;
        $this->lockState = 'unlocked';
        $this->lock = null;
    }
    
    public function acquireLock(): void
    {
        if (! $this->sag?->id) {
            return;
        }

        $maxHours = 6;
        $lock = SagLock::where('sag_id', $this->sag->id)->first();

        if ($lock && $lock->isExpired($maxHours)) {
            $lock->delete();
            $lock = null;
        }

        if ($lock) {
            if ($lock->user_id !== auth()->id()) {
                if (auth()->user()->hasRole(['Admin', 'admin'])) {
                    if (! $lock->currentsag_locked) {
                        $lock->update([
                            'user_id' => auth()->id(),
                            'locked_at' => now(),
                        ]);
                    }
                }
            } else {
                $lock->update([
                    'locked_at' => now(),
                ]);
            }
        } else {
            SagLock::create([
                'sag_id' => $this->sag->id,
                'user_id' => auth()->id(),
                'locked_at' => now(),
            ]);
        }

        $this->syncLockState();
    }

    public function heartbeat(): void
    {
        if (!$this->sag?->id) {
            return;
        }

        // 1. Opdatér låsens seneste aktivitet
        SagLock::where('sag_id', $this->sag->id)
            ->where('user_id', auth()->id())
            ->update([
                'locked_at' => now(),
            ]);

        // 2. Genindlæs låsens tilstand
        $lock = SagLock::where('sag_id', $this->sag->id)
            ->where('user_id', auth()->id())
            ->first();

        $this->currentsagLocked = (bool) $lock?->currentsag_locked;

        // 3. 🟢 HENT DE SENESTE OVERTAGELSES-ANMODNINGER
        $this->pendingRequests = SagEditRequest::where('sag_id', $this->sag->id)
            ->where('status', 'pending')
            ->with('requester')
            ->latest()
            ->get();

        // 4. 🟢 HVIS DER ER KOMMET NYE ANMODNINGER, ÅBN MODALEN AUTOMATISK
        if ($this->pendingRequests->isNotEmpty() && !$this->showTakeoverModal) {
            $this->showTakeoverModal = true;
        }

        $this->syncLockState();
        $this->loadMyTakeoverRequest();
    }

    public function rejectTakeover(int $requestId): void
    {
        SagEditRequest::where('id', $requestId)
            ->update(['status' => 'rejected']);

        // Nulstil/fjern øjeblikkeligt fra listen lokalt for at undgå UI-låsning
        $this->pendingRequests = $this->pendingRequests->reject(fn($r) => $r->id === $requestId);

        if ($this->pendingRequests->isEmpty()) {
            $this->showTakeoverModal = false;
        }
    }

    #[On('currentsagLockActivated')]
    public function activatecurrentsagLock(): void
    {
        SagLock::updateOrCreate(
            ['sag_id' => $this->sag->id, 'user_id' => auth()->id()],
            ['locked_at' => now()]
        );
    }

    #[On('verifycurrentsagUnlock')]
    public function verifycurrentsagUnlock(string $code): void
    {
        $hash = SystemSetting::where('key', 'global_unlock_code')->value('value');

        if ($hash && Hash::check($code, $hash)) {
            SagLock::where('sag_id', $this->sagId)
                ->where('user_id', auth()->id())
                ->delete();

            $this->dispatch('currentsagUnlockSuccess');
        } else {
            $this->dispatch('currentsagUnlockFailed');
        }
    }

    public function lockcurrentsag(): void
    {
        if (!$this->sag || !$this->sag->exists || !$this->sag->id) {
            $this->dispatch('toast', message: 'Du skal gemme sagen, før du kan holde kaffepause.', type: 'warning');
            return;
        }

        // Hent eksisterende eller opret ny
        $lock = SagLock::firstOrNew([
            'sag_id' => $this->sag->id,
        ]);

        $lock->user_id = auth()->id();
        $lock->currentsag_locked = true; // Sættes eksplizit til sand
        $lock->locked_at = now();
        $lock->save(); // Gemmer sikkert til databasen

        $this->currentsagLocked = true;
        $this->syncLockState();

        $this->dispatch('toast', message: 'Skærmen er låst (Kaffepause aktiv).', type: 'success');
    }

    public function unlockcurrentsag(): void
    {
        $hash = SystemSetting::get('global_unlock_code');

        if (!$hash || !Hash::check($this->unlockCode, $hash)) {
            $this->dispatch('toast',
                message: 'Forkert kode',
                type: 'error'
            );
            return;
        }

        SagLock::where('sag_id', $this->sag->id)
            ->where('user_id', auth()->id())
            ->update([
                'currentsag_locked' => false,
                'locked_at' => now(),
            ]);

        $this->currentsagLocked = false;
        $this->unlockCode = '';

        $this->dispatch('toast',
            message: 'Skærm låst op',
            type: 'success'
        );
    }

    public function acceptTakeover(int $requestId): void
    {
        $request = SagEditRequest::findOrFail($requestId);

        // 1. Slet eksisterende lås
        SagLock::where('sag_id', $this->sag->id)->delete();

        // 2. Opret ny lås til den bruger, der anmodede
        SagLock::create([
            'sag_id' => $this->sag->id,
            'user_id' => $request->requested_by,
            'locked_at' => now(),
        ]);

        // 3. Markér anmodningen som accepteret
        $request->update([
            'status' => 'accepted',
            'responded_at' => now(),
        ]);

        $this->showTakeoverModal = false;
        $this->syncLockState();

        $this->dispatch('toast', message: 'Overtagelse accepteret. Låsen er overdraget.', type: 'success');
    }

    public function getLockStateProperty(): string
    {
        if (!$this->sag?->id) return 'unlocked';

        $lock = SagLock::where('sag_id', $this->sag->id)->first();

        if (!$lock) return 'unlocked';

        return $lock->user_id === auth()->id()
            ? 'mine'
            : 'foreign';
    }

    public function getPendingRequestsProperty()
    {
        return SagEditRequest::where('sag_id', $this->sag->id)
            ->where('status', 'pending')
            ->with('requester')
            ->get();
    }

    public function loadMyTakeoverRequest(): void
    {
        if (!$this->sag?->id) {
            $this->myTakeoverRequest = null;
            return;
        }

        $this->myTakeoverRequest = SagEditRequest::where('sag_id', $this->sag->id)
            ->where('requested_by', auth()->id())
            ->latest()
            ->first();
    }

    public function requestTakeover(): void
    {
        if (! $this->sag?->id) {
            $this->dispatch('toast', message: 'Ingen aktiv sag fundet.', type: 'error');
            return;
        }

        // Tjek om brugeren allerede har en aktiv eller rejected anmodning
        $request = SagEditRequest::firstOrCreate(
            [
                'sag_id' => $this->sag->id,
                'requested_by' => auth()->id(),
            ],
            [
                'status' => 'pending',
            ]
        );

        // Hvis den var afvist eller behandlet tidligere, genåbn den som pending
        if ($request->status !== 'pending') {
            $request->update([
                'status' => 'pending',
                'created_at' => now(),
            ]);
        }

        $this->loadMyTakeoverRequest();
        $this->syncLockState();

        // 🟢 Giv øjeblikkelig visuel feedback til brugeren!
        $this->dispatch('toast', 
            message: 'Anmodning om overtagelse er sendt til ' . ($this->lock['user_name'] ?? 'brugeren') . '!', 
            type: 'success'
        );
    }

    public function continueAfterTakeoverAccepted(): void
    {
        if ($this->myTakeoverRequest?->status === 'accepted') {
            $this->myTakeoverRequest->delete();
            $this->myTakeoverRequest = null;
            $this->syncLockState();
            $this->redirect(request()->header('Referer'));
        }
    }

    public function getIsExpiringSoonProperty(): bool
    {
        if (!$this->sag?->exists) {
            return false;
        }

        return $this->sag->gdpr_status['code'] === 'warning';
    }

    /**
     * Tjekker i baggrunden om ANDRE brugere har anmodet om overtagelse
     */
    public function checkTakeoverRequests(): void
    {
        if (!$this->sag?->id) {
            return;
        }

        $newRequests = SagEditRequest::where('sag_id', $this->sag->id)
            ->where('requested_by', '!=', auth()->id())
            ->where('status', 'pending')
            ->with('requester')
            ->latest()
            ->get();

        // Hvis der er kommet NYE anmodninger, og modalen IKKE allerede er åben
        if ($newRequests->isNotEmpty()) {
            if ($this->pendingRequests->isEmpty() && !$this->showTakeoverModal) {
                $this->dispatch('play-knock-sound');
            }
            $this->pendingRequests = $newRequests;
            if (!$this->showTakeoverModal) {
                $this->showTakeoverModal = true;
            }
        } else {
            $this->pendingRequests = collect();
            if ($this->showTakeoverModal && $this->pendingRequests->isEmpty()) {
                $this->showTakeoverModal = false;
            }
        }

        // Tjek om din egen anmodning blev accepteret
        if ($this->myTakeoverRequest?->status === 'pending') {
            $this->loadMyTakeoverRequest();
            if ($this->myTakeoverRequest?->status === 'accepted') {
                $this->syncLockState();
                $this->dispatch('play-success-sound');
            }
        }
    }

    protected function syncLockState(): void
    {
            if (!$this->sag?->id) {
            $this->lockState = 'unlocked';
            $this->hasLock = false;
            $this->isLockedByOther = false;
            $this->currentsagLocked = false;
            return;
        }

        // Hent låsen for denne sag uanset hvem der ejer den
        $lock = SagLock::where('sag_id', $this->sag->id)->first();

        if ($lock && $lock->isExpired()) {
            $lock->delete();
            SagEditRequest::where('sag_id', $this->sag->id)
                ->where('status', 'pending')
                ->update(['status' => 'rejected']);

            $lock = null;
            $this->hasLock = false;
            $this->currentsagLocked = false;

            session()->flash('warning', 'Låsen på sagen er udløbet.');
            $this->redirectRoute('sager.index', navigate: true);
            return;
        }
        // 🟢 KAFFEPAUSE-TJEK:
        if ($lock) {
            if ($lock->user_id === auth()->id()) {
                // Hvis det er ADMINS EGEN lås, skal kaffepause-status respekteres (så admin kan låse sin egen skærm)
                $this->currentsagLocked = (bool) $lock->currentsag_locked;
            } else {
                // Hvis det er en ANDEN medarbejders lås, skal admin IKKE have kaffepause-blokering på skærmen
                $this->currentsagLocked = false;
            }
        } else {
            $this->currentsagLocked = false;
        }

        // VIGTIGT: Hent KUN anmodninger fra ANDRE brugere!
        $this->pendingRequests = SagEditRequest::where('sag_id', $this->sag->id)
            ->where('requested_by', '!=', auth()->id())
            ->where('status', 'pending')
            ->latest()
            ->get();

        if (!$lock) {
            $this->lockState = 'unlocked';
            $this->lock = null;
            return;
        }

        if ($lock->user_id === auth()->id()) {
            $this->lockState = 'mine';
            $this->hasLock = true;
            $this->isLockedByOther = false;
            $this->lock = null;
            return;
        }

        $this->lockState = 'foreign';
        $this->hasLock = false;
        $this->isLockedByOther = true;

        $this->lock = [
            'user_name' => $lock->user?->name ?? 'Ukendt',
        ];
    }

    /**
     * Hjælpemetode fra modalen: Sætter dags dato i Afsluttet-feltet
     */
    public function applyTodayAfsluttetDate(): void
    {
        $this->form->afsluttet = now()->format('Y-m-d');
        $this->showAfsluttetDateReminder = false;

        $this->dispatch('toast',
            message: 'Afslutningsdato sat til i dag. Husk at gemme sagen.',
            type: 'info'
        );

        $this->checkAfsluttetStatusConflict();
    }

    /**
     * Reagerer i realtid når afslutningsårsag vælges
     */
    
    /**
     * Reagerer i realtid når afslutningsdato vælges
     */
    
    public function uploadDokument()
    {
        $this->validate([
            'newDokument' => 'required|file|max:10240', // Maks 10MB
        ]);

        $file = $this->newDokument;
        $path = $file->store('dokumenter/' . $this->sag->id, 'public');

        Dokument::create([
            'sag_id'        => $this->sag->id,
            'file_name'     => $file->getClientOriginalName(),
            'file_path'     => $path,
            'file_size'     => $file->getSize(),
            'uploaded_date' => now(),
        ]);

        // Nulstil feltet efter upload
        $this->reset('newDokument');

        $this->dispatch('dokumentChanged');

        $this->dispatch('toast', [
            'message' => 'Dokumentet blev uploadet succesfuldt!',
            'type'    => 'success'
        ]);
    }

    // Håndtér sletning af dokument
    public function deleteDokument($dokumentId)
    {
        $dokument = Dokument::find($dokumentId);

        if ($dokument && $dokument->sag_id === $this->sag->id) {
            Storage::disk('public')->delete($dokument->file_path);
            $dokument->delete();

            $this->dispatch('toast', [
                'message' => 'Dokumentet blev slettet.',
                'type'    => 'success'
            ]);
        }
    }

    // Hent antallet af dokumenter til tælleren på fanen
    public function getDokumenterCountProperty()
    {
        return $this->sag->dokumenter()->count();
    }

    public function confirmDeleteSag()
    {
        $this->showDeleteOptionsModal = true;
    }

    public function cancelDeleteSag()
    {
        $this->showDeleteOptionsModal = false;
        $this->showPermanentDeleteUnlockModal = false;
        $this->permanentDeleteUnlockCode = '';
    }

    
    // 2. Gå videre til kodelås for permanent sletning
    public function promptPermanentDelete()
    {
        $this->showDeleteOptionsModal = false;
        $this->showPermanentDeleteUnlockModal = true;
    }

    public function moveToTrash()
    {
        if (!$this->sag || !$this->sag->exists) {
            return;
        }

        if (!auth()->user()->hasRole('Admin')) {
            $this->dispatch(
                'toast',
                message: 'Kun administratorer kan slette sager.',
                type: 'error',
                icon: 'warning'
            );

            return;
        }

        $sagId = $this->sag->id;

        Sager::where('id', $sagId)->delete();

        return $this->redirect(
            route('sager.index', [
                'papirkurv' => 1,
                'deleted' => 1,
            ]),
            navigate: true
        );
    }

    public function executePermanentDelete()
    {
        if (!$this->sag || !$this->sag->exists) return;

        $hash = SystemSetting::where('key', 'global_unlock_code')->value('value');

        if (!$hash || !Hash::check($this->permanentDeleteUnlockCode, $hash)) {
            $this->dispatch('toast', message: 'Forkert låsekode. Permanent sletning afbrudt.', type: 'error', icon: 'error');
            return;
        }

        $sagId = $this->sag->id;

        try {
            DB::transaction(function () use ($sagId) {
                $sag = Sager::withTrashed()->findOrFail($sagId);

                SagLock::where('sag_id', $sagId)->delete();
                
                if (class_exists(SagEditRequest::class)) {
                    SagEditRequest::where('sag_id', $sagId)->delete();
                }

                $sag->debitor()->detach();
                $sag->kreditor()->detach();
                $sag->sagsbehandler()->detach();
                $sag->konsulent()?->detach();
                $sag->tokens()->detach();

                $sag->status()->detach();
                $sag->ktr()->detach();
                $sag->bemaerkning()->detach();
                $sag->afslutning()->detach();
                $sag->udlaeg()->detach();

                $sag->dialogs()->delete();
                $sag->dokumenter()->delete();
                $sag->activities()->delete();

                $sag->forceDelete();
            });

        } catch (\Exception $e) {
            \Log::error("Permanent sletning fejlede for sag #{$sagId}: " . $e->getMessage());
            
            $this->dispatch('toast', 
                message: 'Fejl ved permanent sletning: ' . $e->getMessage(), 
                type: 'error', 
                icon: 'error'
            );
            return;
        }

        // 🟢 UDEN FOR try/catch: Tving en benhård HTTP-omdirigering igennem med query-parametre
        header("Location: " . route('sager.index', ['slettet' => 1, 'deleted' => 1]));
        exit;
    }

    // 1. Åbn modalen og gem ID'et
    public function confirmDeleteMessage(int $id): void
    {
        $this->messageToDeleteId = $id;
        $this->showDeleteMessageModal = true;
    }

    // 2. Udfør selve soft deleten og send en toast med "Fortryd" funktion
    public function executeDeleteMessage()
    {
        if (!$this->messageToDeleteId) return;

        // 🟢 Brug DialogMessage i stedet for Message
        $message = \App\Models\DialogMessage::withTrashed()->find($this->messageToDeleteId);

        if ($message) {
            $message->delete(); 

            $this->showDeleteMessageModal = false;
            $msgId = $this->messageToDeleteId;
            $this->messageToDeleteId = null;

            $this->dispatch('toast', [
                'message' => 'Beskeden blev flyttet til papirkurven.',
                'type' => 'success',
                'action' => [
                    'label' => 'Fortryd',
                    'method' => "restoreMessage({$msgId})"
                ]
            ]);
            
            // Opdater fanen så beskeden forsvinder fra listen
            $this->dispatch('dialogUpdated');
        }
    }

    public function restoreMessage(int $id)
    {
        $message = \App\Models\DialogMessage::withTrashed()->find($id);

        if ($message) {
            $message->restore();

            $this->dispatch('toast', [
                'message' => 'Sletning fortrydt – beskeden er gendannet.',
                'type' => 'info'
            ]);

            $this->dispatch('dialogUpdated');
        }
    }

    public function updateStatusHeader($value): void
    {
        $statusId = ($value === '' || $value === null) ? null : (int) $value;
        $this->form->status = $statusId;

        if ($this->sag?->exists) {
            $this->form->updateRelation('status', $this->sag);
            $this->sag->unsetRelation('status');
        }
    }

    public function adminForceTakeover(): void
    {
        // Tjek at brugeren rent faktisk er Admin
        if (!auth()->user()->hasRole('Admin')) {
            $this->dispatch('toast', message: 'Kun administratorer kan gennemtvinge overtagelse.', type: 'error');
            return;
        }

        if (!$this->sag?->id) {
            return;
        }

        // 1. Slet enhver eksisterende lås på sagen
        SagLock::where('sag_id', $this->sag->id)->delete();

        // 2. Afvis evt. udestående anmodninger, så tavlen er ren
        SagEditRequest::where('sag_id', $this->sag->id)
            ->where('status', 'pending')
            ->update(['status' => 'rejected']);

        // 3. Opret en ny lås til den administrator/medarbejder der udfører handlingen
        SagLock::create([
            'sag_id' => $this->sag->id,
            'user_id' => auth()->id(),
            'locked_at' => now(),
        ]);

        // 4. Opdater state og spil succeslyd
        $this->syncLockState();
        $this->dispatch('play-success-sound');
        
        $this->dispatch('toast', message: 'Admin har tvunget overtagelse af sagen. Du har nu låsen.', type: 'success');
    }

    public function adminReleaseLock(int $sagId): void
    {
        // Sikre at kun administratorer kan gøre dette
        if (!auth()->user()->hasRole('Admin')) {
            $this->dispatch('toast', message: 'Kun administratorer kan frigive låste sager.', type: 'error');
            return;
        }

        // Slet låsen og afvis eventuelle ventende anmodninger for denne sag
        SagLock::where('sag_id', $sagId)->delete();
        SagEditRequest::where('sag_id', $sagId)->update(['status' => 'rejected']);

        $this->dispatch('toast', message: 'Sagens lås er blevet frigivet af administrator.', type: 'success');
    }

    public function adminAssignSagToUser(): void
    {
        if (!auth()->user()->hasRole('Admin')) {
            $this->dispatch('toast', message: 'Kun administratorer kan overdrage sager.', type: 'error');
            return;
        }

        if (!$this->sag?->id || !$this->selectedTargetUserId) {
            $this->dispatch('toast', message: 'Vælg venligst en medarbejder.', type: 'error');
            return;
        }

        // 1. Slet eksisterende lås og udestående anmodninger
        SagLock::where('sag_id', $this->sag->id)->delete();
        SagEditRequest::where('sag_id', $this->sag->id)
            ->where('status', 'pending')
            ->update(['status' => 'rejected']);

        // 2. Opret en ny lås direkte til den valgte medarbejder
        SagLock::create([
            'sag_id' => $this->sag->id,
            'user_id' => $this->selectedTargetUserId,
            'locked_at' => now(),
        ]);

        $targetUser = \App\Models\User::find($this->selectedTargetUserId);
        $userName = $targetUser?->name ?? 'medarbejderen';

        $this->selectedTargetUserId = null;
        $this->syncLockState();

        $this->dispatch('toast', message: "Sagen er nu tildelt og låst til {$userName}.", type: 'success');
    }

    public function fillDummyData()
    {
        // 1. Sæt generelle stamdata-felter på formen
        $this->form->sagsnr = 'TEST-' . rand(1000, 9999);
        $this->form->hovedstol = '150000';
        $this->form->navn = 'Test Testesen';
        $this->form->adresse = 'Testvej 123';
        $this->form->postnr = '6400';
        $this->form->by = 'Sønderborg';
        $this->form->co = 'C/O Testfirma';
        $this->form->pnr = '123456-7890';
        
        // 2. Kontaktfelter (inkl. de nye felter)
        $this->form->email = 'test1@example.com';
        $this->form->email2 = 'test2@example.com';
        $this->form->tlf = '12345678';
        $this->form->tlf2 = '87654321';
        $this->form->mobil = '11223344'; // Hvor tlf3 = mobil
        
        // 3. Økonomi- og beløbsfelter
        $this->form->renter = '5000';
        $this->form->gebyr = '500';
        $this->form->startgebyr = '250';
        $this->form->restgaeld_dkg = '155750';
        $this->form->restgaeld_kreditor = '150000';
        $this->form->indbetalt = '10000';
        $this->form->resterende = '145750';
        $this->form->n_mdlydelse = '1500';
        
        // 4. Datoer og tekstfelter
        $this->form->modtaget = now()->format('Y-m-d');
        $this->form->fakturadato = now()->format('Y-m-d');
        $this->form->stelnr = 'STEL123456789';
        $this->form->fakturanr = 'FKT-9988';
        $this->form->kort_bemaerkning = 'Dette er en kort testbemærkning.';
        $this->form->kontakt_bemaerkning = 'Kontakt venligst efter kl. 14.';
        
        // Vis en bekræftelse via en toast
        $this->dispatch('toast', [
            'message' => 'Dummy-data er indsat i formularen!',
            'type'    => 'success'
        ]);
    }

    public function parseNumber(mixed $value): float
    {
        return app(BelobService::class)->parse($value);
    }

    public function formatNumber(mixed $value, int $decimals = 2): string
    {
        return app(BelobService::class)->format($value, $decimals);
    }

    #[On('release-sag-lock')]
    public function handleReleaseLock(): void
    {
        $this->releaseLock();
    }

    public function closeSag()
    {
        $this->releaseLock();

        $route = auth()->user()->hasRole('Admin')
            ? 'sager.index'
            : 'medarbejder.sager.index';

        return $this->redirect(route($route), navigate: true);
    }

    protected function checkStatusRequiredOnClosing(): void
    {
        $hasClosingInfo = !empty($this->form->afslutning) || !empty($this->form->afsluttet);

        if ($hasClosingInfo && empty($this->form->status)) {
            $this->reminderType = 'status';
            $this->showAfsluttetDateReminder = true;
        }
    }

    public function updatedFormAfslutning($value): void
    {
        if (!empty($value) && empty($this->form->afsluttet)) {
            $this->reminderType = 'date';
            $this->showAfsluttetDateReminder = true;
            return;
        }

        $this->checkStatusRequiredOnClosing();
    }

    public function updatedFormAfsluttet($value): void
    {
        if (!empty($value) && empty($this->form->afslutning)) {
            $this->reminderType = 'reason';
            $this->showAfsluttetDateReminder = true;
            return;
        }

        $this->checkStatusRequiredOnClosing();
    }

    protected function isUnderBehandlingStatus($statusId): bool
    {
        if (empty($statusId)) {
            return false;
        }

        $tekst = $this->selectOptions['status'][$statusId]
            ?? $this->selectOptions['status'][(string) $statusId]
            ?? \App\Models\Status::find($statusId)?->tekst
            ?? '';

        return strcasecmp(trim((string) $tekst), 'Under behandling') === 0;
    }

    protected function checkAfsluttetStatusConflict(): void
    {
        $isClosing = !empty($this->form->afsluttet) || !empty($this->form->afslutning);

        if ($isClosing && $this->isUnderBehandlingStatus($this->form->status)) {
            $this->reminderType = 'under_behandling';
            $this->showAfsluttetDateReminder = true;
        }
    }

    public function updatedFormStatus($value): void
    {
        $this->updateStatusHeader($value);
        $this->checkAfsluttetStatusConflict();
    }

    public function confirmModalStatus(): void
    {
        if ($this->reminderType === 'status' && empty($this->form->status)) {
            $this->dispatch('toast', [
                'message' => 'Vælg venligst en status før du bekræfter.',
                'type' => 'warning',
            ]);
            return;
        }

        if ($this->reminderType === 'under_behandling' && $this->isUnderBehandlingStatus($this->form->status)) {
            $this->dispatch('toast', [
                'message' => 'Vælg en anden status end Under behandling på en afsluttet sag.',
                'type' => 'warning',
            ]);
            return;
        }

        $this->updateStatusHeader($this->form->status);
        $this->showAfsluttetDateReminder = false;
    }

    protected function validateClosingAndStatus(bool $notify = false): bool
    {
        $hasAfslutning = !empty($this->form->afslutning);
        $hasAfsluttet  = !empty($this->form->afsluttet);
        $isClosing     = $hasAfslutning || $hasAfsluttet;

        // 1. Afslutningsårsag valgt uden afslutningsdato
        if ($hasAfslutning && !$hasAfsluttet) {
            $this->reminderType = 'date';
            $this->showAfsluttetDateReminder = true;

            if ($notify) {
                $this->dispatch('toast', [
                    'message' => 'Angiv en afslutningsdato, når der er valgt en afslutningsårsag.',
                    'type' => 'warning',
                ]);
            }

            return false;
        }

        // 2. Afslutningsdato angivet uden afslutningsårsag
        if ($hasAfsluttet && !$hasAfslutning) {
            $this->reminderType = 'reason';
            $this->showAfsluttetDateReminder = true;

            if ($notify) {
                $this->dispatch('toast', [
                    'message' => 'Vælg en afslutningsårsag, når der er angivet en afslutningsdato.',
                    'type' => 'warning',
                ]);
            }

            return false;
        }

        // 3. Afsluttet sag mangler status
        if ($isClosing && empty($this->form->status)) {
            $this->reminderType = 'status';
            $this->showAfsluttetDateReminder = true;

            if ($notify) {
                $this->dispatch('toast', [
                    'message' => 'Vælg en status før du gemmer en afsluttet sag.',
                    'type' => 'warning',
                ]);
            }

            return false;
        }

        // 4. Afsluttet sag må ikke stå som "Under behandling"
        if ($isClosing && $this->isUnderBehandlingStatus($this->form->status)) {
            $this->reminderType = 'under_behandling';
            $this->showAfsluttetDateReminder = true;

            if ($notify) {
                $this->dispatch('toast', [
                    'message' => 'En afsluttet sag må ikke have status "Under behandling".',
                    'type' => 'warning',
                ]);
            }

            return false;
        }

        return true;
    }

    public function confirmReopen(): void
    {
        $this->showReopenModal = true;
    }

    public function cancelReopen(): void
    {
        $this->showReopenModal = false;
    }

    public function reopenSag(): void
    {
        $sag = $this->sag ?? null;

        if ($sag) {
            // 1. Nulstil afsluttet-datoen på selve sagen
            $sag->update([
                'afsluttet' => null,
            ]);

            // 2. Fjern afslutningsrelationen i databasen via pivot-tabellen
            if (method_exists($sag, 'afslutning')) {
                $sag->afslutning()->detach();
            }

            // 3. Fjern status-relationen i databasen (hvis den også skal nulstilles)
            if (method_exists($sag, 'status')) {
                $sag->status()->detach();
            }
        }

        // 4. Nulstil formularens felter visuelt i Livewire
        $this->form->afsluttet = null;
        
        if (property_exists($this->form, 'afslutning')) {
            $this->form->afslutning = "";
        }

        if (property_exists($this->form, 'status') || property_exists($this->form, 'status_id')) {
            $this->form->status = ""; // eller $this->form->status_id = "";
        }

        $this->showReopenModal = false;

        $this->dispatch('toast', [
            'message' => 'Sagen er genåbnet og sat tilbage til aktiv.',
            'type' => 'success',
        ]);
    }
}