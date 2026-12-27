<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\ProductoApple;
use App\Support\TiendaSoloDisponible;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnificarRepetidosTest extends TestCase
{
    use RefreshDatabase;

    private function ficha(string $tipo, int $id, string $titulo, string $condicion = 'Nuevo'): CatalogoPublicacion
    {
        static $n = 0;
        $n++;

        return CatalogoPublicacion::create([
            'producto_tipo' => $tipo, 'producto_id' => $id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => $titulo, 'slug' => "ficha-{$n}", 'resumen' => 'Disponible.', 'condicion' => $condicion, 'categoria' => 'apple',
        ]);
    }

    public function test_de_dos_fichas_iguales_queda_una_y_la_otra_sale_cuando_esa_se_vende(): void
    {
        $unidades = collect([1, 2])->map(fn () => ProductoApple::create([
            'modelo' => 'Apple Pencil USB-C', 'capacidad' => '-', 'bateria' => '-', 'numero_serie' => 'S' . uniqid(), 'precio_costo' => 1, 'color' => 'Blanco', 'es_proveedor' => false, 'procedencia' => 'Tienda',
            'estado' => 'disponible', 'precio_venta' => 1465,
        ]));
        [$a, $b] = $unidades->map(fn ($u) => $this->ficha('producto_apple', $u->id, 'Apple Pencil USB-C Blanco'))->all();

        TiendaSoloDisponible::unificar();
        $this->assertTrue($a->fresh()->publicado);
        $this->assertFalse($b->fresh()->publicado);
        $this->assertTrue($b->fresh()->en_espera);

        $unidades[0]->update(['estado' => 'vendido']);
        TiendaSoloDisponible::revisar($unidades[0]->fresh());

        $this->assertFalse($a->fresh()->publicado);
        $this->assertTrue($b->fresh()->publicado);
        $this->assertFalse($b->fresh()->en_espera);
    }

    public function test_queda_la_mas_barata_y_otra_condicion_no_cuenta_como_repetida(): void
    {
        $cara = Celular::create(['modelo' => 'iPhone 18 Pro', 'capacidad' => '256 GB', 'color' => 'Borgoña', 'bateria' => '100',
            'es_proveedor' => false, 'procedencia' => 'Tienda', 'estado_imei' => 'libre', 'estado' => 'disponible', 'precio_venta' => 16601]);
        $barata = Celular::create(['modelo' => 'iPhone 18 Pro', 'capacidad' => '256 GB', 'color' => 'Borgoña', 'bateria' => '100',
            'es_proveedor' => false, 'procedencia' => 'Tienda', 'estado_imei' => 'libre', 'estado' => 'disponible', 'precio_venta' => 16000]);
        $usado = Celular::create(['modelo' => 'iPhone 18 Pro', 'capacidad' => '256 GB', 'color' => 'Borgoña', 'bateria' => '95',
            'es_proveedor' => false, 'procedencia' => 'Tienda', 'estado_imei' => 'libre', 'estado' => 'disponible', 'precio_venta' => 13000]);

        $fCara = $this->ficha('celular', $cara->id, 'iPhone 18 Pro 256 GB Borgoña · eSIM');
        $fBarata = $this->ficha('celular', $barata->id, 'iPhone 18 Pro 256 GB Borgoña · eSIM');
        $fUsado = $this->ficha('celular', $usado->id, 'iPhone 18 Pro 256 GB Borgoña · eSIM', 'Seminuevo');

        TiendaSoloDisponible::unificar();

        $this->assertFalse($fCara->fresh()->publicado);
        $this->assertTrue($fBarata->fresh()->publicado);
        $this->assertTrue($fUsado->fresh()->publicado);
    }

    public function test_la_del_proveedor_sin_color_es_la_misma_que_la_propia_del_mismo_modelo(): void
    {
        $ref = \Illuminate\Support\Facades\DB::table('modelos_referencia')->insertGetId([
            'tipo' => 'producto_apple', 'familia' => 'ipad', 'nombre' => 'Apple Pencil (USB-C)', 'slug' => 'apple-pencil-usb-c',
        ]);
        $unidad = fn (bool $prov, float $precio) => ProductoApple::create([
            'modelo' => 'Apple Pencil USB-C', 'capacidad' => '-', 'bateria' => '-', 'numero_serie' => 'S' . uniqid(), 'precio_costo' => 1,
            'color' => $prov ? '' : 'Blanco', 'es_proveedor' => $prov, 'procedencia' => 'Tienda', 'estado' => 'disponible', 'precio_venta' => $precio,
        ]);
        $propia = $this->ficha('producto_apple', $unidad(false, 1465)->id, 'Apple Pencil USB-C Blanco');
        $proveedor = $this->ficha('producto_apple', $unidad(true, 1785)->id, 'Apple Pencil (usb-c)');
        $conColores = $this->ficha('producto_apple', $unidad(true, 1700)->id, 'Apple Pencil (usb-c) Varios');
        $propia->update(['modelo_referencia_id' => $ref, 'atributos' => ['color' => 'Blanco']]);
        $proveedor->update(['modelo_referencia_id' => $ref]);
        $conColores->update(['modelo_referencia_id' => $ref, 'atributos' => ['color' => 'Blanco, Negro']]);

        TiendaSoloDisponible::unificar();

        $this->assertTrue($propia->fresh()->publicado);
        $this->assertTrue($proveedor->fresh()->en_espera, 'la del proveedor sin color espera: la propia es más barata');
        $this->assertTrue($conColores->fresh()->publicado, 'con colores definidos no se junta');
    }
}
