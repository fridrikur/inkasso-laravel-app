<?php

namespace App\Traits;

use App\Models\Sager;

trait BuildsSagerQuery
{
    protected function baseSagerQuery()
{
    $query = Sager::query()
        ->select('sagers.*')
        ->with(['debitor', 'kreditor']);
        // 2. Tilføj søgning via subqueries (meget hurtigere end INNER JOINs)
        $query->when(property_exists($this, 'search') && !empty($this->search), function ($q) {
            $q->where(function ($sub) {
                $sub->where('sagers.id', 'like', '%' . $this->search . '%')
                    ->orWhereHas('debitor', function ($debQuery) {
                        $debQuery->where('navn', 'like', '%' . $this->search . '%');
                    })
                    ->orWhereHas('kreditor', function ($kredQuery) {
                        $kredQuery->where('navn', 'like', '%' . $this->search . '%');
                    });
            });
        });

        return $query;
    }
}