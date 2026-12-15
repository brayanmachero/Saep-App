// El RUT se filtra en memoria. Solo se envían los identificadores seleccionados al guardar.
(function (root) {
    'use strict';
    function key(text) {
        return String(text ?? '').toUpperCase().replace(/[.\s-]/g, '');
    }

    // Los campos de una línea eliminan los saltos de Excel antes del evento input.
    function pasteRuts(text, directory) {
        const parts = text.trim().split(/[\s,;]+/).filter(Boolean);
        if (parts.length < 2) {
            // En Dotación, un RUT individual se busca con el botón Filtrar de la tabla.
            return !directory && /^\d{7,8}[\dK]$/.test(key(text));
        }
        return parts.some(part => /^\d{1,9}$|^\d{7,8}K$/.test(key(part)))
            && (/[\r\n\t,;]/.test(text.trim()) || parts.every(part => /^\d[\dK]*$/.test(key(part))));
    }

    function match(text, workers) {
        const tokens = [...new Set(text.split(/[\s,;]+/).map(key).filter(Boolean))];
        const invalid = tokens.filter(t => !/^(?:\d{1,9}|\d{7,8}K)$/.test(t));
        const excluded = new Set(invalid);
        const valid = new Set(tokens.filter(t => !excluded.has(t)));
        const matched = new Set();
        const rows = [];
        const exact = new Map();
        for (const worker of workers) {
            const rut = key(worker.rut);
            if (!rut) continue;
            let found = false;
            for (let length = 1; length <= rut.length; length++) {
                const token = rut.slice(0, length);
                if (!valid.has(token)) continue;
                matched.add(token);
                found = true;
                if (rut === token) {
                    if (!exact.has(token)) exact.set(token, []);
                    exact.get(token).push(worker.id);
                }
            }
            if (found) rows.push(worker);
        }
        return {
            rows,
            count: tokens.length,
            invalid,
            missing: [...valid].filter(t => !matched.has(t)),
            ambiguous: [...exact].filter(([, ids]) => ids.length > 1).map(([t]) => t),
            unique: new Set([...exact.values()].filter(ids => ids.length === 1).flat()),
        };
    }

    function mount(container, { workers, selected, onAdd, onSelection, onToggle }) {
        const directory = Boolean(onSelection);
        container.classList.add('rut-picker');
        container.innerHTML = `
            <label><strong>Lista de RUT para filtrar</strong>
                <textarea class="form-control" rows="3" spellcheck="false" autocomplete="off"
                    placeholder="Pega aquí una columna de Excel, un RUT por línea"></textarea>
            </label>
            <small>${directory ? "Busca en todas las páginas por centro, cargo y estado. La lista reemplaza la búsqueda por texto." : "Busca en toda la dotación disponible, sin limitar por centro o cargo."} Acepta puntos, guion y K. Para buscar por prefijo, escribe las primeras cifras.</small>
            <div class="rut-actions">
                <span aria-live="polite" data-summary></span>
                <button type="button" class="btn-secondary btn-mini" data-clear hidden>Limpiar lista</button>
            </div>
            <div class="rut-warning" role="status"></div>
            <div class="rut-results" hidden></div>
            <div class="rut-actions" data-buttons hidden>
                <label><input type="checkbox" data-all> Seleccionar todos los resultados</label>
                <button type="button" class="btn-premium btn-mini" data-add>Agregar al equipo</button>
            </div>
        `;
        const field = container.querySelector('textarea');
        const summary = container.querySelector('[data-summary]');
        const warning = container.querySelector('.rut-warning');
        const results = container.querySelector('.rut-results');
        const all = container.querySelector('[data-all]');
        const add = container.querySelector('[data-add]');
        const clear = container.querySelector('[data-clear]');
        const buttons = container.querySelector('[data-buttons]');
        const choices = new Map();
        let candidates = [];
        let info;
        add.hidden = directory;

        function update() {
            const n = choices.size;
            all.checked = n > 0 && n === candidates.length;
            all.indeterminate = n > 0 && n < candidates.length;
            summary.textContent = field.value.trim()
                ? info.count+' RUT en filtro · '+info.rows.length+' resultados · '+n+' seleccionados' : '';
            add.textContent = 'Agregar al equipo ('+n+')';
            add.disabled = n === 0;
            if (directory) onSelection([...choices.values()]);
        }

        function refresh() {
            const active = !!field.value.trim();
            choices.clear();
            results.replaceChildren();
            warning.textContent = '';
            clear.hidden = !active;
            buttons.hidden = results.hidden = true;
            onToggle?.(active);
            if (!active) {
                candidates = [];
                update();
                return;
            }
            info = match(field.value, workers);
            candidates = info.rows.filter(w => !selected?.has(String(w.id)));
            const messages = [];
            if (info.missing.length) messages.push('Sin coincidencias en esta nómina: '+info.missing.join(', '));
            if (info.invalid.length) messages.push('Formato inválido: '+info.invalid.join(', '));
            if (info.ambiguous.length) messages.push('Más de una ficha para: '+info.ambiguous.join(', '));
            if (info.rows.length > candidates.length) messages.push((info.rows.length-candidates.length)+' ya en el equipo.');
            if (candidates.some(w => !info.unique.has(w.id))) messages.push('Revisa y marca las coincidencias parciales o ambiguas.');
            warning.textContent = messages.join(' ');
            results.hidden = buttons.hidden = !candidates.length;
            for (const worker of candidates) {
                const row = document.createElement('label');
                const box = document.createElement('input');
                box.type = 'checkbox';
                // El ajuste de centro siempre requiere una selección explícita.
                box.checked = !directory && info.unique.has(worker.id);
                if (box.checked) choices.set(worker.id, worker);
                box.addEventListener('change', () => {
                    if (box.checked) choices.set(worker.id, worker);
                    else choices.delete(worker.id);
                    update();
                });
                const name = document.createElement('span');
                name.textContent = worker.label+' · '+worker.rut;
                const meta = document.createElement('small');
                meta.textContent = [worker.centro, worker.cargo, worker.activo === false ? 'Inactivo' : ''].filter(Boolean).join(' · ');
                name.append(meta);
                row.append(box, name);
                results.append(row);
            }
            update();
        }
        all.addEventListener('change', () => {
            choices.clear();
            results.querySelectorAll('input').forEach((box, i) => {
                box.checked = all.checked;
                if (box.checked) choices.set(candidates[i].id, candidates[i]);
            });
            update();
        });
        field.addEventListener('input', refresh);
        clear.addEventListener('click', () => {
            field.value = '';
            refresh();
            field.focus();
        });
        add.addEventListener('click', () => {
            if (!choices.size) return;
            onAdd([...choices.values()]);
        });
        function bindSearch(input, close) {
            input.addEventListener('paste', event => {
                const text = event.clipboardData?.getData('text/plain') || '';
                if (!pasteRuts(text, directory)) return;
                event.preventDefault();
                if (!directory) input.value = '';
                close?.();
                field.value = text.trim();
                refresh();
                field.focus();
            });
        }
        return { refresh, bindSearch };
    }

    root.ContenedoresRut = { key, match, mount, pasteRuts };
})(typeof window === 'undefined' ? globalThis : window);
