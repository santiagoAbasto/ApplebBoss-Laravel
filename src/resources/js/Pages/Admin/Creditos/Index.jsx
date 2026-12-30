import { Link, router } from '@inertiajs/react';
import { route } from 'ziggy-js';
import { BellRing, CheckCircle2, HandCoins, MessageCircle, Plus } from 'lucide-react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Badge, Button, Card, EmptyState, PageHeader, Toast, bsFmt, buttonCls, useToast } from '@/Components/Admin/ui';

export const TONO_ESTADO = { por_firmar: 'amber', vigente: 'blue', pagado: 'emerald', resuelto: 'rose', anulado: 'slate' };

const ACCION = {
    recordar: { label: 'Recordar', tono: 'blue' },
    cobrar: { label: 'Cobrar', tono: 'amber' },
    llamar: { label: 'Llamar', tono: 'rose' },
    traspasar: { label: 'Traspasar IMEI', tono: 'emerald' },
    contactar: { label: 'Contactar', tono: 'violet' },
};

export const fecha = (iso) => (iso ? new Date(`${iso.slice(0, 10)}T12:00:00`).toLocaleDateString('es-BO') : '—');

function Stat({ label, value, tono = 'text-slate-900' }) {
    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-4">
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p>
            <p className={`mt-1 text-2xl font-black tabular-nums ${tono}`}>{value}</p>
        </div>
    );
}

/** Lo que hay que hacer hoy, con la acción sugerida, el WhatsApp ya escrito y el botón «Hecho» que deja la nota. */
export function RecordatoriosDeHoy({ items }) {
    const hecho = (r) => router.post(route('admin.creditos.hecho', r.credito), { cuota: r.cuota ?? null, evento: r.evento ?? null, accion: r.accion }, { preserveScroll: true });

    return (
        <Card title="Recordatorios de hoy" subtitle="Lo que el sistema sugiere para no olvidar nada. «Hecho» lo anota en la bitácora.">
            {items.length === 0
                ? <p className="text-sm text-slate-500">Nada pendiente para hoy.</p>
                : (
                    <ul className="divide-y divide-slate-100">
                        {items.map((r, i) => (
                            <li key={`${r.credito}-${r.accion}-${r.evento ?? r.cuota ?? i}`} className="flex flex-wrap items-center gap-3 py-3">
                                <Badge tone={ACCION[r.accion]?.tono}>{ACCION[r.accion]?.label ?? r.accion}</Badge>
                                <div className="min-w-0 flex-1">
                                    <Link href={route('admin.creditos.show', r.credito)} className="text-sm font-bold text-slate-900 hover:underline">{r.codigo} · {r.nombre}</Link>
                                    <p className="text-xs text-slate-500">{r.detalle}</p>
                                </div>
                                {r.whatsapp && (
                                    <a href={r.whatsapp} target="_blank" rel="noopener noreferrer" className={buttonCls('secondary', '!px-3 !py-1.5 text-xs')}>
                                        <MessageCircle className="h-4 w-4" /> WhatsApp
                                    </a>
                                )}
                                {r.accion === 'traspasar'
                                    ? <Link href={route('admin.creditos.show', r.credito)} className={buttonCls('success', '!px-3 !py-1.5 text-xs')}>Abrir</Link>
                                    : <Button variant="ghost" className="!px-3 !py-1.5 text-xs" onClick={() => hecho(r)}><CheckCircle2 className="h-4 w-4" /> Hecho</Button>}
                            </li>
                        ))}
                    </ul>
                )}
        </Card>
    );
}

export default function Index({ creditos, filtro, estados, kpis, recordatorios }) {
    const [toast] = useToast();
    const filtros = [['', 'Todos'], ...Object.entries(estados), ['mora', 'En mora']];

    return (
        <AdminLayout title="Ventas a crédito">
            <Toast toast={toast} />
            <PageHeader
                title="Ventas a crédito"
                subtitle="Crédito directo con la tienda: saldo, cuotas, recordatorios y todo con registro."
                actions={<Link href={route('admin.creditos.create')} className={buttonCls('primary')}><Plus className="h-4 w-4" /> Nuevo crédito</Link>}
            />

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat label="Saldo por cobrar" value={bsFmt(kpis.saldo)} />
                <Stat label="Cobrado este mes" value={bsFmt(kpis.cobrado)} tono="text-emerald-700" />
                <Stat label="Vigentes" value={kpis.vigentes} />
                <Stat label="En mora" value={kpis.en_mora} tono={kpis.en_mora ? 'text-rose-700' : 'text-slate-900'} />
            </div>

            <div className="mt-5"><RecordatoriosDeHoy items={recordatorios} /></div>

            <Card className="mt-5" title="Créditos" actions={
                <div className="flex flex-wrap gap-1.5">
                    {filtros.map(([v, l]) => (
                        <button key={v || 'todos'} type="button" onClick={() => router.get(route('admin.creditos.index'), v ? { estado: v } : {}, { preserveState: true })}
                            className={`rounded-full px-3 py-1 text-xs font-semibold ${filtro === v ? 'bg-[#011446] text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'}`}>{l}</button>
                    ))}
                </div>
            }>
                {creditos.length === 0
                    ? <EmptyState icon={HandCoins} title="Todavía no hay créditos" text="Crea el primero con «Nuevo crédito»." />
                    : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-500">
                                        <th className="py-2 pr-3">Crédito</th><th className="py-2 pr-3">Cliente</th><th className="py-2 pr-3">Equipo</th>
                                        <th className="py-2 pr-3 text-right">Saldo</th><th className="py-2 pr-3">Próxima cuota</th><th className="py-2 pr-3">Estado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {creditos.map((c) => (
                                        <tr key={c.id} className="cursor-pointer border-b border-slate-50 hover:bg-slate-50" onClick={() => router.visit(route('admin.creditos.show', c.id))}>
                                            <td className="py-2.5 pr-3 font-bold text-slate-900">{c.codigo}</td>
                                            <td className="py-2.5 pr-3">{c.nombre}<div className="text-xs text-slate-500">{c.telefono}</div></td>
                                            <td className="py-2.5 pr-3">{c.equipo}</td>
                                            <td className="py-2.5 pr-3 text-right font-semibold tabular-nums">{bsFmt(c.saldo)}</td>
                                            <td className="py-2.5 pr-3">{c.proxima ? <>{fecha(c.proxima.vence)} · {bsFmt(c.proxima.monto)}</> : '—'}</td>
                                            <td className="py-2.5 pr-3">
                                                <Badge tone={TONO_ESTADO[c.estado]}>{estados[c.estado]}</Badge>
                                                {c.dias_atraso > 0 && <Badge tone="rose" className="ml-1"><BellRing className="h-3 w-3" /> {c.dias_atraso} {c.dias_atraso === 1 ? 'día' : 'días'} de atraso</Badge>}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
            </Card>
        </AdminLayout>
    );
}
