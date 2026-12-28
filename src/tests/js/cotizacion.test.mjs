import test from 'node:test';
import assert from 'node:assert/strict';
import { sumaImpuestos, totalesDe } from '../../resources/js/Components/Admin/cotizacion.js';

test('hasta Bs 1.000 la cotización no suma impuestos; arriba y en dólares, 16 %', () => {
    const total = (precio, moneda = 'BOB') => {
        const items = [{ cantidad: 1, precio_sin_factura: precio, descuento: 0 }];
        return totalesDe(items, sumaImpuestos(totalesDe(items).sinFactura, moneda)).conFactura;
    };
    assert.equal(total(1000), 1000);
    assert.equal(total(1001), 1161.16);
    assert.equal(total(1000, 'USD'), 1160);
});
