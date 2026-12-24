<?php

namespace App\Livewire\Sager;

use App\Models\Dialog;
use App\Models\DialogMessage;
use App\Models\Sager;
use Livewire\Attributes\On;
use Livewire\Component;

class SagTabs extends Component
{
    public ?Sager $sag = null;

    public string $activeTab = 'stamdata';

    public int $unreadKlientinfo = 0;
    public int $unreadHistorik = 0;
    public int $unreadBogholderi = 0;

    #[On('dialogUpdated')]
    public function handleDialogUpdated(): void
    {
        $this->refreshBadges();
    }

    #[On('dokumentChanged')]
    public function refreshDokumenterCount(): void
    {
        // Re-render badge/tæller ved dokumentændringer
    }

    public function mount(?Sager $sag = null, ?string $activeTab = null): void
    {
        $this->sag = $sag;

        if ($activeTab !== null && $activeTab !== '') {
            $this->activeTab = $activeTab;
        } elseif (empty($this->activeTab)) {
            $this->activeTab = 'stamdata';
        }

        if ($this->isKreditorOnly() && in_array($this->activeTab, ['bogholderi', 'historik'], true)) {
            abort(403, 'Adgang nægtet.');
        }

        $this->markTabAsRead($this->activeTab);
        $this->refreshBadges();
    }

    protected function isKreditorOnly(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasRole('Kreditor')
            && ! $user->hasAnyRole(['Admin', 'admin', 'Medarbejder', 'medarbejder']);
    }

    protected function markTabAsRead(string $tab): void
    {
        $allowedTabs = $this->isKreditorOnly()
            ? ['klientinformation']
            : ['klientinformation', 'bogholderi', 'historik'];

        if (! in_array($tab, $allowedTabs, true)) {
            return;
        }

        if (! auth()->check() || ! $this->sag?->exists) {
            return;
        }

        DialogMessage::whereHas('dialog', function ($q) use ($tab) {
            $q->where('sag_id', $this->sag->id)
                ->where('type', $tab);
        })
            ->whereNull('read_at')
            ->where(function ($q) {
                $q->whereNull('sender_id')
                    ->orWhere('sender_id', '!=', auth()->id());
            })
            ->update(['read_at' => now()]);
    }

    public function refreshBadges(): void
    {
        if (! $this->sag || ! $this->sag->exists) {
            $this->unreadKlientinfo = 0;
            $this->unreadBogholderi = 0;
            $this->unreadHistorik = 0;
            return;
        }

        $user = auth()->user();
        if (! $user) {
            return;
        }

        $isKreditorOnly = $this->isKreditorOnly();

        $types = $isKreditorOnly
            ? ['klientinformation']
            : ['klientinformation', 'bogholderi', 'historik'];

        $dialogs = Dialog::where('sag_id', $this->sag->id)
            ->whereIn('type', $types)
            ->get();

        $this->unreadKlientinfo = $dialogs->firstWhere('type', 'klientinformation')?->unreadForUser($user) ?? 0;
        $this->unreadHistorik = $isKreditorOnly
            ? 0
            : ($dialogs->firstWhere('type', 'historik')?->unreadForUser($user) ?? 0);
        $this->unreadBogholderi = $isKreditorOnly
            ? 0
            : ($dialogs->firstWhere('type', 'bogholderi')?->unreadForUser($user) ?? 0);
    }

    public function render()
    {
        return view('livewire.sager.sag-tabs', [
            'canSeeInternalTabs' => ! $this->isKreditorOnly(),
        ]);
    }
}