{{-- Carta Gantt Scripts --}}
<script>
document.addEventListener('DOMContentLoaded', function() {
    switchView(VISTA_INICIAL);
    const linkedActivity = /^#actividad-(\d+)$/.exec(window.location.hash);
    if (linkedActivity) scrollToActividad(Number(linkedActivity[1]));

    // CSV file input: toggle placeholder/file info
    const csvInput = document.getElementById('csvFileInput');
    if (csvInput) {
        csvInput.addEventListener('change', function() {
            const placeholder = document.getElementById('csvPlaceholder');
            const info = document.getElementById('csvFileInfo');
            if (this.files && this.files[0]) {
                if (placeholder) placeholder.style.display = 'none';
                if (info) info.style.display = 'flex';
            } else {
                if (placeholder) placeholder.style.display = '';
                if (info) info.style.display = 'none';
            }
        });
    }
});

// ============ CONSTANTS ============
const ANIO = {{ $anioPrograma }};
const ANIO_ACTUAL = {{ $anioActual }};
const MES_ACTUAL = {{ $mesActual }};
const DIA_ACTUAL = {{ $diaActual }};
const VISTA_INICIAL = @json($vistaInicial);
const MES_INICIAL = {{ $mesVistaInicial }};
const PUEDE_EDITAR = {{ ($puedeEditar ?? false) ? 'true' : 'false' }};
const CURRENT_USER_ID = {{ auth()->id() ?? 0 }};
const USER_HAS_PROGRAM_SCOPE = {{ ($usuarioTieneAlcancePrograma ?? false) ? 'true' : 'false' }};
const MESES = @json($mesesNombres);
const MESES_CORTO = ['','Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'];
const actividadesData = @json($actividadesJson);
const actividadesPorId = new Map(actividadesData.map(actividad => [Number(actividad.id), actividad]));
const busquedaPorId = new Map(actividadesData.map(actividad => [Number(actividad.id),
    normalizarBusqueda([actividad.nombre, actividad.categoria, actividad.responsable].filter(Boolean).join(' ')),
]));

let currentView = VISTA_INICIAL;
let periodoMes = MES_INICIAL;
let periodoSemana = semanaInicial(periodoMes);
let currentActivityFilter = 'all';
let occurrenceModalContext = null;
let occurrenceModalBusy = false;
let monthlyProgressBusy = false;

function isPastProgramMonth(mes) {
    return ANIO < ANIO_ACTUAL || (ANIO === ANIO_ACTUAL && mes < MES_ACTUAL);
}

// ============ VIEW SWITCHING (expand/collapse columns) ============
function switchView(view) {
    currentView = view;
    document.querySelectorAll('.sst-view-btn').forEach(button => {
        const active = button.dataset.view === view;
        button.classList.toggle('active', active);
        button.setAttribute('aria-pressed', String(active));
    });

    document.getElementById('periodNav').hidden = view === 'anual';

    if (view === 'semanal') {
        periodoSemana = Math.min(periodoSemana, Math.max(0, buildSemanasCalendario(periodoMes).length - 1));
    }

    rebuildAllTables();
}

function semanaInicial(mes) {
    return Math.max(0, buildSemanasCalendario(mes).findIndex(semana => semana.containsToday));
}

function setPeriodMonth(mes, semana = semanaInicial(mes)) {
    periodoMes = mes;
    periodoSemana = semana;
}

function goToMonthlyProgress(mes) {
    setPeriodMonth(Number(mes));
    switchView('mensual');
    document.querySelector('[data-view="mensual"]').focus({ preventScroll: true });
}

function navigatePeriod(dir) {
    if (currentView === 'semestral') {
        const mesDestino = periodoMes + dir * 6;
        if (mesDestino >= 1 && mesDestino <= 12) setPeriodMonth(mesDestino);
    } else if (currentView === 'mensual') {
        setPeriodMonth(Math.max(1, Math.min(12, periodoMes + dir)));
    } else if (currentView === 'semanal') {
        const ultimaSemana = buildSemanasCalendario(periodoMes).length - 1;
        if (periodoSemana + dir >= 0 && periodoSemana + dir <= ultimaSemana) {
            periodoSemana += dir;
        } else if (dir > 0 && periodoMes < 12) {
            setPeriodMonth(periodoMes + 1, 0);
        } else if (dir < 0 && periodoMes > 1) {
            const mesAnterior = periodoMes - 1;
            setPeriodMonth(mesAnterior, buildSemanasCalendario(mesAnterior).length - 1);
        }
    }
    rebuildAllTables();
}

function navigateToToday() {
    if (ANIO !== ANIO_ACTUAL) return;
    setPeriodMonth(MES_ACTUAL);
    rebuildAllTables();
}

function updatePeriodControls() {
    document.getElementById('mesFilterSelect').value = String(periodoMes);
    const prev = document.getElementById('ganttPeriodPrev');
    const next = document.getElementById('ganttPeriodNext');
    if (currentView === 'semestral') {
        prev.disabled = periodoMes <= 6;
        next.disabled = periodoMes > 6;
    } else {
        prev.disabled = periodoMes === 1 && (currentView !== 'semanal' || periodoSemana === 0);
        next.disabled = periodoMes === 12
            && (currentView !== 'semanal' || periodoSemana === buildSemanasCalendario(12).length - 1);
    }
}

