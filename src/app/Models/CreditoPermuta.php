<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un equipo que el cliente entregó en parte de pago: su valor se descuenta del precio y el resto se financia. */
class CreditoPermuta extends Model
{
    /** tipo => columna del equipo en esta tabla */
    public const COLUMNAS = [
        'celular' => 'celular_id', 'computadora' => 'computadora_id',
        'producto_general' => 'producto_general_id', 'producto_apple' => 'producto_apple_id',
    ];

    public const MODELOS = [
        'celular' => Celular::class, 'computadora' => Computadora::class,
        'producto_general' => ProductoGeneral::class, 'producto_apple' => ProductoApple::class,
    ];

    protected $guarded = [];

    protected $casts = ['valor' => 'float'];

    public function credito(): BelongsTo
    {
        return $this->belongsTo(Credito::class);
    }

    public function equipo(): ?Model
    {
        $id = $this->{self::COLUMNAS[$this->tipo] ?? 'celular_id'};

        return $id ? self::MODELOS[$this->tipo]::find($id) : null;
    }
}
