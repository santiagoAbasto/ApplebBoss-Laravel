<?php

namespace App\Support\Seo;

use App\Models\CatalogoPublicacion;
use App\Models\Resena;
use App\Models\StoreLocation;
use App\Support\ResenasDeGoogle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Datos estructurados (JSON-LD) de las páginas públicas.
 *
 * Regla: solo se publica lo que se puede verificar. Si no hay teléfono, dirección o precio,
 * ese campo NO sale en el JSON-LD — nunca se inventa una calificación, un stock ni una reseña.
 *
 * Se imprime en el servidor (app.blade.php) para que Google lo lea sin ejecutar JavaScript.
 */
class DatosEstructurados
{
    /** Grafo JSON-LD para la ruta actual. Devuelve [] si no hay nada verificable que decir. */
    public static function paraLaPagina(?array $seo, Request $request): array
    {
        if (! $seo) {
            return [];
        }

        $ruta = $request->route()?->getName();
        $grafo = array_merge([self::negocio(), self::sitio()], self::sucursales());

        if ($ruta === 'store.product') {
            $producto = self::producto($request->route('slug') ?? $request->segment(2), $seo);
            if ($producto) {
                $grafo[] = $producto;
            }
        }

        if ($ruta === 'store.modelo' && ($modelo = self::modelo((array) app(\App\Support\Seo::class)->dato('modelo'), $seo))) {
            $grafo[] = $modelo;
        }

        if ($migas = self::migas($request, $seo)) {
            $grafo[] = $migas;
        }

        return array_values(array_filter($grafo));
    }

    /**
     * La tienda: Store (es un LocalBusiness) con el NAP real.
     *
     * La base la arma el propio modelo (`StoreLocation::datosParaGoogle`), que ya sabe
     * normalizar el teléfono a formato internacional y agrupar el horario día por día.
     * Acá solo se le encima lo del negocio (nombre, descripción, redes) y se descarta
     * la dirección si resulta no ser una calle.
     */
    public static function negocio(): array
    {
        $cfg  = (array) config('seo.negocio', []);
        $sede = self::sedePrincipal();

        $datos = $sede
            ? $sede->datosParaGoogle(StoreLocation::whatsappDeLaTiendaActivo())
            : ['@type' => 'Store'];

        $datos['@type'] = $cfg['tipo'] ?? $datos['@type'] ?? 'Store';
        $datos['@id']   = UrlPublica::de() . '#tienda';
        $datos['url']   = UrlPublica::de();
        $datos['image'] = UrlPublica::absoluta(config('seo.og_image_default'));

        if (! empty($cfg['nombre'])) {
            $datos['name'] = $cfg['nombre'];
        }

        if (! empty($cfg['descripcion'])) {
            $datos['description'] = $cfg['descripcion'];
        }

        if (! empty($cfg['lema'])) {
            $datos['slogan'] = \App\Support\Seo::lema();
        }

        if (! empty($cfg['telefono'])) {
            $datos['telephone'] = $cfg['telefono'];
        }

        $datos['address'] = self::direccion($cfg, $sede, $datos['address'] ?? []);

        $perfiles = array_values(array_filter((array) ($cfg['perfiles'] ?? [])));
        if ($perfiles) {
            $datos['sameAs'] = $perfiles;
        }

        // La zona que atiende la tienda: ayuda a que un buscador la ubique en «Apple en Cochabamba».
        if (! empty($cfg['ciudad'])) {
            $datos['areaServed'] = ['@type' => 'City', 'name' => $cfg['ciudad']];
        }

        // La calificación real de Google (promedio y cantidad oficiales) o, si no, la de las reseñas
        // publicadas en la tienda. Nunca se inventa: solo se publica con al menos una reseña real.
        $resumen = ResenasDeGoogle::resumen() ?: Resena::resumenPublico();
        if ((int) ($resumen['total'] ?? 0) >= 1 && (float) ($resumen['promedio'] ?? 0) > 0) {
            $datos['aggregateRating'] = [
                '@type'       => 'AggregateRating',
                'ratingValue' => (string) $resumen['promedio'],
                'reviewCount' => (int) $resumen['total'],
                'bestRating'  => '5',
                'worstRating' => '1',
            ];
        }

        return array_filter($datos, fn ($v) => $v !== null && $v !== []);
    }

