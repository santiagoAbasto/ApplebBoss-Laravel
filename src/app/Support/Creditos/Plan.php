<?php

namespace App\Support\Creditos;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Las cuentas del crédito, sin base de datos. Es una venta a plazos con precio de lista, como Dismac: no hay interés.
 * Precio a crédito = contado + recargo por plazo. El recargo de la lista es un % fijo por mes (config creditos.recargo_mensual)
 * sobre lo que el cliente queda debiendo después de lo que paga al firmar, por cada mes que queda debiendo. Se puede
 * cobrar menos que la lista, nunca más. El recargo se reparte igual entre las cuotas (columna «interes» de la cuota);
 * así el pago anticipado descuenta el recargo de los meses que no corrieron. Dos modalidades:
 * - tienda:  n cuotas iguales, la 1.ª el día de la firma. Queda debiendo (n − 1)/n del contado durante n − 1 meses.
 * - inicial: una cuota inicial al firmar (cuota 1, si es mayor a 0) y n cuotas mensuales desde la fecha elegida.
 * Tres modos: la lista, un precio a crédito o una ganancia por mes. Redondeo a 2 decimales; la última cuota absorbe
 * la diferencia. La misma cuenta vive en resources/js/Components/Admin/creditos.js (con la tabla «¿Cuántas cuotas?»);
 * el servidor siempre recalcula.
 */
final class Plan
{
    public const TIENDA = 'tienda';
    public const INICIAL = 'inicial';
    public const MODOS = ['lista', 'precio', 'ganancia'];

    public static function recargoMensual(): float
    {
        return (float) config('creditos.recargo_mensual', 8);
    }

    /** Meses en que el cliente queda debiendo: en «tienda» la 1.ª cuota se paga al firmar. */
    public static function meses(string $plan, int $n): int
    {
        return $plan === self::TIENDA ? $n - 1 : $n;
    }

    /** Lo que queda debiendo después de lo que paga al firmar, sin recargo. $base = contado − permuta. */
    public static function deuda(string $plan, float $base, float $inicial, int $n): float
    {
        return round($plan === self::TIENDA ? $base - $base / $n : $base - $inicial, 2);
    }

    /** El recargo de la lista publicada: el % mensual sobre la deuda, por cada mes. */
    public static function recargoDeLista(string $plan, float $base, float $inicial, int $n, ?float $pct = null): float
    {
        return round(self::deuda($plan, $base, $inicial, $n) * ($pct ?? self::recargoMensual()) / 100 * self::meses($plan, $n), 2);
    }

    /** El recargo según el modo. $d: modo, plan, n, contado, permuta, inicial y, según el modo, precio o ganancia (por mes). */
    public static function recargoSegunModo(array $d): float
    {
        return match ($d['modo']) {
            'precio'   => round((float) $d['precio'] - (float) $d['contado'], 2),
            'ganancia' => round((float) $d['ganancia'] * self::meses($d['plan'], (int) $d['n']), 2),
            default    => self::recargoDeLista($d['plan'], round((float) $d['contado'] - (float) ($d['permuta'] ?? 0), 2), (float) ($d['inicial'] ?? 0), (int) $d['n']),
        };
    }

    /** El recargo como % por mes sobre la deuda (lo que se compara con la lista). */
    public static function porcentaje(string $plan, float $base, float $inicial, int $n, float $recargo): float
    {
        $deuda = self::deuda($plan, $base, $inicial, $n) * self::meses($plan, $n);

        return $deuda > 0 ? round($recargo / $deuda * 100, 2) : 0.0;
    }

