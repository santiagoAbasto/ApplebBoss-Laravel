import { BatteryMedium, CalendarDays, ScanSearch, Store, Truck } from 'lucide-react';
import { Badge, bsFmt } from '@/Components/Admin/ui';
import { usdFmt } from '@/Hooks/useDolar';
import { CondicionBadge } from '@/Components/Admin/condicion';
import { BateriaBadge, capacidadTexto, leerBateria } from '@/Components/Admin/celulares';
import { memoriaTexto } from '@/Components/Admin/computadoras';
import { bonito, util } from '@/Components/Admin/inventario';
import { nombreMes } from './historial';

// Piezas del historial de ventas del admin (solo el admin ve costos, procedencia e IMEI).

/** Monto en dólares. Recibe lo que devuelve enUsd(); «≈» cuando se usó el dólar de hoy. */
export function Usd({ valor, aprox, signo = '', className = '' }) {
  if (valor == null) return null;
  return (
    <span title={aprox ? 'Al dólar de hoy' : 'Al tipo de cambio de la venta'} className={`tabular-nums ${className}`}>
      {aprox ? '≈ ' : ''}{signo}{usdFmt(Math.abs(valor))}
    </span>
  );
}

/** Condición, capacidad, color, batería, procedencia y, si la búsqueda entró por ahí, el IMEI o la serie. */
export function DetalleVendido({ fila, tipo }) {
  const specs = [
    capacidadTexto(fila.capacidad),
    util(fila.ram) && `${memoriaTexto(fila.ram)} RAM`,
    util(fila.color) && bonito(fila.color),
  ].filter(Boolean).join(' · ');
  const conBateria = fila.condicion !== 'Nuevo' && leerBateria(fila.bateria).pct != null;

  return (
    <>
      <div className="mt-1 flex flex-wrap items-center gap-1">
        <Badge tone={tipo.tone}>{tipo.label}</Badge>
        <CondicionBadge condicion={fila.condicion} />
        {conBateria && (
          <span className="inline-flex items-center text-slate-400" title="Salud de la batería">
            <BatteryMedium className="h-3.5 w-3.5" aria-label="Batería" /><BateriaBadge valor={fila.bateria} />
          </span>
        )}
      </div>
      {specs && <p className="mt-1 text-xs text-slate-500">{specs}</p>}
      {fila.enInventario && (
        <p className={`mt-1 flex items-start gap-1 text-[11px] ${fila.esProveedor ? 'font-semibold text-amber-700' : 'text-slate-400'}`}>
          {fila.esProveedor ? <Truck className="mt-px h-3.5 w-3.5 shrink-0" /> : <Store className="mt-px h-3.5 w-3.5 shrink-0" />}
          <span>
            {fila.esProveedor ? `Del proveedor${fila.proveedor ? ` ${fila.proveedor}` : ''}` : 'De la tienda'}
            {fila.procedencia && <span className="font-normal text-slate-400" title="Procedencia"> · {fila.procedencia}</span>}
          </span>
        </p>
      )}
      {fila.hallazgo && (
        <p className="mt-1.5 inline-flex items-center gap-1 whitespace-nowrap rounded-md bg-[#585E9F]/10 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-[#3F4585]">
          <ScanSearch className="h-3.5 w-3.5 shrink-0" /> {fila.hallazgo.etiqueta} {fila.hallazgo.valor}
        </p>
      )}
    </>
  );
}

const plural = (n, uno, varios) => `${n.toLocaleString('es-BO')} ${n === 1 ? uno : varios}`;

/** Monto del mes en su columna: bolivianos arriba, dólares abajo, como las filas de venta. */
function CeldaMes({ bs, usd, aprox, signo = '', tone, children }) {
  return (
    <td className="whitespace-nowrap px-4 py-3 text-right tabular-nums">
      <p className={`font-extrabold ${tone}`}>{signo}{bsFmt(bs)}</p>
      <p className="mt-0.5 text-[11px] font-semibold text-slate-400"><Usd valor={usd} aprox={aprox} signo={signo} /></p>
      {children}
    </td>
  );
}

/** Fila de encabezado de un mes con sus totales (de todo el mes filtrado, no solo de lo que se ve), cada uno bajo su columna. */
export function EncabezadoMes({ clave, t }) {
  return (
    <tr className="border-t-2 border-[#585E9F]/20 bg-[#585E9F]/[0.06] align-middle">
      <td className="whitespace-nowrap px-5 py-3">
        <p className="flex items-center gap-2 text-sm font-extrabold text-[#011446]">
          <CalendarDays className="h-4 w-4 text-[#585E9F]" /> {nombreMes(clave)}
        </p>
      </td>
      <td className="whitespace-nowrap px-4 py-3 text-xs font-semibold text-slate-500" colSpan={4}>
        {plural(t.ventas, 'venta', 'ventas')} · {plural(t.productos, 'producto', 'productos')}
      </td>
      <CeldaMes bs={t.bs.costo} usd={t.usd?.costo} aprox={t.aprox} tone="text-slate-500" />
      <CeldaMes bs={t.bs.cobrado} usd={t.usd?.cobrado} aprox={t.aprox} tone="text-slate-900" />
      {/* Ganancia neta del mes: lo vendido bajo el costo ya está restado y se avisa debajo */}
      <CeldaMes bs={Math.abs(t.bs.ganancia)} usd={t.usd && Math.abs(t.usd.ganancia)} aprox={t.aprox} signo={t.bs.ganancia < 0 ? '−' : '+'}
        tone={t.bs.ganancia < 0 ? 'text-rose-600' : 'text-emerald-700'}>
        {t.bs.perdidas > 0 && (
          <p className="mt-1 text-[11px] font-semibold text-rose-600" title="Ventas que dejaron menos que su costo">Incluye −{bsFmt(t.bs.perdidas)} bajo el costo</p>
        )}
      </CeldaMes>
      <td />
    </tr>
  );
}
