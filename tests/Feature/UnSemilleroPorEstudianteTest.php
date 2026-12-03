<?php

namespace Tests\Feature;

use App\Models\Semillero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Un estudiante pertenece a un solo semillero. Los docentes (tutores) y los
 * coordinadores sí pueden estar en varios.
 */
class UnSemilleroPorEstudianteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $tutor;
    private Semillero $primero;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        foreach (['Administrador', 'Coordinador', 'Docente/Tutor', 'Jurado', 'Estudiante'] as $rol) {
            Role::findOrCreate($rol);
        }
        $this->admin = $this->usuario('Administrador');
        $this->tutor = $this->usuario('Docente/Tutor');
        $this->primero = $this->semillero('Semillero de Enfermería', $this->tutor);
    }

    private function usuario(string $rol): User
    {
        $u = User::factory()->create(['facultad' => 'Ciencias de la Salud', 'programa' => 'Enfermería']);
        $u->assignRole($rol);

        return $u;
    }

    private function semillero(string $nombre, User $tutor): Semillero
    {
        return Semillero::create(['nombre' => $nombre, 'descripcion' => 'x', 'linea_tematica' => 'Salud', 'facultad' => 'Ciencias de la Salud', 'programa' => 'Enfermería', 'tutor_id' => $tutor->id, 'estado' => 'activo']);
    }

    private function inscribir(Semillero $semillero, User $usuario, string $rol = 'estudiante', string $estado = 'aprobado'): void
    {
        $semillero->usuarios()->attach($usuario->id, ['rol_en_semillero' => $rol, 'estado_solicitud' => $estado, 'fecha' => now()]);
    }

    private function datos(array $extra = []): array
    {
        return ['nombre' => 'Enfermería 2', 'descripcion' => 'x', 'linea_tematica' => 'Salud', 'facultad' => 'Ciencias de la Salud', 'programa' => 'Enfermería', 'tutor_id' => $this->tutor->id, 'estado' => 'activo'] + $extra;
    }

    public function test_no_se_puede_crear_un_semillero_con_un_estudiante_que_ya_esta_en_otro(): void
    {
        $ana = $this->usuario('Estudiante');
        $libre = $this->usuario('Estudiante');
        $this->inscribir($this->primero, $ana);

        $this->actingAs($this->admin)->get(route('semilleros.create'))->assertInertia(fn ($p) => $p
            ->where('estudiantes', fn ($e) => collect($e)->pluck('id')->contains($libre->id) && ! collect($e)->pluck('id')->contains($ana->id)));

        $this->post(route('semilleros.store'), $this->datos(['estudiantes' => [$ana->id, $libre->id]]))
            ->assertSessionHasErrors(['estudiantes' => 'Un estudiante solo puede pertenecer a un semillero. Ya están inscritos en otro: ' . $ana->name . ' («Semillero de Enfermería»).']);
        $this->assertSame(1, Semillero::count());

        $this->post(route('semilleros.store'), $this->datos(['estudiantes' => [$libre->id]]))->assertSessionHasNoErrors();
        $this->assertSame(2, Semillero::count());
    }

    public function test_el_mismo_tutor_puede_llevar_varios_semilleros(): void
    {
        $this->actingAs($this->admin)->post(route('semilleros.store'), $this->datos(['estudiantes' => [$this->usuario('Estudiante')->id]]))->assertSessionHasNoErrors();
        $this->post(route('semilleros.store'), $this->datos(['nombre' => 'Enfermería 3', 'estudiantes' => [$this->usuario('Estudiante')->id]]))->assertSessionHasNoErrors();

        $this->assertSame(3, Semillero::where('tutor_id', $this->tutor->id)->count());
    }

    public function test_el_tutor_es_obligatorio_y_los_estudiantes_se_agregan_despues(): void
    {
        $ana = $this->usuario('Estudiante');

        // Sin tutor: no se crea.
        $this->actingAs($this->admin)->post(route('semilleros.store'), array_merge($this->datos(), ['tutor_id' => null]))
            ->assertSessionHasErrors('tutor_id');
        $this->assertSame(1, Semillero::count());

        // Con tutor y sin estudiantes: se crea (los estudiantes se agregan después).
        $this->post(route('semilleros.store'), $this->datos(['estudiantes' => []]))->assertSessionHasNoErrors();
        $this->assertSame(2, Semillero::count());
        $nuevo = Semillero::where('nombre', 'Enfermería 2')->firstOrFail();
        $this->assertSame(0, $nuevo->miembrosAprobados()->count());

        // Después se agrega un estudiante desde la ficha, y se puede volver a retirar.
        $this->post(route('semilleros.miembros.agregar', $nuevo), ['user_id' => $ana->id])->assertSessionHas('success');
        $this->delete(route('semilleros.miembros.quitar', [$nuevo, $ana]))->assertSessionHas('success');
        $this->assertFalse($nuevo->miembrosAprobados()->whereKey($ana->id)->exists());
    }

    public function test_al_editar_se_conservan_los_propios_pero_no_se_traen_de_otro(): void
    {
        $segundo = $this->semillero('Enfermería 2', $this->tutor);
        $ana = $this->usuario('Estudiante');
        $luis = $this->usuario('Estudiante');
        $this->inscribir($this->primero, $ana);
        $this->inscribir($segundo, $luis);

        $this->actingAs($this->admin)->get(route('semilleros.edit', $segundo))->assertInertia(fn ($p) => $p
            ->where('estudiantes', fn ($e) => collect($e)->pluck('id')->contains($luis->id) && ! collect($e)->pluck('id')->contains($ana->id)));

        $this->put(route('semilleros.update', $segundo), $this->datos(['estudiantes' => [$luis->id, $ana->id]]))
            ->assertSessionHasErrors('estudiantes');
        $this->put(route('semilleros.update', $segundo), $this->datos(['estudiantes' => [$luis->id]]))
            ->assertSessionHasNoErrors();
    }

    public function test_no_se_puede_agregar_desde_la_ficha_ni_aprobar_su_solicitud(): void
    {
        $segundo = $this->semillero('Enfermería 2', $this->tutor);
        $ana = $this->usuario('Estudiante');
        $docente = $this->usuario('Docente/Tutor');
        $this->inscribir($this->primero, $ana);
        $this->inscribir($this->primero, $docente, 'docente');

        $this->actingAs($this->admin)->get(route('semilleros.show', $segundo))->assertInertia(fn ($p) => $p
            ->where('candidatos', fn ($c) => ! collect($c)->pluck('id')->contains($ana->id) && collect($c)->pluck('id')->contains($docente->id)));

        $this->post(route('semilleros.miembros.agregar', $segundo), ['user_id' => $ana->id])->assertSessionHas('error');
        $this->assertFalse($segundo->usuarios()->whereKey($ana->id)->exists());

        // Los docentes sí pueden estar en varios semilleros.
        $this->post(route('semilleros.miembros.agregar', $segundo), ['user_id' => $docente->id])->assertSessionHas('success');

        // Una solicitud pendiente de alguien que ya está en otro semillero no se aprueba.
        $this->inscribir($segundo, $ana, 'estudiante', 'pendiente');
        $this->put(route('semilleros.approve-join', [$segundo, $ana]), ['estado' => 'aprobado'])->assertSessionHas('error');
        $this->assertSame('pendiente', $segundo->usuarios()->whereKey($ana->id)->first()->pivot->estado_solicitud);
    }
}
