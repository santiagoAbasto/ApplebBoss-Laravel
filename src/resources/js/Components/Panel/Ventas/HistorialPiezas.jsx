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

function Cifra({ label, bs, usd, aprox, signo = '', tone = 'text-slate-900' }) {
  return (
    <p className="whitespace-nowrap text-xs text-slate-500">
      {label} <span className={`font-bold tabular-nums ${tone}`}>{signo}{bsFmt(bs)}</span>
      {usd != null && <span className="text-slate-400"> · <Usd valor={usd} aprox={aprox} signo={signo} /></span>}
    </p>
  );
}

const plural = (n, uno, varios) => `${n.toLocaleString('es-BO')} ${n === 1 ? uno : varios}`;

/** Fila de encabezado de un mes con sus totales (de todo el mes filtrado, no solo de lo que se ve). */
export function EncabezadoMes({ clave, t, colSpan }) {
  return (
    <tr className="bg-[#011446]/[0.04]">
      <td colSpan={colSpan} className="p-0">
        {/* sticky: en celular la tabla se desliza de lado y el resumen del mes queda a la vista */}
        <div className="sticky left-0 flex max-w-[calc(100vw-2.5rem)] flex-wrap items-center gap-x-5 gap-y-1 px-5 py-2.5">
          <p className="flex items-center gap-2 text-sm font-extrabold text-[#011446]">
            <CalendarDays className="h-4 w-4 text-[#585E9F]" /> {nombreMes(clave)}
          </p>
          <p className="text-xs font-semibold text-slate-500">{plural(t.ventas, 'venta', 'ventas')} · {plural(t.productos, 'producto', 'productos')}</p>
          <Cifra label="Cobrado" bs={t.bs.cobrado} usd={t.usd?.cobrado} aprox={t.aprox} />
          <Cifra label="Ganancia" bs={t.bs.ganancia} usd={t.usd?.ganancia} aprox={t.aprox} signo="+" tone="text-emerald-700" />
          {t.bs.perdidas > 0 && (
            <Cifra label="Bajo el costo" bs={t.bs.perdidas} usd={t.usd?.perdidas} aprox={t.aprox} signo="−" tone="text-rose-600" />
          )}
        </div>
      </td>
    </tr>
  );
}
