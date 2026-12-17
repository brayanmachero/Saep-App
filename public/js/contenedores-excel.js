(() => {
    const form = document.getElementById('excel-cont');
    if (!form) return;

    const fields = form.elements;
    const filterKeys = ['centro_costo_id', 'estado', 'desde', 'hasta', 'cliente', 'facturacion_mes', 'grupo', 'tipo'];
    const reports = { general: 'Tabla general', proforma: 'Proforma de recepción', produccion: 'Producción simulada' };
    const total = document.getElementById('excel-total');
    const help = document.getElementById('excel-ayuda');
    const action = document.getElementById('excel-alternativa');
    const submit = form.querySelector('.excel-descargar');
    const number = new Intl.NumberFormat('es-CL');
    const summary = document.getElementById('excel-scope');
    let results, failure, timer, request, selection;
    let downloading = false;

    function status(title, hint, enabled = false, error = false) {
        total.textContent = title;
        help.textContent = hint;
        summary.toggleAttribute('data-error', error);
        submit.disabled = !enabled || downloading;
    }

    function alternative(label, callback) {
        action.hidden = false;
        action.textContent = label;
        action.onclick = callback;
    }

    function rangoMensual() {
        const periodo = fields.periodo.value;
        if (!/^\d{4}-\d{2}$/.test(periodo)) return null;
        const [year, month] = periodo.split('-').map(Number);
        const last = new Date(Date.UTC(year, month, 0)).getUTCDate();
        return [periodo + '-01', periodo + '-' + last];
    }

    const monthButton = document.getElementById('excel-mes-completo');
    monthButton.addEventListener('click', () => {
        const rango = rangoMensual();
        if (!rango) return;
        [fields.desde.value, fields.hasta.value] = rango;
        refresh();
    });

    function describe() {
        const type = fields.tipo.value;
        const center = fields.centro_costo_id.selectedOptions[0];
        for (const option of fields.grupo.options) {
            if (!option.dataset.centro) continue;
            option.disabled = option.hidden = option.dataset.centro !== fields.centro_costo_id.value;
            if (option.hidden && option.selected) fields.grupo.selectedIndex = 0;
        }
        const format = fields.formato.value === 'auto' ? (fields.grupo.selectedOptions[0]?.dataset.format || center?.dataset.format) : fields.formato.value;
        const notes = [fields.cliente.value, fields.facturacion_mes.value];
        if (type !== 'produccion' && format) {
            const label = Array.from(fields.formato.options).find(o => o.value === format)?.textContent;
            notes.push((fields.formato.value === 'auto' ? 'Automático · ' : '') + label);
        }
        document.getElementById('excel-leyenda').textContent = type === 'produccion'
            ? 'Cliente y facturación' : 'Cliente, facturación y formato';
        document.getElementById('excel-activos').textContent = notes.filter(Boolean).join(' · ');
        document.getElementById('formato-excel').hidden = type === 'produccion';
        form.querySelectorAll('[data-tipo]').forEach(panel => {
            panel.hidden = panel.dataset.tipo !== type;
            panel.querySelectorAll('input, select').forEach(input => input.disabled = panel.hidden);
        });
        fields.hasta.min = fields.desde.value;
        const rango = rangoMensual();
        const completo = rango && fields.desde.value === rango[0] && fields.hasta.value === rango[1];
        monthButton.disabled = !rango || completo;
        document.getElementById('excel-rango').textContent = !rango ? 'Elige el mes del informe'
            : completo ? 'Mes completo · ' + Number(rango[1].slice(-2)) + ' días' : 'Rango personalizado';
    }

    function render() {
        action.hidden = true;
        if (downloading) return status('Generando Excel…', 'Espera a que se prepare el archivo.');
        if (!fields.centro_costo_id.value) return status('Selecciona un centro de costo', 'Verás cuántas descargas coinciden.');
        if (!fields.desde.value || !fields.hasta.value || fields.desde.value > fields.hasta.value) {
            return status('Revisa las fechas', 'La fecha final debe ser igual o posterior a la inicial.', false, true);
        }
        if (failure) {
            alternative('Reintentar', () => refresh(true));
            return status('No se pudo contar los registros', failure, false, true);
        }
        if (!results) return status('Consultando registros…', 'Comprobando los filtros seleccionados.');
        const { total: count, borradores, clientes, limite } = results;
        if (!count) {
            if (results.excluidos > 0) {
                return status('Sin filas para simular', number.format(results.excluidos) + ' registros sin equipo o monto completo.');
            }
            if (borradores) {
                alternative('Ver borradores', () => {
                    fields.estado.value = 'borrador';
                    refresh();
                });
            }
            return status('Sin resultados con estos filtros', borradores
                ? 'Hay ' + number.format(borradores) + (borradores === 1 ? ' borrador' : ' borradores') + ' en el período.'
                : 'Revisa el estado, las fechas, el cliente o la facturación.');
        }

        const type = fields.tipo.value;
        const title = number.format(count) + (count === 1 ? ' registro · ' : ' registros · ') + reports[type];
        let hint = 'Uso interno. Puede incluir información de pagos.';
        if (count > limite) return status(title, 'Reduce el rango a ' + number.format(limite) + ' registros o menos.', false, true);
        if (!fields.periodo.validity.valid) return status(title, 'Selecciona el mes del informe.', false, true);
        if (type === 'proforma') {
            if (clientes > 1) {
                alternative('Elegir cliente', () => {
                    document.getElementById('excel-filtros').open = true;
                    fields.cliente.focus();
                });
                return status(title, 'Elige un solo cliente para la proforma.', false, true);
            }
            hint = 'Vista previa sin pagos del equipo ni notas internas.';
        } else if (type === 'produccion') {
            if (fields.hasta.valueAsNumber - fields.desde.valueAsNumber >= 31 * 86400000) {
                return status(title, 'Elige un período de hasta 31 días.', false, true);
            }
            if (!fields.variable.validity.valid) return status(title, 'La productividad debe estar entre 0 y 100 %.', false, true);
            if (!fields.bono.validity.valid) return status(title, 'Ingresa el bono en pesos enteros, entre 0 y 99.999.999.', false, true);
            if (!fields.divisor.validity.valid) return status(title, 'El divisor debe ser un número entero entre 1 y 31.', false, true);
            if (!fields.corte.validity.valid) return status(title, 'Revisa la fecha de ingreso.', false, true);
            hint = fields.parcial.value === '1'
                ? 'Simulación parcial · ' + number.format(results.excluidos) + ' sin equipo o monto fuera del informe.'
                : 'Simulación interna. No modifica pagos.';
        }
        status(title, hint, true);
    }

    async function readError(response) {
        if (response.status === 419 || response.status === 401 || response.redirected) return 'Actualiza la página y revisa tu sesión.';
        if (response.status === 403) return 'Tu perfil no tiene acceso a esta exportación.';
        if (response.status === 422) {
            const payload = await response.json();
            return Object.values(payload.errors || {}).flat()[0] || 'Revisa los datos del formulario.';
        }
        return 'No se pudo completar la solicitud. Inténtalo nuevamente.';
    }

    async function countRows(query) {
        const controller = new AbortController();
        request = controller;
        try {
            const response = await fetch(form.dataset.conteo + '?' + query, {
                signal: controller.signal, cache: 'no-store', headers: { Accept: 'application/json' },
            });
            if (!response.ok || response.redirected) throw new Error(await readError(response));
            const data = await response.json();
            if (request !== controller) return;
            results = data;
        } catch (error) {
            if (request !== controller || controller.signal.aborted) return;
            failure = error.name === 'Error' ? error.message : 'Revisa tu conexión y vuelve a intentar.';
        }
        if (request === controller) render();
    }

    function refresh(force = false) {
        if (downloading) return;
        if (selection !== undefined) form.querySelector('.excel-error')?.remove();
        describe();
        const query = new URLSearchParams((fields.tipo.value === 'produccion' ? [...filterKeys, 'parcial'] : filterKeys).map(key => [key, fields[key].value])).toString();
        if (force || selection !== query) {
            selection = query;
            request?.abort();
            request = null;
            clearTimeout(timer);
            results = failure = null;
            if (fields.centro_costo_id.value && fields.desde.value && fields.hasta.value >= fields.desde.value) {
                timer = setTimeout(() => countRows(query), 200);
            }
        }
        render();
    }

    form.addEventListener('input', () => refresh());
    form.addEventListener('change', () => refresh());
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled || downloading) return;
        const body = new FormData(form);
        downloading = true;
        form.querySelectorAll('fieldset, section').forEach(panel => panel.inert = true);
        render();
        try {
            const response = await fetch(form.action, { method: 'POST', body, headers: { Accept: 'application/json' } });
            if (!response.ok || response.redirected || !response.headers.get('content-type')?.includes('spreadsheetml.sheet')) {
                throw new Error(await readError(response));
            }
            const file = await response.blob();
            const link = document.createElement('a');
            link.href = URL.createObjectURL(file);
            const header = response.headers.get('content-disposition') || '';
            link.download = header.match(/filename="?([\w.-]+\.xlsx)/i)?.[1] || 'contenedores.xlsx';
            document.body.append(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(link.href), 60000);
            status('Excel generado', 'Descarga iniciada · ' + link.download);
        } catch (error) {
            status('No se pudo generar el Excel', error.name === 'Error' ? error.message : 'Revisa tu conexión y vuelve a intentar.', false, true);
        } finally {
            downloading = false;
            form.querySelectorAll('fieldset, section').forEach(panel => panel.inert = false);
            submit.disabled = false;
        }
    });
    const active = document.querySelector('.excel-page .contenedores-nav-link.active');
    if (active) {
        const nav = active.parentElement;
        nav.scrollLeft = active.offsetLeft - nav.offsetLeft - (nav.clientWidth - active.clientWidth) / 2;
    }
    refresh();
})();
