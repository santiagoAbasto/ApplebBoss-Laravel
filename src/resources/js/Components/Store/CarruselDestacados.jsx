import { useEffect, useRef, useState } from 'react';
import { useInView, useReducedMotion } from 'framer-motion';
import ProductCard from '@/Components/Store/ProductCard';
import { ChevronLeft, ChevronRight, Pause, Play } from '@/Components/Store/Icons';
import { useStoreCart } from '@/Layouts/StoreLayout';

/*
 * Los destacados del inicio, pasando solos. En celular se deslizan con el dedo (scroll-snap del navegador, una tarjeta
 * y media a la vista); en escritorio, cuatro tarjetas y flechas. Avanza cada 4 s mientras está en pantalla; se detiene
 * mientras el mouse está encima, el dedo lo desliza o el teclado recorre las tarjetas, y vuelve a andar al salir. Las
 * flechas y los puntos no lo dejan quieto. Se apaga con su botón y no se mueve solo si el sistema pide reducir el
 * movimiento.
 */

const INTERVALO = 4000;

// Cuánto avanza una tarjeta, cuánto se puede desplazar la pista y cuántas posiciones de inicio hay
function medir(el) {
    const paso = el.children.length > 1 ? el.children[1].offsetLeft - el.children[0].offsetLeft : el.clientWidth;
    const max = el.scrollWidth - el.clientWidth;
    return { paso, max, posiciones: max > 2 && paso > 0 ? Math.ceil(max / paso - 0.05) + 1 : 1 };
}

const boton = 'grid h-10 w-10 place-items-center rounded-full border border-[color:var(--border-light)] text-[color:var(--ab-navy)] transition-colors hover:bg-[color:var(--ab-navy)] hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2';

export default function CarruselDestacados({ products, etiqueta }) {
    const { add } = useStoreCart();
    const pista = useRef(null);
    const quieto = useReducedMotion();
    const enPantalla = useInView(pista, { amount: 0.4 });
    const [posiciones, setPosiciones] = useState(1);
    const [activo, setActivo] = useState(0);
    const [encima, setEncima] = useState(false);
    const [tocando, setTocando] = useState(false);
    const [enfocado, setEnfocado] = useState(false);
    const [detenido, setDetenido] = useState(false);

    const conGiro = !quieto && posiciones > 1;
    const gira = conGiro && !detenido && !encima && !tocando && !enfocado && enPantalla;

    // Posiciones y punto activo salen de lo que se ve: cambian al deslizar y con el ancho de la pantalla
    const sincronizar = () => {
        const el = pista.current;
        if (!el) return;
        const { paso, max, posiciones: n } = medir(el);
        setPosiciones(n);
        setActivo(el.scrollLeft >= max - 2 ? n - 1 : Math.round(el.scrollLeft / paso));
    };

    useEffect(() => {
        sincronizar();
        const obs = new ResizeObserver(sincronizar);
        obs.observe(pista.current);
        return () => obs.disconnect();
    }, [products.length]); // eslint-disable-line react-hooks/exhaustive-deps

    const ir = (i) => {
        const el = pista.current;
        if (!el) return;
        const destino = (i + posiciones) % posiciones;
        // scrollTo mueve solo la pista: la página no salta
        el.scrollTo({ left: destino * medir(el).paso, behavior: quieto ? 'auto' : 'smooth' });
    };

    // Un cambio de posición (solo o a mano) reinicia la cuenta
    useEffect(() => {
        if (!gira) return undefined;
        const t = setTimeout(() => ir(activo + 1), INTERVALO);
        return () => clearTimeout(t);
    }, [gira, activo, posiciones]); // eslint-disable-line react-hooks/exhaustive-deps

    return (
        <div
            role="region"
            aria-roledescription="carrusel"
            aria-label={etiqueta}
            onPointerEnter={(e) => e.pointerType === 'mouse' && setEncima(true)}
            onPointerLeave={(e) => e.pointerType === 'mouse' && setEncima(false)}
            // Solo el foco de teclado sobre una tarjeta: las flechas y los puntos no lo dejan quieto
            onFocus={(e) => e.target.matches(':focus-visible') && pista.current?.contains(e.target) && setEnfocado(true)}
            onBlur={(e) => !e.currentTarget.contains(e.relatedTarget) && setEnfocado(false)}
        >
            <div
                ref={pista}
                onScroll={sincronizar}
                // Mientras el dedo desliza no avanza solo; al soltar, la cuenta empieza de nuevo
                onTouchStart={() => setTocando(true)}
                onTouchEnd={() => setTocando(false)}
                onTouchCancel={() => setTocando(false)}
                className="ab-pista -mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto overscroll-x-contain scroll-px-4 px-4 pb-2 pt-1 sm:-mx-7 sm:scroll-px-7 sm:px-7 md:-mx-10 md:scroll-px-10 md:px-10 lg:mx-0 lg:scroll-px-0 lg:px-0"
            >
                {products.map((p, i) => (
                    <div
                        key={p.key}
                        role="group"
                        aria-roledescription="diapositiva"
                        aria-label={`${i + 1} de ${products.length}`}
                        className="w-[64%] shrink-0 snap-start sm:w-[38%] lg:w-[calc((100%_-_3rem)/4)]"
                    >
                        <ProductCard product={p} onAdd={add} priority={i === 0} />
                    </div>
                ))}
            </div>

            {posiciones > 1 && (
                <div className="mt-5 flex items-center justify-between gap-4">
                    <div className="flex items-center gap-2">
                        {conGiro && (
                            <button type="button" className={boton}
                                aria-label={detenido ? 'Reanudar el carrusel' : 'Pausar el carrusel'}
                                onClick={() => setDetenido((d) => !d)}>
                                {detenido ? <Play className="h-4 w-4" /> : <Pause className="h-4 w-4" />}
                            </button>
                        )}
                        <div className="flex items-center">
                            {Array.from({ length: posiciones }, (_, i) => (
                                <button key={i} type="button" className="grid h-8 place-items-center px-1"
                                    aria-label={`Ir a la posición ${i + 1} de ${posiciones}`}
                                    aria-current={i === activo || undefined}
                                    onClick={() => ir(i)}>
                                    <span className="block h-2 rounded-full transition-all duration-300"
                                        style={{ width: i === activo ? 22 : 8, background: i === activo ? 'var(--ab-navy)' : 'rgba(1,20,70,0.18)' }} />
                                </button>
                            ))}
                        </div>
                    </div>

                    <div className="hidden items-center gap-2 lg:flex">
                        <button type="button" className={boton}
                            aria-label="Ver los equipos anteriores" onClick={() => ir(activo - 1)}>
                            <ChevronLeft className="h-5 w-5" />
                        </button>
                        <button type="button" className={boton}
                            aria-label="Ver más equipos" onClick={() => ir(activo + 1)}>
                            <ChevronRight className="h-5 w-5" />
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}