    /** Las demás sucursales encendidas: cada local físico es un negocio propio para Google. */
    public static function sucursales(): array
    {
        $whatsapp = StoreLocation::whatsappDeLaTiendaActivo();

        return self::sedesActivas()->skip(1)
            ->map(fn (StoreLocation $s) => $s->datosParaGoogle($whatsapp) + [
                '@id'  => UrlPublica::de() . '#tienda-' . $s->id,
                'url'  => UrlPublica::de(),
            ])
            ->values()
            ->all();
    }

    /** La dirección publicada: la del panel, con la calle de `seo.negocio` si la hay. */
    private static function direccion(array $cfg, ?StoreLocation $sede, array $base): array
    {
        $ciudad = $cfg['ciudad'] ?: ($sede->city ?? null);
        $calle  = $cfg['calle'] ?: self::calleReal($sede, $ciudad);

        return array_filter([
            '@type'           => 'PostalAddress',
            'streetAddress'   => $calle,
            'addressLocality' => $ciudad ?: ($base['addressLocality'] ?? null),
            'addressRegion'   => $cfg['region'] ?? null,
            'addressCountry'  => $base['addressCountry'] ?? ($cfg['pais'] ?? 'BO'),
        ]);
    }

    private static function sedesActivas()
    {
        return Cache::remember(
            'seo.sedes',
            600,
            fn () => StoreLocation::where('active', true)->orderBy('sort_order')->orderBy('id')->get()
        );
    }

    private static function sedePrincipal(): ?StoreLocation
    {
        return self::sedesActivas()->first();
    }

    /**
     * La dirección del local, solo si de verdad es una dirección.
     *
     * En la base hoy dice «Cochabamba, Bolivia»: eso es la ciudad y el país, no una calle.
     * Publicarlo como `streetAddress` sería darle a Google un dato falso, así que se descarta.
     * Cuando la tienda cargue la dirección real, esta misma función la deja pasar sola.
     */
    private static function calleReal(?StoreLocation $sede, ?string $ciudad): ?string
    {
        $direccion = trim((string) ($sede->address ?? ''));

        if ($direccion === '') {
            return null;
        }

        $sobrante = str_ireplace(
            array_filter([$ciudad, $sede->city ?? null, $sede->country ?? null, 'Bolivia']),
            ' ',
            $direccion
        );

        // Si al sacarle la ciudad y el país no queda nada, no había dirección de calle
        return trim($sobrante, " \t\n\r,.-") === '' ? null : $direccion;
    }

    /**
     * El sitio, para que Google entienda la entidad. Sin SearchAction: Google retiró el cuadro de búsqueda de sitelinks
     * (2024) y su plantilla `?q={search_term_string}` solo le daba una URL bloqueada por robots.txt.
     */
    public static function sitio(): array
    {
        return [
            '@type' => 'WebSite',
            '@id'   => UrlPublica::de() . '#sitio',
            'url'   => UrlPublica::de(),
            'name'  => config('seo.negocio.nombre', 'Apple Boss'),
            'alternateName' => ['AppleBoss', 'Apple Boss Cochabamba'],
            'inLanguage' => 'es-BO',
            'publisher'  => ['@id' => UrlPublica::de() . '#tienda'],
        ];
    }

