<?php

namespace App\Support;

use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;

/**
 * Códigos QR como imagen PNG (data URI), listos para incrustar en un PDF o en
 * una página. Se dibujan con GD, que ya trae PHP, así que no hace falta
 * Imagick ni ningún servicio externo.
 */
class CodigoQr
{
    public static function pngDataUri(string $texto, int $tamano = 300): ?string
    {
        try {
            $png = (new Writer(new GDLibRenderer($tamano, 1)))->writeString($texto);
        } catch (\Throwable) {
            return null;
        }

        return 'data:image/png;base64,' . base64_encode($png);
    }
}
