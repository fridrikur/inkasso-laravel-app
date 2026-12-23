<div class="space-y-4" wire:key="sag-tabs-root-{{ $sag?->id }}">
    {{-- Fane-bjælke --}}
    <div class="flex flex-wrap gap-2 border-b pb-3">
        <button
            type="button"
            wire:click="selectTab('stamdata')"
            wire:loading.attr="disabled"
            class="px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer select-none
                {{ $activeTab === 'stamdata' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
        >
            <span>📂 Sagsstamme</span>
        </button>

        <button
            type="button"
            wire:click="selectTab('klientinformation')"
            wire:loading.attr="disabled"
            class="px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer select-none
                {{ $activeTab === 'klientinformation' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
        >
            <span>💬 Klientinformation</span>
            @if(($unreadKlientinfo ?? 0) > 0)
                <span class="bg-rose-500 text-white text-[10px] font-extrabold px-1.5 py-0.5 rounded-full">
                    +{{ $unreadKlientinfo }}
                </span>
            @endif
        </button>

        <button
            type="button"
            wire:click="selectTab('bogholderi')"
            wire:loading.attr="disabled"
            class="px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer select-none
                {{ $activeTab === 'bogholderi' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
        >
            <span>🧾 Bogholderi</span>
            @if(($unreadBogholderi ?? 0) > 0)
                <span class="bg-rose-500 text-white text-[10px] font-extrabold px-1.5 py-0.5 rounded-full">
                    +{{ $unreadBogholderi }}
                </span>
            @endif
        </button>

        <button
            type="button"
            wire:click="selectTab('historik')"
            wire:loading.attr="disabled"
            class="px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer select-none
                {{ $activeTab === 'historik' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
        >
            <span>📜 Historik</span>
            @if(($unreadHistorik ?? 0) > 0)
                <span class="bg-rose-500 text-white text-[10px] font-extrabold px-1.5 py-0.5 rounded-full">
                    +{{ $unreadHistorik }}
                </span>
            @endif
        </button>
    </div>

    {{-- Cachede fane-paneler (mountes første gang de vælges, bevares indtil side-reload) --}}
    @if($sag)
        @if(!empty($loadedTabs['stamdata']))
            <div wire:key="sag-panel-{{ $sag->id }}-stamdata" class="{{ $activeTab === 'stamdata' ? '' : 'hidden' }}">
                {{-- Skift til den faktiske komponent/partial i dit projekt, f.eks. sager.sag-editor --}}
                <livewire:sager.sag-editor :sag="$sag" :key="'sag-editor-' . $sag->id" />
            </div>
        @endif

        @if(!empty($loadedTabs['klientinformation']))
            <div wire:key="sag-panel-{{ $sag->id }}-klientinformation" class="{{ $activeTab === 'klientinformation' ? '' : 'hidden' }}">
                <livewire:sager.klientinformation :sag="$sag" :key="'klientinfo-' . $sag->id" />
            </div>
        @endif

        @if(!empty($loadedTabs['bogholderi']))
            <div wire:key="sag-panel-{{ $sag->id }}-bogholderi" class="{{ $activeTab === 'bogholderi' ? '' : 'hidden' }}">
                <livewire:sager.bogholderi :sag="$sag" :key="'bogholderi-' . $sag->id" />
            </div>
        @endif

        @if(!empty($loadedTabs['historik']))
            <div wire:key="sag-panel-{{ $sag->id }}-historik" class="{{ $activeTab === 'historik' ? '' : 'hidden' }}">
                <livewire:sager.historik :sag="$sag" :key="'historik-' . $sag->id" />
            </div>
        @endif
    @endif
</div>