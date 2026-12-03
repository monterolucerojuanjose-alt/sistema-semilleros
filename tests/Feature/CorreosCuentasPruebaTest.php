<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Los correos se envían de verdad a los usuarios reales, pero nunca a las
 * direcciones inventadas de las cuentas de prueba (demo.*, recorrido.*…).
 */
class CorreosCuentasPruebaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array']);
    }

    private function enviados(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->all();
    }

    private function enviarA(string ...$direcciones): void
    {
        Mail::raw('Prueba', fn ($m) => $m->to($direcciones)->subject('Prueba'));
    }

    public function test_un_usuario_real_recibe_el_correo(): void
    {
        $this->enviarA('persona.real@gmail.com');

        $this->assertCount(1, $this->enviados());
    }

    public function test_las_cuentas_de_prueba_no_reciben_correo(): void
    {
        foreach (['demo.estudiante.sistemas@umariana.edu.co', 'recorrido.est01@umariana.edu.co', 'coordinador.rol@umariana.edu.co', 'admin@umariana.edu.co', 'DEMO.Tutor.Civil@umariana.edu.co'] as $direccion) {
            $this->enviarA($direccion);
        }

        $this->assertCount(0, $this->enviados());
    }

    public function test_si_hay_mezcla_solo_sale_para_el_usuario_real(): void
    {
        $this->enviarA('demo.jurado.civil@umariana.edu.co', 'persona.real@gmail.com');

        $enviados = $this->enviados();
        $this->assertCount(1, $enviados);
        $destinos = array_map(fn ($a) => $a->getAddress(), $enviados[0]->getEnvelope()->getRecipients());
        $this->assertSame(['persona.real@gmail.com'], $destinos);
    }

    public function test_la_recuperacion_de_contrasena_llega_a_un_usuario_real(): void
    {
        $usuario = User::factory()->create(['email' => 'persona.real@gmail.com']);

        $this->post(route('password.email'), ['email' => $usuario->email])->assertSessionHasNoErrors();

        $enviados = $this->enviados();
        $this->assertCount(1, $enviados);
        $this->assertStringContainsString('reset-password', $enviados[0]->toString());
    }

    public function test_la_recuperacion_de_una_cuenta_de_prueba_no_sale(): void
    {
        $usuario = User::factory()->create(['email' => 'demo.estudiante.derecho@umariana.edu.co']);

        $this->post(route('password.email'), ['email' => $usuario->email]);

        $this->assertCount(0, $this->enviados());
    }
}
