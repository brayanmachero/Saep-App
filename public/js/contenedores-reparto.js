(function (root) {
    'use strict';

    function equalize(selected) {
        if (!selected.size) return;
        const percentage = Math.floor(10000 / selected.size) / 100;
        for (const item of selected.values()) item.porcentaje = percentage;
    }

    function summary(selected, payment = null) {
        const parts = Array.from(selected.values(), item => Math.round(Number(item.porcentaje || 0) * 100));
        const total = parts.reduce((sum, value) => sum + value, 0);
        const share = parts.length ? Math.floor(10000 / parts.length) : 0;
        const equal = share > 0 && parts.every(value => value === share);
        const valid = total === 10000 || equal;
        const split = equal && parts.length > 1;
        const perPerson = split && payment != null ? Math.floor(payment / parts.length) : null;
        const remainder = perPerson == null ? null : (Math.round(payment * 100) - perPerson * 100 * parts.length) / 100;
        const money = value => '$' + value.toLocaleString('es-CL', { maximumFractionDigits: 2 });
        let hint = 'Agrega trabajadores para completar el equipo.';
        if (perPerson != null) {
            hint = money(perPerson) + ' por persona' + (remainder ? ' · ' + money(remainder) + ' sin asignar' : ' · Pago completo');
        } else if (split) {
            hint = 'Reparto igual. El monto se divide entre las personas en pesos enteros.';
        } else if (valid) {
            hint = 'Distribución lista para validar.';
        } else if (parts.length) {
            hint = 'Usa Repartir igual o ajusta los porcentajes manuales al 100%.';
        }
        return { total: total / 100, valid, equal, hint, perPerson, remainder };
    }

    root.ContenedoresReparto = { equalize, summary };
})(typeof window === 'undefined' ? globalThis : window);
