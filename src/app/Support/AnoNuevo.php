<?php

namespace App\Support;

use App\Models\ConfiguracionTienda;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Tema de «Feliz Año Nuevo»: la tienda pública se viste de fiesta (franja con la cuenta hacia el 2027, fuegos,
 * saludo del inicio) y cada visitante ve UNA vez la bienvenida animada. Mientras está prendido reemplaza a la
 * Navidad en la tienda, como hizo el aniversario; al terminar, la tienda vuelve sola a como estaba. El panel no cambia.
 *
 * Igual que la Navidad y el aniversario: claves en `configuracion_tienda`, hora de Bolivia, intervalo [inicio, fin)
 * contra el reloj del servidor, sin cron. Se prende, se apaga y se cambian sus fechas en Tienda online → Temas de temporada.
 *
 * La bienvenida no se repite: el navegador la recuerda (localStorage) y el servidor recuerda la IP, guardada como
 * HMAC-SHA256 con la clave de la app (nunca la IP en texto) en la caché, que vence al terminar el tema.
 */
class AnoNuevo
{
    // Fechas del Año Nuevo 2027 pedidas por el dueño; se cambian y se apagan en Tienda online → Temas de temporada
    public const CLAVES = [
        'anonuevo_modo'   => 'programado', // apagado | programado
        'anonuevo_inicio' => '2026-12-31T00:00',
        'anonuevo_fin'    => '2027-01-09T00:00', // exclusivo: una semana más, hasta el viernes 08-01 a las 23:59 (dueño, 02-01)
    ];

    public const MEDIANOCHE = '2027-01-01T00:00';

    // Pago, pedido, seguimiento y cuenta: ahí la bienvenida estorba (ni se muestra ni gasta el «ya la vio» de la IP)
    private const SIN_BIENVENIDA = ['checkout*', 'pago.*', 'seguimiento*', 'carrito.*', 'cuenta.*', 'login', 'password.*'];

    public static function ajustes(): array
    {
        $a = [];
        foreach (self::CLAVES as $clave => $porDefecto) {
            $a[$clave] = ConfiguracionTienda::get($clave) ?? $porDefecto;
        }

        return $a;
    }

    /** ¿Está prendido en este instante? Ante cualquier falla (sin tabla, sin caché), no: la tienda se ve como siempre. */
    public static function activa(?array $ajustes = null, ?CarbonImmutable $ahora = null): bool
    {
        try {
            $a = $ajustes ?? self::ajustes();
            if (($a['anonuevo_modo'] ?? 'apagado') !== 'programado') {
                return false;
            }
            $inicio = Temporada::instante($a['anonuevo_inicio'] ?? null);
            $fin = Temporada::instante($a['anonuevo_fin'] ?? null);
            if (! $inicio || ! $fin || $fin->lessThanOrEqualTo($inicio)) {
                return false;
            }
            $ahora ??= CarbonImmutable::now();

            return $ahora->greaterThanOrEqualTo($inicio) && $ahora->lessThan($fin);
        } catch (\Throwable) {
            return false;
        }
    }

    /** La prop `anoNuevo` de la tienda pública. Null en el panel o fuera del tema. */
    public static function paraLaVista(Request $request): ?array
    {
        if (Temporada::superficie($request) !== 'publico') {
            return null;
        }
        $a = self::ajustes();
        if (! self::activa($a)) {
            return null;
        }

        return [
            'medianoche' => Temporada::instante(self::MEDIANOCHE)->toIso8601String(),
            'fin'        => Temporada::instante($a['anonuevo_fin'])->toIso8601String(),
            // El reloj del navegador puede estar corrido: la cuenta usa la diferencia contra esta hora del servidor
            'ahora'      => CarbonImmutable::now()->toIso8601String(),
            'bienvenida' => self::primeraVez($request, Temporada::instante($a['anonuevo_fin'])),
        ];
    }

    /**
     * true solo la primera vez que esta IP pide una página donde la bienvenida cabe. `Cache::add` escribe y contesta
     * en un paso: dos pestañas a la vez no la ven las dos.
     */
    private static function primeraVez(Request $request, CarbonImmutable $fin): bool
    {
        if ($request->routeIs(...self::SIN_BIENVENIDA) || ! $request->ip()) {
            return false;
        }

        try {
            return Cache::add(self::claveDeIp($request->ip()), 1, $fin->addDay());
        } catch (\Throwable) {
            return false; // sin caché no se arriesga a repetirla: la recuerda el navegador
        }
    }

    public static function claveDeIp(string $ip): string
    {
        return 'anonuevo:ip:' . hash_hmac('sha256', $ip, (string) config('app.key'));
    }
}
