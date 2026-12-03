<?php

namespace App\Mail;

use App\Models\Certificate;
use App\Support\PdfCertificado;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Correo al estudiante cuando se le emite un certificado, con el PDF adjunto.
 *
 * La tarea de cola se programa cada minuto en routes/console.php.
 * El correo se procesa después de guardar el certificado y usa la misma
 * plantilla que la descarga cuando el certificado se genera automáticamente.
 */
class CertificadoEmitidoMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Certificate $certificado)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Tu certificado está listo - Sistema de Semilleros');
    }

    public function content(): Content
    {
        $this->certificado->loadMissing(['usuario:id,name', 'evento:id,titulo']);

        return new Content(
            markdown: 'emails.certificado-emitido',
            with: [
                'certificado' => $this->certificado,
                'urlVerificacion' => route('certificados.verificar', $this->certificado->codigo),
            ],
        );
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        // Si el administrador subió un PDF firmado, se envía ese; si no, el
        // que genera la plantilla institucional.
        $propio = $this->certificado->archivo_certificado;
        if ($propio && \Illuminate\Support\Facades\Storage::disk('public')->exists($propio)) {
            return [
                Attachment::fromStorageDisk('public', $propio)
                    ->as(PdfCertificado::nombreArchivo($this->certificado))
                    ->withMime('application/pdf'),
            ];
        }

        return [
            Attachment::fromData(
                fn () => PdfCertificado::generar($this->certificado)->output(),
                PdfCertificado::nombreArchivo($this->certificado),
            )->withMime('application/pdf'),
        ];
    }
}