    /**
     * Un producto publicado, con precio y disponibilidad reales del inventario.
     * Si el producto no existe o no está publicado, no se emite nada.
     */
    public static function producto(?string $slug, array $seo): ?array
    {
        if (blank($slug)) {
            return null;
        }

        $pub = CatalogoPublicacion::publicadoAhora()->where('slug', $slug)->first();
        if (! $pub) {
            return null;
        }

        $precio      = $pub->precioPublico();
        $disponible  = $pub->productoDisponible();

        $datos = [
            '@type'       => 'Product',
            '@id'         => UrlPublica::de('productos/' . $pub->slug) . '#producto',
            'name'        => $pub->titulo,
            'url'         => UrlPublica::de('productos/' . $pub->slug),
            'description' => $seo['description'] ?? $pub->resumen,
            'image'       => $seo['image'] ?? null,
            'brand'       => ($marca = $pub->marca ?: DescripcionProducto::marcaPorNombre($pub->titulo)) ? ['@type' => 'Brand', 'name' => $marca] : null,
            'category'    => $pub->categoria,
            // El mismo identificador que lleva la lista para Meta («celular-471»): nunca el IMEI ni la serie
            'sku'         => \App\Support\Meta\Conversiones::idContenido((string) $pub->producto_tipo, (int) $pub->producto_id),
            'color'       => is_string($pub->atributos['color'] ?? null) ? $pub->atributos['color'] : null,
            // Nuevo vs seminuevo: es un dato comercial verificable y a Google le importa
            'itemCondition' => match (mb_strtolower((string) $pub->condicion)) {
                'nuevo'      => 'https://schema.org/NewCondition',
                'seminuevo'  => 'https://schema.org/UsedCondition',
                'reacondicionado' => 'https://schema.org/RefurbishedCondition',
                default      => null,
            },
        ];

        if ($precio > 0) {
            $datos['offers'] = array_filter([
                '@type'         => 'Offer',
                'url'           => UrlPublica::de('productos/' . $pub->slug),
                'price'         => number_format((float) $precio, 2, '.', ''),
                'priceCurrency' => 'BOB',
                'availability'  => $disponible
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'itemCondition' => $datos['itemCondition'],
                'seller'        => ['@id' => UrlPublica::de() . '#tienda'],
                'shippingDetails'         => self::envio(),
                'hasMerchantReturnPolicy' => self::devoluciones(),
            ]);
        }

        return array_filter($datos, fn ($v) => $v !== null && $v !== []);
    }

    /**
     * El envío, tal como lo cobra el checkout (config/envios.php): se publica solo cuando todas las entregas a domicilio
     * cuestan lo mismo (hoy, sin costo a todo el país). Los días de viaje salen de los plazos escritos («2 a 5 días hábiles»).
     * shortcut: una sola tarifa para toda Bolivia; si un destino pasa a costar distinto no se publica nada, y toca emitir una tarifa por región.
     */
    private static function envio(): ?array
    {
        $destinos = config('envios.envio.habilitado') ? collect((array) config('envios.envio.destinos')) : collect();
        $delivery = (bool) config('envios.delivery.habilitado');
        $costos   = $destinos->pluck('costo')->when($delivery, fn ($c) => $c->push(config('envios.delivery.costo')))->map(fn ($c) => (float) $c);
        if ($costos->isEmpty() || $costos->unique()->count() !== 1) {
            return null;
        }

        preg_match_all('/\d+/', $destinos->pluck('plazo')->implode(' '), $dias);
        $dias        = array_map('intval', $dias[0]);
        $preparacion = (array) config('envios.preparacion_dias');
        $cantidad    = fn (int $min, int $max) => ['@type' => 'QuantitativeValue', 'minValue' => $min, 'maxValue' => $max, 'unitCode' => 'DAY'];

        return array_filter([
            '@type'               => 'OfferShippingDetails',
            'shippingRate'        => ['@type' => 'MonetaryAmount', 'value' => number_format($costos->first(), 2, '.', ''), 'currency' => 'BOB'],
            'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'BO'],
            // El delivery en la ciudad llega el mismo día; el courier, en los días de su plazo
            'deliveryTime'        => ($delivery || $dias) && count($preparacion) === 2 ? [
                '@type'        => 'ShippingDeliveryTime',
                'handlingTime' => $cantidad((int) $preparacion[0], (int) $preparacion[1]),
                'transitTime'  => $cantidad($delivery || ! $dias ? 0 : min($dias), $dias ? max($dias) : 0),
            ] : null,
        ]);
    }

    /**
     * Devoluciones: lo que dice la página «Garantía, cambios y devoluciones». Sin `envios.devoluciones.categoria` no se
     * declara nada.
     */
    private static function devoluciones(): ?array
    {
        $categoria = config('envios.devoluciones.categoria');

        return $categoria ? [
            '@type'                => 'MerchantReturnPolicy',
            'applicableCountry'    => 'BO',
            'returnPolicyCategory' => 'https://schema.org/' . $categoria,
            'merchantReturnLink'   => UrlPublica::de((string) config('envios.devoluciones.pagina', 'paginas/garantia')),
        ] : null;
    }

