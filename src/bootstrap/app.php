<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))

    /*
    |--------------------------------------------------------------------------
    | Routing
    |--------------------------------------------------------------------------
    */
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    /*
    | Middleware
    |--------------------------------------------------------------------------
    */
    ->withMiddleware(function (Middleware $middleware) {
        // Proxies de confianza: SOLO los que declares en TRUSTED_PROXIES.
        // Antes estaba en '*' (confiar en todos), lo que dejaba que cualquiera falsee la IP
        // con X-Forwarded-For y así se salte los límites por IP (incluido el bloqueo de login).
        // Por defecto no se confía en nadie: la IP sale de la conexión real y no se puede falsear.
        // En producción, poné acá la IP/red del reverse proxy o del túnel (ej.: "172.16.0.0/12").
        $proxiesConfig = trim((string) env('TRUSTED_PROXIES', ''));
        $middleware->trustProxies(
            at: $proxiesConfig === '*'
                ? '*'
                : array_values(array_filter(array_map('trim', explode(',', $proxiesConfig)))),
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Cada puerta manda a la suya: quien compra va a /ingresar (dentro de la tienda),
        // el equipo a /login. Antes el checkout escupía al cliente a la pantalla del panel.
        // El panel no se anuncia: fuera de la compra y «Mi cuenta», quien no inició sesión recibe 404, no la puerta.
        // La API, en cambio, contesta 401 en JSON (no 404 ni una redirección): un cliente sin token tiene que saberlo.
        $middleware->redirectGuestsTo(fn ($request) => match (true) {
            $request->routeIs('checkout*', 'cuenta.*') => route('cuenta.entrar'),
            $request->is('api/*')                      => null,
            default                                    => abort(404),
        });

        // Baja en un clic (List-Unsubscribe-Post) llega desde clientes de correo, sin sesión ni CSRF
        // Sin CSRF: llegan de afuera, sin sesión ni token.
        //  · la baja en un clic del newsletter, desde el cliente de correo
        //  · el webhook de Binance Pay — protegido por el token del pedido en la URL,
        //    y de todos modos no confirma nada por sí solo (se consulta a Binance)
        //  · el aviso de pago del Banco Económico — mismo criterio, con su secreto en la URL
        $middleware->validateCsrfTokens(except: [
            'newsletter/baja/*',
            'pedido/*/binance/aviso',
            'pagos/qr/aviso/*',
        ]);

        // Cookies que escribe el navegador (aviso de cookies y píxel de Meta): sin cifrar, o el servidor no las lee
        $middleware->encryptCookies(except: ['ab_consentimiento', '_fbp', '_fbc']);

        // Middlewares WEB
        $middleware->web(append: [
            \App\Http\Middleware\PasarClienteASuPuerta::class,   // antes que Inertia: lo que comparte ya ve la guardia correcta
            \App\Http\Middleware\GuardarAtribucion::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\SecurityHeadersMiddleware::class,
            \App\Http\Middleware\DemoReadOnly::class,
        ]);

        // Alias de middlewares (Laravel 12)
        // Laravel adelanta la revisión de sesión («auth») por encima de lo que se agrega al grupo web: sin esto, una sesión
        // vieja de cliente se revisaba antes de pasarla a su guardia y «Mi cuenta» lo mandaba a volver a entrar.
        $middleware->prependToPriorityList(
            before: \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            prepend: \App\Http\Middleware\PasarClienteASuPuerta::class,
        );

        $middleware->alias([
            'rol' => \App\Http\Middleware\RolMiddleware::class,
            // Qué parte del panel puede abrir ese rol (Usuarios y roles)
            'permiso' => \App\Http\Middleware\PermisoMiddleware::class,
            'automation' => \App\Http\Middleware\AutomationTokenMiddleware::class,
            // API de integración: permiso por ruta y registro de cada llamada
            'integracion.scope'    => \App\Http\Middleware\IntegracionScope::class,
            'integracion.registro' => \App\Http\Middleware\RegistrarSolicitudIntegracion::class,
        ]);
    })

    /*
    |--------------------------------------------------------------------------
    | Exceptions
    |--------------------------------------------------------------------------
    */
    ->withExceptions(function (Exceptions $exceptions) {
        // Todo /api responde en JSON aunque el cliente no mande Accept: application/json. Si no, un 401 de la API
        // terminaría redirigiendo a la puerta del equipo y la revelaría.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        // El panel, para quien no es del equipo: una página animada con el logo que dice que no tiene acceso, sin contar
        // qué hay detrás ni dónde se entra. Visitante: 404 (como si no existiera). Cliente con sesión, o alguien del equipo
        // sin el permiso de esa parte: 403. Si alguien del equipo pide algo que no existe, sigue viendo «no encontrado».
        $exceptions->render(function (\Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->is('admin/login', 'vendedor/login')
                || ! $request->is('admin', 'admin/*', 'vendedor', 'vendedor/*', 'dashboard', 'profile', 'register')) {
                return null;
            }
            $estado = match (true) {
                $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface => $e->getStatusCode(),
                $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException => 404,
                $e instanceof \Illuminate\Auth\Access\AuthorizationException => 403,
                default => null,
            };
            $usuario = $request->user();
            $delEquipo = $usuario && ! $usuario->esCliente();
            if (! in_array($estado, [403, 404], true) || ($estado === 404 && $delEquipo)) {
                return null;
            }

            return \Inertia\Inertia::render('Errores/AccesoRestringido')->toResponse($request)
                ->setStatusCode($estado)
                ->header('X-Robots-Tag', 'noindex, nofollow');
        });

        // La tienda: 404, 403, 419 y 429 con el layout completo (menú, carrito, pie y, si está encendida, la Navidad).
        // El panel y la API tienen su propio manejo arriba y abajo; 500 y 503 usan las páginas estáticas de
        // resources/views/errors, que no dependen de la base ni de la caché.
        $exceptions->render(function (\Throwable $e, Request $request) {
            if ($request->is('api/*', 'admin', 'admin/*', 'vendedor', 'vendedor/*', 'dashboard', 'profile', 'register')
                || $request->expectsJson() && ! $request->header('X-Inertia')) {
                return null;
            }
            $estado = match (true) {
                $e instanceof \Illuminate\Session\TokenMismatchException => 419,
                $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException => 404,
                $e instanceof \Illuminate\Auth\Access\AuthorizationException => 403,
                $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface => $e->getStatusCode(),
                default => null,
            };
            if (! in_array($estado, [403, 404, 419, 429], true)) {
                return null;
            }

            try {
                // Una ruta que no existe nunca pasa por el middleware de Inertia (solo corre en rutas encontradas):
                // se comparten a mano los mismos datos (menú, tienda, carrito y la campaña) para que el error salga completo.
                $inertia = app(\App\Http\Middleware\HandleInertiaRequests::class);
                \Inertia\Inertia::setRootView($inertia->rootView($request));
                \Inertia\Inertia::share($inertia->share($request));

                return \Inertia\Inertia::render('Errores/Tienda', ['estado' => $estado])->toResponse($request)
                    ->setStatusCode($estado)
                    ->header('X-Robots-Tag', 'noindex, nofollow');
            } catch (\Throwable) {
                return null; // si ni la página de error puede armarse, queda la estática
            }
        });

        // API de integración: todo error sale como {"error": {"code", "message", "details"}}, sin trazas ni datos internos
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! $request->is('api/v1/integration', 'api/v1/integration/*')) {
                return null;
            }
            $error = \App\Support\Integracion\ErrorApi::class;

            return match (true) {
                $e instanceof \Illuminate\Auth\AuthenticationException
                    => $error::respuesta(401, 'unauthenticated', 'Falta un token de integración válido (Authorization: Bearer <token>).'),
                $e instanceof \Illuminate\Validation\ValidationException
                    => $error::respuesta(422, 'invalid_parameters', 'Hay parámetros inválidos.', $e->errors()),
                $e instanceof \Illuminate\Http\Exceptions\ThrottleRequestsException
                    => $error::respuesta(429, 'rate_limited', 'Demasiados pedidos. Espera los segundos de Retry-After.', null, $e->getHeaders()),
                $e instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException,
                $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
                    => $error::respuesta(404, 'not_found', 'Esa ruta o ese recurso no existe en la API de integración.'),
                $e instanceof \Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException
                    => $error::respuesta(405, 'method_not_allowed', 'La API de integración es de solo lectura: solo acepta GET.'),
                $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                    => $error::respuesta($e->getStatusCode(), 'http_error', 'No se pudo atender el pedido.'),
                default
                    => $error::respuesta(500, 'server_error', 'Error interno. Ya quedó anotado; reintenta en unos minutos.'),
            };
        });
    })

    ->create();