    /**
     * El cronograma. $base = contado − permuta; $recargo, el recargo por plazo. Modalidad «tienda»: la cuota 1 vence $hoy
     * (la firma) y las demás cada mes. «inicial»: la cuota 1 es la inicial (vence $hoy) y las mensuales vencen cada mes
     * desde $primera. saldo_restante: lo que falta pagar después de cada cuota.
     *
     * @return array{cuota_inicial: float, saldo: float, cuota: float, intereses: float, tasa: float, total: float, cronograma: array}
     */
    public static function calcular(string $plan, float $base, float $inicial, float $recargo, int $n, ?CarbonInterface $primera = null, ?CarbonInterface $hoy = null): array
    {
        $hoy = Carbon::parse($hoy ?? today());
        $filas = [];
        $inicial = $plan === self::TIENDA ? 0.0 : round($inicial, 2);
        $recargo = round($recargo, 2);
        $capital = round($base - $inicial, 2);
        [$parteCapital, $parteRecargo] = [round($capital / $n, 2), round($recargo / $n, 2)];
        $falta = round($capital + $recargo, 2);

        if ($plan === self::TIENDA) {
            $primera = $hoy;
        } else {
            $primera ??= $hoy->copy()->addMonthNoOverflow();
            if ($inicial > 0) {
                $filas[] = ['numero' => 1, 'vence_el' => $hoy->toDateString(), 'capital' => $inicial, 'interes' => 0.0, 'monto' => $inicial, 'saldo_restante' => $falta];
            }
        }

        [$restoCapital, $restoRecargo] = [$capital, $recargo];
        for ($k = 1; $k <= $n; $k++) {
            $c = $k === $n ? $restoCapital : $parteCapital;
            $r = $k === $n ? $restoRecargo : $parteRecargo;
            [$restoCapital, $restoRecargo] = [round($restoCapital - $c, 2), round($restoRecargo - $r, 2)];
            $falta = round($falta - $c - $r, 2);
            $filas[] = [
                'numero' => count($filas) + 1, 'vence_el' => Carbon::parse($primera)->addMonthsNoOverflow($k - 1)->toDateString(),
                'capital' => $c, 'interes' => $r, 'monto' => round($c + $r, 2), 'saldo_restante' => $falta,
            ];
        }

        return [
            'cuota_inicial' => $plan === self::TIENDA ? $filas[0]['monto'] : $inicial,
            'saldo'         => round($capital + $recargo, 2),
            'cuota'         => round($parteCapital + $parteRecargo, 2),
            'intereses'     => $recargo,
            'tasa'          => self::porcentaje($plan, $base, $inicial, $n, $recargo),
            'total'         => round(array_sum(array_column($filas, 'monto')), 2),
            'cronograma'    => $filas,
        ];
    }

    /**
     * Solo para el personal: el plan frente a la lista publicada. Verde si no pasa la lista; rojo si la pasa (pasa
     * cuando se baja la lista después de crear el crédito: hay que revisarlo antes de firmar).
     *
     * @return array{lista: float, recargo_lista: float, ganancia: float, tasa: float, tasa_lista: float, nivel: string}
     */
    public static function frenteALaLista(string $plan, float $contado, float $permuta, float $inicial, int $n, float $recargo): array
    {
        $base = round($contado - $permuta, 2);
        $lista = self::recargoDeLista($plan, $base, $inicial, $n);

        return [
            'lista'         => round($contado + $lista, 2),
            'recargo_lista' => $lista,
            'ganancia'      => round($recargo, 2),
            'tasa'          => self::porcentaje($plan, $base, $inicial, $n, $recargo),
            'tasa_lista'    => self::recargoMensual(),
            'nivel'         => $recargo <= $lista + 0.01 ? 'verde' : 'rojo',
        ];
    }

    /** Lo que se publica en la web: la mitad de inicial y el resto en $meses cuotas con el recargo de la lista. */
    public static function cuotasWeb(float $contado, ?int $meses = null, ?float $inicialPct = null): array
    {
        $meses ??= (int) config('creditos.meses_web', 4);
        $inicial = round($contado * ($inicialPct ?? (float) config('creditos.inicial_por_defecto', 50)) / 100, 2);
        $p = self::calcular(self::INICIAL, $contado, $inicial, self::recargoDeLista(self::INICIAL, $contado, $inicial, $meses), $meses);

        return ['inicial' => $inicial, 'meses' => $meses, 'cuota' => $p['cuota'], 'total' => $p['total']];
    }

    /**
     * El crédito que la tienda publica para una ficha (tarjetas y página del producto), o null. Solo equipos propios
     * disponibles: los del proveedor son a pedido y van al contado. Usa el inventario precargado de la publicación.
     */
    public static function paraFicha(\App\Models\CatalogoPublicacion $pub, ?float $precio, bool $disponible): ?array
    {
        if (! $disponible || ! $precio || $precio <= 0 || ! isset(\App\Models\Credito::EQUIPOS[$pub->producto_tipo])) {
            return null;
        }
        $equipo = $pub->inventario();

        return $equipo && ! $equipo->es_proveedor ? self::cuotasWeb($precio) : null;
    }
}
