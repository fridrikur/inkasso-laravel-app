<?php

namespace App\Http\Controllers;

use App\Models\Sager;
use App\Models\Dokument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DokumenterController extends Controller
{
    public function store(Request $request, Sager $sag)
        {
            $user = auth()->user();

        if (!$user->hasAnyRole(['Admin','Medarbejder','Kreditor'])) {
            abort(403);
        }

            $request->validate([
                'file' => 'required|file|max:10240', // 10MB
            ]);

            $file = $request->file('file');

            $path = $file->store('dokumenter/' . $sag->id, 'public');

            Dokument::create([
                'sag_id'        => $sag->id,
                'file_name'     => $file->getClientOriginalName(),
                'file_path'     => $path,
                'file_size'     => $file->getSize(),
                'uploaded_date' => now(),
            ]);

            return back()->with('success', 'Dokument uploadet');
        }

        public function destroy(Sager $sag, Dokument $dokument)
        {
            if (!auth()->user()->hasAnyRole(['Admin', 'Medarbejder'])) {
                abort(403);
            }

            if ($dokument->sag_id !== $sag->id) {
                abort(404);
            }

            if ($dokument->file_path && Storage::disk('public')->exists($dokument->file_path)) {
                Storage::disk('public')->delete($dokument->file_path);
            }
            
            $dokument->delete();

            return back()->with('success', 'Dokument slettet');
        }

        public function index(Sager $sag)
        {
            $dokumenter = $sag->dokumenter()->latest()->get();

            return view('sager.dokumenter.index', compact('sag', 'dokumenter'));
        }

    public function download(Sager $sag, Dokument $dokument)
    {
        $user = auth()->user();

        if (! $user->hasAnyRole(['Admin', 'Medarbejder', 'Kreditor'])) {
            abort(403);
        }

        if ((int) $dokument->sag_id !== (int) $sag->id) {
            abort(404);
        }

        $cleanPath = ltrim(str_replace(['/storage/', 'storage/'], '', (string) $dokument->file_path), '/');
        $downloadName = $dokument->file_name ?: basename($cleanPath);

        // 1. Tjek 'public'-disken (brugt af DokumenterController::store)
        if ($cleanPath !== '' && Storage::disk('public')->exists($cleanPath)) {
            return Storage::disk('public')->download($cleanPath, $downloadName);
        }

        // 2. Tjek 'local'-disken (brugt af Livewire Dokumenter-komponenten)
        if ($cleanPath !== '' && Storage::disk('local')->exists($cleanPath)) {
            return Storage::disk('local')->download($cleanPath, $downloadName);
        }

        // 3. Fallback på rå filnavn i begge disks
        $rawFile = ltrim((string) $dokument->file_name, '/');
        if ($rawFile !== '' && Storage::disk('public')->exists($rawFile)) {
            return Storage::disk('public')->download($rawFile, $downloadName);
        }
        if ($rawFile !== '' && Storage::disk('local')->exists($rawFile)) {
            return Storage::disk('local')->download($rawFile, $downloadName);
        }

        $searchedPublic = Storage::disk('public')->path($cleanPath);
        $searchedLocal = Storage::disk('local')->path($cleanPath);

        abort(404, 'Fysisk fil blev ikke fundet på serveren (Søgt på: ' . $searchedPublic . ' og ' . $searchedLocal . ')');
    }

        public function downloadAll(Sager $sag)
        {
            $user = auth()->user();
            
            if (!$user->hasAnyRole(['Admin', 'Medarbejder', 'Kreditor'])) {
                abort(403);
            }

            $dokumenter = $sag->dokumenter;

            if ($dokumenter->isEmpty()) {
                return back()->with('error', 'Ingen dokumenter at downloade.');
            }

            // Opret et unikt navn til den midlertidige zip-fil
            $zipFileName = 'sag_' . ($sag->sagsnr ?? $sag->id) . '_dokumenter.zip';
            $zipPath = storage_path('app/public/' . $zipFileName);

            $zip = new \ZipArchive();

            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === TRUE) {
                foreach ($dokumenter as $dok) {
                    $fullPath = storage_path('app/public/' . $dok->file_path);
                    
                    // Tjek at filen rent faktisk eksisterer på disken, før den tilføjes
                    if (file_exists($fullPath)) {
                        // Brug det originale filnavn i zip-arkivet (sørg for at undgå navnekonflikter hvis filer hedder det samme)
                        $zip->addFile($fullPath, $dok->file_name);
                    }
                }
                $zip->close();
            } else {
                return back()->with('error', 'Kunne ikke oprette zip-arkiv.');
            }

            // Send zip-filen til download og slet den midlertidigt fra serveren bagefter
            return response()->download($zipPath)->deleteFileAfterSend(true);
        }
}