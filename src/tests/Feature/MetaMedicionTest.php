<?php

namespace Tests\Feature;

use App\Jobs\EnviarEventoMeta;
use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\ConfiguracionTienda;
use App\Models\MetaEvento;
use App\Models\Pedido;
use App\Models\User;
use App\Support\Checkout\ConfirmadorDePago;
use App\Support\Checkout\CreadorDePedido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

/**
 * Píxel de Meta + API de conversiones (IMPLEMENTACION-PIXEL-CAPI.md): sin consentimiento no sale nada, un solo
 * Purchase por pedido y solo con el pago confirmado, reintentos si Meta falla, y los UTMs del anuncio en el pedido.
 * Datos ficticios; ninguna petición sale a Meta (Http::preventStrayRequests).
 */
class MetaMedicionTest extends TestCase
{
    use RefreshDatabase;

    private const PIXEL = '1234567890123';

    private const TOKEN = 'TOKEN-DE-PRUEBA-NO-REAL';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // La nota de venta guarda el dólar del día: ya leído, para que no salga a buscarlo
        Cache::put('tc.blue.ultimo', 13.0);
        Cache::put('tc.blue.momento', now()->toIso8601String());
        Http::preventStrayRequests();
    }

    private function encenderMeta(): void
    {
        config(['meta.pixel_id' => self::PIXEL, 'meta.capi_token' => self::TOKEN, 'meta.test_event_code' => null]);
    }

    private function celular(): Celular
    {
        $c = Celular::create([
            'modelo' => 'iPhone 15', 'capacidad' => '128 GB', 'color' => 'Azul',
            'imei_1' => fake()->unique()->numerify('35##############'), 'imei_2' => fake()->unique()->numerify('35##############'),
            'numero_serie' => fake()->unique()->bothify('SER#####'), 'estado_imei' => 'libre', 'procedencia' => 'EEUU',
            'precio_costo' => 5000, 'precio_venta' => 6500, 'estado' => 'disponible', 'condicion' => 'Nuevo',
        ]);
        CatalogoPublicacion::create([
            'producto_tipo' => 'celular', 'producto_id' => $c->id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => 'iPhone 15 128 GB Azul', 'slug' => fake()->unique()->slug(3), 'resumen' => 'Disponible.',
            'condicion' => 'Nuevo', 'categoria' => 'celulares',
        ]);

        return $c;
    }

    private function datos(array $extra = []): array
    {
        return array_merge([
            'nombre_cliente' => 'Cliente Ficticio', 'email_cliente' => 'ficticio@example.com',
            'telefono_cliente' => '70000001', 'tipo_entrega' => 'retiro',
        ], $extra);
    }

    /** Un pedido de alguien que aceptó las cookies de publicidad. */
    private function pedidoConConsentimiento(): Pedido
    {
        return CreadorDePedido::crear(['celular:' . $this->celular()->id], $this->datos([
            'atribucion' => ['meta_consentimiento' => true, 'meta_fbp' => 'fb.1.1764720000000.1234567890', 'utm_source' => 'facebook'],
        ]));
    }

    /* ─── Purchase ───────────────────────────────────────────────────────── */

    public function test_sin_consentimiento_no_se_registra_ni_se_envia_nada(): void
    {
        $this->encenderMeta();
        Queue::fake([EnviarEventoMeta::class]);

        $pedido = CreadorDePedido::crear(['celular:' . $this->celular()->id], $this->datos());
        ConfirmadorDePago::confirmar($pedido, referencia: 'QR-1');

        $this->assertFalse($pedido->fresh()->meta_consentimiento);
        $this->assertDatabaseCount('meta_eventos', 0);
        Queue::assertNothingPushed();
    }

    public function test_sin_pixel_o_sin_token_no_se_envia_aunque_haya_consentimiento(): void
    {
        Queue::fake([EnviarEventoMeta::class]);
        config(['meta.pixel_id' => null, 'meta.capi_token' => self::TOKEN]);
        ConfirmadorDePago::confirmar($this->pedidoConConsentimiento());

        config(['meta.pixel_id' => self::PIXEL, 'meta.capi_token' => null]);
        ConfirmadorDePago::confirmar($this->pedidoConConsentimiento());

        $this->assertDatabaseCount('meta_eventos', 0);
        Queue::assertNothingPushed();
    }

    public function test_un_solo_purchase_por_pedido_aunque_el_estado_cambie_varias_veces(): void
    {
        $this->encenderMeta();
        Queue::fake([EnviarEventoMeta::class]);

        $pedido = $this->pedidoConConsentimiento();
        // Crear el pedido y reportar el pago no es una compra todavía
        ConfirmadorDePago::marcarEnRevision($pedido, null, 'REF-1');
        $this->assertDatabaseCount('meta_eventos', 0);

        ConfirmadorDePago::confirmar($pedido->fresh(), referencia: 'QR-1');
        ConfirmadorDePago::confirmar($pedido->fresh(), referencia: 'QR-2'); // el admin confirma dos veces
        foreach ([Pedido::PREPARANDO, Pedido::ENVIADO, Pedido::ENTREGADO] as $estado) {
            $pedido->fresh()->update(['estado' => $estado]);
        }
        // Si alguien lo vuelve a «pagado» a mano, tampoco hay un segundo Purchase
        $pedido->fresh()->update(['estado' => Pedido::PAGADO]);

        $this->assertSame(1, MetaEvento::where('event_id', 'purchase-' . $pedido->id)->count());
        Queue::assertPushed(EnviarEventoMeta::class, 1);
    }

    public function test_el_admin_confirma_el_pago_sin_el_comprador_y_el_servidor_envia_la_compra(): void
    {
        $this->encenderMeta();
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);

        $pedido = $this->pedidoConConsentimiento();
        $admin = User::factory()->create(['rol' => 'admin']);
        $this->actingAs($admin)->post(route('admin.pedidos.confirmarPago', $pedido), ['referencia' => 'QR-99'])->assertSessionHasNoErrors();

        $evento = MetaEvento::sole();
        $this->assertSame(MetaEvento::ENVIADO, $evento->estado);

        Http::assertSentCount(1);
        Http::assertSent(function (PeticionHttp $r) use ($pedido) {
            $dato = $r['data'][0];

            return $r->url() === 'https://graph.facebook.com/' . config('meta.graph_version') . '/' . self::PIXEL . '/events'
                && $r['access_token'] === self::TOKEN // en el cuerpo, nunca en la URL
                && ! str_contains($r->url(), self::TOKEN)
                && $dato['event_name'] === 'Purchase'
                && $dato['event_id'] === 'purchase-' . $pedido->id
                && $dato['custom_data']['currency'] === 'BOB'
                && $dato['custom_data']['content_ids'] === ['celular-' . $pedido->items->first()->producto_id]
                && $dato['user_data']['em'] === [hash('sha256', 'ficticio@example.com')]
                && $dato['user_data']['ph'] === [hash('sha256', '59170000001')]
                // Nada en claro: ni el correo, ni el teléfono, ni el IMEI
                && ! str_contains($r->body(), 'ficticio@example.com')
                && ! str_contains($r->body(), '70000001')
                && ! str_contains($r->body(), (string) Celular::first()->imei_1);
        });
    }

    public function test_cancelado_antes_de_enviarse_no_manda_la_compra(): void
    {
        $this->encenderMeta();
        Queue::fake([EnviarEventoMeta::class]);
        Http::fake();

        $pedido = $this->pedidoConConsentimiento();
        ConfirmadorDePago::confirmar($pedido);
        $pedido->fresh()->forceFill(['estado' => Pedido::CANCELADO])->save(); // devolución: el pedido se anula

        (new EnviarEventoMeta(MetaEvento::sole()->id))->handle();

        Http::assertNothingSent();
        $this->assertSame(MetaEvento::DESCARTADO, MetaEvento::sole()->estado);
    }

    public function test_cancelado_sin_pagar_nunca_registra_compra(): void
    {
        $this->encenderMeta();
        Queue::fake([EnviarEventoMeta::class]);

        $pedido = $this->pedidoConConsentimiento();
        ConfirmadorDePago::cancelar($pedido, 'Se arrepintió');

        $this->assertDatabaseCount('meta_eventos', 0);
        Queue::assertNothingPushed();
    }

    public function test_si_meta_falla_se_reintenta_y_el_registro_no_guarda_secretos(): void
    {
        $this->encenderMeta();
        Queue::fake([EnviarEventoMeta::class]);
        Log::spy();
        Http::fake(['graph.facebook.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'Service temporarily unavailable']], 500)
            ->push(['events_received' => 1], 200)]);

        ConfirmadorDePago::confirmar($this->pedidoConConsentimiento());
        $job = new EnviarEventoMeta(MetaEvento::sole()->id);

        // La cola reintenta 5 veces con espera creciente
        $this->assertSame(5, $job->tries);
        $this->assertSame([60, 300, 900, 3600], $job->backoff);
        $this->assertSame('meta-evento-' . MetaEvento::sole()->id, $job->uniqueId());

        try {
            $job->handle();
            $this->fail('un error de Meta tiene que lanzar la excepción para que la cola reintente');
        } catch (RuntimeException) {
        }
        $evento = MetaEvento::sole();
        $this->assertSame([MetaEvento::ERROR, 1], [$evento->estado, $evento->intentos]);
        $this->assertStringContainsString('HTTP 500', $evento->ultimo_error);
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($m) => str_contains($m, 'HTTP 500')
            && ! str_contains($m, self::TOKEN) && ! str_contains($m, 'ficticio@example.com'));

        $job->handle(); // el reintento
        $evento->refresh();
        $this->assertSame([MetaEvento::ENVIADO, 2, null], [$evento->estado, $evento->intentos, $evento->ultimo_error]);

        $job->handle(); // un tercer intento ya no envía nada: el evento figura enviado
        Http::assertSentCount(2);

        $job->failed(new RuntimeException('x')); // y un «failed» tardío no pisa el enviado
        $this->assertSame(MetaEvento::ENVIADO, $evento->fresh()->estado);
    }

    public function test_agotados_los_intentos_queda_fallido(): void
    {
        $this->encenderMeta();
        Queue::fake([EnviarEventoMeta::class]);
        ConfirmadorDePago::confirmar($this->pedidoConConsentimiento());

        (new EnviarEventoMeta(MetaEvento::sole()->id))->failed(new RuntimeException('Meta no respondió'));

        $this->assertSame(MetaEvento::FALLIDO, MetaEvento::sole()->estado);
    }

    /* ─── Atribución: UTMs y consentimiento ──────────────────────────────── */

    public function test_los_utms_del_anuncio_y_el_consentimiento_llegan_al_pedido(): void
    {
        $celular = $this->celular();
        $this->actingAs(User::factory()->create(['rol' => 'cliente']));

        $this->get('/catalogo?utm_source=facebook&utm_medium=paid&utm_campaign=navidad-wa&utm_content=AB-WA-01'
            . '&fbclid=IwAR0abc-123&campaign_id=120251975915660398&adset_id=987654321&ad_id={{ad.id}}')->assertOk();
        $this->assertSame('navidad-wa', session('atribucion.utm_campaign'));
        $this->assertArrayNotHasKey('meta_anuncio_id', session('atribucion')); // macro sin resolver: se ignora

        $this->withUnencryptedCookies(['ab_consentimiento' => 'meta', '_fbp' => 'fb.1.1764720000000.987654321'])
            ->post('/checkout', $this->datos(['claves' => ["celular:{$celular->id}"], 'metodo_pago' => 'efectivo_tienda']))
            ->assertRedirect();

        $pedido = Pedido::sole();
        $this->assertSame(
            ['facebook', 'paid', 'navidad-wa', 'AB-WA-01', 'IwAR0abc-123', '120251975915660398', '987654321', null, '/catalogo', true, 'fb.1.1764720000000.987654321'],
            [$pedido->utm_source, $pedido->utm_medium, $pedido->utm_campaign, $pedido->utm_content, $pedido->fbclid, $pedido->meta_campana_id,
                $pedido->meta_conjunto_id, $pedido->meta_anuncio_id, $pedido->pagina_entrada, (bool) $pedido->meta_consentimiento, $pedido->meta_fbp],
        );
        // Sin la cookie _fbc, se arma desde el fbclid de la URL
        $this->assertMatchesRegularExpression('/^fb\.1\.\d{13}\.IwAR0abc-123$/', $pedido->meta_fbc);
        $this->assertTrue($pedido->vinoDeMeta());
    }

    public function test_sin_consentimiento_el_pedido_guarda_la_campana_pero_no_los_identificadores_de_meta(): void
    {
        $celular = $this->celular();
        $this->actingAs(User::factory()->create(['rol' => 'cliente']));
        $this->get('/catalogo?utm_source=instagram&fbclid=IwAR0xyz')->assertOk();

        $this->withUnencryptedCookies(['ab_consentimiento' => 'no', '_fbp' => 'fb.1.1764720000000.555'])
            ->post('/checkout', $this->datos(['claves' => ["celular:{$celular->id}"], 'metodo_pago' => 'efectivo_tienda']))
            ->assertRedirect();

        $pedido = Pedido::sole();
        $this->assertSame(['instagram', false, null, null, null], [$pedido->utm_source, (bool) $pedido->meta_consentimiento, $pedido->meta_fbp, $pedido->meta_fbc, $pedido->meta_user_agent]);
    }

    /* ─── Píxel en la tienda y CSP ───────────────────────────────────────── */

    public function test_sin_id_del_pixel_la_tienda_no_lo_recibe_y_la_csp_no_abre_facebook(): void
    {
        config(['app.env' => 'production', 'meta.pixel_id' => null]);

        $r = $this->get('/catalogo')->assertOk();
        $r->assertInertia(fn (Assert $p) => $p->where('tienda.medicion.meta', null));
        $this->assertStringNotContainsString('facebook', $r->headers->get('Content-Security-Policy'));
    }

    public function test_con_el_pixel_la_csp_suma_solo_los_dominios_de_meta(): void
    {
        config(['app.env' => 'production', 'meta.pixel_id' => null]);
        $antes = $this->get('/catalogo')->headers->get('Content-Security-Policy');

        $admin = User::factory()->create(['rol' => 'admin']);
        $this->actingAs($admin)->patch(route('admin.trafico.medicion'), ['ga4' => '', 'clarity' => '', 'meta' => self::PIXEL])->assertSessionHasNoErrors();
        $this->assertSame(self::PIXEL, ConfiguracionTienda::get('medicion_meta'));
        auth()->logout();

        $r = $this->get('/catalogo');
        $r->assertInertia(fn (Assert $p) => $p->where('tienda.medicion.meta', self::PIXEL));
        $csp = $r->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("script-src 'self' 'unsafe-inline' https://static.cloudflareinsights.com https://connect.facebook.net;", $csp);
        $this->assertStringContainsString('https://cloudflareinsights.com https://static.cloudflareinsights.com https://www.facebook.com;', $csp);
        $this->assertStringContainsString('https://tile.openstreetmap.org https://www.facebook.com;', $csp);
        // Contact sale por un formulario en un iframe que hace POST a www.facebook.com/tr/
        $this->assertStringContainsString("frame-src 'self' https://www.google.com https://maps.google.com https://www.facebook.com;", $csp);
        $this->assertStringContainsString("form-action 'self' https://www.facebook.com;", $csp);
        $this->assertStringContainsString("form-action 'self';", $antes);
        // Lo único que cambió son esos tres agregados: ningún comodín ni otro dominio
        $sinMeta = str_replace([' https://connect.facebook.net', ' https://www.facebook.com'], '', $csp);
        $this->assertSame($antes, $sinMeta);
        $this->assertStringNotContainsString('*.facebook', $csp);
        $this->assertStringNotContainsString('run.app', $csp); // medición privada de Meta: sigue cerrada
        $this->assertStringNotContainsString('on.aws', $csp);

        // Un ID que no son dígitos no se guarda
        $this->actingAs($admin)->patch(route('admin.trafico.medicion'), ['ga4' => '', 'clarity' => '', 'meta' => '<script>'])->assertSessionHasErrors('meta');
    }

    public function test_el_dataset_sin_dueno_confirmado_no_se_puede_activar(): void
    {
        // 394383963440692 («internacional»): ni por el .env ni por el panel
        config(['meta.pixel_id' => '394383963440692', 'meta.capi_token' => self::TOKEN]);
        $this->assertNull(\App\Support\Meta\Conversiones::pixelId());
        $this->assertFalse(\App\Support\Meta\Conversiones::capiHabilitada());

        $admin = User::factory()->create(['rol' => 'admin']);
        $this->actingAs($admin)->patch(route('admin.trafico.medicion'), ['ga4' => '', 'clarity' => '', 'meta' => '394383963440692'])->assertSessionHasErrors('meta');
        $this->assertNull(ConfiguracionTienda::get('medicion_meta'));
        $this->assertStringNotContainsString('394383963440692', (string) file_get_contents(base_path('.env.example')));
    }

    /* ─── Compra como invitado (detrás de un interruptor apagado) ─────────── */

    public function test_con_el_interruptor_apagado_comprar_sigue_pidiendo_cuenta(): void
    {
        config(['envios.compra_invitado' => false]);
        $celular = $this->celular();

        $this->get('/checkout')->assertRedirect();
        $this->post('/checkout', $this->datos(['claves' => ["celular:{$celular->id}"], 'metodo_pago' => 'efectivo_tienda']))->assertRedirect();
        $this->assertDatabaseCount('pedidos', 0);
    }

    public function test_el_invitado_compra_y_solo_abre_su_pedido_con_el_token(): void
    {
        config(['envios.compra_invitado' => true]);
        $celular = $this->celular();

        $this->get('/checkout')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Store/Checkout')->where('cliente.email', null));

        $r = $this->post('/checkout', $this->datos(['claves' => ["celular:{$celular->id}"], 'metodo_pago' => 'efectivo_tienda']));
        $pedido = Pedido::sole();
        $this->assertNull($pedido->user_id);
        $r->assertRedirect(route('checkout.pago', ['codigo' => $pedido->codigo, 't' => $pedido->token_seguimiento]));

        // Con el código solo, o con un token ajeno, no se abre
        $this->get(route('checkout.pago', ['codigo' => $pedido->codigo]))->assertNotFound();
        $this->get(route('checkout.pago', ['codigo' => $pedido->codigo, 't' => str_repeat('x', 40)]))->assertNotFound();
        $this->get(route('seguimiento.ver', ['codigo' => $pedido->codigo]))->assertNotFound();

        $this->get(route('checkout.pago', ['codigo' => $pedido->codigo, 't' => $pedido->token_seguimiento]))->assertOk();
    }
}
