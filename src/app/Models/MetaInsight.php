<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una fila del informe de Meta (un día × un anuncio × una plataforma). Lo que Meta dice, no ventas reales. */
class MetaInsight extends Model
{
    protected $table = 'meta_insights';

    protected $guarded = ['id'];

    protected $casts = [
        'fecha'         => 'date',
        'gasto'         => 'decimal:2',
        'valor_compras' => 'decimal:2',
    ];
}
