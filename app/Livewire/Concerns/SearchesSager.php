<?php

namespace App\Livewire\Concerns;

use App\Models\Sager;
use Illuminate\Database\Eloquent\Builder;

trait SearchesSager
{
    public function buildSagerSearchQuery(string $quickQuery = '', array $filters = []): Builder
    {
        $query = Sager::query()->with([
            'debitor',
            'kreditor',
            'sagsbehandler',
            'status',
            'afslutning',
        ]);

        if (! empty(array_filter($filters, fn ($v) => $v !== null && $v !== '')) && method_exists(Sager::class, 'scopeFilter')) {
            $query->filter($filters);
        }

        $term = trim($quickQuery);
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
}