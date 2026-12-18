<?php

namespace App\Livewire\Sager;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\On; 
use Livewire\Attributes\Computed;
use App\Models\Sager;
use App\Models\Kreditorer;
use App\Services\Search\SagerSearchService;
use App\Traits\BuildsSagerQuery;
use App\Traits\HasCrudModal; // 🟢 1. Tilføj trait
use Livewire\Attributes\Url; 
use Illuminate\Support\Facades\Log;

class SagerDataTable extends Component
{
    use WithPagination, BuildsSagerQuery, HasCrudModal; // 🟢 2. Indsæt trait

    public string $sortField = 'sagers.id';
    public string $sortDirection = 'desc';

    public $search = '';
    public $selectedKreditor = null;
    public $recordsByKreditor = [];
    public $mode = 'all';
    public $uiMode = 'full';
    public $modeCount = 0;
    public $kreditor = null;
    public $kreditors = [];

    public ?int $statusId = null;

    public int $perPage = 10; // 🟢 Tilføj denne for at undgå fejl med paginatoren

    protected $paginationTheme = 'tailwind';
    public array $filters = [];

    public bool $showConfirmModal = false;
    public string $confirmAction = '';
    public string $confirmTitle = '';
    public string $confirmMessage = '';
    public string $confirmButtonText = 'Bekræft';
    public string $confirmVariant = 'danger'; // 'danger' eller 'primary'

    #[Computed]
    public function modeCount(): int
    {
        $query = $this->applyMode($this->baseQuery());
        $query = $this->applyFilters($query);

        return $query->count();
    }

    /**
     * 🟢 Dynamisk computed property til papirkurv-tælleren
     */
    #[Computed]
    public function trashCount(): int
    {
        $query = $this->baseQuery()->onlyTrashed();

        if ($this->selectedKreditor) {
            $query->whereHas('kreditor', fn($k) => $k->where('kreditors.navn', $this->selectedKreditor));
        }

        return $query->count();
    }

    /**
     * 🟢 Dynamisk computed property til ulæste beskeder KUN fra Kreditorer
     */
    #[Computed]
    public function unreadCount(): int
    {
        $kreditorRoleId = \Spatie\Permission\Models\Role::where('name', 'Kreditor')->value('id');
        if (!$kreditorRoleId) {
            return 0;
        }

        $sagIdsSubquery = \DB::table('dialog_messages')
            ->join('dialogs', 'dialogs.id', '=', 'dialog_messages.dialog_id')
            ->join('users', 'users.id', '=', 'dialog_messages.sender_id')
            ->join('model_has_roles', function ($join) use ($kreditorRoleId) {
                $join->on('model_has_roles.model_id', '=', 'users.id')
                    ->where('model_has_roles.model_type', '=', \App\Models\User::class)
                    ->where('model_has_roles.role_id', '=', $kreditorRoleId);
            })
            ->whereNull('dialog_messages.read_at')
            ->whereNull('dialog_messages.deleted_at')
            ->whereNull('users.deleted_at')
            ->select('dialogs.sag_id')
            ->distinct();

        $query = $this->baseQuery()->whereIn('sagers.id', $sagIdsSubquery);

        if ($this->selectedKreditor) {
            $query->whereHas('kreditor', fn ($k) => $k->where('kreditors.navn', $this->selectedKreditor));
        }

        return $query->count();
    }

    #[Url(as: 'papirkurv')]
    public bool $sag_smidt_i_papirkurven = false;

    #[Url(as: 'slettet')]
    public bool $sag_permanent_slettet = false;

    

