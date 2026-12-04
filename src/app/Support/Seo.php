<?php

namespace App\Support;

use App\Models\ConfiguracionTienda;
use App\Models\SeoPage;
use App\Support\Seo\UrlPublica;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Resuelve las metaetiquetas SEO de cada página pública.
 *
 * Prioridad del título:       SEO propio del ítem (producto/novedad) > admin (SEO por página) > valor por defecto.
 * Prioridad de la descripción: SEO propio del ítem > admin > resumen del ítem > por defecto > descripción global.
 * En plantillas, {titulo} se reemplaza por el nombre del ítem.
 *
 * Se renderiza en el servidor (app.blade.php) para que WhatsApp/Facebook/Google lean
 * las etiquetas sin ejecutar JavaScript, y el cliente las actualiza al navegar.
 */
class Seo
{
    /** El lema en una línea: «Garantía real · Compra segura y protegida · Cochabamba, Bolivia». */
    public static function lema(): string
    {
        return implode(' · ', array_column((array) config('seo.negocio.lema'), 'texto'));
    }

    /** Valores por defecto (español de Bolivia, sin afirmaciones no verificadas). */
    public const DEFAULTS = [
        'store.home'            => ['title' => 'Apple Boss — Tienda de productos Apple en Cochabamba', 'description' => 'Tienda de productos Apple en Cochabamba: iPhone, Mac, iPad, Apple Watch y accesorios, nuevos y seminuevos, con servicio técnico, garantía y asesoría en cada paso.'],
        'store.catalog'         => ['title' => 'Catálogo y precios de productos Apple en Bolivia — Apple Boss', 'description' => 'Precios en bolivianos de los equipos Apple disponibles hoy en Apple Boss Cochabamba: iPhone, Mac, iPad, Apple Watch, AirPods, accesorios y fundas MYSKIN.'],
        'hub.iphone'            => ['title' => 'Precios de iPhone en Bolivia — Apple Boss Cochabamba', 'description' => 'Precios de iPhone en Bolivia, nuevos y seminuevos, en Apple Boss Cochabamba. Todos los modelos con su ficha técnica y lo disponible hoy, revisado antes de la entrega.'],
        'hub.mac'               => ['title' => 'Precios de MacBook y Mac en Bolivia — Apple Boss Cochabamba', 'description' => 'Precios de MacBook Air, MacBook Pro y Mac en Bolivia, nuevas y seminuevas, en Apple Boss Cochabamba. Cada modelo con su ficha técnica y lo disponible hoy.'],
        'hub.ipad'              => ['title' => 'Precios de iPad en Bolivia — Apple Boss Cochabamba', 'description' => 'Precios de iPad en Bolivia, nuevos y seminuevos, en Apple Boss Cochabamba. Cada modelo con su ficha técnica y lo disponible hoy.'],
        'hub.apple-watch'       => ['title' => 'Precios de Apple Watch en Bolivia — Apple Boss Cochabamba', 'description' => 'Precios de Apple Watch en Bolivia, nuevos y seminuevos, en Apple Boss Cochabamba. Cada modelo con su ficha técnica y lo disponible hoy.'],
        'hub.airpods'           => ['title' => 'Precios de AirPods en Bolivia — Apple Boss Cochabamba', 'description' => 'Precios de AirPods en Bolivia en Apple Boss Cochabamba. Cada modelo con su ficha técnica y lo disponible hoy.'],
        'hub.myskin'            => ['title' => 'Fundas MYSKIN — Apple Boss Cochabamba', 'description' => 'Fundas MYSKIN para iPhone en Apple Boss. Protección con diseño. Encuentra la funda para tu modelo.'],
        'hub.seminuevos'        => ['title' => 'iPhone y Mac seminuevos (usados) en Cochabamba — Apple Boss', 'description' => 'iPhone y Mac seminuevos en Apple Boss. Equipos revisados, con condición y estado de batería informados. Cochabamba, Bolivia.'],
        'trade-in.index'        => ['title' => 'Trade-In: cotiza tu equipo — Apple Boss Cochabamba', 'description' => 'Usa tu equipo actual como parte de pago en Apple Boss: iPhone, Mac y todo Apple, celulares Android, laptops, PC gamer, consolas y más. Cotiza en línea, sin costo y sin compromiso.'],
        'servicio-tecnico.index' => ['title' => 'Servicio técnico de iPhone y Mac en Cochabamba — Apple Boss', 'description' => 'Diagnóstico sin costo y reparación de iPhone y Mac en Apple Boss, Cochabamba: pantalla, batería, puerto de carga, tapa trasera y cámara. Pide la revisión en línea.'],
        'novedades.index'       => ['title' => 'Novedades — Apple Boss Cochabamba', 'description' => 'Lo último que publicamos en Apple Boss, Cochabamba.'],
        'store.compare'         => ['title' => 'Comparar productos — Apple Boss'],
        'store.compare.modelos' => ['title' => 'Comparar {titulo} — Apple Boss Cochabamba', 'description' => 'Compara hasta 4 modelos lado a lado: pantalla, chip, cámaras, batería y más, con los datos técnicos de Apple y el precio y stock de Apple Boss.'],
        'trade-in.confirmacion' => ['title' => 'Solicitud de Trade-In recibida — Apple Boss Cochabamba'],
        'newsletter.baja'       => ['title' => 'Darse de baja del newsletter — Apple Boss'],
        'store.product'         => ['title' => '{titulo} — Apple Boss Cochabamba', 'type' => 'product'],
        'store.modelo'          => ['title' => '{titulo}: precio y ficha técnica'],
        'novedades.show'        => ['title' => '{titulo} — Apple Boss Cochabamba', 'type' => 'article'],
        'store.page'            => ['title' => '{titulo} — Apple Boss'],
        'store.collection'      => ['title' => '{titulo} — Apple Boss Cochabamba'],
    ];

