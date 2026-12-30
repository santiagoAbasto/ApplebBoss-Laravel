<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** El equipo vendido que quedó en la tienda para cambiarlo por otro, y en qué plazo se entrega el reemplazo. */
class VentaReemplazo extends Model
{
    public const PENDIENTE = 'pendiente';
    public const ENTREGADO = 'entregado';

    protected $table = 'venta_reemplazos';

    protected $fillable = ['venta_id', 'equipo', 'motivo', 'recibido_en', 'plazo_dias', 'notas', 'estado', 'entregado_en', 'constancia_enviada_en', 'user_id'];

    protected $casts = [
        'recibido_en'           => 'date:Y-m-d',
        'entregado_en'          => 'date:Y-m-d',
        'constancia_enviada_en' => 'datetime',
        'plazo_dias'            => 'integer',
    ];

    protected $appends = ['entrega_estimada'];

    public function venta()
    {
        return $this->belongsTo(Venta::class);
    }

    /** El día en que, a más tardar, se entrega el equipo de reemplazo. */
    public function getEntregaEstimadaAttribute(): ?string
    {
        return $this->recibido_en ? Carbon::parse($this->recibido_en)->addDays((int) $this->plazo_dias)->toDateString() : null;
    }

    /** «2 semanas» para 14 días, «1 semana» para 7, «10 días» para lo demás. */
    public function plazoEnTexto(): string
    {
        $dias = (int) $this->plazo_dias;
        if ($dias > 0 && $dias % 7 === 0) {
            $semanas = intdiv($dias, 7);

            return $semanas === 1 ? '1 semana' : "{$semanas} semanas";
        }

        return $dias === 1 ? '1 día' : "{$dias} días";
    }
}
