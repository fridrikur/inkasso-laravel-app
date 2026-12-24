@php
    use Illuminate\Support\Facades\Route;

    $docCount = $sag ? $sag->dokumenter()->count() : 0;
    $user = auth()->user();
    $canSeeBreve = $user && method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['Admin', 'Medarbejder']);

    $resolveRoute = function (array $candidates) use ($sag): string {
        if (! $sag || ! $sag->exists) {
            return '#';
        }

        foreach ($candidates as $name) {
            if (Route::has($name)) {
                return route($name, $sag);
            }
        }

        return '#';
    };

   @php
    $prefer = function (array $primary, array $fallback = []): ?string {
        foreach (array_merge($primary, $fallback) as $routeName) {
            if (\Illuminate\Support\Facades\Route::has($routeName)) {
                return $routeName;
            }
        }

            return null;
        };

        $user = auth()->user();
        $isKreditorOnly = $user
            && $user->hasRole('Kreditor')
            && ! $user->hasAnyRole(['Admin', 'admin', 'Medarbejder', 'medarbejder']);

        $tabRoutes = [
            'stamdata' => $isKreditorOnly
                ? $prefer(['kreditor.sag.view', 'kreditor.sager.index'])
                : $prefer(['admin.sager.edit', 'sager.edit'], ['medarbejder.sager.edit']),

            'breve' => $isKreditorOnly
                ? null
                : $prefer(['admin.sager.breve', 'sager.breve'], ['medarbejder.sager.breve']),

            'klientinformation' => $isKreditorOnly
                ? $prefer(['kreditor.sager.klientinformation'])
                : $prefer(['admin.sager.klientinformation', 'sager.klientinformation'], ['medarbejder.sager.klientinformation']),

            'historik' => $isKreditorOnly
                ? null
                : $prefer(['admin.sager.historik', 'sager.historik'], ['medarbejder.sager.historik']),

            'bogholderi' => $isKreditorOnly
                ? null
                : $prefer(['admin.sager.bogholderi', 'sager.bogholderi'], ['medarbejder.sager.bogholderi']),

            'dokumenter' => $isKreditorOnly
                ? $prefer(['kreditor.sager.dokumenter', 'sager.dokumenter.index'])
                : $prefer(['admin.sager.dokumenter', 'sager.dokumenter.index'], ['medarbejder.sager.dokumenter']),
        ];
    @endphp

    $downloadAllUrl = $sag && $sag->exists && Route::has('sager.dokumenter.downloadAll')
        ? route('sager.dokumenter.downloadAll', $sag)
        : (Route::has('medarbejder.sager.dokumenter.downloadAll') ? route('medarbejder.sager.dokumenter.downloadAll', $sag) : null);

    $printUrl = $sag && $sag->exists && Route::has('sager.print')
        ? route('sager.print', $sag)
        : (Route::has('medarbejder.sager.print') ? route('medarbejder.sager.print', $sag) : null);
@endphp

<div class="bg-white rounded-2xl border border-slate-200 p-2 shadow-sm flex flex-wrap justify-between items-center gap-4">
    <nav class="flex flex-wrap gap-1 items-center">

        {{-- 1. SAGSSTAMME --}}
        <a
            href="{{ $tabRoutes['stamdata'] }}"
            wire:navigate
            class="px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer select-none
                {{ $activeTab === 'stamdata' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
        >
            <span>📂 Sagsstamme</span>
        </a>

        {{-- 2. BREVE (Kun Admin & Medarbejder) --}}
        @if($canSeeBreve)
            <a
                href="{{ $tabRoutes['breve'] }}"
                class="px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer select-none
                    {{ $activeTab === 'breve' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
            >
                <span>📨 Breve</span>
            </a>
        @endif

        {{-- 3. KLIENTINFORMATION --}}
        <a
            href="{{ $tabRoutes['klientinformation'] }}"
            wire:navigate
            class="px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer select-none
                {{ $activeTab === 'klientinformation' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
        >
            <span>👤 Klientinformation</span>
            @if(($unreadKlientinfo ?? 0) > 0)
                <span class="bg-rose-500 text-white text-[10px] font-extrabold px-1.5 py-0.5 rounded-full animate-bounce">
                    +{{ $unreadKlientinfo }}
                </span>
            @endif
        </a>

        {{-- 4. HISTORIK --}}
        <a
            href="{{ $tabRoutes['historik'] }}"
            wire:navigate
            class="px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer select-none
                {{ $activeTab === 'historik' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
        >
            <span>📜 Historik</span>
            @if(($unreadHistorik ?? 0) > 0)
                <span class="bg-rose-500 text-white text-[10px] font-extrabold px-1.5 py-0.5 rounded-full">
                    +{{ $unreadHistorik }}
                </span>
            @endif
        </a>

        {{-- 5. BOGHOLDERI --}}
        <a
            href="{{ $tabRoutes['bogholderi'] }}"
            wire:navigate
            class="px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer select-none
                {{ $activeTab === 'bogholderi' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
        >
            <span>💳 Bogholderi</span>
            @if(($unreadBogholderi ?? 0) > 0)
                <span class="bg-rose-500 text-white text-[10px] font-extrabold px-1.5 py-0.5 rounded-full">
                    +{{ $unreadBogholderi }}
                </span>
            @endif
        </a>

        {{-- 6. DOKUMENTER --}}
        <a
            href="{{ $tabRoutes['dokumenter'] }}"
            wire:navigate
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
        </a>

    </nav>

    {{-- HØJRE SIDE: Handlingsknapper --}}
    <div class="flex items-center gap-2">
        @if($activeTab === 'dokumenter' && $docCount > 0 && $downloadAllUrl)
            <a href="{{ $downloadAllUrl }}"
               class="px-3.5 py-2 bg-slate-800 text-white rounded-xl text-xs font-semibold hover:bg-slate-700 transition flex items-center gap-2 shadow-sm">
                <span>⬇ Download alt (.zip)</span>
            </a>
        @endif

        @if($printUrl)
            <a href="{{ $printUrl }}"
               target="_blank"
               class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-semibold transition flex items-center gap-1.5 shadow-sm">
                <span>🖨️</span> Udskriv
            </a>
        @endif
    </div>
</div>