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

@once
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('wysiwygEditor', ({ wireModel, initialValue, isProtected }) => ({
                showHtml: false,
                htmlContent: '',
                isProtected: Boolean(isProtected),
                wireModel,
                isSyncingFromLivewire: false,

                init() {
                    const startHtml = this.$wire?.get(this.wireModel) ?? initialValue ?? '';
                    if (this.$refs.editor) {
                        this.$refs.editor.innerHTML = startHtml;
                    }
                    this.htmlContent = startHtml;

                    if (this.$wire && this.wireModel) {
                        this.$watch(`$wire.${this.wireModel}`, (newVal) => {
                            if (this.isSyncingFromLivewire) return;

                            const nextHtml = newVal ?? '';
                            const activeEl = document.activeElement;
                            const isEditingEditor = this.$refs.editor && this.$refs.editor.contains(activeEl);
                            const isEditingTextarea = this.$refs.htmlArea && activeEl === this.$refs.htmlArea;

                            if (!isEditingEditor && this.$refs.editor && this.$refs.editor.innerHTML !== nextHtml) {
                                this.$refs.editor.innerHTML = nextHtml;
                            }

                            if (!isEditingTextarea && this.htmlContent !== nextHtml) {
                                this.htmlContent = this.showHtml ? this.formatHtml(nextHtml) : nextHtml;
                            }
                        });
                    }
                },

                setLivewireValue(html) {
                    if (!this.$wire || !this.wireModel) return;
                    this.isSyncingFromLivewire = true;
                    this.$wire.set(this.wireModel, html, false);
                    queueMicrotask(() => {
                        this.isSyncingFromLivewire = false;
                    });
                },

                syncToLivewire() {
                    if (!this.$refs.editor) return;
                    this.setLivewireValue(this.$refs.editor.innerHTML);
                },

                format(command) {
                    if (this.isProtected) {
                        alert('🚫 Adgang forbudt: Denne brevskabelon er beskyttet og kan ikke formateres.');
                        return;
                    }
                    if (!this.$refs.editor) return;
                    this.$refs.editor.focus();
                    document.execCommand(command, false, null);
                    this.syncToLivewire();
                },

                insertHtml(html) {
                    if (this.isProtected) {
                        alert('🚫 Adgang forbudt: Denne brevskabelon er beskyttet.');
                        return;
                    }
                    if (!this.$refs.editor) return;

                    this.$refs.editor.focus();

                    if (document.queryCommandSupported && document.queryCommandSupported('insertHTML')) {
                        document.execCommand('insertHTML', false, html);
                    } else {
                        this.$refs.editor.innerHTML = (this.$refs.editor.innerHTML || '') + html;
                    }

                    this.syncToLivewire();
                },

                insertFlexRow() {
                    const flexHtml = '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;"><div style="padding-left: 6em; width: 16.66666667%;">at</div><div style="width: 67.333333%; display: flex;">tekst...</div></div>';
                    this.insertHtml(flexHtml);
                },

                insertTroOgLove() {
                    const troOgLoveHtml = [
                        '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;">',
                        '  <div style="padding-left: 6em; width: 16.66666667%;">at</div>',
                        '  <div style="width: 67.333333%; display: flex;">jeg/vi frivilligt har afleveret den købte bil til {firmanavn}, og jeg/vi giver samtidig {firmanavn} fuldmagt til at sælge bilen bedst muligt, eventuelt på auktion, således at salgsprovenuet anvendes til nedbringelse af {firmanavn} krav i henhold til købekontrakten,</div>',
                        '</div>',
                        '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;">',
                        '  <div style="padding-left: 6em; width: 16.66666667%;">at</div>',
                        '  <div style="width: 67.333333%; display: flex;">jeg/vi således ikke længere har råd til at have bilen og således ej anskaffer anden bil i forbindelse med nærværende,</div>',
                        '</div>',
                        '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;">',
                        '  <div style="padding-left: 6em; width: 16.66666667%;">at</div>',
                        '  <div style="width: 67.333333%; display: flex;">bilen på afleveringstidspunktet indeholder det samme udstyr m.v. som på købstidspunktet, og at der således ikke er fjernet udstyr fra bilen,</div>',
                        '</div>',
                        '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;">',
                        '  <div style="padding-left: 6em; width: 16.66666667%;">at</div>',
                        '  <div style="width: 67.333333%; display: flex;">der ikke er foretaget udlæg, pantsætning eller lignende af bilen, og</div>',
                        '</div>',
                        '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;">',
                        '  <div style="padding-left: 6em; width: 16.66666667%;">at</div>',
                        '  <div style="width: 67.333333%; display: flex;">{firmanavn} på mine/vore vegne kan rekvirere en ny registreringsattest, såfremt den originale er bortkommet.</div>',
                        '</div>',
                        '<div style="display: flex; flex-direction: row; gap: 1px; align-items: baseline;">',
                        '  <div style="padding-left: 6em; width: 16.66666667%;">at</div>',
                        '  <div class="pagebreak"></div>',
                        '  <div style="width: 67.333333%; display: flex;">private ejendele ved aflevering/afhentning af køretøjet er fjernet. {firmanavn} bærer ikke ansvaret for eventuelle efterladte effekter, og kan ikke gøres erstatningsansvarlig herfor.</div>',
                        '</div>'
                    ].join('\n');

                    this.insertHtml(troOgLoveHtml);
                },

                fixA4Layout() {
                    if (this.isProtected) {
                        alert('🚫 Adgang forbudt: Denne brevskabelon er beskyttet.');
                        return;
                    }
                    if (!this.$refs.editor) return;

                    const container = document.createElement('div');
                    container.innerHTML = this.$refs.editor.innerHTML || '';

                    container.querySelectorAll('*').forEach((el) => {
                        Array.from(el.attributes).forEach((attr) => {
                            if (attr.name.startsWith('data-mce-')) {
                                el.removeAttribute(attr.name);
                            }
                        });

                        const pos = (el.style.position || '').toLowerCase();
                        if (pos === 'absolute' || pos === 'fixed') {
                            el.style.position = 'static';
                            el.style.left = '';
                            el.style.right = '';
                            el.style.top = '';
                            el.style.bottom = '';
                        }

                        if (el.style.maxWidth === '' && ['div', 'table', 'p'].includes(el.tagName.toLowerCase())) {
                            el.style.maxWidth = '100%';
                            el.style.boxSizing = 'border-box';
                        }

                        const displayVal = (el.style.display || '').toLowerCase();
                        if (displayVal.includes('flex') && el.children.length >= 2) {
                            const leftCol = el.children[0];
                            const rightCol = el.children[el.children.length - 1];

                            el.style.display = 'flex';
                            el.style.flexDirection = 'row';
                            el.style.alignItems = 'baseline';
                            el.style.gap = '12px';
                            el.style.width = '100%';
                            el.style.maxWidth = '100%';

                            leftCol.style.flex = '0 0 90px';
                            leftCol.style.width = '90px';
                            leftCol.style.paddingLeft = '2em';
                            leftCol.style.boxSizing = 'border-box';

                            rightCol.style.flex = '1 1 auto';
                            rightCol.style.width = 'auto';
                            rightCol.style.minWidth = '0';
                            rightCol.style.display = 'block';
                            rightCol.style.boxSizing = 'border-box';
                        }
                    });

                    container.querySelectorAll('p, div.clearfix').forEach((el) => {
                        const text = (el.textContent || '').replace(/\u00a0/g, '').trim();
                        const hasMediaOrTable = el.querySelector('table, img, br, hr');
                        if (!text && !hasMediaOrTable) {
                            el.remove();
                        }
                    });

                    this.$refs.editor.innerHTML = container.innerHTML;
                    this.syncToLivewire();

                    if (this.showHtml) {
                        this.htmlContent = this.formatHtml(this.$refs.editor.innerHTML);
                    }
                },

                formatHtml(html) {
                    if (!html) return '';

                    const cleaned = html.trim().replace(/>\s+</g, '><');

                    const withBreaks = cleaned
                        .replace(/(<\/?(?:div|p|br|hr|ul|ol|li|table|thead|tbody|tr|td|th|h[1-6]|blockquote|pre|section|article|header|footer|span|strong|em|u|b|i|a)[^>]*>)/gi, '\n$1\n')
                        .replace(/\n{2,}/g, '\n')
                        .trim();

                    const voidTags = new Set(['br', 'hr', 'img', 'input', 'meta', 'link', 'area', 'base', 'col', 'embed', 'param', 'source', 'track', 'wbr']);
                    let indent = 0;

                    return withBreaks
                        .split('\n')
                        .map(line => line.trim())
                        .filter(line => line.length > 0)
                        .map(line => {
                            const isClosing = /^<\/[^>]+>$/.test(line);
                            const tagMatch = line.match(/^<([a-z0-9-]+)[^>]*\/?>$/i);
                            const tagName = tagMatch ? tagMatch[1].toLowerCase() : null;
                            const isSelfClosing = /\/>$/.test(line) || (tagName && voidTags.has(tagName));
                            const isOpening = tagName && !isClosing && !isSelfClosing;

                            if (isClosing) {
                                indent = Math.max(0, indent - 1);
                            }

                            const indentedLine = `${'  '.repeat(indent)}${line}`;

                            if (isOpening) {
                                indent++;
                            }

                            return indentedLine;
                        })
                        .join('\n');
                },

                toggleHtmlCode() {
                    if (this.isProtected) {
                        alert('🚫 Adgang forbudt: Denne brevskabelon er beskyttet.');
                        return;
                    }
                    if (!this.$refs.editor) return;

                    if (this.showHtml) {
                        this.$refs.editor.innerHTML = this.htmlContent;
                        this.syncToLivewire();
                    } else {
                        this.htmlContent = this.formatHtml(this.$refs.editor.innerHTML);
                    }

                    this.showHtml = !this.showHtml;
                },

                updateFromTextarea() {
                    if (!this.$refs.editor) return;
                    this.$refs.editor.innerHTML = this.htmlContent;
                    this.syncToLivewire();
                },

                handleDrop(event) {
                    if (this.isProtected || this.showHtml || !this.$refs.editor) {
                        return;
                    }

                    const token = event.dataTransfer ? event.dataTransfer.getData('text/plain') : '';
                    if (!token) {
                        return;
                    }

                    event.preventDefault();
                    event.stopPropagation();

                    const editor = this.$refs.editor;
                    editor.focus();

                    if (document.caretRangeFromPoint) {
                        const range = document.caretRangeFromPoint(event.clientX, event.clientY);
                        if (range) {
                            const sel = window.getSelection();
                            sel.removeAllRanges();
                            sel.addRange(range);
                        }
                    }

                    const sel = window.getSelection();
                    if (sel && sel.rangeCount > 0) {
                        const range = sel.getRangeAt(0);
                        range.deleteContents();
                        const node = document.createTextNode(token);
                        range.insertNode(node);
                        range.setStartAfter(node);
                        range.collapse(true);
                        sel.removeAllRanges();
                        sel.addRange(range);
                    } else {
                        editor.innerHTML = (editor.innerHTML || '') + token;
                    }

                    this.syncToLivewire();
                },
            }));
        });
    </script>
@endonce
</div>