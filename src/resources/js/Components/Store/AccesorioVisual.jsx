import { useId } from 'react';
import { telefono } from '@/Components/Store/telefono';
import { Package, Voice } from '@/Components/Store/Icons';

// Ilustración de un accesorio o de un producto Apple mientras no tenga foto. Se dibuja por la forma de su ficha
// (`sistema.forma`): cargador, vidrio, protector de cámara, funda, cable, parlante o control en los accesorios (la funda,
// el vidrio y el protector de cámara, con las cámaras y el frente del iPhone que nombran: telefono.js); iPad,
// reloj, AirPods, audífonos de diadema, Apple Pencil o Magic Mouse en los productos Apple. El resto usa su ícono.
// Misma línea que las ilustraciones del iPhone y la Mac (ModeloVisual): cuerpos claros, pantallas azul noche, sombra
// suave y nada de logos. El cargador lleva su potencia en el frente («20W») y la funda MagSafe, su anillo de imanes.

const CARCASA = ['#FFFFFF', '#E3E6F1'];
const PANTALLA = ['#2B3670', '#141B3C', '#0A0F26'];
const TRAZO = 'rgba(1,20,70,0.16)';

function Sombra({ ancho, y = 222 }) {
  return <ellipse cx="100" cy={y} rx={ancho} ry="4.5" fill="rgba(1,20,70,0.10)" />;
}

function Degrade({ id, colores, x2 = 1, y2 = 1 }) {
  return (
    <linearGradient id={id} x1="0" y1="0" x2={x2} y2={y2}>
      {colores.map((c, i) => <stop key={c} offset={colores.length === 1 ? 0 : i / (colores.length - 1)} stopColor={c} />)}
    </linearGradient>
  );
}

/** Cubo de pared con las patas del enchufe arriba, el puerto USB‑C abajo y su potencia en el frente. */
function Cargador({ id, etiqueta }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`cubo-${id}`} colores={CARCASA} />
        <Degrade id={`pata-${id}`} colores={['#C3C8D6', '#F4F5F9', '#B6BCCC']} y2={0} />
      </defs>
      <Sombra ancho={54} />
      <rect x="79" y="46" width="9" height="36" rx="2.5" fill={`url(#pata-${id})`} stroke="rgba(1,20,70,0.2)" strokeWidth="0.8" />
      <rect x="112" y="46" width="9" height="36" rx="2.5" fill={`url(#pata-${id})`} stroke="rgba(1,20,70,0.2)" strokeWidth="0.8" />
      <rect x="50" y="80" width="100" height="138" rx="24" fill={`url(#cubo-${id})`} stroke={TRAZO} />
      <rect x="52.5" y="82.5" width="95" height="133" rx="22" fill="none" stroke="#FFFFFF" strokeOpacity="0.9" />
      {etiqueta && (
        <text x="100" y="152" textAnchor="middle" fontSize="16" fontWeight="700" letterSpacing="0.6"
          fill="rgba(1,20,70,0.32)" fontFamily="-apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif">{etiqueta}</text>
      )}
      <rect x="83" y="186" width="34" height="12" rx="6" fill="#1C2340" />
      <rect x="89" y="190.75" width="22" height="2.5" rx="1.25" fill="#5A6390" />
    </svg>
  );
}

// Dónde van las cámaras en el dorso de cada iPhone (telefono.js), en fracciones del ancho del cuerpo: el módulo
// (x, y, ancho, alto), el redondeo, cada lente y el flash en fracciones del módulo, y el radio del lente en
// fracciones del lado corto del módulo. El LiDAR va solo en los Pro desde el 12.
const DISPOSICION = {
  una:             { caja: [0.08, 0.08, 0.3, 0.3], rx: 0.3, r: 0.28, lentes: [[0.42, 0.42]], flash: [0.8, 0.2] },
  horizontal:      { caja: [0.08, 0.08, 0.54, 0.24], rx: 0.5, r: 0.34, lentes: [[0.22, 0.5], [0.56, 0.5]], flash: [0.86, 0.5] },
  vertical:        { caja: [0.08, 0.08, 0.22, 0.5], rx: 0.5, r: 0.36, lentes: [[0.5, 0.26], [0.5, 0.74]], flash: [1.5, 0.5] },
  cuadro_vertical: { caja: [0.08, 0.08, 0.46, 0.46], rx: 0.3, r: 0.2, lentes: [[0.3, 0.3], [0.3, 0.7]], flash: [0.72, 0.28] },
  diagonal:        { caja: [0.08, 0.08, 0.46, 0.46], rx: 0.3, r: 0.2, lentes: [[0.3, 0.3], [0.7, 0.7]], flash: [0.72, 0.27] },
  triple:          { caja: [0.08, 0.08, 0.5, 0.5], rx: 0.3, r: 0.18, lentes: [[0.3, 0.27], [0.3, 0.73], [0.72, 0.5]], flash: [0.76, 0.17], lidar: [0.76, 0.83] },
  meseta_triple:   { caja: [0.03, 0.05, 0.94, 0.44], rx: 0.3, r: 0.2, lentes: [[0.16, 0.28], [0.16, 0.72], [0.38, 0.5]], flash: [0.62, 0.3], lidar: [0.62, 0.7] },
  meseta_una:      { caja: [0.03, 0.05, 0.94, 0.22], rx: 0.5, r: 0.34, lentes: [[0.13, 0.5]], flash: [0.28, 0.5] },
};

function DegradeLente({ id }) {
  return (
    <radialGradient id={`lente-${id}`} cx="0.35" cy="0.35" r="0.75">
      <stop offset="0" stopColor="#4A5696" />
      <stop offset="0.55" stopColor="#141B3C" />
      <stop offset="1" stopColor="#060918" />
    </radialGradient>
  );
}

