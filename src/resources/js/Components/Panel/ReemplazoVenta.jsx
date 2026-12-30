import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { route } from 'ziggy-js';
import { Mail, RefreshCcw, Save, Trash2 } from 'lucide-react';
import { Badge, Field, Input, Select, StepCard, Textarea, Toast, buttonCls, useToast } from '@/Components/Admin/ui';

// «Cambio de equipo» en Editar venta: el equipo vendido vuelve a la tienda y se entrega otro en un plazo. Se guarda
// aparte de la venta (no toca montos ni inventario) y desde aquí le llega al cliente la constancia por correo, con PDF.

const hoy = () => new Date().toLocaleDateString('en-CA', { timeZone: 'America/La_Paz' });
const sumarDias = (iso, dias) => {
  const d = new Date(`${iso}T12:00:00`);
  d.setDate(d.getDate() + Number(dias || 0));
  return d.toLocaleDateString('en-CA');
};
const fechaLarga = (iso) => new Date(`${iso}T12:00:00`).toLocaleDateString('es-BO', { day: 'numeric', month: 'long', year: 'numeric' });
const fechaHora = (iso) => new Date(iso).toLocaleString('es-BO', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'America/La_Paz' });

// El equipo de la venta para llenar el campo: el celular si hay uno, si no el primer producto
const equipoDeLaVenta = (items = []) => {
  const item = items.find((i) => i.tipo === 'celular') || items[0];
  if (!item) return '';
  const p = item.celular || item.computadora || item.producto_apple || item.producto_general || {};
  return [item.nombre_producto || p.modelo || p.nombre, item.capacidad || p.capacidad, item.color || p.color]
    .filter((x) => x && String(x).trim() && String(x).trim() !== '-').join(' ');
};

