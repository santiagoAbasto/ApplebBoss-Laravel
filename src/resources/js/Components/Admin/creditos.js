/**
 * Las cuentas del crédito para el formulario, en vivo. Es la misma cuenta de app/Support/Creditos/Plan.php: el servidor
 * siempre recalcula y es el que vale. Venta a plazos con precio de lista, sin interés: precio a crédito = contado +
 * recargo; el recargo de la lista es un % por mes sobre lo que el cliente queda debiendo después de lo que paga al
 * firmar. Se puede cobrar menos que la lista, nunca más. Capital y recargo se reparten igual entre las cuotas.
 */
export const TIENDA = 'tienda';
export const INICIAL = 'inicial';

const r2 = (n) => Math.round((Number(n) + Number.EPSILON) * 100) / 100;
const bs = (n) => `Bs ${Number(n).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

/** Meses en que el cliente queda debiendo: en «tienda» la 1.ª cuota se paga al firmar. */
export const meses = (plan, n) => (plan === TIENDA ? n - 1 : n);

/** Lo que queda debiendo después de lo que paga al firmar, sin recargo. base = contado − permuta. */
export const deuda = (plan, base, inicial, n) => r2(plan === TIENDA ? base - base / n : base - inicial);

export const recargoDeLista = (plan, base, inicial, n, pct) => r2(deuda(plan, base, inicial, n) * pct / 100 * meses(plan, n));

export function porcentaje(plan, base, inicial, n, recargo) {
    const d = deuda(plan, base, inicial, n) * meses(plan, n);
    return d > 0 ? r2(recargo / d * 100) : 0;
}

function sumarMeses(iso, cuantos) {
    const [a, m, d] = iso.split('-').map(Number);
    const ultimo = new Date(Date.UTC(a, m - 1 + cuantos + 1, 0)).getUTCDate();
    return new Date(Date.UTC(a, m - 1 + cuantos, Math.min(d, ultimo))).toISOString().slice(0, 10);
}

/** El cronograma (cuotas desde 1). hoy y primera en 'AAAA-MM-DD'. saldo_restante: lo que falta pagar después de la cuota. */
export function calcular(plan, base, inicial, recargo, n, { primera = null, hoy = null } = {}) {
    hoy ??= new Date().toISOString().slice(0, 10);
    const filas = [];
    const ini = plan === TIENDA ? 0 : r2(inicial);
    recargo = r2(recargo);
    const capital = r2(base - ini);
    const [parteCapital, parteRecargo] = [r2(capital / n), r2(recargo / n)];
    let falta = r2(capital + recargo);
    let desde = primera ?? sumarMeses(hoy, 1);
    if (plan === TIENDA) desde = hoy;
    else if (ini > 0) filas.push({ numero: 1, vence_el: hoy, capital: ini, interes: 0, monto: ini, saldo_restante: falta });

    let [restoCapital, restoRecargo] = [capital, recargo];
    for (let k = 1; k <= n; k++) {
        const c = k === n ? restoCapital : parteCapital;
        const r = k === n ? restoRecargo : parteRecargo;
        [restoCapital, restoRecargo] = [r2(restoCapital - c), r2(restoRecargo - r)];
        falta = r2(falta - c - r);
        filas.push({ numero: filas.length + 1, vence_el: sumarMeses(desde, k - 1), capital: c, interes: r, monto: r2(c + r), saldo_restante: falta });
    }
    return {
        cuota_inicial: plan === TIENDA ? filas[0].monto : ini, saldo: r2(capital + recargo), cuota: r2(parteCapital + parteRecargo),
        recargo, tasa: porcentaje(plan, base, ini, n, recargo), total: r2(filas.reduce((s, f) => s + f.monto, 0)), cronograma: filas,
    };
}

/** Tabla «¿Cuántas cuotas?» con la lista. */
export function opciones(plan, base, inicial, pct, maximo = 24) {
    const filas = [];
    for (let n = plan === TIENDA ? 2 : 1; n <= maximo; n++) {
        const p = calcular(plan, base, inicial, recargoDeLista(plan, base, inicial, n, pct), n);
        filas.push({ cuotas: n, cuota: p.cuota, recargo: p.recargo, total: p.total });
    }
    return filas;
}

/**
 * Todo el plan del formulario: inicial en % (del contado menos la permuta) o en Bs, el recargo según el modo (lista,
 * precio o ganancia por mes) con el tope de la lista, y el cronograma. pct: el recargo mensual de la lista. minima: el %
 * del contado que tiene que entrar al firmar (en dinero o con la permuta). error: el mensaje si los datos no alcanzan.
 */
export function armarPlan(f, contado, hoy, pct, minima = 0) {
    const permuta = r2((f.permutas ?? []).reduce((s, p) => s + (Number(p.valor) || 0), 0));
    const base = r2(contado - permuta);
    const n = Number(f.numero_cuotas) || 0;
    if (!contado || n < (f.plan === TIENDA ? 2 : 1)) return { error: 'Elige el equipo y el número de cuotas.' };
    if (base <= 0) return { error: 'La permuta cubre todo el precio: no queda nada que financiar.', permuta };

    const inicial = f.plan === INICIAL
        ? (f.inicial_modo === 'pct' ? r2(base * (Number(f.inicial_pct) || 0) / 100) : r2(Number(f.cuota_inicial) || 0))
        : 0;
    if (f.plan === INICIAL && inicial >= base) return { error: 'La cuota inicial debe ser menor que lo que queda por pagar.', permuta, inicial };
    const minimo = r2(contado * minima / 100);
    if ((f.plan === INICIAL ? inicial : base / n) + permuta + 0.01 < minimo) {
        return { error: `Al firmar el cliente tiene que entregar al menos ${bs(minimo)} (${minima} % del contado), sumando la cuota inicial y la permuta.`, permuta, inicial };
    }

    const lista = recargoDeLista(f.plan, base, inicial, n, pct);
    const recargo = f.modo === 'precio' ? r2((Number(f.precio_credito) || 0) - contado)
        : f.modo === 'ganancia' ? r2((Number(f.ganancia_mes) || 0) * meses(f.plan, n))
            : lista;
    const tope = { lista: r2(contado + lista), permuta, inicial };
    if (recargo < 0) return { ...tope, error: `El precio a crédito no puede ser menor que el de contado (${bs(contado)}).` };
    if (recargo > lista + 0.01) return { ...tope, error: `La lista manda: con este plan el precio a crédito llega hasta ${bs(tope.lista)} (${pct} % por mes sobre lo que queda debiendo).` };

    const p = calcular(f.plan, base, inicial, recargo, n, { primera: f.plan === INICIAL ? f.fecha_primera_cuota || null : null, hoy });
    const precio = r2(contado + recargo);
    return { ...p, ...tope, base, precio, monto: r2(precio - permuta), enLista: recargo + 0.01 >= lista };
}
