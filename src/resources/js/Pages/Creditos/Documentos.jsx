import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { CheckCircle2, XCircle } from 'lucide-react';
import DocumentoCarga from '@/Components/Creditos/DocumentoCarga';

/**
 * Escaneo de documentos desde el celular o la tablet, con el QR de la ficha del crédito. Sin iniciar sesión: la URL
 * firmada solo sirve para los documentos de este crédito y vence a los 30 minutos.
 */
export default function Documentos({ abierto, codigo, nombre, expira, postUrl, maxKb, requisitos }) {
    const { flash } = usePage().props;
    const [quedan, setQuedan] = useState(() => Math.max(0, expira * 1000 - Date.now()));

    useEffect(() => {
        const t = setInterval(() => setQuedan(Math.max(0, expira * 1000 - Date.now())), 15000);
        return () => clearInterval(t);
    }, [expira]);

    const subir = (tipo) => (archivo) => new Promise((ok, mal) => {
        router.post(postUrl, { tipo, archivo }, { forceFormData: true, preserveScroll: true, onSuccess: () => ok(), onError: (e) => mal(new Error(Object.values(e)[0])) });
    });

    const vencido = !abierto || quedan <= 0;

    return (
        <div className="min-h-screen bg-slate-100 px-3 py-6">
            <Head title={`Documentos del crédito ${codigo}`} />
            <div className="mx-auto max-w-lg">
                <p className="mb-4 text-center text-lg font-black tracking-wide text-[#011446]">APPLE BOSS</p>
                {vencido ? (
                    <div className="rounded-2xl bg-white p-8 text-center shadow-sm">
                        <XCircle className="mx-auto h-12 w-12 text-slate-400" />
                        <h1 className="mt-3 text-xl font-black text-slate-900">Este enlace ya no sirve</h1>
                        <p className="mt-2 text-slate-600">Venció o el crédito ya no recibe documentos. Pide un QR nuevo en la tienda.</p>
                    </div>
                ) : (
                    <div className="rounded-2xl bg-white p-4 shadow-sm">
                        <h1 className="text-lg font-black text-slate-900">Documentos del crédito {codigo}</h1>
                        <p className="mt-1 text-sm text-slate-600">Cliente: {nombre}. Toma una foto clara de cada documento, con buena luz y completo. Este enlace vence en {Math.ceil(quedan / 60000)} minutos.</p>
                        {flash?.success && <p className="mt-3 rounded-xl bg-emerald-50 p-3 text-sm font-semibold text-emerald-800">{flash.success}</p>}
                        <ul className="mt-4 divide-y divide-slate-100">
                            {requisitos.map((r) => (
                                <li key={r.tipo} className="py-3">
                                    <p className="flex items-center gap-2 text-sm font-bold text-slate-900">
                                        {r.cantidad > 0 ? <CheckCircle2 className="h-5 w-5 text-emerald-600" /> : <span className="h-5 w-5 rounded-full border-2 border-slate-300" />}
                                        {r.label}{r.cantidad > 1 ? ` (${r.cantidad})` : ''}
                                    </p>
                                    <div className="ml-7"><DocumentoCarga onArchivo={subir(r.tipo)} maxKb={maxKb} /></div>
                                    {r.cantidad > 0 && !r.varios && <p className="ml-7 mt-1 text-[11px] text-slate-400">Ya llegó. Subir otro lo reemplaza.</p>}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </div>
        </div>
    );
}
