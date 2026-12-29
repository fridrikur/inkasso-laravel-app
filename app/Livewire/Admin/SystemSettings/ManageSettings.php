<?php

namespace App\Livewire\Admin\SystemSettings;

use App\Models\SystemSetting;
use App\Services\SettingsService;
use App\Services\ToastService;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Spatie\Permission\Models\Role;

class ManageSettings extends Component
{
    public bool $showDbInfo = false;
    public string $dbUnlockInput = '';
    public string $dbUnlockError = '';

    public string $dbName = '';
    public string $dbHost = '';
    public string $dbDriver = '';
    public string $dbUser = '';

    // Låsekode
    public string $unlock_code = '';
    public string $unlock_code_confirmation = '';
    public bool $hasUnlockCode = false;

    // Nulstilling af system-import lås (kun sandkasse)
    public string $importLockUnlockInput = '';
    public string $importLockUnlockError = '';

    // Rollebestemte login URL / endpoints
    public string $login_url_admin = '';
    public string $login_url_medarbejder = '';
    public string $login_url_kreditor = '';

    // Default farver (Indigo / Slate)
    public const DEFAULT_PRIMARY            = '#4f46e5';
    public const DEFAULT_SIDEBAR_BG         = '#0f172a';
    public const DEFAULT_SAG_EDITOR_BG      = '#ffffff';
    public const DEFAULT_SAG_EDITOR_WRAPPER = '#f1f5f9';
    public const DEFAULT_SAG_EDITOR_HEADER  = '#4f46e5';

    // Legacy farver (Klassisk DKG Blå)
    public const LEGACY_PRIMARY            = '#1e3a8a';
    public const LEGACY_SIDEBAR_BG         = '#1e293b';
    public const LEGACY_SAG_EDITOR_BG      = '#ffffff';
    public const LEGACY_SAG_EDITOR_WRAPPER = '#e2e8f0';
    public const LEGACY_SAG_EDITOR_HEADER  = '#3b82f6';

    // System, Slogan & URL / Miljø
    public string $app_name = '';
    public string $app_slogan = '';
    public string $app_url = '';
    public string $environment = 'sandbox'; // 'live' eller 'sandbox'
    public bool $is_live_locked = false;     // Låses permanent hvis det gemmes som live

    // Tema valgt ('default', 'legacy', 'custom')
    public string $theme_preset = 'default';

    // Farvetema variabler
    public string $theme_primary = self::DEFAULT_PRIMARY;
    public string $theme_sidebar_bg = self::DEFAULT_SIDEBAR_BG;
    public string $theme_sag_editor_bg = self::DEFAULT_SAG_EDITOR_BG;
    public string $theme_sag_editor_wrapper_bg = self::DEFAULT_SAG_EDITOR_WRAPPER;
    public string $theme_sag_editor_header = self::DEFAULT_SAG_EDITOR_HEADER;

    // Twilio 2FA / SMS
    public string $twilio_sid = '';
    public string $twilio_token = '';
    public string $twilio_verify_sid = '';
    public bool $twilio_enabled = false;
    public string $twilio_from_number = '';

    // 2FA Indstillinger
    public bool $enable_2fa = true;
    public string $two_factor_provider = 'totp';
    public array $role_2fa = [];

    public string $allowed_ips = '';

