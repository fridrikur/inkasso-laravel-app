<div class="space-y-6">
    @if($alerts->isNotEmpty())
        @php
            $previewLimit = 2;
            $alertsCount = $alerts->count();
        @endphp

        <div x-data="{ expanded: false }" class="bg-rose-50 border border-rose-200 rounded-3xl p-5 shadow-xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-rose-200/70 pb-3">
                <div class="flex items-center gap-2.5">
                    <span class="text-xl">🚨</span>
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-xs font-bold uppercase tracking-wider text-rose-950">
                                Blokerede login-forsøg pga. forkert IP ({{ $alertsCount }})
                            </h2>

                            @if($alertsCount > $previewLimit)
                                <button
                                    type="button"
                                    @click="expanded = !expanded"
                                    :aria-expanded="expanded"
                                    :title="expanded ? 'Skjul ekstra rækker' : 'Vis alle ({{ $alertsCount }})'"
                                    class="px-2 py-0.5 rounded-lg bg-white hover:bg-rose-100 text-rose-800 border border-rose-200 text-[11px] font-bold transition cursor-pointer leading-none"
                                >
                                    <span x-show="!expanded">...</span>
                                    <span x-show="expanded" x-cloak>Skjul</span>
                                </button>
                            @endif
                        </div>
                        <p class="text-[11px] text-rose-700">
                            Brugere har forsøgt at logge ind fra en IP-adresse, der ikke matcher deres tilknyttede IP.
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    wire:click="markAllAsSeen"
                    class="px-3 py-1.5 rounded-xl bg-white hover:bg-rose-100 text-rose-800 border border-rose-200 text-xs font-bold transition cursor-pointer self-start sm:self-auto"
                >
                    Markér alle som set
                </button>
            </div>

            <div class="space-y-2.5">
                @foreach($alerts as $index => $alert)
                    <div
                        x-show="expanded || {{ $index }} < {{ $previewLimit }}"
                        @if($index >= $previewLimit) x-cloak @endif
                        wire:key="ip-alert-{{ $alert->id }}"
                        class="bg-white rounded-2xl border border-rose-200/80 p-3.5 flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs"
                    >
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-bold text-slate-900">
                                    {{ $alert->user?->name ?? 'Ukendt bruger' }}
                                </span>
                                <span class="text-slate-400 font-mono text-[11px]">
                                    ({{ $alert->user?->email ?? '—' }})
                                </span>
                                <span class="text-[11px] text-slate-400">
                                    - {{ $alert->created_at?->diffForHumans() }}
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center gap-3 text-[11px]">
                                <span class="text-rose-700 font-mono font-bold">
                                    Forsøgt IP: {{ $alert->attempted_ip }}
                                </span>
                                <span class="text-slate-500 font-mono">
                                    Forventet IP: {{ $alert->expected_ip }}
                                </span>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            @if($alert->user)
                                <a
                                    href="{{ route('users.user.manage', $alert->user) }}"
                                    class="px-3 py-1.5 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold transition"
                                >
                                    Åbn bruger &rarr;
                                </a>
                            @endif

                            <button
                                type="button"
                                wire:click="markAsSeen({{ $alert->id }})"
                                class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold transition cursor-pointer"
                            >
                                Markér som set
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>