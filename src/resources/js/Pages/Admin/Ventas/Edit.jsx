import AdminLayout from '@/Layouts/AdminLayout';
import VentaEditForm from '@/Components/VentaEditForm';

export default function Edit({ venta, productosGenerales = [], inventarioEdicion = {}, opcionesOrigen = {} }) {
  return (
    <AdminLayout title="Editar venta">
      <VentaEditForm venta={venta} productosGenerales={productosGenerales} inventarioEdicion={inventarioEdicion} opcionesOrigen={opcionesOrigen} routePrefix="admin" />
    </AdminLayout>
  );
}
