import { useState } from 'react';
import { MapPin } from '@/Components/Store/Icons';

/* Pin de la tienda, el mismo en el mapa de Google y en el de respaldo. La punta está en (17, 43). */
export const PIN = '<svg width="34" height="44" viewBox="0 0 34 44" xmlns="http://www.w3.org/2000/svg"><path d="M17 43s15-14.6 15-26A15 15 0 0 0 2 17c0 11.4 15 26 15 26z" fill="#011446"/><circle cx="17" cy="17" r="6.5" fill="#C6CB36"/></svg>';

export const PLAZA_14_DE_SEPTIEMBRE = { lat: -17.3935, lng: -66.157 };

/* Lo que comparten los dos mapas: el botón «Usar mi ubicación», la ayuda y los avisos. */
export default function MarcoMapa({ marcado, onUbicacion, error, ayuda, children }) {
    const [ubicando, setUbicando] = useState(false);
    const [aviso, setAviso] = useState(null);

    const ubicar = () => {
        if (!navigator.geolocation) {
            setAviso('Tu navegador no comparte la ubicación. Marca el punto tocando el mapa.');
            return;
        }
        setUbicando(true);
        setAviso(null);
        navigator.geolocation.getCurrentPosition(
            ({ coords }) => {
                setUbicando(false);
                onUbicacion({ lat: coords.latitude, lng: coords.longitude });
                // Una computadora sin GPS se ubica por la red y puede errar por cuadras: mejor decirlo
                if (coords.accuracy > 60) {
                    setAviso(`Tu equipo dio una ubicación aproximada (unos ${Math.round(coords.accuracy)} m). Arrastra el pin hasta tu puerta.`);
                }
            },
            (e) => {
                setUbicando(false);
                setAviso(e.code === 1
                    ? 'El navegador tiene bloqueada tu ubicación. Permítela o marca el punto tocando el mapa.'
                    : 'No pudimos obtener tu ubicación. Marca el punto tocando el mapa.');
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
        );
    };

    return (
        <div>
            <button type="button" onClick={ubicar} disabled={ubicando}
                className="mb-3 inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl px-5 text-sm font-bold text-white transition-opacity hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:opacity-60 sm:w-auto"
                style={{ background: 'var(--ab-navy)' }}>
                <MapPin className="h-4 w-4" />
                {ubicando ? 'Buscando tu ubicación…' : 'Usar mi ubicación actual'}
            </button>

            {children}

            <p className="mt-2 text-xs" style={{ color: marcado ? 'var(--ab-navy)' : 'var(--text-muted)' }}>
                {marcado
                    ? 'Punto marcado. Si no es exacto, arrastra el pin hasta tu puerta.'
                    : ayuda}
            </p>
            {aviso && <p role="status" className="mt-1 text-xs font-semibold" style={{ color: '#b45309' }}>{aviso}</p>}
            {error && <p data-error className="mt-1 text-xs font-semibold" style={{ color: '#dc2626' }}>{error}</p>}
        </div>
    );
}
