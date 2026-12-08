@props([
    'wireModel' => 'tekst',
    'value' => '',
    'navnTopMargin' => null,
    'datoMarginTop' => null,
    'emneTopMargin' => null,
    'bodyMarginTop' => 0,
    'navnFontSize' => null,
    'emneFontSize' => null,
    'bodyFontSize' => null,
    'fontFamily' => "'Century Schoolbook', Georgia, serif",
    'fontColor' => '#111827',
    'marginLeft' => 0,
    'marginRight' => 0,
    'linjeafstand' => '1.3',
    'beskyttet' => false,
    'height' => '420px',
])

@php
    $isProtected = (bool) $beskyttet;
@endphp

<div
    {{ $attributes->merge(['class' => 'flex flex-col relative']) }}
    x-data="wysiwygEditor({
        wireModel: @js($wireModel),
        initialValue: @js($value ?? ''),
        isProtected: @js($isProtected),
    })"
>
    {{-- WYSIWYG Værktøjslinje --}}
    <div class="flex items-center justify-between bg-slate-100 border border-slate-200 border-b-0 rounded-t-xl px-3 py-2 flex-wrap gap-2 print:hidden">
        <div class="flex items-center gap-1 p-2 bg-slate-100 rounded-t-xl flex-wrap">
            <button type="button" @click.prevent="format('bold')" class="px-2.5 py-1 bg-white hover:bg-slate-200 text-slate-800 rounded-lg text-xs font-bold border border-slate-300 shadow-2xs {{ $isProtected ? 'cursor-not-allowed opacity-60' : 'cursor-pointer' }}" title="Fed"><b>B</b></button>
            <button type="button" @click.prevent="format('italic')" class="px-2.5 py-1 bg-white hover:bg-slate-200 text-slate-800 rounded-lg text-xs italic border border-slate-300 shadow-2xs {{ $isProtected ? 'cursor-not-allowed opacity-60' : 'cursor-pointer' }}" title="Kursiv"><i>I</i></button>
            <button type="button" @click.prevent="format('underline')" class="px-2.5 py-1 bg-white hover:bg-slate-200 text-slate-800 rounded-lg text-xs underline border border-slate-300 shadow-2xs {{ $isProtected ? 'cursor-not-allowed opacity-60' : 'cursor-pointer' }}" title="Understreget"><u>U</u></button>

            <div class="h-4 w-px bg-slate-300 mx-1"></div>

            <button type="button" @click.prevent="format('justifyLeft')" class="px-2.5 py-1 bg-white hover:bg-slate-200 text-slate-800 rounded-lg text-xs font-bold border border-slate-300 shadow-2xs {{ $isProtected ? 'cursor-not-allowed opacity-60' : 'cursor-pointer' }}" title="Venstrejuster">⬅</button>
            <button type="button" @click.prevent="format('justifyCenter')" class="px-2.5 py-1 bg-white hover:bg-slate-200 text-slate-800 rounded-lg text-xs font-bold border border-slate-300 shadow-2xs {{ $isProtected ? 'cursor-not-allowed opacity-60' : 'cursor-pointer' }}" title="Centrer tekst">↔</button>
            <button type="button" @click.prevent="format('justifyRight')" class="px-2.5 py-1 bg-white hover:bg-slate-200 text-slate-800 rounded-lg text-xs font-bold border border-slate-300 shadow-2xs {{ $isProtected ? 'cursor-not-allowed opacity-60' : 'cursor-pointer' }}" title="Højrejuster">➡</button>

            <div class="h-4 w-px bg-slate-300 mx-1"></div>

            <button type="button" @click.prevent="format('insertUnorderedList')" class="px-2.5 py-1 bg-white hover:bg-slate-200 text-slate-800 rounded-lg text-xs font-bold border border-slate-300 shadow-2xs {{ $isProtected ? 'cursor-not-allowed opacity-60' : 'cursor-pointer' }}" title="Punktopstilling">List</button>

            <button
                type="button"
                @click.prevent="insertFlexRow()"
                class="px-2.5 py-1 bg-white hover:bg-slate-200 text-slate-800 rounded-lg text-xs font-bold border border-slate-300 shadow-2xs {{ $isProtected ? 'cursor-not-allowed opacity-60' : 'cursor-pointer' }}"
                title="Indsæt flex-række (display: flex)"
            >
                ↔ Flex-række
            </button>

            <button
                type="button"
                @click.prevent="insertTroOgLove()"
                class="px-2.5 py-1 bg-white hover:bg-slate-200 text-slate-800 rounded-lg text-xs font-bold border border-slate-300 shadow-2xs {{ $isProtected ? 'cursor-not-allowed opacity-60' : 'cursor-pointer' }}"
                title="Indsæt Tro og love-blok med præcis opstilling"
            >
                📜 Tro og love
            </button>

            <button
                type="button"
                @click.prevent="fixA4Layout()"
                class="px-2.5 py-1 bg-amber-50 hover:bg-amber-100 text-amber-900 rounded-lg text-xs font-bold border border-amber-300 shadow-2xs {{ $isProtected ? 'cursor-not-allowed opacity-60' : 'cursor-pointer' }}"
                title="Ryd position: absolute, for brede bokse og gamle editor-fejl til A4"
            >
                🛠️ Fix A4
            </button>

            <button
                type="button"
                @click.prevent="toggleHtmlCode()"
                class="px-3 py-1 rounded-lg text-xs font-bold border shadow-2xs cursor-pointer transition flex items-center gap-1.5"
                :class="showHtml ? 'bg-indigo-600 text-white border-indigo-700' : 'bg-white hover:bg-slate-200 text-slate-800 border-slate-300'"
                title="Vis eller skjul rå HTML-kode"
            >
                💻 <span x-text="showHtml ? 'Vis brev' : 'Vis kode'"></span>
            </button>
        </div>

        <div>
            @if($isProtected)
                <span class="text-xs text-rose-600 font-bold px-2.5 py-1 bg-rose-50 rounded-lg border border-rose-200 flex items-center gap-1 shadow-xs animate-pulse">
                    🚫 SKRIVEBESKYTTET (ADGANG NÆGTET)
                </span>
            @endif
        </div>
    </div>

    {{-- 1. Visuel WYSIWYG Editor --}}
    <div
        wire:ignore
        x-show="!showHtml"
        x-ref="editor"
        contenteditable="{{ $isProtected ? 'false' : 'true' }}"
        @if(!$isProtected)
            @input="syncToLivewire()"
            @blur="syncToLivewire()"
            @dragover.prevent
            @drop="handleDrop($event)"
        @endif
        @if($isProtected)
            @click="alert('🚫 Adgang forbudt: Denne brevskabelon er beskyttet mod ændringer.');"
        @endif
        class="outline-none border border-slate-200 rounded-b-xl p-4 overflow-y-auto transition-all {{ $isProtected ? 'bg-slate-100 text-slate-500 cursor-not-allowed select-none opacity-90' : 'bg-slate-50/50' }}"
        style="
            height: {{ $height }};
            font-family: {{ $fontFamily }};
            color: {{ $isProtected ? '#64748b' : $fontColor }};
            font-size: {{ $bodyFontSize ?: 9.5 }}pt;
            line-height: {{ $linjeafstand }};
            margin-top: {{ $bodyMarginTop }}cm;
            padding-left: {{ (int) ($marginLeft ?? 0) }}px;
            padding-right: {{ (int) ($marginRight ?? 0) }}px;
        "
    ></div>

    {{-- 2. Rå HTML-kodevisning --}}
    <textarea
        wire:ignore
        x-ref="htmlArea"
        x-show="showHtml"
        x-model="htmlContent"
        @input="updateFromTextarea()"
        @blur="updateFromTextarea()"
        class="w-full min-h-[620px] font-mono text-xs sm:text-sm outline-none border border-slate-200 rounded-b-xl p-5 overflow-y-auto bg-slate-900 text-emerald-400 transition-all resize-y shadow-inner leading-relaxed"
        style="height: 620px; margin-top: {{ $bodyMarginTop }}cm;"
    ></textarea>
</div>