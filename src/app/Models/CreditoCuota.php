<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una cuota del cronograma, desde la 1 (la que se paga al firmar, si la hay). `pagado` lo reparte Credito::recalcular(). */
class CreditoCuota extends Model
{
    protected $guarded = [];

    protected $casts = [
        'numero'         => 'integer',
        'vence_el'       => 'date',
        'pagada_el'      => 'date',
        'capital'        => 'float',
        'interes'        => 'float',
        'monto'          => 'float',
        'saldo_restante' => 'float',
        'pagado'         => 'float',
    ];

    public function credito(): BelongsTo
    {
        return $this->belongsTo(Credito::class);
    }

    public function pendiente(): float
    {
        return round(max(0, $this->monto - $this->pagado), 2);
    }
}
