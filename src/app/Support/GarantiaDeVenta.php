<?php

namespace App\Support;

use App\Models\ModeloReferencia;
use Carbon\CarbonInterface;

/**
 * La garantía que le toca a cada producto de una venta, según los plazos de config/documentos.php.
 * La condición (nuevo o seminuevo) nunca se adivina: si el producto no la tiene cargada, no se imprime plazo.
 */
class GarantiaDeVenta
{
    /** @return array{etiqueta: string, meses: int, vence: CarbonInterface}|null */
    public static function cobertura(string $tipo, mixed $producto, ?CarbonInterface $fechaVenta): ?array
    {
        $meses = config('documentos.garantia.meses');

        if (in_array($tipo, ['celular', 'computadora', 'producto_apple'], true)) {
            $clave = match (CondicionInventario::de($producto)) {
                'Nuevo'     => 'equipo_nuevo',
                'Seminuevo' => 'equipo_seminuevo',
                default     => null,
            };
        } else {
            $clave = self::claveAccesorio(ModeloReferencia::deInventario('producto_general', $producto));
        }

        if (! $clave || empty($meses[$clave]) || ! $fechaVenta) {
            return null;
        }

        return [
            'etiqueta' => ['equipo_nuevo' => 'Equipo nuevo', 'equipo_seminuevo' => 'Equipo seminuevo',
                'cargador_original' => 'Cargador original Apple', 'cargador_certificado' => 'Cargador certificado',
                'alexa' => 'Alexa', 'control' => 'Control de consola', 'teclado' => 'Teclado', 'parlante' => 'Parlante'][$clave] ?? 'Accesorio',
            'meses'    => (int) $meses[$clave],
            'vence'    => $fechaVenta->copy()->addMonthsNoOverflow((int) $meses[$clave]),
        ];
    }

    /**
     * El plazo de un accesorio según su ficha (categoría y grupo en accesorios.php): la misma regla en la web y en la
     * boleta. Null = sin garantía (fundas, vidrios, cables…). Un cargador «calidad original» no es original de Apple.
     */
    public static function claveAccesorio(?ModeloReferencia $ficha): ?string
    {
        $sistema = $ficha?->datos['sistema'] ?? [];
        if (($sistema['categoria'] ?? null) === 'Cargador') {
            return ['Originales de Apple' => 'cargador_original', 'Certificados' => 'cargador_certificado'][$sistema['grupo'] ?? ''] ?? null;
        }

        return config('documentos.garantia.accesorios')[$sistema['categoria'] ?? ''] ?? null;
    }
}
