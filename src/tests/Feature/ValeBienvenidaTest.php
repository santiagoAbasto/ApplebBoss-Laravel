<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\ConfiguracionTienda;
use App\Models\Pedido;
use App\Models\ProductoApple;
use App\Models\ProductoGeneral;
use App\Models\User;
use App\Models\Vale;
use App\Models\Venta;
use App\Support\Checkout\ConfirmadorDePago;
use App\Support\Checkout\CreadorDePedido;
use App\Support\Pagos\CobroDetectado;
use App\Support\Pagos\CobroQr;
use App\Support\Pagos\Libelula;
use App\Support\ValeBienvenida;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * El vale de bienvenida es dinero: Bs 200 en un celular o un iPad, una vez por persona (correo o teléfono), con su
 * código personal, y lo cobrado en la web, en la nota y en los pagos cuadra con el descuento.
 */
class ValeBienvenidaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['pagos.efectivo_en_tienda.habilitado' => true, 'pagos.binance.tasa_bob' => null]);
        Http::fake(['*dolarbluebolivia*' => Http::response([], 500)]);
    }

    private function iphone(float $precio = 6500): Celular
    {
        $c = Celular::create([
            'modelo' => 'iPhone 15', 'capacidad' => '128 GB', 'color' => 'Azul', 'estado_imei' => 'libre', 'procedencia' => 'EEUU',
            'imei_1' => fake()->unique()->numerify('###############'), 'numero_serie' => fake()->unique()->bothify('SER#####'),
            'precio_costo' => 5000, 'precio_venta' => $precio, 'estado' => 'disponible', 'condicion' => 'Nuevo',
        ]);
        $this->publicar('celular', $c->id, 'iPhone 15 128 GB Azul', 'celulares');

        return $c;
    }

    private function publicar(string $tipo, int $id, string $titulo, string $categoria): void
    {
        CatalogoPublicacion::create([
            'producto_tipo' => $tipo, 'producto_id' => $id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => $titulo, 'slug' => fake()->unique()->slug(3), 'resumen' => 'Disponible.',
            'condicion' => 'Nuevo', 'categoria' => $categoria,
        ]);
    }

    private function funda(): ProductoGeneral
    {
        $f = ProductoGeneral::create([
            'codigo' => fake()->unique()->bothify('FU-#####'), 'tipo' => 'funda', 'nombre' => 'Funda iPhone 15',
            'procedencia' => 'X', 'precio_costo' => 20, 'precio_venta' => 90, 'estado' => 'disponible',
        ]);
        $this->publicar('producto_general', $f->id, 'Funda iPhone 15', 'accesorios');

        return $f;
    }

    private function cliente(array $datos = []): User
    {
        return User::factory()->create($datos + ['rol' => 'cliente', 'telefono' => '70011223']);
    }

    private function comprar(User $cliente, array $claves, array $extra = [])
    {
        return $this->actingAs($cliente, 'cliente')->post('/checkout', array_merge([
            'claves' => $claves, 'nombre_cliente' => 'Ana Quispe', 'email_cliente' => $cliente->email,
            'telefono_cliente' => $cliente->telefono, 'tipo_entrega' => 'retiro', 'metodo_pago' => 'efectivo_tienda',
        ], $extra));
    }

    private function venderEnPanel(Celular $c, ?string $codigo, array $extra = [])
    {
        return $this->actingAs(User::factory()->create(['rol' => 'vendedor']))->postJson(route('vendedor.ventas.store'), array_merge([
            'nombre_cliente' => 'Cliente de WhatsApp', 'telefono_cliente' => '71234567', 'tipo_venta' => 'producto', 'metodo_pago' => 'efectivo',
            'items' => [['tipo' => 'celular', 'producto_id' => $c->id, 'cantidad' => 1, 'descuento' => 0, 'imei' => $c->imei_1]],
            'vale_codigo' => $codigo,
        ], $extra));
    }

    /* ─── Web ─────────────────────────────────────────────────────────────── */

    public function test_cliente_nuevo_con_iphone_paga_200_menos_y_lleva_el_regalo(): void
    {
        $cliente = $this->cliente();
        $c = $this->iphone();

        $this->actingAs($cliente, 'cliente')->get('/checkout')->assertInertia(fn (Assert $p) => $p
            ->where('vale.monto', 200)->where('vale.regalo', 'funda y vidrio templado')
            ->where('valeBienvenida.codigo', Vale::sole()->codigo)->where('valeBienvenida.conCuenta', true));

        $this->comprar($cliente, ["celular:{$c->id}"])->assertSessionHasNoErrors();

        $pedido = Pedido::sole();
        $this->assertEquals([6500, 200, 6300], [(float) $pedido->subtotal, (float) $pedido->vale_descuento, (float) $pedido->total]);
        $this->assertSame(['descuento' => 200.0, 'regalo' => 'funda y vidrio templado'], $pedido->paraElCliente()['vale']);
        $this->assertSame(0.0, $pedido->recargoFactura());
        $vale = Vale::sole();
        $this->assertSame(['pedido', $pedido->id, ValeBienvenida::correo($cliente->email), '59170011223'],
            [$vale->canje_tipo, (int) $vale->canje_id, $vale->email_canje, $vale->telefono_canje]);
        $this->assertTrue($pedido->eventos()->where('titulo', 'Vale de bienvenida')->where('publico', true)->exists());

        // Ya lo usó: la tienda deja de ofrecérselo
        $this->actingAs($cliente, 'cliente')->get('/catalogo')->assertInertia(fn (Assert $p) => $p->where('valeBienvenida', null));

        // Con el pago, la nota de venta cobra 6.300: los Bs 200 no cuentan como ingreso
        User::factory()->create(['rol' => 'admin']); // la nota que se crea sola va a nombre del primer administrador
        ConfirmadorDePago::confirmar($pedido->fresh('items'));
        $venta = Venta::with('items')->sole();
        $this->assertEquals([6300, 6300, 1300], [(float) $venta->subtotal, (float) $venta->precio_venta, (float) $venta->ganancia_neta]);
        $this->assertEquals([200, 6300], [(float) $venta->items[0]->descuento, (float) $venta->items[0]->subtotal]);
        $this->assertStringContainsString("Vale de bienvenida {$vale->codigo}", $venta->notas_adicionales);
        $this->assertStringContainsString('Regalo: funda y vidrio templado', $venta->notas_adicionales);
    }

    public function test_con_factura_el_recargo_va_sobre_lo_que_paga(): void
    {
        $cliente = $this->cliente();
        $c = $this->iphone();

        $this->comprar($cliente, ["celular:{$c->id}"], ['factura' => true, 'documento' => '4455667', 'razon_social' => 'Ana Quispe'])->assertSessionHasNoErrors();

        $pedido = Pedido::sole();
        // 16 % de 6.300, no de 6.500
        $this->assertEquals([1008, 6300 + 1008], [$pedido->recargoFactura(), (float) $pedido->total]);
    }

    public function test_el_segundo_pedido_ya_no_lleva_vale(): void
    {
        $cliente = $this->cliente();
        $a = $this->iphone();
        $b = $this->iphone(7000);

        $this->comprar($cliente, ["celular:{$a->id}"]);
        $this->comprar($cliente, ["celular:{$b->id}"]);

        $this->assertEquals([6300, 7000], Pedido::orderBy('id')->pluck('total')->map(fn ($t) => (float) $t)->all());
    }

    public function test_solo_accesorios_no_usa_el_vale_y_lo_guarda_para_despues(): void
    {
        $cliente = $this->cliente();
        $f = $this->funda();

        $this->comprar($cliente, ["producto_general:{$f->id}"])->assertSessionHasNoErrors();

        $this->assertEquals([90, 0], [(float) Pedido::sole()->total, (float) Pedido::sole()->vale_descuento]);
        $this->assertNull(Vale::sole()->canjeado_en);
    }

    public function test_el_vale_va_en_el_equipo_mas_caro_y_no_en_la_funda(): void
    {
        $cliente = $this->cliente();
        $f = $this->funda();
        $ipad = ProductoApple::create([
            'modelo' => 'iPad Air 11 M2', 'capacidad' => '128 GB', 'bateria' => '100', 'color' => 'Gris', 'procedencia' => 'X',
            'numero_serie' => 'SERIPAD1', 'precio_costo' => 4000, 'precio_venta' => 5200, 'tiene_imei' => false, 'estado' => 'disponible', 'condicion' => 'Nuevo',
        ]);
        $this->publicar('producto_apple', $ipad->id, 'iPad Air 11 M2 128 GB Gris', 'productos-apple');

        $this->comprar($cliente, ["producto_general:{$f->id}", "producto_apple:{$ipad->id}"])->assertSessionHasNoErrors();

        $this->assertEquals(5200 + 90 - 200, (float) Pedido::sole()->total);
        // Un Magic Keyboard o un Pencil «para iPad» no es un iPad
        $this->assertFalse(ValeBienvenida::califica('producto_apple', 'Magic Keyboard para iPad Pro'));
        // MacBook sí (inventario y proveedor la traen como «computadora»); otros Mac y fundas, no
        $this->assertTrue(ValeBienvenida::califica('computadora', 'MacBook Air M2'));
        $this->assertTrue(ValeBienvenida::califica('computadora', 'MACBOOK AIR M5 2026 13" 16GB/512GB'));
        $this->assertTrue(ValeBienvenida::califica('producto_apple', 'Apple MacBook Pro 14 M5 Pro'));
        $this->assertFalse(ValeBienvenida::califica('computadora', 'iMac 24 M4'));
        $this->assertFalse(ValeBienvenida::califica('computadora', 'Mac mini M4'));
        $this->assertFalse(ValeBienvenida::califica('producto_general', 'Funda para MacBook Air 13'));
        $this->assertFalse(ValeBienvenida::califica('producto_general', 'MacBook sleeve'));
        $this->assertTrue(ValeBienvenida::califica('celular', 'Samsung Galaxy S24'));
    }

    public function test_pedido_cancelado_sin_pagar_devuelve_el_vale_y_no_revive_si_se_uso_en_otro(): void
    {
        $cliente = $this->cliente();
        $a = $this->iphone();
        $b = $this->iphone(7000);

        $this->comprar($cliente, ["celular:{$a->id}"]);
        $primero = Pedido::sole();
        ConfirmadorDePago::cancelar($primero, 'Se arrepintió');
        $this->assertNotNull(ValeBienvenida::usable($cliente->fresh()), 'cancelado sin pago: el vale vuelve');

        $this->comprar($cliente, ["celular:{$b->id}"]);
        $segundo = Pedido::latest('id')->first();
        $this->assertEquals(6800, (float) $segundo->total);
        $this->assertSame($segundo->id, (int) Vale::sole()->canje_id);
        $this->assertFalse(ValeBienvenida::sigueEn($primero->fresh()), 'el primero ya no puede revivir con el vale');
    }

    /* ─── Una vez por persona ─────────────────────────────────────────────── */

    public function test_dos_cuentas_con_el_mismo_telefono_solo_una_cobra_el_vale(): void
    {
        $ana = $this->cliente(['email' => 'ana@example.com']);
        $otra = $this->cliente(['email' => 'ana.otra@example.com', 'telefono' => '+591 700-11223']);
        $a = $this->iphone();
        $b = $this->iphone();

        $this->comprar($ana, ["celular:{$a->id}"]);
        $this->actingAs($otra, 'cliente')->get('/checkout')->assertInertia(fn (Assert $p) => $p
            ->where('vale.aviso', ValeBienvenida::YA_USADO)->where('valeBienvenida', null));
        $this->comprar($otra, ["celular:{$b->id}"])->assertSessionHasNoErrors();

        $this->assertEquals([6300, 6500], Pedido::orderBy('id')->pluck('total')->map(fn ($t) => (float) $t)->all());
        $this->assertSame(1, Vale::whereNotNull('canjeado_en')->count());
    }

    public function test_el_telefono_escrito_en_el_checkout_tambien_cuenta(): void
    {
        $ana = $this->cliente(['email' => 'ana@example.com']);
        $primo = $this->cliente(['email' => 'primo@example.com', 'telefono' => '79999999']);
        $a = $this->iphone();
        $b = $this->iphone();

        $this->comprar($ana, ["celular:{$a->id}"]);
        // El primo pone el teléfono de Ana en su pedido: ese teléfono ya canjeó
        $this->comprar($primo, ["celular:{$b->id}"], ['telefono_cliente' => '70011223'])->assertSessionHasNoErrors();

        $segundo = Pedido::latest('id')->first();
        $this->assertEquals(6500, (float) $segundo->total);
        $this->assertTrue($segundo->eventos()->where('detalle', ValeBienvenida::YA_USADO)->exists(), 'se le avisa por qué');
    }

    public function test_la_cuenta_queda_marcada_aunque_compre_con_otro_telefono(): void
    {
        $ana = $this->cliente(['email' => 'ana@example.com']);
        // Ana compra poniendo el teléfono de su esposo; después abre otra cuenta con su propio teléfono
        $this->comprar($ana, ["celular:{$this->iphone()->id}"], ['telefono_cliente' => '79999999']);
        $otra = $this->cliente(['email' => 'ana2@example.com', 'telefono' => '070011223']);

        $this->assertNull(ValeBienvenida::usable($otra));
        $this->comprar($otra, ["celular:{$this->iphone()->id}"])->assertSessionHasNoErrors();
        $this->assertEquals(6500, (float) Pedido::latest('id')->first()->total);
    }

    public function test_el_telefono_se_normaliza_igual_con_cero_00_o_591(): void
    {
        foreach (['70011223', '070011223', '+591 700-11223', '0059170011223', '591070011223'] as $t) {
            $this->assertSame('59170011223', ValeBienvenida::telefono($t), $t);
        }
        $this->assertSame('13055551234', ValeBienvenida::telefono('+1 (305) 555-1234'));
        $this->assertNull(ValeBienvenida::telefono('123'));
    }

    public function test_borrar_la_cuenta_no_libera_su_correo_ni_su_telefono(): void
    {
        $vale = ValeBienvenida::deCliente($ana = $this->cliente(['email' => 'ana@example.com']));
        $this->venderEnPanel($this->iphone(), $vale->codigo, ['telefono_cliente' => '70011223'])->assertOk();
        $ana->delete();

        $this->assertNotNull($vale->fresh()->canjeado_en, 'el canje se queda');
        $this->assertNull(ValeBienvenida::usable($this->cliente(['email' => 'ana@example.com', 'telefono' => '78888888'])));
    }

    public function test_un_pago_tardio_no_revive_el_pedido_si_el_vale_ya_esta_en_otro(): void
    {
        $cliente = $this->cliente();
        $this->comprar($cliente, ["celular:{$this->iphone()->id}"]);
        $primero = Pedido::sole();
        ConfirmadorDePago::cancelar($primero, 'Venció');
        $primero->forceFill(['expira_en' => now()->subMinute()])->saveQuietly(); // como uno vencido solo
        $this->comprar($cliente, ["celular:{$this->iphone(7000)->id}"]);

        CobroDetectado::aplicar($primero->fresh(), 'QR-TARDE', 6300, 'BOB', null, [], 'qr');

        $primero->refresh();
        $this->assertSame([Pedido::CANCELADO, CobroDetectado::REVISAR], [$primero->estado, $primero->cobro_estado]);
    }

    public function test_la_base_no_deja_dos_canjes_con_el_mismo_telefono(): void
    {
        [$v1, $v2] = [ValeBienvenida::deCliente($this->cliente()), ValeBienvenida::deCliente($this->cliente(['telefono' => '71111111']))];
        $v1->forceFill(['canjeado_en' => now(), 'telefono_canje' => '59170011223'])->save();

        $this->expectException(UniqueConstraintViolationException::class);
        $v2->forceFill(['canjeado_en' => now(), 'telefono_canje' => '59170011223'])->save();
    }

    public function test_canjear_con_un_correo_ya_usado_falla_aunque_la_revision_previa_no_lo_viera(): void
    {
        $v1 = ValeBienvenida::deCliente($this->cliente(['email' => 'a@gmail.com']));
        $v2 = ValeBienvenida::deCliente($this->cliente(['email' => 'b@gmail.com', 'telefono' => '71111111']));
        ValeBienvenida::canjear($v1, 'venta', 1, 'A.N.A+promo@gmail.com', null);

        $this->expectException(ValidationException::class);
        ValeBienvenida::canjear($v2, 'venta', 2, 'ana@googlemail.com', null); // la misma casilla de Gmail
    }

    /* ─── Lo que ve cada uno ──────────────────────────────────────────────── */

    public function test_el_visitante_ve_el_precio_con_vale_y_la_invitacion(): void
    {
        $this->iphone();
        $this->funda();

        $this->get('/catalogo')->assertInertia(fn (Assert $p) => $p
            ->where('valeBienvenida', ['monto' => 200, 'codigo' => null, 'regalo' => 'funda y vidrio templado', 'conCuenta' => false])
            ->where('products', fn ($lista) => collect($lista)->pluck('vale', 'type')->sortKeys()->all() === ['celular' => true, 'producto_general' => false]));
        $this->assertSame(0, Vale::count(), 'un visitante no crea vales');
    }

    public function test_el_equipo_ve_lo_mismo_que_un_visitante_y_las_cuentas_con_pedidos_no_ven_el_vale(): void
    {
        $this->actingAs(User::factory()->create(['rol' => 'vendedor']))->get('/catalogo')
            ->assertInertia(fn (Assert $p) => $p->where('valeBienvenida.codigo', null)->where('valeBienvenida.conCuenta', false));
        $this->assertSame(0, Vale::count(), 'el equipo no recibe vale');

        // Ya compró antes de que existiera el vale: no es un cliente nuevo
        $antiguo = $this->cliente();
        $this->comprar($antiguo, ["producto_general:{$this->funda()->id}"]);
        Vale::query()->delete();

        $this->actingAs($antiguo, 'cliente')->get('/catalogo')->assertInertia(fn (Assert $p) => $p->where('valeBienvenida', null));
        $this->assertSame(0, Vale::count());
    }

    public function test_apagado_no_se_muestra_ni_se_aplica(): void
    {
        ConfiguracionTienda::set('vale_bienvenida_activo', '0');
        $cliente = $this->cliente();
        $c = $this->iphone();

        $this->get('/catalogo')->assertInertia(fn (Assert $p) => $p->where('valeBienvenida', null));
        $this->comprar($cliente, ["celular:{$c->id}"]);

        $this->assertEquals(6500, (float) Pedido::sole()->total);
        $this->assertSame(0, Vale::count());
        $this->venderEnPanel($this->iphone(), 'AB-XXXXXX')->assertJsonValidationErrors('vale_codigo');
    }

    public function test_el_admin_apaga_el_vale_y_cambia_el_monto_desde_configuracion(): void
    {
        $admin = User::factory()->create(['rol' => 'admin']);
        $form = ['whatsapp_enabled' => false, 'whatsapp_numero' => '', 'tienda_nombre' => 'Apple Boss']; // lo que manda la pantalla
        $this->actingAs($admin)->get('/admin/configuracion/tienda')
            ->assertInertia(fn (Assert $p) => $p->where('vale.activo', true)->where('vale.monto', 200));

        $this->actingAs($admin)->post(route('admin.configuracion.tienda.update'), $form + ['vale_bienvenida_activo' => false, 'vale_bienvenida_monto' => 150])
            ->assertSessionHasNoErrors();
        $this->assertFalse(ValeBienvenida::activo());
        $this->assertEquals(150, ValeBienvenida::monto());

        $this->actingAs($admin)->post(route('admin.configuracion.tienda.update'), $form + ['vale_bienvenida_monto' => 5000])
            ->assertSessionHasErrors('vale_bienvenida_monto');
    }

    public function test_mi_cuenta_muestra_el_codigo_con_la_guia(): void
    {
        $cliente = $this->cliente();

        $this->actingAs($cliente, 'cliente')->get('/mi-cuenta')->assertInertia(fn (Assert $p) => $p
            ->where('vale.estado', 'disponible')->where('vale.monto', 200)
            ->where('vale.codigo', fn ($c) => preg_match('/^AB-[2-9A-HJKMNP-Z]{6}$/', $c) === 1));
    }

    /* ─── Pagos: lo que se cobra es el total con el vale ─────────────────── */

    public function test_el_qr_y_libelula_cobran_el_total_con_el_vale(): void
    {
        config(['pagos.baneco' => [
            'habilitado' => true, 'base_url' => 'https://banco.test/ApiGateway/', 'usuario' => 'A00000', 'clave' => '1234',
            'llave_aes' => 'LLAVE-DE-EJEMPLO-PARA-PRUEBAS-00', 'cuenta' => '1234567890', 'secreto_aviso' => 's',
        ], 'pagos.libelula.habilitado' => true, 'pagos.libelula.appkey' => 'k', 'pagos.libelula.base_url' => 'https://api.libelula.bo/rest/']);
        $montos = [];
        Http::fake(function ($r) use (&$montos) {
            if (str_contains($r->url(), 'authenticate')) {
                return Http::response(['token' => 'TKN', 'responseCode' => 0]);
            }
            if (str_contains($r->url(), 'generateQR')) {
                $montos['qr'] = $r['amount'];

                return Http::response(['qrId' => 'QR1', 'qrImage' => 'img', 'responseCode' => 0]);
            }
            if (str_contains($r->url(), 'deuda/registrar')) {
                $montos['libelula'] = collect($r['lineas_detalle_deuda'])->sum(fn ($l) => $l['costo_unitario'] * $l['cantidad']);

                return Http::response(['error' => 0, 'url_pasarela_pagos' => 'https://libelula.bo/x', 'id_transaccion' => 'tx']);
            }

            return Http::response([], 500);
        });

        $cliente = $this->cliente();
        $c = $this->iphone();
        $this->comprar($cliente, ["celular:{$c->id}"], ['metodo_pago' => 'qr_baneco'])->assertSessionHasNoErrors();
        $pedido = Pedido::sole();

        CobroQr::imagen($pedido);
        Libelula::registrarDeuda($pedido->load('items'));

        $this->assertEquals(['qr' => 6300, 'libelula' => 6300], array_map('floatval', $montos));
    }

    /* ─── WhatsApp → venta en el panel ────────────────────────────────────── */

    public function test_el_vendedor_canjea_el_codigo_una_sola_vez_y_descuenta_en_la_nota(): void
    {
        $vale = ValeBienvenida::deCliente($this->cliente());

        $this->venderEnPanel($this->iphone(), strtolower($vale->codigo))->assertOk();

        $venta = Venta::with('items')->sole();
        $this->assertEquals([6300, 1300, 200], [(float) $venta->subtotal, (float) $venta->ganancia_neta, (float) $venta->items[0]->descuento]);
        $this->assertStringContainsString('Regalo: funda y vidrio templado', $venta->notas_adicionales);
        $this->assertSame(['venta', $venta->id, '59171234567'], [$vale->fresh()->canje_tipo, (int) $vale->fresh()->canje_id, $vale->fresh()->telefono_canje]);

        // El mismo código otra vez, en el panel o en la web: no
        $otro = $this->iphone();
        $this->venderEnPanel($otro, $vale->codigo, ['telefono_cliente' => '76666666'])->assertJsonValidationErrors('vale_codigo');
        $this->assertSame('disponible', $otro->fresh()->estado, 'la venta rechazada no se registró');
        $this->assertNull(ValeBienvenida::usable($vale->usuario), 'en la web tampoco');
    }

    public function test_el_vendedor_no_puede_canjear_un_codigo_inexistente_ni_sin_celular(): void
    {
        $this->venderEnPanel($this->iphone(), 'AB-ZZZZZZ')->assertJsonValidationErrors('vale_codigo');

        $vale = ValeBienvenida::deCliente($this->cliente());
        $f = $this->funda();
        $this->actingAs(User::factory()->create(['rol' => 'vendedor']))->postJson(route('vendedor.ventas.store'), [
            'nombre_cliente' => 'X', 'tipo_venta' => 'producto', 'metodo_pago' => 'efectivo', 'vale_codigo' => $vale->codigo,
            'items' => [['tipo' => 'producto_general', 'producto_id' => $f->id, 'cantidad' => 1, 'descuento' => 0]],
        ])->assertJsonValidationErrors('vale_codigo');

        $this->assertSame(0, Venta::count());
        $this->assertNull($vale->fresh()->canjeado_en);
    }

    public function test_el_vendedor_puede_escribir_el_codigo_sin_ab_ni_guion(): void
    {
        $vale = ValeBienvenida::deCliente($this->cliente());
        $this->venderEnPanel($this->iphone(), ' ' . strtolower(substr($vale->codigo, 3)))->assertOk();
        $this->assertSame('venta', $vale->fresh()->canje_tipo);

        $otro = ValeBienvenida::deCliente($this->cliente(['telefono' => '75555555']));
        $this->venderEnPanel($this->iphone(), str_replace('-', '—', $otro->codigo), ['telefono_cliente' => '75555555'])->assertOk();
        $this->assertSame('venta', $otro->fresh()->canje_tipo);
    }

    public function test_el_codigo_usado_en_la_web_no_sirve_en_el_panel_y_una_persona_no_cobra_dos(): void
    {
        $ana = $this->cliente();
        $this->comprar($ana, ["celular:{$this->iphone()->id}"]);

        $this->venderEnPanel($this->iphone(), Vale::where('user_id', $ana->id)->value('codigo'))->assertJsonValidationErrors('vale_codigo');

        // Otra cuenta, pero en la venta el vendedor anota el teléfono de Ana: ya canjeó
        $otra = ValeBienvenida::deCliente($this->cliente(['telefono' => '75555555']));
        $this->venderEnPanel($this->iphone(), $otra->codigo, ['telefono_cliente' => '700 11 223'])->assertJsonValidationErrors('vale_codigo');
        $this->assertSame(0, Venta::count());
    }

    /* ─── La lista del panel ──────────────────────────────────────────────── */

    public function test_el_admin_ve_cada_vale_con_su_dueno_y_donde_se_uso(): void
    {
        $usado = ValeBienvenida::deCliente($this->cliente(['name' => 'Rosa Vargas', 'telefono' => '71230045']));
        $this->venderEnPanel($this->iphone(), $usado->codigo, ['telefono_cliente' => '71230045'])->assertOk();
        $libre = ValeBienvenida::deCliente($this->cliente(['telefono' => '75555555']));
        // Su pedido web se canceló sin pago: el vale vuelve a estar disponible
        $devuelto = $this->cliente(['telefono' => '74444444']);
        $this->comprar($devuelto, ["celular:{$this->iphone()->id}"]);
        ConfirmadorDePago::cancelar(Pedido::sole(), 'Se arrepintió');

        $admin = User::factory()->create(['rol' => 'admin']);
        $lista = fn (array $q = []) => $this->actingAs($admin)->get(route('admin.vales.index', $q));

        $lista()->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Vales/Index')
            ->has('vales.data', 3)
            ->where('resumen.entregados', 3)
            ->where('resumen.usados', 1)
            ->where('resumen.descontado', 200));

        // Con el número tal como llega por WhatsApp
        $lista(['q' => '+591 7123 0045'])->assertInertia(fn (Assert $page) => $page
            ->has('vales.data', 1)
            ->where('vales.data.0.codigo', $usado->codigo)
            ->where('vales.data.0.estado', 'usado')
            ->where('vales.data.0.canje.tipo', 'venta')
            ->where('vales.data.0.canje.codigo', Venta::sole()->codigo_nota));

        // Con el código en minúsculas
        $lista(['q' => strtolower(substr($libre->codigo, 3))])->assertInertia(fn (Assert $page) => $page
            ->has('vales.data', 1)
            ->where('vales.data.0.estado', 'disponible')
            ->where('vales.data.0.canje', null));

        $lista(['q' => '74444444'])->assertInertia(fn (Assert $page) => $page
            ->has('vales.data', 1)
            ->where('vales.data.0.estado', 'disponible'));

        // Un cliente de la tienda no entra al panel
        $this->actingAs($devuelto, 'cliente')->get(route('admin.vales.index'))->assertForbidden();
    }

    /* ─── Teléfono obligatorio ────────────────────────────────────────────── */

    public function test_sin_telefono_no_hay_vale_hasta_que_lo_agrega(): void
    {
        $google = $this->cliente(['telefono' => null]);

        $this->assertNull(ValeBienvenida::deCliente($google), 'sin teléfono no se entrega el vale');
        $this->assertSame(0, Vale::count());

        // «Mi cuenta» y el checkout lo mandan primero a poner su teléfono, y después vuelve a donde iba
        $this->actingAs($google, 'cliente')->get(route('cuenta.index'))->assertRedirect(route('cuenta.telefono'));
        $this->actingAs($google, 'cliente')->get(route('checkout'))->assertRedirect(route('cuenta.telefono'));
        $this->actingAs($google, 'cliente')->get(route('cuenta.telefono'))
            ->assertInertia(fn (Assert $page) => $page->component('Store/Cuenta/Telefono')->where('vale', 200));

        $this->actingAs($google, 'cliente')->post(route('cuenta.telefono.guardar'), ['telefono' => 'no sé'])->assertSessionHasErrors('telefono');
        $this->actingAs($google, 'cliente')->post(route('cuenta.telefono.guardar'), ['telefono' => '+591 7123 0099'])
            ->assertRedirect(route('checkout'));

        $this->assertSame('+591 7123 0099', $google->fresh()->telefono);
        $this->assertNotNull(ValeBienvenida::usable($google->fresh()), 'con teléfono ya tiene su vale');
    }

    public function test_un_vale_de_cuenta_sin_telefono_no_se_aplica_en_la_web_y_en_el_panel_pide_el_telefono(): void
    {
        // Un vale entregado antes de la regla, a una cuenta de Google sin teléfono
        $cuenta = $this->cliente();
        $vale = ValeBienvenida::deCliente($cuenta);
        $cuenta->forceFill(['telefono' => null])->save();

        $this->assertNull(ValeBienvenida::usable($cuenta->fresh()));
        $admin = User::factory()->create(['rol' => 'admin']);
        $this->actingAs($admin)->get(route('admin.vales.index'))
            ->assertInertia(fn (Assert $page) => $page->where('vales.data.0.estado', 'sin_telefono'));

        // En la venta por WhatsApp, sin el teléfono del cliente no se canjea
        $this->venderEnPanel($this->iphone(), $vale->codigo, ['telefono_cliente' => null])->assertJsonValidationErrors('vale_codigo');
        $this->assertNull($vale->fresh()->canjeado_en);
        $this->venderEnPanel($this->iphone(), $vale->codigo, ['telefono_cliente' => '71230077'])->assertOk();
        $this->assertSame('59171230077', $vale->fresh()->telefono_canje);
    }

    public function test_las_tarjetas_de_seminuevos_tambien_saben_si_llevan_vale(): void
    {
        $this->iphone();
        CatalogoPublicacion::query()->update(['condicion' => 'Seminuevo']);

        $this->get('/seminuevos')->assertInertia(fn (Assert $page) => $page->where('celulares.0.vale', true));
    }
}
