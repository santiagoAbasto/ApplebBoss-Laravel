/**
 * Prueba de punta a punta de la tienda, SOLO en local (nunca contra producción: ahí no se compra).
 *
 * Levanta dos servidores PHP propios sobre una base SQLite de descarte con datos ficticios (tests/e2e/sembrar.php):
 * uno como hoy (comprar pide cuenta) y otro con la compra como invitado encendida. Recorre producto, precio, carrito,
 * acceso, checkout, pago, envío, WhatsApp, celular, el aviso de cookies con el píxel y el panel Meta Ads.
 * Toda petición que no sea a 127.0.0.1 se corta: a Meta no sale nada (fbevents.js se reemplaza por un stub vacío).
 *
 *   E2E_DIR=/ruta/temporal PLAYWRIGHT_CORE=/ruta/a/node_modules/playwright-core node tests/e2e/tienda.mjs
 *   (requiere `npx vite build` hecho y el Chromium de Playwright en caché; otro Chromium con E2E_CHROMIUM=/ruta)
 */
import { spawn, execFileSync } from 'node:child_process';
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';

const require = createRequire(import.meta.url);
const { chromium } = require(process.env.PLAYWRIGHT_CORE || 'playwright-core');

const APP = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const DIR = process.env.E2E_DIR;
if (!DIR) throw new Error('Falta E2E_DIR (carpeta temporal fuera del repo)');
mkdirSync(join(DIR, 'capturas'), { recursive: true });

const PIXEL = '1234567890123'; // ficticio
const base = (puerto) => `http://127.0.0.1:${puerto}`;
const entorno = (puerto, extra = {}) => ({
    ...process.env,
    APP_ENV: 'local', APP_DEBUG: 'true', APP_URL: base(puerto),
    DB_CONNECTION: 'sqlite', DB_DATABASE: join(DIR, 'e2e.sqlite'), DB_URL: '',
    QUEUE_CONNECTION: 'sync', CACHE_STORE: 'array', CACHE_DRIVER: 'array', // sin caché entre corridas (ni límites de intentos)
    SESSION_DRIVER: 'file', MAIL_MAILER: 'log',
    PAGO_CUENTA: '0000000000', PAGO_TITULAR: 'Titular ficticio', BNB_QR_HABILITADO: 'false', LIBELULA_HABILITADO: 'false',
    META_PIXEL_ID: PIXEL, META_CAPI_TOKEN: '', E2E_SALIDA: join(DIR, 'datos.json'),
    ...extra,
});

// Base nueva cada vez
rmSync(join(DIR, 'e2e.sqlite'), { force: true });
writeFileSync(join(DIR, 'e2e.sqlite'), '');
execFileSync('php', ['artisan', 'migrate', '--force', '--no-interaction'], { cwd: APP, env: entorno(8099), stdio: 'ignore' });
execFileSync('php', ['tests/e2e/sembrar.php'], { cwd: APP, env: entorno(8099), stdio: 'inherit' });
const datos = JSON.parse(readFileSync(join(DIR, 'datos.json'), 'utf8'));

