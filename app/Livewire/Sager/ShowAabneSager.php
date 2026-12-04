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

    public function releaseLock(int $lockId, SagLockService $lockService): void
    {
        $user = auth()->user();

        if (! $user || ! $user->hasAnyRole(['Admin', 'admin'])) {
            $this->dispatch('toast', message: 'Kun administratorer kan frigive låste sager.', type: 'error');
            return;
        }

        if (! $lockService->forceReleaseById($lockId, $user)) {
            $this->dispatch('toast', message: 'Låsen findes ikke længere.', type: 'info');
            return;
        }

        $this->dispatch('toast', message: 'Låsen er frigivet.', type: 'success');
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

        return view('livewire.sager.show-aabne-sager', [
            'locks' => $locks,
        ]);
    }
}