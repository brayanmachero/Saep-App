(() => {
    const page = document.querySelector('[data-fleet-home]');
    if (!page) return;
    const panels = [...page.querySelectorAll('[data-fleet-panel]')];
    const links = page.querySelectorAll('[data-fleet-link]');
    const clean = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[\s-]+/g, '');

    function showPanel(id) {
        if (!panels.some(p => p.id === id)) id = page.dataset.fleetHome;
        panels.forEach(p => p.hidden = p.id !== id);
        links.forEach(a => {
            if (a.hash === '#' + id) a.setAttribute('aria-current','location');
            else a.removeAttribute('aria-current');
        });
    }
    links.forEach(a => a.addEventListener('click', e => {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        showPanel(a.hash.slice(1));
        history.replaceState(null, '', a.hash);
    }));
    window.addEventListener('hashchange', () => showPanel(location.hash.slice(1)));
    showPanel(location.hash.slice(1));

    const calendar = page.querySelector('#calendario');
    const search = calendar.querySelector('input');
    const status = calendar.querySelector('select');
    const days = [...calendar.querySelectorAll('[data-day]')];
    const columns = [...calendar.querySelectorAll('.fleet-calendar-day')];
    const modes = calendar.querySelectorAll('[data-mode]');
    const result = calendar.querySelector('.op-result');
    let current = days.findIndex(d => d.getAttribute('aria-pressed') === 'true');
    let mode = null;
    const mobile = window.matchMedia('(max-width: 760px)');
    const events = [...calendar.querySelectorAll('.op-event')].map(el => ({
        el, text: clean(el.dataset.code + ' ' + el.querySelector('.op-who').textContent)
    }));
    function filterCalendar() {
        const q = clean(search.value);
        const matches = new Set();
        const daily = (mode || (mobile.matches && !q && !status.value ? 'day' : 'week')) === 'day';
        calendar.classList.toggle('is-day', daily);
        calendar.querySelector('.op-days').hidden = !daily;
        modes.forEach(btn => btn.setAttribute('aria-pressed', String(daily === (btn.dataset.mode === 'day'))));
        days.forEach((d,i) => d.setAttribute('aria-pressed', String(i === current)));
        columns.forEach((c,i) => c.hidden = daily && i !== current);
        events.forEach(({el, text}) => {
            el.hidden = !text.includes(q) || (!!status.value && el.dataset.state !== status.value);
            if (!el.hidden && !el.parentElement.hidden) matches.add(el.dataset.id);
        });
        columns.forEach(c => {
            const message = c.querySelector('.fleet-calendar-empty');
            message.hidden = !!c.querySelector('.op-event:not([hidden])');
            message.textContent = q || status.value ? 'Sin coincidencias' : 'Sin reservas';
        });
        result.hidden = !q && !status.value;
        result.textContent = matches.size + ' coincidencias en ' + (daily ? 'el día seleccionado.' : 'la semana.');
    }
    calendar.querySelector('.op-filter').hidden = false;
    modes.forEach(btn => btn.addEventListener('click', () => { mode = btn.dataset.mode; filterCalendar(); }));
    days.forEach((d,i) => d.addEventListener('click', () => { current = i; filterCalendar(); }));
    search.addEventListener('input', filterCalendar);
    status.addEventListener('change', filterCalendar);
    mobile.addEventListener('change', filterCalendar);
    filterCalendar();

    page.querySelectorAll('.op-list-filter').forEach(bar => {
        const panel = bar.closest('[data-fleet-panel]');
        const headers = [...panel.querySelectorAll('thead th')].map(th => th.textContent);
        const rows = [...panel.querySelectorAll('tbody tr, .return-row')].filter(row => !row.querySelector('td[colspan]'));
        if (!rows.length) return;
        const index = rows.map(row => {
            row.querySelectorAll('td').forEach((td,i) => td.dataset.label = headers[i]);
            return {row, text:clean(row.textContent)};
        });
        const field = document.createElement('input');
        field.type = 'search';
        field.placeholder = 'Buscar por patente, nombre o código';
        field.setAttribute('aria-label', 'Buscar en ' + panel.querySelector('h3').textContent);
        const count = document.createElement('span');
        count.setAttribute('role','status');
        const filter = () => {
            const q = clean(field.value);
            let total = 0;
            index.forEach(({row,text}) => {
                row.hidden = !text.includes(q);
                if (!row.hidden) total++;
            });
            count.textContent = total ? total + ' de ' + rows.length : 'Sin coincidencias';
        };
        field.addEventListener('input', filter);
        bar.append(field, count);
        bar.hidden = false;
        filter();
    });
})();