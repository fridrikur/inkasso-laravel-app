<div class="mb-4 p-4 rounded-2xl border bg-slate-100/90 border-slate-200 text-slate-700 text-xs font-medium flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-xs">
    <div class="flex items-center gap-3">
        <div class="w-9 h-9 rounded-xl bg-slate-200 text-slate-700 flex items-center justify-center font-bold text-base shrink-0">
            🏁
        </div>
        <div>
            <span class="font-bold text-slate-900 block sm:inline">Denne sag er markeret som afsluttet</span>
            <span class="text-slate-500">
                pr. <strong class="font-bold text-slate-800">{{ \Carbon\Carbon::parse($form->afsluttet ?? $sag->afsluttet)->format('d-m-Y') }}</strong>
            </span>
            
            @if(!empty($form->afslutning) && isset($selectOptions['afslutning'][$form->afslutning]))
                <span class="hidden md:inline text-slate-400"> • </span>
                <span class="block md:inline text-slate-600 mt-0.5 md:mt-0">
                    Årsag: <span class="italic font-semibold text-slate-800">{{ $selectOptions['afslutning'][$form->afslutning] }}</span>
                </span>
            @endif
        </div>
    </div>

    <div class="flex items-center gap-2 self-start sm:self-center">
        <span class="inline-flex items-center justify-center text-[10px] bg-slate-200/80 text-slate-700 px-3 py-1 rounded-lg font-bold uppercase tracking-wider border border-slate-300/60 shrink-0">
            Afsluttet sag
        </span>
        
        {{-- KNAPPEN DER ÅBNER MODALEN --}}
        <button
            type="button"
            wire:click="confirmReopen"
            class="inline-flex items-center justify-center rounded-xl border border-amber-200 bg-amber-50 px-4 py-2 text-xs font-semibold text-amber-800 shadow-sm transition hover:bg-amber-100 cursor-pointer"
        >
            🔄 Gendan / Sæt tilbage til aktiv
        </button>
    </div>
</div>

{{-- SELVE MODALEN --}}
@if($showReopenModal)
    <div class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4">
        {{-- Baggrunds-backdrop --}}
        <div class="absolute inset-0 bg-slate-950/50 backdrop-blur-sm transition-opacity" wire:click="cancelReopen"></div>

        {{-- Modal boks --}}
        <div class="relative z-10 transform overflow-hidden rounded-3xl bg-white p-6 text-left shadow-2xl transition-all w-full max-w-md border border-slate-100 space-y-4">
            <div class="flex items-center gap-3">
                <div class="p-3 rounded-2xl bg-amber-50 text-amber-600">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-900">Genåbn sag</h3>
                    <p class="text-xs text-slate-500">Er du sikker på, at du vil genåbne denne sag og sætte den tilbage til aktiv?</p>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                <button
                    type="button"
                    wire:click="cancelReopen"
                    class="px-4 py-2 rounded-xl text-xs font-semibold bg-slate-100 text-slate-700 hover:bg-slate-200 transition cursor-pointer"
                >
                    Annuller
                </button>
                <button
                    type="button"
                    wire:click="reopenSag"
                    class="px-4 py-2 rounded-xl text-xs font-semibold bg-amber-600 text-white hover:bg-amber-700 transition shadow-sm cursor-pointer"
                >
                    Ja, genåbn sag
                </button>
            </div>
        </div>
    </div>
@endif