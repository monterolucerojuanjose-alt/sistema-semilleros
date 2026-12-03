<?php

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Address;

/**
 * Las cuentas de demostración (demo.*, recorrido.*, etc.) tienen correos
 * @umariana.edu.co inventados que podrían pertenecer a personas reales.
 * Antes de enviar cualquier correo se quitan esas direcciones; si no queda
 * ningún destinatario, el envío se cancela. Todo queda en el registro.
 *
 * Patrones en config('mail.no_enviar_a'). Laravel lo registra solo por estar
 * en app/Listeners (php artisan event:list --event=MessageSending).
 */
class BloquearCorreosDePrueba
{
    public function handle(MessageSending $evento): ?bool
    {
        $patrones = config('mail.no_enviar_a', []);
        if ($patrones === []) {
            return null;
        }

        $correo = $evento->message;
        $bloqueadas = [];
        $filtrar = function (array $direcciones) use ($patrones, &$bloqueadas): array {
            return array_values(array_filter($direcciones, function (Address $direccion) use ($patrones, &$bloqueadas) {
                $email = Str::lower($direccion->getAddress());
                foreach ($patrones as $patron) {
                    if (Str::is(Str::lower($patron), $email)) {
                        $bloqueadas[] = $email;

                        return false;
                    }
                }

                return true;
            }));
        };

        $para = $filtrar($correo->getTo());
        $copia = $filtrar($correo->getCc());
        $oculta = $filtrar($correo->getBcc());

        if ($bloqueadas === []) {
            return null;
        }

        Log::info('Correo no enviado a cuentas de prueba', [
            'asunto' => $correo->getSubject(),
            'direcciones' => $bloqueadas,
        ]);

        if ($para === [] && $copia === [] && $oculta === []) {
            return false; // Cancela el envío: todos eran cuentas de prueba.
        }

        $correo->to(...$para)->cc(...$copia)->bcc(...$oculta);

        return null;
    }
}
