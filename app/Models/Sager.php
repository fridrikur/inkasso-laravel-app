<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use App\Models\Kreditorer;
use App\Models\Debitorer;
use App\Models\Tokens;
use App\Models\Dialog;
use Illuminate\Database\Eloquent\Builder;
use App\Services\BelobService;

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
        'kreditor_oprettet'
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

    protected static ?\Illuminate\Support\Collection $fieldSettingsCache = null;

    /* =========================================================================
     * RELATIONER
     * ========================================================================= */

    public function kreditor()
    {
        return $this->belongsToMany(Kreditorer::class, 'sager_kreditor', 'sag_id', 'kreditor_id');
    }

    public function debitor()
    {
        return $this->belongsToMany(Debitorer::class, 'sager_debitor', 'sag_id', 'debitor_id');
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
            \App\Models\User::class,
            'sag_user_status',
            'sag_id',
            'user_id'
        )
        ->withPivot('read_at')
        ->withTimestamps();
    }

    /* =========================================================================
     * FIELD SETTINGS & HELPERS
     * ========================================================================= */

    public static function getFieldSettings(): \Illuminate\Support\Collection
    {
        return static::$fieldSettingsCache ??=
            SagerFieldSetting::query()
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

    protected function normalize(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value));
        $value = str_replace(['–', '—'], '-', $value);

        return trim(
            preg_replace('/\s+/', ' ', $value)
        );
    }

    public function scopeUnreadForUser($query, $user)
    {
        return $query->whereHas('users', function ($q) use ($user) {
            $q->where('user_id', $user->id)
              ->whereNull('read_at');
        });
    }

    /* =========================================================================
     * BOOTED & GLOBAL SCOPES
     * ========================================================================= */

    protected static function booted()
    {
        parent::booted();

        static::forceDeleted(function ($sag) {
            $sag->debitor()->detach();
            $sag->kreditor()->detach();
            $sag->sagsbehandler()->detach();
            $sag->konsulent()->detach();
            $sag->tokens()->detach();

            $sag->status()->detach();
            $sag->ktr()->detach();
            $sag->bemaerkning()->detach();
            $sag->afslutning()->detach();
            $sag->udlaeg()->detach();
            
            $sag->dialogs()->delete();
            $sag->dokumenter()->delete();
            $sag->activities()->delete();
        });

        // 🟢 AFGRÆNS KUN TIL KREDITOR ROLLER FOR AT UNDGÅ SQL-FEJL OG BEGRÆNSNING AF ADMINS
        static::addGlobalScope('kreditor', function ($query) {
            if (! auth()->check()) {
                return;
            }

            $user = auth()->user();

            if ($user->hasRole('Kreditor')) {
                $kreditorId = $user->kreditorer()->value('kreditors.id');

                if ($kreditorId) {
                    $query->whereHas('kreditor', function ($q) use ($kreditorId) {
                        $q->whereKey($kreditorId);
                    });
                }
            }
        });
    }

    /* =========================================================================
     * GDPR & RETENTION
     * ========================================================================= */

    public function getRetentionDateAttribute()
    {
        return $this->afsluttet ?? $this->dato;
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
        // Hvis relationerne hedder debitor, kreditor, sagsbehandler, konsulent, tokens osv.:
        $this->debitor()->detach();
        $this->kreditor()->detach();
        $this->sagsbehandler()->detach();
        $this->konsulent()->detach();
        $this->tokens()->detach();

        $this->dialogs()->delete();
        $this->dokumenter()->delete();
        $this->activities()->delete();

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

    public function scopeGdprExpired($query)
    {
        return $query->whereNotNull('afsluttet')
            ->where('afsluttet', '<=', now()->subYears(5));
    }

    public function scopeGdprExpiringSoon($query)
    {
        return $query->whereNotNull('afsluttet')
            ->whereBetween('afsluttet', [
                now()->subYears(5),
                now()->subYears(4),
            ]);
    }

    public function scopeEligibleForRetention($query)
    {
        return $this->scopeGdprExpired($query);
    }

    public function scopeExpiringSoon($query)
    {
        return $this->scopeGdprExpiringSoon($query);
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        // 1. Filtrer på søgeord (f.eks. sagsnummer eller bemærkning)
        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('sagsnr', 'like', "%{$search}%")
                  ->orWhere('stelnr', 'like', "%{$search}%")
                  ->orWhere('kort_bemaerkning', 'like', "%{$search}%");
            });
        }

        // 2. Filtrer på status (hvis valgt i filtrene)
        if (!empty($filters['status_id'])) {
            $query->whereHas('status', function ($q) use ($filters) {
                $q->where('statuses.id', $filters['status_id']);
            });
        }

        // 3. Filtrer på kreditor (hvis valgt i filtrene)
        if (!empty($filters['kreditor_id'])) {
            $query->whereHas('kreditor', function ($q) use ($filters) {
                $q->where('kreditors.id', $filters['kreditor_id']);
            });
        }

        return $query;
    }

    public function getStatusAttribute()
    {
        return $this->status()->first();
    }

    // Henter automatisk den første sagsbehandler uden rå PHP i Blade
    public function getFirstSagsbehandlerAttribute()
    {
        return $this->sagsbehandler->first();
    }

    // Henter automatisk den første konsulent knyttet til sagen
    public function getFirstKonsulentAttribute()
    {
        return $this->konsulent->first();
    }

    protected function parseCurrencyValue(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $clean = trim((string) $value);
        if ($clean === '') {
            return 0.0;
        }

        if (is_numeric($clean)) {
            return (float) $clean;
        }

        if (str_contains($clean, ',')) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
        }

        return is_numeric($clean) ? (float) $clean : 0.0;
    }

    protected function parseBelob(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $clean = preg_replace('/[^\d,.\-]/u', '', trim((string) $value));
        if ($clean === null || $clean === '') {
            return 0.0;
        }

        // 1. Dansk format med komma: "1.200,50" -> "1200.50"
        if (str_contains($clean, ',')) {
            $clean = str_replace('.', '', $clean);
            $clean = str_replace(',', '.', $clean);
            return is_numeric($clean) ? (float) $clean : 0.0;
        }

        // 2. Flere punktummer: "1.234.567" -> tusindtalspunktummer fjernes
        if (substr_count($clean, '.') > 1) {
            $clean = str_replace('.', '', $clean);
            return is_numeric($clean) ? (float) $clean : 0.0;
        }

        // 3. Ét punktum uden komma: tjek om det ligner tusindtal (præcis 3 cifre efter '.') eller decimal
        if (str_contains($clean, '.')) {
            [$intPart, $decPart] = explode('.', $clean, 2);

            // Kun tusindtal hvis der er præcis 3 cifre efter punktummet og intPart ikke er 0
            if (strlen($decPart) === 3 && ctype_digit($decPart) && $intPart !== '0') {
                return is_numeric($intPart . $decPart) ? (float) ($intPart . $decPart) : 0.0;
            }

            // Ellers behandles punktummet som decimaltegn (f.eks. "1.2000" -> 1.2 -> 1,20)
            return is_numeric($clean) ? (float) $clean : 0.0;
        }

        return is_numeric($clean) ? (float) $clean : 0.0;
    }

    public function formatOnBlur(string $field): void
    {
        $raw = data_get($this->form, $field);

        if ($raw === null || trim((string) $raw) === '') {
            data_set($this->form, $field, '');
            return;
        }

        $clean = trim((string) $raw);

        if (str_contains($clean, ',')) {
            $num = (float) str_replace(['.', ','], ['', '.'], $clean);
        } elseif (substr_count($clean, '.') > 1) {
            $num = (float) str_replace('.', '', $clean);
        } elseif (str_contains($clean, '.')) {
            [$intPart, $decPart] = explode('.', $clean, 2);
            $num = (strlen($decPart) === 3 && ctype_digit($decPart) && $intPart !== '0')
                ? (float) ($intPart . $decPart)
                : (float) $clean;
        } else {
            $num = (float) $clean;
        }

        data_set($this->form, $field, number_format($num, 2, ',', '.'));
    }

    public function getHovedstolAttribute($value): float
    {
        return app(BelobService::class)->parse($value);
    }

    public function getRestgaeldDkgAttribute($value): float
    {
        return app(BelobService::class)->parse($value);
    }

    public function getNMdlydelseAttribute($value): float
    {
        return app(BelobService::class)->parse($value);
    }

    public function formatBelob(mixed $value): string
    {
        return app(BelobService::class)->format($value);
    }
}