    public function mount()
    {
        if (request()->query('papirkurv') == 1) {
            $this->sag_smidt_i_papirkurven = true;
        }

        // 🟢 Læs direkte fra URL'en i stedet for sessionen
        if (request()->query('slettet') == 1 || request()->query('deleted') == 1) {
            $this->sag_permanent_slettet = true;
        }

        if ($this->uiMode === 'full') {
            $this->loadKreditorStats();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | HasCrudModal påkrævede metoder (selvom Sager ikke har form-modal her)
    |--------------------------------------------------------------------------
    */
    public function resetForm(): void
    {
        $this->editingId = null;
    }

    public function loadItemData($id): void
    {
        // Ikke relevant for sager her, da redigering sker via sags-redigeringssiden
    }

    /*
    |--------------------------------------------------------------------------
    | Sletning tilpasset HasCrudModal ($deletingId / $showDeleteModal)
    |--------------------------------------------------------------------------
    */
    public function confirmDeleteModal($id = null): void
    {
        $this->resetValidation();

        $sag = Sager::withTrashed()->find($id);

        if ($sag && $sag->isEligibleForGdprDeletion()) {
            $this->dispatch('toast', [
                'message' => 'Udløbne GDPR-sager må ikke sendes i papirkurven. De skal behandles via GDPR Retention.',
                'type' => 'error',
            ]);
            return;
        }

        $this->deletingId = $id;
        $this->showDeleteModal = true;
    }

    public function cancelDelete(): void
    {
        $this->showDeleteModal = false;
        $this->deletingId = null;
        $this->resetValidation();
    }

    public function deleteSag()
    {
        if (!$this->deletingId) return;

        $sag = Sager::withTrashed()->findOrFail($this->deletingId);

        if ($sag->isEligibleForGdprDeletion()) {
            $this->showDeleteModal = false;
            $this->dispatch('toast', [
                'message' => 'Handling afvist: Sagen har overskredet GDPR 5-års grænsen.',
                'type' => 'error',
            ]);
            return;
        }

        $this->showDeleteModal = false;

        if ($sag->trashed()) {
            // 🟢 Ryd relaterede tabeller op før permanent sletning (undgår foreign key fejl)
            \DB::transaction(function () use ($sag) {
                $sagId = $sag->id;

                \App\Models\SagLock::where('sag_id', $sagId)->delete();
                
                if (class_exists(\App\Models\SagEditRequest::class)) {
                    \App\Models\SagEditRequest::where('sag_id', $sagId)->delete();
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

            $toastMsg = 'Sagen er slettet permanent.';
        } else {
            $sag->delete();
            $toastMsg = 'Sagen er lagt i papirkurven.';
        }

        $this->dispatch('row-deleted', id: $this->deletingId);
        $this->dispatch('toast', [
            'message' => $toastMsg,
            'type' => 'success',
        ]);

        $this->deletingId = null;

        if ($this->uiMode === 'full') {
            $this->loadKreditorStats();
        }
    }

    // (Resten af dine eksisterende metoder som mount, baseQuery, render, restoreSag osv. bevares uændret herunder...)
    protected function query()
    {
        return Sager::query()
            ->with([
                'debitor',
                'kreditor',
                'ktr',
            ])
            ->when(
                trim($this->search) !== '',
                function ($query) {
                    $search = trim($this->search);

                    $query->where(function ($q) use ($search) {
                        $q->where('sagsnr', 'like', "%{$search}%")

                            ->orWhereHas(
                                'debitor',
                                function ($q) use ($search) {
                                    $q->where(
                                        'navn',
                                        'like',
                                        "%{$search}%"
                                    );
                                }
                            )

                            ->orWhereHas(
                                'kreditor',
                                function ($q) use ($search) {
                                    $q->where(
                                        'navn',
                                        'like',
                                        "%{$search}%"
                                    );
                                }
                            );
                    });
                }
            )
            ->orderBy(
                $this->sortField,
                $this->sortDirection
            )
            ->orderByDesc('id');
    }

    protected function baseQuery()
    {
        return $this->baseSagerQuery();
    }
    
    protected function applyMode($query)
    {
        switch ($this->mode) {
            case 'trash':
                $query->onlyTrashed()->latest('deleted_at');
                break;

            case 'closed':
            case 'afsluttet':
                $query->whereNotNull('sagers.afsluttet');
                break;

            case 'active':
                $query->whereNull('sagers.afsluttet');
                break;
            
            case 'unhandled':
                $query->where(function ($q) {
                    $q->whereDoesntHave('activities')
                      ->orWhereHas('activities', function ($sub) {
                          $sub->whereNull('last_viewed_at')
                              ->whereNull('last_edited_at')
                              ->whereNull('heartbeat_at')
                              ->where(function ($x) {
                                  $x->whereNull('is_editing')
                                    ->orWhere('is_editing', false);
                              });
                      });
                });
                break;

            case 'incoming':
                $query->where('sagers.created_at', '>=', now()->subDays(10))
                    ->orderByDesc('sagers.created_at');
                break;

            case 'live_editing':
                $query->whereHas('activities', function ($q) {
                    $q->where('is_editing', true)
                      ->where('heartbeat_at', '>=', now()->subMinutes(2));
                });
                break;

            case 'unread_messages':
                $query->whereHas('dialogs.messages', function ($q) {
                    $q->whereNull('read_at')
                      ->whereHas('sender.roles', fn($r) => $r->where('name', 'Kreditor'));
                });
                break;

            case 'kreditor':
                if ($this->kreditor) {
                    $query->whereHas('kreditor', fn ($q) => $q->whereKey($this->kreditor->id));
                }
                break;

            case 'status':
                if ($this->statusId) {
                    $query->whereHas('status', fn($s) => $s->where('status.id', $this->statusId));
                }
                break;
        }

        return $query;
    }

    protected function applyFilters($query)
    {
        if (!empty($this->search)) {
            $search = trim($this->search);
            $query->where(function ($sub) use ($search) {
                $sub->where('sagers.sagsnr', 'like', "%{$search}%")
                    ->orWhereHas('debitor', fn($d) => $d->where('debitors.navn', 'like', "%{$search}%"))
                    ->orWhereHas('kreditor', fn($k) => $k->where('kreditors.navn', 'like', "%{$search}%"));
            });
        }

        if (!empty($this->selectedKreditor)) {
            $query->whereHas('kreditor', function ($k) {
                $k->where('kreditors.navn', $this->selectedKreditor);
            });
        }

        return $query;
    }

    public function render()
    {
        $start = microtime(true);

        /*
        |--------------------------------------------------------------------------
        | Base query + mode
        |--------------------------------------------------------------------------
        */

        $baseModeQuery = $this->applyMode(
            $this->baseQuery()
        );

        /*
        |--------------------------------------------------------------------------
        | Filters & search
        |--------------------------------------------------------------------------
        */

        $query = $this->applyFilters($baseModeQuery);

        $query = app(SagerSearchService::class)
            ->apply($query, $this->filters);

        /*
        |--------------------------------------------------------------------------
        | Relations, unread messages & sorting
        |--------------------------------------------------------------------------
        */

        $kreditorRoleId = cache()->remember('role_id_kreditor', 3600, fn () =>
            \Spatie\Permission\Models\Role::where('name', 'Kreditor')->value('id')
        );

        $allowedSortFields = [
            'sagers.id',
            'sagers.sagsnr',
            'modtaget',
            'sagers.created_at',
            'sagers.deleted_at',
            'kreditors.navn',
        ];

        $sortField = in_array($this->sortField, $allowedSortFields, true)
            ? $this->sortField
            : 'sagers.id';

        $sortDirection = in_array(strtolower($this->sortDirection), ['asc', 'desc'], true)
            ? strtolower($this->sortDirection)
            : 'desc';

        // 🟢 Korrekt sortering på kreditor-navn via subquery (undgår MySQL DISTINCT fejl)
        if ($this->sortField === 'kreditors.navn') {
            $kreditorSubQuery = \DB::table('sager_kreditor')
                ->join('kreditors', 'kreditors.id', '=', 'sager_kreditor.kreditor_id')
                ->select('kreditors.navn')
                ->whereColumn('sager_kreditor.sag_id', 'sagers.id')
                ->orderBy('kreditors.navn', $this->sortDirection)
                ->limit(1);

            $query->orderBy($kreditorSubQuery, $this->sortDirection);
        } else {
            $query->orderBy($sortField, $sortDirection);
        }
        
        $query = $query
            ->with([
                'debitor',
                'kreditor',
                'sagsbehandler',
                'ktr',
            ])
            ->withExists([
                'dialogs as has_unread_messages' => function ($q) use ($kreditorRoleId) {
                    $q->whereHas('messages', function ($m) use ($kreditorRoleId) {
                        $m->whereNull('read_at')
                            ->whereIn('sender_id', function ($u) use ($kreditorRoleId) {
                                $u->select('model_id')
                                    ->from('model_has_roles')
                                    ->where('model_type', \App\Models\User::class)
                                    ->where('role_id', $kreditorRoleId);
                            });
                    });
                },
            ]);

        if ($this->mode === 'trash' && $sortField === 'sagers.id') {
            $query->orderByDesc('sagers.deleted_at');
        } else {
            $query->orderBy($sortField, $sortDirection);
        }

        $sagers = $query->paginate($this->perPage);

        /*
        |--------------------------------------------------------------------------
        | Debug timing
        |--------------------------------------------------------------------------
        */

        $time = round((microtime(true) - $start) * 1000, 2);

        logger()->info('SagerDataTable render time', [
            'time_ms' => $time,
            'mode' => $this->mode,
            'search' => $this->search,
            'filters' => $this->filters,
            'total' => $sagers->total(),
        ]);

        return view(
            'livewire.sager.sager-data-table',
            [
                'sagers' => $sagers,
                'modeCount' => $sagers->total(),
            ]
        );
    }   

    public function placeholder()
    {
        return <<<'HTML'
        <div class="space-y-6 relative min-h-[60vh] animate-pulse">
            {{-- Loader Besked Banner --}}
            <div class="flex items-center gap-3 rounded-2xl bg-indigo-50/80 border border-indigo-100 p-4 text-indigo-900 shadow-sm">
                <div class="h-5 w-5 animate-spin rounded-full border-2 border-indigo-600 border-t-transparent shrink-0"></div>
                <div>
                    <p class="text-sm font-bold">Henter sagsarkiv og portefølje...</p>
                    <p class="text-xs text-indigo-700/80">Analyserer relationer, kreditorer og igangværende sager.</p>
                </div>
            </div>

            {{-- Header Skeleton --}}
            <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                <div class="space-y-2">
                    <div class="h-8 w-64 bg-slate-200 rounded-xl"></div>
                    <div class="h-4 w-96 bg-slate-100 rounded-lg"></div>
                </div>
                <div class="h-11 w-32 bg-slate-200 rounded-xl"></div>
            </div>

            {{-- Tabs Skeleton --}}
            <div class="flex gap-2 border-b border-slate-200 pb-3">
                <div class="h-9 w-24 bg-slate-200 rounded-xl"></div>
                <div class="h-9 w-28 bg-slate-200 rounded-xl"></div>
                <div class="h-9 w-28 bg-slate-200 rounded-xl"></div>
            </div>

            {{-- Table Skeleton --}}
            <div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden p-6 space-y-4">
                <div class="h-10 w-full bg-slate-100 rounded-xl"></div>
                <div class="space-y-3">
                    <div class="h-12 w-full bg-slate-100 rounded-lg"></div>
                    <div class="h-12 w-full bg-slate-100 rounded-lg"></div>
                    <div class="h-12 w-full bg-slate-100 rounded-lg"></div>
                    <div class="h-12 w-full bg-slate-100 rounded-lg"></div>
                </div>
            </div>
        </div>
        HTML;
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
    }

    public function cancelConfirmModal(): void
    {
        $this->showConfirmModal = false;
        $this->confirmAction = '';
    }

    public function executeConfirmModal(): void
    {
        $action = $this->confirmAction;
        $this->cancelConfirmModal();

        if ($action === 'nulstil_marginer') {
            $this->nulstilAlleMarginer();
        } elseif ($action === 'import_storage') {
            $this->importFromStorage();
        }
    }

    public function restoreSag($id): void
    {
        $sag = Sager::onlyTrashed()->findOrFail((int) $id);
        $sag->restore();

        $this->dispatch('toast',
            message: 'Sag blev succesfuldt gendannet fra papirkurv.',
            type: 'success',
            icon: 'check'
        );
    }

    public function forceDeleteSag($id): void
    {
        $sag = Sager::onlyTrashed()->findOrFail((int) $id);

        if (! $sag->isEligibleForGdprDeletion()) {
            $this->dispatch('toast', [
                'message' => 'Sagen er ikke markeret til permanent GDPR-sletning.',
                'type' => 'error',
            ]);
            return;
        }

        \DB::transaction(function () use ($sag) {
            $this->performPermanentDelete($sag);
        });

        $this->dispatch('row-deleted', id: $sag->id);
        $this->dispatch('toast', [
            'message' => 'Sagen er slettet permanent (GDPR).',
            'type' => 'success',
        ]);

        if ($this->uiMode === 'full') {
            $this->loadKreditorStats();
        }
    }

    protected function performPermanentDelete(Sager $sag): void
    {
        $sagId = $sag->id;

        \App\Models\SagLock::where('sag_id', $sagId)->delete();

        if (class_exists(\App\Models\SagEditRequest::class)) {
            \App\Models\SagEditRequest::where('sag_id', $sagId)->delete();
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
    }

    public function sortBy(string $field): void
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }

        $this->resetPage(); // Nulstil paginering ved sortering
    }

    public function loadKreditorStats(): void
    {
        if ($this->uiMode === 'table') {
            return;
        }

        $this->kreditors = Kreditorer::query()
            ->select('id', 'navn')
            ->orderBy('navn')
            ->get();

        $filteredQuery = $this->applyMode($this->baseQuery());

        $counts = (clone $filteredQuery)
            ->join('sager_kreditor', 'sagers.id', '=', 'sager_kreditor.sag_id')
            ->reorder()
            ->select('sager_kreditor.kreditor_id')
            ->selectRaw('COUNT(DISTINCT sagers.id) as total')
            ->groupBy('sager_kreditor.kreditor_id')
            ->pluck('total', 'kreditor_id');

        $this->recordsByKreditor = $this->kreditors
            ->mapWithKeys(fn ($kreditor) => [
                $kreditor->navn => (int) ($counts[$kreditor->id] ?? 0),
            ])
            ->toArray();

        // 🟢 Inkluder også applyFilters her, så tælleren reagerer på søgning og kreditor-filter
        $fullyFilteredQuery = $this->applyFilters($filteredQuery);
        $this->modeCount = (clone $fullyFilteredQuery)->count();
    }

    public function filterByKreditor($kreditorNavn): void
    {
        $this->selectedKreditor = $kreditorNavn;
        $this->resetPage();
        $this->loadKreditorStats(); // 🟢 Opdater tællere ved kreditor-filter
    }
    
    public function setMode(string $mode): void
    {
        $this->mode = $mode;
        $this->resetPage();
        $this->loadKreditorStats(); // 🟢 Opdater tællere ved fane-skift
    }
 }