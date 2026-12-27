<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\HomeSection;
use App\Models\ProductoApple;
use App\Models\ProductoGeneral;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaItem;
use App\Support\Catalogo\MasVendidos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasVendidosTest extends TestCase
{
    use RefreshDatabase;

    private ?Venta $venta = null;

    private function celular(string $modelo, string $color, string $estado = 'disponible'): Celular
    {
        return Celular::create([
            'modelo' => $modelo, 'capacidad' => '128 GB', 'color' => $color, 'bateria' => '100',
            'es_proveedor' => false, 'procedencia' => 'Tienda', 'estado_imei' => 'libre', 'estado' => $estado, 'precio_venta' => 9000,
        ]);
    }

    private function ficha(string $tipo, int $id, string $titulo, array $datos = []): CatalogoPublicacion
    {
        static $n = 0;
        $n++;

        return CatalogoPublicacion::create(array_merge([
            'producto_tipo' => $tipo, 'producto_id' => $id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => $titulo, 'slug' => "mas-vendidos-{$n}", 'resumen' => 'Disponible.', 'condicion' => 'Nuevo', 'categoria' => 'celulares',
        ], $datos));
    }

    private function vendido(string $tipo, string $modelo, int $cantidad = 1, int $haceDias = 1): void
    {
        $this->venta ??= Venta::create([
            'nombre_cliente' => 'Cliente de prueba', 'telefono_cliente' => '70000000', 'fecha' => now()->toDateString(),
            'tipo_venta' => 'producto', 'precio_venta' => 1, 'subtotal' => 1, 'user_id' => User::factory()->create()->id,
        ]);

        $item = VentaItem::create([
            'venta_id' => $this->venta->id, 'tipo' => $tipo, 'producto_id' => 1, 'cantidad' => $cantidad,
            'precio_venta' => 1, 'precio_invertido' => 1, 'descuento' => 0, 'subtotal' => 1,
            'modelo' => $tipo === 'producto_general' ? null : $modelo, 'nombre_producto' => $modelo,
        ]);
        $item->forceFill(['created_at' => now()->subDays($haceDias)])->save();
    }

    public function test_el_mas_vendido_sale_primero_despues_de_los_destacados_a_mano(): void
    {
        HomeSection::query()->delete();
        HomeSection::create(['type' => 'featured', 'label' => 'Destacados', 'active' => true, 'orden' => 1, 'settings' => ['limit' => 8]]);

        $airpods = ProductoApple::create([
            'modelo' => 'AirPods Pro 2', 'capacidad' => '-', 'bateria' => '-', 'numero_serie' => 'S-PRUEBA-1', 'precio_costo' => 1,
            'color' => 'Blanco', 'es_proveedor' => false, 'procedencia' => 'Tienda', 'estado' => 'disponible', 'precio_venta' => 1900,
        ]);
        $aMano = $this->ficha('producto_apple', $airpods->id, 'AirPods Pro 2', ['destacado' => true, 'categoria' => 'productos-apple']);

        $i15Vieja = $this->ficha('celular', $this->celular('iPhone 15', 'Negro')->id, 'iPhone 15 128 GB Negro');
        $i15Nueva = $this->ficha('celular', $this->celular('iPhone 15', 'Rosa')->id, 'iPhone 15 128 GB Rosa');
        $i16 = $this->ficha('celular', $this->celular('iPhone 16 Pro Max', 'Negro')->id, 'iPhone 16 Pro Max 128 GB Negro');
        $i17 = $this->ficha('celular', $this->celular('iPhone 17', 'Negro')->id, 'iPhone 17 128 GB Negro');

        // Lo que no está a la venta no sale aunque su modelo sea el más vendido
        $yaVendido = $this->ficha('celular', $this->celular('iPhone 15', 'Azul', 'vendido')->id, 'iPhone 15 128 GB Azul');
        $sinPublicar = $this->ficha('celular', $this->celular('iPhone 15', 'Verde')->id, 'iPhone 15 128 GB Verde', ['publicado' => false]);

        // El accesorio más vendido no entra: solo cuentan los equipos
        $funda = ProductoGeneral::create([
            'codigo' => 'FUNDA_9001', 'tipo' => 'funda', 'nombre' => 'FUNDA DE SILICONA IP 15', 'procedencia' => 'Tienda',
            'precio_costo' => 25, 'precio_venta' => 60, 'estado' => 'disponible',
        ]);
        $fichaFunda = $this->ficha('producto_general', $funda->id, 'Funda de silicona iPhone 15', ['categoria' => 'accesorios']);

        $this->vendido('celular', 'iPhone 15', 3);
        $this->vendido('celular', 'iPhone 16 Pro Max');
        $this->vendido('producto_general', 'FUNDA DE SILICONA IP 15', 10);

        $productos = collect($this->get('/')->assertOk()->viewData('page')['props']['sections'][0]['products']);

        $this->assertSame(
            [$aMano->id, $i15Nueva->id, $i16->id, $i17->id, $i15Vieja->id],
            $productos->pluck('id')->all(),
        );
        $this->assertNotContains($fichaFunda->id, $productos->pluck('id'));
        $this->assertNotContains($yaVendido->id, $productos->pluck('id'));
        $this->assertNotContains($sinPublicar->id, $productos->pluck('id'));
        // La tienda nunca dice cuánto se vendió
        $this->assertStringNotContainsString('unidades', json_encode($productos));
    }

    public function test_cuentan_los_ultimos_180_dias_sin_capacidad_y_sin_accesorios(): void
    {
        $this->vendido('celular', 'iPhone 16 Pro Max', 3);
        $this->vendido('celular', 'IPHONE 16 PRO MAX 512GB', 3);
        $this->vendido('celular', 'iPhone 15', 4);
        $this->vendido('celular', 'iPhone 13', 30, haceDias: 200);
        $this->vendido('producto_general', 'FUNDA DE SILICONA IP 15', 50);

        $this->assertSame(['iphone16promax', 'iphone15'], MasVendidos::modelos());
    }

    public function test_con_pocas_ventas_recientes_cuenta_todas(): void
    {
        $this->vendido('celular', 'iPhone 15');
        $this->vendido('celular', 'iPhone 13', 5, haceDias: 400);

        $this->assertSame(['iphone13', 'iphone15'], MasVendidos::modelos());
    }
}