/**
 * Las cámaras del iPhone `t` sobre un dorso (x, y y ancho del cuerpo). `recorte`: el hueco de la funda alrededor del
 * módulo; `aros`: el protector de vidrio sobre cada lente. Sin modelo, el triple de los Pro.
 */
function Camaras({ id, t, x, y, W, recorte = false, aros = false }) {
  const d = DISPOSICION[t?.camaras] ?? DISPOSICION.triple;
  const [bx, by, bw, bh] = d.caja.map((f) => f * W);
  const X = x + bx;
  const Y = y + by;
  const lado = Math.min(bw, bh);
  const r = d.r * lado;
  const hueco = W * 0.035;

  return (
    <g>
      {recorte && (
        <rect x={X - hueco} y={Y - hueco} width={bw + hueco * 2} height={bh + hueco * 2} rx={lado * d.rx + hueco}
          fill="#E6E9F4" stroke="rgba(1,20,70,0.22)" />
      )}
      <rect x={X} y={Y} width={bw} height={bh} rx={lado * d.rx} fill="rgba(1,20,70,0.06)" stroke="rgba(1,20,70,0.12)" strokeWidth="0.8" />
      {d.lentes.map(([fx, fy]) => {
        const cx = X + bw * fx;
        const cy = Y + bh * fy;
        return (
          <g key={`${fx}-${fy}`}>
            {aros && <circle cx={cx} cy={cy} r={r * 1.3} fill="rgba(255,255,255,0.45)" stroke="#585E9F" strokeWidth={Math.max(1.6, r * 0.2)} />}
            <circle cx={cx} cy={cy} r={r} fill="#1C2340" stroke="#FFFFFF" strokeOpacity="0.7" strokeWidth="0.8" />
            <circle cx={cx} cy={cy} r={r * 0.68} fill={`url(#lente-${id})`} />
            <circle cx={cx - r * 0.22} cy={cy - r * 0.22} r={r * 0.16} fill="#FFFFFF" fillOpacity="0.45" />
            {aros && <path d={`M${cx - r * 1.05} ${cy - r * 0.45}a${r * 1.15} ${r * 1.15} 0 0 1 ${r * 0.65} ${-r * 0.65}`}
              stroke="#FFFFFF" strokeOpacity="0.85" strokeWidth="1.4" strokeLinecap="round" fill="none" />}
          </g>
        );
      })}
      <circle cx={X + bw * d.flash[0]} cy={Y + bh * d.flash[1]} r={Math.max(2.4, lado * 0.055)} fill="#F4E7BF" stroke="rgba(1,20,70,0.15)" strokeWidth="0.5" />
      {t?.lidar && d.lidar && <circle cx={X + bw * d.lidar[0]} cy={Y + bh * d.lidar[1]} r={lado * 0.07} fill="#2A3150" />}
    </g>
  );
}

/** Lámina de vidrio corrida hacia arriba sobre una pantalla, para que se vea que es una capa aparte. */
function Lamina({ id, x, y, w, h, rx, dx = -13, dy = -10 }) {
  return (
    <g transform={`translate(${dx} ${dy})`}>
      <rect x={x} y={y} width={w} height={h} rx={rx} fill={`url(#lamina-${id})`} stroke="#FFFFFF" strokeOpacity="0.95" strokeWidth="1.5" />
      <path d={`M${x + w * 0.16} ${y + h * 0.2}L${x + w * 0.74} ${y + h * 0.07}M${x + w * 0.13} ${y + h * 0.39}L${x + w * 0.95} ${y + h * 0.2}`}
        stroke="#FFFFFF" strokeOpacity="0.5" strokeWidth="3.5" strokeLinecap="round" />
    </g>
  );
}

function DegradeLamina({ id }) {
  return (
    <linearGradient id={`lamina-${id}`} x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" stopColor="#FFFFFF" stopOpacity="0.62" />
      <stop offset="0.5" stopColor="#FFFFFF" stopOpacity="0.14" />
      <stop offset="1" stopColor="#FFFFFF" stopOpacity="0.34" />
    </linearGradient>
  );
}

/** Frente del iPhone que nombra el vidrio (botón de inicio, muesca o isla) con la lámina encima. */
function Vidrio({ id, modelo }) {
  const frente = telefono(modelo)?.frente ?? 'isla';
  const pantalla = frente === 'boton' ? { x: 70, y: 58, w: 72, h: 132, rx: 3 } : { x: 68, y: 34, w: 76, h: 178, rx: 16 };
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`pantalla-${id}`} colores={PANTALLA} />
        <DegradeLamina id={id} />
      </defs>
      <Sombra ancho={46} />
      <rect x="64" y="30" width="84" height="186" rx={frente === 'boton' ? 14 : 19} fill="#1C223F" stroke="rgba(1,20,70,0.25)" />
      <rect {...pantalla} width={pantalla.w} height={pantalla.h} fill={`url(#pantalla-${id})`} />
      {frente === 'isla' && <rect x="92" y="41" width="28" height="8.5" rx="4.25" fill="#05081A" />}
      {frente === 'muesca' && <path d="M84 34h44v3.5a6 6 0 0 1-6 6h-32a6 6 0 0 1-6-6z" fill="#05081A" />}
      {frente === 'boton' && (
        <>
          <rect x="94" y="43" width="24" height="3.5" rx="1.75" fill="#3A4166" />
          <circle cx="106" cy="203" r="7.5" fill="none" stroke="#3A4166" strokeWidth="1.6" />
        </>
      )}
      <Lamina id={id} {...pantalla} />
    </svg>
  );
}

/** Dorso del iPhone que nombra el protector, con los aros de vidrio sobre cada lente. */
function ProtectorCamara({ id, modelo }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`cuerpo-${id}`} colores={['#FFFFFF', '#E6E9F4']} />
        <DegradeLente id={id} />
      </defs>
      <Sombra ancho={52} />
      <rect x="48" y="34" width="104" height="184" rx="24" fill={`url(#cuerpo-${id})`} stroke={TRAZO} />
      <Camaras id={id} t={telefono(modelo)} x={48} y={34} W={104} aros />
    </svg>
  );
}

