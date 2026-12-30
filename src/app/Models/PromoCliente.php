<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Una oferta para los clientes con cuenta: se muestra en «Mi cuenta» mientras esté activa y no haya vencido. */
class PromoCliente extends Model
{
    protected $table = 'promos_clientes';

    /** «Cuenta nueva»: creada hace estos días o menos. */
    public const DIAS_NUEVA = 30;

    protected $fillable = ['titulo', 'descripcion', 'codigo', 'enlace', 'boton', 'solo_nuevos', 'activa', 'vence_en'];

    protected $casts = [
        'solo_nuevos' => 'boolean',
        'activa'      => 'boolean',
        'vence_en'    => 'date',
    ];

    /** Las que hoy se ven en la tienda, para cualquiera. */
    public function scopeVigentes(Builder $q): Builder
    {
        return $q->where('activa', true)
            ->where(fn ($q) => $q->whereNull('vence_en')->orWhereDate('vence_en', '>=', today()));
    }

    /** Las que ve este cliente: las vigentes, y las de cuentas nuevas solo si la suya lo es. */
    public function scopeParaCliente(Builder $q, User $cliente): Builder
    {
        $esNueva = $cliente->created_at?->gte(now()->subDays(self::DIAS_NUEVA)) ?? false;

        return $q->vigentes()->when(! $esNueva, fn ($q) => $q->where('solo_nuevos', false));
    }

    public function vigente(): bool
    {
        return $this->activa && ($this->vence_en === null || $this->vence_en->gte(today()));
    }
}
