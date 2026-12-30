import test from 'node:test';
import assert from 'node:assert/strict';
import { armarPlan, calcular, opciones, recargoDeLista, TIENDA, INICIAL } from '../../resources/js/Components/Admin/creditos.js';

// Los mismos casos que tests/Feature/CreditosTest.php: el formulario y el servidor tienen que dar lo mismo
test('la lista: la mitad de inicial y 4 meses al 8 %', () => {
    const r = recargoDeLista(INICIAL, 16000, 8000, 4, 8);
    assert.equal(r, 2560);
    const p = calcular(INICIAL, 16000, 8000, r, 4, { primera: '2027-01-29', hoy: '2026-12-29' });
    assert.deepEqual(p.cronograma.map((f) => f.monto), [8000, 2640, 2640, 2640, 2640]);
    assert.deepEqual(p.cronograma.map((f) => f.saldo_restante), [10560, 7920, 5280, 2640, 0]);
    assert.deepEqual(p.cronograma.map((f) => f.vence_el), ['2026-12-29', '2027-01-29', '2027-02-28', '2027-03-29', '2027-04-29']);
    assert.deepEqual([p.cuota, p.saldo, p.total, p.tasa], [2640, 10560, 18560, 8]);
});

test('4 cuotas iguales con la 1.ª al firmar y el redondeo en la última', () => {
    const r = recargoDeLista(TIENDA, 12100, 0, 4, 8);
    assert.equal(r, 2178);
    const p = calcular(TIENDA, 12100, 0, r, 4, { hoy: '2026-12-29' });
    assert.deepEqual(p.cronograma.map((f) => f.monto), [3569.5, 3569.5, 3569.5, 3569.5]);
    assert.equal(p.cronograma[0].vence_el, '2026-12-29');
    assert.equal(p.total, 14278);
    assert.deepEqual(calcular(INICIAL, 10000, 0, 1000, 3).cronograma.map((f) => f.monto), [3666.66, 3666.66, 3666.68]);
});

test('¿cuántas cuotas? con la lista', () => {
    const o = Object.fromEntries(opciones(INICIAL, 16000, 8000, 8).map((x) => [x.cuotas, x]));
    assert.deepEqual([o[1].cuota, o[1].recargo, o[1].total], [8640, 640, 16640]);
    assert.deepEqual([o[4].cuota, o[4].recargo, o[4].total], [2640, 2560, 18560]);
});

test('armarPlan: la lista manda, menos se puede', () => {
    const f = { plan: INICIAL, modo: 'lista', numero_cuotas: 4, inicial_modo: 'pct', inicial_pct: 50, permutas: [], fecha_primera_cuota: '2027-01-29' };
    const p = armarPlan(f, 16000, '2026-12-29', 8);
    assert.deepEqual([p.precio, p.inicial, p.cuota, p.total, p.recargo, p.lista, p.enLista], [18560, 8000, 2640, 18560, 2560, 18560, true]);

    const g = armarPlan({ ...f, modo: 'ganancia', ganancia_mes: 500 }, 16000, '2026-12-29', 8);
    assert.deepEqual([g.precio, g.cuota, g.tasa, g.enLista], [18000, 2500, 6.25, false]);

    assert.match(armarPlan({ ...f, modo: 'precio', precio_credito: 18600 }, 16000, '2026-12-29', 8).error, /La lista manda/);
    assert.match(armarPlan({ ...f, modo: 'precio', precio_credito: 15000 }, 16000, '2026-12-29', 8).error, /menor que el de contado/);
});

test('armarPlan: al firmar entra al menos la mitad, en dinero o con la permuta', () => {
    const f = { plan: INICIAL, modo: 'lista', numero_cuotas: 4, inicial_modo: 'bs', cuota_inicial: 7000, permutas: [], fecha_primera_cuota: '2027-01-29' };
    assert.match(armarPlan(f, 16000, '2026-12-29', 12, 50).error, /al menos Bs/);
    assert.equal(armarPlan({ ...f, permutas: [{ valor: 1000 }] }, 16000, '2026-12-29', 12, 50).error, undefined);
    const p = armarPlan({ ...f, cuota_inicial: 8000 }, 16000, '2026-12-29', 12, 50);
    assert.deepEqual([p.cuota, p.recargo, p.precio], [2960, 3840, 19840]);
    assert.match(armarPlan({ plan: TIENDA, modo: 'lista', numero_cuotas: 4, permutas: [] }, 16000, '2026-12-29', 12, 50).error, /al menos Bs/);
});