// ============ REBUILD TABLE COLUMNS ============
function rebuildAllTables() {
    const label = document.getElementById('periodLabel');
    let columns = [];

    if (currentView === 'anual') {
        columns = buildAnualColumns();
    } else if (currentView === 'semestral') {
        columns = buildSemestralColumns();
        label.textContent = 'Semestre ' + (periodoMes <= 6 ? 1 : 2) + ' (' + MESES[columns[0].mes] + ' – ' + MESES[columns[columns.length-1].mes] + ')';
    } else if (currentView === 'mensual') {
        columns = buildMensualColumns(periodoMes);
        label.textContent = MESES[periodoMes] + ' ' + ANIO;
    } else if (currentView === 'semanal') {
        columns = buildSemanalColumns(periodoMes, periodoSemana);
        const semana = buildSemanasCalendario(periodoMes)[periodoSemana];
        label.textContent = semana ? 'Semana ' + semana.dayStart + '–' + semana.dayEnd + ' · ' + MESES[periodoMes] + ' ' + ANIO : MESES[periodoMes] + ' ' + ANIO;
    }

    // Update each gantt table
    document.querySelectorAll('.sst-gantt').forEach(table => {
        rebuildTableHeaders(table, columns);
        rebuildTableRows(table, columns);
    });

    updatePeriodControls();
    updateStats();
    applyActivityFilter();
}

function buildAnualColumns() {
    const cols = [];
    for (let m = 1; m <= 12; m++) {
        cols.push({ type: 'month', mes: m, label: MESES_CORTO[m], highlight: m === periodoMes });
    }
    return cols;
}

function buildSemestralColumns() {
    const start = periodoMes <= 6 ? 1 : 7;
    const end = start + 5;
    const cols = [];
    for (let m = start; m <= end; m++) {
        cols.push({ type: 'month', mes: m, label: MESES_CORTO[m], highlight: m === periodoMes });
    }
    return cols;
}

function buildMensualColumns(mes) {
    return buildSemanasCalendario(mes).map((semana, index) => ({
        type: 'week', mes, weekNum: index + 1,
        ...semana,
        label: 'S' + (index + 1) + ' (' + semana.dayStart + '-' + semana.dayEnd + ')',
        highlight: semana.containsToday,
    }));
}

function buildSemanasCalendario(mes) {
    const lastDay = new Date(ANIO, mes, 0).getDate();
    const weeks = [];
    let start = 1;
    while (start <= lastDay) {
        const dayOfWeek = new Date(ANIO, mes - 1, start).getDay();
        const daysUntilSunday = (7 - dayOfWeek) % 7;
        const end = Math.min(lastDay, start + daysUntilSunday);
        weeks.push({
            dayStart: start,
            dayEnd: end,
            startKey: dateKey(ANIO, mes, start),
            endKey: dateKey(ANIO, mes, end),
            containsToday: ANIO === ANIO_ACTUAL && MES_ACTUAL === mes && DIA_ACTUAL >= start && DIA_ACTUAL <= end,
        });
        start = end + 1;
    }
    return weeks;
}

function dateKey(year, month, day) {
    return year + '-' + String(month).padStart(2, '0') + '-' + String(day).padStart(2, '0');
}

function buildSemanalColumns(mes, semanaIndex) {
    const semana = buildSemanasCalendario(mes)[semanaIndex] || buildSemanasCalendario(mes)[0];
    const dayNames = ['Dom','Lun','Mar','Mié','Jue','Vie','Sáb'];
    const cols = [];
    if (!semana) return cols;
    for (let d = semana.dayStart; d <= semana.dayEnd; d++) {
        const dow = new Date(ANIO, mes - 1, d).getDay();
        cols.push({
            type: 'day', mes, day: d, dow,
            dateKey: dateKey(ANIO, mes, d),
            label: dayNames[dow] + ' ' + d,
            highlight: semana.containsToday && DIA_ACTUAL === d
        });
    }
    return cols;
}

function rebuildTableHeaders(table, columns) {
    const thead = table.querySelector('thead tr');
    if (!thead) return;

    // Remove existing time-columns (keep first 4: Actividad, Responsable, Prior., Estado)
    const fixedCols = 4;
    while (thead.children.length > fixedCols + 1) { // +1 for actions column
        thead.removeChild(thead.children[fixedCols]);
    }

    // Insert new columns before the actions column (last th)
    const actionsTh = thead.lastElementChild;
    columns.forEach(col => {
        const th = document.createElement('th');
        th.className = 'sst-th-mes' + (col.highlight ? ' sst-mes-actual' : '');
        th.textContent = col.label;
        th.scope = 'col';
        thead.insertBefore(th, actionsTh);
    });

    // Update colspan for planes de accion rows
    const totalCols = fixedCols + columns.length + 1;
    table.querySelectorAll('.sst-planes-row td[colspan], .sst-empty-row').forEach(td => {
        td.setAttribute('colspan', totalCols);
    });
}

