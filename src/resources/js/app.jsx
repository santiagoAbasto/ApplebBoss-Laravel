import './polyfills';
import '../css/app-vite.css';
import '../css/navidad.css';
import '../css/aniversario.css';
import '../css/ano-nuevo.css';
import { iniciarTemporada } from './temporada';
import { route } from 'ziggy-js';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

const appName = import.meta.env.VITE_APP_NAME || 'Apple Boss';

// Cada marco se descarga aparte y solo cuando hace falta: quien compra no baja el código del panel
const TIENDA_FUERA_DE_STORE = ['Auth/ForgotPassword', 'Auth/ResetPassword', 'Errores/Tienda'];
const MARCOS = [
    [(n) => n.startsWith('Store/') || TIENDA_FUERA_DE_STORE.includes(n), () => import('./Layouts/StoreLayout').then((m) => m.MarcoTienda)],
    [(n) => n.startsWith('Admin/'), () => import('./Layouts/AdminLayout').then((m) => m.MarcoAdmin)],
    [(n) => n.startsWith('Vendedor/'), () => import('./Layouts/VendedorLayout').then((m) => m.MarcoVendedor)],
];

createInertiaApp({
    // Las páginas públicas ya traen el título completo desde SEO por página; solo se agrega la marca si falta.
    title: (title) => (!title ? appName : title.includes(appName) ? title : `${title} - ${appName}`),
    // Diseño persistente: la tienda, el panel y el panel del vendedor montan su marco (encabezado, menú, carrito, adornos)
    // una sola vez y al navegar solo cambia el contenido. Sin esto todo se volvía a armar en cada página y parpadeaba.
    resolve: async (name) => {
        const pagina = await resolvePageComponent(`./Pages/${name}.jsx`, import.meta.glob('./Pages/**/*.jsx'));
        const marco = MARCOS.find(([es]) => es(name))?.[1];
        if (marco && !pagina.default.layout) pagina.default.layout = await marco();
        return pagina;
    },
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
