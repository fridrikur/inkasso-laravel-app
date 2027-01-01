<?php

namespace App\Livewire\Sager;

use App\Livewire\Concerns\SearchesSager;
use App\Models\Kreditorer;
use App\Models\Sager;
use App\Models\User;
use App\Traits\BuildsSagerQuery;
use App\Traits\HasCrudModal;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;
use Illuminate\Database\Eloquent\Builder;

class SagerDataTable extends Component
{
    use WithPagination, BuildsSagerQuery, HasCrudModal, SearchesSager;

    public string $sortField = 'sagers.id';
    public string $sortDirection = 'desc';

    public $search = '';
    public $selectedKreditor = null;
    public $recordsByKreditor = [];
    public $mode = 'all';
    public $uiMode = 'full';
    public $kreditor = null;
    public $kreditors = [];

    public ?int $statusId = null;

    public int $perPage = 10;

    protected $paginationTheme = 'tailwind';
    public array $filters = [];

    public bool $showConfirmModal = false;
    public string $confirmAction = '';
    public string $confirmTitle = '';
    public string $confirmMessage = '';
    public string $confirmButtonText = 'Bekræft';
    public string $confirmVariant = 'danger';

    public string $tab = 'active'; // 'active' | 'expiring_soon' | 'expired' | 'all'

    #[Computed]
    public function trashCount(): int
    {
        $query = $this->baseQuery()->onlyTrashed();

        if ($this->selectedKreditor) {
            $query->whereHas('kreditor', fn ($k) => $k->where('kreditors.navn', $this->selectedKreditor));
        }

        return $query->count();
    }

    #[Computed]
    public function unreadCount(): int
    {
        $kreditorKey = $this->selectedKreditor ?: 'all';
        $cacheKey = "sager_unread_count:{$kreditorKey}";

        return (int) Cache::remember($cacheKey, now()->addSeconds(30), function () {
            $kreditorRoleId = $this->getKreditorRoleId();
            if (! $kreditorRoleId) {
                return 0;
            }

            $query = $this->applyUnreadMessagesExists($this->baseQuery(), $kreditorRoleId);

            if ($this->selectedKreditor) {
                $query->whereHas('kreditor', fn ($k) => $k->where('kreditors.navn', $this->selectedKreditor));
            }

            return $query->count();
        });
    }

    #[Url(as: 'papirkurv')]
    public bool $sag_smidt_i_papirkurven = false;

    #[Url(as: 'slettet')]
    public bool $sag_permanent_slettet = false;

    #[Computed]
    public function gdprExpiredCount(): int
    {
        $kreditorKey = $this->selectedKreditor ?: 'all';
        $cacheKey = "sager_gdpr_expired_count:{$kreditorKey}";

        return (int) Cache::remember($cacheKey, now()->addSeconds(60), function () {
            $query = Sager::query()->gdprExpired();

            if ($this->selectedKreditor) {
                $query->whereHas('kreditor', fn ($k) => $k->where('kreditors.navn', $this->selectedKreditor));
            }

            return $query->count();
        });
    }

    public function goToGdprRetention()
    {
        return redirect()->route('gdpr.sager.retention');
    }

    public function mount()
    {
        if (request()->query('papirkurv') == 1) {
            $this->sag_smidt_i_papirkurven = true;
        }

        if (request()->query('slettet') == 1 || request()->query('deleted') == 1) {
            $this->sag_permanent_slettet = true;
        }

        if ($this->uiMode === 'full') {
            $this->loadKreditorStats();
        }
    }

    public function resetForm(): void
    {
        $this->editingId = null;
    }

    public function loadItemData($id): void
    {
        // Ikke relevant for sager her, da redigering sker via sags-redigeringssiden
    }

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
        if (! $this->deletingId) {
            return;
        }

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
            DB::transaction(function () use ($sag) {
                $this->performPermanentDelete($sag);
            });

