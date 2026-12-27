<?php

namespace App\Support\Catalogo;

use App\Models\ModeloReferencia;
use App\Models\VentaItem;
use App\Support\InventarioCatalogo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Los modelos de equipo que más se venden (iPhone, Mac y otros Apple; los accesorios no cuentan), agrupados sin
 * capacidad ni color: «iPhone 16 Pro Max 256 GB» e «iPhone 16 Pro Max 512 GB» suman al mismo modelo. Solo da el orden:
 * cuántas unidades se vendieron nunca sale a la tienda.
 */
final class MasVendidos
{
    public const TIPOS = ['celular', 'computadora', 'producto_apple'];

    public const DIAS = 180;

    /** Con menos unidades vendidas que esto en los últimos 180 días, el orden sale de todas las ventas. */
    public const MINIMO = 10;

    /** Modelos normalizados (ModeloReferencia::normalizar), del más vendido al menos vendido. */
    public static function modelos(): array
    {
        return Cache::remember('tienda:mas-vendidos', now()->addMinutes(10), function () {
            $recientes = self::contar(now()->subDays(self::DIAS));

            return array_keys(array_sum($recientes) >= self::MINIMO ? $recientes : self::contar(null));
        });
    }

    /** El modelo normalizado de cada equipo, por su clave «tipo:id», leído del inventario (una consulta por tipo). */
    public static function modeloDeCadaUno(Collection $productos): array
    {
        $modelos = [];
        $productos->map(fn (array $p) => explode(':', (string) $p['key'], 2))
            ->groupBy(0)
            ->only(self::TIPOS)
            ->each(function (Collection $pares, string $tipo) use (&$modelos) {
                // La computadora se llama por su nombre; los demás equipos, por su modelo (igual que la nota de venta)
                $campo = $tipo === 'computadora' ? 'nombre' : 'modelo';
                InventarioCatalogo::claseInventario($tipo)::whereIn('id', $pares->pluck(1))->pluck($campo, 'id')
                    ->each(function ($nombre, $id) use (&$modelos, $tipo) {
                        if (($clave = ModeloReferencia::normalizar($nombre)) !== '') {
                            $modelos["{$tipo}:{$id}"] = $clave;
                        }
                    });
            });

        return $modelos;
    }

    /** Unidades vendidas por modelo normalizado, de más a menos. */
    private static function contar($desde): array
    {
        return VentaItem::query()
            ->whereIn('tipo', self::TIPOS)
            ->when($desde, fn ($q) => $q->where('created_at', '>=', $desde))
            ->selectRaw('modelo, nombre_producto, SUM(cantidad) as unidades')
            ->groupBy('modelo', 'nombre_producto')
            ->get()
            ->groupBy(fn ($fila) => ModeloReferencia::normalizar($fila->modelo ?: $fila->nombre_producto))
            ->forget('')
            ->map(fn (Collection $filas) => (int) $filas->sum('unidades'))
            ->sortDesc()
            ->all();
    }
}
