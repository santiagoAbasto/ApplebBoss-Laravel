import { Head, Link, usePage } from '@inertiajs/react';
import { route } from 'ziggy-js';
import { Gift, LogOut, MailWarning, Package, Repeat, Search, ShoppingBag, Smartphone, Sparkles, Star, Wrench } from 'lucide-react';
import StoreLayout, { StoreContainer, money } from '@/Layouts/StoreLayout';
import TarjetaOferta from '@/Components/Store/TarjetaOferta';

// Lo que la web le resuelve sin escribirle a nadie: así se acostumbra a comprar y consultar por acá.
const ATAJOS = [
    { href: '/catalogo', icon: Smartphone, titulo: 'Ver el catálogo', texto: 'Precios al día y stock real' },
    { href: '/seminuevos', icon: Sparkles, titulo: 'Seminuevos', texto: 'Revisados y con garantía' },
    { href: '/trade-in', icon: Repeat, titulo: 'Cotiza tu equipo', texto: 'Déjalo como parte de pago' },
    { href: '/servicio-tecnico', icon: Wrench, titulo: 'Servicio técnico', texto: 'Pide tu diagnóstico' },
    { href: '/seguimiento', icon: Search, titulo: 'Seguir un pedido', texto: 'Con el código de tu compra' },
];

const TONO = {
    pendiente_pago:   { fondo: '#fef3c7', texto: '#92400e' },
    pago_en_revision: { fondo: '#ede9fe', texto: '#5b21b6' },
    pagado:           { fondo: '#d1fae5', texto: '#065f46' },
    preparando:       { fondo: '#dbeafe', texto: '#1e40af' },
    enviado:          { fondo: '#e0e7ff', texto: '#3730a3' },
    entregado:        { fondo: '#f1f5f9', texto: '#334155' },
    cancelado:        { fondo: '#ffe4e6', texto: '#9f1239' },
};

const fecha = (iso) => (iso
    ? new Date(iso).toLocaleDateString('es-BO', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'America/La_Paz' })
    : '');

