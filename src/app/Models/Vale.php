<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * El vale de bienvenida de una cuenta de cliente. Las reglas (quién lo tiene, cuándo se usa, a qué aplica) viven en
 * App\Support\ValeBienvenida; acá solo están los datos. Nada se asigna en masa: el canje lo escribe esa clase.
 */
class Vale extends Model
{
    protected $table = 'vales_bienvenida';

    protected $guarded = ['*'];

    protected $casts = [
        'monto'       => 'decimal:2',
        'canjeado_en' => 'datetime',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
