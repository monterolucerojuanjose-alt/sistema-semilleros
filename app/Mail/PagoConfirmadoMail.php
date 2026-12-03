<?php

namespace App\Mail;

use App\Models\Pago;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Correo al estudiante cuando su pago de inscripción queda confirmado. */
class PagoConfirmadoMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Pago $pago)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Pago confirmado - Sistema de Semilleros');
    }

    public function content(): Content
    {
        $this->pago->loadMissing(['participante.evento', 'participante.usuario']);

        return new Content(markdown: 'emails.pago-confirmado', with: [
            'pago' => $this->pago,
            'participante' => $this->pago->participante,
            'evento' => $this->pago->participante->evento,
        ]);
    }
}
