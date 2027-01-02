<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConfiguracionTienda;
use App\Support\Aniversario;
use App\Support\AnoNuevo;
use App\Support\Temporada;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tienda online → Temas de temporada: cada tema de la tienda (Aniversario, Año Nuevo, Navidad y los que vengan) con
 * su propio interruptor y sus fechas. Son independientes: prender o apagar uno no toca a los otros.
 *
 * Si dos caen a la vez, la tienda se viste de uno solo, por prioridad: Aniversario, Año Nuevo, Navidad. Eso lo deciden
 * App\Support\Aniversario, AnoNuevo y Temporada; acá solo se guardan el modo y las fechas de cada uno. Los ajustes
 * finos siguen en la pantalla de cada tema (Navidad: piezas e intensidad; Aniversario: precios).
 */
class TemasController extends Controller
{
    /** En orden de prioridad. Claves de ConfiguracionTienda: modo, inicio y fin. */
    private const TEMAS = [
        'aniversario' => ['aniversario_modo', 'aniversario_inicio', 'aniversario_fin'],
        'ano-nuevo'   => ['anonuevo_modo', 'anonuevo_inicio', 'anonuevo_fin'],
        'navidad'     => ['navidad_modo', 'navidad_inicio', 'navidad_fin'],
    ];

    public function index(Request $request): Response
    {
        $aniversario = Aniversario::ajustes();
        $anoNuevo = AnoNuevo::ajustes();
        $navidad = Temporada::ajustes();

        $activos = [
            'aniversario' => Aniversario::fase($aniversario) !== null,
            'ano-nuevo'   => AnoNuevo::activa($anoNuevo),
            'navidad'     => Temporada::activa($navidad),
        ];
        $ajustes = ['aniversario' => $aniversario, 'ano-nuevo' => $anoNuevo, 'navidad' => $navidad];

        $temas = [];
        $tapa = null; // el primer tema activo (el de más prioridad) es el que se ve en la tienda
        foreach (self::TEMAS as $clave => [$modo, $inicio, $fin]) {
            $temas[] = [
                'clave'    => $clave,
                'modo'     => $ajustes[$clave][$modo],
                'inicio'   => $ajustes[$clave][$inicio] ?: null,
                'fin'      => $ajustes[$clave][$fin] ?: null,
                'activo'   => $activos[$clave],
                'tapadoPor' => $activos[$clave] ? $tapa : null,
                // El aniversario mueve precios: solo un administrador lo prende o lo apaga
                'editable' => $clave !== 'aniversario' || $request->user()?->rol === 'admin',
            ];
            if ($activos[$clave] && $tapa === null) {
                $tapa = $clave;
            }
        }

        return Inertia::render('Admin/Configuracion/Temas', [
            'temas' => $temas,
            'zona'  => Temporada::ZONA,
            'ahora' => now(Temporada::ZONA)->format(Temporada::FORMATO),
        ]);
    }

    public function actualizar(Request $request, string $tema): RedirectResponse
    {
        abort_unless(isset(self::TEMAS[$tema]), 404);
        abort_if($tema === 'aniversario' && $request->user()?->rol !== 'admin', 403, 'Solo un administrador prende o apaga el aniversario: cambia precios.');

        $encendido = $request->boolean('encendido');
        // Navidad puede quedar prendida sin fechas (modo manual); Año Nuevo y Aniversario van siempre entre dos fechas
        $fecha = ['nullable', 'date_format:' . Temporada::FORMATO, Rule::requiredIf($encendido && $tema !== 'navidad')];
        $data = $request->validate([
            'encendido' => ['required', 'boolean'],
            'inicio'    => $fecha,
            'fin'       => [...$fecha, function (string $a, mixed $valor, \Closure $falla) use ($request) {
                $inicio = Temporada::instante($request->input('inicio'));
                $fin = Temporada::instante($valor);
                if ($inicio && $fin && $fin->lessThanOrEqualTo($inicio)) {
                    $falla('El fin tiene que ser después del inicio.');
                }
            }],
        ], [
            'inicio.required' => 'Pon desde cuándo se ve.',
            'fin.required'    => 'Pon hasta cuándo se ve.',
        ]);

        [$claveModo, $claveInicio, $claveFin] = self::TEMAS[$tema];
        $conFechas = filled($data['inicio'] ?? null) && filled($data['fin'] ?? null);
        $modo = ! $encendido ? 'apagado' : (($tema === 'navidad' && ! $conFechas) ? 'manual' : 'programado');

        ConfiguracionTienda::set($claveModo, $modo);
        // Apagar no borra las fechas: al volver a prender quedan listas
        if ($encendido || $conFechas) {
            ConfiguracionTienda::set($claveInicio, (string) ($data['inicio'] ?? ''));
            ConfiguracionTienda::set($claveFin, (string) ($data['fin'] ?? ''));
        }
        ConfiguracionTienda::clearAllCache();

        Log::info('Temas de temporada: cambio', ['usuario' => $request->user()?->id, 'tema' => $tema, 'modo' => $modo, 'inicio' => $data['inicio'] ?? null, 'fin' => $data['fin'] ?? null]);

        return back()->with('success', $encendido ? 'Tema guardado.' : 'Tema apagado. La tienda ya no lo muestra.');
    }
}
