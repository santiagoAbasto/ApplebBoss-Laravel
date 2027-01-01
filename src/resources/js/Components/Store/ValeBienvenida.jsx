import { usePage } from '@inertiajs/react';
import { TagIcon } from '@/Components/Store/Icons';

// El vale de bienvenida (App\Support\ValeBienvenida): Bs 200 menos en un celular o un iPad, una vez por persona.
// El servidor decide a quién le toca (prop `valeBienvenida`) y qué producto califica (`product.vale`); acá solo se muestra.

const bs = (v) => new Intl.NumberFormat('es-BO', { style: 'currency', currency: 'BOB', maximumFractionDigits: 0 }).format(v);

/** El vale que le toca a quien mira, o null (apagado, del equipo o ya lo usó). */
export const useVale = () => usePage().props.valeBienvenida ?? null;

/** El precio de contado menos el vale. Null si el producto no califica o no le toca. Nunca sobre el precio a crédito. */
export const precioConVale = (product, vale) =>
    (vale && product?.vale ? Math.max(0, Number(product.promo_price ?? product.price ?? 0) - vale.monto) : null);

/** Lo que se agrega al mensaje de WhatsApp de la ficha: el código personal, si tiene cuenta. */
export const textoWhatsappVale = (product, vale) =>
    (vale?.codigo && product?.vale ? ` Tengo mi vale de bienvenida ${vale.codigo}.` : '');

/** Debajo del precio de la tarjeta: «Bs X con tu vale de bienvenida». */
export function PrecioConVale({ product, className = '' }) {
    const precio = precioConVale(product, useVale());
    if (precio === null) return null;

    return (
        <p className={`flex items-start gap-1 text-[11px] font-bold leading-tight tabular-nums ${className}`} style={{ color: '#15803d' }}>
            <TagIcon className="mt-px h-3 w-3 shrink-0" />
            <span className="min-w-0">{bs(precio)} con tu vale de bienvenida</span>
        </p>
    );
}

/** En la ficha: el precio con el vale y cómo usarlo, en la web o por WhatsApp, con el regalo. */
export function GuiaVale({ product }) {
    const vale = useVale();
    const precio = precioConVale(product, vale);
    if (precio === null || !product.available) return null;

    return (
        <div className="mt-4 rounded-2xl border p-4" style={{ borderColor: 'rgba(21,128,61,0.25)', background: 'rgba(21,128,61,0.06)' }}>
            <p className="flex items-center gap-2 text-[15px] font-black tabular-nums" style={{ color: '#166534' }}>
                <TagIcon className="h-4 w-4 shrink-0" />
                {bs(precio)} con tu vale de bienvenida
            </p>
            <p className="mt-1.5 text-[13px] leading-5" style={{ color: 'var(--text-secondary)' }}>
                {vale.conCuenta ? (
                    <>Tu código es <strong className="tracking-wide" style={{ color: 'var(--text-primary)' }}>{vale.codigo}</strong>. Se aplica solo al pagar aquí en la web; si prefieres WhatsApp, dinos tu código.</>
                ) : (
                    <><a href="/crear-cuenta" className="font-bold underline underline-offset-2" style={{ color: 'var(--ab-navy)' }}>Crea tu cuenta gratis</a> y recibe tu vale de {bs(vale.monto)}: se aplica solo al pagar aquí en la web, o dinos tu código por WhatsApp.</>
                )}
                {' '}Te llevas {vale.regalo} de regalo. Una vez por persona.
            </p>
        </div>
    );
}
