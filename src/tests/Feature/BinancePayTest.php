<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\Pedido;
use App\Models\User;
use App\Support\Checkout\CreadorDePedido;
use App\Support\Pagos\BinancePay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Binance Pay.
 *
 * Dos cosas se vigilan acá: que el tipo de cambio sea el que fijó la tienda (y que sin
 * tasa no se cobre nada), y que recibir el webhook nunca alcance para dar un pedido por
 * pagado — lo único que confirma es preguntarle a Binance.
 */
class BinancePayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'pagos.binance.habilitado' => true,
            'pagos.binance.api_key'    => 'llave',
            'pagos.binance.api_secret' => 'secreto',
            'pagos.binance.base_url'   => 'https://bpay.binanceapi.com',
            'pagos.binance.moneda'     => 'USDT',
            'pagos.binance.tasa_bob'   => 13.0,   // respaldo si la fuente del paralelo falla
        ]);

        Cache::flush();
    }

    /**
     * El tipo de cambio sale de una API externa, así que en las pruebas también se finge.
     * Sin esto, la suite dependería de que dolarbluebolivia.click esté arriba.
     */
    private function fingir(array $extra = []): void
    {
        Http::fake(array_merge([
            '*dolarbluebolivia*' => Http::response(['data' => ['blue' => ['buy' => 13.0]]]),
        ], $extra));
    }

    private function pedido(): Pedido
    {
        $celular = Celular::create([
            'modelo' => 'iPhone 15', 'capacidad' => '128 GB', 'color' => 'Negro',
            'imei_1' => fake()->unique()->numerify('###############'), 'estado_imei' => 'libre',
            'procedencia' => 'EEUU', 'precio_costo' => 5000, 'precio_venta' => 6500,
            'estado' => 'disponible', 'condicion' => 'Nuevo',
        ]);
        CatalogoPublicacion::create([
            'producto_tipo' => 'celular', 'producto_id' => $celular->id,
            'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => 'iPhone 15 128 GB Negro', 'slug' => 'iphone-15-' . $celular->id,
            'resumen' => 'Sellado.', 'condicion' => 'Nuevo', 'categoria' => 'celulares',
        ]);

        $this->actingAs(User::factory()->create(['rol' => 'cliente']));

        return CreadorDePedido::crear(["celular:{$celular->id}"], [
            'nombre_cliente' => 'Ana Quispe', 'email_cliente' => 'ana@gmail.com',
            'telefono_cliente' => '70011223', 'tipo_entrega' => 'retiro', 'metodo_pago' => 'binance_pay',
        ]);
    }

    /* ─── Tipo de cambio ──────────────────────────────────────────────────── */

    public function test_sin_tipo_de_cambio_no_se_ofrece_binance(): void
    {
        config(['pagos.binance.tasa_bob' => null]);
        Http::fake(['*dolarbluebolivia*' => Http::response([], 500)]);

        $this->assertFalse(BinancePay::disponible(), 'sin tipo de cambio no se puede cobrar');
    }

    public function test_convierte_al_dolar_paralelo(): void
    {
        $this->fingir();

        // Bs 6.500 a Bs 13 por USDT = 500 USDT
        $this->assertSame(500.0, BinancePay::enCripto(6500));
    }

    /* ─── Firma ───────────────────────────────────────────────────────────── */

    public function test_la_llamada_va_firmada_como_espera_binance(): void
    {
        $this->fingir(['*binancepay*' => Http::response(['status' => 'SUCCESS', 'data' => [
            'qrContent' => 'https://app.binance.com/qr/orden', 'universalUrl' => 'https://app.binance.com/payment/abc',
            'checkoutUrl' => 'https://pay.binance.com/checkout/abc', 'prepayId' => 'pp-1',
        ]])]);

        $pedido = $this->pedido();
        $this->assertSame([
            'qr' => 'https://app.binance.com/qr/orden', 'enlace' => 'https://app.binance.com/payment/abc', 'web' => 'https://pay.binance.com/checkout/abc',
        ], BinancePay::orden($pedido));

        Http::assertSent(function ($req) {
            $firma = $req->header('BinancePay-Signature')[0] ?? '';

            // Binance rechaza la firma si no va en hexadecimal y en MAYÚSCULAS
            return $firma === strtoupper($firma)
                && preg_match('/^[0-9A-F]{128}$/', $firma) === 1
                && ($req->header('BinancePay-Certificate-SN')[0] ?? '') === 'llave';
        });
    }

    /* ─── El QR de la página de pago ──────────────────────────────────────── */

    public function test_con_llave_de_comercio_la_pagina_muestra_el_qr_con_el_monto_y_no_pide_otra_orden_al_recargar(): void
    {
        config(['pagos.binance.pay_id' => '123456789', 'pagos.binance.qr' => 'https://app.binance.com/qr/tienda']);
        $this->fingir(['*openapi/v3/order' => Http::response(['status' => 'SUCCESS', 'data' => [
            'qrContent' => 'https://app.binance.com/qr/orden', 'universalUrl' => 'https://app.binance.com/payment/abc',
            'checkoutUrl' => 'https://pay.binance.com/checkout/abc',
        ]])]);
        $pedido = $this->pedido();

        foreach ([1, 2] as $_) {
            $this->get("/pedido/{$pedido->codigo}/pago?t={$pedido->token_seguimiento}")->assertOk()
                ->assertInertia(fn ($page) => $page->component('Store/Pago')
                    ->where('binance.qr', 'https://app.binance.com/qr/orden')
                    ->where('binance.enlace', 'https://app.binance.com/payment/abc')
                    ->where('binance.enlace_web', 'https://pay.binance.com/checkout/abc')
                    ->where('binance.monto_puesto', true)
                    ->where('binance.monto_usdt', 500));
        }

        $ordenes = Http::recorded(fn ($req) => str_ends_with($req->url(), '/v3/order'));
        $this->assertCount(1, $ordenes, 'Binance rechaza una segunda orden con la misma referencia');
        // Binance solo acepta letras y números en la referencia, y la orden no puede durar más que la reserva
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{1,32}$/', $ordenes->first()[0]['merchantTradeNo']);
        $this->assertSame($pedido->fresh()->expira_en->getTimestampMs(), $ordenes->first()[0]['orderExpireTime']);
    }

    public function test_si_binance_rechaza_la_llave_se_cobra_con_el_qr_de_la_tienda(): void
    {
        config(['pagos.binance.pay_id' => '123456789', 'pagos.binance.qr' => 'https://app.binance.com/qr/tienda']);
        $this->fingir(['*binancepay*' => Http::response(['status' => 'FAIL', 'code' => '400004', 'errorMessage' => 'Invalid API-key, IP, or permissions for action'], 400)]);
        $pedido = $this->pedido();

        $this->get("/pedido/{$pedido->codigo}/pago?t={$pedido->token_seguimiento}")->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('binance.qr', 'https://app.binance.com/qr/tienda')
                ->where('binance.monto_puesto', false)
                ->where('binance.pay_id', '123456789'));

        $this->assertFalse(BinancePay::automatico(), 'no se golpea a Binance en cada visita con una llave que rechaza');
        config(['pagos.binance.api_key' => 'llave-nueva']);
        $this->assertTrue(BinancePay::automatico(), 'con otra llave se vuelve a intentar en el acto');
    }

    public function test_un_pedido_vencido_no_crea_una_orden(): void
    {
        $this->fingir(['*binancepay*' => Http::response(['status' => 'SUCCESS', 'data' => ['qrContent' => 'x']])]);
        $pedido = $this->pedido();
        $pedido->forceFill(['expira_en' => now()->subMinute()])->save();

        $this->assertNull(BinancePay::orden($pedido));
        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'binancepay'));
    }

    public function test_si_se_pierde_el_aviso_la_revision_de_cada_minuto_confirma_la_orden_pagada(): void
    {
        $this->fingir([
            '*openapi/v3/order' => Http::response(['status' => 'SUCCESS', 'data' => ['qrContent' => 'https://app.binance.com/qr/orden']]),
            '*order/query' => Http::sequence()
                ->push(['status' => 'SUCCESS', 'data' => ['status' => 'INITIAL', 'orderAmount' => '500']])
                ->push(['status' => 'SUCCESS', 'data' => ['status' => 'PAID', 'orderAmount' => '500']]),
        ]);
        $pedido = $this->pedido();
        BinancePay::orden($pedido);

        $this->artisan('pagos:revisar-binance')->assertSuccessful();
        $this->assertFalse($pedido->fresh()->pagoConfirmado());

        $this->artisan('pagos:revisar-binance')->assertSuccessful();
        $this->assertTrue($pedido->fresh()->pagoConfirmado());
        $this->assertSame('vendido', Celular::find($pedido->items->first()->producto_id)->estado);

        $this->artisan('pagos:revisar-binance')->assertSuccessful();
        $this->assertCount(2, Http::recorded(fn ($req) => str_ends_with($req->url(), 'order/query')), 'ya pagado, no se vuelve a preguntar');
    }

    /* ─── LO CRÍTICO: el webhook no es un comprobante ─────────────────────── */

    public function test_recibir_el_webhook_no_alcanza_para_dar_el_pedido_por_pagado(): void
    {
        $pedido = $this->pedido();

        // Binance dice que la orden sigue sin pagarse
        $this->fingir(['*order/query' => Http::response(['status' => 'SUCCESS', 'data' => ['status' => 'INITIAL']])]);

        $this->postJson("/pedido/{$pedido->codigo}/binance/aviso?t={$pedido->token_seguimiento}")
            ->assertOk()->assertJson(['returnCode' => 'SUCCESS']);

        $this->assertFalse($pedido->fresh()->pagoConfirmado());
    }

    public function test_no_confirma_si_pago_menos_usdt_de_lo_que_debia(): void
    {
        $pedido = $this->pedido();

        $this->fingir(['*order/query' => Http::response(['status' => 'SUCCESS', 'data' => [
            'status' => 'PAID', 'orderAmount' => 1,   // 1 USDT por algo que vale 500
        ]])]);

        $this->postJson("/pedido/{$pedido->codigo}/binance/aviso?t={$pedido->token_seguimiento}");

        $this->assertFalse($pedido->fresh()->pagoConfirmado());
    }

    public function test_confirma_cuando_binance_reporta_la_orden_pagada(): void
    {
        $pedido = $this->pedido();

        $this->fingir(['*order/query' => Http::response(['status' => 'SUCCESS', 'data' => [
            'status' => 'PAID', 'orderAmount' => 500,
        ]])]);

        $this->postJson("/pedido/{$pedido->codigo}/binance/aviso?t={$pedido->token_seguimiento}")->assertOk();

        $pedido->refresh();
        $this->assertTrue($pedido->pagoConfirmado());
        $this->assertSame('vendido', Celular::find($pedido->items->first()->producto_id)->estado);
    }

    public function test_el_webhook_sin_el_token_del_pedido_no_se_atiende(): void
    {
        $this->fingir(['*order/query' => Http::response(['status' => 'SUCCESS', 'data' => [
            'status' => 'PAID', 'orderAmount' => 999999,
        ]])]);

        $pedido = $this->pedido();

        $this->postJson("/pedido/{$pedido->codigo}/binance/aviso?t=inventado")->assertNotFound();

        $this->assertFalse($pedido->fresh()->pagoConfirmado());
    }

    /* ─── Modo manual: cuando Binance no atiende al servidor ──────────────── */

    public function test_si_binance_no_atiende_al_servidor_el_cliente_paga_al_pay_id(): void
    {
        config(['pagos.binance.pay_id' => '123456789']);
        // Así contesta Binance a un servidor en EE. UU.
        $this->fingir(['*binancepay*' => Http::response(['code' => 0, 'msg' => 'Service unavailable from a restricted location'], 451)]);

        $pedido = $this->pedido();

        $this->get("/pedido/{$pedido->codigo}/pago?t={$pedido->token_seguimiento}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Store/Pago')
                ->where('binance.pay_id', '123456789')
                ->where('binance.monto_usdt', 500)
                ->where('binance.moneda', 'USDT'));

        $this->assertFalse(BinancePay::automatico(), 'después del 451 no se sigue golpeando la API');
        $this->assertSame(500.0, (float) $pedido->fresh()->pago_monto_usdt);
    }

    public function test_con_la_api_bloqueada_y_sin_pay_id_no_se_ofrece(): void
    {
        $this->fingir(['*binancepay*' => Http::response([], 451)]);
        $pedido = $this->pedido();

        BinancePay::orden($pedido);

        // Sin forma de cobrar, mejor no ofrecerlo que dejar al cliente trabado
        $this->assertFalse(BinancePay::disponible());
        $this->assertNotContains('binance_pay', \App\Support\Pagos\MetodosDePago::valores());
    }

    public function test_el_monto_en_usdt_queda_congelado_aunque_se_mueva_el_paralelo(): void
    {
        config(['pagos.binance.pay_id' => '123456789', 'pagos.binance.api_key' => null]);
        // Primera consulta del paralelo: 13; la siguiente: 10
        Http::fake(['*dolarbluebolivia*' => Http::sequence()
            ->push(['data' => ['blue' => ['buy' => 13.0]]])
            ->push(['data' => ['blue' => ['buy' => 10.0]]])]);
        $pedido = $this->pedido();

        $this->assertSame(500.0, BinancePay::cotizar($pedido));

        // El paralelo cambia a 10: el mismo pedido ahora costaría 650 USDT
        Cache::memo()->flush(); // otro momento: también vacía la tasa ya leída en memoria
        $this->assertSame(650.0, BinancePay::enCripto(6500));

        // Pero al cliente se le cobra lo que se le mostró
        $this->assertSame(500.0, BinancePay::cotizar($pedido->fresh()));
    }

    public function test_en_modo_manual_el_webhook_no_confirma_nada(): void
    {
        config(['pagos.binance.pay_id' => '123456789', 'pagos.binance.api_key' => null]);
        $this->fingir(['*order/query' => Http::response(['status' => 'SUCCESS', 'data' => [
            'status' => 'PAID', 'orderAmount' => 999999,
        ]])]);
        $pedido = $this->pedido();

        $this->postJson("/pedido/{$pedido->codigo}/binance/aviso?t={$pedido->token_seguimiento}")->assertOk();

        // En manual lo confirma una persona en el panel, mirando la captura
        $this->assertFalse($pedido->fresh()->pagoConfirmado());
        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'order/query'));
    }

    /* ─── Detección: la tienda mira los pagos que llegaron al Binance ID ──── */

    /** Lo que Binance devuelve como pagos de la cuenta. Se puede cambiar durante la prueba. */
    private array $movimientos = [];

    private bool $binanceCaido = false;

    private function conLectura(): void
    {
        config(['pagos.binance.pay_id' => '123456789', 'pagos.binance.lectura_key' => 'solo-lectura', 'pagos.binance.lectura_secret' => 'secreto-lectura',
            'pagos.binance.proxy' => 'socks5h://salida:1080']);
        $this->fingir([
            '*binancepay*' => Http::response('', 451),
            '*pay/transactions*' => function ($r, $opciones) {
                $this->assertSame('socks5h://salida:1080', $opciones['proxy'] ?? null, 'la consulta sale por la máquina que Binance atiende');
                [$firmado, $firma] = explode('&signature=', explode('?', $r->url())[1]);
                $this->assertSame(hash_hmac('sha256', $firmado, 'secreto-lectura'), $firma);

                return $this->binanceCaido
                    ? Http::response(['code' => 0, 'msg' => 'restricted location'], 451)
                    : Http::response(['code' => '000000', 'message' => 'success', 'data' => $this->movimientos]);
            },
        ]);
    }

    private function entra(float $monto, string $id = 'M_P_1', array $extra = []): void
    {
        $this->movimientos[] = $extra + ['orderType' => 'C2C', 'transactionId' => $id, 'transactionTime' => now()->getTimestampMs(),
            'amount' => (string) $monto, 'currency' => 'USDT', 'payerInfo' => ['name' => 'Pedro']];
    }

    private function abrirPago(Pedido $p): \Illuminate\Testing\TestResponse
    {
        return $this->get("/pedido/{$p->codigo}/pago?t={$p->token_seguimiento}")->assertOk();
    }

    public function test_detecta_el_envio_por_su_monto_y_confirma_solo(): void
    {
        $this->conLectura();
        $pedido = $this->pedido();
        $this->abrirPago($pedido)->assertInertia(fn ($p) => $p->where('binance.detecta', true));
        $monto = (float) $pedido->fresh()->pago_monto_usdt;
        $this->assertTrue($monto > 500 && $monto <= 500.5, 'lleva centavos propios: 500 redondo se confundiría con otro envío');

        $this->entra(320.0, 'OTRO');                                  // un envío cualquiera
        $this->entra(-$monto, 'SALIDA');                              // plata que salió
        $this->entra($monto, 'BNB', ['currency' => 'BNB']);           // otra moneda
        $this->artisan('pagos:revisar-binance')->assertSuccessful();
        $this->assertFalse($pedido->fresh()->pagoConfirmado());

        $this->entra($monto, 'M_P_1');
        $this->artisan('pagos:revisar-binance');
        $this->artisan('pagos:revisar-binance');

        $pedido->refresh();
        $this->assertSame(Pedido::PAGADO, $pedido->estado);
        $this->assertSame('M_P_1', $pedido->cobro_id);
        $this->assertSame('Pedro', $pedido->paraElPanel()['pago']['pagador']);
        $this->assertSame(1, $pedido->eventos()->where('titulo', 'Pago confirmado')->count());
    }

    public function test_dos_pedidos_iguales_piden_montos_distintos_y_cada_pago_va_al_suyo(): void
    {
        $this->conLectura();
        $a = $this->pedido();
        $b = $this->pedido();
        $this->abrirPago($a);
        $this->abrirPago($b);
        $this->assertNotSame((float) $a->fresh()->pago_monto_usdt, $deB = (float) $b->fresh()->pago_monto_usdt);

        $this->entra($deB);
        $this->artisan('pagos:revisar-binance');

        $this->assertFalse($a->fresh()->pagoConfirmado());
        $this->assertTrue($b->fresh()->pagoConfirmado());
    }

    public function test_quien_paga_despues_de_que_vencio_recupera_su_pedido_si_el_equipo_sigue_libre(): void
    {
        $this->conLectura();
        $pedido = $this->pedido();
        $this->abrirPago($pedido);
        $this->travel(3)->hours();
        \App\Support\Checkout\StockDePedidos::liberarVencidos();
        $this->assertSame(Pedido::CANCELADO, $pedido->fresh()->estado);

        $this->entra((float) $pedido->fresh()->pago_monto_usdt);
        $this->artisan('pagos:revisar-binance');

        $this->assertSame(Pedido::PAGADO, $pedido->fresh()->estado);
        $this->assertSame('vendido', Celular::first()->estado);
    }

    public function test_si_el_equipo_ya_se_vendio_o_el_equipo_lo_cancelo_a_mano_queda_para_revisar(): void
    {
        $this->conLectura();
        $vendido = $this->pedido();
        $aMano   = $this->pedido();
        $this->abrirPago($vendido);
        $this->abrirPago($aMano);
        \App\Support\Checkout\ConfirmadorDePago::cancelar($aMano->fresh(), 'Prueba');
        $this->travel(3)->hours();
        \App\Support\Checkout\StockDePedidos::liberarVencidos();
        Celular::first()->update(['estado' => 'vendido']);

        $this->entra((float) $vendido->fresh()->pago_monto_usdt, 'T1');
        $this->entra((float) $aMano->fresh()->pago_monto_usdt, 'T2');
        $this->artisan('pagos:revisar-binance');

        foreach ([$vendido, $aMano] as $p) {
            $this->assertSame([Pedido::CANCELADO, true], [$p->fresh()->estado, $p->fresh()->paraElPanel()['pago']['por_revisar']]);
        }
    }

    public function test_si_no_se_pueden_leer_los_pagos_la_pagina_vuelve_a_pedir_la_captura(): void
    {
        $this->conLectura();
        $this->binanceCaido = true;
        $pedido = $this->pedido();
        $this->abrirPago($pedido);

        $this->artisan('pagos:revisar-binance')->assertSuccessful();
        $this->abrirPago($pedido)->assertInertia(fn ($p) => $p->where('binance.detecta', false));

        $this->binanceCaido = false;
        $this->artisan('pagos:revisar-binance');
        $this->abrirPago($pedido)->assertInertia(fn ($p) => $p->where('binance.detecta', true));
    }

    public function test_el_bloqueo_no_se_olvida_y_con_otra_salida_se_vuelve_a_intentar(): void
    {
        config(['pagos.binance.pay_id' => '123456789']);
        $this->fingir(['*binancepay*' => Http::response([], 451)]);
        $this->abrirPago($this->pedido());

        $this->travel(30)->days();
        $this->assertFalse(BinancePay::automatico(), 'no se promete una confirmación automática que no va a llegar');

        config(['pagos.binance.proxy' => 'http://salida:8888']);
        $this->assertTrue(BinancePay::automatico());
    }
}
