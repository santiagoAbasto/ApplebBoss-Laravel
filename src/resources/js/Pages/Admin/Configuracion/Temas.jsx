import AdminLayout from '@/Layouts/AdminLayout';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { route } from 'ziggy-js';
import { ExternalLink, Gift, PartyPopper, SlidersHorizontal, Sparkles } from 'lucide-react';
import { Badge, Field, Input, PageHeader, Switch, Toast, buttonCls, useToast } from '@/Components/Admin/ui';
import { Aviso } from '@/Components/Admin/inventario';

// Tienda online → Temas de temporada: cada tema con su interruptor y sus fechas (Admin\TemasController).
// Son independientes; si dos caen a la vez, la tienda se viste del de más prioridad (el orden de esta lista).

const TEMAS = {
  aniversario: {
    nombre: 'Aniversario', icon: PartyPopper,
    viste: 'Globos, banderines, gorro de cumpleaños, cuenta regresiva y precios de aniversario en toda la tienda.',
    detalle: 'admin.configuracion.aniversario.edit', detalleTexto: 'Precios y anuncio',
  },
  'ano-nuevo': {
    nombre: 'Año Nuevo', icon: Sparkles,
    viste: 'Franja dorada, guirnalda de estrellas bajo el encabezado, saludo con fuegos en cada página, portada con Oddy, remate del pie y la bienvenida animada.',
  },
  navidad: {
    nombre: 'Navidad', icon: Gift,
    viste: 'Luces, gorro, tapas de regalo, tira de cada página, paisaje del pie y música. También el panel, en versión discreta.',
    detalle: 'admin.configuracion.navidad.edit', detalleTexto: 'Piezas e intensidad',
  },
};

const fecha = (local) => {
  if (!local) return null;
  const [dia, hora] = local.split('T');
  const [a, m, d] = dia.split('-');
  return `${d}/${m}/${a} a las ${hora}`;
};

// Las fechas vienen como «2027-01-09T00:00» en hora de Bolivia: se comparan como texto
function estadoDe(t, ahora) {
  if (t.modo === 'apagado') return { texto: 'Apagado', tono: 'slate' };
  if (t.activo && t.tapadoPor) return { texto: `Prendido, pero se ve ${TEMAS[t.tapadoPor].nombre}`, tono: 'amber' };
  if (t.activo) return { texto: 'Se ve ahora', tono: 'emerald' };
  if (t.fin && ahora >= t.fin) return { texto: 'Ya terminó', tono: 'slate' };
  if (t.inicio && ahora < t.inicio) return { texto: `Empieza el ${fecha(t.inicio)}`, tono: 'lila' };
  return { texto: 'Prendido', tono: 'lila' };
}

