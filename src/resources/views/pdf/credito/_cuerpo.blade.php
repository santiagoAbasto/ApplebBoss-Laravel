{{--
    Portada del contrato: las partes, el equipo, el plan y el cronograma. La comparten el PDF y la pantalla de firma.
    Variables: las de App\Support\Creditos\Cartera::datos() (ver el comentario de pdf/credito/contrato).
    Regla: no muestra el precio al contado ni el aviso interno; el precio es «Precio de venta en la modalidad a crédito».
--}}
<div class="ct-seccion">
  <div class="ct-titulo">Las partes</div>
  <table class="ct-tabla">
    <tr>
      <th style="width: 50%;">Vendedor</th>
      <th>Comprador</th>
    </tr>
    <tr>
      <td>
        <b>{{ $vendedor['razon_social'] }}</b><br>
        NIT {{ $vendedor['nit'] }}<br>
        @if ($vendedor['representante'])Representada por {{ $vendedor['representante'] }}@if ($vendedor['ci']), C.I. {{ $vendedor['ci'] }}@endif<br>@endif
        @if ($vendedor['domicilio'])Domicilio: {{ $vendedor['domicilio'] }}@endif
      </td>
      <td>
        <b>{{ $cliente['nombre'] }}</b><br>
        C.I. {{ $cliente['ci'] }}@if ($cliente['fecha_nacimiento']) · Nacimiento: {{ $cliente['fecha_nacimiento'] }}@endif<br>
        Domicilio: {{ $cliente['domicilio'] }}, {{ $cliente['ciudad'] }}<br>
        Teléfono: {{ $cliente['telefono'] }} · Correo: {{ $cliente['correo'] }}
        @if ($cliente['ocupacion'])<br>Ocupación o trabajo: {{ $cliente['ocupacion'] }}@endif
        @if ($cliente['nit'])<br>NIT: {{ $cliente['nit'] }}@endif
      </td>
    </tr>
    <tr>
      <td>
        <span class="gris">Referencias personales</span><br>
        @foreach ($cliente['referencias'] as $r)
          {{ $r['nombre'] }} ({{ $r['relacion'] }}) · {{ $r['telefono'] }}<br>
        @endforeach
      </td>
      <td>
        <span class="gris">Garante (fiador solidario)</span><br>
        @if ($cliente['garante'])
          {{ $cliente['garante']['nombre'] }}@if ($cliente['garante']['ci']), C.I. {{ $cliente['garante']['ci'] }}@endif<br>
          @if ($cliente['garante']['telefono'])Teléfono: {{ $cliente['garante']['telefono'] }}<br>@endif
          @if ($cliente['garante']['domicilio'])Domicilio: {{ $cliente['garante']['domicilio'] }}@endif
        @else
          Sin garante
        @endif
      </td>
    </tr>
  </table>
</div>

<div class="ct-seccion">
  <div class="ct-titulo">El equipo</div>
  <table class="ct-tabla">
    <tr><td class="ct-rotulo">Equipo</td><td><b>{{ $equipo['tipo_label'] }} {{ $equipo['marca'] && ! str_contains(mb_strtolower($equipo['nombre']), mb_strtolower($equipo['marca'])) ? $equipo['marca'] . ' ' : '' }}{{ $equipo['nombre'] }}</b></td></tr>
    @foreach ([
      'Capacidad' => $equipo['capacidad'], 'Procesador' => $equipo['procesador'], 'Memoria RAM' => $equipo['ram'],
      'Color' => $equipo['color'], 'Condición' => $equipo['condicion'], 'SIM' => $equipo['sim'], 'Batería' => $equipo['bateria'],
      'IMEI 1' => $equipo['imei_1'], 'IMEI 2' => $equipo['imei_2'], 'Número de serie' => $equipo['numero_serie'],
      'Garantía' => $equipo['garantia_meses'] ? $equipo['garantia_meses'] . ' meses' : null,
    ] as $rotulo => $valor)
      @if (filled($valor))
        <tr><td class="ct-rotulo">{{ $rotulo }}</td><td>{{ $valor }}</td></tr>
      @endif
    @endforeach
  </table>
</div>

<div class="ct-seccion">
  <div class="ct-titulo">El plan de pagos</div>
  <table class="ct-tabla">
    <tr><td class="ct-rotulo">Precio de venta a plazos (lista)</td><td class="num">{{ $bs($plan['precio']) }}</td></tr>
    @foreach ($permutas as $p)
      <tr><td class="ct-rotulo">Equipo entregado en permuta: {{ $p['nombre'] }}@if ($p['identificacion']) ({{ $p['identificacion'] }})@endif</td><td class="num">- {{ $bs($p['valor']) }}</td></tr>
    @endforeach
    <tr><td class="ct-rotulo">Monto que se paga en cuotas</td><td class="num">{{ $bs($plan['monto_financiado']) }}</td></tr>
    <tr><td class="ct-rotulo">Forma de pago</td><td class="num">{{ $plan['resumen'] }}</td></tr>
    <tr class="ct-destacado"><td class="ct-rotulo">Total a pagar en cuotas</td><td class="num">{{ $bs($plan['total']) }}</td></tr>
    @if ($plan['ciudad_entrega'])
      <tr><td class="ct-rotulo">Entrega</td><td class="num">{{ $plan['ciudad_entrega'] }}{{ $plan['envio_sin_costo'] ? ' · Envío sin costo' : '' }}</td></tr>
    @endif
    @if ($plan['mdm'])
      <tr><td class="ct-rotulo">Administración del equipo</td><td class="num">Administrado por la tienda (MDM) hasta el pago total</td></tr>
    @endif
  </table>
</div>

<div class="ct-seccion">
  <div class="ct-titulo">Cronograma</div>
  <table class="ct-tabla">
    <tr><th>Cuota</th><th>Vence</th><th class="num">Monto</th><th class="num">Saldo por pagar</th></tr>
    @foreach ($cronograma as $q)
      <tr>
        <td>{{ $q['numero'] }}@if ($q['numero'] === 1 && $plan['primera_al_firmar']) (al firmar)@endif</td>
        <td>{{ $q['vence'] }}</td>
        <td class="num"><b>{{ $bs($q['monto']) }}</b></td>
        <td class="num">{{ $bs($q['saldo_restante']) }}</td>
      </tr>
    @endforeach
  </table>
</div>
