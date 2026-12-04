<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * iPad, Apple Watch y AirPods pasan a tener página propia (/ipad, /apple-watch, /airpods): el menú guardado en el panel
 * enlazaba una búsqueda dentro de «Productos Apple», que Google tomaba como copia de esa categoría.
 * Y el Google Pixel deja la familia «iphone»: su página estaba bajo /iphone/ y salía entre los modelos de iPhone.
 */
return new class extends Migration
{
    private const MENU = [
        '/catalogo?categoria=productos-apple&q=ipad'    => '/ipad',
        '/catalogo?categoria=productos-apple&q=watch'   => '/apple-watch',
        '/catalogo?categoria=productos-apple&q=airpods' => '/airpods',
    ];

    public function up(): void
    {
        foreach (self::MENU as $busqueda => $pagina) {
            DB::table('nav_menu_items')->where('url', $busqueda)->update(['url' => $pagina]);
        }
        DB::table('modelos_referencia')->where('slug', 'google-pixel-11-pro')->where('familia', 'iphone')->update(['familia' => 'android']);
    }

    public function down(): void
    {
        foreach (self::MENU as $busqueda => $pagina) {
            DB::table('nav_menu_items')->where('url', $pagina)->update(['url' => $busqueda]);
        }
        DB::table('modelos_referencia')->where('slug', 'google-pixel-11-pro')->where('familia', 'android')->update(['familia' => 'iphone']);
    }
};
