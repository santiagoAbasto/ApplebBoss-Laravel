{{--
    PAGARÉS DEL CRÉDITO: uno por cada cuota que queda pendiente después de la firma (Código de Comercio, arts. 592-599).
    Requisitos del art. 592: la palabra «pagaré», la promesa incondicional de pagar una suma determinada, el nombre del
    beneficiario, el vencimiento, el lugar, la fecha y la firma. Nunca en blanco ni al portador (art. 595).
    Para cobrarlo por la vía ejecutiva, se protesta ante notario dentro del tercer día hábil siguiente al vencimiento
    (arts. 569, 570 y 599) o se hace reconocer la firma ante notario (CPC 306 y 379).

    Variables: las de App\Support\Creditos\Cartera::datos() (ver el comentario de pdf/credito/contrato).
--}}
@php
  $letras = fn ($monto) => \App\Support\MontoEnLetras::bolivianos($monto);
  $hayGarante = ! empty($cliente['garante']['nombre'] ?? null);
  $primeraAlFirmar = $plan['primera_al_firmar'] ?? true;
  $cuotasConPagare = collect($cronograma)->filter(fn ($c) => ($c['numero'] ?? 0) >= ($primeraAlFirmar ? 2 : 1))->values();
@endphp
@foreach ($cuotasConPagare as $c)
  <div class="pg-hoja" @if (! $loop->last) style="page-break-after: always;" @endif>
    <div class="pg-titulo">PAGARÉ</div>
    <div class="pg-sub">N.º {{ $credito->codigo }}-{{ $c['numero'] }} · Por {{ $bs($c['monto']) }}</div>

    <p class="pg-texto">
      Yo, <b>{{ $cliente['nombre'] }}</b>, con C.I. {{ $cliente['ci'] }}, con domicilio en {{ $cliente['domicilio'] }}, {{ $cliente['ciudad'] }},
      <b>pagaré incondicionalmente a la orden de {{ $vendedor['razon_social'] }}</b>, con NIT {{ $vendedor['nit'] }}, la suma de
      <b>{{ $bs($c['monto']) }} ({{ $letras($c['monto']) }})</b>, el día <b>{{ $c['vence'] }}</b>, en la ciudad de {{ $ciudad }}, en el domicilio
      del beneficiario: {{ $vendedor['domicilio'] ?: '—' }}.
    </p>
    <p class="pg-texto">
      Este pagaré corresponde a la cuota {{ $c['numero'] }} del contrato de compraventa a plazos con reserva de propiedad {{ $credito->codigo }}.
      Si no se paga a su vencimiento, el monto vencido genera el interés moratorio de {{ number_format((float) $plan['mora'], 2, ',', '.') }} % mensual
      pactado en ese contrato, calculado por días (Código de Comercio, art. 594).
    </p>
    <p class="pg-texto">Lugar y fecha de emisión: {{ $ciudad }}, {{ $firma['fecha'] ?? '____ de ______________ de ______' }}.</p>

    <table class="firmas holgada">
      <tr>
        <td class="trazo"></td>
        @if ($hayGarante)<td class="trazo"></td>@endif
      </tr>
      <tr>
        <td><div class="raya">{{ $cliente['nombre'] }}</div><div class="gris">C.I. {{ $cliente['ci'] }} · Deudor</div></td>
        @if ($hayGarante)
          <td><div class="raya">{{ $cliente['garante']['nombre'] }}</div><div class="gris">C.I. {{ $cliente['garante']['ci'] }} · Por aval</div></td>
        @endif
      </tr>
    </table>

    <div class="pg-notario">Reconocimiento de firmas ante notario: ____________________________________________</div>
  </div>
@endforeach
