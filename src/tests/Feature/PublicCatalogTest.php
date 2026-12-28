<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function celularConPublicacion(array $celularOverrides = [], array $pubOverrides = []): CatalogoPublicacion
    {
        static $slugCount = 0;
        $slugCount++;

        $celular = Celular::create(array_merge([
            'modelo'       => 'iPhone de prueba',
            'capacidad'    => '128 GB',
            'color'        => 'Negro',
            'imei_1'       => fake()->unique()->numerify('###############'),
            'estado_imei'  => 'libre',
            'procedencia'  => 'Tienda',
            'precio_costo' => 4000,
            'precio_venta' => 6000,
            'estado'       => 'disponible',
        ], $celularOverrides));

        return CatalogoPublicacion::create(array_merge([
            'producto_tipo' => 'celular',
            'producto_id'   => $celular->id,
            'storefront'    => 'APPLE_BOSS',
            'publicado'     => true,
            'titulo'        => $celular->modelo . ' ' . $celular->capacidad,
            'slug'          => 'test-producto-' . $slugCount,
            'resumen'       => 'Equipo disponible.',
            'condicion'     => 'Nuevo',
            'categoria'     => 'celulares',
        ], $pubOverrides));
    }

    public function test_home_only_exposes_available_public_product_data(): void
    {
        $this->celularConPublicacion(
            ['modelo' => 'iPhone 15 Pro', 'capacidad' => '256 GB', 'color' => 'Natural', 'precio_costo' => 5000, 'precio_venta' => 7500],
            ['titulo' => 'iPhone 15 Pro']
        );
        $this->celularConPublicacion(
            ['modelo' => 'iPhone vendido', 'estado' => 'vendido'],
            ['titulo' => 'iPhone vendido', 'publicado' => true]
        );

        $response = $this->get('/');

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Store/Home')
            ->has('featured', 1)
            ->where('featured.0.name', 'iPhone 15 Pro')
            ->where('featured.0.price', 7500)
            ->missing('featured.0.imei_1')
            ->missing('featured.0.precio_costo'));
    }

    public function test_catalog_can_filter_and_search_products(): void
    {
        $this->celularConPublicacion(
            ['modelo' => 'iPhone 14 Pro Max', 'capacidad' => '512 GB', 'precio_venta' => 8200],
            ['titulo' => 'iPhone 14 Pro Max 512 GB']
        );

        $this->get('/catalogo?q=512&categoria=celulares')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Store/Catalog')
                ->has('products', 1)
                ->where('products.0.name', 'iPhone 14 Pro Max 512 GB'));
    }

    public function test_product_detail_returns_404_for_slug_not_found(): void
    {
        $this->get('/productos/slug-que-no-existe')->assertNotFound();
    }

    private function publicar(string $tipo, int $id, string $titulo, string $categoria, array $atributos, string $condicion = 'Nuevo'): CatalogoPublicacion
    {
        return CatalogoPublicacion::create([
            'producto_tipo' => $tipo, 'producto_id' => $id, 'storefront' => 'APPLE_BOSS', 'publicado' => true, 'titulo' => $titulo, 'resumen' => 'Equipo disponible.',
            'slug' => \Illuminate\Support\Str::slug($titulo), 'condicion' => $condicion, 'categoria' => $categoria, 'atributos' => $atributos,
        ]);
    }

    private function computadora(string $nombre): int
    {
        return \App\Models\Computadora::create([
            'nombre' => $nombre, 'numero_serie' => fake()->unique()->bothify('SERIE####??'), 'color' => 'Negro', 'bateria' => '100', 'ram' => '16 GB',
            'almacenamiento' => '512 GB', 'procedencia' => 'Tienda', 'precio_costo' => 5000, 'precio_venta' => 9000, 'estado' => 'disponible',
        ])->id;
    }

    public function test_la_ficha_ordena_los_datos_que_llegan_del_proveedor(): void
    {
        // El disco llega repetido y la memoria, solo en el título
        $mac = $this->publicar('computadora', $this->computadora('MACBOOK PRO M5'), 'MacBook Pro M5 2025 14" 24 GB 1 TB', 'computadoras',
            ['capacidad' => '1 TB', 'almacenamiento' => '1 TB', 'chip' => 'Apple M5']);
        $this->get("/productos/{$mac->slug}")->assertInertia(fn (Assert $page) => $page
            ->where('product.specs', ['1 TB', '24 GB de memoria unificada', 'Apple M5'])
            ->where('product.atributos.ram', '24 GB de memoria unificada')
            ->missing('product.atributos.capacidad'));

        // La caja del reloj no es su capacidad
        $reloj = new CatalogoPublicacion(['titulo' => 'Apple Watch SE 44 mm', 'atributos' => ['capacidad' => '44 mm', 'tamano_caja' => '40 mm y 44 mm']]);
        $this->assertSame(['tamano_caja' => '44 mm'], $reloj->atributosDeTienda());
        // Las API siguen igual
        $this->assertSame('44 mm', $reloj->atributosPublicos()['capacidad']);

        // Cargado sin «GB»
        $this->assertSame('512 GB', (new CatalogoPublicacion(['atributos' => ['capacidad' => '512']]))->atributosDeTienda()['capacidad']);
        $this->assertSame('iPhone 11 Pro Max 512 GB Blanco',
            \App\Support\InventarioCatalogo::titulo('celular', new Celular(['modelo' => 'IPHONE 11 PRO MAX', 'capacidad' => '512', 'color' => 'BLANCO'])));
    }

    public function test_seminuevos_cuenta_lo_que_hay_y_no_mezcla_otras_marcas_con_las_mac(): void
    {
        foreach (range(1, 10) as $n) {
            $this->celularConPublicacion(['modelo' => "iPhone 1{$n}"], ['condicion' => 'Seminuevo', 'categoria' => 'celulares']);
        }
        $this->publicar('computadora', $this->computadora('MACBOOK AIR'), 'MacBook Air M3 256 GB', 'computadoras', [], 'Seminuevo');
        $this->publicar('computadora', $this->computadora('LENOVO IDEAPAD'), 'Lenovo Ideapad Gaming 3 512 GB', 'computadoras', [], 'Seminuevo');

        $this->get('/seminuevos')->assertInertia(fn (Assert $page) => $page
            ->has('celulares', 8)
            ->where('conteos', ['celulares' => 10, 'computadoras' => 2, 'todos' => 12])
            ->has('mac', 1)->where('mac.0.name', 'MacBook Air M3 256 GB')
            ->has('otros', 1)->where('otros.0.name', 'Lenovo Ideapad Gaming 3 512 GB'));
        $this->get('/mac')->assertInertia(fn (Assert $page) => $page->where('total', 1));
        // En el catálogo la Lenovo lleva su marca, no «Mac»
        $this->get('/catalogo?categoria=computadoras')->assertInertia(fn (Assert $page) => $page
            ->where('products', fn ($p) => collect($p)->pluck('marca', 'name')->all()['Lenovo Ideapad Gaming 3 512 GB'] === 'Lenovo'));
    }
}
