<?php

namespace App\Livewire\Admin;

use App\Models\IpAccessRule;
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
                if (! $this->isValidIpOrCidr(trim($value))) {
                    $fail('Indtast en gyldig IPv4/IPv6-adresse eller et gyldigt CIDR-interval (f.eks. 192.0.2.0/24).');
                }
            }],
            'label' => ['nullable', 'string', 'max:120'],
        ]);

        IpAccessRule::updateOrCreate(
            ['ip_or_cidr' => trim($this->ipOrCidr)],
            [
                'label'     => trim($this->label) ?: null,
                'is_active' => true,
            ]
        );

        $this->ipOrCidr = '';
        $this->label = '';
        Cache::forget('ip_access_active_rules');
        session()->flash('status', 'IP-regel tilføjet.');
    }

    public function toggleRule(int $id): void
    {
        $rule = IpAccessRule::findOrFail($id);
        $rule->update(['is_active' => ! $rule->is_active]);
        Cache::forget('ip_access_active_rules');
    }

    public function deleteRule(int $id): void
    {
        IpAccessRule::whereKey($id)->delete();
        Cache::forget('ip_access_active_rules');
        session()->flash('status', 'IP-regel slettet.');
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
        return view('livewire.admin.ip-access-manager', [
            'rules' => IpAccessRule::orderByDesc('id')->get(),
        ]);
    }
}