    public function mount(): void
    {
        // Hent database connection information
        $connectionName = config('database.default');
        $connectionConfig = config("database.connections.{$connectionName}");

        $this->dbName   = $connectionConfig['database'] ?? 'Ukendt';
        $this->dbHost   = $connectionConfig['host'] ?? 'Ukendt';
        $this->dbDriver = $connectionConfig['driver'] ?? 'mysql';
        $this->dbUser   = $connectionConfig['username'] ?? 'Ukendt';

        $settings = app(SettingsService::class);
        $currentRequestUrl = request()->getSchemeAndHttpHost();

        // Twilio
        $this->twilio_sid         = (string) $settings->get('twilio_sid', config('services.twilio.sid', ''));
        $this->twilio_token       = (string) $settings->get('twilio_token', config('services.twilio.token', ''));
        $this->twilio_from_number = (string) $settings->get('twilio_from_number', config('services.twilio.from', '+17406796883'));
        $this->twilio_verify_sid  = (string) $settings->get('twilio_verify_sid', config('services.twilio.verify_sid', ''));

        $this->allowed_ips = (string) $settings->get('allowed_ips', '');

        // Gemte login URL'er
        $this->login_url_admin       = (string) $settings->get('login_url_admin', '/login/admin');
        $this->login_url_medarbejder = (string) $settings->get('login_url_medarbejder', '/login/medarbejder');
        $this->login_url_kreditor    = (string) $settings->get('login_url_kreditor', '/login/kreditor');

        // Systemets basisidentitet
        $this->app_name   = (string) $settings->get('app_name', 'Sagsbehandling');
        $this->app_slogan = (string) $settings->get('app_slogan', 'Sagsadministration');
        $this->app_url    = (string) $settings->get('app_url', $currentRequestUrl);

        // Miljø og låse-logik
        $savedEnv = $settings->get('environment', null);

        if ($savedEnv === 'live') {
            $this->environment = 'live';
            $this->is_live_locked = true; // Låst permanent i UI når først gemt som live
        } else {
            $isLiveDomain = str_contains($currentRequestUrl, 'd1k2g3db.com');
            $this->environment = $isLiveDomain ? 'live' : ($savedEnv ?? 'sandbox');
            $this->is_live_locked = false;
        }

        $this->hasUnlockCode = SystemSetting::where('key', 'global_unlock_code')->value('value') !== null;

        // Farver & Temaer
        $this->theme_preset                = (string) $settings->get('theme_preset', 'default');
        $this->theme_primary               = (string) $settings->get('theme_primary', self::DEFAULT_PRIMARY);
        $this->theme_sidebar_bg            = (string) $settings->get('theme_sidebar_bg', self::DEFAULT_SIDEBAR_BG);
        $this->theme_sag_editor_bg         = (string) $settings->get('theme_sag_editor_bg', self::DEFAULT_SAG_EDITOR_BG);
        $this->theme_sag_editor_wrapper_bg = (string) $settings->get('theme_sag_editor_wrapper_bg', self::DEFAULT_SAG_EDITOR_WRAPPER);
        $this->theme_sag_editor_header     = (string) $settings->get('theme_sag_editor_header', self::DEFAULT_SAG_EDITOR_HEADER);

        // 2FA & Twilio
        $this->twilio_enabled      = (bool) $settings->get('twilio_enabled', false);
        $this->enable_2fa          = (bool) $settings->get('enable_2fa', true);
        $this->two_factor_provider = (string) $settings->get('two_factor_provider', 'totp');

        $roles = Role::all();
        foreach ($roles as $role) {
            $this->role_2fa[$role->id] = (bool) ($role->requires_two_factor ?? false);
        }
    }

    public function updatedEnvironment($value): void
    {
        if ($this->is_live_locked) {
            $this->environment = 'live';
            $this->dispatch('toast', [
                'message' => 'LÅST: Et LIVE-site kan ikke fravælges eller sættes tilbage i Sandkasse!',
                'type'    => 'error',
            ]);
            return;
        }

        $currentRequestUrl = request()->getSchemeAndHttpHost();
        $isLiveDomain = str_contains($currentRequestUrl, 'd1k2g3db.com');

        if ($value === 'live' && ! $isLiveDomain) {
            $this->environment = 'sandbox';
            $this->dispatch('toast', [
                'message' => 'Kan ikke sætte til Live! Browserens URL skal være https://d1k2g3db.com/',
                'type'    => 'error',
            ]);
        }
    }

    public function setPreset(string $preset): void
    {
        $this->theme_preset = $preset;

        if ($preset === 'default') {
            $this->theme_primary               = self::DEFAULT_PRIMARY;
            $this->theme_sidebar_bg            = self::DEFAULT_SIDEBAR_BG;
            $this->theme_sag_editor_bg         = self::DEFAULT_SAG_EDITOR_BG;
            $this->theme_sag_editor_wrapper_bg = self::DEFAULT_SAG_EDITOR_WRAPPER;
            $this->theme_sag_editor_header     = self::DEFAULT_SAG_EDITOR_HEADER;
        } elseif ($preset === 'legacy') {
            $this->theme_primary               = self::LEGACY_PRIMARY;
            $this->theme_sidebar_bg            = self::LEGACY_SIDEBAR_BG;
            $this->theme_sag_editor_bg         = self::LEGACY_SAG_EDITOR_BG;
            $this->theme_sag_editor_wrapper_bg = self::LEGACY_SAG_EDITOR_WRAPPER;
            $this->theme_sag_editor_header     = self::LEGACY_SAG_EDITOR_HEADER;
        }
    }

