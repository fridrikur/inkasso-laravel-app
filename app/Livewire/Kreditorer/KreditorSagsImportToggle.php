<?php

namespace App\Livewire\Kreditorer;

use App\Models\Kreditorer;
use App\Services\ToastService;
use Livewire\Component;

class KreditorSagsImportToggle extends Component
{
    public int $kreditorId;

    public function mount(int $kreditorId): void
    {
        $this->kreditorId = $kreditorId;
    }

    public function toggle(): void
    {
        $kreditor = Kreditorer::query()->find($this->kreditorId);

        if (! $kreditor) {
            $msg = 'Kreditor blev ikke fundet.';
            session()->flash('error', $msg);
            app(ToastService::class)->error($msg);
            return;
        }

        $enabled = $kreditor->toggleCaseImport();
        $statusText = $enabled ? 'tilladt' : 'blokeret';
        $msg = "Import af sager er nu {$statusText} for {$kreditor->navn}.";

        session()->flash('success', $msg);
        app(ToastService::class)->success($msg);

        $this->dispatch('kreditor-sags-import-toggled', kreditorId: $kreditor->id, enabled: $enabled);
    }

    public function render()
    {
        $kreditor = Kreditorer::query()->with('importSetting')->find($this->kreditorId);

        return view('livewire.kreditorer.kreditor-sags-import-toggle', [
            'kreditor' => $kreditor,
            'allowed'  => $kreditor?->allowsCaseImport() ?? false,
        ]);
    }
}