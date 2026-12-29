<?php

namespace App\Livewire\Admin;

use App\Models\Debitorer;
use App\Models\Sager;
use App\Services\Sager\SagDiagnosisService;
use App\Services\Sager\SagRepairService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\WithPagination;

class SagDoctorDashboard extends Component
{
    use WithPagination;

    protected $paginationTheme = 'tailwind';

    public string $search = '';
    public string $activeTab = 'critical';

    public bool $showRepairModal = false;
    public array $activeRepairLog = [];
    public ?int $repairedSagId = null;

    public ?array $gdprInfo = null;

    public array $stats = [
        'critical' => 0,
        'missing_handler' => 0,
        'missing_status' => 0,
        'invalid_closure' => 0,
        'gdpr' => 0,
        'healthy' => 0,
    ];

    public function mount(SagDiagnosisService $doctor): void
    {
        $this->calculateStats();
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;
        $this->resetPage();
    }

    public function calculateStats(): void
    {
        $hasClosurePivot = $this->hasClosurePivot();

        // Hurtige SQL-tællinger i stedet for at loade alle modeller i hukommelsen
        $this->stats = [
            'critical' => Sager::query()->where(function ($q) {
                $q->whereNull('sagsnr')
                    ->orWhere('sagsnr', '')
                    ->orWhereDoesntHave('debitor')
                    ->orWhereDoesntHave('kreditor');
            })->count(),

            'missing_handler' => Sager::query()->where(function ($q) {
                $q->whereDoesntHave('sagsbehandler')
                    ->orWhereDoesntHave('konsulent');
            })->count(),

            'missing_status' => $this->scopeActiveSager(Sager::query())
                ->where(function ($q) {
                    $q->whereDoesntHave('status')
                        ->orWhereHas('status', null, '>', 1);
                })->count(),

            'invalid_closure' => $hasClosurePivot
                ? Sager::query()
                    ->whereNotNull('afsluttet')
                    ->whereDate('afsluttet', '!=', '1970-01-01')
                    ->whereDoesntHave('afslutning')
                    ->count()
                : 0,

            'gdpr' => $this->countGdprEligibleSager(),

            'healthy' => $this->scopeHealthySager(Sager::query(), $hasClosurePivot)->count(),
        ];
    }

    public function repairSag(int $sagId, SagRepairService $repairService): void
    {
        $sag = Sager::withTrashed()->find($sagId);

        if (! $sag) {
            return;
        }

        if ($sag->isEligibleForGdprDeletion()) {
            $this->dispatch('toast', [
                'message' => 'Handling afvist: Sagen har overskredet GDPR 5-års grænsen og skal behandles via GDPR Retention.',
                'type' => 'error',
            ]);
            return;
        }

        $this->activeRepairLog = $repairService->repair($sag);
        $this->repairedSagId = $sag->id;
        $this->showRepairModal = true;

        $this->calculateStats();
    }

