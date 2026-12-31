<?php

namespace App\Traits;

use App\Models\Sager;
use Illuminate\Database\Eloquent\Builder;

trait BuildsSagerQuery
{
    protected function baseSagerQuery(bool $withTrashed = false): Builder
    {
        $query = Sager::query()->select('sagers.*');

        return $withTrashed ? $query->withTrashed() : $query;
    }
}