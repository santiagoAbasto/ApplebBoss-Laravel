<?php

namespace App\Support\Meta;

use App\Models\MetaInsight;
use App\Models\MetaRegistro;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lee los dos CSV del panel Marketing → Meta Ads:
 *  - El informe de Meta (Administrador de anuncios → Informes → Exportar, en español o en inglés), por día y anuncio.
 *    Re-importar un día y anuncio reemplaza sus filas: el gasto nunca se cuenta dos veces.
 *  - REGISTRO-VENTAS-META.csv: reemplaza la planilla entera (la planilla es la fuente).
 * El gasto tiene que estar en bolivianos: un informe en USD se rechaza (no se mezclan monedas).
 */
class ImportadorMeta
{
    /** columna => nombres posibles (sin tildes, en minúscula, sin el «(BOB)» del final) */
    private const INSIGHTS = [
        'fecha'          => ['dia', 'day', 'fecha', 'date', 'inicio del informe', 'reporting starts'],
        'campana_id'     => ['identificador de la campana', 'id de la campana', 'campaign id', 'campana_id'],
        'campana'        => ['nombre de la campana', 'campaign name', 'campana'],
        'conjunto_id'    => ['identificador del conjunto de anuncios', 'id del conjunto de anuncios', 'ad set id', 'conjunto_id'],
        'conjunto'       => ['nombre del conjunto de anuncios', 'ad set name', 'conjunto'],
        'anuncio_id'     => ['identificador del anuncio', 'id del anuncio', 'ad id', 'anuncio_id'],
        'anuncio'        => ['nombre del anuncio', 'ad name', 'anuncio'],
        'plataforma'     => ['plataforma', 'platform', 'publisher platform', 'publisher_platform'],
        'gasto'          => ['importe gastado', 'amount spent', 'gasto', 'spend'],
        'impresiones'    => ['impresiones', 'impressions'],
        'alcance'        => ['alcance', 'reach'],
        'clics'          => ['clics en el enlace', 'link clicks', 'clics', 'clicks'],
        'conversaciones' => ['conversaciones con mensajes iniciadas', 'messaging conversations started', 'conversaciones'],
        'compras'        => ['compras', 'purchases', 'compras en el sitio web', 'website purchases'],
        'valor_compras'  => ['valor de conversion de compras', 'purchases conversion value', 'valor de conversion de las compras', 'valor_compras'],
    ];

    private const REGISTRO = [
        'fecha', 'cliente', 'telefono_ultimos4', 'origen', 'canal', 'campania', 'anuncio', 'producto', 'condicion',
        'precio_cotizado_bs', 'vendedor', 'ciudad', 'estado', 'nota_venta', 'facturado_bs', 'costo_bs', 'comision_bs',
        'envio_bs', 'margen_bs', 'utilidad_bs', 'motivo_perdida', 'observaciones',
    ];

