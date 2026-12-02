<div class="space-y-6">

    {{-- NOTIFIKATION NÅR KREDITOR NETOP ER OPRETTET --}}
    @if($kreditor_lige_oprettet)
        <div 
            x-data="{ show: true }" 
            x-init="setTimeout(() => show = false, 5000)" 
            x-show="show" 
            x-transition.duration.300ms
            class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-900 rounded-2xl flex items-center justify-between shadow-sm"
        >
            <div class="flex items-center gap-3">
                <span class="text-xl">✨</span>
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-emerald-800">Succes!</h3>
                    <p class="text-xs text-emerald-700">Kreditor er netop blevet oprettet og du er stillet videre til detaljer.</p>
                </div>
            </div>

            <button @click="show = false" class="text-emerald-600 hover:text-emerald-900 font-bold text-xs p-1">
                ✕
            </button>
        </div>
    @endif

    {{-- TOP NAVIGATION / BREADCRUMB --}}
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-2 text-xs font-semibold text-slate-500">
            <a href="{{ route('kreditorer.index') }}" class="hover:text-slate-800 transition">Kreditorer</a>
            <span>/</span>
            <span class="text-slate-900 font-mono">#{{ $this->kreditor->id }}</span>
        </div>

        <div class="flex items-center gap-2">
            <a 
                href="{{ route('admin.sager.status.show', ['status' => 1, 'kreditor_id' => $kreditor->id]) }}"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 text-xs font-semibold rounded-xl shadow-xs transition cursor-pointer"
                title="Se sager for denne kreditor opdelt efter status"
            >
                <span>🏷️ Status oversigt</span>
            </a>

            <button 
                type="button"
                wire:click="$dispatch('edit-kreditor-modal', { id: {{ $this->kreditor->id }} })"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 text-xs font-semibold rounded-xl shadow-xs transition cursor-pointer"
            >
                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                <span>Rediger stamdata</span>
            </button>
        </div>
    </div>
    
    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">

        {{-- SIDEBAR: STAMDATA & HOVEDSAGSBEHANDLER --}}
        <div class="lg:col-span-1 space-y-6">

            <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-xs space-y-6 sticky top-6">
                
                {{-- OVERSKRIFT --}}
                <div class="space-y-1">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-100 text-[10px] font-bold uppercase tracking-wider">
                        Lotus ID: {{ $this->kreditor->lotusID ?? 'Mangler' }}
                    </span>
                    <h1 class="text-2xl font-bold text-slate-900 tracking-tight">
                        {{ $this->kreditor->navn }}
                    </h1>
                </div>

                {{-- NØGLETAL --}}
                <div class="space-y-2.5 text-xs border-t border-b border-slate-100 py-4">
                    <div class="flex justify-between items-center text-slate-600">
                        <span>Aktive sager</span>
                        <span class="font-bold text-slate-900 font-mono">{{ $sagerCount }}</span>
                    </div>

                    <div class="flex justify-between items-center text-slate-600">
                        <span>Brugere</span>
                        <span class="font-bold text-slate-900 font-mono">{{ $this->kreditor->users->count() }}</span>
                    </div>

                    <div class="flex justify-between items-center text-slate-600">
                        <span>Sagsbehandlere</span>
                        <span class="font-bold text-slate-900 font-mono">{{ $this->kreditor->sagsbehandlere->count() }}</span>
                    </div>
                </div>

                {{-- HOVEDSAGSBEHANDLER KORT --}}
                <div class="bg-slate-50/80 rounded-2xl border border-slate-200/80 p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Hovedsagsbehandler</span>
                        @if($this->kreditor->hovedsagsbehandler->isNotEmpty())
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                                Aktiv
                            </span>
                        @else
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-bold">
                                Ikke sat
                            </span>
                        @endif
                    </div>

                    @php
                        $currentHsb = $this->kreditor->hovedsagsbehandler->first();
                    @endphp

                    @if($currentHsb)
                        <div class="space-y-1">
                            <p class="text-sm font-bold text-slate-900">{{ $currentHsb->navn }}</p>
                            @if($currentHsb->email)
                                <p class="text-xs font-mono text-slate-500 truncate">{{ $currentHsb->email }}</p>
                            @endif
                        </div>

                        <div class="flex items-center gap-2 pt-2 border-t border-slate-200/60">
                            <button
                                type="button"
                                wire:click="$dispatch('open-sagsbehandler-edit', { id: {{ $currentHsb->id }}, kreditorId: {{ $kreditor->id }} })"
                                class="flex-1 px-3 py-1.5 bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 text-xs font-semibold rounded-xl shadow-xs transition cursor-pointer text-center">
                                Redigér
                            </button>
                        </div>
                    @else
                        <p class="text-xs text-slate-500 italic">Ingen hovedsagsbehandler valgt endnu.</p>
                        
                        <div class="flex items-center gap-2 pt-2 border-t border-slate-200/60">
                            <button
                                type="button"
                                wire:click="openSagsbehandlerModal"
                                class="w-full px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-xl shadow-xs transition cursor-pointer text-center"
                            >
                                Opret ny sagsbehandler
                            </button>
                        </div>
                    @endif
                </div>

                {{-- GENVEJE & ACTIONS --}}
                <div class="space-y-2">
                    <a 
                        href="{{ route('admin.sager.status.show', ['status' => 1, 'kreditor_id' => $this->kreditor->id]) }}"
                        class="w-full flex items-center justify-between px-3.5 py-2.5 bg-indigo-50/60 hover:bg-indigo-100/80 border border-indigo-200/60 rounded-xl text-xs font-semibold text-indigo-900 transition"
                    >
                        <span class="flex items-center gap-2">
                            <span>🏷️</span>
                            <span>Sager pr. status</span>
                        </span>
                        <svg class="w-4 h-4 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </a>

                    <a 
                        href="{{ route('kreditorer.sager', $this->kreditor) }}"
                        class="w-full flex items-center justify-between px-3.5 py-2.5 bg-slate-50 hover:bg-slate-100 border border-slate-200/60 rounded-xl text-xs font-semibold text-slate-700 transition"
                    >
                        <span>Vis samtlige sager</span>
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </a>

                    <a 
                        href="{{ route('sager.import.form', $this->kreditor) }}"
                        class="w-full flex items-center justify-between px-3.5 py-2.5 bg-slate-50 hover:bg-slate-100 border border-slate-200/60 rounded-xl text-xs font-semibold text-slate-700 transition"
                    >
                        <span>Importér sager</span>
                        <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    </a>
                </div>

                {{-- SLET KREDITOR KNAP --}}
                <div class="pt-4 border-t border-slate-100">
                    <button
                        type="button"
                        wire:click="requestDelete"
                        class="w-full flex items-center justify-center gap-2 px-3.5 py-2.5 bg-rose-50 hover:bg-rose-100 border border-rose-200/80 rounded-xl text-xs font-semibold text-rose-700 transition cursor-pointer"
                    >
                        <svg class="w-4 h-4 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                        <span>Slet kreditor</span>
                    </button>
                </div>

            </div>

        </div>

        {{-- MAIN CONTENT --}}
        <div class="lg:col-span-3 space-y-6">

            {{-- 1. BRUGERE --}}
            <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-slate-50/50">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wider">Tilknyttede Brugere</h2>
                        <p class="text-xs text-slate-500">Systembrugere med adgang til denne kreditors portal</p>
                    </div>

                    <button
                        type="button"
                        wire:click="$dispatch('open-user-create', { kreditorId: {{ $kreditor->id }} })"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-xl shadow-xs transition cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>Ny bruger</span>
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead class="bg-slate-50/50 text-slate-500 font-bold uppercase tracking-wider border-b border-slate-100">
                            <tr>
                                <th class="px-6 py-3">Navn</th>
                                <th class="px-6 py-3">E-mail</th>
                                <th class="px-6 py-3 text-right">Handlinger</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse($this->kreditor->users as $user)
                                <tr wire:key="user-{{ $user->id }}" class="hover:bg-slate-50/60 transition duration-150">
                                    <td class="px-6 py-3.5 font-semibold text-slate-900">{{ $user->name }}</td>
                                    <td class="px-6 py-3.5 font-mono text-slate-500">{{ $user->email }}</td>
                                    <td class="px-6 py-3.5 text-right font-medium">
                                        <x-table-actions 
                                            :id="$user->id" 
                                            editAction="$dispatch('open-user-edit', { id: {{ $user->id }} })"
                                            deleteAction="$dispatch('open-user-delete', { id: {{ $user->id }}, kreditorId: {{ $kreditor->id }} })"
                                        />
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-6 py-8 text-center text-slate-400">Ingen tilknyttede brugere endnu.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- 2. SAGSBEHANDLERE (Viser ALLE sagsbehandlere inkl. hovedsagsbehandler) --}}
            <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-slate-50/50">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wider">Tilknyttede Sagsbehandlere</h2>
                        <p class="text-xs text-slate-500">Kontaktpersoner og sagsbehandlere hos kreditoren</p>
                    </div>

                    <button
                        type="button"
                        wire:click="$dispatch('open-sagsbehandler-create', { kreditorId: {{ $kreditor->id }} })"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-xl shadow-xs transition cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>Ny sagsbehandler</span>
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead class="bg-slate-50/50 text-slate-500 font-bold uppercase tracking-wider border-b border-slate-100">
                            <tr>
                                <th class="px-6 py-3">Navn</th>
                                <th class="px-6 py-3">E-mail</th>
                                <th class="px-6 py-3">Telefon / Mobil</th>
                                <th class="px-6 py-3 text-right">Handlinger</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @php
                                $currentHsbId = $this->kreditor->hovedsagsbehandler->first()?->id;
                            @endphp

                            @forelse($this->kreditor->sagsbehandlere as $sagsbehandler)
                                <tr wire:key="sags-{{ $sagsbehandler->id }}" class="hover:bg-slate-50/60 transition duration-150">
                                    <td class="px-6 py-3.5 font-semibold text-slate-900 flex items-center gap-2">
                                        {{ $sagsbehandler->navn }}
                                        @if($sagsbehandler->id === $currentHsbId)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold">
                                                ⭐ Hovedsagsbehandler
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-3.5 font-mono text-slate-500">{{ $sagsbehandler->email ?? '-' }}</td>
                                    <td class="px-6 py-3.5 font-mono text-slate-500">
                                        {{ implode(' / ', array_filter([$sagsbehandler->tlf, $sagsbehandler->mobil])) ?: '-' }}
                                    </td>
                                    <td class="px-6 py-3.5 text-right font-medium">
                                        <x-table-actions 
                                            :id="$sagsbehandler->id" 
                                            editAction="$dispatch('open-sagsbehandler-edit', { id: {{ $sagsbehandler->id }}, kreditorId: {{ $kreditor->id }} })"
                                            deleteAction="$dispatch('open-sagsbehandler-delete', { id: {{ $sagsbehandler->id }}, kreditorId: {{ $kreditor->id }} })"
                                        />
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-6 py-8 text-center text-slate-400">Ingen tilknyttede sagsbehandlere endnu.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- 3. SENESTE SAGER --}}
            <div class="bg-white rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 bg-slate-50/50">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 uppercase tracking-wider">Seneste Sager</h2>
                        <p class="text-xs text-slate-500">Viser de seneste 10 sager for denne kreditor</p>
                    </div>

                    <div class="flex items-center gap-3">
                        <a
                            href="{{ route('admin.sager.status.show', ['status' => 1, 'kreditor_id' => $this->kreditor->id]) }}"
                            class="text-xs font-bold text-slate-600 hover:text-slate-900 transition"
                        >
                            🏷️ Status-opdelt &rarr;
                        </a>
                        <a
                            href="{{ route('kreditorer.sager', $this->kreditor) }}"
                            class="text-xs font-bold text-indigo-600 hover:text-indigo-800 transition"
                        >
                            Se alle {{ $sagerCount }} sager &rarr;
                        </a>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead class="bg-slate-50/50 text-slate-500 font-bold uppercase tracking-wider border-b border-slate-100">
                            <tr>
                                <th class="px-6 py-3">Sagsnr</th>
                                <th class="px-6 py-3">Debitor</th>
                                <th class="px-6 py-3">Status</th>
                                <th class="px-6 py-3 text-right">Handling</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-700">
                            @forelse($this->kreditor->sager as $sag)
                                <tr wire:key="sag-{{ $sag->id }}" class="hover:bg-slate-50/60 transition duration-150">
                                    <td class="px-6 py-3.5 font-mono font-semibold text-slate-900">{{ $sag->sagsnr ?? '#' . $sag->id }}</td>
                                    <td class="px-6 py-3.5 font-medium text-slate-800">
                                        {{ $sag->debitor->first()?->navn ?? $sag->debitor_navn ?? '-' }}
                                    </td>
                                    <td class="px-6 py-3.5">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200/60 font-semibold">
                                            {{ $sag->status ?? 'Aktiv' }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-3.5 text-right font-medium">
                                        <a
                                            href="{{ route('sager.edit', $sag) }}"
                                            class="inline-flex items-center gap-1 text-xs font-semibold text-indigo-600 hover:text-indigo-900 transition"
                                        >
                                            <span>Åbn sag</span>
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-6 py-8 text-center text-slate-400">Ingen sager fundet på denne kreditor.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- SAGS-IMPORT TILLADELSE --}}
            <div class="bg-slate-50/80 rounded-2xl border border-slate-200/80 p-4 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Sags-import</span>
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold {{ $this->kreditor->allowsCaseImport() ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-600 border border-slate-200' }}">
                        {{ $this->kreditor->allowsCaseImport() ? 'Tilladt' : 'Blokeret' }}
                    </span>
                </div>

                <button
                    type="button"
                    wire:click="toggleKreditorImport({{ $this->kreditor->id }})"
                    wire:loading.attr="disabled"
                    wire:target="toggleKreditorImport({{ $this->kreditor->id }})"
                    role="switch"
                    aria-checked="{{ $this->kreditor->allowsCaseImport() ? 'true' : 'false' }}"
                    class="w-full flex items-center justify-between pt-1 cursor-pointer disabled:opacity-50 group"
                >
                    <span class="text-xs font-semibold {{ $this->kreditor->allowsCaseImport() ? 'text-emerald-700' : 'text-slate-600' }}">
                        {{ $this->kreditor->allowsCaseImport() ? 'Import tilladt' : 'Import blokeret' }}
                    </span>

                    <span class="relative inline-flex h-5 w-9 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 {{ $this->kreditor->allowsCaseImport() ? 'bg-emerald-600' : 'bg-slate-300' }}">
                        <span
                            class="pointer-events-none inline-block h-4 w-4 rounded-full bg-white shadow transition-transform duration-200"
                            style="transform: translateX({{ $this->kreditor->allowsCaseImport() ? '1rem' : '0rem' }});"
                        ></span>
                    </span>
                </button>
            </div>
        </div>

        

    </div>

    {{-- ================================================================= --}}
    {{-- MODALER I BUNDEN --}}
    {{-- ================================================================= --}}

    {{-- 1. SLET KREDITOR MODAL --}}
    @if($showDeleteModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
            <div class="bg-white rounded-3xl shadow-2xl w-full max-w-md p-6 relative border border-slate-100 space-y-4">
                <button type="button" wire:click="closeModals" class="absolute top-4 right-4 text-slate-400 hover:text-slate-600 transition">&times;</button>
                <div class="flex items-center gap-3">
                    <div class="p-3 bg-rose-50 rounded-2xl text-rose-600 shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </div>
                    <div>
                        <h3 class="text-lg font-bold text-slate-900">Slet kreditor</h3>
                        <p class="text-xs font-semibold text-slate-500 font-mono">{{ $this->kreditor->navn }}</p>
                    </div>
                </div>

                @if($sagerCount > 0)
                    <div class="p-4 bg-amber-50 border border-amber-200 rounded-2xl space-y-3">
                        <p class="text-xs text-amber-800 font-medium">Kreditoren har {{ $sagerCount }} aktive sager. Vælg modtager og indtast sikkerhedskode:</p>
                        
                        <div class="space-y-1">
                            <select wire:model="transferToKreditorId" class="w-full rounded-xl border border-amber-200 bg-white px-3 py-2 text-xs text-slate-800 focus:outline-hidden">
                                <option value="">-- Vælg modtager-kreditor --</option>
                                @foreach($transferTargets as $target)
                                    <option value="{{ $target->id }}">{{ $target->navn }}</option>
                                @endforeach
                            </select>
                            @error('transferToKreditorId') <span class="text-[10px] text-rose-600 font-bold">{{ $message }}</span> @enderror
                        </div>

                        <div class="space-y-1">
                            <input 
                                type="password" 
                                wire:model="securityCode" 
                                placeholder="Indtast global sikkerhedskode" 
                                class="w-full rounded-xl border border-amber-200 bg-white px-3 py-2 text-xs text-slate-800 focus:outline-hidden"
                            >
                            @error('securityCode') <span class="text-[10px] text-rose-600 font-bold">{{ $message }}</span> @enderror
                        </div>
                    </div>
                @else
                    <p class="text-xs text-slate-600">Er du sikker på, at du vil slette denne kreditor? Handlingen kan ikke fortrydes.</p>
                @endif

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <button type="button" wire:click="closeModals" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-xl transition cursor-pointer">Annuller</button>
                    
                    <button 
                        type="button" 
                        wire:click="confirmDelete" 
                        wire:loading.attr="disabled"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2 text-xs font-semibold bg-rose-600 hover:bg-rose-700 text-white rounded-xl shadow-xs transition cursor-pointer disabled:opacity-50"
                    >
                        <svg wire:loading wire:target="confirmDelete" class="h-3.5 w-3.5 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        <span wire:loading.remove wire:target="confirmDelete">Slet kreditor</span>
                        <span wire:loading wire:target="confirmDelete">Arbejder...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- MODALER (Isoleret og lynhurtige) --}}
    @livewire('kreditor.kreditor-form-modal')
    @livewire('kreditor.sagsbehandler-form-modal')
    @livewire('kreditor.user-form-modal')

</div>