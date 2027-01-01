import { Head, useForm } from '@inertiajs/react';
import { Ilustracion } from '@/Components/Temporada';
import { AnimatePresence, motion, useReducedMotion } from 'framer-motion';
import { QRCodeSVG } from 'qrcode.react';
import { useEffect, useRef, useState } from 'react';
import StoreLayout, { StoreContainer, money, useStoreCart } from '@/Layouts/StoreLayout';
import { SimboloBinance } from '@/Components/Store/BinancePay';
import { Check, ChevronDown, ChevronRight, Upload, X } from '@/Components/Store/Icons';

/* Confeti simple al confirmarse el pago (sin librerías extra).
   Con left/top, que miden sobre la tarjeta: x/y en % medirían sobre cada papelito y caerían amontonados. */
function Confeti() {
    const reduce = useReducedMotion();
    if (reduce) return null;
    const piezas = Array.from({ length: 28 });
    return (
        <div className="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
            {piezas.map((_, i) => (
                <motion.span
                    key={i}
                    initial={{ top: '-5%', rotate: 0 }}
                    animate={{ top: '105%', rotate: 360 }}
                    transition={{ duration: 1.6 + (i % 5) * 0.25, delay: (i % 7) * 0.06, ease: 'easeIn' }}
                    className="absolute h-2 w-2 rounded-sm"
                    style={{ left: `${(i * 37) % 100}%`, background: i % 3 === 0 ? 'var(--ab-lime)' : i % 3 === 1 ? 'var(--ab-navy)' : '#f59e0b' }}
                />
            ))}
        </div>
    );
}

/* Elegir la captura del pago: toda la caja se toca, y al elegirla se ve cuál es */
function ElegirArchivo({ archivo, onChange, error }) {
    const [vista, setVista] = useState(null);
    useEffect(() => {
        if (!archivo?.type.startsWith('image/')) { setVista(null); return undefined; }
        const url = URL.createObjectURL(archivo);
        setVista(url);
        return () => URL.revokeObjectURL(url);
    }, [archivo]);

    return (
        <div>
            <div className="relative">
                <label className={`flex min-h-16 cursor-pointer items-center gap-3 rounded-xl border-[1.5px] px-3.5 py-3 transition-colors hover:bg-[var(--surface-muted)] focus-within:ring-2 ${archivo ? 'border-solid pr-14' : 'border-dashed'}`}
                    style={{ borderColor: error ? '#dc2626' : archivo ? 'var(--ab-navy)' : 'var(--border-medium)', background: 'var(--surface-white)' }}>
                    {/* `key`: al quitar el archivo el campo empieza de cero y se puede volver a elegir el mismo */}
                    <input key={archivo ? 'con' : 'sin'} type="file" accept="image/jpeg,image/png,image/webp,application/pdf" className="sr-only"
                        onChange={(e) => e.target.files[0] && onChange(e.target.files[0])} />
                    {vista
                        ? <img src={vista} alt="" className="h-11 w-11 shrink-0 rounded-lg object-cover" />
                        : (
                            <span className="grid h-11 w-11 shrink-0 place-items-center rounded-lg" style={{ background: 'var(--surface-muted)', color: 'var(--ab-navy)' }}>
                                {archivo ? <Check className="h-5 w-5" /> : <Upload className="h-5 w-5" />}
                            </span>
                        )}
                    <span className="min-w-0 flex-1">
                        <span className="block truncate text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
                            {archivo ? archivo.name : 'Subir la captura del pago'}
                        </span>
                        <span className="block text-xs" style={{ color: 'var(--text-muted)' }}>
                            {archivo ? `${Math.max(0.1, archivo.size / 1048576).toFixed(1).replace('.', ',')} MB · toca para cambiarla` : 'Foto o PDF, hasta 5 MB'}
                        </span>
                    </span>
                </label>
                {archivo && (
                    <button type="button" onClick={() => onChange(null)} aria-label="Quitar el archivo"
                        className="absolute right-2.5 top-1/2 grid h-10 w-10 -translate-y-1/2 place-items-center rounded-full transition-colors hover:bg-[var(--surface-muted)]"
                        style={{ color: 'var(--text-secondary)' }}>
                        <X className="h-4 w-4" />
                    </button>
                )}
            </div>
            {error && <p role="alert" className="mt-1.5 text-xs font-semibold" style={{ color: '#dc2626' }}>{error}</p>}
        </div>
    );
}

