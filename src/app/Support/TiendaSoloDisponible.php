<?php

namespace App\Support;

use App\Models\CatalogoPublicacion;
use App\Models\ProductoGeneral;
use Illuminate\Database\Eloquent\Model;

/**
 * La tienda solo muestra lo que está en stock.
 *
 * - Un equipo (iPhone, Mac, otro Apple) que se vende deja de estar publicado en ese momento.
 * - Un accesorio se publica por artículo (mismo nombre y precio): se despublica cuando se vende la última unidad
 *   disponible. Una unidad reservada no cuenta como vendida: si la reserva se cae, vuelve a estar a la venta.
 * - Lo vendido nunca se vuelve a publicar solo: si una venta se anula, publicar de nuevo lo decide el administrador.
 */
class TiendaSoloDisponible
{
    public const VENDIDO = 'vendido';

    /** Se llama cuando un producto del inventario cambia de estado o se elimina. */
    public static function revisar(Model $producto, bool $eliminado = false): int
    {
        $tipo = InventarioCatalogo::tipoDe($producto);
        if (! $tipo) {
            return 0;
        }

        if ($tipo === 'producto_general') {
            return self::revisarArticulo($producto);
        }

        if (! $eliminado && $producto->estado !== self::VENDIDO) {
            return 0;
        }

        $apagadas = CatalogoPublicacion::where('producto_tipo', $tipo)
            ->where('producto_id', $producto->getKey())
            ->where(fn ($q) => $q->where('publicado', true)->orWhere('en_espera', true))
            ->update(['publicado' => false, 'en_espera' => false]);

        if ($apagadas > 0) {
            self::unificar(); // si había otra igual esperando, sale ahora
        }

        return $apagadas;
    }

    /** Despublica los accesorios que ya no tienen ninguna unidad disponible en el inventario. */
    private static function revisarArticulo(Model $unidad): int
    {
        $quedan = ProductoGeneral::where('estado', 'disponible')
            ->whereRaw('LOWER(TRIM(nombre)) = ?', [mb_strtolower(trim((string) $unidad->nombre))])
            ->where('precio_venta', $unidad->precio_venta)
            ->exists();

        if ($quedan) {
            return 0;
        }

        $ids = ProductoGeneral::whereRaw('LOWER(TRIM(nombre)) = ?', [mb_strtolower(trim((string) $unidad->nombre))])
            ->where('precio_venta', $unidad->precio_venta)
            ->pluck('id')
            ->push($unidad->getKey());

        $apagadas = CatalogoPublicacion::where('producto_tipo', 'producto_general')
            ->whereIn('producto_id', $ids->unique())
            ->where(fn ($q) => $q->where('publicado', true)->orWhere('en_espera', true))
            ->update(['publicado' => false, 'en_espera' => false]);

        if ($apagadas > 0) {
            self::unificar();
        }

        return $apagadas;
    }

    /**
     * Un solo producto a la vista: entre las fichas publicadas o en espera con el mismo nombre y condición queda
     * publicada la disponible de menor precio (propia o de proveedor, con su margen de siempre). Las demás disponibles
     * esperan ocultas y la siguiente sale sola cuando esa se vende. Lo reservado no se toca. Devuelve las que cambian
     * (con $guardar = false solo las lista, para ensayar).
     *
     * @return list<array{id:int, titulo:string, publicado:bool, en_espera:bool}>
     */
    /**
     * Qué fichas son el mismo producto: mismo nombre y condición. Además, una del proveedor sin color definido es la
     * misma que una propia del mismo modelo de referencia, condición y capacidad («Apple Pencil (USB-C)» del proveedor y
     * «Apple Pencil USB-C Blanco» de la tienda). Con colores definidos no se juntan: el proveedor puede ofrecer otros.
     */
    private static function claveDeProducto(\Illuminate\Support\Collection $pubs): \Closure
    {
        $nombre = fn ($p) => \Illuminate\Support\Str::slug((string) $p->titulo) . '|' . $p->condicion;
        $modelo = fn ($p) => $p->modelo_referencia_id . '|' . $p->condicion . '|' . \Illuminate\Support\Str::slug((string) ($p->atributos['capacidad'] ?? ''));
        $esProveedor = fn ($p) => (bool) ($p->inventario()?->es_proveedor ?? false);

        // Cada modelo con ficha propia apunta al nombre de esa ficha; la del proveedor sin color toma ese nombre
        $propias = $pubs->filter(fn ($p) => $p->modelo_referencia_id && ! $esProveedor($p))
            ->mapWithKeys(fn ($p) => [$modelo($p) => $nombre($p)]);

        return fn ($p) => $p->modelo_referencia_id && $esProveedor($p) && blank($p->atributos['color'] ?? null)
            ? ($propias[$modelo($p)] ?? $nombre($p))
            : $nombre($p);
    }

