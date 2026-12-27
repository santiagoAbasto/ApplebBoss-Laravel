import { DollarSign } from 'lucide-react';

/** Píldora con el dólar paralelo del momento. Recibe lo que devuelve useDolar(). */
export default function DolarEnVivo({ dolar, className = '' }) {
  if (!dolar) {
    return (
      <span className={`inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-500 ${className}`}>
        <DollarSign className="h-3.5 w-3.5" /> Dólar: leyendo…
      </span>
    );
  }
  const enVivo = dolar.origen === 'live';
  const hora = dolar.momento ? new Date(dolar.momento).toLocaleTimeString('es-BO', { hour: '2-digit', minute: '2-digit' }) : null;
  return (
    <span title={`Dólar paralelo · dolarbluebolivia.click${hora ? ` · medido a las ${hora}` : ''}`}
      className={`inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-xs font-semibold ${enVivo ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800'} ${className}`}>
      <span className={`h-2 w-2 rounded-full ${enVivo ? 'animate-pulse bg-emerald-500' : 'bg-amber-500'}`} aria-hidden="true" />
      Dólar Bs {Number(dolar.compra).toFixed(2)}
      <span className="font-normal opacity-70">· cobro Bs {Number(dolar.cobro).toFixed(2)}</span>
      {!enVivo && <span className="font-normal">· último conocido</span>}
    </span>
  );
}
