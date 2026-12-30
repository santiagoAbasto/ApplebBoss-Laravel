<?php

namespace Tests\Feature;

use App\Models\Celular;
use App\Models\ProductoApple;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * La venta guarda en qué moneda pagó el cliente y el tipo de cambio del servidor (nunca el del navegador),
 * y acepta productos Apple (iPad, AirPods, Apple Watch) como permuta.
 */
class VentaMonedaYPermutaAppleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['pagos.binance.tasa_bob' => null]);
        // Sin tasa en caché la fuente "no responde": ninguna prueba sale a internet
        Http::fake(['*dolarbluebolivia*' => Http::response([], 500)]);
    }

    /** Como lo deja TipoDeCambio::actualizar: lado compra (cobro) y lado venta (lo que cuesta un dólar). */
    private function dolarDelDia(float $cobro, float $compra): void
    {
        Cache::memo()->put('tc.blue.ultimo', $cobro, now()->addDay());
        Cache::memo()->put('tc.blue.venta', $compra, now()->addDay());
        Cache::memo()->put('tc.blue.momento', now()->toIso8601String(), now()->addDay());
    }

    private function celular(): Celular
    {
        return Celular::create([
            'modelo' => 'iPhone 13', 'capacidad' => '128 GB', 'color' => 'Azul', 'bateria' => '90%',
            'imei_1' => '356789012345671', 'estado_imei' => 'libre', 'procedencia' => 'Tienda',
            'precio_costo' => 6000, 'precio_venta' => 7000, 'estado' => 'disponible',
        ]);
    }

    private function vender(array $extra = [])
    {
        $celular = $this->celular();

        return $this->actingAs(User::factory()->create(['rol' => 'admin']))
            ->postJson(route('admin.ventas.store'), array_merge([
                'nombre_cliente' => 'Cliente', 'tipo_venta' => 'producto', 'es_permuta' => false, 'metodo_pago' => 'efectivo',
                'items' => [['tipo' => 'celular', 'producto_id' => $celular->id, 'cantidad' => 1, 'descuento' => 0, 'imei' => $celular->imei_1]],
            ], $extra));
    }

    public function test_en_dolares_guarda_el_cambio_del_servidor_y_no_el_del_navegador(): void
    {
        $this->dolarDelDia(9.5, 9.6);

        $this->vender(['moneda' => 'USD', 'tipo_cambio' => 1])->assertOk();

        $venta = Venta::sole();
        $this->assertSame('USD', $venta->moneda);
        $this->assertEquals(9.5, (float) $venta->tipo_cambio, 'en dólares vale lo que la tienda recibe por cada dólar');
        $this->assertEquals(7000, (float) $venta->subtotal, 'los montos siguen en bolivianos');

        // La nota (A4 y 80 mm) dice cuánto pagó en dólares: 7000 / 9,5
        $linea = 'Pagado en dólares: $ 736.84';
        $this->assertStringContainsString($linea, strip_tags(view('pdf.boleta', ['venta' => $venta])->render()));
        $this->assertStringContainsString($linea, view('pdf.boleta_80mm', ['venta' => $venta, 'totalAPagar' => 7000])->render());
    }

    public function test_en_bolivianos_guarda_bob_y_el_dolar_para_la_ganancia(): void
    {
        $this->dolarDelDia(9.5, 9.6);

        $this->vender()->assertOk(); // sin moneda: bolivianos

        $venta = Venta::sole();
        $this->assertSame('BOB', $venta->moneda);
        $this->assertEquals(9.6, (float) $venta->tipo_cambio);
        $this->assertStringNotContainsString('Pagado en dólares', view('pdf.boleta', ['venta' => $venta])->render());
    }

    public function test_en_dolares_sin_dolar_del_dia_no_se_registra(): void
    {
        $this->vender(['moneda' => 'USD'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['moneda' => 'Hoy no hay dólar del día: cobra en bolivianos.']);

        $this->assertSame(0, Venta::count());
        $this->assertSame('disponible', Celular::sole()->estado);
    }

    public function test_al_editar_conserva_el_cambio_salvo_que_cambie_la_moneda(): void
    {
        $this->dolarDelDia(9.5, 9.6);
        $this->vender(['moneda' => 'USD'])->assertOk();
        $venta = Venta::with('items')->sole();
        $item = $venta->items->first();

        $editar = fn (string $moneda) => $this->put(route('admin.ventas.update', $venta), [
            'nombre_cliente' => 'Cliente', 'metodo_pago' => 'efectivo', 'moneda' => $moneda, 'descuento' => 0,
            'items' => [[
                'id' => $item->id, 'tipo' => 'celular', 'producto_id' => $item->producto_id, 'cantidad' => 1,
                'precio_venta' => 7000, 'precio_invertido' => 6000, 'descuento' => 0,
            ]],
        ])->assertSessionHasNoErrors();

        $this->dolarDelDia(10.0, 10.2);

        $editar('USD');
        $this->assertEquals(9.5, (float) $venta->fresh()->tipo_cambio, 'misma moneda: queda el cambio del día de la venta');

        $editar('BOB');
        $this->assertSame('BOB', $venta->fresh()->moneda);
        $this->assertEquals(10.2, (float) $venta->fresh()->tipo_cambio);
    }

    public function test_un_producto_apple_entra_como_permuta(): void
    {
        $this->dolarDelDia(9.5, 9.6);

        $this->vender([
            'es_permuta' => true,
            'tipo_permuta' => 'producto_apple',
            'producto_entregado' => [
                'modelo' => 'iPad Air 5', 'condicion' => 'Seminuevo', 'color' => 'Gris', 'numero_serie' => 'dmpx1', 'procedencia' => 'Cliente',
                'precio_costo' => 2500, 'precio_venta' => 3200,
                'es_proveedor' => true, // lo que no se valida no se guarda
            ],
        ])->assertOk();

        $ipad = ProductoApple::sole();
        $venta = Venta::sole();
        $this->assertSame('permuta', $ipad->estado);
        $this->assertSame('DMPX1', $ipad->numero_serie);
        $this->assertSame('-', $ipad->capacidad);
        $this->assertFalse((bool) $ipad->es_proveedor);
        $this->assertSame($ipad->id, (int) $venta->entregado_producto_apple_id);
        $this->assertSame('producto_apple', $venta->tipo_permuta);
        $this->assertEquals(2500, (float) $venta->valor_permuta);
    }

    public function test_el_vendedor_edita_sin_borrar_el_costo(): void
    {
        $this->dolarDelDia(9.5, 9.6);
        $celular = $this->celular();
        $vendedor = User::factory()->create(['rol' => 'vendedor']);
        $this->actingAs($vendedor)->postJson(route('vendedor.ventas.store'), [
            'nombre_cliente' => 'Cliente', 'tipo_venta' => 'producto', 'es_permuta' => false, 'metodo_pago' => 'efectivo',
            'items' => [['tipo' => 'celular', 'producto_id' => $celular->id, 'cantidad' => 1, 'descuento' => 0, 'imei' => $celular->imei_1]],
        ])->assertOk();
        $venta = Venta::with('items')->sole();
        $item = $venta->items->first();

        // Su formulario no tiene el costo y manda 0
        $this->put(route('vendedor.ventas.update', $venta), [
            'nombre_cliente' => 'Cliente', 'metodo_pago' => 'efectivo', 'descuento' => 0,
            'items' => [[
                'id' => $item->id, 'tipo' => 'celular', 'producto_id' => $item->producto_id, 'cantidad' => 1,
                'precio_venta' => 7000, 'precio_invertido' => 0, 'descuento' => 100,
            ]],
        ])->assertSessionHasNoErrors();

        $this->assertEquals(6000, (float) $item->fresh()->precio_invertido);
        $this->assertEquals(6000, (float) $venta->fresh()->precio_invertido);
    }
}
