<?php

namespace App\Services;

use App\Models\HomeSection;
use App\Services\Concerns\ProcesaImagenes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Las fotos de la MacBook de la portada grande, una por categoría. Se cargan en Tienda online → Portada → «Portada
 * grande» y la tienda usa la misma foto en la ventana de la MacBook, en el ícono del Dock, en el fondo desenfocado y en
 * el cuadrito del destacado. Sin foto cargada, va la que trae la tienda (public/images/hero-mac-1).
 *
 * Se guardan en la sección (settings.pantallas): el original y dos variantes en WebP, con nombre nuevo cada vez, así
 * Cloudflare nunca sirve la anterior. Al reemplazarla o quitarla se borran los archivos de la anterior.
 */
class ImagenPortadaService
{
    use ProcesaImagenes;

    /** Las categorías de la portada grande (las mismas claves que HeroMac.jsx). */
    public const CLAVES = ['iphone' => 'iPhone', 'mac' => 'Mac', 'apple' => 'Más Apple', 'myskin' => 'MYSKIN'];

    /**
     * La ventana de la MacBook es 3:2; la chica sirve para el Dock, el fondo, el destacado y los celulares. La ventana
     * mide hasta unos 600 px en pantalla: 2000 la cubre en las pantallas más densas. Si cambian, `portada:rehacer-fotos`.
     */
    public const VARIANTES = [
        'grande' => ['w' => 2000, 'h' => 1334, 'q' => 90],
        'chica'  => ['w' => 1024, 'h' => 683, 'q' => 85],
    ];

    public const MAX_KB = 10240;
    /** Más angosta se ve borrosa en la pantalla de la MacBook. */
    public const MIN_ANCHO = 1200;

    public function guardar(HomeSection $hero, string $clave, UploadedFile $archivo): void
    {
        $mime = (string) $archivo->getMimeType();
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new \InvalidArgumentException('La foto debe ser JPG, PNG o WebP.');
        }

        $prefijo = "portada/hero/{$clave}";
        $base = Str::uuid()->toString();
        $original = $archivo->storeAs("{$prefijo}/original", "{$base}.{$archivo->extension()}", 'public');
        $variantes = $this->variantes($archivo, $mime, $prefijo, $base, self::VARIANTES);

        if (! isset($variantes['grande'], $variantes['chica'])) {
            Storage::disk('public')->delete(array_filter([$original, ...array_values($variantes)]));
            throw new \InvalidArgumentException('No se pudo leer la foto. Prueba exportarla de nuevo como JPG.');
        }

        $anteriores = $this->rutas($hero, $clave);

        $settings = $hero->settings ?? [];
        $settings['pantallas'][$clave] = [
            'original' => $original,
            'grande'   => $variantes['grande'],
            'chica'    => $variantes['chica'],
            'nombre'   => mb_substr($archivo->getClientOriginalName(), 0, 120),
        ];
        $hero->forceFill(['settings' => $settings])->save();

        Storage::disk('public')->delete($anteriores);
    }

    /**
     * Rehace la grande y la chica de cada foto cargada desde su original guardado, con las medidas de arriba (nadie
     * tiene que volver a subir nada). El original no se toca. Devuelve cuántas rehízo.
     */
    public function regenerar(HomeSection $hero): int
    {
        $disco = Storage::disk('public');
        $settings = $hero->settings ?? [];
        $anteriores = [];
        $hechas = 0;

        foreach ($settings['pantallas'] ?? [] as $clave => $p) {
            if (empty($p['original']) || ! $disco->exists($p['original'])) {
                continue;
            }
            $variantes = $this->variantesDesdePath($disco->path($p['original']), $disco->mimeType($p['original']) ?: 'image/jpeg',
                "portada/hero/{$clave}", Str::uuid()->toString(), self::VARIANTES);
            if (! isset($variantes['grande'], $variantes['chica'])) {
                $disco->delete(array_values($variantes));

                continue;
            }
            array_push($anteriores, $p['grande'] ?? null, $p['chica'] ?? null);
            $settings['pantallas'][$clave] = ['grande' => $variantes['grande'], 'chica' => $variantes['chica']] + $p;
            $hechas++;
        }

        if ($hechas) {
            $hero->forceFill(['settings' => $settings])->save();
            $disco->delete(array_values(array_filter($anteriores)));
        }

        return $hechas;
    }

    /** Vuelve a la foto que trae la tienda. */
    public function quitar(HomeSection $hero, string $clave): void
    {
        $anteriores = $this->rutas($hero, $clave);

        $settings = $hero->settings ?? [];
        unset($settings['pantallas'][$clave]);
        if (empty($settings['pantallas'])) {
            unset($settings['pantallas']);
        }
        $hero->forceFill(['settings' => $settings])->save();

        Storage::disk('public')->delete($anteriores);
    }

    /**
     * Lo que ve la tienda: la dirección de la foto grande y la chica de cada categoría que tiene una cargada.
     * Nunca el nombre del archivo ni el original.
     */
    public static function urls(array $settings): array
    {
        return collect($settings['pantallas'] ?? [])
            ->only(array_keys(self::CLAVES))
            ->filter(fn ($p) => ! empty($p['grande']) && ! empty($p['chica']))
            ->map(fn ($p) => ['grande' => '/storage/' . $p['grande'], 'chica' => '/storage/' . $p['chica']])
            ->all();
    }

    private function rutas(HomeSection $hero, string $clave): array
    {
        $p = $hero->settings['pantallas'][$clave] ?? [];

        return array_values(array_filter([$p['original'] ?? null, $p['grande'] ?? null, $p['chica'] ?? null]));
    }
}
