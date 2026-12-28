// node --test tests/js/*.test.mjs
import assert from 'node:assert/strict';
import test from 'node:test';
import { direccionDesde } from '../../resources/js/Components/Store/direccion.js';

const c = (long_name, ...types) => ({ long_name, types });
const r = (location_type, ...address_components) => ({ geometry: { location_type }, address_components });

test('llena zona, barrio y calle con el número de la puerta', () => {
    assert.deepEqual(direccionDesde([
        r('ROOFTOP', c('123', 'street_number'), c('Avenida América', 'route'), c('Cochabamba', 'locality')),
        r('APPROXIMATE', c('Villa Moscú', 'neighborhood'), c('Queru Queru', 'sublocality', 'sublocality_level_1')),
    ]), { zona: 'Queru Queru', barrio: 'Villa Moscú', direccion: 'Avenida América 123' });
});

test('un número calculado entre esquinas no se escribe', () => {
    assert.equal(direccionDesde([r('RANGE_INTERPOLATED', c('99', 'street_number'), c('Calle Sucre', 'route'))]).direccion, 'Calle Sucre');
});

test('lo que Google no sabe queda vacío: ni «Cochabamba» como zona ni «Unnamed Road» como calle', () => {
    assert.deepEqual(direccionDesde([r('GEOMETRIC_CENTER', c('Unnamed Road', 'route'), c('Cochabamba', 'locality'))]), { zona: '', barrio: '', direccion: '' });
    assert.deepEqual(direccionDesde([]), { zona: '', barrio: '', direccion: '' });
});

test('fuera de Cercado la zona es el municipio', () => {
    assert.equal(direccionDesde([r('ROOFTOP', c('Tiquipaya', 'locality'))]).zona, 'Tiquipaya');
});
