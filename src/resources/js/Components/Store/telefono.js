/**
 * Cómo se ve por fuera el iPhone que nombra el accesorio (el primero: «iPhone 12 y iPhone 12 Pro» → el 12): dónde van
 * las cámaras atrás y qué tiene el frente (botón de inicio, muesca o isla). Null si no nombra un iPhone.
 */
export function telefono(nombre) {
  const m = /iPhone\s+(\d+|XS|XR|X|SE)s?(?:\s*\([^)]*\))?\s*(Pro Max|Pro|Plus|Max|mini|Air|e\b)?/i.exec(nombre ?? '');
  if (!m) return null;
  const gen = m[1].toUpperCase();
  const v = (m[2] ?? '').toLowerCase();
  const n = /^\d+$/.test(gen) ? Number(gen) : gen === 'SE' ? 8 : 10; // X, XS y XR son la 10.ª generación
  const pro = v.startsWith('pro');
  const camaras =
    gen === 'XR' || gen === 'SE' || v === 'e' || n <= 6 || (n <= 8 && v !== 'plus') ? 'una'
      : n <= 8 ? 'horizontal'                 // 7 Plus y 8 Plus
        : v === 'air' ? 'meseta_una'          // 17 Air: barra de lado a lado con una cámara
          : pro && n >= 17 ? 'meseta_triple'  // 17 Pro y Pro Max
            : pro && n >= 11 ? 'triple'
              : n === 10 || n >= 16 ? 'vertical' // X, XS, XS Max, 16 y 17: píldora vertical
                : n <= 12 ? 'cuadro_vertical'    // 11 y 12: dos lentes en columna dentro del cuadro
                  : 'diagonal';                  // 13, 14 y 15
  const frente = n <= 8 ? 'boton' : (n >= 15 && v !== 'e') || (n === 14 && pro) ? 'isla' : 'muesca';
  return { camaras, frente, lidar: pro && n >= 12 };
}
