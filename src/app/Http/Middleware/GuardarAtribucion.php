<?php

namespace App\Http\Middleware;

use App\Support\Meta\Atribucion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Guarda en la sesión los UTMs y los IDs de anuncio con que llega una visita (ver App\Support\Meta\Atribucion). */
class GuardarAtribucion
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->hasSession() && $request->query->count() > 0) {
            Atribucion::capturar($request);
        }

        return $next($request);
    }
}
