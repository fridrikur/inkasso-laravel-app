<?php

namespace App\Livewire\Admin;

use App\Http\Middleware\CheckLoginIpWhitelist;
use App\Models\IpAccessRule;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class IpAccessManager extends Component
{
    public bool $denmarkOnly = true;
    public bool $whitelistEnabled = false;
    public bool $allowLocalIps = true;

    public string $ipOrCidr = '';
    public string $label = '';
    public string $currentIp = '';
    public ?int $targetAdminId = null;

    public string $blacklistIpOrCidr = '';
    public string $blacklistLabel = '';

    public ?int $filterAdminId = null;

    public function mount(): void
    {
        $this->currentIp = (string) request()->ip();

        $settings = DB::table('ip_access_settings')->first();
        if (! $settings) {
            DB::table('ip_access_settings')->insert([
                'denmark_only'      => true,
                'whitelist_enabled' => false,
                'allow_local_ips'   => true,
                'created_at'        => now(),
                'updated_at'        => now(),
            ]);
            $settings = DB::table('ip_access_settings')->first();
        }

        $this->denmarkOnly = (bool) $settings->denmark_only;
        $this->whitelistEnabled = (bool) $settings->whitelist_enabled;
        $this->allowLocalIps = (bool) $settings->allow_local_ips;
    }

    public function saveSettings(): void
    {
        DB::table('ip_access_settings')->update([
            'denmark_only'      => $this->denmarkOnly,
            'whitelist_enabled' => $this->whitelistEnabled,
            'allow_local_ips'   => $this->allowLocalIps,
            'updated_at'        => now(),
        ]);

        Cache::forget('ip_access_settings');
        $this->clearRuleCaches();
        session()->flash('status', 'IP- og landeindstillinger er gemt.');
    }

    public function addCurrentIp(): void
    {
        $this->ipOrCidr = $this->currentIp;
        $this->label = $this->label ?: 'Min nuværende IP';
        $this->addRule();
    }

    public function addRule(): void
    {
        $this->validate([
            'ipOrCidr' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) {
                if (! $this->isValidIpOrCidr(trim((string) $value))) {
                    $fail('Indtast en gyldig IPv4/IPv6-adresse eller et gyldigt CIDR-interval (f.eks. 192.0.2.0/24).');
                }
            }],
            'label'         => ['nullable', 'string', 'max:120'],
            'targetAdminId' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $assignedUserId = $this->targetAdminId ?: auth()->id();

        IpAccessRule::updateOrCreate(
            [
                'ip_or_cidr' => trim($this->ipOrCidr),
                'type'       => 'whitelist',
                'user_id'    => $assignedUserId,
            ],
            [
                'label'     => trim($this->label) ?: null,
                'is_active' => true,
            ]
        );

        $this->ipOrCidr = '';
        $this->label = '';
        $this->targetAdminId = null;
        $this->clearRuleCaches($assignedUserId);
        session()->flash('status', 'Godkendt IP tilføjet.');
    }

    public function toggleRule(int $id): void
    {
        $rule = IpAccessRule::where(function ($query) {
            $query->where('type', 'whitelist')
                ->orWhereNull('type');
        })->findOrFail($id);

        $rule->update(['is_active' => ! $rule->is_active]);
        $this->clearRuleCaches($rule->user_id);
    }

    public function deleteRule(int $id): void
    {
        $rule = IpAccessRule::where(function ($query) {
            $query->where('type', 'whitelist')
                ->orWhereNull('type');
        })->find($id);

        $userId = $rule?->user_id;

        if ($rule) {
            $rule->delete();
            $this->clearRuleCaches($userId);
            session()->flash('status', 'IP-regel slettet.');
        }
    }

    public function addBlacklistRule(): void
    {
        $this->validate([
            'blacklistIpOrCidr' => ['required', 'string', 'max:64', function ($attribute, $value, $fail) {
                if (! $this->isValidIpOrCidr(trim((string) $value))) {
                    $fail('Indtast en gyldig IPv4/IPv6-adresse eller et gyldigt CIDR-interval (f.eks. 192.0.2.0/24).');
                }
            }],
            'blacklistLabel' => ['nullable', 'string', 'max:120'],
        ]);

        IpAccessRule::updateOrCreate(
            [
                'ip_or_cidr' => trim($this->blacklistIpOrCidr),
                'type'       => 'blacklist',
            ],
            [
                'label'     => trim($this->blacklistLabel) ?: null,
                'user_id'   => auth()->id(),
                'is_active' => true,
            ]
        );

        $this->blacklistIpOrCidr = '';
        $this->blacklistLabel = '';
        $this->clearRuleCaches();
        session()->flash('status', 'IP-regel tilføjet til blacklist.');
    }

    public function toggleBlacklistRule(int $id): void
    {
        $rule = IpAccessRule::where('type', 'blacklist')->findOrFail($id);
        $rule->update(['is_active' => ! $rule->is_active]);
        $this->clearRuleCaches();
    }

    public function deleteBlacklistRule(int $id): void
    {
        IpAccessRule::where('type', 'blacklist')
            ->whereKey($id)
            ->delete();

        $this->clearRuleCaches();
        session()->flash('status', 'Blacklist-regel slettet.');
    }

    private function clearRuleCaches(?int $userId = null): void
    {
        Cache::forget('ip_access_active_rules');
        Cache::forget(CheckLoginIpWhitelist::CACHE_KEY_WHITELIST);
        Cache::forget(CheckLoginIpWhitelist::CACHE_KEY_BLACKLIST);

        if ($userId !== null) {
            Cache::forget("ip_access_admin_{$userId}");
        }
    }

    private function isValidIpOrCidr(string $entry): bool
    {
        if (! str_contains($entry, '/')) {
            return filter_var($entry, FILTER_VALIDATE_IP) !== false;
        }

        [$ip, $prefix] = explode('/', $entry, 2);
        if (! ctype_digit($prefix) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $maxBits = str_contains($ip, ':') ? 128 : 32;
        $prefixInt = (int) $prefix;

        return $prefixInt >= 0 && $prefixInt <= $maxBits;
    }

    public function render()
{
    $rulesQuery = IpAccessRule::with('user')
        ->where(function ($query) {
            $query->where('type', 'whitelist')
                ->orWhereNull('type');
        });

    if (filled($this->filterAdminId)) {
        $rulesQuery->where('user_id', (int) $this->filterAdminId);
    }

    $rules = $rulesQuery->orderByDesc('id')->get();

    $blacklistRules = IpAccessRule::with('user')
        ->where('type', 'blacklist')
        ->orderByDesc('id')
        ->get();

    $adminUsers = User::whereHas('roles', function ($query) {
        $query->where('name', 'Admin');
    })->orderBy('name')->get();

    $rulesQuery = IpAccessRule::with(['user.roles'])
    ->where(function ($query) {
        $query->where('type', 'whitelist')
            ->orWhereNull('type');
    });

    return view('livewire.admin.ip-access-manager', [
        'rules'          => $rules,
        'blacklistRules' => $blacklistRules,
        'adminUsers'     => $adminUsers,
        'rulesQuery'     => $rulesQuery,
    ]);
}

    public function resetAdminFilter(): void
    {
        $this->filterAdminId = null;
    }
}