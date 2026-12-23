// Promo de aniversario (App\Support\Aniversario): la franja con la cuenta regresiva, la portada del inicio con la
// vitrina de ofertas, el gorro de cumpleaños del logo, los banderines, los globos y el rótulo «Precio de aniversario».
// Fuera de la promo la prop `aniversario` es null y nada de esto se dibuja. Se programa en el panel: Tienda online → Aniversario.
import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ArrowRight, ChevronLeft, ChevronRight, Pause, Play, Sparkles } from './Store/Icons';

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

const bs = (n) => `Bs ${Number(n).toLocaleString('es-BO', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;

// ── Dibujos ─────────────────────────────────────────────────────────────────────────────────────────────

const COLORES = { oro: '#E8B931', lila: '#585E9F', navy: '#1B2A6B', lima: '#C6CB36', perla: '#F4F1EA', coral: '#E9796B' };

/** Gorro de cumpleaños: cono dorado con franjas lila, lunares y pompón. */
export function GorroDeCumpleanos({ className = '', style }) {
    return (
        <svg viewBox="0 0 40 50" className={className} style={style} aria-hidden="true" focusable="false">
            <path d="M20 6L35.5 43.5C26 47.5 14 47.5 4.5 43.5Z" fill="#E8B931" />
            <path d="M15.9 16H24.1L26.2 21H13.8Z" fill="#585E9F" />
            <path d="M10.5 29H29.5L31.6 34H8.4Z" fill="#585E9F" />
            <path d="M20 6L9.5 39.5C11.5 40.7 13 41.3 14.5 41.6Z" fill="#fff" opacity=".22" />
            <circle cx="20.5" cy="25" r="1.4" fill="#fff" /><circle cx="15.5" cy="26" r="1.1" fill="#011446" opacity=".55" />
            <circle cx="24.5" cy="26.5" r="1.1" fill="#fff" /><circle cx="14" cy="38.5" r="1.3" fill="#fff" />
            <circle cx="21" cy="39.5" r="1.2" fill="#011446" opacity=".55" /><circle cx="27" cy="38.5" r="1.3" fill="#fff" />
            <circle cx="20" cy="11.5" r="1.1" fill="#fff" />
            <path d="M4.5 43.5C14 47.5 26 47.5 35.5 43.5" fill="none" stroke="#011446" strokeWidth="2.6" strokeLinecap="round" />
            <circle cx="20" cy="5.2" r="4.4" fill="#F7DC7A" stroke="#E8B931" strokeWidth="1" />
            <circle cx="18.6" cy="3.9" r="1.3" fill="#fff" opacity=".8" />
        </svg>
    );
}

/** Un globo con su hilo. `color` es una clave de COLORES o un color CSS. */
export function Globo({ color = 'oro', className = '', style }) {
    const fill = COLORES[color] ?? color;
    return (
        <svg viewBox="0 0 40 100" className={className} style={style} aria-hidden="true" focusable="false">
            <path d="M20 50C16 60 24 68 20 78C16 88 22 94 20 100" fill="none" stroke="rgba(148,163,184,.85)" strokeWidth="1" />
            <path d="M20 2C31 2 38 11 38 22C38 34 28 44 20 46C12 44 2 34 2 22C2 11 9 2 20 2Z" fill={fill} />
            <path d="M38 22C38 34 28 44 20 46C27 40 33 31 33 21C33 13 30 7 26 4C33 6 38 13 38 22Z" fill="#000" opacity=".12" />
            <ellipse cx="12.5" cy="14" rx="3.6" ry="6.8" transform="rotate(-22 12.5 14)" fill="#fff" opacity=".45" />
            <path d="M17.3 45.5H22.7L20 50.5Z" fill={fill} />
        </svg>
    );
}

/** Ramo de globos para la portada mientras se anuncia la promo (todavía sin precios de aniversario). */
function RamoDeGlobos() {
    return (
        <div className="an-ramo" aria-hidden="true">
            <Globo color="lila" className="an-ramo-g an-ramo-1" />
            <Globo color="oro" className="an-ramo-g an-ramo-2" />
            <Globo color="perla" className="an-ramo-g an-ramo-3" />
            <Globo color="lima" className="an-ramo-g an-ramo-4" />
            <Globo color="coral" className="an-ramo-g an-ramo-5" />
            <GorroDeCumpleanos className="an-ramo-gorro" />
        </div>
    );
}

const GLOBOS_QUE_SUBEN = ['oro', 'lila', 'perla', 'lima', 'coral', 'oro', 'lila', 'perla'];

/** Globos que suben despacio detrás de la portada. Sin movimiento, quedan quietos a los costados. */
function GlobosQueSuben() {
    return (
        <div className="an-suben" aria-hidden="true">
            {GLOBOS_QUE_SUBEN.map((c, i) => <Globo key={i} color={c} className="an-sube" />)}
        </div>
    );
}

function Confeti({ cuantos = 18 }) {
    return <div className="an-confeti" aria-hidden="true">{Array.from({ length: cuantos }, (_, i) => <i key={i} />)}</div>;
}

// ── Piezas del encabezado y de toda la tienda ──────────────────────────────────────────────────────────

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

/** Gorro de cumpleaños sobre el logotipo (el contenedor tiene que ser `relative`). */
export function GorroDeAniversario() {
    return useAniversario() ? <GorroDeCumpleanos className="an-gorro" /> : null;
}

/** Banderines bajo el encabezado. No ocupan alto: cuelgan sobre el contenido y se esconden al bajar por la página. */
export function BanderinesDeAniversario() {
    return useAniversario() ? <span className="an-banderines" aria-hidden="true" /> : null;
}

/** Globos en los márgenes vacíos de las pantallas anchas. Fijos, sin clics, nunca sobre el pago. */
export function GlobosDeMargen() {
    const aniversario = useAniversario();
    const { url } = usePage();
    if (!aniversario || /^\/(checkout|pedido)/.test(url)) return null;

    return (
        <>
            <span className="an-margen an-margen-izq" aria-hidden="true">
                <Globo color="lila" className="an-margen-g" /><Globo color="oro" className="an-margen-g" /><Globo color="perla" className="an-margen-g" />
            </span>
            <span className="an-margen an-margen-der" aria-hidden="true">
                <Globo color="oro" className="an-margen-g" /><Globo color="coral" className="an-margen-g" /><Globo color="lila" className="an-margen-g" />
            </span>
        </>
    );
}

/** Remate sobre el pie: banderines, globos y un agradecimiento. Solo con la promo activa y nunca en el pago. */
export function FiestaDelPie() {
    const aniversario = useAniversario();
    const { url } = usePage();
    if (aniversario?.fase !== 'activa' || /^\/(checkout|pedido)/.test(url)) return null;

    return (
        <div className="an-pie">
            <span className="an-banderines an-banderines-pie" aria-hidden="true" />
            <span className="an-pie-globos an-pie-izq" aria-hidden="true"><Globo color="oro" /><Globo color="lila" /><Globo color="perla" /></span>
            <p className="an-pie-texto">
                <GorroDeCumpleanos className="an-pie-gorro" />
                Gracias por celebrar con nosotros · precios de aniversario hasta las {hora(aniversario.fin)}
            </p>
            <span className="an-pie-globos an-pie-der" aria-hidden="true"><Globo color="lima" /><Globo color="coral" /><Globo color="oro" /></span>
        </div>
    );
}

// ── Portada del inicio ──────────────────────────────────────────────────────────────────────────────────

const CONDICION = { seminuevo: 'Seminuevo', reacondicionado: 'Reacondicionado', usado: 'Seminuevo' };
const PASO_MS = 4500;

/** La oferta grande que va cambiando sola: foto, ahorro y precio. Se pausa con el puntero encima, con foco o con el botón. */
function Vitrina({ ofertas }) {
    const [i, setI] = useState(0);
    const [pausada, setPausada] = useState(false);
    const [encima, setEncima] = useState(false);
    const n = ofertas.length;
    const o = ofertas[i % n];
    const quieta = pausada || encima || n < 2;

    // Quien pidió menos movimiento la ve quieta; puede pasar las ofertas con las flechas
    useEffect(() => { if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) setPausada(true); }, []);

    useEffect(() => {
        if (quieta) return undefined;
        const id = window.setTimeout(() => setI((x) => (x + 1) % n), PASO_MS);
        return () => window.clearTimeout(id);
    }, [i, quieta, n]);

    // La foto de la siguiente ya queda pedida, así el cambio no muestra un hueco
    useEffect(() => { if (n > 1) new Image().src = ofertas[(i + 1) % n].foto; }, [i, n, ofertas]);

    const ir = (d) => setI((x) => (x + d + n) % n);

    return (
        <div className="an-vitrina" role="region" aria-roledescription="carrusel" aria-label="Ofertas de aniversario"
            onMouseEnter={() => setEncima(true)} onMouseLeave={() => setEncima(false)}
            onFocus={() => setEncima(true)} onBlur={(e) => { if (!e.currentTarget.contains(e.relatedTarget)) setEncima(false); }}>
            <div className="an-vitrina-brillo" aria-hidden="true" />
            <Link key={o.key} href={o.url} className="an-vitrina-tarjeta" aria-roledescription="diapositiva" aria-label={`${i + 1} de ${n}: ${o.name}, ${bs(o.promo_price)}, antes ${bs(o.price)}`}>
                <span className="an-vitrina-ahorro">Ahorras {bs(o.ahorro)}</span>
                {CONDICION[o.condition] && <span className="an-vitrina-condicion">{CONDICION[o.condition]}</span>}
                <span className="an-vitrina-foto-marco"><img src={o.foto} alt="" className="an-vitrina-foto" width={360} height={360} /></span>
                <span className="an-vitrina-nombre">{o.name}</span>
                <span className="an-vitrina-precios">
                    <b className="tabular-nums">{bs(o.promo_price)}</b>
                    <s className="tabular-nums">{bs(o.price)}</s>
                </span>
                <span className="an-vitrina-cta">Ver oferta <ArrowRight size={16} strokeWidth={2.2} /></span>
            </Link>

            {n > 1 && (
                <div className="an-vitrina-controles">
                    <button type="button" onClick={() => ir(-1)} aria-label="Oferta anterior"><ChevronLeft size={18} strokeWidth={2.2} /></button>
                    <span className="an-vitrina-avance" aria-hidden="true">
                        <span className="tabular-nums">{dos(i + 1)} / {dos(n)}</span>
                        <span className="an-vitrina-barra"><i key={`${i}-${quieta}`} className={quieta ? 'an-quieta' : ''} style={{ animationDuration: `${PASO_MS}ms` }} /></span>
                    </span>
                    <button type="button" onClick={() => ir(1)} aria-label="Oferta siguiente"><ChevronRight size={18} strokeWidth={2.2} /></button>
                    <button type="button" onClick={() => setPausada((p) => !p)} aria-pressed={pausada}
                        aria-label={pausada ? 'Hacer que las ofertas cambien solas' : 'Detener el cambio de ofertas'}>
                        {pausada ? <Play size={16} strokeWidth={2.2} /> : <Pause size={16} strokeWidth={2.2} />}
                    </button>
                </div>
            )}
        </div>
    );
}

/** Todas las ofertas desfilando bajo la portada. Se detiene con el puntero encima; sin movimiento se desliza a mano. */
function DesfileDeOfertas({ ofertas }) {
    const doble = [...ofertas, ...ofertas];
    return (
        <div className="an-desfile">
            <ul className="an-desfile-pista" aria-label="Más ofertas de aniversario">
                {doble.map((o, k) => {
                    const copia = k >= ofertas.length;
                    return (
                        <li key={`${o.key}-${k}`} aria-hidden={copia || undefined}>
                            <Link href={o.url} className="an-desfile-item" tabIndex={copia ? -1 : undefined}>
                                <img src={o.foto} alt="" width={56} height={56} loading="lazy" />
                                <span className="min-w-0">
                                    <span className="an-desfile-nombre">{o.name}</span>
                                    <span className="an-desfile-precio"><b className="tabular-nums">{bs(o.promo_price)}</b> <s className="tabular-nums">{bs(o.price)}</s></span>
                                </span>
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

/** Portada del inicio: el primer bloque de la página mientras dura la promo (y su anuncio). */
export function PortadaDeAniversario() {
    const aniversario = useAniversario();
    const ofertas = usePage().props.ofertasAniversario ?? [];
    const cuenta = useCuenta(aniversario);
    if (!aniversario) return null;

    const nuevos = ofertas.filter((o) => o.condition === 'nuevo');
    const hastaNuevos = nuevos.length ? Math.max(...nuevos.map((o) => o.ahorro)) : 0;
    const conVitrina = cuenta.activa && ofertas.length > 0;
    const Titulo = cuenta.activa ? 'h1' : 'h2';

    return (
        <section className="an-portada" aria-labelledby="an-portada-titulo">
            <GlobosQueSuben />
            <Confeti />
            <div className={`an-portada-grilla ${conVitrina ? '' : 'an-portada-sola'}`}>
                <div className="an-portada-contenido">
                    <p className="an-portada-sello"><GorroDeCumpleanos className="an-sello-gorro" /> Aniversario Apple Boss</p>
                    {/* Con la promo activa el hero de siempre (que trae el h1 de la página) no se muestra: este título toma su lugar */}
                    <Titulo id="an-portada-titulo" className="an-portada-titulo">
                        {cuenta.activa ? <>¡Estamos de <span>aniversario</span>!</> : <>Se viene nuestro <span>aniversario</span></>}
                    </Titulo>
                    <p className="an-portada-bajada">
                        {cuenta.activa
                            ? <>Precios de aniversario en toda la tienda, <b>solo hoy hasta las {hora(aniversario.fin)}</b>. iPhone, Mac y más al precio más bajo del año.</>
                            : <>Hoy desde las <b>{hora(aniversario.inicio)}</b> hasta las <b>{hora(aniversario.fin)}</b>: precios de aniversario en toda la tienda.</>}
                    </p>
                    {cuenta.activa && (
                        <ul className="an-portada-chips">
                            {hastaNuevos > 0 && <li>Hasta <b>{bs(hastaNuevos)}</b> menos en nuevos</li>}
                            {aniversario.rebaja_propios > 0 && <li><b>{bs(aniversario.rebaja_propios)}</b> menos en seminuevos</li>}
                            <li>Envío <b>sin costo</b> a toda Bolivia</li>
                        </ul>
                    )}
                    <div className="an-portada-cuenta">
                        <span>{cuenta.activa ? 'Termina en' : 'Empieza en'}</span>
                        <Reloj cuenta={cuenta} grande />
                    </div>
                    <div className="an-portada-botones">
                        <Link href="/catalogo" className="an-portada-boton">Ver todas las ofertas <ArrowRight size={18} strokeWidth={2.4} /></Link>
                        {cuenta.activa && <Link href="/seminuevos" className="an-portada-boton-2">Seminuevos de aniversario</Link>}
                    </div>
                </div>
                {conVitrina ? <Vitrina ofertas={ofertas} /> : <RamoDeGlobos />}
            </div>
            {conVitrina && ofertas.length > 3 && <DesfileDeOfertas ofertas={ofertas} />}
        </section>
    );
}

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
            <Confeti />
            <span className="an-cinta-globos an-cinta-izq" aria-hidden="true"><Globo color="oro" /><Globo color="lila" /></span>
            <p className="an-cinta-texto">
                <span className="an-portada-sello"><GorroDeCumpleanos className="an-sello-gorro" /> Aniversario Apple Boss</span>
                <span>Precios de aniversario en iPhone, Mac y más · solo hoy hasta las {hora(aniversario.fin)}</span>
            </p>
            <span className="an-cinta-globos an-cinta-der" aria-hidden="true"><Globo color="perla" /><Globo color="coral" /></span>
        </div>
    );
}
