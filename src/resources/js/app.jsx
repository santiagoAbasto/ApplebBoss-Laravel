import './polyfills';
import '../css/app-vite.css';
import '../css/navidad.css';
import '../css/aniversario.css';
import '../css/ano-nuevo.css';
import '../css/movimiento.css';
import { iniciarTemporada } from './temporada';
import { route } from 'ziggy-js';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

const appName = import.meta.env.VITE_APP_NAME || 'Apple Boss';

createInertiaApp({
    // Las páginas públicas ya traen el título completo desde SEO por página; solo se agrega la marca si falta.
    title: (title) => (!title ? appName : title.includes(appName) ? title : `${title} - ${appName}`),
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.jsx`,
            import.meta.glob('./Pages/**/*.jsx'),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        // Campaña de temporada: deja en <html> lo mismo que escribió el servidor y lo actualiza al navegar
        iniciarTemporada(props.initialPage);

        root.render(<App {...props} />);

        // El servidor imprime la página en HTML simple para quien no ejecuta JavaScript; acá ya no hace falta
        document.getElementById('lectura')?.remove();
    },
    progress: {
        color: '#0f3d2e',
        delay: 150,
    },
});
