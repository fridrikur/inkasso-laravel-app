<div class="max-w-5xl mx-auto space-y-6" x-data="{ activeTab: 'system-import', showFieldMapping: false }">

    {{-- HEADER --}}
    <div class="flex items-center justify-between border-b border-slate-200 pb-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">
                Importér data fra tidligere system
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Overfør sager, kreditorer, debitorer, konsulenter og sagsbehandlere ved at parre kolonner, genbruge skabeloner og køre system-import.
            </p>
        </div>
    </div>

    @php
        $stepsByKey = collect($checklist['steps'] ?? [])->keyBy('key');
        $dialogsStep = $stepsByKey->get('dialogs', ['count' => 0, 'done' => false]);
        $dokumenterStep = $stepsByKey->get('dokumenter', ['count' => 0, 'done' => false]);
        $dropdownsStep = $stepsByKey->get('dropdowns', ['count' => 0, 'done' => false]);
        $dialogDocTotal = (int) ($dialogsStep['count'] ?? 0) + (int) ($dokumenterStep['count'] ?? 0);
        $dialogDocDone = (bool) ($dialogsStep['done'] ?? false) || (bool) ($dokumenterStep['done'] ?? false);
        $missingPivotsCount = count($checklist['missing_pivots'] ?? []);
    @endphp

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

            @if(!empty($checklist['missing_pivots']))
                <button
                    type="button"
                    @click="activeTab = 'sync'"
                    class="px-3.5 py-2 rounded-xl bg-amber-50 hover:bg-amber-100 border border-amber-200 text-amber-900 text-xs font-bold transition cursor-pointer shrink-0"
                >
                    Mangler pivot-sync ({{ count($checklist['missing_pivots']) }}) →
                </button>
            @endif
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
                            ? 'bg-rose-50/60 border-rose-200 text-rose-950 hover:bg-rose-50'
                            : 'bg-amber-50/60 border-amber-200 text-amber-950 hover:bg-amber-50');
                @endphp
                <button
                    type="button"
                    @click="activeTab = '{{ $item['tab'] }}'"
                    class="p-3 rounded-2xl border text-left transition cursor-pointer {{ $cardClass }}"
                >
                    <div class="flex items-center justify-between text-[11px] font-bold">
                        <span>{{ $item['label'] }}</span>
                        <span>{{ $isDone ? '✔' : ($isReq ? '!' : '·') }}</span>
                    </div>
                    <div class="mt-1 text-[10px] font-mono {{ $isDone ? 'text-emerald-700' : ($isReq ? 'text-rose-700 font-bold' : 'text-amber-800') }}">
                        {{ $isDone ? number_format($item['count']) . ' rækker' : ($isReq ? 'Mangler (0)' : 'Ikke importeret (0)') }}
                    </div>
                </button>
            @endforeach
        </div>
    </div>

    {{-- KUN GRØN SUCCES-BESKED FOROVEN (FEJL/ADVARSLER VISES I MODAL) --}}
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

    {{-- FANE NAVIGATION (MED STEP-STATUS FOR DIALOGER, DOKUMENTER & DROPDOWNS) --}}
    <div class="flex border-b border-slate-200 gap-2 overflow-x-auto">
        <button type="button"
            @click="activeTab = 'system-import'"
            :class="activeTab === 'system-import' ? 'border-indigo-600 text-indigo-600 font-bold bg-indigo-50/50' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 font-medium'"
            class="px-4 py-2.5 text-xs border-b-2 transition rounded-t-xl cursor-pointer whitespace-nowrap inline-flex items-center gap-1.5">
            <span>🚀 Lynfast Systemimport</span>
            <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono {{ $checklist['is_complete'] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                {{ $checklist['completed_count'] }}/{{ $checklist['total_count'] }}
            </span>
        </button>

        <button type="button"
            @click="activeTab = 'kreditorer'"
            :class="activeTab === 'kreditorer' ? 'border-indigo-600 text-indigo-600 font-bold bg-indigo-50/50' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 font-medium'"
            class="px-4 py-2.5 text-xs border-b-2 transition rounded-t-xl cursor-pointer whitespace-nowrap">
            🏢 Kreditorer
        </button>

        <button type="button"
            @click="activeTab = 'debitorer'"
            :class="activeTab === 'debitorer' ? 'border-indigo-600 text-indigo-600 font-bold bg-indigo-50/50' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 font-medium'"
            class="px-4 py-2.5 text-xs border-b-2 transition rounded-t-xl cursor-pointer whitespace-nowrap">
            👤 Debitorer
        </button>

        <button type="button"
            @click="activeTab = 'konsulenter'"
            :class="activeTab === 'konsulenter' ? 'border-indigo-600 text-indigo-600 font-bold bg-indigo-50/50' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 font-medium'"
            class="px-4 py-2.5 text-xs border-b-2 transition rounded-t-xl cursor-pointer whitespace-nowrap">
            🧑‍💼 Konsulenter
        </button>

        <button type="button"
            @click="activeTab = 'sagsbehandlere'"
            :class="activeTab === 'sagsbehandlere' ? 'border-indigo-600 text-indigo-600 font-bold bg-indigo-50/50' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 font-medium'"
            class="px-4 py-2.5 text-xs border-b-2 transition rounded-t-xl cursor-pointer whitespace-nowrap">
            ⚖️ Sagsbehandlere
        </button>

        <button type="button"
            @click="activeTab = 'csv-import'"
            :class="activeTab === 'csv-import' ? 'border-indigo-600 text-indigo-600 font-bold bg-indigo-50/50' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 font-medium'"
            class="px-4 py-2.5 text-xs border-b-2 transition rounded-t-xl cursor-pointer whitespace-nowrap">
            📊 CSV &amp; Felt-parring
        </button>

        <button type="button"
            @click="activeTab = 'dialoger'"
            :class="activeTab === 'dialoger' ? 'border-indigo-600 text-indigo-600 font-bold bg-indigo-50/50' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 font-medium'"
            class="px-4 py-2.5 text-xs border-b-2 transition rounded-t-xl cursor-pointer whitespace-nowrap inline-flex items-center gap-1.5">
            <span>💬 Dialoger &amp; Dokumenter</span>
            <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono {{ $dialogDocDone ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                {{ ($dialogsStep['done'] ?? false) ? 'D✔' : 'D·' }} {{ ($dokumenterStep['done'] ?? false) ? 'F✔' : 'F·' }} ({{ number_format($dialogDocTotal) }})
            </span>
        </button>

        <button type="button"
            @click="activeTab = 'sync'"
            :class="activeTab === 'sync' ? 'border-indigo-600 text-indigo-600 font-bold bg-indigo-50/50' : 'border-transparent text-slate-500 hover:text-slate-700 hover:border-slate-300 font-medium'"
            class="px-4 py-2.5 text-xs border-b-2 transition rounded-t-xl cursor-pointer whitespace-nowrap inline-flex items-center gap-1.5">
            <span>🔄 Synkronisering</span>
            <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono {{ ($missingPivotsCount === 0 && ($dropdownsStep['done'] ?? false)) ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                {{ ($dropdownsStep['done'] ?? false) ? number_format((int) ($dropdownsStep['count'] ?? 0)) : '0' }}
            </span>
        </button>
    </div>

    {{-- ========================================== --}}
    {{-- FANE 1: LYNFAST SYSTEMIMPORT               --}}
    {{-- ========================================== --}}
    <div x-show="activeTab === 'system-import'" class="space-y-6">
        <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs space-y-4" @if($isImportingSystem) wire:poll.1s="checkSystemImportStatus" @endif>
            <div>
                <h3 class="text-xs font-bold text-slate-800 mb-1">Lynfast system-import (Direkte SQL)</h3>
                <p class="text-[11px] text-slate-500">Kør komplet system-import direkte fra serverens <code>storage/</code> mappe — inkl. synkron dialog- og dokument-import ved lynfast kørsel.</p>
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
    </div>

    {{-- ========================================== --}}
    {{-- FANE 2: KREDITOR IMPORT                    --}}
    {{-- ========================================== --}}
    <div x-show="activeTab === 'kreditorer'" class="space-y-6">
        <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs space-y-4">
            <div>
                <h3 class="text-xs font-bold text-slate-800 mb-1">Import af Kreditorer (SQL)</h3>
                <p class="text-[11px] text-slate-500">Indlæs kreditorer direkte fra <code>kreditorer.sql</code> i <code>storage/</code> uden at køre hele system-importen.</p>
            </div>

            <div class="max-w-xs">
                <label class="block text-[10px] font-bold text-slate-600 mb-1">Kreditor SQL Fil</label>
                <input
                    type="text"
                    wire:model="kreditorFile"
                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs bg-slate-50/50 outline-none focus:border-indigo-500"
                >
            </div>

            <div class="pt-2 flex justify-end">
                <button
                    type="button"
                    wire:click="runKreditorerImport"
                    wire:loading.attr="disabled"
                    class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition cursor-pointer disabled:opacity-50"
                >
                    <span wire:loading.remove wire:target="runKreditorerImport">Start kreditor-import 🏢</span>
                    <span wire:loading wire:target="runKreditorerImport">Importerer kreditorer... ⏳</span>
                </button>
            </div>
        </div>
    </div>

    {{-- ========================================== --}}
    {{-- FANE 3: DEBITOR IMPORT                       --}}
    {{-- ========================================== --}}
    <div x-show="activeTab === 'debitorer'" class="space-y-6">
        <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs space-y-4">
            <div>
                <h3 class="text-xs font-bold text-slate-800 mb-1">Import af Debitorer (SQL)</h3>
                <p class="text-[11px] text-slate-500">Indlæs debitorer direkte fra <code>debitors.sql</code> i <code>storage/</code> uden at køre hele system-importen.</p>
            </div>

            <div class="max-w-xs">
                <label class="block text-[10px] font-bold text-slate-600 mb-1">Debitor SQL Fil</label>
                <input
                    type="text"
                    wire:model="debitorFile"
                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs bg-slate-50/50 outline-none focus:border-indigo-500"
                >
            </div>

            <div class="pt-2 flex justify-end">
                <button
                    type="button"
                    wire:click="runDebitorerImport"
                    wire:loading.attr="disabled"
                    class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition cursor-pointer disabled:opacity-50"
                >
                    <span wire:loading.remove wire:target="runDebitorerImport">Start debitor-import 👤</span>
                    <span wire:loading wire:target="runDebitorerImport">Importerer debitorer... ⏳</span>
                </button>
            </div>
        </div>
    </div>

    {{-- ========================================== --}}
    {{-- FANE: KONSULENT IMPORT                     --}}
    {{-- ========================================== --}}
    <div x-show="activeTab === 'konsulenter'" class="space-y-6">
        <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs space-y-4">
            <div>
                <h3 class="text-xs font-bold text-slate-800 mb-1">Import af Konsulenter (SQL)</h3>
                <p class="text-[11px] text-slate-500">Indlæs konsulenter direkte fra <code>konsulenter.sql</code> i <code>storage/</code> uden at køre hele system-importen.</p>
            </div>

            <div class="max-w-xs">
                <label class="block text-[10px] font-bold text-slate-600 mb-1">Konsulent SQL Fil</label>
                <input
                    type="text"
                    wire:model="konsulentFile"
                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs bg-slate-50/50 outline-none focus:border-indigo-500"
                >
            </div>

            <div class="pt-2 flex justify-end">
                <button
                    type="button"
                    wire:click="runKonsulenterImport"
                    wire:loading.attr="disabled"
                    class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition cursor-pointer disabled:opacity-50"
                >
                    <span wire:loading.remove wire:target="runKonsulenterImport">Start konsulent-import 🧑‍💼</span>
                    <span wire:loading wire:target="runKonsulenterImport">Importerer konsulenter... ⏳</span>
                </button>
            </div>
        </div>
    </div>

    {{-- ========================================== --}}
    {{-- FANE: SAGSBEHANDLER IMPORT                 --}}
    {{-- ========================================== --}}
    <div x-show="activeTab === 'sagsbehandlere'" class="space-y-6">
        <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs space-y-4">
            <div>
                <h3 class="text-xs font-bold text-slate-800 mb-1">Import af Sagsbehandlere (SQL)</h3>
                <p class="text-[11px] text-slate-500">Indlæs sagsbehandlere direkte fra <code>sagsbehandlere.sql</code> i <code>storage/</code> uden at køre hele system-importen.</p>
            </div>

            <div class="max-w-xs">
                <label class="block text-[10px] font-bold text-slate-600 mb-1">Sagsbehandler SQL Fil</label>
                <input
                    type="text"
                    wire:model="sagsbehandlerFile"
                    class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs bg-slate-50/50 outline-none focus:border-indigo-500"
                >
            </div>

            <div class="pt-2 flex justify-end">
                <button
                    type="button"
                    wire:click="runSagsbehandlereImport"
                    wire:loading.attr="disabled"
                    class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition cursor-pointer disabled:opacity-50"
                >
                    <span wire:loading.remove wire:target="runSagsbehandlereImport">Start sagsbehandler-import ⚖️</span>
                    <span wire:loading wire:target="runSagsbehandlereImport">Importerer sagsbehandlere... ⏳</span>
                </button>
            </div>
        </div>
    </div>

    {{-- ========================================== --}}
    {{-- FANE 4: CSV-FIL, MAPPING & SKABELONER      --}}
    {{-- ========================================== --}}
    <div x-show="activeTab === 'csv-import'" class="space-y-6">
        @if ($step == 1)
            <div class="space-y-6">
                <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs space-y-4">
                    <div>
                        <h3 class="text-sm font-bold uppercase tracking-wider text-slate-900">Vælg CSV-fil til import</h3>
                        <p class="text-xs text-slate-500 mt-0.5">Upload din CSV-fil for at hente kolonner og starte felt-parringen.</p>
                    </div>

                    <div class="flex items-center gap-4">
                        <input type="file" wire:model="file" class="text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 cursor-pointer"/>
                    </div>
                    @error('file') <span class="text-rose-600 text-[11px] block">{{ $message }}</span> @enderror
                </div>

                @php
                    $mappedSourceColumns = array_values(array_filter($mapping));
                    $unmappedColumns = array_diff($sourceColumns ?? [], $mappedSourceColumns);
                @endphp

                @if(!empty($sourceColumns))
                    <div class="bg-amber-50/50 rounded-3xl border border-amber-200/80 p-6 shadow-xs space-y-4" x-data="{ showExplanation: false }">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2.5">
                                <span class="text-base">💡</span>
                                <div>
                                    <h3 class="text-sm font-bold text-amber-900">Uparrede kolonner fra CSV-filen ({{ count($unmappedColumns) }})</h3>
                                    <p class="text-xs text-amber-700/80 mt-0.5">Klik på en kolonne for at finde den i forhåndsvisningen, eller se teknisk forklaring nedenfor.</p>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <span class="px-2.5 py-1 bg-amber-100 text-amber-800 rounded-full text-[10px] font-bold">
                                    {{ count($unmappedColumns) }} ubrugte
                                </span>
                                <button type="button" @click="showExplanation = !showExplanation" class="px-3 py-1 bg-amber-200 hover:bg-amber-300 text-amber-950 text-[11px] font-bold rounded-xl transition cursor-pointer">
                                    <span x-text="showExplanation ? 'Skjul forklaring 🔼' : 'Hvorfor er disse uparrede? 🔽'"></span>
                                </button>
                            </div>
                        </div>

                        @if(count($unmappedColumns) > 0)
                            <div class="flex flex-wrap gap-1.5 pt-2">
                                @foreach($unmappedColumns as $col)
                                    @php
                                        $colSlug = Str::slug($col);
                                    @endphp
                                    <button
                                        type="button"
                                        onclick="const el = document.getElementById('csv-col-{{ $colSlug }}'); if(el) { el.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' }); el.classList.add('bg-amber-200', 'text-amber-950'); setTimeout(() => el.classList.remove('bg-amber-200', 'text-amber-950'), 2000); }"
                                        class="inline-flex items-center px-2.5 py-1 rounded-xl bg-white border border-amber-300 text-amber-900 hover:border-indigo-500 hover:text-indigo-600 text-[11px] font-mono shadow-xs transition cursor-pointer group"
                                    >
                                        <span>{{ $col }}</span>
                                        <span class="ml-1 text-[9px] text-slate-400 group-hover:text-indigo-500">👁️</span>
                                    </button>
                                @endforeach
                            </div>
                        @else
                            <p class="text-xs text-emerald-700 font-medium italic pt-1">
                                Flot! Alle kolonner fra filen er nu blevet parret.
                            </p>
                        @endif

                        <div x-show="showExplanation" x-transition class="pt-4 border-t border-amber-200/60 space-y-2">
                            <label class="block text-xs font-bold text-amber-900">Teknisk forklaring på de uparrede og omstrukturerede felter (redigerbar):</label>
                            <textarea rows="10" class="w-full bg-white border border-amber-300 rounded-2xl p-3.5 text-xs font-mono text-slate-700 outline-none focus:border-indigo-500 resize-y leading-relaxed">HISTORIK, BOGHOLDERI &amp; KLIENTINFO:
Disse data gemmes nu struktureret i `Dialogs`-modellen (`dialogs`-tabellen) med specifikke typer ('bogholderi', 'historik', 'klientinformation'), hvor adgangen styres rollebaseret mellem konsulenter og kreditorer.

AKTIVT &amp; LUKKET (Sagstatus):
De gamle flag (-1/0 værdier til aktiv/lukket knapper) er erstattet af det nye dynamiske `Status`-model og `sager_status` pivot-system.

FULDMAGT (Firma-alias for kreditor 15):
Fungerede i det gamle system som et visuelt firma-alias, der blev udfyldt via JS, hvis kreditorID var '15' (`kode15firmareplace()`). Håndteres nu dynamisk i applikationslogikken.

PIVOT-TABELLER OG RELATEREDE FELTER:
Visse felter håndteres nu via avancerede relationer (f.eks. `sager_konsulent`, `sager_sagsbehandler` m.fl.), hvor det gamle system gemte flade ID'er.

UBRUGTE / UDGÅEDE FELTER:
- 'restance_info': Gammelt telefonlog-felt, som ikke længere er i brug.
- 'mdlydelse' &amp; 'lejemaal': Udgået i den nye databasestruktur.
- 'afdragsordning' &amp; 'boligkode': Ikke en del af den aktive kernemodel.</textarea>
                        </div>
                    </div>
                @endif

                <div x-show="!showFieldMapping" x-transition class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <details class="group">
                        <summary class="flex items-center justify-between p-6 cursor-pointer select-none bg-slate-50/50 hover:bg-slate-100/60 transition">
                            <div class="flex items-center gap-3">
                                <div class="h-9 w-9 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-base shadow-inner">
                                    🔗
                                </div>
                                <div>
                                    <h3 class="font-bold text-slate-900 text-sm">Visuel parringsoversigt (Inkl. række-notater)</h3>
                                    <p class="text-xs text-slate-500">Klik for at udfolde og se kolonner samt specifikke notater pr. felt</p>
                                </div>
                            </div>
                            <span class="text-slate-400 group-open:rotate-180 transition-transform duration-200">▼</span>
                        </summary>

                        <div class="p-6 border-t border-slate-100 bg-white space-y-6">
                            <div class="flex items-center justify-between bg-indigo-50/60 border border-indigo-100 rounded-2xl p-4">
                                <div>
                                    <h4 class="font-bold text-indigo-950 text-xs">Vil du ændre felt-parringen?</h4>
                                    <p class="text-[11px] text-indigo-700">Skift til fuld redigering for at koble gamle kolonner til de nye databasefelter.</p>
                                </div>
                                <button type="button" @click="showFieldMapping = true" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl transition cursor-pointer shadow-xs whitespace-nowrap">
                                    Redigér mapping af felter 🛠️
                                </button>
                            </div>

                            <div class="overflow-x-auto border border-slate-200 rounded-2xl">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-slate-50 text-slate-700 border-b border-slate-200 font-bold">
                                        <tr>
                                            <th class="p-3.5">Gammelt felt / Kildekolonne</th>
                                            <th class="p-3.5 text-center w-12">Match</th>
                                            <th class="p-3.5">Nyt databasefelt (Target)</th>
                                            <th class="p-3.5">Notat / Bemærkning pr. felt</th>
                                            <th class="p-3.5 text-right">Type</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 text-slate-600">
                                        @foreach($targetFields as $targetKey => $targetLabel)
                                            @php
                                                $sourceCol = $mapping[$targetKey] ?? null;
                                                $isMapped = !empty($sourceCol);
                                                $isExactMatch = strtolower((string) $sourceCol) === strtolower((string) $targetKey);
                                            @endphp
                                            <tr class="hover:bg-slate-50/50 transition">
                                                <td class="p-3.5 font-mono text-[11px]">
                                                    @if($isMapped)
                                                        <span class="px-2 py-1 rounded-lg border font-bold {{ $isExactMatch ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-indigo-50 text-indigo-700 border-indigo-100' }}">
                                                            {{ $sourceCol }} {{ $isExactMatch ? '🎯 (1:1)' : '' }}
                                                        </span>
                                                    @else
                                                        <span class="text-slate-400 italic">Ikke valgt</span>
                                                    @endif
                                                </td>
                                                <td class="p-3.5 text-center font-bold">
                                                    @if($isMapped) <span class="text-emerald-600">✔</span> @else <span class="text-slate-300">·</span> @endif
                                                </td>
                                                <td class="p-3.5">
                                                    <div class="font-bold text-slate-800">{{ $targetLabel }}</div>
                                                    <div class="text-[10px] text-slate-400 font-mono">{{ $targetKey }}</div>
                                                </td>
                                                <td class="p-3.5">
                                                    <input type="text" placeholder="Tilføj evt. notat..." class="w-full bg-slate-50 border border-slate-200 rounded-lg px-2.5 py-1 text-[11px] text-slate-700 outline-none focus:border-indigo-500 focus:bg-white transition" />
                                                </td>
                                                <td class="p-3.5 text-right">
                                                    @if($isExactMatch)
                                                        <span class="px-2 py-0.5 text-[9px] font-bold uppercase tracking-wider rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200">Identisk Match</span>
                                                    @elseif(str_ends_with($targetKey, '_id'))
                                                        <span class="px-2 py-0.5 text-[9px] font-bold uppercase tracking-wider rounded-md bg-purple-50 text-purple-700 border border-purple-200">Relation</span>
                                                    @else
                                                        <span class="px-2 py-0.5 text-[9px] font-bold uppercase tracking-wider rounded-md bg-slate-100 text-slate-600 border border-slate-200">Standard</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </details>
                </div>

                <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <details class="group">
                        <summary class="flex items-center justify-between p-6 cursor-pointer select-none bg-slate-50/50 hover:bg-slate-100/60 transition">
                            <div class="flex items-center gap-3">
                                <div class="h-9 w-9 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center font-bold text-base shadow-inner">⚙️</div>
                                <div>
                                    <h3 class="font-bold text-slate-900 text-sm">Gemte Skabeloner ({{ count($templates) }})</h3>
                                    <p class="text-xs text-slate-500">Brug, redigér, slet eller eksporter/importér dine skabeloner</p>
                                </div>
                            </div>
                            <span class="text-slate-400 group-open:rotate-180 transition-transform duration-200">▼</span>
                        </summary>

                        <div class="p-6 border-t border-slate-100 space-y-6 bg-white">
                            @if(!empty($templates) && count($templates) > 0)
                                @foreach($templates as $tpl)
                                    <div class="bg-slate-50/70 border border-slate-200/80 rounded-2xl p-5 space-y-4">
                                        <div class="flex items-center justify-between gap-4 flex-wrap">
                                            <div>
                                                <h4 class="font-bold text-slate-900 text-sm flex items-center gap-2">
                                                    <span>📋</span><span>{{ $tpl->name }}</span>
                                                </h4>
                                                <p class="text-[11px] text-slate-500 mt-0.5">Parrede felter: <strong class="text-slate-700 font-mono">{{ count($tpl->mapping ?? []) }}</strong></p>
                                            </div>
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <button type="button" wire:click="$set('selectedTemplateId', {{ $tpl->id }}); $wire.loadTemplate()" class="px-3 py-1.5 rounded-xl border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-xs font-bold transition cursor-pointer">📥 Brug</button>
                                                <button type="button" wire:click="exportTemplate({{ $tpl->id }})" class="px-3 py-1.5 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-bold transition cursor-pointer">📤 Eksportér</button>
                                                <button type="button" wire:click="deleteTemplate({{ $tpl->id }})" wire:confirm="Er du sikker?" class="px-3 py-1.5 rounded-xl border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition cursor-pointer">🗑️ Slet</button>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            @else
                                <p class="text-xs text-slate-400 text-center py-4">Ingen gemte skabeloner endnu.</p>
                            @endif
                        </div>
                    </details>
                </div>

                @if(!empty($previewRows))
                    <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs space-y-4">
                        <div class="border-b border-slate-100 pb-3 flex items-center justify-between">
                            <div>
                                <h3 class="text-sm font-bold uppercase tracking-wider text-slate-900">Forhåndsvisning af fil (Første 3 rækker)</h3>
                                <p class="text-xs text-slate-500 mt-0.5">Tjek at kolonnerne matcher korrekt.</p>
                            </div>
                            <span class="px-2.5 py-1 bg-indigo-50 text-indigo-700 rounded-full text-[10px] font-bold">{{ count($sourceColumns) }} kolonner fundet</span>
                        </div>

                        <div class="overflow-x-auto border border-slate-200 rounded-2xl">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 text-slate-700 border-b border-slate-200 font-bold">
                                    <tr>
                                        @foreach($sourceColumns as $col)
                                            <th id="csv-col-{{ Str::slug($col) }}" class="p-3 truncate max-w-[150px] transition-colors duration-300">{{ $col }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-slate-600">
                                    @foreach($previewRows as $row)
                                        <tr class="hover:bg-slate-50/50">
                                            @foreach($sourceColumns as $index => $col)
                                                <td class="p-3 truncate max-w-[150px] font-mono text-[11px]">{{ $row[$index] ?? '' }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                <div x-show="showFieldMapping" x-transition class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs space-y-4">
                    <div class="border-b border-slate-100 pb-3 flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold uppercase tracking-wider text-slate-900">Koble gamle kolonner til nye databasefelter</h3>
                            <p class="text-xs text-slate-500 mt-0.5">Vælg hvilken kolonne fra filen der svarer til systemfelterne.</p>
                        </div>
                        <button type="button" @click="showFieldMapping = false" class="px-3 py-1 bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-bold rounded-xl transition cursor-pointer">✕ Luk &amp; Tilbage</button>
                    </div>

                    <div class="space-y-3">
                        @foreach($targetFields as $targetKey => $targetLabel)
                            @php
                                $isPivotRelation = in_array($targetKey, [
                                    'kreditor_id', 'debitor_id', 'sagsbehandler_id', 'konsulent_id',
                                    'token_id', 'status_id', 'ktr_id', 'afslutning_id', 'udlaeg_id', 'bemaerkning_id'
                                ]);
                            @endphp

                            <div class="flex items-center justify-between bg-slate-50/50 p-3.5 rounded-2xl border {{ $isPivotRelation ? 'border-purple-200 bg-purple-50/20' : 'border-slate-200/80' }}">
                                <span class="text-xs font-bold text-slate-800 w-1/3">
                                    {{ $targetLabel }}
                                    <span class="text-[10px] text-slate-400 font-mono font-normal block mt-0.5">DB: {{ $targetKey }}</span>
                                    @if($isPivotRelation)
                                        <span class="inline-flex items-center px-2 py-0.5 mt-1 text-[9px] font-bold uppercase tracking-wider rounded-md bg-purple-100 text-purple-700 border border-purple-200">
                                            🔗 Relation (Pivot-tabel)
                                        </span>
                                    @endif
                                </span>

                                <span class="text-slate-400">&rarr;</span>

                                <div class="w-1/2 space-y-1">
                                    <select wire:model="mapping.{{ $targetKey }}" class="w-full bg-white border border-slate-200 rounded-xl p-2 text-xs text-slate-800 outline-none focus:border-indigo-500">
                                        <option value="">-- Vælg kolonne fra fil --</option>
                                        @foreach($sourceColumns as $source)
                                            <option value="{{ $source }}">{{ $source }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs flex flex-col sm:flex-row gap-4 items-center justify-between">
                    <div class="w-full sm:flex-1">
                        <label class="block text-xs font-bold text-slate-700 mb-1">Gem denne mapping som en ny skabelon</label>
                        <input type="text" wire:model="templateName" placeholder="F.eks. Standard Format" class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs outline-none focus:border-indigo-500 bg-white" />
                    </div>

                    <div class="flex items-center gap-3 w-full sm:w-auto justify-end">
                        <button type="button" wire:click="saveTemplate" class="px-5 py-2.5 bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold rounded-xl transition cursor-pointer">
                            Gem skabelon
                        </button>

                        <button type="button" wire:click="executeImport" wire:loading.attr="disabled" class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl transition cursor-pointer">
                            <span wire:loading.remove>Start Importér &rarr;</span>
                            <span wire:loading>Importerer...</span>
                        </button>
                    </div>
                </div>
            </div>
        @endif

        @if ($step == 3)
            <div class="bg-white rounded-3xl border border-slate-200/80 p-8 shadow-xs text-center space-y-4">
                <div class="mx-auto w-16 h-16 bg-emerald-100 rounded-2xl flex items-center justify-center text-emerald-600 text-3xl shadow-inner">🎉</div>
                <div>
                    <h3 class="text-lg font-bold text-slate-900">Import fuldført!</h3>
                    <p class="text-xs text-slate-500 mt-1">Dine data er nu succesfuldt overført til systemet.</p>
                </div>
                <div class="pt-4">
                    <button type="button" wire:click="$set('step', 1)" class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold rounded-xl transition cursor-pointer">
                        Importer mere data
                    </button>
                </div>
            </div>
        @endif
    </div>

    {{-- ========================================== --}}
    {{-- FANE 5: DIALOGER & DOKUMENTER              --}}
    {{-- ========================================== --}}
    <div x-show="activeTab === 'dialoger'" class="space-y-6">
        <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs space-y-4">
            <div>
                <h3 class="text-xs font-bold text-slate-800 mb-1">Import af Dialoger (Direkte kørsel)</h3>
                <p class="text-[11px] text-slate-500">Kør importen direkte. Tager under et minut.</p>
            </div>

            <div class="flex items-center gap-4 flex-wrap">
                <input type="text" wire:model="dialogFile" class="w-full max-w-xs rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 bg-slate-50/50 outline-none" placeholder="Dialog fil">

                <button type="button" wire:click="confirmImport" class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition cursor-pointer">
                    Start Dialog-import 🚀
                </button>
            </div>

            <div x-show="$wire.showConfirmModal"
                x-cloak
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0">

                <div class="bg-white rounded-3xl shadow-2xl w-full max-w-md p-6 relative border border-slate-100 space-y-5"
                    @click.outside="$wire.set('showConfirmModal', false)">

                    <button type="button" wire:click="$set('showConfirmModal', false)" class="absolute top-4 right-4 text-slate-400 hover:text-slate-600 transition">&times;</button>

                    <div class="flex items-center gap-3.5">
                        <div class="p-3.5 bg-indigo-50 rounded-2xl text-indigo-600 shrink-0">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-slate-900">Bekræft dialog-import</h3>
                            <p class="text-xs text-slate-500">Er du sikker på, at du vil starte importen?</p>
                        </div>
                    </div>

                    <div class="p-4 bg-slate-50 rounded-2xl border border-slate-200/60 space-y-2 text-xs text-slate-600 font-mono">
                        <div class="flex justify-between">
                            <span class="text-slate-400">Dialog-fil:</span>
                            <span class="font-bold text-slate-800" x-text="$wire.dialogFile"></span>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2.5 pt-2 border-t border-slate-100">
                        <button type="button" wire:click="$set('showConfirmModal', false)" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl transition cursor-pointer">
                            Annuller
                        </button>

                        <button type="button" wire:click="runDialogImportDirectly" wire:loading.attr="disabled" class="px-5 py-2 text-xs font-bold bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl shadow-xs transition cursor-pointer">
                            <span wire:loading.remove wire:target="runDialogImportDirectly">Ja, start import 🚀</span>
                            <span wire:loading wire:target="runDialogImportDirectly">Importerer data... ⏳</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs space-y-4">
            <div>
                <h3 class="text-xs font-bold text-slate-800 mb-1">Import af Dokumenter (File Records)</h3>
                <p class="text-[11px] text-slate-500">Importerer filer fra <code>file_records</code> tabellen og knytter dem til sager via <code>pnummer</code> og <code>sagsnr</code>.</p>
            </div>

            <div class="flex items-center gap-4 flex-wrap">
                <input type="text" wire:model="dokumenterFile" class="w-full max-w-xs rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-800 bg-slate-50/50 outline-none" placeholder="file_records.sql">

                <button type="button" wire:click="runDokumenterImport" wire:loading.attr="disabled" class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition cursor-pointer">
                    <span wire:loading.remove wire:target="runDokumenterImport">Start Dokument-import 📁</span>
                    <span wire:loading wire:target="runDokumenterImport">Importerer filer... ⏳</span>
                </button>
            </div>
        </div>
    </div>

    {{-- ========================================== --}}
    {{-- FANE 6: SYNKRONISERING                     --}}
    {{-- ========================================== --}}
    <div x-show="activeTab === 'sync'" class="space-y-6">
        <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs space-y-4">
            <div>
                <h3 class="text-xs font-bold text-slate-800 mb-1">System Synkronisering</h3>
                <p class="text-[11px] text-slate-500">Rydder dubletter i pivot-tabeller og synkroniserer relationer ud fra legacy-tabellen <code>sager</code>.</p>
            </div>

            <div>
                <button
                    type="button"
                    wire:click="runDropdownSync"
                    wire:loading.attr="disabled"
                    class="px-4 py-2.5 bg-purple-600 hover:bg-purple-700 text-white rounded-xl text-xs font-bold transition shadow-sm cursor-pointer flex items-center gap-2 disabled:opacity-50"
                >
                    <span wire:loading.remove wire:target="runDropdownSync">🔄 Synkroniser relationer (KTR, Status, Bemærkning, Afslutning, Udlæg, Kreditor, Konsulent &amp; Sagsbehandler)</span>
                </button>
            </div>

            @if(!empty($syncCounts))
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 pt-2">
                    @foreach([
                        'sager_kreditor'      => 'Kreditorer (sager_kreditor)',
                        'sager_debitor'       => 'Debitorer (sager_debitor)',
                        'sager_konsulent'     => 'Konsulenter (sager_konsulent)',
                        'sager_sagsbehandler' => 'Sagsbehandlere (sager_sagsbehandler)',
                        'sager_status'        => 'Status (sager_status)',
                        'sager_afslutning'    => 'Afslutning (sager_afslutning)',
                        'sager_bemaerkning'   => 'Bemærkning (sager_bemaerkning)',
                        'sager_ktr'           => 'KTR (sager_ktr)',
                        'sager_udlaeg'        => 'Udlæg (sager_udlaeg)',
                    ] as $table => $label)
                        <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-3.5">
                            <div class="text-[11px] font-bold text-slate-700">{{ $label }}</div>
                            <div class="mt-1 flex items-baseline justify-between">
                                <span class="text-xs font-mono text-emerald-700 font-bold">
                                    +{{ number_format((int) ($syncCounts[$table]['new'] ?? 0)) }} nye
                                </span>
                                <span class="text-[11px] font-mono text-slate-500">
                                    Total: {{ number_format((int) ($syncCounts[$table]['total'] ?? 0)) }}
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- ========================================== --}}
    {{-- SAMLET FEJL / ADVARSEL MODAL               --}}
    {{-- ========================================== --}}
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