<?php

namespace App\Services;

use App\Models\CatalogoImagen;
use App\Models\CatalogoPublicacion;
use App\Models\ModeloReferencia;
use App\Support\Proveedor\Colores;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * La portada oficial de una ficha y la foto de un modelo, tomadas de la biblioteca de imágenes oficiales del fabricante
 * (storage/app/portadas-oficiales: `imagenes/*.webp` con fondo transparente + `indice.json`). La biblioteca vive en el
 * volumen de storage del servidor, NO en el repositorio.
 *
 *  - Ficha: la imagen de su color exacto (modelo + color del inventario); si el color no se reconoce o no tiene imagen
 *    propia, la de la familia (todos los colores) y, si no hay, la del modelo. Entra primera y de principal, sobre
 *    blanco. Las demás fotos no se tocan ni se borran (solo se reemplaza una portada oficial anterior), y si después
 *    se elige otra principal a mano, eso manda.
 *  - Sin imagen en la biblioteca y sin fotos: se reutiliza la portada que ya tuvo ese mismo producto (mismo título).
 *  - Modelo (comparador y página del modelo): la imagen del modelo, transparente, solo si todavía no tiene foto; y la
 *    de cada color suyo, para que tocar un color cambie la foto.
 */
class PortadaOficialService
{
    public const PREFIJO = 'portada-oficial-';

    /** Cómo escribe el inventario algunos colores → nombre oficial (el primero que el modelo tenga). Solo elige la imagen. */
    private const PARECIDOS = [
        'celeste' => ['Azul cielo', 'Azul neblina', 'Azul'],
        'dorado' => ['Oro', 'Dorado claro'],
        'negro' => ['Grafito'], 'black' => ['Grafito'],
        'rose gold' => ['Oro rosa', 'Rosa rubor'],
        'natural titanium' => ['Titanio natural'], 'white titanium' => ['Titanio blanco'], 'black titanium' => ['Titanio negro'],
        'blue titanium' => ['Titanio azul'], 'desert titanium' => ['Titanio color desierto'],
    ];

    private string $carpeta;

    private ?array $indice = null;

    public function __construct(
        private ImagenProductoService $imagenes,
        private FotoModeloService $fotos,
        ?string $carpeta = null,
    ) {
        $this->carpeta = rtrim($carpeta ?? storage_path('app/portadas-oficiales'), '/');
    }

    /**
     * La imagen de la biblioteca que le toca a la ficha y por qué: la suya (por slug), la de su color, la de la familia
     * o la del modelo.
     *
     * @return array{0: string, 1: string}|null [archivo, motivo]
     */
    public function archivoPara(CatalogoPublicacion $pub): ?array
    {
        $indice = $this->indice();
        if ($archivo = $indice['fichas'][$pub->slug] ?? null) {
            return [$archivo, 'ficha'];
        }

        $modelo = $pub->modeloReferencia;
        $m = $modelo ? ($indice['modelos'][$modelo->slug] ?? null) : null;
        if (! $m) {
            return null;
        }

        $oficial = $this->colorOficial($modelo, $pub->inventario()?->color ?? null);
        if ($oficial && ($archivo = $m['colores'][Str::slug($oficial)] ?? null)) {
            return [$archivo, 'color ' . $oficial];
        }
        if ($archivo = $m['familia'] ?? null) {
            return [$archivo, 'familia'];
        }

        return isset($m['modelo']) ? [$m['modelo'], 'modelo'] : null;
    }

    /**
     * Deja la portada oficial primera y de principal (o reutiliza la que ya tuvo el producto). Las fotos propias no se tocan.
     *
     * @return array{0: string, 1: string}|null ['oficial'|'reutilizada'|'ya', detalle]; null si no hay qué poner
     */
    public function ponerEnFicha(CatalogoPublicacion $pub, bool $simular = false): ?array
    {
        $imagenes = $pub->imagenes()->get();

        if ([$archivo, $motivo] = $this->archivoPara($pub) ?? [null, null]) {
            $nombre = self::PREFIJO . $archivo;
            if ($imagenes->contains('nombre_original', $nombre)) {
                return ['ya', $motivo];
            }
            $ruta = "{$this->carpeta}/imagenes/{$archivo}";
            if ($archivo && is_file($ruta)) {
                if (! $simular) {
                    $nueva = $this->subirSobreBlanco($pub, $ruta, $nombre);
                    // Una sola portada oficial por ficha: la anterior (otro color, o una versión de menor calidad) se reemplaza
                    $imagenes->filter(fn ($i) => str_starts_with((string) $i->nombre_original, self::PREFIJO))
                        ->each(fn ($vieja) => $this->imagenes->eliminar($vieja));
                    $this->primera($pub, $nueva);
                }

                return ['oficial', $motivo];
            }
        }

        // Sin imagen oficial: si la ficha no tiene fotos, vuelve la portada que ya tuvo ese mismo producto
        $anterior = $imagenes->isEmpty() ? $this->portadaAnterior($pub) : null;
        if (! $anterior) {
            return null;
        }
        if (! $simular) {
            $disco = Storage::disk('public');
            $this->imagenes->subir(
                $pub,
                new UploadedFile($disco->path($anterior->ruta_original), $anterior->nombre_original ?: basename($anterior->ruta_original), $disco->mimeType($anterior->ruta_original) ?: null, null, true),
                $anterior->alt ?: (string) $pub->titulo,
            );
        }

        return ['reutilizada', "ficha {$anterior->publicacion_id}"];
    }

