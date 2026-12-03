import { Field, Input, Select } from '@/Components/Admin/ui';

/*
 * «¿De dónde vino esta venta?» en la nota de venta (alta y edición, del admin y del vendedor).
 * Es lo que permite saber cuánto cuesta cada venta que trae Meta sin la planilla (PROTOCOLO-WHATSAPP.md).
 * El código de pedido web enlaza la nota con el pedido: el ingreso se cuenta una sola vez.
 */

export const ORIGEN_VACIO = {
  origen: '', plataforma: '', campania: '', conjunto: '', anuncio: '', canal_cierre: '', ciudad: '',
  costo_envio: '', comision_cobro: '', pedido_codigo: '',
};

/** Los valores de una venta guardada, listos para el formulario. */
export const origenDe = (venta = {}) => Object.fromEntries(Object.keys(ORIGEN_VACIO).map((k) => [
  k, k === 'pedido_codigo' ? (venta.pedido?.codigo ?? '') : (venta[k] ?? ''),
]));

export default function OrigenVenta({ data, setData, errores = {}, opciones = {} }) {
  const opcion = (lista = []) => [<option key="" value="">Sin dato</option>, ...lista.map((o) => <option key={o.valor} value={o.valor}>{o.etiqueta}</option>)];
  const err = (k) => (Array.isArray(errores[k]) ? errores[k][0] : errores[k]);
  const esMeta = data.origen === 'meta';

  return (
    <details className="rounded-xl border border-slate-200 bg-white p-4" open={Boolean(data.origen)}>
      <summary className="cursor-pointer text-sm font-semibold text-slate-800">¿De dónde vino esta venta? <span className="font-normal text-slate-500">(opcional)</span></summary>
      <p className="mt-1 text-xs text-slate-500">Si llegó por un anuncio, el nombre del anuncio sale en el recuadro de arriba del chat de WhatsApp Business. Si no se sabe, déjalo en «Sin dato».</p>
      <div className="mt-3 grid gap-3 sm:grid-cols-2">
        <Field label="Origen" error={err('origen')}>
          <Select value={data.origen} onChange={(e) => setData('origen', e.target.value)}>{opcion(opciones.origenes)}</Select>
        </Field>
        <Field label="Canal de cierre" error={err('canal_cierre')}>
          <Select value={data.canal_cierre} onChange={(e) => setData('canal_cierre', e.target.value)}>{opcion(opciones.canales)}</Select>
        </Field>
        {esMeta && (
          <>
            <Field label="Plataforma" error={err('plataforma')}>
              <Select value={data.plataforma} onChange={(e) => setData('plataforma', e.target.value)}>{opcion(opciones.plataformas)}</Select>
            </Field>
            <Field label="Campaña" error={err('campania')}>
              <Input value={data.campania} maxLength={150} onChange={(e) => setData('campania', e.target.value)} placeholder="Navidad 2026 · WhatsApp" />
            </Field>
            <Field label="Conjunto de anuncios" error={err('conjunto')}>
              <Input value={data.conjunto} maxLength={150} onChange={(e) => setData('conjunto', e.target.value)} placeholder="Cochabamba" />
            </Field>
            <Field label="Anuncio" error={err('anuncio')}>
              <Input value={data.anuncio} maxLength={150} onChange={(e) => setData('anuncio', e.target.value)} placeholder="Carrusel regalos" />
            </Field>
          </>
        )}
        <Field label="Ciudad del cliente" error={err('ciudad')}>
          <Input value={data.ciudad} maxLength={80} onChange={(e) => setData('ciudad', e.target.value)} placeholder="Cochabamba" />
        </Field>
        <Field label="Pedido web (si salió de la tienda)" hint="El código del pedido pagado, por ejemplo AB-261205-0003." error={err('pedido_codigo')}>
          <Input value={data.pedido_codigo} maxLength={30} onChange={(e) => setData('pedido_codigo', e.target.value.trim())} placeholder="AB-…" />
        </Field>
        <Field label="Costo del envío (Bs)" error={err('costo_envio')}>
          <Input type="number" min="0" step="0.01" value={data.costo_envio} onChange={(e) => setData('costo_envio', e.target.value)} placeholder="0" />
        </Field>
        <Field label="Comisión del cobro (Bs)" hint="Lo que se queda el banco, la tarjeta o la pasarela." error={err('comision_cobro')}>
          <Input type="number" min="0" step="0.01" value={data.comision_cobro} onChange={(e) => setData('comision_cobro', e.target.value)} placeholder="0" />
        </Field>
      </div>
    </details>
  );
}
