<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConfiguracionTienda;
use App\Models\MetaEvento;
use App\Support\Meta\Conversiones;
use App\Support\Meta\FeedCatalogo;
use App\Support\Meta\ImportadorMeta;
use App\Support\Meta\TableroMeta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Marketing → Meta Ads. Solo administradores: sus rutas no pertenecen a ningún módulo de Permisos, y
 * PermisoMiddleware deja esas rutas del panel solo al rol admin (además lleva rol:admin en web.php).
 * Nada se calcula con datos inventados: lo que no está importado o cargado, se ve vacío.
 */
class MetaAdsController extends Controller
{
    public function index(Request $request): Response
    {
        $tablero = TableroMeta::periodo($request->query('desde'), $request->query('hasta'));
        $feed = new FeedCatalogo;
        $productos = count($feed->filas());

        return Inertia::render('Admin/MetaAds/Index', [
            'periodo' => ['desde' => $tablero->desde->toDateString(), 'hasta' => $tablero->hasta->toDateString()],
            'ajustes' => TableroMeta::ajustes(),
            'datos'   => $tablero->datos(),
            'medicion' => [
                'pixel'      => Conversiones::pixelId() !== null,
                'capi'       => Conversiones::capiHabilitada(),
                'eventos'    => MetaEvento::query()->selectRaw('estado, count(*) as n')->groupBy('estado')->pluck('n', 'estado'),
                'ultimo_error' => MetaEvento::whereIn('estado', [MetaEvento::ERROR, MetaEvento::FALLIDO])->latest('updated_at')->value('ultimo_error'),
            ],
            'feed' => ['url' => route('feeds.meta'), 'productos' => $productos, 'excluidos' => $feed->excluidos],
        ]);
    }

    public function importar(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'tipo'    => ['required', 'in:insights,registro'],
            'archivo' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ], [], ['archivo' => 'archivo CSV']);

        $ruta = $request->file('archivo')->getRealPath();

        if ($datos['tipo'] === 'insights') {
            $r = ImportadorMeta::insights($ruta);

            return back()->with('success', "Informe de Meta importado: {$r['filas']} filas de {$r['dias']} días. Lo que ya estaba de esos días y anuncios se reemplazó.");
        }

        $r = ImportadorMeta::registro($ruta);

        return back()->with('success', "Registro de ventas importado: {$r['filas']} filas (reemplaza la planilla anterior).");
    }

    public function ajustes(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'presupuesto' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'desde'       => ['nullable', 'date_format:Y-m-d'],
            'hasta'       => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);

        ConfiguracionTienda::set('meta_presupuesto_bs', $datos['presupuesto'] ?? null);
        ConfiguracionTienda::set('meta_campana_desde', $datos['desde'] ?? null);
        ConfiguracionTienda::set('meta_campana_hasta', $datos['hasta'] ?? null);

        return back()->with('success', 'Presupuesto y fechas de la campaña guardados.');
    }

    /** CSV del tablero: por día (por defecto) o por anuncio, del período elegido. */
    public function exportar(Request $request): StreamedResponse
    {
        $tablero = TableroMeta::periodo($request->query('desde'), $request->query('hasta'));
        $porAnuncio = $request->query('tipo') === 'anuncio';
        $filas = $tablero->datos()[$porAnuncio ? 'por_anuncio' : 'por_dia'];
        $nombre = 'meta-ads-' . ($porAnuncio ? 'por-anuncio' : 'por-dia') . '-' . $tablero->desde->toDateString() . '-al-' . $tablero->hasta->toDateString() . '.csv';

        return response()->streamDownload(function () use ($filas) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // para que Excel abra las tildes bien
            if ($filas !== []) {
                fputcsv($out, array_keys($filas[0]), ',', '"', '');
                foreach ($filas as $f) {
                    fputcsv($out, array_map(fn ($v) => $v ?? '', $f), ',', '"', '');
                }
            }
            fclose($out);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
