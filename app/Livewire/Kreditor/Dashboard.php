<?php

namespace App\Livewire\Kreditor;

use Livewire\Component;
use Livewire\WithFileUploads;
use App\Models\Sager;
use App\Models\SagDokument;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use App\Models\afslutning;

class Dashboard extends Component
{
    use WithFileUploads;

    public $kreditor;
    public $afslutninger;
    public string $search = '';

    public bool $showDrawer = false;
    public ?Sager $activeSag = null;
    public $newDokument = null;

    public function performSearch()
    {
        $searchTerm = trim($this->search);

        if ($searchTerm === '') {
            return $this->redirectRoute('kreditor.search', navigate: true);
        }

        return $this->redirectRoute(
            'kreditor.search',
            ['search' => $searchTerm],
            navigate: true
        );
    }

    public function createSag()
    {
        return $this->redirectRoute('kreditor.sag.create', navigate: true);
    }

    public function openSag(int $sagId): void
    {
        $sag = $this->baseQuery()
            ->with(['debitor', 'ktr', 'dokumenter'])
            ->findOrFail($sagId);

        $this->activeSag = $sag;
        $this->newDokument = null;
        $this->showDrawer = true;
    }

    public function closeSag(): void
    {
        $this->showDrawer = false;
        $this->activeSag = null;
        $this->newDokument = null;
    }

    public function uploadDokument(): void
    {
        if (! $this->activeSag || ! $this->newDokument) {
            return;
        }

        $this->validate([
            'newDokument' => ['file', 'max:20480'],
        ]);

        $path = $this->newDokument->store("sager/{$this->activeSag->id}/dokumenter");

        SagDokument::create([
            'sag_id'    => $this->activeSag->id,
            'file_name' => $this->newDokument->getClientOriginalName(),
            'file_path' => $path,
            'file_size' => $this->newDokument->getSize(),
            'user_id'   => Auth::id(),
        ]);

        $this->newDokument = null;
        $this->activeSag->load('dokumenter');
        $this->dispatch('dokumentChanged');
    }

    public function deleteDokument(int $dokumentId): void
    {
        if (! $this->activeSag) {
            return;
        }

        $dok = $this->activeSag->dokumenter()->whereKey($dokumentId)->first();
        if (! $dok) {
            return;
        }

        if (! empty($dok->file_path) && Storage::exists($dok->file_path)) {
            Storage::delete($dok->file_path);
        }

        $dok->delete();
        $this->activeSag->load('dokumenter');
        $this->dispatch('dokumentChanged');
    }

    private function baseQuery()
    {
        return Sager::query()
            ->whereHas('kreditor', function ($query) {
                $query->where('kreditor_id', $this->kreditor->id);
            });
    }

    /**
     * Nøgletal til overblikskort
     */
    public function getActiveCountProperty(): int
    {
        return $this->baseQuery()->whereNull('afsluttet')->count();
    }

    public function getTotalHovedstolProperty(): float
    {
        return (float) $this->baseQuery()->whereNull('afsluttet')->sum('hovedstol');
    }

    public function getClosedCountProperty(): int
    {
        return $this->baseQuery()->whereNotNull('afsluttet')->count();
    }

    public function getRecentSagerProperty()
    {
        return $this->baseQuery()
            ->with(['debitor'])
            ->latest('created_at')
            ->take(5)
            ->get();
    }

    public function getChartDataProperty(): array
    {
        return [
            'labels' => array_keys($this->closedStats),
            'values' => array_values($this->closedStats),
        ];
    }

    public function showActive()
    {
        return $this->redirectRoute('kreditor.search', ['filter' => 'active'], navigate: true);
    }

    public function showClosed()
    {
        return $this->redirectRoute('kreditor.search', ['filter' => 'closed'], navigate: true);
    }

    public function showAll()
    {
        return $this->redirectRoute('kreditor.search', navigate: true);
    }

    public function getClosedStatsProperty(): array
    {
        $base = $this->baseQuery()
            ->whereNotNull('afsluttet')
            ->whereDate('afsluttet', '>=', now()->subDays(30));

        return $this->afslutninger
            ->mapWithKeys(function ($afslutning) use ($base) {
                $count = (clone $base)
                    ->whereHas('afslutning', function ($sub) use ($afslutning) {
                        $sub->whereKey($afslutning->id);
                    })
                    ->count();

                return [$afslutning->tekst => $count];
            })
            ->toArray();
    }

    public function mount()
    {
        abort_unless(auth()->user()->hasRole('Kreditor'), 403);

        $this->afslutninger = Afslutning::orderBy('tekst')->get();
        $this->kreditor = Auth::user()->kreditorer()->first();

        abort_unless($this->kreditor, 403);

        $this->search = request('search', '');
    }

    public function render()
    {
        return view('livewire.kreditor.dashboard');
    }
}