    private array $context = [];

    /**
     * Datos del ítem que se está mostrando (lo llaman los controladores de páginas dinámicas).
     * Claves: titulo, descripcion, seo_title, seo_description, imagen, noindex y canonical (las páginas de una categoría y de una colección).
     */
    public function context(array $data): void
    {
        $this->context = array_merge(
            $this->context,
            array_filter($data, fn ($v) => $v !== null && $v !== '')
        );
    }

    /** Un dato del contexto que no es una metaetiqueta (lo leen los datos estructurados). */
    public function dato(string $clave): mixed
    {
        return $this->context[$clave] ?? null;
    }

    public static function isPublicRoute(?string $name): bool
    {
        return $name !== null && array_key_exists($name, self::DEFAULTS);
    }

    public function resolve(Request $request): ?array
    {
        $route = $request->route()?->getName();
        if (! self::isPublicRoute($route)) {
            return null;
        }

        $row     = SeoPage::map()[$route] ?? [];
        $default = self::DEFAULTS[$route];
        $ctx     = $this->context;
        $site    = ConfiguracionTienda::get('seo_sitio_nombre') ?: ConfiguracionTienda::nombre();
        $item    = (string) ($ctx['titulo'] ?? '');
        $fill    = fn (?string $tpl) => $tpl === null || trim($tpl) === '' ? null : trim(str_replace('{titulo}', $item, $tpl));

        $title = $ctx['seo_title']
            ?? $fill($row['title'] ?? null)
            ?? $fill($default['title'] ?? null)
            ?? $site;

        $description = $ctx['seo_description']
            ?? $fill($row['description'] ?? null)
            ?? ($ctx['descripcion'] ?? null)
            ?? ($default['description'] ?? null)
            ?? ConfiguracionTienda::get('seo_descripcion_default');

        $image = $ctx['imagen']
            ?? ($row['og_image'] ?? null)
            ?: (ConfiguracionTienda::get('seo_og_imagen_default') ?: config('seo.og_image_default') ?: null);

        // La URL oficial siempre sale del dominio configurado, no del host de la petición:
        // si no, cada túnel/IP genera otra URL para la misma página y se rompe la indexación.
        $propia = UrlPublica::de($request->path());

        // Sin query string: los filtros no crean duplicados. Las páginas de una categoría y de una colección son la excepción (su propia URL).
        $canonical = match (true) {
            ! empty($ctx['canonical']) => self::absolute($ctx['canonical']),
            ! empty($row['canonical']) => self::absolute($row['canonical']),
            default                    => $propia,
        };

        $noindex = ! empty($row['noindex']) || ! empty($ctx['noindex']);

        return [
            'title'       => Str::limit(strip_tags($title), 120, ''),
            'description' => $description ? Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($description))), 300, '…') : null,
            'image'       => $image ? self::enDominioOficial(self::absolute($image)) : null,
            'url'         => $propia,
            'canonical'   => $canonical,
            'robots'      => $noindex ? 'noindex,nofollow' : 'index,follow',
            'type'        => $default['type'] ?? 'website',
            'site_name'   => $site,
        ];
    }

    /**
     * El título de una página por modelo en 65 caracteres como máximo: Bing avisa pasados los 70 y Google lo corta cerca
     * de los 60. Se prueba de la forma más completa a la más corta, y el nombre se compacta sin perder lo que distingue
     * al modelo (dos MacBook Pro de 13" de distinto año nunca comparten título).
     */
    public static function tituloDeModelo(string $nombre, ?float $desde = null): string
    {
        $corto = self::nombreCompacto($nombre);
        // Así lo buscan («iphone 18 pro max precio bolivia»): con «Bolivia» y, si hay stock, el precio a la vista (GSC: CTR 1 % sin él)
        $precio = $desde > 0 ? 'Bs ' . number_format($desde, 0, ',', '.') : null;

        foreach (array_filter([
            $precio ? "{$nombre} precio en Bolivia: desde {$precio}" : null,
            $precio ? "{$corto} precio en Bolivia: desde {$precio}" : null,
            $precio ? "{$corto} desde {$precio} en Bolivia" : null,
            "{$nombre}: precio en Bolivia y ficha técnica",
            "{$nombre}: precio en Bolivia",
            "{$corto}: precio en Bolivia",
            "{$corto} · Apple Boss",
        ]) as $candidato) {
            if (mb_strlen($candidato) <= 65) {
                return $candidato;
            }
        }

        return $corto;
    }

    /** El nombre sin las palabras que Apple escribe largas y todo el mundo abrevia. */
    public static function nombreCompacto(string $nombre): string
    {
        return trim(preg_replace('/\s+/u', ' ', strtr($nombre, [
            'de 11 pulgadas'             => '11″',
            'de 13 pulgadas'             => '13″',
            ' pulgadas'                  => '″',
            'GPS + Cellular'             => 'Cellular',
            'Wi‑Fi + Cellular'           => 'Cellular',  // con el guion de Apple (U+2011)
            'Wi-Fi + Cellular'           => 'Cellular',
            'dos puertos Thunderbolt 3'  => '2 puertos',
            'cuatro puertos'             => '4 puertos',
            'dos puertos'                => '2 puertos',
            'noviembre de '              => '',
            'principios de '             => '',
            'mediados de '               => '',
            'finales de '                => '',
            'Retina, '                   => '',
            'con cancelación activa de ruido' => 'ANC',
            'generación'                 => 'gen.',
        ])));
    }

    /** Convierte rutas relativas o del disco public en URL absoluta. */
    /**
     * Pasa al dominio oficial una URL que apunta a nuestro propio host (APP_URL o el host de la petición), conservando
     * ruta y ?v=. Así la og:image al compartir no queda en localhost ni en un túnel. Una URL externa (Google, etc.) no se toca.
     */
    private static function enDominioOficial(string $url): string
    {
        $oficial = rtrim(UrlPublica::de(), '/');
        foreach ([config('app.url'), request()?->getSchemeAndHttpHost()] as $propio) {
            $propio = $propio ? rtrim($propio, '/') : null;
            if ($propio && $propio !== $oficial && Str::startsWith($url, $propio . '/')) {
                return $oficial . Str::after($url, $propio);
            }
        }
        return $url;
    }

    public static function absolute(string $value): string
    {
        if (Str::startsWith($value, ['http://', 'https://'])) {
            return $value;
        }
        if (Str::startsWith($value, '/')) {
            return UrlPublica::de($value);
        }
        return Storage::disk('public')->url($value);
    }
}
