{{--
    Pagarés del crédito, uno por hoja (desde la cuota 2 si la 1.ª se paga al firmar). Se firman a mano.
    Variables: las de App\Support\Creditos\Cartera::datos() (ver el comentario de pdf/credito/contrato).
--}}
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Pagarés {{ $credito->codigo }}</title>
  @include('pdf.partials.estilos')
  @include('pdf.credito._estilos')
</head>
<body>
  @include('pdf.partials.membrete', ['tipo' => 'PAGARÉS', 'codigo' => $credito->codigo, 'cuando' => $firma['fecha'] ?? now()->format('d/m/Y')])
  @include('pdf.credito._pagare')
</body>
</html>
