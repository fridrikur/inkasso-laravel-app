@php
    $docCount = $sag ? $sag->dokumenter()->count() : 0;
    $user = auth()->user();
    $canSeeBreve = $user && method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['Admin', 'Medarbejder']);

    $tabRoutes = $sag ? [
        'stamdata'          => route('medarbejder.sager.edit', $sag),
        'breve'             => route('medarbejder.sager.breve', $sag),
        'klientinformation' => route('medarbejder.sager.klientinformation', $sag),
        'historik'          => route('medarbejder.sager.historik', $sag),
        'bogholderi'        => route('medarbejder.sager.bogholderi', $sag),
        'dokumenter'        => route('medarbejder.sager.dokumenter', $sag),
    ] : [];
@endphp

<div class="bg-white rounded-2xl border border-slate-200 p-2 shadow-sm flex flex-wrap justify-between items-center gap-4">
    <nav class="flex flex-wrap gap-1 items-center">

        {{-- 1. SAGSSTAMME --}}
        <a
            href="{{ $tabRoutes['stamdata'] ?? '#' }}"
            wire:navigate
            class="px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer select-none
                {{ $activeTab === 'stamdata' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
        >
            <span>📂 Sagsstamme</span>
        </a>

        {{-- 2. BREVE (Kun Admin & Medarbejder) --}}
        @if($canSeeBreve)
            <a
                href="{{ $tabRoutes['breve'] ?? '#' }}"
                wire:navigate
                class="px-3.5 py-2 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer select-none
                    {{ $activeTab === 'breve' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
            >
                <span>📨 Breve</span>
            </a>
        @endif

        {{-- 3. KLIENTINFORMATION --}}
        <a
            href="{{ $tabRoutes['klientinformation'] ?? '#' }}"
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
            href="{{ $tabRoutes['historik'] ?? '#' }}"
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
            href="{{ $tabRoutes['bogholderi'] ?? '#' }}"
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
            href="{{ $tabRoutes['dokumenter'] ?? '#' }}"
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