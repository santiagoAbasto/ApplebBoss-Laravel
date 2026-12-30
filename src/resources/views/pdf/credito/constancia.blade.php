{{--
    Constancia de cancelación total y de traspaso del registro de los IMEI. Es gratis y se entrega dentro de los cinco
    días hábiles del último pago. Variables: las de App\Support\Creditos\Cartera::datos() (ver pdf/credito/contrato).
--}}
@php $letras = fn ($monto) => \App\Support\MontoEnLetras::bolivianos($monto); @endphp
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Constancia {{ $credito->codigo }}</title>
  @include('pdf.partials.estilos')
  @include('pdf.credito._estilos')
</head>
<body>
  @include('pdf.partials.membrete', ['tipo' => 'CONSTANCIA DE CANCELACIÓN', 'codigo' => $credito->codigo,
      'cuando' => ($credito->pagado_en ?? now())->format('d/m/Y')])

  <div class="ct-seccion ct-clausulas">
    <p>{{ $vendedor['razon_social'] }}, con NIT {{ $vendedor['nit'] }}@if ($vendedor['representante']), representada por {{ $vendedor['representante'] }}@endif,
      deja constancia de que <b>{{ $cliente['nombre'] }}</b>, con C.I. {{ $cliente['ci'] }}, pagó la totalidad del contrato de compraventa a
      plazos con reserva de propiedad <b>{{ $credito->codigo }}</b>@if ($firma), firmado el {{ $firma['fecha'] }}@endif, por un total de
      {{ $bs($credito->pagado()) }} ({{ $letras($credito->pagado()) }}){{ $plan['valor_permuta'] > 0 ? ', además del equipo entregado en permuta' : '' }}.
      No queda ningún saldo pendiente.</p>

    <p>En consecuencia:</p>
    <p>1. Se levanta la reserva de propiedad del contrato. Desde el {{ ($credito->pagado_en ?? now())->format('d/m/Y') }}, {{ $cliente['nombre'] }}
      es propietario del equipo al 100 %.</p>
    <p>2. {{ $vendedor['razon_social'] }} traspasa a nombre de {{ $cliente['nombre'] }} el registro de propiedad de los IMEI del equipo ante la
      operadora (Decreto Supremo 353) y no pedirá su bloqueo por este contrato.@if ($plan['mdm']) También retira el equipo de su herramienta de administración.@endif</p>
    <p>3. Los pagarés firmados quedan pagados y se devuelven o se anulan.</p>
    <p>4. Esta constancia y el traspaso no tienen ningún costo para el cliente.</p>
  </div>

  <div class="ct-seccion">
    <div class="ct-titulo">El equipo</div>
    <table class="ct-tabla">
      <tr><td class="ct-rotulo">Equipo</td><td><b>{{ $equipo['tipo_label'] }} {{ $equipo['marca'] }} {{ $equipo['nombre'] }}</b>@if ($equipo['capacidad']) {{ $equipo['capacidad'] }}@endif @if ($equipo['color']) · {{ $equipo['color'] }}@endif</td></tr>
      @foreach (['IMEI 1' => $equipo['imei_1'], 'IMEI 2' => $equipo['imei_2'], 'Número de serie' => $equipo['numero_serie']] as $rotulo => $valor)
        @if (filled($valor))<tr><td class="ct-rotulo">{{ $rotulo }}</td><td>{{ $valor }}</td></tr>@endif
      @endforeach
    </table>
  </div>

  <table class="firmas holgada">
    <tr><td class="trazo"></td><td class="trazo"></td></tr>
    <tr>
      <td><div class="raya">{{ $vendedor['representante'] ?: ' ' }}</div><div class="gris">Por {{ $vendedor['razon_social'] }}</div></td>
      <td><div class="raya">{{ $cliente['nombre'] }}</div><div class="gris">C.I. {{ $cliente['ci'] }} · Recibí conforme</div></td>
    </tr>
  </table>
</body>
</html>
