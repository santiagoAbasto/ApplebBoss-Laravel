<?php

namespace App\Support\Meta;

use App\Jobs\EnviarEventoMeta;
use App\Models\ConfiguracionTienda;
use App\Models\MetaEvento;
use App\Models\Pedido;
use App\Models\PedidoItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * El píxel de Meta y la API de conversiones (CAPI).
 *
 * Reglas (IMPLEMENTACION-PIXEL-CAPI.md):
 *  - Apagado si falta el ID del píxel o el token: nada se carga ni se envía.
 *  - Purchase sale SOLO cuando el pedido pasa a «pagado», también si lo confirma el admin sin el comprador en la
 *    tienda: lo manda el servidor (no hay navegador que fingir). Nunca al crear el pedido ni con el pago en revisión.
 *  - Sin el consentimiento del comprador (aceptó las cookies de publicidad) no se manda nada.
 *  - Un solo Purchase por pedido: event_id «purchase-<id>» único en meta_eventos.
 */
class Conversiones
{
    /** Conjunto de datos «internacional»: su dueño no está confirmado. No se activa (ni por el panel ni por el .env). */
    public const DATASET_SIN_CONFIRMAR = '394383963440692';

    /** El ID del píxel: el pegado en Tienda online → Tráfico o, si no, el del .env. */
    public static function pixelId(): ?string
    {
        $id = rescue(fn () => ConfiguracionTienda::get('medicion_meta'), null, false) ?: config('meta.pixel_id');

        return filled($id) && (string) $id !== self::DATASET_SIN_CONFIRMAR ? (string) $id : null;
    }

    public static function capiHabilitada(): bool
    {
        return self::pixelId() !== null && filled(config('meta.capi_token'));
    }

    /** El ID del producto para Meta: el mismo en el feed, el píxel y la CAPI («celular-471»). */
    public static function idContenido(string $tipo, int|string $id): string
    {
        return $tipo . '-' . $id;
    }

    public static function eventIdCompra(Pedido $pedido): string
    {
        return 'purchase-' . $pedido->id;
    }

    /** El pedido acaba de pasar a pagado: se registra el Purchase (una vez) y se encola su envío. */
    public static function alConfirmarPago(Pedido $pedido): void
    {
        if ($pedido->estado !== Pedido::PAGADO || ! $pedido->meta_consentimiento || ! self::capiHabilitada()) {
            return;
        }

        try {
            $evento = MetaEvento::firstOrCreate(
                ['event_id' => self::eventIdCompra($pedido)],
                ['evento' => 'Purchase', 'pedido_id' => $pedido->id, 'estado' => MetaEvento::PENDIENTE],
            );
        } catch (UniqueConstraintViolationException) {
            return; // otro proceso lo registró al mismo tiempo: ese lo envía
        }

        if ($evento->wasRecentlyCreated) {
            EnviarEventoMeta::dispatch($evento->id)->afterCommit();
        }
    }

    /** El Purchase listo para la CAPI. Correo y teléfono van hasheados (SHA-256); nunca IMEI, serie ni dirección. */
    public static function payloadCompra(Pedido $pedido, string $eventId): array
    {
        $items = $pedido->items;

        $usuario = array_filter([
            'em'                => filled($pedido->email_cliente) ? [hash('sha256', mb_strtolower(trim($pedido->email_cliente)))] : null,
            'ph'                => ($tel = self::telefono($pedido->telefono_cliente)) ? [hash('sha256', $tel)] : null,
            'fbp'               => $pedido->meta_fbp,
            'fbc'               => $pedido->meta_fbc,
            'client_user_agent' => $pedido->meta_user_agent,
        ]);

        return [
            'event_name'       => 'Purchase',
            'event_time'       => ($pedido->pago_confirmado_en ?? now())->getTimestamp(),
            'event_id'         => $eventId,
            'action_source'    => 'website',
            'event_source_url' => url('/checkout'),
            'user_data'        => $usuario,
            'custom_data'      => [
                'currency'     => 'BOB',
                'value'        => round((float) $pedido->total, 2),
                'order_id'     => $pedido->codigo,
                'content_type' => 'product',
                'content_ids'  => $items->map(fn (PedidoItem $i) => self::idContenido($i->tipo, $i->producto_id))->values()->all(),
                'contents'     => $items->map(fn (PedidoItem $i) => [
                    'id'         => self::idContenido($i->tipo, $i->producto_id),
                    'quantity'   => (int) $i->cantidad,
                    'item_price' => round((float) $i->precio_unitario, 2),
                ])->values()->all(),
                'num_items'    => (int) $items->sum('cantidad'),
            ],
        ];
    }

    /** POST a /{pixel}/events. El token va en el cuerpo, no en la URL: así no queda en ningún log de direcciones. */
    public static function enviar(array $evento): Response
    {
        $cuerpo = ['data' => [$evento], 'access_token' => (string) config('meta.capi_token')];
        if (filled(config('meta.test_event_code'))) {
            $cuerpo['test_event_code'] = config('meta.test_event_code');
        }

        return Http::asJson()->timeout(15)
            ->post('https://graph.facebook.com/' . config('meta.graph_version') . '/' . self::pixelId() . '/events', $cuerpo);
    }

    /** Solo dígitos con el código de país (Meta lo pide así). Un celular boliviano de 8 dígitos lleva 591 adelante. */
    public static function telefono(?string $telefono): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $telefono);
        if ($d === '') {
            return null;
        }

        return strlen($d) === 8 ? '591' . $d : ltrim($d, '0');
    }
}
