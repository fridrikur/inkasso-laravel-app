@php
    $afslutningTekst = data_get($sag->afslutning, '0.tekst')
        ?? data_get($sag->afslutning, 'tekst')
        ?? (is_string($sag->afslutning) ? $sag->afslutning : null);

    $bemaerkningTekst = data_get($sag->bemaerkning, '0.tekst')
        ?? data_get($sag->bemaerkning, 'tekst')
        ?? (is_string($sag->bemaerkning) ? $sag->bemaerkning : null);

    $harBem = !empty($bemaerkningTekst) && strcasecmp(trim((string) $bemaerkningTekst), 'Ingen') !== 0;
    $harAfsluttetDato = !empty($sag->afsluttet);
    $harEkstraInfo = !empty($afslutningTekst) || $harAfsluttetDato || $harBem;

    $erAfsluttet = $harAfsluttetDato || !empty($afslutningTekst);

    $statusTekst = data_get($sag->status, '0.tekst')
        ?? data_get($sag->status, 'tekst')
        ?? (is_string($sag->status) ? $sag->status : null)
        ?? 'Under behandling';

    $laseAarsag = !empty($afslutningTekst)
        ? $afslutningTekst
        : ($harAfsluttetDato ? 'Afsluttet' : null);

    $vistStatus = $erAfsluttet ? $laseAarsag : $statusTekst;
@endphp
<div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
    {{-- 1. Modtaget & 2. Status (Side om side) --}}
    <div class="space-y-1">
        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider">Modtaget</label>
        <div class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-800 font-medium select-none font-mono">
            {{ optional($currentSag->modtaget)->format('d-m-Y H:i') ?? '-' }}
        </div>
    </div>

    <div class="space-y-1" x-data="{ expanded: false }">
    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider">Status</label>
    <div class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-800 font-medium select-none text-xs">
        <div class="flex items-center justify-between gap-2">
            <span class="text-sm font-semibold text-slate-900 truncate">
                {{ $vistStatus }}
            </span>

            @if($harEkstraInfo)
                <button
                    type="button"
                    @click="expanded = !expanded"
                    :title="expanded ? 'Skjul detaljer' : 'Vis afslutning og bemærkning'"
                    class="px-2 py-0.5 rounded-lg text-xs font-bold text-slate-500 hover:text-slate-800 hover:bg-slate-200/70 transition cursor-pointer shrink-0 leading-none"
                >
                    <span x-show="!expanded">...</span>
                    <span x-show="expanded" x-cloak>×</span>
                </button>
            @endif
        </div>

        @if($harEkstraInfo)
            <div x-show="expanded" x-cloak class="mt-2 pt-2 border-t border-slate-200/80 space-y-1">
                @if(!empty($afslutningTekst))
                    <div class="text-slate-600">
                        <span class="text-slate-400 font-medium">Afslutning:</span>
                        <span class="font-semibold text-slate-800">{{ $afslutningTekst }}</span>
                    </div>
                @endif

                @if($harAfsluttetDato)
                    <div class="text-slate-500">
                        <span class="text-slate-400 font-medium">Afsluttet:</span>
                        <span class="font-mono text-slate-700">{{ \Carbon\Carbon::parse($sag->afsluttet)->format('d-m-Y') }}</span>
                    </div>
                @endif

                @if($harBem)
                    <div class="text-slate-600 break-words">
                        <span class="text-slate-400 font-medium">Bemærkning:</span>
                        <span class="font-semibold text-slate-800">{{ $bemaerkningTekst }}</span>
                    </div>
                @endif
            </div>
        @endif
    </div>
</div>

    {{-- 3. Debitor navn (Fuld bredde) --}}
    <div class="space-y-1 md:col-span-2">
        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider">Debitor</label>
        <div class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-800 font-medium select-none">
            {{ $currentSag->debitor->first()?->navn ?? '-' }}
        </div>
    </div>

    {{-- 4. C/O (Fuld bredde) --}}
    <div class="space-y-1 md:col-span-2">
        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider">C/O</label>
        <div class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-800 font-medium select-none">
            {{ $currentSag->debitor->first()?->co ?? '-' }}
        </div>
    </div>

    {{-- 5. Adresse (Fuld bredde) --}}
    <div class="space-y-1 md:col-span-2">
        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider">Adresse</label>
        <div class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-800 font-medium select-none">
            {{ $currentSag->debitor->first()?->adresse ?? '-' }}
        </div>
    </div>

    {{-- 6. Post nr. & 7. By (Side om side) --}}
    <div class="space-y-1">
        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider">Post nr.</label>
        <div class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-800 font-medium select-none">
            {{ $currentSag->debitor->first()?->postnr ?? '-' }}
        </div>
    </div>

    <div class="space-y-1">
        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider">By</label>
        <div class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-800 font-medium select-none">
            {{ optional($currentSag->debitor->first()?->postnummer)->by ?? '-' }}
        </div>
    </div>

    {{-- 8. Aktiv (Fuld bredde som aftalt) --}}
    <div class="space-y-1 md:col-span-2">
        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider">Aktiv</label>
        <div class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-800 font-medium select-none">
            {{ $currentSag->aktiv ?? '-' }}
        </div>
    </div>

    {{-- 9. Stel nr. & 10. Kontrakt/Gæld (Side om side) --}}
    <div class="space-y-1">
        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider">Stel nr.</label>
        <div class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-800 font-medium select-none font-mono">
            {{ $currentSag->stelnr ?? '-' }}
        </div>
    </div>

    <div class="space-y-1">
        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider">Kontrakt/Gæld</label>
        <div class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-800 font-medium select-none">
            {{ $currentSag->ktr->first()?->tekst ?? '-' }}
        </div>
    </div>

    {{-- 11. DKG Sagsbehandler (Fuld bredde pga. kontaktinfo grid) --}}
    <div class="space-y-1 md:col-span-2">
        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1">DKG Sagsbehandler</label>
        <div class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-3 text-slate-800 select-none space-y-1">
            @if($currentSag->first_konsulent)
                <div class="font-bold text-slate-900 flex items-center gap-1.5 text-sm">
                    <span>👤</span>
                    <span>{{ $currentSag->first_konsulent->navn }}</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-[11px] text-slate-600 border-t border-slate-200/60 pt-1.5">
                    @if($currentSag->first_konsulent->email)
                        <div class="flex items-center gap-1.5">
                            <span class="text-slate-400">✉️</span>
                            <a href="mailto:{{ $currentSag->first_konsulent->email }}" class="text-indigo-600 hover:underline truncate">
                                {{ $currentSag->first_konsulent->email }}
                            </a>
                        </div>
                    @endif
                    @if($currentSag->first_konsulent->tlf)
                        <div class="flex items-center gap-1.5">
                            <span class="text-slate-400">📞</span>
                            <a href="tel:{{ $currentSag->first_konsulent->tlf }}" class="hover:underline">
                                {{ $currentSag->first_konsulent->tlf }}
                            </a>
                        </div>
                    @endif
                    @if($currentSag->first_konsulent->mobil)
                        <div class="flex items-center gap-1.5">
                            <span class="text-slate-400">📱</span>
                            <a href="tel:{{ $currentSag->first_konsulent->mobil }}" class="hover:underline">
                                {{ $currentSag->first_konsulent->mobil }}
                            </a>
                        </div>
                    @endif
                </div>
            @else
                <span class="text-slate-400">-</span>
            @endif
        </div>
    </div>
</div>