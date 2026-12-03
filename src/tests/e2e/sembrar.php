<?php

/**
 * Datos ficticios para la prueba de punta a punta de la tienda (tests/e2e/tienda.mjs). SOLO contra una base SQLite
 * de descarte: si la conexión no es sqlite o el entorno es production, no hace nada. Las claves se generan al azar y
 * se escriben en E2E_SALIDA (fuera del repo), nunca en pantalla.
 *
 *   php tests/e2e/sembrar.php   (con las variables de entorno del servidor de prueba, ver tienda.mjs)
 */

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\User;
use Illuminate\Support\Str;

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (config('database.default') !== 'sqlite' || app()->environment('production') || ! getenv('E2E_SALIDA')) {
    fwrite(STDERR, "Solo con una base SQLite de prueba y E2E_SALIDA definida.\n");
    exit(1);
}

$celular = function (string $slug, string $color, int $precio): string {
    $c = Celular::create([
        'modelo' => 'iPhone 15', 'capacidad' => '128 GB', 'color' => $color,
        'imei_1' => '35' . random_int(1000000000000, 9999999999999), 'imei_2' => '35' . random_int(1000000000000, 9999999999999),
        'numero_serie' => 'E2E' . Str::upper(Str::random(8)), 'estado_imei' => 'libre', 'procedencia' => 'EEUU',
        'precio_costo' => $precio - 1500, 'precio_venta' => $precio, 'estado' => 'disponible', 'condicion' => 'Nuevo',
    ]);
    CatalogoPublicacion::create([
        'producto_tipo' => 'celular', 'producto_id' => $c->id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
        'titulo' => "iPhone 15 128 GB {$color}", 'slug' => $slug, 'resumen' => 'Equipo de prueba (datos ficticios).',
        'condicion' => 'Nuevo', 'categoria' => 'celulares',
    ]);

    return $slug;
};

$usuario = function (string $rol): array {
    $clave = Str::random(24);
    $u = User::factory()->create(['rol' => $rol, 'email' => "e2e-{$rol}@example.test", 'name' => 'Prueba ' . ucfirst($rol), 'telefono' => '70000001', 'password' => bcrypt($clave)]);
    $u->forceFill(['email_verified_at' => now()])->save();

    return ['email' => $u->email, 'password' => $clave];
};

// WhatsApp de la tienda con un número ficticio (en la base de prueba no hay configuración)
App\Models\ConfiguracionTienda::set('whatsapp_enabled', '1');
App\Models\ConfiguracionTienda::set('whatsapp_numero', '59170000000');

file_put_contents(getenv('E2E_SALIDA'), json_encode([
    'productos' => [$celular('iphone-15-e2e-azul', 'Azul', 6500), $celular('iphone-15-e2e-negro', 'Negro', 6400), $celular('iphone-15-e2e-rosa', 'Rosa', 6300)],
    'cliente'   => $usuario('cliente'),
    'admin'     => $usuario('admin'),
], JSON_PRETTY_PRINT));

echo "Datos de prueba listos.\n";
