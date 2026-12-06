<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IpAccessRule extends Model
{
    protected $fillable = [
        'ip_or_cidr',
        'type',
        'label',
        'user_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}