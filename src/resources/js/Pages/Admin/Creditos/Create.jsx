import { Link, useForm } from '@inertiajs/react';
import { route } from 'ziggy-js';
import axios from 'axios';
import { useMemo, useState } from 'react';
import { ArrowLeft, CheckCircle2, Lightbulb, Pencil, Plus, Search, ShieldAlert, ShieldCheck, Trash2 } from 'lucide-react';
import ModalPermutaComponent, { TIPOS_PERMUTA, describirEquipo } from '@/Components/ModalPermutaComponent';
import AdminLayout from '@/Layouts/AdminLayout';
import { Badge, Button, Field, Input, PageHeader, Segmented, Select, StepCard, Switch, Toast, bsFmt, buttonCls, useToast } from '@/Components/Admin/ui';
import { INICIAL, TIENDA, armarPlan, opciones } from '@/Components/Admin/creditos';
import { procedenciaDePermuta } from '@/Components/Panel/Ventas/buscador';
import { fecha } from './Index';

const hoyIso = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
const enUnMes = () => { const d = new Date(); d.setMonth(d.getMonth() + 1); return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
const pct = (n) => (n === null || n === undefined ? '—' : `${Number(n).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} %`);

function Opcion({ checked, onChange, label }) {
    return <label className="flex items-center gap-2 text-sm text-slate-700"><Switch checked={checked} onChange={onChange} label={label} /> {label}</label>;
}

/** Ficha completa del equipo, de solo lectura (lo que va al contrato). */
export function FichaEquipo({ e }) {
    const filas = [
        ['Modelo', `${e.tipo_label} ${e.marca ?? ''} ${e.nombre}`], ['Capacidad', e.capacidad], ['Procesador', e.procesador], ['RAM', e.ram],
        ['Color', e.color], ['Condición', e.condicion], ['SIM', e.sim], ['Batería', e.bateria], ['IMEI 1', e.imei_1], ['IMEI 2', e.imei_2],
        ['Número de serie', e.numero_serie], ['Garantía', e.garantia_meses ? `${e.garantia_meses} meses` : null],
    ].filter(([, v]) => v);
    return (
        <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm sm:grid-cols-3">
            {filas.map(([k, v]) => <div key={k}><dt className="text-[11px] font-bold uppercase tracking-wide text-slate-400">{k}</dt><dd className="font-semibold text-slate-900">{v}</dd></div>)}
        </dl>
    );
}

/** Solo para el personal: el plan frente a la lista publicada (precio a crédito = contado + recargo de la lista). */
export function Semaforo({ riesgo }) {
    if (!riesgo) return null;
    const verde = riesgo.nivel === 'verde';
    return (
        <div className={`rounded-2xl border p-4 ${verde ? 'border-emerald-200 bg-emerald-50' : 'border-rose-200 bg-rose-50'}`}>
            <div className="flex items-start gap-3">
                {verde ? <ShieldCheck className="h-6 w-6 shrink-0 text-emerald-600" /> : <ShieldAlert className="h-6 w-6 shrink-0 text-rose-600" />}
                <div className="min-w-0 flex-1 text-sm">
                    <p className={`font-black ${verde ? 'text-emerald-800' : 'text-rose-800'}`}>{verde ? 'Dentro de la lista publicada' : 'Pasa la lista de hoy'}</p>
                    <p className="mt-0.5 text-slate-600">
                        Lista: <b>{bsFmt(riesgo.lista)}</b> ({pct(riesgo.tasa_lista)} por mes sobre lo que queda debiendo). Ganancia de este plan: <b>{bsFmt(riesgo.ganancia)}</b> ({pct(riesgo.tasa)} por mes).
                        <span className="text-slate-400"> Solo para el personal: el cliente ve el precio a plazos, sin recargo ni porcentaje.</span>
                    </p>
                </div>
            </div>
        </div>
    );
}

function Cronograma({ filas, primeraAlFirmar }) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-sm">
                <thead><tr className="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-500">
                    <th className="py-1.5 pr-2">Cuota</th><th className="py-1.5 pr-2">Vence</th><th className="py-1.5 pr-2 text-right">Capital</th>
                    <th className="py-1.5 pr-2 text-right">Recargo</th><th className="py-1.5 pr-2 text-right">Monto</th><th className="py-1.5 text-right">Falta</th>
                </tr></thead>
                <tbody>
                    {filas.map((f) => (
                        <tr key={f.numero} className="border-b border-slate-50">
                            <td className="py-1.5 pr-2 font-semibold">{f.numero}{f.numero === 1 && primeraAlFirmar ? ' (al firmar)' : ''}</td>
                            <td className="py-1.5 pr-2">{fecha(f.vence_el)}</td>
                            <td className="py-1.5 pr-2 text-right tabular-nums">{bsFmt(f.capital)}</td>
                            <td className="py-1.5 pr-2 text-right tabular-nums">{bsFmt(f.interes)}</td>
                            <td className="py-1.5 pr-2 text-right font-bold tabular-nums">{bsFmt(f.monto)}</td>
                            <td className="py-1.5 text-right tabular-nums text-slate-500">{bsFmt(f.saldo_restante)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

const MAX_PERMUTAS = 10;

export default function Create({ equipos, config, formularioPermuta = {} }) {
    const [toast, showToast] = useToast();
    const [modalPermuta, setModalPermuta] = useState(null); // { tipo, indice } · indice null = equipo nuevo
    const [tipoPermuta, setTipoPermuta] = useState('');
    const [buscar, setBuscar] = useState('');
    const [conGarante, setConGarante] = useState(false);
    const [objetivo, setObjetivo] = useState('');
    const [sugerido, setSugerido] = useState(null);

    const form = useForm({
        tipo_cliente: 'contrato', nombre: '', ci_numero: '', ci_complemento: '', ci_expedido: '', fecha_nacimiento: '', domicilio: '',
        ciudad: config.ciudad ?? '', telefono: '', correo: '', ocupacion: '', nit: '',
        referencias: [{ nombre: '', telefono: '', relacion: '' }, { nombre: '', telefono: '', relacion: '' }],
        garante: { nombre: '', ci: '', telefono: '', domicilio: '' },
        ciudad_entrega: config.ciudad ?? '', envio_sin_costo: false, mdm: true,
        equipo_tipo: '', equipo_id: null, permutas: [],
        plan: INICIAL, modo: 'lista', precio_credito: '', ganancia_mes: '',
        inicial_modo: 'pct', inicial_pct: config.inicial_por_defecto, cuota_inicial: '',
        numero_cuotas: config.cuotas_por_defecto, fecha_primera_cuota: enUnMes(),
    });
    const { data, setData, errors } = form;
    const set = (k) => (e) => setData(k, e?.target ? (e.target.type === 'checkbox' ? e.target.checked : e.target.value) : e);

    const equipo = equipos.find((e) => e.tipo === data.equipo_tipo && e.id === data.equipo_id) ?? null;
    const contado = equipo?.precio_venta ?? 0;
    const plan = useMemo(() => armarPlan(data, contado, hoyIso(), config.recargo_mensual, config.inicial_minima), [data, contado, config.recargo_mensual, config.inicial_minima]);
    const primeraAlFirmar = data.plan === TIENDA || (plan.inicial ?? 0) > 0;
    const tabla = useMemo(() => (!plan.error && plan.base > 0 ? opciones(data.plan, plan.base, plan.inicial, config.recargo_mensual, config.plazo_maximo) : []),
        [plan.base, plan.inicial, data.plan, plan.error, config.recargo_mensual, config.plazo_maximo]);
    const minimo = objetivo ? tabla.find((o) => o.recargo + 0.001 >= Number(objetivo))?.cuotas ?? null : null;

    const filtrados = equipos.filter((e) => !buscar || `${e.nombre} ${e.capacidad ?? ''} ${e.color ?? ''} ${e.imei_1 ?? ''} ${e.numero_serie ?? ''}`.toLowerCase().includes(buscar.toLowerCase()));
    const docs = config.requisitos[data.tipo_cliente] ?? [];

    const buscarCliente = async () => {
        if (data.telefono.trim().length < 7) return;
        const { data: r } = await axios.get(route('admin.creditos.cliente'), { params: { telefono: data.telefono.trim() } });
        setSugerido(r.cliente);
    };
    const usarSugerido = () => {
        const s = sugerido;
        setData((d) => ({ ...d, ...Object.fromEntries(Object.entries(s).filter(([k, v]) => k !== 'origen' && v !== null && v !== undefined)) }));
        setSugerido(null);
        showToast('Datos cargados. Revísalos con el carnet a la vista.');
    };

    const siguiente = !data.nombre || !data.correo ? ['Llena los datos del cliente.', '#paso-cliente']
        : !equipo ? ['Elige el equipo que se lleva.', '#paso-equipo']
            : plan.error ? [plan.error, '#paso-plan']
                : ['Revisa el resumen y crea el crédito. Después cargas los documentos y lo pasas a firmar.', '#paso-revisar'];

    const enviar = (e) => {
        e.preventDefault();
        form.transform((d) => ({ ...d, garante: conGarante ? d.garante : null, cuota_inicial: d.inicial_modo === 'bs' ? d.cuota_inicial : null,
            // La procedencia propuesta que nadie cambió se rearma con el cliente de este momento (igual que en la venta)
            permutas: d.permutas.map(({ tipo, datos, procedenciaAuto }) => ({
                tipo,
                datos: datos.procedencia === procedenciaAuto ? { ...datos, procedencia: delCliente(d) } : datos,
            })) }));
        form.post(route('admin.creditos.store'), { onError: () => showToast('Revisa los campos marcados.', 'error') });
    };

    const err = (k) => errors[k];

    // El valor que se le reconoce al cliente es el «precio de costo» del formulario del inventario
    // El equipo que deja el cliente queda anclado a él: «Permuta de nombre · Cel. … · correo»
    const delCliente = (d) => procedenciaDePermuta({ nombre_cliente: d.nombre, telefono_cliente: d.telefono, correo_cliente: d.correo });
    const guardarPermuta = (equipo) => {
        const { indice, procedencia } = modalPermuta;
        const nuevo = { ...equipo, valor: Number(equipo.datos.precio_costo || 0),
            procedenciaAuto: indice === null ? procedencia : data.permutas[indice]?.procedenciaAuto };
        setData('permutas', indice === null ? [...data.permutas, nuevo] : data.permutas.map((p, i) => (i === indice ? nuevo : p)));
        setModalPermuta(null);
    };
    const erroresDePermuta = (i) => Object.fromEntries(Object.entries(errors)
        .filter(([k]) => k.startsWith(`permutas.${i}.`)).map(([k, m]) => [k.slice(`permutas.${i}.`.length), m]));

    return (
        <AdminLayout title="Nuevo crédito">
            <Toast toast={toast} />
            <PageHeader title="Nuevo crédito" subtitle="Crédito directo con la tienda, para un equipo propio de la tienda."
                actions={<Link href={route('admin.creditos.index')} className={buttonCls('secondary')}><ArrowLeft className="h-4 w-4" /> Volver</Link>} />

            <div className="mb-4 flex items-start gap-3 rounded-2xl border border-[rgb(var(--ab-acento-rgb)_/_0.25)] bg-[rgb(var(--ab-acento-rgb)_/_0.06)] p-4 text-sm">
                <Lightbulb className="h-5 w-5 shrink-0 text-[color:var(--ab-acento)]" />
                <p><b>¿Qué hago ahora?</b> {siguiente[0]} <a href={siguiente[1]} className="font-semibold underline">Ir al paso</a></p>
            </div>

            <form onSubmit={enviar} className="space-y-5">
                <div id="paso-cliente"><StepCard step={1} title="Cliente" subtitle="Con el carnet a la vista. Si el teléfono ya está registrado, se ofrecen sus datos.">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Teléfono (WhatsApp)" error={err('telefono')}>
                            <div className="flex gap-2"><Input value={data.telefono} onChange={set('telefono')} onBlur={buscarCliente} inputMode="tel" />
                                <Button onClick={buscarCliente} aria-label="Buscar cliente"><Search className="h-4 w-4" /></Button></div>
                        </Field>
                        <Field label="Tipo de cliente" error={err('tipo_cliente')}>
                            <Segmented options={Object.entries(config.tipos_cliente).map(([value, label]) => ({ value, label }))} value={data.tipo_cliente} onChange={set('tipo_cliente')} ariaLabel="Tipo de cliente" />
                        </Field>
                        <Field label="Correo (obligatorio)" error={err('correo')} hint="Le llega el contrato, cada recibo y los recordatorios."><Input type="email" value={data.correo} onChange={set('correo')} /></Field>
                    </div>
                    {sugerido && (
                        <div className="mt-3 flex flex-wrap items-center gap-3 rounded-xl bg-blue-50 p-3 text-sm text-blue-900">
                            <span>Este teléfono ya está en {sugerido.origen}: <b>{sugerido.nombre}</b>.</span>
                            <Button variant="primary" className="!py-1.5 text-xs" onClick={usarSugerido}>Usar sus datos</Button>
                            <Button variant="ghost" className="!py-1.5 text-xs" onClick={() => setSugerido(null)}>No</Button>
                        </div>
                    )}
                    <div className="mt-4 grid gap-4 sm:grid-cols-3">
                        <Field label="Nombre completo (como en el carnet)" error={err('nombre')}><Input value={data.nombre} onChange={set('nombre')} /></Field>
                        <Field label="Carnet de identidad" error={err('ci_numero') || err('ci_complemento') || err('ci_expedido')}>
                            <div className="grid grid-cols-[1fr_70px_70px] gap-2">
                                <Input value={data.ci_numero} onChange={set('ci_numero')} placeholder="Número" inputMode="numeric" />
                                <Input value={data.ci_complemento} onChange={set('ci_complemento')} placeholder="Compl." maxLength={5} />
                                <Input value={data.ci_expedido} onChange={set('ci_expedido')} placeholder="Exp." maxLength={5} />
                            </div>
                        </Field>
                        <Field label="Fecha de nacimiento" error={err('fecha_nacimiento')}><Input type="date" value={data.fecha_nacimiento} onChange={set('fecha_nacimiento')} /></Field>
                        <Field label="Domicilio" error={err('domicilio')}><Input value={data.domicilio} onChange={set('domicilio')} /></Field>
                        <Field label="Ciudad" error={err('ciudad')}><Input value={data.ciudad} onChange={set('ciudad')} /></Field>
                        <Field label="Ocupación o trabajo" error={err('ocupacion')}><Input value={data.ocupacion} onChange={set('ocupacion')} /></Field>
                        {data.tipo_cliente === 'independiente' && (
                            <Field label="NIT (obligatorio para independiente)" error={err('nit')} hint="Sin NIT no hay crédito: ofrécele contado o permuta."><Input value={data.nit} onChange={set('nit')} /></Field>
                        )}
                    </div>

                    <p className="mt-5 text-xs font-bold uppercase tracking-wide text-slate-500">Dos referencias personales</p>
                    <div className="mt-2 grid gap-3 sm:grid-cols-2">
                        {data.referencias.map((r, i) => (
                            <div key={i} className="grid grid-cols-3 gap-2">
                                {['nombre', 'telefono', 'relacion'].map((k) => (
                                    <Input key={k} value={r[k]} placeholder={{ nombre: 'Nombre', telefono: 'Teléfono', relacion: 'Relación' }[k]}
                                        onChange={(e) => setData('referencias', data.referencias.map((x, j) => (j === i ? { ...x, [k]: e.target.value } : x)))}
                                        className={err(`referencias.${i}.${k}`) ? '!border-red-400' : ''} />
                                ))}
                            </div>
                        ))}
                    </div>
                    {err('referencias') && <p className="mt-1 text-xs font-semibold text-red-600">{err('referencias')}</p>}

                    <div className="mt-5 flex flex-wrap gap-6">
                        <Opcion checked={conGarante} onChange={setConGarante} label="Tiene garante (fiador solidario)" />
                        <Opcion checked={data.envio_sin_costo} onChange={set('envio_sin_costo')} label="Envío sin costo" />
                        <Opcion checked={data.mdm} onChange={set('mdm')} label="Equipo administrado por la tienda (MDM) hasta el pago total" />
                    </div>
                    {conGarante && (
                        <div className="mt-3 grid gap-3 sm:grid-cols-4">
                            {[['nombre', 'Nombre del garante'], ['ci', 'Carnet'], ['telefono', 'Teléfono'], ['domicilio', 'Domicilio']].map(([k, l]) => (
                                <Field key={k} label={l} error={err(`garante.${k}`)}><Input value={data.garante[k]} onChange={(e) => setData('garante', { ...data.garante, [k]: e.target.value })} /></Field>
                            ))}
                        </div>
                    )}
                    <div className="mt-3 max-w-xs"><Field label="Ciudad de entrega" error={err('ciudad_entrega')} hint="Si es de otra ciudad, se envía el equipo."><Input value={data.ciudad_entrega} onChange={set('ciudad_entrega')} /></Field></div>
                    <p className="mt-4 text-xs text-slate-500">Documentos que se piden antes de firmar ({config.tipos_cliente[data.tipo_cliente]}): {docs.map((d) => config.documentos[d]).join(' · ')}. Se cargan en la ficha del crédito.</p>
                </StepCard></div>

                <div id="paso-equipo"><StepCard step={2} title="Equipo" subtitle="Solo equipos de la tienda (no del proveedor), disponibles y sin reserva. El costo nunca se muestra.">
                    {equipo ? (
                        <div className="rounded-xl border border-slate-200 p-4">
                            <div className="mb-3 flex items-center justify-between gap-3">
                                <p className="font-bold text-slate-900">Precio al contado: {bsFmt(contado)}</p>
                                <Button variant="ghost" onClick={() => setData((d) => ({ ...d, equipo_tipo: '', equipo_id: null }))}>Cambiar</Button>
                            </div>
                            <FichaEquipo e={equipo} />
                        </div>
                    ) : (
                        <>
                            <Input value={buscar} onChange={(e) => setBuscar(e.target.value)} placeholder="Buscar por modelo, color, IMEI o serie…" />
                            <div className="mt-3 grid max-h-80 gap-2 overflow-y-auto sm:grid-cols-2">
                                {filtrados.map((e) => (
                                    <button type="button" key={`${e.tipo}-${e.id}`} onClick={() => setData((d) => ({ ...d, equipo_tipo: e.tipo, equipo_id: e.id, precio_credito: e.precio_venta }))}
                                        className="rounded-xl border border-slate-200 p-3 text-left text-sm hover:border-[#011446]">
                                        <p className="font-bold text-slate-900">{e.nombre} {e.capacidad} {e.color}</p>
                                        <p className="text-xs text-slate-500">{e.tipo_label} · {e.condicion ?? '—'} · {e.imei_1 ? `IMEI ${e.imei_1}` : e.numero_serie}</p>
                                        <p className="mt-1 font-semibold">{bsFmt(e.precio_venta)}</p>
                                    </button>
                                ))}
                                {filtrados.length === 0 && <p className="text-sm text-slate-500">No hay equipos disponibles con ese filtro.</p>}
                            </div>
                        </>
                    )}
                    {err('equipo_id') && <p className="mt-2 text-xs font-semibold text-red-600">{err('equipo_id')}</p>}
                </StepCard></div>

                <div id="paso-permuta"><StepCard step={3} title="Permuta (opcional)" subtitle="El valor del equipo que entrega el cliente se descuenta del precio y el resto va en cuotas.">
                    {data.permutas.length > 0 && (
                        <ul className="mb-3 space-y-2">
                            {data.permutas.map((p, i) => {
                                const { nombre, detalle } = describirEquipo(p.tipo, p.datos);
                                const conError = Object.keys(erroresDePermuta(i)).length > 0;
                                return (
                                    <li key={i} className={`flex flex-wrap items-center gap-3 rounded-xl border px-4 py-3 ${conError ? 'border-red-200 bg-red-50' : 'border-emerald-200 bg-emerald-50'}`}>
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-sm font-bold text-slate-900">{nombre}</p>
                                            <p className="truncate text-xs text-slate-600">{detalle}</p>
                                            <p className={`text-xs font-semibold ${conError ? 'text-red-700' : 'text-emerald-800'}`}>
                                                {conError ? 'Revisa los datos de este equipo.' : `Se le reconoce ${bsFmt(p.valor)}: se descuenta del precio`}
                                            </p>
                                        </div>
                                        <Button className="h-9 px-3" onClick={() => setModalPermuta({ tipo: p.tipo, indice: i })}><Pencil className="h-4 w-4" /> Editar</Button>
                                        <Button variant="danger" className="h-9 px-3" aria-label={`Quitar ${nombre}`}
                                            onClick={() => setData('permutas', data.permutas.filter((_, j) => j !== i))}><Trash2 className="h-4 w-4" /> Quitar</Button>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                    <div className="grid gap-3 md:grid-cols-[1fr_auto] md:items-end">
                        <Field label={data.permutas.length ? '¿Entrega otro equipo?' : '¿Entrega algún equipo? (opcional)'}
                            hint="Se carga con el mismo formulario del inventario y entra al inventario en permuta.">
                            <Select value={tipoPermuta} onChange={(e) => setTipoPermuta(e.target.value)}>
                                <option value="">Sin permuta</option>
                                {TIPOS_PERMUTA.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
                            </Select>
                        </Field>
                        <Button variant="primary" className="h-11 px-5" disabled={!tipoPermuta || data.permutas.length >= MAX_PERMUTAS}
                            onClick={() => setModalPermuta({ tipo: tipoPermuta, indice: null, procedencia: delCliente(data) })}><Plus className="h-4 w-4" /> Agregar equipo</Button>
                    </div>
                    {err('permutas') && <p className="mt-2 text-xs font-semibold text-red-600">{err('permutas')}</p>}
                </StepCard></div>

                <div id="paso-plan"><StepCard step={4} title="Plan de pagos" subtitle={`Precio de lista: contado + ${config.recargo_mensual} % por mes sobre lo que queda debiendo. Al firmar entra al menos el ${config.inicial_minima} % del contado (en dinero o con la permuta), en ${config.plazo_maximo} meses como máximo. Puedes cobrar menos, nunca más.`}>
                    <div className="grid gap-4 lg:grid-cols-2">
                        <Field label="Modalidad">
                            <Segmented options={[{ value: TIENDA, label: 'Cuotas iguales, la 1.ª al firmar' }, { value: INICIAL, label: 'Inicial + cuotas' }]} value={data.plan} onChange={set('plan')} ariaLabel="Modalidad" />
                        </Field>
                        <Field label="Armar desde">
                            <Segmented cols="grid-cols-3" options={[{ value: 'lista', label: 'Lista' }, { value: 'precio', label: 'Precio' }, { value: 'ganancia', label: 'Ganancia por mes' }]} value={data.modo} onChange={set('modo')} ariaLabel="Armar desde" />
                        </Field>
                    </div>
                    <div className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <Field label="Precio al contado"><Input value={bsFmt(contado)} readOnly className="bg-slate-50" /></Field>
                        {data.modo === 'precio'
                            ? <Field label="Precio de venta a crédito" error={err('precio_credito')} hint={`Entre el contado y la lista${plan.lista ? ` (${bsFmt(plan.lista)})` : ''}.`}><Input type="number" step="0.01" min={contado} value={data.precio_credito} onChange={set('precio_credito')} /></Field>
                            : <Field label="Precio de venta a crédito (calculado)" error={err('modo')}><Input value={plan.precio ? bsFmt(plan.precio) : '—'} readOnly className="bg-slate-50" /></Field>}
                        {data.modo === 'ganancia' && <Field label="Ganancia por mes (Bs)" error={err('ganancia_mes')} hint={`Precio a crédito = contado + ganancia × meses que queda debiendo${plan.lista ? `; la lista llega a ${bsFmt(plan.lista)}` : ''}.`}><Input type="number" step="0.01" value={data.ganancia_mes} onChange={set('ganancia_mes')} /></Field>}
                        <Field label={data.plan === TIENDA ? 'Número de cuotas (con la del día)' : 'Número de cuotas mensuales'} error={err('numero_cuotas')}>
                            <Input type="number" min={data.plan === TIENDA ? 2 : 1} max={config.plazo_maximo} value={data.numero_cuotas} onChange={set('numero_cuotas')} />
                        </Field>
                        {data.plan === INICIAL && (
                            <>
                                <Field label="Cuota inicial" error={err('cuota_inicial') || err('inicial_pct')} hint={data.inicial_modo === 'pct' ? `% del contado menos la permuta${plan.inicial ? ` = ${bsFmt(plan.inicial)}` : ''}.` : 'En bolivianos.'}>
                                    <div className="flex gap-2">
                                        <Input type="number" step="0.01" min="0" value={data.inicial_modo === 'pct' ? data.inicial_pct : data.cuota_inicial} onChange={set(data.inicial_modo === 'pct' ? 'inicial_pct' : 'cuota_inicial')} />
                                        <Select value={data.inicial_modo} onChange={(e) => setData((d) => ({ ...d, inicial_modo: e.target.value, cuota_inicial: e.target.value === 'bs' ? plan.inicial || '' : d.cuota_inicial }))} className="!w-24">
                                            <option value="pct">%</option><option value="bs">Bs</option>
                                        </Select>
                                    </div>
                                </Field>
                                <Field label="Primera cuota mensual" error={err('fecha_primera_cuota')}><Input type="date" value={data.fecha_primera_cuota} onChange={set('fecha_primera_cuota')} /></Field>
                            </>
                        )}
                    </div>

                    {plan.error ? <p className="mt-4 rounded-xl bg-amber-50 p-3 text-sm font-semibold text-amber-800">{plan.error}</p> : (
                        <div className="mt-5 space-y-4">
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                {[['Precio a crédito', plan.precio], [data.plan === TIENDA ? 'Cuota' : 'Cuota mensual', plan.cuota], ['Ganancia (recargo)', plan.recargo], ['Total en cuotas', plan.total]].map(([l, v]) => (
                                    <div key={l} className="rounded-xl bg-slate-50 p-3"><p className="text-[11px] font-bold uppercase text-slate-500">{l}</p><p className="text-lg font-black tabular-nums">{bsFmt(v)}</p></div>
                                ))}
                            </div>
                            <Semaforo riesgo={{ lista: plan.lista, ganancia: plan.recargo, tasa: plan.tasa, tasa_lista: config.recargo_mensual, nivel: 'verde' }} />
                            <Cronograma filas={plan.cronograma} primeraAlFirmar={primeraAlFirmar} />

                            <details className="rounded-xl border border-slate-200 p-3">
                                <summary className="cursor-pointer text-sm font-bold text-slate-900">¿Cuántas cuotas? Compara plazos con la lista</summary>
                                <div className="mt-3 max-w-xs"><Field label="Ganancia que quiero (Bs)" hint={objetivo ? (minimo ? `Mínimo ${minimo} cuotas.` : 'No se llega en el plazo máximo.') : 'Opcional: marca el plazo mínimo.'}>
                                    <Input type="number" step="0.01" value={objetivo} onChange={(e) => setObjetivo(e.target.value)} />
                                </Field></div>
                                <div className="mt-3 max-h-72 overflow-y-auto">
                                    <table className="w-full text-sm">
                                        <thead><tr className="text-left text-xs uppercase text-slate-500"><th className="py-1">Cuotas</th><th className="py-1 text-right">Cuota</th><th className="py-1 text-right">Recargo</th><th className="py-1 text-right">Total</th><th /></tr></thead>
                                        <tbody>
                                            {tabla.map((o) => (
                                                <tr key={o.cuotas} className={`border-t border-slate-50 ${o.cuotas === minimo ? 'bg-emerald-50 font-bold' : ''} ${o.cuotas === Number(data.numero_cuotas) ? 'bg-slate-100' : ''}`}>
                                                    <td className="py-1">{o.cuotas}</td><td className="py-1 text-right tabular-nums">{bsFmt(o.cuota)}</td>
                                                    <td className="py-1 text-right tabular-nums">{bsFmt(o.recargo)}</td><td className="py-1 text-right tabular-nums">{bsFmt(o.total)}</td>
                                                    <td className="py-1 text-right"><button type="button" className="text-xs font-semibold text-[#011446] underline" onClick={() => setData((d) => ({ ...d, numero_cuotas: o.cuotas, modo: 'lista' }))}>Usar</button></td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        </div>
                    )}
                </StepCard></div>

                <div id="paso-revisar"><StepCard step={5} title="Revisar y crear" subtitle="El contrato se genera al firmar. Antes hay que cargar los documentos en la ficha del crédito.">
                    {equipo && !plan.error ? (
                        <ul className="space-y-1 text-sm text-slate-700">
                            <li><CheckCircle2 className="mr-1 inline h-4 w-4 text-emerald-600" />{data.nombre || 'Cliente sin nombre'} · {config.tipos_cliente[data.tipo_cliente]}</li>
                            <li><CheckCircle2 className="mr-1 inline h-4 w-4 text-emerald-600" />{equipo.nombre} {equipo.capacidad} {equipo.color}</li>
                            <li><CheckCircle2 className="mr-1 inline h-4 w-4 text-emerald-600" />Precio de venta a crédito {bsFmt(plan.precio)} · {plan.cronograma.length} cuotas · total {bsFmt(plan.total)}</li>
                            <li><Badge tone="emerald">{plan.enLista ? 'Precio de la lista' : `Por debajo de la lista (${bsFmt(plan.lista)})`}</Badge></li>
                        </ul>
                    ) : <p className="text-sm text-slate-500">Completa el equipo y el plan.</p>}
                    {Object.keys(errors).length > 0 && <p className="mt-3 text-sm font-semibold text-red-600">Hay {Object.keys(errors).length} campos por revisar más arriba.</p>}
                    <div className="mt-4 flex justify-end">
                        <Button type="submit" variant="primary" disabled={form.processing || !equipo || !!plan.error}>Crear crédito</Button>
                    </div>
                </StepCard></div>
            </form>
            {modalPermuta && (
                <ModalPermutaComponent
                    key={`${modalPermuta.tipo}-${modalPermuta.indice ?? 'nuevo'}`}
                    tipo={modalPermuta.tipo}
                    inicial={modalPermuta.indice === null ? null : data.permutas[modalPermuta.indice]}
                    errores={modalPermuta.indice === null ? {} : erroresDePermuta(modalPermuta.indice)}
                    marcas={formularioPermuta.marcas}
                    sugerencias={formularioPermuta.sugerencias?.[modalPermuta.tipo]}
                    revisarCodigo
                    procedencia={modalPermuta.procedencia}
                    onClose={() => setModalPermuta(null)}
                    onGuardar={guardarPermuta}
                />
            )}
        </AdminLayout>
    );
}
