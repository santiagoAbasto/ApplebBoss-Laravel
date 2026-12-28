<?php

namespace App\Support\Pagos;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * API QR Connect del Banco Económico (API Market): genera un QR de cobro, consulta si se pagó y lo anula.
 * Solo cobra: nunca debita ni mueve dinero de la cuenta.
 *
 * La contraseña y la cuenta viajan cifradas en AES-256-CBC con la llave del banco (IV al inicio, base64).
 * Las credenciales viven solo en el .env del servidor.
 */
class BancoEconomico
{
    /** Estados que devuelve el banco para un QR. */
    public const PENDIENTE = 0;
    public const PAGADO    = 1;
    public const ANULADO   = 9;

    /** ¿Se le ofrece al cliente? */
    public static function disponible(): bool
    {
        return (bool) config('pagos.baneco.habilitado') && self::configurado();
    }

    /** ¿Se puede hablar con el banco? Aunque el QR se apague en la tienda, los que ya se dieron se siguen revisando. */
    public static function configurado(): bool
    {
        return filled(config('pagos.baneco.usuario')) && filled(config('pagos.baneco.clave'))
            && filled(config('pagos.baneco.llave_aes')) && filled(config('pagos.baneco.cuenta'));
    }

    /** @return array{qr_id:string,imagen:string} la imagen es un PNG en base64 */
    public static function generar(string $transaccion, float $monto, string $glosa, string $vence): array
    {
        $r = self::revisar(self::conToken()->post('api/qrsimple/generateQR', [
            'transactionId' => $transaccion,
            'accountCredit' => self::cifrar((string) config('pagos.baneco.cuenta')),
            'currency'      => 'BOB',
            'amount'        => $monto,
            'description'   => $glosa,
            'dueDate'       => $vence,
            'singleUse'     => true,
            'modifyAmount'  => false,
        ]));

        if (blank($r->json('qrId')) || blank($r->json('qrImage'))) {
            throw new RuntimeException('Banco Económico: respondió sin el QR.');
        }

        return ['qr_id' => (string) $r->json('qrId'), 'imagen' => (string) $r->json('qrImage')];
    }

    /** @return array{estado:int,pago:array<string,mixed>} */
    public static function estado(string $qrId): array
    {
        $r = self::revisar(self::conToken()->get('api/qrsimple/v2/statusQR/' . rawurlencode($qrId)));

        return [
            'estado' => (int) ($r->json('statusQrCode') ?? $r->json('statusQRCode')),
            'pago'   => (array) $r->json('payment.0', []),
        ];
    }

    /** Anula un QR sin pagar: desde ahí ya nadie lo puede pagar. */
    public static function anular(string $qrId): void
    {
        self::revisar(self::conToken()->delete('api/qrsimple/cancelQR', ['qrId' => $qrId]));
    }

    public static function cifrar(string $texto): string
    {
        $iv = random_bytes(16);

        return base64_encode($iv . openssl_encrypt($texto, 'aes-256-cbc', (string) config('pagos.baneco.llave_aes'), OPENSSL_RAW_DATA, $iv));
    }

    /** El banco lo emite por unos 30 minutos; se guarda 15. */
    private static function token(): string
    {
        return Crypt::decryptString(Cache::remember('baneco.token', now()->addMinutes(15), function () {
            $r = self::revisar(self::cliente()->post('api/authentication/authenticate', [
                'userName' => config('pagos.baneco.usuario'),
                'password' => self::cifrar((string) config('pagos.baneco.clave')),
            ]));

            return Crypt::encryptString($r->json('token') ?: throw new RuntimeException('Banco Económico: no devolvió el token de acceso.'));
        }));
    }

    private static function cliente(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('pagos.baneco.base_url'), '/') . '/')
            ->acceptJson()->asJson()->connectTimeout(5)->timeout(20);
    }

    private static function conToken(): PendingRequest
    {
        return self::cliente()->withToken(self::token());
    }

    /** El banco avisa sus errores por HTTP o con responseCode distinto de cero. */
    private static function revisar(Response $r): Response
    {
        if ($r->status() === 401) {
            Cache::forget('baneco.token'); // venció antes de tiempo: el próximo intento pide otro
        }
        if ($r->failed()) {
            throw new RuntimeException("Banco Económico: HTTP {$r->status()}.");
        }
        if ((int) $r->json('responseCode') !== 0) {
            throw new RuntimeException('Banco Económico: ' . ($r->json('message') ?: 'error ' . $r->json('responseCode')));
        }

        return $r;
    }
}
