<?php

namespace Tests\Feature;

use App\Http\Controllers\ComparadorModelosController;
use App\Models\CatalogoPublicacion;
use App\Models\Celular;
use App\Models\ModeloReferencia;
use App\Services\FotoModeloService;
use App\Services\ImagenProductoService;
use App\Services\PortadaOficialService;
use App\Support\InventarioCatalogo;
use Database\Seeders\ModelosReferenciaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * La portada oficial: una ficha nueva nace con la imagen de su modelo y color; el comando la pone primera en las que
 * ya existen sin tocar sus fotos; sin imagen oficial vuelve la portada que ya tuvo el producto.
 */
class PortadaOficialTest extends TestCase
{
    use RefreshDatabase;

    private string $carpeta;

    private ModeloReferencia $modelo;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->carpeta = sys_get_temp_dir() . '/portadas-' . uniqid();
        File::makeDirectory("{$this->carpeta}/imagenes", 0755, true);
        foreach (['color.webp', 'familia.webp', 'modelo.webp'] as $archivo) {
            $this->imagenOficial($archivo);
        }
        // Cada vez que se pide el servicio lee el índice de nuevo: las pruebas lo escriben a mitad de camino
        $this->app->bind(PortadaOficialService::class, fn ($app) => new PortadaOficialService(
            $app->make(ImagenProductoService::class), $app->make(FotoModeloService::class), $this->carpeta));