/* Formulario para avisar que ya pagó; sirve para transferencia y para Binance manual */
function SubirComprobante({ reporte, onSubmit, titulo, placeholder }) {
    return (
        <form onSubmit={onSubmit} className="mt-5 space-y-3 border-t pt-5" style={{ borderColor: 'var(--border-light)' }}>
            <p className="text-xs font-bold" style={{ color: 'var(--text-secondary)' }}>{titulo}</p>
            <input type="text" placeholder={placeholder}
                className="h-11 w-full rounded-xl border px-3.5 text-sm outline-none"
                style={{ borderColor: 'var(--border-light)', background: 'var(--surface-white)' }}
                value={reporte.data.referencia} onChange={(e) => reporte.setData('referencia', e.target.value)} />
            <ElegirArchivo archivo={reporte.data.comprobante} error={reporte.errors.comprobante}
                onChange={(f) => reporte.setData('comprobante', f)} />
            <button type="submit" disabled={reporte.processing || !(reporte.data.comprobante || reporte.data.referencia.trim())}
                className="h-11 w-full rounded-full text-sm font-bold text-white transition-opacity hover:opacity-90 disabled:opacity-40"
                style={{ background: 'var(--ab-navy)' }}>
                {reporte.processing ? 'Enviando…' : 'Enviar comprobante'}
            </button>
        </form>
    );
}

function Copiar({ texto }) {
    const [hecho, setHecho] = useState(false);
    const copiar = async () => {
        try {
            await navigator.clipboard.writeText(texto);
            setHecho(true);
            setTimeout(() => setHecho(false), 1800);
        } catch { /* sin permiso de portapapeles: el dato queda a la vista para copiarlo a mano */ }
    };
    return (
        <button type="button" onClick={copiar}
            className="shrink-0 rounded-full border px-3 py-1.5 text-xs font-bold transition-colors"
            style={{ borderColor: hecho ? 'var(--ab-lime)' : 'var(--border-light)', background: hecho ? 'var(--ab-lime)' : 'transparent', color: hecho ? 'var(--text-on-lime)' : 'var(--ab-navy)' }}>
            {hecho ? 'Copiado' : 'Copiar'}
        </button>
    );
}

function Esperando() {
    return (
        <div role="status" className="mt-5 flex items-center justify-center gap-2 text-xs" style={{ color: 'var(--text-secondary)' }}>
            <motion.span animate={{ opacity: [1, 0.3, 1] }} transition={{ repeat: Infinity, duration: 1.6 }}
                className="h-2 w-2 shrink-0 rounded-full" style={{ background: 'var(--ab-lime)' }} />
            Esperando tu pago. Se confirma solo: puedes cerrar esta página y te avisamos por correo.
        </div>
    );
}

function Desplegable({ titulo, children }) {
    return (
        <details className="group border-t" style={{ borderColor: 'var(--border-light)' }}>
            <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 py-3 text-sm font-bold [&::-webkit-details-marker]:hidden" style={{ color: 'var(--text-primary)' }}>
                {titulo}
                <ChevronDown className="h-4 w-4 shrink-0 transition-transform group-open:rotate-180" />
            </summary>
            <div className="pb-5 [&>form]:mt-0 [&>form]:border-0 [&>form]:pt-0">{children}</div>
        </details>
    );
}

/* Abre Binance con el pago ya cargado: la app en el celular, su página de pago en la computadora */
function AbrirBinance({ href, className }) {
    return (
        <a href={href} target="_blank" rel="noreferrer"
            className={`h-14 w-full max-w-xs items-center justify-center gap-2.5 rounded-full px-6 text-base font-black transition-transform active:scale-[0.98] ${className}`}
            style={{ background: '#F0B90B', color: '#1E2329' }}>
            <SimboloBinance className="h-6 w-6 shrink-0" />
            Abrir Binance Pay
        </a>
    );
}

