<?php

namespace App\Http\Controllers;

use App\Support\Pagos\TipoDeCambio;
use Illuminate\Http\JsonResponse;

/**
 * El dólar paralelo para el panel. Solo lee lo guardado: el programador consulta la fuente cada 30 segundos
 * (la fuente mide el mercado cada 1 a 2 minutos), así que el panel puede preguntar seguido sin cargar a nadie.
 */
class TipoCambioController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $detalle = TipoDeCambio::detalle();

        return response()->json([
            // Lo que se recibe al cobrar en dólares (lado compra, el menor: igual que el cobro en USDT)
            'cobro'   => $detalle ? round(TipoDeCambio::bobPorUsdt(), 2) : null,
            // Lo que cuesta comprar un dólar (lado venta, el mayor): con este se pasan a dólares el costo y la ganancia
            'compra'  => $detalle ? round(TipoDeCambio::bobPorDolar(), 2) : null,
            'origen'  => $detalle['origen'] ?? null,
            'momento' => $detalle['momento'] ?? null,
        ])->header('Cache-Control', 'no-store');
    }
}
