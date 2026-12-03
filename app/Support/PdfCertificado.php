<?php

namespace App\Support;

use App\Models\Certificate;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Arma el PDF de un certificado con la plantilla institucional.
 *
 * Un solo lugar para la descarga (CertificateController::descargar) y para el
 * adjunto del correo (CertificadoEmitidoMail): así los dos son idénticos.
 * Lleva el logo y el sello de la Universidad Mariana y un QR que abre la
 * página pública de verificación del certificado.
 */
class PdfCertificado
{
    public static function generar(Certificate $certificado): \Barryvdh\DomPDF\PDF
    {
        $certificado->loadMissing(['usuario:id,name', 'evento:id,titulo', 'emisor']);
        $urlVerificacion = route('certificados.verificar', $certificado->codigo);

        return Pdf::loadView('certificados.pdf', [
            'certificado' => $certificado,
            'logo' => RecursosPdf::logo(),
            'logoInstitucional' => RecursosPdf::logoCertificado(),
            'sello' => RecursosPdf::selloCertificado(),
            'qr' => CodigoQr::pngDataUri($urlVerificacion),
            'urlVerificacion' => $urlVerificacion,
        ])->setPaper('A4', 'landscape');
    }

    public static function nombreArchivo(Certificate $certificado): string
    {
        return 'certificado_' . $certificado->codigo . '.pdf';
    }
}
