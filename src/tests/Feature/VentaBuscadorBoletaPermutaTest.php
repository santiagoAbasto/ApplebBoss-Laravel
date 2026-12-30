<?php

namespace Tests\Feature;

use App\Models\Celular;
use App\Models\ProductoGeneral;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Lo que el dueño pidió el 29-12: la boleta térmica con la serie y la garantía, el color del celular del proveedor
 * al venderlo, la permuta anclada al cliente de la nota (varios equipos de cualquier tipo) y el precio del momento
 * de una sola unidad. Todos los datos son inventados.
 */
class VentaBuscadorBoletaPermutaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['pagos.binance.tasa_bob' => null]);
        Http::fake(['*dolarbluebolivia*' => Http::response([], 500)]); // ninguna prueba sale a internet
    }

    private function celular(array $extra = []): Celular
    {
        return Celular::create(array_merge([
            'modelo' => 'iPhone 18 Pro Max', 'capacidad' => '256 GB', 'color' => 'Plata', 'condicion' => 'Nuevo',
            'imei_1' => '350000000000101', 'numero_serie' => 'SERIEPRUEBA01', 'estado_imei' => 'libre',
            'procedencia' => 'Proveedor de prueba', 'precio_costo' => 9000, 'precio_venta' => 10000, 'estado' => 'disponible',
        ], $extra));
    }

    private function vender(array $extra = [], ?Celular $celular = null, string $rol = 'admin')
    {
        $celular ??= $this->celular();

        return $this->actingAs(User::factory()->create(['rol' => $rol]))->postJson(route($rol . '.ventas.store'), array_merge([
            'nombre_cliente' => 'Cliente de prueba', 'telefono_cliente' => '70000001', 'correo_cliente' => 'Cliente@Prueba.test',
            'tipo_venta' => 'producto', 'metodo_pago' => 'efectivo',
            'items' => [['tipo' => 'celular', 'producto_id' => $celular->id, 'cantidad' => 1, 'descuento' => 0, 'imei' => $celular->imei_1]],
        ], $extra));
    }

    private function termica(Venta $venta): string
    {
        $venta->load(['items.celular', 'items.computadora', 'items.productoGeneral', 'items.productoApple', 'vendedor', 'permutas']);

        return strip_tags(view('pdf.boleta_80mm', ['venta' => $venta, 'totalAPagar' => 0])->render());
    }

    public function test_la_boleta_termica_imprime_capacidad_color_serie_y_garantia(): void
    {
        $this->vender()->assertOk();
        $venta = Venta::sole();

        $termica = $this->termica($venta);
        $this->assertStringContainsString('iPhone 18 Pro Max · 256 GB · Plata', $termica);
        $this->assertStringContainsString('N.º de serie: SERIEPRUEBA01', $termica);
        $this->assertStringContainsString('Equipo nuevo · 12 meses · hasta ' . now()->addYear()->format('d/m/Y'), $termica);
        $this->get(route('admin.ventas.boleta80', $venta))->assertOk();

        // La A4 también imprime la serie, y el IMEI sigue siendo el identificador de la cobertura
        $a4 = strip_tags(view('pdf.boleta', ['venta' => $venta])->render());
        $this->assertStringContainsString('N.º de serie', $a4);
        $this->assertMatchesRegularExpression('/iPhone 18 Pro Max\s*350000000000101\s*Equipo nuevo/u', $a4);
    }

    public function test_con_sus_condiciones_de_garantia_en_la_nota_la_termica_no_agrega_plazo(): void
    {
        $this->vender(['notas_adicionales' => '<p>Condiciones de garantía: 6 meses por pantalla.</p>'])->assertOk();

        $this->assertStringNotContainsString('12 meses', $this->termica(Venta::sole()));
    }

    public function test_el_celular_del_proveedor_sin_color_se_vende_con_el_color_que_se_escribe(): void
    {
        // La lista del proveedor sin color se carga con el color vacío
        $sinColor = fn () => Celular::create([
            'modelo' => 'iPhone 18 Pro', 'capacidad' => '512 GB', 'color' => '', 'condicion' => 'Nuevo', 'es_proveedor' => true,
            'proveedor' => 'Proveedor X', 'procedencia' => 'Proveedor X', 'estado_imei' => 'libre', 'estado' => 'disponible', 'precio_venta' => 9000,
        ]);
        $item = fn (Celular $c, array $extra) => ['items' => [array_merge(
            ['tipo' => 'celular', 'producto_id' => $c->id, 'cantidad' => 1, 'descuento' => 0, 'imei' => '350000000000201', 'hay_mas' => false,
                'numero_serie' => 'SN' . $c->id, 'sim' => 'esim', 'bateria' => '100 SELLADO', 'condicion' => 'Nuevo', 'estado_imei' => 'libre'], $extra)]];

        $celular = $sinColor();
        $this->vender($item($celular, ['color' => '']), $celular)
            ->assertStatus(422)->assertJsonValidationErrors('items.0.color');
        $this->assertSame('disponible', $celular->fresh()->estado);

        $this->vender($item($celular, ['color' => ' Naranja cósmico ']), $celular)->assertOk();
        $celular->refresh();
        $this->assertSame('Naranja cósmico', $celular->color);
        $this->assertSame('350000000000201', $celular->imei_1);
        $this->assertSame('Naranja cósmico', Venta::sole()->items->sole()->color, 'la línea de la venta guarda el color');

        // Si hay más, la copia vendida lleva el color y la ficha del proveedor sigue sin él
        $otro = $sinColor();
        $this->vender($item($otro, ['color' => 'Azul', 'imei' => '350000000000202', 'hay_mas' => true]), $otro)->assertOk();
        $this->assertSame('', $otro->fresh()->color);
        $this->assertSame('Azul', Celular::where('imei_1', '350000000000202')->sole()->color);
    }

    public function test_el_admin_puede_poner_el_costo_real_del_equipo_del_proveedor_y_el_vendedor_no(): void
    {
        // Al dólar de hoy (10) el costo sería 1.000 × 10 = 10.000; el equipo se consiguió de otro lado a 9.400
        config(['pagos.binance.tasa_bob' => 10]);
        $delProveedor = fn (string $imei) => [Celular::create([
            'modelo' => 'iPhone 18 Pro', 'capacidad' => '256 GB', 'color' => 'Plata', 'condicion' => 'Nuevo', 'es_proveedor' => true,
            'proveedor' => 'Proveedor X', 'procedencia' => 'Proveedor X', 'estado_imei' => 'libre', 'estado' => 'disponible',
            'costo_usd' => 1000, 'precio_costo' => 0, 'precio_venta' => 0,
        ]), $imei];
        $item = fn (Celular $c, string $imei, array $extra = []) => ['items' => [array_merge(
            ['tipo' => 'celular', 'producto_id' => $c->id, 'cantidad' => 1, 'descuento' => 0, 'imei' => $imei, 'hay_mas' => false,
                'numero_serie' => 'SN' . $imei, 'color' => 'Plata', 'sim' => 'esim', 'bateria' => '100 SELLADO', 'condicion' => 'Nuevo', 'estado_imei' => 'libre'], $extra)]];

        [$c, $imei] = $delProveedor('350000000000301');
        $this->vender($item($c, $imei, ['costo' => 0]), $c)->assertStatus(422)->assertJsonValidationErrors('items.0.costo');
        $this->vender($item($c, $imei, ['costo' => '9400.5']), $c)->assertOk();
        $venta = Venta::sole();
        $this->assertEquals(9400.5, $venta->items->sole()->precio_invertido);
        $this->assertEquals(9400.5, $venta->precio_invertido);

        // El vendedor no ve costos: si manda uno, vale el del dólar de hoy
        [$otro, $imei2] = $delProveedor('350000000000302');
        $this->vender($item($otro, $imei2, ['costo' => 1]), $otro, 'vendedor')->assertOk();
        $this->assertEquals(10000, Venta::latest('id')->first()->items->sole()->precio_invertido);
    }

    /** Lo que manda el formulario del inventario (payloadDe) para un celular recibido. */
    private function permutaCelular(array $extra = []): array
    {
        return ['tipo' => 'celular', 'datos' => array_merge([
            'modelo' => 'iPhone 12', 'marca' => 'iphone', 'condicion' => 'Seminuevo', 'capacidad' => '128 GB', 'color' => 'Negro',
            'sim' => 'esim', 'bateria' => '85', 'imei_1' => $extra['imei_1'] ?? '350000000000301', 'imei_2' => null, 'numero_serie' => 'SN' . ($extra['imei_1'] ?? '350000000000301'),
            'estado_imei' => 'libre', 'procedencia' => '', 'precio_costo' => 1500, 'precio_venta' => 2000,
        ], $extra)];
    }

    private function permutaGeneral(): array
    {
        return ['tipo' => 'producto_general', 'datos' => [
            'codigo' => 'ps5-prueba-1', 'tipo' => 'otro', 'nombre' => 'PlayStation 5', 'condicion' => 'Seminuevo',
            'procedencia' => '', 'precio_costo' => 2500, 'precio_venta' => 3200,
        ]];
    }

    public function test_la_permuta_queda_anclada_al_cliente_de_la_nota(): void
    {
        $this->vender(['es_permuta' => true, 'permutas' => [
            $this->permutaCelular(),
            $this->permutaCelular(['imei_1' => '350000000000302', 'procedencia' => 'Lo escribió el vendedor']),
        ]], null, 'vendedor')->assertOk();

        $esperada = 'Permuta de Cliente de prueba · Cel. 70000001 · cliente@prueba.test';
        $this->assertSame($esperada, Celular::where('imei_1', '350000000000301')->sole()->procedencia);
        $this->assertSame('Lo escribió el vendedor', Celular::where('imei_1', '350000000000302')->sole()->procedencia, 'la escrita a mano se respeta');

        // Si se corrige el cliente en la venta, el equipo con la procedencia automática lo sigue
        $venta = Venta::with('items')->sole();
        $item = $venta->items->sole();
        $this->actingAs(User::factory()->create(['rol' => 'admin']))->put(route('admin.ventas.update', $venta), [
            'nombre_cliente' => 'Cliente Corregido', 'telefono_cliente' => '70000002', 'correo_cliente' => '', 'metodo_pago' => 'efectivo',
            'descuento' => 0, 'valor_permuta' => $venta->valor_permuta,
            'items' => [['id' => $item->id, 'tipo' => 'celular', 'producto_id' => $item->producto_id, 'cantidad' => 1,
                'precio_venta' => $item->precio_venta, 'precio_invertido' => $item->precio_invertido, 'descuento' => 0]],
        ])->assertRedirect();

        $this->assertSame('Permuta de Cliente Corregido · Cel. 70000002 · cliente@prueba.test', Celular::where('imei_1', '350000000000301')->sole()->procedencia);
        $this->assertSame('Lo escribió el vendedor', Celular::where('imei_1', '350000000000302')->sole()->procedencia);
    }

    public function test_dos_equipos_de_distinto_tipo_salen_en_las_dos_boletas_con_su_valor_y_el_total(): void
    {
        $this->vender(['es_permuta' => true, 'permutas' => [$this->permutaCelular(), $this->permutaGeneral()]])->assertOk();
        $venta = Venta::sole();
        $this->assertEquals(4000, (float) $venta->valor_permuta);
        $this->assertSame('Permuta de Cliente de prueba · Cel. 70000001 · cliente@prueba.test', ProductoGeneral::sole()->procedencia);

        $termica = $this->termica($venta);
        foreach (['iPhone 12 · 128 GB · Negro', 'IMEI 1: 350000000000301', '- Bs 1,500.00', 'PlayStation 5', 'Código: PS5-PRUEBA-1',
            '- Bs 2,500.00', 'Permuta (2 equipos)', '- Bs 4,000.00'] as $texto) {
            $this->assertStringContainsString($texto, $termica);
        }

        $a4 = strip_tags(view('pdf.boleta', ['venta' => $venta->fresh()])->render());
        foreach (['EQUIPOS RECIBIDOS EN PERMUTA', 'iPhone 12', '350000000000301', 'Bs 1,500.00', 'PlayStation 5', 'PS5-PRUEBA-1',
            'Bs 2,500.00', 'Equipos en permuta', '- Bs 4,000.00'] as $texto) {
            $this->assertStringContainsString($texto, $a4);
        }
    }

    public function test_una_sola_unidad_con_su_precio_de_ahora_y_sin_costo_para_el_vendedor(): void
    {
        $celular = $this->celular();

        $this->actingAs(User::factory()->create(['rol' => 'vendedor']))
            ->getJson(route('api.stock.producto', ['tipo' => 'celular', 'id' => $celular->id]))
            ->assertOk()
            ->assertJsonPath('color', 'Plata')
            ->assertJsonPath('precio_venta', fn ($v) => (float) $v === 10000.0)
            ->assertJsonMissingPath('precio_costo')
            ->assertJsonMissingPath('procedencia');

        $this->actingAs(User::factory()->create(['rol' => 'admin']))
            ->getJson(route('api.stock.producto', ['tipo' => 'celular', 'id' => $celular->id]))
            ->assertJsonPath('precio_costo', fn ($v) => (float) $v === 9000.0);

        $celular->update(['estado' => 'vendido']);
        $this->getJson(route('api.stock.producto', ['tipo' => 'celular', 'id' => $celular->id]))->assertNotFound();
    }
}