            $toastMsg = 'Sagen er slettet permanent.';
        } else {
            $sag->delete();
            $toastMsg = 'Sagen er lagt i papirkurven.';
        }

        $this->forgetUnreadCountCache();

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

    protected function getKreditorRoleId(): ?int
    {
        $id = Cache::remember('role_id_kreditor', now()->addHour(), function () {
            return Role::where('name', 'Kreditor')->value('id');
        });

        return $id !== null ? (int) $id : null;
    }

    protected function forgetUnreadCountCache(): void
    {
        Cache::forget('sager_gdpr_expired_count:all');
        if ($this->selectedKreditor) {
            Cache::forget("sager_gdpr_expired_count:{$this->selectedKreditor}");
        }
        Cache::forget('admin.dashboard.stats');
    }

    protected function applyUnreadMessagesExists($query, int $kreditorRoleId)
    {
        return $query->whereExists(function ($sub) use ($kreditorRoleId) {
            $sub->selectRaw('1')
                ->from('dialogs')
                ->join('dialog_messages', 'dialog_messages.dialog_id', '=', 'dialogs.id')
                ->join('users', 'users.id', '=', 'dialog_messages.sender_id')
                ->join('model_has_roles', function ($join) use ($kreditorRoleId) {
                    $join->on('model_has_roles.model_id', '=', 'users.id')
                        ->where('model_type', '=', User::class)
                        ->where('role_id', '=', $kreditorRoleId);
                })
                ->whereColumn('dialogs.sag_id', 'sagers.id')
                ->where('dialogs.type', '=', 'klientinformation')
                ->whereNull('dialog_messages.read_at')
                ->whereNull('dialog_messages.deleted_at')
                ->whereNull('users.deleted_at');
        });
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
                $kreditorRoleId = $this->getKreditorRoleId();
                if ($kreditorRoleId) {
                    $this->applyUnreadMessagesExists($query, $kreditorRoleId);
                } else {
                    $query->whereRaw('1 = 0');
                }
                break;

            case 'kreditor':
                if ($this->kreditor) {
                    $query->whereHas('kreditor', fn ($q) => $q->whereKey($this->kreditor->id));
                }
                break;

            case 'status':
                if ($this->statusId) {
                    $query->whereHas('status', fn ($s) => $s->where('status.id', $this->statusId));
                }
                break;

                case 'gdpr_expired':
                    $query->gdprExpired();
                break;
        }

        return $query;
    }

    protected function applyFilters($query)
    {
        if (! empty($this->search)) {
            $query = $this->applySagerQuickSearch($query, (string) $this->search);
        }

        if (! empty($this->selectedKreditor)) {
            $query->whereHas('kreditor', function ($k) {
                $k->where('kreditors.navn', $this->selectedKreditor);
            });
        }

        return $query;
    }

    public function placeholder()
    {
        return <<<'HTML'
        <div class="space-y-6 relative min-h-[60vh] animate-pulse">
            <div class="flex items-center gap-3 rounded-2xl bg-indigo-50/80 border border-indigo-100 p-4 text-indigo-900 shadow-sm">
                <div class="h-5 w-5 animate-spin rounded-full border-2 border-indigo-600 border-t-transparent shrink-0"></div>
                <div>
                    <p class="text-sm font-bold">Henter sagsarkiv og portefølje...</p>
                    <p class="text-xs text-indigo-700/80">Analyserer relationer, kreditorer og igangværende sager.</p>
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

        $this->forgetUnreadCountCache();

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

        DB::transaction(function () use ($sag) {
            $this->performPermanentDelete($sag);
        });

        $this->forgetUnreadCountCache();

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

        $this->resetPage();
    }

    public function filterByKreditor($kreditorNavn): void
    {
        $this->selectedKreditor = $kreditorNavn;
        $this->resetPage();
        $this->loadKreditorStats();
    }

    public function setMode(string $mode): void
    {
        $this->mode = $mode;

        $this->tab = match ($mode) {
            'active'       => 'active',
            'closed',
            'afsluttet'    => 'closed',
            'gdpr_expired' => 'expired',
            'all', 'full'  => 'all',
            default        => $this->tab,
        };

        $this->resetPage();
        $this->loadKreditorStats();
    }

    protected function applySorting(Builder $query, string $sortField, string $direction = 'asc'): Builder
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        $sortableColumns = [
            // Direkte kolonner på hovedtabellen
            'id'               => 'sagers.id',
            'sagsnr'           => 'sagers.sagsnr',
            'stelnr'           => 'sagers.stelnr',
            'fakturanr'        => 'sagers.fakturanr',
            'aktiv'            => 'sagers.aktiv',
            'kode'             => 'sagers.kode',
            'kort_bemaerkning' => 'sagers.kort_bemaerkning',
            'modtaget'         => 'sagers.modtaget',
            'senesterapport'   => 'sagers.senesterapport',
            'afsluttet'        => 'sagers.afsluttet',
            'betalt'           => 'sagers.betalt',
            'faktureret'       => 'sagers.faktureret',
            'fakturadato'      => 'sagers.fakturadato',
            'dato'             => 'sagers.dato',
            'created_at'       => 'sagers.created_at',

            // Joinede / relaterede kolonner (kun hvis tabellen faktisk er joinet eller aliaseret)
            'kreditor_navn'    => 'kreditors.navn',
            'kreditor_lotusID' => 'kreditors.lotusID',
            'by'               => 'postnr.by',
        ];

        $column = $sortableColumns[$sortField] ?? 'sagers.id';

        // Undgå at sortere på en joined tabel, hvis den ikke er med i queryens joins
        if (str_contains($column, '.')) {
            [$table, $field] = explode('.', $column, 2);

            if ($table !== 'sagers' && ! $this->hasJoinedTable($query, $table)) {
                return $query->orderBy('sagers.id', $direction);
            }
        }

        return $query->orderBy($column, $direction);
    }

    protected function hasJoinedTable(Builder $query, string $table): bool
    {
        $joins = $query->getQuery()->joins ?? [];

        foreach ($joins as $join) {
            if ($join->table === $table) {
                return true;
            }
        }

        return false;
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

        if (in_array($this->mode, ['all', 'full', 'active', 'closed', 'afsluttet'], true)) {
            $filteredQuery = $this->applyTabScope($filteredQuery, $this->tab);
        }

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
    }

    public function render()
    {
        $start = microtime(true);

        $baseModeQuery = $this->applyMode($this->baseQuery());

        // Kobl fanen på tabellen før filtre, sortering og paginering
        if (in_array($this->mode, ['all', 'full', 'active', 'closed', 'afsluttet'], true)) {
            $baseModeQuery = $this->applyTabScope($baseModeQuery, $this->tab);
        }

        $query = $this->applyFilters($baseModeQuery);

        $nonEmptyFilters = array_filter(
            $this->filters,
            fn ($v) => $v !== null && $v !== '' && $v !== []
        );

        if (! empty($nonEmptyFilters)) {
            $query = $this->applySagerFilters($query, $nonEmptyFilters);
        }

        $kreditorRoleId = $this->getKreditorRoleId();

        $allowedSortFields = [
            'sagers.id',
            'sagers.sagsnr',
            'modtaget',
            'sagers.created_at',
            'sagers.deleted_at',
        ];

        $sortField = in_array($this->sortField, $allowedSortFields, true)
            ? $this->sortField
            : 'sagers.id';

        $sortDirection = in_array(strtolower($this->sortDirection), ['asc', 'desc'], true)
            ? strtolower($this->sortDirection)
            : 'desc';

        $query = $query
            ->with([
                'debitor',
                'kreditor',
                'sagsbehandler',
                'ktr',
            ])
            ->withExists([
                'dialogs as has_unread_messages' => function ($q) use ($kreditorRoleId) {
                    if (! $kreditorRoleId) {
                        $q->whereRaw('1 = 0');
                        return;
                    }

                    $q->where('type', 'klientinformation')
                        ->whereHas('messages', function ($m) use ($kreditorRoleId) {
                            $m->whereNull('read_at')
                                ->whereNull('deleted_at')
                                ->whereIn('sender_id', function ($u) use ($kreditorRoleId) {
                                    $u->select('model_id')
                                        ->from('model_has_roles')
                                        ->where('model_type', User::class)
                                        ->where('role_id', $kreditorRoleId);
                                });
                        });
                },
            ]);

        if ($this->mode === 'trash' && $sortField === 'sagers.id') {
            $query->orderByDesc('sagers.deleted_at');
        } elseif ($this->sortField === 'kreditors.navn') {
            $query->orderBy('sagers.id', $sortDirection);
        } else {
            $query->orderBy($sortField, $sortDirection);
        }

        $sagers = $query->paginate($this->perPage);

        $time = round((microtime(true) - $start) * 1000, 2);

        logger()->info('SagerDataTable render time', [
            'time_ms' => $time,
            'mode' => $this->mode,
            'tab' => $this->tab,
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

    public function setTab(string $tab): void
    {
        $allowedTabs = ['active', 'closed', 'expiring_soon', 'expired', 'all'];

        $this->tab = in_array($tab, $allowedTabs, true) ? $tab : 'active';
        $this->mode = 'all'; // Nulstil special-mode som 'trash' eller 'unread_messages'
        $this->resetPage();
        $this->loadKreditorStats();
    }

    protected function applyTabScope(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'closed'        => $query->closed(),
            'expiring_soon' => $query->gdprExpiringSoon(),
            'expired'       => $query->gdprExpired(),
            'all'           => $query,
            default         => $query->active(),
        };
    }

    public function getTabCountsProperty(): array
    {
        $base = function () {
            $q = $this->applyFilters($this->baseSagerQuery());

            $nonEmptyFilters = array_filter(
                $this->filters,
                fn ($v) => $v !== null && $v !== '' && $v !== []
            );

            if (! empty($nonEmptyFilters)) {
                $q = $this->applySagerFilters($q, $nonEmptyFilters);
            }

            return $q;
        };

        return [
            'active'        => (clone $base())->active()->count('sagers.id'),
            'closed'        => (clone $base())->closed()->count('sagers.id'),
            'expiring_soon' => (clone $base())->gdprExpiringSoon()->count('sagers.id'),
            'expired'       => (clone $base())->gdprExpired()->count('sagers.id'),
            'all'           => (clone $base())->count('sagers.id'),
        ];
    }
}