<div
    class="max-w-7xl mx-auto space-y-4 text-xs p-4 sm:p-5 rounded-2xl border"
    style="background-color: #e2e8f0; color: #0f172a; border-color: #cbd5e1;"
>

    {{-- TOP HEADER --}}
    <div
        class="flex flex-col md:flex-row md:items-center justify-between gap-3 px-5 py-4 rounded-xl border"
        style="background-color: #ffffff; color: #0f172a; border-color: #cbd5e1;"
    >
        <div>
            <div class="text-[11px] font-bold uppercase tracking-wider" style="color: #334155;">
                DKG-ARKIV &middot; {{ number_format($totalDokumenterCount, 0, ',', '.') }} FILER I ALT
            </div>
            <h1 class="text-lg sm:text-xl font-black tracking-tight mt-0.5" style="color: #000000;">
                Fugleperspektiv: Dokumenter &amp; Sagshierarki
            </h1>
        </div>

        <div
            class="px-4 py-2 text-xs font-bold rounded-lg border shrink-0"
            style="background-color: #f8fafc; color: #000000; border-color: #94a3b8;"
        >
            Samlet forbrug: {{ round($totalStorageSize / 1024 / 1024, 1) }} MB
        </div>
    </div>

    {{-- SØGEBAR & FILTRE (LIVEWIRE) --}}
    <div
        class="p-3.5 rounded-xl border flex flex-col sm:flex-row gap-3 items-center justify-between"
        style="background-color: #ffffff; color: #0f172a; border-color: #cbd5e1;"
    >
        <div
            class="flex items-center gap-2 w-full sm:w-1/2 px-3 py-2 rounded-lg border"
            style="background-color: #ffffff; border-color: #94a3b8; color: #000000;"
        >
            <span class="font-bold shrink-0" style="color: #000000;">Søg:</span>
            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Søg på tværs af alle filer og sagsnumre..."
                class="w-full text-xs outline-none border-0 focus:ring-0"
                style="background-color: #ffffff; color: #000000;"
            >
        </div>

        <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
            <select
                wire:model.live="filterType"
                class="px-3 py-2 text-xs rounded-lg border outline-none cursor-pointer"
                style="background-color: #ffffff; border-color: #94a3b8; color: #000000;"
            >
                <option value="">Alle filtyper</option>
                <option value="pdf">PDF dokumenter</option>
                <option value="xlsx">Excel ark</option>
                <option value="jpg">Billeder (JPG/PNG)</option>
            </select>

            @if($search || $filterType)
                <button
                    type="button"
                    wire:click="$set('search', ''); $set('filterType', '');"
                    class="px-3 py-2 font-bold text-xs rounded-lg border cursor-pointer"
                    style="background-color: #e2e8f0; border-color: #64748b; color: #000000;"
                >
                    Nulstil
                </button>
            @endif
        </div>
    </div>

    {{-- STATUSBESKED FRA IMPORT --}}
    @if (session('success'))
        <div
            class="px-4 py-3 text-xs font-bold rounded-xl border"
            style="background-color: #ffffff; border-color: #16a34a; color: #000000;"
        >
            ✓ {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div
            class="px-4 py-3 text-xs font-bold rounded-xl border"
            style="background-color: #ffffff; border-color: #dc2626; color: #000000;"
        >
            ! {{ session('error') }}
        </div>
    @endif

    {{-- ENKELT IMPORT-KNAP FOR ADMIN --}}
    @role('Admin')
        <div
            class="px-4 py-3 rounded-xl border flex flex-col sm:flex-row sm:items-center justify-between gap-3"
            style="background-color: #ffffff; border-color: #cbd5e1; color: #000000;"
        >
            <span class="text-xs" style="color: #000000;">
                Kilde: <strong>dkg-root/upload</strong> &rarr; <strong>storage (local)</strong> (kopierer uden at slette)
            </span>

            <form action="{{ route('sager.dokumenter.import-legacy') }}" method="POST" class="inline shrink-0" wire:ignore>
                @csrf
                <input type="hidden" name="disk" value="local">
                <button
                    type="submit"
                    class="px-4 py-2 font-bold text-xs rounded-lg border cursor-pointer"
                    style="background-color: #e2e8f0; border-color: #475569; color: #000000;"
                >
                    Kopiér dokumenter fra dkg-root/upload
                </button>
            </form>
        </div>
    @endrole

    {{-- SAGSPANELER --}}
    <div class="space-y-4">
        @if($sager->isEmpty())
            <div
                class="p-10 text-center space-y-2 rounded-xl border"
                style="background-color: #ffffff; border-color: #cbd5e1; color: #000000;"
            >
                <div class="text-sm font-bold" style="color: #000000;">Ingen sager eller filer matcher din søgning</div>
                <p class="text-xs" style="color: #334155;">Prøv at ændre dine søgekriterier.</p>
            </div>
        @else
            @foreach($sager as $sag)
                <div
                    class="rounded-xl border overflow-hidden"
                    style="background-color: #ffffff; border-color: #94a3b8; color: #000000;"
                    x-data="{ open: true }"
                >

                    {{-- MAJOR HEADER: SAGSNUMMER SOM FOKUSPUNKET --}}
                    <div
                        @click="open = !open"
                        class="px-5 py-4 border-b flex flex-col sm:flex-row sm:items-center justify-between gap-3 cursor-pointer select-none"
                        style="background-color: #f1f5f9; border-color: #94a3b8; color: #000000;"
                    >
                        <div>
                            <div class="text-[10px] font-bold uppercase tracking-widest" style="color: #334155;">
                                Sagsnummer
                            </div>
                            <h2 class="text-2xl sm:text-3xl font-black tracking-tight mt-0.5" style="color: #000000;">
                                #{{ $sag->sagsnr ?? $sag->id }}
                            </h2>
                        </div>

                        <div class="flex items-center gap-2.5 self-end sm:self-center">
                            <span
                                class="px-3 py-1 text-xs font-bold rounded-lg border"
                                style="background-color: #ffffff; border-color: #94a3b8; color: #000000;"
                            >
                                {{ $sag->dokumenter->count() }} filer
                            </span>

                            <a
                                href="{{ route('sager.dokumenter.index', $sag->id) }}"
                                @click.stop
                                class="px-3.5 py-1.5 font-bold text-xs rounded-lg border"
                                style="background-color: #ffffff; border-color: #475569; color: #000000;"
                            >
                                Gå til sag &rarr;
                            </a>

                            <span
                                class="px-2.5 py-1 text-xs font-bold rounded-lg border transition-transform duration-150"
                                style="background-color: #ffffff; border-color: #94a3b8; color: #000000;"
                                :class="open ? '' : '-rotate-90'"
                            >
                                v
                            </span>
                        </div>
                    </div>

                    {{-- SAGSMETA-LINJE --}}
                    <div
                        class="px-5 py-2 border-b text-[11px] flex flex-wrap items-center justify-between gap-2"
                        style="background-color: #ffffff; border-color: #e2e8f0; color: #0f172a;"
                    >
                        <span>
                            Oprettet: <strong>{{ $sag->created_at ? $sag->created_at->format('d/m/Y') : 'Ukendt' }}</strong>
                        </span>
                        @if($sag->kreditor && $sag->kreditor->isNotEmpty())
                            <span>
                                Kreditor: <strong>{{ $sag->kreditor->first()->navn ?? 'Ikke angivet' }}</strong>
                            </span>
                        @endif
                    </div>

                    {{-- FILLISTE UNDER SAGEN --}}
                    <div x-show="open" style="background-color: #ffffff; color: #000000;">
                        @forelse($sag->dokumenter as $dok)
                            @php
                                $ext = strtoupper(pathinfo($dok->file_name, PATHINFO_EXTENSION) ?: 'FIL');
                                $sizeKb = round(($dok->file_size ?? 0) / 1024, 1);
                                $sizeFormatted = $sizeKb > 1024 ? round($sizeKb / 1024, 1) . ' MB' : $sizeKb . ' KB';
                            @endphp

                            <div
                                class="py-3 px-5 flex items-center justify-between gap-4 border-b"
                                style="background-color: #ffffff; border-color: #e2e8f0; color: #000000;"
                            >
                                <div class="flex items-center gap-3 min-w-0">
                                    <span
                                        class="px-2 py-1 text-[10px] font-bold rounded border shrink-0"
                                        style="background-color: #e2e8f0; border-color: #94a3b8; color: #000000;"
                                    >
                                        {{ $ext }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold truncate" style="color: #000000;" title="{{ $dok->file_name }}">
                                            {{ $dok->file_name }}
                                        </div>
                                        <div class="text-[11px]" style="color: #334155;">
                                            {{ $sizeFormatted }} &middot; {{ $dok->created_at ? $dok->created_at->format('d/m/Y H:i') : '' }}
                                        </div>
                                    </div>
                                </div>

                                <a
                                    href="{{ route('sager.dokumenter.download', [$sag->id, $dok->id]) }}"
                                    class="px-3 py-1.5 font-bold text-xs rounded-lg border shrink-0"
                                    style="background-color: #e2e8f0; border-color: #64748b; color: #000000;"
                                >
                                    Download
                                </a>
                            </div>
                        @empty
                            <div class="px-5 py-4 text-xs" style="background-color: #ffffff; color: #334155;">
                                Ingen dokumenter registreret på denne sag.
                            </div>
                        @endforelse
                    </div>

                </div>
            @endforeach

            {{-- PAGINATION --}}
            <div
                class="p-3.5 rounded-xl border"
                style="background-color: #ffffff; border-color: #cbd5e1; color: #000000;"
            >
                {{ $sager->links() }}
            </div>
        @endif
    </div>
</div>