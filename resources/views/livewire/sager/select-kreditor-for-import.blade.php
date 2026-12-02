<div class="max-w-4xl mx-auto space-y-6">
    {{-- HEADER --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 tracking-tight">📥 Importér sager</h1>
            <p class="text-xs text-slate-500 mt-1">Vælg den kreditor, du vil importere sager for.</p>
        </div>

        <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer select-none bg-white border border-slate-200 px-3.5 py-2 rounded-xl shadow-xs">
            <input type="checkbox" wire:model.live="onlyAllowed" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
            <span>Vis kun kreditorer med sagsimport tilladt</span>
        </label>
    </div>

    {{-- SØGEFELT --}}
    <div class="bg-white rounded-3xl border border-slate-200/80 p-4 shadow-xs">
        <input
            type="text"
            wire:model.live.debounce.250ms="search"
            placeholder="Søg efter kreditornavn eller Lotus ID..."
            class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-4 py-2.5 text-xs text-slate-800 outline-none focus:border-indigo-500 focus:bg-white transition"
        >
    </div>

    {{-- KREDITOR-LISTE --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        @forelse ($kreditors as $kreditor)
            <button
                type="button"
                wire:click="selectKreditor({{ $kreditor->id }})"
                @disabled(! $kreditor->allowsCaseImport())
                class="flex items-center justify-between rounded-2xl border p-4 text-left transition shadow-xs {{ $kreditor->allowsCaseImport() ? 'bg-white border-slate-200/80 hover:border-indigo-300 hover:bg-indigo-50/40 cursor-pointer' : 'bg-slate-50 border-slate-200/60 opacity-60 cursor-not-allowed' }}"
            >
                <div class="space-y-1 min-w-0 pr-3">
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-sm text-slate-900 truncate">{{ $kreditor->navn }}</span>
                    </div>

                    <div class="flex items-center gap-2 text-[11px]">
                        <span class="font-mono text-slate-500">Lotus ID: {{ $kreditor->lotusID ?? '-' }}</span>
                        <span>•</span>
                        @if ($kreditor->allowsCaseImport())
                            <span class="font-semibold text-emerald-700">✓ Import tilladt</span>
                        @else
                            <span class="font-semibold text-slate-500">Blokeret</span>
                        @endif
                    </div>
                </div>

                <span class="shrink-0 text-xs font-mono font-bold text-indigo-600 bg-indigo-50 px-2.5 py-1 rounded-lg">
                    {{ $kreditor->sager_count ?? 0 }} sager →
                </span>
            </button>
        @empty
            <div class="md:col-span-2 bg-white rounded-3xl border border-slate-200/80 p-8 text-center text-xs text-slate-500">
                Ingen kreditorer matcher din søgning.
            </div>
        @endforelse
    </div>
</div>