<div {{ $attributes->merge(['class' => 'flex flex-col relative']) }} x-data="{
    showHtml: false,
    htmlContent: @js($value),
    format(command) {
        if (@js((bool) $beskyttet)) {
            alert('🚫 Adgang forbudt: Denne brevskabelon er beskyttet og kan ikke formateres.');
            return;
        }
        document.execCommand(command, false, null);
        this.htmlContent = this.$refs.editor.innerHTML;
        this.$refs.editor.dispatchEvent(new Event('input'));
    },
    toggleHtmlCode() {
        if (@js((bool) $beskyttet)) {
            alert('🚫 Adgang forbudt: Denne brevskabelon er beskyttet.');
            return;
        }
        if (this.showHtml) {
            this.$refs.editor.innerHTML = this.htmlContent;
            this.$refs.editor.dispatchEvent(new Event('input'));
        } else {
            this.htmlContent = this.$refs.editor.innerHTML;
        }
        this.showHtml = !this.showHtml;
    },
    updateFromTextarea() {
        this.$refs.editor.innerHTML = this.htmlContent;
        this.$refs.editor.dispatchEvent(new Event('input'));
    },
    insertTextAtDrop(event) {
        if (@js((bool) $beskyttet) || this.showHtml) {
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

        let range = null;
        if (document.caretRangeFromPoint) {
            range = document.caretRangeFromPoint(event.clientX, event.clientY);
        } else if (document.caretPositionFromPoint) {
            const pos = document.caretPositionFromPoint(event.clientX, event.clientY);
            if (pos) {
                range = document.createRange();
                range.setStart(pos.offsetNode, pos.offset);
                range.collapse(true);
            }
        }

        const selection = window.getSelection();
        if (range) {
            selection.removeAllRanges();
            selection.addRange(range);
        }

        if (selection && selection.rangeCount > 0) {
            const currentRange = selection.getRangeAt(0);
            currentRange.deleteContents();
            const textNode = document.createTextNode(token);
            currentRange.insertNode(textNode);

            const afterRange = document.createRange();
            afterRange.setStartAfter(textNode);
            afterRange.collapse(true);
            selection.removeAllRanges();
            selection.addRange(afterRange);
        } else {
            document.execCommand('insertText', false, token);
        }

        this.htmlContent = editor.innerHTML;
        $wire.set('{{ $wireModel }}', editor.innerHTML, false);
    }
}">