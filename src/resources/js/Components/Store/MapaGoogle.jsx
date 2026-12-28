import { lazy, useEffect, useRef, useState } from 'react';
import { APILoadingStatus, APIProvider, AdvancedMarker, Map, useApiLoadingStatus, useMap, useMapsLibrary } from '@vis.gl/react-google-maps';
import MarcoMapa, { PIN, PLAZA_14_DE_SEPTIEMBRE } from '@/Components/Store/MarcoMapa';
import { direccionDesde } from '@/Components/Store/direccion';

/*
 * Mapa de Google para el delivery: buscador de direcciones, ubicación del cliente y pin que se arrastra.
 * Con cada punto se piden la zona, el barrio y la calle, y Checkout.jsx llena los campos.
 */

const MapaDelivery = lazy(() => import('@/Components/Store/MapaDelivery'));

function Buscador({ area, onPunto }) {
    const caja = useRef(null);
    const places = useMapsLibrary('places');
    const elegir = useRef(onPunto);
    elegir.current = onPunto;

    useEffect(() => {
        if (!places) return undefined;
        const el = new places.PlaceAutocompleteElement({
            includedRegionCodes: ['bo'],
            locationRestriction: area,
            placeholder: 'Busca tu dirección',
        });
        Object.assign(el.style, { colorScheme: 'light', width: '100%', border: '1px solid var(--border-light)', borderRadius: '12px' });
        el.addEventListener('gmp-select', async ({ placePrediction }) => {
            try {
                const lugar = placePrediction.toPlace();
                await lugar.fetchFields({ fields: ['location'] });
                if (lugar.location) elegir.current(lugar.location.toJSON());
            } catch { /* sin respuesta de Google: queda el mapa para marcar el punto */ }
        });
        // Si el buscador no está habilitado en la cuenta, se quita: el mapa sigue sirviendo
        el.addEventListener('gmp-error', () => el.remove());
        caja.current.append(el);

        return () => el.remove();
    }, [places]);

    return <div ref={caja} className="mb-3 empty:hidden" />;
}

function Contenido({ mapaId, area, lat, lng, onChange, onDireccion, error }) {
    const estado = useApiLoadingStatus();
    const mapa = useMap();
    const turno = useRef(0);

    if (estado === APILoadingStatus.FAILED) {
        return <MapaDelivery lat={lat} lng={lng} onChange={onChange} error={error} />;
    }

    const poner = async (punto) => {
        onChange(punto.lat, punto.lng);
        const este = ++turno.current;
        try {
            const { Geocoder } = await window.google.maps.importLibrary('geocoding');
            const { results } = await new Geocoder().geocode({ location: punto });
            // Si mientras tanto movió el pin, esta respuesta ya es de otro lugar
            if (este === turno.current) onDireccion(direccionDesde(results));
        } catch { /* Google no conoce ese punto: el cliente escribe la dirección */ }
    };
    const irA = (punto) => {
        mapa?.setCenter(punto);
        mapa?.setZoom(18);
        poner(punto);
    };

    const punto = lat != null && lng != null ? { lat, lng } : null;
    const fuera = punto && (lat > area.north || lat < area.south || lng > area.east || lng < area.west);

    return (
        <MarcoMapa marcado={punto != null} onUbicacion={irA}
            error={error ?? (fuera ? 'Ese punto queda fuera del área de delivery en Cochabamba. Para otra ciudad, elige «Envío al interior».' : null)}
            ayuda="Usa tu ubicación, busca tu dirección o toca el mapa: llenamos la zona y la calle por ti.">
            <Buscador area={area} onPunto={irA} />
            <div className="relative isolate h-72 w-full overflow-hidden rounded-xl border sm:h-80"
                style={{ borderColor: error || fuera ? '#dc2626' : 'var(--border-light)' }}
                role="application" aria-label="Mapa para marcar el punto de entrega">
                <Map mapId={mapaId} defaultCenter={punto ?? PLAZA_14_DE_SEPTIEMBRE} defaultZoom={punto ? 18 : 14}
                    gestureHandling="greedy" scrollwheel={false} disableDefaultUI zoomControl clickableIcons={false}
                    internalUsageAttributionIds={['gmp_git_agentskills_v1']}
                    onClick={(e) => e.detail.latLng && poner(e.detail.latLng)}>
                    {punto && (
                        <AdvancedMarker position={punto} draggable title="Punto de entrega" onDragEnd={(e) => poner(e.latLng.toJSON())}>
                            <span className="block" dangerouslySetInnerHTML={{ __html: PIN }} />
                        </AdvancedMarker>
                    )}
                </Map>
            </div>
        </MarcoMapa>
    );
}

// Google avisa una sola vez por página que rechazó la clave (sitio no permitido, sin facturación o clave mala)
let rechazada = false;

export default function MapaGoogle({ clave, ...resto }) {
    const [sinGoogle, setSinGoogle] = useState(rechazada);
    useEffect(() => {
        window.gm_authFailure = () => { rechazada = true; setSinGoogle(true); };
        return () => { window.gm_authFailure = () => { rechazada = true; }; };
    }, []);

    if (sinGoogle) return <MapaDelivery {...resto} />;

    return (
        <APIProvider apiKey={clave} language="es" region="BO">
            <Contenido {...resto} />
        </APIProvider>
    );
}
