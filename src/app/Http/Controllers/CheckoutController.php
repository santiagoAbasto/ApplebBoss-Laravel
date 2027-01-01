<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use App\Support\Checkout\ConfirmadorDePago;
use App\Support\Checkout\CreadorDePedido;
use App\Support\Checkout\Entrega;
use App\Support\Pagos\MetodosDePago;
use App\Support\Pagos\BinancePay;
use App\Support\Pagos\CobroDetectado;
use App\Support\Pagos\CobroQr;
use App\Support\Pagos\Libelula;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RedirigeAlPedido;

/**
 * El checkout de la tienda.
 *
 * El navegador solo dice QUÉ quiere comprar: el precio, la disponibilidad y el costo de envío
 * los pone el servidor. El pedido avanza recién cuando el pago está confirmado.
 */
class CheckoutController extends Controller
{
    private const PEDIDOS_ABIERTOS = 3;

    private const EQUIPOS_POR_PEDIDO = 10;

    /** Pantalla de datos + entrega. El carrito se resuelve contra el inventario. */
    public function mostrar(Request $request): Response
    {
        return Inertia::render('Store/Checkout', [
            'entrega'  => $opciones = Entrega::opciones(),
            // La tabla de costos solo viaja si el envío se está ofreciendo de verdad
            'destinos' => in_array(Entrega::ENVIO, array_column($opciones, 'valor'), true) ? Entrega::destinos() : [],
            'metodos'  => MetodosDePago::disponibles(),
            'mapa'     => $this->mapa(),
            'factura'  => config('pagos.factura'),
            // Vale de bienvenida de la cuenta: se aplica solo al confirmar (ValeBienvenida); acá se muestra la cuenta
            'vale'     => \App\Support\ValeBienvenida::paraCheckout($request->user('cliente')),
            // Ya dio estos datos al crear la cuenta: no se los volvemos a pedir (el invitado los escribe)
            'cliente'  => [
                'nombre'   => $request->user()?->name,
                'email'    => $request->user()?->email,
                'telefono' => $request->user()?->telefono,
            ],
        ]);
    }

    /** Google Maps para marcar el delivery. Null sin clave: el checkout usa el mapa de respaldo. */
    private function mapa(): ?array
    {
        if (blank(config('services.google_maps.clave'))) {
            return null;
        }
        $a = (array) config('envios.delivery.area');

        return [
            'clave'  => config('services.google_maps.clave'),
            'mapaId' => config('services.google_maps.mapa_id'),
            'area'   => ['north' => $a['lat_max'], 'south' => $a['lat_min'], 'east' => $a['lng_max'], 'west' => $a['lng_min']],
        ];
    }

