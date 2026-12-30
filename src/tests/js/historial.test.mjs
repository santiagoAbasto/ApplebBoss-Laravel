import test from 'node:test';
import assert from 'node:assert/strict';
import { totales } from '../../resources/js/Components/Panel/Ventas/historial.js';

test('la ganancia es la neta y lo vendido bajo el costo se avisa aparte', () => {
  const filas = [
    { id_venta: 1, precioFinal: 800, capital: 500, ganancia: 300, tipoCambio: 10 },
    { id_venta: 2, precioFinal: 450, capital: 500, ganancia: -50, tipoCambio: 10 },
  ];
  const t = totales(filas, 10);
  assert.equal(t.bs.ganancia, 250);
  assert.equal(t.bs.perdidas, 50);
  assert.equal(t.usd.ganancia, 25);
  assert.equal(t.ventas, 2);
});
