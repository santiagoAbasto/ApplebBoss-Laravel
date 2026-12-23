import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { route } from 'ziggy-js';
import { CalendarClock, Clock, ExternalLink, PartyPopper, Power, Tag } from 'lucide-react';
import { Field, Input, PageHeader, Segmented, StepCard, Toast, buttonCls, useToast } from '@/Components/Admin/ui';
import { Aviso, Stat } from '@/Components/Admin/inventario';
import { Globo, GorroDeCumpleanos } from '@/Components/Aniversario';

// Tienda online → Aniversario: programa la promo de aniversario (precios y tienda con globos) y la apaga.
// Quién decide si se ve y qué precios cambia es el servidor (App\Support\Aniversario); esta pantalla solo guarda sus ajustes.

const MODOS = [
  { value: 'apagado', label: 'Apagado', icon: Power },
  { value: 'programado', label: 'Programado', icon: CalendarClock },
];

const fechaLegible = (local) => {
  if (!local) return null;
  const [dia, hora] = local.split('T');
  const [a, m, d] = dia.split('-');
  return `${d}/${m}/${a} a las ${hora}`;
};

// Las fechas vienen como «2026-12-23T09:00» en hora de Bolivia: se comparan como texto
function estadoDe(a, ahora) {
  if (a.aniversario_modo !== 'programado' || !a.aniversario_inicio || !a.aniversario_fin) return { texto: 'Apagado', tono: 'slate', paso: 'apagado' };
  if (ahora >= a.aniversario_fin) return { texto: 'Ya terminó', tono: 'slate', paso: 'termino' };
  if (ahora >= a.aniversario_inicio) return { texto: 'Activo ahora', tono: 'emerald', paso: 'activo' };
  if (ahora >= (a.aniversario_anuncio || a.aniversario_inicio)) return { texto: 'Anunciándose', tono: 'lila', paso: 'anuncio' };
  return { texto: 'Programado', tono: 'lila', paso: 'programado' };
}

const PIEZAS = [
  ['Franja con cuenta regresiva', 'Arriba de toda la tienda y del carrito: cuánto falta para empezar o para terminar.'],
  ['Portada con vitrina de ofertas', 'El primer bloque del inicio: las ofertas con más descuento van cambiando solas, con su foto, su ahorro y su precio, y abajo desfilan todas las demás.'],
  ['Gorro de cumpleaños y banderines', 'El gorro se apoya en el logo y los banderines cuelgan bajo el encabezado (se esconden al bajar por la página).'],
  ['Globos y confeti', 'Globos que suben en la portada, en la cinta de las páginas internas, en los márgenes de las pantallas anchas y en el remate del pie. Nunca en el pago.'],
  ['Rótulo «Precio de aniversario»', 'Junto a cada precio rebajado, en las tarjetas y en la ficha del producto.'],
];

