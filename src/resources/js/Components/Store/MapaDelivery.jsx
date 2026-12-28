import { useEffect, useRef } from 'react';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import MarcoMapa, { PIN, PLAZA_14_DE_SEPTIEMBRE } from '@/Components/Store/MarcoMapa';

/*
 * Mapa de respaldo para marcar dónde entrega el delivery, con OpenStreetMap: sin clave ni cobro por uso.
 * Es el que se ve si la tienda no tiene clave de Google Maps o si Google no responde (ver MapaGoogle.jsx).
 */

// Pin propio: el ícono por defecto de Leaflet busca imágenes que el bundler no copia
const ICONO = L.divIcon({ className: '', html: PIN, iconSize: [34, 44], iconAnchor: [17, 43] });

export default function MapaDelivery({ lat, lng, onChange, error }) {
    const nodo = useRef(null);
    const mapa = useRef(null);
    const pin = useRef(null);
    const alCambiar = useRef(onChange);
    alCambiar.current = onChange;

    const poner = (punto) => {
        if (!mapa.current) return;
        if (!pin.current) {
            pin.current = L.marker(punto, { icon: ICONO, draggable: true, keyboard: false }).addTo(mapa.current);
            pin.current.on('dragend', () => {
                const q = pin.current.getLatLng();
                alCambiar.current(q.lat, q.lng);
            });
        } else {
            pin.current.setLatLng(punto);
        }
        alCambiar.current(punto.lat, punto.lng);
    };

    useEffect(() => {
        const hayPunto = lat != null && lng != null;
        const m = L.map(nodo.current, {
            center: hayPunto ? [lat, lng] : PLAZA_14_DE_SEPTIEMBRE,
            zoom: hayPunto ? 17 : 13,
            scrollWheelZoom: false,
        });
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '© OpenStreetMap',
        }).addTo(m);
        m.on('click', (e) => poner(e.latlng));
        mapa.current = m;
        if (hayPunto) poner(L.latLng(lat, lng));

        return () => { m.remove(); mapa.current = null; pin.current = null; };
    }, []);

    return (
        <MarcoMapa marcado={lat != null} error={error}
            onUbicacion={(p) => { mapa.current?.setView(p, 17); poner(L.latLng(p.lat, p.lng)); }}
            ayuda="Toca el mapa donde entregamos. Puedes arrastrar el pin para ajustarlo.">
            {/* `isolate`: Leaflet usa z-index de 400 en adelante y taparía el encabezado de la tienda */}
            <div ref={nodo} className="relative isolate h-64 w-full overflow-hidden rounded-xl border sm:h-72"
                style={{ borderColor: error ? '#dc2626' : 'var(--border-light)' }}
                role="application" aria-label="Mapa para marcar el punto de entrega" />
        </MarcoMapa>
    );
}
