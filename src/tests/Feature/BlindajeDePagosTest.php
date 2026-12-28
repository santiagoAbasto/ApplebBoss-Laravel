<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\Pedido;
use App\Models\Reserva;
use App\Models\User;
use App\Support\Checkout\ConfirmadorDePago;
use App\Support\Checkout\CreadorDePedido;
use App\Support\Checkout\StockDePedidos;
use App\Support\Pagos\BinancePay;
use App\Support\Pagos\CobroBinance;
use App\Support\Pagos\CobroDetectado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Los intentos de llevarse un equipo sin pagarlo, o de cobrar dos veces lo mismo, que encontró la auditoría del
 * 28-12-2026: un equipo es de un solo comprador y un pago sirve para un solo pedido.
 */
class BlindajeDePagosTest extends TestCase
{
    use RefreshDatabase;

    /** Pagos que llegaron al Binance ID de la tienda. */
    private array $enBinance = [];

    /** Estado del único QR del banco simulado: 0 abierto, 1 pagado, 9 anulado. */
    private array $qr = [];

    private array $enLibelula = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'pagos.binance.habilitado' => true, 'pagos.binance.api_key' => null, 'pagos.binance.pay_id' => '123456789', 'pagos.binance.moneda' => 'USDT',
            'pagos.binance.lectura_key' => 'k', 'pagos.binance.lectura_secret' => 's', 'pagos.binance.tasa_bob' => 13.0,
            'pagos.libelula.habilitado' => true, 'pagos.libelula.appkey' => 'x',
            'pagos.baneco' => ['habilitado' => true, 'base_url' => 'https://banco.test/', 'usuario' => 'A0', 'clave' => '1234',
                'llave_aes' => 'LLAVE-DE-EJEMPLO-PARA-PRUEBAS-00', 'cuenta' => '1234567890', 'secreto_aviso' => null],
        ]);
        Http::preventStrayRequests();
        Http::fake([
            '*dolarbluebolivia*'  => Http::response(['data' => ['blue' => ['buy' => 13.0]]]),
            '*consultar_pagos*'   => fn () => Http::response(['error' => 0, 'datos' => $this->enLibelula]),
            '*pay/transactions*'  => function ($r) {
                parse_str(parse_url($r->url(), PHP_URL_QUERY), $q);
                $dentro = array_filter($this->enBinance, fn ($t) => $t['transactionTime'] >= $q['startTime'] && $t['transactionTime'] <= $q['endTime']);

                return Http::response(['code' => '000000', 'data' => array_slice(array_values($dentro), 0, 100)]);
            },
            'banco.test/*'        => function ($r) {
                return Http::response(match (true) {
                    str_contains($r->url(), 'authenticate') => ['token' => 'TOKEN-DEL-BANCO', 'responseCode' => 0],
                    str_contains($r->url(), 'generateQR')   => ['qrId' => 'QR1', 'qrImage' => 'imagen', 'responseCode' => 0] + ($this->qr = ['estado' => 0, 'monto' => $r['amount']]),
                    str_contains($r->url(), 'cancelQR')     => ['responseCode' => 0, 'x' => $this->qr['estado'] = 9],
                    default => ['responseCode' => 0, 'statusQrCode' => $this->qr['estado'],
                        'payment' => $this->qr['estado'] === 1 ? [['amount' => $this->qr['monto'], 'currency' => 'BOB']] : []],
                });
            },
        ]);
    }

    private function celular(array $extra = []): Celular
    {
        $c = Celular::create($extra + ['modelo' => 'iPhone 15', 'capacidad' => '128 GB', 'color' => 'Negro', 'estado_imei' => 'libre',
            'imei_1' => fake()->unique()->numerify('###############'), 'procedencia' => 'EEUU', 'precio_costo' => 5000, 'precio_venta' => 6500,
            'estado' => 'disponible', 'condicion' => 'Nuevo']);
        CatalogoPublicacion::create(['producto_tipo' => 'celular', 'producto_id' => $c->id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => 'iPhone 15 128 GB Negro', 'slug' => 'iphone-15-' . $c->id, 'resumen' => 'Sellado.', 'condicion' => 'Nuevo', 'categoria' => 'celulares']);

        return $c;
    }

    private function datos(string $metodo = 'binance_pay'): array
    {
        return ['nombre_cliente' => 'Ana Quispe', 'email_cliente' => 'ana@example.com', 'telefono_cliente' => '70011223',
            'tipo_entrega' => 'retiro', 'metodo_pago' => $metodo];
    }

    private function pedido(string $metodo = 'binance_pay', ?Celular $c = null): Pedido
    {
        return CreadorDePedido::crear(['celular:' . ($c ?? $this->celular())->id], $this->datos($metodo));
    }

    private function url(Pedido $p, string $que): string
    {
        return "/pedido/{$p->codigo}/{$que}?t={$p->token_seguimiento}";
    }

    private function entra(float $monto, string $id): void
    {
        $this->enBinance[] = ['orderType' => 'C2C', 'transactionId' => $id, 'transactionTime' => now()->getTimestampMs(), 'amount' => (string) $monto, 'currency' => 'USDT'];
    }

    private function cliente(): User
    {
        return User::factory()->create(['rol' => 'cliente']);
    }

    private function admin(): User
    {
        return User::factory()->create(['rol' => 'admin']);
    }

    private function venderEnTienda(Celular $c): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin())->postJson(route('admin.ventas.store'), [
            'nombre_cliente' => 'Luis Mamani', 'telefono_cliente' => '75555555', 'tipo_venta' => 'producto', 'es_permuta' => false,
            'tipo_permuta' => null, 'metodo_pago' => 'efectivo', 'descuento' => 0,
            'items' => [['tipo' => 'celular', 'producto_id' => $c->id, 'cantidad' => 1, 'descuento' => 0]],
        ]);
    }

    private function reservarEnTienda(Celular $c): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin())->postJson(route('admin.reservas.store'), [
            'nombre_cliente' => 'Carla Flores', 'telefono_cliente' => '76000000', 'monto_reserva' => 100,
            'items' => [['tipo' => 'celular', 'producto_id' => $c->id, 'cantidad' => 1, 'descuento' => 0]],
        ]);
    }

    /* ─── Un solo equipo, dos clientes ───────────────────────────────────── */

    public function test_dos_clientes_quieren_el_mismo_equipo_y_solo_el_primero_puede_pagarlo(): void
    {
        $c = $this->celular();
        $envio = ['claves' => ["celular:{$c->id}"]] + $this->datos('qr_baneco');

        $this->actingAs($this->cliente())->post('/checkout', $envio)->assertRedirectContains('/pago?t=');
        $this->actingAs($this->cliente())->post('/checkout', $envio)->assertSessionHasErrors('carrito');

        $this->assertSame(1, Pedido::count(), 'el segundo no llega a tener una pantalla donde pagar');
    }

    public function test_si_uno_de_sus_equipos_se_fue_no_se_le_cobra_un_pedido_incompleto(): void
    {
        [$a, $b] = [$this->celular(), $this->celular(['modelo' => 'iPhone 16'])];
        $this->pedido('qr_baneco', $a);

        try {
            CreadorDePedido::crear(["celular:{$a->id}", "celular:{$b->id}"], $this->datos());
            $this->fail('no debía crear el pedido');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('«iPhone 15 128 GB Negro» ya no está disponible', $e->errors()['carrito'][0]);
        }
        $this->assertFalse(StockDePedidos::estaRetenido('celular', $b->id));
    }

    public function test_si_queda_otro_igual_en_stock_sale_a_la_vista_apenas_el_primero_se_aparta(): void
    {
        [$a, $b] = [$this->celular(), $this->celular()];
        \App\Support\TiendaSoloDisponible::unificar();
        $this->assertFalse((bool) CatalogoPublicacion::where('producto_id', $b->id)->value('publicado'));

        $this->actingAs($this->cliente())->post('/checkout', ['claves' => ["celular:{$a->id}"]] + $this->datos('qr_baneco'))->assertRedirect();

        $this->assertTrue((bool) CatalogoPublicacion::where('producto_id', $b->id)->value('publicado'));
        $this->actingAs($this->cliente())->post('/checkout', ['claves' => ["celular:{$b->id}"]] + $this->datos('qr_baneco'))->assertRedirectContains('/pago?t=');
    }

    public function test_la_tienda_no_vende_ni_reserva_un_equipo_que_un_cliente_web_esta_pagando(): void
    {
        $c = $this->celular();
        $pedido = $this->pedido('qr_baneco', $c);

        $this->assertStringContainsString($pedido->codigo, $this->venderEnTienda($c)->assertUnprocessable()->json('message'));
        $this->assertStringContainsString($pedido->codigo, $this->reservarEnTienda($c)->assertUnprocessable()->json('message'));
        $this->assertSame('disponible', $c->fresh()->estado);

        ConfirmadorDePago::cancelar($pedido, 'Lo compró en la tienda');
        $this->venderEnTienda($c)->assertOk();
        $this->assertSame('vendido', $c->fresh()->estado);
    }

    public function test_una_reserva_caida_no_se_reactiva_si_un_cliente_web_ya_lo_esta_pagando(): void
    {
        $c = $this->celular();
        $reserva = Reserva::findOrFail($this->reservarEnTienda($c)->assertOk()->json('reserva_id'));
        $reserva->update(['estado' => 'vencida']);
        $pedido = $this->pedido('qr_baneco', $c);

        $this->patch(route('admin.reservas.estado', $reserva), ['estado' => 'activa'])->assertSessionHasErrors('estado');
        $this->assertSame('vencida', $reserva->fresh()->estado);

        ConfirmadorDePago::cancelar($pedido, 'Prueba');
        $this->patch(route('admin.reservas.estado', $reserva), ['estado' => 'activa'])->assertSessionHasNoErrors();
        $this->assertSame('activa', $reserva->fresh()->estado);
    }

    public function test_si_el_equipo_se_fue_igual_el_pago_no_se_confirma_y_el_qr_se_anula(): void
    {
        $c = $this->celular();
        $porBinance = $this->pedido('binance_pay', $c);
        $monto = BinancePay::cotizar($porBinance);
        $c->update(['estado' => 'vendido']); // alguien lo cambió a mano en el inventario
        $this->entra($monto, 'T1');
        CobroBinance::revisarPendientes();

        $porBinance->refresh();
        $this->assertSame([Pedido::PAGO_EN_REVISION, CobroDetectado::REVISAR], [$porBinance->estado, $porBinance->cobro_estado]);
        $this->assertNull($porBinance->items->first()->imei_1, 'no ve el IMEI de un equipo que es de otra persona');

        $otro = $this->celular();
        $porQr = $this->pedido('qr_baneco', $otro);
        $this->get($this->url($porQr, 'pago'))->assertInertia(fn ($p) => $p->where('qr', 'imagen'));
        $otro->update(['estado' => 'vendido']);
        $this->artisan('pagos:revisar-qr');
        $this->assertSame(9, $this->qr['estado'], 'nadie puede pagar algo que ya no está');
    }

    public function test_quien_paga_tarde_un_equipo_que_ya_tomo_otro_cliente_no_se_lo_quita(): void
    {
        $c = $this->celular();
        $tarde = $this->pedido('binance_pay', $c);
        $monto = BinancePay::cotizar($tarde);
        $this->travel(126)->minutes();
        StockDePedidos::liberarVencidos();
        $segundo = $this->pedido('qr_baneco', $c);

        $this->entra($monto, 'T1');
        CobroBinance::revisarPendientes();

        $this->assertSame([Pedido::CANCELADO, CobroDetectado::REVISAR], [$tarde->fresh()->estado, $tarde->fresh()->cobro_estado]);
        $this->assertSame(Pedido::PENDIENTE_PAGO, $segundo->fresh()->estado);
        $this->assertSame('disponible', $c->fresh()->estado);
    }

    /* ─── Salir de la página, pagar 15 minutos después y que se confirme solo ─ */

    public function test_cierra_la_pagina_paga_quince_minutos_despues_y_se_confirma_solo(): void
    {
        $porQr      = $this->pedido('qr_baneco');
        $porBinance = $this->pedido('binance_pay');
        $this->get($this->url($porQr, 'pago'))->assertOk();
        $this->get($this->url($porBinance, 'pago'))->assertOk();

        // Sin ninguna página abierta: solo corren las revisiones de cada minuto
        for ($minuto = 1; $minuto <= 16; $minuto++) {
            $this->travel(1)->minutes();
            if ($minuto === 15) {
                $this->assertSame([Pedido::PENDIENTE_PAGO, Pedido::PENDIENTE_PAGO], [$porQr->fresh()->estado, $porBinance->fresh()->estado]);
                $this->qr['estado'] = 1;
                $this->entra((float) $porBinance->fresh()->pago_monto_usdt, 'T1');
            }
            foreach (['pagos:revisar-qr', 'pagos:revisar-binance', 'pedidos:liberar-vencidos'] as $comando) {
                $this->artisan($comando)->assertSuccessful();
            }
        }

        foreach ([$porQr, $porBinance] as $p) {
            $this->assertSame(Pedido::PAGADO, $p->fresh()->estado);
            $this->get($this->url($p, 'pago'))->assertInertia(fn ($i) => $i->where('pedido.pago_confirmado', true)); // al volver lo ve confirmado
        }
    }

    public function test_un_envio_del_ultimo_minuto_no_pierde_el_equipo(): void
    {
        $pedido = $this->pedido();
        $monto = BinancePay::cotizar($pedido);
        $this->travel(119)->minutes();
        $this->entra($monto, 'T1');
        $this->travel(3)->minutes();

        $this->assertSame(0, StockDePedidos::liberarVencidos(), 'Binance puede tardar en mostrarlo');
        CobroBinance::revisarPendientes();
        $this->assertSame(Pedido::PAGADO, $pedido->fresh()->estado);
    }

    /* ─── Un pago sirve para un solo pedido, y solo si es suyo ────────────── */

    public function test_dos_paginas_abiertas_a_la_vez_no_sacan_el_mismo_monto(): void
    {
        [$a, $b] = [$this->pedido(), $this->pedido()];
        $turnoPedido = false;
        DB::listen(function ($q) use (&$turnoPedido) {
            if (str_contains($q->sql, 'pago_monto_usdt') && str_contains($q->sql, 'exists')) {
                $turnoPedido = $turnoPedido || ! Cache::lock('binance.cotizar', 5)->get();
            }
        });

        $this->assertNotSame(BinancePay::cotizar($a), BinancePay::cotizar($b));
        $this->assertTrue($turnoPedido, 'mientras uno elige su monto, nadie más puede elegir');
    }

    public function test_si_dos_pedidos_tuvieran_el_mismo_monto_el_pago_no_confirma_ninguno_solo(): void
    {
        [$a, $b] = [$this->pedido(), $this->pedido()];
        $monto = BinancePay::cotizar($a);
        BinancePay::cotizar($b);
        $b->forceFill(['pago_monto_usdt' => $monto])->save();

        $this->entra($monto, 'T1');
        CobroBinance::revisarPendientes();
        ConfirmadorDePago::confirmar($a->fresh(), 'T1', null); // el equipo confirma uno con la captura
        CobroBinance::revisarPendientes();

        $this->assertFalse($b->fresh()->pagoConfirmado(), 'el mismo pago no puede pagar los dos');
        $this->assertSame(CobroDetectado::REVISAR, $b->fresh()->cobro_estado);
    }

    public function test_un_envio_anterior_al_monto_o_un_pedido_vencido_no_se_cobran_con_plata_ajena(): void
    {
        $pedido = $this->pedido(); // nunca abre la página de pago: no tiene monto
        $this->travel(5)->hours();
        StockDePedidos::liberarVencidos();

        $this->get($this->url($pedido, 'pago'))->assertOk();
        $this->assertNull($pedido->fresh()->pago_monto_usdt, 'a un pedido vencido no se le da un monto');

        $otro = $this->pedido();
        $this->entra(500.37, 'MOSTRADOR'); // venta de la tienda, antes de que se fije el monto
        $this->travel(1)->minutes();
        $otro->forceFill(['pago_monto_usdt' => 500.37, 'cotizado_en' => now()])->save();
        CobroBinance::revisarPendientes();
        $this->assertFalse($otro->fresh()->pagoConfirmado());
    }

    public function test_un_pago_muy_tarde_no_revive_el_pedido_solo(): void
    {
        $pedido = $this->pedido();
        $monto = BinancePay::cotizar($pedido);
        $this->travel(5)->hours();
        StockDePedidos::liberarVencidos();
        $this->entra($monto, 'T1');
        CobroBinance::revisarPendientes();

        $this->assertSame([Pedido::CANCELADO, CobroDetectado::REVISAR], [$pedido->fresh()->estado, $pedido->fresh()->cobro_estado]);
    }

    public function test_lo_que_el_equipo_confirmo_a_mano_no_se_marca_como_pago_doble(): void
    {
        $pedido = $this->pedido();
        $monto = BinancePay::cotizar($pedido);
        BinancePay::cotizar($this->pedido()); // hay otro esperando: la revisión corre
        $this->entra($monto, 'T1');
        ConfirmadorDePago::confirmar($pedido->fresh(), 'captura', null);
        CobroBinance::revisarPendientes();

        $this->assertSame(['T1', null], [$pedido->fresh()->cobro_id, $pedido->fresh()->cobro_estado]);
    }

    public function test_quien_se_equivoca_en_los_centavos_queda_a_la_vista_y_un_envio_ajeno_se_avisa_una_vez(): void
    {
        Log::spy();
        $pedido = $this->pedido();
        $monto = BinancePay::cotizar($pedido);
        $this->entra(120.0, 'AJENO');
        CobroBinance::revisarPendientes();
        CobroBinance::revisarPendientes();
        $this->assertSame(Pedido::PENDIENTE_PAGO, $pedido->fresh()->estado);
        Log::shouldHaveReceived('warning')->once();

        $this->entra(floor($monto), 'SIN-CENTAVOS');
        CobroBinance::revisarPendientes();
        $this->assertSame([Pedido::PAGO_EN_REVISION, CobroDetectado::REVISAR, null],
            [$pedido->fresh()->estado, $pedido->fresh()->cobro_estado, $pedido->fresh()->cobro_id]);

        $this->entra($monto, 'BUENO'); // el que sí es suyo se confirma igual
        CobroBinance::revisarPendientes();
        $this->assertSame([Pedido::PAGADO, 'BUENO'], [$pedido->fresh()->estado, $pedido->fresh()->cobro_id]);
    }

    public function test_cien_envios_chicos_no_esconden_el_pago_de_un_cliente(): void
    {
        $pedido = $this->pedido();
        $monto = BinancePay::cotizar($pedido);
        for ($i = 0; $i < 150; $i++) {
            $this->travel(2)->seconds();
            $this->entra(0.01, "RUIDO{$i}");
        }
        $this->entra($monto, 'BUENO');
        $this->travel(1)->minutes();
        CobroBinance::revisarPendientes();

        $this->assertSame('BUENO', $pedido->fresh()->cobro_id);
    }

    public function test_un_pago_de_libelula_no_paga_dos_pedidos(): void
    {
        [$a, $b] = [$this->pedido('libelula'), $this->pedido('libelula')];
        $this->enLibelula = [['id_transaccion' => 'TX-A', 'monto_pagado' => 6500]];

        foreach ([$a, $b] as $p) {
            $this->get($this->url($p, 'libelula/aviso') . '&transaction_id=TX-A')->assertRedirect();
        }

        $this->assertSame([true, false], [$a->fresh()->pagoConfirmado(), $b->fresh()->pagoConfirmado()]);
    }

    public function test_subir_la_captura_tarde_no_deshace_un_pago_confirmado(): void
    {
        $pedido = $this->pedido();
        $vistoAntes = $pedido->fresh(); // la petición del cliente ya había leído el pedido
        ConfirmadorDePago::confirmar($pedido->fresh(), 'T1', null);

        ConfirmadorDePago::marcarEnRevision($vistoAntes, 'captura.png');
        $this->assertSame(Pedido::PAGADO, $pedido->fresh()->estado);
    }

    /* ─── Datos privados, claves y abuso ─────────────────────────────────── */

    public function test_con_el_correo_y_el_codigo_no_se_abre_el_pago_de_otra_persona(): void
    {
        $pedido = $this->pedido();

        foreach (['pago', 'estado'] as $que) {
            $this->get("/pedido/{$pedido->codigo}/{$que}?email=ana@example.com")->assertNotFound();
            $this->get("/pedido/{$pedido->codigo}/{$que}?t[]=x")->assertNotFound();
        }
    }

    public function test_probar_codigos_con_el_correo_de_alguien_se_corta(): void
    {
        $pedido = $this->pedido();
        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->post('/seguimiento', ['codigo' => "AB-000000-{$i}", 'email' => 'ana@example.com']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->post('/seguimiento', ['codigo' => $pedido->codigo, 'email' => 'ana@example.com'])
            ->assertSessionHasErrors('codigo');
    }

    public function test_una_cuenta_no_puede_apartar_toda_la_tienda_ni_reportar_un_pago_vacio(): void
    {
        $this->actingAs($cliente = $this->cliente());
        for ($i = 0; $i < 3; $i++) {
            $this->post('/checkout', ['claves' => ['celular:' . $this->celular()->id]] + $this->datos('qr_baneco'))->assertRedirectContains('/pago?t=');
        }
        $this->post('/checkout', ['claves' => ['celular:' . $this->celular()->id]] + $this->datos('qr_baneco'))->assertSessionHasErrors('carrito');
        $this->assertSame(3, Pedido::where('user_id', $cliente->id)->count());

        $pedido = Pedido::first();
        $this->post($this->url($pedido, 'pago/reportar'), [])->assertSessionHasErrors('comprobante');
        $this->assertSame(Pedido::PENDIENTE_PAGO, $pedido->fresh()->estado);
    }

    public function test_el_token_del_banco_se_guarda_cifrado(): void
    {
        $this->get($this->url($this->pedido('qr_baneco'), 'pago'))->assertInertia(fn ($p) => $p->where('qr', 'imagen'));

        $this->assertNotEmpty(Cache::get('baneco.token'));
        $this->assertStringNotContainsString('TOKEN-DEL-BANCO', Cache::get('baneco.token'));
    }
}