    public function save(): void
    {
        $settings = app(SettingsService::class);

        $settings->set('login_url_admin', trim($this->login_url_admin));
        $settings->set('login_url_medarbejder', trim($this->login_url_medarbejder));
        $settings->set('login_url_kreditor', trim($this->login_url_kreditor));

        $settings->set('app_name', $this->app_name);
        $settings->set('app_slogan', $this->app_slogan);
        $settings->set('app_url', $this->app_url);
        $settings->set('environment', $this->environment);

        if ($this->environment === 'live') {
            $this->is_live_locked = true;
        }

        $settings->set('theme_preset', $this->theme_preset);
        $settings->set('theme_primary', $this->theme_primary);
        $settings->set('theme_sidebar_bg', $this->theme_sidebar_bg);
        $settings->set('theme_sag_editor_bg', $this->theme_sag_editor_bg);
        $settings->set('theme_sag_editor_wrapper_bg', $this->theme_sag_editor_wrapper_bg);
        $settings->set('theme_sag_editor_header', $this->theme_sag_editor_header);

        $settings->set('enable_2fa', $this->enable_2fa);
        $settings->set('two_factor_provider', $this->two_factor_provider);

        $settings->set('twilio_sid', trim($this->twilio_sid));
        $settings->set('twilio_token', trim($this->twilio_token));
        $settings->set('twilio_from_number', trim($this->twilio_from_number));
        $settings->set('twilio_verify_sid', trim($this->twilio_verify_sid));

        foreach ($this->role_2fa as $roleId => $required) {
            Role::where('id', $roleId)->update([
                'requires_two_factor' => (bool) $required,
            ]);
        }

        if (! empty($this->unlock_code)) {
            $this->validate([
                'unlock_code' => 'min:4|same:unlock_code_confirmation',
            ]);

            SystemSetting::updateOrCreate(
                ['key' => 'global_unlock_code'],
                ['value' => Hash::make($this->unlock_code)]
            );

            $this->hasUnlockCode = true;
            $this->reset(['unlock_code', 'unlock_code_confirmation']);
        }

        $settings->set('allowed_ips', trim($this->allowed_ips));

        $this->dispatch('toast', [
            'message' => 'Systemindstillingerne blev gemt!',
            'type'    => 'success',
        ]);
    }

    public function resetImportLock(): void
    {
        $this->importLockUnlockError = '';

        if ($this->environment === 'live' || $this->is_live_locked || ! SystemSetting::isTestEnvironment()) {
            $this->importLockUnlockError = 'Import-låsen kan kun nulstilles i sandkasse/testmiljø — aldrig på live.';
            $this->dispatch('toast', [
                'message' => $this->importLockUnlockError,
                'type'    => 'error',
            ]);
            return;
        }

        $storedHash = SystemSetting::where('key', 'global_unlock_code')->value('value');
        if (! is_string($storedHash) || $storedHash === '' || ! Hash::check($this->importLockUnlockInput, $storedHash)) {
            $this->importLockUnlockError = 'Forkert eller manglende global unlock kode.';
            $this->dispatch('toast', [
                'message' => $this->importLockUnlockError,
                'type'    => 'error',
            ]);
            return;
        }

        SystemSetting::whereIn('key', [
            'system_import_completed',
            'system_import_completed_at',
        ])->delete();

        $this->reset('importLockUnlockInput');

        Log::warning('System import-lås nulstillet i sandkasse', [
            'user_id'     => auth()->id(),
            'environment' => $this->environment,
            'database'    => $this->dbName,
        ]);

        $this->dispatch('toast', [
            'message' => 'Import-låsen er nulstillet. Fuld import kræver stadig tom database (maks. 1 bruger).',
            'type'    => 'success',
        ]);
    }

