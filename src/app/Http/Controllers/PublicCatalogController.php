<?php

namespace App\Http\Controllers;

use App\Models\CatalogoPublicacion;
use App\Models\CatalogCategory;
use App\Models\CatalogCollection;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\Novedad;
use App\Support\Celulares\Marcas;
use App\Models\ModeloReferencia;
use App\Models\StoreLocation;
use App\Models\StoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PublicCatalogController extends Controller
{
    // ─── Páginas públicas ─────────────────────────────────────────────────────

    public function home(): Response
    {
        $available = $this->disponibles();

        // Secciones del Home desde CMS (solo activas y en vigencia).
        // Las secciones de productos traen su propio listado ya filtrado por el backend.
        $secciones   = HomeSection::visible()->get();
        $colecciones = $this->coleccionesDeSecciones($secciones);

        $sections = $secciones->map(function (HomeSection $s) use ($available, $colecciones) {
            $settings = $s->settings ?? [];
            $limit    = HomeSection::limite($s->type, $settings['limit'] ?? null);
            // «Colección de productos»: la vitrina armada a mano en Tienda online → Colecciones
            $coleccion = $s->type === 'product_collection'
                ? $colecciones->get((int) ($settings['collection_id'] ?? 0))
                : null;

            // Cada sección de productos trae su propio listado, con la regla que comparte con el panel
            $products = in_array($s->type, HomeSection::TIPOS_CON_PRODUCTOS, true)
                ? HomeSection::filtrar($s->type, $settings, $available, $coleccion?->publicaciones->pluck('id'))->take($limit)->values()
                : null;

            // Portada grande: solo las direcciones de las fotos cargadas, nunca los nombres ni los originales
            if ($s->type === 'hero') {
                $settings['pantallas'] = \App\Services\ImagenPortadaService::urls($settings);
            }

            return [
                'id'        => $s->id,
                'type'      => $s->type,
                'label'     => $s->label,
                'settings'  => $settings,
                'products'  => $products,
                'coleccion' => $coleccion ? ['nombre' => $coleccion->name, 'url' => $coleccion->urlPublica()] : null,
            ];
        })->values();

        // Los productos que van pasando en la parte grande de arriba
        $featured = $available->sortByDesc('id')->take(8)->values();

        // FAQs — solo si la sección faq está activa
        $hasFaqSection = $sections->contains('type', 'faq');
        $faqs = $hasFaqSection
            ? Faq::deLugar('general')
            : [];

        // Servicios — solo si la sección está encendida. Las tarjetas y su botón salen de Tienda online → Servicios
        $hasServicesSection = $sections->contains('type', 'services');
        $services = $hasServicesSection
            ? StoreService::paraLaTienda()
            : [];

        // Locales — todos los encendidos, en el orden de Tienda online → Ubicaciones. Se mandan aunque la sección esté
        // apagada: también son los datos del negocio que lee Google.
        $locations = StoreLocation::paraLaTienda();

        // Novedades — solo si la sección está encendida: las más nuevas de Tienda online → Novedades
        $seccionNovedades = $secciones->firstWhere('type', 'news');
        $novedades = $seccionNovedades
            ? Novedad::paraLaTienda(HomeSection::limite('news', $seccionNovedades->settings['limit'] ?? null))
            : [];

        // Reseñas — solo si la sección está encendida, y solo las aprobadas en Tienda online → Reseñas
        $conResenas = $sections->contains('type', 'reviews');
        $resenas = $conResenas ? \App\Models\Resena::paraLaTienda() : [];

        return Inertia::render('Store/Home', [
            'sections'       => $sections,
            'featured'       => $featured,
            // Portada de aniversario: las ofertas que van pasando, solo con la promo activa
            'ofertasAniversario' => \App\Support\Aniversario::activa() ? $this->ofertasDeAniversario($available) : [],
            // Los accesos del inicio cuentan solo lo que está a la venta («3 disponibles»)
            'categories'     => $this->categoriasInicio($available),
            'totalAvailable' => $available->count(),
            'faqs'           => $faqs,
            'services'       => $services,
            'locations'      => $locations,
            'novedades'      => $novedades,
            'resenas'        => $resenas,
            // Con Google conectado, el promedio y la cantidad son los oficiales del perfil de Google
            // y siempre van los promedios de producto, entrega y atención de las compras verificadas
            'resenasResumen' => $conResenas && $resenas !== []
                ? (\App\Support\ResenasDeGoogle::resumen() ?? \App\Models\Resena::resumenPublico()) + ['aspectos' => \App\Models\Resena::promediosDeAspectos()]
                : null,
        ]);
    }

    /**
     * La oferta más barata de cada modelo (y condición) con precio de aniversario y foto: primero lo que más ahorra, y
     * entre iguales los iPhone y lo más caro (el iPhone 18 Pro Max antes que una funda).
     */
    private function ofertasDeAniversario(Collection $available, int $cuantas = 16): array
    {
        return $available
            ->filter(fn (array $p) => $p['promo_aniversario'] && $p['promo_price'] && $p['images'] !== [] && ! $p['is_myskin'])
            ->groupBy(fn (array $p) => $p['condition'] . '|' . ($p['modelo_slug'] ?? $p['name']))
            ->map(fn (Collection $grupo) => $grupo->sortBy('promo_price')->first())
            ->sortByDesc(fn (array $p) => round($p['price'] - $p['promo_price']) * 1e7 + (str_starts_with($p['name'], 'iPhone') ? 1e6 : 0) + min($p['price'], 999999))
            ->map(function (array $p) {
                $foto = collect($p['images'])->firstWhere('es_principal', true) ?? $p['images'][0];
                $url = $foto['url_medium'] ?? $foto['url_card'] ?? $foto['url_detail'];
                if (! $url) {
                    return null; // foto sin procesar todavía: la vitrina no muestra huecos
                }

                return [
                    'key'         => $p['key'],
                    'name'        => $p['name'],
                    'url'         => $p['url'],
                    'price'       => $p['price'],
                    'promo_price' => $p['promo_price'],
                    'ahorro'      => round($p['price'] - $p['promo_price'], 2),
                    'condition'   => $p['condition'],
                    'foto'        => $url,
                    'alt'         => $foto['alt'],
                ];
            })
            ->filter()
            ->take($cuantas)
            ->values()
            ->all();
    }

    public function index(Request $request): Response|\Illuminate\Http\RedirectResponse
    {
        $query     = Str::lower(trim((string) $request->string('q')));
        $category  = (string) $request->string('categoria', 'todos');
        // Las búsquedas que el menú enlazaba dentro de «Productos Apple» ya tienen su página (Google las tenía como copia de la categoría)
        if ($category === 'productos-apple' && count($request->query()) === 2
            && ($hub = ['ipad' => 'ipad', 'watch' => 'apple-watch', 'airpods' => 'airpods'][$query] ?? null)) {
            return redirect("/{$hub}", 301);
        }
        $sort      = (string) $request->string('orden', 'novedades');
        $condition = (string) $request->string('condicion', 'todos');
        $priceMin  = $request->integer('precio_min', 0);
        $priceMax  = $request->integer('precio_max', 0);
        $modelo    = is_string($request->query('modelo')) ? trim($request->query('modelo')) : '';
        // Tipo de accesorio (cargador, vidrio…): los chips de la portada de Accesorios
        $tipo      = is_string($request->query('tipo')) && isset(CatalogCategory::TIPOS_ACCESORIO[$request->query('tipo')]) ? $request->query('tipo') : '';

        // Solo publicaciones con producto disponible (no vendido/reservado)
        $all = $this->disponibles();

        $products = $all
            ->when($query, fn (Collection $items) => $items->filter(
                fn ($p) => \App\Support\Catalogo\Busqueda::coincide(
                    implode(' ', array_filter([$p['name'], $p['category_label'], ...$p['specs']])),
                    $query
                )
            ))
            ->when($category === 'fundas',                              fn (Collection $items) => $items->where('is_myskin', true))
            ->when($category !== 'todos' && $category !== 'fundas',    fn (Collection $items) => $items->where('category', $category))
            ->when($condition !== 'todos',                              fn (Collection $items) => $items->where('condition', $condition))
            ->when($priceMin > 0,                                       fn (Collection $items) => $items->where('price', '>=', $priceMin))
            ->when($priceMax > 0,                                       fn (Collection $items) => $items->where('price', '<=', $priceMax))
            ->when($modelo !== '',                                      fn (Collection $items) => $items->where('modelo_slug', $modelo))
            ->when($tipo !== '',                                        fn (Collection $items) => $items->where('tipo_accesorio', $tipo));

        // En las categorías de celulares (iPhone y Android) el orden por defecto es «como Apple»: modelo más nuevo
        // primero y, dentro del modelo, más capacidad primero. En «Todo el catálogo» y el resto, no cambia.
        $esCategoriaTelefono = in_array($category, ['celulares', 'celulares-android'], true);
        $products = match ($sort) {
            'precio-menor' => $products->sortBy('price'),
            'precio-mayor' => $products->sortByDesc('price'),
            'nombre'       => $products->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE),
            default        => $esCategoriaTelefono
                ? \App\Support\Catalogo\OrdenModelo::aplicar($products)
                : $products->sortByDesc('orden'),
        };

        $page     = max(1, $request->integer('page', 1));
        $perPage  = 24;
        $total    = $products->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page     = min($page, $lastPage);

        // La página de una categoría muestra su portada y usa su título y su descripción en Google (Categorías del panel)
        $categoria = $category !== 'todos' ? CatalogCategory::active()->where('slug', $category)->first() : null;
        // La página 2 en adelante es su propia URL canónica: si apuntara a la 1, Google descartaría lo que solo aparece ahí
        $conPagina = fn (string $url) => $page > 1 ? $url . (str_contains($url, '?') ? '&' : '?') . 'page=' . $page : $url;
        if ($categoria) {
            app(\App\Support\Seo::class)->context([
                'titulo'          => $categoria->name,
                'seo_title'       => $categoria->tituloGoogle(),
                'seo_description' => $categoria->descripcionGoogle(),
                'canonical'       => $conPagina($categoria->urlCatalogo()),
            ]);
        } elseif ($page > 1) {
            app(\App\Support\Seo::class)->context(['canonical' => $conPagina('/catalogo')]);
        }

        return Inertia::render('Store/Catalog', [
            'products'   => $products->values()->slice(($page - 1) * $perPage, $perPage)->values(),
            'categories' => $this->categoriasCatalogo($all, $category),
            'categoria'  => $categoria ? $this->portada($categoria, $all) : null,
            'filters'    => [
                ...compact('query', 'category', 'sort', 'condition', 'priceMin', 'priceMax'),
                'modelo'       => $modelo ?: null,
                'modeloNombre' => $modelo !== '' ? ModeloReferencia::where('slug', $modelo)->value('nombre') : null,
                'tipo'         => $tipo ?: null,
            ],
            'pagination' => ['current' => $page, 'last' => $lastPage, 'total' => $total],
        ]);
    }

    /**
     * La página de una colección: la vitrina que se arma a mano en Tienda online → Colecciones.
     * Muestra solo lo que sigue a la venta, en el orden que eligió el administrador.
     */
    public function coleccion(CatalogCollection $collection): Response
    {
        abort_unless($collection->active, 404);

        $disponibles = $this->disponibles();
        $productos   = $this->productosDeColeccion($collection, $disponibles, 200);

        app(\App\Support\Seo::class)->context([
            'titulo'          => $collection->name,
            'seo_title'       => $collection->tituloGoogle(),
            'seo_description' => $collection->descripcionGoogle(),
            'canonical'       => $collection->urlPublica(),
        ]);

        return Inertia::render('Store/Coleccion', [
            'coleccion' => [
                'nombre'      => $collection->name,
                'descripcion' => $collection->description,
                'url'         => $collection->urlPublica(),
            ],
            'productos' => $productos,
        ]);
    }

    public function compare(Request $request): Response
    {
        $slugsParam = (string) $request->string('slugs');
        $slugs = collect(explode(',', $slugsParam))
            ->map(fn ($s) => trim($s))
            ->filter()
            ->unique()
            ->take(3)
            ->values();

        $products = collect();
        if ($slugs->isNotEmpty()) {
            $pubs = CatalogoPublicacion::with('imagenes')
                ->publicadoAhora()
                ->whereIn('slug', $slugs->all())
                ->get();

            // Preserve order from the slugs param
            foreach ($slugs as $slug) {
                $pub = $pubs->firstWhere('slug', $slug);
                if (!$pub) continue;
                $price     = $pub->precioVigente();
                $available = $pub->productoDisponible();
                $item      = $this->serialize($pub, $price, $available);
                $products->push($item);
            }
        }

        return Inertia::render('Store/Compare', [
            'products' => $products->values(),
        ]);
    }

    public function show(string $slug): Response|\Illuminate\Http\RedirectResponse
    {
        $pub = CatalogoPublicacion::with(['imagenes', 'compatibilidades.target'])
            ->publicadoAhora()
            ->where('slug', $slug)
            ->first();

        // Un equipo vendido o despublicado: 301 a la página de su modelo (que sigue en pie), no un 404 (GSC: 9 así)
        if (! $pub) {
            // El enlace anterior de una ficha que cambió de nombre: 301 a la ficha de hoy
            $anterior = DB::table('catalogo_slugs_anteriores')->where('slug', $slug)->value('publicacion_id');
            if ($anterior && ($actual = CatalogoPublicacion::publicadoAhora()->whereKey($anterior)->value('slug'))) {
                return redirect('/productos/' . $actual, 301);
            }

            return ($destino = self::paginaDelModelo($slug)) ? redirect($destino, 301) : abort(404);
        }

        $price     = $pub->precioVigente();
        $available = $pub->productoDisponible();
        $product   = $this->serialize($pub, $price, $available);

        // Campos extra solo para PDP — no se incluyen en listados por peso
        $product['subtitulo']       = $pub->subtitulo;
        $product['description']     = $pub->descripcion;
        $product['que_incluye']     = $pub->que_incluye;
        $product['observaciones']   = $pub->observaciones;
        $product['promo_price']     = $pub->precioPromocionalActivo();
        $product['promo_badge']     = $pub->badge;
        $product['battery']         = $product['atributos']['salud_bateria'] ?? null; // del inventario, o cargada a mano
        // El número de serie y el IMEI no salen en la ficha: son del comprador y se le muestran con el pago confirmado
        $product['comparar_modelo'] = $this->compararModelo($pub);

        // SEO: el SEO propio de la publicación manda; si no, plantilla "Producto" del admin
        $principal = collect($product['images'])->firstWhere('es_principal', true) ?? ($product['images'][0] ?? null);
        app(\App\Support\Seo::class)->context([
            'titulo'          => $pub->titulo,
            'seo_title'       => $pub->seo_title,
            'seo_description' => $pub->seo_description,
            'descripcion'     => \App\Support\Seo\DescripcionProducto::de($product, $price),
            'imagen'          => $principal['url_card'] ?? null,
        ]);
        // Agrupar por family del target para el PDP
        $product['compatibilidades'] = $pub->compatibilidades
            ->filter(fn ($c) => $c->target !== null)
            ->groupBy(fn ($c) => $c->target->family)
            ->map(fn ($items) => $items->map(fn ($c) => [
                'id'   => $c->target->id,
                'name' => $c->target->name,
                'slug' => $c->target->slug,
            ])->values()->toArray())
            ->toArray();

        // Se arman solo las tarjetas que se muestran: armar las ~300 publicaciones costaba ~190 ms por ficha
        $publicadas = $this->publicadas();

        // Relacionados de la misma categoría
        $related = $this->serializar($publicadas
            ->filter(fn (CatalogoPublicacion $p) => $p->categoriaPublica() === $product['category'] && $p->slug !== $slug)
            ->take(4));

        // Cross-sell MYSKIN: si es iPhone/celular, mostrar fundas
        $crossSell = collect();
        if ($product['category'] === 'celulares') {
            $crossSell = $this->serializar($publicadas
                ->filter(fn (CatalogoPublicacion $p) => $p->esMyskin() && $p->productoDisponible())
                ->take(3));
        }

        $faqs = Faq::deLugar('producto');

        return Inertia::render('Store/Product', compact('product', 'related', 'crossSell', 'faqs') + ['factura' => config('pagos.factura')]);
    }

    // ─── API: sincronización del carrito ────────────────────────────────────────
    // Recibe [{key: "celular:123", quantity: 1}]
    // Devuelve datos vigentes del servidor. Frontend NO es autoridad de precios.
    public function syncCart(Request $request): JsonResponse
    {
        // Blindaje de entrada: como cada ítem dispara una consulta, se limita el tamaño del carrito
        // y se ignora cualquier ítem con forma inesperada (un bot no puede pedir miles de consultas
        // ni tumbar el endpoint mandando basura).
        $entrada = $request->input('items', []);
        $items = is_array($entrada) ? collect($entrada)->take(50) : collect();

        if ($items->isEmpty()) {
            if ($usuario = $request->user('cliente')) {
                \App\Support\Carritos\Recuperacion::guardar($usuario, []); // lo vació: el servidor también lo olvida
            }

            return response()->json(['items' => []]);
        }

        $result = $items->map(function ($item) {
            if (! is_array($item)) return null;

            $key = is_string($item['key'] ?? null) ? $item['key'] : '';
            [$tipo, $id] = array_pad(explode(':', $key, 2), 2, null);

            if (! $tipo || ! ctype_digit((string) $id)) return null;

            $pub = CatalogoPublicacion::with('imagenes')
                ->publicadoAhora()
                ->where('producto_tipo', $tipo)
                ->where('producto_id', (int) $id)
                ->first();

            if (! $pub) return null; // publicación eliminada o despublicada

            $available = $pub->productoDisponible();

            if (! $available) return null; // vendido o reservado: quitar del carrito

            return [
                'key'       => $key,
                'quantity'  => 1, // stock unitario
                'name'      => $pub->titulo,
                // El precio lo pone el servidor: el rebajado si la promoción está vigente, si no el del inventario
                'price'     => $pub->precioPublico(),
                'type'      => $pub->producto_tipo,
                'condition' => $pub->condicion,
                'is_myskin' => $pub->esMyskin(),
                // Celular, iPad o MacBook: el checkout muestra el vale de bienvenida (el servidor lo vuelve a decidir al crear el pedido)
                'vale'      => \App\Support\ValeBienvenida::califica($pub->producto_tipo, $pub->titulo),
                'images'    => $this->serializeImagenes($pub),
                'url'       => route('store.product', $pub->slug),
                'available' => true,
            ];
        })->filter()->values();

        // Con sesión, el carrito queda guardado para recordárselo si lo abandona (Ventas y operación → Carritos abandonados)
        if ($usuario = $request->user('cliente')) {
            \App\Support\Carritos\Recuperacion::guardar($usuario, $result->all());
        }

        return response()->json(['items' => $result]);
    }

    // ─── Colección unificada de publicaciones activas ──────────────────────────
    // Solo datos seguros para frontend público.
    // NUNCA incluir: precio_costo, ganancia, imei, serial, procedencia interna
    /** Las publicaciones disponibles, listas para el frontend (se descartan antes de armarlas: armar cuesta). */
    private function disponibles(): Collection
    {
        return $this->serializar($this->publicadas()->filter(fn (CatalogoPublicacion $pub) => $pub->productoDisponible()));
    }

    /** Las publicaciones activas como modelos, en el orden de la tienda y con su inventario precargado. */
    private function publicadas(): Collection
    {
        // Del modelo: el slug (filtro por modelo del catálogo) y, en los accesorios, la forma de su ilustración y su tipo
        // (la familia de su ficha: cargador, vidrio…), que filtra la portada de Accesorios
        $pubs = CatalogoPublicacion::with(['imagenes', 'modeloReferencia:id,slug,tipo,familia,datos'])
            ->publicadoAhora()
            ->orderByDesc('destacado')
            ->orderBy('orden')
            ->orderByDesc('id')
            ->get();

        // Inventario, reservas y stock de accesorios en pocas consultas (no una por producto)
        CatalogoPublicacion::precargarInventario($pubs);

        return $pubs;
    }

    private function serializar(Collection $pubs): Collection
    {
        return $pubs->map(fn (CatalogoPublicacion $pub) => $this->serialize($pub, $pub->precioVigente(), $pub->productoDisponible()))->values();
    }

    private function serialize(CatalogoPublicacion $pub, ?float $price, bool $available): array
    {
        return [
            'key'            => "{$pub->producto_tipo}:{$pub->producto_id}",
            'id'             => $pub->id,
            'product_id'     => $pub->producto_id,
            'type'           => $pub->producto_tipo,
            'name'           => $pub->titulo,
            'slug'           => $pub->slug,
            'url'            => route('store.product', $pub->slug),
            'price'          => (float) ($price ?? 0),
            // Precio rebajado vigente (se carga en la publicación): la tarjeta lo muestra tachando el anterior
            'promo_price'    => $pub->precioPromocionalActivo(),
            // «Precio de aniversario» en lugar de «Oferta» cuando la rebaja es la de la promo de aniversario
            'promo_aniversario' => $pub->esPrecioDeAniversario(),
            // Crédito propio (la lista publicada): debajo del precio al contado, en tarjetas y ficha. Solo equipos de la tienda
            'credito'        => \App\Support\Creditos\Plan::paraFicha($pub, $price, $available),
            // Etiqueta «Oferta · hasta agotar stock» sin precio tachado: se activa con la etiqueta (tag) «oferta» de la ficha
            'oferta'         => collect($pub->tags ?? [])->contains(fn ($t) => \Illuminate\Support\Str::slug((string) $t) === 'oferta'),
            'category'       => $pub->categoriaPublica(),
            'category_label' => $this->categoryLabel($pub),
            // La marca real del producto para la etiqueta de la tarjeta: en celulares sale de su campo `marca` (un
            // Pixel muestra «Google», no «iPhone»); en «Productos Apple» de otra marca, su fabricante.
            'marca'          => $this->marcaProducto($pub),
            'specs'          => $this->buildSpecs($pub),
            'summary'        => $pub->resumen,
            'condition'      => $pub->condicion,  // explícito, nunca inferido
            // La garantía se deriva de la condición (nunca texto a mano): 12 meses nuevo, 4 seminuevo (config/documentos).
            'garantia'          => ($g = $pub->garantiaCobertura()) ? "{$g['meses']} meses de garantía por el negocio" : null,
            'garantia_extendida' => $g['extra'] ?? 0,
            'is_myskin'      => $pub->esMyskin(),
            // Celular, iPad o MacBook: con la prop `valeBienvenida`, la tarjeta y la ficha muestran el precio con el vale
            'vale'           => \App\Support\ValeBienvenida::califica($pub->producto_tipo, $pub->titulo),
            'is_featured'    => $pub->destacado,
            'available'      => $available,
            'images'         => $this->serializeImagenes($pub),
            'modelo_slug'    => $pub->modeloReferencia?->slug,   // filtro del catálogo por modelo
            'atributos'      => $pub->atributosDeTienda(),
            // Accesorio sin foto: la ilustración de su tipo (cargador, vidrio, funda…)
            // Un accesorio se dibuja con el equipo que nombra: la funda del 15 Pro Max, con sus tres cámaras
            'visual'         => $pub->visual(),
            // Tipo de accesorio (Categorías → Accesorios): la familia de su ficha; sin ficha, «otros accesorios»
            'tipo_accesorio' => $pub->producto_tipo === 'producto_general' ? ($pub->modeloReferencia?->familia ?? 'accesorio') : null,
            // NUNCA incluir: precio_costo, imei, serial, procedencia, ganancia
        ];
    }

    /**
     * Enlace a la comparativa del modelo de la publicación, si su familia tiene comparador. Un accesorio se compara con
     * los que la comparativa muestra al entrar (el cargador certificado, con el original de 20 W y el de 40 W).
     */
    /**
     * La página del modelo de un producto que ya no se publica: por su modelo cargado o, si la publicación ya no existe
     * (slug cambiado), por el modelo cuyo slug encabeza el del producto («iphone-18-pro-max-1-tb-vino» → iphone-18-pro-max).
     */
    public static function paginaDelModelo(string $slug): ?string
    {
        // Por la ficha que tiene ese enlace o que lo tuvo antes de cambiar de nombre
        $id = CatalogoPublicacion::where('slug', $slug)
            ->orWhere('id', DB::table('catalogo_slugs_anteriores')->where('slug', $slug)->value('publicacion_id') ?? 0)
            ->value('modelo_referencia_id');

        // Sin ficha: el modelo cuyo slug —o el de un alias suyo («iPhone 17 Air» es el iPhone Air)— encabeza el del producto; gana el más largo
        $encabeza = fn (ModeloReferencia $m) => collect([$m->slug, ...array_map(fn ($alias) => Str::slug((string) $alias), (array) $m->alias)])
            ->filter(fn ($prefijo) => $prefijo !== '' && str_starts_with($slug, $prefijo . '-'))
            ->max(fn ($prefijo) => strlen($prefijo)) ?? 0;

        $hallados = collect(HubController::FAMILIAS_CON_PAGINA)
            ->flatMap(fn ($familia) => ComparadorModelosController::modelosDe($familia)->map(fn ($m) => [$familia, $m, $id ? (int) ($m->id === $id) : $encabeza($m)]))
            ->filter(fn ($par) => $par[2] > 0)
            ->sortByDesc(fn ($par) => $par[2]);

        if ($par = $hallados->first()) {
            return "/{$par[0]}/{$par[1]->slug}";
        }

        // Sin página de modelo (un modelo retirado, o un nombre que no encabeza ninguno): la página de su familia.
        // Mejor que un «no encontrada» para un enlace que Google ya conocía (GSC 30-12-2026: 6 fichas así).
        foreach (self::FAMILIA_POR_NOMBRE as $patron => $destino) {
            if (preg_match('/^(' . $patron . ')-/', $slug)) {
                return $destino;
            }
        }

        return null;
    }

    /** Con qué empieza el enlace de una ficha → la página de su familia. */
    private const FAMILIA_POR_NOMBRE = [
        'iphone'            => '/iphone',
        'ipad'              => '/ipad',
        'apple-watch'       => '/apple-watch',
        'airpods'           => '/airpods',
        'macbook|imac|mac'  => '/mac',
        'google-pixel|samsung|xiaomi|realme' => '/catalogo?categoria=celulares-android',
    ];

    private function compararModelo(CatalogoPublicacion $pub): ?array
    {
        $modelo = $pub->modeloReferencia;
        $familia = $modelo ? ComparadorModelosController::familiaDe($modelo) : null;
        if ($familia === null) {
            return null;
        }

        $config = ComparadorModelosController::FAMILIAS[$familia];
        // Un reloj se compara con relojes y unos AirPods con AirPods: «inicio» de productos Apple son solo iPad
        $otros   = $familia === 'apple' && $modelo->familia !== 'ipad'
            ? ComparadorModelosController::modelosDe('apple')->where('familia', $modelo->familia)->pluck('slug')->all()
            : ($config['inicio'] ?? []);
        $modelos = collect([$modelo->slug, ...$otros])->unique()->take(ComparadorModelosController::MAXIMO);

        return [
            'nombre' => $modelo->nombre,
            'url'    => route('store.compare.modelos', ['familia' => $familia, 'modelos' => $modelos->implode(',')]),
            'titulo' => $config['invitacion']['titulo'] ?? '¿Dudas entre modelos?',
            'texto'  => $config['invitacion']['texto'] ?? "Compara el {$modelo->nombre} con otros modelos, lado a lado.",
            'boton'  => isset($config['invitacion']) ? "Comparar {$config['nombre']}" : 'Comparar modelos',
        ];
    }

    private function serializeImagenes(CatalogoPublicacion $pub): array
    {
        return $pub->imagenes->map(fn ($img) => [
            'id'           => $img->id,
            'url_thumb'    => $img->urlThumb(),
            'url_card'     => $img->urlCard(),
            'url_medium'   => $img->urlMedium(),
            'url_detail'   => $img->urlDetail(),
            'alt'          => $img->alt ?: $pub->titulo,
            'ancho'        => $img->metadata['width'] ?? null,
            'alto'         => $img->metadata['height'] ?? null,
            'es_principal' => $img->es_principal,
            'orden'        => $img->orden,
        ])->toArray();
    }

    /** La marca que muestra la tarjeta: en celulares, su marca real (un Pixel es «Google»); en una PC, la primera palabra de su título («Lenovo»); en Apple de otra marca, su fabricante. */
    private function marcaProducto(CatalogoPublicacion $pub): ?string
    {
        if ($pub->producto_tipo === 'celular') {
            $celular = $pub->inventario();
            return $celular ? Marcas::etiqueta($celular->marca) : null;
        }

        if ($pub->producto_tipo === 'computadora' && ! CatalogoPublicacion::esMac($pub->titulo)) {
            return Str::before($pub->titulo, ' ');
        }

        if ($pub->producto_tipo === 'producto_apple' && $pub->modeloReferencia?->familia === 'otra_marca') {
            return $pub->atributos['fabricante'] ?? $pub->modeloReferencia->datos['ficha']['fabricante'] ?? null;
        }

        return null;
    }

    private function categoryLabel(CatalogoPublicacion $pub): string
    {
        if ($pub->esMyskin()) return 'MYSKIN';
        return match ($pub->categoriaPublica()) {
            'celulares'         => 'iPhone',
            'celulares-android' => 'Android',
            'computadoras'      => 'Mac',
            'productos-apple'   => 'Apple',
            default             => ucfirst($pub->subcategoria ?? $pub->categoria),
        };
    }

    private function buildSpecs(CatalogoPublicacion $pub): array
    {
        $atributos = $pub->atributosDeTienda();
        $specs = [];
        foreach (['tamano_caja', 'capacidad', 'almacenamiento', 'sim', 'color', 'ram', 'chip', 'material', 'modelo_compatible'] as $campo) {
            if (! empty($atributos[$campo])) $specs[] = $atributos[$campo];
        }
        return array_slice($specs, 0, 4);
    }

    /** Accesos del bloque «¿Qué estás buscando?» del inicio: las categorías activas marcadas para el inicio. */
    private function categoriasInicio(Collection $disponibles): array
    {
        return $this->conConteo($this->categoriasBase(CatalogCategory::forHome()->get()), $disponibles);
    }

    /**
     * Filtro «Categoría» del catálogo: todas las activas con productos a la venta (y la elegida aunque no tenga), estén
     * o no en el inicio. Así Accesorios aparece aunque se saque del inicio.
     */
    private function categoriasCatalogo(Collection $disponibles, string $elegida): array
    {
        $categorias = $this->conConteo($this->categoriasBase(CatalogCategory::active()->orderBy('sort_order')->get()), $disponibles);

        return array_values(array_filter($categorias, fn (array $c) => $c['count'] > 0 || $c['slug'] === $elegida));
    }

    /** Sin categorías en la base (instalación nueva), las de siempre. Si existen y están apagadas, se respeta. */
    private function categoriasBase(Collection $categorias): Collection
    {
        if ($categorias->isNotEmpty() || CatalogCategory::query()->exists()) {
            return $categorias;
        }

        return collect([
            ['slug' => 'celulares',       'name' => 'iPhone',        'description' => 'iPhone nuevos y seminuevos, y un asesor para ayudarte a elegir el tuyo.',           'is_myskin' => false],
            ['slug' => 'computadoras',    'name' => 'Mac',           'description' => 'Potencia para crear y trabajar.',            'is_myskin' => false],
            ['slug' => 'productos-apple', 'name' => 'Apple',         'description' => 'iPad, Watch, AirPods y más.',                'is_myskin' => false],
            ['slug' => 'fundas',          'name' => 'Fundas MYSKIN', 'description' => 'Protección con identidad propia.',           'is_myskin' => true],
            ['slug' => 'accesorios',      'name' => 'Accesorios',    'description' => 'Cargadores, vidrios, fundas, cables y más.', 'is_myskin' => false],
        ])->map(fn (array $datos) => new CatalogCategory($datos));
    }

    private function conConteo(Collection $categorias, Collection $disponibles): array
    {
        return $categorias->map(fn (CatalogCategory $cat) => [
            'slug'        => $cat->slug,
            'name'        => $cat->name,
            'description' => $cat->description,
            'myskin'      => $cat->is_myskin,
            'url'         => $cat->urlInicio(),
            'count'       => $cat->is_myskin
                ? $disponibles->where('is_myskin', true)->count()
                : $disponibles->where('category', $cat->slug)->count(),
        ])->values()->all();
    }

    /** Portada de la página de una categoría (título, texto y botón) y, en Accesorios, sus tipos para filtrar. */
    private function portada(CatalogCategory $cat, Collection $disponibles): array
    {
        $productos = $cat->is_myskin ? $disponibles->where('is_myskin', true) : $disponibles->where('category', $cat->slug);
        $tipos = $cat->slug !== 'accesorios' ? [] : collect(CatalogCategory::TIPOS_ACCESORIO)
            ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label, 'count' => $productos->where('tipo_accesorio', $key)->count()])
            ->filter(fn (array $t) => $t['count'] > 0)
            ->values()
            ->all();

        return [
            'slug'        => $cat->slug,
            'nombre'      => $cat->name,
            'titulo'      => $cat->hero_titulo ?: $cat->name,
            'descripcion' => $cat->hero_descripcion ?: $cat->description,
            'cta'         => $cat->hero_cta_label && $cat->hero_cta_url ? ['label' => $cat->hero_cta_label, 'url' => $cat->hero_cta_url] : null,
            'tipos'       => $tipos,
        ];
    }

    /** Las colecciones que usan las secciones «Colección de productos» del inicio, en una sola consulta. */
    private function coleccionesDeSecciones(Collection $secciones): Collection
    {
        $ids = $secciones
            ->where('type', 'product_collection')
            ->map(fn (HomeSection $s) => (int) (($s->settings['collection_id'] ?? 0)))
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return CatalogCollection::active()
            ->with('publicaciones:catalogo_publicaciones.id')
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');
    }

    /** Los productos de una colección, en el orden elegido y solo los que siguen a la venta. */
    private function productosDeColeccion(?CatalogCollection $coleccion, Collection $disponibles, int $limite): Collection
    {
        if (! $coleccion) {
            return collect();
        }

        return HomeSection::filtrar('product_collection', [], $disponibles, $coleccion->publicaciones->pluck('id'))
            ->take($limite)
            ->values();
    }
}
