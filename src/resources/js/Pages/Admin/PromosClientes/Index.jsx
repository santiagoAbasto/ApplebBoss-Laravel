import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { route } from 'ziggy-js';
import { CalendarClock, ExternalLink, Gift, Pencil, Plus, Sparkles, Trash2, UserPlus, Users } from 'lucide-react';
import AdminGuide from '@/Components/Admin/AdminGuide';
import { Field, Input, Modal, PageHeader, Switch, Textarea, Toast, buttonCls, useToast } from '@/Components/Admin/ui';
import { Aviso, ModalEliminar, Stat } from '@/Components/Admin/inventario';
import TarjetaOferta from '@/Components/Store/TarjetaOferta';

// Marketing → Ofertas para clientes: lo que cada cliente con cuenta ve en «Mi cuenta» de la tienda.

const fecha = (f) => (f ? new Date(`${f}T12:00:00`).toLocaleDateString('es-BO', { day: 'numeric', month: 'short', year: 'numeric' }) : null);

function Formulario({ promo, alcance, onCerrar }) {
  const editando = Boolean(promo);
  const { tienda } = usePage().props;
  const { data, setData, post, patch, processing, errors } = useForm({
    titulo:      promo?.titulo ?? '',
    descripcion: promo?.descripcion ?? '',
    codigo:      promo?.codigo ?? '',
    enlace:      promo?.enlace ?? '',
    boton:       promo?.boton ?? '',
    vence_en:    promo?.vence_en ?? '',
    solo_nuevos: promo?.solo_nuevos ?? false,
    activa:      promo?.activa ?? true,
  });

  const guardar = () => {
    if (processing) return;
    const opciones = { preserveScroll: true, onSuccess: onCerrar };
    if (editando) patch(route('admin.promos-clientes.update', promo.id), opciones);
    else post(route('admin.promos-clientes.store'), opciones);
  };

  return (
    <Modal
      title={editando ? 'Editar oferta' : 'Nueva oferta para clientes'}
      onClose={onCerrar}
      wide
      footer={(
        <>
          <button type="button" onClick={onCerrar} className={buttonCls('secondary', 'h-11')}>Cancelar</button>
          <button type="button" onClick={guardar} disabled={processing || !data.titulo.trim()} className={buttonCls('primary', 'h-11')}>
            {processing ? 'Guardando…' : editando ? 'Guardar' : 'Publicar oferta'}
          </button>
        </>
      )}
    >
      <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
        <div className="grid gap-4">
          <Field label="Título" error={errors.titulo} value={data.titulo} max={120}
            hint="Lo primero que lee. Por ejemplo: Bs 200 menos en tu primer iPhone por la web">
            <Input value={data.titulo} maxLength={120} autoFocus onChange={(e) => setData('titulo', e.target.value)} />
          </Field>
          <Field label="Detalle (opcional)" error={errors.descripcion} value={data.descripcion} max={500}
            hint="Qué incluye y cómo se pide. Nada que no puedas cumplir.">
            <Textarea rows={3} value={data.descripcion} maxLength={500} onChange={(e) => setData('descripcion', e.target.value)} />
          </Field>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Código (opcional)" error={errors.codigo} value={data.codigo} max={40}
              hint="El cliente lo copia y te lo dice por WhatsApp o en la tienda.">
              <Input value={data.codigo} maxLength={40} placeholder="BIENVENIDA" onChange={(e) => setData('codigo', e.target.value.toUpperCase())} />
            </Field>
            <Field label="Válida hasta (opcional)" error={errors.vence_en}
              hint="Ese día es el último que se ve. Vacío: hasta que la apagues.">
              <Input type="date" value={data.vence_en} onChange={(e) => setData('vence_en', e.target.value)} />
            </Field>
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Enlace del botón (opcional)" error={errors.enlace}
              hint="Una página de la tienda, como /seminuevos. Vacío: el botón abre tu WhatsApp con la oferta ya escrita.">
              <Input value={data.enlace} maxLength={500} placeholder="/seminuevos" onChange={(e) => setData('enlace', e.target.value.trim())} />
            </Field>
            <Field label="Texto del botón (opcional)" error={errors.boton} value={data.boton} max={40}
              hint="Por defecto: «Ver la oferta» o «La quiero».">
              <Input value={data.boton} maxLength={40} onChange={(e) => setData('boton', e.target.value)} />
            </Field>
          </div>
          <label className="flex items-start justify-between gap-4 rounded-xl border border-slate-200 px-4 py-3">
            <span>
              <span className="block text-sm font-bold text-slate-800">Solo para cuentas nuevas</span>
              <span className="block text-[13px] text-slate-500">
                La ven las cuentas creadas en los últimos {alcance.dias} días ({alcance.nuevas} hoy). Ideal para dar la bienvenida.
              </span>
            </span>
            <Switch checked={data.solo_nuevos} onChange={(v) => setData('solo_nuevos', v)} label="Solo para cuentas nuevas" />
          </label>
        </div>

        <div>
          <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Así la ve el cliente</p>
          <TarjetaOferta vista promo={data} whatsappNumero={tienda?.whatsapp_numero} />
        </div>
      </div>
    </Modal>
  );
}

