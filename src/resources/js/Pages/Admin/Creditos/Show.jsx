import { Link, router, useForm } from '@inertiajs/react';
import { route } from 'ziggy-js';
import axios from 'axios';
import { useEffect, useState } from 'react';
import { QRCodeSVG } from 'qrcode.react';
import {
    ArrowLeft, Ban, CheckCircle2, Copy, FileText, Lightbulb, Mail, MessageCircle, Printer, QrCode, Scale, Tablet, Trash2, Wallet,
} from 'lucide-react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Badge, Button, Card, Field, Input, Modal, PageHeader, Select, Textarea, Toast, bsFmt, buttonCls, fmtDate, useToast } from '@/Components/Admin/ui';
import FirmaCanvas from '@/Components/Creditos/FirmaCanvas';
import DocumentoCarga from '@/Components/Creditos/DocumentoCarga';
import { FichaEquipo, Semaforo } from './Create';
import { TONO_ESTADO, fecha } from './Index';

const hoy = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const waNumero = (t) => { const d = String(t ?? '').replace(/\D+/g, ''); return d.length === 8 ? `591${d}` : d; };
const errorDe = (e) => Object.values(e?.response?.data?.errors ?? {})[0]?.[0] ?? e?.response?.data?.message ?? 'No se pudo completar.';

function Dato({ label, children }) {
    if (children === null || children === undefined || children === '') return null;
    return <div><dt className="text-[11px] font-bold uppercase tracking-wide text-slate-400">{label}</dt><dd className="text-sm font-semibold text-slate-900">{children}</dd></div>;
}

function estadoCuota(q) {
    if (q.pendiente <= 0) return <Badge tone="emerald">Pagada {fecha(q.pagada_el)}</Badge>;
    if (q.pagado > 0 && q.dias <= 0) return <Badge tone="blue">Parcial: falta {bsFmt(q.pendiente)}</Badge>;
    if (q.dias > 0) return <Badge tone="rose">{q.dias} {q.dias === 1 ? 'día' : 'días'} de atraso</Badge>;
    if (q.dias === 0) return <Badge tone="amber">Vence hoy</Badge>;
    return <Badge>Pendiente</Badge>;
}

