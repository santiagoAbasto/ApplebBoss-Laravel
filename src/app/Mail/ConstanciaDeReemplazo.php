<?php

namespace App\Mail;

use App\Models\VentaReemplazo;
use App\Support\Documentos\Documento;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * La constancia para el cliente cuyo equipo vendido quedó en la tienda para cambiarlo por otro: qué equipo, por qué y
 * hasta qué día se entrega el reemplazo, con el PDF adjunto. El destinatario lo pone quien envía.
 */
class ConstanciaDeReemplazo extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public VentaReemplazo $reemplazo) {}

    public static function pdf(VentaReemplazo $reemplazo): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pdf.constancia_reemplazo', self::datos($reemplazo));
    }

    public static function nombreArchivo(VentaReemplazo $reemplazo): string
    {
        return 'constancia-de-cambio-' . Str::slug((string) $reemplazo->venta->codigo_nota) . '.pdf';
    }

    /** Lo que comparten el correo y el PDF. */
    private static function datos(VentaReemplazo $reemplazo): array
    {
        $venta = $reemplazo->venta->loadMissing('vendedor');
        $fecha = fn ($dia) => Carbon::parse($dia)->translatedFormat('d \d\e F \d\e Y');

        return [
            'reemplazo' => $reemplazo,
            'venta'     => $venta,
            'nombre'    => Documento::nombreDePila($venta),
            'recibido'  => $fecha($reemplazo->recibido_en),
            'entrega'   => $fecha($reemplazo->entrega_estimada),
            'compra'    => $fecha($venta->fecha ?? $venta->created_at),
            'plazo'     => $reemplazo->plazoEnTexto(),
            'motivo'    => Str::lcfirst($reemplazo->motivo),
        ];
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address(config('mail.casillas.ventas'))],
            subject: 'Constancia de cambio de tu equipo · ' . $this->reemplazo->venta->codigo_nota,
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.constancia-reemplazo', with: self::datos($this->reemplazo));
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => self::pdf($this->reemplazo)->output(), self::nombreArchivo($this->reemplazo))->withMime('application/pdf')];
    }
}
