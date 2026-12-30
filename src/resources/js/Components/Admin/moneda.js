// Equipos propios cargados en dólares: el costo y la ganancia quedan en USD y el precio en Bs sigue al dólar paralelo,
// igual que en el servidor (App\Models\Concerns\ProductoDeProveedor). Sin React, para probarlo con node --test.

export const PASO_PRECIO_BS = 50; // ProductoDeProveedor::PASO_PRECIO_BS: el precio en Bs se mueve de a Bs 50
export const MAX_USD = 999999.99;

const r2 = (n) => Math.round((Number(n) || 0) * 100) / 100;

/** Ganancia en USD de un equipo con precio en dólares, o null si su precio va en Bs. */
export const gananciaUsd = (e) => (e?.costo_usd != null && e?.margen_usd != null ? Number(e.margen_usd) : null);

/** Campos de moneda del formulario. Las unidades de proveedor no los llevan: se editan como siempre. */
export function monedaDesde(e) {
  if (e?.es_proveedor) return {};
  const ganancia = gananciaUsd(e);
  return ganancia == null
    ? { moneda: 'BOB', costo_usd: '', venta_usd: '' }
    : { moneda: 'USD', costo_usd: String(Number(e.costo_usd)), venta_usd: String(r2(Number(e.costo_usd) + ganancia)) };
}

/** Lo que viaja al servidor. Sin «moneda» (proveedor), nada: el servidor no toca sus dólares. */
export const payloadMoneda = (d) => {
  if (!d.moneda) return {};
  return d.moneda === 'USD' ? { moneda: 'USD', costo_usd: r2(d.costo_usd), venta_usd: r2(d.venta_usd) } : { moneda: 'BOB' };
};

/** Costo y venta en Bs al dólar de hoy, como en la tienda: el costo al centavo y la venta de a Bs 50. */
export function bsDeDolares(costoUsd, ventaUsd, tasa) {
  const t = Number(tasa) || 0;
  return {
    costo: r2((Number(costoUsd) || 0) * t),
    venta: Math.round(((Number(ventaUsd) || 0) * t) / PASO_PRECIO_BS) * PASO_PRECIO_BS,
  };
}

/** Revisa el costo y la venta en dólares; agrega los errores a `e`. */
export function validarDolares(d, e) {
  [['costo_usd', 'Escribe el costo en dólares.'], ['venta_usd', 'Escribe el precio de venta en dólares.']].forEach(([campo, falta]) => {
    const n = Number(d[campo]);
    if (d[campo] === '' || d[campo] == null) e[campo] = falta;
    else if (!Number.isFinite(n) || n <= 0) e[campo] = 'Escribe un monto mayor a 0.';
    else if (n > MAX_USD) e[campo] = 'El monto es demasiado grande.';
  });
  if (!e.costo_usd && !e.venta_usd && Number(d.venta_usd) < Number(d.costo_usd)) {
    e.venta_usd = 'El precio de venta no puede ser menor al costo.';
  }
  return e;
}