export default function ReemplazoVenta({ venta, routePrefix }) {
  const r = venta.reemplazo;
  const [abierto, setAbierto] = useState(Boolean(r));
  const [toast] = useToast();
  const form = useForm({
    equipo: r?.equipo ?? equipoDeLaVenta(venta.items),
    motivo: r?.motivo ?? 'Desgaste del equipo',
    recibido_en: r?.recibido_en ?? hoy(),
    plazo_dias: r?.plazo_dias ?? 14,
    notas: r?.notas ?? '',
    estado: r?.estado ?? 'pendiente',
    correo: venta.correo_cliente ?? '',
  });
  const { data, setData, errors, processing } = form;
  const entrega = data.recibido_en && Number(data.plazo_dias) > 0 ? sumarDias(data.recibido_en, data.plazo_dias) : null;
  const entregado = data.estado === 'entregado';

  const guardar = (enviar) => {
    form.transform((d) => ({ ...d, enviar })); // transform no devuelve el form en esta versión de Inertia
    form.put(route(`${routePrefix}.ventas.reemplazo.guardar`, venta.id), { preserveScroll: true });
  };

  const quitar = () => {
    if (!window.confirm('¿Quitar el cambio de equipo de esta venta?')) return;
    router.delete(route(`${routePrefix}.ventas.reemplazo.quitar`, venta.id), { preserveScroll: true, onSuccess: () => setAbierto(false) });
  };

  if (!abierto) {
    return (
      <StepCard icon={RefreshCcw} title="Cambio de equipo"
        subtitle="Si el cliente deja el equipo para cambiarlo por otro (desgaste, una falla) y espera un plazo."
        actions={<button type="button" onClick={() => setAbierto(true)} className={buttonCls('secondary', 'h-10')}>Registrar cambio</button>}
      />
    );
  }

  return (
    // Dentro del formulario de la venta: Enter en estos campos no debe guardar la venta
    <div onKeyDown={(e) => { if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') e.preventDefault(); }}>
      <Toast toast={toast} />
      <StepCard icon={RefreshCcw} title="Cambio de equipo"
        subtitle="El equipo queda en la tienda y se le entrega otro en el plazo. No cambia los montos de la venta."
        actions={r ? <Badge tone={r.estado === 'entregado' ? 'emerald' : 'amber'}>{r.estado === 'entregado' ? 'Entregado' : 'Cambio pendiente'}</Badge> : null}
      >
        <div className="grid gap-4 md:grid-cols-2">
          <div className="md:col-span-2">
            <Field label="Equipo que deja el cliente" error={errors.equipo} hint="Se llenó con el equipo de la venta: corrígelo si hace falta.">
              <Input value={data.equipo} maxLength={255} onChange={(e) => setData('equipo', e.target.value)} />
            </Field>
          </div>
          <Field label="Motivo del cambio" error={errors.motivo}>
            <Input value={data.motivo} maxLength={255} onChange={(e) => setData('motivo', e.target.value)} />
          </Field>
          <Field label="Recibido el" error={errors.recibido_en}>
            <Input type="date" value={data.recibido_en} onChange={(e) => setData('recibido_en', e.target.value)} />
          </Field>
          <Field label="Plazo (días)" error={errors.plazo_dias} hint="14 días = 2 semanas.">
            <Input type="number" min="1" max="365" value={data.plazo_dias} onChange={(e) => setData('plazo_dias', e.target.value)} />
          </Field>
          <Field label="Estado" error={errors.estado}>
            <Select value={data.estado} onChange={(e) => setData('estado', e.target.value)}>
              <option value="pendiente">Pendiente: el cliente espera el cambio</option>
              <option value="entregado">Entregado: ya recibió el otro equipo</option>
            </Select>
          </Field>
          <div className="md:col-span-2">
            <Field label="Nota para el cliente (opcional)" error={errors.notas} hint="Sale en la constancia.">
              <Textarea rows={2} value={data.notas} maxLength={2000} onChange={(e) => setData('notas', e.target.value)} />
            </Field>
          </div>
        </div>

        {entrega && (
          <div className="mt-4 rounded-xl bg-[#011446] px-4 py-3 text-white">
            <p className="text-xs font-semibold uppercase tracking-[0.12em] text-white/60">Cambio a más tardar el</p>
            <p className="mt-0.5 text-xl font-extrabold">{fechaLarga(entrega)}</p>
          </div>
        )}

        <div className="mt-4 rounded-xl border border-slate-200 bg-slate-50/60 p-4">
          <p className="text-sm text-slate-600">
            {entregado
              ? 'El cambio ya se entregó: solo guarda el estado.'
              : 'Revisa el equipo y la fecha, y toca «Guardar y enviar constancia»: al cliente le llega un correo con el PDF.'}
          </p>
          <div className="mt-3 grid gap-2 md:grid-cols-[minmax(0,1fr)_auto_auto] md:items-start">
            <Field label="Correo del cliente" error={errors.correo}>
              <Input type="email" value={data.correo} placeholder="cliente@correo.com" onChange={(e) => setData('correo', e.target.value)} />
            </Field>
            <button type="button" disabled={processing} onClick={() => guardar(false)} className={buttonCls('secondary', 'h-11 md:mt-[22px]')}>
              <Save className="h-4 w-4" /> Guardar
            </button>
            <button type="button" disabled={processing || entregado || !data.correo.trim()} onClick={() => guardar(true)} className={buttonCls('primary', 'h-11 md:mt-[22px]')}>
              <Mail className="h-4 w-4" /> {processing ? 'Enviando…' : 'Guardar y enviar constancia'}
            </button>
          </div>
          <div className="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
            <span>{r?.constancia_enviada_en ? `Constancia enviada el ${fechaHora(r.constancia_enviada_en)}.` : 'Todavía no se envió la constancia.'}</span>
            {r && (
              <button type="button" onClick={quitar} className="inline-flex items-center gap-1 font-semibold text-rose-600 hover:underline">
                <Trash2 className="h-3.5 w-3.5" /> Quitar el cambio
              </button>
            )}
          </div>
        </div>
      </StepCard>
    </div>
  );
}
