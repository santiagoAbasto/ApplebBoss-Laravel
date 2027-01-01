<?php

namespace App\Support\Checkout;

use App\Models\CatalogoPublicacion;
use App\Models\Pedido;
use App\Support\InventarioCatalogo;
use App\Support\ValeBienvenida;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Arma un pedido a partir de lo que el navegador dice que tiene en el carrito.
 *
 * Del navegador solo se acepta QUÉ producto y CUÁNTOS: el precio, la disponibilidad y el costo
 * de envío los resuelve el servidor mirando el inventario. Si algo ya no está, el pedido no se
 * crea y se le dice al cliente exactamente qué se cayó.
 */
class CreadorDePedido
{
    /**
     * @param  array  $claves   claves del carrito, con forma "tipo:id"
     * @param  array  $datos    datos validados del formulario de checkout
     * @throws ValidationException si algo del carrito ya no se puede vender
     */
    public static function crear(array $claves, array $datos): Pedido
    {
        $claves = array_values(array_unique(array_filter($claves, 'is_string')));

        // De a uno en toda la tienda: el código es correlativo, y dos compras del mismo equipo se resuelven por orden de llegada
        return Cache::lock('pedido.crear', 20)->block(10, fn () => DB::transaction(function () use ($claves, $datos) {
            self::bloquearEquipos($claves);
            $lineas = self::resolverLineas($claves);

            // Se lo ganó otra persona entre que abrió el checkout y confirmó: se le dice, no se le cobra un pedido incompleto
            if (($faltan = array_diff($claves, array_column($lineas, 'clave'))) !== []) {
                throw ValidationException::withMessages(['carrito' => self::avisoDeNoDisponibles($faltan)]);
            }

            if ($lineas === []) {
                throw ValidationException::withMessages([
                    'carrito' => 'Tu carrito está vacío.',
                ]);
            }

            $tipoEntrega = in_array($datos['tipo_entrega'] ?? null, [Entrega::ENVIO, Entrega::DELIVERY], true)
                ? $datos['tipo_entrega'] : Entrega::RETIRO;
            $aDomicilio = Entrega::aDomicilio($tipoEntrega);
            $esDelivery = $tipoEntrega === Entrega::DELIVERY;

            // El delivery es siempre dentro de Cochabamba; el envío, al departamento que eligió
            $departamento = match ($tipoEntrega) {
                Entrega::ENVIO    => $datos['envio_departamento'] ?? null,
                Entrega::DELIVERY => config('envios.delivery.ciudad'),
                default           => null,
            };

            if ($tipoEntrega === Entrega::ENVIO && ! Entrega::seEnviaA($departamento)) {
                throw ValidationException::withMessages([
                    'envio_departamento' => 'Por ahora no hacemos envíos a ese departamento.',
                ]);
            }

            $subtotal = array_sum(array_column($lineas, 'subtotal'));
            $costoEnvio = Entrega::costo($tipoEntrega, $departamento);
            // El vale de bienvenida de la cuenta, si le toca (ValeBienvenida): baja el total y la factura va por lo que paga
            $usuario = auth('cliente')->user(); // solo la cuenta de quien compra, nunca la sesión del equipo
            $vale = ValeBienvenida::paraPedido($usuario, $lineas, $datos['email_cliente'] ?? null, $datos['telefono_cliente'] ?? null);
            $descuento = $vale['descuento'] ?? 0;
            $conFactura = (bool) ($datos['factura'] ?? false);
            $recargo = $conFactura ? self::recargoFactura($subtotal + $costoEnvio - $descuento) : 0;

            $pedido = Pedido::create([
                'codigo'             => Pedido::nuevoCodigo(),
                'token_seguimiento'  => Pedido::nuevoToken(),
                // El pedido queda atado a la cuenta; los datos de abajo son la foto del momento
                'user_id'            => auth()->id(),
                'nombre_cliente'     => $datos['nombre_cliente'],
                'email_cliente'      => $datos['email_cliente'],
                'telefono_cliente'   => $datos['telefono_cliente'],
                // Con estos datos, el pedido lleva factura; sin ellos, no la pidió
                'documento'          => $conFactura ? ($datos['documento'] ?? null) : null,
                'razon_social'       => $conFactura ? ($datos['razon_social'] ?? null) : null,
                'tipo_entrega'       => $tipoEntrega,
                'envio_departamento' => $departamento,
                'envio_ciudad'       => $esDelivery ? config('envios.delivery.ciudad') : ($aDomicilio ? ($datos['envio_ciudad'] ?? null) : null),
                'envio_zona'         => $esDelivery ? ($datos['envio_zona'] ?? null) : null,
                'envio_barrio'       => $esDelivery ? ($datos['envio_barrio'] ?? null) : null,
                'envio_direccion'    => $aDomicilio ? ($datos['envio_direccion'] ?? null) : null,
                'envio_referencia'   => $aDomicilio ? ($datos['envio_referencia'] ?? null) : null,
                'envio_lat'          => $esDelivery ? ($datos['envio_lat'] ?? null) : null,
                'envio_lng'          => $esDelivery ? ($datos['envio_lng'] ?? null) : null,
                'envio_destinatario' => $aDomicilio ? ($datos['envio_destinatario'] ?? $datos['nombre_cliente']) : null,
                'envio_telefono'     => $aDomicilio ? ($datos['envio_telefono'] ?? $datos['telefono_cliente']) : null,
                'subtotal'           => $subtotal,
                'costo_envio'        => $costoEnvio,
                'vale_descuento'     => $descuento,
                'total'              => $subtotal + $costoEnvio + $recargo - $descuento,
                'moneda'             => 'BOB',
                'estado'             => Pedido::PENDIENTE_PAGO,
                'metodo_pago'        => $datos['metodo_pago'] ?? null,
                'notas_cliente'      => $datos['notas_cliente'] ?? null,
                'expira_en'          => now()->addMinutes((int) config('envios.minutos_para_pagar', 120)),
                // De qué anuncio vino y, con consentimiento, lo que Meta usa para cruzar la compra (Meta\Atribucion)
                ...($datos['atribucion'] ?? []),
            ]);

            foreach ($lineas as $linea) {
                $pedido->items()->create([
                    'tipo'            => $linea['tipo'],
                    'producto_id'     => $linea['producto_id'],
                    'nombre'          => $linea['nombre'],
                    'condicion'       => $linea['condicion'],
                    'slug'            => $linea['slug'],
                    'precio_unitario' => $linea['precio'],
                    'cantidad'        => $linea['cantidad'],
                    'subtotal'        => $linea['subtotal'],
                    // IMEI y serie NO se copian todavía: recién con el pago confirmado
                ]);
            }

            $pedido->registrarEvento(
                'Pedido creado',
                'Te guardamos el equipo hasta ' . $pedido->expira_en->format('H:i') . ' para que completes el pago.',
            );

            if ($vale) {
                ValeBienvenida::canjear($vale['vale'], 'pedido', $pedido->id, $datos['email_cliente'] ?? null, $datos['telefono_cliente'] ?? null);
                $pedido->registrarEvento('Vale de bienvenida', 'Se descontaron Bs ' . number_format($descuento, 0, ',', '.') . ' y te llevas de regalo ' . ValeBienvenida::REGALO . '.');
            } elseif (($cuenta = ValeBienvenida::usable($usuario)) && ValeBienvenida::descuentoEn($lineas, (float) $cuenta->monto)) {
                // Lo esperaba, pero el correo o el teléfono que escribió ya canjeó otro vale: se le dice, sin frenar la compra
                $pedido->registrarEvento('Vale de bienvenida', ValeBienvenida::YA_USADO);
            }

            return $pedido->load('items', 'eventos');
        }));
    }

