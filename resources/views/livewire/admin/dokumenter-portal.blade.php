<div
    class="max-w-7xl mx-auto space-y-4 font-mono text-xs p-4 sm:p-5 border-2"
    style="background-color: #071224; color: #ffffff; border-color: #38bdf8;"
>

    {{-- TOP HEADER --}}
    <div
        class="flex flex-col md:flex-row md:items-center justify-between gap-3 px-4 py-3 border"
        style="background-color: #0e2242; border-color: #38bdf8; color: #ffffff;"
    >
        <div>
            <div class="text-[11px] font-bold uppercase tracking-wider" style="color: #ffd000;">
                NC // DKG-ARKIV &middot; {{ number_format($totalDokumenterCount, 0, ',', '.') }} FILER
            </div>
            <h1 class="text-base sm:text-lg font-bold tracking-wide mt-0.5" style="color: #ffffff;">
                FUGLEPERSPEKTIV: DOKUMENTER &amp; SAGSHIERARKI
            </h1>
        </div>

        <div
            class="px-3.5 py-2 text-xs font-bold shrink-0 border"
            style="background-color: #040911; border-color: #ffd000; color: #ffd000;"
        >
            DISK: {{ round($totalStorageSize / 1024 / 1024, 1) }} MB
        </div>
    </div>

    {{-- SØGEBAR & FILTRE (LIVEWIRE) --}}
    <div
        class="p-3 flex flex-col sm:flex-row gap-3 items-center justify-between border"
        style="background-color: #0e2242; border-color: #38bdf8; color: #ffffff;"
    >
        <div
            class="flex items-center gap-2 w-full sm:w-1/2 px-3 py-2 border"
            style="background-color: #040911; border-color: #38bdf8;"
        >
            <span class="font-bold shrink-0" style="color: #ffd000;">C:\SAGER&gt;</span>
            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Søg sagsnr eller filnavn..."
                class="w-full text-xs outline-none border-0 focus:ring-0 font-mono"
                style="background-color: #040911; color: #ffffff;"
            >
        </div>

        <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
            <select
                wire:model.live="filterType"
                class="px-3 py-2 text-xs outline-none font-mono cursor-pointer border"
                style="background-color: #040911; border-color: #38bdf8; color: #ffffff;"
            >
                <option value="">*.* (Alle filtyper)</option>
                <option value="pdf">*.PDF</option>
                <option value="xlsx">*.XLSX</option>
                <option value="jpg">*.JPG / *.PNG</option>
            </select>

            @if($search || $filterType)
                <button
                    type="button"
                    wire:click="$set('search', ''); $set('filterType', '');"
                    class="px-3 py-2 font-bold text-xs cursor-pointer border"
                    style="background-color: #ffd000; border-color: #ffffff; color: #040911;"
                >
                    NULSTIL
                </button>
            @endif
        </div>
    </div>

    {{-- STATUSBESKED FRA IMPORT --}}
    @if (session('success'))
        <div
            class="px-4 py-3 text-xs font-bold border"
            style="background-color: #062e16; border-color: #4ade80; color: #ffffff;"
        >
            [OK] {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div
            class="px-4 py-3 text-xs font-bold border"
            style="background-color: #3b0712; border-color: #fb7185; color: #ffffff;"
        >
            [FEJL] {{ session('error') }}
        </div>
    @endif

    {{-- ENKELT IMPORT-KNAP FOR ADMIN --}}
    @role('Admin')
        <div
            class="px-3.5 py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 border"
            style="background-color: #0e2242; border-color: #38bdf8; color: #ffffff;"
        >
            <span class="text-[11px] font-medium" style="color: #ffffff;">
                Kilde: <strong style="color: #ffd000;">dkg-root/upload</strong> &rarr; <strong style="color: #7dd3fc;">storage (local)</strong>
            </span>

            <form action="{{ route('sager.dokumenter.import-legacy') }}" method="POST" class="inline shrink-0" wire:ignore>
                @csrf
                <input type="hidden" name="disk" value="local">
                <button
                    type="submit"
                    class="px-3.5 py-1.5 font-bold text-xs cursor-pointer border"
                    style="background-color: #ffd000; border-color: #ffffff; color: #040911;"
                >
                    [F5] KOPIÉR FRA DKG-ROOT/UPLOAD
                </button>
            </form>
        </div>
    @endrole

    {{-- SAGSPANELER --}}
    <div class="space-y-4">
        @if($sager->isEmpty())
            <div
                class="p-10 text-center space-y-2 border"
                style="background-color: #0e2242; border-color: #38bdf8; color: #ffffff;"
            >
                <div class="text-sm font-bold" style="color: #ffd000;">[ INGEN SAGSMATCH ]</div>
                <p class="text-xs" style="color: #ffffff;">Ingen sager eller filer matcher søgningen.</p>
            </div>
        @else
            @foreach($sager as $sag)
                <div
                    class="overflow-hidden border-2"
                    style="background-color: #0e2242; border-color: #38bdf8; color: #ffffff;"
                    x-data="{ open: true }"
                >

                    {{-- MAJOR HEADER: SAGSNUMMER SOM FOKUSPUNKET --}}
                    <div
                        @click="open = !open"
                        class="px-4 py-3.5 border-b-2 flex flex-col sm:flex-row sm:items-center justify-between gap-3 cursor-pointer select-none"
                        style="background-color: #040911; border-color: #ffd000;"
                    >
                        <div class="flex items-center gap-3.5">
                            <span
                                class="px-2.5 py-1 text-[11px] font-black tracking-wider shrink-0 border"
                                style="background-color: #ffd000; border-color: #ffd000; color: #040911;"
                            >
                                SAG
                            </span>
                            <div>
                                <div class="text-[10px] font-bold uppercase tracking-widest" style="color: #7dd3fc;">
                                    SAGSNUMMER
                                </div>
                                <h2 class="text-xl sm:text-2xl font-black tracking-wider" style="color: #ffd000;">
                                    #{{ $sag->sagsnr ?? $sag->id }}
                                </h2>
                            </div>
                        </div>

                        <div class="flex items-center gap-2.5 self-end sm:self-center">
                            <span
                                class="px-2.5 py-1 text-[11px] font-bold border"
                                style="background-color: #0e2242; border-color: #38bdf8; color: #ffffff;"
                            >
                                {{ $sag->dokumenter->count() }} FILER
                            </span>

                            <a
                                href="{{ route('sager.dokumenter.index', $sag->id) }}"
                                @click.stop
                                class="px-3 py-1.5 font-bold text-xs border"
                                style="background-color: #38bdf8; border-color: #ffffff; color: #040911;"
                            >
                                ÅBN SAG &rarr;
                            </a>

                            <span
                                class="px-2 py-1 text-xs font-bold border transition-transform duration-150"
                                style="background-color: #0e2242; border-color: #ffd000; color: #ffd000;"
                                :class="open ? '' : '-rotate-90'"
                            >
                                v
                            </span>
                        </div>
                    </div>

                    {{-- SAGSMETA-LINJE --}}
                    <div
                        class="px-4 py-2 border-b text-[11px] flex flex-wrap items-center justify-between gap-2"
                        style="background-color: #091830; border-color: #1e3a5f; color: #ffffff;"
                    >
                        <span>
                            OPRETTET: <strong style="color: #ffffff;">{{ $sag->created_at ? $sag->created_at->format('d/m/Y') : 'UKENDT' }}</strong>
                        </span>
                        @if($sag->kreditor && $sag->kreditor->isNotEmpty())
                            <span>
                                KREDITOR: <strong style="color: #ffd000;">{{ $sag->kreditor->first()->navn ?? 'IKKE ANGIVET' }}</strong>
                            </span>
                        @endif
                    </div>

                    {{-- FILLISTE UNDER SAGEN --}}
                    <div x-show="open" style="background-color: #071224; color: #ffffff;">
                        @forelse($sag->dokumenter as $dok)
                            @php
                                $ext = strtoupper(pathinfo($dok->file_name, PATHINFO_EXTENSION) ?: 'FIL');
                                $sizeKb = round(($dok->file_size ?? 0) / 1024, 1);
                                $sizeFormatted = $sizeKb > 1024 ? round($sizeKb / 1024, 1) . ' MB' : $sizeKb . ' KB';
                            @endphp

                            <div
                                class="py-2.5 px-4 flex items-center justify-between gap-4 border-b"
                                style="border-color: #162c4d;"
                            >
                                <div class="flex items-center gap-3 min-w-0">
                                    <span
                                        class="px-1.5 py-0.5 text-[10px] font-bold shrink-0 border"
                                        style="background-color: #0e2242; border-color: #ffd000; color: #ffd000;"
                                    >
                                        {{ $ext }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold truncate" style="color: #ffffff;" title="{{ $dok->file_name }}">
                                            {{ $dok->file_name }}
                                        </div>
                                        <div class="text-[10px]" style="color: #cbd5e1;">
                                            {{ $sizeFormatted }} &middot; {{ $dok->created_at ? $dok->created_at->format('d/m/Y H:i') : '' }}
                                        </div>
                                    </div>
                                </div>

                                <a
                                    href="{{ route('sager.dokumenter.download', [$sag->id, $dok->id]) }}"
                                    class="px-3 py-1 font-bold text-[11px] shrink-0 border"
                                    style="background-color: #ffd000; border-color: #ffffff; color: #040911;"
                                >
                                    [ENTER] HENT
                                </a>
                            </div>
                        @empty
                            <div class="px-4 py-4 text-[11px]" style="color: #cbd5e1;">
                                -- Ingen dokumenter registreret på denne sag --
                            </div>
                        @endforelse
                    </div>

                </div>
            @endforeach

            {{-- PAGINATION --}}
            <div
                class="p-3 border"
                style="background-color: #0e2242; border-color: #38bdf8; color: #ffffff;"
            >
                {{ $sager->links() }}
            </div>
        @endif
    </div>

    {{-- BUNDLINJE --}}
    <div
        class="px-3 py-2 text-[11px] font-bold flex flex-wrap items-center justify-between gap-2 border"
        style="background-color: #0e2242; border-color: #38bdf8; color: #ffffff;"
    >
        <span><strong class="px-1.5 py-0.5 mr-1" style="background-color: #ffd000; color: #040911;">1</strong>SAGSNUMMER FREMHÆVET</span>
        <span><strong class="px-1.5 py-0.5 mr-1" style="background-color: #ffd000; color: #040911;">2</strong>SØG &amp; FILTER</span>
        <span><strong class="px-1.5 py-0.5 mr-1" style="background-color: #ffd000; color: #040911;">5</strong>KOPIÉR LEGACY</span>
        <span><strong class="px-1.5 py-0.5 mr-1" style="background-color: #ffd000; color: #040911;">ENTER</strong>DOWNLOAD</span>
    </div>
</div>