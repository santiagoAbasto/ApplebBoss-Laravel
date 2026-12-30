@php
  use App\Support\IconoPdf;
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
  <meta charset="UTF-8">
  <title>Constancia de cambio {{ $venta->codigo_nota }}</title>
  @include('pdf.partials.estilos')
</head>

<body>
  @include('pdf.partials.membrete', ['tipo' => 'CONSTANCIA DE CAMBIO', 'codigo' => $venta->codigo_nota,
      'cuando' => 'Equipo recibido el ' . \Carbon\Carbon::parse($reemplazo->recibido_en)->format('d/m/Y')])

  <table class="tarjetas">
    <tr>
      @foreach ([
        ['cliente', 'Cliente', $venta->nombre_cliente, $venta->telefono_cliente],
        ['calendario', 'Compra', $venta->codigo_nota, $compra],
        ['vendedor', 'Atendido por', $venta->vendedor->name ?? '---', null],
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

  <div class="pildora">EQUIPO QUE QUEDA EN LA TIENDA</div>
  <div class="texto">
    <p><b>{{ $reemplazo->equipo }}</b></p>
    <p>Motivo del cambio: {{ $reemplazo->motivo }}</p>
    @if ($reemplazo->notas)<p>Nota: {{ $reemplazo->notas }}</p>@endif
  </div>

  <table class="cierre">
    <tr>
      <td class="letras">
        <div class="gris">Plazo del cambio</div>
        <div><b>{{ $plazo }}</b> desde el {{ $recibido }}</div>
        <div class="gris" style="margin-top: 5px;">Apple Boss entrega al cliente otro equipo en lugar del recibido. Documento interno sin valor fiscal.</div>
      </td>
      <td class="totales">
        <div class="total">
          <table>
            <tr>
              <td>CAMBIO A MÁS TARDAR EL</td>
              <td class="monto">{{ \Carbon\Carbon::parse($reemplazo->entrega_estimada)->format('d/m/Y') }}</td>
            </tr>
          </table>
        </div>
      </td>
    </tr>
  </table>

  <div class="pildora">CONDICIONES</div>
  <div class="texto"><p>El equipo descrito queda en Apple Boss hasta que se entregue el de reemplazo. El cliente acepta esperar el plazo indicado; si el cambio está listo antes, se le avisa.</p></div>

  <table class="firmas holgada">
    <tr>
      <td class="trazo"><img src="{{ public_path('images/firma.png') }}" alt=""></td>
      <td class="trazo"></td>
    </tr>
    <tr>
      <td><div class="raya">Apple Boss</div><div class="gris">Firma autorizada</div></td>
      <td><div class="raya">{{ $venta->nombre_cliente }}</div><div class="gris">Conforme con el cambio y el plazo</div></td>
    </tr>
  </table>
</body>

</html>
