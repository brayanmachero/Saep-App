(() => {
    const byId = id => document.getElementById(id);
    const form = byId('mx-editor');
    const center = byId('mx-center');
    const centers = JSON.parse(byId('mx-centers').textContent);
    const current = {id: Number(center.value), name: form.querySelector('.mx-side header p').textContent};
    const search = byId('mx-search'), category = byId('mx-category'), only = byId('mx-only');
    const normalize = text => text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
    const products = Array.from(form.querySelectorAll('article[data-code]'), row => {
        const name = row.querySelector('strong').textContent;
        const sizes = Array.from(row.querySelectorAll('input'));
        const keywords = normalize([name, row.dataset.code, row.dataset.category, ...sizes.map(box => box.dataset.size)].join(' '));
        return {row, name, sizes, keywords};
    });
    const knownSizes = new Set(products.flatMap(p => p.sizes.map(box => normalize(box.dataset.size))));
    let modified = false;

    window.eppPicker('gestion', () => centers, item => {
        modified = false;
        center.value = item.id;
        center.form.requestSubmit();
    }, current, item => item.id !== current.id && (!modified ||
        confirm('¿Cambiar de centro y descartar los cambios sin guardar de ' + current.name + '?')));

    const tabs = Array.from(form.querySelectorAll('[data-pane]'));
    function openSection(id) {
        tabs.forEach(tab => {
            const show = tab.dataset.pane === id;
            tab.setAttribute('aria-pressed', String(show));
            byId(tab.dataset.pane).hidden = !show;
        });
    }
    tabs.forEach(tab => tab.addEventListener('click', () => openSection(tab.dataset.pane)));

    function filter() {
        const words = normalize(search.value).split(/\s+/).filter(Boolean);
        let count = 0;
        for (const {row, sizes, keywords} of products) {
            row.hidden = (only.checked && !sizes.some(box => box.checked)) ||
                (category.value !== '' && category.value !== row.dataset.category) ||
                !words.every(word => knownSizes.has(word)
                    ? sizes.some(box => normalize(box.dataset.size) === word)
                    : keywords.includes(word));
            if (!row.hidden) count++;
        }
        byId('mx-results').textContent = count + ' de ' + products.length + ' artículos';
        byId('mx-none').hidden = count > 0;
    }
    function reset() {
        only.checked = false;
        search.value = category.value = '';
        filter();
    }
    function locate(product) {
        openSection('catalogo');
        reset();
        const target = product.sizes.find(box => !box.disabled) || product.row;
        if (target === product.row) target.tabIndex = -1;
        target.focus({preventScroll:true});
        product.row.scrollIntoView({block:'center'});
    }
    form.querySelectorAll('[data-find]').forEach(btn => btn.addEventListener('click', () => {
        const product = products.find(p => p.row.dataset.code === btn.dataset.find);
        if (product) locate(product);
    }));
    form.querySelectorAll('[data-query]').forEach(btn => btn.addEventListener('click', () => {
        openSection('catalogo');
        reset();
        search.value = btn.dataset.query;
        filter();
        search.focus();
    }));
    byId('mx-reset').addEventListener('click', reset);
    search.addEventListener('input', filter);
    search.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    category.addEventListener('change', filter);
    only.addEventListener('change', filter);

    const selected = byId('mx-selected');
    const expand = byId('mx-expand');
    function updateOverflow() {
        const expanded = selected.classList.contains('expanded');
        expand.hidden = !expanded && selected.scrollHeight <= selected.clientHeight + 1;
        selected.classList.toggle('more', selected.scrollHeight > selected.clientHeight + selected.scrollTop + 1);
        expand.setAttribute('aria-expanded', String(expanded));
        expand.textContent = expanded ? 'Ver menos' : 'Ver todos';
    }
    expand.addEventListener('click', () => {
        selected.classList.toggle('expanded');
        updateOverflow();
    });
    selected.addEventListener('scroll', updateOverflow);
    window.addEventListener('resize', updateOverflow);
    function refresh() {
        let total = 0;
        const buttons = [];
        for (const product of products) {
            const sizes = product.sizes.filter(box => box.checked);
            if (!sizes.length) continue;
            total += sizes.length;
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = product.name;
            const labels = document.createElement('small');
            labels.textContent = sizes.map(box => box.nextElementSibling.textContent).join(' · ');
            button.append(labels);
            button.addEventListener('click', () => locate(product));
            buttons.push(button);
        }
        selected.replaceChildren(...buttons);
        if (!total) selected.classList.remove('expanded');
        if (!total) selected.textContent = 'Marca las tallas en el catálogo para preparar la lista de este centro.';
        byId('mx-count').textContent = total + (total === 1 ? ' variante' : ' variantes');
        byId('mx-product-count').textContent = buttons.length + (buttons.length === 1 ? ' artículo' : ' artículos');
        const publish = form.querySelector('[value="publicar"]');
        if (publish) publish.disabled = !total;
        updateOverflow();
        filter();
    }
    form.addEventListener('input', event => {
        if (!event.target.name) return;
        modified = true;
        byId('mx-dirty').hidden = false;
        if (event.target.type === 'checkbox') refresh();
    });
    form.addEventListener('submit', event => {
        const action = event.submitter?.value;
        const question = action === 'publicar' ?
            '¿Publicar la lista de ' + current.name + '? Solo se podrán solicitar las variantes seleccionadas.' :
            action === 'general' ? '¿Volver al catálogo general para ' + current.name + '?' : '';
        if (!action || (question && !confirm(question))) return event.preventDefault();
        modified = false;
    });
    window.addEventListener('beforeunload', event => {
        if (modified) { event.preventDefault(); event.returnValue = ''; }
    });
    refresh();
})();
