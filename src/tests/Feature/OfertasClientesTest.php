<?php

namespace Tests\Feature;

use App\Models\PromoCliente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Marketing → Ofertas para clientes: se cargan en el panel y cada cliente las ve en «Mi cuenta». */
class OfertasClientesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['rol' => 'admin']);
    }

    public function test_el_admin_publica_una_oferta_y_el_cliente_la_ve_en_mi_cuenta_con_el_contador(): void
    {
        $this->actingAs($this->admin(), 'web')->post(route('admin.promos-clientes.store'), [
            'titulo' => 'Bs 200 menos en tu primer iPhone', 'codigo' => 'BIENVENIDA', 'enlace' => '/seminuevos',
        ])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        $cliente = User::factory()->create(['rol' => 'cliente']);
        $this->actingAs($cliente, 'cliente')->get('/mi-cuenta')->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('promos.0.titulo', 'Bs 200 menos en tu primer iPhone')
                ->where('promos.0.codigo', 'BIENVENIDA')
                ->where('auth.cliente.promos', 1));
    }

    public function test_no_se_ven_las_apagadas_ni_las_vencidas_y_las_de_bienvenida_solo_las_ven_las_cuentas_nuevas(): void
    {
        PromoCliente::create(['titulo' => 'Para todos']);
        PromoCliente::create(['titulo' => 'Apagada', 'activa' => false]);
        PromoCliente::create(['titulo' => 'Vencida', 'vence_en' => today()->subDay()]);
        PromoCliente::create(['titulo' => 'Vence hoy', 'vence_en' => today()]);
        PromoCliente::create(['titulo' => 'Bienvenida', 'solo_nuevos' => true]);

        $nueva = User::factory()->create(['rol' => 'cliente']);
        $vieja = User::factory()->create(['rol' => 'cliente']);
        $vieja->forceFill(['created_at' => now()->subDays(PromoCliente::DIAS_NUEVA + 1)])->save();

        $this->assertEqualsCanonicalizing(['Para todos', 'Vence hoy', 'Bienvenida'], PromoCliente::paraCliente($nueva)->pluck('titulo')->all());
        $this->assertEqualsCanonicalizing(['Para todos', 'Vence hoy'], PromoCliente::paraCliente($vieja->fresh())->pluck('titulo')->all());
    }

    public function test_el_enlace_solo_acepta_la_tienda_o_https_y_el_texto_va_sin_html(): void
    {
        $admin = $this->admin();
        foreach (['javascript:alert(1)', '//otro.com', 'http://otro.com'] as $malo) {
            $this->actingAs($admin, 'web')->post(route('admin.promos-clientes.store'), ['titulo' => 'X', 'enlace' => $malo])
                ->assertSessionHasErrors('enlace');
        }
        $this->assertDatabaseCount('promos_clientes', 0);

        $this->actingAs($admin, 'web')->post(route('admin.promos-clientes.store'), ['titulo' => '<b>Oferta</b>', 'enlace' => 'https://appleboss.com.bo/seminuevos']);
        $this->assertSame('Oferta', PromoCliente::first()->titulo);
    }

    public function test_el_interruptor_apaga_sin_tocar_lo_demas_y_un_vendedor_no_entra(): void
    {
        $promo = PromoCliente::create(['titulo' => 'Para todos', 'codigo' => 'ABC']);

        $this->actingAs($this->admin(), 'web')->patch(route('admin.promos-clientes.update', $promo), ['activa' => false]);
        $this->assertFalse($promo->fresh()->activa);
        $this->assertSame('ABC', $promo->fresh()->codigo);
        $this->app['auth']->forgetGuards();

        $vendedor = User::factory()->create(['rol' => 'vendedor']);
        $this->actingAs($vendedor, 'web')->get(route('admin.promos-clientes.index'))->assertForbidden();
    }

    public function test_el_cliente_cierra_su_sesion_desde_mi_cuenta(): void
    {
        $cliente = User::factory()->create(['rol' => 'cliente']);

        $this->actingAs($cliente, 'cliente')->post(route('cuenta.salir'))->assertRedirect('/');
        $this->assertGuest('cliente');
        $this->get('/mi-cuenta')->assertRedirect(route('cuenta.entrar'));
    }

    public function test_la_invitacion_a_crear_cuenta_muestra_al_visitante_el_titulo_de_la_bienvenida_sin_el_codigo(): void
    {
        $this->get('/catalogo')->assertOk()->assertInertia(fn ($p) => $p->where('ofertaNueva', null));

        PromoCliente::create(['titulo' => 'Para todos', 'codigo' => 'TODOS']);
        PromoCliente::create(['titulo' => 'Bs 200 menos en tu primer iPhone', 'codigo' => 'SECRETO', 'solo_nuevos' => true]);
        PromoCliente::create(['titulo' => 'Apagada', 'solo_nuevos' => true, 'activa' => false]);

        $this->get('/catalogo')->assertOk()
            ->assertInertia(fn ($p) => $p->where('ofertaNueva', 'Bs 200 menos en tu primer iPhone'))
            ->assertDontSee('SECRETO');

        // Quien ya tiene cuenta no recibe la invitación
        $this->actingAs(User::factory()->create(['rol' => 'cliente']), 'cliente')->get('/catalogo')
            ->assertInertia(fn ($p) => $p->where('ofertaNueva', null));
    }
}
