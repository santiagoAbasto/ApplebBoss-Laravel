<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un pago del cliente. Anulado no se borra: queda con quién, cuándo y por qué. */
class CreditoPago extends Model
{
    public const METODOS = ['efectivo' => 'Efectivo', 'qr' => 'QR', 'transferencia' => 'Transferencia', 'tarjeta' => 'Tarjeta'];

    protected $guarded = [];

    protected $casts = [
        'monto'      => 'float',
        'liquidacion' => 'boolean',
        'pagado_el'  => 'date',
        'anulado_en' => 'datetime',
    ];

    public function credito(): BelongsTo
    {
        return $this->belongsTo(Credito::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