export default function Show({ credito: c, cuotas, pagos, eventos, documentos, faltan, permutas, liquidacion, riesgo, metodos, tiposEvento, puedeAnularPagos }) {
    const [toast, showToast] = useToast();
    const [modal, setModal] = useState(null);
    const [enlace, setEnlace] = useState(null);
    const [firmaTienda, setFirmaTienda] = useState(null);
    const [revise, setRevise] = useState(false);
    const [ocupado, setOcupado] = useState(false);

    const porFirmar = c.estado === 'por_firmar';
    const vigente = c.estado === 'vigente';
    const pendienteRevisar = riesgo?.nivel === 'rojo' && !c.riesgo_revisado_en;
    const proxima = cuotas.find((q) => q.pendiente > 0);

    const pago = useForm({ monto: proxima?.pendiente ?? '', metodo: 'efectivo', pagado_el: hoy(), nota: '' });
    const liquidar = useForm({ metodo: 'efectivo', nota: '' });
    const evento = useForm({ tipo: 'nota', texto: '', proximo_contacto: '' });
    const registros = useForm({ notario_el: c.notario_el?.slice(0, 10) ?? '', notario_nota: c.notario_nota ?? '', imei_registrado_el: c.imei_registrado_el?.slice(0, 10) ?? '' });
    const cierre = useForm({ motivo: '', devolver: true });
    const anular = useForm({ motivo: '' });

    // Mientras el QR está abierto, la ficha se actualiza sola para ver llegar los documentos del celular
    useEffect(() => {
        if (modal !== 'qr') return undefined;
        const t = setInterval(() => router.reload({ only: ['documentos', 'faltan', 'eventos'] }), 8000);
        return () => clearInterval(t);
    }, [modal]);

    const cerrar = () => { setModal(null); setEnlace(null); setFirmaTienda(null); };
    const opciones = { preserveScroll: true, onSuccess: cerrar };

    const pedirEnlace = async (remoto) => {
        setOcupado(true);
        try {
            const { data } = await axios.post(route('admin.creditos.firma.enlace', c.id), { remoto, firma_tienda: remoto ? firmaTienda : null, revise_riesgo: revise });
            if (remoto) {
                setEnlace(data);
                await navigator.clipboard?.writeText(data.url).catch(() => {});
                showToast('Enlace copiado. Envíalo por WhatsApp al cliente.');
            } else {
                window.location.href = data.url; // la tablet abre la página de firma
            }
        } catch (e) {
            showToast(errorDe(e), 'error');
        } finally {
            setOcupado(false);
        }
    };

    const abrirQr = async () => {
        try {
            const { data } = await axios.post(route('admin.creditos.documentos.enlace', c.id));
            setEnlace(data);
            setModal('qr');
        } catch (e) {
            showToast(errorDe(e), 'error');
        }
    };

    const subirDocumento = (tipo) => (archivo) => new Promise((ok, mal) => {
        router.post(route('admin.creditos.documentos.subir', c.id), { tipo, archivo }, {
            forceFormData: true, preserveScroll: true, onSuccess: () => ok(), onError: (e) => mal(new Error(Object.values(e)[0])),
        });
    });

    const siguiente = porFirmar
        ? (faltan.length ? `Carga los documentos que faltan (${faltan.length}). Puedes escanearlos con el celular desde el QR.` : 'Los documentos están completos: pásalo a firmar en la tablet o copia el enlace de firma para el cliente.')
        : vigente ? (c.dias_atraso > 0 ? `Tiene ${c.dias_atraso} días de atraso: escríbele o llámalo y anota lo que acuerden en la bitácora.` : `Registra cada pago. Próxima cuota: ${proxima ? `${fecha(proxima.vence_el)} por ${bsFmt(proxima.pendiente)}` : '—'}.`)
            : c.estado === 'pagado' && !c.imei_traspasado_en ? 'Pagó todo: traspasa al cliente el registro de los IMEI ante la operadora y marca la tarea como hecha.'
                : 'Este crédito está cerrado. Todo queda en la bitácora.';

    const mensajeFirma = enlace?.url ? `Hola ${c.nombre.split(' ')[0]}, te saludamos de Apple Boss. Aquí puedes leer y firmar el contrato de tu crédito ${c.codigo}: ${enlace.url} (vence en ${enlace.horas} horas).` : '';

    return (
        <AdminLayout title={`Crédito ${c.codigo}`}>
            <Toast toast={toast} />
            <PageHeader
                title={<span className="flex flex-wrap items-center gap-2">Crédito {c.codigo} <Badge tone={TONO_ESTADO[c.estado]}>{c.estado_label}</Badge>{c.dias_atraso > 0 && <Badge tone="rose">{c.dias_atraso} días de atraso</Badge>}</span>}
                subtitle={`${c.nombre} · ${c.equipo_nombre}`}
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Link href={route('admin.creditos.index')} className={buttonCls('ghost')}><ArrowLeft className="h-4 w-4" /> Volver</Link>
                        <a href={route('admin.creditos.contrato', c.id)} target="_blank" rel="noopener" className={buttonCls('secondary')}><FileText className="h-4 w-4" /> Contrato PDF</a>
                        <a href={route('admin.creditos.papel', c.id)} target="_blank" rel="noopener" className={buttonCls('secondary')}><Printer className="h-4 w-4" /> Imprimir para firmar en papel</a>
                        {c.estado === 'pagado' && <a href={route('admin.creditos.constancia', c.id)} target="_blank" rel="noopener" className={buttonCls('secondary')}><FileText className="h-4 w-4" /> Constancia</a>}
                        {c.contrato_pdf && <Button onClick={() => router.post(route('admin.creditos.reenviar', c.id), {}, { preserveScroll: true })}><Mail className="h-4 w-4" /> Reenviar contrato</Button>}
                    </div>
                }
            />

            <div className="mb-4 flex items-start gap-3 rounded-2xl border border-[rgb(var(--ab-acento-rgb)_/_0.25)] bg-[rgb(var(--ab-acento-rgb)_/_0.06)] p-4 text-sm">
                <Lightbulb className="h-5 w-5 shrink-0 text-[color:var(--ab-acento)]" /><p><b>¿Qué hago ahora?</b> {siguiente}</p>
            </div>

            <div className="grid gap-5 lg:grid-cols-3">
                <div className="space-y-5 lg:col-span-2">
                    {porFirmar && (
                        <Card title="Firma" subtitle="Se firma con los documentos completos. El enlace es de un solo uso: 2 horas en la tablet y 48 horas para el celular del cliente.">
                            {pendienteRevisar && (
                                <label className="mb-3 flex items-start gap-2 rounded-xl bg-rose-50 p-3 text-sm text-rose-900">
                                    <input type="checkbox" checked={revise} onChange={(e) => setRevise(e.target.checked)} className="mt-0.5" />
                                    <span><b>Revisé el precio.</b> El precio a crédito pasa la lista de hoy ({bsFmt(riesgo.lista)}). Decido seguir.</span>
                                </label>
                            )}
                            <div className="flex flex-wrap gap-2">
                                <Button variant="primary" disabled={faltan.length > 0 || ocupado || (pendienteRevisar && !revise)} onClick={() => pedirEnlace(false)}><Tablet className="h-4 w-4" /> Firmar en la tablet</Button>
                                <Button disabled={faltan.length > 0 || (pendienteRevisar && !revise)} onClick={() => setModal('remoto')}><Copy className="h-4 w-4" /> Copiar enlace de firma</Button>
                            </div>
                            {faltan.length > 0 && <p className="mt-2 text-xs text-amber-700">Faltan documentos: la firma se habilita cuando estén todos.</p>}
                        </Card>
                    )}

                    <Card title="Documentos del cliente" subtitle={`${c.tipo_cliente_label}. ${porFirmar ? 'Imagen o PDF de hasta 10 MB; las fotos se achican solas.' : 'Respaldo del crédito: después de firmar no se cambian.'}`}
                        actions={porFirmar && <Button onClick={abrirQr}><QrCode className="h-4 w-4" /> Escanear con el celular</Button>}>
                        <ul className="divide-y divide-slate-100">
                            {documentos.map((d) => (
                                <li key={d.tipo} className="py-3">
                                    <div className="flex flex-wrap items-center gap-2">
                                        {d.archivos.length ? <CheckCircle2 className="h-5 w-5 text-emerald-600" /> : <span className="h-5 w-5 rounded-full border-2 border-slate-300" />}
                                        <span className="text-sm font-bold text-slate-900">{d.label}</span>
                                        {!d.archivos.length && <Badge tone="amber">Falta</Badge>}
                                    </div>
                                    {d.archivos.map((a) => (
                                        <div key={a.id} className="ml-7 mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-600">
                                            <a href={a.url} target="_blank" rel="noopener" className="font-semibold text-[#011446] underline">Ver</a>
                                            <span>{a.nombre_original} · {Math.round(a.tamano / 1024)} KB · desde {a.subido_desde === 'celular' ? 'el celular' : 'el panel'} · {fmtDate(a.cuando)}</span>
                                            {porFirmar && <button type="button" className="text-red-600" aria-label="Borrar" onClick={() => router.delete(route('admin.creditos.documentos.borrar', [c.id, a.id]), { preserveScroll: true })}><Trash2 className="h-3.5 w-3.5" /></button>}
                                        </div>
                                    ))}
                                    {porFirmar && <div className="ml-7"><DocumentoCarga onArchivo={subirDocumento(d.tipo)} /></div>}
                                    {porFirmar && d.archivos.length > 0 && !d.varios && <p className="ml-7 mt-1 text-[11px] text-slate-400">Subir otro lo reemplaza.</p>}
                                </li>
                            ))}
                        </ul>
                    </Card>

                    <Card title="Cronograma" subtitle={c.resumen}>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead><tr className="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-500">
                                    <th className="py-1.5 pr-2">Cuota</th><th className="py-1.5 pr-2">Vence</th><th className="py-1.5 pr-2 text-right">Capital</th><th className="py-1.5 pr-2 text-right">Recargo</th>
                                    <th className="py-1.5 pr-2 text-right">Monto</th><th className="py-1.5 pr-2 text-right">Pagado</th><th className="py-1.5">Estado</th>
                                </tr></thead>
                                <tbody>
                                    {cuotas.map((q) => (
                                        <tr key={q.id} className="border-b border-slate-50">
                                            <td className="py-1.5 pr-2 font-semibold">{q.numero}{q.numero === 1 && c.primera_al_firmar ? ' (al firmar)' : ''}</td>
                                            <td className="py-1.5 pr-2">{fecha(q.vence_el)}</td>
                                            <td className="py-1.5 pr-2 text-right tabular-nums">{bsFmt(q.capital)}</td>
                                            <td className="py-1.5 pr-2 text-right tabular-nums">{bsFmt(q.interes)}</td>
                                            <td className="py-1.5 pr-2 text-right font-bold tabular-nums">{bsFmt(q.monto)}</td>
                                            <td className="py-1.5 pr-2 text-right tabular-nums">{bsFmt(q.pagado)}</td>
                                            <td className="py-1.5">{porFirmar ? <Badge>Sin firmar</Badge> : estadoCuota(q)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <p className="mt-2 text-xs text-slate-500">El atraso no genera recargos ni multas: solo se cuentan los días.</p>
                    </Card>

                    {vigente && (
                        <Card title="Registrar pago" subtitle="Se aplica a la cuota pendiente más antigua; se aceptan pagos parciales. El cliente recibe el recibo por correo.">
                            <form className="grid gap-3 sm:grid-cols-4" onSubmit={(e) => { e.preventDefault(); pago.post(route('admin.creditos.pagar', c.id), { preserveScroll: true, onSuccess: () => pago.reset('nota') }); }}>
                                <Field label="Monto (Bs)" error={pago.errors.monto}><Input type="number" step="0.01" min="0.01" max={c.saldo} value={pago.data.monto} onChange={(e) => pago.setData('monto', e.target.value)} /></Field>
                                <Field label="Método" error={pago.errors.metodo}><Select value={pago.data.metodo} onChange={(e) => pago.setData('metodo', e.target.value)}>{Object.entries(metodos).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></Field>
                                <Field label="Fecha" error={pago.errors.pagado_el}><Input type="date" max={hoy()} value={pago.data.pagado_el} onChange={(e) => pago.setData('pagado_el', e.target.value)} /></Field>
                                <Field label="Nota" error={pago.errors.nota}><Input value={pago.data.nota} onChange={(e) => pago.setData('nota', e.target.value)} placeholder="N.º de comprobante…" /></Field>
                                <div className="flex flex-wrap items-center gap-2 sm:col-span-4">
                                    <Button type="submit" variant="primary" disabled={pago.processing}><Wallet className="h-4 w-4" /> Registrar pago</Button>
                                    {liquidacion && <Button variant="success" onClick={() => setModal('liquidar')}>Liquidar el total hoy: {bsFmt(liquidacion.monto)}</Button>}
                                    <span className="text-xs text-slate-500">Saldo: <b>{bsFmt(c.saldo)}</b></span>
                                </div>
                            </form>
                        </Card>
                    )}

                    <Card title="Pagos">
                        {pagos.length === 0 ? <p className="text-sm text-slate-500">Todavía no hay pagos.</p> : (
                            <ul className="divide-y divide-slate-100 text-sm">
                                {pagos.map((p) => (
                                    <li key={p.id} className={`flex flex-wrap items-center gap-3 py-2 ${p.anulado_en ? 'opacity-60' : ''}`}>
                                        <span className={`font-bold tabular-nums ${p.anulado_en ? 'line-through' : ''}`}>{bsFmt(p.monto)}</span>
                                        <span>{p.metodo_label} · {fecha(p.pagado_el)}{p.liquidacion ? ' · liquidación sin penalidad' : ''}{p.usuario ? ` · ${p.usuario}` : ''}</span>
                                        {p.nota && <span className="text-slate-500">{p.nota}</span>}
                                        {p.anulado_en && <Badge tone="rose">Anulado: {p.motivo_anulacion}</Badge>}
                                        {!p.anulado_en && puedeAnularPagos && ['vigente', 'pagado'].includes(c.estado) && (
                                            <Button variant="ghost" className="ml-auto !px-2 !py-1 text-xs text-red-600" onClick={() => setModal({ anularPago: p })}>Anular</Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    <Card title="Bitácora" subtitle="Todo lo que pasó con este crédito, con quién y cuándo.">
                        <form className="mb-4 grid gap-2 sm:grid-cols-[130px_1fr_160px_auto]" onSubmit={(e) => { e.preventDefault(); evento.post(route('admin.creditos.evento', c.id), { preserveScroll: true, onSuccess: () => evento.reset() }); }}>
                            <Select value={evento.data.tipo} onChange={(e) => evento.setData('tipo', e.target.value)}>{Object.entries(tiposEvento).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select>
                            <Input value={evento.data.texto} onChange={(e) => evento.setData('texto', e.target.value)} placeholder="Qué se habló o se acordó…" />
                            <Input type="date" min={hoy()} value={evento.data.proximo_contacto} onChange={(e) => evento.setData('proximo_contacto', e.target.value)} title="Próximo contacto (opcional)" />
                            <Button type="submit" disabled={evento.processing || !evento.data.texto}>Anotar</Button>
                        </form>
                        {(evento.errors.texto || evento.errors.proximo_contacto) && <p className="-mt-2 mb-2 text-xs font-semibold text-red-600">{evento.errors.texto || evento.errors.proximo_contacto}</p>}
                        <ol className="relative space-y-3 border-l border-slate-200 pl-4">
                            {eventos.map((e) => (
                                <li key={e.id} className="text-sm">
                                    <span className="absolute -left-1.5 mt-1.5 h-3 w-3 rounded-full border-2 border-white bg-slate-300" />
                                    <p className="text-xs text-slate-400">{fmtDate(e.cuando)} · {e.usuario ?? 'Sistema'} · {e.tipo}</p>
                                    <p className="text-slate-800">{e.texto}</p>
                                    {e.proximo_contacto && <p className="text-xs text-violet-700">Próximo contacto: {fecha(e.proximo_contacto)}{e.atendido_en ? ' (atendido)' : ''}</p>}
                                </li>
                            ))}
                        </ol>
                    </Card>
                </div>

                <div className="space-y-5">
                    <Card title="Saldo">
                        <p className="text-3xl font-black tabular-nums text-slate-900">{bsFmt(c.saldo)}</p>
                        <p className="text-xs text-slate-500">Pagado {bsFmt(c.pagado)} de {bsFmt(c.total_a_pagar)}</p>
                    </Card>

                    {c.estado === 'pagado' && !c.imei_traspasado_en && (
                        <Card title="Traspasar al cliente el registro de los IMEI" subtitle="DS 353, art. 5.III. Se hace ante la operadora, sin costo, dentro de los cinco días hábiles del último pago.">
                            <Button variant="success" onClick={() => router.post(route('admin.creditos.traspasarImei', c.id), {}, { preserveScroll: true })}><CheckCircle2 className="h-4 w-4" /> Marcar como hecho</Button>
                        </Card>
                    )}

                    <Card title="Plan">
                        <dl className="grid grid-cols-2 gap-3">
                            <Dato label="Precio a crédito">{bsFmt(c.precio_credito)}</Dato>
                            <Dato label="Precio al contado (interno)">{bsFmt(c.precio_contado)}</Dato>
                            {c.valor_permuta > 0 && <Dato label="Permuta">− {bsFmt(c.valor_permuta)}</Dato>}
                            <Dato label="Ganancia (recargo, interno)">{bsFmt(c.total_intereses)} · {c.tasa_mensual} % por mes</Dato>
                            <Dato label="Total en cuotas">{bsFmt(c.total_a_pagar)}</Dato>
                            <Dato label="Entrega">{c.ciudad_entrega ? `${c.ciudad_entrega}${c.envio_sin_costo ? ' · envío sin costo' : ''}` : null}</Dato>
                            <Dato label="MDM">{c.mdm ? 'Sí, hasta el pago total' : 'No'}</Dato>
                        </dl>
                        {permutas.length > 0 && <ul className="mt-3 text-xs text-slate-600">{permutas.map((p, i) => <li key={i}>Permuta: {p.nombre}{p.identificacion ? ` (${p.identificacion})` : ''} · {bsFmt(p.valor)}</li>)}</ul>}
                        <div className="mt-4"><Semaforo riesgo={riesgo} /></div>
                        {c.riesgo_nivel && <p className="mt-2 text-xs text-slate-500">Al firmar: {c.riesgo_nivel === 'verde' ? 'dentro de la lista' : 'pasaba la lista'} ({c.riesgo_tasa} % por mes).</p>}
                    </Card>

                    <Card title="Cliente">
                        <dl className="grid grid-cols-2 gap-3">
                            <Dato label="Nombre">{c.nombre}</Dato>
                            <Dato label="Carnet">{[c.ci_numero, c.ci_complemento].filter(Boolean).join('-')} {c.ci_expedido}</Dato>
                            <Dato label="Tipo">{c.tipo_cliente_label}</Dato>
                            <Dato label="NIT">{c.nit}</Dato>
                            <Dato label="Teléfono"><a href={`https://wa.me/${waNumero(c.telefono)}`} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 underline"><MessageCircle className="h-3.5 w-3.5" />{c.telefono}</a></Dato>
                            <Dato label="Correo">{c.correo}</Dato>
                            <Dato label="Domicilio">{c.domicilio}, {c.ciudad}</Dato>
                            <Dato label="Ocupación">{c.ocupacion}</Dato>
                        </dl>
                        <div className="mt-3 text-xs text-slate-600">
                            {(c.referencias ?? []).map((r, i) => <p key={i}>Referencia: {r.nombre} ({r.relacion}) · {r.telefono}</p>)}
                            {c.garante?.nombre && <p>Garante: {c.garante.nombre} · C.I. {c.garante.ci} · {c.garante.telefono}</p>}
                        </div>
                    </Card>

                    <Card title="Equipo"><FichaEquipo e={c.equipo} /></Card>

                    <Card title="Registros" subtitle="Reconocimiento notarial de las firmas en papel y registro de los IMEI a nombre de la tienda.">
                        <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); registros.put(route('admin.creditos.registros', c.id), { preserveScroll: true }); }}>
                            <Field label="Firmas reconocidas ante notario el" error={registros.errors.notario_el}><Input type="date" max={hoy()} value={registros.data.notario_el} onChange={(e) => registros.setData('notario_el', e.target.value)} /></Field>
                            <Field label="Nota (notaría, número)" error={registros.errors.notario_nota}><Input value={registros.data.notario_nota} onChange={(e) => registros.setData('notario_nota', e.target.value)} /></Field>
                            <Field label="IMEI registrados a nombre de la tienda en la operadora el" error={registros.errors.imei_registrado_el}><Input type="date" max={hoy()} value={registros.data.imei_registrado_el} onChange={(e) => registros.setData('imei_registrado_el', e.target.value)} /></Field>
                            <Button type="submit" disabled={registros.processing}>Guardar</Button>
                        </form>
                    </Card>

                    {(vigente || porFirmar) && (
                        <Card title="Cerrar">
                            {vigente && <Button variant="danger" onClick={() => setModal('resolver')}><Scale className="h-4 w-4" /> Resolver</Button>}
                            {porFirmar && <Button variant="danger" onClick={() => setModal('anular')}><Ban className="h-4 w-4" /> Anular</Button>}
                        </Card>
                    )}
                </div>
            </div>

            {modal === 'qr' && enlace && (
                <Modal title="Escanear con el celular" onClose={cerrar}>
                    <div className="flex flex-col items-center gap-3 text-center">
                        <QRCodeSVG value={enlace.url} size={220} />
                        <p className="text-sm text-slate-600">Escanéalo con el celular o la tablet. Abre una página sin iniciar sesión, solo para los documentos de este crédito, durante {enlace.minutos} minutos. Lo que subas aparece aquí solo.</p>
                    </div>
                </Modal>
            )}

            {modal === 'remoto' && (
                <Modal title="Enlace de firma para el celular del cliente" onClose={cerrar} footer={!enlace && <Button variant="primary" disabled={!firmaTienda || ocupado} onClick={() => pedirEnlace(true)}>Generar y copiar enlace</Button>}>
                    {!enlace ? (
                        <>
                            <p className="mb-3 text-sm text-slate-600">Para un cliente de otra ciudad: firma tú primero por la tienda. El cliente recibe un enlace de un solo uso que vence en 48 horas y firma desde su celular.</p>
                            <FirmaCanvas titulo="Firma de quien atiende por la tienda" onChange={setFirmaTienda} />
                        </>
                    ) : (
                        <div className="space-y-3 text-sm">
                            <p className="break-all rounded-xl bg-slate-50 p-3 font-mono text-xs">{enlace.url}</p>
                            <div className="flex flex-wrap gap-2">
                                <Button onClick={() => navigator.clipboard?.writeText(enlace.url).then(() => showToast('Enlace copiado.'))}><Copy className="h-4 w-4" /> Copiar</Button>
                                <a href={`https://wa.me/${waNumero(c.telefono)}?text=${encodeURIComponent(mensajeFirma)}`} target="_blank" rel="noopener noreferrer" className={buttonCls('success')}><MessageCircle className="h-4 w-4" /> Enviar por WhatsApp</a>
                            </div>
                        </div>
                    )}
                </Modal>
            )}

            {modal === 'liquidar' && liquidacion && (
                <Modal title="Liquidar el total hoy" onClose={cerrar} footer={<Button variant="success" disabled={liquidar.processing} onClick={() => liquidar.post(route('admin.creditos.liquidar', c.id), opciones)}>Cobrar {bsFmt(liquidacion.monto)}</Button>}>
                    <p className="text-sm text-slate-600">Pago anticipado sin penalidad: el capital pendiente más el recargo de los días corridos hasta hoy. Se le descuentan <b>{bsFmt(liquidacion.ahorro)}</b> del recargo de los meses que no corrieron.</p>
                    <div className="mt-3 grid gap-3 sm:grid-cols-2">
                        <Field label="Método"><Select value={liquidar.data.metodo} onChange={(e) => liquidar.setData('metodo', e.target.value)}>{Object.entries(metodos).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></Field>
                        <Field label="Nota"><Input value={liquidar.data.nota} onChange={(e) => liquidar.setData('nota', e.target.value)} /></Field>
                    </div>
                </Modal>
            )}

            {modal?.anularPago && (
                <Modal title="Anular pago" onClose={cerrar} footer={<Button variant="danger" disabled={anular.processing} onClick={() => anular.post(route('admin.creditos.pagos.anular', [c.id, modal.anularPago.id]), opciones)}>Anular {bsFmt(modal.anularPago.monto)}</Button>}>
                    <Field label="Motivo (queda en la bitácora)" error={anular.errors.motivo}><Textarea value={anular.data.motivo} onChange={(e) => anular.setData('motivo', e.target.value)} /></Field>
                </Modal>
            )}

            {modal === 'resolver' && (
                <Modal title="Resolver el contrato" onClose={cerrar} footer={<Button variant="danger" disabled={cierre.processing} onClick={() => cierre.post(route('admin.creditos.resolver', c.id), opciones)}>Resolver</Button>}>
                    <p className="mb-3 text-sm text-slate-600">Solo por incumplimiento grave y después del aviso escrito de cinco días que pide el contrato. Es manual y queda en la bitácora.</p>
                    <Field label="Motivo" error={cierre.errors.motivo}><Textarea value={cierre.data.motivo} onChange={(e) => cierre.setData('motivo', e.target.value)} /></Field>
                    <label className="mt-3 flex items-center gap-2 text-sm"><input type="checkbox" checked={cierre.data.devolver} onChange={(e) => cierre.setData('devolver', e.target.checked)} /> El equipo volvió: dejarlo disponible en el inventario</label>
                </Modal>
            )}

            {modal === 'anular' && (
                <Modal title="Anular el crédito" onClose={cerrar} footer={<Button variant="danger" disabled={cierre.processing} onClick={() => cierre.post(route('admin.creditos.anular', c.id), opciones)}>Anular</Button>}>
                    <p className="mb-3 text-sm text-slate-600">Solo antes de firmar. El equipo sigue disponible.</p>
                    <Field label="Motivo" error={cierre.errors.motivo}><Textarea value={cierre.data.motivo} onChange={(e) => cierre.setData('motivo', e.target.value)} /></Field>
                </Modal>
            )}
        </AdminLayout>
    );
}
