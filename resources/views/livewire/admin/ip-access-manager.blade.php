<div class="space-y-5">
    {{-- Nuværende IP + hurtig-knap --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80">
        <div class="text-xs text-slate-600">
            Din registrerede IP-adresse:
            <span class="font-mono font-bold text-slate-900 ml-1">{{ $currentIp }}</span>
        </div>

        <button
            type="button"
            wire:click="addCurrentIp"
            class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs shadow-xs transition cursor-pointer shrink-0"
        >
            + Tilføj min nuværende IP
        </button>
    </div>

    @if (session()->has('status'))
        <div class="p-3 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-medium">
            ✓ {{ session('status') }}
        </div>
    @endif

    {{-- Adgangsregler (Toggles) --}}
    <div class="space-y-3 pt-1">
        <div class="flex items-center justify-between">
            <div>
                <span class="text-xs font-bold text-slate-800 block">Tillad kun danske IP-adresser (DK)</span>
                <span class="text-[11px] text-slate-500">Blokerer automatisk trafik fra udenlandske IP-adresser.</span>
            </div>
            <label class="relative inline-flex items-center cursor-pointer">
                <input type="checkbox" wire:model="denmarkOnly" class="sr-only peer">
                <div class="w-11 h-6 bg-slate-200 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
            </label>
        </div>
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 pt-1">
            <div class="flex items-center gap-2">
                <label for="filterAdminId" class="text-xs font-bold text-slate-700 shrink-0">
                    Filtrér på Admin:
                </label>
                <select
                    id="filterAdminId"
                    wire:model.live="filterAdminId"
                    class="rounded-xl border border-slate-200 bg-slate-50/50 px-3 py-1.5 text-xs focus:border-indigo-500 outline-none"
                >
                    <option value="">Alle brugere / regler</option>
                    @foreach(($adminUsers ?? collect()) as $admin)
                        <option value="{{ $admin->id }}">{{ $admin->name }}</option>
                    @endforeach
                </select>
            </div>

            @if(! is_null($filterAdminId))
                <button
                    type="button"
                    wire:click="resetAdminFilter"
                    class="text-xs font-bold text-indigo-600 hover:text-indigo-800 cursor-pointer self-start sm:self-auto"
                >
                    Nulstil filter
                </button>
            @endif
        </div>

        <div class="flex items-center justify-between pt-2 border-t border-slate-100">
            <div>
                <span class="text-xs font-bold text-slate-800 block">Kræv godkendt IP fra whitelist</span>
                <span class="text-[11px] text-slate-500">Kun IP-adresser og CIDR-intervaller på listen nedenfor må tilgå systemet.</span>
            </div>
            <label class="relative inline-flex items-center cursor-pointer">
                <input type="checkbox" wire:model="whitelistEnabled" class="sr-only peer">
                <div class="w-11 h-6 bg-slate-200 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
            </label>
        </div>

        <div class="flex items-center justify-between pt-2 border-t border-slate-100">
            <div>
                <span class="text-xs font-bold text-slate-800 block">Tillad lokale / private IP-adresser</span>
                <span class="text-[11px] text-slate-500">Tillader localhost og interne netværk (127.0.0.1, 10.x, 192.168.x).</span>
            </div>
            <label class="relative inline-flex items-center cursor-pointer">
                <input type="checkbox" wire:model="allowLocalIps" class="sr-only peer">
                <div class="w-11 h-6 bg-slate-200 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
            </label>
        </div>

        <div>
            <label for="targetAdminId" class="block text-xs font-bold text-slate-700">
                Tilknyt til Admin-bruger (valgfrit)
            </label>
            <select id="targetAdminId" wire:model="targetAdminId" class="mt-1 block w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2 text-xs focus:border-indigo-500 outline-none">
                <option value="">-- Standard (egen / global whitelist) --</option>
                @foreach(($adminUsers ?? collect()) as $admin)
                    <option value="{{ $admin->id }}">{{ $admin->name }} ({{ $admin->email }})</option>
                @endforeach
            </select>
            @error('targetAdminId')
                <p class="mt-1 text-rose-500 text-[11px]">{{ $message }}</p>
            @enderror
        </div>

        <div class="pt-2">
            <button
                type="button"
                wire:click="saveSettings"
                class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-xs transition cursor-pointer"
            >
                💾 Gem IP- & Landeregler
            </button>
        </div>
    </div>

    {{-- Tilføj IP / CIDR --}}
    <div class="pt-4 border-t border-slate-100 space-y-3">
        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
            Godkendte IP-adresser & CIDR-intervaller
        </label>

        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
            <div class="sm:col-span-5">
                <input
                    type="text"
                    wire:model="ipOrCidr"
                    placeholder="f.eks. 80.160.0.1 eller 80.160.0.0/16"
                    class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono bg-slate-50/50 focus:border-indigo-500 outline-none"
                >
                @error('ipOrCidr')
                    <span class="text-rose-500 text-[11px] mt-1 block">{{ $message }}</span>
                @enderror
            </div>

            <div class="sm:col-span-4">
                <input
                    type="text"
                    wire:model="label"
                    placeholder="Beskrivelse (f.eks. Kontor)"
                    class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs bg-slate-50/50 focus:border-indigo-500 outline-none"
                >
                @error('label')
                    <span class="text-rose-500 text-[11px] mt-1 block">{{ $message }}</span>
                @enderror
            </div>

            <div class="sm:col-span-3">
                <button
                    type="button"
                    wire:click="addRule"
                    class="w-full px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs shadow-xs transition cursor-pointer"
                >
                    + Tilføj IP
                </button>
            </div>
        </div>

        {{-- Tabel over whitelist-regler --}}
        <div class="overflow-x-auto rounded-2xl border border-slate-200/80">
            <table class="min-w-full text-xs text-left">
                <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold uppercase text-[10px]">
                    <tr>
                        <th class="py-2.5 px-3.5">IP / CIDR</th>
                        <th class="py-2.5 px-3.5">Bruger</th>
                        <th class="py-2.5 px-3.5">Rolle</th>
                        <th class="py-2.5 px-3.5">Beskrivelse</th>
                        <th class="py-2.5 px-3.5">Status</th>
                        <th class="py-2.5 px-3.5 text-right">Handlinger</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse (($rules ?? collect()) as $rule)
                        @php
                            $roleNames = $rule->user?->roles?->pluck('name')->filter()->implode(', ');
                        @endphp
                        <tr wire:key="rule-{{ $rule->id }}" class="hover:bg-slate-50/60">
                            <td class="py-2.5 px-3.5 font-mono font-semibold text-slate-900">{{ $rule->ip_or_cidr }}</td>
                            <td class="py-2.5 px-3.5 text-slate-700 font-medium">
                                {{ $rule->user?->name ?? '—' }}
                            </td>
                            <td class="py-2.5 px-3.5 text-slate-600">
                                @if ($roleNames)
                                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200">
                                        {{ $roleNames }}
                                    </span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3.5 text-slate-600">{{ $rule->label ?: '—' }}</td>
                            <td class="py-2.5 px-3.5">
                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full {{ $rule->is_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500' }}">
                                    {{ $rule->is_active ? '✓ Aktiv' : 'Inaktiv' }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3.5 text-right space-x-3">
                                <button
                                    type="button"
                                    wire:click="toggleRule({{ $rule->id }})"
                                    class="text-indigo-600 hover:text-indigo-800 font-bold cursor-pointer"
                                >
                                    {{ $rule->is_active ? 'Deaktiver' : 'Aktiver' }}
                                </button>
                                <button
                                    type="button"
                                    wire:click="deleteRule({{ $rule->id }})"
                                    class="text-rose-600 hover:text-rose-800 font-bold cursor-pointer"
                                >
                                    Slet
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-4 text-center text-slate-400">
                                Ingen IP-regler tilføjet endnu.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Blacklist: blokerede IP-adresser & CIDR-intervaller --}}
    <div class="pt-5 border-t border-slate-100 space-y-3">
        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">
            Blokerede IP-adresser & CIDR-intervaller (Blacklist)
        </label>

        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
            <div class="sm:col-span-5">
                <input
                    type="text"
                    wire:model="blacklistIpOrCidr"
                    placeholder="f.eks. 185.220.101.4 eller 185.220.101.0/24"
                    class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-mono bg-slate-50/50 focus:border-rose-500 outline-none"
                >
                @error('blacklistIpOrCidr')
                    <span class="text-rose-500 text-[11px] mt-1 block">{{ $message }}</span>
                @enderror
            </div>

            <div class="sm:col-span-4">
                <input
                    type="text"
                    wire:model="blacklistLabel"
                    placeholder="Årsag / beskrivelse (f.eks. Gentagne login-forsøg)"
                    class="w-full rounded-xl border border-slate-200 px-3.5 py-2 text-xs bg-slate-50/50 focus:border-rose-500 outline-none"
                >
                @error('blacklistLabel')
                    <span class="text-rose-500 text-[11px] mt-1 block">{{ $message }}</span>
                @enderror
            </div>

            <div class="sm:col-span-3">
                <button
                    type="button"
                    wire:click="addBlacklistRule"
                    class="w-full px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs shadow-xs transition cursor-pointer"
                >
                    + Blokér IP
                </button>
            </div>
        </div>

        {{-- Tabel over blacklist-regler --}}
        <div class="overflow-x-auto rounded-2xl border border-slate-200/80">
            <table class="min-w-full text-xs text-left">
                <thead class="bg-slate-50 border-b border-slate-200 text-slate-600 font-bold uppercase text-[10px]">
                    <tr>
                        <th class="py-2.5 px-3.5">IP / CIDR</th>
                        <th class="py-2.5 px-3.5">Årsag</th>
                        <th class="py-2.5 px-3.5">Status</th>
                        <th class="py-2.5 px-3.5 text-right">Handlinger</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse (($blacklistRules ?? collect()) as $rule)
                        <tr wire:key="blacklist-rule-{{ $rule->id }}" class="hover:bg-slate-50/60">
                            <td class="py-2.5 px-3.5 font-mono font-semibold text-slate-900">{{ $rule->ip_or_cidr }}</td>
                            <td class="py-2.5 px-3.5 text-slate-600">{{ $rule->label ?: '—' }}</td>
                            <td class="py-2.5 px-3.5">
                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full {{ $rule->is_active ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-slate-100 text-slate-500' }}">
                                    {{ $rule->is_active ? 'Blokeret' : 'Inaktiv' }}
                                </span>
                            </td>
                            <td class="py-2.5 px-3.5 text-right space-x-3">
                                <button
                                    type="button"
                                    wire:click="toggleBlacklistRule({{ $rule->id }})"
                                    class="text-indigo-600 hover:text-indigo-800 font-bold cursor-pointer"
                                >
                                    {{ $rule->is_active ? 'Deaktiver' : 'Aktiver' }}
                                </button>
                                <button
                                    type="button"
                                    wire:click="deleteBlacklistRule({{ $rule->id }})"
                                    class="text-rose-600 hover:text-rose-800 font-bold cursor-pointer"
                                >
                                    Slet
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-4 text-center text-slate-400">
                                Ingen blokerede IP-adresser tilføjet endnu.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>