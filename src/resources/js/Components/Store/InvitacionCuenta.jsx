import { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Gift, X } from 'lucide-react';

// Invita a quien todavía no tiene cuenta a crearla: en «Mi cuenta» lo esperan las ofertas para clientes.
// No se muestra a un cliente ni al equipo, y quien la cierra no la vuelve a ver en ese navegador.

const CLAVE = 'ab-invitacion-cuenta-cerrada';

export default function InvitacionCuenta({ className = '' }) {
    const { auth, ofertaNueva } = usePage().props;
    const [cerrada, setCerrada] = useState(() => {
        try { return localStorage.getItem(CLAVE) === '1'; } catch { return false; }
    });

    if (auth?.cliente || auth?.user || cerrada) return null;

    const cerrar = () => {
        setCerrada(true);
        try { localStorage.setItem(CLAVE, '1'); } catch { /* sin almacenamiento: solo se oculta en esta visita */ }
    };

    return (
        <section aria-label="Crea tu cuenta" className={`relative overflow-hidden rounded-3xl p-6 text-white sm:p-7 ${className}`}
            style={{ background: 'linear-gradient(135deg, #011446 0%, #1c2a6b 100%)' }}>
            <Gift aria-hidden className="pointer-events-none absolute -right-5 -top-5 h-32 w-32 opacity-[0.08]" />
            <button type="button" onClick={cerrar} aria-label="Ocultar este aviso"
                className="absolute right-3 top-3 grid h-11 w-11 place-items-center rounded-full text-white/60 transition-colors hover:bg-white/10 hover:text-white">
                <X className="h-4 w-4" />
            </button>

            <div className="flex flex-col gap-5 pr-8 md:flex-row md:items-center md:justify-between">
                <div className="min-w-0">
                    <span className="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-black uppercase tracking-wide"
                        style={{ background: 'rgba(198,203,54,0.18)', color: 'var(--ab-lime)' }}>
                        <Gift className="h-3.5 w-3.5" /> Solo para clientes
                    </span>
                    <h2 className="mt-3 text-xl font-black leading-tight sm:text-2xl">
                        {ofertaNueva ? <>Con tu cuenta te espera: «{ofertaNueva}»</> : 'Crea tu cuenta gratis y recibe ofertas solo para clientes'}
                    </h2>
                    <p className="mt-2 max-w-xl text-sm leading-relaxed text-white/80">
                        Descuentos, premios y sorpresas que solo ven nuestros clientes en «Mi cuenta». Entras con Google o con tu correo en segundos.
                    </p>
                </div>
                <div className="flex shrink-0 flex-wrap items-center gap-x-5 gap-y-3">
                    <Link href="/crear-cuenta"
                        className="inline-flex h-12 items-center justify-center rounded-full px-6 text-sm font-black transition-transform hover:scale-[1.02]"
                        style={{ background: 'var(--ab-lime)', color: 'var(--text-on-lime)' }}>
                        Crear mi cuenta gratis
                    </Link>
                    <Link href="/ingresar" className="text-sm font-bold text-white/80 underline-offset-4 hover:text-white hover:underline">
                        Ya tengo cuenta
                    </Link>
                </div>
            </div>
        </section>
    );
}
