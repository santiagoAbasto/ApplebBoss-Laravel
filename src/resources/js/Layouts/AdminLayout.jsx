import {
  CalendarCheck, ChartLine, CircleHelp, ClipboardCheck, Contact, FileDown, FileText, FileUp, Gift, Hammer, HandCoins, PartyPopper, House, Images, Laptop,
  Layers, LayoutDashboard, List, MailOpen, MapPin, Megaphone, Newspaper, Package, Receipt, Repeat, Search, Send, Settings,
  Plug, ShoppingCart, SlidersHorizontal, Smartphone, Star, Stethoscope, Store, Tablet, Tag, Truck, UserRound, Users, Wallet,
  Wrench,
} from 'lucide-react';
import IconoUsuarios from '@/Components/Admin/IconoUsuarios';
import PanelShell, { AB, DISPLAY_FONT, useEnMarcoPanel } from '@/Layouts/PanelShell';
import { Head } from '@inertiajs/react';

export { AB, DISPLAY_FONT };

// Lo de todos los días arriba; la tienda online y el marketing después, como bloque.
const NAV = [
  { key: 'inicio', items: [{ r: 'admin.dashboard', icon: LayoutDashboard, label: 'Resumen', exact: true, modulo: 'resumen' }] },
  { key: 'operacion', label: 'Ventas y operación', items: [
    { r: 'admin.ventas.index', icon: ShoppingCart, label: 'Ventas', modulo: 'ventas' },
    { r: 'admin.creditos.index', icon: HandCoins, label: 'Ventas a crédito', modulo: 'creditos' },
    { r: 'admin.pedidos.index', icon: Truck, label: 'Pedidos de la tienda', modulo: 'pedidos' },
    { r: 'admin.cuentas-tienda.index', icon: UserRound, label: 'Usuarios de la tienda', modulo: 'pedidos' },
    { r: 'admin.vales.index', icon: Gift, label: 'Vales de bienvenida', modulo: 'pedidos' },
    { r: 'admin.carritos.index', icon: ShoppingCart, label: 'Carritos abandonados', modulo: 'carritos' },
    { r: 'admin.reservas.index', icon: CalendarCheck, label: 'Reservas', modulo: 'reservas' },
    { r: 'admin.servicios.index', icon: Hammer, label: 'Servicio técnico', modulo: 'servicios' },
    { r: 'admin.diagnosticos.index', icon: Stethoscope, label: 'Diagnósticos', modulo: 'diagnosticos' },
    { r: 'admin.cotizaciones.index', icon: Receipt, label: 'Cotizaciones', modulo: 'cotizaciones' },
    { r: 'admin.egresos.index', icon: Wallet, label: 'Egresos', modulo: 'egresos' },
    { r: 'admin.reportes.index', icon: ChartLine, label: 'Reportes', modulo: 'reportes' },
    { r: 'admin.clientes.index', icon: Users, label: 'Clientes', modulo: 'clientes' },
  ] },
  { key: 'inventario', label: 'Inventario', items: [
    { r: 'admin.celulares.index', icon: Smartphone, label: 'Celulares', modulo: 'inventario' },
    { r: 'admin.computadoras.index', icon: Laptop, label: 'Computadoras', modulo: 'inventario' },
    { r: 'admin.productos-apple.index', icon: Tablet, label: 'Productos Apple', modulo: 'inventario' },
    { r: 'admin.productos-generales.index', icon: Package, label: 'Productos generales', modulo: 'inventario' },
    { r: 'admin.proveedores.index', icon: FileUp, label: 'Listas de proveedor', modulo: 'inventario' },
    { r: 'admin.inventory-audits.index', icon: ClipboardCheck, label: 'Auditoría', modulo: 'auditoria' },
  ] },
  { key: 'tienda', label: 'Tienda online', items: [
    { r: 'admin.trafico.index', icon: ChartLine, label: 'Tráfico y visitas', modulo: 'trafico' },
    { r: 'admin.catalogo.index', icon: Store, label: 'Productos en la tienda', modulo: 'tienda' },
    { r: 'admin.modelos.index', icon: Images, label: 'Modelos y fotos', modulo: 'tienda' },
    { r: 'admin.categories.index', icon: Tag, label: 'Categorías', modulo: 'tienda' },
    { r: 'admin.collections.index', icon: Layers, label: 'Colecciones', modulo: 'tienda' },
    { r: 'admin.home-builder.index', icon: House, label: 'Portada', modulo: 'tienda' },
    { r: 'admin.menus.index', icon: List, label: 'Menú', modulo: 'tienda' },
    { r: 'admin.pages.index', icon: FileText, label: 'Páginas', modulo: 'tienda' },
    { r: 'admin.faqs.index', icon: CircleHelp, label: 'Preguntas frecuentes', modulo: 'tienda' },
    { r: 'admin.resenas.index', icon: Star, label: 'Reseñas', modulo: 'tienda' },
    { r: 'admin.services.index', icon: Wrench, label: 'Servicios', modulo: 'tienda' },
    { r: 'admin.locations.index', icon: MapPin, label: 'Ubicaciones', modulo: 'tienda' },
    { r: 'admin.novedades.index', icon: Newspaper, label: 'Novedades', modulo: 'tienda' },
    { r: 'admin.trade-in.index', icon: Repeat, label: 'Trade-In', aviso: 'trade_in', modulo: 'tienda' },
    { r: 'admin.solicitudes-servicio.index', icon: Wrench, label: 'Solicitudes de servicio', aviso: 'solicitud_servicio', modulo: 'tienda' },
    { r: 'admin.configuracion.tienda.edit', icon: Settings, label: 'Configuración', modulo: 'tienda' },
    { r: 'admin.configuracion.temas.index', icon: PartyPopper, label: 'Temas de temporada', modulo: 'tienda', tambien: ['admin.configuracion.navidad.*', 'admin.configuracion.aniversario.*'] },
  ] },
  { key: 'marketing', label: 'Marketing y Google', items: [
    { r: 'admin.promos-clientes.index', icon: Gift, label: 'Ofertas para clientes', modulo: 'marketing' },
    { r: 'admin.newsletter.campaigns.index', icon: Send, label: 'Campañas', modulo: 'marketing' },
    { r: 'admin.newsletter.subscribers.index', icon: Contact, label: 'Suscriptores', modulo: 'marketing' },
    { r: 'admin.newsletter.settings.edit', icon: MailOpen, label: 'Ajustes del newsletter', modulo: 'marketing' },
    { r: 'admin.seo.index', icon: Search, label: 'Google y redes sociales', modulo: 'marketing' },
    // Solo administradores: «*» es el permiso que tiene solo el rol admin
    { r: 'admin.meta-ads.index', icon: Megaphone, label: 'Meta Ads', modulo: '*' },
  ] },
  { key: 'datos', label: 'Exportar datos', items: [
    { r: 'admin.exportaciones.index', icon: FileDown, label: 'Exportaciones', modulo: 'exportar' },
    { r: 'admin.exportar.personalizado', icon: SlidersHorizontal, label: 'Exportador', modulo: 'exportar' },
  ] },
  { key: 'sistema', label: 'Sistema', items: [
    { r: 'admin.usuarios.index', icon: IconoUsuarios, label: 'Usuarios y roles', modulo: 'usuarios' },
    { r: 'admin.tecnicos.index', icon: Wrench, label: 'Técnicos registrados', modulo: 'tecnicos' },
    { r: 'admin.integraciones.index', icon: Plug, label: 'Integraciones API', modulo: 'integraciones' },
  ] },
];

// Dentro del armazón fijo (app.jsx) la pantalla solo aporta su título; sin él, arma el armazón como antes
export default function AdminLayout({ children, title }) {
  const titulo = title ? `${title} | Apple Boss` : 'Panel de Administración | Apple Boss';
  if (useEnMarcoPanel()) return <><Head title={titulo} />{children}</>;
  return <MarcoAdmin headTitle={titulo}>{children}</MarcoAdmin>;
}

export function MarcoAdmin({ children, headTitle = null }) {
  return (
    <PanelShell
      nav={NAV}
      homeRoute="admin.dashboard"
      migaPorDefecto="Panel de administración"
      filtrarPorPermisos
      headTitle={headTitle}
    >
      {children}
    </PanelShell>
  );
}
