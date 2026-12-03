<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Envía un correo de prueba para comprobar la configuración SMTP del .env.
 *
 *   php artisan correo:probar destinatario@umariana.edu.co
 *
 * Lo usa scripts/configurar_correo_gmail.ps1 al terminar de configurar Gmail.
 * Si el envío falla, muestra el motivo (contraseña errónea, puerto, etc.).
 */
class ProbarCorreo extends Command
{
    protected $signature = 'correo:probar {destino : Correo que recibirá la prueba}';

    protected $description = 'Envía un correo de prueba con la configuración actual del .env';

    public function handle(): int
    {
        $destino = $this->argument('destino');
        $mailer = config('mail.default');

        $this->line("Mailer configurado: {$mailer}");

        try {
            Mail::raw(
                "Hola:\n\nEste es un correo de prueba del Sistema de Semilleros de Investigación.\n"
                . "Si lo recibiste, el envío de correos de verificación y de recuperación de contraseña funciona.\n",
                fn ($mensaje) => $mensaje->to($destino)->subject('Prueba de correo - Sistema de Semilleros')
            );
        } catch (\Throwable $e) {
            $this->error('No se pudo enviar: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info($mailer === 'log'
            ? 'El mailer es «log»: el correo se guardó en storage/logs/laravel.log, no se envió.'
            : "Correo enviado a {$destino}.");

        return self::SUCCESS;
    }
}