function rebuildTableRows(table, columns) {
    table.querySelectorAll('.sst-act-row').forEach(row => {
        const actId = parseInt(row.dataset.actividadId);
        const actData = getActividadData(actId);
        if (!actData) return;
        updateMonthlyRowSummary(row, actData, columns[0]?.mes);
        const fixedCols = 4;
        const tds = Array.from(row.children);
        const actionsTd = tds[tds.length - 1];
        while (row.children.length > fixedCols + 1) {
            row.removeChild(row.children[fixedCols]);
        }

        columns.forEach(col => {
            const td = document.createElement('td');
            td.className = 'sst-td-mes' + (col.highlight ? ' sst-mes-actual' : '');
            td.style.textAlign = 'center';

            const granular = ['DIARIA', 'SEMANAL'].includes(actData.periodicidad);
            const seg = getSeguimientoMes(actData, col.mes);
            const occurrences = (actData.ocurrencias || []);
            let selected = [];
            if (col.type === 'week') {
                selected = occurrences.filter(o => o.fecha_inicio <= col.endKey && o.fecha_fin >= col.startKey);
            } else if (col.type === 'day') {
                selected = occurrences.filter(o => o.fecha_programada === col.dateKey);
            } else {
                selected = occurrences.filter(o => Number((o.fecha_programada || '').slice(5, 7)) === Number(col.mes));
            }

            if (granular && selected.length) {
                if (col.type === 'day' && actData.periodicidad === 'SEMANAL' && selected[0].fecha_programada !== col.dateKey) {
                    row.insertBefore(td, actionsTd);
                    return;
                }
                const done = selected.filter(o => o.realizado).length;
                const total = selected.length;
                const target = done < total ? selected.find(o => !o.realizado) : selected[selected.length - 1];
                td.appendChild(buildOccurrenceControl(actData, selected, done, total, target, col));
            } else if (actData.periodicidad === 'MENSUAL' && seg?.programado && (col.type === 'week' || col.type === 'day')) {
                const week = col.type === 'week'
                    ? col
                    : buildSemanasCalendario(col.mes).find(item => col.day >= item.dayStart && col.day <= item.dayEnd);
                if (week) td.appendChild(buildMonthlyWeekControl(actData, seg, col, week));
            } else if (!granular && seg?.programado) {
                const anchor = actData.fecha_inicio || dateKey(ANIO, col.mes, 1);
                const shouldShow = col.type === 'month' || (col.type === 'week' && col.dayStart === 1) || (col.type === 'day' && col.dateKey === anchor);
                if (shouldShow) {
                    const cantProg = Number(seg.cantidad_programada || actData.cantidad_programada || 1);
                    const cantReal = Number(seg.cantidad_realizada || 0);
                    const done = !!seg.realizado;
                    const control = buildLegacyControl(actData, col, done, cantReal, cantProg);
                    td.appendChild(control);
                }
            }

            row.insertBefore(td, actionsTd);
        });
    });
}

function monthlyProgressTotal(seg, target) {
    return Math.max(0, Number(seg?.cantidad_realizada || 0));
}

function updateMonthlyRowSummary(row, actData, mes) {
    let summary = row.querySelector('.sst-monthly-row-summary');
    if (actData.periodicidad !== 'MENSUAL' || !['mensual', 'semanal'].includes(currentView) || !mes) {
        if (summary) summary.remove();
        return;
    }
    if (!summary) {
        summary = document.createElement('small');
        summary.className = 'sst-monthly-row-summary';
        row.firstElementChild.appendChild(summary);
    }
    const seg = getSeguimientoMes(actData, mes);
    if (!seg?.programado) {
        summary.textContent = '';
        return;
    }
    const target = Number(seg.cantidad_programada || actData.cantidad_programada || 1);
    const total = monthlyProgressTotal(seg, target);
    const attributed = (actData.semanas || [])
        .filter(item => Number(item.mes) === Number(mes))
        .reduce((sum, item) => sum + Number(item.cantidad_realizada || 0), 0);
    const unassigned = Math.max(0, total - attributed);
    summary.textContent = MESES_CORTO[mes] + ': ' + total + '/' + target + ' · ' + Math.round(total / target * 100) + '%' + (unassigned ? ' · ' + unassigned + ' sin semana' : '');
}

function buildMonthlyWeekControl(actData, seg, col, week) {
    const target = Number(seg.cantidad_programada || actData.cantidad_programada || 1);
    const total = monthlyProgressTotal(seg, target);
    const weekRecord = (actData.semanas || []).find(item => Number(item.mes) === Number(col.mes) && item.semana_inicio === week.startKey);
    const weekDone = Number(weekRecord?.cantidad_realizada || 0);
    const single = target === 1 && !actData.permitir_exceder_meta && total <= 1;
    const complete = total >= target;
    const wrapper = document.createElement('span');
    wrapper.className = 'sst-weekly-control';

    const main = document.createElement(PUEDE_EDITAR ? 'button' : 'span');
    main.className = 'gantt-cell ' + (single && complete ? 'gantt-done' : (weekDone > 0 ? 'gantt-partial' : 'gantt-plan'));
    main.textContent = single ? (complete ? '✓' : '○') : (weekDone > 0 ? String(weekDone) : (complete && !actData.permitir_exceder_meta ? '·' : '+'));
    main.title = actData.nombre + ' · semana ' + week.dayStart + '–' + week.dayEnd + ': ' + weekDone + ' registro(s). Total del mes ' + total + '/' + target + '.' + (PUEDE_EDITAR ? (single ? ' Clic para marcar o desmarcar el mes.' : ' Clic para sumar uno en esta semana.') : ' Solo lectura.');
    main.setAttribute('aria-label', main.title);
    if (PUEDE_EDITAR) {
        main.type = 'button';
        main.disabled = monthlyProgressBusy || (!single && complete && !actData.permitir_exceder_meta);
        main.onclick = () => updateMonthlyWeekProgress(actData.id, col.mes, week.startKey, 1, main);
    }
    wrapper.appendChild(main);

    if (PUEDE_EDITAR && !single && weekDone > 0) {
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'sst-week-minus';
        remove.textContent = '−';
        remove.title = 'Quitar un registro de esta semana';
        remove.setAttribute('aria-label', remove.title + ' para ' + actData.nombre);
        remove.disabled = monthlyProgressBusy;
        remove.onclick = () => updateMonthlyWeekProgress(actData.id, col.mes, week.startKey, -1, remove);
        wrapper.appendChild(remove);
    }
    return wrapper;
}

