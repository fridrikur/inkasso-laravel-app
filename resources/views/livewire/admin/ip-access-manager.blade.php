<div class="max-w-4xl mx-auto p-6 space-y-6">
    <div class="flex items-center justify-between bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
        <div>
            <h1 class="text-lg font-semibold text-slate-900">IP- og landeadgangskontrol</h1>
            <p class="text-sm text-slate-600">Din registrerede IP-adresse: <span class="font-mono font-semibold">{{ $currentIp }}</span></p>
        </div>
        <button
            type="button"
            wire:click="addCurrentIp"
            class="px-3.5 py-2 text-sm font-medium rounded-lg bg-slate-800 text-white hover:bg-slate-700"
        >
            Tilføj min IP
        </button>
    </div>

    @if (session()->has('status'))
        <div class="p-3.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
            {{ session('status') }}
        </div>
    @endif

    <form wire:submit="saveSettings" class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm space-y-4">
        <h2 class="text-base font-semibold text-slate-900">Adgangsregler</h2>

        <label class="flex items-center gap-3 text-sm text-slate-800">
            <input type="checkbox" wire:model="denmarkOnly" class="rounded border-slate-300">
            <span>Tillad kun danske IP-adresser (DK)</span>
        </label>

        <label class="flex items-center gap-3 text-sm text-slate-800">
            <input type="checkbox" wire:model="whitelistEnabled" class="rounded border-slate-300">
            <span>Kræv at IP'en står på whitelist-listen nedenfor</span>
        </label>

        <label class="flex items-center gap-3 text-sm text-slate-800">
            <input type="checkbox" wire:model="allowLocalIps" class="rounded border-slate-300">
            <span>Tillad lokale / private IP-adresser (anbefales under lokal udvikling)</span>
        </label>

        <div class="pt-2">
            <button
                type="submit"
                class="px-4 py-2 text-sm font-medium rounded-lg bg-indigo-600 text-white hover:bg-indigo-500"
            >
                Gem indstillinger
            </button>
        </div>
    </form>

    <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm space-y-4">
        <h2 class="text-base font-semibold text-slate-900">Godkendte IP-adresser / CIDR</h2>

        <form wire:submit="addRule" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <input
                    type="text"
                    wire:model="ipOrCidr"
                    placeholder="f.eks. 80.160.0.1 eller 80.160.0.0/16"
                    class="w-full rounded-lg border-slate-300 text-sm"
                >
                @error('ipOrCidr') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
            </div>
            <div>
                <input
                    type="text"
                    wire:model="label"
                    placeholder="Label (valgfrit, f.eks. Kontor)"
                    class="w-full rounded-lg border-slate-300 text-sm"
                >
                @error('label') <span class="text-xs text-rose-600">{{ $message }}</span> @enderror
            </div>
            <div>
                <button
                    type="submit"
                    class="w-full px-4 py-2 text-sm font-medium rounded-lg bg-indigo-600 text-white hover:bg-indigo-500"
                >
                    Tilføj regel
                </button>
            </div>
        </form>

        <div class="overflow-x-auto pt-2">
            <table class="min-w-full text-sm text-left">
                <thead class="border-b border-slate-200 text-slate-500">
                    <tr>
                        <th class="py-2 pr-4">IP / CIDR</th>
                        <th class="py-2 pr-4">Label</th>
                        <th class="py-2 pr-4">Status</th>
                        <th class="py-2 text-right">Handlinger</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rules as $rule)
                        <tr>
                            <td class="py-2.5 pr-4 font-mono">{{ $rule->ip_or_cidr }}</td>
                            <td class="py-2.5 pr-4 text-slate-700">{{ $rule->label ?: '—' }}</td>
                            <td class="py-2.5 pr-4">
                                <span class="px-2 py-0.5 text-xs rounded-full {{ $rule->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $rule->is_active ? 'Aktiv' : 'Inaktiv' }}
                                </span>
                            </td>
                            <td class="py-2.5 text-right space-x-2">
                                <button
                                    type="button"
                                    wire:click="toggleRule({{ $rule->id }})"
                                    class="text-indigo-600 hover:underline"
                                >
                                    {{ $rule->is_active ? 'Deaktiver' : 'Aktiver' }}
                                </button>
                                <button
                                    type="button"
                                    wire:click="deleteRule({{ $rule->id }})"
                                    class="text-rose-600 hover:underline"
                                >
                                    Slet
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="py-4 text-center text-slate-500">Ingen IP-regler oprettet endnu.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>