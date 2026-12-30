import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link } from '@inertiajs/react';
import { route } from 'ziggy-js';
import { Fragment, useEffect, useMemo, useState } from 'react';
import axios from 'axios';
import {
  FileText, Pencil, Plus, Printer, Receipt, Search, ShoppingCart, TrendingDown, TrendingUp, Wallet, X,
} from 'lucide-react';
import { useAutoRefresh } from '@/Hooks/useAutoRefresh';
import { useDolar } from '@/Hooks/useDolar';
import { Badge, EmptyState, PageHeader, bsFmt, buttonCls, inputCls } from '@/Components/Admin/ui';

// Los equipos que entregó el cliente en permuta (pueden ser varios por venta)
const equiposPermuta = (venta) => (venta.equipos_recibidos ?? []).map((e) => e.equipo?.modelo || e.equipo?.nombre).filter(Boolean).join(', ');
import Compartir from '@/Components/Panel/Compartir';
import DolarEnVivo from '@/Components/Panel/DolarEnVivo';
import { DetalleVendido, EncabezadoMes, Usd } from '@/Components/Panel/Ventas/HistorialPiezas';
import {
  claveMes, coincide, datosUnidad, enUsd, mesesConVentas, nombreMes, totales,
} from '@/Components/Panel/Ventas/historial';

const TIPOS = {
  celular: { label: 'Celular', tone: 'blue' },
  computadora: { label: 'Computadora', tone: 'violet' },
  producto_apple: { label: 'Producto Apple', tone: 'amber' },
  producto_general: { label: 'Producto general', tone: 'slate' },
  servicio_tecnico: { label: 'Servicio técnico', tone: 'emerald' },
};

const fecha = (iso) => new Date(iso).toLocaleDateString('es-BO', { day: '2-digit', month: 'short', year: 'numeric' });
const hora = (iso) => new Date(iso).toLocaleTimeString('es-BO', { hour: '2-digit', minute: '2-digit' });

function Stat({ icon: Icon, label, value, usd, hint, tone = 'navy' }) {
  const tones = {
    navy: 'bg-[#011446]/[0.07] text-[#011446]',
    emerald: 'bg-emerald-50 text-emerald-700',
    rose: 'bg-rose-50 text-rose-600',
    lila: 'bg-[#585E9F]/10 text-[#585E9F]',
  };
  return (
    <div className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-[0_1px_2px_rgba(15,23,42,0.04)]">
      <div className="flex items-center gap-3">
        <span className={`grid h-10 w-10 shrink-0 place-items-center rounded-xl ${tones[tone]}`}><Icon className="h-5 w-5" /></span>
        <p className="text-[13px] font-semibold text-slate-500">{label}</p>
      </div>
      <p className="mt-4 text-[24px] font-extrabold leading-none tracking-tight text-slate-900">{value}</p>
      {usd && <p className="mt-1.5 text-sm font-bold text-slate-500">{usd}</p>}
      {hint && <p className="mt-2 text-xs text-slate-400">{hint}</p>}
    </div>
  );
}

// Documento en PDF: solo ícono con tooltip, para que la fila quede compacta.
function AccionNota({ href, icon: Icon, label }) {
  return (
    <a href={href} target="_blank" rel="noopener noreferrer" title={label} aria-label={label}
      className="grid h-8 w-8 shrink-0 place-items-center rounded-lg border border-slate-200 bg-white text-slate-500 transition-colors hover:border-slate-300 hover:text-slate-900">
      <Icon className="h-4 w-4" />
    </a>
  );
}

const Divisor = () => <span className="mx-0.5 h-5 w-px shrink-0 bg-slate-200" aria-hidden="true" />;

// Lo de la venta que comparten todas sus filas: teléfono, moneda, tipo de cambio (null en ventas viejas) y de dónde vino.
const datosVenta = (venta) => ({
  cambioPendiente: venta.reemplazo?.estado === 'pendiente',
  telefono: venta.telefono_cliente || '',
  moneda: venta.moneda || null,
  tipoCambio: Number(venta.tipo_cambio) > 0 ? Number(venta.tipo_cambio) : null,
  mes: claveMes(venta.created_at),
  pedido: venta.pedido,
  vendedor: venta.pedido && venta.canal_cierre === 'web' ? 'Tienda web' : venta.vendedor?.name || '—',
});