function buildOccurrenceControl(actData, occurrences, done, total, target, col) {
    const complete = done === total;
    const todayKey = dateKey(ANIO_ACTUAL, MES_ACTUAL, DIA_ACTUAL);
    const overdue = occurrences.some(occurrence => !occurrence.realizado && occurrence.fecha_fin && occurrence.fecha_fin < todayKey);
    const el = document.createElement(PUEDE_EDITAR ? 'button' : 'span');
    el.className = 'gantt-cell ' + (complete ? 'gantt-done' : (done > 0 ? 'gantt-partial' : (overdue ? 'gantt-overdue' : 'gantt-plan')));
    el.textContent = total > 1 ? done + '/' + total : (complete ? '✓' : overdue ? '!' : '○');
    el.title = actData.nombre + ': ' + done + '/' + total + ' fecha(s) realizadas.' + (overdue ? ' Hay fechas vencidas.' : '') + (PUEDE_EDITAR ? (total > 1 ? ' Clic para revisar cada fecha.' : ' Clic para actualizar.') : ' Solo lectura.');
    el.setAttribute('aria-label', el.title);
    if (PUEDE_EDITAR) el.onclick = () => total > 1
        ? openOccurrenceModal(actData.id, occurrences, col.label)
        : toggleOcurrencia(actData.id, target.id, el);
    else el.style.cursor = 'default';
    return el;
}

function openOccurrenceModal(actId, occurrences, periodLabel) {
    occurrenceModalContext = {actId, ids: occurrences.map(o => Number(o.id)), periodLabel};
    document.getElementById('occurrenceModal').style.display = 'flex';
    renderOccurrenceModal();
}

function closeOccurrenceModal() {
    document.getElementById('occurrenceModal').style.display = 'none';
    occurrenceModalContext = null;
}

function renderOccurrenceModal() {
    if (!occurrenceModalContext) return;
    const {actId, ids, periodLabel} = occurrenceModalContext;
    const actData = getActividadData(actId);
    if (!actData) return;
    const occurrences = (actData.ocurrencias || [])
        .filter(o => ids.includes(Number(o.id)))
        .sort((a, b) => a.fecha_programada.localeCompare(b.fecha_programada));
    const done = occurrences.filter(o => o.realizado).length;

    document.getElementById('occurrenceModalTitle').textContent = actData.nombre + ' · ' + periodLabel;
    document.getElementById('occurrenceModalSummary').textContent = done + '/' + occurrences.length + ' fechas realizadas. Selecciona una fecha para marcarla o desmarcarla.';

    const list = document.getElementById('occurrenceModalList');
    list.replaceChildren();
    occurrences.forEach(occurrence => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'sst-occurrence-item' + (occurrence.realizado ? ' is-done' : '');
        button.disabled = occurrenceModalBusy;
        button.setAttribute('aria-pressed', occurrence.realizado ? 'true' : 'false');

        const date = document.createElement('span');
        date.textContent = new Date(occurrence.fecha_programada + 'T12:00:00')
            .toLocaleDateString('es-CL', {weekday: 'long', day: 'numeric', month: 'long'});
        const status = document.createElement('strong');
        status.textContent = occurrence.realizado ? '✓ Realizado' : '○ Pendiente';
        button.append(date, status);
        button.onclick = () => toggleOcurrencia(actId, occurrence.id, button);
        list.appendChild(button);
    });

    const resetButton = document.getElementById('occurrenceResetButton');
    resetButton.disabled = occurrenceModalBusy || done === 0;
    resetButton.title = done === 0 ? 'No hay marcas que quitar en este período' : 'Quitar todas las marcas de este período';
}

