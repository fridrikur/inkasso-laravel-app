<?php

namespace App\Livewire\Concerns;

use App\Models\Sager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

trait SearchesSager
{
    /**
     * Alle relationer defineret på Sager-modellen.
     *
     * @return array<int, string>
     */
    protected function sagerRelations(): array
    {
        return [
            'kreditor',
            'debitor',
            'sagsbehandler',
            'konsulent',
            'tokens',
            'status',
            'ktr',
            'bemaerkning',
            'afslutning',
            'udlaeg',
            'importSessions',
            'dialogs',
            'dokumenter',
            'activities',
            'users',
        ];
    }

    public function applySagerQuickSearch(Builder $query, string $term): Builder
    {
        $clean = trim($term);
        if ($clean === '') {
            return $query;
        }

        $like = '%' . $clean . '%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('sagers.sagsnr', 'like', $like)
                ->orWhere('sagers.stelnr', 'like', $like)
                ->orWhere('sagers.fakturanr', 'like', $like)
                ->orWhere('sagers.kort_bemaerkning', 'like', $like)
                ->orWhere('sagers.aktiv', 'like', $like)
                ->orWhere('sagers.kode', 'like', $like)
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
                })
                ->orWhereHas('sagsbehandler', function (Builder $sq) use ($like) {
                    $this->applyNameSearch($sq, ['navn', 'name', 'email'], $like);
                })
                ->orWhereHas('konsulent', function (Builder $cq) use ($like) {
                    $this->applyNameSearch($cq, ['navn', 'name', 'email'], $like);
                })
                ->orWhereHas('status', function (Builder $stq) use ($like) {
                    $this->applyNameSearch($stq, ['tekst', 'navn', 'titel'], $like);
                })
                ->orWhereHas('ktr', function (Builder $ktrq) use ($like) {
                    $this->applyNameSearch($ktrq, ['tekst', 'forkortelse', 'navn'], $like);
                })
                ->orWhereHas('afslutning', function (Builder $aq) use ($like) {
                    $this->applyNameSearch($aq, ['tekst', 'navn'], $like);
                })
                ->orWhereHas('bemaerkning', function (Builder $bq) use ($like) {
                    $this->applyNameSearch($bq, ['tekst', 'bemaerkning', 'navn'], $like);
                })
                ->orWhereHas('udlaeg', function (Builder $uq) use ($like) {
                    $this->applyNameSearch($uq, ['tekst', 'navn', 'type'], $like);
                })
                ->orWhereHas('tokens', function (Builder $tq) use ($like) {
                    $this->applyNameSearch($tq, ['navn', 'token', 'kode'], $like);
                })
                ->orWhereHas('dokumenter', function (Builder $docq) use ($like) {
                    $this->applyNameSearch($docq, ['file_name', 'navn', 'titel'], $like);
                })
                ->orWhereHas('dialogs.messages', function (Builder $mq) use ($like) {
                    $this->applyNameSearch($mq, ['tekst'], $like);
                });
        });
    }

    public function buildSagerSearchQuery(string $quickQuery = '', array $filters = []): Builder
    {
        $query = Sager::query()->with($this->sagerRelations());

        if (! empty(array_filter($filters, fn ($v) => $v !== null && $v !== '')) && method_exists(Sager::class, 'scopeFilter')) {
            $query->filter($filters);
        }

        $this->applySagerQuickSearch($query, $quickQuery);

        return $query->latest('id');
    }

    /**
     * Søger på tværs af de kolonner der faktisk findes på relationens tabel.
     *
     * @param  array<int, string>  $candidates
     */
    protected function applyNameSearch(Builder $query, array $candidates, string $like): void
    {
        $table = $query->getModel()->getTable();
        $columns = array_values(array_filter(
            $candidates,
            fn (string $col) => Schema::hasColumn($table, $col)
        ));

        if ($columns === []) {
            return;
        }

        $query->where(function (Builder $q) use ($table, $columns, $like) {
            foreach ($columns as $i => $col) {
                $qualified = "{$table}.{$col}";
                if ($i === 0) {
                    $q->where($qualified, 'like', $like);
                } else {
                    $q->orWhere($qualified, 'like', $like);
                }
            }
        });
    }
}