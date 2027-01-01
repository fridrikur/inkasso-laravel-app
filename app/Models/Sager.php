<?php

namespace App\Models;

use App\Services\BelobService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class Sager extends Model
{
    use SoftDeletes;

    protected $table = 'sagers';

    protected $fillable = [
        'sagsnr',
        'afsluttet',
        'faktureret',
        'betalt',
        'fakturadato',
        'modtaget',
        'senesterapport',
        'opgivet',
        'hovedstol',
        'renter',
        'gebyr',
        'ialt',
        'startgebyr',
        'restgaeld_dkg',
        'indbetalt',
        'n_mdlydelse',
        'stelnr',
        'aktiv',
        'fakturanr',
        'restgaeld_kreditor',
        'kort_bemaerkning',
        'kode',
        'dato',
        'kreditor_oprettet',
    ];

    protected $casts = [
        'afsluttet' => 'datetime',
        'faktureret' => 'datetime',
        'betalt' => 'datetime',
        'fakturadato' => 'datetime',
        'modtaget' => 'datetime',
        'senesterapport' => 'datetime',
        'opgivet' => 'datetime',
        'dato' => 'datetime',
    ];

    protected static ?Collection $fieldSettingsCache = null;

    /* =========================================================================
     * RELATIONER
     * ========================================================================= */

    public function kreditor()
    {
        return $this->belongsToMany(Kreditorer::class, 'sager_kreditor', 'sag_id', 'kreditor_id');
    }

    public function debitor()
    {
        return $this->belongsToMany(Debitorer::class, 'sager_debitor', 'sag_id', 'debitor_id')
            ->distinct()
            ->withTimestamps();
    }

    public function sagsbehandler()
    {
        return $this->belongsToMany(Sagsbehandler::class, 'sager_sagsbehandler', 'sag_id', 'sagsbehandler_id');
    }

    public function konsulent()
    {
        return $this->belongsToMany(Konsulenter::class, 'sager_konsulent', 'sag_id', 'konsulent_id');
    }

    public function tokens()
    {
        return $this->belongsToMany(Tokens::class, 'sager_tokens', 'sag_id', 'token_id');
    }

    public function status()
    {
        return $this->belongsToMany(Status::class, 'sager_status', 'sag_id', 'status_id');
    }

    public function ktr()
    {
        return $this->belongsToMany(KTR::class, 'sager_ktr', 'sag_id', 'ktr_id');
    }

    public function bemaerkning()
    {
        return $this->belongsToMany(bemaerkning::class, 'sager_bemaerkning', 'sag_id', 'bemaerkning_id');
    }

    public function afslutning()
    {
        return $this->belongsToMany(afslutning::class, 'sager_afslutning', 'sag_id', 'afslutning_id');
    }

    public function udlaeg()
    {
        return $this->belongsToMany(udlaeg::class, 'sager_udlaeg', 'sag_id', 'udlaeg_id');
    }

    public function importSessions()
    {
        return $this->belongsToMany(
            ImportSession::class,
            'import_session_sager',
            'sag_id',
            'import_session_id'
        )->withTimestamps();
    }

    public function dialogs()
    {
        return $this->hasMany(Dialog::class, 'sag_id');
    }

    public function dokumenter()
    {
        return $this->hasMany(Dokument::class, 'sag_id');
    }

    public function activities()
    {
        return $this->hasMany(SagActivity::class, 'sag_id');
    }

    public function users()
    {
        return $this->belongsToMany(
            User::class,
            'sag_user_status',
            'sag_id',
            'user_id'
        )
            ->withPivot('read_at')
            ->withTimestamps();
    }

    /* =========================================================================
     * BOOTED & GLOBAL SCOPES
     * ========================================================================= */

    protected static function booted()
    {
        parent::booted();

        static::forceDeleted(function (Sager $sag) {
            $sag->detachAllAndDeleteChildren();
        });

        // Afgræns kun til Kreditor-rollen, så admins og medarbejdere ikke begrænses
        static::addGlobalScope('kreditor', function (Builder $query) {
            if (! auth()->check()) {
                return;
            }

            $user = auth()->user();

            if ($user->hasRole('Kreditor')) {
                $kreditorId = $user->kreditorer()->value('kreditors.id');

                if ($kreditorId) {
                    $query->whereHas('kreditor', function (Builder $q) use ($kreditorId) {
                        $q->whereKey($kreditorId);
                    });
                }
            }
        });
    }

    protected function detachAllAndDeleteChildren(): void
    {
        $this->debitor()->detach();
        $this->kreditor()->detach();
        $this->sagsbehandler()->detach();
        $this->konsulent()->detach();
        $this->tokens()->detach();

        $this->status()->detach();
        $this->ktr()->detach();
        $this->bemaerkning()->detach();
        $this->afslutning()->detach();
        $this->udlaeg()->detach();

        $this->dialogs()->delete();
        $this->dokumenter()->delete();
        $this->activities()->delete();
    }

    /* =========================================================================
     * BELØB (VIA BelobService)
     * ========================================================================= */

    protected static function belob(): BelobService
    {
        return app(BelobService::class);
    }

    public function formatBelob(mixed $value, int $decimals = 2): string
    {
        return static::belob()->format($value, $decimals);
    }

    public function getHovedstolAttribute($value): float
    {
        return static::belob()->parse($value);
    }

    public function getRenterAttribute($value): float
    {
        return static::belob()->parse($value);
    }

    public function getGebyrAttribute($value): float
    {
        return static::belob()->parse($value);
    }

    public function getIaltAttribute($value): float
    {
        return static::belob()->parse($value);
    }

    public function getStartgebyrAttribute($value): float
    {
        return static::belob()->parse($value);
    }

    public function getRestgaeldDkgAttribute($value): float
    {
        return static::belob()->parse($value);
    }

    public function getIndbetaltAttribute($value): float
    {
        return static::belob()->parse($value);
    }

    public function getNMdlydelseAttribute($value): float
    {
        return static::belob()->parse($value);
    }

    public function getRestgaeldKreditorAttribute($value): float
    {
        return static::belob()->parse($value);
    }

    /* =========================================================================
     * ACCESSORS & HELPERS
     * ========================================================================= */

    public static function getFieldSettings(): Collection
    {
        return static::$fieldSettingsCache ??= SagerFieldSetting::query()
            ->get()
            ->keyBy('field_name');
    }

    public static function alias(string $field): string
    {
        return static::getFieldSettings()[$field]?->alias
            ?? ucfirst(str_replace('_', ' ', $field));
    }

    public static function visibleFields(): array
    {
        return static::getFieldSettings()
            ->filter(fn ($setting) => $setting->visible)
            ->keys()
            ->toArray();
    }

    public static function requiredFields(): array
    {
        return static::getFieldSettings()
            ->filter(fn ($setting) => $setting->required)
            ->keys()
            ->toArray();
    }

    public static function getRequiredFieldsForRole(?string $role = null): array
    {
        $role = $role ?? Auth::user()?->role ?? 'kreditor';
        $settings = static::getFieldSettings();

        return $settings
            ->filter(fn ($s) => $s->required && in_array($role, $s->roles ?? []))
            ->keys()
            ->toArray();
    }

    public function getDisplayNumberAttribute()
    {
        return $this->sagsnr ?? $this->id;
    }

    public function getStatusAttribute()
    {
        return $this->status()->first();
    }

    public function getFirstSagsbehandlerAttribute()
    {
        return $this->sagsbehandler->first();
    }

    public function getFirstKonsulentAttribute()
    {
        return $this->konsulent->first();
    }

    protected function normalize(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value));
        $value = str_replace(['–', '—'], '-', $value);

        return trim(preg_replace('/\s+/', ' ', $value));
    }

    /* =========================================================================
     * SCOPES
     * ========================================================================= */

    public function scopeUnreadForUser(Builder $query, $user): Builder
    {
        return $query->whereHas('users', function (Builder $q) use ($user) {
            $q->where('user_id', $user->id)
                ->whereNull('read_at');
        });
    }

    public function scopeGdprExpiringSoon(Builder $query): Builder
    {
        $column = $query->qualifyColumn('afsluttet');

        return $query->whereNotNull($column)
            ->whereBetween($column, [
                now()->subYears(5),
                now()->subYears(4),
            ]);
    }

    public function scopeEligibleForRetention(Builder $query): Builder
    {
        return $this->scopeGdprExpired($query);
    }

    public function scopeExpiringSoon(Builder $query): Builder
    {
        return $this->scopeGdprExpiringSoon($query);
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $table = $query->getModel()->getTable(); // typisk 'sagers'

        // Fritekst (hvis headeren stadig bruges)
        if (! empty($filters['search'])) {
            $like = '%' . trim((string) $filters['search']) . '%';
            $query->where(function (Builder $q) use ($table, $like) {
                $q->where("{$table}.sagsnr", 'like', $like)
                    ->orWhere("{$table}.stelnr", 'like', $like)
                    ->orWhere("{$table}.fakturanr", 'like', $like)
                    ->orWhere("{$table}.kort_bemaerkning", 'like', $like);
            });
        }

        // Direkte felter på `sagers`
        foreach (['sagsnr', 'stelnr', 'aktiv', 'fakturanr', 'kode', 'kort_bemaerkning'] as $col) {
            if (! empty($filters[$col])) {
                $query->where("{$table}.{$col}", 'like', '%' . trim((string) $filters[$col]) . '%');
            }
        }

        // Datoer (eksakt match hvis brugeren vælger en dato i feltet)
        foreach (['modtaget', 'senesterapport', 'afsluttet', 'betalt', 'faktureret', 'fakturadato', 'dato'] as $dateCol) {
            if (! empty($filters[$dateCol])) {
                $query->whereDate("{$table}.{$dateCol}", $filters[$dateCol]);
            }
        }

        // Debitor-felter (direkte på `debitors`-tabellen)
        $debitorFields = ['navn', 'co', 'adresse', 'postnr', 'pnr', 'email', 'email2', 'tlf', 'tlf2', 'mobil'];
        $hasDebitorFilter = collect($debitorFields)->contains(fn ($f) => ! empty($filters[$f]));

        if ($hasDebitorFilter) {
            $query->whereHas('debitor', function (Builder $dq) use ($filters, $debitorFields) {
                $table = $dq->getModel()->getTable(); // typisk 'debitors'

                foreach ($debitorFields as $field) {
                    if (! empty($filters[$field])) {
                        $dq->where("{$table}.{$field}", 'like', '%' . trim((string) $filters[$field]) . '%');
                    }
                }
            });
        }

        // By (ligger i `postnummer`-relationen, ikke direkte på `debitors`)
        if (! empty($filters['by'])) {
            $by = '%' . trim((string) $filters['by']) . '%';
            $query->whereHas('debitor.postnummer', function (Builder $pq) use ($by) {
                $table = $pq->getModel()->getTable();

                $pq->where("{$table}.by", 'like', $by);
            });
        }

        // Kreditor
        if (! empty($filters['kreditor_lotusID']) || ! empty($filters['kreditor_navn']) || ! empty($filters['kreditor_id'])) {
            $query->whereHas('kreditor', function (Builder $kq) use ($filters) {
                $table = $kq->getModel()->getTable();

                if (! empty($filters['kreditor_id'])) {
                    $kq->where("{$table}.id", $filters['kreditor_id']);
                }
                if (! empty($filters['kreditor_lotusID'])) {
                    $kq->where("{$table}.lotusID", 'like', '%' . trim((string) $filters['kreditor_lotusID']) . '%');
                }
                if (! empty($filters['kreditor_navn'])) {
                    $kq->where("{$table}.navn", 'like', '%' . trim((string) $filters['kreditor_navn']) . '%');
                }
            });
        }

        if (! empty($filters['status_id']) || ! empty($filters['status'])) {
            $val = $filters['status_id'] ?? $filters['status'];
            $query->whereHas('status', function (Builder $q) use ($val) {
                $table = $q->getModel()->getTable(); // 'status'

                is_numeric($val)
                    ? $q->where("{$table}.id", $val)
                    : $q->where("{$table}.tekst", 'like', '%' . trim((string) $val) . '%');
            });
        }

        return $query;
    }

    /* =========================================================================
     * GDPR & RETENTION
     * ========================================================================= */

    public function getRetentionDateAttribute()
    {
        if ($this->afsluttet && $this->afsluttet->format('Y-m-d') !== '1970-01-01') {
            return $this->afsluttet;
        }

        return null;
    }

    public function getGdprDeadlineAttribute(): ?Carbon
    {
        return $this->retention_date ? Carbon::parse($this->retention_date)->addYears(5) : null;
    }

    public function getGdprDaysLeftAttribute(): ?int
    {
        if (! $this->gdpr_deadline) {
            return null;
        }

        return (int) now()->diffInDays($this->gdpr_deadline, false);
    }

    public function getGdprStatusAttribute(): array
    {
        $days = $this->gdpr_days_left;

        if ($days === null) {
            return [
                'code' => 'active',
                'label' => 'Aktiv / Ikke afsluttet',
                'color' => 'slate',
                'days_left' => null,
            ];
        }

        if ($days <= 0) {
            return [
                'code' => 'expired',
                'label' => 'Klar til anonymisering (> 5 år)',
                'color' => 'red',
                'days_left' => $days,
            ];
        }

        if ($days <= 365) {
            return [
                'code' => 'warning',
                'label' => 'Udløber snart (4-5 år)',
                'color' => 'amber',
                'days_left' => $days,
            ];
        }

        return [
            'code' => 'ok',
            'label' => 'Overholdt',
            'color' => 'emerald',
            'days_left' => $days,
        ];
    }

    public function isEligibleForGdprDeletion(): bool
    {
        return $this->gdpr_days_left !== null && $this->gdpr_days_left <= 0;
    }

    public function anonymize(): void
    {
        $this->detachAllAndDeleteChildren();

        $this->sagsnr = 'ANONYMISERET-' . $this->id;
        $this->stelnr = null;
        $this->fakturanr = null;
        $this->kode = null;
        $this->kort_bemaerkning = 'Anonymiseret i henhold til GDPR 5-års reglen.';

        $this->save();
    }

    public function anonymizeRelations(): void
    {
        $this->anonymize();
    }

    public function scopeActive(Builder $query): Builder
    {
        $table  = $query->getModel()->getTable(); // 'sagers'
        $cutoff = now()->subYears(5);

        return $query
            ->where(function (Builder $q) use ($table) {
                $q->whereNull("{$table}.afsluttet")
                    ->orWhereDate("{$table}.afsluttet", '1970-01-01');
            })
            ->whereDoesntHave('afslutning')
            ->where(function (Builder $q) use ($table, $cutoff) {
                $q->whereNull("{$table}.afsluttet")
                    ->orWhereDate("{$table}.afsluttet", '1970-01-01')
                    ->orWhere("{$table}.afsluttet", '>', $cutoff);
            });
    }

    public function scopeClosed(Builder $query): Builder
    {
        $table = $query->getModel()->getTable(); // 'sagers'

        return $query->whereNotNull("{$table}.afsluttet")
            ->whereDate("{$table}.afsluttet", '!=', '1970-01-01')
            ->whereHas('afslutning');
    }

    public function scopeGdprExpired(Builder $query): Builder
    {
        $column = $query->qualifyColumn('afsluttet');

        return $query->whereNotNull($column)
            ->whereDate($column, '!=', '1970-01-01')
            ->where($column, '<=', now()->subYears(5));
    }
}