/** Funda vista de atrás: el recorte deja ver las cámaras de su iPhone. La funda MagSafe lleva su anillo de imanes. */
function Funda({ id, magsafe, modelo }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`funda-${id}`} colores={['#8C92CF', '#585E9F']} />
        <DegradeLente id={id} />
      </defs>
      <Sombra ancho={50} />
      <rect x="54" y="24" width="98" height="194" rx="25" fill={`url(#funda-${id})`} />
      <rect x="59" y="29" width="88" height="184" rx="21" fill="none" stroke="#FFFFFF" strokeOpacity="0.28" />
      <rect x="152" y="70" width="3.5" height="26" rx="1.75" fill="#4A5096" />
      <rect x="152" y="104" width="3.5" height="18" rx="1.75" fill="#4A5096" />
      <Camaras id={id} t={telefono(modelo)} x={54} y={24} W={98} recorte />
      {magsafe && <circle cx="103" cy="140" r="26" fill="none" stroke="#FFFFFF" strokeOpacity="0.6" strokeWidth="3" />}
    </svg>
  );
}

/** Cable en U con un conector en cada punta. */
function Cable({ id }) {
  const conector = (x) => (
    <g key={x}>
      <rect x={x - 5} y="26" width="10" height="16" rx="3" fill={`url(#metal-${id})`} stroke="rgba(1,20,70,0.2)" strokeWidth="0.8" />
      <rect x={x - 9} y="40" width="18" height="30" rx="6" fill={`url(#cabeza-${id})`} stroke={TRAZO} />
    </g>
  );
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`cabeza-${id}`} colores={CARCASA} />
        <Degrade id={`metal-${id}`} colores={['#C3C8D6', '#F4F5F9', '#B6BCCC']} y2={0} />
      </defs>
      <Sombra ancho={48} />
      <path d="M72 68V150c0 52 56 52 56 0V68" fill="none" stroke="rgba(1,20,70,0.14)" strokeWidth="9" strokeLinecap="round" />
      <path d="M72 68V150c0 52 56 52 56 0V68" fill="none" stroke="#FFFFFF" strokeWidth="6.5" strokeLinecap="round" />
      {conector(72)}
      {conector(128)}
    </svg>
  );
}

/** Parlante inteligente esférico, de tela, con su anillo de luz abajo. */
function Parlante({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <radialGradient id={`tela-${id}`} cx="0.38" cy="0.32" r="0.85">
          <stop offset="0" stopColor="#5F669A" />
          <stop offset="1" stopColor="#23284A" />
        </radialGradient>
        <pattern id={`trama-${id}`} width="5" height="5" patternUnits="userSpaceOnUse">
          <circle cx="2.5" cy="2.5" r="0.8" fill="#FFFFFF" fillOpacity="0.1" />
        </pattern>
      </defs>
      <Sombra ancho={60} />
      <circle cx="100" cy="132" r="76" fill={`url(#tela-${id})`} />
      <circle cx="100" cy="132" r="76" fill={`url(#trama-${id})`} />
      <ellipse cx="76" cy="94" rx="24" ry="13" fill="#FFFFFF" fillOpacity="0.07" />
      <ellipse cx="100" cy="196" rx="46" ry="7.5" fill="none" stroke="#7FD4FF" strokeOpacity="0.9" strokeWidth="3" />
    </svg>
  );
}

/** Control de consola visto de frente. */
function Control({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`control-${id}`} colores={CARCASA} />
      </defs>
      <Sombra ancho={66} y={198} />
      <path d="M46 104c0-15 12-24 28-24h52c16 0 28 9 28 24l10 50c4 20-10 32-24 26-9-4-13-13-20-20H80c-7 7-11 16-20 20-14 6-28-6-24-26z"
        fill={`url(#control-${id})`} stroke={TRAZO} />
      <rect x="84" y="88" width="32" height="22" rx="6" fill="#1C2340" />
      <circle cx="80" cy="132" r="11" fill="#1C2340" /><circle cx="80" cy="132" r="6" fill="#3A4270" />
      <circle cx="120" cy="132" r="11" fill="#1C2340" /><circle cx="120" cy="132" r="6" fill="#3A4270" />
      <path d="M58 102h14M65 95v14" stroke="#1C2340" strokeWidth="5" strokeLinecap="round" />
      {[[140, 94], [150, 104], [140, 114], [130, 104]].map(([cx, cy]) => <circle key={`${cx}-${cy}`} cx={cx} cy={cy} r="4.2" fill="#585E9F" />)}
    </svg>
  );
}

// ─── Productos Apple (base productos_apple.php): iPad, Apple Watch, AirPods, Apple Pencil y Magic Mouse ─────────────

/** iPad de frente, con sus proporciones reales (alto y ancho de la ficha), bordes parejos y el botón superior. */
function Tablet({ id, altoMm = 248.6, anchoMm = 179.5 }) {
  const alto = 190;
  const ancho = Math.round(alto * (anchoMm / altoMm));
  const x = 100 - ancho / 2;
  const y = 22;
  const borde = Math.max(7, Math.round(ancho * 0.06));
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`cuerpo-${id}`} colores={['#F4F5F9', '#D7DBE8']} />
        <Degrade id={`pantalla-${id}`} colores={PANTALLA} />
      </defs>
      <Sombra ancho={ancho / 2 + 6} y={219} />
      <rect x={x + ancho - 34} y={y - 2.5} width="18" height="4" rx="2" fill="#C3C8D6" />
      <rect x={x} y={y} width={ancho} height={alto} rx="14" fill={`url(#cuerpo-${id})`} stroke={TRAZO} />
      <rect x={x + borde} y={y + borde} width={ancho - borde * 2} height={alto - borde * 2} rx="7" fill={`url(#pantalla-${id})`} />
      <path d={`M${x + borde + 10} ${y + borde + 18}l${ancho * 0.3} -10`} stroke="#FFFFFF" strokeOpacity="0.08" strokeWidth="14" strokeLinecap="round" />
    </svg>
  );
}

