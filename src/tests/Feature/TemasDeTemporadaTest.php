<?php

namespace Tests\Feature;

use App\Models\ConfiguracionTienda;
use App\Models\User;
use App\Support\AnoNuevo;
use App\Support\Temporada;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Tienda online → Temas de temporada: cada tema se prende, se apaga y cambia de fechas por su cuenta; la tienda se
 * viste del de más prioridad (Aniversario, Año Nuevo, Navidad) y el aniversario solo lo toca un administrador.
 */
class TemasDeTemporadaTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['rol' => 'admin', 'email_verified_at' => now()]);
    }

    public function test_muestra_los_tres_temas_en_orden_y_cual_se_ve(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-03 12:00', Temporada::ZONA));
        ConfiguracionTienda::set('navidad_modo', 'manual');
        ConfiguracionTienda::set('aniversario_modo', 'apagado');
        ConfiguracionTienda::clearAllCache();

        $this->actingAs($this->admin())->get('/admin/configuracion/temas')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Configuracion/Temas')
                ->where('temas.0.clave', 'aniversario')->where('temas.0.activo', false)
                ->where('temas.1.clave', 'ano-nuevo')->where('temas.1.activo', true)->where('temas.1.tapadoPor', null)
                ->where('temas.2.clave', 'navidad')->where('temas.2.activo', true)->where('temas.2.tapadoPor', 'ano-nuevo'));
    }

    public function test_apagar_y_prender_ano_nuevo_sin_tocar_la_navidad(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-03 12:00', Temporada::ZONA));
        ConfiguracionTienda::set('navidad_modo', 'manual');
        ConfiguracionTienda::clearAllCache();
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/configuracion/temas/ano-nuevo', ['encendido' => false, 'inicio' => '2026-12-31T00:00', 'fin' => '2027-01-09T00:00'])
            ->assertSessionHasNoErrors();
        $this->assertFalse(AnoNuevo::activa());
        $this->assertSame('manual', Temporada::ajustes()['navidad_modo']);
        // Sin Año Nuevo, la tienda vuelve a la Navidad
        $this->get('/catalogo')->assertInertia(fn (Assert $page) => $page->where('anoNuevo', null)->where('temporada.nombre', 'christmas'));

        // Prender sin fechas no se puede; con fechas vuelve
        $this->actingAs($admin)->post('/admin/configuracion/temas/ano-nuevo', ['encendido' => true, 'inicio' => '', 'fin' => ''])
            ->assertSessionHasErrors(['inicio', 'fin']);
        $this->actingAs($admin)->post('/admin/configuracion/temas/ano-nuevo', ['encendido' => true, 'inicio' => '2027-01-09T00:00', 'fin' => '2027-01-02T00:00'])
            ->assertSessionHasErrors('fin');
        $this->actingAs($admin)->post('/admin/configuracion/temas/ano-nuevo', ['encendido' => true, 'inicio' => '2027-01-02T00:00', 'fin' => '2027-01-05T00:00'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(AnoNuevo::activa());
        $this->travelTo(CarbonImmutable::parse('2027-01-05 00:00', Temporada::ZONA));
        $this->assertFalse(AnoNuevo::activa());
    }

    public function test_navidad_se_prende_sin_fechas_y_se_apaga_conservandolas(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/configuracion/temas/navidad', ['encendido' => true, 'inicio' => '', 'fin' => ''])->assertSessionHasNoErrors();
        $this->assertSame('manual', Temporada::ajustes()['navidad_modo']);

        $this->actingAs($admin)->post('/admin/configuracion/temas/navidad', ['encendido' => true, 'inicio' => '2027-12-01T00:00', 'fin' => '2027-12-26T00:00'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post('/admin/configuracion/temas/navidad', ['encendido' => false, 'inicio' => '2027-12-01T00:00', 'fin' => '2027-12-26T00:00'])->assertSessionHasNoErrors();
        $a = Temporada::ajustes();
        $this->assertSame(['apagado', '2027-12-01T00:00', '2027-12-26T00:00'], [$a['navidad_modo'], $a['navidad_inicio'], $a['navidad_fin']]);
    }

    public function test_el_aniversario_solo_lo_toca_un_administrador_y_un_tema_raro_no_existe(): void
    {
        $tienda = User::factory()->create(['rol' => 'vendedor', 'email_verified_at' => now()]);
        $this->actingAs($tienda)->post('/admin/configuracion/temas/aniversario', ['encendido' => false])->assertForbidden();

        $this->actingAs($this->admin())->post('/admin/configuracion/temas/aniversario', ['encendido' => false])->assertSessionHasNoErrors();
        $this->assertSame('apagado', ConfiguracionTienda::get('aniversario_modo'));
        $this->actingAs($this->admin())->post('/admin/configuracion/temas/carnaval', ['encendido' => true])->assertNotFound();
    }
}
