<?php

namespace App\Livewire\Admin;

use App\Models\IpLoginAlert;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Component;

class IpLoginAlerts extends Component
{
    public function getGroupedIpLoginAlertsProperty(): Collection
    {
        return IpLoginAlert::with('user')
            ->whereNull('seen_at')
            ->latest('id')
            ->get()
            ->groupBy(fn (IpLoginAlert $alert) => ($alert->user_id ?? '0') . '-' . ($alert->attempted_ip ?? $alert->id))
            ->map(fn (Collection $group) => [
                'latest' => $group->first(),
                'count'  => $group->count(),
            ])
            ->values();
    }

    public function markIpAlertAsSeen(int $alertId): void
    {
        if (! auth()->user()?->hasRole('Admin')) {
            return;
        }

        $alert = IpLoginAlert::find($alertId);
        if (! $alert) {
            return;
        }

        // Marker hele gruppen (samme bruger + forsøgt IP) som set på én gang
        IpLoginAlert::whereNull('seen_at')
            ->where('user_id', $alert->user_id)
            ->where('attempted_ip', $alert->attempted_ip)
            ->update(['seen_at' => now()]);
    }

    public function markAsSeen(int $alertId): void
    {
        $this->markIpAlertAsSeen($alertId);
    }

    public function markAllIpAlertsAsSeen(): void
    {
        if (! auth()->user()?->hasRole('Admin')) {
            return;
        }

        IpLoginAlert::whereNull('seen_at')->update(['seen_at' => now()]);
    }

    public function markAllAsSeen(): void
    {
        $this->markAllIpAlertsAsSeen();
    }

    public function render(): View
    {
        return view('livewire.admin.ip-login-alerts', [
            'alerts' => $this->groupedIpLoginAlerts,
        ]);
    }
}