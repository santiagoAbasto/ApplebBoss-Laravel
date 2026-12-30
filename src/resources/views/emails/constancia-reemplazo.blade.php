@extends('emails.layouts.marca')

@section('etiqueta', 'Constancia · ' . $venta->codigo_nota)
@section('titulo', 'Tu equipo queda con nosotros para el cambio')

@section('contenido')
    <p style="margin:0;font-size:15px;line-height:1.65;color:#475569;">Hola {{ $nombre }}: te confirmamos que recibimos tu <strong style="color:#0f172a;">{{ $reemplazo->equipo }}</strong> de la compra {{ $venta->codigo_nota }}. Por {{ $motivo }}, te lo vamos a cambiar por otro equipo.</p>

    <p style="margin:12px 0 0;font-size:15px;line-height:1.65;color:#475569;">El equipo queda en Apple Boss desde el {{ $recibido }} y el cambio se hace en {{ $plazo }}, a más tardar el <strong style="color:#0f172a;">{{ $entrega }}</strong>. Te avisamos apenas esté listo.</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:18px;border:1px solid #e2e8f0;border-radius:14px;">
        <tr><td style="padding:14px 16px;font-size:13px;color:#64748b;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                @foreach ([
                    ['Compra', $venta->codigo_nota . ' · ' . $compra],
                    ['Equipo recibido', $reemplazo->equipo],
                    ['Motivo del cambio', $reemplazo->motivo],
                    ['Recibido el', $recibido],
                    ['Plazo', $plazo],
                ] as [$rotulo, $valor])
                    <tr>
                        <td style="padding:4px 0;">{{ $rotulo }}</td>
                        <td align="right" style="padding:4px 0 4px 12px;color:#0f172a;font-weight:600;">{{ $valor }}</td>
                    </tr>
                @endforeach
            </table>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:10px;background:#011446;border-radius:12px;"><tr>
                <td style="padding:12px 14px;font-size:13px;font-weight:700;color:#9aa3c7;">Cambio a más tardar el</td>
                <td align="right" style="padding:12px 14px;font-size:16px;font-weight:900;color:#C6CB36;white-space:nowrap;">{{ $entrega }}</td>
            </tr></table>
        </td></tr>
    </table>

    @if ($reemplazo->notas)
        <p style="margin:14px 0 0;font-size:13px;line-height:1.6;color:#64748b;"><strong style="color:#475569;">Nota:</strong> {{ $reemplazo->notas }}</p>
    @endif

    <p style="margin:16px 0 0;font-size:14px;line-height:1.65;color:#475569;">Gracias por tu paciencia. Este correo y el PDF adjunto son tu constancia.</p>
@endsection

@section('pie')
    Te escribimos por tu compra {{ $venta->codigo_nota }}. Responde este correo y te atendemos desde ventas@appleboss.com.bo.
@endsection
