// Año Nuevo (App\Support\AnoNuevo): la franja con la cuenta hacia el 2027, el gorro de fiesta del logo, los fuegos de
// los márgenes, la portada del inicio con Oddy y la bienvenida animada que cada visitante ve UNA sola vez. Fuera del tema la prop
// `anoNuevo` es null y nada de esto se dibuja. Nada de esto aparece en el pago, el pedido ni el seguimiento.
import { Link, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { AnimatePresence, motion, useMotionValue, useScroll, useSpring, useTransform } from 'framer-motion';
import Oddy from './Oddy';
import { GorroDeCumpleanos, Reloj, useFaltan } from './Aniversario';
import { ArrowRight, BadgeCheck, ChevronLeft, ChevronRight, Exchange, MapPin, Pause, Play, Search, ShieldCheck, ShoppingBag, Truck, Wrench, X } from './Store/Icons';

export function useAnoNuevo() {
    return usePage().props.anoNuevo ?? null;
}

// Pago, pedido y seguimiento: zona limpia para el QR, los importes y los errores
const ZONA_LIMPIA = /^\/(checkout|pedido|carrito|seguimiento)/;
const CLAVE_VISTA = 'appleboss:ano-nuevo-2027';
const DURA_MS = 8000;

function useConCuenta() {
    return Boolean(usePage().props.auth?.cliente);
}

// ── Dibujos ─────────────────────────────────────────────────────────────────────────────────────────────

/** Un fuego artificial: rayos que salen del centro y chispas en la punta. El movimiento lo pone el CSS. */
export function Fuego({ color = '#F7DC7A', className = '', style }) {
    const rayos = Array.from({ length: 12 }, (_, i) => (i * 30 * Math.PI) / 180);
    return (
        <svg viewBox="-50 -50 100 100" className={`ny-fuego ${className}`} style={style} aria-hidden="true" focusable="false">
            {rayos.map((a, i) => (
                <g key={i}>
                    <line x1={Math.cos(a) * 12} y1={Math.sin(a) * 12} x2={Math.cos(a) * 36} y2={Math.sin(a) * 36}
                        stroke={color} strokeWidth="2.4" strokeLinecap="round" />
                    <circle cx={Math.cos(a) * 44} cy={Math.sin(a) * 44} r={i % 2 ? 2.2 : 3} fill={i % 3 ? color : '#fff'} />
                </g>
            ))}
            <circle r="4" fill="#fff" opacity=".9" />
        </svg>
    );
}

/** Oddy, la mascota de Apple Boss, festejando con gorro de fiesta. Versión quieta (sin framer-motion) para la tienda. */
const CONFETI = ['#F7DC7A', '#C6CB36', '#ffffff', '#E8B931', '#9AA4E8', '#F29B9B'];

function Confeti() {
    return (
        <span className="ny-confeti" aria-hidden="true">
            {Array.from({ length: 28 }, (_, i) => (
                <i key={i} style={{
                    left: `${(i * 37) % 100}%`,
                    background: CONFETI[i % CONFETI.length],
                    animationDelay: `${((i * 53) % 1400) / 1000}s`,
                    animationDuration: `${2.6 + ((i * 17) % 14) / 10}s`,
                }} />
            ))}
        </span>
    );
}

// ── Piezas de la tienda ─────────────────────────────────────────────────────────────────────────────────

/** Franja superior: cuenta hacia la medianoche y, pasada, el saludo con la invitación a crear la cuenta. */
export function FranjaDeAnoNuevo() {
    const anoNuevo = useAnoNuevo();
    return anoNuevo ? <Franja anoNuevo={anoNuevo} /> : null;
}

function Franja({ anoNuevo }) {
    const conCuenta = useConCuenta();
    const faltan = useFaltan(anoNuevo.medianoche, anoNuevo.ahora);
    const total = Math.floor(faltan / 1000);

    if (total > 0) {
        const cuenta = { horas: Math.floor(total / 3600), minutos: Math.floor((total % 3600) / 60), segundos: total % 60 };
        return (
            <div className="ny-franja">
                <span className="ny-franja-texto">Faltan</span>
                <Reloj cuenta={cuenta} />
                <span className="ny-franja-texto">para el <b>2027</b> · Gracias por este año</span>
            </div>
        );
    }

    return (
        <Link href={conCuenta ? '/catalogo' : '/crear-cuenta'} className="ny-franja">
            <span className="ny-franja-texto"><b>¡Feliz 2027!</b> Este año empezamos juntos</span>
            <span className="ny-franja-accion">{conCuenta ? 'Ver la tienda' : 'Crea tu cuenta'} <ArrowRight className="h-3.5 w-3.5" /></span>
        </Link>
    );
}

/** Gorro de fiesta sobre el logo, el mismo del aniversario. */
export function GorroDeAnoNuevo() {
    return useAnoNuevo() ? <GorroDeCumpleanos className="an-gorro" /> : null;
}

/** Fuegos que estallan despacio a los lados del contenido, solo en pantallas anchas y nunca en el pago. */
export function FuegosDeMargen() {
    const anoNuevo = useAnoNuevo();
    const { url } = usePage();
    if (!anoNuevo || ZONA_LIMPIA.test(url)) return null;

    return (
        <>
            <span className="ny-margen ny-margen-izq" aria-hidden="true">
                <Fuego /><Fuego color="#C6CB36" /><Fuego color="#9AA4E8" />
            </span>
            <span className="ny-margen ny-margen-der" aria-hidden="true">
                <Fuego color="#9AA4E8" /><Fuego /><Fuego color="#C6CB36" />
            </span>
        </>
    );
}

/** Guirnalda de estrellas doradas colgando bajo el encabezado, en todas las páginas. Se recoge al bajar. */
export function GuirnaldaDeAnoNuevo() {
    return useAnoNuevo() ? <span className="ny-guirnalda" aria-hidden="true" /> : null;
}

// Tira de las páginas interiores: el saludo según por dónde anda. Pago y pedido quedan limpios; la portada tiene su bloque.
const TIRAS = [
    [ZONA_LIMPIA, null],
    [/^\/$/, null],
    [/^\/trade-in/, 'Estrena en el 2027: tu equipo vale como parte de pago'],
    [/^\/servicio-tecnico/, 'Tu equipo listo para empezar el 2027'],
    [/^\/(mi-cuenta|ingresar|crear-cuenta|forgot-password|reset-password)/, '¡Feliz 2027 de parte de Apple Boss!'],
    [/^\/(catalogo|colecciones|iphone|mac|apple|seminuevos|myskin|accesorios|productos|comparar)/, 'Empieza el 2027 estrenando'],
    [/./, '¡Feliz 2027 de parte de Apple Boss!'],
];

/** Tira de Año Nuevo entre el encabezado y el contenido de cada página interior: cielo de noche, oro y dos fuegos. */
export function TiraDeAnoNuevo() {
    const anoNuevo = useAnoNuevo();
    const { url } = usePage();
    const texto = anoNuevo ? TIRAS.find(([patron]) => patron.test(url))?.[1] : null;
    if (!texto) return null;

    return (
        <div className="ny-tira">
            <div className="ny-tira-contenido">
                <Fuego className="ny-tira-fuego" />
                <p>{texto}</p>
                <Fuego color="#C6CB36" className="ny-tira-fuego ny-tira-fuego-2" />
            </div>
        </div>
    );
}

/** Remate del pie: el cielo de la fiesta sobre el borde de arriba, en todas las páginas salvo el pago. */
export function PieDeAnoNuevo() {
    const anoNuevo = useAnoNuevo();
    const { url } = usePage();
    if (!anoNuevo || ZONA_LIMPIA.test(url)) return null;

    return (
        <div className="ny-pie">
            <span className="ny-pie-fuegos" aria-hidden="true"><Fuego /><Fuego color="#9AA4E8" /></span>
            <p className="ny-pie-texto"><b>¡Feliz 2027!</b> Gracias por elegirnos este año</p>
            <span className="ny-pie-fuegos" aria-hidden="true"><Fuego color="#C6CB36" /><Fuego /></span>
        </div>
    );
}

/**
 * La bienvenida animada: una sola vez por visitante. El servidor la autoriza solo la primera vez que ve la IP
 * (`anoNuevo.bienvenida`) y el navegador la recuerda en localStorage. Se cierra sola a los 8 s, con la X, con
 * «Ver la tienda», con Escape o tocando fuera. Queda debajo del botón de WhatsApp (z 200) y nunca sale en el pago.
 */
export function BienvenidaDeAnoNuevo() {
    const anoNuevo = useAnoNuevo();
    const { url } = usePage();
    const conCuenta = useConCuenta();
    const [abierta, setAbierta] = useState(false);
    const caja = useRef(null);

    useEffect(() => {
        if (!anoNuevo?.bienvenida || ZONA_LIMPIA.test(url)) return;
        try {
            if (window.localStorage.getItem(CLAVE_VISTA)) return;
            window.localStorage.setItem(CLAVE_VISTA, new Date().toISOString());
        } catch { /* sin almacenamiento manda el servidor, que ya la marcó para esta IP */ }
        setAbierta(true);
    }, []); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        if (!abierta) return;
        const antes = document.activeElement;
        caja.current?.focus({ preventScroll: true });
        const cerrarSola = window.setTimeout(() => setAbierta(false), DURA_MS);
        const alTeclado = (e) => e.key === 'Escape' && setAbierta(false);
        window.addEventListener('keydown', alTeclado);
        return () => {
            window.clearTimeout(cerrarSola);
            window.removeEventListener('keydown', alTeclado);
            antes?.focus?.({ preventScroll: true });
        };
    }, [abierta]);

    if (!abierta) return null;
    const cerrar = () => setAbierta(false);

    return (
        <div className="ny-bienvenida" onClick={(e) => e.target === e.currentTarget && cerrar()}>
            <Fuego className="ny-b-fuego ny-b-fuego-1" />
            <Fuego color="#C6CB36" className="ny-b-fuego ny-b-fuego-2" />
            <Fuego color="#9AA4E8" className="ny-b-fuego ny-b-fuego-3" />
            <Fuego color="#F29B9B" className="ny-b-fuego ny-b-fuego-4" />
            <Fuego className="ny-b-fuego ny-b-fuego-5" />
            <Confeti />
            <div ref={caja} className="ny-b-tarjeta" role="dialog" aria-modal="false" aria-labelledby="ny-b-titulo" tabIndex={-1}>
                <button type="button" className="ny-b-cerrar" onClick={cerrar} aria-label="Cerrar el saludo de Año Nuevo">
                    <X className="h-5 w-5" />
                </button>
                <Oddy gorro saluda className="ny-b-oddy" />
                <p className="ny-b-ano" aria-label="2027">
                    <span aria-hidden="true">202</span>
                    <span className="ny-b-digito" aria-hidden="true"><span className="ny-b-viejo">6</span><span className="ny-b-nuevo">7</span></span>
                </p>
                <h2 id="ny-b-titulo" className="ny-b-titulo">¡Feliz Año Nuevo!</h2>
                <p className="ny-b-texto">Gracias por confiar en Apple Boss este 2026. Este año empezamos juntos.</p>
                <div className="ny-b-botones">
                    {!conCuenta && <Link href="/crear-cuenta" className="ny-boton" onClick={cerrar}>Crear mi cuenta <ArrowRight className="h-4 w-4" /></Link>}
                    <button type="button" className={conCuenta ? 'ny-boton' : 'ny-boton ny-boton-claro'} onClick={cerrar}>Ver la tienda</button>
                </div>
                <span className="ny-b-tiempo" aria-hidden="true" style={{ animationDuration: `${DURA_MS}ms` }} />
            </div>
        </div>
    );
}

