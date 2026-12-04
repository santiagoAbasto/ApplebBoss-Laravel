<?php

namespace App\Console\Commands;

use App\Models\Celular;
use App\Models\ModeloReferencia;
use App\Support\Celulares\Marcas;
use App\Support\CondicionInventario;
use App\Support\InventarioCatalogo;
use App\Support\Proveedor\Colores;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Carga celulares SUELTOS de un proveedor externo (cada unidad con su batería y su precio) y los publica en la tienda.
 * No son nuestro capital (es_proveedor) y tampoco salen de una lista: catalogo:importar-proveedor no los borra.
 * - Sin «costo_usd»: PRECIO FIJO EN BS, no se mueve con el dólar y no guarda costo.
 * - Con «costo_usd»: costo y precio SIGUEN AL DÓLAR PARALELO, igual que las listas. El precio en Bs del archivo se pasa a
 *   dólares con «tipo_cambio» (los Bs por dólar con los que se fijó) y la diferencia con el costo queda como margen
 *   propio de la unidad: precio = (costo + margen) × paralelo del momento, también al vender.
 * La condición la dice el archivo (nunca se inventa) y las fotos las sube el dueño desde el panel.
 * Se puede correr dos veces: una unidad que ya está (mismo proveedor, modelo, capacidad, color y batería) no se repite;
 * si sigue disponible y el archivo le cambió el precio o el costo, se actualiza sin tocar su publicación ni sus fotos.
 *
 * Archivo: {"proveedor": "...", "condicion": "Seminuevo", "tipo_cambio"?: 12.14, "unidades": [{"modelo", "capacidad",
 * "color", "precio", "costo_usd"?, "bateria"?, "ciclos"?, "sim"?}]}
 */
class CargarUnidadesProveedor extends Command
{
    protected $signature = 'catalogo:cargar-unidades-proveedor {archivo : JSON con proveedor, condicion y unidades} {--dry : Solo muestra lo que haría}';

    protected $description = 'Carga y publica celulares sueltos de un proveedor externo (precio fijo en Bs, o al dólar paralelo si traen costo en USD)';