/** Apple Watch de frente: caja con esquinas redondeadas, pantalla negra, Digital Crown y botón lateral, y la correa. */
function Reloj({ id, altoMm = 46, anchoMm = 39 }) {
  const alto = 112;
  const ancho = Math.round(alto * (anchoMm / altoMm));
  const x = 100 - ancho / 2;
  const y = 64;
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`caja-${id}`} colores={['#3A3F55', '#1B1F30']} />
        <Degrade id={`correa-${id}`} colores={['#2E3350', '#1A1E33']} x2={0} />
      </defs>
      <Sombra ancho={40} y={226} />
      <path d={`M${x + 12} ${y + 6}L${x + 16} 14h${ancho - 32}L${x + ancho - 12} ${y + 6}z`} fill={`url(#correa-${id})`} />
      <path d={`M${x + 12} ${y + alto - 6}L${x + 16} 222h${ancho - 32}L${x + ancho - 12} ${y + alto - 6}z`} fill={`url(#correa-${id})`} />
      <rect x={x + ancho - 2} y={y + 30} width="9" height="18" rx="3.5" fill="#4A5068" />
      <rect x={x + ancho - 1} y={y + 58} width="5" height="22" rx="2.5" fill="#3A3F55" />
      <rect x={x} y={y} width={ancho} height={alto} rx="26" fill={`url(#caja-${id})`} stroke="rgba(255,255,255,0.14)" />
      <rect x={x + 7} y={y + 7} width={ancho - 14} height={alto - 14} rx="20" fill="#05070F" />
      <circle cx="100" cy={y + alto / 2} r="18" fill="none" stroke="#7FD4FF" strokeOpacity="0.55" strokeWidth="3.5" strokeDasharray="70 200" strokeLinecap="round" />
      <circle cx="100" cy={y + alto / 2} r="11" fill="none" stroke="#C6CB36" strokeOpacity="0.6" strokeWidth="3.5" strokeDasharray="40 200" strokeLinecap="round" />
    </svg>
  );
}

/** Un audífono con tallo, visto de costado. `pro`: con almohadilla de silicona. */
function Audifono({ x, id, pro, espejo = false }) {
  const t = espejo ? `translate(${x * 2 + 0} 0) scale(-1 1)` : undefined;
  return (
    <g transform={t}>
      <rect x={x - 7} y="96" width="14" height="92" rx="7" fill={`url(#blanco-${id})`} stroke={TRAZO} />
      <circle cx={x} cy="84" r="26" fill={`url(#blanco-${id})`} stroke={TRAZO} />
      {/* Hacia afuera: la almohadilla de silicona (Pro) o la rejilla del parlante */}
      {pro
        ? <ellipse cx={x + 22} cy="78" rx="10" ry="13" fill="#E7EAF3" stroke={TRAZO} />
        : <ellipse cx={x + 15} cy="78" rx="6" ry="9" fill="#1C2340" fillOpacity="0.85" />}
      <rect x={x - 3} y="178" width="6" height="6" rx="3" fill="#C3C8D6" />
    </g>
  );
}

/** AirPods de frente: los dos audífonos con su tallo. `variante`: pro (con almohadillas) o abiertos. */
function Audifonos({ id, variante }) {
  const pro = variante === 'pro';
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs><Degrade id={`blanco-${id}`} colores={CARCASA} /></defs>
      <Sombra ancho={58} y={206} />
      <Audifono x={132} id={id} pro={pro} />
      <Audifono x={68} id={id} pro={pro} espejo />
    </svg>
  );
}

/** Audífonos de diadema: la diadema de malla, los brazos y las orejeras con sus almohadillas. */
function AudifonosDiadema({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`copa-${id}`} colores={['#2E3350', '#161A2C']} />
        <Degrade id={`malla-${id}`} colores={['#4A5068', '#2A2F45']} x2={0} />
      </defs>
      <Sombra ancho={70} y={212} />
      <path d="M44 128V96a56 56 0 0 1 112 0v32" fill="none" stroke="#2A2F45" strokeWidth="8" strokeLinecap="round" />
      <path d="M58 104a42 42 0 0 1 84 0" fill="none" stroke={`url(#malla-${id})`} strokeWidth="12" strokeLinecap="round" />
      <path d="M58 104a42 42 0 0 1 84 0" fill="none" stroke="#FFFFFF" strokeOpacity="0.12" strokeWidth="12" strokeDasharray="1.5 3" />
      {[30, 136].map((x) => (
        <g key={x}>
          <rect x={x} y="122" width="34" height="74" rx="15" fill={`url(#copa-${id})`} stroke="rgba(255,255,255,0.12)" />
          <rect x={x === 30 ? x + 26 : x - 4} y="130" width="12" height="58" rx="6" fill="#3A3F55" />
        </g>
      ))}
      <rect x="160" y="132" width="6" height="12" rx="3" fill="#4A5068" />
    </svg>
  );
}

/** Apple Pencil en diagonal: cuerpo blanco con su lado plano y la punta. */
function Lapiz({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs><Degrade id={`lapiz-${id}`} colores={['#FFFFFF', '#DDE1EC']} x2={0} y2={1} /></defs>
      <Sombra ancho={54} y={212} />
      <g transform="rotate(-38 100 120)">
        <rect x="93" y="18" width="14" height="186" rx="6" fill={`url(#lapiz-${id})`} stroke={TRAZO} />
        <rect x="104" y="30" width="3" height="150" fill="#C9CEDC" fillOpacity="0.8" />
        <path d="M93 204h14l-5 22h-4z" fill="#F4F5F9" stroke={TRAZO} />
        <path d="M98.5 222h3l-.9 5h-1.2z" fill="#6B7185" />
      </g>
    </svg>
  );
}