// ── Portada del inicio: Oddy presenta la tienda ─────────────────────────────────────────────────────────

const bs = (n) => `Bs ${Math.round(Number(n)).toLocaleString('es-BO')}`;
const fotoDe = (p) => {
    const img = p?.images?.find((i) => i.es_principal) ?? p?.images?.[0];
    return img?.url_card ?? img?.url_medium ?? null;
};

/** Lo que Oddy cuenta, una lámina por vez. `elige` busca en los destacados un equipo real para mostrar su foto y precio. */
function laminas(vale) {
    return [
        { clave: 'hola', icono: ShoppingBag, titulo: '¡Hola! Soy Oddy', texto: 'Te muestro todo lo que tienes en appleboss.com.bo para empezar el 2027 con todo.', href: '/catalogo', boton: 'Ver el catálogo' },
        ...(vale ? [{
            clave: 'vale', icono: BadgeCheck, titulo: `Tu vale de ${bs(vale.monto)}`,
            texto: `Crea tu cuenta y úsalo en celulares, iPad o MacBook, con funda y vidrio templado de regalo. Vale una sola vez por persona.`,
            href: vale.conCuenta ? '/mi-cuenta' : '/crear-cuenta', boton: vale.conCuenta ? 'Ver mi vale' : 'Crear mi cuenta',
        }] : []),
        { clave: 'iphone', icono: ShoppingBag, titulo: 'iPhone nuevos y seminuevos', texto: 'Cada equipo con su precio en bolivianos, su estado y su garantía a la vista.', href: '/iphone', boton: 'Ver iPhone', elige: (p) => p.category === 'celulares' && /iphone/i.test(p.name ?? '') },
        { clave: 'seminuevos', icono: ShieldCheck, titulo: 'Seminuevos revisados uno por uno', texto: 'Su estado y su garantía están indicados en cada ficha, sin letra chica.', href: '/seminuevos', boton: 'Ver seminuevos', elige: (p) => p.condition === 'Seminuevo' && ['celulares', 'computadoras', 'productos-apple'].includes(p.category) },
        { clave: 'mac', icono: Search, titulo: 'Mac, iPad y todo Apple', texto: 'MacBook, iPad, Apple Watch y AirPods en un solo lugar.', href: '/mac', boton: 'Ver Mac', elige: (p) => p.category === 'computadoras' || (p.category === 'productos-apple' && /ipad/i.test(p.name ?? '')) },
        { clave: 'tradein', icono: Exchange, titulo: 'Tu equipo como parte de pago', texto: 'Cotiza el equipo que ya tienes y estrena pagando menos.', href: '/trade-in', boton: 'Cotizar mi equipo' },
        { clave: 'servicio', icono: Wrench, titulo: 'Servicio técnico', texto: 'Revisamos tu equipo sin costo y te decimos qué necesita.', href: '/servicio-tecnico', boton: 'Pedir una revisión' },
        { clave: 'envios', icono: Truck, titulo: 'Te lo llevamos', texto: 'Enviamos a toda Bolivia y sigues tu pedido con el código de tu compra.', href: '/seguimiento', boton: 'Seguir mi pedido' },
    ];
}