    /**
     * La página de un modelo (/iphone/iphone-15-pro-max). Es un producto solo cuando hoy hay equipos a la venta: el
     * precio «desde» y la cantidad salen del inventario. Sin stock no se emite nada: no se inventa una oferta.
     */
    public static function modelo(array $modelo, array $seo): ?array
    {
        if (empty($modelo['oferta']['desde']) || empty($modelo['nombre'])) {
            return null;
        }

        return array_filter([
            '@type'       => 'Product',
            '@id'         => $seo['url'] . '#modelo',
            'name'        => $modelo['nombre'],
            'url'         => $seo['url'],
            'description' => $seo['description'] ?? null,
            'image'       => $seo['image'] ?? null,
            'brand'       => ['@type' => 'Brand', 'name' => 'Apple'],
            // AggregateOffer necesita lowPrice Y highPrice (Google marca «falta highPrice» si no está). Si hay un solo
            // precio, highPrice = lowPrice (válido). «hasta» sale de la oferta; si no vino, se usa «desde».
            'offers'      => [
                '@type'         => 'AggregateOffer',
                'priceCurrency' => 'BOB',
                'lowPrice'      => number_format((float) $modelo['oferta']['desde'], 2, '.', ''),
                'highPrice'     => number_format((float) ($modelo['oferta']['hasta'] ?? $modelo['oferta']['desde']), 2, '.', ''),
                'offerCount'    => (int) $modelo['oferta']['unidades'],
                'availability'  => 'https://schema.org/InStock',
                'seller'        => ['@id' => UrlPublica::de() . '#tienda'],
            ],
        ]);
    }

    /** Migas de pan: ayudan a Google a entender la jerarquía y salen en el resultado. */
    public static function migas(Request $request, array $seo): ?array
    {
        $ruta = $request->route()?->getName();

        $mapa = [
            'store.catalog'  => [['Catálogo', 'catalogo']],
            'hub.iphone'     => [['iPhone', 'iphone']],
            'hub.mac'        => [['Mac', 'mac']],
            'hub.ipad'       => [['iPad', 'ipad']],
            'hub.apple-watch' => [['Apple Watch', 'apple-watch']],
            'hub.airpods'    => [['AirPods', 'airpods']],
            'hub.myskin'     => [['Fundas MYSKIN', 'myskin']],
            'hub.seminuevos' => [['Seminuevos', 'seminuevos']],
            'novedades.index'=> [['Novedades', 'novedades']],
            'trade-in.index' => [['Trade-In', 'trade-in']],
            'servicio-tecnico.index' => [['Servicio técnico', 'servicio-tecnico']],
        ];

        $ruta_migas = $mapa[$ruta] ?? null;

        if ($ruta === 'store.product') {
            // El nombre del producto, no el título SEO con la marca pegada atrás
            $slug = $request->route('slug') ?? $request->segment(2);
            $nombre = CatalogoPublicacion::publicadoAhora()->where('slug', $slug)->value('titulo')
                ?? $seo['title'] ?? 'Producto';

            $ruta_migas = [
                ['Catálogo', 'catalogo'],
                [$nombre, ltrim($request->path(), '/')],
            ];
        }

        if ($ruta === 'store.modelo' && ($modelo = app(\App\Support\Seo::class)->dato('modelo'))) {
            $ruta_migas = [
                // Un iPad, un Apple Watch o unos AirPods cuelgan de su propia página; el resto de «productos Apple», del catálogo
                $modelo['hub'] ?? ($modelo['familia'] === 'apple' ? ['Catálogo', 'catalogo'] : [$modelo['familia_nombre'], $modelo['familia']]),
                [$modelo['nombre'], ltrim($request->path(), '/')],
            ];
        }

        if (! $ruta_migas) {
            return null;
        }

        $items = [[
            '@type'    => 'ListItem',
            'position' => 1,
            'name'     => 'Inicio',
            'item'     => UrlPublica::de(),
        ]];

        foreach ($ruta_migas as $i => [$nombre, $path]) {
            $items[] = [
                '@type'    => 'ListItem',
                'position' => $i + 2,
                'name'     => $nombre,
                'item'     => UrlPublica::de($path),
            ];
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    /** El JSON listo para imprimir dentro de <script type="application/ld+json">. */
    public static function json(?array $seo, Request $request): ?string
    {
        $grafo = self::paraLaPagina($seo, $request);

        if ($grafo === []) {
            return null;
        }

        return json_encode(
            ['@context' => 'https://schema.org', '@graph' => $grafo],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }
}
