<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\User;
use App\Models\VentaItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Un celular del proveedor viene sin IMEI: se carga en la misma venta, y la respuesta «¿hay más unidades?» decide si
 * la ficha sigue en la web (se vende una copia) o se oculta (se vende esa unidad).
 */
class VentaUnidadProveedorTest extends TestCase
{
    use RefreshDatabase;

    private function unidad(): array
    {
        $celular = Celular::create([
            'modelo' => 'iPhone 13', 'capacidad' => '128 GB', 'color' => 'Medianoche', 'bateria' => '72%',
            'es_proveedor' => true, 'proveedor' => 'Proveedor X', 'procedencia' => 'Proveedor X',
            'estado_imei' => 'libre', 'estado' => 'disponible', 'precio_venta' => 3500,
        ]);
        $ficha = CatalogoPublicacion::create([
            'producto_tipo' => 'celular', 'producto_id' => $celular->id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => 'iPhone 13 128 GB Medianoche', 'slug' => 'iphone-13-128-gb-medianoche', 'resumen' => 'Disponible.',
            'condicion' => 'Seminuevo', 'categoria' => 'celulares',
        ]);

        return [$celular, $ficha];
    }

    private function vender(Celular $celular, array $item)
    {
        return $this->actingAs(User::factory()->create(['rol' => 'admin']))
            ->postJson(route('admin.ventas.store'), [
                'nombre_cliente' => 'Cliente', 'tipo_venta' => 'producto', 'es_permuta' => false, 'metodo_pago' => 'efectivo',
                'items' => [array_merge(['tipo' => 'celular', 'producto_id' => $celular->id, 'cantidad' => 1, 'descuento' => 0], $item)],
            ]);
    }

    public function test_la_ultima_unidad_se_vende_con_su_imei_y_sale_de_la_web(): void
    {
        [$celular, $ficha] = $this->unidad();

        $this->vender($celular, ['imei' => '356789012345678', 'numero_serie' => 'f2lx1', 'hay_mas' => false])->assertOk();

        $celular->refresh();
        $this->assertSame('vendido', $celular->estado);
        $this->assertSame('356789012345678', $celular->imei_1);
        $this->assertSame('F2LX1', $celular->numero_serie);
        $this->assertFalse($ficha->fresh()->publicado);
        $this->assertSame($celular->id, VentaItem::value('producto_id'));
    }

    public function test_si_hay_mas_se_vende_una_copia_y_la_ficha_sigue_publicada(): void
    {
        [$celular, $ficha] = $this->unidad();

        $this->vender($celular, ['imei' => '356789012345678', 'hay_mas' => true])->assertOk();

        $this->assertSame('disponible', $celular->fresh()->estado);
        $this->assertNull($celular->fresh()->imei_1);
        $this->assertTrue($ficha->fresh()->publicado);

        $vendida = Celular::where('imei_1', '356789012345678')->first();
        $this->assertNotSame($celular->id, $vendida->id);
        $this->assertSame('vendido', $vendida->estado);
        $this->assertTrue((bool) $vendida->es_proveedor);
        $this->assertSame($vendida->id, VentaItem::value('producto_id'));
    }

    public function test_sin_imei_no_se_vende(): void
    {
        [$celular, $ficha] = $this->unidad();

        $this->vender($celular, ['imei' => '', 'hay_mas' => false])
            ->assertStatus(422)->assertJsonValidationErrors('items.0.imei');

        $this->assertSame('disponible', $celular->fresh()->estado);
        $this->assertTrue($ficha->fresh()->publicado);
    }
}