        $this->seed(ModelosReferenciaSeeder::class);
        $this->modelo = ModeloReferencia::where('slug', 'iphone-15-pro')->firstOrFail();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->carpeta);
        parent::tearDown();
    }

    /** Como las de la biblioteca: el producto (un rectángulo oscuro) sobre fondo transparente. */
    private function imagenOficial(string $archivo): void
    {
        $img = imagecreatetruecolor(200, 200);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefilledrectangle($img, 0, 0, 199, 199, imagecolorallocatealpha($img, 255, 255, 255, 127));
        imagefilledrectangle($img, 70, 20, 130, 180, imagecolorallocate($img, 40, 40, 60));
        imagewebp($img, "{$this->carpeta}/imagenes/{$archivo}", IMG_WEBP_LOSSLESS);
    }

    private function indice(array $modelo = [], array $fichas = []): void
    {
        File::put("{$this->carpeta}/indice.json", json_encode(['modelos' => $modelo ? ['iphone-15-pro' => $modelo] : [], 'fichas' => $fichas]));
    }

    private function alta(string $color): CatalogoPublicacion
    {
        $equipo = Celular::create([
            'modelo' => 'iPhone 15 Pro', 'capacidad' => '256 GB', 'color' => $color,
            'imei_1' => fake()->unique()->numerify('###############'), 'estado_imei' => 'libre',
            'procedencia' => 'Proveedor', 'precio_costo' => 4000, 'precio_venta' => 6000, 'estado' => 'disponible',
        ]);

        return InventarioCatalogo::crear('celular', $equipo, 'Seminuevo', true);
    }

    private function nombres(CatalogoPublicacion $pub): array
    {
        return $pub->imagenes()->pluck('nombre_original')->all();
    }

    public function test_una_ficha_nueva_nace_con_la_portada_de_su_color_y_si_no_se_reconoce_con_la_de_la_familia(): void
    {
        $oficial = $this->modelo->coloresOficiales()[0];
        $this->indice(['modelo' => 'modelo.webp', 'familia' => 'familia.webp', 'colores' => [Str::slug($oficial) => 'color.webp']]);

        $conColor = $this->alta($oficial);
        $this->assertSame($this->modelo->id, $conColor->modelo_referencia_id);
        $this->assertSame(['portada-oficial-color.webp'], $this->nombres($conColor));

        $portada = $conColor->imagenPrincipal();
        $this->assertTrue((bool) $portada->es_principal);
        $this->assertStringContainsString('(imagen referencial)', $portada->alt);
        // Sobre blanco y en un cuadro entero: la esquina de lo que ve la tienda es blanca y opaca, no transparente
        $card = imagecreatefromwebp(Storage::disk('public')->path($portada->ruta_card));
        $this->assertSame(imagesx($card), imagesy($card));
        $esquina = imagecolorat($card, 0, 0);
        $this->assertSame(0, ($esquina >> 24) & 0x7F, 'la esquina es opaca');
        $this->assertGreaterThan(245, $esquina & 0xFF, 'la esquina es blanca');

        // Un color que el modelo no tiene no se inventa: va la imagen de la familia (todos los colores)
        $this->assertSame(['portada-oficial-familia.webp'], $this->nombres($this->alta('Fucsia')));

        // Sin imagen de familia, la del modelo; y una ficha puede tener la suya por slug
        $this->indice(['modelo' => 'modelo.webp', 'colores' => []]);
        $this->assertSame(['portada-oficial-modelo.webp'], $this->nombres($this->alta('Fucsia')));
        $this->indice(['modelo' => 'modelo.webp'], ['ficha-con-imagen-propia' => 'color.webp']);
        $propia = CatalogoPublicacion::create(['producto_tipo' => 'celular', 'producto_id' => 999999, 'storefront' => 'APPLE_BOSS', 'publicado' => true,
            'titulo' => 'Ficha sin modelo', 'slug' => 'ficha-con-imagen-propia', 'resumen' => 'Ficha de prueba.', 'condicion' => 'Nuevo', 'categoria' => 'celulares']);
        $this->assertSame(['portada-oficial-color.webp'], $this->nombres($propia));
    }

    public function test_el_comando_pone_la_portada_primera_sin_tocar_las_otras_fotos_y_no_repite(): void
    {
        // La ficha ya existía, con una portada oficial vieja y dos fotos reales (todavía sin biblioteca)
        $pub = $this->alta('Fucsia');
        $this->assertSame([], $this->nombres($pub), 'sin biblioteca no nace con portada');
        $imagenes = app(ImagenProductoService::class);
        foreach (['portada-oficial-de-ayer.png', 'real-1.png', 'real-2.png'] as $nombre) {
            $imagenes->subir($pub, UploadedFile::fake()->image($nombre, 60, 60));
        }
        $reales = $pub->imagenes()->where('nombre_original', 'like', 'real-%')->get(['id', 'ruta_original'])->toArray();

        $this->indice(['modelo' => 'modelo.webp', 'familia' => 'familia.webp', 'colores' => []]);

        $this->artisan('catalogo:portadas-oficiales', ['--dry-run' => true])->expectsOutputToContain('oficial: 1')->assertSuccessful();
        $this->assertCount(3, $this->nombres($pub), 'el simulado no cambia nada');
        $this->assertFalse($this->modelo->fresh()->tieneFoto());

        $this->artisan('catalogo:portadas-oficiales')
            ->expectsOutputToContain('oficial: 1')
            ->expectsOutputToContain('Modelos con foto nueva: 1')
            ->assertSuccessful();

        // La oficial nueva va primera y de principal; la oficial vieja se reemplaza; las reales siguen, en su orden
        $this->assertSame(['portada-oficial-familia.webp', 'real-1.png', 'real-2.png'], $this->nombres($pub));
        $this->assertSame('portada-oficial-familia.webp', $pub->fresh()->imagenPrincipal()->nombre_original);
        $this->assertSame(1, $pub->imagenes()->where('es_principal', true)->count());
        $this->assertSame($reales, $pub->imagenes()->where('nombre_original', 'like', 'real-%')->get(['id', 'ruta_original'])->toArray());
        foreach ($reales as $real) {
            Storage::disk('public')->assertExists($real['ruta_original']);
        }

        // El modelo queda con su foto (comparador y página del modelo), transparente
        $modelo = $this->modelo->fresh();
        $this->assertTrue($modelo->tieneFoto());
        $foto = imagecreatefromwebp(Storage::disk('public')->path($modelo->foto_card));
        $this->assertSame(127, (imagecolorat($foto, 0, 0) >> 24) & 0x7F, 'la foto del modelo conserva el fondo transparente');

        // Segunda vez: nada nuevo
        $this->artisan('catalogo:portadas-oficiales')
            ->expectsOutputToContain('oficial: 0 · reutilizada: 0 · ya la tenían: 1')
            ->expectsOutputToContain('Modelos con foto nueva: 0')
            ->assertSuccessful();
        $this->assertCount(3, $this->nombres($pub));
    }

    public function test_cada_color_con_imagen_oficial_queda_con_su_foto_y_el_comparador_la_recibe_por_su_nombre(): void
    {
        $color = $this->modelo->coloresOficiales()[0];
        // «fucsia» está en la biblioteca, pero el modelo no salió en ese color: no se le pone
        $this->indice(['modelo' => 'modelo.webp', 'colores' => [Str::slug($color) => 'color.webp', 'fucsia' => 'familia.webp']]);

        $this->artisan('catalogo:portadas-oficiales', ['--dry-run' => true])->expectsOutputToContain('Fotos por color nuevas: 1')->assertSuccessful();
        $this->assertNull($this->modelo->fresh()->fotos_colores, 'el simulado no cambia nada');

        $this->artisan('catalogo:portadas-oficiales')->expectsOutputToContain('Fotos por color nuevas: 1')->assertSuccessful();
        $modelo = $this->modelo->fresh();
        $rutas = $modelo->fotos_colores;
        $this->assertSame([Str::slug($color)], array_keys($rutas));
        // Transparente y del tamaño de la foto del modelo: al tocar el color la foto cambia sin saltar
        $ruta = $rutas[Str::slug($color)]['ruta'];
        $foto = imagecreatefromwebp(Storage::disk('public')->path($ruta));
        $this->assertSame(127, (imagecolorat($foto, 0, 0) >> 24) & 0x7F);
        $delModelo = imagecreatefromwebp(Storage::disk('public')->path($modelo->foto_card));
        $this->assertSame([imagesx($delModelo), imagesy($delModelo)], [imagesx($foto), imagesy($foto)]);

        // El comparador y la página del modelo la reciben con el nombre del color, que es el del puntito
        $urls = ComparadorModelosController::ficha($modelo, [])['fotos_colores'];
        $this->assertSame([$color], array_keys($urls));
        $this->assertStringEndsWith($ruta, $urls[$color]);
        // La foto del modelo salió de «modelo.webp», que no es la de ningún color: al abrir no hay ninguno marcado
        $this->assertNull($modelo->colorDeLaFoto());
        // Cuando la foto del modelo es la imagen de un color, ese es el que se marca
        $modelo->forceFill(['foto_meta' => ['nombre' => 'color.webp']])->save();
        $this->assertSame($color, ComparadorModelosController::ficha($modelo, [])['color_foto']);

        // Segunda vez: nada nuevo, y quitar la foto del modelo en el panel no borra las de sus colores
        $this->artisan('catalogo:portadas-oficiales')->expectsOutputToContain('Fotos por color nuevas: 0')->assertSuccessful();
        app(FotoModeloService::class)->quitar($modelo);
        $this->assertSame($rutas, $modelo->fresh()->fotos_colores);
        Storage::disk('public')->assertExists($ruta);
        $this->assertNull($modelo->fresh()->colorDeLaFoto(), 'sin foto del modelo no hay color marcado');
    }

    public function test_sin_imagen_oficial_la_ficha_nueva_recupera_la_portada_que_ya_tuvo_el_producto(): void
    {
        $ficha = fn (string $titulo, string $slug) => CatalogoPublicacion::create(['producto_tipo' => 'producto_general', 'producto_id' => random_int(1, 99999),
            'storefront' => 'APPLE_BOSS', 'publicado' => true, 'titulo' => $titulo, 'slug' => $slug, 'resumen' => 'Ficha de prueba.', 'condicion' => 'Nuevo', 'categoria' => 'accesorios']);

        // Se vendió y salió de la web; su ficha quedó guardada con su portada
        $vendida = $ficha('Mando PS5 Negro', 'mando-ps5-negro');
        $original = app(ImagenProductoService::class)->subir($vendida, UploadedFile::fake()->image('mando.png', 60, 60), 'Mando PS5');
        $vendida->update(['publicado' => false]);

        // Llega otra unidad del mismo producto: la ficha nueva nace con esa portada (una copia propia)
        $nueva = $ficha('MANDO PS5 NEGRO', 'mando-ps5-negro-2');
        $this->assertSame(['mando.png'], $this->nombres($nueva));
        $copia = $nueva->imagenPrincipal();
        $this->assertSame('Mando PS5', $copia->alt);
        $this->assertNotSame($original->ruta_original, $copia->ruta_original);
        Storage::disk('public')->assertExists([$original->ruta_original, $copia->ruta_original, $copia->ruta_card]);

        // Otro producto no hereda nada
        $this->assertSame([], $this->nombres($ficha('Mando PS5 Blanco', 'mando-ps5-blanco')));
        $this->assertSame(['mando.png'], $this->nombres($vendida));
    }

    public function test_en_produccion_sin_confirmar_no_cambia_nada(): void
    {
        $pub = $this->alta('Fucsia');
        $this->indice(['modelo' => 'modelo.webp']);
        $this->app['env'] = 'production';

        $this->artisan('catalogo:portadas-oficiales')
            ->expectsConfirmation('Esto cambia la portada de las fichas de la tienda en PRODUCCIÓN. ¿Tienes el OK del dueño?', 'no')
            ->assertFailed();
        $this->assertSame([], $this->nombres($pub));
    }
}
