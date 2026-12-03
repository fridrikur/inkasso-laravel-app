<div class="bg-slate-50/80 rounded-2xl border border-slate-200/80 p-4 space-y-2">
    <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Sags-import</span>
        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold {{ $allowed ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
            {{ $allowed ? 'Tilladt' : 'Blokeret' }}
        </span>
    </div>

    <button
        type="button"
        wire:click="toggle"
        wire:loading.attr="disabled"
        wire:target="toggle"
        role="switch"
        aria-checked="{{ $allowed ? 'true' : 'false' }}"
        class="w-full flex items-center justify-between pt-1 cursor-pointer disabled:opacity-50 group"
    >
        <span class="text-xs font-semibold {{ $allowed ? 'text-emerald-700' : 'text-slate-600' }}">
            {{ $allowed ? 'Import tilladt' : 'Import blokeret' }}
        </span>

        <span class="relative inline-flex h-5 w-9 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 {{ $allowed ? 'bg-emerald-600' : 'bg-slate-300' }}">
            <span
                class="pointer-events-none inline-block h-4 w-4 rounded-full bg-white shadow transition-transform duration-200"
                style="transform: translateX({{ $allowed ? '1rem' : '0rem' }});"></span>
        </span>
    </button>
</div>