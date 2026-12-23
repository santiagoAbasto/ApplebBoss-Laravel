// Promo de aniversario (App\Support\Aniversario): la franja con la cuenta regresiva, la portada del inicio y el rótulo
// «Precio de aniversario». Fuera de la promo la prop `aniversario` es null y nada de esto se dibuja.
import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Sparkles } from './Store/Icons';

export function useAniversario() {
    return usePage().props.aniversario ?? null;
}

/** Milisegundos que faltan para `objetivo`, con el reloj corregido contra la hora del servidor. Se actualiza cada segundo. */
function useFaltan(objetivo, ahoraServidor) {
    const [desfase] = useState(() => (ahoraServidor ? Date.parse(ahoraServidor) - Date.now() : 0));
    const calcular = () => Math.max(0, Date.parse(objetivo) - (Date.now() + desfase));
    const [faltan, setFaltan] = useState(calcular);

    useEffect(() => {
        setFaltan(calcular());
        const id = window.setInterval(() => setFaltan(calcular()), 1000);
        return () => window.clearInterval(id);
    }, [objetivo]); // eslint-disable-line react-hooks/exhaustive-deps

    return faltan;
}

const dos = (n) => String(n).padStart(2, '0');

/** La cuenta de la fase actual: hacia el inicio en el anuncio, hacia el cierre con la promo activa. */
function useCuenta(aniversario) {
    const activa = aniversario?.fase === 'activa';
    const faltan = useFaltan(activa ? aniversario?.fin : aniversario?.inicio, aniversario?.ahora);
    const total = Math.floor(faltan / 1000);

    // Al llegar a cero cambia la fase (empieza o termina la promo): se pide la página de nuevo para traer los precios
    useEffect(() => {
        if (aniversario && faltan === 0) {
            const id = window.setTimeout(() => router.reload(), 1500);
            return () => window.clearTimeout(id);
        }
    }, [aniversario, faltan === 0]); // eslint-disable-line react-hooks/exhaustive-deps

    return { activa, horas: Math.floor(total / 3600), minutos: Math.floor((total % 3600) / 60), segundos: total % 60 };
}

function Reloj({ cuenta, grande = false }) {
    const partes = [[cuenta.horas, 'h'], [cuenta.minutos, 'min'], [cuenta.segundos, 's']];
    return (
        <span className={grande ? 'an-reloj an-reloj-grande' : 'an-reloj'} role="timer" aria-live="off"
            aria-label={`${cuenta.horas} horas, ${cuenta.minutos} minutos y ${cuenta.segundos} segundos`}>
            {partes.map(([n, u]) => (
                <span key={u} className="an-reloj-celda"><b className="tabular-nums">{dos(n)}</b><small>{u}</small></span>
            ))}
        </span>
    );
}

/** Hora de Bolivia en formato corto («9:00»), para los textos. */
function hora(iso) {
    return new Date(iso).toLocaleTimeString('es-BO', { hour: 'numeric', minute: '2-digit', hourCycle: 'h23', timeZone: 'America/La_Paz' });
}

/** Franja arriba de toda la tienda, con la cuenta regresiva. */
export function FranjaDeAniversario() {
    const aniversario = useAniversario();
    const cuenta = useCuenta(aniversario);
    if (!aniversario) return null;

    return (
        <Link href="/catalogo" className="an-franja" aria-label="Ver la promo de aniversario en el catálogo">
            <span className="an-franja-texto">
                <Sparkles size={16} strokeWidth={2} className="shrink-0" />
                {cuenta.activa
                    ? <><b>Aniversario<span className="hidden sm:inline"> Apple Boss</span></b><span className="hidden sm:inline">· Precios de aniversario en toda la tienda</span><span>· termina en</span></>
                    : <><b><span className="hidden sm:inline">Mega promo</span><span className="sm:hidden">Promo</span> de aniversario</b><span className="hidden sm:inline">· hoy desde las {hora(aniversario.inicio)} hasta las {hora(aniversario.fin)}</span><span>· empieza en</span></>}
            </span>
            <Reloj cuenta={cuenta} />
        </Link>
    );
}

/** Portada del inicio: el primer bloque de la página mientras dura la promo (y su anuncio). */
export function PortadaDeAniversario({ productos = [] }) {
    const aniversario = useAniversario();
    const cuenta = useCuenta(aniversario);
    if (!aniversario) return null;

    const ofertas = productos.filter((p) => p.promo_aniversario && p.promo_price).slice(0, 3);

    return (
        <section className="an-portada" aria-labelledby="an-portada-titulo">
            <div className="an-confeti" aria-hidden="true">{Array.from({ length: 18 }, (_, i) => <i key={i} />)}</div>
            <div className="an-portada-contenido">
                <p className="an-portada-sello">Aniversario Apple Boss</p>
                <h2 id="an-portada-titulo" className="an-portada-titulo">
                    {cuenta.activa ? 'Precios de aniversario en toda la tienda' : 'Mega promo de aniversario'}
                </h2>
                <p className="an-portada-bajada">
                    {cuenta.activa
                        ? `Solo hoy, hasta las ${hora(aniversario.fin)}. iPhone, Mac y más al precio más bajo del año. Envío sin costo a toda Bolivia.`
                        : `Hoy desde las ${hora(aniversario.inicio)} hasta las ${hora(aniversario.fin)}: precios de aniversario en toda la tienda.`}
                </p>
                <div className="an-portada-cuenta">
                    <span>{cuenta.activa ? 'Termina en' : 'Empieza en'}</span>
                    <Reloj cuenta={cuenta} grande />
                </div>
                <Link href="/catalogo" className="an-portada-boton">Ver precios de aniversario →</Link>

                {cuenta.activa && ofertas.length > 0 && (
                    <ul className="an-portada-ofertas">
                        {ofertas.map((p) => (
                            <li key={p.key}>
                                <Link href={p.url} className="an-oferta">
                                    <span className="an-oferta-nombre">{p.name}</span>
                                    <span className="an-oferta-precios">
                                        <b className="tabular-nums">{bs(p.promo_price)}</b>
                                        <s className="tabular-nums">{bs(p.price)}</s>
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </section>
    );
}

const bs = (n) => `Bs ${Number(n).toLocaleString('es-BO', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;

/** Rótulo junto al precio rebajado: «Precio de aniversario» si la rebaja es la de la promo. */
export function RotuloDeAniversario({ product, className = '' }) {
    if (!product?.promo_aniversario || !product?.promo_price) return null;
    return <span className={`an-rotulo ${className}`}>Precio de aniversario</span>;
}

/** Cinta bajo el encabezado en todas las páginas de la tienda menos el inicio (que tiene su portada). */
export function CintaDeAniversario() {
    const aniversario = useAniversario();
    const { url } = usePage();
    if (aniversario?.fase !== 'activa' || url === '/' || url.startsWith('/?')) return null;

    return (
        <div className="an-cinta">
            <div className="an-confeti" aria-hidden="true">{Array.from({ length: 18 }, (_, i) => <i key={i} />)}</div>
            <p className="an-cinta-texto">
                <span className="an-portada-sello">Aniversario Apple Boss</span>
                <span>Precios de aniversario en iPhone, Mac y más · solo hoy hasta las {hora(aniversario.fin)}</span>
            </p>
        </div>
    );
}
