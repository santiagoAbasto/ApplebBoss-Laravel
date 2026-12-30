{{--
    Juego para firmar en papel: el contrato con líneas de firma a mano (comprador, garante como fiador solidario y
    vendedor), el espacio para el reconocimiento de firmas ante notario y, en hojas aparte, los pagarés.
    Variables: las de App\Support\Creditos\Cartera::datos() (ver el comentario de pdf/credito/contrato).
--}}
@php $hayGarante = ! empty($cliente['garante']['nombre'] ?? null); @endphp
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Contrato y pagarés {{ $credito->codigo }}</title>
  @include('pdf.partials.estilos')
  @include('pdf.credito._estilos')
</head>
<body>
  @include('pdf.partials.membrete', ['tipo' => 'CONTRATO DE VENTA A PLAZOS', 'codigo' => $credito->codigo,
      'cuando' => 'Para firmar en papel'])

  @include('pdf.credito._cuerpo')

  <div class="ct-seccion">
    <div class="ct-titulo">Cláusulas</div>
    @include('pdf.credito._clausulas')
  </div>

  <table class="firmas holgada">
    <tr>
      <td class="trazo"></td>
      @if ($hayGarante)<td class="trazo"></td>@endif
      <td class="trazo"></td>
    </tr>
    <tr>
      <td><div class="raya">{{ $cliente['nombre'] }}</div><div class="gris">C.I. {{ $cliente['ci'] }} · Comprador</div></td>
      @if ($hayGarante)
        <td><div class="raya">{{ $cliente['garante']['nombre'] }}</div><div class="gris">C.I. {{ $cliente['garante']['ci'] }} · Garante y fiador solidario</div></td>
      @endif
      <td><div class="raya">{{ $vendedor['representante'] ?: ' ' }}</div><div class="gris">Por {{ $vendedor['razon_social'] }} · Vendedor</div></td>
    </tr>
  </table>

  <div class="ct-notario">
    <b>Reconocimiento de firmas ante notario</b><br>
    <span class="gris">Lugar, fecha, notaría, sello y firma del notario.</span>
    @if ($credito->notario_el)<br>Reconocidas el {{ $credito->notario_el->format('d/m/Y') }}@if ($credito->notario_nota) · {{ $credito->notario_nota }}@endif.@endif
  </div>

  @if (collect($cronograma)->contains(fn ($c) => $c['numero'] >= ($plan['primera_al_firmar'] ? 2 : 1)))
    <div style="page-break-after: always;"></div>
    @include('pdf.credito._pagare')
  @endif
</body>
</html>