    public function handle(): int
    {
        $data = json_decode((string) @file_get_contents($this->argument('archivo')), true);
        $proveedor = trim((string) ($data['proveedor'] ?? ''));
        $condicion = $data['condicion'] ?? null;
        if ($proveedor === '' || ! in_array($condicion, CondicionInventario::VALORES, true) || empty($data['unidades'])) {
            $this->error('El archivo necesita «proveedor», «condicion» (Nuevo o Seminuevo) y «unidades».');

            return self::FAILURE;
        }

        $tc = $data['tipo_cambio'] ?? null;

        // Primero se revisa todo: con un solo dato malo no se carga nada (un precio mal escrito saldría a la tienda).
        $unidades = [];
        foreach ($data['unidades'] as $i => $u) {
            $n = $i + 1;
            $bateria = $u['bateria'] ?? null;
            $ciclos = $u['ciclos'] ?? null;
            foreach (['modelo', 'capacidad', 'color'] as $campo) {
                if (trim((string) ($u[$campo] ?? '')) === '') {
                    $this->error("Unidad {$n}: falta «{$campo}».");

                    return self::FAILURE;
                }
            }
            if (! is_numeric($u['precio'] ?? null) || $u['precio'] <= 0) {
                $this->error("Unidad {$n} ({$u['modelo']}): el precio en Bs no es válido.");

                return self::FAILURE;
            }
            if (($bateria !== null && (! is_int($bateria) || $bateria < 1 || $bateria > 100)) || ($ciclos !== null && (! is_int($ciclos) || $ciclos < 0))) {
                $this->error("Unidad {$n} ({$u['modelo']}): la batería va de 1 a 100 y los ciclos son un número entero.");

                return self::FAILURE;
            }

            $costo = $u['costo_usd'] ?? null;
            $margen = null;
            if ($costo !== null) {
                if (! is_numeric($costo) || $costo <= 0 || ! is_numeric($tc) || $tc < 5 || $tc > 100) {
                    $this->error("Unidad {$n} ({$u['modelo']}): con «costo_usd» hace falta un costo válido y «tipo_cambio» (Bs por dólar con que se fijó el precio).");

                    return self::FAILURE;
                }
                $margen = round($u['precio'] / $tc - $costo, 2);
                if ($margen < 0) {
                    $this->error("Unidad {$n} ({$u['modelo']}): el precio queda por debajo del costo.");

                    return self::FAILURE;
                }
            }

            $modelo = trim($u['modelo']);
            $ficha = ModeloReferencia::deInventario('celular', new Celular(['modelo' => $modelo]));
            $unidades[] = [
                'modelo'    => $modelo,
                'capacidad' => trim($u['capacidad']),
                // Con el nombre de la página de Apple si se reconoce; si no, queda como vino (no se inventa un color).
                'color'     => Colores::oficial(trim($u['color']), $ficha?->coloresOficiales() ?? []) ?? trim($u['color']),
                // Mismo texto que escribe el dueño en el inventario: CatalogoPublicacion::bateriaDe saca salud y ciclos.
                'bateria'   => trim(($bateria !== null ? "{$bateria}%" : '') . ($ciclos !== null ? " {$ciclos} ciclos" : '')),
                'sim'       => $u['sim'] ?? null,
                'precio'    => round((float) $u['precio'], 2),
                // Con costo, el precio en Bs no se guarda: se calcula con el paralelo (ProductoDeProveedor)
                'valores'   => $costo !== null
                    ? ['costo_usd' => round((float) $costo, 2), 'margen_usd' => $margen, 'precio_venta' => null]
                    : ['costo_usd' => null, 'margen_usd' => null, 'precio_venta' => round((float) $u['precio'], 2)],
            ];
        }

        $nuevas = $cambiadas = 0;
        $distinto = fn ($a, $b) => ($a === null) !== ($b === null) || abs((float) $a - (float) $b) >= 0.005;
        DB::transaction(function () use ($unidades, $proveedor, $condicion, $distinto, &$nuevas, &$cambiadas) {
            foreach ($unidades as $u) {
                $igual = ['es_proveedor' => true, 'proveedor' => $proveedor, 'modelo' => $u['modelo'], 'capacidad' => $u['capacidad'], 'color' => $u['color'], 'bateria' => $u['bateria']];
                $ya = Celular::where($igual)->first();
                // Una unidad vendida o reservada no se toca
                $cambia = $ya && $ya->estado === 'disponible'
                    && collect($u['valores'])->contains(fn ($v, $campo) => $distinto($ya->getRawOriginal($campo), $v));
                $this->line(sprintf('  %s %-20s %-7s %-22s %-16s Bs %s%s', ! $ya ? '+' : ($cambia ? '~' : '='), $u['modelo'], $u['capacidad'], $u['color'], $u['bateria'] ?: '—',
                    number_format($u['precio'], 0, ',', '.'),
                    $u['valores']['costo_usd'] !== null ? sprintf('  = (costo $%s + margen $%s) × paralelo', $u['valores']['costo_usd'], $u['valores']['margen_usd']) : ''));
                if ($this->option('dry')) {
                    continue;
                }

                if ($cambia) {
                    $ya->update($u['valores']);
                    $cambiadas++;
                } elseif (! $ya) {
                    $celular = Celular::create($igual + $u['valores'] + [
                        'marca'        => Marcas::detectar($u['modelo']),
                        'sim'          => $u['sim'],
                        'estado_imei'  => 'libre',
                        'procedencia'  => $proveedor,
                        'estado'       => 'disponible',
                        'condicion'    => $condicion,
                    ]);
                    InventarioCatalogo::crear('celular', $celular, $condicion, true);
                    $nuevas++;
                }
            }
        });

        $this->info($this->option('dry') ? 'Prueba: no se cargó nada (+ nueva · ~ cambia precio o costo · = ya está igual).' : "Listo. Unidades publicadas: {$nuevas} · actualizadas: {$cambiadas} (las marcadas con = ya estaban).");

        return self::SUCCESS;
    }
}
