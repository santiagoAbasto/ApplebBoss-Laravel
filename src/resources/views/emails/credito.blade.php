{{-- Correos de una venta a crédito (App\Mail\CorreoDeCredito). $c crédito, $tipo, $d datos del momento, $nombre, $bs --}}
@extends('emails.layouts.marca')

@php
    $titulo = match ($tipo) {
        'contrato'   => 'Tu contrato de crédito',
        'recibo'     => 'Recibimos tu pago',
        'constancia' => 'Terminaste de pagar',
        default      => ($d['dias'] ?? 0) > 0 ? 'Tu cuota está pendiente' : (($d['dias'] ?? 0) === 0 ? 'Hoy vence tu cuota' : 'Se acerca tu cuota'),
    };
    $fila = 'padding:5px 0;font-size:13px;color:#64748b;';
    $valor = 'padding:5px 0;font-size:13px;color:#0f172a;font-weight:700;text-align:right;white-space:nowrap;';
@endphp

@section('etiqueta', 'Crédito ' . $c->codigo)
@section('titulo', $titulo)

@section('contenido')
    @if ($tipo === 'contrato')
        <p style="margin:0;font-size:15px;line-height:1.65;color:#475569;">Hola {{ $nombre }}, gracias por confiar en Apple Boss. Te enviamos el contrato de tu compra a crédito firmado, con el cronograma de pagos y todas las condiciones. Está adjunto en PDF: guárdalo.</p>
    @elseif ($tipo === 'recibo')
        <p style="margin:0;font-size:15px;line-height:1.65;color:#475569;">Hola {{ $nombre }}, registramos tu pago. Este correo es tu comprobante.</p>
    @elseif ($tipo === 'constancia')
        <p style="margin:0;font-size:15px;line-height:1.65;color:#475569;">Hola {{ $nombre }}, ¡felicidades! Pagaste el total de tu crédito. Desde hoy el equipo es tuyo al 100 %. Te adjuntamos la constancia de cancelación total, sin costo. En los próximos días hábiles traspasamos a tu nombre el registro de los IMEI del equipo ante la operadora.</p>
    @else
        <p style="margin:0;font-size:15px;line-height:1.65;color:#475569;">
            Hola {{ $nombre }},
            @if (($d['dias'] ?? 0) < 0)
                te recordamos que {{ $d['cuota'] }} de tu crédito vence el {{ $d['vence'] }}.
            @elseif (($d['dias'] ?? 0) === 0)
                hoy {{ $d['vence'] }} vence {{ $d['cuota'] }} de tu crédito.
            @else
                {{ $d['cuota'] }} de tu crédito venció el {{ $d['vence'] }} y todavía figura pendiente. ¿Nos ayudas a ponerla al día? Si ya pagaste, responde este correo y lo revisamos.
            @endif
        </p>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:18px;border:1px solid #e2e8f0;border-radius:14px;">
        <tr><td style="padding:14px 16px;">
            <div style="font-size:11px;font-weight:700;letter-spacing:1px;color:#94a3b8;text-transform:uppercase;">Crédito {{ $c->codigo }}</div>
            <div style="margin-top:6px;font-size:14px;color:#0f172a;"><strong>{{ $c->nombreEquipo() }}</strong></div>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:10px;border-top:1px solid #f1f5f9;">
                @if ($tipo === 'contrato')
                    <tr><td style="{{ $fila }}">Precio de venta a plazos</td><td style="{{ $valor }}">{{ $bs($c->precio_credito) }}</td></tr>
                    @if ($c->valor_permuta > 0)
                        <tr><td style="{{ $fila }}">Equipo entregado en permuta</td><td style="{{ $valor }}">− {{ $bs($c->valor_permuta) }}</td></tr>
                    @endif
                    <tr><td style="{{ $fila }}">Forma de pago</td><td style="{{ $valor }}white-space:normal;">{{ \App\Support\Creditos\Cartera::resumenPlan($c) }}</td></tr>
                    <tr><td style="{{ $fila }}">Total a pagar en cuotas</td><td style="{{ $valor }}">{{ $bs($c->total_a_pagar) }}</td></tr>
                @elseif ($tipo === 'recibo')
                    <tr><td style="{{ $fila }}">Pagaste ({{ $d['metodo'] }}, {{ $d['fecha'] }})</td><td style="{{ $valor }}">{{ $bs($d['monto']) }}</td></tr>
                    @if ($d['proxima'])
                        <tr><td style="{{ $fila }}">Próxima cuota ({{ $d['proxima']['vence'] }})</td><td style="{{ $valor }}">{{ $bs($d['proxima']['monto']) }}</td></tr>
                    @endif
                @elseif ($tipo === 'constancia')
                    <tr><td style="{{ $fila }}">Total pagado</td><td style="{{ $valor }}">{{ $bs($c->pagado()) }}</td></tr>
                    <tr><td style="{{ $fila }}">Pagado el</td><td style="{{ $valor }}">{{ $c->pagado_en?->format('d/m/Y') }}</td></tr>
                @else
                    <tr><td style="{{ $fila }}">{{ ucfirst($d['cuota']) }} · vence {{ $d['vence'] }}</td><td style="{{ $valor }}">{{ $bs($d['monto']) }}</td></tr>
                    @if (($d['vencido'] ?? 0) > ($d['monto'] ?? 0))
                        <tr><td style="{{ $fila }}">Total vencido</td><td style="{{ $valor }}">{{ $bs($d['vencido']) }}</td></tr>
                    @endif
                @endif
            </table>
            @if ($tipo === 'recibo')
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:10px;background:#011446;border-radius:12px;"><tr>
                    <td style="padding:12px 14px;font-size:13px;font-weight:700;color:#9aa3c7;">Saldo pendiente</td>
                    <td align="right" style="padding:12px 14px;font-size:18px;font-weight:900;color:#C6CB36;white-space:nowrap;">{{ $bs($d['saldo']) }}</td>
                </tr></table>
            @endif
        </td></tr>
    </table>

    @if (in_array($tipo, ['recordatorio', 'recibo'], true))
        <p style="margin:14px 0 0;font-size:13px;line-height:1.6;color:#64748b;">Puedes pagar en la tienda en efectivo, QR, transferencia o tarjeta. Si pagas por QR o transferencia, envíanos el comprobante por WhatsApp y lo registramos.</p>
    @endif
    @if ($tipo === 'contrato' && $c->contrato_sha256)
        <p style="margin:14px 0 0;font-size:11px;line-height:1.6;color:#94a3b8;word-break:break-all;">Huella SHA-256 del PDF firmado: {{ $c->contrato_sha256 }}. Sirve para comprobar que el archivo no cambió.</p>
    @endif
@endsection

@section('pie')
    Te escribimos por tu crédito {{ $c->codigo }}. Responde este correo y te atendemos desde {{ config('mail.casillas.ventas') }}.
@endsection
