/*
 * Eventos del píxel de Meta. El píxel lo carga AvisoCookies solo si el visitante aceptó publicidad: sin eso
 * window.fbq no existe y estas funciones no hacen nada. Purchase NO sale del navegador: lo manda el servidor
 * cuando el pedido pasa a pagado (App\Support\Meta\Conversiones).
 */

const nuevoId = () => (window.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`);

/** «celular:471» (la clave del carrito) → «celular-471», el mismo ID del feed y de la CAPI. */
export const idMeta = (clave) => String(clave ?? '').replace(':', '-');

// Lo que llega antes de que AvisoCookies inicie el píxel: el efecto de la página (ViewContent de quien entra desde un
// anuncio) corre antes que el del aviso. Solo se guarda si ya aceptó publicidad; si no, no existe.
const pendientes = [];

// Direcciones con un código privado (pedido, clave, baja): si Google, Microsoft o Meta corrieran ahí, recibirían ese enlace.
// Tampoco en la página a la que se llega desde una de ellas: el navegador les diría de dónde viene.
const PRIVADAS = /^\/(pedido|seguimiento|reset-password|verify-email|newsletter\/baja)\//;

export function enlacePrivado() {
  if (typeof window === 'undefined') return false;
  return PRIVADAS.test(window.location.pathname) || PRIVADAS.test(document.referrer.replace(window.location.origin, ''));
}

export function eventoMeta(nombre, datos) {
  if (typeof window === 'undefined' || enlacePrivado()) return;
  const llamada = ['track', nombre, datos ?? {}, { eventID: `${nombre.toLowerCase()}-${nuevoId()}` }];
  try {
    if (typeof window.fbq === 'function') window.fbq(...llamada);
    else if (pendientes.length < 20 && window.localStorage?.getItem('appleboss:consentimiento') === 'acepto-meta') pendientes.push(llamada);
  } catch {
    // La medición nunca rompe la tienda
  }
}

/** AvisoCookies lo llama apenas inicia el píxel. */
export function vaciarPendientesMeta() {
  pendientes.splice(0).forEach((llamada) => window.fbq(...llamada));
}

/** Datos de producto con la forma que pide Meta, en bolivianos. */
export function datosProducto(claves, valor) {
  const ids = (Array.isArray(claves) ? claves : [claves]).map(idMeta).filter(Boolean);
  return { content_ids: ids, content_type: 'product', value: Number(valor) || 0, currency: 'BOB', num_items: ids.length };
}
