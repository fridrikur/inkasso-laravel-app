<?php

namespace App\Traits;

use App\Models\Sager;

trait BuildsSagerQuery
{
    protected function baseSagerQuery()
    {
        return Sager::query()
            ->select('sagers.*')
            ->with(['debitor', 'kreditor']);
    }
}