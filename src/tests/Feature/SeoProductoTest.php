<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Support\Seo\SeoProducto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** El SEO profesional por producto: título y descripción a medida, y el comando que los escribe en la base. */
class SeoProductoTest extends TestCase
{
    use RefreshDatabase;

    private function publicar(array $pub = [], array $cel = []): CatalogoPublicacion
    {
        $celular = Celular::create(array_merge([
            'modelo' => 'iPhone 15', 'capacidad' => '128 GB', 'color' => 'Azul',
            'imei_1' => fake()->unique()->numerify('###############'), 'estado_imei' => 'libre',
            'procedencia' => 'EEUU', 'precio_costo' => 5000, 'precio_venta' => 6500,
            'estado' => 'disponible', 'condicion' => 'Nuevo',
        ], $cel));

        return CatalogoPublicacion::create(array_merge([
            'producto_tipo' => 'celular', 'producto_id' => $celular->id,
            'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => 'iPhone 15 128 GB Azul', 'slug' => 'iphone-15-128gb-azul', 'resumen' => 'Disponible.',
            'condicion' => 'Nuevo', 'categoria' => 'celulares',
            'atributos' => ['chip' => 'A16 Bionic', 'sistema_camaras' => '48 MP · gran angular'],
        ], $pub));
    }

    public function test_el_titulo_lleva_el_producto_y_la_marca_y_no_se_pasa_de_largo(): void
    {
        $t = SeoProducto::titulo($this->publicar());
        $this->assertStringContainsString('iPhone 15 128 GB Azul', $t);
        $this->assertStringContainsString('Apple Boss', $t);
        $this->assertLessThanOrEqual(60, mb_strlen($t));
    }

    public function test_un_seminuevo_lo_dice_en_el_titulo_y_la_descripcion(): void
    {
        $pub = $this->publicar(['condicion' => 'Seminuevo'], ['condicion' => 'Seminuevo']);
        $this->assertStringContainsString('seminuevo', mb_strtolower(SeoProducto::titulo($pub)));
        $this->assertStringContainsString('seminuevo', mb_strtolower(SeoProducto::descripcion($pub)));
    }

    public function test_la_descripcion_usa_las_specs_reales_y_no_lleva_precio(): void
    {
        $d = SeoProducto::descripcion($this->publicar());
        $this->assertStringContainsString('A16 Bionic', $d);
        $this->assertStringContainsString('Cochabamba', $d);
        $this->assertDoesNotMatchRegularExpression('/Bs\s*\d|\$us|bolivianos/ui', $d, 'el SEO guardado no debe llevar precio (ese cambia)');
        $this->assertLessThanOrEqual(160, mb_strlen($d));
    }

    public function test_un_nombre_largo_no_deja_el_texto_cortado_a_media_frase(): void
    {
        $pub = $this->publicar([
            'titulo' => 'iPhone 16 Pro Max 256 GB Titanio Color Desierto · eSIM', 'condicion' => 'Seminuevo',
            'atributos' => ['chip' => 'A18 Pro', 'camara_principal' => '48 MP Fusion · estabilización óptica'],
        ], ['condicion' => 'Seminuevo']);

        $d = SeoProducto::descripcion($pub);
        $this->assertLessThanOrEqual(160, mb_strlen($d));
        $this->assertStringEndsWith('meses.', $d, 'termina en una frase entera, no cortada');
        $this->assertStringContainsString('A18 Pro', $d);
        $this->assertLessThanOrEqual(65, mb_strlen(SeoProducto::titulo($pub)));
    }

    public function test_el_chip_y_las_specs_largas_no_se_parten_a_media_palabra(): void
    {
        $this->assertSame('Intel Core i5', SeoProducto::chip('Intel Core i5 de doble núcleo a 1.3 GHz (Turbo Boost hasta 3.2 GHz)'));
        $this->assertSame('S11 SiP', SeoProducto::chip('S11 SiP con procesador de doble núcleo de 64 bits'));
        $this->assertSame('A19 Pro', SeoProducto::chip('A19 Pro'));
        $this->assertSame('Hasta 20 h de audio o de películas', SeoProducto::limpio('Hasta 20 h de audio o de películas con Cancelación Activa de Ruido'));
    }

    public function test_la_descripcion_larga_no_promete_estado_ni_entrega_y_usa_lo_de_la_publicacion(): void
    {
        // Sin ficha vinculada: salen las specs de la propia publicación.
        $pub = $this->publicar([
            'titulo' => 'MacBook Pro 2020 13 Inch M1 256 GB Plata', 'condicion' => 'Seminuevo', 'producto_tipo' => 'computadora',
            'atributos' => ['chip' => 'M1', 'ram' => '8 GB', 'almacenamiento' => '256 GB'],
        ]);

        $d = \App\Support\Catalogo\GeneradorDescripcion::para($pub);
        $this->assertStringContainsString('chip M1, 8 GB de memoria y 256 GB de almacenamiento', $d);
        $this->assertStringContainsString('seminuevo, revisado por nuestros técnicos', $d);
        $this->assertDoesNotMatchRegularExpression('/excelente|inmediata|stock confirmado/ui', $d, 'el texto queda guardado: nada que cambie por unidad o por día');

        $this->artisan('catalogo:generar-descripciones')->assertSuccessful();
        $this->assertNotEmpty($pub->refresh()->descripcion, 'el comando también completa las que no tienen ficha');
    }

    public function test_el_comando_completa_lo_vacio_y_respeta_lo_escrito_a_mano(): void
    {
        $auto = $this->publicar();
        $aMano = $this->publicar(
            ['titulo' => 'iPhone 15 256 GB Negro', 'slug' => 'iphone-15-256gb-negro', 'seo_title' => 'Mi título', 'seo_description' => 'Mi descripción'],
            ['capacidad' => '256 GB', 'color' => 'Negro'],
        );

        $this->artisan('seo:generar-productos')->assertSuccessful();

        $this->assertNotEmpty($auto->refresh()->seo_title);
        $this->assertNotEmpty($auto->seo_description);
        $this->assertSame('Mi título', $aMano->refresh()->seo_title, 'no pisa el SEO escrito a mano');

        // --forzar sí lo regenera
        $this->artisan('seo:generar-productos --forzar')->assertSuccessful();
        $this->assertNotSame('Mi título', $aMano->refresh()->seo_title);
    }

    public function test_al_compartir_en_redes_sale_la_foto_del_producto_y_su_titulo_propio(): void
    {
        config(['seo.public_url' => 'https://appleboss.com.bo']);
        $pub = $this->publicar();
        $pub->imagenes()->forceCreate(['nombre_original' => 'iphone-15.jpg', 'ruta_original' => 'catalogo/iphone-15.jpg', 'ruta_card' => 'catalogo/iphone-15.jpg', 'es_principal' => true, 'orden' => 0]);

        $this->artisan('seo:generar-productos')->assertSuccessful();

        $html = $this->get('/productos/' . $pub->slug)->assertOk()->getContent();

        // La imagen del preview es la foto del propio producto (no la genérica de la empresa)
        $this->assertMatchesRegularExpression('#<meta property="og:image" content="https://appleboss\.com\.bo/storage/catalogo/iphone-15\.jpg#', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image"', $html);
        // Título y descripción propios del producto
        $this->assertStringContainsString('<meta property="og:title" content="' . e($pub->refresh()->seo_title) . '"', $html);
        // El favicon de la empresa sigue siendo el global (no cambia por producto)
        $this->assertStringContainsString('rel="icon" type="image/x-icon" href="' . asset('favicon.ico'), $html);
    }
}
