<?php

namespace App\Livewire\Medarbejder;

use App\Livewire\Concerns\SearchesSager;
use Illuminate\Support\Collection;
use Livewire\Component;

class SagSearch extends Component
{
    use SearchesSager;

    public string $quickQuery = '';

    /** @var Collection<int, \App\Models\Sager>|array */
    public $results = [];

    public int $total = 0;

    public ?int $activeSagId = null;

    public function mount(): void
    {
        $this->results = collect();
    }

    public function updatedQuickQuery(): void
    {
        $this->search();
    }

    public function search(): void
    {
        $term = trim($this->quickQuery);

        if ($term === '') {
            $this->results = collect();
            $this->total = 0;
            $this->activeSagId = null;
            return;
        }

        $this->results = $this->buildSagerSearchQuery($term)
            ->limit(50)
            ->get();

        $this->total = $this->results->count();
        $this->activeSagId = $this->results->first()?->id;
    }

    public function setActiveSag(int $sagId): void
    {
        $sag = collect($this->results)->firstWhere('id', $sagId);

        if (! $sag) {
            return;
        }

        $this->activeSagId = $sagId;
    }

    public function resetSearch(): void
    {
        $this->quickQuery = '';
        $this->results = collect();
        $this->total = 0;
        $this->activeSagId = null;
    }

    public function render()
    {
        return view('livewire.medarbejder.sag-search');
    }
}