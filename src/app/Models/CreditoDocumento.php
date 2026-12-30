<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un documento del cliente (carnet, contrato de trabajo, NIT…), en el disco privado. Se ve solo con permiso. */
class CreditoDocumento extends Model
{
    protected $guarded = [];

    protected $casts = ['tamano' => 'integer'];

    public function credito(): BelongsTo
    {
        return $this->belongsTo(Credito::class);
    }

    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }
}
