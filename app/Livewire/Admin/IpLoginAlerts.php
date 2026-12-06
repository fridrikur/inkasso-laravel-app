<?php

namespace App\Livewire\Admin;

use App\Models\IpLoginAlert;
use Livewire\Component;

class IpLoginAlerts extends Component
{
    public function markAsSeen(int $alertId): void
    {
        IpLoginAlert::whereKey($alertId)->update(['seen_at' => now()]);
    }

    public function markAllAsSeen(): void
    {
        IpLoginAlert::whereNull('seen_at')->update(['seen_at' => now()]);
    }

    public function render()
    {
        $alerts = IpLoginAlert::with('user')
            ->whereNull('seen_at')
            ->latest()
            ->take(10)
            ->get();

        return view('livewire.admin.ip-login-alerts', [
            'alerts' => $alerts,
        ]);
    }
}