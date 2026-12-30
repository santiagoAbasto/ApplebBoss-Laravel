{{--
    Contrato de compraventa a plazos con reserva de propiedad (PDF con la firma electrónica). Portada (_cuerpo), cláusulas
    (_clausulas) y el bloque de firmas con la fecha, la hora de La Paz, la IP, los consentimientos y la huella SHA-256.
    No muestra el precio al contado ni el aviso interno del costo frente al contado.

    Variables (App\Support\Creditos\Cartera::datos()), las mismas para _cuerpo, _clausulas, _pagare, pagare, papel y constancia:
      $credito     App\Models\Credito (codigo, estado, created_at, firmado_en, notario_el, pagado_en, imei_traspasado_en…)
      $ciudad      string  ciudad del contrato (config creditos.ciudad)
      $vendedor    array   razon_social, representante, ci, domicilio, nit
      $cliente     array   tipo (Trabaja con contrato | Independiente), nombre, ci («1234567-1A LP»), fecha_nacimiento
                           (d/m/Y o null), domicilio, ciudad, telefono, correo, ocupacion, nit (o null),
                           referencias: lista de [nombre, telefono, relacion],
                           garante: [nombre, ci, telefono, domicilio] o null
      $equipo      array   tipo (celular | computadora | producto_apple), tipo_label, nombre (modelo), marca, capacidad,
                           procesador, ram, color, condicion, sim, bateria («85 %»), imei_1, imei_2, numero_serie,
                           garantia_meses (de config documentos.garantia.meses, según nuevo o seminuevo)
      $permutas    array   lista de [nombre, identificacion (IMEI o S/N, o null), valor]
      $plan        array   precio (precio de venta a plazos, de la lista), valor_permuta, monto_financiado (= total), cuotas
                           (cuántas filas tiene el cronograma), cuotas_iguales (bool), primera_al_firmar (bool), cuota,
                           cuota_inicial, saldo, mora (% mensual moratorio), total, primera_cuota (d/m/Y), resumen
                           (texto corto), tipo (tienda | inicial), mdm (bool), buro (bool, la casilla firmada),
                           ciudad_entrega (o null), envio_sin_costo (bool)
      $cronograma  array   lista de [numero (desde 1), vence (d/m/Y), monto, saldo_restante (lo que falta pagar)];
                           si primera_al_firmar, la cuota 1 vence el día de la firma y los pagarés salen desde la 2
      $firma       array|null  null mientras no se firmó; si no: fecha (d/m/Y), hora (H:i:s), ip, navegador, cliente,
                           garante y tienda (PNG como data URI o null), firmante_tienda, huella (SHA-256), buro y
                           acepta_mdm (d/m/Y H:i o null)
      $bs          Closure fn ($monto) => 'Bs 1.234,56'
      $enPantalla  bool    true en la pantalla de firma, false en los PDF
--}}
@php $hayGarante = ! empty($cliente['garante']['nombre'] ?? null); @endphp
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Contrato {{ $credito->codigo }}</title>
  @include('pdf.partials.estilos')
  @include('pdf.credito._estilos')
</head>
<body>
  @include('pdf.partials.membrete', ['tipo' => 'CONTRATO DE VENTA A PLAZOS', 'codigo' => $credito->codigo,
      'cuando' => $firma ? 'Firmado el ' . $firma['fecha'] . ' &nbsp; ' . $firma['hora'] : 'Sin firmar'])

  @unless ($firma)
    <div class="ct-borrador">BORRADOR SIN FIRMAR · No tiene validez hasta que las partes lo firmen</div>
  @endunless

  @include('pdf.credito._cuerpo')

  <div class="ct-seccion">
    <div class="ct-titulo">Cláusulas</div>
    @include('pdf.credito._clausulas')
  </div>

  <table class="firmas holgada">
    <tr>
      <td class="trazo">@if ($firma['cliente'] ?? null)<img src="{{ $firma['cliente'] }}" alt="">@endif</td>
      @if ($hayGarante)<td class="trazo">@if ($firma['garante'] ?? null)<img src="{{ $firma['garante'] }}" alt="">@endif</td>@endif
      <td class="trazo">@if ($firma['tienda'] ?? null)<img src="{{ $firma['tienda'] }}" alt="">@endif</td>
    </tr>
    <tr>
      <td><div class="raya">{{ $cliente['nombre'] }}</div><div class="gris">C.I. {{ $cliente['ci'] }} · Comprador</div></td>
      @if ($hayGarante)
        <td><div class="raya">{{ $cliente['garante']['nombre'] }}</div><div class="gris">C.I. {{ $cliente['garante']['ci'] }} · Garante</div></td>
      @endif
      <td><div class="raya">{{ $firma['firmante_tienda'] ?? $credito->firmante_tienda ?? ' ' }}</div><div class="gris">Por {{ $vendedor['razon_social'] }} · Vendedor</div></td>
    </tr>
  </table>

  @if ($firma)
    <div class="ct-seccion gris" style="font-size: 8.4px;">
      Firmado electrónicamente en {{ $ciudad }} el {{ $firma['fecha'] }} a las {{ $firma['hora'] }} (hora de La Paz), desde la
      dirección IP {{ $firma['ip'] }}. Prueba del acuerdo según el artículo 87 de la Ley 164.<br>
      Autorización para reportar a un buró de información crediticia si deja de pagar: {{ $firma['buro'] ? 'sí, el ' . $firma['buro'] : 'no' }}.
      @if ($plan['mdm'])<br>Aceptación de la administración del equipo por la tienda: {{ $firma['acepta_mdm'] ? 'sí, el ' . $firma['acepta_mdm'] : 'no' }}.@endif
      <br>Huella SHA-256 de lo firmado: {{ $firma['huella'] }}
    </div>
  @endif
</body>
</html>
