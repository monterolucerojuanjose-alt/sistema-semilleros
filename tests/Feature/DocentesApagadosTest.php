<?php

namespace Tests\Feature;

use App\Models\Semillero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Con DOCENTES_ACTIVOS apagado el rol Docente/Tutor no se ofrece en ninguna
 * pantalla ni se puede asignar; el responsable de un semillero es un
 * coordinador. Al encenderlo todo vuelve a aparecer.
 */
class DocentesApagadosTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $coordinador;
    private User $docente;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['semilleros.docentes_activos' => false]);
        foreach (['Administrador', 'Coordinador', 'Docente/Tutor', 'Jurado', 'Estudiante'] as $rol) {
            Role::findOrCreate($rol);
        }
        $this->admin = $this->usuario('Administrador');
        $this->coordinador = $this->usuario('Coordinador');
        $this->docente = $this->usuario('Docente/Tutor');
    }

    private function usuario(string $rol): User
    {
        $u = User::factory()->create(['facultad' => 'Ciencias de la Salud', 'programa' => 'Enfermería']);
        $u->assignRole($rol);

        return $u;
    }

    private function semillero(User $responsable): array
    {
        return ['nombre' => 'Semillero nuevo', 'descripcion' => 'x', 'linea_tematica' => 'Salud', 'facultad' => 'Ciencias de la Salud',
            'programa' => 'Enfermería', 'tutor_id' => $responsable->id, 'estudiantes' => []];
    }

    public function test_el_rol_docente_no_aparece_ni_se_puede_asignar(): void
    {
        $sinDocente = fn ($roles) => ! collect($roles)->pluck('name')->contains('Docente/Tutor');

        $this->actingAs($this->admin)->get(route('users.create'))->assertInertia(fn ($p) => $p
            ->where('roles', $sinDocente)->where('docentesActivos', false));
        $this->get(route('users.index'))->assertInertia(fn ($p) => $p
            ->where('roles', $sinDocente)->missing('roleStats.Docente/Tutor'));
        $this->get(route('notificaciones.create'))->assertInertia(fn ($p) => $p
            ->where('roles', fn ($roles) => ! collect($roles)->contains('Docente/Tutor')));

        $this->post(route('users.store'), [
            'name' => 'Docente nuevo', 'email' => 'docente.nuevo@umariana.edu.co', 'password' => 'Clave12345', 'password_confirmation' => 'Clave12345',
            'role' => 'Docente/Tutor', 'facultad' => 'Ciencias de la Salud', 'programa' => 'Enfermería',
        ])->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'docente.nuevo@umariana.edu.co']);
    }

    public function test_el_responsable_del_semillero_solo_puede_ser_coordinador(): void
    {
        $this->actingAs($this->admin)->get(route('semilleros.create'))->assertInertia(fn ($p) => $p
            ->where('tutores', fn ($t) => collect($t)->pluck('id')->contains($this->coordinador->id) && ! collect($t)->pluck('id')->contains($this->docente->id)));

        $this->post(route('semilleros.store'), $this->semillero($this->docente))
            ->assertSessionHasErrors(['tutor_id' => 'El responsable debe ser un coordinador.']);
        $this->assertSame(0, Semillero::count());

        $this->post(route('semilleros.store'), $this->semillero($this->coordinador))->assertSessionHasNoErrors();
        $this->assertSame(1, Semillero::count());
    }

    public function test_al_encenderlo_el_docente_vuelve_a_aparecer(): void
    {
        config(['semilleros.docentes_activos' => true]);

        $this->actingAs($this->admin)->get(route('users.create'))->assertInertia(fn ($p) => $p
            ->where('roles', fn ($roles) => collect($roles)->pluck('name')->contains('Docente/Tutor')));
        $this->post(route('semilleros.store'), $this->semillero($this->docente))->assertSessionHasNoErrors();
    }
}