    /** Crea el pedido con los precios del servidor y manda a pagar. */
    public function guardar(Request $request): RedirigeAlPedido
    {
        $datos = $request->validate([
            'claves'             => ['required', 'array', 'min:1', 'max:50'],
            'claves.*'           => ['string', 'max:60'],
            'nombre_cliente'     => ['required', 'string', 'max:120'],
            'email_cliente'      => ['required', 'email:rfc', 'max:150'],
            'telefono_cliente'   => ['required', 'string', 'max:30', 'regex:/^\+?[\d\s\-().]{7,30}$/'],
            'factura'            => ['boolean'],
            'documento'          => ['nullable', 'required_if_accepted:factura', 'string', 'max:30', 'regex:/(\d\D*){5}/'],
            'razon_social'       => ['nullable', 'required_if_accepted:factura', 'string', 'max:150'],
            // Solo lo que se está ofreciendo: sin forma de cobrar a distancia no hay envío ni delivery
            'tipo_entrega'       => ['required', Rule::in(Entrega::valores())],
            'envio_departamento' => ['nullable', 'string', 'max:40'],
            'envio_ciudad'       => ['nullable', 'string', 'max:80'],
            'envio_zona'         => ['nullable', 'string', 'max:80'],
            'envio_barrio'       => ['nullable', 'string', 'max:80'],
            'envio_direccion'    => ['nullable', 'string', 'max:200'],
            'envio_referencia'   => ['nullable', 'string', 'max:200'],
            'envio_lat'          => ['nullable', 'numeric', 'between:-90,90', 'required_with:envio_lng'],
            'envio_lng'          => ['nullable', 'numeric', 'between:-180,180', 'required_with:envio_lat'],
            'envio_destinatario' => ['nullable', 'string', 'max:120'],
            'envio_telefono'     => ['nullable', 'string', 'max:30'],
            'metodo_pago'        => ['required', Rule::in(MetodosDePago::valores())],
            'notas_cliente'      => ['nullable', 'string', 'max:500'],
        ], [
            'documento.required_if_accepted'    => 'Escribe el CI o NIT para tu factura.',
            'documento.regex'                   => 'Revisa el CI o NIT: le faltan números.',
            'razon_social.required_if_accepted' => 'Escribe a nombre de quién va la factura.',
        ]);

        // «Pago al retirar» con algo que llega a una casa es imposible: el cliente nunca pasa por la tienda.
        if (Entrega::aDomicilio($datos['tipo_entrega']) && $datos['metodo_pago'] === MetodosDePago::EFECTIVO_TIENDA) {
            throw ValidationException::withMessages([
                'metodo_pago' => 'El pago al retirar solo vale si recoges el equipo en la tienda. Para un envío o un delivery, elige otra forma de pago.',
            ]);
        }

        // Si eligió envío, la dirección es obligatoria
        if ($datos['tipo_entrega'] === Entrega::ENVIO) {
            $request->validate([
                'envio_departamento' => ['required', 'string', 'max:40'],
                'envio_ciudad'       => ['required', 'string', 'max:80'],
                'envio_direccion'    => ['required', 'string', 'max:200'],
            ], [], ['envio_departamento' => 'departamento', 'envio_ciudad' => 'ciudad', 'envio_direccion' => 'dirección']);
        }

        // El delivery llega a una puerta de Cochabamba: sin zona, barrio y dirección el repartidor no la encuentra
        if ($datos['tipo_entrega'] === Entrega::DELIVERY) {
            $request->validate([
                'envio_zona'      => ['required', 'string', 'max:80'],
                'envio_barrio'    => ['required', 'string', 'max:80'],
                'envio_direccion' => ['required', 'string', 'max:200'],
            ], [], ['envio_zona' => 'zona', 'envio_barrio' => 'barrio', 'envio_direccion' => 'dirección']);

            if (isset($datos['envio_lat'], $datos['envio_lng'])
                && ! Entrega::dentroDelDelivery((float) $datos['envio_lat'], (float) $datos['envio_lng'])) {
                throw ValidationException::withMessages([
                    'envio_lat' => 'Ese punto del mapa queda fuera del área de delivery en Cochabamba. Para otra ciudad, elige «Envío al interior».',
                ]);
            }
        }

        // Cada pedido abierto aparta equipos: sin un tope, una sola cuenta podría vaciar la tienda sin pagar nada
        $abiertos = Pedido::where($request->user() ? ['user_id' => $request->user()->id] : ['email_cliente' => $datos['email_cliente']])
            ->whereIn('estado', [Pedido::PENDIENTE_PAGO, Pedido::PAGO_EN_REVISION])->count();
        if ($abiertos >= self::PEDIDOS_ABIERTOS || count($datos['claves']) > self::EQUIPOS_POR_PEDIDO) {
            throw ValidationException::withMessages(['carrito' => $abiertos >= self::PEDIDOS_ABIERTOS
                ? "Ya tienes {$abiertos} pedidos esperando el pago. Complétalos desde «Mi cuenta» o escríbenos por WhatsApp para cancelar alguno."
                : 'Para llevar más de ' . self::EQUIPOS_POR_PEDIDO . ' productos en un pedido, escríbenos por WhatsApp y te lo preparamos.']);
        }

        $pedido = CreadorDePedido::crear($datos['claves'], $datos + ['atribucion' => \App\Support\Meta\Atribucion::paraPedido($request)]);
        // Para el embudo de Tienda online → Tráfico: solo que hubo un pedido y cómo se pagará, nunca quién
        \App\Support\Trafico\Medicion::registrar($request, 'pedido_creado', '/checkout', $pedido->metodo_pago);

        // Si queda otro equipo igual en stock, sale a la vista ahora y no en el próximo repaso
        defer(fn () => \App\Support\TiendaSoloDisponible::unificar());

        // Página nueva y no navegación interna: el enlace lleva el código privado y no debe verlo ninguna herramienta de medición
        return Inertia::location(route('checkout.pago', [
            'codigo' => $pedido->codigo,
            't'      => $pedido->token_seguimiento,
        ]));
    }