function TarjetaDeTema({ tema, prioridad, ahora }) {
  const info = TEMAS[tema.clave];
  const Icono = info.icon;
  const [inicio, setInicio] = useState(tema.inicio ?? '');
  const [fin, setFin] = useState(tema.fin ?? '');
  const [errores, setErrores] = useState({});
  const [guardando, setGuardando] = useState(false);
  const encendido = tema.modo !== 'apagado';
  const estado = estadoDe(tema, ahora);
  const cambioFechas = inicio !== (tema.inicio ?? '') || fin !== (tema.fin ?? '');

  const guardar = (prender) => router.post(route('admin.configuracion.temas.actualizar', tema.clave), { encendido: prender, inicio, fin }, {
    preserveScroll: true,
    onStart: () => setGuardando(true),
    onFinish: () => setGuardando(false),
    onError: setErrores,
    onSuccess: () => setErrores({}),
  });

  return (
    <section className="rounded-2xl border border-slate-200 bg-white p-5" aria-labelledby={`tema-${tema.clave}`}>
      <div className="flex flex-wrap items-start gap-4">
        <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[#011446]/[0.07] text-[#011446]">
          <Icono className="h-5 w-5" aria-hidden="true" />
        </span>
        <div className="min-w-0 flex-1">
          <div className="flex flex-wrap items-center gap-2">
            <h2 id={`tema-${tema.clave}`} className="text-base font-bold text-slate-900">{info.nombre}</h2>
            <Badge tone={estado.tono}>{estado.texto}</Badge>
            <span className="text-[11px] font-semibold text-slate-400">Prioridad {prioridad}</span>
          </div>
          <p className="mt-1 max-w-2xl text-[13px] leading-snug text-slate-600">{info.viste}</p>
        </div>
        <div className="flex items-center gap-3">
          <span className="text-xs font-bold text-slate-600">{encendido ? 'Prendido' : 'Apagado'}</span>
          <Switch checked={encendido} disabled={!tema.editable || guardando}
            label={encendido ? `Apagar ${info.nombre}` : `Prender ${info.nombre}`} onChange={guardar} />
        </div>
      </div>

      <div className="mt-4 grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
        <Field label="Se ve desde" error={errores.inicio}
          hint={tema.clave === 'navidad' ? 'Vacío, junto con «hasta»: se ve mientras esté prendido.' : 'Hora de Bolivia.'}>
          <Input type="datetime-local" value={inicio} disabled={!tema.editable} onChange={(e) => setInicio(e.target.value)} />
        </Field>
        <Field label="Hasta" error={errores.fin} hint="A esa hora exacta se apaga solo.">
          <Input type="datetime-local" value={fin} disabled={!tema.editable} onChange={(e) => setFin(e.target.value)} />
        </Field>
        <div className="flex flex-wrap gap-2 sm:pb-5">
          {cambioFechas && tema.editable && (
            <button type="button" onClick={() => guardar(true)} disabled={guardando} className={buttonCls('primary', 'h-10 px-4')}>
              {encendido ? 'Guardar fechas' : 'Guardar y prender'}
            </button>
          )}
          {info.detalle && tema.editable && (
            <Link href={route(info.detalle)} className={buttonCls('secondary', 'h-10 px-3')}>
              <SlidersHorizontal className="h-4 w-4" aria-hidden="true" /> {info.detalleTexto}
            </Link>
          )}
        </div>
      </div>
      {errores.encendido && <p className="mt-2 text-xs font-semibold text-red-600">{errores.encendido}</p>}
      {!tema.editable && <p className="mt-2 text-xs text-slate-500">Solo un administrador lo prende o lo apaga: cambia precios.</p>}
    </section>
  );
}

export default function Temas({ temas, ahora, zona }) {
  const [toast] = useToast();
  const visible = temas.find((t) => t.activo && !t.tapadoPor);
  const guia = visible
    ? `La tienda se ve de ${TEMAS[visible.clave].nombre}${visible.fin ? ` hasta el ${fecha(visible.fin)}` : ''}. Para cortarlo antes, apágalo abajo; para alargarlo, cambia «Hasta» y guarda.`
    : 'Ningún tema está a la vista: la tienda se ve como siempre. Para vestirla, pon las fechas del tema y préndelo.';

  return (
    <AdminLayout title="Temas de temporada">
      <Toast toast={toast} />

      <div className="ab-reset mx-auto max-w-[1100px] space-y-5">
        <PageHeader
          title="Temas de temporada"
          subtitle="Cada tema viste toda la tienda, del encabezado al pie (el pago queda limpio). Son independientes: cada uno con su interruptor y sus fechas, y se apagan solos al terminar."
          actions={(
            <a href="/" target="_blank" rel="noopener noreferrer" className={buttonCls('secondary', 'h-11 px-4')}>
              <ExternalLink className="h-4 w-4" aria-hidden="true" /> Ver la tienda
            </a>
          )}
        />

        <Aviso tono={visible ? 'lila' : 'amber'} icon={Sparkles}>
          <span className="font-bold">¿Qué hago ahora? </span>{guia}
        </Aviso>

        {temas.map((t, i) => <TarjetaDeTema key={t.clave} tema={t} prioridad={i + 1} ahora={ahora} />)}

        <p className="text-[12px] leading-snug text-slate-500">
          Si dos temas caen en las mismas fechas, la tienda muestra uno solo: el de prioridad más alta (1 gana a 2). Las fechas
          van en hora de Bolivia ({zona}); ahora son las {fecha(ahora)?.split(' a las ')[1]}.
        </p>
      </div>
    </AdminLayout>
  );
}
