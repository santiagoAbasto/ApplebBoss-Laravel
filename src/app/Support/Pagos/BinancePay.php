<?php

namespace App\Support\Pagos;

use App\Models\Pedido;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Binance Pay — cobro en cripto (USDT).
 *
 * Legal en Bolivia desde la Resolución 082/2024 del BCB.
 *
 * ── EL TIPO DE CAMBIO ──────────────────────────────────────────────────────
 * El precio está en bolivianos y Binance cobra en USDT. La conversión sale del dólar
 * PARALELO (ver App\Support\Pagos\TipoDeCambio), no del oficial del banco: con el
 * oficial se cobraría de menos en cada venta. Sin tipo de cambio, no se ofrece.
 *
 * ── LA CONFIRMACIÓN ────────────────────────────────────────────────────────
 * El webhook de Binance sí viene firmado, a diferencia del aviso de Libélula. Aun así se
 * trata igual: como un aviso, no como comprobante. Lo único que confirma un pedido es
 * preguntarle a Binance por el estado de la orden. Si mañana la verificación de la firma
 * tuviera un error sutil, nadie podría cobrarse un equipo gratis por eso.
 */
class BinancePay
{
    /** Marca que Binance rechazó al servidor por su ubicación (HTTP 451). */
    private const BLOQUEADO = 'binance.api_bloqueada';

    /** Marca que no se pudieron leer los pagos recibidos: mientras dure, no se le promete al cliente que se confirma solo. */
    private const SIN_LECTURA = 'binance.sin_lectura';

    /**
     * Se ofrece si hay tipo de cambio y alguna forma de cobrar: la API (automático) o el
     * Pay ID de la tienda (manual). Con el Pay ID nunca queda un cliente sin cómo pagar.
     */
    public static function disponible(): bool
    {
        return (bool) config('pagos.binance.habilitado')
            && (filled(config('pagos.binance.pay_id')) || self::automatico())
            && self::tasa() > 0;
    }

    /** ¿Se puede crear la orden y confirmarla sola? Hace falta la API y que Binance nos atienda. */
    public static function automatico(): bool
    {
        return filled(config('pagos.binance.api_key'))
            && filled(config('pagos.binance.api_secret'))
            && ! Cache::has(self::marcaDeBloqueo());
    }

    /** Una marca por salida y por llave: al configurar otro proxy u otra llave se vuelve a intentar. */
    private static function marcaDeBloqueo(): string
    {
        return self::BLOQUEADO . '.' . md5(config('pagos.binance.proxy') . '|' . config('pagos.binance.api_key'));
    }

    /** ¿Está cargada la llave de solo lectura con la que se miran los pagos recibidos? */
    public static function puedeLeer(): bool
    {
        return filled(config('pagos.binance.lectura_key')) && filled(config('pagos.binance.lectura_secret'));
    }

    /** ¿Se le puede decir al cliente que su pago se confirma solo? */
    public static function detecta(): bool
    {
        return self::puedeLeer() && ! Cache::has(self::SIN_LECTURA);
    }

