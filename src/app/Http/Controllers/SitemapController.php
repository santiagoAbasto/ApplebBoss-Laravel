<?php

namespace App\Http\Controllers;

use App\Models\CatalogCategory;
use App\Models\CatalogoPublicacion;
use App\Models\Page;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class SitemapController extends Controller
{
    public function index(): Response
    {
        // El sitemap SIEMPRE usa el dominio oficial: si usara el host de la petición,
        // cada túnel publicaría un sitemap distinto para el mismo sitio.
        $base = \App\Support\Seo\UrlPublica::base();

        // Publicaciones activas — solo slug + updated_at, mínima query
        $products = CatalogoPublicacion::publicadoAhora()
            ->select('slug', 'updated_at')
            ->orderByDesc('updated_at')
            ->get();

        // Páginas CMS activas
        // Un texto legal en borrador (con un dato por confirmar) no se le muestra a Google
        $pages = Page::active()
            ->select('slug', 'content', 'updated_at')
            ->get()
            ->reject(fn (Page $p) => $p->esBorrador());

        $urls = collect();

        // Inicio, catálogo, hubs y categorías cambian cuando cambia lo publicado: esa es su fecha real.
        // Antes todas llevaban «ahora», y con una fecha que nunca es cierta Google deja de mirarla.
        $ultimoCambio = optional($products->first()?->updated_at)->toAtomString();

        // Home
        $urls->push(['loc' => $base . '/', 'priority' => '1.0', 'changefreq' => 'daily',   'lastmod' => $ultimoCambio]);

        // Catálogo
        $urls->push(['loc' => $base . '/catalogo', 'priority' => '0.9', 'changefreq' => 'daily', 'lastmod' => $ultimoCambio]);

        // Hubs fijos + Trade-In
        foreach (['/iphone', '/mac', '/ipad', '/apple-watch', '/airpods', '/seminuevos', '/myskin', '/trade-in', '/servicio-tecnico'] as $hub) {
            $urls->push(['loc' => $base . $hub, 'priority' => '0.8', 'changefreq' => 'weekly', 'lastmod' => $ultimoCambio]);
        }

        // Novedades: solo con alguna publicada e indexable (sin ellas, la página es un aviso)
        if (\App\Models\Novedad::published()->where('indexable', true)->exists()) {
            $urls->push(['loc' => $base . '/novedades', 'priority' => '0.7', 'changefreq' => 'weekly', 'lastmod' => $ultimoCambio]);
        }

        // Comparativas de modelos (una por familia con base de modelos de referencia)
        foreach (array_keys(ComparadorModelosController::FAMILIAS) as $familia) {
            $urls->push(['loc' => $base . '/comparar/' . $familia, 'priority' => '0.7', 'changefreq' => 'weekly']);
        }

        // La página de cada modelo (ficha técnica + lo que hay hoy): cambia cuando cambia lo publicado de ese modelo
        $cambioPorModelo = CatalogoPublicacion::publicadoAhora()->whereNotNull('modelo_referencia_id')
            ->selectRaw('modelo_referencia_id, max(updated_at) as cambio')->groupBy('modelo_referencia_id')->pluck('cambio', 'modelo_referencia_id');
        foreach (\App\Http\Controllers\HubController::FAMILIAS_CON_PAGINA as $familia) {
            foreach (ComparadorModelosController::modelosDe($familia) as $modelo) {
                $urls->push([
                    'loc'        => $base . "/{$familia}/{$modelo->slug}",
                    'priority'   => isset($cambioPorModelo[$modelo->id]) ? '0.8' : '0.6',
                    'changefreq' => 'weekly',
                    'lastmod'    => Carbon::parse($cambioPorModelo[$modelo->id] ?? $modelo->updated_at)->toAtomString(),
                ]);
            }
        }

        // Páginas de las categorías con productos publicados: su portada y su título en Google (Tienda online → Categorías)
        $categoriasConProductos = CatalogoPublicacion::publicadoAhora()->distinct()->pluck('categoria')->flip();
        foreach (CatalogCategory::active()->orderBy('sort_order')->get() as $categoria) {
            if (isset($categoriasConProductos[$categoria->slug])) {
                $urls->push(['loc' => $base . $categoria->urlCatalogo(), 'priority' => '0.8', 'changefreq' => 'daily', 'lastmod' => $ultimoCambio]);
            }
        }

        // Colecciones activas con al menos un producto a la venta (Tienda online → Colecciones)
        foreach (\App\Models\CatalogCollection::active()->orderBy('sort_order')->get() as $coleccion) {
            $enVenta = $coleccion->publicaciones()->publicadoAhora()->get();
            CatalogoPublicacion::precargarInventario($enVenta);
            if ($enVenta->contains(fn (CatalogoPublicacion $pub) => $pub->productoDisponible())) {
                $urls->push(['loc' => $base . $coleccion->urlPublica(), 'priority' => '0.7', 'changefreq' => 'daily', 'lastmod' => Carbon::parse($coleccion->updated_at)->toAtomString()]);
            }
        }

        // Novedades publicadas e indexables
        foreach (\App\Models\Novedad::published()->where('indexable', true)->get(['slug', 'updated_at']) as $nov) {
            $urls->push([
                'loc'        => $base . '/novedades/' . $nov->slug,
                'priority'   => '0.6',
                'changefreq' => 'monthly',
                'lastmod'    => Carbon::parse($nov->updated_at)->toAtomString(),
            ]);
        }

        // Páginas CMS
        foreach ($pages as $page) {
            $urls->push([
                'loc'        => $base . '/paginas/' . $page->slug,
                'priority'   => '0.5',
                'changefreq' => 'monthly',
                'lastmod'    => Carbon::parse($page->updated_at)->toAtomString(),
            ]);
        }

        // Productos (PDP)
        foreach ($products as $pub) {
            $urls->push([
                'loc'        => $base . '/productos/' . $pub->slug,
                'priority'   => '0.7',
                'changefreq' => 'weekly',
                'lastmod'    => Carbon::parse($pub->updated_at)->toAtomString(),
            ]);
        }

        // Respeta "Ocultar de Google" del admin (SEO por página): páginas fijas por ruta y plantillas por prefijo
        $noindex = collect(\App\Models\SeoPage::map())->filter(fn ($p) => ! empty($p['noindex']))->keys();
        $prefijos = ['store.product' => '/productos/', 'novedades.show' => '/novedades/', 'store.page' => '/paginas/', 'store.compare.modelos' => '/comparar/', 'store.catalog' => '/catalogo?', 'store.collection' => '/coleccion/'];
        $fijas = \App\Models\SeoPage::whereIn('page_key', $noindex)->where('tipo', 'pagina')->pluck('path')->all();
        $urls = $urls->reject(function (array $u) use ($base, $noindex, $prefijos, $fijas) {
            $path = substr($u['loc'], strlen($base)) ?: '/';
            if (in_array($path, $fijas, true)) return true;
            foreach ($prefijos as $key => $prefijo) {
                if ($noindex->contains($key) && str_starts_with($path, $prefijo) && $path !== rtrim($prefijo, '/')) return true;
            }
            return false;
        });

        $rows = $urls->map(function (array $u) {
            $lastmod = ! empty($u['lastmod']) ? "\n        <lastmod>{$u['lastmod']}</lastmod>" : '';
            return
                "    <url>\n" .
                "        <loc>" . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n" .
                "        <changefreq>{$u['changefreq']}</changefreq>\n" .
                "        <priority>{$u['priority']}</priority>" .
                $lastmod . "\n" .
                "    </url>";
        })->implode("\n");

        $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n" .
               "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n" .
               $rows . "\n" .
               "</urlset>\n";

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