async function resetOccurrencePeriod() {
    if (!occurrenceModalContext || occurrenceModalBusy) return;
    const {actId, ids} = occurrenceModalContext;
    const actData = getActividadData(actId);
    const done = (actData?.ocurrencias || []).filter(o => ids.includes(Number(o.id)) && o.realizado);
    if (!done.length || !confirm('¿Desmarcar las ' + done.length + ' fechas realizadas de este período?')) return;

    occurrenceModalBusy = true;
    renderOccurrenceModal();
    try {
        const response = await fetch("{{ url('carta-gantt/actividades') }}/" + actId + "/ocurrencias/reset", {
            method: 'PATCH',
            headers: {'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'},
            body: JSON.stringify({ocurrencia_ids: ids})
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'HTTP ' + response.status);

        (data.ocurrencias || []).forEach(updated => {
            const occurrence = (actData.ocurrencias || []).find(o => Number(o.id) === Number(updated.id));
            if (occurrence) occurrence.realizado = !!updated.realizado;
        });
        Object.entries(data.resumenes || {}).forEach(([month, summary]) => {
            actData.seguimiento[month] = summary;
        });
        actData.estado = data.estado || actData.estado;
        rebuildAllTables();
    } catch (error) {
        console.error(error);
        alert('No se pudo reiniciar el período. ' + error.message);
    } finally {
        occurrenceModalBusy = false;
        renderOccurrenceModal();
    }
}

function buildLegacyControl(actData, col, done, cantReal, cantProg) {
    const el = document.createElement(PUEDE_EDITAR ? 'button' : 'span');
    const overdue = !done && isPastProgramMonth(col.mes);
    const state = done ? 'realizado' : overdue ? 'vencido' : cantReal > 0 ? 'parcial' : 'programado';
    el.className = 'gantt-cell ' + (done ? 'gantt-done' : (cantReal > 0 ? 'gantt-partial' : (overdue ? 'gantt-overdue' : 'gantt-plan')));
    el.textContent = cantReal > cantProg ? Math.round(cantReal / cantProg * 100) + '%' : (cantProg > 1 ? (done ? '✓' : cantReal + '/' + cantProg) : (done ? '✓' : overdue ? '!' : '○'));
    el.title = actData.nombre + ' · ' + col.label + ': ' + state + ', ' + cantReal + ' de ' + cantProg + ' ejecuciones.' + (actData.periodicidad === 'MENSUAL' ? ' Clic para ver las semanas del mes.' : '');
    el.setAttribute('aria-label', el.title);
    if (PUEDE_EDITAR) el.onclick = () => actData.periodicidad === 'MENSUAL'
        ? goToMonthlyProgress(col.mes)
        : toggleSeguimiento(actData.id, col.mes, el);
    else el.style.cursor = 'default';
    return el;
}

// ============ ACTIVITY FILTERS ============
function setActivityFilter(filter) {
    currentActivityFilter = filter;
    document.querySelectorAll('.sst-filter-btn').forEach(btn => {
        const active = btn.dataset.filter === filter;
        btn.classList.toggle('active', active);
        btn.setAttribute('aria-pressed', String(active));
    });
    applyActivityFilter();
}

function getSelectedActivityMonth() {
    return periodoMes;
}

function getActividadData(actId) {
    return actividadesPorId.get(Number(actId));
}

function getSeguimientoMes(actData, mes) {
    return actData?.seguimiento?.[mes] || actData?.seguimiento?.[String(mes)] || null;
}

function actividadTieneVencidos(actData) {
    if (!actData?.seguimiento) return false;
    for (let m = 1; m <= 12; m++) {
        const s = getSeguimientoMes(actData, m);
        const cantidadRealizada = parseInt(s?.cantidad_realizada || 0);
        if (s?.programado && !s?.realizado && isPastProgramMonth(m) && cantidadRealizada === 0) {
            return true;
        }
    }
    return false;
}

function matchesFilter(actData, filter) {
    if (!actData || filter === 'all') return true;

    const mes = getSelectedActivityMonth();
    const seg = getSeguimientoMes(actData, mes);

    if (filter === 'unassigned') {
        return !actData.responsable_vinculado;
    }
    if (filter === 'mine') {
        if (USER_HAS_PROGRAM_SCOPE) return true;
        return parseInt(actData.responsable_id || 0) === parseInt(CURRENT_USER_ID);
    }
    if (filter === 'pending') {
        return !!(seg?.programado && !seg?.realizado && parseInt(seg?.cantidad_realizada || 0) === 0);
    }
    if (filter === 'partial') {
        return !!(seg?.programado && !seg?.realizado && Number(seg.cantidad_realizada) > 0);
    }
    if (filter === 'overdue') {
        return actividadTieneVencidos(actData);
    }
    if (filter === 'done') {
        return !!(seg?.programado && seg?.realizado);
    }

    return true;
}

function normalizarBusqueda(valor) {
    return valor.normalize('NFD').replace(/[̀-ͯ]/g, '').toLocaleLowerCase('es').trim();
}

function clearActivityFilters() {
    document.getElementById('ganttSearch').value = '';
    setActivityFilter('all');
}

function updateActivityFilterBadges(actividades) {
    document.querySelectorAll('[data-filter-badge]').forEach(badge => {
        badge.textContent = actividades.filter(actividad => matchesFilter(actividad, badge.dataset.filterBadge)).length;
    });
}

function closeActivityDetailRows(actId) {
    ['planes-', 'comentarios-', 'reprog-', 'historial-'].forEach(prefix => {
        const row = document.getElementById(prefix + actId);
        if (row) row.style.display = 'none';
    });
}

function applyActivityFilter() {
    const terms = normalizarBusqueda(document.getElementById('ganttSearch').value).split(/\s+/).filter(Boolean);
    const candidates = actividadesData.filter(actividad => terms.every(term => busquedaPorId.get(Number(actividad.id)).includes(term)));
    updateActivityFilterBadges(candidates);
    const visibleIds = new Set(candidates.filter(actividad => matchesFilter(actividad, currentActivityFilter)).map(actividad => Number(actividad.id)));
    const isFiltered = terms.length > 0 || currentActivityFilter !== 'all';

    const rows = Array.from(document.querySelectorAll('.sst-act-row'));
    let visible = 0;

    rows.forEach(row => {
        const actId = parseInt(row.dataset.actividadId);
        const show = visibleIds.has(actId);
        row.style.display = show ? '' : 'none';
        if (show) visible++;
        else closeActivityDetailRows(actId);
    });

    document.querySelectorAll('.sst-cat-card').forEach(card => {
        const cardRows = Array.from(card.querySelectorAll('.sst-act-row'));
        const visibleRows = cardRows.filter(row => row.style.display !== 'none');
        const count = card.querySelector('[data-filter-count]');
        card.style.display = !isFiltered || visibleRows.length > 0 ? '' : 'none';
        if (count) {
            const progreso = count.dataset.progress || '0';
            const actividades = isFiltered ? visibleRows.length + '/' + cardRows.length + ' visibles' : cardRows.length + ' actividades';
            count.textContent = actividades + ' · ' + progreso + '% avance';
        }
    });

    const info = document.getElementById('activityFilterInfo');
    if (info) {
        const usaMes = ['pending', 'partial', 'done'].includes(currentActivityFilter);
        info.textContent = visible + ' de ' + rows.length + ' actividades visibles'
            + (usaMes ? ' · ' + MESES[periodoMes] + ' ' + ANIO : '');
    }

    const empty = document.getElementById('activityFilterEmpty');
    if (empty) {
        empty.style.display = rows.length > 0 && visible === 0 ? 'flex' : 'none';
    }
    document.dispatchEvent(new Event('gantt-filter-updated'));
}

// ============ SEGUIMIENTO AJAX ============
async function updateMonthlyWeekProgress(actId, mes, weekStart, direction, button) {
    if (monthlyProgressBusy) return;
    monthlyProgressBusy = true;
    button.disabled = true;
    try {
        const response = await fetch("{{ url('carta-gantt/actividades') }}/" + actId + "/seguimiento/semana", {
            method: 'PATCH',
            headers: {'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'},
            body: JSON.stringify({mes, semana_inicio: weekStart, direccion: direction})
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'HTTP ' + response.status);

        const actData = getActividadData(actId);
        if (!actData) return;
        actData.seguimiento[mes] = data.seguimiento;
        actData.semanas = (actData.semanas || []).filter(item => Number(item.mes) !== Number(mes))
            .concat(data.semanas || []);
        actData.estado = data.estado || actData.estado;
    } catch (error) {
        console.error(error);
        alert('No se pudo actualizar el avance semanal. ' + error.message);
    } finally {
        monthlyProgressBusy = false;
        rebuildAllTables();
    }
}

function toggleSeguimiento(actId, mes, el) {
    el.style.opacity = '.5';
    el.style.pointerEvents = 'none';
    fetch("{{ url('carta-gantt/actividades') }}/" + actId + "/seguimiento", {
        method: 'PATCH',
        headers: {'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'},
        body: JSON.stringify({mes: mes})
    })
    .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
    .then(data => {
        // Update local data
        const actData = getActividadData(actId);
        if (actData) {
            if (actData.seguimiento[mes]) {
                actData.seguimiento[mes].realizado = data.realizado;
                actData.seguimiento[mes].cantidad_realizada = (data.cantidad_realizada > 0) ? data.cantidad_realizada : (data.realizado ? 1 : 0);
            }
            if (data.estado) {
                actData.estado = data.estado;
            }
        }
        // Rebuild the current view to reflect changes
        rebuildAllTables();
    })
    .catch(err => { console.error(err); alert('Error al actualizar seguimiento.'); })
    .finally(() => { el.style.opacity = '1'; el.style.pointerEvents = ''; });
}

function toggleOcurrencia(actId, occurrenceId, el) {
    if (occurrenceModalBusy) return;
    occurrenceModalBusy = true;
    renderOccurrenceModal();
    el.style.opacity = '.5';
    el.style.pointerEvents = 'none';
    fetch("{{ url('carta-gantt/actividades') }}/" + actId + "/ocurrencias/" + occurrenceId + "/toggle", {
        method: 'PATCH',
        headers: {'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'},
        body: JSON.stringify({})
    })
    .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
    .then(data => {
        const actData = getActividadData(actId);
        if (!actData) return;
        const occurrence = (actData.ocurrencias || []).find(o => Number(o.id) === Number(occurrenceId));
        if (occurrence) occurrence.realizado = !!data.ocurrencia.realizado;
        const month = Number((data.ocurrencia.fecha_programada || '').slice(5, 7));
        if (actData.seguimiento[month]) {
            actData.seguimiento[month] = data.resumen;
        }
        actData.estado = data.estado || actData.estado;
        rebuildAllTables();
        renderOccurrenceModal();
    })
    .catch(err => { console.error(err); alert('Error al actualizar la ocurrencia.'); })
    .finally(() => {
        occurrenceModalBusy = false;
        el.style.opacity = '1';
        el.style.pointerEvents = '';
        renderOccurrenceModal();
    });
}

// ============ PLANES DE ACCIÓN ============
function togglePlanes(actId) {
    const row = document.getElementById('planes-' + actId);
    if (row) row.style.display = row.style.display === 'none' ? '' : 'none';
}

function toggleComentarios(actId) {
    const row = document.getElementById('comentarios-' + actId);
    if (row) row.style.display = row.style.display === 'none' ? '' : 'none';
}

function scrollToActividad(actId) {
    const row = document.querySelector('[data-actividad-id="' + actId + '"]');
    if (!row) return;

    if (row.style.display === 'none') clearActivityFilters();
    const behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
    row.scrollIntoView({ behavior, block: 'center', inline: 'nearest' });
    row.classList.add('sst-row-focus');
    setTimeout(() => row.classList.remove('sst-row-focus'), 1800);
}

function openActividadComentarios(actId) {
    scrollToActividad(actId);
    const row = document.getElementById('comentarios-' + actId);
    if (row && row.style.display === 'none') {
        toggleComentarios(actId);
    }

    setTimeout(() => {
        const target = document.getElementById('comentarios-' + actId);
        if (target) target.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, 220);
}

function toggleReprogramaciones(actId) {
    const row = document.getElementById('reprog-' + actId);
    if (row) row.style.display = row.style.display === 'none' ? '' : 'none';
}

function toggleHistorial(actId) {
    const row = document.getElementById('historial-' + actId);
    if (row) row.style.display = row.style.display === 'none' ? '' : 'none';
}

function openReprogramar(actId, mesesVencidos) {
    const modal = document.getElementById('reprogramarModal');
    const form = document.getElementById('reprogramarForm');
    const selectOrig = document.getElementById('reprog_mes_original');
    const selectNuevo = document.getElementById('reprog_mes_nuevo');
    const meses = ['','Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
    const mesActual = ANIO === ANIO_ACTUAL ? MES_ACTUAL : 1;

    form.action = '/carta-gantt/actividades/' + actId + '/reprogramar';

    // Populate mes_original with overdue months
    selectOrig.innerHTML = '<option value="">Seleccione...</option>';
    mesesVencidos.forEach(m => {
        selectOrig.innerHTML += `<option value="${m}">${meses[m]}</option>`;
    });

    // Populate mes_nuevo with valid months for the program year
    selectNuevo.innerHTML = '<option value="">Seleccione...</option>';
    if (ANIO < ANIO_ACTUAL) {
        selectNuevo.innerHTML = '<option value="">Programa de año anterior</option>';
    } else {
        for (let m = mesActual; m <= 12; m++) {
            selectNuevo.innerHTML += `<option value="${m}">${meses[m]}</option>`;
        }
    }

    document.getElementById('reprog_motivo').value = '';
    modal.style.display = 'flex';
}

function closeReprogramar() {
    document.getElementById('reprogramarModal').style.display = 'none';
}

// ============ ADD ACTIVIDAD ============
function toggleAddActividad(catId) {
    const el = document.getElementById('addAct-' + catId);
    if (el) el.style.display = el.style.display === 'none' ? '' : 'none';
}

// ============ ADD CATEGORÍA ============
function toggleAddCat() {
    const el = document.getElementById('addCat');
    if (el) el.style.display = el.style.display === 'none' ? '' : 'none';
}

// ============ EDIT MODAL ============
function openEditModal(row) {
    const data = JSON.parse(row.dataset.act);
    const modal = document.getElementById('editModal');
    const form = document.getElementById('editForm');
    form.action = "{{ url('carta-gantt/actividades') }}/" + data.id;
    document.getElementById('edit-nombre').value = data.nombre || '';
    document.getElementById('edit-descripcion').value = data.descripcion || '';
    const actividad = getActividadData(data.id);
    const responsable = document.getElementById('edit-responsable');
    responsable.value = data.responsable_id || '';
    responsable.closest('[data-person-field]').dispatchEvent(new Event('reset-person-search'));
    const original = document.getElementById('ganttImportedOwner');
    original.hidden = !actividad?.responsable_original;
    original.textContent = actividad?.responsable_original ? 'Texto registrado: ' + actividad.responsable_original : '';
    document.getElementById('ganttEditOther').open = false;
    document.getElementById('ganttEditSchedule').open = false;
    document.getElementById('edit-prioridad').value = data.prioridad || 'MEDIA';
    document.getElementById('edit-estado').value = data.estado || 'PENDIENTE';
    document.getElementById('edit-periodicidad').value = data.periodicidad || '';
    document.getElementById('edit-cantidad').value = data.cantidad_programada || 1;
    document.getElementById('edit-permitir-exceder-meta').checked = !!data.permitir_exceder_meta;
    document.getElementById('edit-fecha-inicio').value = data.fecha_inicio || '';
    document.getElementById('edit-fecha-fin').value = data.fecha_fin || '';

    // Set month checkboxes
    for (let m = 1; m <= 12; m++) {
        const cb = document.getElementById('edit-mes-' + m);
        if (cb) cb.checked = data.meses_prog && data.meses_prog.includes(m);
    }

    modal.showModal();
    modal.querySelector('.sst-modal-body').scrollTop = 0;
    if (responsable.value) document.getElementById('edit-nombre').focus();
    else {
        const search = modal.querySelector('[data-person-query]:not([hidden])');
        (search || responsable).focus();
    }
}

// ============ DETAIL MODAL ============
function openDetail(row) {
    const data = JSON.parse(row.dataset.act);
    const act = getActividadData(data.id);
    if (!act) return;

    const priLabels = {ALTA:'Alta',MEDIA:'Media',BAJA:'Baja'};
    const estLabels = {PENDIENTE:'Pendiente',EN_PROGRESO:'En Progreso',COMPLETADA:'Completada',CANCELADA:'Cancelada'};
    const perLabels = {UNICA:'Única',DIARIA:'Diaria',SEMANAL:'Semanal',QUINCENAL:'Quincenal',MENSUAL:'Mensual',BIMENSUAL:'Bimensual',TRIMESTRAL:'Trimestral',SEMESTRAL:'Semestral',ANUAL:'Anual'};

    document.getElementById('detail-title').innerHTML = '<i class="bi bi-info-circle"></i> ' + escHtml(act.nombre);

    let body = '<div class="sst-detail-grid">';
    body += detailItem('Categoría', act.categoria);
    body += detailItem('Responsable', act.responsable || '—');
    body += detailItem('Prioridad', priLabels[act.prioridad] || '—');
    body += detailItem('Estado', estLabels[act.estado] || '—');
    body += detailItem('Periodicidad', perLabels[act.periodicidad] || '—');
    const cantProg = act.cantidad_programada || 1;
    body += detailItem('Cantidad/mes', ['DIARIA', 'SEMANAL'].includes(act.periodicidad) ? 'Derivada de las fechas calendario' : (cantProg > 1 ? cantProg + ' repeticiones' : '1 (estándar)'));
    body += detailItem('Fecha Inicio', act.fecha_inicio || '—');
    body += detailItem('Fecha Fin', act.fecha_fin || '—');
    body += '</div>';

    if (act.descripcion) {
        body += '<div style="margin-bottom:1rem"><span class="sst-label">Descripción</span><p style="font-size:.85rem;margin:.2rem 0">' + escHtml(act.descripcion) + '</p></div>';
    }

    body += '<div style="margin-bottom:.5rem"><span class="sst-label">Seguimiento Mensual</span></div>';
    body += '<div class="sst-seg-grid">';
    for (let m = 1; m <= 12; m++) {
        const s = act.seguimiento[m];
        let cls = 'sst-seg-none';
        let txt = MESES_CORTO[m];
        if (s && s.programado) {
            const cantidadMes = s.cantidad_programada || cantProg;
            const cantReal = monthlyProgressTotal(s, cantidadMes);
            if (s.realizado) { cls = 'sst-seg-done'; txt += ' ' + cantReal+'/'+cantidadMes + ' · ' + Math.round(cantReal / cantidadMes * 100) + '%'; }
            else if (isPastProgramMonth(m)) { cls = 'sst-seg-late'; txt += cantidadMes > 1 ? ' ' + cantReal+'/'+cantidadMes : ' !'; }
            else { cls = 'sst-seg-prog'; txt += cantidadMes > 1 ? ' ' + cantReal+'/'+cantidadMes : ' ○'; }
        }
        body += '<div class="sst-seg-cell ' + cls + '">' + txt + '</div>';
    }
    body += '</div>';

    document.getElementById('detail-body').innerHTML = body;
    document.getElementById('detailModal').style.display = 'flex';
}

function detailItem(label, value) {
    return '<div class="sst-detail-item"><span class="sst-label">' + escHtml(label) + '</span><div class="sst-detail-value">' + escHtml(value) + '</div></div>';
}

// ============ HELPERS ============
function escHtml(str) {
    if (!str) return '';
    const d = document.createElement('div');
    d.textContent = str;
    return d.innerHTML;
}

// ============ STATS UPDATE ============
function filterByMonth(mes) {
    setPeriodMonth(Number(mes));
    rebuildAllTables();
}

function updateStats() {
    let progTotal = 0, realTotal = 0;
    let mesProgTotal = 0, mesRealTotal = 0;
    let completadas = 0, enProgreso = 0, vencidosMes = 0, pendientesMes = 0;
    let reprogMes = 0;
    const mesFiltro = periodoMes;

    // Helper: get realized quantity
    // Recorded quantities are authoritative, including overachievement.
    function getCantReal(s, cantProg) {
        return s.cantidad_realizada > 0 ? s.cantidad_realizada : 0;
    }

    actividadesData.forEach(a => {
        for (let m = 1; m <= 12; m++) {
            const s = a.seguimiento[m];
            if (s && s.programado) {
                const cantProg = s.cantidad_programada || a.cantidad_programada || 1;
                const cantReal = getCantReal(s, cantProg);
                progTotal += cantProg;
                realTotal += cantReal;
                if (!s.realizado && isPastProgramMonth(m)) vencidosMes++;
                // Selected month stats
                if (m === mesFiltro) {
                    mesProgTotal += cantProg;
                    mesRealTotal += cantReal;
                    if (s.realizado) { completadas++; }
                    else if (s.cantidad_realizada > 0) { enProgreso++; }
                    else { pendientesMes++; }
                }
            }
        }
        // Count reprogramaciones related to the selected month
        if (a.reprogramaciones) {
            a.reprogramaciones.forEach(r => {
                if (r.mes_original === mesFiltro || r.mes_nuevo === mesFiltro) reprogMes++;
            });
        }
    });

    const pct = progTotal > 0 ? Math.round(realTotal / progTotal * 100) : 0;
    const mesPct = mesProgTotal > 0 ? Math.round(mesRealTotal / mesProgTotal * 100) : 0;

    // Global progress
    const bar = document.getElementById('progressBar');
    const num = document.getElementById('progressNum');
    if (bar) bar.style.width = Math.min(100, pct) + '%';
    if (num) num.textContent = pct + '%';

    // Month progress
    const mBar = document.getElementById('monthProgressBar');
    const mNum = document.getElementById('monthProgressNum');
    const lblAvMes = document.getElementById('labelAvanceMes');
    if (mBar) mBar.style.width = Math.min(100, mesPct) + '%';
    if (mNum) mNum.textContent = mesPct + '%';
    if (lblAvMes) lblAvMes.querySelector('[data-progress-label]').textContent = 'Avance ' + MESES[mesFiltro];

    // Stat cards
    const mesLabel = MESES_CORTO[mesFiltro];
    const elComp = document.getElementById('statCompletadas');
    const elProg = document.getElementById('statEnProgreso');
    const elVenc = document.getElementById('statVencidas');
    const elPend = document.getElementById('statPendientes');
    const elReprog = document.getElementById('statReprogramaciones');
    const lblComp = document.getElementById('labelCompletadas');
    const lblProg = document.getElementById('labelEnProgreso');
    const lblPend = document.getElementById('labelPendientes');
    const lblReprog = document.getElementById('labelReprogramaciones');
    if (elComp) elComp.textContent = completadas;
    if (elProg) elProg.textContent = enProgreso;
    if (elVenc) elVenc.textContent = vencidosMes;
    if (elPend) elPend.textContent = pendientesMes;
    if (elReprog) elReprog.textContent = reprogMes;
    if (lblComp) lblComp.textContent = 'Completadas ' + mesLabel;
    if (lblProg) lblProg.textContent = 'En Progreso ' + mesLabel;
    if (lblPend) lblPend.textContent = 'Pendientes ' + mesLabel;
    if (lblReprog) lblReprog.textContent = 'Reprog. ' + mesLabel;

    // Update category progress bars
    document.querySelectorAll('.sst-cat-card').forEach(card => {
        let catProg = 0, catReal = 0;
        card.querySelectorAll('.sst-act-row').forEach(row => {
            const actId = parseInt(row.dataset.actividadId);
            const actData = getActividadData(actId);
            if (!actData) return;
            const cantProg = actData.cantidad_programada || 1;
            for (let m = 1; m <= 12; m++) {
                const s = actData.seguimiento[m];
                if (s && s.programado) {
                    catProg += s.cantidad_programada || cantProg;
                    catReal += getCantReal(s, cantProg);
                }
            }
        });
        const catPct = catProg > 0 ? Math.round(catReal / catProg * 100) : 0;
        const catFill = card.querySelector('.sst-cat-progress-fill');
        if (catFill) catFill.style.width = Math.min(100, catPct) + '%';
        const catInfo = card.querySelector('[data-filter-count]');
        if (catInfo) {
            const count = card.querySelectorAll('.sst-act-row').length;
            catInfo.dataset.progress = String(catPct);
            catInfo.textContent = count + ' actividades · ' + catPct + '% avance';
        }
    });
    applyActivityFilter();
}
</script>