    /** Pantalla de pago: pasarela de Libélula, QR del banco o datos para transferir. */
    public function pago(Request $request, string $codigo): Response|RedirectResponse
    {
        $pedido = $this->pedidoDelCliente($request, $codigo);

        // Libélula cobra en su propia pantalla: se registra la deuda y se manda al cliente allá.
        // El id de la transacción se guarda para poder reconciliar después contra la pasarela.
        if ($pedido->metodo_pago === MetodosDePago::LIBELULA && ! $pedido->pagoConfirmado() && Libelula::disponible()) {
            $deuda = Libelula::registrarDeuda($pedido);

            if ($deuda) {
                $pedido->forceFill(['pago_referencia' => $deuda['id_transaccion']])->save();

                return redirect()->away($deuda['url']);
            }
        }

        $binance = $pedido->metodo_pago === MetodosDePago::BINANCE_PAY && ! $pedido->pagoConfirmado() && BinancePay::disponible()
            ? BinancePay::datosDePago($pedido) : null;

        $qr = $pedido->metodo_pago === MetodosDePago::QR_BANECO ? CobroQr::imagen($pedido) : null;

        return Inertia::render('Store/Pago', [
            'pedido'        => $pedido->paraElCliente(),
            'token'         => $pedido->token_seguimiento,
            'qr'            => $qr,
            'transferencia' => MetodosDePago::datosDeTransferencia(),
            'binance'       => $binance ? $binance + ['detecta' => BinancePay::detecta()] : null,
            'metodo'        => $pedido->metodo_pago,
        ]);
    }

