<?php

namespace App\Support\Pagos;

use App\Models\Pedido;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * El QR de cobro de un pedido, de principio a fin.
 *
 *  - Un pedido tiene un solo QR: recargar la página muestra el mismo.
 *  - Lo único que confirma un pago es preguntarle al banco, y por el monto exacto del pedido. Preguntan la página de
 *    pago, el aviso del banco y una revisión cada minuto (el cliente puede haber cerrado la página).
 *  - Un pedido vencido no se libera hasta que el banco diga que no se pagó y su QR quede anulado.
 *
 * El id del QR vive en `cobro_id` y no en `pago_referencia`: esa la escribe el cliente, y podría poner la de otro QR ya pagado.
 */
class CobroQr
{
    /** La imagen del QR para pagar este pedido, o null si no corresponde o el banco no lo dio. */
    public static function imagen(Pedido $pedido): ?string
    {
        try {
            // Con turno: dos pestañas abiertas a la vez pedirían dos QR, y se podrían pagar los dos
            return Cache::lock("qr.generar.{$pedido->id}", 60)->block(5, function () use ($pedido) {
                $pedido->refresh();

                if (! $pedido->esperaPago()) {
                    return null;
                }
                if ($pedido->cobro_estado === CobroDetectado::PENDIENTE) {
                    return $pedido->cobro_qr;
                }
                if (! BancoEconomico::disponible()) {
                    return null;
                }

                $qr = BancoEconomico::generar(
                    'AB' . Str::upper((string) Str::ulid()),
                    round((float) $pedido->total, 2),
                    "Apple Boss pedido {$pedido->codigo}",
                    // El banco vence por día, no por hora: se le da un día de más y al vencer el pedido lo anulamos nosotros
                    $pedido->expira_en->copy()->addDay()->toDateString(),
                );
                $pedido->forceFill(['cobro_id' => $qr['qr_id'], 'cobro_qr' => $qr['imagen'], 'cobro_estado' => CobroDetectado::PENDIENTE])->save();

                return $qr['imagen'];
            });
        } catch (\Throwable $e) {
            Log::warning("No se pudo generar el QR del pedido {$pedido->codigo}: {$e->getMessage()}");

            return null;
        }
    }

    /** Le pregunta al banco por el QR del pedido y aplica lo que responda. Si el banco falla, lanza la excepción y nada cambia. */
    public static function revisar(Pedido $pedido): Pedido
    {
        if ($pedido->cobro_estado !== CobroDetectado::PENDIENTE || ! BancoEconomico::configurado()) {
            return $pedido;
        }

        // Una consulta a la vez por pedido: la página pregunta cada 5 segundos y el banco puede tardar más
        $turno = Cache::lock("qr.revisar.{$pedido->id}", 60);
        if (! $turno->get()) {
            return $pedido;
        }

        try {
            $pedido->refresh();
            if ($pedido->cobro_estado !== CobroDetectado::PENDIENTE) {
                return $pedido;
            }

            $banco = BancoEconomico::estado($pedido->cobro_id);

            if ($banco['estado'] === BancoEconomico::PAGADO) {
                $monto  = round((float) ($banco['pago']['amount'] ?? 0), 2);
                $moneda = strtoupper((string) ($banco['pago']['currency'] ?? 'BOB'));

                return CobroDetectado::aplicar($pedido, $pedido->cobro_id, $monto, $moneda,
                    $moneda === 'BOB' && $monto === round((float) $pedido->total, 2) ? null : 'no coincide con el total del pedido', $banco['pago'], MetodosDePago::QR_BANECO);
            }

            if ($banco['estado'] !== BancoEconomico::ANULADO) {
                if ($pedido->esperaPago()) {
                    return $pedido;
                }
                // Pasados tres días el QR ya venció en el banco: no hace falta anularlo
                if ($pedido->created_at->gt(now()->subDays(3))) {
                    BancoEconomico::anular($pedido->cobro_id);
                }
            }

            $pedido->forceFill(['cobro_estado' => CobroDetectado::ANULADO, 'cobro_qr' => null])->save();

            return $pedido;
        } finally {
            $turno->release();
        }
    }

    /** La revisión de cada minuto. Devuelve cuántos QR quedaron cerrados. */
    public static function revisarPendientes(): int
    {
        $cerrados = 0;

        foreach (Pedido::where('cobro_estado', CobroDetectado::PENDIENTE)->orderBy('id')->get() as $pedido) {
            try {
                $cerrados += self::revisar($pedido)->cobro_estado === CobroDetectado::PENDIENTE ? 0 : 1;
            } catch (ConnectionException $e) {
                Log::warning("El Banco Económico no responde: {$e->getMessage()}");
                break; // con los demás pasaría lo mismo; se reintenta en un minuto
            } catch (\Throwable $e) {
                Log::warning("No se pudo revisar el QR del pedido {$pedido->codigo}: {$e->getMessage()}");
            }
        }

        return $cerrados;
    }
}
