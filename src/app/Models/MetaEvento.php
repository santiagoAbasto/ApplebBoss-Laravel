<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un evento enviado (o por enviar) a la API de conversiones de Meta. Ver App\Support\Meta\Conversiones. */
class MetaEvento extends Model
{
    public const PENDIENTE  = 'pendiente';
    public const ENVIADO    = 'enviado';
    public const ERROR      = 'error';      // falló y se va a reintentar
    public const FALLIDO    = 'fallido';    // se agotaron los reintentos
    public const DESCARTADO = 'descartado'; // ya no corresponde (pedido cancelado, CAPI apagada)

    protected $table = 'meta_eventos';

    protected $guarded = ['id'];

    protected $casts = ['enviado_en' => 'datetime'];

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }
}
