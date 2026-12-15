const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const sandbox = { window: {} };
vm.runInNewContext(fs.readFileSync(require.resolve('../../public/js/contenedores-rut.js'), 'utf8'), sandbox);
const { match, pasteRuts } = sandbox.window.ContenedoresRut;
const workers = [{id:1,rut:'12345678-K'}, {id:2,rut:'20067211-6'}, {id:3,rut:'20064234-0'}, {id:4,rut:null}];

test('pegar Excel normaliza puntos, K, guion, tabulaciones y duplicados', () => {
    const result = match('12.345.678-k\r\n12345678K\t20.067.211-6', workers);
    assert.equal(result.count, 2);
    assert.deepEqual([...result.unique], [1,2]);
    assert.equal(result.rows.length, 2);
});
test('el buscador conserva las filas de Excel antes de que el navegador las junte', () => {
    for (const directory of [true, false]) {
        for (const text of ['12.345.678-k\r\n200672116\r\n', '12345678K\t2006', '12345678K;200672116', '12345678K 200672116', '12345678K\ninvalido']) {
            assert.equal(pasteRuts(text, directory), true);
        }
        for (const text of ['Nelson Prueba', 'Operario 2', 'LTS QUILICURA', '2006', '']) {
            assert.equal(pasteRuts(text, directory), false);
        }
    }
    assert.equal(pasteRuts('12.345.678-k\r\n', true), false);
    assert.equal(pasteRuts('12.345.678-k\r\n', false), true);
});

test('un prefijo muestra todas las coincidencias sin seleccionar automáticamente', () => {
    const result = match('2006', workers);
    assert.equal(result.rows.length, 2);
    assert.equal(result.unique.size, 0);
});
test('los RUT faltantes, inválidos y ambiguos requieren revisión', () => {
    const result = match('12345678k; xx, 150000001', [...workers,{id:5,rut:'12.345.678-k'}]);
    assert.deepEqual([...result.ambiguous], ['12345678K']);
    assert.deepEqual([...result.invalid], ['XX']);
    assert.deepEqual([...result.missing], ['150000001']);
    assert.equal(result.unique.size, 0);
});
test('limpiar el campo no selecciona toda la dotación', () => {
    assert.equal(match('   \n',workers).rows.length, 0);
});