export default function Aniversario({ ajustes, ahora, zona }) {
  const [toast] = useToast();
  const { data, setData, post, processing, errors, isDirty } = useForm({
    aniversario_modo: ajustes.aniversario_modo,
    aniversario_anuncio: ajustes.aniversario_anuncio ?? '',
    aniversario_inicio: ajustes.aniversario_inicio ?? '',
    aniversario_fin: ajustes.aniversario_fin ?? '',
    aniversario_margen_usd: ajustes.aniversario_margen_usd ?? '30',
    aniversario_rebaja_propios_bs: ajustes.aniversario_rebaja_propios_bs ?? '200',
  });

  const guardar = (e) => { e.preventDefault(); post(route('admin.configuracion.aniversario.update'), { preserveScroll: true }); };
  const apagar = () => router.post(route('admin.configuracion.aniversario.apagar'), {}, { preserveScroll: true });

  const estado = estadoDe(ajustes, ahora);
  const programado = data.aniversario_modo === 'programado';
  const guia = {
    apagado: 'Para el próximo aniversario: elige «Programado», pon cuándo empieza y cuándo termina, revisa el margen y la rebaja, y guarda. La tienda se viste y los precios bajan solos a esa hora.',
    termino: 'La promo ya terminó y la tienda volvió a lo de siempre. Para el próximo año, cambia las fechas y guarda.',
    activo: `La promo está activa: los clientes ven los precios de aniversario hasta el ${fechaLegible(ajustes.aniversario_fin)}. Si hace falta cortarla antes, usa «Apagar el aniversario».`,
    anuncio: `La tienda ya muestra la cuenta regresiva. Los precios de aniversario empiezan el ${fechaLegible(ajustes.aniversario_inicio)}.`,
    programado: `Todo listo: la cuenta regresiva aparece el ${fechaLegible(ajustes.aniversario_anuncio || ajustes.aniversario_inicio)} y los precios de aniversario rigen del ${fechaLegible(ajustes.aniversario_inicio)} al ${fechaLegible(ajustes.aniversario_fin)}.`,
  }[estado.paso];

  return (
    <AdminLayout>
      <Head title="Aniversario" />
      <Toast toast={toast} />

      <div className="ab-reset mx-auto max-w-[1400px] space-y-5">
        <PageHeader
          title="Aniversario"
          subtitle="La promo de aniversario: precios de aniversario en toda la tienda y la tienda vestida de fiesta, con globos, gorro de cumpleaños y banderines. Se programa entre dos fechas y se apaga sola al terminar."
          actions={(
            <>
              <a href="/" target="_blank" rel="noopener noreferrer" className={buttonCls('secondary', 'h-11 px-4')}>
                <ExternalLink className="h-4 w-4" /> Ver la tienda
              </a>
              {ajustes.aniversario_modo !== 'apagado' && (
                <button type="button" onClick={apagar} className={buttonCls('danger', 'h-11 px-4')}>
                  <Power className="h-4 w-4" /> Apagar el aniversario
                </button>
              )}
            </>
          )}
        />

        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <Stat icon={PartyPopper} label="Aniversario" value={estado.texto} tone={estado.tono}
            hint={estado.paso === 'apagado' ? 'la tienda se ve como siempre' : `del ${fechaLegible(ajustes.aniversario_inicio)} al ${fechaLegible(ajustes.aniversario_fin)}`} />
          <Stat icon={Tag} label="Margen de proveedor" value={`USD ${ajustes.aniversario_margen_usd}`} tone="navy" hint="lo más que gana un equipo de proveedor" />
          <Stat icon={Tag} label="Rebaja de lo propio" value={`Bs ${ajustes.aniversario_rebaja_propios_bs}`} tone="navy" hint="stock propio y seminuevos" />
          <Stat icon={Clock} label="Hora de Bolivia" value={fechaLegible(ahora)} tone="slate" hint={`zona ${zona}: con esta hora se programa`} />
        </div>

        <Aviso tono={estado.paso === 'activo' ? 'amber' : 'lila'} icon={PartyPopper}>
          <span className="font-bold">¿Qué hago ahora? </span>{guia}
        </Aviso>

        <form onSubmit={guardar} className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
          <div className="min-w-0 space-y-5">
            <StepCard step="1" title="Cuándo" subtitle="Apagado o entre dos fechas. Antes del inicio se puede anunciar con una cuenta regresiva.">
              <Segmented options={MODOS} value={data.aniversario_modo} onChange={(v) => setData('aniversario_modo', v)} ariaLabel="Modo del aniversario" />
              {errors.aniversario_modo && <p className="mt-2 text-xs font-semibold text-red-600">{errors.aniversario_modo}</p>}

              {programado && (
                <div className="mt-4 grid gap-4 sm:grid-cols-3">
                  <Field label="Se anuncia (opcional)" error={errors.aniversario_anuncio} hint="Desde acá la franja muestra «empieza en…». Vacío: sin anuncio previo.">
                    <Input type="datetime-local" value={data.aniversario_anuncio} onChange={(e) => setData('aniversario_anuncio', e.target.value)} />
                  </Field>
                  <Field label="Empieza" error={errors.aniversario_inicio} hint="Desde ese minuto rigen los precios de aniversario.">
                    <Input type="datetime-local" value={data.aniversario_inicio} onChange={(e) => setData('aniversario_inicio', e.target.value)} />
                  </Field>
                  <Field label="Termina" error={errors.aniversario_fin} hint="A esa hora exacta vuelven los precios de siempre.">
                    <Input type="datetime-local" value={data.aniversario_fin} onChange={(e) => setData('aniversario_fin', e.target.value)} />
                  </Field>
                  <p className="text-[12px] leading-snug text-slate-500 sm:col-span-3">
                    Las fechas son en hora de Bolivia ({zona}). La tienda se viste y se desviste sola con el reloj del servidor
                    {data.aniversario_inicio && data.aniversario_fin
                      ? <>: precios de aniversario desde el <b>{fechaLegible(data.aniversario_inicio)}</b> hasta el <b>{fechaLegible(data.aniversario_fin)}</b>.</>
                      : '. Elige cuándo empieza y cuándo termina.'}
                  </p>
                </div>
              )}
            </StepCard>

            <StepCard step="2" title="Precios" subtitle="Lo que baja durante la promo. Al terminar, todo vuelve solo a su precio de siempre.">
              <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Margen de los equipos de proveedor (USD)" error={errors.aniversario_margen_usd}
                  hint="Lo más que gana cada equipo de proveedor, en dólares, al dólar del día. Con 30, un equipo que cuesta USD 1.000 se vende a USD 1.030.">
                  <Input type="number" inputMode="decimal" min="0" max="1000" step="1" value={data.aniversario_margen_usd} onChange={(e) => setData('aniversario_margen_usd', e.target.value)} />
                </Field>
                <Field label="Rebaja del stock propio y seminuevos (Bs)" error={errors.aniversario_rebaja_propios_bs}
                  hint="Cuánto baja cada equipo propio o seminuevo. Con 200, uno de Bs 9.100 queda en Bs 8.900.">
                  <Input type="number" inputMode="decimal" min="0" max="10000" step="10" value={data.aniversario_rebaja_propios_bs} onChange={(e) => setData('aniversario_rebaja_propios_bs', e.target.value)} />
                </Field>
              </div>
            </StepCard>
          </div>

          <aside className="space-y-5 xl:sticky xl:top-20">
            <section className="rounded-2xl border border-slate-200/80 bg-white p-5">
              <p className="text-xs font-semibold uppercase tracking-wide text-slate-600">Qué se ve en la tienda</p>
              <div className="my-4 flex items-end justify-center gap-1 rounded-xl bg-[#011446] px-4 pb-3 pt-5" aria-hidden="true">
                <Globo color="lila" style={{ width: 30 }} /><Globo color="oro" style={{ width: 38 }} />
                <GorroDeCumpleanos style={{ width: 40, margin: '0 6px' }} />
                <Globo color="coral" style={{ width: 34 }} /><Globo color="perla" style={{ width: 28 }} />
              </div>
              <ul className="space-y-3">
                {PIEZAS.map(([titulo, texto]) => (
                  <li key={titulo}>
                    <p className="text-sm font-semibold text-slate-800">{titulo}</p>
                    <p className="text-[12px] leading-snug text-slate-500">{texto}</p>
                  </li>
                ))}
              </ul>
              <p className="mt-4 text-[12px] leading-snug text-slate-500">Mientras dura el aniversario la Navidad no se ve, y el panel nunca se viste: es una pantalla de trabajo.</p>
            </section>
          </aside>

          <div className="sticky bottom-3 z-10 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white/95 px-5 py-3 shadow-sm backdrop-blur xl:col-span-2">
            <p className="text-[13px] text-slate-500">{isDirty ? 'Hay cambios sin guardar.' : 'Todo guardado.'}</p>
            <button type="submit" disabled={processing || !isDirty} className={buttonCls('primary', 'h-11 px-6')}>
              {processing ? 'Guardando…' : 'Guardar aniversario'}
            </button>
          </div>
        </form>
      </div>
    </AdminLayout>
  );
}
