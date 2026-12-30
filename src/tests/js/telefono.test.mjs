import test from 'node:test';
import assert from 'node:assert/strict';
import { telefono } from '../../resources/js/Components/Store/telefono.js';
const caso = (n, camaras, frente, lidar = false) => assert.deepEqual(telefono(n), { camaras, frente, lidar }, n);
test('cada iPhone con sus cámaras y su frente', () => {
  caso('iPhone 6s', 'una', 'boton'); caso('iPhone 7 Plus y iPhone 8 Plus', 'horizontal', 'boton');
  caso('iPhone 7, iPhone 8, iPhone SE (2.ª gen.) y iPhone SE (3.ª gen.)', 'una', 'boton');
  caso('iPhone SE (3.ª gen.)', 'una', 'boton'); caso('iPhone X y iPhone XS', 'vertical', 'muesca');
  caso('iPhone XS Max', 'vertical', 'muesca'); caso('iPhone XR', 'una', 'muesca');
  caso('iPhone 11', 'cuadro_vertical', 'muesca'); caso('iPhone 11 Pro Max', 'triple', 'muesca');
  caso('iPhone 12 mini y iPhone 13 mini', 'cuadro_vertical', 'muesca'); caso('iPhone 12 Pro', 'triple', 'muesca', true);
  caso('iPhone 13 y iPhone 14', 'diagonal', 'muesca'); caso('iPhone 14 Plus', 'diagonal', 'muesca');
  caso('iPhone 14 Pro', 'triple', 'isla', true); caso('iPhone 15', 'diagonal', 'isla');
  caso('iPhone 16', 'vertical', 'isla'); caso('iPhone 16e', 'una', 'muesca'); caso('iPhone 17', 'vertical', 'isla');
  caso('iPhone 17 Air', 'meseta_una', 'isla'); caso('iPhone 17 Pro Max', 'meseta_triple', 'isla', true);
  assert.equal(telefono('AirPods Pro (2.ª gen.)'), null); assert.equal(telefono(null), null);
});
