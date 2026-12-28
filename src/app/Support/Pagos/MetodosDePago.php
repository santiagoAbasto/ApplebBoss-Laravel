<?php

namespace App\Support\Pagos;

/** Formas de pago que la tienda puede ofrecer, según lo que esté configurado. */
class MetodosDePago
{
    public const QR_BANECO        = 'qr_baneco';
    public const LIBELULA         = 'libelula';
    public const BINANCE_PAY      = 'binance_pay';
    public const TRANSFERENCIA    = 'transferencia';
    public const EFECTIVO_TIENDA  = 'efectivo_tienda';

    /** Lo que se le muestra al cliente en el checkout. */
    public static function disponibles(): array
    {
        $metodos = [];

        if (BancoEconomico::disponible()) {
            $metodos[] = [
                'valor'    => self::QR_BANECO,
                'etiqueta' => 'Pago con QR',
                'detalle'  => 'Pagas el QR desde la app de tu banco y la confirmación es automática.',
                'automatico' => true,
            ];
        }

        if (Libelula::disponible()) {
            $metodos[] = [
                'valor'    => self::LIBELULA,
                'etiqueta' => 'Tarjeta, QR o Tigo Money',
                'detalle'  => 'Pagas en la pasarela de Libélula y la confirmación es automática.',
                'automatico' => true,
            ];
        }

        if (BinancePay::disponible()) {
            $automatico = BinancePay::automatico();
            $metodos[] = [
                'valor'    => self::BINANCE_PAY,
                'etiqueta' => 'Binance Pay (USDT)',
                'detalle'  => $automatico || BinancePay::detecta()
                    ? 'Pagas con USDT desde tu app de Binance. La confirmación es automática.'
                    : 'Envías USDT a nuestro Binance ID desde tu app y subes la captura. Te avisamos por correo cuando lo confirmemos.',
                'automatico' => $automatico || BinancePay::detecta(),
            ];
        }

        if (config('pagos.transferencia.habilitado') && filled(config('pagos.transferencia.cuenta'))) {
            $metodos[] = [
                'valor'    => self::TRANSFERENCIA,
                'etiqueta' => 'Transferencia bancaria',
                'detalle'  => 'Te mostramos la cuenta, transfieres y subes tu comprobante.',
                'automatico' => false,
            ];
        }

        if (config('pagos.efectivo_en_tienda.habilitado')) {
            $metodos[] = [
                'valor'    => self::EFECTIVO_TIENDA,
                'etiqueta' => 'Pago al retirar en tienda',
                'detalle'  => 'Reservamos tu equipo y pagas cuando lo retiras.',
                'automatico' => false,
            ];
        }

        return $metodos;
    }

    /**
     * ¿Hay alguna forma de pagar sin pasar por la tienda?
     *
     * «Pago al retirar» no sirve para un envío a domicilio: el cliente nunca pasa por el local.
     * Si es la única forma configurada, el envío no se puede cobrar y por eso no se ofrece.
     */
    public static function hayPagoADistancia(): bool
    {
        foreach (self::disponibles() as $metodo) {
            if ($metodo['valor'] !== self::EFECTIVO_TIENDA) {
                return true;
            }
        }

        return false;
    }

    public static function valores(): array
    {
        return array_column(self::disponibles(), 'valor');
    }

    /** Datos de la cuenta para transferir (nunca se inventan: salen de la configuración). */
    public static function datosDeTransferencia(): ?array
    {
        if (! config('pagos.transferencia.habilitado') || blank(config('pagos.transferencia.cuenta'))) {
            return null;
        }

        return [
            'banco'     => config('pagos.transferencia.banco'),
            'titular'   => config('pagos.transferencia.titular'),
            'cuenta'    => config('pagos.transferencia.cuenta'),
            'documento' => config('pagos.transferencia.documento'),
        ];
    }
}
