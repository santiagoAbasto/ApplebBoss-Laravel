import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import axios from 'axios';
import { route } from 'ziggy-js';
import {
  ArrowLeft, Banknote, CalendarCheck, CreditCard, Laptop, Package, Pencil, Plus, QrCode, Search,
  ShoppingCart, Smartphone, Tablet, Trash2,
} from 'lucide-react';
import ModalPermutaComponent, { TIPOS_PERMUTA, describirEquipo } from '@/Components/ModalPermutaComponent';
import ModalUnidadProveedor from '@/Components/Panel/Ventas/ModalUnidadProveedor';
import { coincide, detalleDeProducto, ordenarProductos, origenDe, procedenciaDePermuta } from '@/Components/Panel/Ventas/buscador';
import CardPaymentFields from '@/Components/CardPaymentFields';
import PremiumNotice from '@/Components/PremiumNotice';
import SimpleEditor from '@/Components/Admin/SimpleEditor';
import OrigenVenta, { ORIGEN_VACIO } from '@/Components/Panel/OrigenVenta';
import DolarEnVivo from '@/Components/Panel/DolarEnVivo';
import { useDolar, usdFmt } from '@/Hooks/useDolar';
import { notifyRecordsUpdated, useAutoRefreshCallback } from '@/Hooks/useAutoRefresh';
import { Badge, Button, Field, Input, Segmented, Select, StepCard, Switch, Textarea, bsFmt, buttonCls } from '@/Components/Admin/ui';

const TIPOS_PRODUCTO = [
  { value: 'celular', label: 'Celular', icon: Smartphone },
  { value: 'computadora', label: 'Computadora', icon: Laptop },
  { value: 'producto_apple', label: 'Producto Apple', icon: Tablet },
  { value: 'producto_general', label: 'Producto general', icon: Package },
];

// Los montos se guardan en Bs; la moneda solo dice cómo pagó el cliente
const MONEDAS = [
  { value: 'BOB', label: 'Bolivianos' },
  { value: 'USD', label: 'Dólares' },
];

const METODOS_PAGO = [
  { value: 'efectivo', label: 'Efectivo', icon: Banknote },
  { value: 'qr', label: 'QR', icon: QrCode },
  { value: 'tarjeta', label: 'Tarjeta', icon: CreditCard },
];

const etiquetaTipo = (tipo) => TIPOS_PRODUCTO.find((t) => t.value === tipo)?.label ?? 'Producto';
const conPunto = (...partes) => partes.filter(Boolean).join(' · ');
// El costo que el admin escribió para una unidad del proveedor, o null si va el del dólar de hoy
const costoAMano = ({ costo }) => (costo === null || costo === undefined || String(costo).trim() === '' ? null : Number(costo));
// Tipo de producto → su lista en `stocks`
const LISTA = { celular: 'celulares', computadora: 'computadoras', producto_general: 'productosGenerales', producto_apple: 'productosApple' };

/** «Inventario» (de la tienda) o «Proveedor»: con el mismo modelo, cambia el costo y de dónde sale el equipo. */
function Origen({ producto }) {
  return <Badge tone={producto?.es_proveedor ? 'amber' : 'emerald'}>{origenDe(producto)}</Badge>;
}

// El servidor recibe hasta 10 equipos en permuta por venta
const MAX_PERMUTAS = 10;

// El vale de bienvenida va en un celular, un iPad o una MacBook (App\Support\ValeBienvenida::califica)
const calificaVale = (item) => {
  const nombre = String(item.nombre ?? '').trim();
  return item.tipo === 'celular'
    || (item.tipo === 'producto_apple' && /^(apple\s+)?ipad\b/i.test(nombre))
    || (['computadora', 'producto_apple'].includes(item.tipo) && /^(apple\s+)?macbook\b/i.test(nombre));
};

