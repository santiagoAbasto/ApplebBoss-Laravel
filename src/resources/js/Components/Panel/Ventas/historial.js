// Cuentas del historial de ventas del admin. Sin JSX ni alias «@/» para poder probarlas con node.

export const normalizar = (v) => String(v ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
const digitos = (v) => String(v ?? '').replace(/\D/g, '');
// El +591 es opcional al escribir el número: se compara sin él.
const sin591 = (v) => digitos(v).replace(/^591(?=\d{8}$)/, '');
// El snapshot viejo guarda «-» cuando no había dato
const primero = (...valores) => valores.find((v) => { const t = String(v ?? '').trim(); return t !== '' && t !== '-'; }) ?? null;

export const claveMes = (iso) => {
  const d = new Date(iso);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
};

/** «2026-12» → «Diciembre de 2026» */
export const nombreMes = (clave) => {
  const [anio, mes] = clave.split('-').map(Number);
  const t = new Date(anio, mes - 1, 1).toLocaleDateString('es-BO', { month: 'long', year: 'numeric' });
  return t.charAt(0).toUpperCase() + t.slice(1);
};

/** Meses con ventas, el más nuevo primero, con cuántas ventas tiene cada uno. */
export function mesesConVentas(filas) {
  const ventasPorMes = new Map();
  for (const f of filas) ventasPorMes.set(f.mes, (ventasPorMes.get(f.mes) ?? new Set()).add(f.id_venta));
  return [...ventasPorMes].sort(([a], [b]) => b.localeCompare(a)).map(([clave, ids]) => ({ clave, ventas: ids.size }));
}

/** Lo vendido: primero el snapshot del ítem y, si falta, la unidad del inventario. */
export function datosUnidad(item) {
  const u = item?.[item?.tipo] ?? {}; // la relación del ítem se llama igual que su tipo (celular, producto_apple…)
  return {
    condicion: u.condicion || null,
    capacidad: primero(item?.capacidad, item?.almacenamiento, u.capacidad, u.almacenamiento),
    ram: primero(item?.ram, u.ram),
    color: primero(item?.color, u.color),
    bateria: primero(item?.bateria, u.bateria),
    imeis: [u.imei_1, u.imei_2].map(digitos).filter(Boolean),
    serie: primero(u.numero_serie),
    esProveedor: Boolean(u.es_proveedor),
    proveedor: primero(u.proveedor),
    procedencia: primero(u.procedencia),
    enInventario: Boolean(item?.[item?.tipo]),
  };
}

/**
 * ¿La fila entra en la búsqueda? false, true o, si entró por IMEI o serie, ese dato ({ etiqueta, valor })
 * para que la fila lo muestre y se pueda verificar.
 */
export function coincide(fila, texto) {
  const crudo = String(texto ?? '').trim();
  const q = normalizar(crudo);
  if (!q) return true;
  const num = /^[\d\s+().-]+$/.test(crudo) ? digitos(crudo) : '';

  if (num.length >= 4) {
    const i = fila.imeis.findIndex((v) => v.includes(num));
    if (i >= 0) return { etiqueta: i === 0 ? 'IMEI' : 'IMEI 2', valor: fila.imeis[i] };
  }
  const qSerie = q.replace(/\s/g, '');
  if (qSerie.length >= 3 && fila.serie && normalizar(fila.serie).replace(/\s/g, '').includes(qSerie)) {
    return { etiqueta: 'Serie', valor: fila.serie };
  }
  if (num.length >= 3 && fila.telefono
    && (digitos(fila.telefono).includes(num) || sin591(fila.telefono).includes(sin591(num)))) return true;
  return normalizar([fila.cliente, fila.codigoNota, fila.producto, fila.vendedor, fila.pedido?.codigo].join(' ')).includes(q);
}

/** Bs → USD con el tipo de cambio de la venta; sin él, con el dólar de hoy y marcado como aproximado. */
export const enUsd = (bs, fila, dolarHoy) => {
  const tasa = fila.tipoCambio || dolarHoy;
  return tasa ? { valor: bs / tasa, aprox: !fila.tipoCambio } : null;
};

/**
 * Totales en Bs y en USD. ganancia: la neta de todas las filas (lo vendido bajo el costo ya está restado);
 * perdidas: cuánto restaron esas ventas bajo el costo, para avisarlo aparte. Cada fila pasa a USD con su propia tasa (enUsd); usd es null si a alguna le falta
 * tasa (el dólar de hoy todavía no llegó) y aprox indica que al menos una usó el dólar de hoy.
 */
export function totales(filas, dolarHoy) {
  const bs = { cobrado: 0, costo: 0, ganancia: 0, perdidas: 0 };
  const usd = { cobrado: 0, costo: 0, ganancia: 0, perdidas: 0 };
  let aprox = false;
  let sinTasa = false;
  for (const f of filas) {
    const tasa = f.tipoCambio || dolarHoy;
    aprox ||= !f.tipoCambio;
    sinTasa ||= !tasa;
    const sumar = (k, v) => { bs[k] += v; if (tasa) usd[k] += v / tasa; };
    sumar('cobrado', f.precioFinal);
    sumar('costo', f.capital);
    sumar('ganancia', f.ganancia);
    if (f.ganancia < 0) sumar('perdidas', -f.ganancia);
  }
  return { ventas: new Set(filas.map((f) => f.id_venta)).size, productos: filas.length, bs, usd: sinTasa ? null : usd, aprox };
}
