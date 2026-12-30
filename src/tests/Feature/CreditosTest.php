<?php

namespace Tests\Feature;

use App\Mail\CorreoDeCredito;
use App\Models\Celular;
use App\Models\Credito;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Models\User;
use App\Support\Creditos\Cartera;
use App\Support\Creditos\Plan;
use App\Support\Creditos\Recordatorios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Ventas a crédito: las cuentas del plan, el alta, los documentos, la firma con URL firmada de un solo uso, los pagos
 * (en orden, parciales, liquidación sin penalidad), el cierre con la constancia y los recordatorios sin repetir.
 * Datos ficticios: nombres, carnets e IMEI de prueba.
 */
class CreditosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-29 10:00:00');
        Storage::fake('local');
        Mail::fake();
        Cache::flush();
        // Las cuentas se prueban con una lista fija; la fórmula del dueño (12 %, mitad al firmar) tiene su propia prueba
        config(['creditos.recargo_mensual' => 8, 'creditos.inicial_minima' => 0, 'creditos.plazo_maximo_meses' => 24]);
        $this->admin = User::factory()->create(['rol' => 'admin', 'name' => 'Persona de Prueba']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /* ─── Datos de prueba ─── */

    public static function celular(float $precio = 12100, array $extra = []): Celular
    {
        static $n = 0;
        $n++;

        return Celular::create($extra + [
            'modelo' => 'iPhone 16 Pro', 'capacidad' => '256 GB', 'color' => 'Natural', 'bateria' => '100', 'sim' => 'esim',
            'imei_1' => '35000000000' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'imei_2' => '35100000000' . str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'estado_imei' => 'libre', 'procedencia' => 'Prueba', 'precio_costo' => 1, 'precio_venta' => $precio, 'estado' => 'disponible',
        ]);
    }

    public static function datos(Celular $equipo, array $extra = []): array
    {
        return array_replace_recursive([
            'tipo_cliente' => 'contrato', 'nombre' => 'Cliente De Prueba Uno', 'ci_numero' => '1234567', 'ci_complemento' => '1A', 'ci_expedido' => 'CB',
            'fecha_nacimiento' => '1990-05-10', 'domicilio' => 'Calle Ficticia 123', 'ciudad' => 'Cochabamba', 'telefono' => '70000001',
            'correo' => 'cliente.prueba@example.com', 'ocupacion' => 'Empleado',
            'referencias' => [
                ['nombre' => 'Referencia Uno', 'telefono' => '70000002', 'relacion' => 'Hermano'],
                ['nombre' => 'Referencia Dos', 'telefono' => '70000003', 'relacion' => 'Amiga'],
            ],
            'garante' => ['nombre' => '', 'ci' => '', 'telefono' => '', 'domicilio' => ''],
            'ciudad_entrega' => 'Cochabamba', 'envio_sin_costo' => false, 'mdm' => false,
            'equipo_tipo' => 'celular', 'equipo_id' => $equipo->id, 'permutas' => [],
            'plan' => 'tienda', 'modo' => 'lista', 'numero_cuotas' => 4,
        ], $extra);
    }

    private function crear(array $extra = [], ?Celular $equipo = null): Credito
    {
        $equipo ??= self::celular();
        $this->actingAs($this->admin)->post(route('admin.creditos.store'), self::datos($equipo, $extra))->assertSessionHasNoErrors()->assertRedirect();

        return Credito::latest('id')->firstOrFail();
    }

    private function subirDocumentos(Credito $c): void
    {
        foreach (Credito::REQUISITOS[$c->tipo_cliente] as $tipo) {
            $this->actingAs($this->admin)->post(route('admin.creditos.documentos.subir', $c), [
                'tipo' => $tipo, 'archivo' => UploadedFile::fake()->image("{$tipo}.jpg", 400, 300),
            ])->assertSessionHasNoErrors();
        }
    }

    /** Un PNG de prueba en base64, como el que sale del canvas. */
    public static function png(): string
    {
        $img = imagecreatetruecolor(300, 100);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imageline($img, 10, 80, 290, 20, imagecolorallocate($img, 0, 0, 0));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }

    private function enlaceFirma(Credito $c, array $extra = []): string
    {
        return $this->actingAs($this->admin)->postJson(route('admin.creditos.firma.enlace', $c), $extra)->assertOk()->json('url');
    }

    private function firmar(Credito $c, array $extra = []): Credito
    {
        $url = $this->enlaceFirma($c, ['revise_riesgo' => true]);
        $this->post($url, $extra + [
            'nombre' => 'cliente de prueba uno', 'ci' => '1234567', 'acepta_contrato' => true, 'acepta_datos' => true, 'buro' => true,
            'firma_cliente' => self::png(), 'firma_tienda' => self::png(),
        ])->assertSessionHasNoErrors()->assertRedirect();

        return $c->fresh();
    }

    private function vigente(array $extra = []): Credito
    {
        $c = $this->crear($extra);
        $this->subirDocumentos($c);

        return $this->firmar($c);
    }

    /* ─── Cuentas ─── */

    public function test_lista_la_mitad_de_inicial_y_4_meses_al_8_por_ciento(): void
    {
        // El 18 Pro de Bs 16.000: deja 8.000 y debe 8.000 por 4 meses → 8.000 × 8 % × 4 = 2.560
        $recargo = Plan::recargoDeLista(Plan::INICIAL, 16000, 8000, 4);
        $this->assertSame(2560.0, $recargo);
        $p = Plan::calcular(Plan::INICIAL, 16000, 8000, $recargo, 4, Carbon::parse('2027-01-29'), Carbon::parse('2026-12-29'));
        $this->assertSame([8000.0, 2640.0, 2640.0, 2640.0, 2640.0], array_column($p['cronograma'], 'monto'));
        $this->assertSame([10560.0, 7920.0, 5280.0, 2640.0, 0.0], array_column($p['cronograma'], 'saldo_restante'));
        $this->assertSame(['2026-12-29', '2027-01-29', '2027-02-28', '2027-03-29', '2027-04-29'], array_column($p['cronograma'], 'vence_el'));
        $this->assertSame([2640.0, 10560.0, 18560.0, 8.0], [$p['cuota'], $p['saldo'], $p['total'], $p['tasa']]);
    }

    public function test_plan_de_la_tienda_4_cuotas_iguales_la_primera_al_firmar(): void
    {
        // Queda debiendo 3/4 del contado por 3 meses: 9.075 × 8 % × 3 = 2.178
        $recargo = Plan::recargoDeLista(Plan::TIENDA, 12100, 0, 4);
        $this->assertSame(2178.0, $recargo);
        $p = Plan::calcular(Plan::TIENDA, 12100, 0, $recargo, 4);
        $this->assertSame([3569.5, 3569.5, 3569.5, 3569.5], array_column($p['cronograma'], 'monto'));
        $this->assertSame([1, 2, 3, 4], array_column($p['cronograma'], 'numero'));
        $this->assertSame('2026-12-29', $p['cronograma'][0]['vence_el']);
        $this->assertSame([14278.0, 8.0], [$p['total'], $p['tasa']]);
    }

    public function test_la_ultima_cuota_absorbe_el_redondeo(): void
    {
        $p = Plan::calcular(Plan::INICIAL, 10000, 0, 1000, 3);
        $this->assertSame([3666.66, 3666.66, 3666.68], array_column($p['cronograma'], 'monto'));
        $this->assertSame(11000.0, $p['total']);
        $this->assertSame(0.0, Plan::calcular(Plan::TIENDA, 10000, 0, 0, 4)['intereses']);
    }

    public function test_modos_tope_de_la_lista_y_precio_de_la_web(): void
    {
        $d = ['plan' => Plan::INICIAL, 'n' => 4, 'contado' => 16000, 'permuta' => 0, 'inicial' => 8000];
        $this->assertSame(2560.0, Plan::recargoSegunModo($d + ['modo' => 'lista']));
        $this->assertSame(2000.0, Plan::recargoSegunModo($d + ['modo' => 'ganancia', 'ganancia' => 500]));
        $this->assertSame(1500.0, Plan::recargoSegunModo($d + ['modo' => 'precio', 'precio' => 17500]));

        $this->assertSame(['lista' => 18560.0, 'recargo_lista' => 2560.0, 'ganancia' => 2000.0, 'tasa' => 6.25, 'tasa_lista' => 8.0, 'nivel' => 'verde'],
            Plan::frenteALaLista(Plan::INICIAL, 16000, 0, 8000, 4, 2000));
        $this->assertSame('rojo', Plan::frenteALaLista(Plan::INICIAL, 16000, 0, 8000, 4, 2600)['nivel']);

        $this->assertSame(['inicial' => 8000.0, 'meses' => 4, 'cuota' => 2640.0, 'total' => 18560.0], Plan::cuotasWeb(16000, 4));
    }

    public function test_la_formula_del_dueno_20_por_ciento_mitad_al_firmar_y_2_cuotas(): void
    {
        $this->refreshApplication(); // la configuración de verdad, sin la lista fija de setUp
        $this->assertSame([20.0, 50, 2, 2], [Plan::recargoMensual(), config('creditos.inicial_minima'), config('creditos.plazo_maximo_meses'), config('creditos.meses_web')]);
        // 18 Pro de 16.000: 8.000 al firmar y 2 cuotas de 5.600 a los 30 y 60 días (gana 1.600 por mes)
        $this->assertSame(['inicial' => 8000.0, 'meses' => 2, 'cuota' => 5600.0, 'total' => 19200.0], Plan::cuotasWeb(16000));
    }

    public function test_al_firmar_entra_al_menos_la_mitad_en_dinero_o_permuta(): void
    {
        config(['creditos.inicial_minima' => 50, 'creditos.plazo_maximo_meses' => 2]);
        $equipo = self::celular(16000);
        $inicial = fn (float $bs, array $extra = []) => self::datos($equipo, $extra + ['plan' => 'inicial', 'inicial_modo' => 'bs', 'cuota_inicial' => $bs, 'numero_cuotas' => 2, 'fecha_primera_cuota' => '2027-01-29']);

        $this->actingAs($this->admin)->post(route('admin.creditos.store'), $inicial(7000))->assertSessionHasErrors('cuota_inicial');
        $this->actingAs($this->admin)->post(route('admin.creditos.store'), self::datos($equipo, ['numero_cuotas' => 2]))->assertSessionHasNoErrors(); // 2 cuotas iguales: la mitad al firmar
        $this->assertSame(1, Credito::count());
        $equipo = self::celular(16000);
        $this->actingAs($this->admin)->post(route('admin.creditos.store'), self::datos($equipo, ['numero_cuotas' => 3]))->assertSessionHasErrors('numero_cuotas'); // más de 2 cuotas
        $this->crear(['plan' => 'inicial', 'inicial_modo' => 'bs', 'cuota_inicial' => 8000, 'numero_cuotas' => 2, 'fecha_primera_cuota' => '2027-01-29'], $equipo);
        $this->assertSame(2, Credito::count());
    }

    /* ─── Alta ─── */

    public function test_la_lista_manda_no_se_cobra_mas(): void
    {
        $equipo = self::celular(); // lista: 12.100 + 2.178 = 14.278
        $this->actingAs($this->admin)->post(route('admin.creditos.store'), self::datos($equipo, ['modo' => 'precio', 'precio_credito' => 14300]))->assertSessionHasErrors('precio_credito');
        $this->actingAs($this->admin)->post(route('admin.creditos.store'), self::datos($equipo, ['modo' => 'ganancia', 'ganancia_mes' => 800]))->assertSessionHasErrors('ganancia_mes');
        $this->assertSame(0, Credito::count());
        $this->crear(['modo' => 'precio', 'precio_credito' => 14278], $equipo);
    }

    public function test_precio_a_credito_menor_al_contado_se_rechaza(): void
    {
        $equipo = self::celular(12100);
        $this->actingAs($this->admin)->post(route('admin.creditos.store'), self::datos($equipo, ['modo' => 'precio', 'precio_credito' => 12000]))->assertSessionHasErrors('precio_credito');
    }

    public function test_crea_el_credito_con_su_cronograma(): void
    {
        $c = $this->crear();

        $this->assertSame(Credito::POR_FIRMAR, $c->estado);
        $this->assertMatchesRegularExpression('/^AT-C\d{3,}$/', $c->codigo);
        $this->assertSame(12100.0, $c->precio_contado);
        $this->assertSame([14278.0, 14278.0, 2178.0, 8.0], [$c->precio_credito, $c->total_a_pagar, $c->total_intereses, $c->tasa_mensual]);
        $this->assertSame(4, $c->cuotas()->count());
        $this->assertArrayNotHasKey('precio_costo', $c->equipo);
        $this->assertSame('creado', $c->eventos()->first()->tipo);
        $this->actingAs($this->admin)->get(route('admin.creditos.show', $c))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.creditos.index'))->assertOk();
    }

    public function test_crea_el_plan_de_la_lista_con_inicial_en_porcentaje(): void
    {
        $equipo = self::celular(16000);
        $c = $this->crear([
            'plan' => 'inicial', 'numero_cuotas' => 4, 'inicial_modo' => 'pct', 'inicial_pct' => 50, 'fecha_primera_cuota' => '2027-01-29',
        ], $equipo);

        $this->assertSame([18560.0, 8000.0, 2640.0, 18560.0, 2560.0], [$c->precio_credito, $c->cuota_inicial, $c->cuota_mensual, $c->total_a_pagar, $c->total_intereses]);
        $this->assertSame([8000.0, 2640.0, 2640.0, 2640.0, 2640.0], $c->cuotas->pluck('monto')->all());
        $this->assertSame('verde', Cartera::frenteALaLista($c)['nivel']);

        // Si la lista baja antes de firmar, hay que marcar «Revisé el precio»
        config(['creditos.recargo_mensual' => 6]);
        $this->subirDocumentos($c);
        $this->actingAs($this->admin)->postJson(route('admin.creditos.firma.enlace', $c))->assertStatus(422)->assertJsonValidationErrors('revise_riesgo');
        $this->enlaceFirma($c, ['revise_riesgo' => true]);
        $this->assertNotNull($c->fresh()->riesgo_revisado_en);

        $c = $this->firmar($c);
        $this->assertSame(['rojo', 8.0], [$c->riesgo_nivel, $c->riesgo_tasa]);
    }

    public function test_equipo_del_proveedor_no_se_ofrece_ni_se_acepta(): void
    {
        $proveedor = self::celular();
        $proveedor->forceFill(['es_proveedor' => true])->save();
        $propio = self::celular();

        $ids = collect(Cartera::equiposDisponibles())->pluck('id');
        $this->assertTrue($ids->contains($propio->id));
        $this->assertFalse($ids->contains($proveedor->id));

        $this->actingAs($this->admin)->post(route('admin.creditos.store'), self::datos($proveedor))->assertSessionHasErrors('equipo_id');
    }

    public function test_sin_el_permiso_de_creditos_da_403(): void
    {
        Cache::flush();
        Role::create(['clave' => 'encargado', 'nombre' => 'Encargado', 'permisos' => ['ventas'], 'activo' => true]);
        Cache::flush();
        $encargado = User::factory()->create(['rol' => 'encargado']);

        $this->actingAs($encargado)->get(route('admin.creditos.index'))->assertForbidden();
        $this->actingAs($encargado)->post(route('admin.creditos.store'), [])->assertForbidden();
    }

    /* ─── Documentos y firma ─── */

    public function test_sin_documentos_no_se_puede_firmar(): void
    {
        $c = $this->crear();
        $this->actingAs($this->admin)->postJson(route('admin.creditos.firma.enlace', $c))->assertStatus(422)->assertJsonValidationErrors('firma');

        $this->subirDocumentos($c);
        $this->assertSame([], $c->fresh()->faltanDocumentos());
        $this->assertSame(5, $c->documentos()->count());
        Storage::disk('local')->assertExists($c->documentos()->first()->ruta);
    }

    public function test_independiente_necesita_nit_y_sus_documentos(): void
    {
        $equipo = self::celular();
        $this->actingAs($this->admin)->post(route('admin.creditos.store'), self::datos($equipo, ['tipo_cliente' => 'independiente']))->assertSessionHasErrors('nit');

        $c = $this->crear(['tipo_cliente' => 'independiente', 'nit' => '1000000011'], $equipo);
        $this->assertContains('extractos', $c->faltanDocumentos());
        $this->assertNotContains('contrato_trabajo', $c->faltanDocumentos());
    }

    public function test_documentos_desde_el_celular_con_url_firmada(): void
    {
        $c = $this->crear();
        $url = $this->actingAs($this->admin)->postJson(route('admin.creditos.documentos.enlace', $c))->assertOk()->json('url');
        auth()->logout();

        $this->get($url)->assertOk();
        $this->post($url, ['tipo' => 'ci_anverso', 'archivo' => UploadedFile::fake()->image('ci.jpg')])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('celular', $c->documentos()->first()->subido_desde);

        $this->post($url, ['tipo' => 'ci_reverso', 'archivo' => UploadedFile::fake()->create('virus.exe', 10, 'application/octet-stream')])->assertSessionHasErrors('archivo');
        $this->post(route('creditos.documentos.subir', $c), ['tipo' => 'ci_reverso', 'archivo' => UploadedFile::fake()->image('ci.jpg')])->assertForbidden();

        $this->travel(31)->minutes();
        $this->get($url)->assertForbidden();
    }

    public function test_firma_por_url_firmada_envia_el_contrato_y_vende_el_equipo(): void
    {
        $c = $this->crear(['garante' => ['nombre' => 'Garante De Prueba', 'ci' => '7654321', 'telefono' => '70000004', 'domicilio' => 'Calle Ficticia 9'], 'mdm' => true]);
        $this->subirDocumentos($c);
        $url = $this->enlaceFirma($c);
        auth()->logout();

        $this->get($url)->assertOk();
        $base = ['nombre' => 'Cliente De Prueba Uno', 'ci' => '1234567', 'acepta_contrato' => true, 'acepta_datos' => true, 'firma_cliente' => self::png(), 'firma_tienda' => self::png()];
        $this->post($url, $base)->assertSessionHasErrors('firma_garante');
        $this->post($url, ['nombre' => 'Otra Persona'] + $base + ['firma_garante' => self::png()])->assertSessionHasErrors('nombre');
        $this->post($url, $base + ['firma_garante' => self::png(), 'mdm' => true])->assertSessionHasNoErrors()->assertRedirect();

        $c->refresh();
        $this->assertSame(Credito::VIGENTE, $c->estado);
        $this->assertSame('vendido', Celular::find($c->equipo_id)->estado);
        $this->assertNotNull($c->acepta_mdm_en);
        $this->assertNull($c->autoriza_buro_en);
        $this->assertSame(64, strlen($c->contrato_sha256));
        Storage::disk('local')->assertExists([$c->contrato_pdf, $c->firma_cliente, $c->firma_garante, $c->firma_tienda]);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($c->contrato_pdf)), $c->contrato_sha256);
        $this->assertSame('2026-12-29', $c->cuotas->first()->vence_el->toDateString());

        Mail::assertQueued(CorreoDeCredito::class, fn ($m) => $m->tipo === 'contrato' && $m->hasTo('cliente.prueba@example.com')
            && $m->hasCc(config('documentos.correo')) && count($m->attachments()) === 1);

        // Reusar el enlace: ya no sirve
        $this->post($url, $base + ['firma_garante' => self::png()])->assertStatus(410);
    }

    public function test_enlace_de_firma_vencido_se_rechaza(): void
    {
        $c = $this->crear();
        $this->subirDocumentos($c);
        $url = $this->enlaceFirma($c);
        $this->travel(3)->hours();

        $this->get($url)->assertForbidden();
        $this->assertSame(Credito::POR_FIRMAR, $c->fresh()->estado);
    }

    public function test_firma_remota_con_la_firma_de_la_tienda_hecha_antes(): void
    {
        $c = $this->crear();
        $this->subirDocumentos($c);
        $url = $this->enlaceFirma($c, ['remoto' => true, 'firma_tienda' => self::png()]);
        auth()->logout();

        $this->travel(47)->hours();
        $this->post($url, ['nombre' => 'Cliente De Prueba Uno', 'ci' => '1234567-1A', 'acepta_contrato' => true, 'acepta_datos' => true, 'firma_cliente' => self::png()])
            ->assertSessionHasNoErrors();
        $this->assertSame(Credito::VIGENTE, $c->fresh()->estado);
        $this->assertSame('2026-12-31', $c->fresh()->cuotas->first()->vence_el->toDateString());
    }

    public function test_equipo_ya_vendido_no_se_firma(): void
    {
        $c = $this->crear();
        $this->subirDocumentos($c);
        $url = $this->enlaceFirma($c);
        Celular::whereKey($c->equipo_id)->update(['estado' => 'vendido']);

        $this->post($url, ['nombre' => 'Cliente De Prueba Uno', 'ci' => '1234567', 'acepta_contrato' => true, 'acepta_datos' => true,
            'firma_cliente' => self::png(), 'firma_tienda' => self::png()])->assertSessionHasErrors('firma');
        $this->assertSame(Credito::POR_FIRMAR, $c->fresh()->estado);
    }

    /* ─── Pagos ─── */

    public function test_pagos_en_orden_y_parciales_y_mayor_al_saldo_se_rechaza(): void
    {
        $c = $this->vigente();

        $this->actingAs($this->admin)->post(route('admin.creditos.pagar', $c), ['monto' => 4569.5, 'metodo' => 'efectivo', 'pagado_el' => '2026-12-29'])->assertSessionHasNoErrors();
        $c->refresh()->load('cuotas');
        $this->assertSame([3569.5, 1000.0, 0.0, 0.0], $c->cuotas->pluck('pagado')->all());
        $this->assertNotNull($c->cuotas[0]->pagada_el);
        $this->assertSame(9708.5, $c->saldo());
        Mail::assertQueued(CorreoDeCredito::class, fn ($m) => $m->tipo === 'recibo' && $m->datos['saldo'] === 9708.5 && $m->datos['proxima']['numero'] === 2);

        $this->actingAs($this->admin)->post(route('admin.creditos.pagar', $c), ['monto' => 99999, 'metodo' => 'qr', 'pagado_el' => '2026-12-29'])->assertSessionHasErrors('monto');
        $this->assertSame(1, $c->pagos()->count());
    }

    public function test_liquidar_cobra_solo_el_recargo_hasta_hoy(): void
    {
        $c = $this->vigente();
        $this->actingAs($this->admin)->post(route('admin.creditos.pagar', $c), ['monto' => 3569.5, 'metodo' => 'efectivo', 'pagado_el' => '2026-12-29']);
        $this->travelTo(Carbon::parse('2027-01-08 10:00:00'));

        $c->refresh()->load('cuotas');
        $q2 = $c->cuotas[1];
        $capital = round($c->cuotas->slice(1)->sum('capital'), 2);
        $esperado = round($capital + round($q2->interes * 10 / 31, 2), 2);
        $this->assertSame($esperado, Cartera::liquidacion($c)['monto']);

        $this->actingAs($this->admin)->post(route('admin.creditos.liquidar', $c), ['metodo' => 'transferencia'])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame(Credito::PAGADO, $c->estado);
        $this->assertSame(0.0, $c->saldo());
        $this->assertTrue($c->pagos()->first()->liquidacion);
    }

    public function test_pago_total_cierra_envia_la_constancia_y_pide_traspasar_los_imei(): void
    {
        $c = $this->vigente();
        $this->actingAs($this->admin)->post(route('admin.creditos.pagar', $c), ['monto' => $c->total_a_pagar, 'metodo' => 'efectivo', 'pagado_el' => '2026-12-29'])->assertSessionHasNoErrors();

        $c->refresh();
        $this->assertSame(Credito::PAGADO, $c->estado);
        $this->assertNotNull($c->constancia_enviada_en);
        Mail::assertQueued(CorreoDeCredito::class, fn ($m) => $m->tipo === 'constancia' && count($m->attachments()) === 1);
        $this->assertStringStartsWith('%PDF', Cartera::constanciaPdf($c)->output());

        $tarea = collect(Recordatorios::deHoy())->firstWhere('credito', $c->id);
        $this->assertSame('traspasar', $tarea['accion']);

        $this->actingAs($this->admin)->post(route('admin.creditos.traspasarImei', $c))->assertSessionHasNoErrors();
        $this->assertNotNull($c->fresh()->imei_traspasado_en);
        $this->assertNull(collect(Recordatorios::deHoy())->firstWhere('credito', $c->id));
    }

    public function test_solo_el_admin_anula_pagos(): void
    {
        $c = $this->vigente();
        $this->actingAs($this->admin)->post(route('admin.creditos.pagar', $c), ['monto' => 100, 'metodo' => 'efectivo', 'pagado_el' => '2026-12-29']);
        $pago = $c->pagos()->first();

        Role::create(['clave' => 'encargado', 'nombre' => 'Encargado', 'permisos' => ['creditos'], 'activo' => true]);
        Cache::flush();
        $encargado = User::factory()->create(['rol' => 'encargado']);
        $this->actingAs($encargado)->post(route('admin.creditos.pagos.anular', [$c, $pago]), ['motivo' => 'Error de prueba'])->assertForbidden();

        $this->actingAs($this->admin)->post(route('admin.creditos.pagos.anular', [$c, $pago]), ['motivo' => 'Error de prueba'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $c->fresh()->pagado());
        $this->assertSame(1, $c->eventos()->where('tipo', 'pago_anulado')->count());
    }

    public function test_los_correos_se_dibujan_sin_el_precio_al_contado(): void
    {
        $c = $this->vigente(['modo' => 'precio', 'precio_credito' => 12600]);
        $this->actingAs($this->admin)->post(route('admin.creditos.pagar', $c), ['monto' => 100, 'metodo' => 'qr', 'pagado_el' => '2026-12-29']);
        $c->refresh();

        $datos = [
            'contrato' => [],
            'recibo' => ['monto' => 100, 'metodo' => 'QR', 'fecha' => '29/12/2026', 'saldo' => $c->saldo(), 'liquidacion' => false, 'proxima' => ['numero' => 1, 'vence' => '29/12/2026', 'monto' => 50]],
            'recordatorio' => ['dias' => 2, 'cuota' => 'la cuota 2', 'vence' => '29/01/2027', 'monto' => 3000, 'vencido' => 3000],
            'constancia' => [],
        ];
        foreach ($datos as $tipo => $d) {
            $html = (new CorreoDeCredito($c, $tipo, $d))->render();
            $this->assertStringContainsString($c->codigo, $html, $tipo);
            $this->assertStringNotContainsString('12.100,00', $html, "{$tipo}: el precio al contado no va al cliente");
            $this->assertStringNotContainsString('equivalente', $html, $tipo);
            $this->assertStringNotContainsString('nterés', $html, "{$tipo}: es un precio a plazos, sin interés");
        }
    }

    /* ─── Recordatorios ─── */

    public function test_recordatorios_no_se_repiten_y_la_mora_avisa_una_vez(): void
    {
        $c = $this->vigente();
        $this->actingAs($this->admin)->post(route('admin.creditos.pagar', $c), ['monto' => 3569.5, 'metodo' => 'efectivo', 'pagado_el' => '2026-12-29']);
        $recordatorios = fn () => Mail::queued(CorreoDeCredito::class, fn ($m) => $m->tipo === 'recordatorio')->count();

        $this->travelTo(Carbon::parse('2027-01-26 09:00:00')); // 3 días antes de la cuota 2
        $this->artisan('creditos:recordar')->assertSuccessful();
        $this->artisan('creditos:recordar')->assertSuccessful();
        $this->assertSame(1, $recordatorios());

        $this->travelTo(Carbon::parse('2027-01-30 09:00:00')); // 1 día de atraso
        $this->artisan('creditos:recordar');
        $this->artisan('creditos:recordar');
        $this->assertSame(2, $recordatorios());
        $this->assertSame(1, SystemNotification::where('type', 'credito_mora')->count());
        $this->assertSame(1, $c->fresh()->diasAtraso());

        $hoy = collect(Recordatorios::deHoy())->firstWhere('credito', $c->id);
        $this->assertSame('cobrar', $hoy['accion']);
        $this->assertStringStartsWith('https://wa.me/591', $hoy['whatsapp']);

        $this->actingAs($this->admin)->post(route('admin.creditos.hecho', $c), ['cuota' => 2, 'accion' => 'cobrar'])->assertSessionHasNoErrors();
        $this->assertNull(collect(Recordatorios::deHoy())->firstWhere('credito', $c->id));
    }

    public function test_proximo_contacto_aparece_en_recordatorios_de_hoy(): void
    {
        $c = $this->crear();
        $this->actingAs($this->admin)->post(route('admin.creditos.evento', $c), ['tipo' => 'llamada', 'texto' => 'Pidió que lo llamemos', 'proximo_contacto' => '2026-12-30'])->assertSessionHasNoErrors();
        $this->assertNull(collect(Recordatorios::deHoy())->firstWhere('accion', 'contactar'));

        $this->travelTo(Carbon::parse('2026-12-30 09:00:00'));
        $item = collect(Recordatorios::deHoy())->firstWhere('accion', 'contactar');
        $this->assertSame($c->id, $item['credito']);

        $this->actingAs($this->admin)->post(route('admin.creditos.hecho', $c), ['evento' => $item['evento']]);
        $this->assertNull(collect(Recordatorios::deHoy())->firstWhere('accion', 'contactar'));
    }
    public function test_la_permuta_se_carga_con_el_formulario_del_inventario(): void
    {
        $recibido = fn (string $imei) => ['tipo' => 'celular', 'datos' => [
            'modelo' => 'iPhone 12', 'marca' => 'iphone', 'condicion' => 'Seminuevo', 'capacidad' => '128 GB', 'color' => 'Negro',
            'sim' => 'esim', 'bateria' => '85', 'imei_1' => $imei, 'imei_2' => null, 'numero_serie' => 'SN' . $imei,
            'estado_imei' => 'libre', 'procedencia' => 'Cliente', 'precio_costo' => 3000, 'precio_venta' => 3800, 'estado' => 'disponible',
        ]];

        $c = $this->crear(['permutas' => [$recibido('356000000000011')]], self::celular(16000));

        $equipo = Celular::where('imei_1', '356000000000011')->firstOrFail();
        $this->assertSame('permuta', $equipo->estado);
        $this->assertEquals(3000, $c->valor_permuta);
        // La lista corre sobre lo que queda después de la permuta: 13.000 − 3.250 al firmar = 9.750 × 8 % × 3 = 2.340
        $this->assertEquals([18340, 15340], [$c->precio_credito, $c->monto_financiado]);
        $this->assertSame($equipo->id, $c->permutas()->first()->celular_id);
        $this->assertSame('Cliente', $equipo->procedencia); // la escrita a mano se respeta

        // Sin procedencia, el equipo queda anclado al cliente del crédito: nombre, celular y correo
        $sinProcedencia = $recibido('356000000000029');
        $sinProcedencia['datos']['procedencia'] = '';
        $otro = $this->crear(['permutas' => [$sinProcedencia]], self::celular(16000));
        $this->assertSame("Permuta de {$otro->nombre} · Cel. {$otro->telefono} · {$otro->correo}",
            Celular::where('imei_1', '356000000000029')->value('procedencia'));

        // Las reglas del inventario valen igual: un IMEI corto vuelve marcado en su equipo
        $this->actingAs($this->admin)->post(route('admin.creditos.store'), self::datos(self::celular(), ['permutas' => [$recibido('123')]]))
            ->assertSessionHasErrors('permutas.0.imei_1');
    }
}
