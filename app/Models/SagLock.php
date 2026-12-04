<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use App\Models\Sager;

class SagLock extends Model
{
    public const DEFAULT_MAX_AGE_HOURS = 6;

    protected $fillable = [
        'sag_id',
        'user_id',
        'currentsag_locked',
        'locked_at',
    ];

    protected $casts = [
        'locked_at' => 'datetime',
        'currentsag_locked' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function sag()
    {
        return $this->belongsTo(Sager::class);
    }

    public function scopeActive(Builder $query, int $maxHours = self::DEFAULT_MAX_AGE_HOURS): Builder
    {
        $cutoff = now()->subHours($maxHours);

        return $query->where(function (Builder $q) use ($cutoff) {
            $q->where('locked_at', '>=', $cutoff)
                ->orWhere(function (Builder $sub) use ($cutoff) {
                    $sub->whereNull('locked_at')
                        ->where('updated_at', '>=', $cutoff);
                });
        });
    }

    public function isExpired(int $maxHours = self::DEFAULT_MAX_AGE_HOURS): bool
    {
        $timestamp = $this->locked_at ?? $this->updated_at;

        if (! $timestamp) {
            return true;
        }

        return $timestamp->lt(now()->subHours($maxHours));
    }
}