    /**
     * Los pagos en USDT que llegaron a la cuenta desde esa fecha (GET /sapi/v1/pay/transactions, solo lectura).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recibidos(\Carbon\CarbonInterface $desde, ?\Carbon\CarbonInterface $hasta = null): array
    {
        $hasta ??= now();
        $consulta = http_build_query([
            'startTime' => $desde->getTimestampMs(), 'endTime' => $hasta->getTimestampMs(), 'limit' => 100, 'recvWindow' => 20000, 'timestamp' => now()->getTimestampMs(),
        ]);
        $firma = hash_hmac('sha256', $consulta, (string) config('pagos.binance.lectura_secret'));

        try {
            $r = self::http()->withHeaders(['X-MBX-APIKEY' => (string) config('pagos.binance.lectura_key')])
                ->get("https://api.binance.com/sapi/v1/pay/transactions?{$consulta}&signature={$firma}");

            if ($r->json('code') !== '000000') {
                throw new \RuntimeException("Binance no dio los pagos recibidos: HTTP {$r->status()} " . Str::limit((string) ($r->json('msg') ?? $r->json('message')), 160));
            }
        } catch (\Throwable $e) {
            Cache::put(self::SIN_LECTURA, true, now()->addMinutes(10));
            throw new \RuntimeException(preg_replace('/\?\S+/', '', $e->getMessage())); // sin la dirección firmada: esto va al registro
        }
        Cache::forget(self::SIN_LECTURA);

        // Binance da hasta 100 movimientos por consulta: si vino llena puede faltar alguno, y se pide por mitades
        $mitad = intdiv($hasta->getTimestampMs() - $desde->getTimestampMs(), 2);
        if (count((array) $r->json('data')) >= 100 && $mitad > 0) {
            $medio = $desde->copy()->addMilliseconds($mitad);

            return [...self::recibidos($desde, $medio), ...self::recibidos($medio->copy()->addMillisecond(), $hasta)];
        }

        // Positivo = entró. Se excluyen devoluciones y sobres: solo lo que alguien nos pagó o nos envió
        return array_values(array_filter((array) $r->json('data'), fn ($t) => (float) ($t['amount'] ?? 0) > 0
            && ($t['currency'] ?? '') === config('pagos.binance.moneda', 'USDT')
            && in_array($t['orderType'] ?? '', ['PAY', 'C2C', 'SEND_MULTIPLE_V2'], true)
            && filled($t['transactionId'] ?? null)));
    }

    private static function http(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::timeout(25)->withOptions(array_filter(['proxy' => config('pagos.binance.proxy')]));
    }

    /**
     * El monto en USDT, congelado en el pedido la primera vez que se calcula.
     *
     * El paralelo se mueve durante el día: el cliente paga lo que le mostramos y el equipo
     * verifica contra ese mismo número, no contra el de la hora en que revisa.
     */
    public static function cotizar(Pedido $pedido): float
    {
        if ((float) $pedido->pago_monto_usdt > 0) {
            return (float) $pedido->pago_monto_usdt;
        }

        // De a uno en toda la tienda: dos páginas abiertas a la vez podrían sacar el mismo monto
        return Cache::lock('binance.cotizar', 15)->block(10, function () use ($pedido) {
            $pedido->refresh();
            if ((float) $pedido->pago_monto_usdt > 0) {
                return (float) $pedido->pago_monto_usdt;
            }

            // Vencido, cancelado o ya vendido: no se le da un monto que después podría cobrarse con el envío de otra persona
            $monto = $pedido->esperaPago() ? self::enCripto((float) $pedido->total) : 0.0;
            if ($monto <= 0) {
                return 0.0;
            }

            // Con detección, el monto dice de quién es cada pago: lleva centavos al azar, no queda redondo ni se repite
            if (self::puedeLeer()) {
                $monto = round($monto + random_int(1, 50) / 100, 2);
                while (fmod($monto, 1) === 0.0
                    || Pedido::where('pago_monto_usdt', $monto)->where('cotizado_en', '>', now()->subDays(CobroBinance::DIAS))->exists()) {
                    $monto = round($monto + 0.01, 2);
                }
            }

            $pedido->forceFill(['pago_monto_usdt' => $monto, 'cotizado_en' => now()])->save();
            $pedido->registrarEvento(
                'Monto en USDT fijado',
                number_format($monto, 2, ',', '.') . ' USDT, a Bs ' . number_format(self::tasa(), 2, ',', '.') . ' por USDT.',
            );

            return $monto;
        });
    }

    /**
     * Lo que el cliente necesita para pagar: el QR y, por si no puede escanear, el Binance ID.
     *
     * Con llave de comercio el QR es de este pedido y ya trae el monto. Sin ella es el de cobro de la tienda, y el monto lo
     * escribe el cliente. Los dos se confirman solos.
     */
    public static function datosDePago(Pedido $pedido): ?array
    {
        $orden = self::orden($pedido);
        $payId = config('pagos.binance.pay_id');
        $monto = self::cotizar($pedido);

        if ((blank($payId) && ! $orden) || $monto <= 0 || ! $pedido->equiposSinVender()) {
            return null;
        }

        return [
            'pay_id'       => $payId ? (string) $payId : null,
            'monto_usdt'   => $monto,
            'moneda'       => (string) config('pagos.binance.moneda', 'USDT'),
            'qr'           => $orden['qr'] ?? config('pagos.binance.qr'),
            'enlace'       => $orden['enlace'] ?? config('pagos.binance.qr'),
            'enlace_web'   => $orden['web'] ?? $orden['enlace'] ?? config('pagos.binance.qr'),
            'monto_puesto' => (bool) $orden,
        ];
    }

    /** Cuántos bolivianos vale 1 USDT, al paralelo. Ver TipoDeCambio. */
    public static function tasa(): float
    {
        return TipoDeCambio::bobPorUsdt();
    }

    /** Lo que se le cobra en cripto por un total en bolivianos. */
    public static function enCripto(float $bolivianos): float
    {
        return TipoDeCambio::aUsdt($bolivianos);
    }

    /**
     * Firma de Binance Pay: HMAC-SHA512 de "timestamp\nnonce\ncuerpo\n", en hexadecimal
     * y en MAYÚSCULAS. Si no va en mayúsculas, Binance rechaza la llamada.
     */
    private static function cabeceras(string $cuerpo): array
    {
        $timestamp = (string) (int) (microtime(true) * 1000);
        $nonce     = Str::random(32);

        $firma = strtoupper(hash_hmac(
            'sha512',
            $timestamp . "\n" . $nonce . "\n" . $cuerpo . "\n",
            (string) config('pagos.binance.api_secret')
        ));

        return [
            'Content-Type'              => 'application/json',
            'BinancePay-Timestamp'      => $timestamp,
            'BinancePay-Nonce'          => $nonce,
            'BinancePay-Certificate-SN' => (string) config('pagos.binance.api_key'),
            'BinancePay-Signature'      => $firma,
        ];
    }