    // Nulstil DB og kør demo fra SystemSettings (Kun i Sandkasse)
    public function runDemoFromSettings()
    {
        if ($this->environment === 'live' || $this->is_live_locked || ! SystemSetting::isTestEnvironment()) {
            return;
        }

        $connectionName = config('database.default');
        $databaseName = config("database.connections.{$connectionName}.database");

        $beforeCounts = [
            'konsulenters'     => DB::table('konsulenters')->count(),
            'sagers'           => DB::table('sagers')->count(),
            'hoved_konsulent'  => Schema::hasTable('hoved_konsulent') ? DB::table('hoved_konsulent')->count() : null,
            'skjult_konsulent' => Schema::hasTable('skjult_konsulent') ? DB::table('skjult_konsulent')->count() : null,
        ];

        Log::info('DemoDataSeeder reset startet', [
            'connection' => $connectionName,
            'database'   => $databaseName,
            'before'     => $beforeCounts,
        ]);

        try {
            @set_time_limit(300);
            @ini_set('max_execution_time', '300');

            Schema::disableForeignKeyConstraints();

            $sandboxTables = [
                'sager_kreditor',
                'sager_debitor',
                'sager_sagsbehandler',
                'sager_konsulent',
                'sager_status',
                'sager_ktr',
                'sager_bemaerkning',
                'sager_afslutning',
                'sager_udlaeg',
                'hoved_konsulent',
                'skjult_konsulent',
                'sagers',
                'konsulenters',
            ];

            foreach ($sandboxTables as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->truncate();
                }
            }

            $seedersToRun = [
                DemoDataSeeder::class,
            ];

            foreach ($seedersToRun as $seederClass) {
                if (class_exists($seederClass)) {
                    (new $seederClass())->run();
                }
            }
        } catch (\Throwable $e) {
            Log::error('DemoDataSeeder reset fejlede', [
                'connection' => $connectionName,
                'database'   => $databaseName,
                'error'      => $e->getMessage(),
                'file'       => basename($e->getFile()),
                'line'       => $e->getLine(),
            ]);

            throw new \Exception(
                'Seeder fejl: ' . $e->getMessage() . ' (Linje: ' . $e->getLine() . ' i ' . basename($e->getFile()) . ')'
            );
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        Artisan::call('cache:clear');
        Artisan::call('config:clear');
        Artisan::call('view:clear');

        $toastData = app(ToastService::class)->success(
            'Systemet er nulstillet med friske demo-data!',
            'Succes!'
        );
        session()->flash('toast', $toastData);
        session(['show_welcome_modal' => true]);

        return redirect()->route('dashboard');
    }

    public function unlockDbInfo(): void
    {
        $setting = SystemSetting::where('key', 'global_unlock_code')->first();

        if (! $setting || ! Hash::check($this->dbUnlockInput, $setting->value)) {
            $this->dbUnlockError = 'Forkert unlock kode.';
            return;
        }

        $this->dbUnlockError = '';
        $this->showDbInfo = true;
        $this->reset('dbUnlockInput');
    }

    public function lockDbInfo(): void
    {
        $this->showDbInfo = false;
        $this->reset(['dbUnlockInput', 'dbUnlockError']);
    }

    public function testTwilioConnection(): void
    {
        $sid   = trim($this->twilio_sid) ?: (string) config('services.twilio.sid', '');
        $token = trim($this->twilio_token) ?: (string) config('services.twilio.token', '');
        $from  = trim($this->twilio_from_number) ?: (string) config('services.twilio.from', '');

        if ($sid === '' || $token === '' || $from === '') {
            $this->dispatch('toast', message: 'Udfyld Account SID, Auth Token og Afsendernummer først.', type: 'error');
            return;
        }

        try {
            $client = new \Twilio\Rest\Client($sid, $token);
            $account = $client->api->v2010->accounts($sid)->fetch();

            $this->dispatch(
                'toast',
                message: "Forbindelse OK ({$account->friendlyName} - Status: {$account->status}).",
                type: 'success'
            );
        } catch (\Throwable $e) {
            $this->dispatch('toast', message: 'Twilio fejl: ' . $e->getMessage(), type: 'error');
        }
    }

    public function render()
    {
        return view('livewire.admin.system-settings.manage-settings', [
            'allRoles' => Role::all(),
        ]);
    }
}