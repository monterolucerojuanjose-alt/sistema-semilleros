<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_a_student_with_academic_details_and_email_confirmation(): void
    {
        Notification::fake();
        $admin = $this->administrador();
        Role::findOrCreate('Estudiante');

        $this->actingAs($admin)->get(route('users.create'))->assertInertia(fn ($page) => $page
            ->component('Users/Create')
            ->where('dominio', '@umariana.edu.co')
            ->where('facultades.Ingeniería.3', 'Ingeniería de Sistemas')
        );

        $this->post(route('users.store'), $this->datosUsuario(['email' => 'Estudiante@UMARIANA.edu.co']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users.index'));
        $this->assertAuthenticatedAs($admin);

        $student = User::where('email', 'estudiante@umariana.edu.co')->firstOrFail();
        $this->assertSame('Ingeniería', $student->facultad);
        $this->assertSame('Ingeniería de Sistemas', $student->programa);
        $this->assertSame('activo', $student->estado);
        $this->assertTrue($student->hasRole('Estudiante'));
        $this->assertNull($student->email_verified_at);
        $notificacion = Notification::sent($student, VerifyEmail::class)->sole();

        $this->actingAs($student)->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $this->get($notificacion->toMail($student)->actionUrl)->assertRedirect();
        $this->assertTrue($student->fresh()->hasVerifiedEmail());
    }

    public function test_admin_creation_rejects_external_emails_and_invalid_academic_details(): void
    {
        Notification::fake();
        $this->actingAs($this->administrador());
        Role::findOrCreate('Estudiante');

        $this->post(route('users.store'), $this->datosUsuario(['email' => 'persona@umariana.edu.co.example']))
            ->assertSessionHasErrors('email');
        $this->post(route('users.store'), $this->datosUsuario(['facultad' => null, 'programa' => null]))
            ->assertSessionHasErrors(['facultad', 'programa']);
        $this->post(route('users.store'), $this->datosUsuario(['programa' => 'Enfermería']))
            ->assertSessionHasErrors('programa');
        Notification::assertNothingSent();
    }

    public function test_every_account_requires_faculty_and_program_and_new_email_addresses_must_be_confirmed(): void
    {
        Notification::fake();
        // Todos los usuarios llevan facultad y carrera, también el administrador.
        $this->actingAs($this->administrador())->post(route('users.store'), $this->datosUsuario([
            'role' => 'Administrador',
            'facultad' => null,
            'programa' => null,
        ]))->assertSessionHasErrors(['facultad', 'programa']);

        $this->post(route('users.store'), $this->datosUsuario([
            'role' => 'Administrador',
            'facultad' => 'Ingeniería',
            'programa' => 'Ingeniería de Sistemas',
            'estado' => 'inactivo',
        ]))->assertSessionHasNoErrors();

        $usuario = User::where('email', 'estudiante@umariana.edu.co')->firstOrFail();
        $this->assertSame('Ingeniería de Sistemas', $usuario->programa);
        $this->assertSame('activo', $usuario->estado);
        $this->assertNull($usuario->email_verified_at);
        Notification::assertSentTo($usuario, VerifyEmail::class);
        $usuario->markEmailAsVerified();

        $cambios = ['name' => $usuario->name, 'role' => 'Administrador', 'estado' => 'activo', 'facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas'];
        $this->put(route('users.update', $usuario), ['programa' => null] + $cambios + ['email' => $usuario->email])
            ->assertSessionHasErrors('programa');
        $this->put(route('users.update', $usuario), $cambios + ['email' => 'externo@example.com'])
            ->assertSessionHasErrors('email');
        $this->assertTrue($usuario->fresh()->hasVerifiedEmail());
        $this->put(route('users.update', $usuario), $cambios + ['email' => 'nuevo@umariana.edu.co'])
            ->assertSessionHasNoErrors();
        $this->assertNull($usuario->fresh()->email_verified_at);
        $this->assertTrue($usuario->fresh()->vencimientoVerificacionCorreo()->isFuture());
        Notification::assertSentTo($usuario->fresh(), VerifyEmail::class, 2);
    }

    public function test_admin_can_filter_pending_users_separately_from_active_users(): void
    {
        $admin = $this->administrador();
        $pendiente = User::factory()->unverified()->create(['estado' => 'activo']);
        $vencido = User::factory()->unverified()->create(['estado' => 'activo']);
        $vencido->forceFill(['email_verification_expires_at' => now()->subMinute()])->save();
        $this->actingAs($admin)->get(route('users.index'))
            ->assertInertia(fn ($page) => $page->has('users.data', 2));
        $this->actingAs($admin)->get(route('users.index', ['estado' => 'pendiente']))
            ->assertInertia(fn ($page) => $page->has('users.data', 1)->where('users.data.0.id', $pendiente->id));
        $this->get(route('users.index', ['estado' => 'activo']))
            ->assertInertia(fn ($page) => $page->has('users.data', 1)->where('users.data.0.id', $admin->id));
    }

    private function administrador(): User
    {
        $usuario = User::factory()->create();
        $usuario->assignRole(Role::findOrCreate('Administrador'));

        return $usuario;
    }

    private function datosUsuario(array $cambios = []): array
    {
        return array_replace([
            'name' => 'Usuario de prueba',
            'email' => 'estudiante@umariana.edu.co',
            'password' => 'Clave.Prueba123',
            'password_confirmation' => 'Clave.Prueba123',
            'role' => 'Estudiante',
            'facultad' => 'Ingeniería',
            'programa' => 'Ingeniería de Sistemas',
        ], $cambios);
    }
}
