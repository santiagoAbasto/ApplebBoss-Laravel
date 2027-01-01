<?php

namespace App\Support\Pagos;

use App\Models\Pedido;
use App\Support\Checkout\ConfirmadorDePago;
use App\Support\Checkout\StockDePedidos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Entró un pago que se detectó solo (QR del banco o USDT por Binance): confirma el pedido, o lo deja a la vista del
 * equipo si algo no cuadra. El dinero ya está en la cuenta, así que nunca se descarta en silencio.
 */
class CobroDetectado
{
    /** Valores de `cobro_estado`. */
    public const PENDIENTE = 'pendiente'; // QR abierto: todavía se puede pagar
    public const PAGADO    = 'pagado';
    public const ANULADO   = 'anulado';
    public const REVISAR   = 'revisar';   // entró plata que no se pudo aplicar sola: lo resuelve una persona

    /** @param ?string $problema por qué no se puede confirmar solo, si quien lo detectó ya lo sabe */
    public static function aplicar(Pedido $pedido, ?string $id, float $monto, string $moneda, ?string $problema, array $datos, string $metodo): Pedido
    {
        return DB::transaction(function () use ($pedido, $id, $monto, $moneda, $problema, $datos, $metodo) {
            Pedido::whereKey($pedido->id)->lockForUpdate()->first();
            $pedido->refresh();
            // Los equipos también con turno: la tienda puede estar vendiendo uno en este mismo momento
            $pedido->items->each(fn ($i) => $i->inventario()?->newQuery()->whereKey($i->producto_id)->lockForUpdate()->first());

            // Pagó tarde, pero su equipo sigue en la tienda: la compra vale. Uno cancelado a mano no se revive (no guarda su vencimiento)
            // Tampoco si su vale de bienvenida ya se usó en otro pedido: serían dos descuentos con un solo vale
            $revive = ! $problema && $pedido->estado === Pedido::CANCELADO && $pedido->expira_en && self::equiposLibres($pedido)
                && \App\Support\ValeBienvenida::sigueEn($pedido);

            $problema = match (true) {
                $pedido->pagoConfirmado()                          => 'el pedido ya figuraba pagado: puede ser un pago doble',
                $pedido->estado === Pedido::CANCELADO && ! $revive => 'el pedido ya estaba cancelado. Devuélvele el dinero o acuerda la venta con el cliente',
                ! $problema && ! $pedido->equiposSinVender()       => 'su equipo ya se vendió. Devuélvele el dinero o acuerda otro equipo con el cliente',
                default                                            => $problema,
            };

            $pedido->forceFill([
                'cobro_id'     => $id,
                'cobro_estado' => $problema ? self::REVISAR : self::PAGADO,
                'cobro_qr'     => null,
                'cobro_datos'  => $datos,
            ]);
            if ($revive) {
                $pedido->estado = Pedido::PENDIENTE_PAGO;
            }
            $pedido->saveQuietly(); // sin correo: el que vale es el de «pago confirmado»

            if (! $problema) {
                return ConfirmadorDePago::confirmar($pedido, $id, null, $metodo);
            }

            Log::error("Pago por revisar en el pedido {$pedido->codigo}: {$problema}.");
            $pedido->registrarEvento('Pago para revisar', "Entraron {$moneda} " . number_format($monto, 2, ',', '.') . ", pero {$problema}.", publico: false);

            // Que no venza mientras se revisa: la plata ya entró
            if ($pedido->estado === Pedido::PENDIENTE_PAGO) {
                $pedido->update(['estado' => Pedido::PAGO_EN_REVISION]);
            }

            return $pedido;
        });
    }

    private static function equiposLibres(Pedido $pedido): bool
    {
        return $pedido->equiposSinVender()
            && $pedido->items->every(fn ($i) => ! StockDePedidos::estaRetenido($i->tipo, (int) $i->producto_id, $pedido->id));
    }
}
