<script>
(() => {
    const toggle = document.getElementById('ganttBatchToggle');
    if (!toggle) return;

    const panel = document.getElementById('ganttBatchPanel');
    const count = document.getElementById('ganttBatchCount');
    const selectVisible = document.getElementById('ganttBatchVisible');
    const review = document.getElementById('ganttBatchReview');
    const dialog = document.getElementById('ganttBatchDialog');
    const inputs = document.getElementById('ganttBatchInputs');
    const list = document.getElementById('ganttBatchNames');
    const total = document.getElementById('ganttBatchTotal');
    const owner = document.getElementById('gantt-batch-owner');
    const boxes = [...document.querySelectorAll('.gantt-batch-select')];
    const limit = 500;

    const visibleBoxes = () => boxes.filter(box => box.closest('tr').style.display !== 'none');
    const selectedBoxes = () => boxes.filter(box => box.checked);
    const refresh = () => {
        const allSelected = selectedBoxes();
        const visible = visibleBoxes();
        const hidden = allSelected.length - visible.filter(box => box.checked).length;
        const label = allSelected.length === 1 ? '1 actividad seleccionada' : allSelected.length + ' actividades seleccionadas';
        count.textContent = label + (hidden ? ' · ' + hidden + ' fuera del filtro' : '');
        if (allSelected.length > limit) count.textContent += ' · Máximo ' + limit + ' por asignación';
        const everyVisibleSelected = visible.length > 0 && visible.every(box => box.checked);
        selectVisible.disabled = !visible.length;
        selectVisible.textContent = everyVisibleSelected ? 'Deseleccionar visibles' : 'Seleccionar visibles';
        review.disabled = !allSelected.length || allSelected.length > limit;
    };

    toggle.addEventListener('click', () => {
        const opening = panel.hidden;
        panel.hidden = !opening;
        toggle.setAttribute('aria-pressed', String(opening));
        toggle.textContent = opening ? 'Salir de la selección' : 'Asignar responsable';
        for (const box of boxes) {
            box.hidden = !opening;
            if (!opening) box.checked = false;
        }
        refresh();
    });
    boxes.forEach(box => box.addEventListener('change', refresh));
    document.addEventListener('gantt-filter-updated', refresh);

    selectVisible.addEventListener('click', () => {
        const visible = visibleBoxes();
        const select = visible.some(box => !box.checked);
        visible.forEach(box => { box.checked = select; });
        refresh();
    });

    review.addEventListener('click', () => {
        const selected = selectedBoxes();
        if (!selected.length || selected.length > limit) return;

        inputs.replaceChildren();
        list.replaceChildren();
        total.textContent = selected.length === 1 ? 'Actividad que cambiará de responsable' : 'Actividades que cambiarán de responsable (' + selected.length + ')';
        for (const box of selected) {
            const actividad = getActividadData(box.value);

            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'actividad_ids[]';
            input.value = box.value;
            inputs.append(input);

            const row = document.createElement('li');
            row.textContent = actividad.nombre;
            const current = document.createElement('small');
            const previous = actividad.responsable_vinculado
                ? actividad.responsable
                : (actividad.responsable_original ? 'Texto registrado: ' + actividad.responsable_original : 'Sin responsable');
            current.textContent = actividad.categoria + ' · ' + previous;
            row.append(current);
            list.append(row);
        }
        owner.value = '';
        owner.closest('[data-person-field]').dispatchEvent(new Event('reset-person-search'));
        dialog.showModal();
        (dialog.querySelector('[data-person-query]:not([hidden])') || owner).focus();
    });
    refresh();
})();
</script>
