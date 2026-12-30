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

    /** Los datos de la unidad que pide el modal «Datos del equipo» (todos obligatorios menos el IMEI 2). */
    private const DATOS = [
        'numero_serie' => 'f2lx1', 'color' => 'Medianoche', 'sim' => 'fisico', 'bateria' => '88',
        'condicion' => 'Seminuevo', 'estado_imei' => 'libre',
    ];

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
                'items' => [array_merge(['tipo' => 'celular', 'producto_id' => $celular->id, 'cantidad' => 1, 'descuento' => 0], self::DATOS, $item)],
            ]);
    }

    public function test_la_ultima_unidad_se_vende_con_su_imei_y_sale_de_la_web(): void
    {
        [$celular, $ficha] = $this->unidad();

        $this->vender($celular, ['imei' => '356789012345678', 'imei_2' => '356789012345679', 'color' => 'Azul', 'hay_mas' => false])->assertOk();

        $celular->refresh();
        $this->assertSame('vendido', $celular->estado);
        $this->assertSame('356789012345678', $celular->imei_1);
        $this->assertSame('356789012345679', $celular->imei_2);
        $this->assertSame('F2LX1', $celular->numero_serie);
        // Todo lo del modal queda en el inventario de celulares
        $this->assertSame(['Azul', 'fisico', '88', 'Seminuevo', 'libre'],
            [$celular->color, $celular->sim, $celular->bateria, $celular->condicion, $celular->estado_imei]);
        $this->assertSame('Azul', VentaItem::value('color'), 'la línea de la venta guarda el color del equipo entregado');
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
        $this->assertSame(['F2LX1', 'fisico', '88'], [$vendida->numero_serie, $vendida->sim, $vendida->bateria]);
        $this->assertNull($celular->fresh()->numero_serie, 'la ficha que sigue en la web no se queda con la serie vendida');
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

    public function test_sin_sim_serie_bateria_ni_estado_del_imei_no_se_vende(): void
    {
        [$celular, $ficha] = $this->unidad();

        $this->vender($celular, ['imei' => '356789012345678', 'hay_mas' => false,
            'numero_serie' => '', 'sim' => '', 'bateria' => '', 'condicion' => '', 'estado_imei' => '', 'color' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.numero_serie', 'items.0.sim', 'items.0.bateria', 'items.0.condicion', 'items.0.estado_imei', 'items.0.color']);

        $this->assertSame('disponible', $celular->fresh()->estado);
        $this->assertNull($celular->fresh()->imei_1);
    }

    public function test_una_computadora_del_proveedor_se_vende_con_su_numero_de_serie(): void
    {
        $mac = \App\Models\Computadora::create([
            'nombre' => 'MacBook Air M3', 'color' => 'Plata', 'procesador' => 'M3', 'ram' => '8 GB', 'almacenamiento' => '256 GB',
            'es_proveedor' => true, 'proveedor' => 'Proveedor X', 'procedencia' => 'Proveedor X',
            'estado' => 'disponible', 'precio_venta' => 9000,
        ]);
        $vender = fn (array $extra) => $this->actingAs(User::factory()->create(['rol' => 'admin']))
            ->postJson(route('admin.ventas.store'), [
                'nombre_cliente' => 'Cliente', 'tipo_venta' => 'producto', 'es_permuta' => false, 'metodo_pago' => 'efectivo',
                'items' => [['tipo' => 'computadora', 'producto_id' => $mac->id, 'cantidad' => 1, 'descuento' => 0, 'hay_mas' => false] + $extra],
            ]);

        $vender(['numero_serie' => ''])->assertStatus(422)->assertJsonValidationErrors('items.0.numero_serie');
        $this->assertSame('disponible', $mac->fresh()->estado);

        $vender(['numero_serie' => ' c02xk1 '])->assertOk();
        $this->assertSame(['vendido', 'C02XK1'], [$mac->fresh()->estado, $mac->fresh()->numero_serie]);
    }
}
