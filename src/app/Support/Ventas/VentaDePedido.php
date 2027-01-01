<?php

namespace App\Support\Ventas;

use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\SystemNotification;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaItem;
use App\Services\GeneradorCodigos;
use App\Support\Pagos\MetodosDePago;
use App\Support\Pagos\TipoDeCambio;
use App\Support\ValeBienvenida;

/**
 * La nota de venta de un pedido web: se crea sola al confirmarse el pago, para que esa venta figure en Ventas y en los
 * reportes igual que una del local. Es una por pedido (ventas.pedido_id es único).
 *
 * El recargo por factura no entra en la venta: es impuesto, no ingreso. Queda escrito en la nota, con los datos para emitirla.
 *
 * No manda la boleta ni toca la ficha de Clientes: al comprador ya le escribe el pedido, y sus datos los tecleó él.
 */
final class VentaDePedido
{
    private const PAGO = [
        MetodosDePago::BINANCE_PAY => 'Binance Pay', MetodosDePago::QR_BANECO => 'QR del Banco Económico', MetodosDePago::LIBELULA => 'Libélula',
        MetodosDePago::TRANSFERENCIA => 'transferencia', MetodosDePago::EFECTIVO_TIENDA => 'efectivo en la tienda',
    ];

    /** Se llama con el pedido bloqueado (ConfirmadorDePago). `$userId`: quien confirmó el pago, o null si se confirmó solo. */
    public static function registrar(Pedido $pedido, ?int $userId = null): void
    {
        if ($pedido->venta()->exists()) {
            return;
        }

        $lineas = $pedido->items->map(function (PedidoItem $item) {
            $producto = $item->inventario();

            return [
                'tipo'             => $item->tipo,
                'producto_id'      => $item->producto_id,
                'cantidad'         => $item->cantidad,
                'precio_venta'     => $item->precio_unitario,
                'precio_invertido' => (float) ($producto?->precio_costo ?? 0) * $item->cantidad,
                'descuento'        => 0,
                'subtotal'         => $item->subtotal,
            ] + ($producto ? VentaItem::snapshot($item->tipo, $producto) : ['nombre_producto' => $item->nombre]);
        });

        // El vale de bienvenida baja lo cobrado en el mismo equipo que en el pedido: los reportes no cuentan esos Bs como ingreso
        $vale = (float) $pedido->vale_descuento;
        if ($vale > 0 && ($donde = ValeBienvenida::descuentoEn($pedido->items->map(fn ($i) => ['tipo' => $i->tipo, 'nombre' => $i->nombre, 'precio' => (float) $i->subtotal])->all(), $vale))) {
            $lineas = $lineas->map(fn ($l, $i) => $i === $donde[0] ? ['descuento' => $donde[1], 'subtotal' => $l['subtotal'] - $donde[1]] + $l : $l);
        }

        $total     = round((float) $lineas->sum('subtotal'), 2);
        $costo     = round((float) $lineas->sum('precio_invertido'), 2);
        $enDolares = $pedido->metodo_pago === MetodosDePago::BINANCE_PAY && $pedido->pago_monto_usdt > 0;
        // En USDT vale la tasa a la que se le cobró, no la de ahora
        $tasa      = $enDolares ? (float) $pedido->total / (float) $pedido->pago_monto_usdt : TipoDeCambio::bobPorDolar();
        $deMeta    = $pedido->vinoDeMeta();
        $pago      = self::PAGO[$pedido->metodo_pago] ?? $pedido->metodo_pago;
        $factura   = blank($pedido->documento) ? '' : strip_tags(' · Factura por Bs ' . number_format((float) $pedido->total, 2) . " a nombre de {$pedido->razon_social}, CI/NIT {$pedido->documento}")
            . ($pedido->recargoFactura() > 0 ? ' (incluye Bs ' . number_format($pedido->recargoFactura(), 2) . ' de IVA e IT)' : '');

        $venta = GeneradorCodigos::crearVentaConCodigo(fn (string $codigo) => tap((new Venta)->forceFill([
            'codigo_nota'       => $codigo,
            'pedido_id'         => $pedido->id,
            'nombre_cliente'    => $pedido->nombre_cliente,
            'telefono_cliente'  => $pedido->telefono_cliente,
            'correo_cliente'    => $pedido->email_cliente,
            'tipo_venta'        => 'producto',
            'es_permuta'        => false,
            'precio_invertido'  => $costo,
            'precio_venta'      => $total,
            'descuento'         => 0,
            'subtotal'          => $total,
            'ganancia_neta'     => $total - $costo,
            'valor_permuta'     => 0,
            // La tabla solo admite efectivo, qr o tarjeta: el medio exacto queda en la nota
            'metodo_pago'       => $pedido->metodo_pago === MetodosDePago::EFECTIVO_TIENDA ? 'efectivo' : 'qr',
            'moneda'            => $enDolares ? 'USD' : 'BOB',
            'tipo_cambio'       => $tasa > 0 ? round($tasa, 4) : null,
            'notas_adicionales' => "Pedido web {$pedido->codigo}" . ($pago ? " · Pagado con {$pago}" : '') . $factura
                . ($vale > 0 ? ' · Vale de bienvenida ' . ValeBienvenida::codigoDelPedido($pedido) . ': −Bs ' . number_format($vale, 2) . ' · Regalo: ' . ValeBienvenida::REGALO : ''),
            'origen'            => $deMeta ? 'meta' : 'web',
            'anuncio'           => $deMeta ? $pedido->utm_content : null,
            'canal_cierre'      => 'web',
            'ciudad'            => $pedido->envio_ciudad,
            // La nota exige un usuario: si el pago se confirmó solo, va a nombre del primer administrador
            'user_id'           => $userId ?? User::where('rol', 'admin')->orderBy('id')->value('id'),
            'fecha'             => now('America/La_Paz'),
        ]))->save());

        $venta->items()->createMany($lineas->all());

        SystemNotification::create([
            'type'    => 'sale',
            'title'   => 'Nueva venta en la web',
            'message' => "{$pedido->nombre_cliente} compró por Bs " . number_format($total, 2) . " ({$venta->codigo_nota}, pedido {$pedido->codigo})" . ($factura ? '. Pidió factura' : ''),
            'sale_id' => $venta->id,
        ]);
    }
}
