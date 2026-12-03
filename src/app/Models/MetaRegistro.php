<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Una fila de REGISTRO-VENTAS-META.csv: una conversación con interés real, se haya vendido o no. */
class MetaRegistro extends Model
{
    protected $table = 'meta_registro';

    protected $guarded = ['id'];

    protected $casts = ['fecha' => 'date'];
}