    public function closeRepairModal(): void
    {
        $this->showRepairModal = false;
        $this->activeRepairLog = [];
        $this->repairedSagId = null;

        $this->calculateStats();
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function getResultsProperty()
    {
        $doctor = app(SagDiagnosisService::class);
        $hasClosurePivot = $this->hasClosurePivot();

        // ORPHANS
        if ($this->activeTab === 'orphans') {
            return Debitorer::doesntHave('sager')
                ->when($this->search, fn ($q) => $q->where('navn', 'like', "%{$this->search}%"))
                ->paginate(10, ['*'], 'orphansPage');
        }

        // DUPLIKATER
        if ($this->activeTab === 'duplicates') {
            $duplicates = Sager::query()
                ->select('sagsnr')
                ->whereNotNull('sagsnr')
                ->where('sagsnr', '!=', '')
                ->groupBy('sagsnr')
                ->havingRaw('COUNT(*) > 1')
                ->pluck('sagsnr');

            return Sager::query()
                ->whereIn('sagsnr', $duplicates)
                ->when($this->search, fn ($q) => $q->where('sagsnr', 'like', "%{$this->search}%"))
                ->with(['debitor', 'kreditor'])
                ->orderBy('sagsnr')
                ->paginate(10, ['*'], 'duplicatesPage');
        }

        // GDPR SAGER
        if ($this->activeTab === 'gdpr') {
            $ids = $this->getGdprEligibleIds($this->search);

            $query = Sager::withTrashed()
                ->whereIn('id', $ids ?: [0])
                ->with([
                    'debitor',
                    'kreditor',
                    'sagsbehandler',
                    'konsulent',
                    'status',
                    'afslutning',
                ]);

            $paginatedSager = $query->paginate(10);

            $diagnosedItems = $paginatedSager->getCollection()->map(function ($sag) use ($doctor) {
                $diag = $doctor->diagnose($sag);
                return (object) [
                    'sag' => $sag,
                    'score' => $diag['score'] ?? 0,
                    'healthy' => $diag['healthy'] ?? false,
                    'gdpr_locked' => true,
                    'issues' => collect($diag['issues'] ?? [])->map(fn ($i) => (object) $i),
                ];
            });

            return new LengthAwarePaginator(
                $diagnosedItems,
                $paginatedSager->total(),
                $paginatedSager->perPage(),
                $paginatedSager->currentPage(),
                ['path' => request()->url(), 'query' => request()->query()]
            );
        }

        // SAGER DIAGNOSE
        $query = Sager::query()->with([
            'debitor',
            'kreditor',
            'sagsbehandler',
            'konsulent',
            'status',
            'afslutning',
        ]);

        if (! empty(trim($this->search))) {
            $searchTerm = '%' . trim($this->search) . '%';
            $query->where(function ($q) use ($searchTerm) {
                $q->where('sagsnr', 'like', $searchTerm)
                    ->orWhere('id', 'like', $searchTerm)
                    ->orWhereHas('debitor', fn ($d) => $d->where('navn', 'like', $searchTerm))
                    ->orWhereHas('kreditor', fn ($k) => $k->where('navn', 'like', $searchTerm));
            });
        }

        $query->when($this->activeTab === 'missing_handler', function ($q) {
            $q->where(function ($sub) {
                $sub->whereDoesntHave('sagsbehandler')
                    ->orWhereDoesntHave('konsulent');
            });
        });

        $query->when($this->activeTab === 'missing_status', function ($q) {
            $this->scopeActiveSager($q)
                ->where(function ($sub) {
                    $sub->whereDoesntHave('status')
                        ->orWhereHas('status', null, '>', 1);
                });
        });

        $query->when($this->activeTab === 'invalid_closure', function ($q) use ($hasClosurePivot) {
            if (! $hasClosurePivot) {
                $q->whereRaw('1 = 0');
                return;
            }

            $q->whereNotNull('afsluttet')
                ->whereDate('afsluttet', '!=', '1970-01-01')
                ->whereDoesntHave('afslutning');
        });

        $query->when($this->activeTab === 'critical', function ($q) {
            $q->where(function ($sub) {
                $sub->whereNull('sagsnr')
                    ->orWhere('sagsnr', '')
                    ->orWhereDoesntHave('debitor')
                    ->orWhereDoesntHave('kreditor');
            });
        });

        $query->when($this->activeTab === 'healthy', function ($q) use ($hasClosurePivot) {
            $this->scopeHealthySager($q, $hasClosurePivot);
        });

        // Paginér FØR diagnosekørslen, så vi kun analyserer de 10 sager der vises på siden
        $paginatedSager = $query->paginate(10);

        $diagnosedItems = $paginatedSager->getCollection()->map(function ($sag) use ($doctor) {
            $diag = $doctor->diagnose($sag);
            return (object) [
                'sag' => $sag,
                'score' => $diag['score'] ?? 0,
                'healthy' => $diag['healthy'] ?? false,
                'gdpr_locked' => $sag->isEligibleForGdprDeletion(),
                'issues' => collect($diag['issues'] ?? [])->map(fn ($i) => (object) $i),
            ];
        });

        return new LengthAwarePaginator(
            $diagnosedItems,
            $paginatedSager->total(),
            $paginatedSager->perPage(),
            $paginatedSager->currentPage(),
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    public function openGdprInfo(int $sagId): void
    {
        $sag = Sager::withTrashed()->find($sagId);

        if (! $sag || ! $sag->isEligibleForGdprDeletion()) {
            return;
        }

        $this->gdprInfo = [
            'id' => $sag->id,
            'sagsnr' => $sag->sagsnr,
            'afsluttet' => optional($sag->afsluttet)->format('d-m-Y') ?? 'Ukendt',
            'deleted_at' => optional($sag->deleted_at)->format('d-m-Y') ?? 'Ikke i papirkurv',
        ];
    }

    private function countGdprEligibleSager(): int
    {
        if (Schema::hasColumn('sagers', 'gdpr_eligible')) {
            return Sager::withTrashed()->where('gdpr_eligible', true)->count();
        }

        return count($this->getGdprEligibleIds());
    }

    private function getGdprEligibleIds(string $search = ''): array
    {
        $ids = [];
        $trimmed = trim($search);

        Sager::withTrashed()
            ->select(['id', 'sagsnr', 'afsluttet', 'updated_at', 'created_at', 'deleted_at'])
            ->when($trimmed !== '', function ($q) use ($trimmed) {
                $term = '%' . $trimmed . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('sagsnr', 'like', $term)
                        ->orWhere('id', 'like', $term);
                });
            })
            ->chunkById(1000, function ($chunk) use (&$ids) {
                foreach ($chunk as $sag) {
                    if ($sag->isEligibleForGdprDeletion()) {
                        $ids[] = $sag->id;
                    }
                }
            });

        return $ids;
    }

    private function hasClosurePivot(): bool
    {
        return Schema::hasTable('sager_afslutning')
            && DB::table('sager_afslutning')->exists();
    }

    private function scopeActiveSager($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('afsluttet')
                ->orWhereDate('afsluttet', '1970-01-01');
        })->whereDoesntHave('afslutning');
    }

    private function scopeHealthySager($query, bool $hasClosurePivot)
    {
        return $query
            ->whereNotNull('sagsnr')
            ->where('sagsnr', '!=', '')
            ->whereHas('debitor')
            ->whereHas('kreditor')
            ->whereHas('sagsbehandler')
            ->whereHas('konsulent')
            ->where(function ($q) use ($hasClosurePivot) {
                // Enten aktiv med præcis 1 status...
                $q->where(function ($active) {
                    $this->scopeActiveSager($active)
                        ->whereHas('status', null, '=', 1);
                })
                // ...eller afsluttet (med gyldig afslutningsårsag, uden krav om status)
                ->orWhere(function ($closed) use ($hasClosurePivot) {
                    $closed->whereNotNull('afsluttet')
                        ->whereDate('afsluttet', '!=', '1970-01-01');

                    if ($hasClosurePivot) {
                        $closed->whereHas('afslutning');
                    }
                });
            });
    }

    public function render()
    {
        return view('livewire.admin.sag-doctor-dashboard', [
            'results' => $this->results,
            'orphanCount' => Debitorer::doesntHave('sager')->count(),
            'duplicateCount' => Sager::query()
                ->select('sagsnr')
                ->whereNotNull('sagsnr')
                ->where('sagsnr', '!=', '')
                ->groupBy('sagsnr')
                ->havingRaw('COUNT(*) > 1')
                ->toBase()
                ->get()
                ->count(),
        ]);
    }
}