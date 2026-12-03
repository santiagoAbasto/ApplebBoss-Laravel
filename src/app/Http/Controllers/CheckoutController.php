<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use App\Support\Checkout\ConfirmadorDePago;
use App\Support\Checkout\CreadorDePedido;
use App\Support\Checkout\Entrega;
use App\Support\Pagos\MetodosDePago;
use App\Support\Pagos\BinancePay;
use App\Support\Pagos\Libelula;
use App\Support\Pagos\PasarelaBnb;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * El checkout de la tienda.
 *
 * El navegador solo dice QUÉ quiere comprar: el precio, la disponibilidad y el costo de envío
 * los pone el servidor. El pedido avanza recién cuando el pago está confirmado.
 */
class CheckoutController extends Controller
{
    /** Pantalla de datos + entrega. El carrito se resuelve contra el inventario. */
    public function mostrar(Request $request): Response
    {
        return Inertia::render('Store/Checkout', [
            'entrega'  => $opciones = Entrega::opciones(),
            // La tabla de costos solo viaja si el envío se está ofreciendo de verdad
            'destinos' => in_array(Entrega::ENVIO, array_column($opciones, 'valor'), true) ? Entrega::destinos() : [],
            'metodos'  => MetodosDePago::disponibles(),
            // Ya dio estos datos al crear la cuenta: no se los volvemos a pedir (el invitado los escribe)
            'cliente'  => [
                'nombre'   => $request->user()?->name,
                'email'    => $request->user()?->email,
                'telefono' => $request->user()?->telefono,
            ],
        ]);
    }

    /** Crea el pedido con los precios del servidor y manda a pagar. */
    public function guardar(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'claves'             => ['required', 'array', 'min:1', 'max:50'],
            'claves.*'           => ['string', 'max:60'],
            'nombre_cliente'     => ['required', 'string', 'max:120'],
            'email_cliente'      => ['required', 'email:rfc', 'max:150'],
            'telefono_cliente'   => ['required', 'string', 'max:30', 'regex:/^\+?[\d\s\-().]{7,30}$/'],
            'documento'          => ['nullable', 'string', 'max:30'],
            'razon_social'       => ['nullable', 'string', 'max:150'],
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

        $pedido = CreadorDePedido::crear($datos['claves'], $datos + ['atribucion' => \App\Support\Meta\Atribucion::paraPedido($request)]);
        // Para el embudo de Tienda online → Tráfico: solo que hubo un pedido y cómo se pagará, nunca quién
        \App\Support\Trafico\Medicion::registrar($request, 'pedido_creado', '/checkout', $pedido->metodo_pago);

        return redirect()->route('checkout.pago', [
            'codigo' => $pedido->codigo,
            't'      => $pedido->token_seguimiento,
        ]);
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

        // Binance Pay: si la API atiende, cobra en su propia pantalla como Libélula. Si no (el
        // servidor está donde Binance no opera), el cliente paga al Pay ID desde su app.
        $binance = null;
        if ($pedido->metodo_pago === MetodosDePago::BINANCE_PAY && ! $pedido->pagoConfirmado() && BinancePay::disponible()) {
            $orden = BinancePay::crearOrden($pedido);

            if ($orden) {
                $pedido->forceFill(['pago_referencia' => $orden['prepay_id']])->save();

                return redirect()->away($orden['url']);
            }

            $binance = BinancePay::datosManuales($pedido);
        }

        $qr = null;
        if ($pedido->metodo_pago === MetodosDePago::QR_BNB && ! $pedido->pagoConfirmado() && PasarelaBnb::disponible()) {
            $generado = PasarelaBnb::generarQr($pedido);
            if ($generado) {
                $pedido->forceFill(['pago_referencia' => $generado['qr_id']])->save();
                $qr = $generado['imagen'];
            }
        }

        return Inertia::render('Store/Pago', [
            'pedido'        => $pedido->paraElCliente(),
            'token'         => $pedido->token_seguimiento,
            'qr'            => $qr,
            'transferencia' => MetodosDePago::datosDeTransferencia(),
            'binance'       => $binance,
            'metodo'        => $pedido->metodo_pago,
        ]);
    }

    /** El cliente avisa que pagó y (opcional) sube su comprobante. */
    public function reportarPago(Request $request, string $codigo): RedirectResponse
    {
        $pedido = $this->pedidoDelCliente($request, $codigo);

        $request->validate([
            'referencia'  => ['nullable', 'string', 'max:80'],
            'comprobante' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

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
     * Si el pago es por QR del BNB, le pregunta al banco y confirma automáticamente.
     */
    public function estado(Request $request, string $codigo): JsonResponse
    {
        $pedido = $this->pedidoDelCliente($request, $codigo);

        if (! $pedido->pagoConfirmado()
            && $pedido->metodo_pago === MetodosDePago::QR_BNB
            && $pedido->pago_referencia
            && PasarelaBnb::disponible()) {
            if (PasarelaBnb::consultarEstado($pedido->pago_referencia) === PasarelaBnb::PAGADO) {
                $pedido = ConfirmadorDePago::confirmar($pedido, $pedido->pago_referencia, null, MetodosDePago::QR_BNB);
            }
        }

        return response()->json([
            'estado'          => $pedido->estado,
            'etiqueta'        => $pedido->etiqueta(),
            'pago_confirmado' => $pedido->pagoConfirmado(),
        ]);
    }

    /**
     * Busca el pedido y comprueba que quien pregunta es su dueño.
     * Sin el token (o el correo correcto) no se abre: los pedidos son privados.
     */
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

        // La única fuente de verdad: preguntarle a Libélula con el appkey del servidor
        if (Libelula::confirmoElPago($idTransaccion, (float) $pedido->total)) {
            ConfirmadorDePago::confirmar($pedido, $idTransaccion, null, MetodosDePago::LIBELULA);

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

        if (! $pedido->pagoConfirmado() && BinancePay::confirmoElPago($pedido)) {
            ConfirmadorDePago::confirmar($pedido, $pedido->pago_referencia, null, MetodosDePago::BINANCE_PAY);
        }

        // Binance espera este acuse; si no lo recibe, reintenta
        return response()->json(['returnCode' => 'SUCCESS', 'returnMessage' => null]);
    }

    private function pedidoDelCliente(Request $request, string $codigo): Pedido
    {
        $pedido = Pedido::with(['items', 'eventos'])->where('codigo', $codigo)->firstOrFail();

        $token = (string) $request->query('t', $request->input('t', ''));
        $email = mb_strtolower(trim((string) $request->input('email', '')));

        $esDueño = ($token !== '' && hash_equals($pedido->token_seguimiento, $token))
            || ($email !== '' && hash_equals(mb_strtolower($pedido->email_cliente), $email));

        abort_unless($esDueño, 404);

        return $pedido;
    }
}