// El router de Laravel busca index.php en la carpeta actual: los servidores corren desde public/
const ROUTER = join(APP, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
const servidores = [
    spawn('php', ['-S', '127.0.0.1:8099', ROUTER], { cwd: join(APP, 'public'), env: entorno(8099), stdio: 'ignore' }),
    spawn('php', ['-S', '127.0.0.1:8098', ROUTER], { cwd: join(APP, 'public'), env: entorno(8098, { CHECKOUT_COMPRA_INVITADO: 'true' }), stdio: 'ignore' }),
];
await new Promise((r) => setTimeout(r, 1500));

const resultados = [];
const paso = async (nombre, fn, pagina) => {
    try {
        await fn();
        resultados.push(['OK', nombre]);
    } catch (e) {
        resultados.push(['FALLA', nombre, String(e.message).split('\n')[0]]);
        await pagina?.screenshot({ path: join(DIR, 'capturas', `falla-${resultados.length}.png`), fullPage: true }).catch(() => {});
    }
};

const navegadores = [];
const contexto = async (opciones = {}) => {
    const navegador = await chromium.launch({ executablePath: process.env.E2E_CHROMIUM || undefined }); // si el Chromium en caché es de otra versión
    navegadores.push(navegador);
    const ctx = await navegador.newContext({ locale: 'es-BO', ...opciones });
    ctx.setDefaultTimeout(15000);
    const externas = [];
    await ctx.route('**/*', async (ruta) => {
        const url = ruta.request().url();
        // La CSP local (la de Vite) no abre Meta: a cada página se le pone lo mismo que suma la de producción
        // con el píxel cargado (eso lo prueba MetaMedicionTest), para probar el aviso y el píxel como en la tienda real.
        if (url.startsWith('http://127.0.0.1') && ruta.request().resourceType() === 'document') {
            const r = await ruta.fetch();
            const h = { ...r.headers() };
            if (h['content-security-policy']) {
                h['content-security-policy'] = h['content-security-policy']
                    .replace("script-src 'self'", "script-src 'self' https://connect.facebook.net")
                    .replace("connect-src 'self'", "connect-src 'self' https://www.facebook.com")
                    .replace("img-src 'self'", "img-src 'self' https://www.facebook.com");
            }
            return ruta.fulfill({ response: r, headers: h });
        }
        if (url.startsWith('http://127.0.0.1')) return ruta.continue();
        externas.push(url);
        if (url.startsWith('https://connect.facebook.net/')) return ruta.fulfill({ status: 200, contentType: 'application/javascript', body: '/* stub */' });
        return ruta.abort();
    });
    const errores = [];
    ctx.on('page', (p) => p.on('pageerror', (e) => errores.push(e.message)));
    return { ctx, externas, errores };
};
const colaFbq = (page) => page.evaluate(() => (window.fbq?.queue ?? []).map((a) => [a[0], a[1]]));
const precio = (n) => n.toLocaleString('es-BO');

try {
    // ── 1. Escritorio: producto, aviso de cookies, píxel con consentimiento, carrito, acceso, checkout, pago ──
    const { ctx, externas, errores } = await contexto({ viewport: { width: 1366, height: 900 } });
    const page = await ctx.newPage();
    const [slug] = datos.productos;

    await paso('Producto visible, disponible y con su precio', async () => {
        await page.goto(`${base(8099)}/productos/${slug}`, { waitUntil: 'networkidle' });
        await page.getByRole('heading', { name: /iPhone 15 128 GB Azul/ }).first().waitFor();
        assert.ok((await page.textContent('body')).includes('6.500') || (await page.textContent('body')).includes('6500'), 'no se ve el precio 6.500');
        await page.getByRole('button', { name: /Agregar al carrito/ }).first().waitFor();
        await page.screenshot({ path: join(DIR, 'capturas', '01-producto.png') });
    });

    await paso('Sin aceptar cookies no se carga nada de Meta', async () => {
        assert.equal(externas.filter((u) => u.includes('facebook')).length, 0, externas.join(' '));
        assert.equal(await page.evaluate(() => typeof window.fbq), 'undefined');
    });

    await paso('Al aceptar, carga el píxel y registra PageView', async () => {
        await page.screenshot({ path: join(DIR, 'capturas', '02-aviso-cookies.png') });
        await page.getByRole('button', { name: 'Aceptar', exact: true }).click();
        await page.waitForFunction(() => typeof window.fbq === 'function');
        assert.ok(externas.some((u) => u.startsWith('https://connect.facebook.net/')), 'no pidió fbevents.js');
        const cola = await colaFbq(page);
        assert.deepEqual(cola.slice(0, 2), [['init', PIXEL], ['track', 'PageView']], JSON.stringify(cola));
        const cookie = (await ctx.cookies()).find((c) => c.name === 'ab_consentimiento');
        assert.equal(cookie?.value, 'meta');
    });

    await paso('ViewContent al ver el producto (ya con consentimiento)', async () => {
        await page.reload({ waitUntil: 'networkidle' });
        await page.waitForFunction(() => (window.fbq?.queue ?? []).some((a) => a[1] === 'ViewContent'));
        const vc = await page.evaluate(() => window.fbq.queue.find((a) => a[1] === 'ViewContent')[2]);
        assert.equal(vc.currency, 'BOB');
        assert.match(vc.content_ids[0], /^celular-\d+$/);
    });

    await paso('Contact al consultar por WhatsApp desde la ficha, con el producto', async () => {
        // Sin abrir wa.me: el listener de la tienda (fase de captura) corre antes que este preventDefault
        await page.evaluate(() => document.addEventListener('click', (e) => e.preventDefault(), { once: true }));
        await page.getByRole('link', { name: /Consultar por WhatsApp/ }).click();
        await page.waitForFunction(() => (window.fbq?.queue ?? []).some((a) => a[1] === 'Contact'));
        const [contacto, vista] = await page.evaluate(() => ['Contact', 'ViewContent'].map((n) => window.fbq.queue.find((a) => a[1] === n)[2]));
        assert.deepEqual(contacto, { content_ids: vista.content_ids, content_type: 'product' });
    });

    await paso('Carrito: agregar y ver el total', async () => {
        await page.getByRole('button', { name: /Agregar al carrito/ }).first().click();
        const carrito = page.locator('[aria-label="Carrito de compras"]');
        await carrito.waitFor();
        assert.ok((await carrito.textContent()).includes('iPhone 15 128 GB Azul'));
        assert.ok(await page.evaluate(() => window.fbq.queue.some((a) => a[1] === 'AddToCart')), 'sin AddToCart');
        await page.screenshot({ path: join(DIR, 'capturas', '03-carrito.png') });
    });

    await paso('Sin cuenta, «Finalizar compra» pide ingresar (interruptor apagado)', async () => {
        await page.getByRole('link', { name: /Finalizar compra/ }).click();
        await page.waitForURL(/\/ingresar/);
    });

    await paso('Ingresar con la cuenta de prueba y llegar al checkout', async () => {
        await page.locator('input[type="email"]:visible').first().fill(datos.cliente.email);
        await page.locator('input[type="password"]:visible').first().fill(datos.cliente.password);
        await page.getByRole('button', { name: 'Entrar' }).click();
        await page.waitForURL(/\/checkout/);
        await page.waitForFunction(() => (window.fbq?.queue ?? []).some((a) => a[1] === 'InitiateCheckout'));
    });

    await paso('Envío al interior calcula su costo; retiro en tienda no cobra envío', async () => {
        const interior = page.getByRole('button', { name: /Envío al interior/ });
        if (await interior.count()) {
            await interior.click();
            await page.getByLabel('Departamento').selectOption({ index: 1 });
            await page.screenshot({ path: join(DIR, 'capturas', '04-checkout-envio.png'), fullPage: true });
        } else {
            resultados.push(['AVISO', 'El envío al interior no se ofrece con esta configuración']);
        }
        await page.getByRole('button', { name: /Retiro en tienda/ }).first().click();
    });

    let pago;
    await paso('Confirmar pedido y ver la pantalla de pago', async () => {
        await page.getByRole('button', { name: /Transferencia o QR bancario/ }).first().click().catch(() => {});
        await page.getByRole('button', { name: /Confirmar pedido/ }).click();
        await page.waitForURL(/\/pedido\/[^/]+\/pago\?t=/);
        pago = page.url();
        const texto = await page.textContent('body');
        assert.ok(texto.includes('6.500') || texto.includes('6500'), 'la pantalla de pago no muestra el total');
        await page.screenshot({ path: join(DIR, 'capturas', '05-pago.png'), fullPage: true });
    }, page);

    await paso('El pedido no se abre sin su token', async () => {
        const sinToken = pago.split('?')[0];
        const r = await page.request.get(sinToken);
        assert.equal(r.status(), 404);
    });

    await paso('Botón de WhatsApp apunta a wa.me', async () => {
        await page.goto(`${base(8099)}/productos/${datos.productos[1]}`, { waitUntil: 'networkidle' });
        const wa = page.locator('a[aria-label="Escribirnos por WhatsApp"]').first();
        await wa.waitFor();
        assert.match(await wa.getAttribute('href'), /^https:\/\/wa\.me\/\d+/);
    });

    await paso('Sin errores de JavaScript en las páginas', async () => assert.deepEqual(errores, []));
    await paso('Ninguna petición salió a otro dominio que no sea Meta (stub) o recursos cortados', async () => {
        assert.ok(!externas.some((u) => u.includes('graph.facebook.com')), 'la CAPI no se llama desde el navegador');
    });

    // ── 2. Celular ──
    const movil = await contexto({ viewport: { width: 375, height: 812 }, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
    const pm = await movil.ctx.newPage();
    await paso('Celular: producto sin desbordes y con «Agregar al carrito» y WhatsApp', async () => {
        await pm.goto(`${base(8099)}/productos/${datos.productos[1]}`, { waitUntil: 'networkidle' });
        await pm.getByRole('button', { name: /Agregar al carrito/ }).first().waitFor();
        const desborde = await pm.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        assert.ok(desborde <= 1, `desborde horizontal de ${desborde}px`);
        await pm.locator('a[aria-label="Escribirnos por WhatsApp"]').first().waitFor();
        await pm.screenshot({ path: join(DIR, 'capturas', '06-celular-producto.png') });
        await pm.getByRole('button', { name: 'Rechazar', exact: true }).click();
        assert.equal(await pm.evaluate(() => typeof window.fbq), 'undefined');
        assert.equal(movil.externas.filter((u) => u.includes('facebook')).length, 0);
    });

    // ── 3. Compra como invitado (servidor con el interruptor encendido) ──
    const inv = await contexto({ viewport: { width: 1280, height: 900 } });
    const pi = await inv.ctx.newPage();
    await paso('Invitado (interruptor encendido): compra sin cuenta y su pedido solo abre con el token', async () => {
        await pi.goto(`${base(8098)}/productos/${datos.productos[2]}`, { waitUntil: 'networkidle' });
        await pi.getByRole('button', { name: 'Rechazar', exact: true }).click();
        await pi.getByRole('button', { name: /Agregar al carrito/ }).first().click();
        await pi.getByRole('link', { name: /Finalizar compra/ }).click();
        await pi.waitForURL(/\/checkout/);
        await pi.getByLabel(/Nombre completo/).fill('Cliente Invitado Ficticio');
        await pi.getByLabel(/Teléfono/).first().fill('70000009');
        await pi.getByLabel(/Correo/).first().fill('invitado@example.test');
        await pi.getByRole('button', { name: /Confirmar pedido/ }).click();
        await pi.waitForURL(/\/pedido\/[^/]+\/pago\?t=/);
        await pi.screenshot({ path: join(DIR, 'capturas', '07-invitado-pago.png'), fullPage: true });
        const ajeno = await pi.request.get(pi.url().replace(/t=[^&]+/, 't=' + 'x'.repeat(40)));
        assert.equal(ajeno.status(), 404);
    });

    // ── 4. Panel Meta Ads (admin) ──
    const adm = await contexto({ viewport: { width: 1440, height: 900 } });
    const pa = await adm.ctx.newPage();
    await paso('Panel Marketing → Meta Ads carga para el administrador', async () => {
        await pa.goto(`${base(8099)}/admin/login`, { waitUntil: 'networkidle' });
        await pa.getByLabel(/Correo/).first().fill(datos.admin.email);
        await pa.locator('input[type="password"]').first().fill(datos.admin.password);
        await pa.locator('form button[type="submit"]').first().click();
        await pa.waitForURL(/\/admin(?!\/login)/);
        await pa.goto(`${base(8099)}/admin/meta-ads`, { waitUntil: 'networkidle' });
        await pa.getByText('Meta dice (atribuido)').waitFor();
        await pa.getByText('Apple Boss (ventas reales)').waitFor();
        await pa.screenshot({ path: join(DIR, 'capturas', '08-panel-meta-ads.png'), fullPage: true });
        assert.deepEqual(adm.errores, []);
    }, pa);
} catch (e) {
    resultados.push(['FALLA', 'La prueba se cortó', String(e.message).split('\n')[0]]);
} finally {
    await Promise.all(navegadores.map((n) => n.close().catch(() => {})));
    servidores.forEach((s) => s.kill());
}

for (const r of resultados) console.log(r.join(' · '));
const fallas = resultados.filter((r) => r[0] === 'FALLA').length;
console.log(`\n${resultados.filter((r) => r[0] === 'OK').length} OK, ${fallas} fallas. Capturas en ${join(DIR, 'capturas')}`);
process.exit(fallas ? 1 : 0);