/** Magic Mouse visto desde arriba: forma alargada y plana, con la superficie Multi‑Touch. */
function Mouse({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <radialGradient id={`raton-${id}`} cx="0.4" cy="0.3" r="0.9">
          <stop offset="0" stopColor="#FFFFFF" />
          <stop offset="1" stopColor="#D9DDE9" />
        </radialGradient>
      </defs>
      <Sombra ancho={46} y={214} />
      <rect x="58" y="26" width="84" height="182" rx="42" fill={`url(#raton-${id})`} stroke={TRAZO} />
      <path d="M100 36v44" stroke="rgba(1,20,70,0.10)" strokeWidth="1.5" strokeLinecap="round" />
      <ellipse cx="86" cy="70" rx="14" ry="26" fill="#FFFFFF" fillOpacity="0.55" />
    </svg>
  );
}

/** Monitor selfie de 5 pulgadas: pantalla apaisada con marco fino y el anillo de imanes que se ve de costado. */
function Monitor({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`marco-${id}`} colores={['#3A3F55', '#1B1F30']} />
        <Degrade id={`pantalla-${id}`} colores={PANTALLA} />
      </defs>
      <Sombra ancho={70} y={172} />
      <rect x="26" y="78" width="148" height="86" rx="10" fill={`url(#marco-${id})`} stroke="rgba(255,255,255,0.14)" />
      <rect x="33" y="85" width="134" height="72" rx="5" fill={`url(#pantalla-${id})`} />
      <circle cx="100" cy="121" r="17" fill="none" stroke="#FFFFFF" strokeOpacity="0.35" strokeWidth="2" />
      <circle cx="100" cy="121" r="5" fill="#FFFFFF" fillOpacity="0.35" />
      <path d="M40 94l30-6" stroke="#FFFFFF" strokeOpacity="0.08" strokeWidth="10" strokeLinecap="round" />
    </svg>
  );
}

/** Ventilador de cuello visto de frente: el arco que abraza el cuello, con las rejillas de los ventiladores. */
function VentiladorCuello({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs><Degrade id={`cuello-${id}`} colores={['#3A3F55', '#1B1F30']} /></defs>
      <Sombra ancho={64} y={206} />
      <path d="M46 96c0 64 26 96 54 96s54-32 54-96" fill="none" stroke={`url(#cuello-${id})`} strokeWidth="30" strokeLinecap="round" />
      <path d="M46 96c0 64 26 96 54 96s54-32 54-96" fill="none" stroke="#FFFFFF" strokeOpacity="0.10" strokeWidth="30" strokeLinecap="round" strokeDasharray="1.5 4" />
      {[[46, 104], [154, 104], [58, 148], [142, 148]].map(([cx, cy]) => (
        <g key={`${cx}-${cy}`}>
          <circle cx={cx} cy={cy} r="9" fill="#11152A" />
          <circle cx={cx} cy={cy} r="9" fill="none" stroke="#7FD4FF" strokeOpacity="0.5" strokeWidth="1.5" strokeDasharray="3 2" />
        </g>
      ))}
    </svg>
  );
}

/** Mica de un Apple Watch: la caja del reloj con la lámina corrida sobre la pantalla. */
function ProtectorReloj({ id }) {
  const ancho = 95;
  const alto = 112;
  const x = 100 - ancho / 2;
  const y = 64;
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`caja-${id}`} colores={['#3A3F55', '#1B1F30']} />
        <Degrade id={`correa-${id}`} colores={['#2E3350', '#1A1E33']} x2={0} />
        <DegradeLamina id={id} />
      </defs>
      <Sombra ancho={40} y={226} />
      <path d={`M${x + 12} ${y + 6}L${x + 16} 14h${ancho - 32}L${x + ancho - 12} ${y + 6}z`} fill={`url(#correa-${id})`} />
      <path d={`M${x + 12} ${y + alto - 6}L${x + 16} 222h${ancho - 32}L${x + ancho - 12} ${y + alto - 6}z`} fill={`url(#correa-${id})`} />
      <rect x={x + ancho - 2} y={y + 30} width="9" height="18" rx="3.5" fill="#4A5068" />
      <rect x={x} y={y} width={ancho} height={alto} rx="26" fill={`url(#caja-${id})`} stroke="rgba(255,255,255,0.14)" />
      <rect x={x + 7} y={y + 7} width={ancho - 14} height={alto - 14} rx="20" fill="#05070F" />
      <Lamina id={id} x={x + 5} y={y + 5} w={ancho - 10} h={alto - 10} rx={22} dx={-9} dy={-9} />
    </svg>
  );
}

/** Vidrio de un iPad: la tableta de frente con la lámina corrida sobre la pantalla. */
function ProtectorTablet({ id }) {
  const ancho = 137;
  const alto = 190;
  const x = 100 - ancho / 2;
  const y = 22;
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`cuerpo-${id}`} colores={['#F4F5F9', '#D7DBE8']} />
        <Degrade id={`pantalla-${id}`} colores={PANTALLA} />
        <DegradeLamina id={id} />
      </defs>
      <Sombra ancho={ancho / 2 + 6} y={219} />
      <rect x={x} y={y} width={ancho} height={alto} rx="14" fill={`url(#cuerpo-${id})`} stroke={TRAZO} />
      <rect x={x + 8} y={y + 8} width={ancho - 16} height={alto - 16} rx="7" fill={`url(#pantalla-${id})`} />
      <Lamina id={id} x={x + 3} y={y + 3} w={ancho - 6} h={alto - 6} rx={12} dx={-11} dy={-9} />
    </svg>
  );
}

