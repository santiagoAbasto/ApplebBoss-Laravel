<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Una cuenta de cliente sin teléfono (las que se crean con Google no lo traen) primero lo agrega: la tienda lo necesita
 * para avisar del pedido y para saber a quién le da el vale de bienvenida. Después vuelve a donde iba.
 */
class PideTelefono
{
    public function handle(Request $request, Closure $next): Response
    {
        $cliente = $request->user('cliente');
        if ($cliente && blank($cliente->telefono)) {
            redirect()->setIntendedUrl($request->isMethod('GET') ? $request->fullUrl() : url()->previous());

            return redirect()->route('cuenta.telefono');
        }

        return $next($request);
    }
}
