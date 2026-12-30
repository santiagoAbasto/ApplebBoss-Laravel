<?php

namespace App\Models\Concerns;

use App\Support\Pagos\TipoDeCambio;
use App\Support\Proveedor\MargenProveedor;
use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * Productos «de proveedor» (consignación): no son nuestro capital. El costo y el margen van EN DÓLARES; el precio
 * y el costo en Bs se calculan al vuelo con el dólar paralelo (lo que cuesta comprar un dólar: el número que muestra
 * dolarbluebolivia.click), así el margen (p. ej. 60 USD) no se mueve si sube el dólar. Un producto propio (es_proveedor=false)
 * va igual SOLO si se cargó en dólares (costo_usd y margen_usd, ver enDolares()); si no, devuelve lo que está guardado en Bs.
 * Cada modelo que lo usa define `const TIPO_INVENTARIO` (celular, computadora, producto_apple, producto_general).
 */
trait ProductoDeProveedor
{
    /**
     * ¿Su precio sigue al dólar? Los de proveedor con costo en USD, y los propios cargados en dólares (costo y margen en
     * USD). Uno propio con costo_usd pero sin margen sigue en Bs, como siempre.
     */
    public function enDolares(): bool
    {
        return $this->costo_usd !== null && ($this->es_proveedor || $this->margen_usd !== null);
    }

    /** Bs por dólar para este producto, o null si va con lo guardado en Bs. Uno propio sin tasa queda en su foto en Bs, nunca en 0. */
    private function tasaDelPrecio(): ?float
    {
        if (! $this->enDolares()) {
            return null;
        }
        $tasa = TipoDeCambio::bobPorDolar();

        return $tasa > 0 || $this->es_proveedor ? $tasa : null;
    }

    /** Nombre del equipo, para afinar el margen por subtipo (Apple Watch, AirPods). */
    public function nombreParaMargen(): string
    {
        return (string) ($this->nombre ?? $this->modelo ?? '');
    }

    /** Margen en USD: el propio del producto si lo tiene; si no, el de su categoría. */
    public function margenVigenteUsd(): float
    {
        return $this->margen_usd !== null
            ? (float) $this->margen_usd
            : MargenProveedor::enUsd(static::TIPO_INVENTARIO, $this->nombreParaMargen());
    }

    /**
     * Una unidad con margen propio nace de un precio que el dueño fijó en Bs (5.100, 8.300): el paralelo la mueve de a
     * Bs 50, no al centavo, para que la tienda no muestre 5.092 donde él anotó 5.100.
     */
    public const PASO_PRECIO_BS = 50;

    /** Precio de venta en Bs. En dólares: (costo + margen) USD × paralelo. En Bs: lo guardado. */
    protected function precioVenta(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                if (($tasa = $this->tasaDelPrecio()) === null) {
                    return $value === null ? null : (float) $value;
                }
                $bs = ((float) $this->costo_usd + $this->margenVigenteUsd()) * $tasa;

                return $this->margen_usd !== null
                    ? round($bs / self::PASO_PRECIO_BS) * self::PASO_PRECIO_BS
                    : round($bs, 2);
            },
        );
    }

    /**
     * Precio de aniversario en Bs (App\Support\Aniversario), o null si la promo no está activa o no queda más barato.
     * - Proveedor con el margen de su tipo: costo + el tope de la promo (30 USD, dueño 23-12), al dólar del día.
     * - Stock propio y unidades con margen propio (seminuevos): el precio de siempre menos Bs 200 (dueño, 23-12).
     */
    public function precioAniversario(): ?float
    {
        $tope = \App\Support\Aniversario::margenUsd();
        if ($tope === null) {
            return null;
        }
        $actual = (float) $this->precio_venta;

        if (! $this->es_proveedor || $this->costo_usd === null || $this->margen_usd !== null) {
            $rebaja = \App\Support\Aniversario::rebajaPropiosBs();

            // shortcut: lo de menos de Bs 1.000 (fundas, cables) no se rebaja; bajar el piso si el dueño lo pide
            return $rebaja > 0 && $actual >= 1000 ? $actual - $rebaja : null;
        }

        if ($this->margenVigenteUsd() <= $tope) {
            return null;
        }
        $precio = round(((float) $this->costo_usd + $tope) * TipoDeCambio::bobPorDolar(), 2);

        return $precio < $actual ? $precio : null;
    }

    /** Costo en Bs (lo que le pagamos al proveedor, o lo que nos costó). En dólares: costo USD × paralelo. En Bs: lo guardado. */
    protected function precioCosto(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => ($tasa = $this->tasaDelPrecio()) !== null
                ? round((float) $this->costo_usd * $tasa, 2)
                : ($value === null ? null : (float) $value),
        );
    }
}
