<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CargarUnidadesProveedorTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::put('tc.blue.momento', now()->toISOString());
        Cache::put('tc.blue.ultimo', 12.0);

        $this->dir = sys_get_temp_dir() . '/unid_' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*'));
        @unlink($this->dir . '/.fotos-proveedor');
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function archivo(array $unidades, array $extra = []): string
    {
        $ruta = $this->dir . '/unidades.txt'; // sin .json: el importador de listas (--dir) no lo lee como lista
        file_put_contents($ruta, json_encode($extra + ['proveedor' => 'Proveedor externo', 'condicion' => 'Seminuevo', 'unidades' => $unidades]));

        return $ruta;
    }

    private const UNIDADES = [
        ['modelo' => 'iPhone 15 Pro Max', 'capacidad' => '256 GB', 'color' => 'Negro', 'bateria' => 83, 'ciclos' => 602, 'precio' => 8300],
        ['modelo' => 'iPhone 15 Pro Max', 'capacidad' => '256 GB', 'color' => 'Negro', 'bateria' => 85, 'ciclos' => 873, 'precio' => 8300],
        ['modelo' => 'iPhone 13', 'capacidad' => '128 GB', 'color' => 'Azul Marino', 'bateria' => 73, 'precio' => 3400],
    ];

    public function test_carga_cada_unidad_a_precio_fijo_en_bs_y_no_la_repite(): void
    {
        $archivo = $this->archivo(self::UNIDADES);
        $this->artisan('catalogo:cargar-unidades-proveedor', ['archivo' => $archivo])->assertExitCode(0);

        // Dos equipos iguales con distinta batería son dos unidades
        $this->assertSame(3, Celular::where('es_proveedor', true)->count());
        $c = Celular::where('bateria', '83% 602 ciclos')->firstOrFail();
        $this->assertNull($c->costo_usd);
        $this->assertNull($c->getRawOriginal('precio_costo')); // no es nuestro capital
        $this->assertSame('Seminuevo', $c->condicion);

        // Precio fijo: no se mueve con el dólar
        Cache::memo()->put('tc.blue.ultimo', 15.0); // como lo escribe TipoDeCambio::actualizar(): por la caché con memoria
        $this->assertSame(8300.0, $c->fresh()->precio_venta);

        $pub = CatalogoPublicacion::where('producto_tipo', 'celular')->where('producto_id', $c->id)->firstOrFail();
        $this->assertTrue((bool) $pub->publicado);
        $this->assertSame('Seminuevo', $pub->condicion);
        $publicos = $pub->atributosPublicos();
        $this->assertSame(83, $publicos['salud_bateria']);
        $this->assertSame(602, $publicos['ciclos_bateria']);

        // Correrlo de nuevo no duplica
        $this->artisan('catalogo:cargar-unidades-proveedor', ['archivo' => $archivo])->assertExitCode(0);
        $this->assertSame(3, Celular::count());
        $this->assertSame(3, CatalogoPublicacion::count());
    }

    public function test_reconstruir_las_listas_de_proveedor_no_borra_las_unidades_sueltas(): void
    {
        $this->artisan('catalogo:cargar-unidades-proveedor', ['archivo' => $this->archivo(self::UNIDADES)])->assertExitCode(0);
        $ids = CatalogoPublicacion::pluck('id')->all();

        file_put_contents($this->dir . '/lista.json', json_encode(['proveedor' => 'Apple Land', 'items' => [
            ['tipo' => 'celular', 'modelo' => 'iPhone 15 Pro Max', 'capacidad' => '256 GB', 'sim' => 'chip', 'colores' => ['Negro'], 'usd' => 900],
        ]]));
        // Dos veces: la segunda borra y recrea lo de la lista
        $this->artisan('catalogo:importar-proveedor', ['--dir' => $this->dir])->assertExitCode(0);
        $this->artisan('catalogo:importar-proveedor', ['--dir' => $this->dir])->assertExitCode(0);

        $this->assertSame(3, Celular::whereNull('costo_usd')->where('proveedor', 'Proveedor externo')->count());
        $this->assertSame(1, Celular::whereNotNull('costo_usd')->count());
        $this->assertSame(3, CatalogoPublicacion::whereIn('id', $ids)->count()); // las mismas publicaciones: conservan sus fotos
    }

    public function test_con_costo_en_dolares_el_precio_y_el_costo_siguen_al_paralelo_y_las_listas_no_la_borran(): void
    {
        // Ya cargadas a precio fijo; después llega la misma lista con el costo en USD
        $this->artisan('catalogo:cargar-unidades-proveedor', ['archivo' => $this->archivo(self::UNIDADES)])->assertExitCode(0);
        $ids = CatalogoPublicacion::pluck('id')->all();

        $conCosto = self::UNIDADES;
        $conCosto[0]['costo_usd'] = 630;
        $conCosto[1]['costo_usd'] = 630;
        $archivo = $this->archivo($conCosto, ['tipo_cambio' => 12.14]);
        $this->artisan('catalogo:cargar-unidades-proveedor', ['archivo' => $archivo])->assertExitCode(0);

        // Las mismas unidades y publicaciones (no duplica, conserva las fotos)
        $this->assertSame(3, Celular::count());
        $this->assertEqualsCanonicalizing($ids, CatalogoPublicacion::pluck('id')->all());

        $c = Celular::where('bateria', '83% 602 ciclos')->sole();
        $this->assertSame(630.0, $c->costo_usd);
        $this->assertSame(53.69, $c->margen_usd);                  // 8300 / 12,14 − 630: margen propio, no el de la categoría
        $this->assertNull($c->getRawOriginal('precio_venta'));     // en Bs no se guarda, se calcula

        // Al paralelo con que se fijó sale el precio de la lista; si el dólar se mueve, precio y costo se mueven con él
        Cache::memo()->put('tc.blue.ultimo', 12.14); // como lo escribe TipoDeCambio::actualizar(): por la caché con memoria
        $this->assertSame(8300.0, $c->fresh()->precio_venta);
        $this->assertSame(7648.2, $c->fresh()->precio_costo);
        Cache::memo()->put('tc.blue.ultimo', 13.0); // como lo escribe TipoDeCambio::actualizar(): por la caché con memoria
        $this->assertSame(8900.0, $c->fresh()->precio_venta);     // 8.887,97: el precio de una unidad suelta se mueve de a Bs 50
        Cache::memo()->put('tc.blue.ultimo', 12.12);               // el paralelo baja dos centavos: sigue el precio que anotó el dueño
        $this->assertSame(8300.0, $c->fresh()->precio_venta);     // y no 8.286,32
        Cache::memo()->put('tc.blue.ultimo', 13.0);
        $this->assertSame(8190.0, $c->fresh()->precio_costo);
        // La que no trajo costo sigue a precio fijo
        $this->assertSame(3400.0, Celular::where('modelo', 'iPhone 13')->sole()->precio_venta);

        // Correrlo otra vez no cambia nada, y reconstruir las listas (dos veces) no borra las que ahora tienen costo
        $this->artisan('catalogo:cargar-unidades-proveedor', ['archivo' => $archivo])->expectsOutputToContain('actualizadas: 0')->assertExitCode(0);
        file_put_contents($this->dir . '/lista.json', json_encode(['proveedor' => 'Apple Land', 'items' => [
            ['tipo' => 'celular', 'modelo' => 'iPhone 15 Pro Max', 'capacidad' => '256 GB', 'sim' => 'chip', 'colores' => ['Negro'], 'usd' => 900],
        ]]));
        $this->artisan('catalogo:importar-proveedor', ['--dir' => $this->dir])->assertExitCode(0);
        $this->artisan('catalogo:importar-proveedor', ['--dir' => $this->dir])->assertExitCode(0);
        $this->assertSame(3, Celular::where('proveedor', 'Proveedor externo')->count());
        $this->assertSame(1, Celular::where('proveedor', 'Apple Land')->count());
        $this->assertSame(3, CatalogoPublicacion::whereIn('id', $ids)->count());
    }

    public function test_con_costo_sin_tipo_de_cambio_o_precio_bajo_el_costo_no_carga_nada(): void
    {
        $u = self::UNIDADES;
        $u[0]['costo_usd'] = 630;
        $this->artisan('catalogo:cargar-unidades-proveedor', ['archivo' => $this->archivo($u)])->assertExitCode(1);
        $u[0]['costo_usd'] = 700; // 8300 Bs a 12,14 son 683,69 USD: menos que el costo
        $this->artisan('catalogo:cargar-unidades-proveedor', ['archivo' => $this->archivo($u, ['tipo_cambio' => 12.14])])->assertExitCode(1);
        $this->assertSame(0, Celular::count());
    }

    public function test_con_un_precio_mal_escrito_no_carga_nada(): void
    {
        $malas = self::UNIDADES;
        $malas[2]['precio'] = '3.400bs';

        $this->artisan('catalogo:cargar-unidades-proveedor', ['archivo' => $this->archivo($malas)])->assertExitCode(1);
        $this->assertSame(0, Celular::count());
    }

    public function test_dry_no_carga_nada(): void
    {
        $this->artisan('catalogo:cargar-unidades-proveedor', ['archivo' => $this->archivo(self::UNIDADES), '--dry' => true])->assertExitCode(0);
        $this->assertSame(0, Celular::count());
    }
}
