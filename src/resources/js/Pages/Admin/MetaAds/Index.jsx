import { Head, router, useForm } from '@inertiajs/react';
import { route } from 'ziggy-js';
import { useState } from 'react';
import { CircleAlert, Download, Megaphone, Receipt, Upload, Wallet } from 'lucide-react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Button, Card, Field, Input, PageHeader, Toast, bsFmt, buttonCls, useToast } from '@/Components/Admin/ui';

// Marketing → Meta Ads (solo administradores). Dos fuentes que no se mezclan: lo que Meta dice (su informe importado)
// y las ventas reales del panel (notas con origen Meta y pedidos web pagados). Los números salen de App\Support\Meta\TableroMeta.

const num = (n) => (Number(n) || 0).toLocaleString('es-BO');
const bs = (n) => (n === null || n === undefined ? '—' : bsFmt(n));
const veces = (n) => (n === null || n === undefined ? '—' : `${Number(n).toLocaleString('es-BO', { maximumFractionDigits: 2 })}×`);

function Cifra({ titulo, valor, pie, fuerte = false }) {
  return (
    <div className={`rounded-xl p-4 ${fuerte ? 'bg-[#011446] text-white' : 'bg-slate-50'}`}>
      <p className={`text-[12px] font-semibold ${fuerte ? 'text-white/70' : 'text-slate-500'}`}>{titulo}</p>
      <p className="mt-1.5 text-[22px] font-extrabold leading-none tabular-nums">{valor}</p>
      {pie && <p className={`mt-1.5 text-[11px] ${fuerte ? 'text-white/60' : 'text-slate-500'}`}>{pie}</p>}
    </div>
  );
}