    private static function llamar(string $ruta, array $datos): ?array
    {
        $cuerpo = json_encode($datos, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        try {
            $r = self::http()
                ->withHeaders(self::cabeceras($cuerpo))
                ->withBody($cuerpo, 'application/json')
                ->post(rtrim((string) config('pagos.binance.base_url'), '/') . $ruta);
        } catch (\Throwable $e) {
            Log::warning("Binance Pay no respondió en {$ruta}: " . $e->getMessage());

            return null;
        }

        // 451: Binance no atiende a servidores en países donde no opera (EE. UU.). Se deja de
        // intentar y el cobro pasa a manual con el Binance ID, sin prometer que se confirma solo.
        // shortcut: la marca no vence; si el servidor se muda de país, limpiar la caché.
        if ($r->status() === 451) {
            Cache::forever(self::marcaDeBloqueo(), true);
            Log::warning('Binance Pay rechazó al servidor por su ubicación (451). El cobro sigue en modo manual.');

            return null;
        }

        // La llave no es de comercio o no tiene permitida la IP de salida: se cobra con el QR de la tienda y se reintenta en una hora
        if ((string) $r->json('code') === '400004') {
            Cache::put(self::marcaDeBloqueo(), true, now()->addHour());
        }

        if (! $r->successful() || $r->json('status') !== 'SUCCESS') {
            Log::warning("Binance Pay rechazó {$ruta}: " . $r->json('errorMessage', $r->body()));

            return null;
        }

        return (array) $r->json('data', []);
    }

    /** La referencia del pedido en Binance, que solo acepta letras y números. */
    private static function referencia(Pedido $pedido): string
    {
        return preg_replace('/[^A-Za-z0-9]/', '', $pedido->codigo);
    }

    /**
     * La orden de comercio del pedido, con su QR. Se crea una vez y se guarda en el pedido: Binance rechaza una segunda con la
     * misma referencia, y el cliente recarga la página.
     *
     * @return ?array{qr: string, enlace: ?string}
     */
    public static function orden(Pedido $pedido): ?array
    {
        if ($orden = $pedido->cobro_datos['orden'] ?? null) {
            return $orden;
        }

        if (! self::disponible() || ! self::automatico() || ! $pedido->esperaPago()) {
            return null;
        }

        $monto = self::cotizar($pedido);

        if ($monto <= 0) {
            return null;
        }

        $retorno = route('checkout.pago', ['codigo' => $pedido->codigo, 't' => $pedido->token_seguimiento]);
        $datos = self::llamar('/binancepay/openapi/v3/order', [
            'env'             => ['terminalType' => 'WEB'],
            'merchantTradeNo' => self::referencia($pedido),
            'orderAmount'     => $monto,
            'currency'        => (string) config('pagos.binance.moneda', 'USDT'),
            'description'     => 'Compra en Apple Boss ' . $pedido->codigo,
            'goodsDetails'    => [[
                'goodsType'         => '01',          // bien físico
                'goodsCategory'     => 'Z000',        // otros
                'referenceGoodsId'  => self::referencia($pedido),
                // Binance no acepta símbolos en el nombre
                'goodsName'         => Str::limit(trim(preg_replace('/[^\pL\pN]+/u', ' ', (string) $pedido->items->first()?->nombre)) ?: 'Pedido', 60, ''),
            ]],
            'orderExpireTime' => $pedido->expira_en->getTimestampMs(), // vence con la reserva: después ya no se puede pagar
            'returnUrl'  => $retorno,
            'cancelUrl'  => $retorno,
            'webhookUrl' => route('pago.binance.aviso', ['codigo' => $pedido->codigo, 't' => $pedido->token_seguimiento]),
        ]);

        if (blank($datos['qrContent'] ?? null)) {
            return null;
        }

        $orden = [
            'qr'     => $datos['qrContent'],
            'enlace' => $datos['universalUrl'] ?? $datos['checkoutUrl'] ?? null, // abre la app en el celular
            'web'    => $datos['checkoutUrl'] ?? null,                          // la página de pago de Binance, para computadora
        ];
        $pedido->forceFill(['cobro_datos' => ['orden' => $orden]])->saveQuietly();

        return $orden;
    }

    /**
     * La orden, solo si Binance la tiene como pagada y por el monto correcto. Si no, null.
     *
     * Única fuente de verdad. El webhook solo dispara esta pregunta.
     */
    public static function ordenPagada(Pedido $pedido): ?array
    {
        if (! self::disponible() || ! self::automatico()) {
            return null;
        }

        $datos = self::llamar('/binancepay/openapi/v2/order/query', [
            'merchantTradeNo' => self::referencia($pedido),
        ]);

        if (! $datos || ($datos['status'] ?? null) !== 'PAID') {
            return null;
        }

        // Pagó de menos: no se confirma. Se compara contra lo que se le cotizó, no contra el paralelo de ahora.
        $pagado   = (float) ($datos['orderAmount'] ?? 0);
        $esperado = self::cotizar($pedido);

        if ($esperado <= 0 || $pagado + 0.01 < $esperado) {
            Log::warning("Binance reporta {$pagado} USDT para {$pedido->codigo}, se esperaban {$esperado}");

            return null;
        }

        return $datos;
    }
}