    /** Lo que se suma por pedir factura, en bolivianos enteros. El checkout muestra la misma cuenta (Checkout.jsx). */
    private static function recargoFactura(float $monto): float
    {
        return $monto > config('pagos.factura.incluida_hasta') ? round($monto * config('pagos.factura.recargo') / 100) : 0;
    }

    /** Bloquea las filas de los equipos hasta crear el pedido: la tienda hace lo mismo al vender o reservar, y gana el primero. */
    private static function bloquearEquipos(array $claves): void
    {
        sort($claves); // siempre en el mismo orden, para que dos compras no se esperen entre sí

        foreach ($claves as $clave) {
            [$tipo, $id] = array_pad(explode(':', $clave, 2), 2, null);
            if ($clase = InventarioCatalogo::claseInventario($tipo)) {
                $clase::whereKey((int) $id)->lockForUpdate()->first();
            }
        }
    }

    private static function avisoDeNoDisponibles(array $claves): string
    {
        $nombres = array_filter(array_map(function ($clave) {
            [$tipo, $id] = array_pad(explode(':', (string) $clave, 2), 2, null);

            return CatalogoPublicacion::where('producto_tipo', $tipo)->where('producto_id', (int) $id)->value('titulo');
        }, $claves));

        return ($nombres ? '«' . implode('», «', $nombres) . '» ya no está disponible' : 'Un equipo de tu carrito ya no está disponible')
            . ': puede que otro cliente lo haya comprado o lo esté pagando ahora mismo. Quítalo del carrito para seguir. Si nos queda otro igual, está en el catálogo.';
    }

    /**
     * Convierte las claves del carrito en líneas con precio del servidor.
     * Descarta en silencio lo que ya no está publicado o disponible (el checkout avisa después).
     */
    public static function resolverLineas(array $claves): array
    {
        $lineas = [];

        foreach (array_slice(array_values(array_unique($claves)), 0, 50) as $clave) {
            if (! is_string($clave)) {
                continue;
            }

            [$tipo, $id] = array_pad(explode(':', $clave, 2), 2, null);
            if (! $tipo || ! ctype_digit((string) $id)) {
                continue;
            }

            $pub = CatalogoPublicacion::with('imagenes')
                ->publicadoAhora()
                ->where('producto_tipo', $tipo)
                ->where('producto_id', (int) $id)
                ->first();

            if (! $pub || ! $pub->productoDisponible()) {
                continue;
            }

            $precio = (float) $pub->precioPublico();
            if ($precio <= 0) {
                continue;
            }

            $lineas[] = [
                'clave'       => $clave,
                'tipo'        => $tipo,
                'producto_id' => (int) $id,
                'nombre'      => $pub->titulo,
                'condicion'   => $pub->condicion,
                'slug'        => $pub->slug,
                'precio'      => $precio,
                'cantidad'    => 1, // el stock es por unidad
                'subtotal'    => $precio,
            ];
        }

        return $lineas;
    }

    /** Claves del carrito que ya no se pueden comprar (para avisarle al cliente). */
    public static function clavesNoDisponibles(array $claves): array
    {
        $validas = array_column(self::resolverLineas($claves), 'clave');

        return array_values(array_diff(array_values(array_unique($claves)), $validas));
    }
}