function MiCuenta({ pedidos, perfil, promos = [] }) {
    const filas = pedidos?.data ?? [];
    const { tienda } = usePage().props;

    return (
        <>
            <Head title="Mi cuenta" />
            <StoreContainer className="py-8 md:py-12">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <h1 className="text-2xl font-black md:text-3xl" style={{ color: 'var(--text-primary)' }}>
                            Hola, {perfil.nombre.split(' ')[0]}
                        </h1>
                        <p className="mt-1.5 truncate text-sm" style={{ color: 'var(--text-secondary)' }}>{perfil.email}</p>
                    </div>
                    {/* Cierra solo la sesión de la tienda: la del panel, si la hay, sigue abierta */}
                    <Link href={route('cuenta.salir')} method="post" as="button"
                        className="inline-flex h-10 shrink-0 items-center gap-2 rounded-full border px-4 text-sm font-semibold transition-colors hover:bg-black/[0.04]"
                        style={{ color: 'var(--text-primary)', borderColor: 'var(--border-light)' }}>
                        <LogOut className="h-4 w-4" /> Cerrar sesión
                    </Link>
                </div>

                {!perfil.verificado && (
                    <p className="mt-5 flex items-start gap-2.5 rounded-xl bg-amber-50 p-4 text-sm text-amber-900">
                        <MailWarning className="mt-0.5 h-5 w-5 shrink-0" />
                        Te mandamos un correo para confirmar tu dirección. Confírmala para no perderte los avisos de tus pedidos.
                    </p>
                )}

                {promos.length > 0 && (
                    <section className="mt-9" aria-labelledby="ofertas">
                        <h2 id="ofertas" className="mb-4 flex items-center gap-2 text-lg font-black" style={{ color: 'var(--text-primary)' }}>
                            <Gift className="h-5 w-5" style={{ color: 'var(--ab-navy)' }} /> Ofertas para ti
                        </h2>
                        <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                            {promos.map((p) => <TarjetaOferta key={p.id} promo={p} whatsappNumero={tienda?.whatsapp_numero} />)}
                        </div>
                    </section>
                )}

                <section className="mt-9" aria-labelledby="atajos">
                    <h2 id="atajos" className="mb-4 text-lg font-black" style={{ color: 'var(--text-primary)' }}>Todo desde la web</h2>
                    <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
                        {ATAJOS.map(({ href, icon: Icono, titulo, texto }) => (
                            <Link key={href} href={href} className="group rounded-2xl border p-4 transition-shadow hover:shadow-md"
                                style={{ borderColor: 'var(--border-light)' }}>
                                <span className="inline-flex h-10 w-10 items-center justify-center rounded-xl" style={{ background: 'rgba(1,20,70,0.07)' }}>
                                    <Icono className="h-5 w-5" style={{ color: 'var(--ab-navy)' }} />
                                </span>
                                <p className="mt-3 text-sm font-black" style={{ color: 'var(--text-primary)' }}>{titulo}</p>
                                <p className="mt-0.5 text-xs" style={{ color: 'var(--text-muted)' }}>{texto}</p>
                            </Link>
                        ))}
                    </div>
                </section>

                <h2 className="mt-9 mb-4 text-lg font-black" style={{ color: 'var(--text-primary)' }}>Mis pedidos</h2>

                {filas.length === 0 ? (
                    <div className="rounded-2xl border px-6 py-14 text-center" style={{ borderColor: 'var(--border-light)' }}>
                        <ShoppingBag className="mx-auto mb-4 h-11 w-11" style={{ color: 'var(--text-muted)' }} />
                        <p className="font-bold" style={{ color: 'var(--text-primary)' }}>Todavía no hiciste ningún pedido</p>
                        <Link href="/catalogo" className="mt-5 inline-block rounded-full px-7 py-3 text-sm font-bold text-white"
                            style={{ background: 'var(--ab-navy)' }}>
                            Ver el catálogo
                        </Link>
                    </div>
                ) : (
                    <ul className="flex flex-col gap-3">
                        {filas.map((p) => {
                            const tono = TONO[p.estado] ?? TONO.entregado;
                            return (
                                <li key={p.codigo}>
                                    {/* Enlace común: la página del pedido se abre de cero, sin las herramientas de medición */}
                                    <a
                                        href={route('seguimiento.ver', { codigo: p.codigo, t: p.token }) + (p.por_calificar ? '#opinar' : '')}
                                        className="flex flex-wrap items-center justify-between gap-4 rounded-2xl border p-5 transition-shadow hover:shadow-md"
                                        style={{ borderColor: 'var(--border-light)' }}
                                    >
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2.5">
                                                <span className="font-black" style={{ color: 'var(--ab-navy)' }}>{p.codigo}</span>
                                                <span className="rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                                                    style={{ background: tono.fondo, color: tono.texto }}>
                                                    {p.etiqueta}
                                                </span>
                                            </div>
                                            <p className="mt-1.5 truncate text-sm" style={{ color: 'var(--text-secondary)' }}>
                                                {p.articulos.join(' · ')}
                                            </p>
                                            <p className="mt-0.5 text-xs" style={{ color: 'var(--text-muted)' }}>{fecha(p.creado_en)}</p>
                                        </div>
                                        <div className="text-right">
                                            <p className="font-black tabular-nums" style={{ color: 'var(--text-primary)' }}>{money(p.total)}</p>
                                            {p.por_calificar ? (
                                                // Ya lo recibió: lo invitamos a calificar el producto, la entrega y la atención
                                                <span className="mt-1.5 inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-black"
                                                    style={{ background: 'var(--ab-lime)', color: 'var(--text-on-lime)' }}>
                                                    <Star className="h-3.5 w-3.5" /> Califica tu compra
                                                </span>
                                            ) : (
                                                <span className="mt-0.5 inline-flex items-center gap-1 text-xs font-bold" style={{ color: 'var(--ab-navy)' }}>
                                                    <Package className="h-3.5 w-3.5" /> Ver seguimiento
                                                </span>
                                            )}
                                        </div>
                                    </a>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </StoreContainer>
        </>
    );
}

export default function Index(props) {
    return <StoreLayout><MiCuenta {...props} /></StoreLayout>;
}
