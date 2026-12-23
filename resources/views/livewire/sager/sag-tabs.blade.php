<div class="bg-white rounded-2xl border border-slate-200 p-2 shadow-sm flex flex-wrap justify-between items-center gap-4">
    <nav class="flex flex-wrap gap-1 items-center" wire:loading.class="opacity-75 pointer-events-none">
        
<div class="space-y-4" wire:key="sag-tabs-root-{{ $sag?->id }}">
    {{-- Fane-bjælke --}}
    <div class="flex flex-wrap gap-2 border-b pb-3">
        <button
            type="button"
            wire:click="selectTab('stamdata')"
            class="px-3.5 py-2 rounded-xl text-xs font-bold cursor-pointer {{ $activeTab === 'stamdata' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700' }}"
        >
            Stamdata
        </button>

        <button
            type="button"
            wire:click="selectTab('historik')"
            class="px-3.5 py-2 rounded-xl text-xs font-bold cursor-pointer flex items-center gap-2 {{ $activeTab === 'historik' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700' }}"
        >
            <span>📜 Historik</span>
            @if($unreadHistorik > 0)
                <span class="bg-rose-500 text-white text-[10px] font-extrabold px-1.5 py-0.5 rounded-full">
                    +{{ $unreadHistorik }}
                </span>
            @endif
        </button>
    </div>

    {{-- Cachede faner: mountes først når de klikkes, men bliver liggende i DOM'en --}}
    @if(!empty($loadedTabs['stamdata']))
        <div wire:key="sag-panel-{{ $sag->id }}-stamdata" class="{{ $activeTab === 'stamdata' ? '' : 'hidden' }}">
            <livewire:sager.sag-stamme :sag="$sag" :key="'stamme-' . $sag->id" />
        </div>
    @endif

    @if(!empty($loadedTabs['historik']))
        <div wire:key="sag-panel-{{ $sag->id }}-historik" class="{{ $activeTab === 'historik' ? '' : 'hidden' }}">
            <livewire:sager.historik :sag="$sag" :key="'historik-' . $sag->id" />
        </div>
    @endif
</div>

        {{-- 6. DOKUMENTER --}}
        @php
            $docCount = $sag ? $sag->dokumenter()->count() : 0;
        @endphp
        <button
            type="button"
            wire:click="selectTab('dokumenter')"
            wire:loading.attr="disabled"
            class="px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer select-none
                {{ $activeTab === 'dokumenter' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
        >
            <span>📁 Dokumenter</span>
            @if($docCount > 0)
                <span class="inline-flex items-center gap-1 {{ $activeTab === 'dokumenter' ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-800' }} text-[10px] font-extrabold px-2 py-0.5 rounded-full">
                    <span>📄</span>
                    <span>{{ $docCount }}</span>
                </span>
            @endif
        </button>

    </nav>

    {{-- HØJRE SIDE: Handlingsknapper --}}
    <div class="flex items-center gap-2">
        @if($activeTab === 'dokumenter' && $docCount > 0)
            <a href="{{ route('sager.dokumenter.downloadAll', $sag) }}"
               class="px-3.5 py-2 bg-slate-800 text-white rounded-xl text-xs font-semibold hover:bg-slate-700 transition flex items-center gap-2 shadow-sm">
                <span>⬇ Download alt (.zip)</span>
            </a>
        @endif

        @if($sag && $sag->exists)
            <a href="{{ route('sager.print', $sag) }}" 
               target="_blank"
               class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-semibold transition flex items-center gap-1.5 shadow-sm">
                <span>🖨️</span> Udskriv
            </a>
        @endif
    </div>
</div>