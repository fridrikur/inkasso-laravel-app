<div class="relative space-y-5" wire:key="sag-search-root">

    <x-search-breadcrumbs />

    {{-- FRITEKST-SØGNING PÅ ALT (telefon, nummerplade/stelnummer, navn, email, CPR/CVR, kreditor) --}}
    <form wire:submit.prevent="search" class="bg-white border border-slate-200 rounded-2xl p-4 shadow-sm flex flex-col sm:flex-row gap-3 items-stretch sm:items-center">
        <div class="flex-1">
            <input
                type="text"
                wire:model.defer="quickQuery"
                placeholder="Fri søgning: telefon, nummerplade/stelnr., navn, CPR/CVR, mail eller kreditor..."
                class="w-full rounded-xl border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
            />
        </div>
        <div class="flex items-center gap-2">
            <button
                type="submit"
                class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition cursor-pointer"
            >
                Søg ({{ $total }})
            </button>
            @if($showResults)
                <button
                    type="button"
                    wire:click="$set('showResults', false)"
                    class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition cursor-pointer"
                >
                    Tilbage til formular
                </button>
            @endif
            <button
                type="button"
                wire:click="resetSearch"
                class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-600 text-xs font-semibold transition cursor-pointer"
            >
                Nulstil
            </button>
        </div>
    </form>

    {{-- LOADING OVERLAY --}}
    @if($isSearchMode)
        <div wire:loading.flex
             wire:target="search,loadResults,setActiveSag"
             class="fixed inset-0 bg-white/50 backdrop-blur-xs z-50 items-center justify-center pointer-events-none">
            <div class="bg-white px-4 py-2.5 rounded-xl shadow-lg border flex items-center gap-2 text-xs font-semibold text-slate-700">
                <svg class="animate-spin h-4 w-4 text-indigo-600" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" fill="none"/>
                </svg>
                <span>Søger i sager...</span>
            </div>
        </div>
    @endif

    {{-- TOMT SAGS-VIEW (SØGEFORMULAR -> form-fields-search.blade.php) --}}
    @if(!$showResults)
        <form wire:submit.prevent="search" class="space-y-4">
            @include('livewire.sager.partials.form-fields-search', [
                'form' => $form,
                'selectOptions' => $selectOptions ?? [],
            ])

            <div class="flex justify-end">
                <button
                    type="submit"
                    class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition cursor-pointer"
                >
                    Udfør søgning
                </button>
            </div>
        </form>
    @endif

    {{-- SØGERESULTATER --}}
    @if($showResults)
        @php
            $resultsCollection = collect($results ?? []);
            $activeSag = $resultsCollection->firstWhere('id', $activeSagId) ?? $resultsCollection->first();
        @endphp

        @if($resultsCollection->isEmpty())
            <div class="bg-white border border-slate-200 rounded-2xl p-8 text-center text-sm text-slate-500">
                Ingen sager matchede din søgning.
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
                <div class="bg-white shadow-xl rounded-2xl border border-slate-200 overflow-hidden">
                    <div class="p-4 border-b bg-slate-50 flex flex-wrap justify-between items-center gap-3">
                        <div class="text-sm font-semibold text-slate-800">
                            Sag #{{ $activeSag->sagsnr }}
                            <span class="text-xs font-normal text-slate-500 ml-2">
                                {{ $activeSag->debitor->first()?->navn ?? '' }}
                                @if($activeSag->stelnr) · Stelnr/plade: {{ $activeSag->stelnr }} @endif
                            </span>
                        </div>
                        @php
                            $user = auth()->user();
                            $isAdmin = $user?->hasAnyRole(['Admin', 'admin']) ?? false;

                            $editUrl = (! $isAdmin && request()->routeIs('medarbejder.*') && \Illuminate\Support\Facades\Route::has('medarbejder.sager.edit'))
                                ? route('medarbejder.sager.edit', $activeSag->id)
                                : ((! $isAdmin && $user?->hasRole('Medarbejder') && \Illuminate\Support\Facades\Route::has('medarbejder.sager.edit'))
                                    ? route('medarbejder.sager.edit', $activeSag->id)
                                    : route('sager.edit', $activeSag->id));
                        @endphp

                        <a
                            href="{{ $editUrl }}"
                            class="px-3.5 py-1.5 text-xs font-bold bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 transition"
                        >
                            Åbn / Redigér sag
                        </a>
                    </div>

                    <div class="p-4 space-y-2 text-xs text-slate-700">
                        @php $deb = $activeSag->debitor->first(); @endphp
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
    @endif

</div>