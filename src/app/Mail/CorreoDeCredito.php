<?php

namespace App\Mail;

use App\Models\Credito;
use App\Support\Creditos\Cartera;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Los correos de una venta a crédito, con el diseño de la tienda:
 * - contrato:     el contrato firmado y el cronograma (PDF adjunto);
 * - recibo:       lo pagado, el saldo y la próxima cuota;
 * - recordatorio: antes, el día o después del vencimiento;
 * - constancia:   la cancelación total y el traspaso del registro de los IMEI (PDF adjunto).
 * Los montos del recibo y del recordatorio llegan en $datos tal como estaban al registrarse (el correo va por cola).
 */
class CorreoDeCredito extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Credito $credito, public string $tipo, public array $datos = []) {}

    public function envelope(): Envelope
    {
        $c = $this->credito;
        $asunto = match ($this->tipo) {
            'contrato'     => "Tu contrato de crédito {$c->codigo} · Apple Boss",
            'recibo'       => "Recibimos tu pago · Crédito {$c->codigo}",
            'constancia'   => "¡Terminaste de pagar! Constancia del crédito {$c->codigo}",
            default        => ($this->datos['dias'] ?? 0) > 0
                ? "Tu cuota está pendiente · Crédito {$c->codigo}"
                : "Recordatorio de tu cuota · Crédito {$c->codigo}",
        };

        return new Envelope(replyTo: [new Address(config('mail.casillas.ventas'))], subject: $asunto);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.credito', with: [
            'c'      => $this->credito,
            'tipo'   => $this->tipo,
            'd'      => $this->datos,
            'nombre' => \App\Support\Creditos\Recordatorios::nombreDePila($this->credito),
            'bs'     => fn ($n) => 'Bs ' . Cartera::bs($n),
        ]);
    }

    public function attachments(): array
    {
        $c = $this->credito;

        return match ($this->tipo) {
            'contrato'   => $c->contrato_pdf
                ? [Attachment::fromStorageDisk(Cartera::DISCO, $c->contrato_pdf)->as("contrato-{$c->codigo}.pdf")->withMime('application/pdf')]
                : [],
            'constancia' => [Attachment::fromData(fn () => Cartera::constanciaPdf($c)->output(), "constancia-{$c->codigo}.pdf")->withMime('application/pdf')],
            default      => [],
        };
    }
}
