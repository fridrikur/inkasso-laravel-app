@php
    $tabs = [
        'overview'        => ['label' => 'Overblik',          'icon' => '📊'],
        'takeovers'       => ['label' => 'Live & Overtagelse','icon' => '🔄', 'badge' => $this->urgentRequests->count()],
        'security'        => ['label' => 'Sikkerhed & IP',    'icon' => '🛡️'],
        'unhandled'       => ['label' => 'Ubehandlede',       'icon' => '📥'],
        'incoming'        => ['label' => 'Indkomne',          'icon' => '📨'],
        'live_editing'    => ['label' => 'Under behandling',  'icon' => '✍️'],
        'unread_messages' => ['label' => 'Ulæste beskeder',   'icon' => '💬'],
        'sager'           => ['label' => 'Alle sager',        'icon' => '📁'],
        'users'           => ['label' => 'Brugere & Roller',  'icon' => '👥'],
        'warnings'        => ['label' => 'Systemstatus',      'icon' => '⚠️', 'badge' => count($systemWarnings ?? [])],
    ];
@endphp

<div class="flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200 bg-white p-2 shadow-xs">
    @foreach ($tabs as $key => $tab)
        <button
            type="button"
            wire:click="setTab('{{ $key }}')"
            class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-xs font-bold transition cursor-pointer
                {{ $activeTab === $key
                    ? 'bg-indigo-600 text-white shadow-xs'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}"
        >
            <span>{{ $tab['icon'] }}</span>
            <span>{{ $tab['label'] }}</span>

            @if (! empty($tab['badge']) && $tab['badge'] > 0)
                <span class="rounded-full px-2 py-0.5 text-[10px] font-extrabold
                    {{ $activeTab === $key ? 'bg-white/20 text-white' : 'bg-amber-100 text-amber-800' }}">
                    {{ $tab['badge'] }}
                </span>
            @endif
        </button>
    @endforeach
</div>