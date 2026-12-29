<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SystemSetting extends Model
{
    protected $table = 'system_settings';
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public static function is2FaEnabled(): bool
    {
        return static::get('enable_2fa', '0') === '1';
    }

    public static function get2FaProvider(): string
    {
        return static::get('two_factor_provider', 'totp'); // 'totp' eller 'twilio'
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $setting = static::find($key);
        return $setting ? $setting->value : $default;
    }

    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => (string) $value]
        );
    }

    /**
     * Er systemet et tilladt testmiljø (ALDRIG live)?
     */
    public static function isTestEnvironment(): bool
    {
        $savedEnv = (string) static::get('environment', 'sandbox');
        $savedUrl = strtolower((string) static::get('app_url', ''));
        $requestUrl = strtolower(request()->getSchemeAndHttpHost());

        // 1. Hvis environment er sat til live -> ALDRIG tilladt
        if ($savedEnv === 'live') {
            return false;
        }

        // 2. Hvis live-domænet indgår i gemt URL eller aktuel browser-URL -> ALDRIG tilladt
        if (str_contains($savedUrl, 'd1k2g3db.com') || str_contains($requestUrl, 'd1k2g3db.com')) {
            return false;
        }

        // 3. Kræv eksplicit 'sandbox' (eller at 'test'/'sandbox' indgår i URL)
        return $savedEnv === 'sandbox'
            || str_contains($savedUrl, 'test')
            || str_contains($requestUrl, 'test')
            || str_contains($savedUrl, 'sandbox')
            || str_contains($requestUrl, 'sandbox');
    }

    /**
     * Er fuld systemimport allerede markeret som kørt?
     */
    public static function isSystemImportCompleted(): bool
    {
        return static::get('system_import_completed', '0') === '1';
    }

    public static function markSystemImportCompleted(): void
    {
        static::set('system_import_completed', '1');
        static::set('system_import_completed_at', now()->toIso8601String());
    }

    /**
     * Tjek om der allerede findes data i databasen (tillader maks. 1 post i users-tabellen).
     * Returnerer et array med årsager/tabeller der blokerer.
     */
    public static function getImportBlockers(): array
    {
        $blockers = [];

        if (! static::isTestEnvironment()) {
            $blockers[] = 'System-import må kun køres i test/sandkasse-miljø (ALDRIG på live).';
        }

        if (static::isSystemImportCompleted()) {
            $at = static::get('system_import_completed_at');
            $blockers[] = 'Fuld system-import er allerede blevet kørt' . ($at ? " ({$at})." : '.');
        }

        // Maks. 1 bruger tilladt i users-tabellen
        if (Schema::hasTable('users')) {
            $userCount = DB::table('users')->count();
            if ($userCount > 1) {
                $blockers[] = "Tabellen 'users' indeholder allerede {$userCount} brugere (maks. 1 tilladt før fuld import).";
            }
        }

        // Diske data-tabeller skal være tomme (0 rækker)
        $mustBeEmpty = [
            'kreditors',
            'debitors',
            'konsulenters',
            'sagsbehandlers',
            'sagers',
            'dialogs',
            'dokumenter',
        ];

        foreach ($mustBeEmpty as $table) {
            if (Schema::hasTable($table)) {
                $count = DB::table($table)->count();
                if ($count > 0) {
                    $blockers[] = "Tabellen '{$table}' indeholder allerede {$count} rækker.";
                }
            }
        }

        return $blockers;
    }

    public static function canRunFullSystemImport(): bool
    {
        return empty(static::getImportBlockers());
    }
}