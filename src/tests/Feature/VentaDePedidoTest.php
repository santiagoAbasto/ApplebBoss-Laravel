<?php

namespace Tests\Feature;

use App\Mail\EstadoDePedido;
use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\Pedido;
use App\Models\ProductoGeneral;
use App\Models\SystemNotification;
use App\Models\User;
use App\Models\Venta;
use App\Support\Checkout\ConfirmadorDePago;
use App\Support\Checkout\CreadorDePedido;
use App\Support\Resenas\Solicitud;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Una compra pagada en la web queda en Ventas como una del local: una sola vez y sin poner en riesgo la confirmación del pago. */
class VentaDePedidoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Mail::fake();
        config(['pagos.binance.habilitado' => true, 'pagos.binance.api_key' => 'llave', 'pagos.binance.api_secret' => 'secreto', 'pagos.binance.moneda' => 'USDT']);
        Http::fake([
            '*dolarbluebolivia*' => Http::response(['data' => ['blue' => ['buy' => 13.0, 'sell' => 13.2]]]),
            '*order/query'       => Http::response(['status' => 'SUCCESS', 'data' => ['status' => 'PAID', 'orderAmount' => '500', 'transactionId' => 'TX-500']]),
        ]);
    }

    private function pedido(string $metodo = 'binance_pay', bool $accesorio = false, array $datos = []): Pedido
    {
        $producto = $accesorio
            ? ProductoGeneral::create(['codigo' => 'Vidrio:1', 'tipo' => 'vidrio_templado', 'nombre' => 'Vidrio templado', 'procedencia' => 'EEUU',
                'precio_costo' => 10, 'precio_venta' => 40, 'estado' => 'disponible'])
            : Celular::create(['modelo' => 'iPhone 15', 'capacidad' => '128 GB', 'color' => 'Negro', 'imei_1' => fake()->unique()->numerify('###############'),
                'estado_imei' => 'libre', 'procedencia' => 'EEUU', 'precio_costo' => 5000, 'precio_venta' => 6500, 'estado' => 'disponible', 'condicion' => 'Nuevo']);
        $tipo = $accesorio ? 'producto_general' : 'celular';
        CatalogoPublicacion::create(['producto_tipo' => $tipo, 'producto_id' => $producto->id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => 'Producto', 'slug' => "producto-{$tipo}-{$producto->id}", 'resumen' => 'Nuevo.', 'condicion' => 'Nuevo', 'categoria' => $accesorio ? 'accesorios' : 'celulares']);

        return CreadorDePedido::crear(["{$tipo}:{$producto->id}"], $datos + ['nombre_cliente' => 'Ana Quispe', 'email_cliente' => 'ana@example.com',
            'telefono_cliente' => '70011223', 'tipo_entrega' => 'retiro', 'metodo_pago' => $metodo]);
    }

    public function test_pagar_con_binance_deja_la_venta_en_ventas_y_la_referencia_en_el_panel(): void
    {
        $admin  = User::factory()->create(['rol' => 'admin']);
        $pedido = $this->pedido();
        \App\Support\Pagos\BinancePay::cotizar($pedido);

        // Binance puede avisar más de una vez
        foreach ([1, 2] as $_) {
            $this->postJson("/pedido/{$pedido->codigo}/binance/aviso?t={$pedido->token_seguimiento}")->assertOk();
        }

        $venta = Venta::with('items')->sole();
        $this->assertSame($pedido->id, $venta->pedido_id);
        $this->assertSame(['web', 'web', 'qr', 'USD'], [$venta->origen, $venta->canal_cierre, $venta->metodo_pago, $venta->moneda]);
        $this->assertEquals([6500, 5000, 1500, 13], [$venta->subtotal, $venta->precio_invertido, $venta->ganancia_neta, $venta->tipo_cambio]);
        $this->assertStringContainsString('Binance Pay', $venta->notas_adicionales);
        $this->assertSame(['celular', 'iPhone 15', '128 GB'], [$venta->items->sole()->tipo, $venta->items->sole()->modelo, $venta->items->sole()->capacidad]);
        $this->assertSame($venta->id, SystemNotification::sole()->sale_id);

        $this->actingAs($admin)->get('/admin/ventas')->assertInertia(fn (AssertableInertia $p) => $p
            ->has('ventas', 1)->where('ventas.0.pedido.codigo', $pedido->codigo));
        $this->actingAs($admin)->get("/admin/pedidos/{$pedido->id}")->assertInertia(fn (AssertableInertia $p) => $p
            ->where('pedido.pago.referencia', 'TX-500')->where('pedido.pago.confirmado_por', null)->where('pedido.pago.nota.codigo_nota', $venta->codigo_nota));
    }

    public function test_si_la_confirma_una_persona_la_nota_va_a_su_nombre_y_en_bolivianos(): void
    {
        User::factory()->create(['rol' => 'admin']);
        $cajera = User::factory()->create(['rol' => 'admin']);

        $this->actingAs($cajera)->post("/admin/pedidos/{$this->pedido('efectivo_tienda')->id}/confirmar-pago")->assertSessionHas('success');

        $venta = Venta::sole();
        $this->assertSame([$cajera->id, 'efectivo', 'BOB'], [$venta->user_id, $venta->metodo_pago, $venta->moneda]);
    }

    public function test_el_recargo_por_factura_se_cobra_pero_no_cuenta_como_ganancia(): void
    {
        User::factory()->create(['rol' => 'admin']);
        $pedido = $this->pedido(datos: ['factura' => true, 'documento' => '1020304050', 'razon_social' => 'Quispe <b>SRL</b>']);
        \App\Support\Pagos\BinancePay::cotizar($pedido);
        $this->assertEquals(580, $pedido->pago_monto_usdt, 'Bs 7.540 a 13 por dólar');

        ConfirmadorDePago::confirmar($pedido);

        $venta = Venta::sole();
        $this->assertEquals([6500, 1500, 13], [$venta->subtotal, $venta->ganancia_neta, $venta->tipo_cambio]);
        $this->assertStringContainsString('Factura por Bs 7,540.00 a nombre de Quispe SRL, CI/NIT 1020304050 (incluye Bs 1,040.00 de IVA e IT)', $venta->notas_adicionales);
        $this->assertStringContainsString('Pidió factura', SystemNotification::sole()->message);
    }

    public function test_un_pedido_que_vino_de_un_anuncio_cuenta_para_meta(): void
    {
        User::factory()->create(['rol' => 'admin']);
        $pedido = $this->pedido();
        $pedido->forceFill(['utm_source' => 'meta', 'utm_medium' => 'paid', 'utm_content' => 'Anuncio 3', 'fbclid' => 'x'])->save();
        $this->assertTrue($pedido->vinoDeMeta());

        ConfirmadorDePago::confirmar($pedido);

        $this->assertSame(['meta', 'Anuncio 3', 'web'], [Venta::sole()->origen, Venta::sole()->anuncio, Venta::sole()->canal_cierre]);
    }

    public function test_si_la_nota_falla_el_pago_igual_queda_confirmado_y_se_avisa_al_equipo(): void
    {
        $pedido = ConfirmadorDePago::confirmar($this->pedido()); // sin ningún administrador, la nota no se puede crear

        $this->assertTrue($pedido->pagoConfirmado());
        $this->assertSame(0, Venta::count());
        $this->assertFalse((bool) $pedido->eventos->firstWhere('titulo', 'Falta la nota de venta')->publico);
        $this->assertSame('vendido', Celular::sole()->estado);
    }

    public function test_a_un_accesorio_no_se_le_inventa_imei_ni_serie(): void
    {
        User::factory()->create(['rol' => 'admin']);
        $vidrio = ConfirmadorDePago::confirmar($this->pedido(accesorio: true));

        $this->assertNull($vidrio->items->sole()->numero_serie);
        $this->assertFalse($vidrio->paraElCliente()['items'][0]['con_serie']);
        $this->assertStringNotContainsString('IMEI', (new EstadoDePedido($vidrio))->render());
        $this->assertStringContainsString('IMEI', (new EstadoDePedido(ConfirmadorDePago::confirmar($this->pedido())))->render());
    }

    public function test_al_que_compro_en_la_web_no_se_le_pide_la_resena_dos_veces(): void
    {
        User::factory()->create(['rol' => 'admin']);
        ConfirmadorDePago::confirmar($this->pedido());
        Venta::sole()->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->assertTrue(Solicitud::corresponde(Venta::sole()));

        $this->artisan('resenas:pedir-ventas')->assertSuccessful();
        $this->artisan('resenas:pedir-historico')->assertSuccessful();

        $this->assertNull(Venta::sole()->resena_pedida_en);
    }
}
