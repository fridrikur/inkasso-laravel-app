<div class="space-y-4" wire:key="sag-tabs-root-{{ $sag?->id }}">
    {{-- Fane-bjælke --}}
    <div class="flex flex-wrap gap-2 border-b pb-3">
        <button
            type="button"
            wire:click="selectTab('stamdata')"
            class="px-3.5 py-2 rounded-xl text-xs font-bold cursor-pointer {{ $activeTab === 'stamdata' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700' }}"
        >
            📂 Sagsstamme
        </button>

        <button
            type="button"
            wire:click="selectTab('historik')"
            class="px-3.5 py-2 rounded-xl text-xs font-bold cursor-pointer {{ $activeTab === 'historik' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700' }}"
        >
            📜 Historik
        </button>
    </div>

    {{-- Kun målrettet loader på selve fane-skiftet --}}
    <div wire:loading wire:target="selectTab" class="text-xs text-slate-500 py-2">
        Skifter fane...
    </div>

    @if($sag)
        @if(!empty($loadedTabs['stamdata']))
            <div wire:key="sag-panel-{{ $sag->id }}-stamdata" x-show="$wire.activeTab === 'stamdata'" x-cloak>
                {{-- Skift til jeres faktiske stamdata-partial/komponent --}}
                @include('livewire.sager.partials.form-fields', ['form' => $form ?? null])
            </div>
        @endif

        @if(!empty($loadedTabs['historik']))
            <div wire:key="sag-panel-{{ $sag->id }}-historik" x-show="$wire.activeTab === 'historik'" x-cloak>
                <livewire:sager.historik :sag="$sag" :key="'historik-' . $sag->id" />
            </div>
        @endif
    @endif
</div>