<?php

namespace App\Support\Pagos;

use App\Models\Pedido;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Detecta los USDT que un cliente envía al Binance ID de la tienda, sin esperar a que suba la captura.
 *
 * Binance no informa la nota del envío, así que el pago se reconoce por su monto exacto (ver BinancePay::cotizar) y su
 * hora: después de que se fijó ese monto y hasta dos horas después de vencer. Lo que llega más tarde, o con otro monto,
 * lo decide una persona: a ese mismo Binance ID también le pagan ventas que no son de la web.
 */
class CobroBinance
{
    /** Cuántos días para atrás se buscan pagos. */
    public const DIAS = 3;

    private const HORAS_DE_GRACIA = 2;

    /** La revisión de cada minuto. Devuelve cuántos pagos se aplicaron. */
    public static function revisarPendientes(): int
    {
        $porOrden = self::revisarOrdenes();

        if (! BinancePay::puedeLeer()) {
            return $porOrden;
        }

        // También los ya pagados y los cancelados: si dos pedidos tuvieran el mismo monto, el pago no se le da a ninguno
        $pedidos   = Pedido::where('cotizado_en', '>', now()->subDays(self::DIAS))->get();
        $sinCobrar = $pedidos->filter(fn (Pedido $p) => ! $p->cobro_id && ! $p->pagoConfirmado());

        if ($sinCobrar->isEmpty()) {
            return $porOrden;
        }

        try {
            $pagos = BinancePay::recibidos($sinCobrar->min('cotizado_en'));
        } catch (\Throwable $e) {
            Log::warning($e->getMessage()); // se reintenta en un minuto; la página vuelve a pedir la captura

            return $porOrden;
        }

        $yaUsados  = Pedido::whereIn('cobro_id', array_column($pagos, 'transactionId'))->pluck('cobro_id')->all();
        $aplicados = $porOrden;

        foreach ($pagos as $pago) {
            if (in_array($pago['transactionId'], $yaUsados, true)) {
                continue;
            }

            $monto = round((float) $pago['amount'], 2);
            $suyos = $pedidos->filter(fn (Pedido $p) => self::diferencia($p, $monto) === 0.0
                && $p->cotizado_en->getTimestampMs() <= (int) $pago['transactionTime']);
            $pedido = $suyos->count() === 1 ? $suyos->first() : null;

            try {
                if (! $pedido || $pedido->cobro_id) {
                    self::avisarSinDueno($pago, $monto, $sinCobrar);
                } elseif ($pedido->pagoConfirmado()) {
                    // El equipo ya lo confirmó a mano con la captura: se anota cuál fue, para que no pague otro pedido
                    $pedido->forceFill(['cobro_id' => $pago['transactionId'], 'cobro_datos' => $pago])->saveQuietly();
                } else {
                    $limite = $pedido->expira_en?->copy()->addHours(self::HORAS_DE_GRACIA);
                    $tarde  = $limite && (int) $pago['transactionTime'] > $limite->getTimestampMs();
                    CobroDetectado::aplicar($pedido, $pago['transactionId'], $monto, $pago['currency'],
                        $tarde ? 'llegó mucho después de vencer el pedido. Confirma con el cliente que es suyo' : null, $pago, MetodosDePago::BINANCE_PAY);
                    $aplicados++;
                }
            } catch (\Throwable $e) {
                Log::error("No se pudo aplicar el pago {$pago['transactionId']} de Binance: {$e->getMessage()}"); // los demás siguen
            }
        }

        return $aplicados;
    }

    /** Los pedidos con QR de comercio: si el aviso de Binance se perdió, igual se le pregunta por la orden. */
    private static function revisarOrdenes(): int
    {
        return Pedido::whereNotNull('cobro_datos')->whereNull('pago_confirmado_en')->where('cotizado_en', '>', now()->subDay())->get()
            // La orden vence con el pedido: pasados unos minutos ya no puede haber entrado nada
            ->filter(fn (Pedido $p) => isset($p->cobro_datos['orden']) && $p->expira_en?->gt(now()->subMinutes(10)))
            ->filter(function (Pedido $p) {
                if ($orden = BinancePay::ordenPagada($p)) {
                    CobroDetectado::aplicar($p, $orden['transactionId'] ?? null, (float) $p->pago_monto_usdt, 'USDT', null, [], MetodosDePago::BINANCE_PAY);
                }

                return $orden !== null;
            })
            ->count();
    }

    /** Entró plata que no es de ningún pedido: se avisa una vez, y si hay uno casi igual (un cliente que se equivocó en los centavos) se le marca. */
    private static function avisarSinDueno(array $pago, float $monto, Collection $sinCobrar): void
    {
        if (! Cache::add("binance.sin-dueno.{$pago['transactionId']}", true, now()->addDays(self::DIAS + 1))) {
            return;
        }

        $entraron  = number_format($monto, 2, ',', '.') . ' USDT';
        $parecidos = $sinCobrar->filter(fn (Pedido $p) => ! $p->cobro_id && self::diferencia($p, $monto) <= 1.0
            && $p->cotizado_en->getTimestampMs() <= (int) $pago['transactionTime']);

        foreach ($parecidos as $p) {
            $p->refresh();
            $p->forceFill(['cobro_estado' => CobroDetectado::REVISAR]
                + ($p->estado === Pedido::PENDIENTE_PAGO ? ['estado' => Pedido::PAGO_EN_REVISION] : []))->save();
            $p->registrarEvento('Pago para revisar', "Entraron {$entraron} y este pedido espera " . number_format((float) $p->pago_monto_usdt, 2, ',', '.')
                . '. Mira en Binance si lo envió este cliente antes de confirmar.', publico: false);
        }

        Log::warning("Entraron {$entraron} por Binance ({$pago['transactionId']}) que no son de ningún pedido de la web."
            . ($parecidos->isEmpty() ? '' : ' Parecidos: ' . $parecidos->pluck('codigo')->implode(', ') . '.'));
    }

    private static function diferencia(Pedido $pedido, float $monto): float
    {
        return round(abs((float) $pedido->pago_monto_usdt - $monto), 2);
    }
}
