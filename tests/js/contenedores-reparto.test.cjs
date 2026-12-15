const test = require('node:test');
const assert = require('node:assert/strict');
require('../../public/js/contenedores-reparto.js');
const { equalize, summary } = globalThis.ContenedoresReparto;
const crew = values => new Map(values.map((porcentaje, i) => [i, { porcentaje }]));

test('todas las personas reciben la misma cuota sin trasladar el resto a la última', () => {
    for (const [count, share, total] of [[1,100,100], [3,33.33,99.99], [4,25,100], [6,16.66,99.96], [7,14.28,99.96], [11,9.09,99.99]]) {
        const team = crew(Array(count).fill(null));
        equalize(team);
        assert.deepEqual([...team.values()].map(item => item.porcentaje), Array(count).fill(share));
        assert.equal(summary(team).valid, true);
        assert.equal(summary(team).total, total);
        if (total < 100) assert.match(summary(team).hint, /sin asignar/);
    }
});

test('no se acepta un reparto incompleto por estar cerca del 100%', () => {
    for (const shares of [[], [33,33,33], [50,49.99], [60,40.01], [16.67,16.67,16.67,16.67,16.67,16.67]]) {
        assert.equal(summary(crew(shares)).valid, false);
    }
    assert.equal(summary(crew([60,40])).valid, true);
});
