import { usePage } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';
import { useEffect, useState } from 'react';
import { enlacePrivado, vaciarPendientesMeta } from './meta';

/*
 * Aviso de cookies y carga de Google Analytics, Microsoft Clarity y el píxel de Meta (Tienda online → Tráfico).
 *
 * Sin código cargado en el panel no aparece nada. Con código, ninguna herramienta carga hasta que el visitante
 * pulse «Aceptar»; «Rechazar» tiene el mismo peso. La elección queda en este navegador (`appleboss:consentimiento`)
 * y se cambia desde la política de cookies (BotonCambiarEleccion). La medición propia no usa cookies y no depende
 * de este aviso. Lo describe /paginas/cookies: si cambia algo acá, cambia allá.
 *
 * Meta es publicidad, no analítica: quien aceptó antes solo la analítica («acepto») vuelve a ver el aviso cuando se
 * suma el píxel, y solo «acepto-meta» lo carga. La cookie `ab_consentimiento` le dice lo mismo al servidor, que sin
 * «meta» no manda nada a la API de conversiones (App\Support\Meta\Atribucion).
 */

const CLAVE = 'appleboss:consentimiento';
const COOKIE = 'ab_consentimiento';

const leer = () => { try { return localStorage.getItem(CLAVE); } catch { return null; } };
const guardar = (v) => {
  try { localStorage.setItem(CLAVE, v); } catch { /* sin almacenamiento: se vuelve a preguntar */ }
  const segura = window.location.protocol === 'https:' ? '; Secure' : '';
  document.cookie = `${COOKIE}=${v === 'acepto-meta' ? 'meta' : 'no'}; Max-Age=31536000; path=/; SameSite=Lax${segura}`;
};
const aceptaAnalitica = (v) => v === 'acepto' || v === 'acepto-meta';

function cargarScript(src, id) {
  if (document.getElementById(id)) return;
  const s = document.createElement('script');
  s.async = true;
  s.src = src;
  s.id = id;
  document.head.appendChild(s);
}

function cargarMedicion({ ga4, clarity, meta }, conMeta) {
  if (ga4 && !window.gtag) {
    window.dataLayer = window.dataLayer || [];
    window.gtag = function gtag() { window.dataLayer.push(arguments); }; // eslint-disable-line prefer-rest-params
    window.gtag('consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: 'granted' });
    window.gtag('js', new Date());
    window.gtag('config', ga4, { allow_google_signals: false, allow_ad_personalization_signals: false });
    cargarScript(`https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(ga4)}`, 'ab-ga4');
  }
  if (clarity && !window.clarity) {
    window.clarity = function clarity() { (window.clarity.q = window.clarity.q || []).push(arguments); }; // eslint-disable-line prefer-rest-params
    window.clarity('consentv2', { ad_Storage: 'denied', analytics_Storage: 'granted' });
    // El id del <script> no puede ser «clarity»: choca con window.clarity
    cargarScript(`https://www.clarity.ms/tag/${encodeURIComponent(clarity)}`, 'ab-clarity-tag');
  }
  if (meta && conMeta && !window.fbq) {
    // El arranque oficial de fbevents.js: una cola que el script procesa al llegar
    const n = function fbq() { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); }; // eslint-disable-line prefer-rest-params
    window.fbq = n;
    if (!window._fbq) window._fbq = n;
    n.push = n; n.loaded = true; n.version = '2.0'; n.queue = [];
    window.fbq('init', meta);
    vaciarPendientesMeta();
    cargarScript('https://connect.facebook.net/en_US/fbevents.js', 'ab-meta-pixel');
  }
}

