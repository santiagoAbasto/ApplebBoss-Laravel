import { useEffect, useState } from 'react';
import axios from 'axios';
import { route } from 'ziggy-js';

const CADA_MS = 3000; // el panel pregunta seguido; el servidor solo lee lo guardado (la fuente se consulta cada 30 s)

/**
 * El dólar paralelo en vivo para las pantallas de ventas.
 * Devuelve { cobro, compra, origen, momento } o null mientras no llega o si no hay tasa:
 * - cobro: Bs que se reciben por 1 dólar al cobrar en dólares (lado compra, el menor)
 * - compra: Bs que cuesta comprar 1 dólar (lado venta, el mayor): para pasar el costo y la ganancia a dólares
 * Solo consulta con la pestaña a la vista.
 */
export function useDolar(prefijo = 'admin') {
  const [dolar, setDolar] = useState(null);

  useEffect(() => {
    let vivo = true;
    const leer = () => {
      if (document.visibilityState !== 'visible') return;
      axios.get(route(`${prefijo}.tipoCambio`))
        .then(({ data }) => { if (vivo) setDolar(data?.compra ? data : null); })
        .catch(() => {}); // si falla, queda el último valor leído
    };
    leer();
    const id = setInterval(leer, CADA_MS);
    document.addEventListener('visibilitychange', leer);
    return () => { vivo = false; clearInterval(id); document.removeEventListener('visibilitychange', leer); };
  }, [prefijo]);

  return dolar;
}

/** «$ 1.234,56» */
export const usdFmt = (n) =>
  `$ ${(Number(n) || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
