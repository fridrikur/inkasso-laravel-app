<div
    class="relative pb-24"
    x-data="{
        settingsOpen: $wire.entangle('settingsOpen'),
        confirmDialog: {
            open: false,
            title: '',
            message: '',
            confirmText: 'Bekræft',
            cancelText: 'Annuller',
            variant: 'danger',
            onConfirm: null
        },
        askConfirm({ title = 'Bekræft handling', message = '', confirmText = 'Bekræft', cancelText = 'Annuller', variant = 'danger', onConfirm = null }) {
            this.confirmDialog = {
                open: true,
                title,
                message,
                confirmText,
                cancelText,
                variant,
                onConfirm
            };
        },
        runConfirm() {
            const fn = this.confirmDialog.onConfirm;
            this.confirmDialog.open = false;
            this.confirmDialog.onConfirm = null;
            if (typeof fn === 'function') {
                fn();
            }
        },
        closeConfirm() {
            this.confirmDialog.open = false;
            this.confirmDialog.onConfirm = null;
        }
    }"
    @keydown.escape.window="if (confirmDialog.open) closeConfirm()"
>
    <x-toaster />

    {{-- SKÆRM-BEKRÆFTELSESDIALOG (ERSTATTER BROWSERENS CONFIRM) --}}
    <template x-if="confirmDialog.open">
        <div class="fixed inset-0 z-[65] bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-4">
            <div
                @click.outside="closeConfirm()"
                class="bg-white w-full max-w-md rounded-3xl p-6 shadow-2xl space-y-4 border border-slate-100 text-slate-900"
            >
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3
                        class="text-base font-bold"
                        :class="confirmDialog.variant === 'danger' ? 'text-rose-600' : 'text-slate-900'"
                        x-text="confirmDialog.title"
                    ></h3>
                    <button
                        type="button"
                        @click="closeConfirm()"
                        class="text-slate-400 hover:text-slate-600 text-sm font-bold cursor-pointer"
                    >
                        ✕
                    </button>
                </div>

                <p class="text-xs text-slate-600 leading-relaxed" x-text="confirmDialog.message"></p>

                <div class="flex justify-end gap-2 pt-2">
                    <button
                        type="button"
                        @click="closeConfirm()"
                        class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold cursor-pointer transition"
                        x-text="confirmDialog.cancelText"
                    ></button>
                    <button
                        type="button"
                        @click="runConfirm()"
                        class="px-4 py-2 text-white rounded-xl text-xs font-bold cursor-pointer transition shadow-xs"
                        :class="confirmDialog.variant === 'danger' ? 'bg-rose-600 hover:bg-rose-700' : 'bg-indigo-600 hover:bg-indigo-500'"
                        x-text="confirmDialog.confirmText"
                    ></button>
                </div>
            </div>
        </div>
    </template>

    {{-- 1. TRÆKBAR SKABELON-BOKS (Erstatning for faner øverst) --}}
    <div
        x-data="{
            open: true,
            dragging: false,
            search: '',
            x: 24,
            y: 120,
            startX: 0,
            startY: 0,
            mouseX: 0,
            mouseY: 0,
            init() {
                const saved = localStorage.getItem('dkg_brev_skabeloner_box_pos');
                if (saved) {
                    try {
                        const pos = JSON.parse(saved);
                        if (typeof pos.x === 'number' && typeof pos.y === 'number') {
                            this.x = Math.max(10, Math.min(window.innerWidth - 330, pos.x));
                            this.y = Math.max(10, Math.min(window.innerHeight - 160, pos.y));
                        }
                    } catch (e) {}
                }
            },
            stopDrag() {
                if (!this.dragging) return;
                this.dragging = false;
                localStorage.setItem('dkg_brev_skabeloner_box_pos', JSON.stringify({ x: this.x, y: this.y }));
            }
        }"
        @mousemove.window="
            if (dragging) {
                x = Math.max(10, Math.min(window.innerWidth - 330, startX + ($event.clientX - mouseX)));
                y = Math.max(10, Math.min(window.innerHeight - 160, startY + ($event.clientY - mouseY)));
            }
        "
        @mouseup.window="stopDrag()"
        :style="`left: ${x}px; top: ${y}px; position: fixed;`"
        class="w-80 bg-white border border-slate-200 rounded-2xl shadow-2xl z-40 overflow-hidden select-none"
    >
        {{-- Trækbar header --}}
        <div
            @mousedown="
                dragging = true;
                mouseX = $event.clientX;
                mouseY = $event.clientY;
                startX = x;
                startY = y;
            "
            class="cursor-grab active:cursor-grabbing bg-slate-900 text-white px-4 py-3 flex items-center justify-between gap-2"
        >
            <div class="flex items-center gap-2 min-w-0">
                <span class="text-slate-400">⠿</span>
                <span class="font-bold text-xs truncate">Brevskabeloner</span>
                <span class="inline-flex items-center justify-center min-w-[22px] h-5 px-1.5 rounded-md bg-indigo-600 text-white text-[11px] font-extrabold">
                    {{ $this->antalSkabeloner }}
                </span>
                @if ($this->antalBeskyttedeSkabeloner > 0)
                    <span
                        title="Beskyttede skabeloner"
                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md bg-slate-800 text-amber-300 text-[10px] font-bold"
                    >
                        🔒 {{ $this->antalBeskyttedeSkabeloner }}
                    </span>
                @endif
            </div>

            <button
                type="button"
                @mousedown.stop
                @click="open = !open"
                class="text-xs font-bold text-slate-400 hover:text-white px-1.5 py-0.5 rounded cursor-pointer"
                title="Fold ud / sammen"
            >
                <span x-text="open ? '–' : '+'"></span>
            </button>
        </div>

        {{-- Indhold --}}
        <div x-show="open" class="p-3 bg-slate-50 space-y-2.5">
            {{-- Aktiv brevtype-indikator --}}
            <div class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-xl bg-indigo-50 border border-indigo-200 text-[11px]">
                <span class="font-bold uppercase tracking-wider text-indigo-400">Aktiv type:</span>
                <span class="font-extrabold text-indigo-700 truncate">
                    {{ $this->aktivBrevTypeNavn ?? 'Ingen kategori' }}
                </span>
            </div>

            {{-- Filter på brevtype --}}
            <div>
                <select
                    id="top-brevtype-sort"
                    wire:model.live="selectedBrevTypeFilter"
                    class="w-full border border-slate-200 rounded-xl px-3 py-1.5 text-xs font-bold text-slate-800 bg-white focus:outline-none focus:border-indigo-500 cursor-pointer"
                >
                    <option value="">Alle brevtyper</option>
                    <option value="none">Uden kategori</option>
                    @foreach ($brevTyperList as $typeItem)
                        <option value="{{ $typeItem['id'] }}">{{ $typeItem['navn'] }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Hurtig søgning i listen --}}
            <div>
                <input
                    type="text"
                    x-model="search"
                    placeholder="Søg i skabeloner..."
                    class="w-full border border-slate-200 rounded-xl px-3 py-1.5 text-xs bg-white text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-indigo-500"
                >
            </div>

            {{-- Vertikal liste over skabeloner --}}
            <div class="max-h-72 overflow-y-auto space-y-1 pr-0.5">
                @forelse ($breveList as $brevItem)
                    @php
                        $isActive = $brevId === $brevItem['id'];
                        $isProtected = !empty($brevItem['beskyttet']);
                        $typeNavn = $brevItem['brev_type']['navn'] ?? null;
                        $searchHaystack = mb_strtolower($brevItem['titel'] . ' ' . ($typeNavn ?? ''));
                    @endphp
                    <button
                        type="button"
                        wire:click="selectBrevTab({{ $brevItem['id'] }})"
                        data-search="{{ $searchHaystack }}"
                        x-show="search === '' || $el.dataset.search.includes(search.toLowerCase())"
                        class="w-full text-left px-3 py-2 rounded-xl text-xs transition cursor-pointer flex items-center justify-between gap-2 border {{ $isActive ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs font-bold' : 'bg-white text-slate-700 border-slate-200/80 hover:border-indigo-300 hover:bg-indigo-50/40 font-semibold' }}"
                    >
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="w-2 h-2 rounded-full shrink-0 {{ $isActive ? 'bg-emerald-300' : 'bg-slate-300' }}"></span>
                            <span class="truncate">{{ $brevItem['titel'] }}</span>
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            @if ($typeNavn)
                                <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded-md {{ $isActive ? 'bg-indigo-500 text-white' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $typeNavn }}
                                </span>
                            @endif
                            @if ($isProtected)
                                <span title="Beskyttet skabelon" class="text-[11px] leading-none">🔒</span>
                            @endif
                        </div>
                    </button>
                @empty
                    <div class="text-xs text-slate-400 italic text-center py-4">
                        Ingen skabeloner matcher filteret.
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="mb-3 flex items-center justify-end">
        <button type="button" wire:click="openBackupModal" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-bold transition cursor-pointer shadow-xs flex items-center gap-1.5">
            🛡️ Import / Eksport
        </button>
    </div>

    {{-- 2. SKABELONINDHOLD --}}
    <div class="bg-white border border-slate-200 rounded-b-2xl rounded-tr-2xl p-6 shadow-sm flex flex-col space-y-4" style="height:100%">

        {{-- AKTIV SKABELON-BJÆLKE + ÆGTE FASTGJORT FLOATING BAR VED SCROLL --}}
        @if ($brevId)
            <div
                x-data="{
                    scrolledDown: false,
                    checkScroll(e) {
                        const winY = window.scrollY || window.pageYOffset || document.documentElement.scrollTop || 0;
                        const targetY = (e && e.target && typeof e.target.scrollTop === 'number') ? e.target.scrollTop : 0;
                        this.scrolledDown = (winY > 180 || targetY > 180);
                    }
                }"
                x-init="checkScroll()"
                @scroll.window="checkScroll($event)"
                @scroll.capture="checkScroll($event)"
            >
                {{-- 1. Bjælke øverst i skabelonen --}}
                <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 bg-slate-900 text-white rounded-xl shadow-md border border-slate-700/80">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-400 shrink-0 animate-pulse"></span>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 shrink-0">
                            Aktiv skabelon:
                        </span>

                        @if ($this->aktivBrevTypeNavn)
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-md bg-indigo-500/30 text-indigo-200 border border-indigo-400/30 shrink-0">
                                {{ $this->aktivBrevTypeNavn }}
                            </span>
                        @endif

                        @if ($beskyttet)
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-md bg-amber-500/20 text-amber-300 border border-amber-400/30 shrink-0">
                                🔒 Beskyttet
                            </span>
                        @endif
                    </div>

                    {{-- SKABELONNAVN, BREVTYPE, OMDØB & GEM --}}
                    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                        <span class="text-sm font-extrabold text-amber-300 bg-slate-800 border border-amber-400/40 px-3 py-1 rounded-lg">
                            📄 {{ $this->aktivBrevTitel }}
                        </span>

                        <select
                            id="skabelon-brevtype"
                            wire:model.live="brevtype_id"
                            aria-label="Brevtype"
                            class="h-[34px] border border-slate-600 rounded-lg px-2.5 text-xs font-bold bg-slate-800 text-white focus:outline-none focus:border-indigo-400 transition cursor-pointer hover:bg-slate-700"
                        >
                            <option value="">— Ingen kategori —</option>
                            @foreach ($brevTyperList as $typeItem)
                                <option value="{{ $typeItem['id'] }}">{{ $typeItem['navn'] }}</option>
                            @endforeach
                        </select>

                        <button
                            type="button"
                            wire:click="openRenameModal"
                            class="text-xs font-bold text-slate-200 hover:text-white bg-slate-800 hover:bg-slate-700 px-3 py-1.5 rounded-lg border border-slate-600 transition cursor-pointer"
                            title="Omdøb denne skabelon"
                        >
                            ✏️ Omdøb
                        </button>

                        <button
                            type="button"
                            wire:click="saveTemplate"
                            class="text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-500 px-3.5 py-1.5 rounded-lg transition cursor-pointer shadow-xs"
                        >
                            💾 Gem
                        </button>
                    </div>
                </div>

                {{-- 2. Ægte fastgjort (fixed) bjælke øverst på skærmen når du scroller ned --}}
                <div
                    x-show="scrolledDown"
                    x-transition.opacity.duration.150ms
                    style="display: none;"
                    class="fixed top-3 left-1/2 -translate-x-1/2 z-50 w-[95%] max-w-5xl flex flex-wrap items-center justify-between gap-3 px-4 py-2.5 bg-slate-950/95 backdrop-blur-md text-white rounded-2xl shadow-2xl border border-slate-700"
                >
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-400 shrink-0 animate-pulse"></span>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 shrink-0">
                            Redigerer:
                        </span>

                        @if ($this->aktivBrevTypeNavn)
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-md bg-indigo-500/30 text-indigo-200 border border-indigo-400/30 shrink-0">
                                {{ $this->aktivBrevTypeNavn }}
                            </span>
                        @endif

                        @if ($beskyttet)
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-md bg-amber-500/20 text-amber-300 border border-amber-400/30 shrink-0">
                                🔒 Låst
                            </span>
                        @endif
                    </div>

                    {{-- SKABELONNAVN, BREVTYPE, OMDØB & GEM --}}
                    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                        <span class="text-xs sm:text-sm font-extrabold text-amber-300 bg-slate-900 border border-amber-400/40 px-3 py-1 rounded-lg max-w-[220px] truncate">
                            📄 {{ $this->aktivBrevTitel }}
                        </span>

                        <select
                            wire:model.live="brevtype_id"
                            aria-label="Brevtype"
                            class="h-[34px] border border-slate-600 rounded-lg px-2.5 text-xs font-bold bg-slate-900 text-white focus:outline-none focus:border-indigo-400 transition cursor-pointer hover:bg-slate-800"
                        >
                            <option value="">— Ingen kategori —</option>
                            @foreach ($brevTyperList as $typeItem)
                                <option value="{{ $typeItem['id'] }}">{{ $typeItem['navn'] }}</option>
                            @endforeach
                        </select>

                        <button
                            type="button"
                            wire:click="openRenameModal"
                            class="text-xs font-bold text-slate-200 hover:text-white bg-slate-800 hover:bg-slate-700 px-3 py-1.5 rounded-lg border border-slate-600 transition cursor-pointer"
                        >
                            ✏️ Omdøb
                        </button>

                        <button
                            type="button"
                            wire:click="saveTemplate"
                            class="text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-500 px-3.5 py-1.5 rounded-lg transition cursor-pointer shadow-xs"
                        >
                            💾 Gem
                        </button>
                    </div>
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
            {{-- Left Margin --}}
            <div>
                <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5" title="Skub indholdet til højre eller venstre">Venstre-margin (px):</label>
                <input type="number" wire:model.live="margin_left" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-slate-50/50 focus:outline-none focus:border-indigo-500 font-bold text-slate-900">
            </div>

            {{-- Right Margin --}}
            <div>
                <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5" title="Juster højre margin">Højre-margin (px):</label>
                <input type="number" wire:model.live="margin_right" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-slate-50/50 focus:outline-none focus:border-indigo-500 font-bold text-slate-900">
            </div>
        </div>

        {{-- CONTAINER 1: FIRMAOPLYSNINGER I BREVHOVED (MED TOGGLE) --}}
        <div x-data="{ open: settingsOpen }" x-effect="open = settingsOpen" class="bg-slate-50/80 border border-slate-200/80 rounded-2xl p-4 space-y-3">
            <div class="flex items-center justify-between">
                <h4 class="text-xs font-bold text-indigo-600 uppercase tracking-wider">Firmaoplysninger i brevhoved</h4>
                <button
                    type="button"
                    @click="open = !open"
                    class="text-[11px] font-bold text-slate-500 hover:text-slate-800 bg-white border border-slate-200 px-2.5 py-1 rounded-lg transition cursor-pointer"
                >
                    <span x-text="open ? 'Skjul sektion' : 'Vis sektion'"></span>
                </button>
            </div>

            <div x-show="open" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 pt-1">
                <div>
                    <label class="block text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Firmanavn</label>
                    <input type="text" wire:model.live="firma_navn" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs bg-white focus:outline-none focus:border-indigo-500 font-semibold text-slate-900">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Adresse</label>
                    <input type="text" wire:model.live="firma_adresse" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs bg-white focus:outline-none focus:border-indigo-500 font-semibold text-slate-900">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Telefon</label>
                    <input type="text" wire:model.live="firma_telefon" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs bg-white focus:outline-none focus:border-indigo-500 font-semibold text-slate-900">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Mail</label>
                    <input type="text" wire:model.live="firma_mail" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs bg-white focus:outline-none focus:border-indigo-500 font-semibold text-slate-900">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Web</label>
                    <input type="text" wire:model.live="firma_web" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs bg-white focus:outline-none focus:border-indigo-500 font-semibold text-slate-900">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">CVR. nr.</label>
                    <input type="text" wire:model.live="firma_cvr" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs bg-white focus:outline-none focus:border-indigo-500 font-semibold text-slate-900">
                </div>
            </div>
        </div>

        {{-- CONTAINER 2: LAYOUTINDSTILLINGER (MED TOGGLE) --}}
        <div x-data="{ open: settingsOpen }" x-effect="open = settingsOpen" class="bg-slate-50/80 border border-slate-200/80 rounded-2xl p-4 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-xs font-bold text-indigo-600 uppercase tracking-wider">Layoutindstillinger</h3>
                <button
                    type="button"
                    @click="open = !open"
                    class="text-[11px] font-bold text-slate-500 hover:text-slate-800 bg-white border border-slate-200 px-2.5 py-1 rounded-lg transition cursor-pointer"
                >
                    <span x-text="open ? 'Skjul sektion' : 'Vis sektion'"></span>
                </button>
            </div>

            <div x-show="open" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                {{-- 1. Navn top-margin --}}
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">Navn top-margin (cm):</label>
                    <input
                        type="text"
                        inputmode="decimal"
                        wire:model.live="navn_top_margin"
                        placeholder="5.45"
                        class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-white focus:outline-none focus:border-indigo-500 font-bold text-slate-900"
                    >
                </div>

                {{-- 2. Dato top-margin --}}
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">Dato top-margin (cm):</label>
                    <input
                        type="text"
                        inputmode="decimal"
                        wire:model.live="dato_margin_top"
                        placeholder="7.57"
                        class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-white focus:outline-none focus:border-indigo-500 font-bold text-slate-900"
                    >
                </div>

                {{-- 3. Emne top-margin --}}
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">Emne top-margin (cm):</label>
                    <input
                        type="text"
                        inputmode="decimal"
                        wire:model.live="emne_top_margin"
                        placeholder="8.91"
                        class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-white focus:outline-none focus:border-indigo-500 font-bold text-slate-900"
                    >
                </div>

                {{-- 4. Body top-margin (afstand under emne i em) --}}
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">Body top-margin (em):</label>
                    <input
                        type="text"
                        inputmode="decimal"
                        wire:model.live="body_margin_top"
                        placeholder="2"
                        class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-white focus:outline-none focus:border-indigo-500 font-bold text-slate-900"
                    >
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">Brevhoved top-margin (cm):</label>
                    <input
                        type="text"
                        inputmode="decimal"
                        wire:model.live="brevhoved_top_margin"
                        placeholder="1.50"
                        class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-white focus:outline-none focus:border-indigo-500 font-bold text-slate-900"
                    >
                </div>

                {{-- Sub-emne top-margin (afstand under emne i cm) --}}
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">
                        Sub-emne afstand fra emne (cm)
                    </label>
                    <input
                        type="number"
                        step="0.05"
                        min="0"
                        max="20"
                        wire:model.live="sub_emne_top_margin"
                        class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-white focus:outline-none focus:border-indigo-500 font-bold text-slate-900"
                    >
                </div>

                {{-- Brevhoved venstre-margin (cm) --}}
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">Brevhoved venstre-margin (cm):</label>
                    <input
                        type="text"
                        inputmode="decimal"
                        wire:model.live="firma_left_margin"
                        placeholder="11.80"
                        class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-white focus:outline-none focus:border-indigo-500 font-bold text-slate-900"
                    >
                </div>

                <div>
                    <button
                        type="button"
                        wire:click="openConfirmModal('nulstil_marginer')"
                        class="bg-rose-50 hover:bg-rose-100 text-rose-600 border border-rose-200 px-4 py-2.5 rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1.5 w-fit whitespace-nowrap"
                    >
                        🔄 Nulstil alle marginer (Globalt)
                    </button>
                </div>
            </div>
        </div>

        {{-- CONTAINER 3: SKRIFTINDSTILLINGER (MED TOGGLE) --}}
        <div x-data="{ open: settingsOpen }" x-effect="open = settingsOpen" class="bg-slate-50/80 border border-slate-200/80 rounded-2xl p-4 space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-xs font-bold text-indigo-600 uppercase tracking-wider">SKRIFTINDSTILLINGER</h3>
                <button
                    type="button"
                    @click="open = !open"
                    class="text-[11px] font-bold text-slate-500 hover:text-slate-800 bg-white border border-slate-200 px-2.5 py-1 rounded-lg transition cursor-pointer"
                >
                    <span x-text="open ? 'Skjul sektion' : 'Vis sektion'"></span>
                </button>
            </div>

            <div x-show="open" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                {{-- Skrifttype --}}
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">Skrifttype:</label>
                    <select wire:model.live="font_family" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-white focus:outline-none focus:border-indigo-500 font-bold text-slate-900 cursor-pointer">
                        <option value="'Century Schoolbook', Georgia, serif">Century Schoolbook</option>
                        <option value="'Times New Roman', Times, serif">Times New Roman</option>
                        <option value="Arial, Helvetica, sans-serif">Arial</option>
                        <option value="Calibri, sans-serif">Calibri</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">
                        Skriftfarve (kun sort-nuancer)
                    </label>
                    <div class="flex items-center gap-2">
                        <select
                            wire:model.live="font_color"
                            class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-xs sm:text-sm bg-white focus:outline-none focus:border-indigo-500 font-bold text-slate-900 cursor-pointer"
                        >
                            @foreach($this->allowedFontColors as $hex => $label)
                                <option value="{{ $hex }}">{{ $label }}</option>
                            @endforeach
                        </select>

                        <span
                            class="inline-flex items-center gap-1.5 px-2.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold shrink-0"
                            style="color: {{ $font_color }};"
                        >
                            <span
                                class="w-3 h-3 rounded-full border border-slate-300 shrink-0"
                                style="background-color: {{ $font_color }};"
                            ></span>
                            <span>Aa</span>
                        </span>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5" title="Afstand mellem linjer (f.eks. 1.2, 1.5, 2.0)">Linjeafstand:</label>
                    <select wire:model.live="linjeafstand" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-slate-50/50 focus:outline-none focus:border-indigo-500 font-bold text-slate-900 cursor-pointer">
                        <option value="1.0">Tæt (1.0)</option>
                        <option value="1.2">Normal (1.2)</option>
                        <option value="1.3">Standard brev (1.3)</option>
                        <option value="1.5">Luftig (1.5)</option>
                        <option value="2.0">Dobbelt (2.0)</option>
                    </select>
                </div>

                {{-- Navn skriftstørrelse --}}
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">Navn skriftstørrelse (pt):</label>
                    <input type="number" step="0.5" wire:model.live="navn_font_size" placeholder="9.5" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-white focus:outline-none focus:border-indigo-500 font-bold text-slate-900">
                </div>

                {{-- Emne skriftstørrelse --}}
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">Emne skriftstørrelse (pt):</label>
                    <input type="number" step="0.5" wire:model.live="emne_font_size" placeholder="10.5" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-white focus:outline-none focus:border-indigo-500 font-bold text-slate-900">
                </div>

                {{-- Body skriftstørrelse --}}
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider mb-1.5">Body skriftstørrelse (pt):</label>
                    <input type="number" step="0.5" wire:model.live="body_font_size" placeholder="9.5" class="w-full border border-slate-200 rounded-xl px-4 py-2.5 text-xs sm:text-sm bg-white focus:outline-none focus:border-indigo-500 font-bold text-slate-900">
                </div>
            </div>
        </div>

        {{-- OVERSKRIFT, BESKYTTET OG BREVHOVED-KNAP --}}
        <div class="flex flex-wrap items-center justify-between gap-3 pb-2 pt-2">
            <label class="block text-xs font-bold text-slate-400 uppercase tracking-wider">Skabelonens layout og indhold:</label>

            <div class="flex flex-wrap items-center gap-3">
                {{-- Beskyttet Checkbox --}}
                <label class="flex items-center gap-2 h-[38px] px-3 bg-slate-50 border border-slate-200 rounded-xl cursor-pointer hover:bg-slate-100 transition shrink-0">
                    <input type="checkbox" wire:model.live="beskyttet" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 w-4 h-4 cursor-pointer">
                    <span class="text-xs font-bold text-slate-700 whitespace-nowrap">🔒 Beskyttet</span>
                </label>

                {{-- Brevhoved Indstillinger (Dropdown) --}}
                <div class="relative shrink-0" x-data="{ openHeaderMenu: false }">
                    <button
                        type="button"
                        @if(!$beskyttet)
                            @click="openHeaderMenu = !openHeaderMenu"
                        @else
                            @click="$dispatch('toast', [{ type: 'warning', message: 'Denne skabelon er beskyttet. Brevhovedet kan ikke ændres.' }])"
                        @endif
                        class="h-[38px] bg-white text-slate-800 border border-slate-200 px-3 rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-2xs {{ $beskyttet ? 'opacity-60 cursor-not-allowed bg-slate-100' : 'hover:bg-slate-100 cursor-pointer' }}"
                    >
                        <span>📄 Brevhoved indstillinger</span>
                        <span class="text-[10px] px-2 py-0.5 rounded-full font-semibold {{ ($filter['skjulalle'] ?? false) ? 'bg-rose-100 text-rose-700' : 'bg-indigo-100 text-indigo-700' }}">
                            {{ $beskyttet ? 'Låst' : (($filter['skjulalle'] ?? false) ? 'Skjult' : 'Aktiv') }}
                        </span>
                    </button>

                    {{-- Dropdown boks (Kun tilgængelig hvis ikke beskyttet) --}}
                    @if(!$beskyttet)
                        <div
                            x-show="openHeaderMenu"
                            @click.outside="openHeaderMenu = false"
                            class="absolute right-0 mt-2 w-64 bg-white border border-slate-200 rounded-xl shadow-xl p-4 z-50 space-y-3 text-xs"
                            style="display: none;"
                        >
                            <div class="font-bold text-slate-700 border-b border-slate-100 pb-2 flex justify-between items-center gap-2">
                                <span>Styr brevhoved visning</span>
                                <label class="flex items-center gap-1.5 cursor-pointer font-medium text-slate-800">
                                    <input
                                        type="checkbox"
                                        wire:model.live="visfirmabrevhoved"
                                        class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 w-3.5 h-3.5"
                                    >
                                    <span>Firmabrevhoved</span>
                                </label>
                            </div>

                            {{-- Master kontrol --}}
                            <div class="space-y-1.5">
                                <label class="flex items-center gap-2 cursor-pointer font-medium text-slate-800">
                                    <input type="checkbox" wire:model.live="filter.visalle" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 w-3.5 h-3.5">
                                    <span>Vis alle felter i top</span>
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer font-medium text-slate-800">
                                    <input type="checkbox" wire:model.live="filter.skjulalle" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500 w-3.5 h-3.5">
                                    <span>Skjul hele brevhovedet</span>
                                </label>
                            </div>

                            <hr class="border-slate-100">

                            {{-- Detaljerede felter --}}
                            <div class="space-y-1.5 text-slate-600">
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" wire:model.live="filter.navn" class="rounded border-slate-300 text-indigo-600 w-3.5 h-3.5">
                                    <span>Vis Navn</span>
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" wire:model.live="filter.adresse" class="rounded border-slate-300 text-indigo-600 w-3.5 h-3.5">
                                    <span>Vis Adresse</span>
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" wire:model.live="filter.dato" class="rounded border-slate-300 text-indigo-600 w-3.5 h-3.5">
                                    <span>Vis Dato</span>
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" wire:model.live="filter.sagsnr" class="rounded border-slate-300 text-indigo-600 w-3.5 h-3.5">
                                    <span>Vis Sagsnr.</span>
                                </label>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" wire:model.live="filter.emne" class="rounded border-slate-300 text-indigo-600 w-3.5 h-3.5">
                                    <span>Vis Emne</span>
                                </label>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @php
            $skjulAlt = $filter['skjulalle'] ?? false;
            $visAlt   = $filter['visalle'] ?? false;

            $visNavn    = $visAlt || (!$skjulAlt && ($filter['navn'] ?? true));
            $visAdresse = $visAlt || (!$skjulAlt && ($filter['adresse'] ?? true));
            $visDato    = $visAlt || (!$skjulAlt && ($filter['dato'] ?? true));
            $visSagsnr  = $visAlt || (!$skjulAlt && ($filter['sagsnr'] ?? true));

            $navnTop      = str_replace(',', '.', ($navn_top_margin ?: 5.45));
            $datoTop      = str_replace(',', '.', ($dato_margin_top ?: 7.57));
            $emneTop      = str_replace(',', '.', ($emne_top_margin ?: 8.91));
            $subEmneTop   = str_replace(',', '.', ($sub_emne_top_margin ?? 0.40));
            $bodyTop      = str_replace(',', '.', ($body_margin_top ?: 2));
            $brevhovedTop = str_replace(',', '.', ($brevhoved_top_margin ?: 1.50));

            $firmaLeft      = str_replace(',', '.', ($brev->firma_left_margin ?? $firma_left_margin ?? 11.80));
            $firmaFontSize  = (float) str_replace(',', '.', ($brev->firma_font_size ?? $firma_font_size ?? 8.5));
            $firmaTitleSize = round($firmaFontSize * 1.55, 1);

            $firmaLeftCm = (float) str_replace(',', '.', ($firmaLeft ?? 11.0));
            $cleanSubEmne = strip_tags($sub_emne ?? '');
        @endphp

        {{-- DYNAMISK TOP-HEADER (Viser præcis de valgte eksempler) --}}
        @if($skjulAlt)
            <div class="w-full text-xs text-slate-400 bg-slate-50 border border-dashed border-slate-300 rounded-t-2xl p-4 text-center italic">
                🚫 Brevhovedet er skjult for denne skabelon
            </div>
        @else
            <div style="position: relative; width: 100%; height: auto; margin: 0; color: {{ $font_color }};" id="brev_preview">
                {{-- 0. Firmabrevhoved --}}
                @if(($brev->visfirmabrevhoved ?? ($visfirmabrevhoved ?? true)))
                    <div
                        x-data="{
                            previewWidth: 0,
                            firmaLeftCm: {{ $firmaLeftCm }},
                            get leftPx() {
                                const pxPerCm = 37.79527559;
                                const a4WidthPx = 21 * pxPerCm;
                                const desiredLeftOnA4Px = this.firmaLeftCm * pxPerCm;

                                if (!this.previewWidth) {
                                    return desiredLeftOnA4Px;
                                }

                                return (desiredLeftOnA4Px / a4WidthPx) * this.previewWidth;
                            }
                        }"
                        x-init="
                            previewWidth = $el.parentElement.clientWidth;
                            const ro = new ResizeObserver(() => {
                                if ($el.parentElement) previewWidth = $el.parentElement.clientWidth;
                            });
                            ro.observe($el.parentElement);
                        "
                        :wire:key="`firma-brevhoved-{{ $brevId ?? 'ny' }}-{{ $brevhovedTop }}-{{ $firmaLeft }}-{{ $firmaFontSize }}`"
                        :style="`
                            position: absolute;
                            top: {{ $brevhovedTop }}cm;
                            left: ${leftPx}px;
                            border-left: 2.5px solid #1e293b;
                            padding-left: 10px;
                            font-family: Arial, Helvetica, sans-serif;
                            line-height: 1.35;
                            box-sizing: border-box;
                        `"
                        class="text-left"
                    >
                        <div
                            style="font-size: {{ $firmaTitleSize }}pt; line-height: 1.15; letter-spacing: -0.01em;"
                            class="font-extrabold uppercase mb-1.5"
                        >
                            {{ $brev->firma_navn ?? ($this->firma_navn ?? 'DANSK KONSULENT GRUPPE A/S') }}
                        </div>

                        <table class="firma-brevhoved-tabel" style="width: auto; border-collapse: collapse !important; border: none !important; font-size: {{ $firmaFontSize }}pt;" cellspacing="0" cellpadding="0">
                            <tr>
                                <td style="font-size: {{ $firmaFontSize }}pt; padding-right: 14px;" class="font-bold uppercase pb-1.5 align-top whitespace-nowrap">ADRESSE:</td>
                                <td style="font-size: {{ $firmaFontSize }}pt;" class="uppercase pb-1.5 align-top">{{ $brev->firma_adresse ?? ($this->firma_adresse ?? 'SCT. HANSGADE 9, 1 SAL, 4100 RINGSTED') }}</td>
                            </tr>
                            <tr>
                                <td style="font-size: {{ $firmaFontSize }}pt; padding-right: 14px;" class="font-bold uppercase align-top whitespace-nowrap">TELEFON:</td>
                                <td style="font-size: {{ $firmaFontSize }}pt;" class="uppercase align-top">{{ $brev->firma_telefon ?? ($this->firma_telefon ?? '+45 22 22 68 94') }}</td>
                            </tr>
                            <tr>
                                <td style="font-size: {{ $firmaFontSize }}pt; padding-right: 14px;" class="font-bold uppercase align-top whitespace-nowrap">MAIL:</td>
                                <td style="font-size: {{ $firmaFontSize }}pt;" class="uppercase align-top">{{ $brev->firma_mail ?? ($this->firma_mail ?? 'DKG@DKG-APS.DK') }}</td>
                            </tr>
                            <tr>
                                <td style="font-size: {{ $firmaFontSize }}pt; padding-right: 14px;" class="font-bold uppercase pb-1.5 align-top whitespace-nowrap">WEB:</td>
                                <td style="font-size: {{ $firmaFontSize }}pt;" class="uppercase pb-1.5 align-top">{{ $brev->firma_web ?? ($this->firma_web ?? 'WWW.DKG-APS.DK') }}</td>
                            </tr>
                            <tr>
                                <td style="font-size: {{ $firmaFontSize }}pt; padding-right: 14px;" class="font-bold uppercase align-top whitespace-nowrap">CVR. NR.:</td>
                                <td style="font-size: {{ $firmaFontSize }}pt;" class="uppercase align-top">{{ $brev->firma_cvr ?? ($this->firma_cvr ?? '21 24 72 86') }}</td>
                            </tr>
                        </table>
                    </div>
                @endif

                {{-- 1. Navn og adresse sektion --}}
                <div style="position: absolute; top: {{ $navnTop }}cm; left: 0; right: 0;">
                    <table class="w-full text-xs sm:text-sm font-sans" style="width: 100%; border-collapse: collapse; border: none;" cellspacing="0" cellpadding="0" border="0">
                        <tr style="border: none;">
                            <td style="width: 50%; vertical-align: top; text-align: left; padding: 0; border: none;">
                                @if($visNavn || $visAdresse)
                                    <div class="space-y-1">
                                        @if($visNavn)
                                            <div class="font-bold text-base">[ Eksempel Navn ]</div>
                                        @endif
                                        @if($visAdresse)
                                            <div>[ Eksempel Adresse ]</div>
                                            <div>[ Postnr By ]</div>
                                        @endif
                                    </div>
                                @else
                                    <span class="opacity-50 italic">[ Modtagerfelt skjult ]</span>
                                @endif
                            </td>
                            <td style="width: 50%; border: none;"></td>
                        </tr>
                    </table>
                </div>

                {{-- 2. Dato og Sagsnr sektion --}}
                <div style="position: absolute; top: {{ $datoTop }}cm; left: 0; right: 0;">
                    <table class="w-full text-xs sm:text-sm font-sans" style="width: 100%; border-collapse: collapse; border: none;" cellspacing="0" cellpadding="0" border="0">
                        <tr style="border: none;">
                            <td style="width: 50%; border: none;"></td>
                            <td style="width: 50%; vertical-align: top; text-align: right; padding: 0; border: none;">
                                @if($visDato || $visSagsnr)
                                    <div class="space-y-1 font-medium" style="line-height: 1.4;">
                                        @if($visDato)
                                            <div><strong>Dato:</strong> {{ $sag->dato ?? date('d.m.Y') }}</div>
                                        @endif
                                        @if($visSagsnr)
                                            <div><strong>Sags nr.:</strong> {{ $sag->sagsnr ?? '123456' }}</div>
                                        @endif
                                    </div>
                                @else
                                    <span class="opacity-50 italic">[ Dato/Sagsnr skjult ]</span>
                                @endif
                            </td>
                        </tr>
                    </table>
                </div>

                {{-- 3. EMNE OG SUB-EMNE I NATURLIGT FLOW --}}
                <div style="position: relative; margin-top: {{ $emneTop }}cm;" class="flex flex-col pb-4">

                    {{-- EMNE: Klik eller træk felt ind for at redigere --}}
                    <div
                        x-data="{
                            editingEmne: false,
                            dragOverEmne: false,
                            insertTokenIntoEmne(e) {
                                e.preventDefault();
                                e.stopPropagation();
                                this.dragOverEmne = false;
                                const token = e.dataTransfer.getData('text/plain');
                                if (!token) return;

                                this.editingEmne = true;
                                this.$nextTick(() => {
                                    const input = this.$refs.emneInput;
                                    if (!input) return;

                                    const start = input.selectionStart ?? input.value.length;
                                    const end = input.selectionEnd ?? input.value.length;
                                    const nextVal = input.value.slice(0, start) + token + input.value.slice(end);

                                    input.value = nextVal;
                                    input.focus();
                                    input.setSelectionRange(start + token.length, start + token.length);
                                    $wire.set('emne', nextVal);
                                });
                            }
                        }"
                        @dragenter.prevent="dragOverEmne = true; editingEmne = true; $nextTick(() => $refs.emneInput?.focus())"
                        @dragover.prevent="dragOverEmne = true"
                        @dragleave="if (!$el.contains($event.relatedTarget)) dragOverEmne = false"
                        :class="dragOverEmne ? 'border-b-2 border-indigo-500 bg-indigo-50/40 pb-2 transition-colors' : 'border-b border-slate-100 pb-2 transition-colors'"
                    >
                        <div
                            x-show="!editingEmne"
                            @click="editingEmne = true; $nextTick(() => $refs.emneInput?.focus())"
                            title="Klik for at redigere emne eller træk et felt hertil"
                            class="font-bold cursor-pointer hover:bg-indigo-50/50 rounded-lg px-1.5 py-0.5 -mx-1.5 transition"
                            style="font-size: {{ $emne_font_size ?? 10.5 }}pt; color: {{ $font_color }};"
                        >
                            @if(filled($emne))
                                {{ $emne }}
                            @else
                                <span class="text-slate-400 italic font-normal text-xs">[ Klik for at tilføje emne eller træk et felt ind... ]</span>
                            @endif
                        </div>

                        <div x-show="editingEmne" x-cloak class="pt-1">
                            <input
                                x-ref="emneInput"
                                type="text"
                                wire:model.live.debounce.300ms="emne"
                                @dragover.prevent="dragOverEmne = true"
                                @drop.prevent.stop="insertTokenIntoEmne($event)"
                                @blur="editingEmne = false; dragOverEmne = false"
                                @keydown.enter.prevent="editingEmne = false"
                                @keydown.escape="editingEmne = false"
                                placeholder="Skriv emne eller slip et felt..."
                                :class="dragOverEmne ? 'border-indigo-500 bg-indigo-50/20' : 'border-indigo-300 bg-white'"
                                class="w-full border rounded-xl px-3.5 py-2 text-xs sm:text-sm focus:outline-none focus:border-indigo-500 font-bold text-slate-900 shadow-xs transition"
                            >
                        </div>
                    </div>

                    {{-- SUB-EMNE: Klik eller træk felt ind for at redigere (ren tekst uden HTML) --}}
                    <div
                        x-data="{
                            editingSubEmne: false,
                            dragOverSubEmne: false,
                            insertTokenIntoSubEmne(e) {
                                e.preventDefault();
                                e.stopPropagation();
                                this.dragOverSubEmne = false;
                                const rawToken = e.dataTransfer.getData('text/plain');
                                if (!rawToken) return;

                                const token = rawToken.replace(/<[^>]*>?/gm, '');
                                this.editingSubEmne = true;
                                this.$nextTick(() => {
                                    const input = this.$refs.subEmneInput;
                                    if (!input) return;

                                    const start = input.selectionStart ?? input.value.length;
                                    const end = input.selectionEnd ?? input.value.length;
                                    const nextVal = (input.value.slice(0, start) + token + input.value.slice(end)).replace(/<[^>]*>?/gm, '');

                                    input.value = nextVal;
                                    input.focus();
                                    input.setSelectionRange(start + token.length, start + token.length);
                                    $wire.set('sub_emne', nextVal);
                                });
                            }
                        }"
                        @dragenter.prevent="dragOverSubEmne = true; editingSubEmne = true; $nextTick(() => $refs.subEmneInput?.focus())"
                        @dragover.prevent="dragOverSubEmne = true"
                        @dragleave="if (!$el.contains($event.relatedTarget)) dragOverSubEmne = false"
                        style="margin-top: {{ $subEmneTop }}cm;"
                        :class="dragOverSubEmne ? 'border-b-2 border-indigo-500 bg-indigo-50/40 pb-2 transition-colors' : 'border-b border-slate-100 pb-2 transition-colors'"
                    >
                        <div
                            x-show="!editingSubEmne"
                            @click="editingSubEmne = true; $nextTick(() => $refs.subEmneInput?.focus())"
                            title="Klik for at redigere sub-emne eller træk et felt hertil"
                            class="font-bold cursor-pointer hover:bg-indigo-50/50 rounded-lg px-1.5 py-0.5 -mx-1.5 transition"
                            style="font-size: {{ $emne_font_size ?? 10.5 }}pt; color: {{ $font_color }};"
                        >
                            @if(filled($cleanSubEmne))
                                {{ $cleanSubEmne }}
                            @else
                                <span class="text-slate-400 italic font-normal text-xs">[ Klik for at tilføje sub-emne eller træk et felt ind... ]</span>
                            @endif
                        </div>

                        <div x-show="editingSubEmne" x-cloak class="pt-1">
                            <input
                                x-ref="subEmneInput"
                                type="text"
                                wire:model.live.debounce.300ms="sub_emne"
                                @input="$event.target.value = $event.target.value.replace(/<[^>]*>?/gm, '')"
                                @dragover.prevent="dragOverSubEmne = true"
                                @drop.prevent.stop="insertTokenIntoSubEmne($event)"
                                @blur="editingSubEmne = false; dragOverSubEmne = false"
                                @keydown.enter.prevent="editingSubEmne = false"
                                @keydown.escape="editingSubEmne = false"
                                placeholder="Kort underoverskrift til emnet eller slip et felt..."
                                :class="dragOverSubEmne ? 'border-indigo-500 bg-indigo-50/20' : 'border-indigo-300 bg-white'"
                                class="w-full border rounded-xl px-3.5 py-2 text-xs sm:text-sm focus:outline-none focus:border-indigo-500 font-bold text-slate-900 shadow-xs transition"
                            >
                        </div>
                    </div>

                </div> {{-- Lukker 3. EMNE OG SUB-EMNE I NATURLIGT FLOW --}}

            </div> {{-- Lukker #brev_preview --}}

            {{-- 4. BREVTEKST (WYSIWYG) --}}
            <div style="margin-top: {{ $bodyTop }}em;" class="w-full">
                <x-wysiwyg-editor
                    wire:key="editor-{{ $brevId }}-{{ $beskyttet ? 'prot' : 'unprot' }}-{{ $font_color }}"
                    wireModel="tekst"
                    :value="$tekst"
                    :navnTopMargin="$navn_top_margin"
                    :datoMarginTop="$dato_margin_top"
                    :emneTopMargin="$emne_top_margin"
                    :bodyMarginTop="0"
                    :navnFontSize="$navn_font_size"
                    :emneFontSize="$emne_font_size"
                    :bodyFontSize="$body_font_size"
                    :fontFamily="$font_family"
                    :fontColor="$font_color"
                    :marginLeft="$margin_left"
                    :marginRight="$margin_right"
                    :linjeafstand="$linjeafstand"
                    :beskyttet="$beskyttet"
                    height="420px"
                />
            </div>
        @endif
    </div> {{-- Lukker 2. SKABELONINDHOLD --}}

    {{-- 3. BUND MED ALLE KNAPPER --}}
    <div class="mt-4 bg-slate-900 border border-slate-800 rounded-2xl p-4 shadow-xl flex flex-wrap items-center justify-between gap-4 text-white">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-bold text-slate-400 uppercase tracking-wider mr-2">Handlinger:</span>
            @if ($brevId)
                <button type="button" wire:click="openRenameModal" class="px-3.5 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1.5 border border-slate-700">
                    ✏️ Omdøb
                </button>
                <button type="button" wire:click="confirmDeleteBrev({{ $brevId }})" class="px-3.5 py-2 bg-rose-950/60 hover:bg-rose-900/80 text-rose-300 rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1.5 border border-rose-900/50">
                    🗑️ Slet
                </button>
            @endif
            <button type="button" wire:click="openBrevTyperModal" class="px-3.5 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1.5 border border-slate-700">
                🏷️ Brevtyper
            </button>
            <button type="button" wire:click="openCreateModal" class="px-3.5 py-2 bg-emerald-700 hover:bg-emerald-600 text-white rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1.5 shadow-sm">
                <span>+</span> Opret ny skabelon
            </button>
        </div>

        <div>
            <button type="button" wire:click="saveTemplate" class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-bold transition cursor-pointer shadow-lg flex items-center gap-2">
                💾 Gem skabelon
            </button>
        </div>
    </div>

    {{-- 4. TRÆKBAR BOKS MED FELTER --}}
    <div
        x-data="{
            open: true,
            dragging: false,
            x: window.innerWidth - 320,
            y: 120,
            startX: 0,
            startY: 0,
            mouseX: 0,
            mouseY: 0,
            init() {
                if (this.x > window.innerWidth - 320) this.x = window.innerWidth - 320;
            }
        }"
        @mousemove.window="
            if (dragging) {
                x = Math.max(10, Math.min(window.innerWidth - 300, startX + ($event.clientX - mouseX)));
                y = Math.max(10, Math.min(window.innerHeight - 200, startY + ($event.clientY - mouseY)));
            }
        "
        @mouseup.window="dragging = false"
        :style="`left: ${x}px; top: ${y}px; position: fixed;`"
        class="w-72 bg-white border border-slate-200 rounded-2xl shadow-2xl z-40 overflow-hidden select-none"
    >
        <div
            @mousedown="
                dragging = true;
                mouseX = $event.clientX;
                mouseY = $event.clientY;
                startX = x;
                startY = y;
            "
            class="cursor-grab active:cursor-grabbing bg-slate-900 text-white px-4 py-3 flex justify-between items-center"
        >
            <span class="font-bold text-xs flex items-center gap-1.5">
                <span>⠿</span> Tilgængelige felter
            </span>
            <button type="button" @click="open = !open" class="text-xs text-slate-400 hover:text-white cursor-pointer"><span x-text="open ? '–' : '+'"></span></button>
        </div>

        <div x-show="open" class="p-3 max-h-80 overflow-y-auto bg-slate-50 space-y-2">
            <p class="text-[10px] text-slate-400 font-medium px-1">Træk felterne ind i editoren:</p>
            <div class="flex flex-wrap gap-1.5">
                @foreach ($this->validTokens as $token)
                    <div draggable="true" @dragstart="$event.dataTransfer.setData('text/plain', '{{ '{'.$token.'}' }}')" class="px-2.5 py-1 rounded-lg cursor-grab text-xs font-mono font-bold bg-indigo-50 border border-indigo-100 text-indigo-700 hover:bg-indigo-600 hover:text-white transition shadow-2xs">
                        {{ '{'.$token.'}' }}
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- MODALER (Opret, Omdøb, Slet) --}}
    @if($showCreateModal)
        <div class="fixed inset-0 z-[70] bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-4">
            <div wire:click.away="closeCreateModal" class="bg-white w-full max-w-md rounded-3xl p-6 shadow-2xl space-y-4 border border-slate-100">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-base font-bold text-slate-900">Opret ny brevskabelon</h3>
                    <button type="button" wire:click="closeCreateModal" class="text-slate-400 hover:text-slate-600 text-sm font-bold cursor-pointer">✕</button>
                </div>
                <div class="space-y-3">
                    <label class="block text-xs font-bold text-slate-700">Skabelontitel</label>
                    <input type="text" wire:model.blur="newBrevTitle" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs bg-slate-50 focus:outline-none focus:border-indigo-500 font-bold text-slate-900" placeholder="F.eks. Rykker 1...">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="closeCreateModal" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold cursor-pointer">Annuller</button>
                    <button type="button" wire:click="createNewBrev" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold cursor-pointer">Opret</button>
                </div>
            </div>
        </div>
    @endif

    @if($showRenameModal)
        <div class="fixed inset-0 z-[70] bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-4">
            <div wire:click.away="closeRenameModal" class="bg-white w-full max-w-md rounded-3xl p-6 shadow-2xl space-y-4 border border-slate-100">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-base font-bold text-slate-900">Omdøb skabelon</h3>
                    <button type="button" wire:click="closeRenameModal" class="text-slate-400 hover:text-slate-600 text-sm font-bold cursor-pointer">✕</button>
                </div>
                <div class="space-y-3">
                    <label class="block text-xs font-bold text-slate-700">Ny titel</label>
                    <input type="text" wire:model.blur="editTitle" class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs bg-slate-50 focus:outline-none focus:border-indigo-500 font-bold text-slate-900">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="closeRenameModal" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold cursor-pointer">Annuller</button>
                    <button type="button" wire:click="updateBrevTitle" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold cursor-pointer">Gem navn</button>
                </div>
            </div>
        </div>
    @endif

    @if($showDeleteBrevModal)
        <div class="fixed inset-0 z-[70] bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-4">
            <div wire:click.away="cancelDeleteBrev" class="bg-white w-full max-w-md rounded-3xl p-6 shadow-2xl space-y-4 border border-slate-100">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-base font-bold text-rose-600">Slet skabelon</h3>
                    <button type="button" wire:click="cancelDeleteBrev" class="text-slate-400 hover:text-slate-600 text-sm font-bold cursor-pointer">✕</button>
                </div>
                <p class="text-xs text-slate-600 leading-relaxed">
                    Er du sikker på, at du vil slette skabelonen <strong class="text-slate-900">{{ $brevToDeleteTitle }}</strong>? Denne handling kan ikke angres.
                </p>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="cancelDeleteBrev" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold cursor-pointer">Annuller</button>
                    <button type="button" wire:click="executeDeleteBrev" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold cursor-pointer">Slet permanent</button>
                </div>
            </div>
        </div>
    @endif

    @if($showBackupModal)
        <div class="fixed inset-0 z-[80] bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-4">
            <div wire:click.away="closeBackupModal" class="bg-white w-full max-w-lg rounded-3xl p-6 shadow-2xl space-y-5 border border-slate-100 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">🛡️ Breve Backup: Export & Import</h3>
                        <p class="text-[11px] text-slate-500">Gem og gendan brevskabeloner direkte på serverens Storage.</p>
                    </div>
                    <button type="button" wire:click="closeBackupModal" class="text-slate-400 hover:text-slate-600 text-sm font-bold cursor-pointer">✕</button>
                </div>

                {{-- 1. STORAGE EXPORT --}}
                <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-3">
                    <div class="text-xs font-bold text-slate-700 uppercase tracking-wider">1. Storage Export (Gem på server)</div>

                    <div class="space-y-2 text-xs text-slate-700">
                        <label class="flex items-center justify-between p-2.5 rounded-xl bg-white border border-slate-200 cursor-pointer hover:border-indigo-300 transition">
                            <span class="flex items-center gap-2">
                                <input type="radio" wire:model.live="exportScope" value="all" class="text-indigo-600 focus:ring-indigo-500">
                                <span>Eksporter <strong>alle breve</strong></span>
                            </span>
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-700">
                                {{ $this->antalAlleBreve }} stk.
                            </span>
                        </label>

                        <label class="flex items-center justify-between p-2.5 rounded-xl bg-white border border-slate-200 cursor-pointer hover:border-indigo-300 transition">
                            <span class="flex items-center gap-2">
                                <input type="radio" wire:model.live="exportScope" value="protected" class="text-indigo-600 focus:ring-indigo-500">
                                <span>Eksporter <strong>kun beskyttede breve</strong> 🔒</span>
                            </span>
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">
                                {{ $this->antalBeskyttedeBreve }} stk.
                            </span>
                        </label>
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="button"
                            wire:click="openConfirmModal('export_storage')"
                            class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-bold transition cursor-pointer shadow-xs flex items-center gap-1.5"
                        >
                            💾 Eksporter breve
                        </button>
                    </div>

                    {{-- Enkelt brevskabelon inde i eksport-boksen --}}
                    <div class="pt-3 mt-3 border-t border-slate-200 space-y-2.5">
                        <div class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                            Eller eksporter én enkelt skabelon
                        </div>

                        <div class="flex flex-col sm:flex-row gap-2">
                            <select
                                wire:model.live="exportSingleBrevId"
                                class="flex-1 border border-slate-200 rounded-xl px-3 py-2 text-xs bg-white focus:outline-none focus:border-indigo-500 font-semibold text-slate-900"
                            >
                                <option value="">— Vælg brevskabelon —</option>
                                @foreach ($breveList as $brevItem)
                                    <option value="{{ $brevItem['id'] }}">
                                        {{ $brevItem['titel'] }}{{ !empty($brevItem['beskyttet']) ? ' 🔒' : '' }}
                                    </option>
                                @endforeach
                            </select>

                            <button
                                type="button"
                                wire:click="openConfirmModal('export_single_brev')"
                                class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white rounded-xl text-xs font-bold transition cursor-pointer shadow-xs flex items-center justify-center gap-1.5 shrink-0"
                            >
                                📄 Eksporter valgt
                            </button>
                        </div>
                    </div>
                </div>

                {{-- 2. STORAGE IMPORT --}}
                <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <div class="text-xs font-bold text-slate-700 uppercase tracking-wider">2. Gendan fra server</div>
                        <button
                            type="button"
                            wire:click="loadServerBackups"
                            class="text-[11px] font-bold text-indigo-600 hover:text-indigo-800 cursor-pointer"
                        >
                            🔄 Opdater
                        </button>
                    </div>

                    @if(!empty($serverBackups))
                        <select
                            wire:model.live="selectedStorageBackup"
                            class="w-full border border-slate-200 rounded-xl px-3 py-2 text-xs bg-white focus:outline-none focus:border-indigo-500 font-semibold text-slate-900"
                        >
                            @foreach ($serverBackups as $backup)
                                <option value="{{ $backup['filename'] }}">
                                    {{ $backup['filename'] }} ({{ $backup['last_modified'] }} · {{ $backup['size_kb'] }} KB)
                                </option>
                            @endforeach
                        </select>

                        @if(!empty($availableBackupBreve))
                            <div class="pt-3 mt-3 border-t border-slate-200 space-y-2">
                                <div class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                    Eller importer kun én skabelon fra valgt fil
                                </div>

                                <div class="flex flex-col sm:flex-row gap-2">
                                    <select
                                        wire:model.live="selectedSingleImportTitel"
                                        class="flex-1 border border-slate-200 rounded-xl px-3 py-2 text-xs bg-white focus:outline-none focus:border-indigo-500 font-semibold text-slate-900"
                                    >
                                        @foreach ($availableBackupBreve as $titelOption)
                                            <option value="{{ $titelOption }}">{{ $titelOption }}</option>
                                        @endforeach
                                    </select>

                                    <button
                                        type="button"
                                        wire:click="openConfirmModal('import_single_brev_storage')"
                                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-bold transition cursor-pointer shadow-xs flex items-center justify-center gap-1.5 shrink-0"
                                    >
                                        📄 Importer valgt
                                    </button>
                                </div>
                            </div>
                        @endif

                        <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                            <input type="checkbox" wire:model.live="overwriteOnStorageImport" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            <span>Overskriv eksisterende skabeloner med samme titel</span>
                        </label>

                        <div class="flex justify-end gap-2 pt-1">
                            <button
                                type="button"
                                wire:click="closeBackupModal"
                                class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-xl text-xs font-bold cursor-pointer"
                            >
                                Luk
                            </button>
                            <button
                                type="button"
                                wire:click="openConfirmModal('import_storage')"
                                class="px-4 py-2 bg-emerald-700 hover:bg-emerald-600 text-white rounded-xl text-xs font-bold transition cursor-pointer shadow-xs flex items-center gap-1.5"
                            >
                                ⬆️ Importer fra Storage
                            </button>
                        </div>
                    @else
                        <div class="text-xs text-slate-400 italic py-3 text-center">
                            Ingen Storage-backups fundet endnu. Klik "Eksporter breve" for at oprette den første.
                        </div>
                        <div class="flex justify-end">
                            <button
                                type="button"
                                wire:click="closeBackupModal"
                                class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-xl text-xs font-bold cursor-pointer"
                            >
                                Luk
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- ADMIN-MODAL: BREVTYPER --}}
    @if($showBrevTyperModal)
        <div class="fixed inset-0 z-[70] bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-4">
            <div wire:click.away="closeBrevTyperModal" class="bg-white w-full max-w-lg rounded-3xl p-6 shadow-2xl space-y-5 border border-slate-100">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">🏷️ Administration af brevtyper</h3>
                        <p class="text-[11px] text-slate-500">Opret nye kategorier (f.eks. Fuldmagt, Kontrakttype) eller omdøb eksisterende.</p>
                    </div>
                    <button type="button" wire:click="closeBrevTyperModal" class="text-slate-400 hover:text-slate-600 text-sm font-bold cursor-pointer">✕</button>
                </div>

                {{-- OPRET NY BREVTYPE --}}
                <form wire:submit.prevent="createBrevType" class="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-2.5">
                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Ny brevtype</label>
                    <div class="flex items-center gap-2">
                        <input
                            type="text"
                            wire:model="newBrevTypeName"
                            placeholder="F.eks. Fuldmagt, Kontrakttype, Rykker..."
                            class="flex-1 border border-slate-200 rounded-xl px-3.5 py-2 text-xs bg-white focus:outline-none focus:border-indigo-500 font-semibold text-slate-900"
                        >
                        <button
                            type="submit"
                            class="px-4 py-2 bg-emerald-700 hover:bg-emerald-600 text-white rounded-xl text-xs font-bold transition cursor-pointer shrink-0"
                        >
                            + Opret
                        </button>
                    </div>
                </form>

                {{-- LISTE OVER EKSISTERENDE BREVTYPER --}}
                <div class="space-y-2 max-h-72 overflow-y-auto pr-1">
                    <div class="text-xs font-bold text-slate-400 uppercase tracking-wider">Eksisterende brevtyper</div>

                    @forelse ($brevTyperList as $typeItem)
                        <div class="flex items-center justify-between gap-2 p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                            @if ($editingBrevTypeId === $typeItem['id'])
                                <div class="flex items-center gap-2 flex-1">
                                    <input
                                        type="text"
                                        wire:model="editingBrevTypeName"
                                        wire:keydown.enter="renameBrevType"
                                        wire:keydown.escape="cancelEditBrevType"
                                        class="flex-1 border border-indigo-300 rounded-lg px-2.5 py-1.5 text-xs bg-white focus:outline-none focus:border-indigo-500 font-bold text-slate-900"
                                    >
                                    <button
                                        type="button"
                                        wire:click="renameBrevType"
                                        class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-500 text-white rounded-lg text-[11px] font-bold cursor-pointer"
                                    >
                                        Gem
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="cancelEditBrevType"
                                        class="px-2.5 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-lg text-[11px] font-bold cursor-pointer"
                                    >
                                        Annuller
                                    </button>
                                </div>
                            @else
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="font-bold text-slate-800 truncate">{{ $typeItem['navn'] }}</span>
                                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-white border border-slate-200 text-slate-500 shrink-0">
                                        {{ $typeItem['breve_count'] ?? 0 }} breve
                                    </span>
                                </div>

                                <button
                                    type="button"
                                    wire:click="startEditBrevType({{ $typeItem['id'] }})"
                                    class="px-3 py-1.5 bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 rounded-lg text-[11px] font-bold transition cursor-pointer shrink-0"
                                >
                                    ✏️ Omdøb
                                </button>
                            @endif
                        </div>
                    @empty
                        <div class="text-xs text-slate-400 italic py-4 text-center">
                            Der er endnu ikke oprettet nogen brevtyper i databasen.
                        </div>
                    @endforelse
                </div>

                <div class="flex justify-end pt-2 border-t border-slate-100">
                    <button
                        type="button"
                        wire:click="closeBrevTyperModal"
                        class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 rounded-xl text-xs font-bold cursor-pointer"
                    >
                        Luk
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if($showConfirmModal)
        <div class="fixed inset-0 z-[90] flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
            <div class="bg-white rounded-3xl shadow-2xl w-full max-w-md p-6 relative border border-slate-100 space-y-4 text-slate-900">
                <button
                    type="button"
                    wire:click="cancelConfirmModal"
                    class="absolute top-4 right-4 text-slate-400 hover:text-slate-600 transition cursor-pointer"
                >
                    ×
                </button>

                <h3 class="text-lg font-bold {{ $confirmVariant === 'danger' ? 'text-rose-600' : 'text-slate-900' }}">
                    {{ $confirmTitle }}
                </h3>

                <p class="text-xs text-slate-600 leading-relaxed">
                    {{ $confirmMessage }}
                </p>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button
                        type="button"
                        wire:click="cancelConfirmModal"
                        class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl transition cursor-pointer"
                    >
                        Annuller
                    </button>
                    <button
                        type="button"
                        wire:click="executeConfirmModal"
                        class="px-4 py-2 text-xs font-semibold text-white rounded-xl shadow-xs transition cursor-pointer {{ $confirmVariant === 'danger' ? 'bg-rose-600 hover:bg-rose-700' : 'bg-indigo-600 hover:bg-indigo-500' }}"
                    >
                        {{ $confirmButtonText }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>