function Fila({ p, onEditar, onBorrar }) {
  const estado = !p.activa ? 'Apagada' : (p.vigente ? 'Se ve en «Mi cuenta»' : 'Vencida');
  const tono = !p.activa ? 'bg-slate-100 text-slate-600' : (p.vigente ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800');

  return (
    <li className="flex flex-wrap items-center gap-4 px-5 py-4">
      <div className="min-w-0 flex-1">
        <div className="flex flex-wrap items-center gap-2">
          <p className="font-bold text-slate-900">{p.titulo}</p>
          <span className={`rounded-full px-2.5 py-0.5 text-[11px] font-bold ${tono}`}>{estado}</span>
          {p.solo_nuevos && <span className="rounded-full bg-[#011446]/[0.07] px-2.5 py-0.5 text-[11px] font-bold text-[#011446]">Cuentas nuevas</span>}
        </div>
        {p.descripcion && <p className="mt-1 truncate text-[13px] text-slate-500">{p.descripcion}</p>}
        <p className="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-400">
          {p.codigo && <span>Código <span className="font-mono font-bold text-slate-600">{p.codigo}</span></span>}
          <span className="inline-flex items-center gap-1"><CalendarClock className="h-3.5 w-3.5" /> {p.vence_en ? `Hasta el ${fecha(p.vence_en)}` : 'Sin fecha de cierre'}</span>
          <span>{p.enlace ? `Botón → ${p.enlace}` : 'Botón → WhatsApp'}</span>
        </p>
      </div>
      <div className="flex items-center gap-2">
        <Switch checked={p.activa} label={p.activa ? 'Apagar la oferta' : 'Encender la oferta'}
          onChange={(v) => router.patch(route('admin.promos-clientes.update', p.id), { activa: v }, { preserveScroll: true })} />
        <button type="button" onClick={() => onEditar(p)} className={buttonCls('secondary', 'h-10 w-10 !px-0')} aria-label="Editar">
          <Pencil className="h-4 w-4" />
        </button>
        <button type="button" onClick={() => onBorrar(p)} className={buttonCls('secondary', 'h-10 w-10 !px-0 text-red-600')} aria-label="Borrar">
          <Trash2 className="h-4 w-4" />
        </button>
      </div>
    </li>
  );
}

export default function Index({ promos, alcance }) {
  const { tienda } = usePage().props;
  const [toast] = useToast();
  const [formulario, setFormulario] = useState(null);
  const [borrar, setBorrar] = useState(null);
  const [borrando, setBorrando] = useState(false);

  const vigentes = promos.filter((p) => p.vigente);
  const muestra = vigentes[0] ?? { titulo: 'Bs 200 menos en tu primer iPhone por la web', descripcion: 'Solo para clientes con cuenta. Pídela por WhatsApp con tu código.', codigo: 'BIENVENIDA' };

  const confirmarBorrado = () => {
    setBorrando(true);
    router.delete(route('admin.promos-clientes.destroy', borrar.id), {
      preserveScroll: true,
      onFinish: () => { setBorrando(false); setBorrar(null); },
    });
  };

  return (
    <AdminLayout>
      <Head title="Ofertas para clientes" />
      <Toast toast={toast} />

      {formulario && <Formulario promo={formulario.promo} alcance={alcance} onCerrar={() => setFormulario(null)} />}

      {borrar && (
        <ModalEliminar
          titulo="Borrar oferta"
          icon={Gift}
          nombre={borrar.titulo}
          advertencia="Desaparece de «Mi cuenta» y no se puede deshacer. Si solo quieres sacarla por un tiempo, usa el interruptor."
          procesando={borrando}
          onConfirmar={confirmarBorrado}
          onCerrar={() => setBorrar(null)}
        />
      )}

      <div className="ab-reset mx-auto max-w-[1400px] space-y-5">
        <PageHeader
          title="Ofertas para clientes"
          subtitle="Lo que ve cada cliente en «Mi cuenta» de la tienda. Sirve para que se creen cuenta y compren por la web."
          actions={(
            <button type="button" onClick={() => setFormulario({ promo: null })} className={buttonCls('primary', 'h-11 px-4')}>
              <Plus className="h-4 w-4" /> Nueva oferta
            </button>
          )}
        />

        <div className="grid gap-4 sm:grid-cols-3">
          <Stat icon={Sparkles} label="Ofertas que se ven hoy" value={vigentes.length} hint={`de ${promos.length} cargadas`} />
          <Stat icon={Users} label="Cuentas de clientes" value={alcance.todas} tone="slate" hint="ven las ofertas para todos" />
          <Stat icon={UserPlus} label="Cuentas nuevas" value={alcance.nuevas} tone="emerald" hint={`creadas en los últimos ${alcance.dias} días`} />
        </div>

        <AdminGuide id="ofertas-clientes" title="¿Cómo funcionan las ofertas?" steps={[
          'Toca «Nueva oferta», escribe el título y el detalle, y si quieres un código para que el cliente lo copie y te lo diga.',
          'El botón lleva a la página que pongas (por ejemplo /seminuevos). Si lo dejas vacío, abre tu WhatsApp con la oferta ya escrita.',
          'Con «Solo para cuentas nuevas» la ven las cuentas creadas en los últimos días: sirve de bienvenida. El interruptor la apaga sin borrarla.',
        ]} tip="El cliente ve un número verde junto a «Mi cuenta» en la tienda cuando tiene ofertas esperándolo." />

        {vigentes.length === 0 && (
          <Aviso tono="lila" icon={Gift} accion="Nueva oferta" onAccion={() => setFormulario({ promo: null })}>
            <span className="font-bold">Ahora mismo ningún cliente ve ofertas en su cuenta.</span>{' '}
            Publica la primera: una bienvenida para las cuentas nuevas es un buen comienzo.
          </Aviso>
        )}

        <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_360px]">
          <section className="rounded-2xl border border-slate-200/80 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04)]">
            <div className="border-b border-slate-100 px-5 py-4">
              <h2 className="text-base font-bold text-slate-900">Ofertas cargadas <span className="text-sm font-semibold text-slate-400">{promos.length}</span></h2>
            </div>
            {promos.length === 0 ? (
              <p className="px-5 py-12 text-center text-[13px] text-slate-500">Todavía no cargaste ninguna oferta.</p>
            ) : (
              <ul className="divide-y divide-slate-100">
                {promos.map((p) => <Fila key={p.id} p={p} onEditar={(x) => setFormulario({ promo: x })} onBorrar={setBorrar} />)}
              </ul>
            )}
          </section>

          <aside className="space-y-3 xl:sticky xl:top-24">
            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{vigentes[0] ? 'Así se ve en «Mi cuenta»' : 'Ejemplo de cómo se ve'}</p>
            <TarjetaOferta vista promo={muestra} whatsappNumero={tienda?.whatsapp_numero} />
            <a href="/mi-cuenta" target="_blank" rel="noopener noreferrer" className={buttonCls('secondary', 'h-10 w-full')}>
              <ExternalLink className="h-4 w-4" /> Abrir «Mi cuenta» en la tienda
            </a>
          </aside>
        </div>
      </div>
    </AdminLayout>
  );
}