/** Pantalla abierta de una MacBook: marco, muesca y la base; con `lamina`, el vidrio corrido encima. */
function Portatil({ id, lamina }) {
  return (
    <>
      <rect x="34" y="62" width="132" height="90" rx="8" fill={`url(#marco-${id})`} stroke="rgba(255,255,255,0.14)" />
      <rect x="40" y="68" width="120" height="78" rx="3" fill={`url(#pantalla-${id})`} />
      <rect x="92" y="68" width="16" height="5" rx="2.5" fill="#05081A" />
      <path d="M18 153h164l-7 11H25z" fill={`url(#base-${id})`} stroke={TRAZO} />
      <rect x="86" y="153" width="28" height="3" rx="1.5" fill="#B6BCCC" />
      {lamina && <Lamina id={id} x={38} y={66} w={124} h={82} rx={4} dx={-10} dy={-9} />}
    </>
  );
}

function ProtectorLaptop({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`marco-${id}`} colores={['#3A3F55', '#1B1F30']} />
        <Degrade id={`pantalla-${id}`} colores={PANTALLA} />
        <Degrade id={`base-${id}`} colores={CARCASA} />
        <DegradeLamina id={id} />
      </defs>
      <Sombra ancho={82} y={168} />
      <Portatil id={id} lamina />
    </svg>
  );
}

/** Funda de MacBook: el sobre acolchado con su cierre, y la portátil asomando por arriba. */
function FundaLaptop({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`funda-${id}`} colores={['#8C92CF', '#585E9F']} />
        <Degrade id={`base-${id}`} colores={CARCASA} />
      </defs>
      <Sombra ancho={74} y={190} />
      <rect x="40" y="58" width="120" height="40" rx="7" fill={`url(#base-${id})`} stroke={TRAZO} />
      <rect x="26" y="74" width="148" height="112" rx="16" fill={`url(#funda-${id})`} />
      <rect x="32" y="80" width="136" height="100" rx="12" fill="none" stroke="#FFFFFF" strokeOpacity="0.28" strokeDasharray="4 4" />
      <path d="M34 78h132" stroke="#3F4580" strokeWidth="3" strokeLinecap="round" />
      <rect x="150" y="74" width="10" height="18" rx="3" fill="#E6E9F4" stroke="rgba(1,20,70,0.22)" />
    </svg>
  );
}

/** Funda de iPad vista de atrás: el recorte de la cámara y el pliegue de la tapa que la para. */
function FundaTablet({ id }) {
  const ancho = 137;
  const alto = 190;
  const x = 100 - ancho / 2;
  const y = 22;
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`funda-${id}`} colores={['#8C92CF', '#585E9F']} />
        <DegradeLente id={id} />
      </defs>
      <Sombra ancho={ancho / 2 + 6} y={219} />
      <rect x={x} y={y} width={ancho} height={alto} rx="16" fill={`url(#funda-${id})`} />
      <rect x={x + 5} y={y + 5} width={ancho - 10} height={alto - 10} rx="12" fill="none" stroke="#FFFFFF" strokeOpacity="0.28" />
      <path d={`M${x + 22} ${y + 6}v${alto - 12}`} stroke="#3F4580" strokeOpacity="0.55" strokeWidth="2" />
      <rect x={x + 30} y={y + 12} width="26" height="26" rx="8" fill="#E6E9F4" stroke="rgba(1,20,70,0.22)" />
      <circle cx={x + 43} cy={y + 25} r="7" fill="#1C2340" />
      <circle cx={x + 43} cy={y + 25} r="4.6" fill={`url(#lente-${id})`} />
    </svg>
  );
}

/** Funda de AirPods: el estuche de silicona con su tapa, la luz de carga y el mosquetón. */
function FundaAirpods({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs><Degrade id={`funda-${id}`} colores={['#8C92CF', '#585E9F']} /></defs>
      <Sombra ancho={50} y={196} />
      <path d="M78 74V60a22 22 0 0 1 44 0v14" fill="none" stroke="#B6BCCC" strokeWidth="6" strokeLinecap="round" />
      <rect x="66" y="72" width="16" height="10" rx="4" fill="#4A5096" />
      <rect x="50" y="78" width="100" height="112" rx="34" fill={`url(#funda-${id})`} />
      <rect x="55" y="83" width="90" height="102" rx="29" fill="none" stroke="#FFFFFF" strokeOpacity="0.28" />
      <path d="M51 118h98" stroke="#3F4580" strokeOpacity="0.7" strokeWidth="2" />
      <circle cx="100" cy="146" r="3" fill="#9BE37A" />
    </svg>
  );
}

/** Cargador de auto: la cabeza con un USB‑C y un USB‑A, el cuerpo que entra al encendedor y sus contactos. */
function CargadorAuto({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`cubo-${id}`} colores={CARCASA} />
        <Degrade id={`pata-${id}`} colores={['#C3C8D6', '#F4F5F9', '#B6BCCC']} y2={0} />
      </defs>
      <Sombra ancho={40} y={214} />
      <rect x="80" y="92" width="40" height="96" rx="10" fill={`url(#cubo-${id})`} stroke={TRAZO} />
      <rect x="75" y="128" width="5" height="22" rx="2" fill={`url(#pata-${id})`} />
      <rect x="120" y="128" width="5" height="22" rx="2" fill={`url(#pata-${id})`} />
      <rect x="92" y="186" width="16" height="22" rx="5" fill={`url(#pata-${id})`} stroke="rgba(1,20,70,0.2)" strokeWidth="0.8" />
      <rect x="60" y="30" width="80" height="68" rx="22" fill={`url(#cubo-${id})`} stroke={TRAZO} />
      <rect x="62.5" y="32.5" width="75" height="63" rx="20" fill="none" stroke="#FFFFFF" strokeOpacity="0.9" />
      <rect x="80" y="48" width="40" height="10" rx="2" fill="#1C2340" />
      <rect x="86" y="51.5" width="28" height="3" rx="1" fill="#5A6390" />
      <rect x="86" y="68" width="28" height="10" rx="5" fill="#1C2340" />
      <rect x="91" y="71.75" width="18" height="2.5" rx="1.25" fill="#5A6390" />
    </svg>
  );
}

