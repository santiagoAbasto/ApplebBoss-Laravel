<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConfiguracionTienda;
use App\Support\Aniversario;
use App\Support\Temporada;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tienda online → Aniversario: programa, cambia y apaga la promo de aniversario (precios y tema de globos de la tienda).
 *
 * Si la promo se ve y qué precios cambia lo decide `App\Support\Aniversario`; acá solo se guardan y validan sus ajustes.
 */
class AniversarioController extends Controller
{
    public function edit(): Response
    {
        $ajustes = Aniversario::ajustes();

        return Inertia::render('Admin/Configuracion/Aniversario', [
            'ajustes' => $ajustes,
            'fase'    => Aniversario::fase($ajustes),
            'zona'    => Temporada::ZONA,
            'ahora'   => now(Temporada::ZONA)->format(Temporada::FORMATO),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $ajustes = $this->validar($request);
        $antes = Aniversario::ajustes();

        foreach ($ajustes as $clave => $valor) {
            ConfiguracionTienda::set($clave, (string) $valor);
        }
        ConfiguracionTienda::clearAllCache();

        Log::info('Aniversario: ajustes guardados', ['usuario' => $request->user()?->id, 'antes' => $antes, 'ahora' => $ajustes]);

        return back()->with('success', 'Aniversario guardado.');
    }

    /** El botón de apagado: los precios y la tienda vuelven a lo de siempre sin perder las fechas. */
    public function apagar(Request $request): RedirectResponse
    {
        ConfiguracionTienda::set('aniversario_modo', 'apagado');
        ConfiguracionTienda::clearAllCache();

        Log::info('Aniversario: apagado', ['usuario' => $request->user()?->id]);

        return back()->with('success', 'Aniversario apagado. Los precios y la tienda volvieron a lo de siempre.');
    }

    private function validar(Request $request): array
    {
        $programado = $request->input('aniversario_modo') === 'programado';
        $fecha = ['nullable', 'date_format:' . Temporada::FORMATO, Rule::requiredIf($programado)];

        $data = $request->validate([
            'aniversario_modo'              => ['required', Rule::in(['apagado', 'programado'])],
            'aniversario_anuncio'           => ['nullable', 'date_format:' . Temporada::FORMATO, function (string $a, mixed $valor, \Closure $falla) use ($request) {
                $anuncio = Temporada::instante($valor);
                $inicio = Temporada::instante($request->input('aniversario_inicio'));
                if ($anuncio && $inicio && $anuncio->greaterThan($inicio)) {
                    $falla('El anuncio tiene que ser antes del inicio (o a la misma hora).');
                }
            }],
            'aniversario_inicio'            => $fecha,
            'aniversario_fin'               => [...$fecha, function (string $a, mixed $valor, \Closure $falla) use ($request) {
                $inicio = Temporada::instante($request->input('aniversario_inicio'));
                $fin = Temporada::instante($valor);
                if ($inicio && $fin && $fin->lessThanOrEqualTo($inicio)) {
                    $falla('El fin tiene que ser posterior al inicio.');
                }
            }],
            'aniversario_margen_usd'        => ['required', 'numeric', 'min:0', 'max:1000'],
            'aniversario_rebaja_propios_bs' => ['required', 'numeric', 'min:0', 'max:10000'],
        ], [
            'aniversario_inicio.required' => 'Para programar el aniversario hace falta la fecha y hora de inicio.',
            'aniversario_fin.required'    => 'Para programar el aniversario hace falta la fecha y hora de fin.',
        ]);

        // Sin anuncio, la cuenta regresiva previa no se muestra: el anuncio arranca con el inicio
        $data['aniversario_anuncio'] = ($data['aniversario_anuncio'] ?? null) ?: ($data['aniversario_inicio'] ?? '');
        $data['aniversario_inicio'] ??= '';
        $data['aniversario_fin'] ??= '';

        return $data;
    }
}
