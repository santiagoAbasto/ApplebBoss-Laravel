<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una línea de la bitácora del crédito: lo que pasó, quién y cuándo, y el próximo contacto si se acordó uno. */
class CreditoEvento extends Model
{
    public const TIPOS = [
        'creado' => 'Crédito creado', 'contrato' => 'Contrato enviado', 'firmado' => 'Contrato firmado', 'pago' => 'Pago',
        'pago_anulado' => 'Pago anulado', 'recordatorio' => 'Recordatorio', 'nota' => 'Nota', 'llamada' => 'Llamada',
        'mensaje' => 'Mensaje', 'mora' => 'Mora', 'pagado' => 'Crédito pagado', 'constancia' => 'Constancia enviada', 'traspaso' => 'Traspaso de los IMEI', 'documento' => 'Documento', 'registro' => 'Registro', 'resolucion' => 'Resolución',
        'anulacion' => 'Anulación',
    ];

    /** Los que agrega el equipo a mano */
    public const MANUALES = ['nota', 'llamada', 'mensaje'];

    protected $guarded = [];

    protected $casts = [
        'proximo_contacto' => 'date',
        'atendido_en'      => 'datetime',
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
