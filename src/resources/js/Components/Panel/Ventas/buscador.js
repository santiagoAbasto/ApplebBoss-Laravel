// Buscador de «Nueva venta» y procedencia de la permuta. Sin JSX ni alias «@/» para poder probarlo con node.
import { normalizar } from './historial.js';

// «iPhone18 256GB» → «iphone 18 256 gb»: así «1tb» encuentra «1 TB» y «256» encuentra «256GB»
const palabras = (v) => normalizar(v).replace(/(\d)([a-z])/g, '$1 $2').replace(/([a-z])(\d)/g, '$1 $2')
  .split(/[^a-z0-9]+/).filter(Boolean);
const compacto = (v) => normalizar(v).replace(/[^a-z0-9]/g, '');

const DESCRIPCION = ['nombre', 'modelo', 'marca', 'capacidad', 'almacenamiento', 'color', 'condicion'];
const IDENTIFICADORES = ['codigo', 'imei_1', 'imei_2', 'numero_serie'];

/**
 * ¿La unidad sirve para lo que se escribió? Por IMEI, serie o código (con 4 caracteres o más, o exacto), o porque
 * cada palabra está en su descripción: «18 pro max 256», «1tb», «naranja». Un número va entero («12» no es «128»).
 */
export function coincide(producto, texto) {
  const id = compacto(texto);
  if (!id) return false;
  if (IDENTIFICADORES.some((c) => { const v = compacto(producto[c]); return v && (v === id || (id.length >= 4 && v.includes(id))); })) return true;

  const suyas = DESCRIPCION.flatMap((c) => palabras(producto[c]));
  return palabras(texto).every((p) => suyas.some((s) => (/^\d+$/.test(p) ? s === p : s.startsWith(p))));
}

/** «256 GB» → 256 · «1 TB» → 1024 · sin dato → al final. */
export function gigas(capacidad) {
  const m = normalizar(capacidad).match(/(\d+(?:[.,]\d+)?)\s*(tb|gb)?/);
  if (!m) return Infinity;
  const n = parseFloat(m[1].replace(',', '.'));
  return m[2] === 'tb' ? n * 1024 : n;
}

/** Mismo modelo junto, de menor a mayor capacidad; a igual capacidad, primero lo de la tienda y después el color. */
export function ordenarProductos(a, b) {
  const nombre = (p) => String(p.modelo || p.nombre || '');
  return nombre(a).localeCompare(nombre(b), 'es', { numeric: true, sensitivity: 'base' })
    || (gigas(a.capacidad ?? a.almacenamiento) - gigas(b.capacidad ?? b.almacenamiento) || 0)
    || Number(Boolean(a.es_proveedor)) - Number(Boolean(b.es_proveedor))
    || String(a.color ?? '').localeCompare(String(b.color ?? ''), 'es', { sensitivity: 'base' })
    || Number(a.precio_venta ?? 0) - Number(b.precio_venta ?? 0);
}

/** Lo que distingue a una unidad de otra del mismo modelo: capacidad, color, condición y, si es seminuevo, batería. */
export function detalleDeProducto(p, tipo) {
  if (!p) return [];
  const bateria = String(p.bateria ?? '').trim();
  return [
    p.capacidad || p.almacenamiento,
    tipo === 'producto_general' ? null : (String(p.color ?? '').trim() || 'sin color'),
    p.condicion,
    p.condicion === 'Seminuevo' && bateria && bateria !== '-' ? `Batería ${/^\d+$/.test(bateria) ? `${bateria} %` : bateria}` : null,
  ].filter(Boolean);
}

export const origenDe = (p) => (p?.es_proveedor ? 'Proveedor' : 'Inventario');

/**
 * «Permuta de Ana Rojas · Cel. 70000000 · ana@correo.com»: el equipo queda anclado al cliente de la nota.
 * Igual que PermutasRecibidas::procedenciaDe en el servidor (hasta 100 caracteres, el máximo de la procedencia).
 */
export function procedenciaDePermuta({ nombre_cliente, telefono_cliente, correo_cliente } = {}) {
  const nombre = String(nombre_cliente ?? '').trim();
  const telefono = String(telefono_cliente ?? '').trim();
  const correo = String(correo_cliente ?? '').trim().toLowerCase();
  return [`Permuta${nombre ? ` de ${nombre}` : ''}`, telefono && `Cel. ${telefono}`, correo]
    .filter(Boolean).join(' · ').slice(0, 100).trim();
}
