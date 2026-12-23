<div class="relative rounded-3xl p-6 sm:p-8 space-y-6 transition-colors duration-200 border border-slate-200/60 shadow-xs"
     style="background-color: var(--theme-sag-editor-wrapper-bg);">

    @include('livewire.sager.sag-header', [
        'sag' => $sag,
        'activeTab' => 'dokumenter',
        'title' => 'Sag #' . $sag->sagsnr . ' – Dokumenter',
    ])

    <div style="background-color: var(--theme-sag-editor-bg);"
         class="rounded-2xl border border-slate-200/80 p-6 shadow-sm transition-colors duration-200 space-y-6">
        <div>
            @if($sag && $sag->exists)
                <div class="space-y-6">
                    @hasanyrole('Admin|Medarbejder|Kreditor')
                        <form wire:submit.prevent="uploadDokument" class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-2">
                            <div class="flex flex-wrap items-center gap-4">
                                <input
                                    type="file"
                                    wire:model="newDokument"
                                    class="text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 cursor-pointer"
                                >
                                <button
                                    type="submit"
                                    wire:loading.attr="disabled"
                                    wire:target="newDokument,uploadDokument"
                                    class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white font-bold text-xs rounded-xl shadow-xs transition cursor-pointer"
                                >
                                    <span wire:loading.remove wire:target="uploadDokument">Upload Dokument</span>
                                    <span wire:loading wire:target="uploadDokument">Uploader...</span>
                                </button>
                            </div>
                            <div wire:loading wire:target="newDokument" class="text-xs text-slate-500">
                                Klargør fil...
                            </div>
                            @error('newDokument')
                                <span class="text-rose-600 text-xs mt-1 block">{{ $message }}</span>
                            @enderror
                        </form>
                    @endhasanyrole

                    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm divide-y divide-slate-100">
                        @forelse($dokumenter as $dok)
                            <div class="p-4 flex justify-between items-center gap-4" wire:key="dok-{{ $dok->id }}">
                                <div>
                                    <div class="font-bold text-slate-800 text-xs">{{ $dok->file_name }}</div>
                                    <div class="text-[11px] text-slate-400">
                                        {{ number_format(($dok->file_size ?? 0) / 1024, 2) }} KB
                                        – {{ optional($dok->uploaded_date)->format('d-m-Y H:i') }}
                                    </div>
                                </div>

                                <div class="flex items-center gap-3 shrink-0">
                                    <a
                                        href="{{ route('sager.dokumenter.download', [$sag, $dok]) }}"
                                        class="text-indigo-600 hover:underline text-xs font-bold"
                                    >
                                        Download
                                    </a>

                                    @hasanyrole('Admin|Medarbejder')
                                        <button
                                            type="button"
                                            wire:click="deleteDokument({{ $dok->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="deleteDokument({{ $dok->id }})"
                                            class="text-rose-500 hover:text-rose-700 text-xs font-bold cursor-pointer"
                                        >
                                            Slet
                                        </button>
                                    @endhasanyrole
                                </div>
                            </div>
                        @empty
                            <div class="p-8 text-center text-slate-400 text-xs">
                                Ingen dokumenter tilknyttet denne sag endnu.
                            </div>
                        @endforelse
                    </div>
                </div>
            @else
                <div class="p-8 text-center text-slate-400 text-xs bg-slate-50 rounded-2xl">
                    Du skal gemme sagen som kladde, før du kan uploade dokumenter.
                </div>
            @endif
        </div>
    </div>
</div>