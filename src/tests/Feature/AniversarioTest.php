<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\ConfiguracionTienda;
use App\Models\User;
use App\Support\Aniversario;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AniversarioTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::put('tc.blue.momento', now()->toISOString());
        Cache::put('tc.blue.ultimo', 12.0);

        $this->dir = sys_get_temp_dir() . '/aniv_' . uniqid();
        mkdir($this->dir);
        file_put_contents($this->dir . '/a.json', json_encode(['proveedor' => 'Apple Land', 'items' => [
            ['tipo' => 'celular', 'modelo' => 'iPhone 18 Pro Max', 'capacidad' => '256 GB', 'sim' => 'eSIM', 'colores' => ['Silver'], 'usd' => 1590],
        ]]));
        $this->artisan('catalogo:importar-proveedor', ['--dir' => $this->dir])->assertExitCode(0);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        array_map('unlink', glob($this->dir . '/*'));
        @unlink($this->dir . '/.fotos-proveedor');
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function a(string $horaBolivia): void
    {
        $t = CarbonImmutable::parse($horaBolivia, 'America/La_Paz');
        Carbon::setTestNow($t);
        CarbonImmutable::setTestNow($t);
        // La tasa queda fija en 12: sin esto, al mover el reloj la prueba saldría a leer el dólar de internet
        Cache::memo()->put('tc.blue.momento', now()->toISOString());
        Cache::memo()->put('tc.blue.ultimo', 12.0);
        Cache::memo()->put('tc.blue.venta', 0);
        Cache::put('tc.blue.intento', true, 3600);
    }

    private function iphone(): array
    {
        $cel = Celular::where('es_proveedor', true)->where('modelo', 'iPhone 18 Pro Max')->firstOrFail();
        $pub = CatalogoPublicacion::where('producto_tipo', 'celular')->where('producto_id', $cel->id)->firstOrFail();

        return [$cel, $pub];
    }

    public function test_durante_la_promo_el_proveedor_gana_30_usd_y_antes_y_despues_nada_cambia(): void
    {
        $this->a('2026-12-23 08:00');
        [$cel, $pub] = $this->iphone();
        $this->assertSame('anuncio', Aniversario::fase());
        $this->assertNull($pub->precioPromocionalActivo());
        $this->assertEqualsWithDelta((1590 + 70) * 12.0, $pub->precioPublico(), 0.01);

        $this->a('2026-12-23 09:00');
        [$cel, $pub] = $this->iphone();
        $this->assertSame('activa', Aniversario::fase());
        $this->assertEqualsWithDelta((1590 + 30) * 12.0, $cel->precioAniversario(), 0.01);
        $this->assertEqualsWithDelta((1590 + 30) * 12.0, $pub->precioPublico(), 0.01);
        $this->assertEqualsWithDelta((1590 + 70) * 12.0, $pub->precioVigente(), 0.01); // el precio de siempre, para tacharlo
        $this->assertTrue($pub->esPrecioDeAniversario());

        $this->a('2026-12-23 19:00'); // el fin es exclusivo
        [, $pub] = $this->iphone();
        $this->assertNull(Aniversario::fase());
        $this->assertNull($pub->precioPromocionalActivo());
    }

    public function test_apagada_o_con_una_promo_manual_mas_barata_manda_esa(): void
    {
        $this->a('2026-12-23 12:00');
        [, $pub] = $this->iphone();

        $pub->update(['precio_promocional' => 15000, 'promocion_desde' => null, 'promocion_hasta' => null]);
        $this->assertSame(15000.0, $pub->fresh()->precioPublico());
        $this->assertFalse($pub->fresh()->esPrecioDeAniversario());

        ConfiguracionTienda::set('aniversario_modo', 'apagado');
        $pub->update(['precio_promocional' => null]);
        $this->assertNull($pub->fresh()->precioPromocionalActivo());
    }

    public function test_la_ficha_muestra_el_precio_de_aniversario_y_la_tienda_deja_la_navidad(): void
    {
        foreach (['navidad_modo' => 'manual', 'navidad_publico' => '1'] as $clave => $valor) {
            ConfiguracionTienda::set($clave, $valor);
        }
        $this->a('2026-12-23 12:00');
        [, $pub] = $this->iphone();

        $this->get('/productos/' . $pub->slug)->assertOk()->assertInertia(fn ($p) => $p
            ->where('aniversario.fase', 'activa')
            ->where('temporada', null)
            ->where('product.promo_aniversario', true)
            ->where('product.promo_price', fn ($v) => abs($v - (1590 + 30) * 12.0) < 0.01));
    }

    public function test_el_stock_propio_y_los_seminuevos_bajan_200_bs(): void
    {
        $this->a('2026-12-23 08:00');
        $this->assertNull((new Celular(['es_proveedor' => false, 'precio_venta' => 13300]))->precioAniversario());

        $this->a('2026-12-23 12:00');
        $this->assertSame(13100.0, (new Celular(['es_proveedor' => false, 'precio_venta' => 13300]))->precioAniversario());
        $this->assertNull((new Celular(['es_proveedor' => false, 'precio_venta' => 390]))->precioAniversario()); // accesorios no

        // Unidad de proveedor con margen propio (seminuevo): también −200, no costo + 30
        $semi = new Celular(['es_proveedor' => true, 'costo_usd' => 700, 'margen_usd' => 60]);
        $this->assertSame((float) $semi->precio_venta - 200, $semi->precioAniversario());
    }

    public function test_la_portada_trae_las_ofertas_que_mas_ahorran_solo_con_la_promo_activa(): void
    {
        [, $pub] = $this->iphone();
        $pub->imagenes()->create(['nombre_original' => 'a.webp', 'ruta_original' => "catalogo/{$pub->id}/a.webp", 'ruta_medium' => "catalogo/{$pub->id}/a-medium.webp", 'orden' => 0, 'es_principal' => true]);

        $this->a('2026-12-23 08:00');
        $this->get('/')->assertOk()->assertInertia(fn ($p) => $p->where('ofertasAniversario', []));

        $this->a('2026-12-23 12:00');
        $this->get('/')->assertOk()->assertInertia(fn ($p) => $p
            ->where('aniversario.rebaja_propios', 200)
            ->has('ofertasAniversario', 1)
            ->where('ofertasAniversario.0.name', $pub->titulo)
            ->where('ofertasAniversario.0.condition', 'Nuevo') // la portada compara con este texto exacto
            ->where('ofertasAniversario.0.ahorro', fn ($v) => abs($v - 40 * 12.0) < 0.01)
            ->where('ofertasAniversario.0.foto', fn ($v) => is_string($v) && $v !== '')
            ->missing('ofertasAniversario.0.costo_usd'));
    }

    public function test_solo_el_admin_programa_el_aniversario_y_las_fechas_se_validan(): void
    {
        $vendedor = User::factory()->create(['rol' => 'vendedor', 'email_verified_at' => now()]);
        $this->actingAs($vendedor)->get('/admin/configuracion/aniversario')->assertForbidden();
        $this->actingAs($vendedor)->post('/admin/configuracion/aniversario', ['aniversario_modo' => 'apagado'])->assertForbidden();

        $admin = User::factory()->create(['rol' => 'admin', 'email_verified_at' => now()]);
        $this->actingAs($admin)->get('/admin/configuracion/aniversario')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/Configuracion/Aniversario')->where('ajustes.aniversario_margen_usd', '30'));

        $datos = [
            'aniversario_modo' => 'programado', 'aniversario_anuncio' => '', 'aniversario_inicio' => '2027-12-23T09:00',
            'aniversario_fin' => '2027-12-23T08:00', 'aniversario_margen_usd' => '25', 'aniversario_rebaja_propios_bs' => '150',
        ];
        $this->actingAs($admin)->post('/admin/configuracion/aniversario', $datos)->assertSessionHasErrors('aniversario_fin');

        $this->actingAs($admin)->post('/admin/configuracion/aniversario', ['aniversario_fin' => '2027-12-23T19:00'] + $datos)->assertSessionHasNoErrors();
        $a = Aniversario::ajustes();
        $this->assertSame(['programado', '2027-12-23T09:00', '2027-12-23T09:00', '2027-12-23T19:00', '25', '150'], [
            $a['aniversario_modo'], $a['aniversario_anuncio'], $a['aniversario_inicio'], $a['aniversario_fin'], $a['aniversario_margen_usd'], $a['aniversario_rebaja_propios_bs'],
        ]);

        $this->actingAs($admin)->post('/admin/configuracion/aniversario/apagar')->assertSessionHasNoErrors();
        $this->assertSame('apagado', Aniversario::ajustes()['aniversario_modo']);
    }
}
