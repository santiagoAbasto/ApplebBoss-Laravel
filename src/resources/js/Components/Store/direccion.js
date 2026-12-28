/*
 * De lo que responde Google para un punto a los campos del checkout. Lo que Google no sabe queda vacío:
 * el cliente lo escribe, nunca se inventa.
 */
export function direccionDesde(resultados = []) {
    const buscar = (...tipos) => {
        for (const tipo of tipos) {
            for (const r of resultados) {
                const c = r.address_components?.find((x) => x.types.includes(tipo));
                if (c) return c.long_name;
            }
        }
        return '';
    };

    const barrio = buscar('neighborhood', 'sublocality_level_2');
    const ciudad = buscar('locality');
    // «Cochabamba» como zona no le dice nada al repartidor; «Tiquipaya» o «Quillacollo», sí
    const zona = buscar('sublocality_level_1', 'sublocality') || barrio || (/^cochabamba$/i.test(ciudad) ? '' : ciudad);

    const conCalle = resultados.find((r) => r.address_components?.some((c) => c.types.includes('route') && !/unnamed|sin nombre/i.test(c.long_name)));
    const parte = (tipo) => conCalle?.address_components.find((c) => c.types.includes(tipo))?.long_name ?? '';
    // El número solo si es el de esa puerta: el que Google calcula entre dos esquinas mandaría al repartidor a otra casa
    const numero = conCalle?.geometry?.location_type === 'ROOFTOP' ? parte('street_number') : '';

    return { zona, barrio, direccion: [parte('route'), numero].filter(Boolean).join(' ') };
}
