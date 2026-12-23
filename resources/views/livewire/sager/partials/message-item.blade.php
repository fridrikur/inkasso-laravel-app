@php
    $isOwn = (int) ($msg->sender_id ?? 0) === (int) auth()->id();
    $senderName = $msg->sender?->name ?? 'System';
    $dateValue = $msg->dato ?? $msg->created_at;
    $formattedDate = $dateValue ? \Carbon\Carbon::parse($dateValue)->format('d-m-Y H:i') : '';
    $isEditing = isset($editingMessageId) && (int) $editingMessageId === (int) $msg->id;
@endphp

<div class="p-4 rounded-2xl border mb-3 transition-all {{ $isOwn ? 'bg-indigo-50/80 border-indigo-100 ml-6' : 'bg-white border-slate-200 mr-6 shadow-sm' }}">
    <div class="flex items-center justify-between gap-3 mb-1.5">
        <div class="flex items-center gap-2 min-w-0">
            <span class="text-sm font-bold truncate {{ $isOwn ? 'text-indigo-900' : 'text-slate-800' }}">
                👤 {{ $senderName }}
            </span>

            @if(! empty($msg->copied_to_klientinfo))
                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 border border-indigo-200 shrink-0">
                    Delt med klient
                </span>
            @endif
        </div>

        <div class="flex items-center gap-3 shrink-0">
            @if($formattedDate !== '')
                <span class="text-xs text-slate-400">
                    {{ $formattedDate }}
                </span>
            @endif

            @unless($isEditing)
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        wire:click="editMessage({{ $msg->id }})"
                        class="text-xs text-indigo-600 hover:text-indigo-800 font-bold cursor-pointer"
                    >
                        Rediger
                    </button>

                    <button
                        type="button"
                        wire:click="confirmDeleteMessage({{ $msg->id }})"
                        class="text-xs text-rose-600 hover:text-rose-800 font-bold cursor-pointer"
                        title="Flyt til papirkurv"
                    >
                        🗑 Slet
                    </button>
                </div>
            @endunless
        </div>
    </div>

    @if($isEditing)
        <div class="space-y-2 mt-2">
            <textarea
                wire:model="editingText"
                rows="3"
                class="w-full rounded-xl border border-indigo-300 bg-white p-3 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/10"
            ></textarea>

            <div class="flex justify-end gap-2">
                <button
                    type="button"
                    wire:click="cancelEdit"
                    class="px-3.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold text-sm rounded-lg transition cursor-pointer"
                >
                    Annuller
                </button>
                <button
                    type="button"
                    wire:click="updateMessage"
                    class="px-3.5 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm rounded-lg shadow-sm transition cursor-pointer"
                >
                    Gem ændringer
                </button>
            </div>
        </div>
    @else
        <p class="text-sm text-slate-700 whitespace-pre-wrap leading-relaxed">{!! trim((string) $msg->tekst) !!}</p>
    @endif
</div>