    public static function unificar(bool $guardar = true): array
    {
        $pubs = CatalogoPublicacion::where(fn ($q) => $q->where('publicado', true)->orWhere('en_espera', true))->get();
        CatalogoPublicacion::precargarInventario($pubs);
        $cambios = [];

        foreach ($pubs->groupBy(self::claveDeProducto($pubs)) as $grupo) {
            $disponibles = $grupo->filter(fn ($p) => $p->productoDisponible())
                ->sortBy(fn ($p) => sprintf('%015.2f-%012d', $p->precioPublico(), $p->id))
                ->values();
            $visible = $disponibles->first();

            foreach ($grupo as $pub) {
                $estado = match (true) {
                    $visible?->is($pub)                          => ['publicado' => true, 'en_espera' => false],
                    $disponibles->contains(fn ($d) => $d->is($pub)) => ['publicado' => false, 'en_espera' => true],
                    ! $pub->inventario() || $pub->inventario()->estado === self::VENDIDO => ['publicado' => false, 'en_espera' => false],
                    default                                      => null, // reservada: se queda como está
                };
                if ($estado && ($pub->publicado !== $estado['publicado'] || $pub->en_espera !== $estado['en_espera'])) {
                    $cambios[] = ['id' => $pub->id, 'titulo' => (string) $pub->titulo] + $estado;
                    if ($guardar) {
                        $pub->forceFill($estado)->save();
                    }
                }
            }
        }

        return $cambios;
    }

    /**
     * ¿Se puede mostrar en la tienda? Solo lo que está disponible en el inventario (ni vendido ni reservado).
     */
    public static function sePuedePublicar(string $tipo, int $productoId): bool
    {
        return (new CatalogoPublicacion(['producto_tipo' => $tipo, 'producto_id' => $productoId]))->productoDisponible();
    }

    /**
     * Repaso completo: despublica todo lo que está publicado y ya se vendió o ya no existe. Devuelve cuántas
     * publicaciones se apagaron.
     */
    public static function repasar(): int
    {
        $apagadas = 0;

        CatalogoPublicacion::where(fn ($q) => $q->where('publicado', true)->orWhere('en_espera', true))->get()->each(function (CatalogoPublicacion $pub) use (&$apagadas) {
            $producto = $pub->inventario();

            $vendido = match (true) {
                ! $producto                               => true,
                $pub->producto_tipo === 'producto_general' => ! ProductoGeneral::where('estado', 'disponible')
                    ->whereRaw('LOWER(TRIM(nombre)) = ?', [mb_strtolower(trim((string) $producto->nombre))])
                    ->where('precio_venta', $producto->precio_venta)
                    ->exists(),
                default                                   => $producto->estado === self::VENDIDO,
            };

            if ($vendido) {
                $pub->update(['publicado' => false, 'en_espera' => false]);
                $apagadas++;
            }
        });

        self::unificar();

        return $apagadas;
    }
}
