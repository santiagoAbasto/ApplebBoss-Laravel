import { useEffect } from 'react';
import { Repeat } from 'lucide-react';
import { Button, Modal } from '@/Components/Admin/ui';
import { ErroresResumen, useFormularioInventario } from '@/Components/Admin/inventario';
import * as cel from '@/Components/Admin/celulares';
import * as comp from '@/Components/Admin/computadoras';
import * as apple from '@/Components/Admin/productos-apple';
import * as gen from '@/Components/Admin/productos-generales';

// Lo que el servidor acepta en permuta (VentaController@store), con los mismos formularios y reglas del inventario
export const TIPOS_PERMUTA = [
  { value: 'celular', label: 'Celular' },
  { value: 'computadora', label: 'Computadora' },
  { value: 'producto_apple', label: 'Producto Apple (iPad, AirPods, Apple Watch…)' },
  { value: 'producto_general', label: 'Producto general' },
];

const BATERIA = { bateria_pct: 'bateria', sellado: 'bateria' };

const FORMULARIOS = {
  celular: { datosDesde: cel.datosDesde, validar: cel.validarCelular, payloadDe: cel.payloadDe, alias: BATERIA, Campos: cel.CamposCelular },
  computadora: { datosDesde: comp.datosDesde, validar: comp.validarComputadora, payloadDe: comp.payloadDe, alias: comp.ALIAS_ERRORES, Campos: comp.CamposComputadora },
  producto_apple: { datosDesde: apple.datosDesde, validar: apple.validarProductoApple, payloadDe: apple.payloadDe, alias: BATERIA, Campos: apple.CamposProductoApple },
  producto_general: { datosDesde: gen.datosDesde, validar: gen.validarProductoGeneral, payloadDe: gen.payloadDe, alias: {}, Campos: gen.CamposProductoGeneral },
};

const conPunto = (...partes) => partes.filter(Boolean).join(' · ');

/** Nombre y detalle de un equipo recibido en permuta, con los mismos textos que el inventario. */
export function describirEquipo(tipo, e) {
  if (!e) return { nombre: 'Equipo recibido', detalle: '' };
  if (tipo === 'celular') return { nombre: cel.nombreEquipo(e), detalle: conPunto(cel.detalleEquipo(e), e.imei_1 && `IMEI ${e.imei_1}`) };
  if (tipo === 'computadora') return { nombre: comp.nombreEquipo(e), detalle: conPunto(comp.detalleEquipo(e), e.numero_serie && `Serie ${e.numero_serie}`) };
  if (tipo === 'producto_apple') return { nombre: apple.nombreEquipo(e), detalle: conPunto(apple.detalleEquipo(e), e.numero_serie && `Serie ${e.numero_serie}`) };
  return { nombre: gen.nombreProducto(e), detalle: conPunto(e.tipo && gen.tipoTexto(e.tipo), e.codigo && `Código ${e.codigo}`) };
}

/**
 * El equipo que entrega el cliente, con el formulario completo de su inventario (condición, SIM, IMEI…).
 * Entra al inventario con estado «permuta». `inicial`: el equipo ya cargado, para editarlo.
 * `errores`: los que devolvió el servidor para este equipo. `revisarCodigo`: revisar en vivo si el código está libre
 * (la ruta es del administrador; al vendedor se lo dice el servidor al registrar).
 * `procedencia`: con la que arranca un equipo nuevo (en la venta, el cliente que lo deja).
 */
export default function ModalPermutaComponent({ tipo, inicial = null, errores = {}, marcas = {}, sugerencias = {}, revisarCodigo = false, procedencia = '', onGuardar, onClose }) {
  const f = FORMULARIOS[tipo];
  const form = useFormularioInventario(inicial?.form ?? { ...f.datosDesde(null), estado: 'permuta', ...(procedencia ? { procedencia } : {}) }, f.alias);
  const estadoCodigo = gen.useCodigoDisponible(revisarCodigo && tipo === 'producto_general' ? form.data.codigo : '');
  const etiqueta = TIPOS_PERMUTA.find((t) => t.value === tipo)?.label.replace(/ \(.*\)$/, '').toLowerCase();

  useEffect(() => { form.setErrores(errores); }, []); // eslint-disable-line react-hooks/exhaustive-deps

  const guardar = () => {
    const e = f.validar(form.data, null, { completo: true }); // lo que entra en permuta llega con todos sus datos
    if (Object.keys(e).length) return form.setErrores(e);
    return onGuardar({ tipo, form: form.data, datos: f.payloadDe(form.data) });
  };

  const { Campos } = f;
  return (
    <Modal wide title={`${inicial ? 'Editar' : 'Agregar'} equipo en permuta: ${etiqueta}`} onClose={onClose}
      footer={(
        <>
          <Button onClick={onClose}>Cancelar</Button>
          <Button variant="primary" onClick={guardar}><Repeat className="h-4 w-4" /> Guardar equipo</Button>
        </>
      )}>
      <div className="space-y-5">
        <Campos form={form} sugerencias={sugerencias} marcas={marcas} estadoCodigo={estadoCodigo} pasos permuta />
        <ErroresResumen errores={form.errores} />
      </div>
    </Modal>
  );
}
