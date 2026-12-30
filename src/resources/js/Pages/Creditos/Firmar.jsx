import { Head, useForm } from '@inertiajs/react';
import { CheckCircle2, FileSignature, XCircle } from 'lucide-react';
import FirmaCanvas from '@/Components/Creditos/FirmaCanvas';

function Marco({ children }) {
    return (
        <div className="min-h-screen bg-slate-100 px-3 py-6 sm:px-6">
            <div className="mx-auto max-w-3xl">
                <p className="mb-4 text-center text-lg font-black tracking-wide text-[#011446]">APPLE BOSS</p>
                {children}
            </div>
        </div>
    );
}

/**
 * La firma del contrato de crédito, sin iniciar sesión: en la tablet de la tienda o en el celular del cliente.
 * El cliente lee el contrato completo (lo mismo que dice el PDF), escribe su nombre y su carnet, marca las casillas y firma.
 */
export default function Firmar({ estado, codigo, contrato, garante, mdm, tienda, postUrl, correo }) {
    const form = useForm({
        nombre: '', ci: '', acepta_contrato: false, acepta_datos: false, buro: false, mdm: false,
        firma_cliente: null, firma_garante: null, firma_tienda: null,
    });
    const { data, setData, errors } = form;

    if (estado !== 'pendiente') {
        return (
            <Marco>
                <Head title={`Contrato ${codigo}`} />
                <div className="rounded-2xl bg-white p-8 text-center shadow-sm">
                    {estado === 'firmado'
                        ? <><CheckCircle2 className="mx-auto h-12 w-12 text-emerald-600" /><h1 className="mt-3 text-xl font-black text-slate-900">¡Contrato firmado!</h1>
                            <p className="mt-2 text-slate-600">Gracias. Le enviamos el contrato firmado con el cronograma{correo ? ` a ${correo}` : ''}.</p></>
                        : <><XCircle className="mx-auto h-12 w-12 text-slate-400" /><h1 className="mt-3 text-xl font-black text-slate-900">Este enlace ya no sirve</h1>
                            <p className="mt-2 text-slate-600">Ya se usó o venció. Si todavía tiene que firmar, pida un enlace nuevo a la tienda.</p></>}
                </div>
            </Marco>
        );
    }

    const listo = data.nombre && data.ci && data.acepta_contrato && data.acepta_datos && data.firma_cliente
        && (!garante || data.firma_garante) && (tienda.firmada || data.firma_tienda);

    const enviar = (e) => {
        e.preventDefault();
        form.post(postUrl, { preserveScroll: true });
    };

    const casilla = (k, texto, error) => (
        <label className="flex items-start gap-3 rounded-xl border border-slate-200 bg-white p-3 text-sm text-slate-800">
            <input type="checkbox" className="mt-0.5 h-5 w-5 shrink-0" checked={data[k]} onChange={(e) => setData(k, e.target.checked)} />
            <span>{texto}{error && <span className="mt-1 block text-xs font-semibold text-red-600">{error}</span>}</span>
        </label>
    );

    return (
        <Marco>
            <Head title={`Firmar contrato ${codigo}`} />
            <div className="rounded-2xl bg-white p-4 shadow-sm sm:p-6">
                <h1 className="flex items-center gap-2 text-xl font-black text-slate-900"><FileSignature className="h-6 w-6" /> Contrato {codigo}</h1>
                <p className="mt-1 text-sm text-slate-600">Lea con calma el contrato completo y el cronograma. Es el mismo texto que recibirá por correo en PDF.</p>
                {/* El HTML lo arma el servidor con las mismas plantillas del PDF (pdf/credito/_cuerpo y _clausulas) */}
                <div className="contrato-credito mt-4 max-h-[55vh] overflow-y-auto rounded-xl border border-slate-200 p-4 text-[13px] leading-relaxed text-slate-800" dangerouslySetInnerHTML={{ __html: contrato }} />
            </div>

            <form onSubmit={enviar} className="mt-4 space-y-4 rounded-2xl bg-white p-4 shadow-sm sm:p-6">
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className="text-sm font-semibold text-slate-700">Su nombre completo, como en el carnet
                        <input className="mt-1 h-11 w-full rounded-xl border border-slate-300 px-3" value={data.nombre} onChange={(e) => setData('nombre', e.target.value)} autoComplete="off" />
                        {errors.nombre && <span className="text-xs text-red-600">{errors.nombre}</span>}
                    </label>
                    <label className="text-sm font-semibold text-slate-700">Número de carnet
                        <input className="mt-1 h-11 w-full rounded-xl border border-slate-300 px-3" value={data.ci} onChange={(e) => setData('ci', e.target.value)} inputMode="text" autoComplete="off" />
                        {errors.ci && <span className="text-xs text-red-600">{errors.ci}</span>}
                    </label>
                </div>

                {casilla('acepta_contrato', 'Leí y acepto el contrato y el cronograma.', errors.acepta_contrato)}
                {casilla('acepta_datos', 'Autorizo el uso de mis datos para este crédito.', errors.acepta_datos)}
                {casilla('buro', 'Opcional: autorizo que, si dejo de pagar, mi deuda se reporte a un buró de información crediticia autorizado por la ASFI, con aviso previo (DS 1793, art. 56).')}
                {mdm && casilla('mdm', 'Opcional: acepto que el equipo quede administrado por Apple Boss hasta el pago total y que, después de un aviso previo, se restrinja su uso si incumplo.')}

                <FirmaCanvas titulo="Firma del cliente" onChange={(v) => setData('firma_cliente', v)} />
                {errors.firma_cliente && <p className="text-xs font-semibold text-red-600">{errors.firma_cliente}</p>}
                {garante && (
                    <>
                        <FirmaCanvas titulo={`Firma del garante: ${garante}`} ayuda="Firma como fiador solidario." onChange={(v) => setData('firma_garante', v)} />
                        {errors.firma_garante && <p className="text-xs font-semibold text-red-600">{errors.firma_garante}</p>}
                    </>
                )}
                {tienda.firmada
                    ? <p className="rounded-xl bg-slate-50 p-3 text-sm text-slate-600">Por la tienda ya firmó {tienda.firmante}.</p>
                    : (
                        <>
                            <FirmaCanvas titulo={`Firma por la tienda${tienda.firmante ? `: ${tienda.firmante}` : ''}`} ayuda="Quien atiende firma debajo del cliente." onChange={(v) => setData('firma_tienda', v)} />
                            {errors.firma_tienda && <p className="text-xs font-semibold text-red-600">{errors.firma_tienda}</p>}
                        </>
                    )}

                {errors.firma && <p className="rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-700">{errors.firma}</p>}
                <button type="submit" disabled={!listo || form.processing} className="h-12 w-full rounded-xl bg-[#011446] text-base font-bold text-white disabled:opacity-40">
                    {form.processing ? 'Firmando…' : 'Firmar el contrato'}
                </button>
                <p className="text-center text-xs text-slate-500">Al firmar se guardan la fecha, la hora, la dirección IP y el navegador como prueba del acuerdo.</p>
            </form>
        </Marco>
    );
}
