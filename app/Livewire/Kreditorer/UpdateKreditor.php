<?php

namespace App\Livewire\Kreditorer;

use Livewire\Component;
use App\Models\Kreditorer;
use App\Models\Debitorer;
use App\Models\Sagsbehandler;
use App\Livewire\Forms\KreditorForm;
use App\Models\User;
use App\Models\Sager;
use Livewire\Attributes\Computed;

class UpdateKreditor extends Component
{
    public ?Kreditorer $kreditor;
    public KreditorForm $form;
    
    #[Computed]
    public function suggestedLotusId(): int
    {
        $maxLotusId = Kreditorer::query()
            ->whereNotNull('lotusID')
            ->get()
            ->map(fn ($k) => is_numeric($k->lotusID) ? (int) $k->lotusID : null)
            ->filter()
            ->max();

        return ((int) ($maxLotusId ?? 0)) + 1;
    }

    #[Computed]
    public function lotusIdExists(): bool
    {
        $lotusId = $this->form->lotusID;

        if ($lotusId === null || $lotusId === '') {
            return false;
        }

        return Kreditorer::query()
            ->where('lotusID', $lotusId)
            ->when($this->kreditor?->id, fn ($q, $id) => $q->where('id', '!=', $id))
            ->exists();
    }

    public function mount(Kreditorer $kreditor)
    {
        $this->form->kreditor = $kreditor; 
        $this->form->SetKreditor($kreditor);
    }
    public function save()
    {
        $this->form->update();

        session()->flash('toast', [
            'type' => 'success',
            'message' => 'Kreditor blev gemt.',
        ]);

        $this->dispatch('toast', message: 'Kreditor blev gemt.', type: 'success');
    }
    public function render()
    {
        $users = User::withCount('kreditorer')->get();
        $kreditorer = Kreditorer::all();
        $debitorer = Debitorer::all();
        $sagsbehandlere = Sagsbehandler::withCount('kreditorer')->get();
        $sager = Sager::all();

        return view('livewire.kreditorer.create-kreditor', [
            'kreditorer' => $kreditorer,
            'users' => $users,
            'sagsbehandlere' => $sagsbehandlere,
            'sager' => $sager,
            'debitorer' => $debitorer,
            'hovedsagsbehandler' => $sagsbehandlere,
        ]);
    }
}