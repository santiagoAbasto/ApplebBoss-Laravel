<?php

namespace App\Http\Controllers;

use App\Models\CatalogoPublicacion;
use App\Models\Faq;
use App\Models\ModeloReferencia;
use App\Support\Catalogo\OrdenModelo;
use App\Support\Seo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class HubController extends Controller
{
    public function iphone(): Response
    {
        $all      = $this->publicaciones();
        // Orden «como Apple»: modelo más nuevo primero y, dentro del modelo, más capacidad primero.
        $nuevos   = OrdenModelo::aplicar($all->where('category', 'celulares')->where('condition', 'Nuevo'));
        $usados   = OrdenModelo::aplicar($all->where('category', 'celulares')->whereIn('condition', \App\Models\CatalogoPublicacion::USADAS));
        $myskin   = $all->where('is_myskin', true)->take(4)->values();

        // Los modelos con equipos hoy, cada uno a su página. Antes eran títulos recortados («…256 GB Borgo») que
        // llevaban a una búsqueda: Google rastreaba unas 50 búsquedas en vez de las páginas de modelo.
        $deIphone = ComparadorModelosController::modelosDe('iphone');
        $conStock = ComparadorModelosController::ofertas($deIphone, ComparadorModelosController::FAMILIAS['iphone']['categoria']);
        $modelos  = $deIphone->filter(fn ($m) => isset($conStock[$m->id]))
            ->map(fn ($m) => ['nombre' => $m->nombre, 'url' => route('store.modelo', ['iphone', $m->slug])])
            ->values();

        return Inertia::render('Store/Hubs/IPhone', [
            // Las preguntas del final salen del panel (Tienda online → Preguntas frecuentes)
            'faqs'      => Faq::deLugar('iphone'),
            'nuevos'    => $nuevos->take(8)->values(),
            'usados'    => $usados->take(8)->values(),
            'myskin'    => $myskin,
            'modelos'   => $modelos->all(),
            // Todos los modelos con página propia (ficha técnica, precio y stock de hoy)
            'fichas'    => self::paginasDeModelos('iphone'),
            'totalNuevos' => $nuevos->count(),
            'totalUsados' => $usados->count(),
        ]);
    }

    public function myskin(): Response
    {
        $all    = $this->publicaciones();
        $fundas = $all->where('is_myskin', true)->values();

        $series = $fundas
            ->groupBy(fn ($p) => $this->extraerSerie($p['name'] . ' ' . implode(' ', $p['specs'])))
            ->map(fn ($items, $serie) => ['serie' => $serie, 'items' => $items->take(4)->values()->all()])
            ->filter(fn ($g) => $g['serie'] !== 'Otras')
            ->sortByDesc(fn ($g) => count($g['items']))
            ->values();

        $otras = $fundas
            ->filter(fn ($p) => $this->extraerSerie($p['name'] . ' ' . implode(' ', $p['specs'])) === 'Otras')
            ->take(4)
            ->values();

        return Inertia::render('Store/Hubs/MySkin', [
            'series'  => $series->all(),
            'otras'   => $otras,
            'total'   => $fundas->count(),
        ]);
    }

    public function seminuevos(): Response
    {
        $all      = $this->publicaciones();
        $sem      = $all->whereIn('condition', \App\Models\CatalogoPublicacion::USADAS)->values();
        $celulares = OrdenModelo::aplicar($sem->where('category', 'celulares'))->take(8)->values();
        // Una PC de otra marca también es «computadoras»: va en «Otros», no entre las Mac
        [$mac, $otros] = $sem->where('category', '!=', 'celulares')
            ->partition(fn ($p) => $p['category'] === 'computadoras' && CatalogoPublicacion::esMac($p['name']));
        // Lo que va a encontrar en el catálogo al tocar «Ver todos», no lo que cabe en la vitrina
        $enCatalogo = $sem->where('condition', 'Seminuevo')->where('available', true);

        return Inertia::render('Store/Hubs/Seminuevos', [
            'faqs'       => Faq::deLugar('seminuevos'),
            'celulares'  => $celulares,
            'mac'        => $mac->take(4)->values(),
            'otros'      => $otros->take(4)->values(),
            'conteos'    => [
                'celulares'    => $enCatalogo->where('category', 'celulares')->count(),
                'computadoras' => $enCatalogo->where('category', 'computadoras')->count(),
                'todos'        => $enCatalogo->count(),
            ],
            'total'      => $sem->count(),
        ]);
    }

    public function mac(): Response
    {
        $all  = $this->publicaciones();
        $macs = $all->where('category', 'computadoras')->filter(fn ($p) => CatalogoPublicacion::esMac($p['name']))->values();

        return Inertia::render('Store/Hubs/Mac', [
            'nuevas'  => $macs->where('condition', 'Nuevo')->take(8)->values(),
            'usadas'  => $macs->whereIn('condition', \App\Models\CatalogoPublicacion::USADAS)->take(8)->values(),
            'total'   => $macs->count(),
            'fichas'  => self::paginasDeModelos('mac'),
        ]);
    }

    /**
     * iPad, Apple Watch y AirPods, cada uno con su página (dirección → familia en la base de modelos). Antes el menú
     * llevaba a una búsqueda dentro de «Productos Apple» y Google la tomaba como copia de esa categoría.
     */
    public const HUBS_APPLE = [
        'ipad'        => ['familia' => 'ipad',    'nombre' => 'iPad'],
        'apple-watch' => ['familia' => 'watch',   'nombre' => 'Apple Watch'],
        'airpods'     => ['familia' => 'airpods', 'nombre' => 'AirPods'],
    ];

    public function apple(string $hub): Response
    {
        $config  = self::HUBS_APPLE[$hub];
        $modelos = ComparadorModelosController::modelosDe('apple')->where('familia', $config['familia'])->values();

        return Inertia::render('Store/Hubs/Apple', [
            'hub'      => ['slug' => $hub, 'nombre' => $config['nombre']],
            // Lo que hay hoy de esa familia (por el modelo de cada ficha), con lo disponible
            'products' => $this->publicaciones($modelos->pluck('id')->all())->where('available', true)->values(),
            'fichas'   => $modelos->map(fn ($m) => ['nombre' => $m->nombre, 'anio' => $m->anio, 'url' => route('store.modelo', ['apple', $m->slug])])->values()->all(),
        ]);
    }

    /** Las familias de la comparativa cuyos modelos tienen página propia: los equipos Apple. */
    public const FAMILIAS_CON_PAGINA = ['iphone', 'mac', 'apple'];

    /**
     * La página permanente de un modelo (/iphone/iphone-15-pro-max): su ficha técnica de la base de modelos y, del
     * inventario, lo que hay hoy con su precio. Sigue en pie aunque el modelo se quede sin stock.
     */
    public function modelo(string $familia, string $slug): Response|RedirectResponse
    {
        $config  = ComparadorModelosController::FAMILIAS[$familia];
        $modelos = ComparadorModelosController::modelosDe($familia);
        $modelo  = $modelos->firstWhere('slug', $slug);
        if (! $modelo) {
            // Un modelo que se sacó de la lista tuvo su página: 301 a su familia, no un 404 (Search Console: /iphone/iphone-16e)
            if (ComparadorModelosController::modelosDe($familia, soloVisibles: false)->contains('slug', $slug)) {
                return redirect($config['volver']['url'] ?? "/{$familia}", 301);
            }

            // Un celular de otra marca (el Google Pixel) tuvo su página bajo /iphone/: va a la sección Android
            return $familia === 'iphone' && ModeloReferencia::where('tipo', 'celular')->where('slug', $slug)->exists()
                ? redirect('/catalogo?categoria=celulares-android', 301)
                : abort(404);
        }
        // El iPad, el Apple Watch y los AirPods vuelven a su propia página, no a la categoría
        $hub    = $familia === 'apple' ? collect(self::HUBS_APPLE)->search(fn (array $h) => $h['familia'] === $modelo->familia) : false;
        $volver = $hub
            ? ['url' => "/{$hub}", 'nombre' => self::HUBS_APPLE[$hub]['nombre']]
            : ($config['volver'] ?? ['url' => "/{$familia}", 'nombre' => $config['nombre']]);
        $products = $this->publicaciones($modelo->id)->where('available', true)->values();
        $ofertas = ComparadorModelosController::ofertas($modelos, $config['categoria']);
        $ficha   = ComparadorModelosController::ficha($modelo, $ofertas);
        $oferta  = $ficha['oferta'];
        $specs   = $ficha['specs'];
        $titulo  = "{$modelo->nombre} en Cochabamba";

        // Lo primero que se lee es lo que se busca: el precio en Bolivia
        $descripcion = $oferta
            ? "Precio del {$modelo->nombre} en Bolivia: desde Bs " . number_format($oferta['desde'], 0, ',', '.')
                . " en Apple Boss, Cochabamba. {$oferta['unidades']} " . ($oferta['unidades'] === 1 ? 'disponible' : 'disponibles') . ' hoy'
                . ($oferta['condiciones'] ? ' (' . implode(', ', $oferta['condiciones']) . ')' : '')
            : "{$modelo->nombre}: precio en Bolivia, ficha técnica completa y disponibilidad en Apple Boss, Cochabamba";
        $resumen = collect([
            is_string($specs['tamano_pantalla'] ?? null) ? 'pantalla de ' . $specs['tamano_pantalla'] : null,
            is_string($specs['chip'] ?? null) ? 'chip ' . $specs['chip'] : null,
            is_string($specs['sistema_camaras'] ?? null) ? 'cámara ' . mb_strtolower(mb_substr($specs['sistema_camaras'], 0, 1)) . mb_substr($specs['sistema_camaras'], 1) : null,
        ])->filter()->values();
        // Google corta la descripción cerca de las 160 letras: cada dato técnico entra solo si cabe entero
        while ($resumen->isNotEmpty() && mb_strlen($descripcion . '. ' . $resumen->implode(', ') . '.') > 160) {
            $resumen->pop();
        }

        app(Seo::class)->context([
            'titulo'      => $titulo,
            'seo_title'   => Seo::tituloDeModelo($modelo->nombre, $oferta['desde'] ?? null),   // nunca más de 65 caracteres (Bing avisaba en 24 modelos)
            // Sin foto propia del modelo: la de un equipo que hoy se vende y, si no hay, la portada de la última ficha
            // que tuvo ese modelo (si no, Google y WhatsApp muestran el logo)
            'imagen'      => $ficha['imagen'] ?? data_get($products->first(), 'images.0.url_card') ?? $this->portadaAnterior($modelo->id),
            'descripcion' => $descripcion . ($resumen->isNotEmpty() ? '. ' . ucfirst($resumen->implode(', ')) : '') . '.',
            // Para los datos estructurados (App\Support\Seo\DatosEstructurados)
            'modelo'      => [
                'nombre' => $modelo->nombre, 'familia' => $familia, 'familia_nombre' => $config['nombre'], 'oferta' => $oferta,
                'hub'    => $hub ? [$volver['nombre'], $hub] : null,
            ],
        ]);

        // Los vecinos del modelo en su lista (los de su año y los de al lado), para seguir mirando
        $posicion = $modelos->search(fn ($m) => $m->id === $modelo->id);
        $otros    = $modelos->slice(max(0, min($posicion - 3, $modelos->count() - 7)), 7)->reject(fn ($m) => $m->id === $modelo->id);

        return Inertia::render('Store/Modelo', [
            'modelo'   => [...$ficha, 'titulo' => $titulo],
            'familia'  => [
                'slug'   => $familia,
                'nombre' => $config['nombre'],
                'tipo'   => $config['tipo'],
                'volver' => $volver,
            ],
            'products' => $products,
            'comparar' => route('store.compare.modelos', ['familia' => $familia, 'modelos' => $modelo->slug]),
            'otros'    => $otros->map(fn ($m) => [
                'nombre'    => $m->nombre,
                'anio'      => $m->anio,
                'url'       => route('store.modelo', [$familia, $m->slug]),
                'en_tienda' => isset($ofertas[$m->id]),
            ])->values(),
            // Las preguntas del panel para esa familia (hoy solo iPhone tiene las suyas)
            'faqs'     => Faq::deLugar($familia),
        ]);
    }

    /** Los modelos de una familia con el enlace a su página, para listarlos en su hub y en llms.txt. */
    public static function paginasDeModelos(string $familia): array
    {
        return ComparadorModelosController::modelosDe($familia)
            ->map(fn ($m) => ['nombre' => $m->nombre, 'anio' => $m->anio, 'url' => route('store.modelo', [$familia, $m->slug])])
            ->values()->all();
    }

    // ─── Privados ─────────────────────────────────────────────────────────────

    /** Sin fotos propias y sin equipos hoy: la portada de la última ficha que tuvo ese modelo. */
    private function portadaAnterior(int $modeloId): ?string
    {
        return CatalogoPublicacion::with('imagenes')->where('modelo_referencia_id', $modeloId)->has('imagenes')
            ->latest('id')->first()?->imagenes->first()?->urlCard();
    }

    /** Lo publicado hoy; con modelos (uno o una lista), solo lo de esos modelos: una lista vacía no trae nada. */
    private function publicaciones(int|array|null $modelos = null): Collection
    {
        // La ficha del modelo, precargada: la garantía de cada accesorio sale de ella (sin esto, una consulta por tarjeta)
        return CatalogoPublicacion::with(['imagenes', 'modeloReferencia:id,slug,tipo,familia,datos'])
            ->publicadoAhora()
            ->when($modelos !== null, fn ($q) => $q->whereIn('modelo_referencia_id', (array) $modelos))
            ->orderByDesc('destacado')
            ->orderBy('orden')
            ->orderByDesc('id')
            ->get()
            ->tap(fn ($pubs) => CatalogoPublicacion::precargarInventario($pubs))
            ->map(function (CatalogoPublicacion $pub) {
                $price     = $pub->precioVigente();
                $available = $pub->productoDisponible();
                return $this->serialize($pub, $price, $available);
            });
    }

    private function serialize(CatalogoPublicacion $pub, ?float $price, bool $available): array
    {
        return [
            'key'         => "{$pub->producto_tipo}:{$pub->producto_id}",
            'id'          => $pub->id,
            'name'        => $pub->titulo,
            'slug'        => $pub->slug,
            'url'         => route('store.product', $pub->slug),
            'price'       => (float) ($price ?? 0),
            'promo_price' => $pub->precioPromocionalActivo(),
            'credito'     => \App\Support\Creditos\Plan::paraFicha($pub, $price, $available),
            'promo_aniversario' => $pub->esPrecioDeAniversario(),
            'badge'       => $pub->badge,
            'category'    => $pub->categoriaPublica(),
            'condition'   => $pub->condicion,
            'garantia'    => ($g = $pub->garantiaCobertura()) ? "{$g['meses']} meses de garantía por el negocio" : null,
            'garantia_extendida' => $g['extra'] ?? 0,
            'is_myskin'   => $pub->esMyskin(),
            // Celular, iPad o MacBook: igual que el catálogo, la tarjeta muestra el precio con el vale de bienvenida
            'vale'        => \App\Support\ValeBienvenida::califica($pub->producto_tipo, $pub->titulo),
            'is_featured' => $pub->destacado,
            'available'   => $available,
            'summary'     => $pub->resumen,
            'specs'       => $this->buildSpecs($pub),
            'images'      => $pub->imagenes->map(fn ($img) => [
                'url_card'  => $img->urlCard(),
                'url_thumb' => $img->urlThumb(),
                'alt'       => $img->alt ?: $pub->titulo,
            ])->toArray(),
            // NUNCA incluir: precio_costo, imei, serial, procedencia, ganancia
        ];
    }

    private function buildSpecs(CatalogoPublicacion $pub): array
    {
        $a = $pub->atributosDeTienda();
        $specs = [];
        foreach (['tamano_caja', 'capacidad', 'almacenamiento', 'color', 'ram', 'chip', 'material', 'modelo_compatible'] as $k) {
            if (! empty($a[$k])) $specs[] = $a[$k];
        }
        return array_slice($specs, 0, 3);
    }

    private function extraerSerie(string $texto): string
    {
        $series = ['iPhone 16', 'iPhone 15', 'iPhone 14', 'iPhone 13', 'iPhone 12', 'iPhone 11', 'iPhone X', 'iPhone SE'];
        foreach ($series as $s) {
            if (str_contains($texto, $s)) return $s;
        }
        return 'Otras';
    }
}
