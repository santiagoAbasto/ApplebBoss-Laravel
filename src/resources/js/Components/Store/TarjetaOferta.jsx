import { useState } from 'react';
import { Check, Copy, Gift, MessageCircle, Sparkles } from 'lucide-react';

// Una oferta de «Mi cuenta». La usa también el panel para mostrar cómo queda antes de publicarla (vista: true).

const hasta = (fecha) => (fecha
    ? new Date(`${fecha}T12:00:00`).toLocaleDateString('es-BO', { day: 'numeric', month: 'long', timeZone: 'America/La_Paz' })
    : null);

/** A dónde lleva el botón: el enlace que cargó la tienda o, sin enlace, un WhatsApp que ya dice qué oferta quiere. */
export function destinoDeOferta(promo, whatsappNumero) {
    if (promo.enlace) return promo.enlace;
    if (!whatsappNumero) return null;
    const texto = `Hola, quiero la oferta «${promo.titulo}»${promo.codigo ? ` (código ${promo.codigo})` : ''} que vi en mi cuenta de la web.`;
    return `https://wa.me/${whatsappNumero}?text=${encodeURIComponent(texto)}`;
}

export default function TarjetaOferta({ promo, whatsappNumero, vista = false }) {
    const [copiado, setCopiado] = useState(false);
    const destino = destinoDeOferta(promo, whatsappNumero);
    const externo = destino && !destino.startsWith('/');
    const etiqueta = promo.boton?.trim() || (promo.enlace ? 'Ver la oferta' : 'La quiero');
    const cierre = hasta(promo.vence_en);

    const copiar = () => {
        if (vista || !navigator.clipboard) return;
        navigator.clipboard.writeText(promo.codigo).then(() => {
            setCopiado(true);
            setTimeout(() => setCopiado(false), 2000);
        });
    };

    const claseBoton = 'inline-flex h-11 items-center justify-center gap-2 rounded-full px-6 text-sm font-black transition-transform hover:scale-[1.02]';
    const estiloBoton = { background: 'var(--ab-lime)', color: 'var(--text-on-lime)' };
    const IconoBoton = promo.enlace ? Sparkles : MessageCircle;

    return (
        <article className="relative flex h-full flex-col overflow-hidden rounded-3xl p-6 text-white"
            style={{ background: 'linear-gradient(135deg, #011446 0%, #1c2a6b 100%)' }}>
            <Gift aria-hidden className="pointer-events-none absolute -right-4 -top-4 h-28 w-28 opacity-[0.08]" />

            <span className="inline-flex w-fit items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-black uppercase tracking-wide"
                style={{ background: 'rgba(198,203,54,0.18)', color: 'var(--ab-lime)' }}>
                <Gift className="h-3.5 w-3.5" /> {promo.solo_nuevos ? 'Regalo de bienvenida' : 'Solo para clientes'}
            </span>

            <h3 className="mt-4 text-xl font-black leading-tight">{promo.titulo || 'Título de la oferta'}</h3>
            {promo.descripcion && <p className="mt-2 text-sm leading-relaxed text-white/80">{promo.descripcion}</p>}

            {promo.codigo && (
                <button type="button" onClick={copiar} title="Copiar el código"
                    className="mt-4 inline-flex w-fit items-center gap-2 rounded-xl border border-dashed border-white/40 px-3.5 py-2 font-mono text-sm font-bold tracking-wider transition-colors hover:bg-white/10">
                    {promo.codigo}
                    {copiado ? <Check className="h-4 w-4" style={{ color: 'var(--ab-lime)' }} /> : <Copy className="h-4 w-4 opacity-70" />}
                    <span className="sr-only">{copiado ? 'Código copiado' : 'Copiar el código'}</span>
                </button>
            )}

            <div className="mt-auto flex flex-wrap items-center justify-between gap-3 pt-5">
                <p className="text-xs text-white/60">{cierre ? `Válida hasta el ${cierre}` : 'Por tiempo limitado'}</p>
                {destino && (vista ? (
                    <span className={claseBoton} style={estiloBoton}><IconoBoton className="h-4 w-4" /> {etiqueta}</span>
                ) : (
                    <a href={destino} className={claseBoton} style={estiloBoton}
                        {...(externo ? { target: '_blank', rel: 'noopener noreferrer' } : {})}>
                        <IconoBoton className="h-4 w-4" /> {etiqueta}
                    </a>
                ))}
            </div>
        </article>
    );
}
