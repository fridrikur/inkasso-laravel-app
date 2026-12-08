<div class="relative min-h-[60vh]">

    @if($this->urgentRequests->isNotEmpty())
        <div wire:poll.10s class="mb-6 rounded-3xl border-2 border-amber-400 bg-amber-50/90 p-6 shadow-lg backdrop-blur-md space-y-4 animate-pulse-slow">
            <div class="flex items-center justify-between border-b border-amber-200 pb-3">
                <div class="flex items-center gap-3">
                    <span class="flex h-3 w-3 relative">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-3 w-3 bg-amber-500"></span>
                    </span>
                    <h2 class="text-base font-bold text-amber-900">
                        ⚠️ Udestående overtagelses-anmodninger kræver handling!
                    </h2>
                </div>
                <span class="px-3 py-1 rounded-full bg-amber-200 text-amber-900 text-xs font-bold shadow-xs">
                    {{ $this->urgentRequests->count() }} stk.
                </span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach($this->urgentRequests as $req)
                    <div class="bg-white rounded-2xl p-4 border border-amber-200 shadow-sm flex items-center justify-between gap-4" wire:key="urgent-req-{{ $req->id }}">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-bold text-amber-700 bg-amber-50 px-2 py-0.5 rounded-md border border-amber-200">
                                    Sag #{{ $req->sag?->sagsnr ?? $req->sag_id }}
                                </span>
                                <span class="text-xs font-bold text-slate-800 truncate max-w-[180px]">
                                    {{ $req->sag?->titel ?? 'Uden titel' }}
                                </span>
                            </div>
                            <p class="text-xs text-slate-600">
                                Medarbejder <strong class="text-slate-900">{{ $req->requester?->name ?? 'Kollega' }}</strong> anmoder om adgang til at redigere.
                            </p>
                            <p class="text-[10px] text-slate-400">
                                Sendt {{ $req->created_at?->diffForHumans() }}
                            </p>
                        </div>

                        <div class="flex flex-col gap-2 shrink-0">
                            <button
                                type="button"
                                wire:click="adminApproveTakeover({{ $req->id }})"
                                class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition cursor-pointer flex items-center justify-center gap-1"
                            >
                                <span>✓</span> Godkend
                            </button>
                            <button
                                type="button"
                                wire:click="adminRejectTakeover({{ $req->id }})"
                                class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition cursor-pointer text-center"
                            >
                                Afvis
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- WELCOME / SUCCESS MODAL (Læser direkte fra session) --}}
    @if(session()->has('show_welcome_modal'))
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/80 backdrop-blur-md p-4 animate-in fade-in duration-300" x-data="{ isLoading: false }">
            <div class="w-full max-w-lg bg-gradient-to-b from-slate-900 to-slate-950 rounded-[38px] shadow-2xl border border-slate-800 p-8 sm:p-10 text-center relative overflow-hidden transform transition-all">

                {{-- Dekorativ baggrunds-glød --}}
                <div class="absolute -right-20 -top-20 w-60 h-60 bg-indigo-500/15 rounded-full blur-3xl pointer-events-none"></div>

                <div class="relative z-10 space-y-6">
                    <div class="w-20 h-20 mx-auto rounded-3xl bg-gradient-to-tr from-blue-600 via-indigo-600 to-violet-500 flex items-center justify-center text-4xl shadow-2xl shadow-indigo-500/30 border border-indigo-400/40">
                        🚀
                    </div>

                    <div class="space-y-2">
                        <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 text-xs font-semibold uppercase tracking-wider">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                            Opsætning fuldført
                        </span>
                        <h2 class="text-2xl font-bold text-white tracking-tight">
                            Systemet er fuldt installeret og klar!
                        </h2>
                        <p class="text-xs sm:text-sm text-slate-300 leading-relaxed max-w-sm mx-auto">
                            Alle demodata, sager, kreditorer og brugere er oprettet succesfuldt. Du kan nu begynde at arbejde med systemet.
                        </p>
                    </div>

                    <div class="pt-2">
                        <button
                            type="button"
                            wire:click="dismissWelcomeModal"
                            class="w-full py-4 rounded-2xl bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-500 hover:to-indigo-500 text-white font-bold text-xs tracking-wide uppercase transition-all shadow-xl shadow-indigo-600/30 transform hover:scale-[1.02] cursor-pointer border border-indigo-400/30"
                        >
                            Start med at bruge systemet →
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- FULDSKÆRMS LOADING SPINNER INDTIL SIDEN ER FULDT LOADED --}}
    @if (! $readyToLoad)
        <div wire:init="loadDashboard" class="fixed inset-0 z-40 flex flex-col items-center justify-center bg-slate-950/95 backdrop-blur-md animate-in fade-in duration-300">
            <div class="mx-auto mb-4 h-14 w-14 animate-spin rounded-full border-4 border-indigo-500/20 border-t-indigo-500"></div>
            <h2 class="text-xl font-bold text-white tracking-tight">
                Loading dashboard...
            </h2>
            <p class="mt-1.5 text-sm text-slate-400">
                Henter sager, kreditorer, GDPR-statistik og klargør systemdata...
            </p>
        </div>
    @else
        <div class="space-y-6" wire:init="loadDashboard">
            {{-- HEADER BANNER --}}
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between bg-white p-6 rounded-3xl border border-slate-200/80 shadow-sm">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                        Admin Dashboard
                    </h1>
                    <p class="mt-1 text-sm text-slate-500">
                        Overblik over sager, kreditorer, GDPR, brugere og systemstatus
                    </p>
                </div>
            </div>

            {{-- GDPR ADVARSEL BANNER --}}
            @if ($gdprExpiredCount > 0)
                <div class="rounded-2xl border border-rose-200 bg-rose-50 p-4 shadow-sm flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-rose-600 text-white shadow-sm shrink-0">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-rose-900">
                                GDPR Advarsel: {{ $gdprExpiredCount }} {{ $gdprExpiredCount === 1 ? 'sag er' : 'sager er' }} over 5-års grænsen
                            </h3>
                            <p class="text-xs text-rose-700">
                                Disse sager indeholder personhenførbare oplysninger og bør anonymiseres eller slettes jf. persondatareglerne.
                            </p>
                        </div>
                    </div>

                    <a href="{{ route('gdpr.sager.retention') }}"
                       class="inline-flex items-center gap-1.5 rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white shadow-sm hover:bg-rose-700 transition shrink-0">
                        <span>Gå til GDPR-behandling</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                        </svg>
                    </a>
                </div>
            @endif

            {{-- Quick stats --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Total sager</p>
                    <p class="mt-2 text-3xl font-bold text-slate-900">
                        {{ number_format($totalSager, 0, ',', '.') }}
                    </p>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Total kreditorer</p>
                    <p class="mt-2 text-3xl font-bold text-slate-900">
                        {{ number_format($totalKreditorer, 0, ',', '.') }}
                    </p>
                </div>

                <div class="rounded-2xl border border-red-200 bg-red-50 p-5 shadow-sm">
                    <p class="text-xs font-semibold text-red-600 uppercase tracking-wider">GDPR udløbet</p>
                    <p class="mt-2 text-3xl font-bold text-red-700">
                        {{ number_format($gdprExpired, 0, ',', '.') }}
                    </p>
                </div>

                <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 shadow-sm">
                    <p class="text-xs font-semibold text-amber-700 uppercase tracking-wider">GDPR udløber snart</p>
                    <p class="mt-2 text-3xl font-bold text-amber-800">
                        {{ number_format($gdprExpiring, 0, ',', '.') }}
                    </p>
                </div>
            </div>

            {{-- ALARM VED BLOKEREDE LOGIN-FORSØG PGA. FORKERT IP --}}
            <livewire:admin.ip-login-alerts />

            {{-- Fane-navigation --}}
            @include('livewire.admin.partials.dashboard-tabs')

            {{-- Fane-indhold container --}}
            <div class="mt-4 rounded-3xl border border-slate-200 bg-white p-4 sm:p-6 shadow-sm">

                {{-- OVERVIEW TAB --}}
                @if ($activeTab === 'overview')
                    <div class="space-y-6">
                        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                            {{-- Top kreditorer --}}
                            <div class="rounded-2xl border border-slate-200 p-5">
                                <div class="mb-4 flex items-center justify-between">
                                    <div>
                                        <h2 class="text-lg font-semibold text-slate-900">
                                            Top kreditorer
                                        </h2>
                                        <p class="text-sm text-slate-500">
                                            Klik på en kreditor for at filtrere sager
                                        </p>
                                    </div>
                                </div>

                                <div class="space-y-3">
                                    @forelse ($recordsByKreditor as $navn => $count)
                                        <button
                                            type="button"
                                            wire:click="filterByKreditor('{{ addslashes($navn) }}')"
                                            class="flex w-full items-center justify-between rounded-xl border px-4 py-3 text-left transition cursor-pointer
                                                {{ $selectedKreditor === $navn
                                                    ? 'border-indigo-500 bg-indigo-50'
                                                    : 'border-slate-200 bg-white hover:bg-slate-50' }}"
                                        >
                                            <span class="font-medium text-slate-800">
                                                {{ $navn }}
                                            </span>

                                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-700">
                                                {{ $count }}
                                            </span>
                                        </button>
                                    @empty
                                        <p class="text-sm text-slate-500">
                                            Ingen kreditor-data fundet.
                                        </p>
                                    @endforelse
                                </div>
                            </div>

                            {{-- Workload & Chart --}}
                            <div class="space-y-6">
                                <div class="rounded-2xl border border-slate-200 p-5">
                                    <h2 class="text-lg font-semibold text-slate-900">
                                        Workload
                                    </h2>

                                    <div class="mt-5 grid grid-cols-1 gap-6 sm:grid-cols-2">
                                        {{-- Konsulenter --}}
                                        <div>
                                            <h3 class="mb-3 text-xs font-bold uppercase text-slate-400 tracking-wider">
                                                Konsulenter
                                            </h3>

                                            <div class="space-y-3">
                                                @forelse ($konsulentStats as $navn => $count)
                                                    @php
                                                        $maxKons = !empty($konsulentStats) ? max($konsulentStats) : 1;
                                                    @endphp
                                                    <div>
                                                        <div class="mb-1 flex justify-between text-sm">
                                                            <span class="text-slate-600">{{ $navn }}</span>
                                                            <span class="font-semibold text-slate-900">{{ $count }}</span>
                                                        </div>

                                                        <div class="h-2 rounded-full bg-slate-100 overflow-hidden">
                                                            <div
                                                                class="h-2 rounded-full bg-indigo-500 transition-all duration-500"
                                                                style="width: {{ ($count / max(1, $maxKons)) * 100 }}%"
                                                            ></div>
                                                        </div>
                                                    </div>
                                                @empty
                                                    <p class="text-sm text-slate-500">
                                                        Ingen konsulentdata.
                                                    </p>
                                                @endforelse
                                            </div>
                                        </div>

                                        {{-- Sagsbehandlere --}}
                                        <div>
                                            <h3 class="mb-3 text-xs font-bold uppercase text-slate-400 tracking-wider">
                                                Sagsbehandlere
                                            </h3>

                                            <div class="space-y-3">
                                                @forelse ($sagsbehandlerStats as $navn => $count)
                                                    @php
                                                        $maxSags = !empty($sagsbehandlerStats) ? max($sagsbehandlerStats) : 1;
                                                    @endphp
                                                    <div>
                                                        <div class="mb-1 flex justify-between text-sm">
                                                            <span class="text-slate-600">{{ $navn }}</span>
                                                            <span class="font-semibold text-slate-900">{{ $count }}</span>
                                                        </div>

                                                        <div class="h-2 rounded-full bg-slate-100 overflow-hidden">
                                                            <div
                                                                class="h-2 rounded-full bg-emerald-500 transition-all duration-500"
                                                                style="width: {{ ($count / max(1, $maxSags)) * 100 }}%"
                                                            ></div>
                                                        </div>
                                                    </div>
                                                @empty
                                                    <p class="text-sm text-slate-500">
                                                        Ingen sagsbehandlerdata.
                                                    </p>
                                                @endforelse
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="rounded-2xl border border-slate-200 p-5">
                                    <h2 class="text-lg font-semibold text-slate-900 mb-4">
                                        Modtagne sager fra kreditor
                                    </h2>

                                    <div
                                        wire:ignore
                                        x-data="{
                                            chart: null,
                                            init() {
                                                this.renderChart();
                                                Livewire.on('dashboard-loaded', () => {
                                                    this.$nextTick(() => { this.renderChart(); });
                                                });
                                            },
                                            renderChart() {
                                                if (!window.Chart) return;
                                                if (this.chart) { this.chart.destroy(); }
                                                let data = @js($this->SagerChartData);
                                                if (!data.labels.length) return;

                                                this.chart = new Chart(this.$refs.canvas, {
                                                    type: 'line',
                                                    data: { labels: data.labels, datasets: data.datasets },
                                                    options: {
                                                        responsive: true,
                                                        maintainAspectRatio: false,
                                                        interaction: { mode: 'index', intersect: false },
                                                        plugins: { legend: { position: 'bottom' } },
                                                        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
                                                    }
                                                });
                                            }
                                        }"
                                        class="h-80"
                                    >
                                        <canvas x-ref="canvas"></canvas>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- BIRDVIEW: Låste sager & Overtagelses-anmodninger side om side --}}
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

                            {{-- 📂 BOKS 1: ÅBNE SAGER (UNDER REDIGERING) --}}
                            <div wire:poll.5s class="bg-white rounded-3xl p-6 shadow-sm border border-slate-100 space-y-4">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <span class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-sm font-bold">📂</span>
                                        <h3 class="text-sm font-bold text-slate-900">Åbne sager (Under arbejde)</h3>
                                    </div>
                                    <span class="px-2.5 py-1 rounded-full bg-indigo-50 text-indigo-700 text-xs font-bold">
                                        {{ $this->activeEditingLocks->count() }} åbne
                                    </span>
                                </div>

                                @if($this->activeEditingLocks->isEmpty())
                                    <p class="text-xs text-slate-400 py-6 text-center">Ingen sager er åbnet i øjeblikket.</p>
                                @else
                                    <div class="divide-y divide-slate-100 overflow-hidden">
                                        @foreach($this->activeEditingLocks as $lock)
                                            <div class="py-3 flex items-center justify-between gap-4">
                                                <div class="space-y-0.5">
                                                    <div class="flex items-center gap-2">
                                                        <span class="text-xs font-bold text-slate-800">
                                                            Sag #{{ $lock->sag?->sagsnr ?? $lock->sag_id }}
                                                        </span>
                                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[10px] font-bold">
                                                            ✍️ Redigerer
                                                        </span>
                                                    </div>
                                                    <p class="text-[11px] text-slate-500">
                                                        Medarbejder: <span class="font-medium text-slate-700">{{ $lock->user?->name ?? 'Ukendt' }}</span>
                                                        <span class="text-slate-300">•</span> {{ $lock->locked_at?->diffForHumans() }}
                                                    </p>
                                                </div>

                                                <div class="flex items-center gap-2">
                                                    @if($lock->sag)
                                                        <a
                                                            href="{{ route('sager.edit', $lock->sag->id) }}"
                                                            target="_blank"
                                                            class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition cursor-pointer"
                                                        >
                                                            Se
                                                        </a>
                                                    @endif

                                                    <button
                                                        type="button"
                                                        wire:click="adminReleaseLock({{ $lock->sag_id }})"
                                                        class="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition cursor-pointer"
                                                        title="Frigiv lås"
                                                    >
                                                        Frigiv
                                                    </button>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            {{-- ☕ BOKS 2: KAFFEPAUSE / LÅSTE SKÆRME --}}
                            <div class="bg-white rounded-3xl p-6 shadow-sm border border-amber-100 space-y-4">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-sm">☕</span>
                                        <h3 class="text-sm font-bold text-slate-900">Sager på Kaffepause</h3>
                                    </div>
                                    <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 text-xs font-bold">
                                        {{ $this->activeCoffeeLocks->count() }} på pause
                                    </span>
                                </div>

                                @if($this->activeCoffeeLocks->isEmpty())
                                    <p class="text-xs text-slate-400 py-6 text-center">Ingen medarbejdere holder kaffepause i øjeblikket.</p>
                                @else
                                    <div class="divide-y divide-amber-50 overflow-hidden">
                                        @foreach($this->activeCoffeeLocks as $lock)
                                            <div class="py-3 flex items-center justify-between gap-4">
                                                <div class="space-y-0.5">
                                                    <div class="flex items-center gap-2">
                                                        <span class="text-xs font-bold text-slate-800">
                                                            Sag #{{ $lock->sag?->sagsnr ?? $lock->sag_id }}
                                                        </span>
                                                        <span class="px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 text-[10px] font-bold">
                                                            ☕ Kaffepause
                                                        </span>
                                                    </div>
                                                    <p class="text-[11px] text-slate-500">
                                                        Medarbejder: <span class="font-medium text-slate-700">{{ $lock->user?->name ?? 'Ukendt' }}</span>
                                                        <span class="text-slate-300">•</span> {{ $lock->locked_at?->diffForHumans() }}
                                                    </p>
                                                </div>

                                                <div class="flex items-center gap-2">
                                                    @if($lock->sag)
                                                        <a
                                                            href="{{ route('sager.edit', $lock->sag->id) }}"
                                                            target="_blank"
                                                            class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition cursor-pointer"
                                                        >
                                                            Se
                                                        </a>
                                                    @endif

                                                    <button
                                                        type="button"
                                                        wire:click="adminReleaseLock({{ $lock->sag_id }})"
                                                        class="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition cursor-pointer"
                                                        title="Tving frigivelse af lås"
                                                    >
                                                        Frigiv
                                                    </button>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                        </div>

                        {{-- Sektion: Aktive overtagelses-anmodninger --}}
                        <div wire:poll.10s="checkPendingRequests" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm space-y-4">
                            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                                <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                                    <span class="w-2.5 h-2.5 rounded-full bg-blue-500 animate-pulse"></span>
                                    Aktive overtagelses-anmodninger
                                </h3>
                                <span class="px-2.5 py-0.5 rounded-full bg-blue-100 text-blue-800 text-xs font-bold">
                                    {{ \App\Models\SagEditRequest::where('status', 'pending')->count() }} udestående
                                </span>
                            </div>

                            <div class="space-y-3 max-h-96 overflow-y-auto pr-1">
                                @php
                                    $pendingReqs = \App\Models\SagEditRequest::where('status', 'pending')
                                        ->with(['sag', 'requester'])
                                        ->latest()
                                        ->get();
                                @endphp

                                @forelse($pendingReqs as $req)
                                    <div class="p-3.5 bg-slate-50 rounded-2xl border border-slate-200 flex items-center justify-between gap-3" wire:key="req-view-{{ $req->id }}">
                                        <div class="space-y-1">
                                            <div class="flex items-center gap-2">
                                                <span class="text-xs font-bold text-amber-600 bg-amber-50 px-2 py-0.5 rounded-md border border-amber-100">
                                                    Sag ID: {{ $req->sag_id }}
                                                </span>
                                                <span class="text-xs font-semibold text-slate-800 truncate max-w-[150px]">
                                                    {{ $req->sag?->titel ?? 'Uden titel' }}
                                                </span>
                                            </div>
                                            <p class="text-[11px] text-slate-500">
                                                Ønskes overtaget af: <strong class="text-slate-700">{{ $req->requester?->name ?? 'Kollega' }}</strong>
                                                <span class="text-slate-300">•</span> {{ $req->created_at?->diffForHumans() }}
                                            </p>
                                        </div>

                                        {{-- 🟢 Direkte admin-handlinger --}}
                                        <div class="flex items-center gap-2 shrink-0">
                                            <button
                                                type="button"
                                                wire:click="adminApproveTakeover({{ $req->id }})"
                                                class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition cursor-pointer shadow-xs"
                                            >
                                                Godkend
                                            </button>
                                            <button
                                                type="button"
                                                wire:click="adminRejectTakeover({{ $req->id }})"
                                                class="px-3 py-1.5 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold transition cursor-pointer"
                                            >
                                                Afvis
                                            </button>
                                        </div>
                                    </div>
                                @empty
                                    <div class="text-center py-8 text-slate-400 text-xs">
                                        Ingen aktive overtagelses-anmodninger lige nu.
                                    </div>
                                @endforelse
                            </div>
                        </div>

                        {{-- Lazy section loader (Flyttet helt ned i bunken) --}}
                        <div class="rounded-2xl border border-slate-200 bg-white p-5">
                            <div class="mb-4 flex items-center justify-between">
                                <div>
                                    <h2 class="text-lg font-semibold text-slate-900">
                                        Indlæste sektioner
                                    </h2>
                                    <p class="text-sm text-slate-500">
                                        {{ collect([$loadUnhandled, $loadIncoming, $loadUnread, $loadEditing])->filter()->count() }} / {{ $totalSections }}
                                    </p>
                                </div>

                                <span class="text-sm font-semibold text-indigo-600">
                                    {{ $this->loadingPercent }}%
                                </span>
                            </div>

                            <div class="h-3 overflow-hidden rounded-full bg-slate-100 mb-4">
                                <div
                                    class="h-full rounded-full bg-indigo-600 transition-all duration-300"
                                    style="width: {{ $this->loadingPercent }}%;"
                                ></div>
                            </div>

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                <button
                                    type="button"
                                    wire:click="setTab('unhandled')"
                                    class="rounded-xl border border-slate-200 py-3 text-center text-sm font-medium hover:bg-slate-50 transition cursor-pointer"
                                >
                                    Ubehandlede
                                </button>

                                <button
                                    type="button"
                                    wire:click="setTab('incoming')"
                                    class="rounded-xl border border-slate-200 py-3 text-center text-sm font-medium hover:bg-slate-50 transition cursor-pointer"
                                >
                                    Indkomne
                                </button>

                                <button
                                    type="button"
                                    wire:click="setTab('unread_messages')"
                                    class="rounded-xl border border-slate-200 py-3 text-center text-sm font-medium hover:bg-slate-50 transition cursor-pointer"
                                >
                                    Ulæste beskeder
                                </button>

                                <button
                                    type="button"
                                    wire:click="setTab('live_editing')"
                                    class="rounded-xl border border-slate-200 py-3 text-center text-sm font-medium hover:bg-slate-50 transition cursor-pointer"
                                >
                                    Under behandling
                                </button>
                            </div>
                        </div>
                    </div>
                @endif

                {{-- UNHANDLED TAB --}}
                @if($activeTab === 'unhandled')
                    <livewire:sager.sager-data-table
                        mode="unhandled"
                        ui-mode="table"
                        :selected-kreditor="$selectedKreditor"
                        :key="'unhandled-'.$selectedKreditor"
                    />
                @endif

                {{-- INCOMING TAB --}}
                @if($activeTab === 'incoming')
                    <livewire:sager.sager-data-table
                        mode="incoming"
                        ui-mode="table"
                        :selected-kreditor="$selectedKreditor"
                        :key="'incoming-'.$selectedKreditor"
                    />
                @endif

                {{-- LIVE EDITING TAB --}}
                @if($activeTab === 'live_editing')
                    <livewire:sager.sager-data-table
                        mode="live_editing"
                        ui-mode="table"
                        :selected-kreditor="$selectedKreditor"
                        :key="'live_editing-'.$selectedKreditor"
                    />
                @endif

                {{-- UNREAD MESSAGES TAB --}}
                @if($activeTab === 'unread_messages')
                    <livewire:sager.sager-data-table
                        mode="unread_messages"
                        ui-mode="table"
                        :selected-kreditor="$selectedKreditor"
                        :key="'unread_messages-'.$selectedKreditor"
                    />
                @endif

                {{-- SAGER TAB --}}
                @if ($activeTab === 'sager')
                    <div>
                        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <h2 class="text-lg font-semibold text-slate-900">Sager</h2>
                            @if ($selectedKreditor)
                                <p class="mt-1 text-sm text-slate-500">
                                    Filtreret på kreditor:
                                    <span class="font-semibold text-indigo-600">{{ $selectedKreditor }}</span>
                                    <button
                                        type="button"
                                        wire:click="filterByKreditor('{{ addslashes($selectedKreditor) }}')"
                                        class="ml-2 text-sm font-medium text-red-600 hover:text-red-700 cursor-pointer"
                                    >
                                        Fjern filter
                                    </button>
                                </p>
                            @endif
                        </div>

                        <livewire:sager.sager-data-table
                            mode="all"
                            ui-mode="table"
                            :selected-kreditor="$selectedKreditor"
                            :key="'admin-sager-table-'.$selectedKreditor"
                        />
                    </div>
                @endif

                {{-- USERS TAB (FLYTET NOTIFIKATIONS-STYRING IND HER) --}}
                @if ($activeTab === 'users')
                    <div class="space-y-6">
                        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                            <div class="rounded-2xl border border-slate-200 p-5">
                                <h2 class="text-lg font-semibold text-slate-900">
                                    Brugere
                                </h2>

                                <div class="mt-4 grid grid-cols-2 gap-4">
                                    <div class="rounded-xl bg-slate-50 p-4 border border-slate-100">
                                        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Total</p>
                                        <p class="mt-1 text-2xl font-bold text-slate-900">
                                            {{ $userStats['total'] ?? 0 }}
                                        </p>
                                    </div>

                                    <div class="rounded-xl bg-emerald-50 p-4 border border-emerald-100">
                                        <p class="text-xs font-semibold text-emerald-700 uppercase tracking-wider">Aktive i dag</p>
                                        <p class="mt-1 text-2xl font-bold text-emerald-800">
                                            {{ $userStats['active_today'] ?? 0 }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-2xl border border-slate-200 p-5">
                                <h2 class="text-lg font-semibold text-slate-900">
                                    Roller
                                </h2>

                                <div class="mt-4 space-y-3">
                                    @forelse ($roleStats as $role => $count)
                                        <div class="flex items-center justify-between rounded-xl bg-slate-50 px-4 py-3 border border-slate-100">
                                            <span class="text-sm font-medium text-slate-700">
                                                {{ $role }}
                                            </span>

                                            <span class="rounded-full bg-white px-3 py-1 text-xs font-bold text-slate-900 shadow-sm border border-slate-200/60">
                                                {{ $count }}
                                            </span>
                                        </div>
                                    @empty
                                        <p class="text-sm text-slate-500">
                                            Ingen rolledata fundet.
                                        </p>
                                    @endforelse
                                </div>
                            </div>
                        </div>

                        {{-- 🟢 NOTIFIKATIONS-STYRING FOR MEDARBEJDERE LIGGER NU PERFEKT HER --}}
                        <div class="pt-2">
                            <livewire:admin.notify-brugere-manager />
                        </div>
                    </div>
                @endif

                {{-- WARNINGS TAB --}}
                @if ($activeTab === 'warnings')
                    <div class="rounded-2xl border border-slate-200 p-5">
                        <h2 class="text-lg font-semibold text-slate-900">
                            Systemstatus
                        </h2>

                        <div class="mt-4">
                            @if (count($systemWarnings))
                                <div class="space-y-3">
                                    @foreach ($systemWarnings as $warning)
                                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 font-medium">
                                            {{ $warning }}
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 font-medium">
                                    Ingen systemadvarsler fundet.
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

            </div>
        </div>
    @endif

</div>