import test from 'node:test';
import assert from 'node:assert/strict';
import { coincide, detalleDeProducto, ordenarProductos, origenDe, procedenciaDePermuta } from '../../resources/js/Components/Panel/Ventas/buscador.js';

// Datos inventados
const pm = (capacidad, color, extra = {}) => ({ modelo: 'iPhone 18 Pro Max', capacidad, color, condicion: 'Nuevo', es_proveedor: true, precio_venta: 10000, ...extra });
const stock = [
  pm('1 TB', 'Naranja cósmico'),
  pm('256GB', null),
  pm('512 GB', 'Plata', { es_proveedor: false }),
  pm('256 GB', 'Azul', { es_proveedor: false, condicion: 'Seminuevo', bateria: '92', imei_1: '350000000000123' }),
  { modelo: 'iPhone 15', capacidad: '128 GB', color: 'Negro', condicion: 'Seminuevo', imei_1: '350000000000999' },
];
const buscar = (texto) => stock.filter((p) => coincide(p, texto));

test('busca por modelo, capacidad y color, palabra por palabra', () => {
  assert.equal(buscar('iphone 18 pro max').length, 4);
  assert.equal(buscar('18 pro max 256').length, 2, '«256 GB» y «256GB»');
  assert.equal(buscar('1tb').length, 1);
  assert.equal(buscar('naranja')[0].capacidad, '1 TB');
  assert.equal(buscar('cosmico').length, 1, 'sin importar la tilde');
  assert.equal(buscar('iphone 12').length, 0, '«12» no es «128»');
  assert.equal(buscar('seminuevo azul').length, 1);
});

test('busca por IMEI o serie aunque tenga espacios', () => {
  assert.equal(buscar('350 000 000 000 123')[0].color, 'Azul');
  assert.equal(buscar('0999')[0].modelo, 'iPhone 15');
  assert.equal(buscar('35').length, 0, 'con menos de 4 números no busca dentro del IMEI');
});

test('ordena por modelo y capacidad, y a igual capacidad primero lo de la tienda', () => {
  const orden = [...stock].sort(ordenarProductos).map((p) => `${p.modelo} ${p.capacidad} ${origenDe(p)}`);
  assert.deepEqual(orden, [
    'iPhone 15 128 GB Inventario',
    'iPhone 18 Pro Max 256 GB Inventario',
    'iPhone 18 Pro Max 256GB Proveedor',
    'iPhone 18 Pro Max 512 GB Inventario',
    'iPhone 18 Pro Max 1 TB Proveedor',
  ]);
});

test('cada resultado dice capacidad, color, condición y la batería del seminuevo', () => {
  assert.deepEqual(detalleDeProducto(stock[1], 'celular'), ['256GB', 'sin color', 'Nuevo']);
  assert.deepEqual(detalleDeProducto(stock[3], 'celular'), ['256 GB', 'Azul', 'Seminuevo', 'Batería 92 %']);
  assert.deepEqual(detalleDeProducto({ nombre: 'Funda', condicion: 'Nuevo' }, 'producto_general'), ['Nuevo']);
});

test('la procedencia de la permuta lleva los datos del cliente y nunca pasa de 100 caracteres', () => {
  assert.equal(procedenciaDePermuta({ nombre_cliente: ' Ana Rojas ', telefono_cliente: '70000000', correo_cliente: 'Ana@Correo.com' }),
    'Permuta de Ana Rojas · Cel. 70000000 · ana@correo.com');
  assert.equal(procedenciaDePermuta({ nombre_cliente: 'Ana', telefono_cliente: '', correo_cliente: null }), 'Permuta de Ana');
  assert.equal(procedenciaDePermuta({}), 'Permuta');
  assert.ok(procedenciaDePermuta({ nombre_cliente: 'x'.repeat(150) }).length <= 100);
});
