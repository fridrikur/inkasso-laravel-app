<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Kreditorer extends Model
{
    use HasFactory;
    use SoftDeletes;

    public $table = 'kreditors';

    protected $fillable = [
        'navn',
        'lotusID',
    ];

    public function scopeImportAllowed($query)
    {
        return $query->whereHas('importSetting', fn ($q) => $q->where('import_enabled', true));
    }

    // I Kreditorer:
    public function importSetting(): HasOne
    {
        return $this->hasOne(KreditorSagsImportSetting::class, 'kreditor_id');
    }

    public function allowsCaseImport(): bool
    {
        if ($this->relationLoaded('importSetting')) {
            return (bool) ($this->importSetting?->import_enabled ?? false);
        }

        return KreditorSagsImportSetting::isEnabledFor((int) $this->id);
    }

    public function hasImportEnabled(): bool
    {
        return $this->allowsCaseImport();
    }

    public function toggleCaseImport(): bool
    {
        $nextState = ! $this->allowsCaseImport();
        KreditorSagsImportSetting::setEnabled((int) $this->id, $nextState);
        $this->load('importSetting');

        return $nextState;
    }

    public function sager(): BelongsToMany
    {
        return $this->belongsToMany(Sager::class, 'sager_kreditor', 'kreditor_id', 'sag_id');
    }

    public function hovedsagsbehandler(): BelongsToMany
    {
        return $this->belongsToMany(Sagsbehandler::class, 'kreditor_hoved_sagsbehandler', 'kreditor_id', 'sagsbehandler_id');
    }

    public function sagsbehandlere(): BelongsToMany
    {
        return $this->belongsToMany(
            Sagsbehandler::class,
            'kreditor_sagsbehandler',
            'kreditor_id',
            'sagsbehandler_id'
        );
    }

    public function sagerFields(): HasMany
    {
        return $this->hasMany(KreditorSagerField::class, 'kreditor_id');
    }
    // Return only allowed fields for the kreditor

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(
            \App\Models\User::class,
            'kreditor_user',
            'kreditor_id',
            'user_id'
        );
    }

    public function importSessions(): HasMany
    {
        return $this->hasMany(ImportSession::class, 'kreditor_id');
    }

    /**
     * Fortæller Laravel Route Model Binding at inkludere soft-slettede poster
     */
    public function resolveRouteBinding($value, $field = null)
    {
        return $this->where($field ?? $this->getRouteKeyName(), $value)
            ->withTrashed()
            ->firstOrFail();
    }
}