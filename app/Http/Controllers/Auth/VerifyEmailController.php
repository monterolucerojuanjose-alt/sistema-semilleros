<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 * CONTROLADOR DE VERIFICACIÓN DE CORREO
 * ============================================================================
 *
 * Atiende el enlace que el usuario recibe por correo tras registrarse y marca
 * su dirección como verificada.
 *
 * Es un controlador «invocable»: tiene un único método __invoke, porque
 * atiende una sola acción y no el conjunto habitual de index/create/store.
 */
class VerifyEmailController extends Controller
{
    /**
     * Marca como verificado el correo del usuario.
     *
     * @param  EmailVerificationRequest  $request  Petición que ya ha comprobado
     *         que la firma del enlace es válida y no ha caducado. Esa validación
     *         es lo que impide que alguien verifique un correo ajeno cambiando
     *         el identificador de la dirección.
     * @return RedirectResponse Redirección al panel con el aviso de verificado.
     */
    public function __invoke(EmailVerificationRequest $request): RedirectResponse
    {
        $verificado = DB::transaction(function () use ($request) {
            $usuario = User::query()->lockForUpdate()->findOrFail($request->user()->getKey());
            abort_unless(hash_equals(sha1($usuario->getEmailForVerification()), (string) $request->route('hash')), 403);

            if ($usuario->hasVerifiedEmail()) {
                return true;
            }
            if ($usuario->plazoVerificacionVencido()) {
                return false;
            }

            if ($usuario->markEmailAsVerified()) {
                event(new Verified($usuario));
            }

            return true;
        });

        if (! $verificado) {
            return redirect()->route('verification.notice');
        }

        // El parámetro «verified=1» es lo que la pantalla lee para mostrar el
        // mensaje de confirmación al usuario.
        return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
    }
}
