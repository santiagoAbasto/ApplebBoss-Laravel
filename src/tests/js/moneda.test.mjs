import test from 'node:test';
import assert from 'node:assert/strict';
import { bsDeDolares, gananciaUsd, monedaDesde, payloadMoneda, validarDolares } from '../../resources/js/Components/Admin/moneda.js';

test('un equipo propio en dólares abre en Dólares con la venta = costo + ganancia', () => {
  assert.deepEqual(monedaDesde({ costo_usd: 500, margen_usd: 120.5 }), { moneda: 'USD', costo_usd: '500', venta_usd: '620.5' });
  assert.deepEqual(monedaDesde(null), { moneda: 'BOB', costo_usd: '', venta_usd: '' });
  // con costo en USD pero sin ganancia va en Bs, como siempre
  assert.deepEqual(monedaDesde({ costo_usd: 500, margen_usd: null }), { moneda: 'BOB', costo_usd: '', venta_usd: '' });
  // las unidades de proveedor no llevan el selector
  assert.deepEqual(monedaDesde({ es_proveedor: true, costo_usd: 500, margen_usd: 60 }), {});
});

test('lo que viaja al servidor', () => {
  assert.deepEqual(payloadMoneda({ moneda: 'USD', costo_usd: '500', venta_usd: '620.5' }), { moneda: 'USD', costo_usd: 500, venta_usd: 620.5 });
  assert.deepEqual(payloadMoneda({ moneda: 'BOB', costo_usd: '500', venta_usd: '600' }), { moneda: 'BOB' });
  assert.deepEqual(payloadMoneda({}), {});
});

test('en Bs de hoy: el costo al centavo y la venta de a Bs 50, como la tienda', () => {
  assert.deepEqual(bsDeDolares(500, 620, 12.37), { costo: 6185, venta: 7650 }); // 620 × 12,37 = 7.669,40
  assert.deepEqual(bsDeDolares('', '', null), { costo: 0, venta: 0 });
});

test('la ganancia en dólares solo existe con costo y ganancia en USD', () => {
  assert.equal(gananciaUsd({ costo_usd: 500, margen_usd: 120 }), 120);
  assert.equal(gananciaUsd({ costo_usd: 500, margen_usd: null }), null);
  assert.equal(gananciaUsd({ precio_venta: 7000 }), null);
});

test('valida los montos en dólares y que la venta no quede bajo el costo', () => {
  assert.deepEqual(validarDolares({ costo_usd: '', venta_usd: '0' }, {}), {
    costo_usd: 'Escribe el costo en dólares.', venta_usd: 'Escribe un monto mayor a 0.',
  });
  assert.deepEqual(validarDolares({ costo_usd: '600', venta_usd: '500' }, {}), { venta_usd: 'El precio de venta no puede ser menor al costo.' });
  assert.deepEqual(validarDolares({ costo_usd: '500', venta_usd: '500' }, {}), {});
});
