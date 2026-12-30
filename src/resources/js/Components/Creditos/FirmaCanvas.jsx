import { useEffect, useRef, useState } from 'react';
import { Eraser } from 'lucide-react';

/**
 * Firma a mano en un <canvas> con eventos de puntero (dedo, lápiz o mouse), nítida en pantallas de alta densidad.
 * onChange recibe el PNG en «data:image/png;base64,…» al terminar cada trazo, o null al borrar.
 */
export default function FirmaCanvas({ titulo, ayuda, onChange, alto = 170 }) {
    const lienzo = useRef(null);
    const dibujando = useRef(false);
    const [vacia, setVacia] = useState(true);

    const preparar = () => {
        const c = lienzo.current;
        const dpr = window.devicePixelRatio || 1;
        const { width, height } = c.getBoundingClientRect();
        c.width = Math.round(width * dpr);
        c.height = Math.round(height * dpr);
        const ctx = c.getContext('2d');
        ctx.scale(dpr, dpr);
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, width, height);
        ctx.lineWidth = 2.4;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#0d0d0d';
    };

    useEffect(() => {
        preparar();
        // Girar la tablet cambia el tamaño: se vuelve a preparar y la firma se pide de nuevo
        const alGirar = () => { preparar(); setVacia(true); onChange?.(null); };
        window.addEventListener('orientationchange', alGirar);
        return () => window.removeEventListener('orientationchange', alGirar);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const punto = (e) => {
        const r = lienzo.current.getBoundingClientRect();
        return [e.clientX - r.left, e.clientY - r.top];
    };

    const bajar = (e) => {
        e.preventDefault();
        lienzo.current.setPointerCapture(e.pointerId);
        dibujando.current = true;
        const ctx = lienzo.current.getContext('2d');
        const [x, y] = punto(e);
        ctx.beginPath();
        ctx.moveTo(x, y);
        ctx.lineTo(x + 0.1, y + 0.1);
        ctx.stroke();
    };

    const mover = (e) => {
        if (!dibujando.current) return;
        const ctx = lienzo.current.getContext('2d');
        const [x, y] = punto(e);
        ctx.lineTo(x, y);
        ctx.stroke();
    };

    const subir = () => {
        if (!dibujando.current) return;
        dibujando.current = false;
        setVacia(false);
        onChange?.(lienzo.current.toDataURL('image/png'));
    };

    const borrar = () => {
        preparar();
        setVacia(true);
        onChange?.(null);
    };

    return (
        <div>
            <div className="mb-1.5 flex items-end justify-between gap-2">
                <div>
                    <p className="text-sm font-bold text-slate-900">{titulo}</p>
                    {ayuda && <p className="text-xs text-slate-500">{ayuda}</p>}
                </div>
                <button type="button" onClick={borrar} className="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-100">
                    <Eraser className="h-3.5 w-3.5" /> Borrar
                </button>
            </div>
            <div className="relative">
                <canvas
                    ref={lienzo}
                    style={{ height: alto, touchAction: 'none' }}
                    className="w-full cursor-crosshair rounded-xl border-2 border-dashed border-slate-300 bg-white"
                    onPointerDown={bajar}
                    onPointerMove={mover}
                    onPointerUp={subir}
                    onPointerCancel={subir}
                    onPointerLeave={subir}
                    aria-label={`Espacio para la firma: ${titulo}`}
                />
                {vacia && <span className="pointer-events-none absolute inset-x-0 bottom-3 text-center text-xs text-slate-400">Firma aquí con el dedo o el lápiz</span>}
            </div>
        </div>
    );
}