/** Soporte de auto: el celular de frente sujeto por los brazos, el brazo y la pinza para la rejilla. */
function SoporteAuto({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`pantalla-${id}`} colores={PANTALLA} />
        <Degrade id={`soporte-${id}`} colores={['#3A3F55', '#1B1F30']} />
      </defs>
      <Sombra ancho={46} y={226} />
      <rect x="94" y="170" width="12" height="40" rx="4" fill={`url(#soporte-${id})`} />
      <rect x="72" y="206" width="56" height="14" rx="7" fill={`url(#soporte-${id})`} />
      <rect x="62" y="24" width="76" height="156" rx="17" fill="#1C223F" stroke="rgba(1,20,70,0.25)" />
      <rect x="66" y="28" width="68" height="148" rx="14" fill={`url(#pantalla-${id})`} />
      <rect x="88" y="34" width="24" height="7" rx="3.5" fill="#05081A" />
      <rect x="50" y="88" width="16" height="44" rx="6" fill={`url(#soporte-${id})`} />
      <rect x="134" y="88" width="16" height="44" rx="6" fill={`url(#soporte-${id})`} />
      <rect x="80" y="172" width="40" height="10" rx="5" fill={`url(#soporte-${id})`} />
    </svg>
  );
}

/** Micrófono inalámbrico de solapa: el transmisor con su rejilla y el receptor que va al celular. */
function Microfono({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`cuerpo-${id}`} colores={['#3A3F55', '#1B1F30']} />
        <Degrade id={`pata-${id}`} colores={['#C3C8D6', '#F4F5F9', '#B6BCCC']} y2={0} />
      </defs>
      <Sombra ancho={64} y={196} />
      <rect x="34" y="62" width="64" height="124" rx="18" fill={`url(#cuerpo-${id})`} stroke="rgba(255,255,255,0.14)" />
      <circle cx="66" cy="96" r="20" fill="#2A3150" />
      {[-10, 0, 10].flatMap((dx) => [-10, 0, 10].map((dy) => (
        <circle key={`${dx}${dy}`} cx={66 + dx} cy={96 + dy} r="2.4" fill="#05081A" />
      )))}
      <circle cx="66" cy="150" r="3" fill="#9BE37A" />
      <rect x="116" y="96" width="46" height="70" rx="12" fill={`url(#cuerpo-${id})`} stroke="rgba(255,255,255,0.14)" />
      <circle cx="139" cy="124" r="3" fill="#7FD4FF" />
      <rect x="131" y="166" width="16" height="16" rx="4" fill={`url(#pata-${id})`} stroke="rgba(1,20,70,0.2)" strokeWidth="0.8" />
    </svg>
  );
}

/** Localizador de llavero: el disco con su parlante y la argolla. */
function Localizador({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <radialGradient id={`disco-${id}`} cx="0.38" cy="0.32" r="0.8">
          <stop offset="0" stopColor="#FFFFFF" />
          <stop offset="1" stopColor="#DDE1EE" />
        </radialGradient>
      </defs>
      <Sombra ancho={52} y={206} />
      <circle cx="100" cy="58" r="20" fill="none" stroke="#B6BCCC" strokeWidth="5" />
      <rect x="90" y="72" width="20" height="40" rx="7" fill="#585E9F" />
      <circle cx="100" cy="146" r="54" fill={`url(#disco-${id})`} stroke={TRAZO} />
      <circle cx="100" cy="146" r="44" fill="none" stroke="rgba(1,20,70,0.08)" strokeWidth="1.2" />
      <circle cx="100" cy="146" r="9" fill="none" stroke="rgba(1,20,70,0.22)" strokeWidth="2" />
    </svg>
  );
}

/** Teclado visto desde arriba en perspectiva leve: la base y sus filas de teclas con la barra espaciadora. */
function Teclado({ id }) {
  const filas = [[12, 0], [11, 6], [10, 11], [9, 16]];
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs><Degrade id={`base-${id}`} colores={CARCASA} /></defs>
      <Sombra ancho={86} y={176} />
      <rect x="14" y="80" width="172" height="92" rx="12" fill={`url(#base-${id})`} stroke={TRAZO} />
      <rect x="16.5" y="82.5" width="167" height="87" rx="10" fill="none" stroke="#FFFFFF" strokeOpacity="0.9" />
      {filas.flatMap(([n, sangria], f) => Array.from({ length: n }, (_, i) => (
        <rect key={`${f}-${i}`} x={24 + sangria + i * 13.2} y={90 + f * 15} width="11" height="11" rx="2.5"
          fill="#FFFFFF" stroke="rgba(1,20,70,0.18)" strokeWidth="0.8" />
      )))}
      <rect x="62" y="150" width="76" height="11" rx="2.5" fill="#FFFFFF" stroke="rgba(1,20,70,0.18)" strokeWidth="0.8" />
    </svg>
  );
}

/** Batería externa: el cuerpo, sus luces de carga y los puertos arriba. */
function Bateria({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`cuerpo-${id}`} colores={['#3A3F55', '#1B1F30']} />
      </defs>
      <Sombra ancho={46} y={222} />
      <rect x="56" y="36" width="88" height="182" rx="18" fill={`url(#cuerpo-${id})`} stroke="rgba(255,255,255,0.14)" />
      <rect x="60" y="40" width="80" height="174" rx="15" fill="none" stroke="#FFFFFF" strokeOpacity="0.08" />
      <rect x="78" y="26" width="18" height="10" rx="3" fill="#1C2340" />
      <rect x="104" y="27" width="16" height="9" rx="4.5" fill="#1C2340" />
      {[0, 1, 2, 3].map((i) => (
        <circle key={i} cx={85 + i * 10} cy="186" r="2.6" fill="#9BE37A" fillOpacity={i < 3 ? 1 : 0.25} />
      ))}
      <path d="M103 98l-12 20h10l-4 18 14-22h-10z" fill="#C6CB36" fillOpacity="0.85" />
    </svg>
  );
}

