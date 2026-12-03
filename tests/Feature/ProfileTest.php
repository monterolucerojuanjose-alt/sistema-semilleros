<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_shows_academic_details_only_for_non_admins(): void
    {
        Role::findOrCreate('Administrador');
        Role::findOrCreate('Estudiante');

        $admin = User::factory()->create();
        $admin->assignRole('Administrador');

        $student = User::factory()->create();
        $student->assignRole('Estudiante');

        $adminProps = $this->actingAs($admin)->get('/profile')->viewData('page')['props'];
        $studentProps = $this->actingAs($student)->get('/profile')->viewData('page')['props'];

        $this->assertFalse($adminProps['mostrarDatosAcademicos']);
        $this->assertTrue($studentProps['mostrarDatosAcademicos']);
    }

    public function test_profile_information_can_be_updated_by_admin(): void
    {
        Role::findOrCreate('Administrador');
        $user = User::factory()->create();
        $user->assignRole('Administrador');

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test.user@umariana.edu.co',
                'facultad' => 'Humanidades y Ciencias Sociales',
                'programa' => 'Psicología',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test.user@umariana.edu.co', $user->email);
        $this->assertNull($user->facultad);
        $this->assertNull($user->programa);
        $this->assertNull($user->email_verified_at);
    }

    public function test_student_cannot_change_career_from_profile(): void
    {
        Role::findOrCreate('Estudiante');
        $student = User::factory()->create([
            'facultad' => 'Ingeniería',
            'programa' => 'Ingeniería de Sistemas',
        ]);
        $student->assignRole('Estudiante');

        $response = $this
            ->actingAs($student)
            ->patch('/profile', [
                'name' => 'Estudiante Actualizado',
                'email' => $student->email,
                'facultad' => 'Humanidades y Ciencias Sociales',
                'programa' => 'Derecho',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $student->refresh();

        $this->assertSame('Estudiante Actualizado', $student->name);
        $this->assertSame('Ingeniería', $student->facultad);
        $this->assertSame('Ingeniería de Sistemas', $student->programa);
    }

    /** Corrección de los jurados: al cambiar el correo, el nuevo debe ser institucional. */
    public function test_el_correo_nuevo_debe_ser_institucional(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/profile', ['name' => 'Test User', 'email' => 'externo@gmail.com'])
            ->assertSessionHasErrors('email');

        $this->assertNotSame('externo@gmail.com', $user->fresh()->email);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }
}
