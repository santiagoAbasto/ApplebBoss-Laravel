<?php

namespace App\Support\Checkout;

use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Support\Pagos\CobroDetectado;
use App\Support\Pagos\MetodosDePago;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Qué unidades están apartadas por un pedido en curso.
 *
 * Mientras un pedido no se pague (o no se cancele), su equipo no se le puede vender a otra
 * persona: así nadie compra algo que ya está comprometido.
 */
class StockDePedidos
{
    /** IDs de un tipo que están retenidos por pedidos vivos (opcionalmente ignorando un pedido). */
    public static function retenidos(string $tipo, ?int $exceptoPedido = null): array
    {
        return PedidoItem::query()
            ->where('tipo', $tipo)
            ->whereHas('pedido', function ($q) use ($exceptoPedido) {
                $q->whereIn('estado', Pedido::RETIENEN_STOCK);
                if ($exceptoPedido) {
                    $q->where('id', '!=', $exceptoPedido);
                }
            })
            ->pluck('producto_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /** ¿Esta unidad puntual está apartada por otro pedido? */
    public static function estaRetenido(string $tipo, int $productoId, ?int $exceptoPedido = null): bool
    {
        return PedidoItem::query()
            ->where('tipo', $tipo)
            ->where('producto_id', $productoId)
            ->whereHas('pedido', function ($q) use ($exceptoPedido) {
                $q->whereIn('estado', Pedido::RETIENEN_STOCK);
                if ($exceptoPedido) {
                    $q->where('id', '!=', $exceptoPedido);
                }
            })
            ->exists();
    }

    /**
     * Para vender o reservar en la tienda: si un cliente de la web lo está pagando, no se puede hasta cerrar ese pedido.
     * Se llama con la fila del equipo bloqueada (lockForUpdate), igual que al crear un pedido: gana el primero.
     */
    public static function exigirLibre(string $tipo, int $productoId, string $campo): void
    {
        // Un accesorio se repone con otro igual: no traba la venta
        $pedido = $tipo === 'producto_general' ? null : Pedido::whereIn('estado', Pedido::RETIENEN_STOCK)
            ->whereHas('items', fn ($q) => $q->where('tipo', $tipo)->where('producto_id', $productoId))
            ->first();

        if ($pedido) {
            throw ValidationException::withMessages([
                $campo => "Este equipo está apartado por el pedido web {$pedido->codigo}. Si lo vas a entregar en la tienda, primero confirma o cancela ese pedido en Pedidos.",
            ]);
        }
    }

    /**
     * Libera los pedidos que vencieron sin pago y devuelve cuántos liberó. No toca uno con el pago reportado (el
     * cliente dice que ya pagó: lo decide el equipo con el comprobante) ni uno que se paga en efectivo al retirarlo.
     * Uno con QR del banco espera a que CobroQr confirme que no se pagó y lo anule: si no, se vendería dos veces.
     */
    public static function liberarVencidos(): int
    {
        $vencidos = Pedido::where('estado', Pedido::PENDIENTE_PAGO)
            ->where(fn ($q) => $q->whereNull('metodo_pago')->orWhere('metodo_pago', '!=', MetodosDePago::EFECTIVO_TIENDA))
            ->where(fn ($q) => $q->whereNull('cobro_estado')->orWhere('cobro_estado', '!=', CobroDetectado::PENDIENTE))
            ->whereNotNull('expira_en')
            ->where('expira_en', '<', now())
            // Un envío por Binance del último minuto tarda en verse: se le dan cinco antes de soltar el equipo
            ->where(fn ($q) => $q->whereNull('cotizado_en')->orWhere('expira_en', '<', now()->subMinutes(5)))
            ->pluck('id');

        $liberados = 0;

        foreach ($vencidos as $id) {
            $pedido = DB::transaction(function () use ($id) {
                // Con turno: desde que se armó la lista pudo entrar el pago o el comprobante
                $pedido = Pedido::whereKey($id)->lockForUpdate()->first();
                if ($pedido?->estado !== Pedido::PENDIENTE_PAGO || $pedido->cobro_estado === CobroDetectado::PENDIENTE) {
                    return null;
                }

                $pedido->update(['estado' => Pedido::CANCELADO]);
                $pedido->registrarEvento(
                    'Pedido cancelado por falta de pago',
                    'Se venció el tiempo para pagar y el equipo volvió a estar disponible.',
                );

                return $pedido;
            });

            if ($pedido) {
                // El equipo volvió a la tienda: se le recuerda a la persona que puede retomarlo
                \App\Support\Carritos\Recuperacion::desdePedidoVencido($pedido->loadMissing('items'));
                $liberados++;
            }
        }

        return $liberados;
    }
}
