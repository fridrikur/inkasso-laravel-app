<?php

namespace App\Livewire\Admin;

use App\Models\IpLoginAlert;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class IpLoginAlerts extends Component
{
    public function markAsSeen(int $alertId): void
    {
        if (! auth()->user()?->hasRole('Admin')) {
            return;
        }

        IpLoginAlert::whereKey($alertId)->update(['seen_at' => now()]);
    }

    public function markAllAsSeen(): void
    {
        if (! auth()->user()?->hasRole('Admin')) {
            return;
        }

        IpLoginAlert::whereNull('seen_at')->update(['seen_at' => now()]);
    }

    public function render(): View
    {
        $alerts = IpLoginAlert::with('user')
            ->whereNull('seen_at')
            ->latest('id')
            ->take(10)
            ->get();

        return view('livewire.admin.ip-login-alerts', [
            'alerts' => $alerts,
        ]);
    }
}