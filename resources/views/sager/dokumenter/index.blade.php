<x-layouts.app title="Dokumenter - Sag {{ $sag->sagsnr }}">

    <div class="relative rounded-3xl p-6 sm:p-8 space-y-6 transition-colors duration-200 border border-slate-200/60 shadow-xs"
         style="background-color: var(--theme-sag-editor-wrapper-bg);">

        {{-- TOP NAVIGATION / TILBAGE KNAPPER --}}
        <div class="flex items-center justify-between gap-4 pb-2 border-b border-slate-100">
            <div class="flex items-center gap-2">
                @role('Kreditor')
                    <a
                        href="{{ route('kreditor.sag.view', $sag->id) }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition shadow-xs"
                    >
                        <span>&larr; Tilbage til sag</span>
                    </a>
                    <a
                        href="{{ route('kreditor.sager.index') }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition shadow-xs"
                    >
                        <span>📂 Sagsoversigt</span>
                    </a>
                @else
                    <a
                        href="{{ route('medarbejder.sager.edit', $sag->id) }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition shadow-xs"
                    >
                        <span>&larr; Tilbage til sag</span>
                    </a>
                    <a
                        href="{{ route('medarbejder.sager.index') }}"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold transition shadow-xs"
                    >
                        <span>📂 Sagsoversigt</span>
                    </a>
                @endrole
            </div>
        </div>

        {{-- FÆLLES HEADER + SAG-TABS --}}
        @include('livewire.sager.partials.sag-header', [
            'sag' => $sag,
            'activeTab' => 'dokumenter',
            'title' => 'Sag #' . $sag->sagsnr . ' – Dokumenter',
        ])

        <div style="background-color: var(--theme-sag-editor-bg);"
             class="rounded-2xl border border-slate-200/80 p-6 shadow-sm transition-colors duration-200 space-y-6">

            <div class="flex justify-between items-center">
                <h2 class="text-lg font-bold text-slate-800">
                    Dokumenter - Sag {{ $sag->sagsnr }}
                </h2>

                @if(isset($dokumenter) && $dokumenter->isNotEmpty())
                    <a href="{{ route('sager.dokumenter.downloadAll', $sag) }}"
                       class="px-4 py-2 bg-slate-800 text-white rounded-lg text-sm font-semibold hover:bg-slate-700 transition flex items-center gap-2">
                        <span>⬇ Download alt (.zip)</span>
                    </a>
                @endif
            </div>

            {{-- Upload-formular --}}
            @role('Admin|Medarbejder|Kreditor')
                <form action="{{ route('sager.dokumenter.store', $sag) }}"
                      method="POST"
                      enctype="multipart/form-data"
                      class="bg-white p-6 rounded-xl shadow border border-slate-200 flex flex-wrap items-center gap-4">
                    @csrf

                    <input type="file" name="file" required class="text-sm text-slate-600">
                    <button type="submit"
                            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-sm font-semibold transition cursor-pointer">
                        Upload
                    </button>
                </form>
            @endrole

            {{-- Dokumentliste --}}
            <div class="bg-white rounded-xl shadow border border-slate-200 divide-y">
                @forelse($dokumenter as $dok)
                    <div class="p-4 flex justify-between items-center gap-4">
                        <div>
                            <div class="font-semibold text-slate-800">{{ $dok->file_name }}</div>
                            <div class="text-xs text-slate-500">
                                {{ number_format(($dok->file_size ?? 0) / 1024, 2) }} KB
                                – {{ optional($dok->uploaded_date)->format('d-m-Y H:i') }}
                            </div>
                        </div>

                        @php
                            $ext = strtolower(pathinfo($dok->file_name, PATHINFO_EXTENSION));
                            $isPdf = $ext === 'pdf';
                            $isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'webp']);
                            $fileUrl = route('sager.dokumenter.download', [$sag->id, $dok->id]);
                        @endphp
                        <div class="flex items-center gap-4 shrink-0">
                            @if($isPdf || $isImage)
                                <button type="button"
                                        @click="$dispatch('open-preview', { url: '{{ $fileUrl }}', name: '{{ $dok->file_name }}', type: '{{ $isPdf ? 'pdf' : 'image' }}' })"
                                        class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1 cursor-pointer">
                                    <span>👁️</span> Vis
                                </button>
                            @endif

                            <a href="{{ route('sager.dokumenter.download', [$sag, $dok]) }}"
                               class="text-blue-600 hover:underline text-sm font-semibold">
                                Download
                            </a>

                            @role('Admin|Medarbejder')
                                <button type="button"
                                        @click="$dispatch('open-delete-modal', { url: '{{ route('sager.dokumenter.destroy', [$sag, $dok]) }}', name: '{{ $dok->file_name }}' })"
                                        class="text-rose-600 hover:text-rose-800 text-sm font-semibold transition cursor-pointer">
                                    Slet
                                </button>
                            @endrole
                        </div>
                    </div>
                @empty
                    <div class="p-6 text-center text-slate-400 text-sm">
                        Ingen dokumenter fundet på denne sag endnu.
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- PREVIEW / LÆSER MODAL --}}
    <div x-data="{
            showPreview: false,
            fileUrl: '',
            fileName: '',
            fileType: ''
         }"
         @open-preview.window="
            showPreview = true;
            fileUrl = $event.detail.url;
            fileName = $event.detail.name;
            fileType = $event.detail.type;
         "
         x-show="showPreview"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/85 backdrop-blur-md p-4"
         style="display: none;">
        <div class="bg-white rounded-3xl shadow-2xl w-full max-w-5xl h-[85vh] flex flex-col overflow-hidden border border-slate-100"
             @click.outside="showPreview = false">

            <div class="px-6 py-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between shrink-0">
                <div class="flex items-center gap-3">
                    <span class="text-xl" x-text="fileType === 'pdf' ? '📄' : '🖼️'"></span>
                    <div>
                        <h3 class="text-xs font-bold text-slate-900 truncate max-w-md" x-text="fileName"></h3>
                        <span class="text-[10px] text-slate-400">Forhåndsvisning</span>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <a :href="fileUrl" download class="px-3.5 py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5">
                        <span>⬇️</span> Download
                    </a>
                    <button @click="showPreview = false" class="w-8 h-8 rounded-xl bg-slate-200 hover:bg-slate-300 text-slate-700 flex items-center justify-center font-bold transition cursor-pointer">
                        &times;
                    </button>
                </div>
            </div>

            <div class="flex-1 bg-slate-900/5 p-4 flex items-center justify-center overflow-auto">
                <template x-if="fileType === 'pdf'">
                    <object :data="fileUrl" type="application/pdf" class="w-full h-full rounded-2xl border border-slate-200 bg-white shadow-inner">
                        <div class="p-8 text-center space-y-3">
                            <p class="text-xs text-slate-600">Din browser understøtter ikke direkte visning af PDF-filer.</p>
                            <a :href="fileUrl" download class="px-4 py-2 bg-indigo-600 text-white rounded-xl text-xs font-bold inline-block">Download PDF i stedet</a>
                        </div>
                    </object>
                </template>

                <template x-if="fileType === 'image'">
                    <img :src="fileUrl" class="max-h-full max-w-full object-contain rounded-2xl shadow-md bg-white p-2">
                </template>
            </div>
        </div>
    </div>

    {{-- SLET BEKRÆFTELSES MODAL --}}
    <div x-data="{
            showDeleteModal: false,
            deleteUrl: '',
            fileName: ''
         }"
         @open-delete-modal.window="
            showDeleteModal = true;
            deleteUrl = $event.detail.url;
            fileName = $event.detail.name;
         "
         x-show="showDeleteModal"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/85 backdrop-blur-md p-4"
         style="display: none;"
         x-transition.opacity>
        <div class="bg-white rounded-3xl shadow-2xl w-full max-w-md p-6 text-center space-y-4 border border-slate-100"
             @click.outside="showDeleteModal = false"
             x-transition.scale>

            <div class="w-12 h-12 bg-rose-50 text-rose-600 rounded-2xl flex items-center justify-center mx-auto text-xl shadow-inner font-bold">
                ⚠️
            </div>

            <div>
                <h3 class="text-base font-bold text-slate-900">Vil du slette dokumentet?</h3>
                <p class="text-xs text-slate-500 mt-1">Du er ved at slette <strong class="text-slate-700" x-text="fileName"></strong>. Denne handling kan ikke angres.</p>
            </div>

            <div class="flex items-center gap-3 pt-2">
                <button @click="showDeleteModal = false" type="button" class="flex-1 px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition cursor-pointer">
                    Annuller
                </button>

                <form :action="deleteUrl" method="POST" class="flex-1">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="w-full px-4 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold transition shadow-xs cursor-pointer">
                        Ja, slet dokument
                    </button>
                </form>
            </div>
        </div>
    </div>

</x-layouts.app>