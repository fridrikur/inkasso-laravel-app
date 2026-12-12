<div class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-b border-slate-100 p-6 bg-slate-50/50">
        <div>
            <h2 class="text-base font-bold text-slate-900">💬 Autotekster</h2>
            <p class="text-xs text-slate-500">Administrer skabelontekster og sags-dialog beskeder.</p>
        </div>

        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
            @if(property_exists($this, 'search'))
                <input
                    type="search"
                    wire:model.live.debounce.400ms="search"
                    placeholder="Søg autotekst..."
                    class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs text-slate-800 shadow-2xs focus:border-indigo-500 focus:outline-none"
                >
            @endif

            <button
                type="button"
                wire:click="openCreateModal"
                class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white shadow-2xs hover:bg-indigo-700 transition cursor-pointer shrink-0"
            >
                <span>+ Ny autotekst</span>
            </button>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-100 text-left text-sm">
            <thead class="bg-slate-50 text-xs font-bold uppercase tracking-wider text-slate-500">
                <tr>
                    <th class="px-6 py-3.5">Autotekst</th>
                    <th class="px-6 py-3.5">Dato</th>
                    <th class="px-6 py-3.5 text-right w-32">Handlinger</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
                @forelse ($autotekster as $item)
                    <tr wire:key="auto-{{ $item->id }}" class="hover:bg-slate-50/50 transition">
                        <td class="px-6 py-4 font-semibold text-slate-900 w-3/5">
                            <button
                                type="button"
                                wire:click="openEditModal({{ $item->id }})"
                                class="hover:text-indigo-600 transition text-left cursor-pointer line-clamp-2"
                            >
                                {{ $item->tekst }}
                            </button>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-xs text-slate-500 font-mono w-1/4">
                            {{ $item->dato }}
                        </td>
                        <td class="px-6 py-4 text-right whitespace-nowrap w-32">
                            <div class="flex items-center justify-end gap-1.5">
                                <x-table-actions
                                    :id="$item->id"
                                    editAction="openEditModal"
                                    deleteAction="confirmDelete"
                                />
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-6 py-10 text-center text-slate-400 text-xs">
                            Ingen autotekster fundet.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if(method_exists($autotekster, 'links'))
        <div class="border-t border-slate-100 px-6 py-4 bg-slate-50/40">
            {{ $autotekster->links() }}
        </div>
    @endif
</div>