/** Juego de consola: la caja del disco de canto, con la tapa y la franja de arriba. */
function Juego({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`caja-${id}`} colores={['#2B3670', '#141B3C']} />
        <Degrade id={`portada-${id}`} colores={['#585E9F', '#2B3670']} />
      </defs>
      <Sombra ancho={56} y={222} />
      <rect x="60" y="22" width="100" height="196" rx="6" fill="#0F1430" />
      <rect x="44" y="26" width="104" height="192" rx="8" fill={`url(#caja-${id})`} stroke="rgba(255,255,255,0.12)" />
      <rect x="44" y="26" width="104" height="26" rx="8" fill="#0A0F26" />
      <rect x="54" y="62" width="84" height="146" rx="4" fill={`url(#portada-${id})`} />
      <circle cx="96" cy="130" r="30" fill="none" stroke="#FFFFFF" strokeOpacity="0.25" strokeWidth="2" />
      <circle cx="96" cy="130" r="8" fill="#FFFFFF" fillOpacity="0.25" />
    </svg>
  );
}

/** Reproductor para el televisor: el stick con su conector HDMI y el control remoto al lado. */
function Streaming({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs>
        <Degrade id={`cuerpo-${id}`} colores={['#3A3F55', '#1B1F30']} />
        <Degrade id={`pata-${id}`} colores={['#C3C8D6', '#F4F5F9', '#B6BCCC']} y2={0} />
      </defs>
      <Sombra ancho={66} y={214} />
      <rect x="38" y="84" width="38" height="104" rx="9" fill={`url(#cuerpo-${id})`} stroke="rgba(255,255,255,0.14)" />
      <rect x="48" y="68" width="18" height="18" rx="3" fill={`url(#pata-${id})`} stroke="rgba(1,20,70,0.2)" strokeWidth="0.8" />
      <rect x="110" y="44" width="48" height="164" rx="24" fill={`url(#cuerpo-${id})`} stroke="rgba(255,255,255,0.14)" />
      <circle cx="134" cy="88" r="16" fill="none" stroke="#5A6390" strokeWidth="3" />
      <circle cx="134" cy="88" r="7" fill="#2A3150" />
      <circle cx="134" cy="62" r="4" fill="#7FD4FF" fillOpacity="0.7" />
      {[0, 1, 2].map((f) => [0, 1].map((c) => (
        <circle key={`${f}${c}`} cx={124 + c * 20} cy={124 + f * 20} r="5" fill="#2A3150" />
      )))}
    </svg>
  );
}

/** Alexa para el auto: la barra con su luz azul, sobre la pinza para la rejilla. */
function AlexaAuto({ id }) {
  return (
    <svg viewBox="0 0 200 240" className="h-full w-full" aria-hidden="true">
      <defs><Degrade id={`cuerpo-${id}`} colores={['#3A3F55', '#1B1F30']} /></defs>
      <Sombra ancho={68} y={170} />
      <rect x="88" y="132" width="24" height="34" rx="5" fill="#2A3150" />
      <rect x="28" y="86" width="144" height="50" rx="25" fill={`url(#cuerpo-${id})`} stroke="rgba(255,255,255,0.14)" />
      <path d="M48 128h104" stroke="#7FD4FF" strokeWidth="3.5" strokeLinecap="round" />
      <circle cx="62" cy="106" r="5" fill="#2A3150" />
      <circle cx="138" cy="106" r="5" fill="#2A3150" />
    </svg>
  );
}

const DIBUJOS = {
  cargador: Cargador, vidrio: Vidrio, protector_camara: ProtectorCamara, funda: Funda, cable: Cable, parlante: Parlante, control: Control,
  tablet: Tablet, reloj: Reloj, audifonos: Audifonos, audifonos_diadema: AudifonosDiadema, lapiz: Lapiz, mouse: Mouse,
  monitor: Monitor, ventilador_cuello: VentiladorCuello,
  protector_reloj: ProtectorReloj, protector_tablet: ProtectorTablet, protector_laptop: ProtectorLaptop,
  funda_airpods: FundaAirpods, funda_tablet: FundaTablet, funda_laptop: FundaLaptop,
  cargador_auto: CargadorAuto, soporte_auto: SoporteAuto, microfono: Microfono, localizador: Localizador,
  teclado: Teclado, bateria: Bateria, juego: Juego, streaming: Streaming, alexa_auto: AlexaAuto,
};

// Las formas sin dibujo propio (y «otro») usan un ícono
const ICONOS = { auto: Voice };

/**
 * `visual`: { forma, etiqueta, modelo } de la ficha del accesorio (modelo: el equipo que nombra, «iPhone 15 Pro Max») o, en un producto Apple, { forma, alto_mm, ancho_mm } o
 * { forma, variante } (ModeloReferencia::visual).
 */
export default function AccesorioVisual({ visual }) {
  const id = useId().replace(/:/g, '');
  const Dibujo = DIBUJOS[visual?.forma];
  if (Dibujo) {
    return (
      <Dibujo id={id} etiqueta={visual.etiqueta} magsafe={visual.etiqueta === 'MagSafe'} modelo={visual.modelo}
        altoMm={visual.alto_mm ?? undefined} anchoMm={visual.ancho_mm ?? undefined} variante={visual.variante} />
    );
  }
  const Icono = ICONOS[visual?.forma] ?? Package;
  return (
    <div className="grid h-full w-full place-items-center">
      <Icono className="h-1/3 w-1/3" strokeWidth={1.1} style={{ color: 'var(--ab-navy)' }} />
    </div>
  );
}
