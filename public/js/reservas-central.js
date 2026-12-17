(() => {
    const $ = id => document.getElementById(id);
    const planner = $('rv-period');
    if (!planner) return;

    const form = $('vr-booking-form');
    const car = $('vr-vehiculo');
    const day = $('rv-day');
    const from = $('vr-inicio');
    const until = $('vr-termino');
    const modal = $('rv-check');
    const [minDay, minTime] = planner.dataset.min.split('T');
    const minute = time => Number(time.slice(0, 2)) * 60 + Number(time.slice(3));
    const time = n => String(Math.floor(n / 60)).padStart(2, '0') + ':' + String(n % 60).padStart(2, '0');
    const date = value => new Date(value + 'T12:00:00Z');
    const shift = (value, days) => new Date(date(value).getTime() + days * 86400000).toISOString().slice(0, 10);
    const monday = value => shift(value, -((date(value).getUTCDay() + 6) % 7));
    const label = value => date(value).toLocaleDateString('es-CL', {timeZone:'UTC', weekday:'short', day:'numeric', month:'short', year:'numeric'});
    let weekly = planner.dataset.mode === 'semana';
    let latest = 0, active = null, checked = '', submitting = false;
    const options = $('rv-options');

    function setHours(field, first, last, choice) {
        field.replaceChildren();
        for (let i = first; i <= last; i += 15) field.add(new Option(time(i), time(i)));
        if ([...field.options].some(o => o.value === choice)) field.value = choice;
    }

    function setEnd(choice) {
        const n = minute(from.value);
        const suggested = Math.min(1020, n + Math.ceil(Number(planner.dataset.duration) / 15) * 15);
        setHours(until, n + 15, 1020, choice || time(suggested));
    }

    function controls(initial = false) {
        if (!day.value || !day.validity.valid) return;
        const start = monday(day.value);
        if (weekly) {
            day.value = start + 'T08:00' < planner.dataset.min ? shift(start, 7) : start;
        }
        const base = monday(day.value);
        $('rv-days').replaceChildren(...Array.from({length:weekly ? 5 : 7}, (_,i) => {
            const value = shift(base, i);
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.disabled = weekly || value < minDay;
            btn.setAttribute('aria-label', label(value));
            btn.setAttribute('aria-pressed', String(weekly || day.value === value));
            const small = document.createElement('small');
            small.textContent = ['Lun','Mar','Mié','Jue','Vie','Sáb','Dom'][i];
            btn.append(small, value.slice(-2));
            btn.addEventListener('click', () => {
                day.value = value;
                weekly = false;
                controls();
                refresh();
            });
            return btn;
        }));
        $('rv-days').classList.toggle('is-week', weekly);
        planner.querySelectorAll('button[data-mode]').forEach(b => b.setAttribute('aria-pressed', String(weekly === (b.dataset.mode === 'semana'))));
        planner.querySelector('label[for="rv-day"]').textContent = weekly ? 'Semana de la reserva' : 'Fecha de salida';
        $('rv-hours').hidden = weekly;
        $('rv-week').hidden = !weekly;
        $('rv-week').textContent = 'Del ' + label(base) + ' al ' + label(shift(base,4)) + '. Mismo vehículo, retiro a las 08:00 y devolución a las 17:00 en Central cada día.';
        setHours(from, day.value === minDay ? minute(minTime) : 480, 1005, initial ? from.dataset.time : from.value);
        setEnd(initial ? until.dataset.time : null);
    }

    function interval() {
        if (!day.value || !day.validity.valid || !from.value || !until.value) return null;
        return {
            modalidad: weekly ? 'semana' : 'dia',
            inicio: day.value + 'T' + (weekly ? '08:00' : from.value),
            termino: weekly ? shift(day.value,4) + 'T17:00' : day.value + 'T' + until.value
        };
    }
    const key = () => JSON.stringify(interval());
    function summary() {
        const hasCar = car.value && checked === key();
        $('vr-selected-vehicle').textContent = hasCar ? car.selectedOptions[0].textContent : 'Elige un vehículo disponible';
        $('rv-review').disabled = !hasCar;
        $('rv-review-hint').textContent = hasCar ? 'Revisa el horario antes de confirmar.' : 'Selecciona un vehículo para continuar.';
        options.querySelectorAll('[data-car]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.car === car.value)));
    }
    function accept(slot) {
        for (const [name, value] of Object.entries(slot)) form.elements[name].value = value;
        checked = JSON.stringify(slot);
        $('rv-summary-time').textContent = weekly ? $('rv-week').textContent : label(day.value) + ' · ' + from.value + ' a ' + until.value;
        summary();
    }
    async function refresh() {
        const serial = ++latest;
        active?.abort();
        checked = '';
        car.replaceChildren(new Option('Selecciona un vehículo', ''));
        options.replaceChildren();
        $('rv-summary-time').textContent = '';
        $('rv-retry').hidden = true;
        $('rv-initial')?.remove();
        summary();
        const slot = interval();
        if (!slot) {
            $('rv-message').textContent = 'Elige una fecha válida a partir del ' + label(minDay) + '.';
            return;
        }
        const url = new URL(planner.dataset.url);
        url.search = new URLSearchParams(slot).toString();
        $('rv-message').textContent = 'Consultando disponibilidad…';
        active = new AbortController();
        const timeout = setTimeout(controller => controller.abort(), 12000, active);
        try {
            const response = await fetch(url, {signal:active.signal, headers:{Accept:'application/json'}, cache:'no-store'});
            const data = await response.json();
            if (serial !== latest || key() !== JSON.stringify(slot)) return;
            if (!response.ok) {
                $('rv-message').textContent = data.mensaje || 'No se pudo consultar la disponibilidad.';
                $('rv-retry').hidden = false;
                return;
            }
            options.innerHTML = data.flota;
            $('rv-calendar').innerHTML = data.agenda;
            for (const item of data.autos) car.add(new Option(item.nombre, item.id));
            $('rv-message').textContent = '';
            accept(slot);
            history.replaceState(null, '', url.pathname + url.search);
        } catch {
            if (serial !== latest) return;
            $('rv-message').textContent = 'No se pudo actualizar la flota. Conservamos los datos del viaje.';
            $('rv-retry').hidden = false;
        } finally {
            clearTimeout(timeout);
        }
    }

    planner.querySelectorAll('button[data-mode]').forEach(btn => btn.addEventListener('click', () => {
        weekly = btn.dataset.mode === 'semana';
        if (!day.validity.valid) day.value = minDay;
        controls();
        refresh();
    }));
    day.addEventListener('change', () => { controls(); refresh(); });
    from.addEventListener('change', () => { setEnd(); refresh(); });
    until.addEventListener('change', refresh);
    $('rv-retry').addEventListener('click', refresh);
    options.addEventListener('click', event => {
        const btn = event.target.closest('button');
        if (!btn || checked !== key()) return;
        if (btn.dataset.slot) {
            const [a,b] = btn.dataset.slot.split(',');
            from.value = a;
            setEnd(b);
            refresh();
            planner.scrollIntoView({block:'start'});
        } else if (btn.dataset.car) {
            car.value = btn.dataset.car;
            summary();
            // En escritorio las tres secciones ya están a la vista.
            if (window.matchMedia('(max-width: 1199px)').matches) {
                $('reservar').scrollIntoView({block:'start'});
            } else {
                $('reservar').scrollIntoView({block:'nearest'});
            }
        }
    });
    function ready() {
        return !submitting && car.value && checked === key() && interval() &&
            Object.entries(interval()).every(([k,v]) => form.elements[k].value === v);
    }
    form.addEventListener('submit', e => {
        e.preventDefault();
        if (!ready()) return;
        $('rv-confirm-car').textContent = car.selectedOptions[0].textContent;
        $('rv-confirm-time').textContent = $('rv-summary-time').textContent;
        const stops = [...form.querySelectorAll('[data-destination-check]:checked')].map(c => c.closest('label').querySelector('span').textContent.trim());
        stops.push(form.elements.destino_otro.value.trim());
        $('rv-confirm-details').textContent = [...stops, $('vr-motivo').selectedOptions[0].textContent].filter(Boolean).join(' · ');
        modal.showModal();
    });
    $('rv-back').onclick = () => modal.close();
    $('rv-send').onclick = () => {
        if (!ready() || !form.reportValidity()) { modal.close(); return; }
        submitting = true;
        $('rv-send').disabled = true;
        $('rv-send').textContent = 'Confirmando…';
        form.submit();
    };
    window.addEventListener('pageshow', e => {
        if (!e.persisted) return;
        submitting = false;
        $('rv-send').disabled = false;
        $('rv-send').textContent = 'Confirmar reserva';
        modal.close();
        refresh();
    });
    controls(true);
    car.value = '';
    const slot = interval();
    if (slot && Object.entries(slot).every(([k,v]) => form.elements[k].value === v) && options.querySelector('.rv-total')) accept(slot);
    else refresh();
})();
