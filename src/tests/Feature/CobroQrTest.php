<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\Pedido;
use App\Support\Checkout\ConfirmadorDePago;
use App\Support\Checkout\CreadorDePedido;
use App\Support\Checkout\StockDePedidos;
use App\Support\Pagos\BancoEconomico;
use App\Support\Pagos\CobroDetectado;
use App\Support\Pagos\MetodosDePago;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * El QR del Banco Económico: se detecta solo, no se libera un pedido pagado y el QR no cambia al recargar.
 * El banco es simulado: guarda el estado de cada QR y responde como la API real.
 */
class CobroQrTest extends TestCase
{
    use RefreshDatabase;

    /** Lo que el banco simulado sabe de cada QR: id => ['estado' => 0|1|9, 'monto' => float, 'moneda' => 'BOB'] */
    private array $banco = [];

    private bool $bancoCaido = false;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['pagos.baneco' => [
            'habilitado' => true, 'base_url' => 'https://banco.test/ApiGateway/', 'usuario' => 'A00000', 'clave' => '1234',
            'llave_aes' => 'LLAVE-DE-EJEMPLO-PARA-PRUEBAS-00', 'cuenta' => '1234567890', 'secreto_aviso' => 'secreto-de-prueba',
        ]]);

        Http::preventStrayRequests();
        Http::fake(function ($r) {
            if ($this->bancoCaido) {
                throw new ConnectionException('sin respuesta');
            }
            if (str_contains($r->url(), 'authenticate')) {
                return Http::response(['token' => 'TKN', 'responseCode' => 0]);
            }
            if (str_contains($r->url(), 'generateQR')) {
                $id = 'QR' . (count($this->banco) + 1);
                $this->banco[$id] = ['estado' => 0, 'monto' => $r['amount'], 'moneda' => $r['currency']];

                return Http::response(['qrId' => $id, 'qrImage' => "imagen-{$id}", 'responseCode' => 0]);
            }
            if (str_contains($r->url(), 'cancelQR')) {
                if ($this->banco[$r['qrId']]['estado'] === 1) {
                    return Http::response(['responseCode' => 5, 'message' => 'El QR ya fue pagado']);
                }
                $this->banco[$r['qrId']]['estado'] = 9;

                return Http::response(['responseCode' => 0]);
            }
            $qr = $this->banco[basename($r->url())];

            return Http::response(['statusQrCode' => $qr['estado'], 'responseCode' => 0, 'payment' => $qr['estado'] === 1
                ? [['amount' => $qr['monto'], 'currency' => $qr['moneda'], 'senderName' => 'PEDRO PEREZ']] : []]);
        });
    }

    private function pedido(string $metodo = MetodosDePago::QR_BANECO, float $precio = 6500): Pedido
    {
        $celular = Celular::create([
            'modelo' => 'iPhone 15', 'capacidad' => '128 GB', 'color' => 'Azul', 'estado_imei' => 'libre', 'procedencia' => 'EEUU',
            'imei_1' => fake()->unique()->numerify('###############'), 'imei_2' => fake()->unique()->numerify('###############'),
            'numero_serie' => fake()->unique()->bothify('SER#####'), 'precio_costo' => 5000, 'precio_venta' => $precio,
            'estado' => 'disponible', 'condicion' => 'Nuevo',
        ]);
        CatalogoPublicacion::create([
            'producto_tipo' => 'celular', 'producto_id' => $celular->id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => 'iPhone 15 128 GB Azul', 'slug' => fake()->unique()->slug(3), 'resumen' => 'Disponible.',
            'condicion' => 'Nuevo', 'categoria' => 'celulares',
        ]);

        return CreadorDePedido::crear(["celular:{$celular->id}"], [
            'nombre_cliente' => 'Ana Quispe', 'email_cliente' => 'ana@example.com', 'telefono_cliente' => '70011223',
            'tipo_entrega' => 'retiro', 'metodo_pago' => $metodo,
        ]);
    }

    private function url(Pedido $p, string $que): string
    {
        return "/pedido/{$p->codigo}/{$que}?t={$p->token_seguimiento}";
    }

    public function test_el_cifrado_es_el_del_manual_del_banco(): void
    {
        config(['pagos.baneco.llave_aes' => '40A318B299F245C2B697176723088629']); // la llave de ejemplo del manual, no la de una cuenta
        $abrir = function (string $dato): string {
            $crudo = base64_decode($dato);

            return openssl_decrypt(substr($crudo, 16), 'aes-256-cbc', config('pagos.baneco.llave_aes'), OPENSSL_RAW_DATA, substr($crudo, 0, 16));
        };

        // Ejemplo publicado en el manual de QR Connect
        $this->assertSame('1234', $abrir('KJAzqjmwjxIOqVo5J3IH0/7fGmNdzuyszrlqexVSeos='));
        $this->assertSame('1234567890', $abrir(BancoEconomico::cifrar('1234567890')));
    }

    public function test_solo_se_ofrece_encendido_y_con_todas_las_credenciales(): void
    {
        $this->assertContains('qr_baneco', MetodosDePago::valores());

        config(['pagos.baneco.habilitado' => false]);
        $this->assertNotContains('qr_baneco', MetodosDePago::valores());

        config(['pagos.baneco.habilitado' => true, 'pagos.baneco.cuenta' => null]);
        $this->assertNotContains('qr_baneco', MetodosDePago::valores());
    }

    public function test_recargar_la_pagina_muestra_el_mismo_qr_por_el_total_y_con_los_datos_cifrados(): void
    {
        $pedido = $this->pedido();

        foreach ([1, 2, 3] as $vez) {
            $this->get($this->url($pedido, 'pago'))->assertOk()->assertInertia(fn ($p) => $p->where('qr', 'imagen-QR1'));
        }

        $this->assertCount(1, $this->banco, 'recargar no pide otro QR');
        $this->get($this->url($pedido, 'pago'))->assertInertia(fn ($p) => $p->where('pedido.expira_en', $pedido->fresh()->expira_en->toIso8601String()));
        $this->assertEquals(6500, $this->banco['QR1']['monto']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'generateQR') && $r['singleUse'] === true && $r['modifyAmount'] === false
            && ! str_contains($r->body(), '1234567890') && $r->hasHeader('Authorization', 'Bearer TKN'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'authenticate') && $r['password'] === '1234');
    }

    public function test_la_pagina_abierta_detecta_el_pago(): void
    {
        $pedido = $this->pedido();
        $this->get($this->url($pedido, 'pago'));

        $this->getJson($this->url($pedido, 'estado'))->assertJson(['pago_confirmado' => false]);
        $this->banco['QR1']['estado'] = 1;
        $this->getJson($this->url($pedido, 'estado'))->assertJson(['pago_confirmado' => true, 'estado' => 'pagado']);

        $pedido->refresh();
        $this->assertSame(CobroDetectado::PAGADO, $pedido->cobro_estado);
        $this->assertSame('QR1', $pedido->pago_referencia);
        $this->assertSame('PEDRO PEREZ', $pedido->paraElPanel()['pago']['pagador']);
        $this->assertNull($pedido->cobro_qr);
        $this->assertSame('vendido', Celular::first()->estado);
    }

    public function test_con_la_pagina_cerrada_lo_detecta_el_servidor_y_una_sola_vez(): void
    {
        $pedido = $this->pedido();
        $this->get($this->url($pedido, 'pago'));
        $this->banco['QR1']['estado'] = 1;

        $this->artisan('pagos:revisar-qr')->assertSuccessful();
        $this->artisan('pagos:revisar-qr')->assertSuccessful();
        ConfirmadorDePago::confirmar($pedido); // copia vieja en memoria: todavía cree que está pendiente

        $this->assertSame(Pedido::PAGADO, $pedido->fresh()->estado);
        $this->assertSame(1, $pedido->eventos()->where('titulo', 'Pago confirmado')->count());
        $this->assertTrue(collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->contains(fn ($e) => str_contains($e->command ?? $e->description, 'pagos:revisar-qr') && $e->expression === '* * * * *'));
    }

    public function test_un_pedido_vencido_pero_pagado_no_se_cancela(): void
    {
        $pedido = $this->pedido();
        $this->get($this->url($pedido, 'pago'));
        $this->banco['QR1']['estado'] = 1;
        $this->travel(3)->hours();

        // El banco no responde: el pedido espera, no se cancela a ciegas
        $this->bancoCaido = true;
        $this->artisan('pagos:revisar-qr')->assertSuccessful();
        $this->assertSame(0, StockDePedidos::liberarVencidos());
        $this->assertSame(Pedido::PENDIENTE_PAGO, $pedido->fresh()->estado);

        $this->bancoCaido = false;
        $this->artisan('pagos:revisar-qr');
        $this->assertSame(0, StockDePedidos::liberarVencidos());
        $this->assertSame(Pedido::PAGADO, $pedido->fresh()->estado);
    }

    public function test_al_vencer_sin_pago_se_anula_el_qr_y_recien_ahi_se_libera_el_equipo(): void
    {
        $pedido = $this->pedido();
        $this->get($this->url($pedido, 'pago'));
        $this->travel(3)->hours();

        $this->assertSame(0, StockDePedidos::liberarVencidos(), 'con el QR abierto todavía se podría pagar');
        $this->artisan('pagos:revisar-qr');
        $this->assertSame(9, $this->banco['QR1']['estado']);
        $this->assertSame(1, StockDePedidos::liberarVencidos());

        $this->get($this->url($pedido, 'pago'))->assertInertia(fn ($p) => $p->where('qr', null)->where('pedido.estado', 'cancelado'));
        $this->assertCount(1, $this->banco, 'un pedido cancelado no pide otro QR');
    }

    public function test_la_referencia_que_escribe_el_cliente_no_sirve_para_pagar_con_otro_qr(): void
    {
        $barato = $this->pedido(precio: 100);
        $this->get($this->url($barato, 'pago'));
        $this->banco['QR1']['estado'] = 1;

        $caro = $this->pedido(precio: 12000);
        $this->get($this->url($caro, 'pago'));
        $this->post($this->url($caro, 'pago/reportar'), ['referencia' => 'QR1']);

        $this->getJson($this->url($caro, 'estado'))->assertJson(['pago_confirmado' => false]);
        $this->artisan('pagos:revisar-qr');
        $this->assertFalse($caro->fresh()->pagoConfirmado());
        $this->assertTrue($barato->fresh()->pagoConfirmado());
    }

    public function test_un_monto_distinto_no_confirma_y_queda_a_la_vista_del_equipo(): void
    {
        $pedido = $this->pedido();
        $this->get($this->url($pedido, 'pago'));
        $this->banco['QR1'] = ['estado' => 1, 'monto' => 65.0, 'moneda' => 'BOB'];

        $this->artisan('pagos:revisar-qr');
        $this->travel(3)->hours();
        StockDePedidos::liberarVencidos();

        $pedido->refresh();
        $this->assertSame(Pedido::PAGO_EN_REVISION, $pedido->estado);
        $this->assertTrue($pedido->paraElPanel()['pago']['por_revisar']);
        $this->assertStringNotContainsString('65,00', json_encode($pedido->load('eventos')->paraElCliente()));
        $this->assertSame('disponible', Celular::first()->estado);
    }

    public function test_un_pago_que_llega_a_un_pedido_ya_cancelado_se_avisa_y_no_vende_nada(): void
    {
        $pedido = $this->pedido();
        $this->get($this->url($pedido, 'pago'));
        ConfirmadorDePago::cancelar($pedido->fresh(), 'Prueba');
        $this->banco['QR1']['estado'] = 1;

        $this->artisan('pagos:revisar-qr');

        $pedido->refresh();
        $this->assertSame(Pedido::CANCELADO, $pedido->estado);
        $this->assertSame(CobroDetectado::REVISAR, $pedido->cobro_estado);
        $this->assertSame('disponible', Celular::first()->estado);
    }

    public function test_si_el_equipo_cobra_por_otro_lado_el_qr_se_anula(): void
    {
        $pedido = $this->pedido();
        $this->get($this->url($pedido, 'pago'));
        ConfirmadorDePago::confirmar($pedido->fresh(), 'efectivo', null, 'efectivo_tienda');

        $this->artisan('pagos:revisar-qr');

        $this->assertSame(9, $this->banco['QR1']['estado']);
        $this->assertSame('efectivo_tienda', $pedido->fresh()->metodo_pago);
    }

    public function test_el_aviso_del_banco_exige_el_secreto_y_nunca_confirma_por_si_solo(): void
    {
        $pedido = $this->pedido();
        $this->get($this->url($pedido, 'pago'));

        $this->postJson('/pagos/qr/aviso/otro-secreto', ['payment' => ['qrId' => 'QR1']])->assertNotFound();
        $this->postJson('/pagos/qr/aviso/secreto-de-prueba', ['payment' => ['qrId' => 'QR1', 'amount' => 6500]])->assertOk();
        $this->assertFalse($pedido->fresh()->pagoConfirmado(), 'el aviso solo no alcanza: el banco dice que no se pagó');

        $this->banco['QR1']['estado'] = 1;
        $this->postJson('/pagos/qr/aviso/secreto-de-prueba', ['payment' => ['qrId' => 'QR1']])->assertOk()->assertExactJson(['responseCode' => 0, 'message' => '']);
        $this->assertTrue($pedido->fresh()->pagoConfirmado());

        config(['pagos.baneco.secreto_aviso' => null]);
        $this->postJson('/pagos/qr/aviso/secreto-de-prueba')->assertNotFound();
    }

    public function test_si_el_banco_no_da_el_qr_la_pagina_abre_y_no_guarda_nada(): void
    {
        $this->bancoCaido = true;
        $pedido = $this->pedido();

        $this->get($this->url($pedido, 'pago'))->assertOk()->assertInertia(fn ($p) => $p->where('qr', null));
        $this->assertNull($pedido->fresh()->cobro_id);

        $this->bancoCaido = false;
        $this->get($this->url($pedido, 'pago'))->assertInertia(fn ($p) => $p->where('qr', 'imagen-QR1'));
    }

    public function test_apagado_en_la_tienda_los_qr_ya_dados_se_siguen_revisando(): void
    {
        $pedido = $this->pedido();
        $this->get($this->url($pedido, 'pago'));
        config(['pagos.baneco.habilitado' => false]);
        $this->banco['QR1']['estado'] = 1;

        $this->artisan('pagos:revisar-qr');

        $this->assertTrue($pedido->fresh()->pagoConfirmado());
    }
}
