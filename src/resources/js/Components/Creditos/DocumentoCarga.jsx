import { useEffect, useRef, useState } from 'react';
import { Camera, FileUp, Loader2, Video, X } from 'lucide-react';

const LADO_MAXIMO = 2000;
const CALIDAD = 0.85;

/** Achica una foto en el navegador (2000 px por lado como máximo, JPEG 0,85). Un PDF o lo que no se pueda leer va tal cual. */
export async function comprimir(archivo) {
    if (!archivo.type.startsWith('image/')) return archivo;
    try {
        const img = await createImageBitmap(archivo);
        const escala = Math.min(1, LADO_MAXIMO / Math.max(img.width, img.height));
        const lienzo = document.createElement('canvas');
        lienzo.width = Math.round(img.width * escala);
        lienzo.height = Math.round(img.height * escala);
        lienzo.getContext('2d').drawImage(img, 0, 0, lienzo.width, lienzo.height);
        const blob = await new Promise((ok) => lienzo.toBlob(ok, 'image/jpeg', CALIDAD));
        if (!blob || (blob.size >= archivo.size && archivo.type === 'image/jpeg')) return archivo;
        return new File([blob], (archivo.name || 'foto').replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' });
    } catch {
        return archivo;
    }
}

/** La cámara de la computadora o la tablet con vista previa; «Capturar» entrega la foto como archivo JPEG. */
function CamaraEnVivo({ onFoto, onCerrar }) {
    const video = useRef(null);
    const [error, setError] = useState(null);

    useEffect(() => {
        let flujo;
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1920 } }, audio: false })
            .then((s) => { flujo = s; video.current.srcObject = s; })
            .catch(() => setError('No se pudo abrir la cámara. Revisa el permiso del navegador o usa «Subir archivo».'));
        return () => flujo?.getTracks().forEach((t) => t.stop());
    }, []);

    const capturar = () => {
        const v = video.current;
        const escala = Math.min(1, LADO_MAXIMO / Math.max(v.videoWidth, v.videoHeight));
        const lienzo = document.createElement('canvas');
        lienzo.width = Math.round(v.videoWidth * escala);
        lienzo.height = Math.round(v.videoHeight * escala);
        lienzo.getContext('2d').drawImage(v, 0, 0, lienzo.width, lienzo.height);
        lienzo.toBlob((b) => b && onFoto(new File([b], `camara-${Date.now()}.jpg`, { type: 'image/jpeg' })), 'image/jpeg', CALIDAD);
    };

    return (
        <div className="fixed inset-0 z-[1100] flex items-center justify-center bg-black/70 p-4" role="dialog" aria-modal="true">
            <div className="w-full max-w-2xl rounded-2xl bg-white p-4">
                <div className="mb-3 flex items-center justify-between">
                    <p className="font-bold text-slate-900">Usar la cámara</p>
                    <button type="button" onClick={onCerrar} className="rounded-lg p-1 text-slate-500 hover:bg-slate-100" aria-label="Cerrar"><X className="h-5 w-5" /></button>
                </div>
                {error
                    ? <p className="rounded-xl bg-red-50 p-3 text-sm text-red-700">{error}</p>
                    : <video ref={video} autoPlay playsInline muted className="aspect-video w-full rounded-xl bg-slate-900 object-contain" />}
                <p className="mt-2 text-xs text-slate-500">Pon el documento sobre una superficie lisa, con buena luz y que se lea completo.</p>
                <div className="mt-3 flex justify-end gap-2">
                    <button type="button" onClick={onCerrar} className="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700">Cancelar</button>
                    {!error && <button type="button" onClick={capturar} className="rounded-xl bg-[#011446] px-4 py-2 text-sm font-semibold text-white">Capturar</button>}
                </div>
            </div>
        </div>
    );
}

/**
 * Los tres caminos para cargar un documento: subir un archivo (imagen o PDF), tomar una foto con el celular o la tablet
 * y, en una computadora con cámara, usarla en vivo. onArchivo(file) recibe el archivo ya comprimido y devuelve una promesa.
 */
export default function DocumentoCarga({ onArchivo, maxKb = 10240, compacto = false }) {
    const subir = useRef(null);
    const foto = useRef(null);
    const [camara, setCamara] = useState(false);
    const [cargando, setCargando] = useState(false);
    const [error, setError] = useState(null);
    const hayCamara = typeof navigator !== 'undefined' && !!navigator.mediaDevices?.getUserMedia;

    const enviar = async (archivo) => {
        if (!archivo) return;
        setError(null);
        setCargando(true);
        try {
            const listo = await comprimir(archivo);
            if (listo.size > maxKb * 1024) throw new Error(`El archivo pesa más de ${Math.round(maxKb / 1024)} MB.`);
            await onArchivo(listo);
        } catch (e) {
            setError(e?.message || 'No se pudo cargar el archivo.');
        } finally {
            setCargando(false);
            if (subir.current) subir.current.value = '';
            if (foto.current) foto.current.value = '';
        }
    };

    const boton = 'inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50';

    return (
        <div>
            <div className={`flex flex-wrap gap-2 ${compacto ? '' : 'mt-2'}`}>
                <button type="button" className={boton} disabled={cargando} onClick={() => subir.current?.click()}><FileUp className="h-4 w-4" /> Subir archivo</button>
                <button type="button" className={boton} disabled={cargando} onClick={() => foto.current?.click()}><Camera className="h-4 w-4" /> Tomar foto</button>
                {hayCamara && <button type="button" className={`${boton} max-sm:hidden`} disabled={cargando} onClick={() => setCamara(true)}><Video className="h-4 w-4" /> Usar la cámara</button>}
                {cargando && <span className="inline-flex items-center gap-1 text-xs text-slate-500"><Loader2 className="h-4 w-4 animate-spin" /> Cargando…</span>}
            </div>
            <input ref={subir} type="file" accept="image/*,application/pdf" className="hidden" onChange={(e) => enviar(e.target.files?.[0])} />
            <input ref={foto} type="file" accept="image/*" capture="environment" className="hidden" onChange={(e) => enviar(e.target.files?.[0])} />
            {error && <p className="mt-1 text-xs font-semibold text-red-600">{error}</p>}
            {camara && <CamaraEnVivo onCerrar={() => setCamara(false)} onFoto={(f) => { setCamara(false); enviar(f); }} />}
        </div>
    );
}
