<?php

namespace App\Http\Controllers;

use App\Support\Meta\FeedCatalogo;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * /feeds/meta.csv: el catálogo para Meta (fuente programada del Administrador de ventas, cada hora).
 * Público a propósito: Meta lo lee sin sesión. Solo trae lo que la tienda ya muestra (precio, foto, ficha).
 */
class FeedMetaController extends Controller
{
    public function __invoke(): StreamedResponse
    {
        $filas = (new FeedCatalogo)->filas();

        return response()->streamDownload(function () use ($filas) {
            $out = fopen('php://output', 'w');
            fputcsv($out, FeedCatalogo::COLUMNAS, ',', '"', '');
            foreach ($filas as $fila) {
                fputcsv($out, array_map(fn ($c) => $fila[$c] ?? '', FeedCatalogo::COLUMNAS), ',', '"', '');
            }
            fclose($out);
        }, 'meta.csv', [
            'Content-Type'  => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'X-Robots-Tag'  => 'noindex',
        ], 'inline');
    }
}
