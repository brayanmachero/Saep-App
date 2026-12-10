(() => {
    const form = document.getElementById('prevention-editor');
    let richEditor;
    const source = document.getElementById('publication-body');
    const htmlInput = document.querySelector('[data-body-html]');
    const formatInput = document.querySelector('[data-body-format]');
    const richStatus = document.querySelector('[data-rich-status]');
    const syncRichText = () => {
        if (!richEditor) return 0;
        const plain = richEditor.getText().replace(/\n$/, '');
        source.value = plain;
        htmlInput.value = richEditor.getSemanticHTML();
        const count = Array.from(plain).length;
        document.querySelector('[data-rich-count]').textContent = `${count.toLocaleString('es-CL')} / 50.000`;
        richStatus.textContent = count > 50000 ? 'El contenido supera los 50.000 caracteres. Reduce el texto antes de guardar.' : '';
        richStatus.classList.toggle('pva-rich-error', count > 50000);
        return count;
    };
    if (source && window.Quill && window.DOMPurify && window.marked) {
        try {
            const box = document.querySelector('[data-rich-editor]');
            box.hidden = false;
            richEditor = new Quill('#publication-body-editor', {
                theme: 'snow',
                placeholder: 'Escribe o pega aquí tu contenido. Resalta lo importante con la barra de formato.',
                formats: ['bold', 'italic', 'underline', 'strike', 'header', 'list', 'indent', 'blockquote', 'color', 'background', 'link'],
                modules: { toolbar: '#publication-body-toolbar', history: { userOnly: true } }
            });
            richEditor.root.setAttribute('aria-label', 'Contenido con formato');
            richEditor.root.setAttribute('role', 'textbox');
            richEditor.root.setAttribute('aria-multiline', 'true');
            richEditor.root.setAttribute('lang', 'es');
            const cleanHtml = html => DOMPurify.sanitize(html, {
                ALLOWED_TAGS: ['p', 'br', 'div', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'ul', 'ol', 'li', 'blockquote', 'span', 'mark', 'a'],
                ALLOWED_ATTR: ['href', 'style'], ALLOW_DATA_ATTR: false
            }).replace(/<(\/?)h1(\s|>)/gi, '<$1h2$2').replace(/<(\/?)h[4-6](\s|>)/gi, '<$1h3$2');
            const looksLikeMarkdown = text => /\*\*[^\n]+\*\*|__[^\n]+__|^\s{0,3}(#{1,3}\s|[-*+]\s|\d+\.\s|>\s)/m.test(text);
            const markdownHtml = text => cleanHtml(marked.parse(text, { breaks: true, gfm: true, async: false }));
            const initial = htmlInput.value || (looksLikeMarkdown(source.value) ? markdownHtml(source.value) : null);
            if (initial) richEditor.setContents(richEditor.clipboard.convert({ html: cleanHtml(initial), text: source.value }), 'silent');
            else richEditor.setText(source.value, 'silent');
            source.hidden = true;
            formatInput.value = 'html';
            richEditor.history.clear();
            let lastRange;
            richEditor.on('editor-change', (name, range) => { if (name === 'selection-change' && range) lastRange = range; });
            richEditor.on('text-change', syncRichText);
            const Delta = Quill.import('delta');
            richEditor.root.addEventListener('paste', event => {
                if (!event.clipboardData) return;
                const html = event.clipboardData.getData('text/html');
                const text = event.clipboardData.getData('text/plain');
                if (!html && !looksLikeMarkdown(text)) return;
                event.preventDefault();
                event.stopImmediatePropagation();
                const range = richEditor.getSelection(true) || { index: richEditor.getLength() - 1, length: 0 };
                const delta = richEditor.clipboard.convert({ html: html ? cleanHtml(html) : markdownHtml(text), text });
                richEditor.updateContents(new Delta().retain(range.index).delete(range.length).concat(delta), 'user');
                richEditor.setSelection(Math.min(range.index + delta.length(), richEditor.getLength() - 1), 0, 'silent');
            }, true);
            document.querySelectorAll('[data-pdr-emoji]').forEach(button => {
                button.addEventListener('mousedown', event => event.preventDefault());
                button.addEventListener('click', () => {
                    const range = lastRange || { index: richEditor.getLength() - 1, length: 0 };
                    const index = Math.min(range.index, richEditor.getLength() - 1);
                    if (range.length) richEditor.deleteText(index, range.length, 'user');
                    richEditor.insertText(index, button.dataset.pdrEmoji, 'user');
                    richEditor.setSelection(index + button.dataset.pdrEmoji.length, 0, 'user');
                    button.closest('details').open = false;
                });
            });
            syncRichText();
        } catch {
            richEditor = null;
            source.hidden = false;
            formatInput.value = 'plain';
            document.querySelector('[data-rich-editor]').hidden = true;
            richStatus.textContent = 'No se pudo cargar la barra de formato. Puedes escribir texto simple o actualizar la página para intentarlo otra vez.';
        }
    }
    form?.addEventListener('submit', event => {
        if (syncRichText() > 50000) {
            event.preventDefault();
            richEditor.focus();
            return;
        }

        const intent = document.createElement('input');
        intent.type = 'hidden';
        intent.name = 'intent';
        intent.value = event.submitter?.value || 'draft';
        form.append(intent);
        form.querySelectorAll('button[type="submit"]').forEach(button => button.disabled = true);
        document.querySelector('[data-submit-message]').textContent = 'Guardando la publicación y sus archivos…';
    });
    document.querySelectorAll('[data-file-list]').forEach(input => input.addEventListener('change', () => {
        const files = [...input.files];
        document.getElementById(input.dataset.fileList).textContent = files.length
            ? `${files.length} ${files.length === 1 ? 'archivo seleccionado' : 'archivos seleccionados'}: ${files.map(file => file.name).join(' · ')}`
            : 'Ningún archivo seleccionado.';
    }));
    const coverInput = document.querySelector('[data-cover-input]');
    const preview = document.querySelector('[data-cover-preview]');
    const originalSource = preview?.getAttribute('src');
    let previewUrl;
    coverInput?.addEventListener('change', () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        const file = coverInput.files[0];
        document.getElementById('selected-cover').textContent = file?.name || 'Ninguna imagen seleccionada.';
        if (file) {
            previewUrl = URL.createObjectURL(file);
            preview.src = previewUrl;
            preview.hidden = false;
        } else {
            if (originalSource) preview.src = originalSource;
            else preview.removeAttribute('src');
            preview.hidden = !originalSource;
        }
    });
})();
