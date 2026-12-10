(() => {
    const form = document.getElementById('prevention-editor');
    form?.addEventListener('submit', event => {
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
