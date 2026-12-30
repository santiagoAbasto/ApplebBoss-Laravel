<?php

namespace Tests\Feature;

use App\Mail\ConstanciaDeReemplazo;
use App\Models\ProductoGeneral;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaReemplazo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * «Cambio de equipo» en Editar venta: el equipo vendido queda en la tienda, se guarda el plazo del reemplazo y al
 * cliente le llega la constancia por correo con el PDF. El vendedor solo toca sus propias ventas.
 */
class ReemplazoDeVentaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function venta(User $quien, array $extra = []): Venta
    {
        $producto = ProductoGeneral::create([
            'codigo' => 'PG-' . random_int(100, 999), 'tipo' => 'accesorio', 'nombre' => 'Cargador 20 W', 'procedencia' => 'tienda',
            'precio_costo' => 25, 'precio_venta' => 40, 'estado' => 'disponible',
        ]);
        $respuesta = $this->actingAs($quien)->postJson(route('admin.ventas.store'), $extra + [
            'nombre_cliente' => 'Américo Prueba Condori', 'telefono_cliente' => '75555555', 'tipo_venta' => 'producto',
            'es_permuta' => false, 'tipo_permuta' => null, 'metodo_pago' => 'efectivo', 'descuento' => 0,
            'items' => [['tipo' => 'producto_general', 'producto_id' => $producto->id, 'cantidad' => 1, 'descuento' => 0]],
        ])->assertOk();
        Mail::fake(); // la nota de la venta no cuenta aquí

        return Venta::findOrFail($respuesta->json('venta_id'));
    }

    private function datos(array $extra = []): array
    {
        return $extra + [
            'equipo' => 'iPhone 15 Pro 128 GB Titanio negro', 'motivo' => 'Desgaste del equipo',
            'recibido_en' => '2026-12-30', 'plazo_dias' => 14, 'notas' => null, 'estado' => 'pendiente',
        ];
    }

    public function test_guarda_el_cambio_con_su_fecha_de_entrega_sin_mandar_correo(): void
    {
        $admin = User::factory()->create(['rol' => 'admin']);
        $venta = $this->venta($admin);

        $this->actingAs($admin)->put(route('admin.ventas.reemplazo.guardar', $venta), $this->datos())
            ->assertRedirect()->assertSessionHas('success');

        $reemplazo = $venta->fresh()->reemplazo;
        $this->assertSame('iPhone 15 Pro 128 GB Titanio negro', $reemplazo->equipo);
        $this->assertSame('2027-01-13', $reemplazo->entrega_estimada);
        $this->assertSame('2 semanas', $reemplazo->plazoEnTexto());
        $this->assertNull($reemplazo->constancia_enviada_en);
        Mail::assertNothingQueued();

        // Guardar otra vez actualiza el mismo cambio, no crea otro
        $this->actingAs($admin)->put(route('admin.ventas.reemplazo.guardar', $venta), $this->datos(['plazo_dias' => 7]));
        $this->assertSame(1, VentaReemplazo::count());
        $this->assertSame('2027-01-06', $venta->fresh()->reemplazo->entrega_estimada);
    }

    public function test_manda_la_constancia_al_correo_nuevo_y_lo_deja_en_la_venta(): void
    {
        $admin = User::factory()->create(['rol' => 'admin']);
        $venta = $this->venta($admin);

        $this->actingAs($admin)->put(route('admin.ventas.reemplazo.guardar', $venta), $this->datos(['enviar' => true, 'correo' => ' Americo@Example.com ']))
            ->assertSessionHas('success');

        Mail::assertQueued(ConstanciaDeReemplazo::class, fn (ConstanciaDeReemplazo $m) => $m->hasTo('americo@example.com'));
        $this->assertSame('americo@example.com', $venta->fresh()->correo_cliente);
        $this->assertNotNull($venta->fresh()->reemplazo->constancia_enviada_en);
    }

    public function test_sin_correo_no_manda_nada_y_lo_pide(): void
    {
        $admin = User::factory()->create(['rol' => 'admin']);
        $venta = $this->venta($admin);

        $this->actingAs($admin)->put(route('admin.ventas.reemplazo.guardar', $venta), $this->datos(['enviar' => true]))
            ->assertSessionHasErrors('correo');

        Mail::assertNothingQueued();
    }

    public function test_un_cambio_entregado_ya_no_manda_constancia(): void
    {
        $admin = User::factory()->create(['rol' => 'admin']);
        $venta = $this->venta($admin, ['correo_cliente' => 'cliente@example.com']);

        $this->actingAs($admin)->put(route('admin.ventas.reemplazo.guardar', $venta), $this->datos(['estado' => 'entregado', 'enviar' => true]))
            ->assertSessionHas('error');

        Mail::assertNothingQueued();
        $this->assertNotNull($venta->fresh()->reemplazo->entregado_en);
    }

    public function test_el_vendedor_no_toca_la_venta_de_otro(): void
    {
        $venta = $this->venta(User::factory()->create(['rol' => 'admin']));
        $vendedor = User::factory()->create(['rol' => 'vendedor']);

        $this->actingAs($vendedor)->put(route('vendedor.ventas.reemplazo.guardar', $venta), $this->datos())->assertNotFound();
        $this->actingAs($vendedor)->delete(route('vendedor.ventas.reemplazo.quitar', $venta))->assertNotFound();
        $this->assertSame(0, VentaReemplazo::count());
    }

    public function test_el_correo_y_el_pdf_dicen_el_equipo_el_motivo_y_la_fecha(): void
    {
        $admin = User::factory()->create(['rol' => 'admin']);
        $venta = $this->venta($admin);
        $this->actingAs($admin)->put(route('admin.ventas.reemplazo.guardar', $venta), $this->datos(['notas' => 'Se entrega con caja.']));
        $reemplazo = $venta->fresh()->reemplazo;

        $html = (new ConstanciaDeReemplazo($reemplazo))->render();
        $this->assertStringContainsString('iPhone 15 Pro 128 GB Titanio negro', $html);
        $this->assertStringContainsString('desgaste del equipo', $html);
        $this->assertStringContainsString('13 de enero de 2027', $html);
        $this->assertStringContainsString('2 semanas', $html);
        $this->assertStringContainsString('Se entrega con caja.', $html);

        $this->assertStringStartsWith('%PDF', ConstanciaDeReemplazo::pdf($reemplazo)->output());

        $this->actingAs($admin)->delete(route('admin.ventas.reemplazo.quitar', $venta))->assertSessionHas('success');
        $this->assertNull($venta->fresh()->reemplazo);
    }
}
