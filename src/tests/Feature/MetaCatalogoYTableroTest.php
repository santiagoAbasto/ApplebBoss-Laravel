<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\MetaInsight;
use App\Models\MetaRegistro;
use App\Models\Pedido;
use App\Models\Reserva;
use App\Models\ReservaItem;
use App\Models\Role;
use App\Models\User;
use App\Models\Venta;
use App\Support\Checkout\ConfirmadorDePago;
use App\Support\Checkout\CreadorDePedido;
use App\Support\Meta\FeedCatalogo;
use App\Support\Meta\TableroMeta;
use App\Support\Ventas\OrigenDeVenta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Catálogo de Meta desde el inventario (CATALOGO-DINAMICO-META.md), el origen de cada nota de venta
 * (PROTOCOLO-WHATSAPP.md) y el tablero Marketing → Meta Ads (DASHBOARD-COMERCIAL.md). Datos ficticios.
 */
class MetaCatalogoYTableroTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function celular(array $datos = []): Celular
    {
        return Celular::create(array_merge([
            'modelo' => 'iPhone 15', 'capacidad' => '128 GB', 'color' => 'Azul',
            'imei_1' => fake()->unique()->numerify('35##############'), 'imei_2' => fake()->unique()->numerify('35##############'),
            'numero_serie' => fake()->unique()->bothify('SER#####'), 'estado_imei' => 'libre', 'procedencia' => 'EEUU',
            'precio_costo' => 5000, 'precio_venta' => 6500, 'estado' => 'disponible', 'condicion' => 'Nuevo',
        ], $datos));
    }

    private function publicar(Celular $c, array $datos = [], bool $conFoto = true): CatalogoPublicacion
    {
        $pub = CatalogoPublicacion::create(array_merge([
            'producto_tipo' => 'celular', 'producto_id' => $c->id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => 'iPhone 15 128 GB Azul', 'slug' => fake()->unique()->slug(3), 'resumen' => 'Equipo revisado.',
            'condicion' => 'Nuevo', 'categoria' => 'celulares',
        ], $datos));
        if ($conFoto) {
            $pub->imagenes()->create(['nombre_original' => 'f.jpg', 'ruta_original' => 'catalogo/f.jpg', 'ruta_detail' => 'catalogo/detail/f.webp', 'orden' => 0, 'es_principal' => true]);
        }

        return $pub;
    }

    private function datosCliente(): array
    {
        return ['nombre_cliente' => 'Cliente Ficticio', 'email_cliente' => 'ficticio@example.com', 'telefono_cliente' => '70000001', 'tipo_entrega' => 'retiro'];
    }

    /** Un celular publicado y su clave de carrito. */
    private function clave(array $datos = []): string
    {
        $c = $this->celular($datos);
        $this->publicar($c);

        return "celular:{$c->id}";
    }

    private function filasPorId(): array
    {
        return collect((new FeedCatalogo)->filas())->keyBy('id')->all();
    }

    /* ─── Feed ───────────────────────────────────────────────────────────── */

    public function test_el_feed_solo_lleva_lo_publicable_con_id_estable_y_precio_en_bolivianos(): void
    {
        $libre = $this->celular();
        $this->publicar($libre, ['resumen' => 'Batería 100 %. IMEI ' . $libre->imei_1]);
        $seminuevo = $this->celular(['condicion' => 'Seminuevo', 'precio_venta' => 4200]);
        $this->publicar($seminuevo, ['condicion' => 'Seminuevo']);
        $sinFoto = $this->celular();
        $this->publicar($sinFoto, [], conFoto: false);
        $mySkin = $this->celular();
        $this->publicar($mySkin, ['storefront' => 'MYSKIN']);
        $vendido = $this->celular(['estado' => 'vendido']);
        $this->publicar($vendido);

        $feed = new FeedCatalogo;
        $filas = collect($feed->filas())->keyBy('id');

        $this->assertSame(["celular-{$libre->id}", "celular-{$seminuevo->id}"], $filas->keys()->all());
        $fila = $filas["celular-{$libre->id}"];
        $this->assertSame(['in stock', 'new', '6500.00 BOB', '', 'Apple', 'stock'], [$fila['availability'], $fila['condition'], $fila['price'], $fila['sale_price'], $fila['brand'], $fila['custom_label_0']]);
        $this->assertStringNotContainsString($libre->imei_1, $fila['description']);
        $this->assertStringStartsWith('http', $fila['link']);
        $this->assertStringContainsString('catalogo/detail/f.webp', $fila['image_link']);
        $this->assertSame(['used', '4200.00 BOB'], [$filas["celular-{$seminuevo->id}"]['condition'], $filas["celular-{$seminuevo->id}"]['price']]);
        $this->assertSame(['sin foto' => 1, 'vendido o sin unidades' => 1], $feed->excluidos);
    }

    public function test_un_equipo_apple_entra_con_su_marca_aunque_el_titulo_venga_en_minusculas(): void
    {
        // Así están escritos en la tienda: quedaban fuera del feed por «sin marca»
        foreach (['Apple Tv 4k 64 GB', 'Magic Mouse (usb-c)'] as $titulo) {
            $equipo = \App\Models\ProductoApple::create([
                'modelo' => mb_strtoupper($titulo), 'capacidad' => '-', 'bateria' => '100', 'color' => 'NEGRO', 'procedencia' => 'X',
                'precio_costo' => 900, 'precio_venta' => 1500, 'tiene_imei' => false, 'estado' => 'disponible', 'condicion' => 'Nuevo',
            ]);
            $pub = CatalogoPublicacion::create([
                'producto_tipo' => 'producto_apple', 'producto_id' => $equipo->id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
                'titulo' => $titulo, 'slug' => fake()->unique()->slug(3), 'resumen' => 'Disponible.', 'condicion' => 'Nuevo', 'categoria' => 'productos-apple',
            ]);
            $pub->imagenes()->create(['nombre_original' => 'f.jpg', 'ruta_original' => 'catalogo/f.jpg', 'ruta_detail' => 'catalogo/detail/f.webp', 'orden' => 0, 'es_principal' => true]);
        }

        $feed = new FeedCatalogo;
        $filas = $feed->filas();

        $this->assertSame([], $feed->excluidos);
        $this->assertSame(['Apple', 'Apple'], array_column($filas, 'brand'));
    }

    public function test_apartar_o_vender_una_unidad_unica_se_ve_en_la_lectura_siguiente(): void
    {
        $a = $this->celular();
        $this->publicar($a);
        $b = $this->celular();
        $this->publicar($b);
        $c = $this->celular();
        $this->publicar($c);

        // Un pedido sin pagar aparta A, una reserva activa aparta B
        CreadorDePedido::crear(["celular:{$a->id}"], $this->datosCliente());
        $reserva = Reserva::create(['nombre_cliente' => 'Cliente', 'telefono_cliente' => '70000002', 'fecha' => now(), 'subtotal' => 6500, 'monto_reserva' => 500, 'estado' => 'activa', 'user_id' => User::factory()->create(['rol' => 'admin'])->id]);
        ReservaItem::create(['reserva_id' => $reserva->id, 'tipo' => 'celular', 'producto_id' => $b->id, 'precio_venta' => 6500, 'subtotal' => 6500, 'cantidad' => 1]);

        $filas = $this->filasPorId();
        $this->assertSame('out of stock', $filas["celular-{$a->id}"]['availability']);
        $this->assertSame('out of stock', $filas["celular-{$b->id}"]['availability']);
        $this->assertSame('in stock', $filas["celular-{$c->id}"]['availability']);

        // Pagado: el equipo se vende y sale del feed
        ConfirmadorDePago::confirmar(Pedido::sole());
        $this->assertArrayNotHasKey("celular-{$a->id}", $this->filasPorId());
    }

    public function test_lo_que_se_trae_a_pedido_no_se_ofrece_como_en_stock(): void
    {
        $c = $this->celular();
        $this->publicar($c, ['tags' => ['A pedido']]);

        $fila = $this->filasPorId()["celular-{$c->id}"];
        $this->assertSame(['available for order', 'a pedido'], [$fila['availability'], $fila['custom_label_0']]);
    }

    public function test_el_csv_del_feed_es_publico_sin_indexar_y_sin_datos_internos(): void
    {
        $c = $this->celular();
        $this->publicar($c);

        $r = $this->get('/feeds/meta.csv')->assertOk();
        $this->assertStringContainsString('text/csv', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('noindex', (string) $r->headers->get('X-Robots-Tag'));
        $csv = $r->streamedContent();
        $this->assertStringStartsWith(implode(',', FeedCatalogo::COLUMNAS), $csv);
        foreach ([$c->imei_1, $c->numero_serie, '5000'] as $interno) {
            $this->assertStringNotContainsString((string) $interno, $csv); // ni IMEI, ni serie, ni costo
        }
    }

    /* ─── Origen de la venta y enlace con el pedido ──────────────────────── */

    public function test_la_nota_guarda_su_origen_y_el_pedido_se_enlaza_una_sola_vez(): void
    {
        $vendedor = User::factory()->create(['rol' => 'admin']);
        $pedido = CreadorDePedido::crear([$this->clave()], $this->datosCliente() + ['atribucion' => ['utm_source' => 'facebook', 'utm_content' => 'AB-WEB-02']]);
        ConfirmadorDePago::confirmar($pedido);
        $nota = fn (string $codigo) => Venta::create(['nombre_cliente' => 'Cliente', 'telefono_cliente' => '70000001', 'fecha' => now(), 'codigo_nota' => $codigo, 'tipo_venta' => 'producto', 'precio_venta' => 6500, 'subtotal' => 6500, 'user_id' => $vendedor->id]);

        $primera = $nota('NV-1');
        OrigenDeVenta::aplicar(Request::create('/', 'POST', ['ciudad' => ' Cochabamba ', 'comision_cobro' => '45.50', 'pedido_codigo' => $pedido->codigo]), $primera);
        $primera->save();
        // El pedido llegó por un anuncio: la nota hereda origen, canal y anuncio
        $this->assertSame(['meta', 'web', 'AB-WEB-02', 'Cochabamba', '45.50', $pedido->id], [$primera->origen, $primera->canal_cierre, $primera->anuncio, $primera->ciudad, $primera->comision_cobro, $primera->pedido_id]);

        try {
            OrigenDeVenta::aplicar(Request::create('/', 'POST', ['pedido_codigo' => $pedido->codigo]), $nota('NV-2'));
            $this->fail('un pedido no se enlaza a dos notas');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('NV-1', $e->errors()['pedido_codigo'][0]);
        }

        // Valores fuera de la lista se rechazan; una pantalla vieja sin los campos no borra nada
        $this->expectException(ValidationException::class);
        try {
            OrigenDeVenta::aplicar(Request::create('/', 'POST', ['nombre_cliente' => 'X']), $primera);
            $this->assertSame('meta', $primera->origen);
        } finally {
            OrigenDeVenta::aplicar(Request::create('/', 'POST', ['origen' => 'tiktok']), $primera);
        }
    }

    public function test_la_linea_del_protocolo_se_lee_de_las_notas(): void
    {
        $this->assertSame(
            ['canal' => 'whatsapp', 'anuncio' => 'AB-WA-03', 'ciudad' => 'Sucre', 'envio' => 35.0, 'comision' => 12.5],
            TableroMeta::lineaProtocolo("<p>Cliente pidió funda.</p><p>META | WA | AB-WA-03 | Sucre | envío Bs 35 | comisión Bs 12,50</p>"),
        );
        $this->assertSame([], TableroMeta::lineaProtocolo('Venta en el local'));
        $this->assertNull(TableroMeta::lineaProtocolo('META | WA | sin dato | sin dato | envío Bs 0 | comisión Bs 0')['anuncio']);
    }

    /* ─── Tablero Marketing → Meta Ads ───────────────────────────────────── */

    private function informe(string $contenido): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'meta') . '.csv';
        file_put_contents($ruta, $contenido);

        return new UploadedFile($ruta, 'informe.csv', 'text/csv', null, true);
    }

    public function test_solo_el_administrador_entra_al_modulo(): void
    {
        Role::create(['clave' => 'encargado', 'nombre' => 'Encargado', 'permisos' => ['tienda', 'ventas', 'marketing'], 'activo' => true]);
        $this->actingAs(User::factory()->create(['rol' => 'encargado']))->get(route('admin.meta-ads.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['rol' => 'vendedor']))->get(route('admin.meta-ads.index'))->assertStatus(403);
        $this->actingAs(User::factory()->create(['rol' => 'vendedor']))->post(route('admin.meta-ads.importar'), ['tipo' => 'registro'])->assertStatus(403);
        auth()->logout();
        $this->get(route('admin.meta-ads.index'))->assertNotFound(); // sin sesión el panel no existe

        $this->actingAs(User::factory()->create(['rol' => 'admin']))->get(route('admin.meta-ads.index'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Admin/MetaAds/Index')
                ->where('ajustes.presupuesto', null) // nada inventado: sin cargar, vacío
                ->where('datos.meta.gasto', 0)
                ->where('medicion.pixel', false));
    }

    public function test_importa_el_informe_sin_duplicar_y_rechaza_dolares(): void
    {
        $admin = User::factory()->create(['rol' => 'admin']);
        $csv = "\xEF\xBB\xBFInicio del informe,Fin del informe,Nombre de la campaña,Nombre del conjunto de anuncios,Nombre del anuncio,Día,Plataforma,Importe gastado (BOB),Impresiones,Clics en el enlace,Conversaciones con mensajes iniciadas\n"
            . "2026-12-01,2026-12-31,Navidad WA,Cochabamba,AB-WA-01,2026-12-05,facebook,\"40,50\",1000,20,4\n"
            . "2026-12-01,2026-12-31,Navidad WA,Cochabamba,AB-WA-01,2026-12-05,instagram,60,1500,30,6\n"
            . ",,,,,,,100.50,2500,50,10\n"; // fila de totales: se ignora

        $this->actingAs($admin)->post(route('admin.meta-ads.importar'), ['tipo' => 'insights', 'archivo' => $this->informe($csv)])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.meta-ads.importar'), ['tipo' => 'insights', 'archivo' => $this->informe($csv)])->assertSessionHasNoErrors();

        // Dos veces el mismo informe: el gasto no se duplica, y el día es «Día» aunque «Inicio del informe» vaya antes
        $this->assertSame(2, MetaInsight::count());
        $this->assertEquals(100.5, MetaInsight::sum('gasto'));
        $this->assertSame(['2026-12-05'], MetaInsight::pluck('fecha')->map->toDateString()->unique()->values()->all());

        $usd = "Día,Nombre del anuncio,Importe gastado (USD)\n2026-12-05,AB-WA-01,10\n";
        $this->actingAs($admin)->post(route('admin.meta-ads.importar'), ['tipo' => 'insights', 'archivo' => $this->informe($usd)])->assertSessionHasErrors('archivo');
        $this->assertEquals(100.5, MetaInsight::sum('gasto'));
    }

    public function test_importa_la_planilla_guardando_solo_los_ultimos_cuatro_digitos(): void
    {
        $admin = User::factory()->create(['rol' => 'admin']);
        $cabecera = 'fecha,cliente,telefono_ultimos4,origen,canal,campania,anuncio,producto,condicion,precio_cotizado_bs,vendedor,ciudad,estado,nota_venta,facturado_bs,costo_bs,comision_bs,envio_bs,margen_bs,utilidad_bs,motivo_perdida,observaciones';
        $csv = $cabecera . "\n"
            . "2026-12-05,Cliente A,+591 70012345,meta,whatsapp,Navidad WA,AB-WA-01,iPhone 13,Seminuevo,3500,Vendedor,Cochabamba,Pagado,NV-404,3500,,,,,,,\n"
            . "2026-12-06,Cliente B,7001,meta,whatsapp,Navidad WA,AB-WA-02,AirPods,Nuevo,1200,Vendedor,La Paz,perdido,,,,,,,,precio,\n";

        $this->actingAs($admin)->post(route('admin.meta-ads.importar'), ['tipo' => 'registro', 'archivo' => $this->informe($csv)])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.meta-ads.importar'), ['tipo' => 'registro', 'archivo' => $this->informe($csv)])->assertSessionHasNoErrors();

        $this->assertSame(2, MetaRegistro::count());
        $this->assertSame(['2345', '7001'], MetaRegistro::orderBy('fecha')->pluck('telefono_ultimos4')->all());
        $this->assertSame('pagado', MetaRegistro::orderBy('fecha')->value('estado'));
    }

    public function test_el_tablero_separa_lo_que_dice_meta_de_lo_vendido_y_no_cuenta_dos_veces(): void
    {
        $admin = User::factory()->create(['rol' => 'admin', 'name' => 'Vendedora Ficticia']);
        MetaInsight::insert([
            ['fecha' => '2026-12-05', 'anuncio' => 'AB-WA-01', 'plataforma' => 'facebook', 'grupo' => 'g1', 'clave' => 'k1', 'gasto' => 300, 'impresiones' => 9000, 'alcance' => 0, 'clics' => 90, 'conversaciones' => 30, 'compras' => 5, 'valor_compras' => 99999, 'created_at' => now(), 'updated_at' => now()],
            ['fecha' => '2026-12-06', 'anuncio' => 'AB-WEB-02', 'plataforma' => 'instagram', 'grupo' => 'g2', 'clave' => 'k2', 'gasto' => 100, 'impresiones' => 3000, 'alcance' => 0, 'clics' => 40, 'conversaciones' => 0, 'compras' => 0, 'valor_compras' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $nota = function (array $d) use ($admin) {
            $v = Venta::create(['nombre_cliente' => 'Cliente', 'telefono_cliente' => '70000001', 'fecha' => '2026-12-05 15:00:00', 'codigo_nota' => fake()->unique()->bothify('NV-####'), 'tipo_venta' => 'producto', 'precio_venta' => $d['precio'], 'subtotal' => $d['precio'], 'user_id' => $admin->id]);
            $v->forceFill(['descuento' => $d['descuento'] ?? 0, 'precio_invertido' => $d['capital'], 'ganancia_neta' => $d['ganancia']] + ($d['campos'] ?? []))->save();

            return $v;
        };
        // Nota cargada con los campos de origen
        $nota(['precio' => 3500, 'capital' => 3000, 'ganancia' => 500, 'campos' => ['origen' => 'meta', 'anuncio' => 'AB-WA-01', 'canal_cierre' => 'whatsapp', 'ciudad' => 'Cochabamba', 'comision_cobro' => 20, 'costo_envio' => 0]]);
        // Nota con solo la línea del protocolo
        $nota(['precio' => 1200, 'descuento' => 100, 'capital' => 800, 'ganancia' => 300, 'campos' => ['notas_adicionales' => '<p>META | WA | AB-WA-01 | Sucre | envío Bs 30 | comisión Bs 10</p>']]);
        // Venta que no vino de Meta: no cuenta
        $nota(['precio' => 9000, 'capital' => 8000, 'ganancia' => 1000, 'campos' => ['origen' => 'local']]);

        // Pedido web pagado desde un anuncio, ya enlazado a su nota: cuenta una vez, en la nota
        $conNota = CreadorDePedido::crear([$this->clave()], $this->datosCliente() + ['atribucion' => ['utm_source' => 'facebook', 'utm_content' => 'AB-WEB-02']]);
        ConfirmadorDePago::confirmar($conNota);
        $conNota->forceFill(['pago_confirmado_en' => '2026-12-06 10:00:00'])->save();
        $enlazada = $nota(['precio' => 6500, 'capital' => 5000, 'ganancia' => 1500, 'campos' => ['origen' => 'meta', 'anuncio' => 'AB-WEB-02', 'canal_cierre' => 'web', 'pedido_id' => $conNota->id]]);
        $enlazada->forceFill(['fecha' => '2026-12-06 11:00:00'])->save();
        // Pedido web de Meta pagado sin nota todavía: cuenta como venta, sin inventar su ganancia
        $sinNota = CreadorDePedido::crear([$this->clave(['precio_venta' => 2000])], $this->datosCliente() + ['atribucion' => ['fbclid' => 'IwAR0zz']]);
        ConfirmadorDePago::confirmar($sinNota);
        $sinNota->forceFill(['pago_confirmado_en' => '2026-12-06 12:00:00'])->save();

        $this->actingAs($admin)->patch(route('admin.meta-ads.ajustes'), ['presupuesto' => 3150, 'desde' => '2026-12-04', 'hasta' => '2026-12-24'])->assertSessionHasNoErrors();

        $d = TableroMeta::periodo('2026-12-04', '2026-12-24')->datos();

        $this->assertSame(400.0, $d['meta']['gasto']);
        $this->assertSame(5, $d['meta']['compras']); // lo que Meta se atribuye, aparte
        $this->assertSame([4, 3], [$d['conciliado']['ventas'], $d['conciliado']['notas']]);
        $this->assertSame(3500 + 1100 + 6500 + 2000.0, $d['conciliado']['facturado']);
        $this->assertSame([2300.0, 30.0, 30.0], [$d['conciliado']['ganancia_neta'], $d['conciliado']['comisiones'], $d['conciliado']['envios']]);
        $this->assertSame(100.0, $d['conciliado']['costo_por_venta']);
        $this->assertSame(round(13100 / 400, 2), $d['conciliado']['roas']);
        $this->assertSame(2300 - 30 - 30 - 400.0, $d['conciliado']['utilidad']);
        $this->assertSame(['total' => 3150.0, 'gastado' => 400.0, 'restante' => 2750.0], $d['presupuesto']);
        $this->assertSame([1, 2000.0], [$d['avisos']['pedidos_sin_nota'], $d['avisos']['facturado_sin_nota']]);

        $anuncios = collect($d['por_anuncio'])->keyBy('anuncio');
        $this->assertSame([2, 10.0, 150.0], [$anuncios['AB-WA-01']['ventas'], $anuncios['AB-WA-01']['costo_por_conversacion'], $anuncios['AB-WA-01']['costo_por_venta']]);
        $this->assertSame(1, $anuncios['AB-WEB-02']['ventas']); // el pedido enlazado no suma una segunda venta
        $this->assertSame(['Cochabamba', 'Sucre'], collect($d['por_ciudad'])->pluck('clave')->intersect(['Cochabamba', 'Sucre'])->sort()->values()->all());

        // Exportación por anuncio
        $csv = $this->actingAs($admin)->get(route('admin.meta-ads.exportar', ['desde' => '2026-12-04', 'hasta' => '2026-12-24', 'tipo' => 'anuncio']))->assertOk()->streamedContent();
        $this->assertStringContainsString('anuncio,campana,gasto', $csv);
        $this->assertStringContainsString('AB-WA-01', $csv);
    }
}
