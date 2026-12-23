<?php

namespace App\Support;

use App\Models\ConfiguracionTienda;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * La promo de aniversario de la tienda: un día en que los equipos de proveedor ganan como mucho 30 USD, el stock
 * propio y los seminuevos bajan Bs 200, y toda la
 * tienda pública se viste de aniversario (en lugar de la Navidad) con una cuenta regresiva.
 *
 * Fases, en hora de Bolivia:
 *   anuncio  [anuncio, inicio): solo la franja con la cuenta hacia el inicio; los precios y la Navidad siguen igual.
 *   activa   [inicio, fin): precio de aniversario en todo el inventario y tema de aniversario en la tienda.
 * Fuera de eso no cambia nada. El panel nunca se viste de aniversario: es una pantalla de trabajo.
 *
 * Se programa y se apaga desde el panel: Tienda online → Aniversario (Admin\AniversarioController).
 */
class Aniversario
{
    // shortcut: las fechas por defecto son las de la promo del 23-12-2026 (dueño); para otra fecha, guardarlas en ConfiguracionTienda
    public const CLAVES = [
        'aniversario_modo'       => 'programado', // apagado | programado
        'aniversario_anuncio'    => '2026-12-22T20:00',
        'aniversario_inicio'     => '2026-12-23T09:00',
        'aniversario_fin'        => '2026-12-23T19:00',
        'aniversario_margen_usd' => '30',
        'aniversario_rebaja_propios_bs' => '200',
    ];

    public static function ajustes(): array
    {
        $a = [];
        foreach (self::CLAVES as $clave => $porDefecto) {
            $a[$clave] = ConfiguracionTienda::get($clave) ?? $porDefecto;
        }

        return $a;
    }

    /** 'anuncio', 'activa' o null. Ante cualquier falla (sin tabla, sin caché), null: la tienda se ve como siempre. */
    public static function fase(?array $ajustes = null, ?CarbonImmutable $ahora = null): ?string
    {
        try {
            $a = $ajustes ?? self::ajustes();
            if (($a['aniversario_modo'] ?? 'apagado') !== 'programado') {
                return null;
            }

            $inicio = Temporada::instante($a['aniversario_inicio'] ?? null);
            $fin = Temporada::instante($a['aniversario_fin'] ?? null);
            if (! $inicio || ! $fin || $fin->lessThanOrEqualTo($inicio)) {
                return null;
            }
            $anuncio = Temporada::instante($a['aniversario_anuncio'] ?? null) ?? $inicio;
            $ahora ??= CarbonImmutable::now();

            if ($ahora->greaterThanOrEqualTo($inicio) && $ahora->lessThan($fin)) {
                return 'activa';
            }

            return $ahora->greaterThanOrEqualTo($anuncio) && $ahora->lessThan($inicio) ? 'anuncio' : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function activa(): bool
    {
        return self::fase() === 'activa';
    }

    /** Lo más que gana un producto de proveedor durante la promo, en USD. Null si la promo no está activa. */
    public static function margenUsd(): ?float
    {
        if (! self::activa()) {
            return null;
        }
        $m = (float) (self::ajustes()['aniversario_margen_usd'] ?? 30);

        return $m >= 0 ? $m : null;
    }

    /** Cuánto baja, en Bs, el stock propio (y las unidades con margen propio) durante la promo. */
    public static function rebajaPropiosBs(): float
    {
        return max(0.0, (float) (self::ajustes()['aniversario_rebaja_propios_bs'] ?? 200));
    }

    /** La prop `aniversario` de la tienda pública: fase y horas (ISO) para la cuenta regresiva. Null en el panel. */
    public static function paraLaVista(Request $request): ?array
    {
        if (Temporada::superficie($request) !== 'publico') {
            return null;
        }

        $a = self::ajustes();
        $fase = self::fase($a);
        if ($fase === null) {
            return null;
        }

        return [
            'fase'   => $fase,
            'inicio' => Temporada::instante($a['aniversario_inicio'])->toIso8601String(),
            'fin'    => Temporada::instante($a['aniversario_fin'])->toIso8601String(),
            // El reloj del navegador puede estar corrido: la cuenta usa la diferencia contra esta hora del servidor
            'ahora'  => CarbonImmutable::now()->toIso8601String(),
            // Para el texto de la portada: «Bs 200 menos en seminuevos»
            'rebaja_propios' => self::rebajaPropiosBs(),
        ];
    }
}