/* Binance Pay: el QR primero. Con llave de comercio ya trae el monto; con el QR de la tienda, el monto lo escribe el cliente */
function PagoBinance({ binance, pedido, reporte, onSubmit }) {
    const monto = `${usdt(binance.monto_usdt)} ${binance.moneda}`;
    const comprobante = (
        <SubirComprobante reporte={reporte} onSubmit={onSubmit}
            titulo={binance.detecta ? 'Sube la captura y lo revisamos' : 'Ya pagué: sube la captura'} placeholder="ID de la orden de Binance (opcional)" />
    );
    const binanceId = binance.pay_id && (
        <>
            <div className="flex items-center justify-between gap-3 rounded-xl border px-4 py-3" style={{ borderColor: 'var(--border-light)' }}>
                <div className="min-w-0">
                    <p className="text-[11px] font-bold uppercase tracking-wide" style={{ color: 'var(--text-muted)' }}>Nuestro Binance ID</p>
                    <p className="truncate text-lg font-black tabular-nums" style={{ color: 'var(--text-primary)' }}>{binance.pay_id}</p>
                </div>
                <Copiar texto={binance.pay_id} />
            </div>
            <p className="mt-3 text-sm" style={{ color: 'var(--text-secondary)' }}>
                En tu app de Binance entra a <strong>Pagar → Enviar → Binance ID</strong>, pega el nuestro, revisa que diga <strong>APPLEBOSS</strong> y
                envía exactamente <strong>{monto}</strong>.
            </p>
        </>
    );

    return (
        <div className="overflow-hidden rounded-2xl border" style={{ borderColor: 'var(--border-light)', background: 'var(--surface-white)' }}>
            <div className="px-6 py-5 text-center" style={{ background: 'var(--ab-navy)' }}>
                <p className="text-[11px] font-bold uppercase tracking-widest text-white/70">{binance.monto_puesto ? 'Vas a pagar' : 'Monto exacto a enviar'}</p>
                <motion.p initial={{ scale: 0.9, opacity: 0 }} animate={{ scale: 1, opacity: 1 }}
                    className="mt-1 text-3xl font-black tabular-nums" style={{ color: 'var(--ab-lime)' }}>
                    {monto}
                </motion.p>
                <p className="mt-1 text-xs text-white/70">Equivale a {money(pedido.total)} al dólar paralelo</p>
            </div>

            <div className="px-6 pt-6">
                {binance.qr ? (
                    <div className="pb-6 text-center">
                        {/* En el celular no se puede escanear la propia pantalla: primero el botón */}
                        {binance.enlace && (
                            <div className="mb-6 md:hidden">
                                <AbrirBinance href={binance.enlace} className="inline-flex" />
                                <p className="mt-4 text-sm" style={{ color: 'var(--text-muted)' }}>o escanéalo desde otro celular</p>
                            </div>
                        )}
                        <div className="mx-auto w-fit rounded-xl border bg-white p-5" style={{ borderColor: 'var(--border-light)' }}>
                            <QRCodeSVG value={binance.qr} level="M" title={`QR de Binance Pay para el pedido ${pedido.codigo}`} className="h-56 w-56" />
                        </div>
                        <p className="mt-4 hidden text-base font-black md:block" style={{ color: 'var(--text-primary)' }}>Escanéalo con tu app de Binance</p>
                        {binance.monto_puesto ? (
                            <p className="mt-1 text-sm" style={{ color: 'var(--text-secondary)' }}>El monto ya está puesto: solo confirma.</p>
                        ) : (
                            <div className="mt-1 flex flex-wrap items-center justify-center gap-x-3 gap-y-2 text-sm" style={{ color: 'var(--text-secondary)' }}>
                                <span>Elige {binance.moneda} y escribe el monto exacto: <strong className="tabular-nums" style={{ color: 'var(--text-primary)' }}>{monto}</strong></span>
                                <Copiar texto={Number(binance.monto_usdt).toFixed(2)} />
                            </div>
                        )}
                        {binance.enlace_web && <AbrirBinance href={binance.enlace_web} className="mt-5 hidden md:inline-flex" />}
                        {binance.detecta && <Esperando />}
                    </div>
                ) : (
                    <div className="pb-6">
                        {binanceId}
                        {binance.detecta && <Esperando />}
                    </div>
                )}

                {binance.qr && binanceId && <Desplegable titulo="¿No puedes escanear? Usa el Binance ID">{binanceId}</Desplegable>}
                {binance.detecta
                    ? <Desplegable titulo="¿Pagaste y no se confirmó en 5 minutos?">{comprobante}</Desplegable>
                    : <div className="pb-6">{comprobante}</div>}
            </div>
        </div>
    );
}

