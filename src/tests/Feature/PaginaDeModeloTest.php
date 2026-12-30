<?php

namespace Tests\Feature;

use App\Models\CatalogoImagen;
use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\ModeloReferencia;
use App\Models\NavMenuItem;
use App\Models\ProductoApple;
use Database\Seeders\ModelosReferenciaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** La página permanente de cada modelo (/iphone/iphone-14-plus): ficha de la base de modelos y, del inventario, lo de hoy. */
class PaginaDeModeloTest extends TestCase
{
    use RefreshDatabase;

    private const IMEI = '356789012345671';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ModelosReferenciaSeeder::class);
        config(['seo.public_url' => 'https://appleboss.com.bo']);
    }

    private function publicar(string $slugModelo): CatalogoPublicacion
    {
        $modelo  = ModeloReferencia::where('slug', $slugModelo)->firstOrFail();
        $celular = Celular::create([
            'modelo' => mb_strtoupper($modelo->nombre), 'capacidad' => '128 GB', 'color' => 'AZUL', 'bateria' => '100',
            'imei_1' => self::IMEI, 'estado_imei' => 'registrado', 'procedencia' => 'IMPORTADORA SECRETA',
            'precio_costo' => 3111, 'precio_venta' => 4500, 'estado' => 'disponible', 'condicion' => 'Seminuevo',
        ]);

        return CatalogoPublicacion::create([
            'producto_tipo' => 'celular', 'producto_id' => $celular->id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => "{$modelo->nombre} 128 GB Azul", 'slug' => 'iphone-14-plus-128gb-azul', 'resumen' => 'Disponible.',
            'condicion' => 'Seminuevo', 'categoria' => 'celulares', 'modelo_referencia_id' => $modelo->id,
        ]);
    }

    public function test_con_stock_muestra_el_precio_desde_y_los_equipos_y_lo_dice_en_los_datos_estructurados(): void
    {
        $this->publicar('iphone-14-plus');

        $respuesta = $this->get('/iphone/iphone-14-plus')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Store/Modelo')
                ->where('modelo.titulo', 'iPhone 14 Plus en Cochabamba')
                ->where('modelo.oferta.unidades', 1)
                ->where('modelo.oferta.desde', 4500)
                ->where('modelo.specs.chip', 'A15 Bionic')
                ->has('products', 1)
                ->where('products.0.url', route('store.product', 'iphone-14-plus-128gb-azul'))
                ->where('comparar', route('store.compare.modelos', ['familia' => 'iphone', 'modelos' => 'iphone-14-plus']))
                ->has('otros'));

        $html = $respuesta->getContent();
        // Como se busca («iphone 14 plus precio bolivia»), con el precio a la vista
        $this->assertStringContainsString('<title data-inertia>iPhone 14 Plus precio en Bolivia: desde Bs 4.500</title>', $html);
        $this->assertMatchesRegularExpression('/<meta name="description" content="Precio del iPhone 14 Plus en Bolivia: desde Bs 4\.500 en Apple Boss, Cochabamba\. 1 disponible hoy/u', $html);
        $this->assertStringContainsString('- [iPhone 14 Plus](https://appleboss.com.bo/iphone/iphone-14-plus): desde Bs 4.500, 1 disponible hoy', $this->get('/llms.txt')->getContent());
        // AggregateOffer con lowPrice Y highPrice: Google marca «falta highPrice» si no está (con un solo equipo, iguales).
        $this->assertStringContainsString('"@type":"AggregateOffer","priceCurrency":"BOB","lowPrice":"4500.00","highPrice":"4500.00","offerCount":1', $html);
        $this->assertStringContainsString('"name":"iPhone 14 Plus","item":"https://appleboss.com.bo/iphone/iphone-14-plus"', $html);

        // Google corta la descripción cerca de las 160 letras: los datos técnicos entran solo si caben enteros
        preg_match('/<meta name="description" content="([^"]*)"/u', $html, $descripcion);
        $this->assertLessThanOrEqual(160, mb_strlen(html_entity_decode($descripcion[1])));
        $this->assertStringEndsWith('.', $descripcion[1]);

        // Sin JavaScript se lee la ficha y se llega al equipo publicado
        $this->assertStringContainsString('<h1>iPhone 14 Plus en Cochabamba</h1>', $html);
        $this->assertStringContainsString('<dt>Chip</dt><dd>A15 Bionic</dd>', $html);
        $this->assertStringContainsString('/productos/iphone-14-plus-128gb-azul">iPhone 14 Plus 128 GB Azul</a>', $html);

        // Nada interno sale por esta página
        foreach ([self::IMEI, '3111', 'IMPORTADORA SECRETA'] as $interno) {
            $this->assertStringNotContainsString($interno, $html);
        }
    }

    public function test_con_varios_equipos_el_rango_de_precio_va_de_menor_a_mayor(): void
    {
        $modelo = ModeloReferencia::where('slug', 'iphone-14-plus')->firstOrFail();
        foreach ([[4500, '128 GB', 'azul'], [7200, '256 GB', 'negro']] as $i => [$precio, $cap, $color]) {
            $celular = Celular::create([
                'modelo' => mb_strtoupper($modelo->nombre), 'capacidad' => $cap, 'color' => mb_strtoupper($color), 'bateria' => '100',
                'imei_1' => '35678901234567' . $i, 'estado_imei' => 'registrado', 'procedencia' => 'X',
                'precio_costo' => 3000, 'precio_venta' => $precio, 'estado' => 'disponible', 'condicion' => 'Seminuevo',
            ]);
            CatalogoPublicacion::create([
                'producto_tipo' => 'celular', 'producto_id' => $celular->id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
                'titulo' => "{$modelo->nombre} {$cap} {$color}", 'slug' => "iphone-14-plus-{$i}", 'resumen' => 'Disponible.',
                'condicion' => 'Seminuevo', 'categoria' => 'celulares', 'modelo_referencia_id' => $modelo->id,
            ]);
        }

        $html = $this->get('/iphone/iphone-14-plus')->assertOk()->getContent();
        $this->assertStringContainsString('"lowPrice":"4500.00","highPrice":"7200.00","offerCount":2', $html);
    }

    public function test_sin_stock_la_pagina_sigue_en_pie_y_no_inventa_una_oferta(): void
    {
        $html = $this->get('/iphone/iphone-16')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('modelo.oferta', null)->has('products', 0))
            ->getContent();

        $this->assertStringNotContainsString('AggregateOffer', $html);
        $this->assertStringContainsString('Hoy no tenemos iPhone 16 en stock', $html);
        $this->assertStringContainsString('ficha técnica completa y disponibilidad en Apple Boss', $html);
    }

    public function test_cada_familia_tiene_sus_paginas_y_lo_que_no_es_un_modelo_da_404(): void
    {
        $mac  = ModeloReferencia::where('tipo', 'computadora')->where('familia', 'mac')->firstOrFail();
        $ipad = ModeloReferencia::where('tipo', 'producto_apple')->where('familia', 'ipad')->firstOrFail();

        $this->get("/mac/{$mac->slug}")->assertOk();
        $this->get("/apple/{$ipad->slug}")->assertOk();

        $this->get('/iphone/no-existe')->assertNotFound();
        // Un modelo no se sirve bajo otra familia, y los de otras marcas no tienen página
        $this->get("/iphone/{$mac->slug}")->assertNotFound();
        if ($otra = ModeloReferencia::where('familia', 'otra_marca')->first()) {
            $this->get("/apple/{$otra->slug}")->assertNotFound();
        }
    }

    public function test_un_producto_que_ya_no_se_publica_redirige_301_a_la_pagina_de_su_modelo(): void
    {
        $this->publicar('iphone-14-plus')->update(['publicado' => false]);
        $this->get('/productos/iphone-14-plus-128gb-azul')->assertStatus(301)->assertRedirect('/iphone/iphone-14-plus');

        // Sin publicación (el slug cambió): por el modelo que encabeza el slug, el más largo que calce
        $this->get('/productos/iphone-14-plus-256-gb-vino')->assertStatus(301)->assertRedirect('/iphone/iphone-14-plus');
        $this->get('/productos/mando-dualshock-4-dragon-ball')->assertNotFound();
        // Sin modelo que calce: a la página de su familia, no un «no encontrada»
        $this->get('/productos/apple-watch-se-3a-generacion-40-mm')->assertStatus(301)->assertRedirect('/apple-watch');
        $this->get('/productos/google-pixel-11-pro-256-gb-rosado')->assertStatus(301)->assertRedirect('/catalogo?categoria=celulares-android');
        // «iPhone 17 Air» es un alias del iPhone Air: no se queda en el iPhone 17
        $this->get('/productos/iphone-17-air-256-gb-esim')->assertStatus(301)->assertRedirect('/iphone/iphone-air');
    }

    public function test_sin_equipos_hoy_la_imagen_es_la_portada_de_la_ultima_ficha_del_modelo(): void
    {
        $pub = $this->publicar('iphone-14-plus');
        CatalogoImagen::create([
            'publicacion_id' => $pub->id, 'nombre_original' => 'foto.jpg', 'ruta_original' => "catalogo/{$pub->id}/original/0.jpg",
            'ruta_thumb' => "catalogo/{$pub->id}/thumb/0.webp", 'ruta_card' => "catalogo/{$pub->id}/card/0.webp",
            'ruta_medium' => "catalogo/{$pub->id}/medium/0.webp", 'ruta_detail' => "catalogo/{$pub->id}/detail/0.webp",
            'orden' => 0, 'es_principal' => true,
        ]);
        $pub->update(['publicado' => false]);

        $html = $this->get('/iphone/iphone-14-plus')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<meta property="og:image" content="[^"]*catalogo/' . $pub->id . '/card/0\.webp#', $html);
    }

    public function test_ipad_apple_watch_y_airpods_tienen_su_pagina_con_lo_disponible_y_sus_modelos(): void
    {
        $modelo = ModeloReferencia::where('slug', 'ipad-a16-wifi')->firstOrFail();
        $equipo = ProductoApple::create([
            'modelo' => mb_strtoupper($modelo->nombre), 'capacidad' => '-', 'bateria' => '100', 'color' => 'BLANCO', 'procedencia' => 'X',
            'numero_serie' => 'SERIE123', 'precio_costo' => 900, 'precio_venta' => 1500, 'tiene_imei' => false,
            'estado' => 'disponible', 'condicion' => 'Nuevo',
        ]);
        CatalogoPublicacion::create([
            'producto_tipo' => 'producto_apple', 'producto_id' => $equipo->id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => $modelo->nombre, 'slug' => 'ipad-a16-wifi-blanco', 'resumen' => 'Disponible.',
            'condicion' => 'Nuevo', 'categoria' => 'productos-apple', 'modelo_referencia_id' => $modelo->id,
        ]);
        $ipads = ModeloReferencia::where('tipo', 'producto_apple')->where('familia', 'ipad')->where('activo', true)->count();

        $html = $this->get('/ipad')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Store/Hubs/Apple')
            ->where('hub.nombre', 'iPad')
            ->has('products', 1)
            ->where('products.0.url', route('store.product', 'ipad-a16-wifi-blanco'))
            ->has('fichas', $ipads))->getContent();
        $this->assertStringContainsString('<title data-inertia>Precios de iPad en Bolivia — Apple Boss Cochabamba</title>', $html);
        $this->assertStringContainsString('"name":"iPad","item":"https://appleboss.com.bo/ipad"', $html);
        // Sin JavaScript se llega a la ficha y a la página de cada modelo
        $this->assertStringContainsString('/productos/ipad-a16-wifi-blanco"', $html);
        $this->assertStringContainsString('/apple/ipad-a16-wifi"', $html);

        // Las otras dos existen aunque hoy no haya nada suyo, y no muestran lo del iPad
        $this->get('/apple-watch')->assertOk()->assertInertia(fn (Assert $page) => $page->where('hub.nombre', 'Apple Watch')->has('products', 0));
        $this->get('/airpods')->assertOk()->assertInertia(fn (Assert $page) => $page->where('hub.nombre', 'AirPods')->has('products', 0));

        // El modelo vuelve a su página y la lleva en las migas
        $delModelo = $this->get('/apple/ipad-a16-wifi')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('familia.volver', ['url' => '/ipad', 'nombre' => 'iPad']))->getContent();
        $this->assertStringContainsString('"name":"iPad","item":"https://appleboss.com.bo/ipad"', $delModelo);

        // El mapa del sitio las lista, y la búsqueda que antes enlazaba el menú lleva a la página
        $this->assertStringContainsString('<loc>https://appleboss.com.bo/apple-watch</loc>', $this->get('/sitemap.xml')->getContent());
        $this->get('/catalogo?categoria=productos-apple&q=ipad')->assertStatus(301)->assertRedirect('/ipad');
        $this->get('/catalogo?categoria=productos-apple&q=ipad&condicion=Nuevo')->assertOk();
    }

    public function test_el_pixel_no_sale_entre_los_iphone_y_su_pagina_vieja_lleva_a_android(): void
    {
        $this->get('/iphone/google-pixel-11-pro')->assertStatus(301)->assertRedirect('/catalogo?categoria=celulares-android');
        $this->get('/iphone')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('fichas', fn ($fichas) => ! collect($fichas)->contains('nombre', 'Google Pixel 11 Pro')));

        // En una base que ya lo tenía como iPhone, la migración lo saca y actualiza el menú guardado en el panel
        ModeloReferencia::where('slug', 'google-pixel-11-pro')->update(['familia' => 'iphone']);
        $enlace = NavMenuItem::create(['slot' => 'header', 'label' => 'iPad', 'url' => '/catalogo?categoria=productos-apple&q=ipad', 'active' => true, 'sort_order' => 1]);
        (require database_path('migrations/2026_12_03_230000_paginas_de_ipad_watch_y_airpods.php'))->up();

        $this->assertSame('android', ModeloReferencia::where('slug', 'google-pixel-11-pro')->value('familia'));
        $this->assertSame('/ipad', $enlace->fresh()->url);
    }

    public function test_una_ficha_que_cambia_de_enlace_deja_el_anterior_redirigiendo_a_ella(): void
    {
        $pub = $this->publicar('iphone-14-plus');
        $pub->update(['slug' => 'oferta-de-la-semana']);
        $this->get('/productos/iphone-14-plus-128gb-azul')->assertStatus(301)->assertRedirect('/productos/oferta-de-la-semana');

        // Si vuelve a su enlace de antes, ese deja de ser «anterior» (no se redirige a sí misma) y el otro pasa a serlo
        $pub->update(['slug' => 'iphone-14-plus-128gb-azul']);
        $this->get('/productos/iphone-14-plus-128gb-azul')->assertOk();
        $this->get('/productos/oferta-de-la-semana')->assertStatus(301)->assertRedirect('/productos/iphone-14-plus-128gb-azul');

        // Vendida o despublicada: su enlace anterior va a la página de su modelo, aunque no lo nombre
        $pub->update(['publicado' => false]);
        $this->get('/productos/oferta-de-la-semana')->assertStatus(301)->assertRedirect('/iphone/iphone-14-plus');
    }

    public function test_un_modelo_retirado_redirige_301_a_su_familia(): void
    {
        ModeloReferencia::where('slug', 'iphone-14-plus')->update(['activo' => false]);

        $this->get('/iphone/iphone-14-plus')->assertStatus(301)->assertRedirect('/iphone');
        $this->get('/mac/iphone-14-plus')->assertNotFound();
    }

    public function test_el_hub_de_iphone_enlaza_cada_modelo_con_stock_a_su_pagina(): void
    {
        $this->publicar('iphone-14-plus');

        $this->get('/iphone')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('modelos', [['nombre' => 'iPhone 14 Plus', 'url' => route('store.modelo', ['iphone', 'iphone-14-plus'])]]));
    }

    public function test_el_sitemap_llms_y_el_hub_enlazan_las_paginas_de_los_modelos(): void
    {
        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>https://appleboss.com.bo/iphone/iphone-14-plus</loc>', $sitemap);
        $this->assertStringContainsString('<loc>https://appleboss.com.bo/servicio-tecnico</loc>', $sitemap);

        $this->assertStringContainsString('- [iPhone 14 Plus](https://appleboss.com.bo/iphone/iphone-14-plus)', $this->get('/llms.txt')->getContent());

        $this->get('/iphone')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('fichas', ModeloReferencia::where('tipo', 'celular')->where('familia', 'iphone')->where('activo', true)->count()));
    }

    public function test_un_equipo_apartado_por_un_pedido_no_se_ofrece_y_no_se_consulta_ficha_por_ficha(): void
    {
        $modelo = ModeloReferencia::where('slug', 'iphone-14-plus')->firstOrFail();
        $celulares = [];
        foreach ([4500, 4600, 4700] as $i => $precio) {
            $celulares[] = $celular = Celular::create([
                'modelo' => mb_strtoupper($modelo->nombre), 'capacidad' => '128 GB', 'color' => 'AZUL', 'bateria' => '100',
                'imei_1' => '35678901234567' . $i, 'estado_imei' => 'registrado', 'procedencia' => 'X',
                'precio_costo' => 3000, 'precio_venta' => $precio, 'estado' => 'disponible', 'condicion' => 'Seminuevo',
            ]);
            CatalogoPublicacion::create([
                'producto_tipo' => 'celular', 'producto_id' => $celular->id, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
                'titulo' => "{$modelo->nombre} 128 GB azul {$i}", 'slug' => "iphone-14-plus-{$i}", 'resumen' => 'Disponible.',
                'condicion' => 'Seminuevo', 'categoria' => 'celulares', 'modelo_referencia_id' => $modelo->id,
            ]);
        }
        $pedido = \App\Models\Pedido::create(['codigo' => \App\Models\Pedido::nuevoCodigo(), 'token_seguimiento' => \App\Models\Pedido::nuevoToken(),
            'nombre_cliente' => 'Ana Pérez', 'email_cliente' => 'ana@example.com', 'telefono_cliente' => '70011223', 'subtotal' => 4500, 'total' => 4500,
            'estado' => \App\Models\Pedido::PENDIENTE_PAGO, 'metodo_pago' => 'binance_pay']);
        $pedido->items()->create(['tipo' => 'celular', 'producto_id' => $celulares[0]->id, 'nombre' => 'iPhone', 'precio_unitario' => 4500, 'subtotal' => 4500]);

        $consultas = 0;
        \Illuminate\Support\Facades\DB::listen(function ($e) use (&$consultas) { $consultas += (int) str_contains($e->sql, 'pedido_items'); });

        // El apartado no se cuenta entre las ofertas: quedan los otros dos, desde el más barato de ellos.
        $html = $this->get('/iphone/iphone-14-plus')->assertOk()->getContent();
        $this->assertStringContainsString('"lowPrice":"4600.00","highPrice":"4700.00","offerCount":2', $html);
        // Una consulta por carga en lote, no una por equipo: con 3 o con 300 equipos son las mismas.
        $porTresEquipos = $consultas;
        $this->assertLessThanOrEqual(4, $porTresEquipos);
    }
}
