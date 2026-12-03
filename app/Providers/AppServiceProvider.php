<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use App\Models\Semillero;
use App\Models\User;
use App\Models\Proyecto;
use App\Models\Evento;
use App\Models\InscripcionEvento;
use App\Models\EventoParticipante;
use App\Models\Certificate;
use App\Models\Evaluacion;
use App\Models\Rubrica;
use App\Models\VersionProyecto;
use App\Policies\SemilleroPolicy;
use App\Observers\AlertasObserver;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Registra los servicios de la aplicación.
     */
    public function register(): void
    {
        //
    }

    /**
     * Arranca los servicios de la aplicación.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // En el servidor (APP_URL con https) todos los enlaces, formularios y
        // archivos se generan con https, aunque el proxy del hosting hable http.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Registrar políticas
        Gate::policy(Semillero::class, SemilleroPolicy::class);

        // Alertas automáticas (notificaciones con enlace a la pantalla donde
        // se atienden). Ver App\Observers\AlertasObserver.
        foreach ([User::class, Proyecto::class, VersionProyecto::class, Evento::class, EventoParticipante::class, Certificate::class] as $modelo) {
            $modelo::observe(AlertasObserver::class);
        }

        // Textos de los correos de verificación y de recuperación de
        // contraseña (corrección 2 de los jurados). El diseño con el logo de
        // la Universidad Mariana está en resources/views/vendor/mail/html/.
        VerifyEmail::createUrlUsing(fn (User $usuario) => URL::temporarySignedRoute(
            'verification.verify',
            $usuario->vencimientoVerificacionCorreo(),
            ['id' => $usuario->getKey(), 'hash' => sha1($usuario->getEmailForVerification())]
        ));

        VerifyEmail::toMailUsing(function (User $usuario, string $url) {
            return (new MailMessage)
                ->subject('Confirma tu correo - Sistema de Semilleros')
                ->greeting('¡Hola, ' . $usuario->name . '!')
                ->line('Te damos la bienvenida al **Sistema de Gestión de Semilleros de Investigación** de la Universidad Mariana.')
                ->line('Para activar tu cuenta, confirma que este correo institucional es tuyo:')
                ->action('Confirmar mi correo', $url)
                ->line('Confirma tu correo antes del ' . $usuario->vencimientoVerificacionCorreo()->copy()->setTimezone('America/Bogota')->format('d/m/Y H:i') . ' (hora de Colombia).')
                ->line('El plazo es de ' . User::MINUTOS_PARA_VERIFICAR_CORREO . ' minutos. Puedes solicitar otro enlace antes del vencimiento.')
                ->line('Si no creaste esta cuenta, ignora este mensaje.');
        });

        ResetPassword::toMailUsing(function (object $usuario, string $token) {
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $usuario->getEmailForPasswordReset(),
            ], false));

            return (new MailMessage)
                ->subject('Recupera tu contraseña - Sistema de Semilleros')
                ->greeting('¡Hola, ' . $usuario->name . '!')
                ->line('Recibimos una solicitud para cambiar la contraseña de tu cuenta en el **Sistema de Semilleros de Investigación**.')
                ->action('Crear una nueva contraseña', $url)
                ->line('El enlace vence en ' . config('auth.passwords.users.expire') . ' minutos y solo se puede usar una vez.')
                ->line('Si no pediste el cambio, ignora este mensaje: tu contraseña seguirá siendo la misma.');
        });
    }
}