const usdt = (n) => Number(n).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function PagoInterno({ pedido, token, qr, transferencia, binance, metodo }) {
    const { clear } = useStoreCart();
    const [estado, setEstado] = useState(pedido.estado);
    const [confirmado, setConfirmado] = useState(pedido.pago_confirmado);
    const yaLimpio = useRef(false);

    // Después de subir el comprobante, Inertia trae el pedido nuevo: el estado se sincroniza
    useEffect(() => { setEstado(pedido.estado); }, [pedido.estado]);

    // El pedido ya está guardado en el servidor: el carrito del navegador deja de hacer falta
    useEffect(() => {
        if (!yaLimpio.current) { clear(); yaLimpio.current = true; }
    }, [clear]);

    // Preguntamos al servidor hasta que se confirme o se cancele: los QR se confirman solos (rápido); la
    // transferencia, una persona del equipo (más espaciado)
    useEffect(() => {
        if (confirmado || estado === 'cancelado' || metodo === 'efectivo_tienda') return undefined;
        const preguntar = async () => {
            try {
                const r = await fetch(`/pedido/${pedido.codigo}/estado?t=${encodeURIComponent(token)}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!r.ok) return;
                const d = await r.json();
                setEstado(d.estado);
                if (d.pago_confirmado) setConfirmado(true);
            } catch { /* si falla una consulta, se reintenta en la siguiente */ }
        };
        const id = setInterval(preguntar, metodo === 'transferencia' ? 15000 : 5000);
        // Vuelve de la app del banco o de Binance: el celular tuvo la página en pausa, así que se pregunta en el acto
        const alVolver = () => { if (document.visibilityState === 'visible') preguntar(); };
        document.addEventListener('visibilitychange', alVolver);
        return () => { clearInterval(id); document.removeEventListener('visibilitychange', alVolver); };
    }, [confirmado, estado, metodo, pedido.codigo, token]);

    const reporte = useForm({ referencia: '', comprobante: null });
    const enviarComprobante = (e) => {
        e.preventDefault();
        reporte.post(`/pedido/${pedido.codigo}/pago/reportar?t=${encodeURIComponent(token)}`, {
            forceFormData: true, preserveScroll: true,
        });
    };

    const urlSeguimiento = `/seguimiento/${pedido.codigo}?t=${encodeURIComponent(token)}`;

    return (
        <>
            <Head title={`Pago del pedido ${pedido.codigo}`} />
            <StoreContainer className="py-8 md:py-12">
                <div className="mx-auto max-w-2xl">

                    <AnimatePresence mode="wait">
                        {confirmado ? (
                            <motion.div key="ok" initial={{ opacity: 0, scale: 0.94 }} animate={{ opacity: 1, scale: 1 }}
                                className="relative overflow-hidden rounded-2xl border p-8 text-center"
                                style={{ borderColor: 'var(--border-light)', background: 'var(--surface-white)' }}>
                                <Confeti />
                                <motion.div initial={{ scale: 0 }} animate={{ scale: 1 }} transition={{ type: 'spring', stiffness: 200, damping: 12 }}
                                    className="mx-auto mb-4 grid h-16 w-16 place-items-center rounded-full"
                                    style={{ background: 'var(--ab-lime)' }}>
                                    <Check className="h-8 w-8" style={{ color: 'var(--text-on-lime)' }} />
                                </motion.div>
                                {/* Navidad: la escena de agradecimiento solo aparece con el pago ya confirmado (este bloque) */}
                                <Ilustracion nombre="EscenaGracias" className="nv-gracias" />
                                <h1 className="text-2xl font-black" style={{ color: 'var(--text-primary)' }}>¡Pago confirmado!</h1>
                                <p className="mt-2 text-sm" style={{ color: 'var(--text-secondary)' }}>
                                    Tu pedido <strong>{pedido.codigo}</strong> ya está pagado. Ahora puedes ver los datos de tu equipo.
                                </p>
                                <a href={urlSeguimiento}
                                    className="mt-6 inline-flex items-center gap-2 rounded-full px-7 py-3 text-sm font-bold text-white"
                                    style={{ background: 'var(--ab-navy)' }}>
                                    Ver mi pedido <ChevronRight className="h-4 w-4" />
                                </a>
                            </motion.div>
                        ) : estado === 'cancelado' ? (
                            // Vencido o cancelado: no se muestra ninguna forma de pagar algo que ya volvió a la tienda
                            <motion.div key="cancelado" initial={{ opacity: 0, y: 12 }} animate={{ opacity: 1, y: 0 }}
                                className="rounded-2xl border p-8 text-center" style={{ borderColor: 'var(--border-light)', background: 'var(--surface-white)' }}>
                                <h1 className="text-2xl font-black" style={{ color: 'var(--text-primary)' }}>Este pedido ya no está activo</h1>
                                <p className="mt-2 text-sm" style={{ color: 'var(--text-secondary)' }}>
                                    El pedido <strong>{pedido.codigo}</strong> venció o se canceló, y el equipo volvió a la tienda. No lo pagues:
                                    haz un pedido nuevo. Si ya pagaste, escríbenos por WhatsApp con ese código.
                                </p>
                                <a href="/catalogo"
                                    className="mt-6 inline-flex items-center gap-2 rounded-full px-7 py-3 text-sm font-bold text-white"
                                    style={{ background: 'var(--ab-navy)' }}>
                                    Volver al catálogo <ChevronRight className="h-4 w-4" />
                                </a>
                            </motion.div>
                        ) : (
                            <motion.div key="pendiente" initial={{ opacity: 0, y: 12 }} animate={{ opacity: 1, y: 0 }}>
                                <div className="mb-6 text-center">
                                    <p className="text-xs font-bold uppercase tracking-widest" style={{ color: 'var(--text-muted)' }}>Pedido {pedido.codigo}</p>
                                    <h1 className="mt-1 text-2xl font-black md:text-3xl" style={{ color: 'var(--text-primary)' }}>{metodo === 'efectivo_tienda' ? 'Tu pedido está reservado' : 'Completa tu pago'}</h1>
                                    <p className="mt-2 text-sm" style={{ color: 'var(--text-secondary)' }}>
                                        Te guardamos el equipo{estado === 'pendiente_pago' && metodo !== 'efectivo_tienda' && pedido.expira_en
                                            ? ` hasta las ${new Date(pedido.expira_en).toLocaleTimeString('es-BO', { hour: '2-digit', minute: '2-digit' })}; después vuelve a la tienda`
                                            : ''}. Total a pagar:{' '}
                                        <strong className="tabular-nums" style={{ color: 'var(--ab-navy)' }}>{money(pedido.total)}</strong>
                                        {pedido.recargo_factura > 0 && ` (incluye ${money(pedido.recargo_factura)} por la factura)`}
                                        {pedido.vale && `. Ya tiene descontado tu vale de bienvenida de ${money(pedido.vale.descuento)} y te llevas ${pedido.vale.regalo} de regalo.`}
                                    </p>
                                </div>

                                {/* QR del banco. Si el banco no lo dio, abajo se ofrece la transferencia (si la tienda la tiene cargada) */}
                                {metodo === 'qr_baneco' && estado === 'pendiente_pago' && (
                                    <div className="mb-4 rounded-2xl border p-6 text-center" style={{ borderColor: 'var(--border-light)', background: 'var(--surface-white)' }}>
                                        {qr ? (
                                            <>
                                                <motion.img
                                                    src={`data:image/png;base64,${qr}`}
                                                    alt={`QR para pagar el pedido ${pedido.codigo}`}
                                                    initial={{ opacity: 0, rotateY: 40 }} animate={{ opacity: 1, rotateY: 0 }}
                                                    transition={{ type: 'spring', stiffness: 120, damping: 14 }}
                                                    className="mx-auto h-64 w-64 rounded-xl border bg-white object-contain"
                                                    style={{ borderColor: 'var(--border-light)' }}
                                                />
                                                <p className="mt-4 text-sm font-bold" style={{ color: 'var(--text-primary)' }}>
                                                    Escanea el QR con la app de tu banco
                                                </p>
                                                <p className="mx-auto mt-2 max-w-sm text-sm" style={{ color: 'var(--text-secondary)' }}>
                                                    ¿Pagas desde este mismo celular? Guarda el QR o haz una captura, y súbelo en la app de tu banco. El monto ya está puesto.
                                                </p>
                                                <a href={`data:image/png;base64,${qr}`} download={`qr-${pedido.codigo}.png`}
                                                    className="mt-4 inline-flex h-11 items-center rounded-full border px-6 text-sm font-bold"
                                                    style={{ borderColor: 'var(--ab-navy)', color: 'var(--ab-navy)' }}>
                                                    Guardar el QR
                                                </a>
                                                <Esperando />
                                            </>
                                        ) : (
                                            <>
                                                <p className="text-sm" style={{ color: 'var(--text-secondary)' }}>
                                                    El banco no nos dio el QR en este momento. Vuelve a intentarlo o escríbenos por WhatsApp y lo resolvemos.
                                                </p>
                                                <button type="button" onClick={() => window.location.reload()}
                                                    className="mt-4 inline-flex h-11 items-center rounded-full px-6 text-sm font-bold text-white"
                                                    style={{ background: 'var(--ab-navy)' }}>
                                                    Intentar de nuevo
                                                </button>
                                            </>
                                        )}
                                    </div>
                                )}

                                {/* Transferencia bancaria */}
                                {(metodo === 'transferencia' || (metodo === 'qr_baneco' && !qr && estado === 'pendiente_pago')) && transferencia && (
                                    <div className="rounded-2xl border p-6" style={{ borderColor: 'var(--border-light)', background: 'var(--surface-white)' }}>
                                        <h2 className="mb-3 text-sm font-black uppercase tracking-wide" style={{ color: 'var(--text-primary)' }}>Transfiere a esta cuenta</h2>
                                        <dl className="space-y-2 text-sm">
                                            {[['Banco', transferencia.banco], ['Titular', transferencia.titular], ['Cuenta', transferencia.cuenta], ['CI/NIT', transferencia.documento]]
                                                .filter(([, v]) => v)
                                                .map(([k, v]) => (
                                                    <div key={k} className="flex justify-between gap-4">
                                                        <dt style={{ color: 'var(--text-secondary)' }}>{k}</dt>
                                                        <dd className="font-bold" style={{ color: 'var(--text-primary)' }}>{v}</dd>
                                                    </div>
                                                ))}
                                            <div className="flex justify-between gap-4 border-t pt-2" style={{ borderColor: 'var(--border-light)' }}>
                                                <dt className="font-black" style={{ color: 'var(--text-primary)' }}>Monto exacto</dt>
                                                <dd className="font-black tabular-nums" style={{ color: 'var(--ab-navy)' }}>{money(pedido.total)}</dd>
                                            </div>
                                        </dl>

                                        <SubirComprobante reporte={reporte} onSubmit={enviarComprobante}
                                            titulo="Ya transferí: sube tu comprobante" placeholder="N.° de transacción (opcional)" />
                                    </div>
                                )}

                                {metodo === 'binance_pay' && (binance ? (
                                    <PagoBinance binance={binance} pedido={pedido} reporte={reporte} onSubmit={enviarComprobante} />
                                ) : (
                                    <div className="rounded-2xl border p-6 text-center" style={{ borderColor: 'var(--border-light)', background: 'var(--surface-white)' }}>
                                        <p className="text-sm" style={{ color: 'var(--text-secondary)' }}>
                                            No pudimos preparar el pago con Binance en este momento. Escríbenos por WhatsApp y lo resolvemos.
                                        </p>
                                    </div>
                                ))}

                                {/* Pago al retirar */}
                                {metodo === 'efectivo_tienda' && (
                                    <div className="rounded-2xl border p-6 text-center" style={{ borderColor: 'var(--border-light)', background: 'var(--surface-white)' }}>
                                        <p className="text-sm" style={{ color: 'var(--text-secondary)' }}>
                                            Tu equipo queda apartado. Pagas cuando lo retiras en la tienda y ahí mismo te entregamos
                                            los datos de tu equipo y tu boleta.
                                        </p>
                                    </div>
                                )}

                                {estado === 'pago_en_revision' && (
                                    <div className="mt-4 rounded-xl border px-4 py-3 text-sm"
                                        style={{ borderColor: '#fde68a', background: '#fffbeb', color: '#92400e' }}>
                                        Recibimos tu comprobante. Lo estamos verificando y te confirmamos en breve.
                                    </div>
                                )}

                                <div className="mt-6 text-center">
                                    <a href={urlSeguimiento} className="text-sm font-bold underline" style={{ color: 'var(--ab-navy)' }}>
                                        Guardar el enlace de seguimiento de mi pedido
                                    </a>
                                </div>
                            </motion.div>
                        )}
                    </AnimatePresence>
                </div>
            </StoreContainer>
        </>
    );
}

/**
 * Mismo motivo que en Checkout: el contexto del carrito lo provee StoreLayout, así que
 * este componente tiene que quedar por debajo de él para poder leerlo con `useStoreCart()`.
 */
export default function Pago(props) {
    return (
        <StoreLayout>
            <PagoInterno {...props} />
        </StoreLayout>
    );
}
