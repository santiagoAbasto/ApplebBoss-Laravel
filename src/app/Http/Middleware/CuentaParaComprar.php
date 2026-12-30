<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Comprar pide cuenta, salvo que el dueño encienda la compra como invitado (CHECKOUT_COMPRA_INVITADO, apagada por
 * defecto). Con el invitado, el pedido queda sin cuenta y solo se abre con su token de seguimiento: nadie ve un
 * pedido ajeno por saber el código.
 */
class CuentaParaComprar
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('envios.compra_invitado')) {
            Auth::shouldUse('cliente');   // si trae cuenta, el pedido queda en la del cliente, nunca en la del equipo

            return $next($request);
        }

        return app(Authenticate::class)->handle($request, $next, 'cliente');
    }
}
