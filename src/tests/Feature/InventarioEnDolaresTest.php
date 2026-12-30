<?php

namespace Tests\Feature;

use App\Http\Controllers\CelularController;
use App\Models\Celular;
use App\Models\ProductoApple;
use App\Models\User;
use App\Support\SinCostos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Equipos propios comprados en dólares: el costo y la ganancia quedan en USD y el precio en Bs sigue al paralelo,
 * como las unidades de proveedor. Lo comprado en Bs sigue igual que siempre.
 */
class InventarioEnDolaresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dolar(12.0);
    }

    /** Fija el paralelo sin salir a internet, por la caché con memoria (como TipoDeCambio::actualizar). */
    private function dolar(float $bs): void
    {
        Cache::memo()->put('tc.blue.ultimo', $bs, now()->addDay());
        Cache::memo()->put('tc.blue.venta', 0, now()->addDay());
        Cache::memo()->put('tc.blue.momento', now()->toIso8601String(), now()->addDay());
    }

    private function admin(): User
    {
        return User::factory()->create(['rol' => 'admin']);
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'modelo'       => 'iPhone 15 Pro',
            'marca'        => 'iphone',
            'capacidad'    => '256 GB',
            'color'        => 'Natural',
            'bateria'      => '88',
            'imei_1'       => '111111111111111',
            'estado_imei'  => 'libre',
            'procedencia'  => 'Compra en dólares',
            'precio_costo' => 0,
            'precio_venta' => 0,
            'estado'       => 'disponible',
            'condicion'    => 'Seminuevo',
            'moneda'       => 'USD',
            'costo_usd'    => 500,
            'venta_usd'    => 620,
        ], $cambios);
    }

    public function test_se_carga_en_dolares_y_el_precio_en_bs_sigue_al_dolar(): void
    {
        $this->actingAs($this->admin())->post(route('admin.celulares.store'), $this->datos())
            ->assertSessionHasNoErrors()->assertRedirect();

        $c = Celular::sole();
        $this->assertFalse((bool) $c->es_proveedor);
        $this->assertTrue($c->enDolares());
        $this->assertSame(500.0, $c->costo_usd);
        $this->assertSame(120.0, $c->margen_usd); // la ganancia queda fija en dólares
        // La foto en Bs de hoy queda guardada para lo que lee la base directo: costo al centavo, venta de a Bs 50
        $this->assertEquals(6000, $c->getRawOriginal('precio_costo'));
        $this->assertEquals(7450, $c->getRawOriginal('precio_venta')); // 620 × 12 = 7.440 → 7.450
        $this->assertSame(7450.0, $c->precio_venta);

        $this->dolar(13.0);
        $c = Celular::find($c->id);
        $this->assertSame(6500.0, $c->precio_costo);  // 500 × 13
        $this->assertSame(8050.0, $c->precio_venta);  // 620 × 13 = 8.060 → 8.050
    }

    public function test_se_edita_en_dolares_y_se_vuelve_a_bolivianos(): void
    {
        $admin = $this->admin();
        $c = Celular::create(array_diff_key($this->datos(['precio_costo' => 5000, 'precio_venta' => 6500]), array_flip(['moneda', 'costo_usd', 'venta_usd'])));

        $this->actingAs($admin)->put(route('admin.celulares.update', $c), $this->datos(['costo_usd' => 400, 'venta_usd' => 480.5]))
            ->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame(400.0, $c->costo_usd);
        $this->assertSame(80.5, $c->margen_usd);
        $this->assertSame(5750.0, $c->precio_venta); // 480,5 × 12 = 5.766 → 5.750

        $this->actingAs($admin)->put(route('admin.celulares.update', $c), $this->datos(['moneda' => 'BOB', 'precio_costo' => 5100, 'precio_venta' => 6300]))
            ->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertNull($c->costo_usd);
        $this->assertNull($c->margen_usd);
        $this->assertSame(6300.0, $c->precio_venta);
        $this->assertSame(5100.0, $c->precio_costo);
    }

    public function test_un_producto_apple_tambien_se_carga_en_dolares(): void
    {
        $this->actingAs($this->admin())->post(route('admin.productos-apple.store'), [
            'modelo' => 'iPad Air M3', 'capacidad' => '128 GB', 'color' => 'Azul', 'bateria' => '-', 'procedencia' => 'EEUU',
            'precio_costo' => 0, 'precio_venta' => 0, 'estado' => 'disponible', 'condicion' => 'Seminuevo',
            'moneda' => 'USD', 'costo_usd' => 400, 'venta_usd' => 470,
        ])->assertSessionHasNoErrors();

        $p = ProductoApple::sole();
        $this->assertSame(70.0, $p->margen_usd);
        $this->assertSame(5650.0, $p->precio_venta); // 470 × 12 = 5.640 → 5.650
    }

    public function test_la_venta_no_puede_quedar_bajo_el_costo(): void
    {
        $this->actingAs($this->admin())->post(route('admin.celulares.store'), $this->datos(['venta_usd' => 450]))
            ->assertSessionHasErrors(['venta_usd' => 'El precio de venta no puede ser menor al costo.']);
        $this->assertSame(0, Celular::count());
    }

    public function test_sin_dolar_del_dia_no_se_guarda_en_dolares(): void
    {
        Cache::flush();
        Cache::memo()->forget('tc.blue.ultimo');
        Cache::memo()->forget('tc.blue.momento');
        config(['pagos.binance.tasa_bob' => 0]);
        Http::fake(['*' => Http::response([], 500)]);

        $this->actingAs($this->admin())->post(route('admin.celulares.store'), $this->datos())->assertSessionHasErrors('costo_usd');
        $this->assertSame(0, Celular::count());
    }

    public function test_uno_propio_con_costo_en_dolares_pero_sin_ganancia_sigue_en_bs(): void
    {
        $c = Celular::create(array_diff_key($this->datos(['precio_costo' => 5000, 'precio_venta' => 6500, 'costo_usd' => 410]), array_flip(['moneda', 'venta_usd'])));
        $c->refresh();

        $this->assertFalse($c->enDolares());
        $this->assertSame(6500.0, $c->precio_venta);
        $this->assertSame(5000.0, $c->precio_costo);
    }

    public function test_el_vendedor_ve_el_precio_de_hoy_pero_no_los_dolares(): void
    {
        $this->actingAs($this->admin())->post(route('admin.celulares.store'), $this->datos());
        $this->dolar(13.0);
        $vendedor = User::factory()->create(['rol' => 'vendedor']);

        $this->actingAs($vendedor)->get(route('vendedor.productos.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('productos.data.0.precio_venta', 8050)
                ->missing('productos.data.0.costo_usd')
                ->missing('productos.data.0.margen_usd')
                ->missing('productos.data.0.precio_costo'));

        $limpio = SinCostos::purgar(Celular::sole());
        $this->assertArrayNotHasKey('costo_usd', $limpio);
        $this->assertArrayNotHasKey('margen_usd', $limpio);
    }

    public function test_lo_que_entra_en_permuta_vuelve_a_bolivianos(): void
    {
        [$datos] = app(CelularController::class)->validarPermuta(array_diff_key($this->datos(['precio_costo' => 3000, 'precio_venta' => 4000, 'sim' => 'fisico', 'numero_serie' => 'SNUSD01', 'bateria' => '90']), ['estado' => true]));

        $this->assertNull($datos['costo_usd']);
        $this->assertNull($datos['margen_usd']);
        $this->assertSame('permuta', $datos['estado']);
    }

    public function test_la_importacion_del_proveedor_no_toca_los_propios_en_dolares(): void
    {
        $this->actingAs($this->admin())->post(route('admin.celulares.store'), $this->datos(['modelo' => 'iPhone 16', 'capacidad' => '128 GB']));
        $propio = Celular::sole();

        $dir = sys_get_temp_dir() . '/prov_usd_' . uniqid();
        mkdir($dir);
        file_put_contents($dir . '/a.json', json_encode(['proveedor' => 'Proveedor de prueba', 'items' => [
            ['tipo' => 'celular', 'modelo' => 'iPhone 16', 'capacidad' => '128 GB', 'sim' => 'chip', 'colores' => ['Negro'], 'usd' => 730],
        ]]));

        try {
            $this->artisan('catalogo:importar-proveedor', ['--dir' => $dir])->assertExitCode(0);
            $this->artisan('catalogo:importar-proveedor', ['--dir' => $dir])->assertExitCode(0); // reconstruye: borra y vuelve a crear los de lista
        } finally {
            array_map('unlink', glob($dir . '/*') ?: []);
            @unlink($dir . '/.fotos-proveedor');
            @rmdir($dir);
        }

        $this->assertSame(1, Celular::where('es_proveedor', true)->count());
        $propio = Celular::find($propio->id);
        $this->assertNotNull($propio);
        $this->assertFalse((bool) $propio->es_proveedor);
        $this->assertSame(500.0, $propio->costo_usd);
        $this->assertSame(120.0, $propio->margen_usd);
        $this->assertSame(7450.0, $propio->precio_venta);
    }
}
