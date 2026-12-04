<?php

namespace App\Support\Seo;

use App\Models\CatalogoPublicacion;
use Illuminate\Support\Str;

/**
 * Arma el SEO (título y descripción meta) de un producto a partir de SUS datos reales: nombre, condición, las specs
 * más vistosas de su ficha, la garantía y el lugar. Pensado para guardarlo en la publicación (seo_title/seo_description)
 * y que cada producto tenga su propio texto, no una plantilla. No lleva el precio: ese cambia (sale en vivo en la ficha
 * y en los datos estructurados), así el texto guardado no envejece. No inventa specs: usa solo las que tiene.
 */
final class SeoProducto
{
    private const MARCA = 'Apple Boss';
    private const CIUDAD = 'Cochabamba';

    /** Título ≤ ~60 car. (65 como mucho): el nombre del producto (la palabra clave) + condición si no es nuevo + marca, y la ciudad si entra. */
    public static function titulo(CatalogoPublicacion $pub): string
    {
        $nombre = trim((string) $pub->titulo);
        $cond = mb_strtolower(trim((string) $pub->condicion));
        if ($cond !== '' && $cond !== 'nuevo' && ! Str::contains(mb_strtolower($nombre), $cond)) {
            $nombre .= ' ' . $cond;
        }

        $conCiudad = "{$nombre} | " . self::MARCA . ' ' . self::CIUDAD;

        if (mb_strlen($conCiudad) <= 60) {
            return $conCiudad;
        }
        $conMarca = "{$nombre} | " . self::MARCA;

        // Un nombre muy largo va solo: Google y Bing cortan el título pasado ese largo.
        return mb_strlen($conMarca) <= 65 ? $conMarca : $nombre;
    }

    /** Descripción meta (~155 car.): qué es, su estado, una o dos specs fuertes, la garantía y dónde se compra. */
    public static function descripcion(CatalogoPublicacion $pub): string
    {
        $nombre = trim((string) $pub->titulo);
        $estado = self::estado((string) $pub->condicion);

        $g = $pub->garantiaCobertura();
        $garantia = $g ? ('garantía de ' . $g['meses'] . ' meses') : 'garantía real';

        $intro = "{$nombre} {$estado} en " . self::MARCA . ', ' . self::CIUDAD;
        $specs = self::specs((string) $pub->producto_tipo, (array) $pub->atributos);
        $garantia = ucfirst($garantia);

        // De la más completa a la más corta: se queda la primera que entra en 160 sin cortar ninguna frase.
        $opciones = [
            [$intro, $specs, "{$garantia}, compra segura y envíos a toda Bolivia"],
            [$intro, $specs, "{$garantia} y envíos a toda Bolivia"],
            [$intro, $specs, $garantia],
            ["{$nombre} " . Str::before($estado, ',') . ' en ' . self::MARCA . ', ' . self::CIUDAD, $specs, $garantia],
            [$intro, "{$garantia} y envíos a toda Bolivia"],
            [$intro, $garantia],
        ];
        foreach ($opciones as $frases) {
            $texto = implode('. ', array_filter($frases)) . '.';
            if (mb_strlen($texto) <= 160) {
                return $texto;
            }
        }

        return Str::limit($intro, 159, '', preserveWords: true) . '.';
    }

    /** Cómo se nombra el estado comercial en los textos (SEO y descripción). No califica el estado físico: eso es de cada unidad. */
    public static function estado(string $condicion): string
    {
        return match ($condicion) {
            'Seminuevo'       => 'seminuevo, revisado por nuestros técnicos',
            'Open Box'        => 'open box, como nuevo',
            'Reacondicionado' => 'reacondicionado y garantizado',
            default           => 'nuevo y sellado',
        };
    }

    /** Una frase con 1–2 specs fuertes según el tipo; '' si la ficha no las trae. */
    private static function specs(string $tipo, array $a): string
    {
        $v = fn (string ...$claves) => collect($claves)->map(fn ($k) => $a[$k] ?? null)->first(fn ($x) => is_string($x) && $x !== '');

        $partes = match ($tipo) {
            'celular' => [
                ($x = self::chip($v('chip'))) ? "chip {$x}" : null,
                ($x = self::limpio($v('camara_principal', 'sistema_camaras'))) ? "cámara de {$x}" : null,
            ],
            'computadora' => [
                ($x = self::chip($v('chip', 'procesador'))) ? "chip {$x}" : null,
                ($x = self::limpio($v('tamano_pantalla', 'pantalla'))) ? self::pantalla($x) : null,
            ],
            'producto_apple' => [
                ($x = self::chip($v('chip'))) ? "chip {$x}" : null,
                ($x = self::limpio($v('capacidad', 'tamano_pantalla', 'autonomia'))) ? Str::lcfirst($x) : null,
            ],
            default => [
                ($x = self::limpio($v('tipo', 'modelo_compatible'))) ? $x : null,
            ],
        };

        $partes = array_values(array_filter($partes));

        return $partes ? ucfirst(implode(', ', $partes)) : '';
    }

    /** «pantalla de 13,6 pulgadas», pero «pantalla Liquid Retina» cuando la ficha solo trae el tipo. */
    public static function pantalla(string $x): string
    {
        return 'pantalla ' . (ctype_digit($x[0]) ? 'de ' : '') . $x;
    }

    /** El chip por su nombre: «Intel Core i5 de doble núcleo a 1.3 GHz» → «Intel Core i5», «S11 SiP con procesador…» → «S11 SiP». */
    public static function chip(?string $x): ?string
    {
        return self::limpio($x ? preg_split('/\s+(?:de|con)\s+/u', $x)[0] : null);
    }

    /** Primer segmento legible de una spec (antes de · ( ; — no de la coma decimal), acortado sin partir palabras. */
    public static function limpio(?string $x, int $max = 45): ?string
    {
        if (! $x) {
            return null;
        }
        $x = trim((string) preg_split('/\s*[·(;]/u', $x)[0]);
        $x = Str::limit($x, $max, '', preserveWords: true);
        // Que no termine en una palabra suelta («…películas con»).
        $x = preg_replace('/(?:\s+(?:de|del|con|y|o|a|en|por|para|la|el))+$/u', '', $x);
        $x = rtrim($x, " \t.,·-");

        return $x !== '' ? $x : null;
    }
}