export default function Index({ ventas }) {
  useAutoRefresh(['ventas']);
  const dolar = useDolar('admin');
  const dolarHoy = Number(dolar?.compra) || null;

  const [texto, setTexto] = useState('');
  const [tipo, setTipo] = useState('todos');
  const [vendedor, setVendedor] = useState('todos');
  const [mes, setMes] = useState('todos');
  const [limite, setLimite] = useState(50);
  const [notas, setNotas] = useState(null);
  const [buscando, setBuscando] = useState(false);

  const buscarNota = async (e) => {
    e?.preventDefault();
    if (!texto.trim()) return;
    setBuscando(true);
    try {
      const response = await axios.get(route('admin.ventas.buscarNota'), {
        params: { codigo_nota: texto.trim() },
      });
      setNotas(response.data);
    } catch (error) {
      console.error('Error al buscar nota:', error);
      setNotas([]);
    } finally {
      setBuscando(false);
    }
  };

  /* ===============================
     DESGLOSE DE ITEMS (misma lógica de siempre)
  =============================== */
  const itemsDesglosados = useMemo(() => ventas.flatMap((venta) => {
    if (venta.tipo_venta === 'servicio_tecnico') {
      const precioVenta = parseFloat(venta.precio_venta || 0);
      const descuento = parseFloat(venta.descuento || 0);
      const capital = parseFloat(venta.precio_invertido || 0);
      const ganancia = precioVenta - descuento - capital;

      return [{
        ...datosVenta(venta),
        ...datosUnidad(null),
        cliente: venta.nombre_cliente,
        compartir: venta.compartir,
        producto: 'Servicio Técnico',
        codigoNota: venta.servicio_tecnico?.codigo_nota ?? venta.codigo_nota,
        id_venta: venta.id,
        tipo: 'servicio_tecnico',
        precioVenta,
        descuento,
        permuta: 0,
        reserva: 0,
        capital,
        precioFinal: precioVenta - descuento,
        ganancia,
        fecha: venta.created_at,
      }];
    }

    return venta.items.map((item, itemIndex) => {
      const precioVenta = parseFloat(item.precio_venta || 0);
      const descuento = parseFloat(item.descuento || 0);
      const capital = parseFloat(item.precio_invertido || 0);
      const permuta = itemIndex === 0 ? parseFloat(venta.valor_permuta || 0) : 0;
      const reserva = itemIndex === 0 ? parseFloat(venta.monto_reserva_aplicado || 0) : 0;
      // La permuta es parte del pago: el equipo recibido entra al inventario y su costo se resta cuando se vende
      const ganancia = precioVenta - descuento - capital;

      const nombre =
        item.tipo === 'celular'
          ? item.celular?.modelo
          : item.tipo === 'computadora'
          ? item.computadora?.nombre
          : item.tipo === 'producto_apple'
          ? item.producto_apple?.modelo
          : item.producto_general?.nombre;

      return {
        ...datosVenta(venta),
        ...datosUnidad(item),
        cliente: venta.nombre_cliente,
        compartir: venta.compartir,
        producto: nombre || item.nombre_producto || item.modelo, // el snapshot sirve si la unidad ya no está
        codigoNota: venta.codigo_nota,
        id_venta: venta.id,
        tipo: item.tipo,
        precioVenta,
        descuento,
        permuta,
        reserva,
        capital,
        precioFinal: precioVenta - descuento - permuta - reserva,
        equiposPermuta: itemIndex === 0 ? equiposPermuta(venta) : '',
        ganancia,
        fecha: venta.created_at,
      };
    });
  }), [ventas]);

  /* ===============================
     FILTROS (instantáneos)
  =============================== */
  const vendedores = useMemo(
    () => [...new Set(itemsDesglosados.map((i) => i.vendedor).filter((v) => v && v !== '—'))].sort(),
    [itemsDesglosados],
  );
  const conteoTipos = useMemo(() => itemsDesglosados.reduce((acc, i) => ({ ...acc, [i.tipo]: (acc[i.tipo] || 0) + 1 }), {}), [itemsDesglosados]);

  const meses = useMemo(() => mesesConVentas(itemsDesglosados), [itemsDesglosados]);

  const q = texto.trim();
  const filtrados = useMemo(() => itemsDesglosados.flatMap((i) => {
    if ((tipo !== 'todos' && i.tipo !== tipo) || (vendedor !== 'todos' && i.vendedor !== vendedor) || (mes !== 'todos' && i.mes !== mes)) return [];
    const hallazgo = coincide(i, q);
    return hallazgo ? [{ ...i, hallazgo: hallazgo === true ? null : hallazgo }] : [];
  }), [itemsDesglosados, tipo, vendedor, mes, q]);

  useEffect(() => { setLimite(50); }, [texto, tipo, vendedor, mes]);

  const visibles = filtrados.slice(0, limite);
  const resumen = useMemo(() => totales(filtrados, dolarHoy), [filtrados, dolarHoy]);
  const resumenMes = useMemo(() => {
    const porMes = {};
    for (const i of filtrados) (porMes[i.mes] ??= []).push(i);
    return Object.fromEntries(Object.entries(porMes).map(([clave, filas]) => [clave, totales(filas, dolarHoy)]));
  }, [filtrados, dolarHoy]);
  const hayFiltros = q || tipo !== 'todos' || vendedor !== 'todos' || mes !== 'todos';

  const limpiar = () => { setTexto(''); setTipo('todos'); setVendedor('todos'); setMes('todos'); setNotas(null); };

  return (
    <AdminLayout>
      <Head title="Ventas" />

      <div className="ab-reset mx-auto max-w-[1400px] space-y-5">
        <PageHeader
          title="Ventas"
          subtitle="Cada fila es un producto vendido, agrupado por mes. Desde aquí imprimes la nota o corriges una venta."
          actions={
            <>
              <DolarEnVivo dolar={dolar} className="self-center" />
              <Link href={route('admin.ventas.create')} className={buttonCls('primary', 'h-11 px-5')}>
                <Plus className="h-4 w-4" /> Nueva venta
              </Link>
            </>
          }
        />

        {/* Resumen de lo filtrado, en Bs y en dólares */}
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <Stat icon={Receipt} label="Ventas" value={resumen.ventas.toLocaleString('es-BO')}
            hint={`${resumen.productos.toLocaleString('es-BO')} productos vendidos${mes === 'todos' ? '' : ` · ${nombreMes(mes)}`}`} />
          <Stat icon={Wallet} label="Total cobrado" value={bsFmt(resumen.bs.cobrado)} tone="lila"
            usd={resumen.usd && <Usd valor={resumen.usd.cobrado} aprox={resumen.aprox} />}
            hint={<>Costo {bsFmt(resumen.bs.costo)}{resumen.usd && <> · <Usd valor={resumen.usd.costo} aprox={resumen.aprox} /></>}</>} />
          <Stat icon={TrendingUp} label="Ganancia neta" value={bsFmt(resumen.bs.ganancia)} tone={resumen.bs.ganancia < 0 ? 'rose' : 'emerald'}
            hint="Ya restado lo vendido bajo el costo. El servicio técnico se suma en el Resumen."
            usd={resumen.usd && <Usd valor={resumen.usd.ganancia} aprox={resumen.aprox} />} />
          <Stat icon={TrendingDown} label="Bajo el costo" value={bsFmt(resumen.bs.perdidas)} tone="rose"
            usd={resumen.usd && resumen.bs.perdidas > 0 && <Usd valor={resumen.usd.perdidas} aprox={resumen.aprox} />}
            hint={resumen.bs.perdidas > 0 ? 'Ventas que dejaron menos que su costo (ya restadas de la ganancia)' : 'Ninguna venta bajo el costo'} />
        </div>

        {/* Búsqueda y filtros */}
        <section className="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-[0_1px_2px_rgba(15,23,42,0.04)]">
          <form onSubmit={buscarNota} className="flex flex-col gap-3 lg:flex-row lg:items-center">
            <div className="relative flex-1">
              <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
              <input
                value={texto}
                onChange={(e) => setTexto(e.target.value)}
                placeholder="Buscar por cliente, celular, IMEI, serie, nota o producto"
                title="Busca por nombre o celular del cliente, IMEI, número de serie, código de nota, producto o vendedor"
                className={`${inputCls} h-11 pl-10 pr-10`}
              />
              {texto && (
                <button type="button" onClick={() => { setTexto(''); setNotas(null); }} aria-label="Borrar búsqueda"
                  className="absolute right-2 top-1/2 grid h-7 w-7 -translate-y-1/2 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                  <X className="h-4 w-4" />
                </button>
              )}
            </div>
            <select value={mes} onChange={(e) => setMes(e.target.value)} className={`${inputCls} h-11 pr-9 lg:w-60`} aria-label="Mes">
              <option value="todos">Todos los meses</option>
              {meses.map((m) => <option key={m.clave} value={m.clave}>{nombreMes(m.clave)} ({m.ventas.toLocaleString('es-BO')})</option>)}
            </select>
            <select value={vendedor} onChange={(e) => setVendedor(e.target.value)} className={`${inputCls} h-11 pr-9 lg:w-56`} aria-label="Vendedor">
              <option value="todos">Todos los vendedores</option>
              {vendedores.map((v) => <option key={v} value={v}>{v}</option>)}
            </select>
            <button type="submit" disabled={!texto.trim() || buscando} className={buttonCls('secondary', 'h-11')} title="Busca también en servicios técnicos">
              <FileText className="h-4 w-4" /> {buscando ? 'Buscando…' : 'Buscar nota'}
            </button>
          </form>

          <div className="mt-3 flex flex-wrap gap-1.5">
            {[['todos', 'Todos', itemsDesglosados.length], ...Object.entries(TIPOS).filter(([k]) => conteoTipos[k]).map(([k, t]) => [k, t.label, conteoTipos[k]])].map(([k, label, n]) => (
              <button key={k} type="button" onClick={() => setTipo(k)}
                className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition-colors ${tipo === k ? 'bg-[#011446] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'}`}>
                {label} <span className={tipo === k ? 'text-white/70' : 'text-slate-400'}>{n}</span>
              </button>
            ))}
          </div>
        </section>

        {/* Notas encontradas (incluye servicios técnicos) */}
        {notas !== null && (
          <section className="rounded-2xl border border-slate-200/80 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04)]">
            <div className="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3.5">
              <p className="text-sm font-bold text-slate-900">
                Notas encontradas <span className="font-semibold text-slate-400">· {notas.length}</span>
              </p>
              <button type="button" onClick={() => setNotas(null)} className={buttonCls('ghost', 'h-8 px-2.5 text-xs')}>
                <X className="h-3.5 w-3.5" /> Cerrar
              </button>
            </div>
            {notas.length === 0 ? (
              <p className="px-5 py-6 text-center text-sm text-slate-500">No hay notas con «{texto}».</p>
            ) : (
              <ul className="divide-y divide-slate-100">
                {notas.map((r) => (
                  <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                    <div className="flex min-w-0 items-center gap-3">
                      <span className="font-mono text-sm font-bold text-[#585E9F]">{r.codigo_nota}</span>
                      <span className="truncate text-sm font-semibold text-slate-800">{r.nombre_cliente}</span>
                      <Badge tone={r.tipo === 'servicio_tecnico' ? 'emerald' : 'navy'}>{r.tipo === 'servicio_tecnico' ? 'Servicio técnico' : 'Venta'}</Badge>
                    </div>
                    <div className="flex flex-wrap items-center gap-1">
                      <AccionNota icon={FileText} label="Nota (PDF)"
                        href={r.tipo === 'servicio_tecnico' ? route('admin.servicios.boleta', r.id_real) : route('admin.ventas.boleta', r.id_real)} />
                      <AccionNota icon={Printer} label="Recibo térmico"
                        href={r.tipo === 'servicio_tecnico' ? route('admin.servicios.recibo80mm', r.id_real) : route('admin.ventas.boleta80', r.id_real)} />
                      <Divisor />
                      <Compartir prefijo="admin" compartir={r.compartir} />
                      {r.tipo === 'venta' && (
                        <>
                          <Divisor />
                          <Link href={route('admin.ventas.edit', r.id_real)} title="Editar venta" aria-label="Editar venta"
                            className="grid h-8 w-8 place-items-center rounded-lg border border-slate-200 bg-white text-slate-600 transition-colors hover:border-[#011446] hover:bg-[#011446] hover:text-white">
                            <Pencil className="h-4 w-4" />
                          </Link>
                        </>
                      )}
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </section>
        )}

        {/* Detalle */}
        <section className="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04)]">
          <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            <h2 className="flex items-center gap-2 text-base font-bold text-slate-900">
              <ShoppingCart className="h-[18px] w-[18px] text-[#585E9F]" /> Detalle de ventas
            </h2>
            {hayFiltros && (
              <button type="button" onClick={limpiar} className={buttonCls('ghost', 'h-8 px-2.5 text-xs')}>
                <X className="h-3.5 w-3.5" /> Quitar filtros
              </button>
            )}
          </div>

          {itemsDesglosados.length === 0 ? (
            <EmptyState icon={Receipt} title="Todavía no hay ventas"
              text="Cuando registres la primera venta aparecerá aquí con su nota para imprimir."
              action={<Link href={route('admin.ventas.create')} className={buttonCls('primary')}><Plus className="h-4 w-4" /> Registrar una venta</Link>} />
          ) : filtrados.length === 0 ? (
            <EmptyState icon={Search} title="Sin resultados" text="Prueba con otro nombre, celular, IMEI o código, o quita los filtros."
              action={<button type="button" onClick={limpiar} className={buttonCls('secondary')}>Quitar filtros</button>} />
          ) : (
            <>
              <div className="overflow-x-auto">
                <table className="w-full min-w-[1080px] text-[13px]">
                  <thead>
                    <tr className="bg-slate-50 text-left text-[11px] font-bold uppercase tracking-[0.08em] text-slate-500">
                      <th className="px-5 py-3">Venta</th>
                      <th className="px-4 py-3">Cliente</th>
                      <th className="px-4 py-3">Producto</th>
                      <th className="px-4 py-3 text-right">Precio</th>
                      <th className="px-4 py-3 text-right">Descuentos</th>
                      <th className="px-4 py-3 text-right">Costo</th>
                      <th className="px-4 py-3 text-right">Cobrado</th>
                      <th className="px-4 py-3 text-right">Ganancia</th>
                      <th className="px-5 py-3 text-right">Acciones</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {visibles.map((i, idx) => {
                      const tipoInfo = TIPOS[i.tipo] ?? { label: i.tipo, tone: 'slate' };
                      const rebajas = i.descuento + i.permuta;
                      const ganancia = enUsd(i.ganancia, i, dolarHoy);
                      return (
                        <Fragment key={`${i.id_venta}-${idx}`}>
                        {i.mes !== visibles[idx - 1]?.mes && <EncabezadoMes clave={i.mes} t={resumenMes[i.mes]} />}
                        <tr className="align-middle transition-colors hover:bg-slate-50/70">
                          <td className="px-5 py-3">
                            <p className="font-mono text-[13px] font-bold text-[#585E9F]">{i.codigoNota}</p>
                            <p className="mt-0.5 whitespace-nowrap text-xs text-slate-400">{fecha(i.fecha)} · {hora(i.fecha)}</p>
                            {i.cambioPendiente && <Badge tone="amber" className="mt-1">Cambio pendiente</Badge>}
                          </td>
                          <td className="px-4 py-3">
                            <p className="max-w-[180px] truncate font-semibold text-slate-900">{i.cliente || 'Sin nombre'}</p>
                            {i.telefono && <p className="mt-0.5 whitespace-nowrap text-xs tabular-nums text-slate-500">{i.telefono}</p>}
                            <p className="mt-0.5 text-xs text-slate-400">por {i.vendedor}</p>
                            {i.pedido && (
                              <Link href={route('admin.pedidos.show', i.pedido.id)} className="mt-0.5 block whitespace-nowrap text-xs font-semibold text-blue-700 hover:underline">
                                Pedido {i.pedido.codigo}
                              </Link>
                            )}
                          </td>
                          <td className="px-4 py-3">
                            <div className="min-w-[210px] max-w-[260px]">
                              <p className="max-w-[240px] truncate font-medium text-slate-800">{i.producto || '—'}</p>
                              <DetalleVendido fila={i} tipo={tipoInfo} />
                            </div>
                          </td>
                          <td className="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-700">{bsFmt(i.precioVenta)}</td>
                          <td className="px-4 py-3 text-right tabular-nums">
                            {rebajas > 0 ? (
                              <>
                                <p className="text-rose-600">−{bsFmt(rebajas)}</p>
                                {i.descuento > 0 && i.permuta > 0 && (
                                  <p className="mt-0.5 text-[11px] text-slate-400">Desc. {bsFmt(i.descuento)} · Permuta {bsFmt(i.permuta)}</p>
                                )}
                                {i.permuta > 0 && !(i.descuento > 0) && <p className="mt-0.5 text-[11px] text-slate-400">Permuta</p>}
                                {i.equiposPermuta && <p className="mt-0.5 max-w-[220px] truncate text-[11px] text-slate-500" title={i.equiposPermuta}>Recibió: {i.equiposPermuta}</p>}
                              </>
                            ) : <span className="text-slate-300">—</span>}
                          </td>
                          <td className="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-500">
                            <p>{bsFmt(i.capital)}</p>
                            <p className="mt-0.5 text-[11px] text-slate-400"><Usd {...enUsd(i.capital, i, dolarHoy)} /></p>
                          </td>
                          <td className="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                            <p className="font-bold text-slate-900">{bsFmt(i.precioFinal)}</p>
                            <p className="mt-0.5 text-[11px] text-slate-400"><Usd {...enUsd(i.precioFinal, i, dolarHoy)} /></p>
                            {i.permuta > 0 && <p className="mt-0.5 text-[11px] font-semibold text-slate-600">+ equipo recibido {bsFmt(i.permuta)}</p>}
                            {i.reserva > 0 && <p className="mt-0.5 text-[11px] text-slate-400">Abono previo {bsFmt(i.reserva)}</p>}
                            {i.moneda === 'USD' && <Badge tone="blue" className="mt-1">Pagó en USD</Badge>}
                          </td>
                          <td className="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                            {i.ganancia < 0 ? (
                              <span className="inline-flex flex-col items-end">
                                <span className="font-bold text-rose-600">−{bsFmt(Math.abs(i.ganancia))}</span>
                                <span className="text-[11px] text-slate-400"><Usd {...ganancia} signo="−" /></span>
                                <span className="text-[11px] text-slate-400">Bajo el costo</span>
                              </span>
                            ) : (
                              <>
                                <p className="font-bold text-emerald-700">+{bsFmt(i.ganancia)}</p>
                                <p className="mt-0.5 text-[11px] text-slate-400"><Usd {...ganancia} signo="+" /></p>
                              </>
                            )}
                          </td>
                          <td className="px-5 py-3">
                            <div className="flex flex-wrap items-center justify-end gap-1">
                              <AccionNota icon={FileText} label="Nota (PDF)" href={route('admin.ventas.boleta', i.id_venta)} />
                              <AccionNota icon={Printer} label="Recibo térmico" href={route('admin.ventas.boleta80', i.id_venta)} />
                              <Divisor />
                              <Compartir prefijo="admin" compartir={i.compartir} />
                              <Divisor />
                              <Link href={route('admin.ventas.edit', i.id_venta)} title="Editar venta" aria-label={`Editar venta ${i.codigoNota}`}
                                className="grid h-8 w-8 place-items-center rounded-lg border border-slate-200 bg-white text-slate-600 transition-colors hover:border-[#011446] hover:bg-[#011446] hover:text-white">
                                <Pencil className="h-4 w-4" />
                              </Link>
                            </div>
                          </td>
                        </tr>
                        </Fragment>
                      );
                    })}
                  </tbody>
                  <tfoot>
                    <tr className="border-t border-slate-200 bg-slate-50/70 text-[13px]">
                      <td className="px-5 py-3 font-bold text-slate-900" colSpan={5}>
                        Total {hayFiltros ? 'filtrado' : 'general'} · {filtrados.length.toLocaleString('es-BO')} productos
                      </td>
                      <td className="whitespace-nowrap px-4 py-3 text-right font-bold tabular-nums text-slate-500">
                        <p>{bsFmt(resumen.bs.costo)}</p>
                        <p className="mt-0.5 text-[11px] font-semibold text-slate-400"><Usd valor={resumen.usd?.costo} aprox={resumen.aprox} /></p>
                      </td>
                      <td className="whitespace-nowrap px-4 py-3 text-right font-extrabold tabular-nums text-slate-900">
                        <p>{bsFmt(resumen.bs.cobrado)}</p>
                        <p className="mt-0.5 text-[11px] font-semibold text-slate-400"><Usd valor={resumen.usd?.cobrado} aprox={resumen.aprox} /></p>
                      </td>
                      <td className={`whitespace-nowrap px-4 py-3 text-right font-extrabold tabular-nums ${resumen.bs.ganancia < 0 ? 'text-rose-600' : 'text-emerald-700'}`}>
                        <p>{resumen.bs.ganancia < 0 ? '−' : '+'}{bsFmt(Math.abs(resumen.bs.ganancia))}</p>
                        <p className="mt-0.5 text-[11px] font-semibold text-slate-400"><Usd valor={Math.abs(resumen.usd?.ganancia ?? 0)} aprox={resumen.aprox} signo={resumen.bs.ganancia < 0 ? '−' : '+'} /></p>
                      </td>
                      <td />
                    </tr>
                  </tfoot>
                </table>
              </div>

              {filtrados.length > limite && (
                <div className="border-t border-slate-100 px-5 py-3 text-center">
                  <button type="button" onClick={() => setLimite((l) => l + 50)} className={buttonCls('secondary')}>
                    Mostrar 50 más <span className="text-slate-400">({(filtrados.length - limite).toLocaleString('es-BO')} restantes)</span>
                  </button>
                </div>
              )}
            </>
          )}
        </section>
      </div>
    </AdminLayout>
  );
}