function Tabla({ columnas, filas, vacio = 'Sin datos en este período.' }) {
  if (!filas?.length) return <p className="text-sm text-slate-500">{vacio}</p>;
  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[560px] text-sm">
        <thead>
          <tr className="border-b border-slate-200 text-left text-[11px] font-semibold uppercase tracking-wide text-slate-500">
            {columnas.map((c) => <th key={c.k} className={`py-2 pr-3 ${c.num ? 'text-right' : ''}`}>{c.t}</th>)}
          </tr>
        </thead>
        <tbody>
          {filas.map((f, i) => (
            <tr key={i} className="border-b border-slate-100 last:border-0">
              {columnas.map((c) => (
                <td key={c.k} className={`py-2 pr-3 ${c.num ? 'text-right tabular-nums' : ''}`}>{c.f ? c.f(f[c.k], f) : (f[c.k] ?? '—')}</td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function Importar({ tipo, titulo, ayuda }) {
  const form = useForm({ tipo, archivo: null });
  return (
    <form className="rounded-xl border border-slate-200 p-4"
      onSubmit={(e) => { e.preventDefault(); form.post(route('admin.meta-ads.importar'), { forceFormData: true, preserveScroll: true, onSuccess: () => form.reset('archivo') }); }}>
      <p className="text-sm font-semibold text-slate-900">{titulo}</p>
      <p className="mt-1 text-xs leading-relaxed text-slate-500">{ayuda}</p>
      <div className="mt-3 flex flex-wrap items-center gap-2">
        <input type="file" accept=".csv,text/csv" aria-label={titulo} onChange={(e) => form.setData('archivo', e.target.files?.[0] ?? null)}
          className="text-sm file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm file:font-semibold" />
        <Button type="submit" variant="primary" disabled={!form.data.archivo || form.processing}>
          <Upload className="mr-1.5 inline h-4 w-4" />{form.processing ? 'Importando…' : 'Importar'}
        </Button>
      </div>
      {(form.errors.archivo || form.errors.tipo) && <p className="mt-2 text-xs font-semibold text-red-600">{form.errors.archivo || form.errors.tipo}</p>}
    </form>
  );
}

export default function Index({ periodo, ajustes, datos, medicion, feed }) {
  const [toast] = useToast();
  const [rango, setRango] = useState(periodo);
  const form = useForm({ presupuesto: ajustes.presupuesto ?? '', desde: ajustes.desde ?? '', hasta: ajustes.hasta ?? '' });
  const m = datos.meta;
  const c = datos.conciliado;
  const p = datos.presupuesto;
  const usado = p.total ? Math.min(100, Math.round((p.gastado / p.total) * 100)) : 0;
  const exportar = (tipo) => route('admin.meta-ads.exportar', { ...periodo, tipo });

  return (
    <AdminLayout title="Meta Ads">
      <Head title="Meta Ads" />
      <Toast toast={toast} />
      <PageHeader
        title="Meta Ads"
        subtitle="Lo que Meta dice de sus anuncios y lo que de verdad se vendió, por separado. Las ventas que cuentan son las notas del panel con origen Meta y los pedidos web pagados que llegaron desde un anuncio."
        actions={(
          <form className="flex flex-wrap items-end gap-2" onSubmit={(e) => { e.preventDefault(); router.get(route('admin.meta-ads.index'), rango, { preserveScroll: true }); }}>
            <label className="text-xs font-semibold text-slate-600">Desde<Input type="date" value={rango.desde} onChange={(e) => setRango({ ...rango, desde: e.target.value })} /></label>
            <label className="text-xs font-semibold text-slate-600">Hasta<Input type="date" value={rango.hasta} onChange={(e) => setRango({ ...rango, hasta: e.target.value })} /></label>
            <Button type="submit">Ver</Button>
            <a className={buttonCls('secondary')} href={exportar('dia')}><Download className="mr-1.5 inline h-4 w-4" />Por día</a>
            <a className={buttonCls('secondary')} href={exportar('anuncio')}><Download className="mr-1.5 inline h-4 w-4" />Por anuncio</a>
          </form>
        )}
      />

      <div className="mt-6 grid gap-4 xl:grid-cols-2">
        <Card title="Meta dice (atribuido)" subtitle={`Del informe importado. Sirve para comparar anuncios, no para saber si se gana plata.${m.ultimo_dia ? ` Último día importado: ${m.ultimo_dia}.` : ''}`}
          actions={<Megaphone className="h-5 w-5 text-slate-400" />}>
          <div className="grid gap-3 sm:grid-cols-3">
            <Cifra titulo="Gasto" valor={bs(m.gasto)} />
            <Cifra titulo="Conversaciones" valor={num(m.conversaciones)} pie={m.conversaciones ? `${bs(m.gasto / m.conversaciones)} cada una` : null} />
            <Cifra titulo="Impresiones" valor={num(m.impresiones)} pie={`${num(m.clics)} clics en el enlace`} />
            <Cifra titulo="Compras atribuidas" valor={num(m.compras)} pie={m.valor_compras ? `${bs(m.valor_compras)} según Meta` : 'Solo con el píxel funcionando'} />
          </div>
        </Card>

        <Card title="Apple Boss (ventas reales)" subtitle="Una venta = una nota del panel. Un pedido web enlazado a su nota se cuenta una sola vez."
          actions={<Receipt className="h-5 w-5 text-slate-400" />}>
          <div className="grid gap-3 sm:grid-cols-3">
            <Cifra titulo="Ventas confirmadas" valor={num(c.ventas)} pie={`${num(c.notas)} notas · ${num(c.ventas - c.notas)} pedidos web`} />
            <Cifra titulo="Facturado" valor={bs(c.facturado)} />
            <Cifra titulo="Costo por venta" valor={bs(c.costo_por_venta)} />
            <Cifra titulo="ROAS" valor={veces(c.roas)} pie="Facturado ÷ gasto" />
            <Cifra titulo="Capital recuperado" valor={bs(c.capital_recuperado)} pie="Lo invertido en lo vendido" />
            <Cifra fuerte titulo="Utilidad después de publicidad" valor={bs(c.utilidad)}
              pie={`Ganancia ${bs(c.ganancia_neta)} − comisiones ${bs(c.comisiones)} − envíos ${bs(c.envios)} − gasto ${bs(m.gasto)}`} />
          </div>
        </Card>
      </div>

      {(datos.avisos.pedidos_sin_nota > 0 || datos.avisos.registro_sin_nota > 0) && (
        <div className="mt-4 flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="status">
          <CircleAlert className="h-5 w-5 shrink-0" />
          <div className="space-y-1">
            {datos.avisos.pedidos_sin_nota > 0 && (
              <p>{num(datos.avisos.pedidos_sin_nota)} pedidos web pagados de Meta ({bs(datos.avisos.facturado_sin_nota)}) no tienen nota de venta: cuentan como venta, pero su ganancia no entra en la utilidad hasta cargar la nota con el código del pedido.</p>
            )}
            {datos.avisos.registro_sin_nota > 0 && (
              <p>{num(datos.avisos.registro_sin_nota)} filas de la planilla dicen «pagado» o «entregado» sin una nota del panel que las respalde: no se cuentan.</p>
            )}
          </div>
        </div>
      )}

      <div className="mt-4 grid gap-4 xl:grid-cols-3">
        <Card title="Presupuesto global" subtitle="Todo Meta, WhatsApp y web juntos. No se mueve solo: cada cambio se decide." actions={<Wallet className="h-5 w-5 text-slate-400" />}>
          {p.total === null ? (
            <p className="text-sm text-slate-500">Carga el presupuesto aprobado abajo, en «Presupuesto y fechas».</p>
          ) : (
            <>
              <p className="text-sm text-slate-600">Gastado {bs(p.gastado)} de {bs(p.total)} · quedan <strong>{bs(p.restante)}</strong></p>
              <div className="mt-3 h-3 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuenow={usado} aria-valuemin={0} aria-valuemax={100} aria-label="Presupuesto usado">
                <div className={`h-full ${usado >= 90 ? 'bg-rose-500' : 'bg-[#011446]'}`} style={{ width: `${usado}%` }} />
              </div>
            </>
          )}
        </Card>
        <Card title="Medición en la web" subtitle="Píxel con consentimiento y compras por la API de conversiones.">
          <ul className="space-y-1.5 text-sm text-slate-700">
            <li>Píxel: <strong>{medicion.pixel ? 'cargado' : 'sin ID (apagado)'}</strong></li>
            <li>API de conversiones: <strong>{medicion.capi ? 'lista' : 'apagada (falta el ID o el token)'}</strong></li>
            <li>Compras enviadas: {num(medicion.eventos?.enviado)} · con error: {num((medicion.eventos?.error ?? 0) + (medicion.eventos?.fallido ?? 0))}</li>
            {medicion.ultimo_error && <li className="text-xs text-rose-700">Último error: {medicion.ultimo_error}</li>}
          </ul>
        </Card>
        <Card title="Catálogo para Meta" subtitle="Se arma en el momento desde el inventario. Meta lo lee cada hora cuando se cree el catálogo.">
          <p className="text-sm text-slate-700"><strong>{num(feed.productos)}</strong> productos en el feed.</p>
          <p className="mt-1 break-all text-xs text-slate-500">{feed.url}</p>
          {Object.keys(feed.excluidos ?? {}).length > 0 && (
            <p className="mt-2 text-xs text-slate-500">Quedan afuera: {Object.entries(feed.excluidos).map(([motivo, n]) => `${n} ${motivo}`).join(' · ')}.</p>
          )}
        </Card>
      </div>

      <Card className="mt-4" title="Por anuncio" subtitle="Gasto y conversaciones de Meta junto a las ventas reales cargadas con ese nombre de anuncio. Antes de concluir, al menos 30 conversaciones por anuncio.">
        <Tabla filas={datos.por_anuncio} columnas={[
          { k: 'anuncio', t: 'Anuncio' },
          { k: 'gasto', t: 'Gasto', num: true, f: bs },
          { k: 'conversaciones', t: 'Conversaciones', num: true, f: num },
          { k: 'costo_por_conversacion', t: 'Bs por conversación', num: true, f: bs },
          { k: 'compras_atribuidas', t: 'Compras (Meta)', num: true, f: num },
          { k: 'ventas', t: 'Ventas reales', num: true, f: num },
          { k: 'facturado', t: 'Facturado', num: true, f: bs },
          { k: 'costo_por_venta', t: 'Costo por venta', num: true, f: bs },
        ]} />
      </Card>

      <Card className="mt-4" title="Por día">
        <Tabla filas={datos.por_dia} columnas={[
          { k: 'fecha', t: 'Día' },
          { k: 'gasto', t: 'Gasto', num: true, f: bs },
          { k: 'impresiones', t: 'Impresiones', num: true, f: num },
          { k: 'conversaciones', t: 'Conversaciones', num: true, f: num },
          { k: 'compras_atribuidas', t: 'Compras (Meta)', num: true, f: num },
          { k: 'ventas', t: 'Ventas reales', num: true, f: num },
          { k: 'facturado', t: 'Facturado', num: true, f: bs },
        ]} />
      </Card>

      <div className="mt-4 grid gap-4 xl:grid-cols-2">
        <Card title="Por plataforma (Meta)">
          <Tabla filas={datos.por_plataforma} columnas={[
            { k: 'plataforma', t: 'Plataforma' }, { k: 'gasto', t: 'Gasto', num: true, f: bs },
            { k: 'conversaciones', t: 'Conversaciones', num: true, f: num }, { k: 'compras', t: 'Compras', num: true, f: num },
          ]} />
        </Card>
        {[['por_canal', 'Por canal de cierre'], ['por_ciudad', 'Por ciudad'], ['por_vendedor', 'Por vendedor']].map(([k, t]) => (
          <Card key={k} title={t}>
            <Tabla filas={datos[k]} columnas={[
              { k: 'clave', t: t.replace('Por ', '') }, { k: 'ventas', t: 'Ventas', num: true, f: num },
              { k: 'facturado', t: 'Facturado', num: true, f: bs }, { k: 'ganancia', t: 'Ganancia neta', num: true, f: bs },
            ]} />
          </Card>
        ))}
      </div>

      <Card className="mt-4" title="Conversaciones con interés (planilla)" subtitle={`${num(datos.registro.filas)} filas en el período. Lo que no terminó en venta y por qué.`}>
        <div className="grid gap-4 sm:grid-cols-2">
          <Tabla filas={Object.entries(datos.registro.por_estado).map(([estado, n]) => ({ estado, n }))} columnas={[{ k: 'estado', t: 'Estado' }, { k: 'n', t: 'Filas', num: true, f: num }]} vacio="Sin planilla importada." />
          <Tabla filas={Object.entries(datos.registro.perdidas).map(([motivo, n]) => ({ motivo, n }))} columnas={[{ k: 'motivo', t: 'Motivo de pérdida' }, { k: 'n', t: 'Filas', num: true, f: num }]} vacio="Sin pérdidas registradas." />
        </div>
      </Card>

      <div className="mt-4 grid gap-4 xl:grid-cols-3">
        <Importar tipo="insights" titulo="Informe de Meta (CSV)"
          ayuda="Administrador de anuncios → Informes: nivel anuncio, desglose por día (y si quieres por plataforma), gasto en BOB. Re-importar un día lo reemplaza." />
        <Importar tipo="registro" titulo="Registro de ventas (CSV)"
          ayuda="REGISTRO-VENTAS-META.csv completo. Reemplaza la planilla anterior; solo se guardan los últimos 4 dígitos del teléfono." />
        <form className="rounded-xl border border-slate-200 p-4" onSubmit={(e) => { e.preventDefault(); form.patch(route('admin.meta-ads.ajustes'), { preserveScroll: true }); }}>
          <p className="text-sm font-semibold text-slate-900">Presupuesto y fechas de la campaña</p>
          <div className="mt-3 grid gap-3 sm:grid-cols-3">
            <Field label="Presupuesto (Bs)" error={form.errors.presupuesto}>
              <Input type="number" min="0" step="1" value={form.data.presupuesto} onChange={(e) => form.setData('presupuesto', e.target.value)} />
            </Field>
            <Field label="Desde" error={form.errors.desde}><Input type="date" value={form.data.desde} onChange={(e) => form.setData('desde', e.target.value)} /></Field>
            <Field label="Hasta" error={form.errors.hasta}><Input type="date" value={form.data.hasta} onChange={(e) => form.setData('hasta', e.target.value)} /></Field>
          </div>
          <div className="mt-3 flex justify-end"><Button type="submit" variant="primary" disabled={form.processing}>Guardar</Button></div>
        </form>
      </div>
    </AdminLayout>
  );
}
