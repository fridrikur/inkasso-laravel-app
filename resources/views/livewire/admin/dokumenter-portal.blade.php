<div class="max-w-7xl mx-auto space-y-4 font-mono text-xs text-cyan-100 bg-[#000080] p-4 sm:p-5 border-2 border-cyan-300 shadow-2xl">

    {{-- TOP STATUSBAR (NORTON COMMANDER STYLE) --}}
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 bg-[#0000aa] border border-cyan-400 px-4 py-3">
        <div>
            <div class="flex items-center gap-2 text-[11px] uppercase tracking-wider text-yellow-300 font-bold">
                <span>NC // DKG-ARKIV</span>
                <span class="text-cyan-400">|</span>
                <span>{{ number_format($totalDokumenterCount, 0, ',', '.') }} FILER</span>
            </div>
            <h1 class="text-base sm:text-lg font-bold text-white tracking-wide mt-0.5">
                FUGLEPERSPEKTIV: DOKUMENTER &amp; SAGSHIERARKI
            </h1>
        </div>

        <div class="bg-[#000080] border border-cyan-300 px-3.5 py-2 text-xs text-yellow-200 font-bold shrink-0">
            DISK: {{ round($totalStorageSize / 1024 / 1024, 1) }} MB
        </div>
    </div>

    {{-- SØGEBAR & FILTRE (LIVEWIRE) --}}
    <div class="bg-[#0000aa] border border-cyan-400 p-3 flex flex-col sm:flex-row gap-3 items-center justify-between">
        <div class="flex items-center gap-2 w-full sm:w-1/2 bg-[#000080] border border-cyan-500/70 px-3 py-2">
            <span class="text-yellow-300 font-bold">C:\SAGER&gt;</span>
            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Søg sagsnr eller filnavn..."
                class="w-full text-xs text-white placeholder-cyan-400/70 bg-transparent outline-none border-0 focus:ring-0 font-mono"
            >
        </div>

        <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
            <select
                wire:model.live="filterType"
                class="bg-[#000080] border border-cyan-400 text-cyan-100 px-3 py-2 text-xs outline-none font-mono cursor-pointer"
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
                    class="px-3 py-2 bg-cyan-300 hover:bg-yellow-300 text-[#000080] font-bold text-xs transition cursor-pointer"
                >
                    NULSTIL
                </button>
            @endif
        </div>
    </div>

    {{-- STATUSBESKED FRA IMPORT --}}
    @if (session('success'))
        <div class="bg-[#003300] border border-emerald-300 text-emerald-200 px-4 py-3 text-xs font-bold">
            [OK] {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="bg-[#4a0000] border border-rose-300 text-rose-200 px-4 py-3 text-xs font-bold">
            [FEJL] {{ session('error') }}
        </div>
    @endif

    {{-- ENKELT IMPORT-KNAP FOR ADMIN --}}
    @role('Admin')
        <div class="bg-[#0000aa] border border-cyan-400/80 px-3.5 py-2.5 flex items-center justify-between gap-4">
            <span class="text-[11px] text-cyan-200">
                Kilde: <strong class="text-yellow-300">dkg-root/upload</strong> &rarr; <strong class="text-yellow-300">storage (local)</strong> (kopierer uden at slette)
            </span>

            <form action="{{ route('sager.dokumenter.import-legacy') }}" method="POST" class="inline shrink-0" wire:ignore>
                @csrf
                <input type="hidden" name="disk" value="local">
                <button
                    type="submit"
                    class="px-3.5 py-1.5 bg-yellow-300 hover:bg-white text-[#000080] font-bold text-xs border border-yellow-100 transition cursor-pointer"
                >
                    [F5] KOPIÉR FRA DKG-ROOT/UPLOAD
                </button>
            </form>
        </div>
    @endrole

    {{-- SAGSPANELER (NORTON COMMANDER STYLE) --}}
    <div class="space-y-4">
        @if($sager->isEmpty())
            <div class="bg-[#0000aa] border border-cyan-400 p-10 text-center space-y-2">
                <div class="text-yellow-300 text-sm font-bold">[ INGEN SAGSMATCH ]</div>
                <p class="text-xs text-cyan-200">Ingen sager eller filer matcher søgningen.</p>
            </div>
        @else
            @foreach($sager as $sag)
                <div class="bg-[#0000aa] border-2 border-cyan-400 overflow-hidden" x-data="{ open: true }">

                    {{-- MAJOR HEADER: SAGSNUMMER SOM FOKUSPUNKET --}}
                    <div
                        @click="open = !open"
                        class="bg-[#00aaaa] text-[#000080] px-4 py-3 border-b-2 border-cyan-300 flex flex-col sm:flex-row sm:items-center justify-between gap-3 cursor-pointer select-none"
                    >
                        <div class="flex items-center gap-3">
                            <span class="px-2 py-1 bg-[#000080] text-yellow-300 text-[11px] font-bold border border-cyan-200">
                                SAG
                            </span>
                            <div>
                                <div class="text-[10px] font-bold uppercase tracking-widest text-[#000080]/80">
                                    SAGSNUMMER
                                </div>
                                <h2 class="text-xl sm:text-2xl font-black tracking-wider text-organe drop-shadow-[0_1px_0_rgba(0,0,0,0.8)]">
                                    #{{ $sag->sagsnr ?? $sag->id }}
                                </h2>
                            </div>
                        </div>

                        <div class="flex items-center gap-3 self-end sm:self-center">
                            <span class="px-2.5 py-1 bg-[#000080] text-cyan-200 border border-cyan-200 text-[11px] font-bold">
                                {{ $sag->dokumenter->count() }} FILER
                            </span>

                            <a
                                href="{{ route('sager.dokumenter.index', $sag->id) }}"
                                @click.stop
                                class="px-3 py-1.5 bg-yellow-300 hover:bg-white text-[#000080] font-bold text-xs border border-[#000080] transition"
                            >
                                ÅBN SAG &rarr;
                            </a>

                            <span
                                class="px-2 py-1 bg-[#000080] text-yellow-300 border border-cyan-200 text-xs font-bold transition-transform duration-150"
                                :class="open ? '' : '-rotate-90'"
                            >
                                v
                            </span>
                        </div>
                    </div>

                    {{-- SAGSMETA-LINJE --}}
                    <div class="bg-[#000099] px-4 py-2 border-b border-cyan-500/60 text-[11px] text-cyan-200 flex flex-wrap items-center justify-between gap-2">
                        <span>
                            OPRETTET: <strong class="text-white">{{ $sag->created_at ? $sag->created_at->format('d/m/Y') : 'UKENDT' }}</strong>
                        </span>
                        @if($sag->kreditor && $sag->kreditor->isNotEmpty())
                            <span>
                                KREDITOR: <strong class="text-yellow-200">{{ $sag->kreditor->first()->navn ?? 'IKKE ANGIVET' }}</strong>
                            </span>
                        @endif
                    </div>

                    {{-- FILLISTE UNDER SAGEN --}}
                    <div x-show="open" class="divide-y divide-cyan-500/30 bg-[#000080]">
                        @forelse($sag->dokumenter as $dok)
                            @php
                                $ext = strtoupper(pathinfo($dok->file_name, PATHINFO_EXTENSION) ?: 'FIL');
                                $sizeKb = round(($dok->file_size ?? 0) / 1024, 1);
                                $sizeFormatted = $sizeKb > 1024 ? round($sizeKb / 1024, 1) . ' MB' : $sizeKb . ' KB';
                            @endphp

                            <div class="py-2.5 px-4 hover:bg-[#00aaaa] hover:text-[#000080] group transition flex items-center justify-between gap-4">
                                <div class="flex items-center gap-3 min-w-0">
                                    <span class="px-1.5 py-0.5 bg-[#0000aa] group-hover:bg-[#000080] text-yellow-300 border border-cyan-400/60 text-[10px] font-bold shrink-0">
                                        {{ $ext }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-white group-hover:text-[#000080] truncate" title="{{ $dok->file_name }}">
                                            {{ $dok->file_name }}
                                        </div>
                                        <div class="text-[10px] text-cyan-300 group-hover:text-[#000080]/80">
                                            {{ $sizeFormatted }} &middot; {{ $dok->created_at ? $dok->created_at->format('d/m/Y H:i') : '' }}
                                        </div>
                                    </div>
                                </div>

                                <a
                                    href="{{ route('sager.dokumenter.download', [$sag->id, $dok->id]) }}"
                                    class="px-3 py-1 bg-cyan-300 group-hover:bg-[#000080] text-[#000080] group-hover:text-yellow-300 font-bold text-[11px] border border-cyan-200 shrink-0 transition"
                                >
                                    [ENTER] HENT
                                </a>
                            </div>
                        @empty
                            <div class="px-4 py-4 text-[11px] text-cyan-300/80">
                                -- Ingen dokumenter registreret på denne sag --
                            </div>
                        @endforelse
                    </div>

                </div>
            @endforeach

            {{-- PAGINATION --}}
            <div class="bg-[#0000aa] border border-cyan-400 p-3 text-cyan-100">
                {{ $sager->links() }}
            </div>
        @endif
    </div>

    {{-- NORTON COMMANDER BUNDLINJE --}}
    <div class="bg-cyan-300 text-[#000080] px-3 py-1.5 text-[11px] font-bold flex flex-wrap items-center justify-between gap-2 border border-white">
        <span><strong class="bg-[#000080] text-yellow-300 px-1.5 py-0.5 mr-1">1</strong>SAGSNUMMER FREMHÆVET</span>
        <span><strong class="bg-[#000080] text-yellow-300 px-1.5 py-0.5 mr-1">2</strong>SØG &amp; FILTER</span>
        <span><strong class="bg-[#000080] text-yellow-300 px-1.5 py-0.5 mr-1">5</strong>KOPIÉR LEGACY</span>
        <span><strong class="bg-[#000080] text-yellow-300 px-1.5 py-0.5 mr-1">ENTER</strong>DOWNLOAD</span>
    </div>
</div>