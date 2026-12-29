<div class="max-w-5xl mx-auto space-y-6">

    {{-- HEADER --}}
    <div class="flex items-center justify-between border-b border-slate-200 pb-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">
                Importér data fra tidligere system
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Kør komplet system-import direkte fra serverens SQL-filer (brugere, kreditorer, debitorer, konsulenter, sagsbehandlere, sager, dialoger, dokumenter og dropdowns).
            </p>
        </div>
    </div>

    {{-- FÆRDIGGJORTE IMPORTERINGER (STEP X AF Y) --}}
    <div class="bg-white rounded-3xl border {{ $checklist['is_complete'] ? 'border-emerald-200' : 'border-slate-200/80' }} p-5 shadow-xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h2 class="text-sm font-bold text-slate-900">Færdiggjorte importeringer</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-mono font-bold {{ $checklist['is_complete'] ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-100 text-indigo-800' }}">
                        Step {{ $checklist['completed_count'] }} af {{ $checklist['total_count'] }}
                    </span>
                    <span class="text-xs font-mono font-bold {{ $checklist['is_complete'] ? 'text-emerald-700' : 'text-slate-700' }}">
                        {{ $checklist['percentage'] }}%
                    </span>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">
                    @if($checklist['is_complete'])
                        Alt systemdata er importeret (100%).
                    @else
                        Mangler: {{ collect($checklist['missing_steps'])->pluck('label')->implode(', ') }}.
                    @endif
                </p>

                @if(!empty($checklist['optional_missing']))
                    <p class="text-[11px] text-amber-800/90 mt-1 flex items-center gap-1.5">
                        <span class="inline-block h-1.5 w-1.5 rounded-full bg-amber-400"></span>
                        <span>
                            Valgfrie dele ikke importeret endnu:
                            {{ collect($checklist['optional_missing'])->pluck('label')->implode(', ') }}.
                        </span>
                    </p>
                @endif
            </div>
        </div>

        <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
            <div
                class="h-full transition-all duration-500 {{ $checklist['is_complete'] ? 'bg-emerald-600' : 'bg-indigo-600' }}"
                style="width: {{ $checklist['percentage'] }}%"
            ></div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5">
            @foreach($checklist['steps'] as $item)
                @php
                    $isDone = (bool) ($item['done'] ?? false);
                    $isReq  = (bool) ($item['required'] ?? true);
                    $cardClass = $isDone
                        ? 'bg-emerald-50/60 border-emerald-200 text-emerald-950'
                        : ($isReq
                            ? 'bg-rose-50/60 border-rose-200 text-rose-950'
                            : 'bg-amber-50/60 border-amber-200 text-amber-950');
                @endphp
                <div class="p-3 rounded-2xl border text-left {{ $cardClass }}">
                    <div class="flex items-center justify-between text-[11px] font-bold">
                        <span>{{ $item['label'] }}</span>
                        <span>{{ $isDone ? '✔' : ($isReq ? '!' : '·') }}</span>
                    </div>
                    <div class="mt-1 text-[10px] font-mono {{ $isDone ? 'text-emerald-700' : ($isReq ? 'text-rose-700 font-bold' : 'text-amber-800') }}">
                        {{ $isDone ? number_format($item['count']) . ' rækker' : ($isReq ? 'Mangler (0)' : 'Ikke importeret (0)') }}
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- GRØN SUCCES-BESKED FOROVEN (FEJL/ADVARSLER VISES I MODAL) --}}
    @if (!empty($systemFlashMessage) && $systemFlashType === 'success')
        <div class="p-4 bg-emerald-50 border-emerald-300 text-emerald-900 border rounded-2xl text-xs font-bold shadow-sm flex items-center gap-3">
            <span class="text-base">✅</span>
            <div class="flex-1">{!! $systemFlashMessage !!}</div>
        </div>
    @endif

    @if (session()->has('success'))
        <div class="p-4 bg-emerald-50 border-emerald-300 text-emerald-900 border rounded-2xl text-xs font-bold shadow-sm flex items-center gap-3">
            <span class="text-base">✅</span>
            <div class="flex-1">{!! session('success') !!}</div>
        </div>
    @endif

    {{-- LYNFAST SYSTEMIMPORT --}}
    <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs space-y-4" @if($isImportingSystem) wire:poll.1s="checkSystemImportStatus" @endif>
        <div>
            <h3 class="text-xs font-bold text-slate-800 mb-1">Lynfast system-import (Direkte SQL)</h3>
            <p class="text-[11px] text-slate-500">Kør komplet system-import direkte fra serverens <code>storage/</code> mappe — inkl. synkron dialog-, dokument- og relations-import.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-[10px] font-bold text-slate-600 mb-1">Bruger SQL</label>
                <input type="text" wire:model="userFile" @if($isImportingSystem) disabled @endif class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs bg-slate-50/50 outline-none">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-600 mb-1">Kreditor SQL</label>
                <input type="text" wire:model="kreditorFile" @if($isImportingSystem) disabled @endif class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs bg-slate-50/50 outline-none">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-600 mb-1">Konsulent SQL</label>
                <input type="text" wire:model="konsulentFile" @if($isImportingSystem) disabled @endif class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs bg-slate-50/50 outline-none">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-600 mb-1">Sagsbehandler SQL</label>
                <input type="text" wire:model="sagsbehandlerFile" @if($isImportingSystem) disabled @endif class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs bg-slate-50/50 outline-none">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-600 mb-1">Debitor SQL</label>
                <input type="text" wire:model="debitorFile" @if($isImportingSystem) disabled @endif class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs bg-slate-50/50 outline-none">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-600 mb-1">Sager SQL</label>
                <input type="text" wire:model="sagerFile" @if($isImportingSystem) disabled @endif class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs bg-slate-50/50 outline-none">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-600 mb-1">Dialog SQL (synkron)</label>
                <input type="text" wire:model="dialogFile" @if($isImportingSystem) disabled @endif class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs bg-slate-50/50 outline-none">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-600 mb-1">Dokumenter SQL (synkron)</label>
                <input type="text" wire:model="dokumenterFile" @if($isImportingSystem) disabled @endif class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs bg-slate-50/50 outline-none">
            </div>
        </div>

        @php
            $activeBlockers = $importBlockers ?? [];
        @endphp

        <div class="pt-2 flex items-center justify-between gap-4 flex-wrap">
            <label class="flex items-center gap-2 text-xs text-slate-600 cursor-pointer select-none">
                <input
                    type="checkbox"
                    wire:model="runSynchronously"
                    @if($isImportingSystem) disabled @endif
                    class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                >
                <span>Kør synkront (vent på svar i browseren + kør dialoger &amp; dokumenter)</span>
            </label>

            <button
                type="button"
                wire:click="runSystemImport"
                @if($isImportingSystem || !empty($activeBlockers)) disabled @endif
                class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
            >
                <span @if($isImportingSystem) style="display:none;" @endif>Start komplet system-import 🚀</span>
                <span @unless($isImportingSystem) style="display:none;" @endunless>Importerer data... ⏳</span>
            </button>
        </div>

        @if($isImportingSystem)
            <div class="mt-4 bg-emerald-50/80 border border-emerald-200 rounded-2xl p-4 space-y-2.5 animate-pulse">
                <div class="flex justify-between text-xs font-bold text-emerald-950">
                    <span>{{ $systemImportMessage }}</span>
                    <span>{{ $systemImportProgress }}%</span>
                </div>
                <div class="w-full bg-emerald-200/70 rounded-full h-3 overflow-hidden p-0.5">
                    <div class="bg-emerald-600 h-2 rounded-full transition-all duration-500" style="width: {{ $systemImportProgress }}%"></div>
                </div>
            </div>
        @endif

        @if(!empty($systemImportLog))
            <div
                class="mt-4 rounded-2xl p-4 font-mono text-[11px] space-y-1 max-h-60 overflow-y-auto border border-slate-700"
                style="background-color: #0f172a !important; color: #f1f5f9 !important;"
            >
                @foreach($systemImportLog as $line)
                    <div style="color: #f1f5f9 !important;">{{ $line }}</div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- SAMLET FEJL / ADVARSEL MODAL --}}
    @php
        $modalErrorText = null;
        if (!empty($importError)) {
            $modalErrorText = $importError;
        } elseif (!empty($systemFlashMessage) && $systemFlashType !== 'success') {
            $modalErrorText = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $systemFlashMessage));
        } elseif (session()->has('error')) {
            $modalErrorText = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", (string) session('error')));
        }
        $hasModalError = !empty($modalErrorText);
    @endphp

    @if($hasModalError)
        <div
            x-data="{ open: true }"
            x-show="open"
            x-cloak
            @keydown.escape.window="open = false; $wire.set('importError', null); $wire.set('systemFlashMessage', '');"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/65 backdrop-blur-sm p-4"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
        >
            <div
                @click.outside="open = false; $wire.set('importError', null); $wire.set('systemFlashMessage', '');"
                class="bg-white rounded-3xl shadow-2xl w-full max-w-lg border border-rose-200 overflow-hidden"
            >
                <div class="px-6 py-4 bg-rose-50 border-b border-rose-100 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center text-lg shrink-0">
                            ⚠️
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-rose-950">Import blokeret eller fejlede</h3>
                            <p class="text-[11px] text-rose-700/90">Se detaljerne nedenfor før du fortsætter.</p>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="open = false; $wire.set('importError', null); $wire.set('systemFlashMessage', '');"
                        class="text-rose-400 hover:text-rose-700 text-xl leading-none px-1 cursor-pointer transition"
                    >
                        &times;
                    </button>
                </div>

                <div class="p-6 space-y-4">
                    <div class="rounded-2xl bg-slate-900 border border-slate-700 p-4 max-h-72 overflow-y-auto">
                        <pre class="font-mono text-[11px] leading-relaxed whitespace-pre-wrap break-words text-slate-100">{{ trim($modalErrorText) }}</pre>
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="button"
                            @click="open = false; $wire.set('importError', null); $wire.set('systemFlashMessage', '');"
                            class="px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition cursor-pointer"
                        >
                            Forstået, luk
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

</div>