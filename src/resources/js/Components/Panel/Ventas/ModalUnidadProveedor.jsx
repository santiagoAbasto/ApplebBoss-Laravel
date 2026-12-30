import { useState } from 'react';
import { PackageCheck } from 'lucide-react';
import { Button, Field, Input, Modal, Segmented } from '@/Components/Admin/ui';
import { ErroresResumen } from '@/Components/Admin/inventario';
import * as cel from '@/Components/Admin/celulares';

const HAY_MAS = [{ value: true, label: 'Sí, hay más' }, { value: false, label: 'No, es la última' }];

/**
 * Una unidad del proveedor llega sin sus datos: al agregarla a la venta se cargan completos y el servidor los guarda en
 * el inventario. Celular: condición, color, SIM, batería, IMEI, serie y estado del IMEI. Computadora y producto Apple:
 * número de serie. Modelo, capacidad y precio vienen de la lista del proveedor y no se tocan.
 * onGuardar recibe lo que viaja en el ítem de la venta (VentaController::unidadesDeProveedor).
 */
export default function ModalUnidadProveedor({ tipo, producto, inicial = null, onGuardar, onClose }) {
  const esCelular = tipo === 'celular';
  const form = cel.useFormularioCelular(inicial?.form ?? {
    ...cel.datosDesde(producto), imei_1: '', imei_2: '', numero_serie: '', estado_imei: '',
  });
  const [hayMas, setHayMas] = useState(inicial?.hay_mas ?? null);
  const [errorHayMas, setErrorHayMas] = useState('');
  const { data, errores, setErrores, cambiar } = form;

  const guardar = () => {
    const e = esCelular ? cel.validarUnidadProveedor(data)
      : (data.numero_serie.trim() ? {} : { numero_serie: 'Escribe el número de serie del equipo que entregas.' });
    setErrores(e);
    setErrorHayMas(hayMas === null ? 'Indica si el proveedor tiene más unidades de este equipo.' : '');
    if (Object.keys(e).length || hayMas === null) return;

    const p = cel.payloadDe(data);
    onGuardar({
      form: data,
      hay_mas: hayMas,
      datos: esCelular
        ? { imei: p.imei_1, imei_2: p.imei_2, numero_serie: p.numero_serie, color: p.color, sim: p.sim, bateria: p.bateria,
          condicion: p.condicion, estado_imei: p.estado_imei, hay_mas: hayMas }
        : { numero_serie: p.numero_serie, hay_mas: hayMas },
    });
  };

  return (
    <Modal wide title={`Datos del equipo: ${producto?.modelo || producto?.nombre || 'equipo del proveedor'}`} onClose={onClose}
      footer={(
        <>
          <Button onClick={onClose}>Cancelar</Button>
          <Button variant="primary" onClick={guardar}><PackageCheck className="h-4 w-4" /> Guardar y agregar a la venta</Button>
        </>
      )}>
      <div className="space-y-5">
        <p className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
          Este equipo es del proveedor y viene sin sus datos. Llénalos con el equipo en la mano: se guardan en el inventario
          {esCelular ? ' de celulares' : ''} al registrar la venta y salen en la boleta y la garantía.
        </p>

        {esCelular ? <cel.CamposCelular form={form} pasos completo unidadProveedor /> : (
          <Field label="Número de serie" error={errores.numero_serie} hint="Está en la caja o en Ajustes › General › Información.">
            <Input value={data.numero_serie} maxLength={100} autoComplete="off" className="font-mono uppercase"
              onChange={(e) => cambiar('numero_serie', e.target.value.trimStart().toUpperCase())} />
          </Field>
        )}

        <Field label="¿El proveedor tiene más unidades de este equipo?" error={errorHayMas}
          hint={hayMas === null ? 'Sí: la ficha sigue en la web. No: era la última y la ficha se oculta al vender.'
            : hayMas ? 'La ficha sigue en la web para las otras unidades.' : 'Era la última: al registrar la venta, la ficha se oculta de la web.'}>
          <Segmented cols="grid-cols-2" ariaLabel="¿Hay más unidades?" value={hayMas} options={HAY_MAS}
            onChange={(v) => { setHayMas(v); setErrorHayMas(''); }} />
        </Field>

        <ErroresResumen errores={errores} />
      </div>
    </Modal>
  );
}
