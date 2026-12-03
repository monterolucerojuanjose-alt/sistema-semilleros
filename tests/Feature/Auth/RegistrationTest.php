<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Registro de usuarios, incluidas las correcciones de los jurados:
 *   - solo correos @umariana.edu.co,
 *   - facultad y programa obligatorios y coherentes entre sí,
 *   - correo de verificación obligatorio antes de usar el sistema.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    /** Datos válidos de un registro; cada prueba cambia solo lo que necesita. */
    private function datos(array $cambios = []): array
    {
        return array_merge([
            'name' => 'Test User',
            'email' => 'test.user@umariana.edu.co',
            'facultad' => 'Ingeniería',
            'programa' => 'Ingeniería de Sistemas',
            'password' => 'password',
            'password_confirmation' => 'password',
        ], $cambios);
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get('/register')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Auth/Register')
                ->has('facultades.Ingeniería', 5));
    }

    public function test_new_users_can_register(): void
    {
        Notification::fake();

        $response = $this->post('/register', $this->datos());

        $this->assertAuthenticated();
        $response->assertRedirect(route('verification.notice', absolute: false));

        $usuario = User::where('email', 'test.user@umariana.edu.co')->first();
        $this->assertSame('Ingeniería', $usuario->facultad);
        $this->assertSame('Ingeniería de Sistemas', $usuario->programa);
        $this->assertNull($usuario->email_verified_at, 'La cuenta nueva no debe nacer verificada.');

        // Se envió el correo de verificación.
        Notification::assertSentTo($usuario, VerifyEmail::class);
    }

    public function test_solo_se_aceptan_correos_institucionales(): void
    {
        $this->post('/register', $this->datos(['email' => 'alguien@gmail.com']))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'alguien@gmail.com']);
    }

    public function test_facultad_y_programa_son_obligatorios(): void
    {
        $this->post('/register', $this->datos(['facultad' => '', 'programa' => '']))
            ->assertSessionHasErrors(['facultad', 'programa']);

        $this->assertGuest();
    }

    public function test_el_programa_debe_pertenecer_a_la_facultad(): void
    {
        $this->post('/register', $this->datos(['facultad' => 'Ingeniería', 'programa' => 'Derecho']))
            ->assertSessionHasErrors('programa');

        $this->post('/register', $this->datos(['facultad' => 'Facultad Inventada']))
            ->assertSessionHasErrors('facultad');

        $this->assertGuest();
    }

    public function test_la_facultad_con_coma_en_el_nombre_es_valida(): void
    {
        $this->post('/register', $this->datos([
            'facultad' => 'Ciencias Contables, Económicas y Administrativas',
            'programa' => 'Contaduría Pública',
        ]))->assertSessionHasNoErrors();

        $this->assertAuthenticated();
    }

    public function test_una_cuenta_sin_verificar_no_puede_usar_el_sistema(): void
    {
        $this->post('/register', $this->datos());

        // Cualquier pantalla del sistema redirige a «Verifica tu correo».
        $this->get('/dashboard')->assertRedirect(route('verification.notice', absolute: false));
        $this->get('/semilleros')->assertRedirect(route('verification.notice', absolute: false));

        // La pantalla de aviso sí se puede abrir.
        $this->get(route('verification.notice'))->assertOk();
    }
}