    /** @return array{filas:int, dias:int} */
    public static function insights(string $ruta): array
    {
        [$encabezados, $lineas] = self::leer($ruta);

        foreach ($encabezados as $h) {
            if (preg_match('/\b(usd|usdt)\b/i', $h)) {
                throw ValidationException::withMessages(['archivo' => "El informe trae una columna en dólares («{$h}»). Expórtalo en bolivianos (la moneda de la cuenta): no se mezclan monedas."]);
            }
        }

        $indice = self::indice($encabezados, self::INSIGHTS);
        foreach (['fecha', 'gasto'] as $obligatoria) {
            if (! isset($indice[$obligatoria])) {
                throw ValidationException::withMessages(['archivo' => 'Al informe le falta la columna de ' . ($obligatoria === 'fecha' ? 'día (desglose por día)' : 'importe gastado') . '.']);
            }
        }
        if (! isset($indice['anuncio']) && ! isset($indice['anuncio_id'])) {
            throw ValidationException::withMessages(['archivo' => 'Al informe le falta el nombre o el identificador del anuncio (nivel: anuncio).']);
        }

        $filas = [];
        foreach ($lineas as $celdas) {
            $v = fn (string $c) => isset($indice[$c]) ? trim((string) ($celdas[$indice[$c]] ?? '')) : '';
            $fecha = self::fecha($v('fecha'));
            if (! $fecha) {
                continue; // la fila de totales del final no tiene día
            }

            $fila = [
                'fecha'       => $fecha,
                'campana_id'  => self::id($v('campana_id')),
                'campana'     => Str::limit($v('campana'), 200, '') ?: null,
                'conjunto_id' => self::id($v('conjunto_id')),
                'conjunto'    => Str::limit($v('conjunto'), 200, '') ?: null,
                'anuncio_id'  => self::id($v('anuncio_id')),
                'anuncio'     => Str::limit($v('anuncio'), 200, '') ?: null,
                'plataforma'  => Str::limit(mb_strtolower($v('plataforma')), 40, ''),
            ];
            $fila['grupo'] = sha1(implode('|', [$fecha, $fila['campana_id'] ?? $fila['campana'], $fila['conjunto_id'] ?? $fila['conjunto'], $fila['anuncio_id'] ?? $fila['anuncio']]));
            $fila['clave'] = sha1($fila['grupo'] . '|' . $fila['plataforma']);

            foreach (['gasto', 'valor_compras'] as $c) {
                $fila[$c] = round(self::numero($v($c)), 2);
            }
            foreach (['impresiones', 'alcance', 'clics', 'conversaciones', 'compras'] as $c) {
                $fila[$c] = (int) round(self::numero($v($c)));
            }

            // Dos filas iguales en el mismo archivo se suman (mismo día, anuncio y plataforma)
            if (isset($filas[$fila['clave']])) {
                foreach (['gasto', 'valor_compras', 'impresiones', 'alcance', 'clics', 'conversaciones', 'compras'] as $c) {
                    $filas[$fila['clave']][$c] += $fila[$c];
                }
            } else {
                $filas[$fila['clave']] = $fila;
            }
        }

        if ($filas === []) {
            throw ValidationException::withMessages(['archivo' => 'El archivo no tiene filas con día. Exporta con desglose por día.']);
        }

        DB::transaction(function () use ($filas) {
            MetaInsight::whereIn('grupo', array_unique(array_column($filas, 'grupo')))->delete();
            foreach (array_chunk(array_values($filas), 200) as $lote) {
                MetaInsight::insert(array_map(fn ($f) => $f + ['created_at' => now(), 'updated_at' => now()], $lote));
            }
        });

        return ['filas' => count($filas), 'dias' => count(array_unique(array_column($filas, 'fecha')))];
    }

    /** @return array{filas:int} */
    public static function registro(string $ruta): array
    {
        [$encabezados, $lineas] = self::leer($ruta);
        $indice = self::indice($encabezados, array_combine(self::REGISTRO, array_map(fn ($c) => [$c], self::REGISTRO)));

        if (! isset($indice['fecha'], $indice['estado'])) {
            throw ValidationException::withMessages(['archivo' => 'No parece REGISTRO-VENTAS-META.csv: faltan las columnas fecha y estado.']);
        }

        $filas = [];
        foreach ($lineas as $celdas) {
            $v = fn (string $c) => isset($indice[$c]) ? trim((string) ($celdas[$indice[$c]] ?? '')) : '';
            if (implode('', array_map($v, self::REGISTRO)) === '') {
                continue;
            }
            $fila = [];
            foreach (self::REGISTRO as $c) {
                $valor = $v($c);
                $fila[$c] = match (true) {
                    $c === 'fecha'               => self::fecha($valor),
                    str_ends_with($c, '_bs')     => $valor === '' ? null : round(self::numero($valor), 2),
                    // La planilla guarda solo los últimos 4 dígitos: si alguien pegó el número entero, se recorta
                    $c === 'telefono_ultimos4'   => ($d = preg_replace('/\D+/', '', $valor)) !== '' ? substr($d, -4) : null,
                    $c === 'estado'              => mb_strtolower($valor) ?: null,
                    default                      => Str::limit($valor, $c === 'observaciones' ? 500 : ($c === 'producto' ? 200 : 80), '') ?: null,
                };
            }
            $filas[] = $fila + ['created_at' => now(), 'updated_at' => now()];
        }

        DB::transaction(function () use ($filas) {
            MetaRegistro::query()->delete();
            foreach (array_chunk($filas, 200) as $lote) {
                MetaRegistro::insert($lote);
            }
        });

        return ['filas' => count($filas)];
    }

