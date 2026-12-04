<?php

namespace App\Support\Catalogo;

use App\Models\CatalogoPublicacion;
use App\Support\Seo\SeoProducto;

/**
 * Arma la descripción larga (en prosa, HTML) de un producto, con lo que ya se sabe de él: su nombre, condición, la
 * prosa de su ficha si la tiene (o un resumen de sus specs si no), la garantía derivada de su condición y el cierre
 * de la tienda. No habla del estado físico, del stock ni del plazo de entrega: eso cambia y el texto queda guardado. Mismas etiquetas que permite TextoEnriquecido (p, h3, ul, li, strong). No inventa datos.
 */
final class GeneradorDescripcion
{
    public static function para(CatalogoPublicacion $pub): string
    {
        $nombre = trim((string) $pub->titulo);
        // Sin «excelente estado», «entrega inmediata» ni «stock confirmado»: el texto queda guardado y eso cambia por unidad y por día.
        $estado = SeoProducto::estado((string) $pub->condicion);

        $p = [];
        $p[] = '<p><strong>' . e($nombre) . "</strong> {$estado}, en Apple Boss, Cochabamba.</p>";

        $contenido = $pub->modeloReferencia?->datos['contenido'] ?? null;
        if (! empty($contenido['parrafos'])) {
            // La ficha ya trae prosa (Apple Watch, AirPods, iPad…): se usa tal cual.
            foreach (array_slice($contenido['parrafos'], 0, 2) as $parrafo) {
                $p[] = '<p>' . e($parrafo) . '</p>';
            }
            if (! empty($contenido['puntos'])) {
                $p[] = '<h3>Lo que lo destaca</h3>';
                $p[] = '<ul>';
                foreach (array_slice($contenido['puntos'], 0, 6) as $punto) {
                    $p[] = '  <li>' . e($punto) . '</li>';
                }
                $p[] = '</ul>';
            }
        } else {
            // Sin prosa en la ficha (iPhone, Mac, Pixel): se arma un resumen con sus specs clave.
            // Lo que la publicación tiene cargado manda sobre la ficha (es de esta unidad); sin ficha, queda solo lo suyo.
            $specs = array_merge((array) ($pub->modeloReferencia?->specs ?? []), array_filter((array) $pub->atributos));
            $frase = self::destacados((string) $pub->producto_tipo, $specs);
            if ($frase !== '') {
                $p[] = '<p>' . $frase . '</p>';
            }
        }

        $cierre = [];
        if ($g = $pub->garantiaCobertura()) {
            $cierre[] = 'Garantía de ' . $g['meses'] . ' meses por el negocio' . ($g['extendida'] ? ' (extendida)' : '') . '.';
        }
        $cierre[] = 'Recojo en Cochabamba sin costo y envíos a todo el país; atención directa por WhatsApp.';
        $p[] = '<p>' . e(implode(' ', $cierre)) . '</p>';

        return implode("\n", $p);
    }

    /** Una frase con las specs más vistosas según el tipo (los valores de la ficha ya son legibles). */
    private static function destacados(string $tipo, array $specs): string
    {
        $v = fn (string ...$claves) => collect($claves)->map(fn ($k) => $specs[$k] ?? null)->filter()->first();

        $frases = [];
        if ($tipo === 'celular') {
            if ($x = SeoProducto::limpio($v('tamano_pantalla'))) $frases[] = 'pantalla de ' . $x;
            if ($x = SeoProducto::chip($v('chip'))) $frases[] = 'chip ' . $x;
            if ($x = SeoProducto::limpio($v('camara_principal', 'sistema_camaras'))) $frases[] = 'cámara de ' . $x;
            if ($x = SeoProducto::limpio($v('bateria_mah', 'autonomia'))) $frases[] = 'batería de ' . $x;
        } elseif ($tipo === 'computadora') {
            if ($x = SeoProducto::chip($v('chip', 'procesador'))) $frases[] = 'chip ' . $x;
            if ($x = SeoProducto::limpio($v('tamano_pantalla', 'pantalla'))) $frases[] = SeoProducto::pantalla($x);
            // Solo la cantidad: la ficha dice «16 GB de memoria unificada» o «8 GB LPDDR3 a 1866 MHz».
            if (preg_match('/^\d+\s?[GT]B/u', (string) $v('ram', 'memoria'), $m)) $frases[] = $m[0] . ' de memoria';
            if ($x = SeoProducto::limpio($v('almacenamiento'))) $frases[] = $x . ' de almacenamiento';
        } elseif ($tipo === 'producto_apple') {
            if ($x = SeoProducto::chip($v('chip'))) $frases[] = 'chip ' . $x;
            if ($x = SeoProducto::limpio($v('tamano_pantalla', 'pantalla'))) $frases[] = SeoProducto::pantalla($x);
            if ($x = SeoProducto::limpio($v('capacidad', 'almacenamiento'))) $frases[] = $x;
            if ($x = SeoProducto::limpio($v('autonomia'))) $frases[] = $x . ' de autonomía';
        }

        if (! $frases) {
            return '';
        }

        return 'Destaca por su ' . self::unir($frases) . '.';
    }

    private static function unir(array $frases): string
    {
        if (count($frases) === 1) {
            return $frases[0];
        }
        $ultima = array_pop($frases);

        return implode(', ', $frases) . ' y ' . $ultima;
    }
}