export default function VentaForm({ reservasActivas = [], opcionesOrigen = {}, formularioPermuta = {}, valeMonto = null, Layout, prefijo = 'admin' }) {
  const { data, setData } = useForm({
    nombre_cliente: '',
    telefono_cliente: '',
    correo_cliente: '',
    tipo_venta: 'producto',
    metodo_pago: 'efectivo',
    moneda: 'BOB',
    descuento: 0,
    notas_adicionales: '',
    vale_codigo: '',
    inicio_tarjeta: '',
    fin_tarjeta: '',
    reserva_id: '',
    ...ORIGEN_VACIO,
  });

  const form = data;
  const dolar = useDolar(prefijo);

  const [esPermuta, setEsPermuta] = useState(false);
  const [tipoPermuta, setTipoPermuta] = useState('');
  // Cada equipo recibido: { tipo, form (estado del formulario, para editarlo), datos (lo que viaja al servidor) }
  const [permutas, setPermutas] = useState([]);
  const [modalPermuta, setModalPermuta] = useState(null); // { tipo, indice } · indice null = equipo nuevo
  const [productoSeleccionado, setProductoSeleccionado] = useState({
    tipo: '', codigo: '', cantidad: 1, descuento: 0, imei: '', costo: null, producto: null,
  });
  const [modalUnidad, setModalUnidad] = useState(false); // datos de una unidad del proveedor antes de agregarla

  const [stocks, setStocks] = useState({ celulares: [], computadoras: [], productosGenerales: [], productosApple: [] });
  const [errores, setErrores] = useState({});
  const [items, setItems] = useState([]);
  const [reservaSeleccionada, setReservaSeleccionada] = useState(null);
  const [notice, setNotice] = useState(null);
  const [enviando, setEnviando] = useState(false);
  const showNotice = (title, message = '', type = 'error') => setNotice({ id: Date.now(), title, message, type });

  const normalizarTexto = (valor) => String(valor ?? '').trim().toLowerCase();
  const normalizarIdentificador = (valor) => normalizarTexto(valor).replace(/[^a-z0-9]/g, '');

  const claveProducto = (producto) =>
    producto.codigo || producto.imei_1 || producto.imei_2 || producto.numero_serie || producto.nombre || producto.modelo || '';

  const prepararProducto = (producto) => ({
    ...producto,
    precio_venta: Number(producto.precio_venta ?? 0),
    precio_costo: Number(producto.precio_costo ?? 0),
  });

  const fetchStock = async () => {
    const [c, comp, pg, apple] = await Promise.all([
      axios.get(route('api.stock.celulares')),
      axios.get(route('api.stock.computadoras')),
      axios.get(route('api.stock.productos_generales')),
      axios.get(route('api.stock.productos_apple')),
    ]);
    setStocks({
      celulares: c.data,
      computadoras: comp.data,
      productosGenerales: pg.data,
      productosApple: apple.data,
    });
  };

  // El precio y el costo de una unidad del proveedor salen del dólar del momento: al elegirla se piden de nuevo
  const refrescarElegido = async (tipo, id) => {
    try {
      const { data: fresco } = await axios.get(route('api.stock.producto', { tipo, id }));
      setProductoSeleccionado((s) => (s.tipo === tipo && s.producto?.id === id ? { ...s, producto: { ...prepararProducto(fresco), tipo } } : s));
    } catch (error) {
      if (error.response?.status !== 404) return;
      setProductoSeleccionado((s) => (s.tipo === tipo && s.producto?.id === id ? { ...s, producto: null } : s));
      showNotice('Ya no está disponible', 'Lo vendieron o lo reservaron recién. Elige otra unidad.');
    }
  };

  const seleccionarProducto = (producto) => {
    const productoPreparado = prepararProducto(producto);
    const tipo = productoPreparado.tipo || productoSeleccionado.tipo;

    setProductoSeleccionado({
      tipo,
      codigo: claveProducto(productoPreparado),
      cantidad: 1,
      descuento: 0,
      imei: productoPreparado.imei_1 || '',
      costo: null,
      producto: productoPreparado,
    });

    setMostrarProductos(false);
    refrescarElegido(tipo, productoPreparado.id);
  };

  useEffect(() => { fetchStock(); }, []);
  // Cada minuto con la pestaña a la vista: trae el stock y los precios de proveedor al dólar del momento
  useAutoRefreshCallback(fetchStock, 60000);

  // Con el stock nuevo, el producto elegido y los del resumen muestran el precio de hoy
  // (el servidor igual los vuelve a calcular al registrar la venta)
  useEffect(() => {
    const fresco = (tipo, id) => (stocks[LISTA[tipo]] ?? []).find((p) => p.id === id);
    setProductoSeleccionado((s) => {
      const f = s.producto && fresco(s.tipo, s.producto.id);
      return f ? { ...s, producto: { ...prepararProducto(f), tipo: s.tipo } } : s;
    });
    setItems((lista) => lista.map((item) => {
      const f = fresco(item.tipo, item.producto_id);
      if (!f) return item;
      const precioVenta = Number(f.precio_venta ?? 0);
      return {
        ...item,
        precio_venta: precioVenta,
        precio_invertido: (item.costo ?? Number(f.precio_costo ?? 0)) * item.cantidad,
        subtotal: Math.max(0, precioVenta - item.descuento) * item.cantidad,
      };
    }));
  }, [stocks]);

  /** `unidad`: los datos que se cargaron en «Datos del equipo» (ModalUnidadProveedor) para una unidad del proveedor. */
  const agregarItem = (unidad = null) => {
    const { tipo, producto, cantidad, descuento, imei, codigo } = productoSeleccionado;
    // Una unidad del proveedor no tiene IMEI, serie ni código: se identifica por su id y sus datos se cargan al agregarla
    const delProveedor = Boolean(producto?.es_proveedor) && ['celular', 'computadora', 'producto_apple'].includes(tipo);
    if (!producto || !tipo || cantidad <= 0 || (!codigo && !delProveedor)) return showNotice('Falta seleccionar un producto', 'Busca y elige un resultado antes de agregarlo.');

    if (cantidad > 1) return showNotice('Cantidad no disponible', 'Este inventario se vende una unidad por registro.');

    const yaExiste = items.some((i) => i.tipo === tipo && i.producto_id === producto.id);
    if (yaExiste) return showNotice('Producto ya agregado', 'Ya está en el resumen de la venta.', 'info');

    const precioVenta = Number(producto.precio_venta ?? 0);
    const costoEditado = costoAMano(productoSeleccionado);
    if (costoEditado !== null && !(costoEditado > 0)) return showNotice('Costo inválido', 'Escribe el costo en Bs, mayor a 0.');
    const precioCosto = costoEditado ?? Number(producto.precio_costo ?? 0);

    if (!Number.isFinite(precioVenta) || precioVenta <= 0) {
      return showNotice('Precio de venta inválido', 'Revísalo en inventario antes de continuar.');
    }

    if (Number(descuento || 0) > precioVenta) {
      return showNotice('Descuento demasiado alto', 'El descuento no puede superar el precio de venta.');
    }

    // Con el precio y el descuento en regla, se piden los datos de la unidad del proveedor
    if (delProveedor && !unidad) return setModalUnidad(true);

    const subtotal = (precioVenta - Number(descuento || 0)) * cantidad;
    const precio_invertido = precioCosto * cantidad;

    setItems([...items, {
      tipo,
      producto_id: producto.id,
      cantidad,
      precio_venta: precioVenta,
      precio_invertido,
      descuento: Number(descuento || 0),
      subtotal,
      nombre: producto.nombre || producto.modelo || '---',
      imei: tipo === 'celular' ? (unidad?.datos.imei ?? imei) : null,
      costo: costoEditado,
      ...(delProveedor ? unidad.datos : {}),
      detalles: producto,
    }]);

    setProductoSeleccionado({ tipo, codigo: '', cantidad: 1, descuento: 0, imei: '', costo: null, producto: null });
    showNotice('Producto agregado', 'Ya forma parte de esta venta.', 'success');
    fetchStock();
  };

  const quitarItem = (index) => setItems(items.filter((_, i) => i !== index));

  const subtotalItems = items.reduce((total, item) => total + ((item.precio_venta - item.descuento) * item.cantidad), 0);
  const valorPermuta = esPermuta ? permutas.reduce((total, p) => total + Number(p.datos.precio_costo || 0), 0) : 0;
  // Solo para mostrar: el servidor valida el código y descuenta el monto del vale en el equipo que califica más caro
  const precioCalificaVale = Math.max(0, ...items.filter(calificaVale).map((i) => Number(i.subtotal || 0)));
  const descuentoVale = valeMonto && data.vale_codigo.trim() ? Math.min(valeMonto, precioCalificaVale) : 0;
  const calcularTotal = () => subtotalItems - valorPermuta - Number(form.descuento || 0) - descuentoVale;
  const montoReserva = Number(reservaSeleccionada?.monto_reserva || 0);
  const totalACobrar = Math.max(0, calcularTotal() - montoReserva);
  // Solo para mostrar: el servidor guarda su propia tasa al registrar
  const totalEnDolares = data.moneda === 'USD' && dolar?.cobro ? totalACobrar / dolar.cobro : null;
  const mensajesErrores = Object.values(errores || {}).flat();

  // Los errores del servidor vienen como "permutas.1.imei_1": cada equipo muestra los suyos en su formulario
  const prefijoPermuta = (i) => `permutas.${i}.`;
  const erroresDePermuta = (i) => Object.fromEntries(Object.entries(errores)
    .filter(([clave]) => clave.startsWith(prefijoPermuta(i)))
    .map(([clave, mensajes]) => [clave.slice(prefijoPermuta(i).length), [].concat(mensajes)[0]]));
  const sinErroresDePermuta = (soloIndice = null) => setErrores((e) => Object.fromEntries(Object.entries(e)
    .filter(([clave]) => !clave.startsWith(soloIndice === null ? 'permutas.' : prefijoPermuta(soloIndice)))));

  // La procedencia que se propuso al abrir el formulario: si nadie la cambió, al registrar se vuelve a armar con el cliente de ese momento
  const guardarPermuta = (equipo) => {
    const { indice, procedencia } = modalPermuta;
    const conAuto = { ...equipo, procedenciaAuto: indice === null ? procedencia : permutas[indice]?.procedenciaAuto };
    setPermutas((lista) => (indice === null ? [...lista, conAuto] : lista.map((p, i) => (i === indice ? conAuto : p))));
    if (indice !== null) sinErroresDePermuta(indice);
    setModalPermuta(null);
  };

  const quitarPermuta = (indice) => {
    setPermutas((lista) => lista.filter((_, i) => i !== indice));
    sinErroresDePermuta(); // las posiciones cambian: los errores viejos ya no corresponden
  };

  const productoDesdeReserva = (item) =>
    item.celular || item.computadora || item.producto_apple || item.producto_general || {};

  const aplicarReserva = (reserva) => {
    if (!reserva) {
      setReservaSeleccionada(null);
      setData('reserva_id', '');
      return;
    }

    setReservaSeleccionada(reserva);
    setData('reserva_id', reserva.id);
    setData('nombre_cliente', reserva.nombre_cliente || '');
    setData('telefono_cliente', reserva.telefono_cliente || '');
    setData('correo_cliente', reserva.correo_cliente || '');
    setItems((reserva.items || []).map((item) => {
      const producto = productoDesdeReserva(item);
      return {
        tipo: item.tipo,
        producto_id: item.producto_id,
        cantidad: item.cantidad || 1,
        precio_venta: Number(item.precio_venta || producto.precio_venta || 0),
        precio_invertido: Number(producto.precio_costo || 0) * Number(item.cantidad || 1),
        descuento: Number(item.descuento || 0),
        subtotal: Number(item.subtotal || 0),
        nombre: item.nombre_producto || producto.nombre || producto.modelo || 'Producto reservado',
        imei: item.tipo === 'celular' ? producto.imei_1 : null,
        detalles: producto,
      };
    }));
  };

  useEffect(() => {
    const reservaId = new URLSearchParams(window.location.search).get('reserva_id');
    if (!reservaId || reservaSeleccionada) return;
    const reserva = reservasActivas.find((r) => Number(r.id) === Number(reservaId));
    if (reserva) aplicarReserva(reserva);
  }, [reservasActivas]);

  // Clientes
  const [sugerenciasClientes, setSugerenciasClientes] = useState([]);
  const [mostrarClientes, setMostrarClientes] = useState(false);

  // Productos
  const [sugerenciasProductos, setSugerenciasProductos] = useState([]);
  const [mostrarProductos, setMostrarProductos] = useState(false);

  const buscarSugerencias = async (texto) => {
    const term = normalizarTexto(texto);

    if (!productoSeleccionado.tipo || term.length < 1) {
      setMostrarProductos(false);
      return;
    }

    const identificador = normalizarIdentificador(texto);
    // Mismo modelo junto y de menor a mayor capacidad, para comparar precios de un vistazo
    const resultados = (stocks[LISTA[productoSeleccionado.tipo]] ?? [])
      .filter((p) => coincide(p, texto))
      .sort(ordenarProductos)
      .map((p) => ({ ...prepararProducto(p), tipo: productoSeleccionado.tipo }));

    if (resultados.length > 0) {
      setSugerenciasProductos(resultados.slice(0, 40));
      setMostrarProductos(true);
      return;
    }

    // Respaldo en el servidor: detecta el tipo por IMEI/serie aunque las listas no hayan terminado de cargar
    if (/^\d{15}$/.test(identificador)) {
      try {
        const response = await axios.post(route('api.stock.buscar_codigo'), { codigo: texto.trim() });
        const encontrado = {
          ...prepararProducto(response.data.producto),
          tipo: response.data.tipo,
          _verified_by_server: true,
        };
        setSugerenciasProductos([encontrado]);
        setMostrarProductos(true);
        return;
      } catch (error) {
        if (error.response?.status !== 404) console.warn('No se pudo consultar el producto:', error);
      }
    }

    setSugerenciasProductos([]);
    setMostrarProductos(false);
  };

  const registrarVenta = async () => {
    if (enviando) return;
    if (items.length === 0) return showNotice('La venta está vacía', 'Agrega al menos un producto para continuar.');
    if (esPermuta && permutas.length === 0) return showNotice('Falta el equipo de permuta', 'Agrega el equipo que entrega el cliente o desactiva la permuta.');

    const payload = {
      ...form,
      items,
      es_permuta: esPermuta,
      permutas: esPermuta ? permutas.map(({ tipo, datos, procedenciaAuto }) => ({
        tipo,
        datos: datos.procedencia === procedenciaAuto ? { ...datos, procedencia: procedenciaDePermuta(form) } : datos,
      })) : [],
      reserva_id: reservaSeleccionada?.id || form.reserva_id || null,
    };

    setEnviando(true);
    try {
      const response = await axios.post(route(`${prefijo}.ventas.store`), payload);
      notifyRecordsUpdated();
      const ventaId = response.data.venta_id;
      if (ventaId) window.open(`/admin/ventas/${ventaId}/boleta`, '_blank');
      router.visit(route(`${prefijo}.ventas.index`));
    } catch (error) {
      if (error.response?.status === 422) {
        const validationErrors = error.response.data.errors || {};
        setErrores(validationErrors);
        // Abre el formulario del primer equipo de la permuta con datos por corregir
        const conError = Object.keys(validationErrors).find((clave) => clave.startsWith('permutas.'));
        const indice = conError ? Number(conError.split('.')[1]) : -1;
        if (permutas[indice]) setModalPermuta({ tipo: permutas[indice].tipo, indice });
        showNotice('Revisa los datos', conError ? 'Hay datos por corregir en un equipo de la permuta.' : 'Hay campos por corregir en el resumen.');
      } else {
        console.error('Error al registrar venta:', error);
        showNotice('No se pudo registrar la venta', 'Inténtalo de nuevo en unos segundos.');
      }
      setEnviando(false);
    }
  };

  const productoActual = productoSeleccionado.producto;

  return (
    <Layout title="Nueva venta">
      <Head title="Nueva venta | Apple Boss" />
      <PremiumNotice notice={notice} onClose={() => setNotice(null)} />

      <div className="ab-reset mx-auto max-w-[1400px] space-y-5">
        {/* Encabezado */}
        <div className="flex items-center gap-3">
          <Link href={route(`${prefijo}.ventas.index`)} aria-label="Volver a ventas"
            className="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-slate-200 bg-white text-slate-500 transition-colors hover:text-slate-900">
            <ArrowLeft className="h-5 w-5" />
          </Link>
          <div>
            <h1 className="text-[32px] font-extrabold leading-tight tracking-tight text-[#011446]" style={{ fontFamily: "'Barlow Condensed', 'Barlow', sans-serif" }}>
              Nueva venta
            </h1>
            <p className="text-sm text-slate-500">Completa los pasos. Al registrar se abre la nota para imprimir.</p>
          </div>
        </div>

        <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
          <div className="min-w-0 space-y-5">
            {/* Reserva */}
            {reservasActivas.length > 0 && (
              <StepCard icon={CalendarCheck} title="¿Viene de una reserva?" subtitle="Si el cliente ya dejó un abono, elige su reserva y se cargan sus productos.">
                <div className="grid gap-4 md:grid-cols-[1fr_auto] md:items-end">
                  <Field label="Reserva activa">
                    <Select
                      value={reservaSeleccionada?.id || ''}
                      onChange={(e) => {
                        const reserva = reservasActivas.find((r) => Number(r.id) === Number(e.target.value));
                        aplicarReserva(reserva || null);
                      }}
                    >
                      <option value="">Venta sin reserva</option>
                      {reservasActivas.map((reserva) => (
                        <option key={reserva.id} value={reserva.id}>
                          {reserva.codigo_nota} · {reserva.nombre_cliente} · abono Bs {Number(reserva.monto_reserva || 0).toFixed(2)}
                        </option>
                      ))}
                    </Select>
                  </Field>
                  {reservaSeleccionada && (
                    <div className="rounded-xl border border-[rgb(var(--ab-acento-rgb)_/_0.25)] bg-[rgb(var(--ab-acento-rgb)_/_0.06)] px-4 py-2.5 text-sm text-[#28224F]">
                      Se cobra solo la diferencia: <strong>{bsFmt(totalACobrar)}</strong>
                    </div>
                  )}
                </div>
              </StepCard>
            )}

            {/* Paso 1 */}
            <StepCard step={1} title="Cliente y forma de pago" subtitle="Escribe el nombre: si ya compró antes, aparece para elegirlo.">
              <div className="grid gap-4 md:grid-cols-2">
                <div className="relative">
                  <Field label="Nombre del cliente">
                    <Input
                      value={data.nombre_cliente}
                      placeholder="Ej.: María Rojas"
                      autoComplete="off"
                      onChange={async (e) => {
                        const nombre = e.target.value;
                        setData('nombre_cliente', nombre);
                        if (nombre.length >= 2) {
                          const res = await axios.get(route(`${prefijo}.clientes.sugerencias`, { term: nombre }));
                          setSugerenciasClientes(res.data);
                          setMostrarClientes(true);
                        } else {
                          setMostrarClientes(false);
                        }
                      }}
                      onBlur={() => setTimeout(() => setMostrarClientes(false), 150)}
                    />
                  </Field>
                  {mostrarClientes && sugerenciasClientes.length > 0 && (
                    <ul className="absolute z-30 mt-1 w-full overflow-hidden rounded-xl border border-slate-200 bg-white text-sm shadow-xl">
                      {sugerenciasClientes.map((c) => (
                        <li key={c.id}>
                          <button type="button" className="block w-full px-4 py-2.5 text-left hover:bg-slate-50"
                            onMouseDown={(e) => e.preventDefault()}
                            onClick={() => {
                              setData('nombre_cliente', c.nombre);
                              setData('telefono_cliente', c.telefono);
                              setData('correo_cliente', c.correo || '');
                              setMostrarClientes(false);
                            }}>
                            <span className="block font-semibold text-slate-900">{c.nombre}</span>
                            <span className="text-xs text-slate-500">{c.telefono}</span>
                          </button>
                        </li>
                      ))}
                    </ul>
                  )}
                </div>

                <Field label="Teléfono">
                  <Input value={data.telefono_cliente} placeholder="Ej.: 70000000" inputMode="tel"
                    onChange={(e) => setData('telefono_cliente', e.target.value)} />
                </Field>

                <div className="md:col-span-2">
                  <Field label="Correo (opcional)" hint="Le llega la nota de venta con la garantía y el PDF apenas registres la venta.">
                    <Input type="email" value={data.correo_cliente} placeholder="nombre@correo.com" inputMode="email" autoComplete="off"
                      onChange={(e) => setData('correo_cliente', e.target.value)} />
                  </Field>
                </div>

                <div className="md:col-span-2">
                  <Field label="Forma de pago">
                    <Segmented options={METODOS_PAGO} value={data.metodo_pago} onChange={(v) => setData('metodo_pago', v)} ariaLabel="Forma de pago" />
                  </Field>
                </div>

                <div className="md:col-span-2">
                  <Field label="¿En qué moneda paga?" error={errores.moneda?.[0]}
                    hint={data.moneda === 'USD' ? 'Se cobra al dólar del momento. En la nota sale lo que pagó en dólares.' : 'Los montos de la venta siempre quedan en bolivianos.'}>
                    <Segmented options={MONEDAS} value={data.moneda} onChange={(v) => setData('moneda', v)} ariaLabel="Moneda de pago" />
                  </Field>
                  {data.moneda === 'USD' && <DolarEnVivo dolar={dolar} className="mt-3" />}
                </div>

                {data.metodo_pago === 'tarjeta' && (
                  <CardPaymentFields
                    titular={data.nombre_cliente}
                    inicio={data.inicio_tarjeta}
                    fin={data.fin_tarjeta}
                    errors={errores}
                    onChangeInicio={(value) => setData('inicio_tarjeta', value)}
                    onChangeFin={(value) => setData('fin_tarjeta', value)}
                  />
                )}
              </div>
            </StepCard>

            {/* Paso 2 */}
            <StepCard step={2} title="Productos" subtitle="Elige el tipo y busca por modelo, capacidad, color, IMEI o código: «18 pro max 256 plata».">
              <Segmented
                options={TIPOS_PRODUCTO}
                value={productoSeleccionado.tipo}
                ariaLabel="Tipo de producto"
                onChange={(v) => {
                  setProductoSeleccionado({ ...productoSeleccionado, tipo: v, codigo: '', producto: null });
                  setMostrarProductos(false);
                }}
              />

              <div className="relative mt-4">
                <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <Input
                  className="pl-10"
                  disabled={!productoSeleccionado.tipo}
                  placeholder={productoSeleccionado.tipo ? `Buscar ${etiquetaTipo(productoSeleccionado.tipo).toLowerCase()} por modelo, capacidad, color, IMEI o código` : 'Primero elige el tipo de producto'}
                  value={productoSeleccionado.codigo}
                  onChange={(e) => {
                    const v = e.target.value;
                    setProductoSeleccionado((p) => ({ ...p, codigo: v, producto: null }));
                    buscarSugerencias(v);
                  }}
                  onBlur={() => setTimeout(() => setMostrarProductos(false), 150)}
                />

                {mostrarProductos && (
                  <ul className="absolute left-0 right-0 top-full z-30 mt-2 max-h-72 overflow-auto rounded-xl border border-slate-200 bg-white shadow-xl">
                    {sugerenciasProductos.map((p, i) => (
                      <li key={i}>
                        <button type="button" onMouseDown={(e) => e.preventDefault()} onClick={() => seleccionarProducto(p)}
                          className="flex w-full items-center justify-between gap-3 border-b border-slate-100 px-4 py-2.5 text-left last:border-b-0 hover:bg-slate-50">
                          <span className="min-w-0">
                            <span className="flex min-w-0 items-center gap-2">
                              <span className="truncate font-semibold text-slate-900">{p.nombre || p.modelo}</span>
                              <Origen producto={p} />
                            </span>
                            <span className="block truncate text-xs text-slate-500">{conPunto(...detalleDeProducto(p, p.tipo), p.codigo || p.imei_1 || p.numero_serie)}</span>
                          </span>
                          <span className="shrink-0 text-sm font-bold tabular-nums text-slate-900">{bsFmt(p.precio_venta)}</span>
                        </button>
                      </li>
                    ))}
                  </ul>
                )}
              </div>

              {/* Producto elegido */}
              {productoActual && (
                <div className="mt-4 rounded-xl border border-[rgb(var(--ab-acento-rgb)_/_0.25)] bg-[rgb(var(--ab-acento-rgb)_/_0.05)] p-4">
                  <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0">
                      <p className="text-[11px] font-bold uppercase tracking-[0.12em] text-[color:var(--ab-acento)]">Producto elegido</p>
                      <p className="mt-1 flex min-w-0 items-center gap-2">
                        <span className="truncate text-base font-bold text-slate-900">{productoActual.modelo || productoActual.nombre}</span>
                        <Origen producto={productoActual} />
                      </p>
                      <p className="text-xs text-slate-500">
                        {conPunto(...detalleDeProducto(productoActual, productoSeleccionado.tipo), productoActual.codigo || productoActual.imei_1 || productoActual.numero_serie || 'sin código', `stock ${productoActual.stock ?? 1}`)}
                      </p>
                    </div>
                    <div className="text-right">
                      <p className="text-xl font-extrabold text-slate-900">{bsFmt(productoActual.precio_venta)}</p>
                      {prefijo === 'admin' && (
                        <p className="text-xs text-slate-500">Costo {bsFmt(costoAMano(productoSeleccionado) ?? productoActual.precio_costo)} · ganancia {bsFmt(productoActual.precio_venta - (costoAMano(productoSeleccionado) ?? productoActual.precio_costo))}</p>
                      )}
                      {productoActual.es_proveedor && <p className="text-xs text-slate-500">Al dólar de hoy: se actualiza solo.</p>}
                    </div>
                  </div>

                  <div className="mt-4 grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                    <Field label="Descuento (Bs)">
                      <Input type="number" min={0} value={productoSeleccionado.descuento}
                        onChange={(e) => setProductoSeleccionado({ ...productoSeleccionado, descuento: Number(e.target.value) })} />
                    </Field>
                    {productoActual.es_proveedor && ['celular', 'computadora', 'producto_apple'].includes(productoSeleccionado.tipo) ? (
                      <p className="self-center text-xs text-amber-800">Es del proveedor: al agregarlo se abre «Datos del equipo» para cargar {productoSeleccionado.tipo === 'celular' ? 'IMEI, serie, SIM, batería y lo demás' : 'su número de serie'}.</p>
                    ) : productoSeleccionado.tipo === 'celular' ? (
                      <Field label="IMEI">
                        <Input placeholder="IMEI" value={productoSeleccionado.imei}
                          onChange={(e) => setProductoSeleccionado({ ...productoSeleccionado, imei: e.target.value })} />
                      </Field>
                    ) : <div className="hidden sm:block" />}
                    <Button variant="primary" className="h-11 px-5" onClick={() => agregarItem()}>
                      <Plus className="h-4 w-4" /> Agregar a la venta
                    </Button>
                  </div>

                  {prefijo === 'admin' && productoActual.es_proveedor && (() => {
                    const costo = costoAMano(productoSeleccionado) ?? Number(productoActual.precio_costo || 0);
                    const ganancia = Number(productoActual.precio_venta || 0) - Number(productoSeleccionado.descuento || 0) - costo;
                    return (
                      <div className="mt-4 grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-[minmax(0,14rem)_1fr] sm:items-end">
                        <Field label="Costo de este equipo (Bs)"
                          hint={productoSeleccionado.costo === null ? 'Viene al dólar de hoy. Cámbialo si lo conseguiste de otro lado.' : 'Puesto a mano: la ganancia de la venta sale con este costo.'}>
                          <Input type="number" min={0} step="0.01"
                            value={productoSeleccionado.costo ?? Math.round(Number(productoActual.precio_costo || 0) * 100) / 100}
                            onChange={(e) => setProductoSeleccionado({ ...productoSeleccionado, costo: e.target.value })} />
                        </Field>
                        <p className={`text-sm font-semibold ${ganancia < 0 ? 'text-rose-700' : 'text-emerald-700'}`}>
                          {ganancia < 0 ? `Con este costo se pierden ${bsFmt(-ganancia)}: revisa el costo o el descuento.` : `Ganancia: ${bsFmt(ganancia)}`}
                          {productoSeleccionado.costo !== null && (
                            <button type="button" className="ml-3 text-xs font-medium text-slate-500 underline"
                              onClick={() => setProductoSeleccionado({ ...productoSeleccionado, costo: null })}>Volver al del dólar de hoy</button>
                          )}
                        </p>
                      </div>
                    );
                  })()}

                </div>
              )}

              {/* Productos agregados */}
              <div className="mt-5">
                <p className="mb-2 text-xs font-bold uppercase tracking-[0.12em] text-slate-400">En esta venta · {items.length}</p>
                {items.length === 0 ? (
                  <div className="rounded-xl border border-dashed border-slate-200 bg-slate-50/60 px-4 py-6 text-center text-sm text-slate-500">
                    Todavía no agregaste productos.
                  </div>
                ) : (
                  <ul className="space-y-2">
                    {items.map((item, i) => (
                      <li key={`${item.tipo}-${item.producto_id}`} className="flex items-center gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3">
                        <span className="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-slate-100 text-xs font-bold text-slate-500">{i + 1}</span>
                        <div className="min-w-0 flex-1">
                          <p className="truncate text-sm font-semibold text-slate-900">{item.nombre}</p>
                          <p className="text-xs text-slate-500">
                            {conPunto(etiquetaTipo(item.tipo), ...detalleDeProducto({ ...item.detalles, color: item.color || item.detalles?.color }, item.tipo), item.imei && `IMEI ${item.imei}`, item.numero_serie && `Serie ${item.numero_serie}`, item.hay_mas === false && 'última unidad: sale de la web')} · {bsFmt(item.precio_venta)}
                            {item.descuento > 0 && <span className="text-rose-600"> − {bsFmt(item.descuento)}</span>}
                          </p>
                        </div>
                        <p className="shrink-0 text-sm font-bold tabular-nums text-slate-900">{bsFmt(item.subtotal)}</p>
                        <button type="button" onClick={() => quitarItem(i)} aria-label={`Quitar ${item.nombre}`}
                          className="grid h-8 w-8 shrink-0 place-items-center rounded-lg text-slate-400 transition-colors hover:bg-rose-50 hover:text-rose-600">
                          <Trash2 className="h-4 w-4" />
                        </button>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            </StepCard>

            {/* Paso 3 */}
            <StepCard step={3} title="Permuta (opcional)" subtitle="Actívala si el cliente entrega uno o más equipos como parte de pago."
              actions={<Switch checked={esPermuta} onChange={setEsPermuta} label="Venta con permuta" />}>
              {!esPermuta ? (
                <p className="text-[13px] text-slate-500">Sin permuta: el cliente paga el total.</p>
              ) : (
                <div className="space-y-4">
                  {permutas.length > 0 && (
                    <ul className="space-y-2">
                      {permutas.map((p, i) => {
                        const { nombre, detalle } = describirEquipo(p.tipo, p.datos);
                        const conError = Object.keys(errores).some((clave) => clave.startsWith(prefijoPermuta(i)));
                        return (
                          <li key={i} className={`flex flex-wrap items-center gap-3 rounded-xl border px-4 py-3 ${conError ? 'border-red-200 bg-red-50' : 'border-emerald-200 bg-emerald-50'}`}>
                            <span className="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-white text-xs font-bold text-slate-500">{i + 1}</span>
                            <div className="min-w-0 flex-1">
                              <p className="truncate text-sm font-bold text-slate-900">{nombre}</p>
                              <p className="truncate text-xs text-slate-600">{conPunto(etiquetaTipo(p.tipo), detalle)}</p>
                              <p className={`text-xs font-semibold ${conError ? 'text-red-700' : 'text-emerald-800'}`}>
                                {conError ? 'Revisa los datos de este equipo.' : `Se le reconoce ${bsFmt(p.datos.precio_costo)}: se descuenta del total`}
                              </p>
                            </div>
                            <Button className="h-9 px-3" onClick={() => setModalPermuta({ tipo: p.tipo, indice: i })}>
                              <Pencil className="h-4 w-4" /> Editar
                            </Button>
                            <Button variant="danger" className="h-9 px-3" onClick={() => quitarPermuta(i)} aria-label={`Quitar ${nombre}`}>
                              <Trash2 className="h-4 w-4" /> Quitar
                            </Button>
                          </li>
                        );
                      })}
                    </ul>
                  )}

                  <div className="grid gap-3 md:grid-cols-[1fr_auto] md:items-end">
                    <Field label={permutas.length ? '¿Entrega otro equipo?' : '¿Qué entrega el cliente?'}
                      hint={permutas.length >= MAX_PERMUTAS ? `Se pueden recibir hasta ${MAX_PERMUTAS} equipos por venta.` : 'Celular, computadora, producto Apple o producto general: se carga con el mismo formulario del inventario.'}>
                      <Select value={tipoPermuta} onChange={(e) => setTipoPermuta(e.target.value)}>
                        <option value="">Elige el tipo</option>
                        {TIPOS_PERMUTA.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
                      </Select>
                    </Field>
                    <Button variant="primary" className="h-11 px-5" disabled={!tipoPermuta || permutas.length >= MAX_PERMUTAS}
                      onClick={() => setModalPermuta({ tipo: tipoPermuta, indice: null, procedencia: procedenciaDePermuta(form) })}>
                      <Plus className="h-4 w-4" /> Agregar equipo
                    </Button>
                  </div>
                </div>
              )}
            </StepCard>
          </div>

          {/* Resumen tipo carrito */}
          <aside className="xl:sticky xl:top-24">
            <section className="rounded-2xl border border-slate-200/80 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04)]">
              <div className="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <h2 className="flex items-center gap-2 text-base font-bold text-slate-900">
                  <ShoppingCart className="h-[18px] w-[18px] text-[color:var(--ab-acento)]" /> Resumen de la venta
                </h2>
                <Badge tone="navy">{items.length} {items.length === 1 ? 'producto' : 'productos'}</Badge>
              </div>

              <div className="space-y-4 p-5">
                {items.length > 0 && (
                  <ul className="max-h-48 space-y-2 overflow-y-auto">
                    {items.map((item) => (
                      <li key={`r-${item.tipo}-${item.producto_id}`} className="flex items-baseline justify-between gap-3 text-sm">
                        <span className="min-w-0 truncate text-slate-600">{item.nombre}</span>
                        <span className="shrink-0 font-semibold tabular-nums text-slate-900">{bsFmt(item.subtotal)}</span>
                      </li>
                    ))}
                  </ul>
                )}

                <dl className="space-y-1.5 border-t border-slate-100 pt-4 text-sm">
                  <div className="flex justify-between gap-3"><dt className="text-slate-500">Subtotal</dt><dd className="font-semibold tabular-nums text-slate-900">{bsFmt(subtotalItems)}</dd></div>
                  {valorPermuta > 0 && (
                    <div className="flex justify-between gap-3"><dt className="text-slate-500">Permuta{permutas.length > 1 ? ` (${permutas.length} equipos)` : ''}</dt><dd className="font-semibold tabular-nums text-rose-600">−{bsFmt(valorPermuta)}</dd></div>
                  )}
                  {descuentoVale > 0 && (
                    <div className="flex justify-between gap-3"><dt className="text-slate-500">Vale de bienvenida</dt><dd className="font-semibold tabular-nums text-rose-600">−{bsFmt(descuentoVale)}</dd></div>
                  )}
                  {montoReserva > 0 && (
                    <div className="flex justify-between gap-3"><dt className="text-slate-500">Abono de la reserva</dt><dd className="font-semibold tabular-nums text-rose-600">−{bsFmt(montoReserva)}</dd></div>
                  )}
                </dl>

                <div className="rounded-xl bg-[#011446] px-4 py-3.5 text-white">
                  <p className="text-xs font-semibold uppercase tracking-[0.12em] text-white/60">Total a cobrar</p>
                  {totalEnDolares !== null ? (
                    <>
                      <p className="mt-1 text-[28px] font-extrabold leading-none tracking-tight">{usdFmt(totalEnDolares)}</p>
                      <p className="mt-1.5 text-xs text-white/60">{bsFmt(totalACobrar)} · Bs {Number(dolar.cobro).toFixed(2)} por dólar</p>
                    </>
                  ) : (
                    <p className="mt-1 text-[28px] font-extrabold leading-none tracking-tight">{bsFmt(totalACobrar)}</p>
                  )}
                  <p className="mt-1.5 text-xs text-white/60">
                    {METODOS_PAGO.find((m) => m.value === data.metodo_pago)?.label}{data.moneda === 'USD' ? ' en dólares' : ''}
                  </p>
                </div>

                {valeMonto > 0 && (
                  <Field label="Vale de bienvenida (opcional)" error={[].concat(errores.vale_codigo ?? [])[0]}
                    hint={`El código que el cliente ve en «Mi cuenta» (AB-…). Descuenta ${bsFmt(valeMonto)} de un celular, iPad o MacBook, una vez por persona, y se anota el regalo: funda y vidrio templado. Anota también el teléfono del cliente.`}>
                    <Input value={data.vale_codigo} maxLength={20} placeholder="AB-XXXXXX" autoComplete="off"
                      onChange={(e) => setData('vale_codigo', e.target.value.toUpperCase())} />
                    {data.vale_codigo.trim() && items.length > 0 && !items.some(calificaVale) && (
                      <p className="mt-1 text-xs text-amber-700">El vale es para un celular, un iPad o una MacBook: agrega uno a la venta.</p>
                    )}
                  </Field>
                )}

                <Field label="Notas (opcional)">
                  <SimpleEditor minHeight={110} placeholder="Ej.: se entregó con cargador y funda, o las condiciones de garantía"
                    value={data.notas_adicionales} onChange={(html) => setData('notas_adicionales', html)} />
                </Field>

                <OrigenVenta data={data} setData={setData} errores={errores} opciones={opcionesOrigen} />

                {mensajesErrores.length > 0 && (
                  <div className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">
                    <p className="mb-1 font-semibold">Revisa estos datos:</p>
                    <ul className="list-disc space-y-1 pl-5">
                      {mensajesErrores.map((mensaje, index) => <li key={index}>{mensaje}</li>)}
                    </ul>
                  </div>
                )}

                <button type="button" onClick={registrarVenta} disabled={enviando}
                  className={buttonCls('primary', 'h-12 w-full text-[15px]')}>
                  {enviando ? 'Registrando…' : 'Registrar venta'}
                </button>
                <p className="text-center text-xs text-slate-400">Se descuenta del inventario y se abre la nota.</p>
              </div>
            </section>
          </aside>
        </div>
      </div>

      {modalUnidad && productoActual && (
        <ModalUnidadProveedor tipo={productoSeleccionado.tipo} producto={productoActual}
          onClose={() => setModalUnidad(false)}
          onGuardar={(unidad) => { setModalUnidad(false); agregarItem(unidad); }} />
      )}

      {modalPermuta && (
        <ModalPermutaComponent
          key={`${modalPermuta.tipo}-${modalPermuta.indice ?? 'nuevo'}`}
          tipo={modalPermuta.tipo}
          inicial={modalPermuta.indice === null ? null : permutas[modalPermuta.indice]}
          procedencia={modalPermuta.procedencia}
          errores={modalPermuta.indice === null ? {} : erroresDePermuta(modalPermuta.indice)}
          marcas={formularioPermuta.marcas}
          sugerencias={formularioPermuta.sugerencias?.[modalPermuta.tipo]}
          revisarCodigo={prefijo === 'admin'}
          onClose={() => setModalPermuta(null)}
          onGuardar={guardarPermuta}
        />
      )}
    </Layout>
  );
}
