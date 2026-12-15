(function (root) {
    'use strict';

    function equalize(selected) {
        if (!selected.size) return;
        const percentage = Math.floor(10000 / selected.size) / 100;
        for (const item of selected.values()) item.porcentaje = percentage;
    }

    function summary(selected) {
        const parts = Array.from(selected.values(), item => Math.round(Number(item.porcentaje || 0) * 100));
        const total = parts.reduce((sum, value) => sum + value, 0);
        const share = parts.length ? Math.floor(10000 / parts.length) : 0;
        const equal = share > 0 && parts.every(value => value === share);
        const valid = total === 10000 || equal;
        let hint = 'Agrega trabajadores para completar el equipo.';
        if (valid) {
            hint = total === 10000
                ? 'Distribución lista para validar.'
                : 'Reparto igual válido. Queda ' + ((10000 - total) / 100).toFixed(2).replace('.', ',') + '% sin asignar.';
        } else if (parts.length) {
            hint = 'Usa Repartir igual o ajusta los porcentajes manuales al 100%.';
        }
        return { total: total / 100, valid, equal, hint };
    }

    root.ContenedoresReparto = { equalize, summary };
})(typeof window === 'undefined' ? globalThis : window);
