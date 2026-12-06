<?php

namespace App\Livewire\Admin\SystemSettings;

use App\Http\Middleware\CheckLoginIpWhitelist;
use App\Models\IpAccessRule;
use App\Models\SystemSetting;
use App\Services\SettingsService;
use App\Services\ToastService;
use Closure;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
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

    // Rollespecifikke login URL / endpoints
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
    public string $environment = 'sandbox';
    public bool $is_live_locked = false;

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

    // 2FA Indstillinger
    public bool $enable_2fa = true;
    public string $two_factor_provider = 'totp';
    public array $role_2fa = [];

    // IP- & landeregler + whitelist / blacklist
    public string $allowed_ips = '';
    public string $currentIp = '';
    public bool $denmarkOnly = false;
    public bool $whitelistEnabled = false;
    public bool $allowLocalIps = true;

    public string $ipOrCidr = '';
    public string $label = '';

    public string $blacklistIpOrCidr = '';
    public string $blacklistLabel = '';

    public function mount(): void
    {
        $connectionName = config('database.default');
        $connectionConfig = config("database.connections.{$connectionName}");

        $this->dbName   = $connectionConfig['database'] ?? 'Ukendt';
        $this->dbHost   = $connectionConfig['host'] ?? 'Ukendt';
        $this->dbDriver = $connectionConfig['driver'] ?? 'mysql';
        $this->dbUser   = $connectionConfig['username'] ?? 'Ukendt';

        $settings = app(SettingsService::class);
        $currentRequestUrl = request()->getSchemeAndHttpHost();

        $this->currentIp        = (string) request()->ip();
        $this->allowed_ips      = (string) $settings->get('allowed_ips', '');
        $this->denmarkOnly      = (bool) $settings->get('denmark_only', false);
        $this->whitelistEnabled = (bool) $settings->get('whitelist_enabled', false);
        $this->allowLocalIps    = (bool) $settings->get('allow_local_ips', true);

        $this->login_url_admin       = $settings->get('login_url_admin', '/login/admin');
        $this->login_url_medarbejder = $settings->get('login_url_medarbejder', '/login/medarbejder');
        $this->login_url_kreditor    = $settings->get('login_url_kreditor', '/login/kreditor');

        $this->app_name   = $settings->get('app_name', 'Sagsbehandling');
        $this->app_slogan = $settings->get('app_slogan', 'Sagsadministration');
        $this->app_url    = $settings->get('app_url', $currentRequestUrl);

        $savedEnv = $settings->get('environment', null);

        if ($savedEnv === 'live') {
            $this->environment = 'live';
            $this->is_live_locked = true;
        } else {
            $isLiveDomain = str_contains($currentRequestUrl, 'd1k2g3db.com');
            $this->environment = $isLiveDomain ? 'live' : ($savedEnv ?? 'sandbox');
            $this->is_live_locked = false;
        }

        $this->hasUnlockCode = SystemSetting::where('key', 'global_unlock_code')->value('value') !== null;

        $this->theme_preset                = $settings->get('theme_preset', 'default');
        $this->theme_primary               = $settings->get('theme_primary', self::DEFAULT_PRIMARY);
        $this->theme_sidebar_bg            = $settings->get('theme_sidebar_bg', self::DEFAULT_SIDEBAR_BG);
        $this->theme_sag_editor_bg         = $settings->get('theme_sag_editor_bg', self::DEFAULT_SAG_EDITOR_BG);
        $this->theme_sag_editor_wrapper_bg = $settings->get('theme_sag_editor_wrapper_bg', self::DEFAULT_SAG_EDITOR_WRAPPER);
        $this->theme_sag_editor_header     = $settings->get('theme_sag_editor_header', self::DEFAULT_SAG_EDITOR_HEADER);

        $this->twilio_sid        = $settings->get('twilio_sid', '');
        $this->twilio_token      = $settings->get('twilio_token', '');
        $this->twilio_verify_sid = $settings->get('twilio_verify_sid', '');
        $this->twilio_enabled    = (bool) $settings->get('twilio_enabled', false);

        $this->enable_2fa          = (bool) $settings->get('enable_2fa', true);
        $this->two_factor_provider = $settings->get('two_factor_provider', 'totp');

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

    public function saveSettings(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('denmark_only', $this->denmarkOnly);
        $settings->set('whitelist_enabled', $this->whitelistEnabled);
        $settings->set('allow_local_ips', $this->allowLocalIps);
        $settings->set('allowed_ips', trim($this->allowed_ips));

        $this->clearIpRuleCaches();

        session()->flash('status', 'IP- & landeregler er gemt.');
        $this->dispatch('toast', [
            'message' => 'IP- & landeregler er gemt!',
            'type'    => 'success',
        ]);
    }

    public function addCurrentIp(): void
    {
        $ip = trim((string) request()->ip());
        if ($ip === '' || ! $this->isValidIpOrCidr($ip)) {
            $this->addError('ipOrCidr', 'Kunne ikke aflæse en gyldig IP-adresse.');
            return;
        }

        $this->ipOrCidr = $ip;
        if (blank($this->label)) {
            $this->label = 'Min nuværende IP';
        }

        $this->addRule();
    }

    public function addRule(): void
    {
        $this->validate([
            'ipOrCidr' => ['required', 'string', 'max:45', function (string $attribute, mixed $value, Closure $fail): void {
                if (! $this->isValidIpOrCidr(trim((string) $value))) {
                    $fail('Indtast en gyldig IPv4/IPv6-adresse eller et gyldigt CIDR-interval (f.eks. 80.160.0.0/16).');
                }
            }],
            'label' => ['nullable', 'string', 'max:255'],
        ]);

        IpAccessRule::firstOrCreate(
            [
                'ip_or_cidr' => trim($this->ipOrCidr),
                'type'       => 'whitelist',
            ],
            [
                'label'     => trim($this->label) !== '' ? trim($this->label) : null,
                'user_id'   => auth()->id(),
                'is_active' => true,
            ]
        );

        $this->reset(['ipOrCidr', 'label']);
        $this->clearIpRuleCaches();
        session()->flash('status', 'Whitelist-IP tilføjet.');
    }

    public function toggleRule(int $ruleId): void
    {
        $rule = IpAccessRule::where(function ($query) {
            $query->where('type', 'whitelist')
                ->orWhereNull('type');
        })->find($ruleId);

        if (! $rule) {
            return;
        }

        $rule->update([
            'is_active' => ! $rule->is_active,
        ]);

        $this->clearIpRuleCaches();
        session()->flash('status', 'Whitelist-regel opdateret.');
    }

    public function deleteRule(int $ruleId): void
    {
        $deleted = IpAccessRule::where(function ($query) {
            $query->where('type', 'whitelist')
                ->orWhereNull('type');
        })->whereKey($ruleId)->delete();

        if ($deleted > 0) {
            $this->clearIpRuleCaches();
            session()->flash('status', 'Whitelist-regel slettet.');
        }
    }

    public function addBlacklistRule(): void
    {
        $this->validate([
            'blacklistIpOrCidr' => ['required', 'string', 'max:45', function (string $attribute, mixed $value, Closure $fail): void {
                if (! $this->isValidIpOrCidr(trim((string) $value))) {
                    $fail('Indtast en gyldig IPv4/IPv6-adresse eller et gyldigt CIDR-interval.');
                }
            }],
            'blacklistLabel' => ['nullable', 'string', 'max:255'],
        ]);

        IpAccessRule::firstOrCreate(
            [
                'ip_or_cidr' => trim($this->blacklistIpOrCidr),
                'type'       => 'blacklist',
            ],
            [
                'label'     => trim($this->blacklistLabel) !== '' ? trim($this->blacklistLabel) : null,
                'user_id'   => auth()->id(),
                'is_active' => true,
            ]
        );

        $this->reset(['blacklistIpOrCidr', 'blacklistLabel']);
        $this->clearIpRuleCaches();
        session()->flash('status', 'IP tilføjet til blacklist.');
    }

    public function toggleBlacklistRule(int $ruleId): void
    {
        $rule = IpAccessRule::where('type', 'blacklist')->find($ruleId);
        if (! $rule) {
            return;
        }

        $rule->update([
            'is_active' => ! $rule->is_active,
        ]);

        $this->clearIpRuleCaches();
        session()->flash('status', 'Blacklist-regel opdateret.');
    }

    public function deleteBlacklistRule(int $ruleId): void
    {
        $deleted = IpAccessRule::where('type', 'blacklist')
            ->whereKey($ruleId)
            ->delete();

        if ($deleted > 0) {
            $this->clearIpRuleCaches();
            session()->flash('status', 'Blacklist-regel slettet.');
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

        $settings->set('twilio_sid', trim($this->twilio_sid));
        $settings->set('twilio_token', trim($this->twilio_token));
        $settings->set('twilio_verify_sid', trim($this->twilio_verify_sid));
        $settings->set('twilio_enabled', $this->twilio_enabled);

        $settings->set('enable_2fa', $this->enable_2fa);
        $settings->set('two_factor_provider', $this->two_factor_provider);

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
        $settings->set('denmark_only', $this->denmarkOnly);
        $settings->set('whitelist_enabled', $this->whitelistEnabled);
        $settings->set('allow_local_ips', $this->allowLocalIps);
        $this->clearIpRuleCaches();

        $this->dispatch('toast', [
            'message' => 'Systemindstillingerne blev gemt!',
            'type'    => 'success',
        ]);
    }

    public function runDemoFromSettings()
    {
        if ($this->environment === 'live') {
            return;
        }

        try {
            @set_time_limit(300);
            @ini_set('max_execution_time', '300');

            Schema::disableForeignKeyConstraints();

            $seedersToRun = [
                DemoDataSeeder::class,
            ];

            foreach ($seedersToRun as $seederClass) {
                if (class_exists($seederClass)) {
                    (new $seederClass())->run();
                }
            }
        } catch (\Throwable $e) {
            Schema::enableForeignKeyConstraints();
            throw new \Exception('Seeder fejl: ' . $e->getMessage() . ' (Linje: ' . $e->getLine() . ' i ' . basename($e->getFile()) . ')');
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

    private function clearIpRuleCaches(): void
    {
        Cache::forget(CheckLoginIpWhitelist::CACHE_KEY_WHITELIST);
        Cache::forget(CheckLoginIpWhitelist::CACHE_KEY_BLACKLIST);
    }

    private function isValidIpOrCidr(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
            return true;
        }

        if (! str_contains($value, '/')) {
            return false;
        }

        [$subnet, $bits] = explode('/', $value, 2);
        if ($bits === '' || ! ctype_digit($bits)) {
            return false;
        }

        $ipBin = @inet_pton($subnet);
        if ($ipBin === false) {
            return false;
        }

        $prefixLen = (int) $bits;
        $maxBits = strlen($ipBin) * 8;

        return $prefixLen >= 0 && $prefixLen <= $maxBits;
    }

    public function render()
    {
        $rules = IpAccessRule::with('user')
            ->where(function ($query) {
                $query->where('type', 'whitelist')
                    ->orWhereNull('type');
            })
            ->latest()
            ->get();

        $blacklistRules = IpAccessRule::with('user')
            ->where('type', 'blacklist')
            ->latest()
            ->get();

        return view('livewire.admin.system-settings.manage-settings', [
            'allRoles'       => Role::all(),
            'rules'          => $rules,
            'blacklistRules' => $blacklistRules,
        ]);
    }
}