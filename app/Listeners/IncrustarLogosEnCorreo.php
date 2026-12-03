<?php

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSending;

/**
 * Incrusta los logos de la Universidad Mariana en cada correo que sale
 * (corrección 2 de los jurados: correos con la imagen institucional).
 *
 * ¿Por qué incrustar y no poner la dirección web de la imagen?
 *   Las plantillas usan <img src="cid:logo-umariana">. «cid» significa que la
 *   imagen viaja DENTRO del correo como adjunto en línea. Si en cambio se
 *   usara http://127.0.0.1:8000/images/..., Gmail no podría descargarla
 *   (esa dirección solo existe en este computador) y el logo saldría roto.
 *
 * Se ejecuta automáticamente antes de enviar cualquier correo (evento
 * MessageSending de Laravel) y solo incrusta un logo si la plantilla lo usa.
 * No hace falta registrarlo: Laravel descubre solo los listeners de la
 * carpeta app/Listeners (comprobar con: php artisan event:list --event=MessageSending).
 */
class IncrustarLogosEnCorreo
{
    /**
     * Nombre que usa la plantilla (cid:...) => archivo en public/.
     */
    private const LOGOS = [
        'logo-umariana' => 'images/correo/logo-umariana.png',
        'logo-acreditada' => 'images/correo/logo-acreditada.png',
    ];

    public function handle(MessageSending $evento): void
    {
        $correo = $evento->message;            // Symfony\Component\Mime\Email
        $html = (string) $correo->getHtmlBody();

        foreach (self::LOGOS as $nombre => $ruta) {
            $archivo = public_path($ruta);

            if (str_contains($html, "cid:{$nombre}") && is_file($archivo)) {
                // Symfony reemplaza «cid:logo-umariana» por el identificador
                // real del adjunto al armar el mensaje.
                $correo->embedFromPath($archivo, $nombre, 'image/png');
            }
        }
    }
}
