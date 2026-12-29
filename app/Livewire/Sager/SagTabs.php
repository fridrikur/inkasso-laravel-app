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

        $userId = auth()->id();
        if (! $userId || ! $this->sag?->exists) {
            return;
        }

        $sagId = $this->sag->id;

        $messageIds = DialogMessage::query()
            ->whereHas('dialog', function ($q) use ($sagId, $tab) {
                $q->where('sag_id', $sagId)
                    ->where('type', $tab);
            })
            ->whereNull('read_at')
            ->where(function ($q) use ($userId) {
                $q->whereNull('sender_id')
                    ->orWhere('sender_id', '!=', $userId);
            })
            ->orderBy('id')
            ->pluck('id');

        if ($messageIds->isEmpty()) {
            return;
        }

        $now = now();

        foreach ($messageIds->chunk(200) as $chunk) {
            retry(3, function () use ($chunk, $now) {
                \Illuminate\Support\Facades\DB::transaction(function () use ($chunk, $now) {
                    DialogMessage::query()
                        ->whereIn('id', $chunk->all())
                        ->whereNull('read_at')
                        ->update([
                            'read_at'    => $now,
                            'updated_at' => $now,
                        ]);
                });
            }, 100);
        }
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