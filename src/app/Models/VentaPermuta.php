<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un equipo que el cliente entregó en parte de pago de una venta (puede haber varios por venta). */
class VentaPermuta extends Model
{
    protected $table = 'venta_permutas';

    /** Tipo de equipo → su columna en esta tabla. */
    public const COLUMNAS = [
        'celular'          => 'celular_id',
        'computadora'      => 'computadora_id',
        'producto_general' => 'producto_general_id',
        'producto_apple'   => 'producto_apple_id',
    ];

    protected $fillable = ['venta_id', 'tipo', 'celular_id', 'computadora_id', 'producto_general_id', 'producto_apple_id', 'valor'];

    protected $casts = ['valor' => 'decimal:2'];

    // Donde se muestra una permuta siempre se muestra su equipo
    protected $with = ['celular', 'computadora', 'productoGeneral', 'productoApple'];

    public function venta()
    {
        return $this->belongsTo(Venta::class);
    }

    public function celular()
    {
        return $this->belongsTo(Celular::class);
    }

    public function computadora()
    {
        return $this->belongsTo(Computadora::class);
    }

    public function productoGeneral()
    {
        return $this->belongsTo(ProductoGeneral::class);
    }

    public function productoApple()
    {
        return $this->belongsTo(ProductoApple::class);
    }

    public function equipo(): ?Model
    {
        return $this->celular ?? $this->computadora ?? $this->productoApple ?? $this->productoGeneral;
    }
}
