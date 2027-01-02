<?php

namespace Tests\Feature;

use App\Models\ConfiguracionTienda;
use App\Models\User;
use App\Support\AnoNuevo;
use App\Support\Temporada;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Año Nuevo: prendido del 31-12 hasta el 08-01 a las 23:59 (hora de Bolivia; el dueño lo alargó una semana), reemplaza a la Navidad en la tienda y
 * vuelve a dejarla sola; la bienvenida sale una vez por IP y la IP se guarda solo como hash.
 */
class AnoNuevoTest extends TestCase
{
    use RefreshDatabase;

    private function a(string $horaBolivia): void
    {
        $this->travelTo(CarbonImmutable::parse($horaBolivia, Temporada::ZONA));
    }

    private function desde(string $ip, string $url = '/catalogo'): \Illuminate\Testing\TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->get($url);
    }

    public function test_se_prende_el_31_y_se_apaga_solo_al_terminar_el_08_01(): void
    {
        $this->a('2026-12-30 23:59');
        $this->assertFalse(AnoNuevo::activa());
        $this->a('2026-12-31 20:30');
        $this->assertTrue(AnoNuevo::activa());
        $this->a('2027-01-02 00:00');
        $this->assertTrue(AnoNuevo::activa());
        $this->a('2027-01-08 23:59:59');
        $this->assertTrue(AnoNuevo::activa());
        $this->a('2027-01-09 00:00');
        $this->assertFalse(AnoNuevo::activa());

        ConfiguracionTienda::set('anonuevo_modo', 'apagado');
        ConfiguracionTienda::clearAllCache();
        $this->a('2026-12-31 20:30');
        $this->assertFalse(AnoNuevo::activa());
    }

    public function test_reemplaza_a_la_navidad_en_la_tienda_y_al_terminar_la_tienda_vuelve_a_como_estaba(): void
    {
        ConfiguracionTienda::set('navidad_modo', 'manual');
        ConfiguracionTienda::clearAllCache();

        $this->a('2026-12-31 20:30');
        $html = $this->desde('10.0.0.1')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('temporada', null)
                ->where('anoNuevo.bienvenida', true)
                ->where('anoNuevo.medianoche', CarbonImmutable::parse('2027-01-01 00:00', Temporada::ZONA)->toIso8601String()))
            ->getContent();
        $this->assertStringContainsString('data-fiesta="ano-nuevo"', $html);
        $this->assertStringNotContainsString('data-season=', $html);

        $this->a('2027-01-09 00:00');
        $html = $this->desde('10.0.0.1')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('anoNuevo', null)->where('temporada.nombre', 'christmas'))
            ->getContent();
        $this->assertStringNotContainsString('data-fiesta', $html);
    }

    public function test_la_bienvenida_sale_una_sola_vez_por_ip_y_la_ip_no_queda_en_texto(): void
    {
        $this->a('2026-12-31 21:00');
        $ip = '200.87.14.31';

        $this->desde($ip, '/')->assertInertia(fn (Assert $page) => $page->where('anoNuevo.bienvenida', true));
        $this->desde($ip, '/')->assertInertia(fn (Assert $page) => $page->where('anoNuevo.bienvenida', false));
        $this->desde($ip, '/iphone')->assertInertia(fn (Assert $page) => $page->where('anoNuevo.bienvenida', false));
        // Pasada la medianoche sigue sin repetirse para la misma IP
        $this->a('2027-01-01 10:00');
        $this->desde($ip, '/')->assertInertia(fn (Assert $page) => $page->where('anoNuevo.bienvenida', false));
        // Otra IP es otra persona
        $this->desde('2800:cd0:1::5', '/')->assertInertia(fn (Assert $page) => $page->where('anoNuevo.bienvenida', true));

        // Lo que recuerda el servidor es un HMAC de la IP, nunca la IP
        $clave = AnoNuevo::claveDeIp($ip);
        $this->assertTrue(Cache::has($clave));
        $this->assertSame('anonuevo:ip:' . hash_hmac('sha256', $ip, (string) config('app.key')), $clave);
        $this->assertStringNotContainsString($ip, $clave);
        $this->assertStringNotContainsString('200.87', $clave);
    }

    public function test_en_el_pago_y_la_cuenta_no_sale_ni_gasta_la_primera_vez(): void
    {
        $this->a('2026-12-31 21:00');
        $ip = '10.9.9.9';

        $this->desde($ip, '/seguimiento')->assertInertia(fn (Assert $page) => $page->where('anoNuevo.bienvenida', false));
        $this->desde($ip, '/crear-cuenta')->assertInertia(fn (Assert $page) => $page->where('anoNuevo.bienvenida', false));
        $this->desde($ip, '/')->assertInertia(fn (Assert $page) => $page->where('anoNuevo.bienvenida', true));
    }

    public function test_el_panel_no_se_viste_de_ano_nuevo(): void
    {
        $this->a('2026-12-31 21:00');
        $admin = User::factory()->create(['rol' => 'admin', 'email_verified_at' => now()]);

        $this->actingAs($admin)->get('/admin/configuracion/navidad')
            ->assertInertia(fn (Assert $page) => $page->where('anoNuevo', null));
    }
}
