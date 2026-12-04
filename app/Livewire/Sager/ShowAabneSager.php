<?php

namespace App\Livewire\Sager;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\SagLock;
use App\Services\SagLockService;

class ShowAabneSager extends Component
{
    use WithPagination;

    public string $search = '';
    public bool $showReleaseModal = false;
    public ?int $lockIdToRelease = null;
    public string $releaseModalSagsnr = '';
    public string $releaseModalUserName = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public static function activeCount(): int
    {
        return auth()->check()
            ? SagLock::query()->active()->count()
            : 0;
    }

    protected function formatRelationName(mixed $relation, array $attributes = ['navn', 'name']): string
    {
        if (! $relation) {
            return '—';
        }

        if ($relation instanceof \Illuminate\Support\Collection) {
            $names = $relation->map(function ($item) use ($attributes) {
                foreach ($attributes as $attr) {
                    $val = data_get($item, $attr);
                    if (is_string($val) && $val !== '') {
                        return $val;
                    }
                }
                return null;
            })->filter()->unique()->values();

            return $names->isNotEmpty() ? $names->implode(', ') : '—';
        }

        foreach ($attributes as $attr) {
            $val = data_get($relation, $attr);
            if (is_string($val) && $val !== '') {
                return $val;
            }
        }

        return '—';
    }
    
    public function confirmReleaseLock(int $lockId): void
    {
        $user = auth()->user();

        if (! $user || ! $user->hasAnyRole(['Admin', 'admin'])) {
            $this->dispatch('toast', message: 'Kun administratorer kan frigive låste sager.', type: 'error');
            return;
        }

        $lock = SagLock::with(['sag', 'user'])->find($lockId);

        if (! $lock) {
            $this->dispatch('toast', message: 'Låsen findes ikke længere.', type: 'info');
            return;
        }

        $this->lockIdToRelease = $lock->id;
        $this->releaseModalSagsnr = (string) ($lock->sag?->sagsnr ?? $lock->sag_id);
        $this->releaseModalUserName = $lock->user?->name ?? 'Ukendt bruger';
        $this->showReleaseModal = true;
    }

    public function cancelReleaseLock(): void
    {
        $this->reset(['showReleaseModal', 'lockIdToRelease', 'releaseModalSagsnr', 'releaseModalUserName']);
    }

    public function releaseLock(SagLockService $lockService): void
    {
        $user = auth()->user();

        if (! $user || ! $user->hasAnyRole(['Admin', 'admin'])) {
            $this->cancelReleaseLock();
            $this->dispatch('toast', message: 'Kun administratorer kan frigive låste sager.', type: 'error');
            return;
        }

        if (! $this->lockIdToRelease || ! $lockService->forceReleaseById($this->lockIdToRelease, $user)) {
            $this->cancelReleaseLock();
            $this->dispatch('toast', message: 'Låsen findes ikke længere.', type: 'info');
            return;
        }

        $this->cancelReleaseLock();
        $this->dispatch('toast', message: 'Låsen er frigivet.', type: 'success');
    }

    public function render()
    {
        $locks = SagLock::query()
            ->active()
            ->with([
                'user',
                'sag.debitor',
                'sag.kreditor',
                'sag.sagsbehandler',
            ])
            ->when($this->search !== '', function ($q) {
                $search = '%' . $this->search . '%';
                $q->where(function ($sub) use ($search) {
                    $sub->whereHas('user', fn ($u) => $u->where('name', 'like', $search))
                        ->orWhereHas('sag', function ($s) use ($search) {
                            $s->where('sagsnr', 'like', $search)
                                ->orWhereHas('debitor', fn ($d) => $d->where('navn', 'like', $search))
                                ->orWhereHas('kreditor', fn ($k) => $k->where('navn', 'like', $search))
                                ->orWhereHas('sagsbehandler', fn ($sb) => $sb->where('navn', 'like', $search));
                        });
                });
            })
            ->latest('locked_at')
            ->paginate(20);

        $locks->getCollection()->transform(function ($lock) {
            $sag = $lock->sag;
            $lock->debitor_navn = $this->formatRelationName($sag?->debitor);
            $lock->kreditor_navn = $this->formatRelationName($sag?->kreditor);
            $lock->sagsbehandler_navn = $this->formatRelationName($sag?->sagsbehandler);

            return $lock;
        });

        return view('livewire.sager.show-aabne-sager', [
            'locks' => $locks,
        ]);
    }
}