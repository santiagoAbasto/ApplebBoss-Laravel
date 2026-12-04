<?php

namespace Tests\Feature;

use App\Models\CatalogoPublicacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** catalogo:cargar-fotos-fichas: sube por slug, no repite, no pisa fotos del panel y en producción pide el OK. */
class CargarFotosDeFichasTest extends TestCase
{
    use RefreshDatabase;

    private string $carpeta;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->carpeta = sys_get_temp_dir() . '/fichas-' . uniqid();
        File::makeDirectory($this->carpeta);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);
        parent::tearDown();
    }

    private function foto(string $nombre): void
    {
        $imagen = UploadedFile::fake()->image('x.png', 40, 40); // el archivo temporal vive mientras viva el objeto
        copy($imagen->getRealPath(), "{$this->carpeta}/{$nombre}");
    }

    private function ficha(string $slug): CatalogoPublicacion
    {
        return CatalogoPublicacion::create(['producto_tipo' => 'celular', 'producto_id' => random_int(1, 99999), 'storefront' => 'APPLE_BOSS',
            'publicado' => true, 'titulo' => 'iPhone 15 Pro 256 GB', 'slug' => $slug, 'resumen' => 'Ficha de prueba.', 'condicion' => 'Seminuevo', 'categoria' => 'celulares']);
    }

    public function test_sube_por_slug_una_sola_vez_y_respeta_las_fotos_del_panel(): void
    {
        $sinFoto = $this->ficha('iphone-15-pro-256-gb-titanio-blanco-esim');
        $otraUnidad = $this->ficha('iphone-15-pro-256-gb-titanio-blanco-esim-zlxf');
        $conPanel = $this->ficha('iphone-13-128-gb-azul-esim');
        $conPanel->imagenes()->create(['nombre_original' => 'IMG_2041.jpg', 'ruta_original' => 'catalogo/real.jpg', 'orden' => 0, 'es_principal' => true]);

        $this->foto('iphone-15-pro-256-gb-titanio-blanco-esim.png');
        $this->foto('iphone-15-pro-256-gb-titanio-blanco-esim-2.png');
        $this->foto('iphone-15-pro-256-gb-titanio-blanco-esim-zlxf.png');
        $this->foto('iphone-13-128-gb-azul-esim.png');
        $this->foto('ficha-que-no-existe.png');
        $this->foto('_vista-previa.png');

        $this->artisan('catalogo:cargar-fotos-fichas', ['carpeta' => $this->carpeta, '--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, $sinFoto->imagenes()->count(), 'el simulado no sube nada');

        $this->artisan('catalogo:cargar-fotos-fichas', ['carpeta' => $this->carpeta])
            ->expectsOutputToContain('Subidas: 3')
            ->expectsOutputToContain('no se tocaron: iphone-13-128-gb-azul-esim')
            ->expectsOutputToContain('Sin ficha con ese slug: ficha-que-no-existe.png')
            ->assertSuccessful();

        $this->assertSame(['iphone-15-pro-256-gb-titanio-blanco-esim.png', 'iphone-15-pro-256-gb-titanio-blanco-esim-2.png'], $sinFoto->imagenes()->pluck('nombre_original')->all());
        $this->assertTrue((bool) $sinFoto->imagenes()->first()->es_principal);
        $this->assertSame(1, $otraUnidad->imagenes()->count());
        $this->assertSame(['IMG_2041.jpg'], $conPanel->imagenes()->pluck('nombre_original')->all());

        // Segunda vez: nada nuevo
        $this->artisan('catalogo:cargar-fotos-fichas', ['carpeta' => $this->carpeta])->expectsOutputToContain('Subidas: 0 · ya estaban: 3')->assertSuccessful();
        $this->assertSame(2, $sinFoto->imagenes()->count());

        // Llegan las fotos reales: con --reemplazar sale la oficial que ya no está en la carpeta
        unlink("{$this->carpeta}/iphone-15-pro-256-gb-titanio-blanco-esim.png");
        $this->artisan('catalogo:cargar-fotos-fichas', ['carpeta' => $this->carpeta, '--reemplazar' => true])->expectsOutputToContain('quitadas: 1')->assertSuccessful();
        $this->assertSame(['iphone-15-pro-256-gb-titanio-blanco-esim-2.png'], $sinFoto->imagenes()->pluck('nombre_original')->all());
    }

    public function test_la_portada_oficial_no_cuenta_como_foto_del_panel_ni_se_quita(): void
    {
        $ficha = $this->ficha('iphone-16-128-gb-negro');
        $ficha->imagenes()->create(['nombre_original' => 'portada-oficial-iphone-16-finish-select-202409-black.webp', 'ruta_original' => 'catalogo/oficial.webp', 'orden' => 0, 'es_principal' => true]);
        $this->foto('iphone-16-128-gb-negro.png');

        $this->artisan('catalogo:cargar-fotos-fichas', ['carpeta' => $this->carpeta, '--reemplazar' => true])
            ->expectsOutputToContain('Subidas: 1 · ya estaban: 0 · quitadas: 0')->assertSuccessful();

        $this->assertSame(['portada-oficial-iphone-16-finish-select-202409-black.webp', 'iphone-16-128-gb-negro.png'], $ficha->imagenes()->pluck('nombre_original')->all());
        $this->assertTrue((bool) $ficha->imagenes()->first()->es_principal, 'la portada oficial sigue de principal');
    }

    public function test_en_produccion_sin_confirmar_no_sube_nada(): void
    {
        $ficha = $this->ficha('macbook-air-15-m4-256-gb-plata');
        $this->foto('macbook-air-15-m4-256-gb-plata.png');
        $this->app['env'] = 'production';

        $this->artisan('catalogo:cargar-fotos-fichas', ['carpeta' => $this->carpeta])
            ->expectsConfirmation('Esto sube fotos a la tienda en PRODUCCIÓN. ¿Tienes el OK del dueño?', 'no')
            ->assertFailed();
        $this->assertSame(0, $ficha->imagenes()->count());
    }
}
