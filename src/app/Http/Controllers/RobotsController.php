<?php

namespace App\Http\Controllers;

use App\Support\Seo\UrlPublica;
use Illuminate\Http\Response;

/**
 * robots.txt generado.
 *
 * Deja rastrear todo lo público (incluidos CSS y JS, que Google necesita para renderizar)
 * y cierra solo lo que de verdad no debe indexarse: panel, cuentas y el flujo de compra
 * privado de cada cliente. Declara el sitemap sobre el dominio oficial.
 */
class RobotsController extends Controller
{
    public function index(): Response
    {
        $lineas = [
            'User-agent: *',
            // El panel no se nombra acá (sería anunciarlo): sin sesión responde 404 y su puerta va con noindex
            // Flujo de compra: privado de cada cliente, nunca indexable
            'Disallow: /checkout',
            'Disallow: /pedido/',
            'Disallow: /seguimiento/',
            // APIs y utilidades
            'Disallow: /api/',
            'Disallow: /sanctum/',
            'Disallow: /horizon',
            'Disallow: /telescope',
            // Cloudflare (protección de correos): no son páginas del sitio y Google las reportaba como 404
            'Disallow: /cdn-cgi/',
            // Búsqueda interna: no genera páginas útiles para Google
            'Disallow: /*?q=',
            '',
            'Sitemap: ' . UrlPublica::de('sitemap.xml'),
        ];

        return response(implode("\n", $lineas) . "\n", 200, [
            'Content-Type'  => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * llms.txt: la guía del sitio para los buscadores de IA (ChatGPT, Claude, Perplexity), en Markdown.
     * Dice qué es la tienda, dónde está, qué vende hoy y con qué precio, y adónde ir por cada tema.
     * Sale de los mismos datos que la tienda: lo vendido deja de figurar solo.
     */
    public function llms(): Response
    {
        $negocio  = \App\Support\Seo\DatosEstructurados::negocio();
        $u        = fn (string $ruta = '') => UrlPublica::de($ruta);
        $bs       = fn ($n) => 'Bs ' . number_format((float) $n, 0, ',', '.');
        $direccion = implode(', ', array_filter([
            $negocio['address']['streetAddress'] ?? null, $negocio['address']['addressLocality'] ?? null, 'Bolivia',
        ]));

        $lineas = [
            '# ' . ($negocio['name'] ?? 'Apple Boss'),
            '',
            '> ' . ($negocio['name'] ?? 'Apple Boss') . ' es una tienda de productos Apple en Cochabamba, Bolivia. '
                . ($negocio['description'] ?? 'Equipos Apple nuevos y seminuevos, accesorios y servicio técnico.')
                . ' Los precios están en bolivianos (Bs) y salen del inventario real: lo que se vende deja de publicarse.',
            '',
            '- Sitio: ' . $u(),
            '- Ubicación: ' . $direccion,
        ];
        if (! empty($negocio['telephone'])) {
            $lineas[] = '- Teléfono: ' . $negocio['telephone'];
        }
        if (! empty($negocio['hasMap'])) {
            $lineas[] = '- Mapa: ' . $negocio['hasMap'];
        }
        // La calificación real de Google: un dato que un buscador de IA puede citar al comparar tiendas.
        $resena = \App\Support\ResenasDeGoogle::resumen() ?: \App\Models\Resena::resumenPublico();
        if ((int) ($resena['total'] ?? 0) >= 1 && (float) ($resena['promedio'] ?? 0) > 0) {
            $lineas[] = '- Calificación: ' . $resena['promedio'] . '/5 en Google (' . $resena['total'] . ' reseñas).';
        }

        $lineas = array_merge($lineas, [
            '',
            '## Comprar',
            '- [Catálogo completo](' . $u('catalogo') . '): todo lo disponible hoy, con precio.',
            '- [iPhone](' . $u('iphone') . '): nuevos y seminuevos revisados.',
            '- [Mac](' . $u('mac') . '): MacBook Air, MacBook Pro y más.',
            '- [iPad](' . $u('ipad') . '): todos los modelos, con lo disponible hoy.',
            '- [Apple Watch](' . $u('apple-watch') . '): todos los modelos, con lo disponible hoy.',
            '- [AirPods](' . $u('airpods') . '): todos los modelos, con lo disponible hoy.',
            '- [Seminuevos](' . $u('seminuevos') . '): equipos revisados, con la salud de batería a la vista.',
            '- [Fundas MYSKIN](' . $u('myskin') . ')',
            '- [Trade-In](' . $u('trade-in') . '): cotiza tu equipo usado como parte de pago.',
            '',
            '## Servicio técnico',
            '- [Servicio técnico](' . $u('servicio-tecnico') . '): diagnóstico y reparación de iPhone, Mac y otros equipos en Cochabamba; la revisión se pide desde la página.',
        ]);

        // Primero los equipos y al final los accesorios: son cientos y, ordenados por fecha, dejaban a los iPhone fuera de la lista
        $orden = ['celulares' => 0, 'computadoras' => 1, 'productos-apple' => 2, 'celulares-android' => 3];
        $publicaciones = \App\Models\CatalogoPublicacion::publicadoAhora()->orderByDesc('updated_at')->limit(1000)->get()
            ->sortBy(fn ($pub) => $orden[$pub->categoria] ?? 9)->values();
        \App\Models\CatalogoPublicacion::precargarInventario($publicaciones);
        $disponibles = $publicaciones->filter(fn ($pub) => $pub->productoDisponible());

        if ($disponibles->isNotEmpty()) {
            $lineas[] = '';
            $lineas[] = '## Disponible hoy';
            foreach ($disponibles as $pub) {
                $precio   = $pub->precioPublico();
                $detalle  = implode(', ', array_filter([$precio > 0 ? $bs($precio) : null, $pub->condicion]));
                $lineas[] = '- [' . $pub->titulo . '](' . $u('productos/' . $pub->slug) . ')' . ($detalle ? ': ' . $detalle : '');
            }
        }

        $lineas[] = '';
        $lineas[] = '## Comparar modelos';
        foreach (ComparadorModelosController::FAMILIAS as $slug => $familia) {
            $lineas[] = '- [Comparar ' . ($familia['nombre'] ?? $slug) . '](' . $u('comparar/' . $slug) . '): fichas técnicas lado a lado, con precio y stock de la tienda.';
        }

        // Una página por modelo: ficha técnica completa y, del inventario, precio y stock de hoy. El precio va en la línea
        // para que un buscador de IA pueda responder «cuánto está el iPhone X en Bolivia» citando esta tienda.
        foreach (['iphone' => 'iPhone', 'mac' => 'Mac', 'apple' => 'iPad, Apple Watch, AirPods y accesorios Apple'] as $slug => $nombre) {
            $modelos = ComparadorModelosController::modelosDe($slug);
            $ofertas = ComparadorModelosController::ofertas($modelos, ComparadorModelosController::FAMILIAS[$slug]['categoria']);
            $lineas[] = '';
            $lineas[] = '## Modelos de ' . $nombre;
            foreach ($modelos as $modelo) {
                $o = $ofertas[$modelo->id] ?? null;
                $lineas[] = '- [' . $modelo->nombre . '](' . $u($slug . '/' . $modelo->slug) . ')'
                    . ($o ? ': desde ' . $bs($o['desde']) . ', ' . $o['unidades'] . ($o['unidades'] === 1 ? ' disponible' : ' disponibles') . ' hoy' : '');
            }
        }

        $paginas = \App\Models\Page::active()->orderBy('sort_order')->get(['slug', 'title', 'content'])
            ->reject(fn ($p) => $p->esBorrador());
        if ($paginas->isNotEmpty()) {
            $lineas[] = '';
            $lineas[] = '## Información';
            foreach ($paginas as $pagina) {
                $lineas[] = '- [' . $pagina->title . '](' . $u('paginas/' . $pagina->slug) . ')';
            }
        }

        $preguntas = \App\Models\Faq::deLugar('general');
        if ($preguntas) {
            $lineas[] = '';
            $lineas[] = '## Preguntas frecuentes';
            foreach (array_slice($preguntas, 0, 12) as $f) {
                $lineas[] = '- **' . trim((string) ($f['question'] ?? '')) . '** '
                    . \App\Support\TextoEnriquecido::aTexto(str_replace("\n", ' ', (string) ($f['answer'] ?? '')));
            }
        }

        return response(implode("\n", $lineas) . "\n", 200, [
            'Content-Type'  => 'text/markdown; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'X-Robots-Tag'  => 'noindex',
        ]);
    }

    /** RFC 9116: a quién avisar de una falla de seguridad del sitio. */
    public function seguridad(): Response
    {
        $lineas = [
            'Contact: mailto:' . config('mail.casillas.seguridad'),
            'Expires: ' . now()->addYear()->startOfDay()->toIso8601ZuluString(),
            'Preferred-Languages: es, en',
            'Canonical: ' . rtrim((string) config('seo.public_url', config('app.url')), '/') . '/.well-known/security.txt',
        ];

        return response(implode("\n", $lineas) . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
