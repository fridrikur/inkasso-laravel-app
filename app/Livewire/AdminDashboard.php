<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use App\Models\Sager;
use App\Models\Kreditorer;
use App\Models\User;
use App\Models\Konsulenter;
use App\Models\Sagsbehandler;
use App\Models\IpAccessRule;
use App\Models\IpLoginAlert;
use Spatie\Permission\Models\Role;
use App\Services\Gdpr\SagerGdprService;
use App\Services\Dashboard\SagerChartService;
use Spatie\Activitylog\Models\Activity;
use App\Models\SagLock;
use App\Models\SagEditRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminDashboard extends Component
{
    use WithPagination;

    protected SagerChartService $chartService;

    public $search = '';
    public $sortField = 'sagers.id';
    public $sortAsc = true;
    public $selectedKreditor = null;

    public $activities = null;

    public array $recordsByKreditor = [];
    public array $userStats = [];
    public array $roleStats = [];
    public array $konsulentStats = [];
    public array $sagsbehandlerStats = [];
    public array $systemWarnings = [];

    public int|float $maxKonsulentSager = 1;
    public int|float $maxSagsbehandlerSager = 1;

    public $gdprExpired = 0;
    public $gdprExpiring = 0;

    public $sessionSeconds = 0;
    public $loginAt;

    public $quickMenuScreen = 'main';

    public $activeTab = 'overview';
    public bool $showQuickMenu = false;
    public bool $readyToLoad = false;

    public bool $loadUnhandled = false;
    public bool $loadIncoming = false;
    public bool $loadUnread = false;
    public bool $loadEditing = false;
    public bool $showWelcomeModal = false;

    public int $loadedSections = 0;
    public int $totalSections = 4;

    public int $previousPendingCount = 0;

    /**
     * Livewire 3 Event Listeners
     */
    #[On('kreditor-filter-changed')]
    public function handleKreditorFilterChanged($kreditor = null)
    {
        $this->selectedKreditor = $kreditor;
        $this->resetPage();
    }

    #[On('refreshDashboard')]
    public function refreshDashboard()
    {
        $this->resetPage();
    }

    #[Computed]
    public function activeEditingLocks()
    {
        return SagLock::with(['sag', 'user'])
            ->active()
            ->where('currentsag_locked', false)
            ->latest('locked_at')
            ->get()
            ->reject(function ($lock) {
                return $lock->sag && $lock->sag->isEligibleForGdprDeletion();
            });
    }

    #[Computed]
    public function activeCoffeeLocks()
    {
        return SagLock::with(['sag', 'user'])
            ->active()
            ->where('currentsag_locked', true)
            ->latest('locked_at')
            ->get()
            ->reject(function ($lock) {
                return $lock->sag && $lock->sag->isEligibleForGdprDeletion();
            });
    }

    #[Computed]
    public function ipLoginAlerts()
    {
        return IpLoginAlert::query()
            ->with('user')
            ->whereNull('seen_at')
            ->latest()
            ->take(25)
            ->get();
    }

    #[Computed]
    public function groupedIpLoginAlerts()
    {
        return $this->ipLoginAlerts
            ->groupBy(fn (IpLoginAlert $alert) => ($alert->user_id ?? '0') . '|' . $alert->attempted_ip)
            ->map(function ($group) {
                /** @var IpLoginAlert $latest */
                $latest = $group->first();

                return [
                    'latest' => $latest,
                    'count'  => $group->count(),
                    'ids'    => $group->pluck('id')->all(),
                ];
            })
            ->values();
    }

    public function mount()
    {
        $this->loginAt = auth()->user()->last_login_at ?? now();
        $this->activities = collect();
    }

    public function boot(SagerChartService $chartService)
    {
        $this->chartService = $chartService;
    }

    public function toggleQuickMenu()
    {
        $this->showQuickMenu = ! $this->showQuickMenu;

        if ($this->showQuickMenu) {
            $this->quickMenuScreen = 'main';
        }
    }

    public function openImportSagerMenu()
    {
        $this->quickMenuScreen = 'import-sager';
    }

    public function closeQuickMenu()
    {
        $this->showQuickMenu = false;
    }

    public function goToImportSager($lotusID)
    {
        return redirect()->route('sager.import.form', [
            'kreditor' => $lotusID,
        ]);
    }

    public function setTab($tab)
    {
        $this->activeTab = $tab;

        match ($tab) {
            'unhandled'       => $this->loadUnhandled  ?: ($this->loadUnhandled = true)  && $this->loadedSections++,
            'incoming'        => $this->loadIncoming   ?: ($this->loadIncoming = true)   && $this->loadedSections++,
            'unread_messages' => $this->loadUnread     ?: ($this->loadUnread = true)     && $this->loadedSections++,
            'live_editing'    => $this->loadEditing    ?: ($this->loadEditing = true)    && $this->loadedSections++,
            default           => null,
        };

        if ($tab === 'overview') {
            $this->dispatch('refresh-sager-chart');
        }
    }

    /**
     * Klik på kreditor fra oversigtskortene i AdminDashboard
     */
    public function filterByKreditor($kreditor = null)
    {
        $this->selectedKreditor = ($this->selectedKreditor === $kreditor) ? null : $kreditor;
        $this->resetPage();
    }

    private function loadStats(SagerGdprService $gdpr)
    {
        $stats = Cache::remember('admin.dashboard.stats', 60, function () {
            return [
                'recordsByKreditor' => DB::table('kreditors')
                    ->leftJoin('sager_kreditor', 'kreditors.id', '=', 'sager_kreditor.kreditor_id')
                    ->select('kreditors.navn', DB::raw('COUNT(sager_kreditor.sag_id) as count'))
                    ->groupBy('kreditors.id', 'kreditors.navn')
                    ->orderByDesc('count')
                    ->limit(10)
                    ->pluck('count', 'navn')
                    ->toArray(),
                'gdprExpired' => Sager::gdprExpired()->count(),
                'gdprExpiring' => Sager::gdprExpiringSoon()->count(),
            ];
        });

        $this->recordsByKreditor = $stats['recordsByKreditor'];
        $this->gdprExpired = $stats['gdprExpired'];
        $this->gdprExpiring = $stats['gdprExpiring'];
    }

    #[Computed]
    public function gdprExpiredCount(): int
    {
        return (int) $this->gdprExpired;
    }

    public function render()
    {
        if (! $this->readyToLoad) {
            return view('livewire.admin.dashboard', [
                'sagers' => collect(),
                'kreditors' => collect(),
                'totalSager' => 0,
                'totalKreditorer' => 0,
                'activities' => collect(),
                'recordsByKreditor' => [],
                'userStats' => [],
                'roleStats' => [],
                'konsulentStats' => [],
                'sagsbehandlerStats' => [],
                'systemWarnings' => [],
                'gdprExpiredCount' => 0,
            ]);
        }

        $totals = Cache::remember('admin.dashboard.totals', 60, fn () => [
            'sager' => Sager::count(),
            'kreditorer' => Kreditorer::count(),
        ]);

        return view('livewire.admin.dashboard', [
            'sagers' => collect(),
            'kreditors' => collect(),
            'totalSager' => $totals['sager'],
            'totalKreditorer' => $totals['kreditorer'],
            'userStats' => $this->userStats,
            'roleStats' => $this->roleStats,
            'konsulentStats' => $this->konsulentStats,
            'sagsbehandlerStats' => $this->sagsbehandlerStats,
            'systemWarnings' => $this->systemWarnings,
            'gdprExpiredCount' => $this->gdprExpired,
        ]);
    }

    public function tickSessionTime()
    {
        $this->sessionSeconds = now()->diffInSeconds($this->loginAt);
    }

    private function loadUserStats()
    {
        $this->userStats = [
            'total' => User::count(),
            'active_today' => User::whereDate('last_login_at', today())->count(),
        ];

        $this->roleStats = Role::withCount('users')
            ->get()
            ->pluck('users_count', 'name')
            ->toArray();
    }

    private function loadRelationStats()
    {
        $this->konsulentStats = Konsulenter::withCount('sager')
            ->orderByDesc('sager_count')
            ->take(5)
            ->pluck('sager_count', 'navn')
            ->toArray();

        $this->sagsbehandlerStats = Sagsbehandler::withCount('sager')
            ->orderByDesc('sager_count')
            ->take(5)
            ->pluck('sager_count', 'navn')
            ->toArray();

        $this->maxKonsulentSager = max(array_values($this->konsulentStats ?: [1]));
        $this->maxSagsbehandlerSager = max(array_values($this->sagsbehandlerStats ?: [1]));
    }

    private function loadSystemWarnings()
    {
        $warnings = [];

        if (Sager::count() === 0) {
            $warnings[] = 'Ingen sager fundet';
        }

        if (Kreditorer::count() === 0) {
            $warnings[] = 'Ingen kreditorer fundet';
        }

        if (User::count() === 0) {
            $warnings[] = 'Ingen brugere fundet';
        }

        if (Sager::whereNull('sagsnr')->count() > 0) {
            $warnings[] = 'Sager uden sagsnummer fundet';
        }

        $this->systemWarnings = $warnings;
    }

    public function goToCreateKreditor()
    {
        return redirect()->route('kreditorer.create');
    }

    public function goToCreateBrev()
    {
        return redirect()->route('admin.breve.opret');
    }

    public function goToFindSag()
    {
        return redirect()->route('sager.search');
    }

    public function goToGdprScan()
    {
        return redirect()->route('gdpr.sager.retention');
    }

    public function goToCreateUser()
    {
        return redirect()->route('users.create');
    }

    public function getLoadingPercentProperty(): int
    {
        $loaded = collect([
            $this->loadUnhandled,
            $this->loadIncoming,
            $this->loadUnread,
            $this->loadEditing,
        ])->filter()->count();

        return (int) round($loaded / $this->totalSections * 100);
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function loadDashboard()
    {
        $gdpr = app(SagerGdprService::class);

        $this->loadStats($gdpr);
        $this->loadUserStats();
        $this->loadRelationStats();
        $this->loadSystemWarnings();

        $this->activities = Activity::query()
            ->with(['causer', 'subject'])
            ->latest()
            ->take(20)
            ->get();

        $this->readyToLoad = true;
        $this->dispatch('dashboard-loaded');
    }

    public function getSagerChartDataProperty()
    {
        return $this->readyToLoad
            ? $this->chartService->getSagerUdvikling()
            : [
                'labels' => [],
                'datasets' => [],
            ];
    }

    public function dismissWelcomeModal(): void
    {
        session()->forget('show_welcome_modal');
    }

    #[Computed]
    public function urgentRequests()
    {
        return SagEditRequest::where('status', 'pending')
            ->with(['sag', 'requester'])
            ->latest()
            ->get();
    }

    public function adminApproveTakeover(int $requestId): void
    {
        if (! auth()->user()?->hasRole('Admin')) {
            $this->dispatch('toast', message: 'Kun administratorer kan godkende overtagelser.', type: 'error');
            return;
        }

        $request = SagEditRequest::findOrFail($requestId);

        SagLock::where('sag_id', $request->sag_id)->delete();

        SagLock::create([
            'sag_id' => $request->sag_id,
            'user_id' => $request->requested_by,
            'locked_at' => now(),
        ]);

        $request->update([
            'status' => 'accepted',
            'responded_at' => now(),
        ]);

        $this->dispatch('toast', message: 'Overtagelsen er godkendt, og sagen er overdraget.', type: 'success');
    }

    public function adminRejectTakeover(int $requestId): void
    {
        if (! auth()->user()?->hasRole('Admin')) {
            $this->dispatch('toast', message: 'Kun administratorer kan afvise overtagelser.', type: 'error');
            return;
        }

        SagEditRequest::where('id', $requestId)->update([
            'status' => 'rejected',
            'responded_at' => now(),
        ]);

        $this->dispatch('toast', message: 'Overtagelses-anmodningen blev afvist.', type: 'info');
    }

    public function adminReleaseLock(int $sagId): void
    {
        if (! auth()->user()?->hasRole('Admin')) {
            $this->dispatch('toast', message: 'Kun administratorer kan frigive låste sager.', type: 'error');
            return;
        }

        SagLock::where('sag_id', $sagId)->delete();

        $this->dispatch('toast', message: 'Sagens lås er blevet frigivet af administrator.', type: 'success');
    }

    public function approveIpAlert(int $alertId, bool $perUser = true): void
    {
        if (! auth()->user()?->hasRole('Admin')) {
            $this->dispatch('toast', message: 'Kun administratorer kan godkende IP-adresser.', type: 'error');
            return;
        }

        $alert = IpLoginAlert::findOrFail($alertId);

        IpAccessRule::firstOrCreate(
            [
                'ip_or_cidr' => $alert->attempted_ip,
                'type'       => 'allow',
                'user_id'    => $perUser ? $alert->user_id : null,
            ],
            [
                'label'     => 'Godkendt fra dashboard alert #' . $alert->id,
                'is_active' => true,
            ]
        );

        IpLoginAlert::where('attempted_ip', $alert->attempted_ip)
            ->when($perUser, fn ($q) => $q->where('user_id', $alert->user_id))
            ->whereNull('seen_at')
            ->update(['seen_at' => now()]);

        unset($this->ipLoginAlerts, $this->groupedIpLoginAlerts);
        $this->dispatch('toast', message: "IP {$alert->attempted_ip} er godkendt.", type: 'success');
    }

    public function blockIpAlert(int $alertId): void
    {
        if (! auth()->user()?->hasRole('Admin')) {
            $this->dispatch('toast', message: 'Kun administratorer kan blokere IP-adresser.', type: 'error');
            return;
        }

        $alert = IpLoginAlert::findOrFail($alertId);

        IpAccessRule::updateOrCreate(
            [
                'ip_or_cidr' => $alert->attempted_ip,
                'type'       => 'deny',
                'user_id'    => null,
            ],
            [
                'label'     => 'Blokeret fra dashboard alert #' . $alert->id,
                'is_active' => true,
            ]
        );

        IpLoginAlert::where('attempted_ip', $alert->attempted_ip)
            ->whereNull('seen_at')
            ->update(['seen_at' => now()]);

        unset($this->ipLoginAlerts, $this->groupedIpLoginAlerts);
        $this->dispatch('toast', message: "IP {$alert->attempted_ip} er blokeret.", type: 'warning');
    }

    public function markIpAlertAsSeen(int $alertId): void
    {
        if (! auth()->user()?->hasRole('Admin')) {
            $this->dispatch('toast', message: 'Kun administratorer kan markere IP-alarmer som set.', type: 'error');
            return;
        }

        $alert = IpLoginAlert::find($alertId);
        if ($alert) {
            IpLoginAlert::where('user_id', $alert->user_id)
                ->where('attempted_ip', $alert->attempted_ip)
                ->whereNull('seen_at')
                ->update(['seen_at' => now()]);
        }

        unset($this->ipLoginAlerts, $this->groupedIpLoginAlerts);
    }

    public function markAllIpAlertsAsSeen(): void
    {
        if (! auth()->user()?->hasRole('Admin')) {
            $this->dispatch('toast', message: 'Kun administratorer kan markere IP-alarmer som set.', type: 'error');
            return;
        }

        IpLoginAlert::whereNull('seen_at')->update(['seen_at' => now()]);

        unset($this->ipLoginAlerts, $this->groupedIpLoginAlerts);
    }

    public function checkPendingRequests()
    {
        $currentCount = SagEditRequest::where('status', 'pending')->count();

        if ($currentCount > $this->previousPendingCount && $this->previousPendingCount !== 0) {
            $this->dispatch('play-knock-sound');
            $this->dispatch('toast', message: 'Ny anmodning om overtagelse af sag modtaget!', type: 'warning');
        }

        $this->previousPendingCount = $currentCount;
    }
}