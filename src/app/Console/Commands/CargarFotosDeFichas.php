<?php

namespace App\Console\Commands;

use App\Models\CatalogoPublicacion;
use App\Services\ImagenProductoService;
use App\Services\PortadaOficialService;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;

/**
 * Sube las fotos de una carpeta a las fichas web por su slug: `<slug>.webp` (o .jpg/.png) y, si hay varias,
 * `<slug>-1.jpg`, `<slug>-2.jpg`… (anuncios-meta/imagenes-fichas/LEEME.md). Lo que empieza con «_» no se sube.
 *
 * Idempotente: una foto que la ficha ya tiene (mismo nombre de archivo) no se vuelve a subir. Una ficha con fotos
 * cargadas en el panel (otro nombre) no se toca: esas mandan. --reemplazar quita de la ficha las fotos de esta
 * carpeta que ya no están en ella (p. ej. la oficial, cuando llegan las reales del equipo).
 * En producción pide confirmación (sin ella, o con --no-interaction, no sube nada).
 */
class CargarFotosDeFichas extends Command
{
    protected $signature = 'catalogo:cargar-fotos-fichas {carpeta : Carpeta con las fotos nombradas por slug}
        {--dry-run : Solo muestra qué haría}
        {--reemplazar : Quita las fotos de la carpeta que la ficha tenga y ya no estén}';

    protected $description = 'Sube a cada ficha web las fotos de una carpeta nombradas con su slug (idempotente)';

    private const EXTENSIONES = ['jpg', 'jpeg', 'png', 'webp'];

    public function handle(ImagenProductoService $servicio): int
    {
        $carpeta = rtrim((string) $this->argument('carpeta'), '/');
        if (! is_dir($carpeta)) {
            $this->error("No existe la carpeta {$carpeta}");

            return self::FAILURE;
        }

        $simulado = (bool) $this->option('dry-run');
        if (app()->isProduction() && ! $simulado
            && ! $this->confirm('Esto sube fotos a la tienda en PRODUCCIÓN. ¿Tienes el OK del dueño?', false)) {
            $this->warn('No se subió nada.');

            return self::FAILURE;
        }

        // slug => [archivos], buscando primero el slug exacto y después «<slug>-N»
        $porFicha = [];
        $sinFicha = [];
        $archivos = collect(scandir($carpeta))
            ->filter(fn ($f) => ! str_starts_with($f, '_') && ! str_starts_with($f, '.') && is_file("{$carpeta}/{$f}")
                && in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), self::EXTENSIONES, true))
            ->sortBy(fn ($f) => pathinfo($f, PATHINFO_FILENAME), SORT_NATURAL)->values(); // «<slug>» antes que «<slug>-1»: la primera queda de principal

        foreach ($archivos as $archivo) {
            $nombre = pathinfo($archivo, PATHINFO_FILENAME);
            $slug = CatalogoPublicacion::where('slug', $nombre)->exists() ? $nombre
                : (preg_match('/^(.+)-\d+$/', $nombre, $m) && CatalogoPublicacion::where('slug', $m[1])->exists() ? $m[1] : null);
            $slug === null ? $sinFicha[] = $archivo : $porFicha[$slug][] = $archivo;
        }

        $subidas = $yaEstaban = $quitadas = 0;
        $delPanel = [];
        foreach ($porFicha as $slug => $lista) {
            $pub = CatalogoPublicacion::with('imagenes')->where('slug', $slug)->first();
            $deLaCarpeta = fn ($img) => preg_match('/^' . preg_quote($slug, '/') . '(-\d+)?\.(' . implode('|', self::EXTENSIONES) . ')$/i', (string) $img->nombre_original);

            // La portada oficial (PortadaOficialService) no es una foto del panel: no frena la carga ni se quita
            $oficial = fn ($img) => str_starts_with((string) $img->nombre_original, PortadaOficialService::PREFIJO);

            if ($pub->imagenes->contains(fn ($img) => ! $deLaCarpeta($img) && ! $oficial($img))) {
                $delPanel[] = $slug; // ya tiene fotos subidas en el panel: no se mezclan

                continue;
            }

            if ($this->option('reemplazar')) {
                foreach ($pub->imagenes->filter(fn ($img) => ! in_array($img->nombre_original, $lista, true) && ! $oficial($img)) as $vieja) {
                    $this->line("  quitar  {$slug}: {$vieja->nombre_original}");
                    $simulado || $servicio->eliminar($vieja);
                    $quitadas++;
                }
            }

            foreach ($lista as $archivo) {
                if ($pub->imagenes->contains('nombre_original', $archivo)) {
                    $yaEstaban++;

                    continue;
                }
                $this->line("  subir   {$slug}: {$archivo}");
                if (! $simulado) {
                    $ruta = "{$carpeta}/{$archivo}";
                    $servicio->subir($pub, new UploadedFile($ruta, $archivo, mime_content_type($ruta) ?: null, null, true), trim($pub->titulo . ' (imagen referencial)'));
                }
                $subidas++;
            }
        }

        $this->newLine();
        $this->info(($simulado ? '[simulado] ' : '') . "Subidas: {$subidas} · ya estaban: {$yaEstaban} · quitadas: {$quitadas}");
        if ($delPanel) {
            $this->warn('Con fotos del panel, no se tocaron: ' . implode(', ', $delPanel));
        }
        if ($sinFicha) {
            $this->warn('Sin ficha con ese slug: ' . implode(', ', $sinFicha));
        }

        return self::SUCCESS;
    }
}