    /** Encabezados y filas. Acepta coma o punto y coma, con o sin BOM. */
    private static function leer(string $ruta): array
    {
        $contenido = (string) file_get_contents($ruta);
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);
        if (! mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }
        $primera = strtok($contenido, "\n");
        $sep = substr_count((string) $primera, ';') > substr_count((string) $primera, ',') ? ';' : ',';

        $h = fopen('php://temp', 'r+');
        fwrite($h, $contenido);
        rewind($h);
        $encabezados = fgetcsv($h, null, $sep, '"', '') ?: [];
        $lineas = [];
        while (($celdas = fgetcsv($h, null, $sep, '"', '')) !== false) {
            if ($celdas !== [null]) {
                $lineas[] = $celdas;
            }
        }
        fclose($h);

        return [array_map(fn ($e) => trim((string) $e), $encabezados), $lineas];
    }

    /**
     * columna => posición. Cada columna toma el primer nombre de su lista que esté en el archivo: «Día» gana a
     * «Inicio del informe» y «Clics en el enlace» a «Clics (todos)», estén en el orden que estén.
     */
    private static function indice(array $encabezados, array $mapa): array
    {
        $norm = fn (string $s) => trim(preg_replace('/\s+/', ' ', preg_replace('/\([^)]*\)/', '', Str::lower(Str::ascii($s)))));
        $normados = array_map($norm, $encabezados);
        $indice = [];
        foreach ($mapa as $columna => $nombres) {
            foreach ($nombres as $nombre) {
                $pos = array_search($nombre, $normados, true);
                if ($pos !== false) {
                    $indice[$columna] = $pos;
                    break;
                }
            }
        }

        return $indice;
    }

    private static function fecha(string $v): ?string
    {
        $v = trim($v);
        foreach (['Y-m-d', 'd/m/Y', 'Y/m/d', 'd-m-Y'] as $formato) {
            $f = \DateTime::createFromFormat('!' . $formato, $v);
            if ($f && $f->format($formato) === $v) {
                return Carbon::instance($f)->toDateString();
            }
        }

        return null;
    }

    private static function id(string $v): ?string
    {
        return ctype_digit($v) && strlen($v) <= 30 ? $v : null;
    }

    /** «1.234,56», «1,234.56», «1234.5» o «12» → número. Vacío → 0. */
    public static function numero(string $v): float
    {
        $v = preg_replace('/[^\d.,\-]/', '', $v);
        if ($v === '' || $v === '-') {
            return 0.0;
        }
        $coma = strrpos($v, ',');
        $punto = strrpos($v, '.');
        if ($coma !== false && $punto !== false) {
            $v = $coma > $punto ? str_replace(['.', ','], ['', '.'], $v) : str_replace(',', '', $v);
        } elseif ($coma !== false) {
            $v = preg_match('/^-?\d{1,3}(,\d{3})+$/', $v) ? str_replace(',', '', $v) : str_replace(',', '.', $v);
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3}){2,}$/', $v)) {
            $v = str_replace('.', '', $v); // 1.234.567: miles con punto
        }
        // shortcut: «1.234» (un solo punto, tres decimales) se lee como 1,234 y no como mil doscientos; el gasto diario
        // por anuncio no llega a mil. Si algún día sí, exportar el informe en inglés (punto decimal).

        return (float) $v;
    }
}
