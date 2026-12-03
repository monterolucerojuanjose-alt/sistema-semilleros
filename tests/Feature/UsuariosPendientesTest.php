<?php

namespace Tests\Feature;

use App\Models\Semillero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Una cuenta «pendiente» (creada por el administrador y que aún no confirma
 * su correo institucional) no está registrada oficialmente: no puede entrar,
 * ni ser inscrita en un semillero, ni ser tutora, jurado o recibir
 * certificados hasta que confirme.
 */
class UsuariosPendientesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Semillero $semillero;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        foreach (['Administrador', 'Coordinador', 'Docente/Tutor', 'Jurado', 'Estudiante'] as $rol) {
            Role::findOrCreate($rol);
        }
        $this->admin = $this->usuario('Administrador');
        $tutor = $this->usuario('Docente/Tutor');
        $this->semillero = Semillero::create(['nombre' => 'Semillero IA', 'descripcion' => 'x', 'linea_tematica' => 'IA', 'facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas', 'tutor_id' => $tutor->id, 'estado' => 'activo']);
    }

    private function usuario(string $rol, bool $verificado = true): User
    {
        $u = User::factory()->create(['facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas', 'email_verified_at' => $verificado ? now() : null]);
        $u->assignRole(Role::findOrCreate($rol));

        return $u;
    }

    public function test_el_usuario_creado_por_el_administrador_queda_pendiente_y_no_entra(): void
    {
        $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Marcela Gómez', 'email' => 'marcela.gomez@umariana.edu.co', 'password' => 'Clave-Segura-2026', 'password_confirmation' => 'Clave-Segura-2026',
            'role' => 'Estudiante', 'facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas',
        ])->assertSessionHasNoErrors();

        $marcela = User::where('email', 'marcela.gomez@umariana.edu.co')->firstOrFail();
        $this->assertNull($marcela->email_verified_at);

        $this->actingAs($marcela)->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    }

    public function test_no_aparece_ni_se_puede_agregar_a_un_semillero(): void
    {
        $pendiente = $this->usuario('Estudiante', verificado: false);
        $activo = $this->usuario('Estudiante');

        $this->actingAs($this->admin)->get(route('semilleros.show', $this->semillero))
            ->assertInertia(fn ($p) => $p->where('candidatos', fn ($c) => collect($c)->pluck('id')->contains($activo->id) && ! collect($c)->pluck('id')->contains($pendiente->id)));

        $this->post(route('semilleros.miembros.agregar', $this->semillero), ['user_id' => $pendiente->id])
            ->assertSessionHas('error');
        $this->assertFalse($this->semillero->usuarios()->whereKey($pendiente->id)->exists());

        $this->post(route('semilleros.miembros.agregar', $this->semillero), ['user_id' => $activo->id])
            ->assertSessionHas('success');
    }

    public function test_no_se_puede_inscribir_ni_poner_de_tutor_al_crear_un_semillero(): void
    {
        $pendiente = $this->usuario('Estudiante', verificado: false);
        $tutorPendiente = $this->usuario('Docente/Tutor', verificado: false);
        $base = ['nombre' => 'Nuevo', 'descripcion' => 'x', 'linea_tematica' => 'IA', 'facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas', 'estado' => 'activo'];

        $this->actingAs($this->admin)->get(route('semilleros.create'))->assertInertia(fn ($p) => $p
            ->where('estudiantes', fn ($e) => ! collect($e)->pluck('id')->contains($pendiente->id))
            ->where('tutores', fn ($t) => ! collect($t)->pluck('id')->contains($tutorPendiente->id)));

        $this->post(route('semilleros.store'), $base + ['tutor_id' => $this->semillero->tutor_id, 'estudiantes' => [$pendiente->id]])
            ->assertSessionHasErrors('estudiantes');
        $this->post(route('semilleros.store'), $base + ['tutor_id' => $tutorPendiente->id, 'estudiantes' => [$this->usuario('Estudiante')->id]])
            ->assertSessionHasErrors('tutor_id');
    }

    public function test_no_recibe_certificados_ni_figura_como_jurado(): void
    {
        $pendiente = $this->usuario('Estudiante', verificado: false);

        $this->actingAs($this->admin)->get(route('certificados.create'))
            ->assertInertia(fn ($p) => $p->where('estudiantes', fn ($e) => ! collect($e)->pluck('id')->contains($pendiente->id)));

        $juradoPendiente = $this->usuario('Jurado', verificado: false);
        $this->assertFalse(User::verificados()->whereKey($juradoPendiente->id)->exists());
        $this->assertTrue(User::verificados()->whereKey($this->admin->id)->exists());
    }
}
