@props([
    'sag' => null,
    'activeTab' => 'stamdata',
    'title' => null,
    'subtitle' => 'Sagsbehandling',
    'interactive' => false, // Kun true i SagEditor
    'isLockedByOther' => false,
    'currentsagLocked' => false,
    'isSagAfsluttet' => false,
    'afslutningLabel' => 'Afsluttet',
    'selectOptions' => [],
    'emptyStatusLabel' => 'Ikke angivet',
])

@php
    $sagExists = $sag && $sag->exists;
    $resolvedTitle = $title ?? ($sagExists ? 'Sag #' . $sag->sagsnr : 'Opret Ny Sag');

    if (! $interactive && $sagExists) {
        $isSagAfsluttet = ! empty($sag->afsluttet) || $sag->afslutning()->exists();
        $readOnlyStatusLabel = $isSagAfsluttet
            ? ($sag->afslutning()->first()?->tekst ?? 'Afsluttet')
            : ($sag->status?->navn ?? 'Ikke angivet');
    }
@endphp

<div class="space-y-4">
    {{-- FÆLLES HEADER --}}
    <div
        style="background-color: var(--theme-sag-editor-header);"
        class="rounded-2xl p-6 text-white shadow-sm transition-colors duration-200 flex items-center justify-between gap-4"
    >
        <div>
            <span class="text-xs font-bold uppercase tracking-wider opacity-80">{{ $subtitle }}</span>
            <h1 class="text-xl font-bold tracking-tight mt-0.5">
                {{ $resolvedTitle }}
            </h1>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            @if($interactive)
                {{-- Her indsætter SagEditor sin kaffepause-knap og interaktive status-dropdown via slot --}}
                {{ $slot }}
            @elseif($sagExists)
                {{-- Read-only status-badge på alle andre faner --}}
                <div class="flex items-center gap-1.5 bg-white/10 backdrop-blur-md px-3 py-1.5 rounded-xl text-xs font-bold text-white border border-white/10 shrink-0">
                    <span class="opacity-75">{{ $isSagAfsluttet ? 'Afsluttet:' : 'Status:' }}</span>
                    <span>{{ $readOnlyStatusLabel }}</span>
                </div>
            @endif
        </div>
    </div>

    {{-- FÆLLES TAB NAVIGATION --}}
    @if($sagExists || $activeTab === 'stamdata')
        @livewire('sager.sag-tabs', [
            'sag' => $sag,
            'activeTab' => $activeTab,
        ], key('sag-tabs-' . $activeTab . '-' . ($sag->id ?? 'ny')))
    @endif
</div>