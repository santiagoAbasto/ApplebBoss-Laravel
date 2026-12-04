import { useState } from 'react';
import { esClaro, tonoDe } from '@/Components/Store/tonosColor';

/**
 * El color elegido de un modelo y su foto. Al abrir es el de la foto del modelo (`color_foto`, si esa foto es la de
 * uno de sus colores); al tocar otro color con foto oficial (`fotos_colores`), cambia.
 */
export function useColorModelo(modelo) {
  const [tocado, setTocado] = useState(null);
  const fotos = modelo.fotos_colores ?? {};
  // Si la columna cambia de modelo y el nuevo no tiene ese color, vuelve a su foto
  const elegido = fotos[tocado] ? tocado : (modelo.color_foto ?? null);

  return { elegido, elegir: setTocado, conFoto: fotos[tocado] ? { ...modelo, imagen: fotos[tocado] } : modelo };
}

// Selector de color: una fila de círculos alineada con el texto; el elegido lleva un anillo fino separado del color
// (el mismo anillo, más grueso, marca el foco del teclado). El que tiene foto oficial es un botón; el que no, queda
// como muestra. Cada celda es el círculo más su separación: la separación se achica en columnas angostas para que seis
// colores entren en una fila hasta en un celular de 320 px, y la fila se parte solo si ni así entran.
export default function ColoresModelo({ modelo, elegido, onElegir, grande = false }) {
  const colores = modelo.specs.colores_disponibles ?? [];
  const fotos = modelo.fotos_colores ?? {};
  const punto = grande ? 'h-[22px] w-[22px]' : 'h-4 w-4';
  const celda = `grid items-center justify-items-start ${grande ? 'h-10' : 'h-8'}`;

  return (
    <ul className="flex min-w-0 flex-wrap" aria-label={`Colores: ${colores.join(', ')}`}>
      {colores.map((c) => {
        const tono = tonoDe(c, modelo.nombre);
        if (!tono) return null;
        const activo = elegido === c;
        const muestra = (
          <span aria-hidden="true"
            className={`block rounded-full outline outline-offset-2 transition-[outline-color,transform] duration-200 group-active:scale-90 group-focus-visible:outline-2 group-focus-visible:outline-[color:var(--ab-periwinkle)] motion-reduce:transition-none ${punto} ${activo ? 'outline-[1.5px] outline-[color:var(--ab-navy)]' : 'outline-[1.5px] outline-transparent'}`}
            style={{
              background: tono,
              boxShadow: `inset 0 0 0 1px ${esClaro(tono) ? 'rgba(1,20,70,0.18)' : 'rgba(0,0,0,0.08)'}, inset 0 1px 2px rgba(0,0,0,0.16)`,
            }} />
        );
        return (
          <li key={c} title={c} className={`grow ${grande ? 'max-w-[36px] basis-[30px]' : 'max-w-[28px] basis-[21px]'}`}>
            {fotos[c] ? (
              <button type="button" onClick={() => onElegir(c)} aria-pressed={activo} aria-label={`Ver el ${modelo.nombre} en ${c}`}
                className={`group w-full cursor-pointer outline-none ${celda}`} style={{ WebkitTapHighlightColor: 'transparent' }}>
                {muestra}
              </button>
            ) : <span className={celda}>{muestra}</span>}
          </li>
        );
      })}
    </ul>
  );
}