    /** La foto del modelo para el comparador y su página: solo si no tiene una. Devuelve si la puso. */
    public function ponerEnModelo(ModeloReferencia $modelo, bool $simular = false): bool
    {
        $archivo = $this->indice()['modelos'][$modelo->slug]['modelo'] ?? null;
        $ruta = "{$this->carpeta}/imagenes/{$archivo}";
        if ($modelo->tieneFoto() || ! $archivo || ! is_file($ruta)) {
            return false;
        }
        if (! $simular) {
            $this->fotos->guardar($modelo, new UploadedFile($ruta, $archivo, 'image/webp', null, true));
        }

        return true;
    }

    /**
     * La foto de cada color del modelo (en el comparador y en su página, tocar un color cambia la foto): solo los
     * colores que el modelo tiene y a los que todavía les falta. Devuelve cuántas puso.
     */
    public function ponerColoresEnModelo(ModeloReferencia $modelo, bool $simular = false): int
    {
        $tiene = $modelo->fotos_colores ?? [];
        $delModelo = array_flip(array_map(fn ($color) => Str::slug($color), $modelo->coloresOficiales()));
        $faltan = array_filter(
            array_diff_key(array_intersect_key($this->indice()['modelos'][$modelo->slug]['colores'] ?? [], $delModelo), $tiene),
            fn (string $archivo) => is_file("{$this->carpeta}/imagenes/{$archivo}"),
        );
        if ($simular || ! $faltan) {
            return count($faltan);
        }

        $nuevas = 0;
        foreach ($faltan as $color => $archivo) {
            // Una imagen que no se puede leer se saltea: la próxima pasada la vuelve a intentar
            if ($ruta = $this->fotos->guardarColor($modelo, $color, "{$this->carpeta}/imagenes/{$archivo}")) {
                $tiene[$color] = ['ruta' => $ruta, 'origen' => $archivo];
                $nuevas++;
            }
        }
        $modelo->forceFill(['fotos_colores' => $tiene])->save();

        return $nuevas;
    }

    /** El color del inventario con el nombre oficial del modelo; null si no se reconoce (no se inventa un color). */
    private function colorOficial(ModeloReferencia $modelo, ?string $color): ?string
    {
        $color = trim((string) $color);
        $oficiales = $modelo->coloresOficiales();
        if ($color === '' || ! $oficiales) {
            return null;
        }
        if ($oficial = Colores::oficial($color, $oficiales) ?? $modelo->colorDelEquipo($color)) {
            return $oficial;
        }
        foreach (self::PARECIDOS[mb_strtolower(Str::ascii($color))] ?? [] as $candidato) {
            if (in_array($candidato, $oficiales, true)) {
                return $candidato;
            }
        }

        return null;
    }

    /** La portada de la última ficha del mismo producto (mismo tipo, modelo y título) cuyo archivo siga en el disco. */
    private function portadaAnterior(CatalogoPublicacion $pub): ?CatalogoImagen
    {
        $fichas = CatalogoPublicacion::with('imagenes')
            ->where('id', '!=', $pub->id)
            ->where('producto_tipo', $pub->producto_tipo)
            ->where('modelo_referencia_id', $pub->modelo_referencia_id)
            ->whereRaw('lower(titulo) = ?', [mb_strtolower((string) $pub->titulo)])
            ->has('imagenes')
            ->latest('id')->limit(5)->get();

        foreach ($fichas as $ficha) {
            $imagen = $ficha->imagenPrincipal();
            if ($imagen?->ruta_original && Storage::disk('public')->exists($imagen->ruta_original)) {
                return $imagen;
            }
        }

        return null;
    }

    /** La imagen de la biblioteca (transparente) aplanada sobre blanco: así se ve igual en la tienda, en WhatsApp y en Meta. */
    private function subirSobreBlanco(CatalogoPublicacion $pub, string $ruta, string $nombre): CatalogoImagen
    {
        $src = @imagecreatefromwebp($ruta);
        if (! $src) {
            throw new \RuntimeException("No se pudo leer la imagen oficial {$ruta}");
        }
        $dst = imagecreatetruecolor(imagesx($src), imagesy($src));
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopy($dst, $src, 0, 0, 0, 0, imagesx($src), imagesy($src));

        $tmp = tempnam(sys_get_temp_dir(), 'portada_');
        try {
            imagewebp($dst, $tmp, IMG_WEBP_LOSSLESS);

            return $this->imagenes->subir($pub, new UploadedFile($tmp, $nombre, 'image/webp', null, true), trim($pub->titulo . ' (imagen referencial)'));
        } finally {
            @unlink($tmp);
        }
    }

    /** La imagen nueva pasa al primer lugar y queda de principal; las demás conservan su orden entre sí. */
    private function primera(CatalogoPublicacion $pub, CatalogoImagen $nueva): void
    {
        DB::transaction(function () use ($pub, $nueva) {
            $orden = [['id' => $nueva->id, 'orden' => 0]];
            foreach ($pub->imagenes()->where('id', '!=', $nueva->id)->reorder('orden')->orderBy('id')->pluck('id') as $i => $id) {
                $orden[] = ['id' => $id, 'orden' => $i + 1];
            }
            $this->imagenes->reordenar($pub, $orden);
            $this->imagenes->marcarPrincipal($nueva);
        });
    }

    private function indice(): array
    {
        $archivo = "{$this->carpeta}/indice.json";

        return $this->indice ??= (is_file($archivo) ? (json_decode((string) file_get_contents($archivo), true) ?: []) : []) + ['modelos' => [], 'fichas' => []];
    }
}
