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
        if (total < 100) assert.match(summary(team).hint, /pesos enteros/);
    }
});

test('los pesos se dividen directamente y se muestra solamente el saldo real', () => {
    for (const [base, size, amount, remainder] of [[30000,3,10000,0], [33000,3,11000,0], [10000,3,3333,1], [30000,6,5000,0], [10000,7,1428,4], [320.83,3,106,2.83], [10001,2,5000,1]]) {
        const team = crew(Array(size).fill(null));
        equalize(team);
        const result = summary(team, base);
        assert.equal(result.perPerson, amount);
        assert.equal(result.remainder, remainder);
        assert.match(result.hint, remainder ? /sin asignar/ : /Pago completo/);
    }
    assert.equal(summary(crew([60,40]), 10000).perPerson, null);
    assert.equal(summary(crew([33.33,33.33,33.33]), null).perPerson, null);
});

test('no se acepta un reparto incompleto por estar cerca del 100%', () => {
    for (const shares of [[], [33,33,33], [50,49.99], [60,40.01], [16.67,16.67,16.67,16.67,16.67,16.67]]) {
        assert.equal(summary(crew(shares)).valid, false);
    }
    assert.equal(summary(crew([60,40])).valid, true);
});
