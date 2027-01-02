import { Head, Link, router } from '@inertiajs/react';
import { route } from 'ziggy-js';
import { useState } from 'react';
import { CircleAlert, Gift, Search, Tag, Wallet } from 'lucide-react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Badge, EmptyState, Input, PageHeader, bsFmt, fmtDate } from '@/Components/Admin/ui';

function Resumen({ icon: Icon, label, valor, tono }) {
    return (
        <div className="rounded-2xl border border-slate-200/80 bg-white p-5">
            <div className="flex items-center gap-3">
                <span className={`grid h-10 w-10 shrink-0 place-items-center rounded-xl ${tono}`}><Icon className="h-5 w-5" /></span>
                <p className="text-[13px] font-semibold text-slate-500">{label}</p>
            </div>
            <p className="mt-4 text-[24px] font-extrabold leading-none text-slate-900">{valor}</p>
        </div>
    );
}

const ESTADOS = {
    disponible: { tone: 'emerald', texto: 'Disponible' },
    usado: { tone: 'slate', texto: 'Usado' },
    bloqueado: { tone: 'amber', texto: 'No se puede usar' },
    sin_telefono: { tone: 'amber', texto: 'Falta su teléfono' },
};

function Canje({ canje }) {
    if (!canje) return null;
    const href = canje.tipo === 'venta' ? route('admin.ventas.edit', canje.id) : route('admin.pedidos.show', canje.id);

    return (
        <Link href={href} className="font-semibold text-[#011446] hover:underline">
            {canje.tipo === 'venta' ? 'Venta' : 'Pedido web'} {canje.codigo}
        </Link>
    );
}

export default function Index({ vales, filtros = {}, resumen = {} }) {
    const [q, setQ] = useState(filtros.q ?? '');
    const filas = vales?.data ?? [];

    return (
        <AdminLayout title="Vales de bienvenida">
            <Head title="Vales de bienvenida" />

            <PageHeader
                title="Vales de bienvenida"
                subtitle="Cada cuenta nueva de la tienda recibe su código personal. Cuando un cliente te mande el suyo por WhatsApp, búscalo acá por el código, su nombre o su número. Para usarlo, escríbelo en «Vale de bienvenida» al registrar la venta."
            />

            {resumen.activo === false && (
                <div className="mt-5 flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="status">
                    <CircleAlert className="mt-0.5 h-5 w-5 shrink-0" />
                    <p>El vale está apagado: ningún código se puede usar en una venta, tampoco los que ya entregaste. Se enciende en Tienda online → Configuración.</p>
                </div>
            )}

            <div className="mt-6 grid gap-4 sm:grid-cols-3">
                <Resumen icon={Gift} label="Vales entregados" valor={resumen.entregados ?? 0} tono="bg-slate-100 text-slate-700" />
                <Resumen icon={Tag} label="Ya usados" valor={resumen.usados ?? 0} tono="bg-emerald-50 text-emerald-700" />
                <Resumen icon={Wallet} label="En vales usados" valor={bsFmt(resumen.descontado ?? 0)} tono="bg-blue-50 text-blue-700" />
            </div>

            <form className="relative mt-6 max-w-xl" onSubmit={(e) => { e.preventDefault(); router.get(route('admin.vales.index'), { q: q || undefined }, { preserveState: true, replace: true }); }}>
                <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Código (AB-…), nombre, correo o teléfono" className="pl-9" aria-label="Buscar vales" />
            </form>

            <div className="mt-5 overflow-x-auto rounded-2xl border border-slate-200/80 bg-white">
                {filas.length === 0 ? (
                    <EmptyState icon={Gift} title={filtros.q ? 'No encontramos ese vale' : 'Todavía no hay vales'}
                        text={filtros.q ? 'Revisa el código con el cliente o busca por su nombre o su número.' : 'Cuando un cliente nuevo cree su cuenta en la tienda, su vale aparece acá.'} />
                ) : (
                    <table className="w-full min-w-[820px] text-sm">
                        <thead className="bg-slate-50 text-left text-[12px] uppercase tracking-wide text-slate-500">
                            <tr>
                                <th className="px-4 py-3 font-bold">Código</th>
                                <th className="px-4 py-3 font-bold">Cliente</th>
                                <th className="px-4 py-3 font-bold">Teléfono</th>
                                <th className="px-4 py-3 font-bold">Estado</th>
                                <th className="px-4 py-3 font-bold">Dónde se usó</th>
                                <th className="px-4 py-3 font-bold">Entregado</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {filas.map((v) => {
                                const estado = ESTADOS[v.estado] ?? ESTADOS.usado;
                                return (
                                    <tr key={v.id}>
                                        <td className="px-4 py-3">
                                            <p className="font-mono text-[15px] font-extrabold tracking-wide text-slate-900">{v.codigo}</p>
                                            <p className="text-xs text-slate-500">{bsFmt(v.monto)}</p>
                                        </td>
                                        <td className="px-4 py-3">
                                            {v.cuenta_id ? (
                                                <Link href={route('admin.cuentas-tienda.show', v.cuenta_id)} className="font-bold text-[#011446] hover:underline">{v.cliente}</Link>
                                            ) : <span className="text-slate-400">Cuenta borrada</span>}
                                            {v.email && <p className="text-xs text-slate-500">{v.email}</p>}
                                        </td>
                                        <td className="px-4 py-3 tabular-nums text-slate-600">{v.telefono || '—'}</td>
                                        <td className="px-4 py-3">
                                            <Badge tone={estado.tone}>{estado.texto}</Badge>
                                            {v.estado === 'bloqueado' && <p className="mt-1 max-w-[220px] text-xs text-slate-500">Su correo o su teléfono ya usó otro vale: es uno por persona.</p>}
                                            {v.estado === 'sin_telefono' && <p className="mt-1 max-w-[220px] text-xs text-slate-500">Se lo pedimos cuando vuelva a entrar. Si compra por WhatsApp, anota su teléfono en la venta.</p>}
                                        </td>
                                        <td className="px-4 py-3">
                                            {v.canje ? (
                                                <>
                                                    <Canje canje={v.canje} />
                                                    <p className="text-xs text-slate-500">{fmtDate(v.usado_en)}</p>
                                                </>
                                            ) : <span className="text-slate-400">—</span>}
                                        </td>
                                        <td className="px-4 py-3 text-slate-500">{fmtDate(v.creado_en)}</td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                )}
            </div>

            {vales?.links?.length > 3 && (
                <nav className="mt-4 flex flex-wrap gap-1" aria-label="Paginación">
                    {vales.links.map((l, i) => (
                        <Link key={i} href={l.url ?? '#'} preserveState
                            className={`rounded-lg px-3 py-1.5 text-sm font-semibold ${l.active ? 'bg-[#011446] text-white' : l.url ? 'text-slate-600 hover:bg-slate-100' : 'text-slate-300'}`}
                            dangerouslySetInnerHTML={{ __html: l.label }} />
                    ))}
                </nav>
            )}
        </AdminLayout>
    );
}
