<?php

namespace App\Http\Middleware;

use App\Models\ConfiguracionTienda;
use App\Models\NavMenuItem;
use App\Models\StoreLocation;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        if (app()->environment(['local', 'testing'])) {
            return null;
        }

        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    /** Whitelist explícita de settings públicos — NUNCA exponer API keys, tokens, SMTP, secretos internos. */
    private static function publicStoreSettings(): array
    {
        // La ciudad y la dirección salen del local principal (Tienda online → Ubicaciones), no de Configuración
        $local = static::localPrincipal();

        return [
            // El WhatsApp y la identidad de la tienda: Tienda online → Configuración, en una sola consulta
            ...ConfiguracionTienda::paraLaTienda(),
            'tienda_local'       => $local !== null,
            'tienda_direccion'   => $local?->address,
            'tienda_mapa'        => $local?->map_link_url,
            'tienda_ciudad'      => $local?->city ?: 'Cochabamba',
            'tienda_pais'        => $local?->country ?: 'Bolivia',
            // El título y la descripción de cada página los resuelve App\Support\Seo y se escriben en el HTML del
            // servidor (app.blade.php): no salen por acá.
            // Newsletter: solo textos del formulario. Remitente, reply-to y SMTP nunca salen al frontend.
            'newsletter_enabled'    => ConfiguracionTienda::get('newsletter_enabled', '1') !== '0',
            'newsletter_titulo'     => ConfiguracionTienda::get('newsletter_titulo'),
            'newsletter_subtitulo'  => ConfiguracionTienda::get('newsletter_subtitulo'),
            'newsletter_boton'      => ConfiguracionTienda::get('newsletter_boton'),
            // Google Analytics y Clarity (Tienda online → Tráfico): sus ID son públicos; cargan solo con el consentimiento
            'medicion' => [
                'ga4'     => ConfiguracionTienda::get('medicion_ga4'),
                'clarity' => ConfiguracionTienda::get('medicion_clarity'),
                // Píxel de Meta: público como los otros dos; carga solo si el visitante acepta publicidad
                'meta'    => \App\Support\Meta\Conversiones::pixelId(),
            ],
        ];
    }

    /** Lo justo del cliente para la tienda: el saludo y cuántas ofertas lo esperan en «Mi cuenta». */
    protected static function clienteDeLaTienda(Request $request): ?array
    {
        $c = $request->user('cliente');

        return $c ? [
            'name'   => $c->name,
            'promos' => \App\Models\PromoCliente::paraCliente($c)->count(),
        ] : null;
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            // El botón de «entrar con Google» solo se dibuja si hay credenciales cargadas
            'googleLogin' => \App\Http\Controllers\Tienda\GoogleLoginController::configurado(),
            'auth' => [
                // Dos sesiones que no se pisan: `user` es el equipo (panel) y `cliente` quien compra (tienda)
                'user' => $request->user('web'),
                'cliente' => fn () => static::clienteDeLaTienda($request),
                // Qué módulos del panel abre su rol: el menú esconde lo que el servidor va a rechazar igual
                'permisos' => fn () => $request->user('web')
                    ? \App\Models\Role::mapa()[$request->user('web')->rol ?? ''] ?? ($request->user('web')->rol === 'admin' ? ['*'] : [])
                    : [],
            ],
            // Para mostrar cada precio en Bs y en USDT. Null si no se pudo saber la tasa:
            // en ese caso la tienda muestra solo bolivianos, nunca una conversión inventada.
            // Para invitar a crear cuenta: el título de la oferta que verá al entrar (la de bienvenida primero), sin el código
            'ofertaNueva' => fn () => $request->user('cliente') || $request->user('web') ? null
                : \App\Models\PromoCliente::vigentes()->orderByDesc('solo_nuevos')->latest('id')->value('titulo'),
            // Vale de bienvenida: null si está apagado, si es del equipo o si esta cuenta ya lo usó; el código es solo el de esta cuenta
            'valeBienvenida' => fn () => \App\Support\ValeBienvenida::paraLaVista($request),
            'tipoCambio' => fn () => \App\Support\Pagos\TipoDeCambio::paraLaVista(),
            'tienda'  => fn () => static::publicStoreSettings(),
            // Campaña de Navidad: null si está apagada o no corresponde a esta superficie (App\Support\Temporada)
            'temporada' => fn () => \App\Support\Temporada::paraLaVista($request),
            // Promo de aniversario: fase (anuncio | activa) y horas para la cuenta regresiva; null fuera de la promo o en el panel
            'aniversario' => fn () => \App\Support\Aniversario::paraLaVista($request),
            // Año Nuevo: cuenta hacia el 2027 y si a esta IP le toca la bienvenida (una sola vez); null fuera del tema o en el panel
            'anoNuevo' => fn () => \App\Support\AnoNuevo::paraLaVista($request),
            'navMenu' => fn () => static::navMenuData(),
            // Contadores del menú del panel (solo para administradores): solicitudes de Trade-In y de servicio técnico sin responder
            'avisosAdmin' => fn () => $request->user('web')?->rol === 'admin' ? static::avisosAdmin() : null,
            // Páginas informativas activas (Nosotros, Garantía…) para el pie de página: solo título y dirección
            'paginas' => fn () => static::paginasData(),
            // Metaetiquetas de la página pública actual (null en admin). Se evalúa después del controlador.
            'seo'     => fn () => app(\App\Support\Seo::class)->resolve($request),
            'flash'   => fn () => $request->hasSession() ? [
                'success' => $request->session()->get('success'),
                'error'   => $request->session()->get('error'),
            ] : [],
        ];
    }

    private static function avisosAdmin(): array
    {
        try {
            return [
                'trade_in'           => \App\Models\TradeInSolicitud::where('estado', 'nuevo')->count(),
                'solicitud_servicio' => \App\Models\SolicitudServicio::where('estado', 'nuevo')->count(),
            ];
        } catch (\Throwable) {
            return [];
        }
    }

    private static function localPrincipal(): ?StoreLocation
    {
        try {
            return StoreLocation::principal();
        } catch (\Throwable) {
            return null;
        }
    }

    private static function paginasData(): array
    {
        try {
            return \App\Models\Page::active()->orderBy('sort_order')->get(['slug', 'title'])
                ->map(fn ($p) => ['title' => $p->title, 'href' => '/paginas/' . $p->slug])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    private static function navMenuData(): array
    {
        try {
            return [
                'header' => NavMenuItem::serializeSlot('header'),
                'footer' => NavMenuItem::serializeSlot('footer'),
                'mobile' => NavMenuItem::serializeSlot('mobile'),
            ];
        } catch (\Throwable) {
            // Table may not exist yet (first deploy before migration)
            return ['header' => [], 'footer' => [], 'mobile' => []];
        }
    }
}
