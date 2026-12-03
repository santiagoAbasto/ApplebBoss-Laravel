-- ============================================================================================================
-- Costos, precios y ganancia registrada — SOLO LECTURA (PostgreSQL; .pgsql porque *.sql está ignorado para que no se suba ningún dump)
-- ------------------------------------------------------------------------------------------------------------
-- NO se corre contra producción sin el sí del dueño. Pensada para una copia restaurada o la base local:
--   psql "<conexión a la COPIA>" -v ON_ERROR_STOP=1 -f database/consultas/costos_y_margenes_solo_lectura.pgsql
-- Todo va dentro de una transacción READ ONLY que termina en ROLLBACK: aunque alguien le agregue un UPDATE,
-- Postgres lo rechaza. Sin datos de clientes: ni nombre, ni teléfono, ni correo, ni tarjeta, ni IMEI ni serie.
--
-- Qué significa cada campo (leído del código, VentaController y Concerns/ProductoDeProveedor):
--   precio_costo      (inventario) Costo de la unidad en Bs. En productos propios es lo cargado. En los de
--                     proveedor (es_proveedor = true, consignación) la columna NO es el costo: el modelo lo calcula
--                     al vuelo como costo_usd × dólar paralelo del día; por eso esta consulta muestra costo_usd.
--   costo_usd         (inventario) Costo del proveedor en USD (solo consignación). El precio de venta de esos
--                     productos también se calcula: (costo_usd + margen_usd) × paralelo.
--   precio_invertido  (venta e ítem) El costo congelado al vender: Σ precio_costo × cantidad de cada ítem, con el
--                     paralelo de ese momento en los de proveedor. Es el «capital» de la venta.
--   ganancia_neta     (venta) subtotal − descuento de la nota − valor de la permuta (si entra un equipo)
--                     − precio_invertido. El descuento por ítem ya viene restado en el subtotal.
--                     NO descuenta comisiones del cobro (QR, tarjeta) ni el envío: hasta el 03-12-2026 la nota no
--                     tenía dónde guardarlos. Desde esta rama existen comision_cobro y costo_envio (opcionales);
--                     la columna utilidad_despues_de_cobro de abajo los resta cuando están cargados.
-- ============================================================================================================

BEGIN TRANSACTION READ ONLY;

-- 1) Inventario: id, categoría, fecha de ingreso, estado (stock), costo y precio
SELECT i.tipo, i.producto_id, COALESCE(p.categoria, i.tipo) AS categoria, CAST(i.created_at AS DATE) AS fecha_ingreso,
       i.estado, i.condicion, i.es_proveedor,
       CASE WHEN i.es_proveedor THEN NULL ELSE i.precio_costo END AS precio_costo_bs,
       i.costo_usd, i.margen_usd,
       CASE WHEN i.es_proveedor THEN NULL ELSE i.precio_venta END AS precio_venta_bs,
       p.precio_promocional, CASE WHEN p.publicado THEN 1 ELSE 0 END AS publicado
FROM (
    SELECT 'celular' AS tipo, id AS producto_id, created_at, estado, condicion, es_proveedor, precio_costo, costo_usd, margen_usd, precio_venta FROM celulares
    UNION ALL SELECT 'computadora', id, created_at, estado, condicion, es_proveedor, precio_costo, costo_usd, margen_usd, precio_venta FROM computadoras
    UNION ALL SELECT 'producto_apple', id, created_at, estado, condicion, es_proveedor, precio_costo, costo_usd, margen_usd, precio_venta FROM productos_apple
    UNION ALL SELECT 'producto_general', id, created_at, estado, condicion, es_proveedor, precio_costo, costo_usd, margen_usd, precio_venta FROM productos_generales
) i
LEFT JOIN catalogo_publicaciones p ON p.producto_tipo = i.tipo AND p.producto_id = i.producto_id
ORDER BY i.tipo, i.producto_id;

-- 2) Stock disponible por categoría (los accesorios son una fila por unidad)
SELECT i.tipo, COALESCE(p.categoria, i.tipo) AS categoria, COUNT(*) AS unidades_disponibles,
       SUM(CASE WHEN i.es_proveedor THEN 0 ELSE COALESCE(i.precio_costo, 0) END) AS capital_propio_bs,
       SUM(CASE WHEN i.es_proveedor THEN 1 ELSE 0 END) AS unidades_de_proveedor
FROM (
    SELECT 'celular' AS tipo, id AS producto_id, estado, es_proveedor, precio_costo FROM celulares
    UNION ALL SELECT 'computadora', id, estado, es_proveedor, precio_costo FROM computadoras
    UNION ALL SELECT 'producto_apple', id, estado, es_proveedor, precio_costo FROM productos_apple
    UNION ALL SELECT 'producto_general', id, estado, es_proveedor, precio_costo FROM productos_generales
) i
LEFT JOIN catalogo_publicaciones p ON p.producto_tipo = i.tipo AND p.producto_id = i.producto_id
WHERE i.estado = 'disponible'
GROUP BY i.tipo, COALESCE(p.categoria, i.tipo)
ORDER BY i.tipo, categoria;

-- 3) Ventas por ítem: precio, descuento, costo congelado y la ganancia registrada de la nota.
--    Cambia las fechas antes de correrla.
SELECT v.id AS venta_id, v.codigo_nota, CAST(v.fecha AS DATE) AS fecha, it.tipo, it.producto_id, it.categoria,
       it.cantidad, it.precio_venta AS precio_venta_item, it.descuento AS descuento_item, it.subtotal AS subtotal_item,
       it.precio_invertido AS costo_item,
       v.descuento AS descuento_nota, v.valor_permuta, v.precio_invertido AS costo_nota, v.ganancia_neta,
       v.comision_cobro, v.costo_envio,
       v.ganancia_neta - COALESCE(v.comision_cobro, 0) - COALESCE(v.costo_envio, 0) AS utilidad_despues_de_cobro,
       v.origen, v.canal_cierre, CASE WHEN v.pedido_id IS NULL THEN 0 ELSE 1 END AS vino_de_pedido_web
FROM ventas v
JOIN ventas_items it ON it.venta_id = v.id
WHERE v.fecha >= '2026-11-01' AND v.fecha < '2027-01-01'
ORDER BY v.fecha, v.id, it.id;

-- 4) Resumen por categoría del mismo período
SELECT it.categoria, COUNT(DISTINCT v.id) AS notas, SUM(it.cantidad) AS unidades, SUM(it.subtotal) AS vendido_bs,
       SUM(it.precio_invertido) AS costo_bs, SUM(it.subtotal - it.precio_invertido) AS margen_bruto_items_bs
FROM ventas v
JOIN ventas_items it ON it.venta_id = v.id
WHERE v.fecha >= '2026-11-01' AND v.fecha < '2027-01-01'
GROUP BY it.categoria
ORDER BY vendido_bs DESC;

ROLLBACK;
