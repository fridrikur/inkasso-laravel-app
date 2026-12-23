<div class="relative space-y-5" wire:key="medarbejder-sag-search-root">

    {{-- HEADER --}}
    <div class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="text-3xl font-bold tracking-tight text-slate-900">Søg sager</h1>
            <p class="mt-1 text-sm text-slate-500">
                Fri søgning: telefon, nummerplade/stelnr., navn, CPR/CVR, mail eller kreditor.
            </p>
        </div>

        <a href="{{ route('medarbejder.sager.create') }}"
           class="inline-flex items-center justify-center rounded-xl bg-indigo-600 px-5 py-3 text-sm font-semibold text-white shadow transition hover:bg-indigo-700 cursor-pointer">
            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            <span>Opret ny sag</span>
        </a>
    </div>

    {{-- FRITEKST-SØGNING (SAMME MOTOR SOM SAGSEARCH) --}}
    <form wire:submit.prevent="search" class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm flex flex-col sm:flex-row gap-3 items-stretch sm:items-center">
        <div class="relative flex-1">
            <input
                type="search"
                wire:model.live.debounce.600ms="quickQuery"
                placeholder="Fri søgning: telefon, nummerplade/stelnr., navn, CPR/CVR, mail eller kreditor..."
                class="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 pl-11 text-sm text-slate-800 shadow-sm transition placeholder:text-slate-400 focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10 focus:outline-none"
                autofocus
            >
            <div class="pointer-events-none absolute inset-y-0 left-4 flex items-center">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-4.35-4.35m0 0A7.5 7.5 0 1 0 6 6a7.5 7.5 0 0 0 10.65 10.65Z" />
                </svg>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <button
                type="submit"
                class="px-4 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition cursor-pointer"
            >
                Søg ({{ $total ?? 0 }})
            </button>
            <button
                type="button"
                wire:click="resetSearch"
                class="px-3.5 py-3 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 text-xs font-semibold transition cursor-pointer"
            >
                Nulstil
            </button>
        </div>
    </form>

    {{-- LOADING OVERLAY --}}
    <div wire:loading.flex
         wire:target="search,resetSearch,setActiveSag"
         class="fixed inset-0 bg-white/50 backdrop-blur-xs z-50 items-center justify-center pointer-events-none">
        <div class="bg-white px-4 py-2.5 rounded-xl shadow-lg border flex items-center gap-2 text-xs font-semibold text-slate-700">
            <svg class="animate-spin h-4 w-4 text-indigo-600" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none"/>
            </svg>
            <span>Søger i sager...</span>
        </div>
    </div>

    {{-- SØGERESULTATER --}}
    @php
        $resultsCollection = collect($results ?? []);
        $activeSag = $resultsCollection->firstWhere('id', $activeSagId ?? null) ?? $resultsCollection->first();
    @endphp

    @if(trim($quickQuery ?? '') === '')
        <div class="bg-white border border-slate-200 rounded-2xl p-12 text-center text-slate-400">
            <svg xmlns="http://www.w3.org/2000/svg" class="mx-auto h-8 w-8 text-slate-300 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z" />
            </svg>
            <span class="block text-sm font-semibold text-slate-900">
                Indtast noget i søgefeltet ovenfor for at finde sager.
            </span>
        </div>
    @elseif($resultsCollection->isEmpty())
        <div class="bg-white border border-slate-200 rounded-2xl p-8 text-center text-sm text-slate-500">
            Ingen sager matcher din søgning ("{{ $quickQuery }}").
        </div>
    @else
        <div class="border-b flex gap-1.5 overflow-x-auto pb-1">
            @foreach($resultsCollection as $sag)
                @php $deb = $sag->debitor->first(); @endphp
                <button
                    type="button"
                    wire:click="setActiveSag({{ $sag->id }})"
                    class="px-3 py-2 text-xs border rounded-t-lg whitespace-nowrap transition cursor-pointer {{ $activeSag?->id === $sag->id ? 'bg-white font-bold text-indigo-700 border-b-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >
                    #{{ $sag->sagsnr }} · {{ $deb?->navn ?? 'Ukendt' }}
                </button>
            @endforeach
        </div>

        @if($activeSag)
            @php $deb = $activeSag->debitor->first(); @endphp
            <div class="bg-white shadow-xl rounded-2xl border border-slate-200 overflow-hidden">
                <div class="p-4 border-b bg-slate-50 flex flex-wrap justify-between items-center gap-3">
                    <div class="text-sm font-semibold text-slate-800">
                        Sag #{{ $activeSag->sagsnr }}
                        <span class="text-xs font-normal text-slate-500 ml-2">
                            {{ $deb?->navn ?? '' }}
                            @if($activeSag->stelnr) · Stelnr/plade: {{ $activeSag->stelnr }} @endif
                        </span>
                    </div>
                    <a
                        href="{{ route('medarbejder.sager.edit', $activeSag->id) }}"
                        class="px-3.5 py-1.5 text-xs font-bold bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition"
                    >
                        Åbn / Redigér sag
                    </a>
                </div>

                <div class="p-4 space-y-2 text-xs text-slate-700">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-slate-50 p-3 rounded-xl border border-slate-100">
                        <div><span class="text-slate-400">Debitor:</span> <span class="font-semibold">{{ $deb?->navn ?? '-' }}</span></div>
                        <div><span class="text-slate-400">CPR/CVR:</span> <span class="font-mono">{{ $deb?->pnr ?? '-' }}</span></div>
                        <div><span class="text-slate-400">Mail:</span> <span>{{ $deb?->email ?? '-' }}</span></div>
                        <div><span class="text-slate-400">Tlf:</span> <span class="font-mono">{{ $deb?->tlf ?? '-' }}</span></div>
                        <div><span class="text-slate-400">Mobil:</span> <span class="font-mono">{{ $deb?->mobil ?? '-' }}</span></div>
                        <div><span class="text-slate-400">Kreditor:</span> <span>{{ $activeSag->kreditor->first()?->navn ?? '-' }}</span></div>
                    </div>
                </div>
            </div>
        @endif
    @endif
</div>