const BENEFICIOS = [
    [ShieldCheck, 'Revisados antes de entregarte'],
    [Exchange, 'Tu equipo como parte de pago'],
    [Truck, 'Envíos a toda Bolivia'],
    [MapPin, 'Tienda en Cochabamba'],
];

const PASO_MS = 5200;
const SUAVE = [0.22, 1, 0.36, 1];

function useSinMovimiento() {
    const [quieto, setQuieto] = useState(false);
    useEffect(() => {
        const m = window.matchMedia('(prefers-reduced-motion: reduce)');
        const ver = () => setQuieto(m.matches);
        ver();
        m.addEventListener('change', ver);
        return () => m.removeEventListener('change', ver);
    }, []);
    return quieto;
}

/** Portada de Año Nuevo: reemplaza al hero de siempre mientras dura el tema y vuelve sola al terminar. */
export function PortadaDeAnoNuevo({ featured = [] }) {
    const anoNuevo = useAnoNuevo();
    return anoNuevo ? <Portada featured={featured} /> : null;
}

/** Botón con la flecha en su propio círculo, que se corre al pasar el mouse */
function BotonFlecha({ href, children, claro = false }) {
    return (
        <Link href={href} className={`ny-cta ${claro ? 'ny-cta-claro' : ''}`}>
            <span>{children}</span>
            <span className="ny-cta-flecha" aria-hidden="true"><ArrowRight className="h-4 w-4" /></span>
        </Link>
    );
}

