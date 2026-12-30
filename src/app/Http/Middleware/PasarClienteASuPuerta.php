<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las sesiones de cliente abiertas antes de separar las guardias quedaron en `web`, la del equipo. Ahí un cliente no
 * abre nada y además tapa la puerta del panel (/admin/login lo veía «ya adentro» y lo mandaba a «Mi cuenta»).
 * Si aparece una, se pasa a la guardia `cliente` sin pedirle que vuelva a entrar.
 */
class PasarClienteASuPuerta
{
    public function handle(Request $request, Closure $next): Response
    {
        $web = Auth::guard('web');

        if ($web->user()?->esCliente()) {
            $user = $web->user();
            $recordar = $request->cookies->has($web->getRecallerName());

            $web->logoutCurrentDevice();   // sin rotar el token de «recordarme»: las otras sesiones del cliente siguen
            Auth::guard('cliente')->login($user, $recordar);
        }

        return $next($request);
    }
}
