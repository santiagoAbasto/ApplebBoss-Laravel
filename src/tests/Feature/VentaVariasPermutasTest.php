<?php

namespace Tests\Feature;

use App\Models\Celular;
use App\Models\Computadora;
use App\Models\ProductoGeneral;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaPermuta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * La venta recibe uno o varios equipos en permuta (celulares, computadoras, productos Apple o generales),
 * cada uno validado con las mismas reglas de su inventario. Todos los datos son inventados.
 */
class VentaVariasPermutasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['pagos.binance.tasa_bob' => null]);
        Http::fake(['*dolarbluebolivia*' => Http::response([], 500)]); // ninguna prueba sale a internet
    }

    private function enVenta(): Celular
    {
        return Celular::create([
            'modelo' => 'iPhone 15', 'capacidad' => '128 GB', 'color' => 'Azul', 'bateria' => '100',
            'imei_1' => '350000000000099', 'estado_imei' => 'libre', 'procedencia' => 'Proveedor de prueba',
            'precio_costo' => 6000, 'precio_venta' => 7000, 'estado' => 'disponible',
        ]);
    }

    /** Lo que manda el formulario del inventario (payloadDe) para un celular. */
    private function celular(string $imei, array $extra = []): array
    {
        return ['tipo' => 'celular', 'datos' => array_merge([
            'modelo' => 'iPhone 12', 'marca' => 'iphone', 'condicion' => 'Seminuevo', 'capacidad' => '128 GB', 'color' => 'Negro',
            'sim' => 'esim', 'bateria' => '85', 'imei_1' => $imei, 'imei_2' => null, 'numero_serie' => 'SN' . $imei,
            'estado_imei' => 'libre', 'procedencia' => 'Cliente', 'precio_costo' => 1500, 'precio_venta' => 2000,
            'estado' => 'disponible', // el servidor lo fuerza a «permuta»
        ], $extra)];
    }

    private function computadora(string $serie): array
    {
        return ['tipo' => 'computadora', 'datos' => [
            'nombre' => 'MacBook Air 13', 'condicion' => 'Seminuevo', 'procesador' => 'M1', 'ram' => '8 GB', 'almacenamiento' => '256 GB',
            'color' => 'Plata', 'bateria' => '90 - 120 CICLOS', 'numero_serie' => $serie, 'procedencia' => 'Cliente',
            'precio_costo' => 3000, 'precio_venta' => 3800, 'estado' => 'permuta',
        ]];
    }

    private function vender(array $extra, string $rol = 'admin')
    {
        $celular = $this->enVenta();
        $usuario = User::factory()->create(['rol' => $rol]);

        return $this->actingAs($usuario)->postJson(route($rol . '.ventas.store'), array_merge([
            'nombre_cliente' => 'Cliente de prueba', 'tipo_venta' => 'producto', 'metodo_pago' => 'efectivo',
            'items' => [['tipo' => 'celular', 'producto_id' => $celular->id, 'cantidad' => 1, 'descuento' => 0, 'imei' => $celular->imei_1]],
        ], $extra));
    }

    public function test_recibe_dos_celulares_y_una_computadora(): void
    {
        $this->vender(['es_permuta' => true, 'permutas' => [
            $this->celular('350000000000011'),
            $this->celular('350000000000012', ['modelo' => 'iPhone 11', 'precio_costo' => 1200]),
            $this->computadora('C02TEST0001'),
        ]])->assertOk();

        $venta = Venta::with('permutas')->sole();
        $this->assertTrue((bool) $venta->es_permuta);
        $this->assertEquals(5700, (float) $venta->valor_permuta, 'la suma de los tres');
        // La permuta es parte del pago: no se resta de la ganancia (su costo se resta cuando se venda cada equipo)
        $this->assertEquals(7000 - 6000, (float) $venta->ganancia_neta);
        $this->assertSame([1500.0, 1200.0, 3000.0], $venta->permutas->map(fn ($p) => (float) $p->valor)->all());

        // Las columnas viejas guardan el primero
        $primero = Celular::where('imei_1', '350000000000011')->sole();
        $this->assertSame('celular', $venta->tipo_permuta);
        $this->assertSame($primero->id, (int) $venta->entregado_celular_id);
        $this->assertNull($venta->entregado_computadora_id);

        // Cada equipo entra completo y como permuta
        $segundo = Celular::where('imei_1', '350000000000012')->sole();
        $this->assertSame('permuta', $segundo->estado);
        $this->assertSame('esim', $segundo->sim);
        $this->assertSame('Seminuevo', $segundo->condicion);
        $this->assertSame('permuta', Computadora::where('numero_serie', 'C02TEST0001')->sole()->estado);

        // El 2.º equipo tiene su historial con su propio valor y no se puede borrar
        $this->get(route('admin.celulares.edit', $segundo))->assertInertia(fn (Assert $page) => $page
            ->where('historial.0.titulo', 'Ingresó en permuta')
            ->where('historial.0.codigo', $venta->codigo_nota)
            ->where('historial.0.monto', 1200)
            ->where('bloqueo', 'Figura en una venta y se conserva para no perder el historial.'));
        $this->get(route('admin.celulares.edit', $primero))->assertInertia(fn (Assert $page) => $page
            ->has('historial', 1)
            ->where('historial.0.monto', 1500));
        $this->delete(route('admin.celulares.destroy', $segundo));
        $this->assertNotNull($segundo->fresh());
    }

    public function test_un_producto_general_entra_en_permuta(): void
    {
        $this->vender(['es_permuta' => true, 'permutas' => [['tipo' => 'producto_general', 'datos' => [
            'codigo' => 'cargador-prueba-1', 'tipo' => 'cargador_20w', 'nombre' => 'Cubo 20 W', 'condicion' => 'Seminuevo',
            'procedencia' => 'Cliente', 'precio_costo' => 50, 'precio_venta' => 90,
        ]]]])->assertOk();

        $producto = ProductoGeneral::sole();
        $this->assertSame('CARGADOR-PRUEBA-1', $producto->codigo);
        $this->assertSame('permuta', $producto->estado);
        $this->assertSame($producto->id, (int) Venta::sole()->entregado_producto_general_id);
    }

    public function test_un_imei_repetido_en_la_misma_venta_se_rechaza_en_su_equipo(): void
    {
        $this->vender(['es_permuta' => true, 'permutas' => [
            $this->celular('350000000000021'),
            $this->celular('350000000000022', ['imei_2' => '350000000000021']),
        ]])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['permutas.1.imei_2'])
            ->assertJsonMissingValidationErrors(['permutas.0.imei_1']);

        $this->assertSame(0, Venta::count());
        $this->assertSame(0, VentaPermuta::count());
        $this->assertSame(1, Celular::count(), 'no quedó nada a medias');
        $this->assertSame('disponible', Celular::sole()->estado);
    }

    public function test_los_errores_vuelven_con_la_posicion_del_equipo(): void
    {
        $this->vender(['es_permuta' => true, 'permutas' => [
            $this->celular('350000000000031'),
            $this->celular('12345', ['condicion' => null]),
        ]])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'permutas.1.imei_1' => 'El IMEI tiene 15 dígitos.',
                'permutas.1.condicion',
            ]);
    }

    public function test_un_celular_que_le_vendimos_vuelve_como_permuta(): void
    {
        $vendido = Celular::create([
            'modelo' => 'iPhone X', 'capacidad' => '64 GB', 'color' => 'Gris', 'imei_1' => '350000000000041',
            'estado_imei' => 'libre', 'procedencia' => 'Proveedor de prueba', 'precio_costo' => 1000, 'precio_venta' => 1500, 'estado' => 'vendido',
        ]);

        $this->vender(['es_permuta' => true, 'permutas' => [
            $this->celular('350000000000041', ['modelo' => 'iPhone XS', 'precio_costo' => 900]),
        ]])->assertOk();

        $vendido->refresh();
        $this->assertSame('permuta', $vendido->estado);
        $this->assertSame('iPhone XS', $vendido->modelo);
        $this->assertSame(2, Celular::count(), 'se reactivó el mismo registro');
        $this->assertSame($vendido->id, (int) VentaPermuta::sole()->celular_id);
        $this->assertEquals(900, (float) Venta::sole()->valor_permuta);
    }

    public function test_el_formato_anterior_sigue_funcionando(): void
    {
        $this->vender([
            'es_permuta' => true, 'tipo_permuta' => 'celular',
            'producto_entregado' => $this->celular('350000000000051')['datos'],
        ])->assertOk();

        $venta = Venta::sole();
        $this->assertSame(Celular::where('imei_1', '350000000000051')->sole()->id, (int) $venta->entregado_celular_id);
        $this->assertEquals(1500, (float) $venta->valor_permuta);
        $this->assertSame(1, VentaPermuta::count());

        // Sus errores conservan las claves de antes
        Celular::query()->delete();
        $this->vender(['es_permuta' => true, 'tipo_permuta' => 'celular', 'producto_entregado' => ['modelo' => 'iPhone 8']])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['producto_entregado.imei_1', 'producto_entregado.marca']);
    }

    public function test_la_boleta_muestra_todos_los_equipos(): void
    {
        $this->vender(['es_permuta' => true, 'permutas' => [
            $this->celular('350000000000061', ['modelo' => 'iPhone 13 mini']),
            $this->computadora('C02TEST0002'),
        ]])->assertOk();
        $venta = Venta::sole();

        $this->get(route('admin.ventas.boleta', $venta))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('admin.ventas.boleta80', $venta))->assertOk();

        $a4 = strip_tags(view('pdf.boleta', ['venta' => $venta])->render());
        $this->assertStringContainsString('EQUIPOS RECIBIDOS EN PERMUTA', $a4);
        $this->assertStringContainsString('iPhone 13 mini', $a4);
        $this->assertStringContainsString('MacBook Air 13', $a4);

        $termica = view('pdf.boleta_80mm', ['venta' => $venta, 'totalAPagar' => 0])->render();
        $this->assertStringContainsString('iPhone 13 mini', $termica);
        $this->assertStringContainsString('C02TEST0002', $termica);
    }

    public function test_el_vendedor_registra_una_venta_con_permuta_sin_ver_costos(): void
    {
        $this->vender(['es_permuta' => true, 'permutas' => [$this->celular('350000000000071')]], 'vendedor')->assertOk();

        $this->assertEquals(1500, (float) Venta::sole()->valor_permuta, 'el vendedor escribe lo que se le reconoce al cliente');
        $this->assertSame('permuta', Celular::where('imei_1', '350000000000071')->sole()->estado);

        // El formulario tiene las marcas, pero no las procedencias (son del administrador)
        $this->get(route('vendedor.ventas.create'))->assertInertia(fn (Assert $page) => $page
            ->has('formularioPermuta.marcas.todas')
            ->has('formularioPermuta.sugerencias.celular.modelos')
            ->missing('formularioPermuta.sugerencias.celular.procedencias'));

        // En su lista ve el equipo y su valor, sin el costo ni la procedencia del inventario
        $this->get(route('vendedor.ventas.index'))->assertInertia(fn (Assert $page) => $page
            ->where('ventas.0.equipos_recibidos.0.equipo.modelo', 'iPhone 12')
            ->where('ventas.0.equipos_recibidos.0.valor', 1500)
            ->missing('ventas.0.equipos_recibidos.0.equipo.precio_costo')
            ->missing('ventas.0.equipos_recibidos.0.equipo.procedencia'));
    }

    public function test_un_celular_en_permuta_sin_sim_serie_ni_bateria_no_entra(): void
    {
        $this->vender(['es_permuta' => true, 'permutas' => [
            $this->celular('350000000000077', ['sim' => '', 'numero_serie' => '', 'bateria' => '']),
        ]])->assertStatus(422)->assertJsonValidationErrors(['permutas.0.sim', 'permutas.0.numero_serie', 'permutas.0.bateria']);

        $this->assertSame(0, VentaPermuta::count());
        $this->assertSame(0, \App\Models\Venta::count(), 'la venta no se registra a medias');
    }

    public function test_el_resumen_cuenta_la_permuta_como_parte_del_pago_y_cuadra(): void
    {
        // Precio 7000, costo 6000; el cliente paga con un celular que se le reconoce en 1500
        $this->vender(['es_permuta' => true, 'permutas' => [$this->celular('350000000000081')]])->assertOk();
        $venta = Venta::sole();
        $this->travelTo($venta->fecha);

        $this->get(route('admin.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('resumen_total.ganancia_neta', fn ($g) => abs((float) $g - 1000) < 0.01)
            ->where('resumen_total.total_permuta', fn ($v) => abs((float) $v - 1500) < 0.01)
            ->where('resumen_total.total_vendido', fn ($v) => abs((float) $v - 7000) < 0.01)
            ->where('resumen_total.total_inversion', fn ($v) => abs((float) $v - 6000) < 0.01));
    }

    public function test_la_migracion_corrige_la_ganancia_guardada_con_la_regla_anterior_una_sola_vez(): void
    {
        $this->vender(['es_permuta' => true, 'permutas' => [$this->celular('350000000000082')]])->assertOk();
        $venta = Venta::sole();
        $venta->forceFill(['ganancia_neta' => 7000 - 1500 - 6000])->saveQuietly(); // como la guardaba la regla anterior
        $otra = $venta->replicate(['codigo_nota']);
        $otra->forceFill(['codigo_nota' => 'AT-PRUEBA-1', 'ganancia_neta' => 123])->saveQuietly(); // no cuadra: no se toca

        $migracion = require database_path('migrations/2026_12_29_210000_ganancia_neta_sin_restar_permuta.php');
        $migracion->up();
        $migracion->up();

        $this->assertEquals(1000, (float) $venta->fresh()->ganancia_neta);
        $this->assertEquals(123, (float) $otra->fresh()->ganancia_neta);
    }
}
