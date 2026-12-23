<?php

namespace App\Livewire\Sager;

use App\Models\Sager;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

class Dokumenter extends Component
{
    use WithFileUploads;

    public Sager $sag;
    public $newDokument = null;

    public function mount(Sager $sag): void
    {
        $user = auth()->user();

        if (! $user || ! method_exists($user, 'hasAnyRole') || ! $user->hasAnyRole(['Admin', 'Medarbejder', 'Kreditor'])) {
            abort(403);
        }

        $this->sag = $sag;
    }

    public function uploadDokument(): void
    {
        $user = auth()->user();

        if (! $user || ! method_exists($user, 'hasAnyRole') || ! $user->hasAnyRole(['Admin', 'Medarbejder', 'Kreditor'])) {
            abort(403);
        }

        if (! $this->sag || ! $this->sag->exists) {
            return;
        }

        $this->validate([
            'newDokument' => 'required|file|max:20480',
        ]);

        $path = $this->newDokument->store("sager/{$this->sag->id}/dokumenter", 'local');

        $this->sag->dokumenter()->create([
            'file_name'     => $this->newDokument->getClientOriginalName(),
            'file_path'     => $path,
            'file_size'     => $this->newDokument->getSize(),
            'uploaded_date' => now(),
        ]);

        $this->reset('newDokument');

        $this->dispatch('dokumentChanged');
        $this->dispatch('toast', message: 'Dokument uploadet.', type: 'success');
    }

    public function deleteDokument(int $dokumentId): void
    {
        $user = auth()->user();

        if (! $user || ! method_exists($user, 'hasAnyRole') || ! $user->hasAnyRole(['Admin', 'Medarbejder'])) {
            abort(403);
        }

        if (! $this->sag || ! $this->sag->exists) {
            return;
        }

        $dokument = $this->sag->dokumenter()->find($dokumentId);

        if (! $dokument) {
            return;
        }

        $cleanPath = ltrim(str_replace(['/storage/', 'storage/'], '', (string) $dokument->file_path), '/');

        if ($cleanPath !== '' && Storage::disk('public')->exists($cleanPath)) {
            Storage::disk('public')->delete($cleanPath);
        } elseif ($cleanPath !== '' && Storage::disk('local')->exists($cleanPath)) {
            Storage::disk('local')->delete($cleanPath);
        }

        $dokument->delete();

        $this->dispatch('dokumentChanged');
        $this->dispatch('toast', message: 'Dokument slettet.', type: 'info');
    }

    public function render()
    {
        $dokumenter = ($this->sag && $this->sag->exists)
            ? $this->sag->dokumenter()->latest()->get()
            : collect();

        return view('livewire.sager.dokumenter', [
            'dokumenter' => $dokumenter,
        ]);
    }
}