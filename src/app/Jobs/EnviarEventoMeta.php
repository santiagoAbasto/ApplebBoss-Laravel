<?php

namespace App\Jobs;

use App\Models\MetaEvento;
use App\Support\Meta\Conversiones;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Manda un evento a la API de conversiones de Meta.
 *
 * Tres seguros para que un Purchase no salga dos veces: event_id único en meta_eventos, el job es único mientras
 * está en cola o corriendo (ShouldBeUnique) y antes de enviar se mira si ya figura como enviado. Si Meta falla,
 * el job lanza la excepción y la cola lo reintenta con espera creciente; agotados los intentos queda «fallido».
 * Al registro va el código HTTP y el mensaje de Meta: nunca el token ni los datos del comprador.
 */
class EnviarEventoMeta implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    /** Segundos entre intentos: 1 min, 5 min, 15 min, 1 h. */
    public array $backoff = [60, 300, 900, 3600];

    public int $uniqueFor = 7200;

    public function __construct(public int $eventoId) {}

    public function uniqueId(): string
    {
        return 'meta-evento-' . $this->eventoId;
    }

    public function handle(): void
    {
        $evento = MetaEvento::with('pedido.items')->find($this->eventoId);

        if (! $evento || in_array($evento->estado, [MetaEvento::ENVIADO, MetaEvento::DESCARTADO], true)) {
            return;
        }

        $pedido = $evento->pedido;

        // Entre que se encoló y ahora el pedido se canceló (o se borró): ya no es una compra
        if (! $pedido || ! $pedido->pagoConfirmado()) {
            $evento->update(['estado' => MetaEvento::DESCARTADO, 'ultimo_error' => 'El pedido ya no tiene el pago confirmado.']);

            return;
        }

        if (! Conversiones::capiHabilitada()) {
            $evento->update(['estado' => MetaEvento::DESCARTADO, 'ultimo_error' => 'La API de conversiones está apagada (falta el píxel o el token).']);

            return;
        }

        $evento->increment('intentos');

        try {
            $respuesta = Conversiones::enviar(Conversiones::payloadCompra($pedido, $evento->event_id));
            $error = $respuesta->successful() ? null
                : 'HTTP ' . $respuesta->status() . ': ' . Str::limit((string) ($respuesta->json('error.message') ?? 'sin detalle'), 300);
        } catch (Throwable $e) {
            $error = Str::limit(class_basename($e) . ': ' . $e->getMessage(), 300);
        }

        if ($error === null) {
            $evento->update(['estado' => MetaEvento::ENVIADO, 'enviado_en' => now(), 'ultimo_error' => null]);

            return;
        }

        $evento->update(['estado' => MetaEvento::ERROR, 'ultimo_error' => $error]);
        Log::warning("Meta CAPI: no se pudo enviar {$evento->event_id} (intento {$evento->intentos}): {$error}");

        throw new RuntimeException("Meta CAPI: {$evento->event_id} no se envió. {$error}");
    }

    public function failed(Throwable $e): void
    {
        MetaEvento::whereKey($this->eventoId)->where('estado', '!=', MetaEvento::ENVIADO)->update(['estado' => MetaEvento::FALLIDO]);
    }
}