    /** El cliente avisa que pagó y (opcional) sube su comprobante. */
    public function reportarPago(Request $request, string $codigo): RedirectResponse
    {
        $pedido = $this->pedidoDelCliente($request, $codigo);

        $request->validate([
            'referencia'  => ['nullable', 'string', 'max:80'],
            'comprobante' => ['nullable', 'required_without:referencia', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], ['comprobante.required_without' => 'Sube la captura del pago o escribe el número de la transacción.']);

        $ruta = null;
        if ($request->hasFile('comprobante')) {
            // Disco privado: el comprobante no se sirve público
            $ruta = $request->file('comprobante')->store('comprobantes', 'local');
        }

        ConfirmadorDePago::marcarEnRevision($pedido, $ruta, $request->input('referencia'));

        return back()->with('success', 'Recibimos tu comprobante. Lo verificamos y te avisamos.');
    }

    /**
     * Estado del pago para que la pantalla se actualice sola.
     * Si el pedido tiene un QR abierto, le pregunta al banco y confirma automáticamente.
     */
    public function estado(Request $request, string $codigo): JsonResponse
    {
        $pedido = $this->pedidoDelCliente($request, $codigo);

        $pedido = rescue(fn () => CobroQr::revisar($pedido), $pedido, report: false); // si el banco falla, la página vuelve a preguntar

        return response()->json([
            'estado'          => $pedido->estado,
            'etiqueta'        => $pedido->etiqueta(),
            'pago_confirmado' => $pedido->pagoConfirmado(),
        ]);
    }

    /**
     * El aviso de pago de Libélula.
     *
     * Libélula avisa con un GET sin firma ni secreto (manual v2.145, pág. 15), y el cliente
     * ve ese identificador en su navegador. Así que acá NO se confirma nada por recibir el
     * aviso: se le vuelve a preguntar a Libélula si ese pago existe y por cuánto. El token
     * del pedido en la URL es solo para saber de qué pedido hablamos, no es la prueba.
     */
    public function avisoLibelula(Request $request, string $codigo): RedirectResponse
    {
        $pedido = $this->pedidoDelCliente($request, $codigo);

        $idTransaccion = (string) $request->query('transaction_id', $pedido->pago_referencia);

        if ($pedido->pagoConfirmado()) {
            return redirect()->route('seguimiento.ver', ['codigo' => $pedido->codigo, 't' => $pedido->token_seguimiento]);
        }

        // Un pago sirve para un solo pedido: el cliente ve este identificador y podría repetirlo en otro
        $yaUsado = Pedido::whereKeyNot($pedido->id)->where(fn ($q) => $q->where('cobro_id', $idTransaccion)
            ->orWhere(fn ($q) => $q->where('pago_referencia', $idTransaccion)->whereNotNull('pago_confirmado_en')))->exists();

        // La única fuente de verdad: preguntarle a Libélula con el appkey del servidor
        if (! $yaUsado && Libelula::confirmoElPago($idTransaccion, (float) $pedido->total)) {
            CobroDetectado::aplicar($pedido, $idTransaccion, (float) $pedido->total, 'BOB', null, [], MetodosDePago::LIBELULA);

            return redirect()->route('seguimiento.ver', ['codigo' => $pedido->codigo, 't' => $pedido->token_seguimiento]);
        }

        // Todavía no figura pagado: puede tardar horas si pagó por banco o PagosNet
        return redirect()->route('checkout.pago', ['codigo' => $pedido->codigo, 't' => $pedido->token_seguimiento])
            ->with('error', 'Todavía no vemos tu pago acreditado. Si ya pagaste, dale unos minutos y vuelve a esta página.');
    }

    /**
     * El webhook de Binance Pay.
     *
     * Binance sí firma su webhook, a diferencia de Libélula. Aun así se trata como un
     * aviso: lo único que confirma el pedido es preguntarle a Binance por el estado de
     * la orden. Si la verificación de la firma tuviera un error sutil, nadie podría
     * llevarse un equipo gratis por eso.
     */
    public function avisoBinance(Request $request, string $codigo): JsonResponse
    {
        $pedido = $this->pedidoDelCliente($request, $codigo);

        if (! $pedido->pagoConfirmado() && $orden = BinancePay::ordenPagada($pedido)) {
            CobroDetectado::aplicar($pedido, $orden['transactionId'] ?? null, (float) $pedido->pago_monto_usdt, 'USDT', null, [], MetodosDePago::BINANCE_PAY);
        }

        // Binance espera este acuse; si no lo recibe, reintenta
        return response()->json(['returnCode' => 'SUCCESS', 'returnMessage' => null]);
    }

    /**
     * El aviso de pago del Banco Económico (notifyPaymentQR).
     *
     * Opcional: solo adelanta la confirmación unos segundos. El secreto de la URL evita que cualquiera la llame, y aun
     * así no se le cree: del aviso se toma el id del QR y se le pregunta al banco.
     */
    public function avisoQr(Request $request, string $secreto): JsonResponse
    {
        $esperado = (string) config('pagos.baneco.secreto_aviso');
        abort_unless($esperado !== '' && hash_equals($esperado, $secreto), 404);

        $qrId   = $request->input('payment.qrId') ?? $request->input('qrId');
        $pedido = is_scalar($qrId) ? Pedido::where('cobro_id', (string) $qrId)->first() : null;
        if ($pedido) {
            rescue(fn () => CobroQr::revisar($pedido), report: false); // si falla, lo recupera la revisión de cada minuto
        }

        return response()->json(['responseCode' => 0, 'message' => '']);
    }

    /** Busca el pedido y comprueba que quien pregunta es su dueño: solo con el token. El código es correlativo y un correo se conoce. */
    private function pedidoDelCliente(Request $request, string $codigo): Pedido
    {
        $pedido = Pedido::with(['items', 'eventos'])->where('codigo', $codigo)->firstOrFail();

        $token = $request->query('t', $request->input('t', ''));
        abort_unless(is_string($token) && $token !== '' && hash_equals($pedido->token_seguimiento, $token), 404);

        return $pedido;
    }
}