function Portada({ featured }) {
    const conCuenta = useConCuenta();
    const { valeBienvenida: vale = null, seo } = usePage().props;
    const tituloPagina = seo?.title;
    const lista = laminas(vale).map((l) => ({ ...l, producto: l.elige ? featured.find(l.elige) ?? null : null }));
    // En el saludo, tres equipos reales en fila
    const mosaico = featured.filter((p) => ['celulares', 'computadoras', 'productos-apple'].includes(p.category) && fotoDe(p)).slice(0, 3);
    const quieto = useSinMovimiento();
    const [activa, setActiva] = useState(0);
    const [pausa, setPausa] = useState(false);
    const [encima, setEncima] = useState(false);
    // Fuera de pantalla no avanza ni anima (ny-fuera pausa el CSS): así no gasta mientras se recorre el resto de la tienda
    const ref = useRef(null);
    const [fuera, setFuera] = useState(false);
    useEffect(() => {
        if (!ref.current || !('IntersectionObserver' in window)) return undefined;
        const io = new IntersectionObserver(([e]) => setFuera(!e.isIntersecting));
        io.observe(ref.current);
        return () => io.disconnect();
    }, []);
    const corre = !quieto && !pausa && !encima && !fuera;
    const ir = useCallback((paso) => setActiva((a) => (a + paso + lista.length) % lista.length), [lista.length]);

    // Profundidad: con el scroll el texto sube más rápido que el escenario y el 2027 del fondo baja; con el mouse el
    // 2027 se corre apenas. Solo traslaciones: inclinar la tarjeta en 3D hacía que Chrome dibujara a Oddy y la tarjeta
    // borrosos (31-12-2026). Nada con «reducir movimiento».
    const { scrollYProgress } = useScroll({ target: ref, offset: ['start start', 'end start'] });
    const yTexto = useTransform(scrollYProgress, [0, 1], [0, -90]);
    const yEscena = useTransform(scrollYProgress, [0, 1], [0, -30]);
    const yAno = useTransform(scrollYProgress, [0, 1], [0, 180]);
    const apaga = useTransform(scrollYProgress, [0, 0.85], [1, 0.15]);
    const px = useMotionValue(0);
    const sx = useSpring(px, { stiffness: 110, damping: 20, mass: 0.5 });
    const anoX = useTransform(sx, [-1, 1], [-28, 28]);
    const mover = (e) => {
        if (quieto || e.pointerType !== 'mouse' || !ref.current) return;
        const r = ref.current.getBoundingClientRect();
        px.set(((e.clientX - r.left) / r.width) * 2 - 1);
    };
    const soltar = () => px.set(0);

    const lamina = lista[activa] ?? lista[0];
    const Icono = lamina.icono;
    const foto = fotoDe(lamina.producto);
    const dos = (n) => String(n).padStart(2, '0');

    return (
        <section ref={ref} className={`ny-portada${fuera ? ' ny-fuera' : ''}`} aria-labelledby="ny-portada-titulo" onPointerMove={mover} onPointerLeave={soltar}>
            {/* El título de la página sigue siendo el de siempre para los buscadores, como en el hero de siempre */}
            {tituloPagina && <h1 className="sr-only">{tituloPagina}</h1>}
            <div className="ny-cielo" aria-hidden="true">
                <span className="ny-aurora ny-aurora-1" />
                <span className="ny-aurora ny-aurora-2" />
                <span className="ny-rejilla" />
                <span className="ny-estrellas" />
                <motion.span className="ny-ano-fondo" style={quieto ? undefined : { y: yAno, x: anoX }}>
                    {'2027'.split('').map((d, i) => <span key={i} style={{ '--i': i }}>{d}</span>)}
                </motion.span>
                <Fuego className="ny-p-fuego ny-p-fuego-1" />
                <Fuego color="#C6CB36" className="ny-p-fuego ny-p-fuego-2" />
                <Fuego color="#9AA4E8" className="ny-p-fuego ny-p-fuego-3" />
            </div>

            <div className="ny-portada-grilla">
                <motion.div className="ny-portada-texto" style={quieto ? undefined : { y: yTexto, opacity: apaga }}>
                    <p className="ny-sello"><span className="ny-sello-punto" aria-hidden="true" />Feliz 2027 · Gracias por este año</p>
                    <h2 id="ny-portada-titulo" className="ny-portada-titulo">
                        <span className="ny-linea"><span style={{ '--i': 0 }}>Este año</span></span>
                        <span className="ny-linea ny-oro"><span style={{ '--i': 1 }}>empezamos</span></span>
                        <span className="ny-linea ny-oro"><span style={{ '--i': 2 }}>juntos</span></span>
                    </h2>
                    <p className="ny-portada-bajada ny-entra" style={{ '--i': 3 }}>
                        Gracias por confiar en Apple Boss este 2026. Estrena el año con tu próximo iPhone, Mac o iPad, revisado y con garantía.
                    </p>
                    <div className="ny-saludo-botones ny-entra" style={{ '--i': 4 }}>
                        {conCuenta
                            ? <BotonFlecha href="/catalogo">Ver el catálogo</BotonFlecha>
                            : <BotonFlecha href="/crear-cuenta">{vale ? <>Crear mi cuenta y recibir <span className="whitespace-nowrap">{bs(vale.monto)}</span></> : 'Crear mi cuenta'}</BotonFlecha>}
                        <BotonFlecha href={conCuenta ? '/seminuevos' : '/catalogo'} claro>{conCuenta ? 'Ver seminuevos' : 'Ver el catálogo'}</BotonFlecha>
                    </div>
                    <ul className="ny-beneficios ny-entra" style={{ '--i': 5 }}>
                        {BENEFICIOS.map(([I, t]) => <li key={t}><span className="ny-beneficio-icono"><I className="h-4 w-4" aria-hidden="true" /></span>{t}</li>)}
                    </ul>
                </motion.div>

                <motion.div className="ny-presenta ny-entra" style={quieto ? { '--i': 2 } : { '--i': 2, y: yEscena }}
                    onMouseEnter={() => setEncima(true)} onMouseLeave={() => setEncima(false)}
                    onFocus={() => setEncima(true)} onBlur={(e) => !e.currentTarget.contains(e.relatedTarget) && setEncima(false)}>
                    <div className="ny-globo-marco">
                        <div className="ny-globo" role="group" aria-roledescription="carrusel" aria-label="Oddy te presenta la tienda">
                            <AnimatePresence mode="wait" initial={false}>
                                <motion.div key={lamina.clave} className="ny-globo-lamina" aria-live={corre ? 'off' : 'polite'}
                                    initial={quieto ? false : { opacity: 0, y: 18 }}
                                    animate={{ opacity: 1, y: 0 }}
                                    exit={quieto ? undefined : { opacity: 0, y: -12, transition: { duration: 0.18, ease: 'easeIn' } }}
                                    transition={{ duration: 0.5, ease: SUAVE }}>
                                    <div className="ny-globo-cabeza">
                                        <span className="ny-globo-icono"><Icono className="h-5 w-5" aria-hidden="true" /></span>
                                        <p className="ny-globo-paso">{dos(activa + 1)} <span>/ {dos(lista.length)}</span></p>
                                    </div>
                                    <h2 className="ny-globo-titulo">{lamina.titulo}</h2>
                                    <p className="ny-globo-texto">{lamina.texto}</p>
                                    {lamina.producto && (
                                        <Link href={lamina.producto.url} className="ny-globo-producto">
                                            <span className="ny-globo-foto">{foto && <img src={foto} alt="" loading="lazy" width={72} height={72} />}</span>
                                            <span className="ny-globo-datos"><b>{lamina.producto.name}</b><small>{bs(lamina.producto.price)}</small></span>
                                            <span className="ny-cta-flecha" aria-hidden="true"><ArrowRight className="h-4 w-4" /></span>
                                        </Link>
                                    )}
                                    {lamina.clave === 'hola' && mosaico.length > 0 && (
                                        <div className="ny-mosaico">
                                            {mosaico.map((p, i) => (
                                                <Link key={p.key ?? p.url} href={p.url} className="ny-mosaico-foto" style={{ '--i': i }} aria-label={p.name}>
                                                    <img src={fotoDe(p)} alt="" loading="lazy" width={96} height={96} />
                                                </Link>
                                            ))}
                                        </div>
                                    )}
                                    <Link href={lamina.href} className="ny-globo-enlace">{lamina.boton} <ArrowRight className="h-4 w-4" /></Link>
                                </motion.div>
                            </AnimatePresence>
                            <div className="ny-globo-controles">
                                {/* Barras de avance: cada una es un botón; la que corre pasa a la lámina siguiente al llenarse */}
                                <div className="ny-barras">
                                    {lista.map((l, i) => (
                                        <button key={l.clave} type="button" onClick={() => setActiva(i)} aria-label={`Ir a: ${l.titulo}`} aria-current={i === activa || undefined} className="ny-barra">
                                            <i key={i === activa ? `a${activa}` : 'x'}
                                                className={i < activa ? 'ny-barra-llena' : i === activa ? (quieto ? 'ny-barra-llena' : 'ny-barra-corre') : ''}
                                                style={i === activa && !quieto ? { animationDuration: `${PASO_MS}ms`, animationPlayState: corre ? 'running' : 'paused' } : undefined}
                                                onAnimationEnd={i === activa ? () => ir(1) : undefined} />
                                        </button>
                                    ))}
                                </div>
                                <button type="button" onClick={() => ir(-1)} aria-label="Anterior"><ChevronLeft className="h-4 w-4" /></button>
                                {!quieto && (
                                    <button type="button" onClick={() => setPausa((p) => !p)} aria-label={pausa ? 'Seguir pasando' : 'Detener'}>
                                        {pausa ? <Play className="h-4 w-4" /> : <Pause className="h-4 w-4" />}
                                    </button>
                                )}
                                <button type="button" onClick={() => ir(1)} aria-label="Siguiente"><ChevronRight className="h-4 w-4" /></button>
                            </div>
                        </div>
                    </div>
                    <div className="ny-oddy-escena">
                        <span className="ny-oddy-luz" aria-hidden="true" />
                        <Oddy gorro saluda habla={activa} className="ny-portada-oddy" />
                    </div>
                </motion.div>
            </div>
        </section>
    );
}
