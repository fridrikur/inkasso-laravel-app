<?php

namespace App\Livewire;

use App\Livewire\Forms\SagForm;
use App\Models\Sager;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use Livewire\WithPagination;

class SagSearch extends Component
{
    use WithPagination;

    public SagForm $form;

    public string $quickQuery = '';

    public int $total = 0;

    public array $tabs = [];

    public ?int $activeTabId = null;

    public $results = [];

    public ?int $activeSagId = null;

    public bool $showResults = false;

    public bool $showByDropdown = false;

    public bool $isSearchMode = true;

    public function mount(): void
    {
        $this->results = collect();
    }

    public function updated(): void
    {
        $this->resetPage();

        if (! $this->hasAnySearchCriteria()) {
            $this->total = 0;
            return;
        }

        $this->total = $this->buildSearchQuery()->count();
    }

    public function search(): void
    {
        $this->resetPage();

        if (! $this->hasAnySearchCriteria()) {
            $this->results = collect();
            $this->total = 0;
            $this->activeSagId = null;
            $this->showResults = false;
            return;
        }

        $this->results = $this->buildSearchQuery()
            ->limit(50)
            ->get();

        $this->total = $this->results->count();
        $first = $this->results->first();
        $this->activeSagId = $first?->id;
        $this->showResults = true;
    }

    public function loadResults(): void
    {
        $this->search();
    }

    public function resetSearch(): void
    {
        $this->quickQuery = '';
        $this->form->reset();
        $this->results = collect();
        $this->total = 0;
        $this->activeSagId = null;
        $this->showResults = false;
        $this->resetPage();
    }

    protected function hasAnySearchCriteria(): bool
    {
        if (trim($this->quickQuery) !== '') {
            return true;
        }

        $filters = method_exists($this->form, 'toFilterArray')
            ? $this->form->toFilterArray()
            : [];

        return ! empty(array_filter($filters, fn ($v) => $v !== null && $v !== ''));
    }

    protected function buildSearchQuery(): Builder
    {
        $filters = method_exists($this->form, 'toFilterArray')
            ? $this->form->toFilterArray()
            : [];

        $query = Sager::query()->with([
            'debitor',
            'kreditor',
            'sagsbehandler',
            'status',
            'afslutning',
        ]);

        // Brug eksisterende scopeFilter hvis den findes, ellers fald tilbage til feltsøgning
        if (! empty(array_filter($filters)) && method_exists(Sager::class, 'scopeFilter')) {
            $query->filter($filters);
        }

        $term = trim($this->quickQuery);
        if ($term !== '') {
            $like = '%' . $term . '%';

            $query->where(function (Builder $q) use ($like) {
                $q->where('sagsnr', 'like', $like)
                    ->orWhere('stelnr', 'like', $like)
                    ->orWhere('fakturanr', 'like', $like)
                    ->orWhere('kort_bemaerkning', 'like', $like)
                    ->orWhereHas('debitor', function (Builder $dq) use ($like) {
                        $dq->where('navn', 'like', $like)
                            ->orWhere('adresse', 'like', $like)
                            ->orWhere('postnr', 'like', $like)
                            ->orWhere('by', 'like', $like)
                            ->orWhere('pnr', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhere('email2', 'like', $like)
                            ->orWhere('tlf', 'like', $like)
                            ->orWhere('tlf2', 'like', $like)
                            ->orWhere('mobil', 'like', $like);
                    })
                    ->orWhereHas('kreditor', function (Builder $kq) use ($like) {
                        $kq->where('navn', 'like', $like)
                            ->orWhere('lotusID', 'like', $like);
                    });
            });
        }

        return $query->latest('id');
    }

    public function setActiveSag(int $sagId): void
    {
        $sag = collect($this->results)->firstWhere('id', $sagId);
        if (! $sag) {
            return;
        }

        $this->activeSagId = $sagId;
    }

    public function openSag(int $sagId): void
    {
        $this->setActiveSag($sagId);
        $this->showResults = true;
    }

    public function mapSagToForm(Sager $sag): array
    {
        $debitor = $sag->debitor->first();
        $handler = $sag->sagsbehandler->first();
        $status  = $sag->status->first();

        return [
            'sagsnr'        => $sag->sagsnr,
            'stelnr'        => $sag->stelnr,
            'navn'          => $debitor?->navn,
            'co'            => $debitor?->co,
            'adresse'       => $debitor?->adresse,
            'postnr'        => $debitor?->postnr,
            'by'            => $debitor?->by,
            'pnr'           => $debitor?->pnr,
            'email'         => $debitor?->email,
            'tlf'           => $debitor?->tlf,
            'mobil'         => $debitor?->mobil,
            'hovedstol'     => $sag->hovedstol,
            'renter'        => $sag->renter,
            'gebyr'         => $sag->gebyr,
            'indbetalt'     => $sag->indbetalt,
            'status'        => $status?->id,
            'sagsbehandler' => $handler?->id,
        ];
    }

    public function render()
    {
        return view('livewire.sag-search');
    }
}