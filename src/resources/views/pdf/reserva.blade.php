@php
  use App\Support\IconoPdf;
  use App\Support\MontoEnLetras;

  $fecha = optional($reserva->created_at)->timezone(config('app.timezone'));
  $bs    = fn ($n) => 'Bs ' . number_format((float) $n, 2);
  $saldo = max(0, $reserva->subtotal - $reserva->monto_reserva);
  $icono = ['celular' => 'celular', 'computadora' => 'computadora', 'producto_apple' => 'tablet'];

  // Sin IMEI ni número de serie: se le entregan al cliente con la boleta de venta
  $propiedades = fn ($i) => array_values(array_filter([
      ['chip', 'Procesador', $i->procesador], ['memoria', 'Memoria RAM', $i->ram], ['disco', 'Almacenamiento', $i->almacenamiento],
      ['disco', 'Capacidad', $i->capacidad], ['color', 'Color', filled($i->color) ? ucfirst(mb_strtolower($i->color)) : null],
      ['bateria', 'Batería', is_numeric($i->bateria) ? $i->bateria . ' %' : $i->bateria],
  ], fn ($x) => filled($x[2]) && trim((string) $x[2]) !== '-'));
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8">
  <title>Nota de reserva {{ $reserva->codigo_nota ?? $reserva->id }}</title>
  @include('pdf.partials.estilos')
</head>

<body>
  @include('pdf.partials.membrete', ['tipo' => 'NOTA DE RESERVA', 'codigo' => $reserva->codigo_nota ?? ('N.º ' . $reserva->id),
      'cuando' => $fecha?->format('d/m/Y') . ' &nbsp; ' . $fecha?->format('H:i') . ' &nbsp;|&nbsp; Reserva n.º ' . $reserva->id])

  {{-- Datos de la reserva --}}
  <table class="tarjetas">
    <tr>
      @foreach ([
        ['cliente', 'Cliente', $reserva->nombre_cliente, $reserva->telefono_cliente],
        ['calendario', 'Estado', ucfirst($reserva->estado), $reserva->venta ? 'Venta ' . ($reserva->venta->codigo_nota ?? 'n.º ' . $reserva->venta->id) : null],
        ['vendedor', 'Atendido por', $reserva->vendedor->name ?? '---', null],
      ] as $n => [$ic, $rotulo, $valor, $extra])
      @if ($n) <td class="hueco-col"></td> @endif
      <td style="width: {{ $n === 0 ? '40%' : '28%' }};">
        <div class="tarjeta">
        <table>
          <tr>
            <td style="width: 30px;"><div class="bola"><img src="{{ IconoPdf::uri($ic, '#0d0d0d') }}" alt=""></div></td>
            <td>
              <div class="rotulo">{{ $rotulo }}</div>
              <div class="valor">{{ $valor }}</div>
              <div style="min-height: 12px;">{{ $extra }}</div>
            </td>
          </tr>
        </table>
        </div>
      </td>
      @endforeach
    </tr>
  </table>

  <div class="pildora">DETALLE DE LA RESERVA</div>
  @foreach ($reserva->items as $item)
  @php $producto = $item->celular ?? $item->computadora ?? $item->productoApple ?? $item->productoGeneral; @endphp
  @include('pdf.partials.ficha_producto', ['ic' => $icono[$item->tipo] ?? 'caja',
      'nombre' => $item->nombre_producto ?? $producto->modelo ?? $producto->nombre ?? 'Producto reservado',
      'propiedades' => $propiedades($item), 'identificadores' => [], 'cobertura' => null, 'importe' => $bs($item->subtotal),
      'detalle' => (float) $item->descuento > 0 ? 'Precio ' . $bs($item->precio_venta) . ' | Descuento - ' . $bs($item->descuento) : null])
  @endforeach

  {{-- Abono en letras y saldo --}}
  <table class="cierre">
    <tr>
      <td class="letras">
        <div class="gris">Abono recibido</div>
        <div><b>{{ MontoEnLetras::bolivianos($reserva->monto_reserva) }}</b></div>
        <div class="gris" style="margin-top: 5px;">El abono se descuenta del total al retirar. Documento interno sin valor fiscal.</div>
      </td>
      <td class="totales">
        <table>
          <tr>
            <td class="gris">Total reservado</td>
            <td class="der nowrap">{{ $bs($reserva->subtotal) }}</td>
          </tr>
          <tr>
            <td class="gris">Abono recibido</td>
            <td class="der nowrap">- {{ $bs($reserva->monto_reserva) }}</td>
          </tr>
        </table>
        <div class="total">
          <table>
            <tr>
              <td>{{ $reserva->estado === 'activa' ? 'SALDO AL RETIRAR' : 'SALDO' }}</td>
              <td class="monto">{{ $bs($saldo) }}</td>
            </tr>
          </table>
        </div>
      </td>
    </tr>
  </table>

  <div class="pildora">CONDICIONES DE LA RESERVA</div>
  <div class="texto"><p>{!! nl2br(e($reserva->terminos_condiciones ?: 'La reserva se descuenta del precio final al concretar la venta. El producto queda separado mientras la reserva permanezca activa. Cambios, vencimientos o anulaciones deben ser autorizados por Apple Boss.')) !!}</p></div>

  <table class="firmas holgada">
    <tr>
      <td class="trazo"><img src="{{ public_path('images/firma.png') }}" alt=""></td>
      <td class="trazo"></td>
    </tr>
    <tr>
      <td><div class="raya">Apple Boss</div><div class="gris">Firma autorizada</div></td>
      <td><div class="raya">{{ $reserva->nombre_cliente }}</div><div class="gris">Acepto las condiciones de la reserva</div></td>
    </tr>
  </table>
</body>

</html>