export default function AvisoCookies() {
  const { tienda } = usePage().props;
  const medicion = tienda?.medicion ?? {};
  const hayTerceros = Boolean(medicion.ga4 || medicion.clarity || medicion.meta);
  const [eleccion, setEleccion] = useState(null);
  const [listo, setListo] = useState(false);

  useEffect(() => {
    const e = leer();
    setEleccion(e);
    setListo(true);
    if (enlacePrivado()) {
      // Llegó navegando dentro de la tienda, con las herramientas ya cargadas: se abre de nuevo sin ellas
      if (window.gtag || window.clarity || window.fbq) window.location.reload();
      return;
    }
    if (aceptaAnalitica(e) && hayTerceros) cargarMedicion(medicion, e === 'acepto-meta');
  }, [hayTerceros, medicion.ga4, medicion.clarity, medicion.meta]); // eslint-disable-line react-hooks/exhaustive-deps

  // Aceptó solo analítica y ahora hay píxel de Meta: se le vuelve a preguntar (publicidad es otra cosa)
  const visible = listo && hayTerceros && (!eleccion || (Boolean(medicion.meta) && eleccion === 'acepto')) && !enlacePrivado();

  // Mientras el aviso está a la vista, el WhatsApp flotante se aparta (en el celular lo taparía)
  useEffect(() => {
    if (!visible) return undefined;
    document.body.dataset.avisoCookies = '';
    return () => { delete document.body.dataset.avisoCookies; };
  }, [visible]);

  const elegir = (v) => {
    const valor = v === 'acepto' && medicion.meta ? 'acepto-meta' : v;
    guardar(valor);
    setEleccion(valor);
    if (aceptaAnalitica(valor)) {
      cargarMedicion(medicion, valor === 'acepto-meta');
      window.fbq?.('track', 'PageView'); // la página en la que aceptó; las siguientes las manda StoreLayout
    }
  };

  const nombres = [medicion.ga4 && 'Google Analytics', medicion.clarity && 'Microsoft Clarity', medicion.meta && 'el píxel de Meta']
    .filter(Boolean).join(', ').replace(/, ([^,]*)$/, ' y $1');
  const tipo = medicion.meta ? 'analítica y publicidad' : 'analítica';

  return (
    <AnimatePresence>
      {visible && (
        <motion.div role="region" aria-label="Aviso de cookies"
          initial={{ opacity: 0, y: 24 }} animate={{ opacity: 1, y: 0 }} exit={{ opacity: 0, y: 24 }} transition={{ duration: 0.35, ease: [0.22, 1, 0.36, 1] }}
          className="fixed inset-x-3 bottom-3 z-[1200] rounded-2xl border bg-white p-4 shadow-[0_20px_60px_-20px_rgba(1,20,70,0.45)] sm:inset-x-auto sm:left-5 sm:bottom-5 sm:max-w-[400px] sm:p-5"
          style={{ borderColor: 'var(--border-light)' }}>
          <p className="text-[14px] leading-relaxed text-slate-700">
            Usamos cookies de {tipo} ({nombres}) <strong>solo si aceptas</strong>. Nos ayudan a saber qué páginas sirven y cómo se usa la tienda{medicion.meta ? ', y a medir nuestros anuncios' : ''}.{' '}
            <a href="/paginas/cookies" className="font-semibold underline underline-offset-2" style={{ color: 'var(--ab-navy)' }}>Leer la política de cookies</a>
          </p>
          <div className="mt-3.5 grid grid-cols-2 gap-2">
            {[['rechazo', 'Rechazar'], ['acepto', 'Aceptar']].map(([valor, texto]) => (
              <button key={valor} type="button" onClick={() => elegir(valor)}
                className="h-11 rounded-full border text-[14px] font-bold transition-colors hover:bg-slate-50"
                style={{ borderColor: 'var(--ab-navy)', color: 'var(--ab-navy)' }}>
                {texto}
              </button>
            ))}
          </div>
        </motion.div>
      )}
    </AnimatePresence>
  );
}

/** «Cambiar mi elección» de la política de cookies: borra la decisión, las cookies propias de GA4, Clarity y Meta y vuelve a preguntar. */
export function BotonCambiarEleccion() {
  const cambiar = () => {
    try { localStorage.removeItem(CLAVE); } catch { /* nada guardado */ }
    window.gtag?.('consent', 'update', { analytics_storage: 'denied' });
    window.clarity?.('consent', false);
    window.fbq?.('consent', 'revoke');
    const partes = window.location.hostname.split('.');
    const dominios = partes.map((_, i) => partes.slice(i).join('.')).filter((d) => d.includes('.'));
    document.cookie.split(';').map((c) => c.split('=')[0].trim())
      .filter((n) => n === '_ga' || n.startsWith('_ga_') || n === '_clck' || n === '_clsk' || n === '_fbp' || n === '_fbc' || n === COOKIE)
      .forEach((n) => {
        document.cookie = `${n}=; Max-Age=0; path=/`;
        dominios.forEach((d) => { document.cookie = `${n}=; Max-Age=0; path=/; domain=.${d}`; });
      });
    window.location.reload();
  };

  return (
    <button type="button" onClick={cambiar}
      className="mt-6 inline-flex h-11 items-center rounded-full border px-6 text-[14px] font-bold transition-colors hover:bg-slate-50"
      style={{ borderColor: 'var(--ab-navy)', color: 'var(--ab-navy)' }}>
      Cambiar mi elección de cookies
    </button>
  );
}
