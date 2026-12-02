<?php

namespace App\Livewire\Sager;

use App\Models\Kreditorer;
use Livewire\Component;

class SelectKreditorForImport extends Component
{
    public string $search = '';
    public bool $onlyAllowed = true;

    public function selectKreditor(int $kreditorId)
    {
        $kreditor = Kreditorer::findOrFail($kreditorId);

        if (! $kreditor->allowsCaseImport()) {
            app(\App\Services\ToastService::class)->error(
                "Sagsimport er blokeret for {$kreditor->navn}."
            );
            return;
        }

        return $this->redirect(
            route('sager.import.form', ['kreditor' => $kreditor->id]),
            navigate: true
        );
    }

    public function render()
    {
        $kreditors = Kreditorer::query()
            ->withCount('sager')
            ->when($this->onlyAllowed, fn ($q) => $q->importAllowed())
            ->when($this->search !== '', function ($q) {
                $q->where(function ($sub) {
                    $sub->where('navn', 'like', '%' . $this->search . '%')
                        ->orWhere('lotusID', 'like', '%' . $this->search . '%');
                });
            })
            ->orderBy('navn')
            ->get();

        return view('livewire.sager.select-kreditor-for-import', [
            'kreditors' => $kreditors,
        ]);
    }
}