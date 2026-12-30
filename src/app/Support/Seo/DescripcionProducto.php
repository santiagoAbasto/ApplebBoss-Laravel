<?php

namespace App\Support\Seo;

/**
 * La descripción de un producto para Google y para los buscadores de IA, armada con sus datos reales:
 * qué es, en qué estado está, cuánto cuesta y dónde se compra. Antes todos los productos compartían la
 * misma frase («Equipo disponible en Cochabamba. Revisado y listo para usar.»).
 */
class DescripcionProducto
{
    /** @param array $producto El producto ya serializado para la ficha pública. */
    public static function de(array $producto, mixed $precio): string
    {
        $a      = (array) ($producto['atributos'] ?? []);
        $estado = array_filter([
            isset($producto['condition']) ? mb_strtolower((string) $producto['condition']) : null,
            isset($producto['battery']) && is_numeric($producto['battery']) ? 'batería al ' . $producto['battery'] . ' %' : null,
        ]);

        $frases = array_filter([
            trim((string) ($producto['name'] ?? '')) . ($estado ? ', ' . implode(', ', $estado) : ''),
            is_numeric($precio) && $precio > 0 ? 'Bs ' . number_format((float) $precio, 0, ',', '.') . ' en Apple Boss, Cochabamba' : 'Disponible en Apple Boss, Cochabamba',
            implode(', ', array_filter([
                is_string($a['chip'] ?? null) ? 'Chip ' . $a['chip'] : null,
                is_string($a['tamano_pantalla'] ?? null) ? 'pantalla de ' . $a['tamano_pantalla'] : null,
                is_string($a['sistema_camaras'] ?? null) ? 'cámara ' . mb_strtolower($a['sistema_camaras']) : null,
            ])),
            // El resumen que escribió la tienda, si no es la frase de fábrica
            is_string($producto['summary'] ?? null) && ! str_contains($producto['summary'], 'Revisado y listo para usar') ? rtrim($producto['summary'], '. ') : null,
        ]);

        return \Illuminate\Support\Str::limit(implode('. ', $frases) . '.', 300, '…');
    }

    /** Con qué empieza el nombre → su marca o fabricante. Una línea conocida lleva a quien la fabrica (Alexa → Amazon). */
    private const MARCAS = [
        'iphone|ipad|mac\b|macbook|imac|airpods|apple\b|airtag|homepod|magic\s' => 'Apple',
        'alexa|echo\b|kindle|fire tv' => 'Amazon',
        'playstation|ps[45]\b|dualsense|dualshock|mando dualshock|mando dualsense' => 'Sony',
        'pixel\b|google\b' => 'Google',
        'galaxy|samsung' => 'Samsung',
        'redmi|poco\b|xiaomi' => 'Xiaomi',
        'k&f' => 'K&F Concept',
        'realme' => 'Realme', 'torras' => 'Torras', 'lenovo' => 'Lenovo', 'huawei' => 'Huawei', 'honor\b' => 'Honor',
        'motorola|moto\b' => 'Motorola', 'sony' => 'Sony', 'jbl' => 'JBL', 'anker' => 'Anker', 'ugreen' => 'Ugreen',
        'baseus' => 'Baseus', 'belkin' => 'Belkin', 'logitech' => 'Logitech', 'asus' => 'Asus', 'acer' => 'Acer',
        'hp\b' => 'HP', 'dell\b' => 'Dell',
    ];

    /** La marca o el fabricante que el nombre del producto deja claro; un nombre genérico queda sin marca: no se inventa. */
    public static function marcaPorNombre(?string $titulo): ?string
    {
        foreach (self::MARCAS as $patron => $marca) {
            if (preg_match('/^\s*(' . $patron . ')/iu', (string) $titulo)) {
                return $marca;
            }
        }

        return null;
    }
}
