<?php

namespace App\Console\Commands;

use App\Models\CatalogoPublicacion;
use App\Models\ModeloReferencia;
use App\Services\PortadaOficialService;
use Illuminate\Console\Command;

/**
 * Pone en cada ficha web su portada oficial (la imagen del fabricante de su modelo y color, primera y de principal) y
 * en cada modelo sin foto la suya, más la de cada color (comparador y página del modelo). Las fotos propias de cada
 * ficha no se tocan.
 *
 * Idempotente: una ficha que ya tiene su portada oficial queda igual. Las fichas nuevas no necesitan este comando:
 * nacen con su portada (CatalogoPublicacion::booted). En producción pide confirmación (sin ella no cambia nada).
 */
class PortadasOficiales extends Command
{
    protected $signature = 'catalogo:portadas-oficiales {--dry-run : Solo muestra qué haría}';

    protected $description = 'Pone la portada oficial (modelo + color) en cada ficha y la foto de cada modelo sin foto (idempotente)';

    public function handle(PortadaOficialService $servicio): int
    {
        $simulado = (bool) $this->option('dry-run');
        if (app()->isProduction() && ! $simulado
            && ! $this->confirm('Esto cambia la portada de las fichas de la tienda en PRODUCCIÓN. ¿Tienes el OK del dueño?', false)) {
            $this->warn('No se cambió nada.');

            return self::FAILURE;
        }

        $cuenta = ['oficial' => 0, 'reutilizada' => 0, 'ya' => 0, 'sin portada' => 0, 'error' => 0];
        foreach (CatalogoPublicacion::with('modeloReferencia')->orderBy('id')->get() as $pub) {
            try {
                [$que, $detalle] = $servicio->ponerEnFicha($pub, $simulado) ?? ['sin portada', 'no hay imagen oficial ni portada anterior'];
            } catch (\Throwable $e) {
                [$que, $detalle] = ['error', $e->getMessage()];
            }
            $cuenta[$que]++;
            if ($que !== 'ya') {
                $this->line(sprintf('  %-12s %s  (%s)', $que, $pub->slug, $detalle));
            }
        }

        $modelos = $colores = 0;
        foreach (ModeloReferencia::orderBy('id')->get() as $modelo) {
            try {
                $modelos += (int) $servicio->ponerEnModelo($modelo, $simulado);
                $colores += $servicio->ponerColoresEnModelo($modelo, $simulado);
            } catch (\Throwable $e) {
                $cuenta['error']++;
                $this->line(sprintf('  %-12s modelo %s  (%s)', 'error', $modelo->slug, $e->getMessage()));
            }
        }

        $this->newLine();
        $this->info(($simulado ? '[simulado] ' : '') . "Fichas — oficial: {$cuenta['oficial']} · reutilizada: {$cuenta['reutilizada']} · ya la tenían: {$cuenta['ya']} · sin portada: {$cuenta['sin portada']} · errores: {$cuenta['error']}");
        $this->info(($simulado ? '[simulado] ' : '') . "Modelos con foto nueva: {$modelos}");
        $this->info(($simulado ? '[simulado] ' : '') . "Fotos por color nuevas: {$colores}");

        return $cuenta['error'] ? self::FAILURE : self::SUCCESS;
    }
}
