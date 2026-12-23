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

    public function mount(?Sager $sag = null, ?string $activeTab = null)
    {
        $this->sag = $sag;

        // Behold den nuværende fane, hvis $activeTab ikke sendes med ved re-render
        if ($activeTab !== null) {
            $this->activeTab = $activeTab;
        } elseif (empty($this->activeTab)) {
            $this->activeTab = 'stamdata';
        }

        $this->refreshBadges();
    }

    #[On('dokumentChanged')]
    public function refreshDokumenterCount(): void
    {
        // Livewire renderer automatisk komponenten igen, når denne metode kører
    }

    public function selectTab(string $tab): void
    {
        $this->activeTab = $tab;

        if (in_array($tab, ['klientinformation', 'bogholderi', 'historik'], true) && auth()->check() && $this->sag) {
            $userId = auth()->id();

            DialogMessage::whereHas('dialog', function ($q) use ($tab) {
                $q->where('sag_id', $this->sag->id)
                    ->where('type', $tab);
            })
                ->whereNull('read_at')
                ->where('sender_id', '!=', $userId)
                ->update(['read_at' => now()]);
        }

        $this->refreshBadges();
    }

    public function refreshBadges(): void
    {
        if (! $this->sag || ! $this->sag->exists) {
            $this->unreadKlientinfo = 0;
            $this->unreadBogholderi = 0;
            $this->unreadHistorik   = 0;
            return;
        }

        $user = auth()->user();
        if (! $user) {
            return;
        }

        $dialogs = Dialog::where('sag_id', $this->sag->id)->get();

        $this->unreadKlientinfo = $dialogs->firstWhere('type', 'klientinformation')?->unreadForUser($user) ?? 0;
        $this->unreadHistorik   = $dialogs->firstWhere('type', 'historik')?->unreadForUser($user) ?? 0;
        $this->unreadBogholderi = $dialogs->firstWhere('type', 'bogholderi')?->unreadForUser($user) ?? 0;
    }

    public function render()
    {
        return view('livewire.sager.sag-tabs');
    }
}