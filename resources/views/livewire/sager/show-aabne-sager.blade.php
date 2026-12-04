<div wire:poll.5s class="space-y-6">
    {{-- Header og søgefelt --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs">
        <div>
            <h1 class="text-lg font-bold text-slate-900">Åbne og låste sager</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Overblik over sager, der aktuelt er åbnet til redigering eller sat på kaffepause.
            </p>
        </div>

        <div wire:ignore.self class="w-full sm:w-80">
            <label for="aabne-sager-search" class="sr-only">Søg i åbne sager</label>
            <input
                id="aabne-sager-search"
                wire:key="aabne-sager-search-input"
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Søg sagsnr., medarbejder, debitor, kreditor..."
                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs text-slate-800 placeholder:text-slate-400 outline-none focus:bg-white focus:border-indigo-500 transition"
            >
        </div>
    </div>

    {{-- Tabel med åbne sager --}}
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 font-bold uppercase tracking-wider text-[11px]">
                    <tr>
                        <th scope="col" class="px-4 py-3">Sagsnr.</th>
                        <th scope="col" class="px-4 py-3">Status</th>
                        <th scope="col" class="px-4 py-3">Medarbejder</th>
                        <th scope="col" class="px-4 py-3">Debitor</th>
                        <th scope="col" class="px-4 py-3">Kreditor</th>
                        <th scope="col" class="px-4 py-3">Sagsbehandler</th>
                        <th scope="col" class="px-4 py-3">Åbnet / låst</th>
                        <th scope="col" class="px-4 py-3 text-right">Handling</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($locks as $lock)
                        @php
                            $sag = $lock->sag;
                            $kreditorNavn = '—';

                            if ($sag?->kreditor) {
                                if ($sag->kreditor instanceof \Illuminate\Support\Collection) {
                                    $kreditorNavn = $sag->kreditor->pluck('navn')->filter()->implode(', ') ?: '—';
                                } else {
                                    $kreditorNavn = $sag->kreditor->navn ?? '—';
                                }
                            }
                        @endphp
                        <tr
                            wire:key="open-sag-lock-{{ $lock->id }}"
                            @class([
                                'transition',
                                'bg-amber-50/50 hover:bg-amber-50/80' => $lock->currentsag_locked,
                                'hover:bg-slate-50/80' => ! $lock->currentsag_locked,
                            ])
                        >
                            {{-- 1. Sagsnr. --}}
                            <td class="px-4 py-3 font-bold text-slate-900 whitespace-nowrap">
                                @if($sag)
                                    <a
                                        href="{{ route('sager.edit', $sag) }}"
                                        wire:navigate
                                        class="text-indigo-600 hover:text-indigo-800 hover:underline"
                                    >
                                        #{{ $sag->sagsnr ?? $sag->id }}
                                    </a>
                                @else
                                    <span class="text-slate-400">Sag #{{ $lock->sag_id }}</span>
                                @endif
                            </td>

                            {{-- 2. Status --}}
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if($lock->currentsag_locked)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-1 text-[11px] font-bold text-amber-900 border border-amber-300">
                                        <span>☕</span>
                                        <span>Kaffepause</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-bold text-emerald-800 border border-emerald-200">
                                        <span>✏️</span>
                                        <span>Åben</span>
                                    </span>
                                @endif
                            </td>

                            {{-- 3. Medarbejder --}}
                            <td class="px-4 py-3 font-medium text-slate-800 whitespace-nowrap">
                                {{ $lock->user?->name ?? 'Ukendt bruger' }}
                            </td>

                            {{-- 4. Debitor --}}
                            <td class="px-4 py-3 text-slate-700">
                                {{ $sag?->debitor instanceof \Illuminate\Support\Collection ? ($sag->debitor->pluck('navn')->filter()->implode(', ') ?: '—') : ($sag?->debitor?->navn ?? '—') }}
                            </td>

                            {{-- 5. Kreditor --}}
                            <td class="px-4 py-3 text-slate-700">
                                {{ $kreditorNavn }}
                            </td>

                            {{-- 6. Sagsbehandler --}}
                            <td class="px-4 py-3 text-slate-700">
                                {{ $sag?->sagsbehandler instanceof \Illuminate\Support\Collection ? ($sag->sagsbehandler->pluck('navn')->filter()->implode(', ') ?: '—') : ($sag?->sagsbehandler?->navn ?? '—') }}
                            </td>

                            {{-- 7. Åbnet / låst --}}
                            <td class="px-4 py-3 text-slate-600 whitespace-nowrap">
                                @if($lock->locked_at)
                                    <div class="font-medium text-slate-800">{{ $lock->locked_at->format('d-m-Y H:i') }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $lock->locked_at->diffForHumans() }}</div>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>

                            {{-- 8. Handling --}}
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-2">
                                    @if($sag)
                                        <a
                                            href="{{ route('sager.edit', $sag) }}"
                                            wire:navigate
                                            class="inline-flex items-center gap-1 rounded-xl bg-slate-900 hover:bg-slate-800 px-3 py-1.5 text-xs font-bold text-white transition"
                                        >
                                            Åbn sag
                                        </a>
                                    @endif

                                    @hasanyrole('Admin|admin')
                                        <button
                                            type="button"
                                            wire:key="release-lock-btn-{{ $lock->id }}"
                                            wire:click="confirmReleaseLock({{ $lock->id }})"
                                            class="inline-flex items-center gap-1 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 px-3 py-1.5 text-xs font-bold transition cursor-pointer"
                                        >
                                            Frigiv lås
                                        </button>
                                    @endhasanyrole
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-8 text-center text-slate-400">
                                Ingen åbne eller låste sager fundet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($locks->hasPages())
            <div class="px-4 py-3 border-t border-slate-100 bg-slate-50/50">
                {{ $locks->links() }}
            </div>
        @endif
    </div>
    {{-- BEKRÆFTELSESMODAL TIL FRIGIVELSE AF LÅS --}}
    @if($showReleaseModal)
        <div
            wire:key="release-lock-confirm-modal"
            x-data
            x-on:keydown.escape.window="$wire.cancelReleaseLock()"
            class="fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-md flex items-center justify-center p-4"
        >
            <div
                @click.outside="$wire.cancelReleaseLock()"
                class="bg-white rounded-3xl p-6 shadow-2xl w-full max-w-md text-center border border-slate-100 space-y-5"
            >
                <div class="mx-auto w-12 h-12 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z" />
                    </svg>
                </div>

                <div class="space-y-1.5">
                    <h2 class="text-lg font-bold text-slate-900">Frigiv lås på sag #{{ $releaseModalSagsnr }}?</h2>
                    <p class="text-sm text-slate-500">
                        Er du sikker på, at du vil frigive låsen tilhørende
                        <span class="font-semibold text-slate-800">{{ $releaseModalUserName }}</span>?
                        Eventuelle ikke-gemte ændringer hos brugeren kan gå tabt.
                    </p>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-1">
                    <button
                        type="button"
                        wire:click="cancelReleaseLock"
                        class="w-full rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-4 py-2.5 text-xs font-bold text-slate-700 transition cursor-pointer"
                    >
                        Annuller
                    </button>

                    <button
                        type="button"
                        wire:click="releaseLock"
                        wire:loading.attr="disabled"
                        class="w-full rounded-xl bg-rose-600 hover:bg-rose-700 text-white px-4 py-2.5 text-xs font-bold transition shadow-sm cursor-pointer disabled:opacity-60"
                    >
                        <span wire:loading.remove wire:target="releaseLock">Ja, frigiv lås</span>
                        <span wire:loading wire:target="releaseLock">Frigiver...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>