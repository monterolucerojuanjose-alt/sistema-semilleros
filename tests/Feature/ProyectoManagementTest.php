<?php

namespace Tests\Feature;

use App\Models\Proyecto;
use App\Models\Semillero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Support\ProyectoParaPostulacion;
use Tests\TestCase;

class ProyectoManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_only_create_projects_in_approved_semilleros(): void
    {
        $student = $this->createUserWithRole('Estudiante');
        $tutor = $this->createUserWithRole('Docente/Tutor');
        $semillero = Semillero::create([
            'nombre' => 'Semillero Alfa',
            'descripcion' => 'Descripcion del semillero alfa',
            'linea_tematica' => 'Innovacion',
            'tutor_id' => $tutor->id,
            'estado' => 'activo',
        ]);

        $response = $this->actingAs($student)->post(route('proyectos.store'), [
            'titulo' => 'Proyecto no autorizado',
            'resumen' => str_repeat('Resumen valido ', 5),
            'semillero_id' => $semillero->id,
        ]);

        $response->assertSessionHas('error');
        $this->assertDatabaseCount('proyectos', 0);
    }

    public function test_project_creation_generates_consecutive_codes(): void
    {
        $admin = $this->createUserWithRole('Administrador');
        $tutor = $this->createUserWithRole('Docente/Tutor');
        $semillero = Semillero::create([
            'nombre' => 'Semillero Beta',
            'descripcion' => 'Descripcion del semillero beta',
            'linea_tematica' => 'Investigacion aplicada',
            'tutor_id' => $tutor->id,
            'estado' => 'activo',
        ]);

        $this->actingAs($admin)->post(route('proyectos.store'), [
            'titulo' => 'Primer proyecto',
            'resumen' => str_repeat('Resumen suficientemente largo. ', 3),
            'semillero_id' => $semillero->id,
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('proyectos.store'), [
            'titulo' => 'Segundo proyecto',
            'resumen' => str_repeat('Otro resumen suficientemente largo. ', 3),
            'semillero_id' => $semillero->id,
        ])->assertRedirect();

        $codigos = Proyecto::orderBy('id')->pluck('codigo')->all();
        $year = now()->format('Y');

        $this->assertSame([
            "FAC-{$year}-001",
            "FAC-{$year}-002",
        ], $codigos);
    }

    public function test_historical_feedback_remains_private_and_cannot_be_changed(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $tutor = $this->createUserWithRole('Docente/Tutor');
        $coordinador = $this->createUserWithRole('Coordinador');
        $estudiante = $this->createUserWithRole('Estudiante');
        $otroEstudiante = $this->createUserWithRole('Estudiante');
        $proyecto = ProyectoParaPostulacion::crear($estudiante, $tutor);
        $version = ProyectoParaPostulacion::versionAprobada($proyecto, $tutor);
        $ruta = 'retroalimentacion/anterior/comentarios.pdf';
        Storage::disk('local')->put($ruta, "%PDF-1.4\nObservaciones anteriores");
        $version->forceFill(['retroalimentacion_archivo' => $ruta, 'observaciones_tutor' => 'Observaciones anteriores.'])->save();
        $descargar = route('versiones.retroalimentacion', $version);

        $this->actingAs($estudiante)->get($descargar)->assertDownload('comentarios.pdf');
        $this->get(route('mi-semillero', ['semillero' => $proyecto->semillero_id]))->assertInertia(fn ($page) => $page
            ->where('semillero.proyecto.versiones.0.nombre_retroalimentacion', 'comentarios.pdf')
            ->missing('semillero.proyecto.versiones.0.retroalimentacion_archivo')
        );
        Storage::disk('public')->assertMissing($ruta);
        $this->actingAs($otroEstudiante)->get($descargar)->assertForbidden();

        foreach ([$tutor, $coordinador] as $gestor) {
            $this->actingAs($gestor)->put("/proyectos/{$proyecto->id}/version/{$version->id}/revision", [
                'estado_revision' => 'revisado',
            ])->assertNotFound();
        }
        $this->assertSame('Observaciones anteriores.', $version->refresh()->observaciones_tutor);
    }

    public function test_tutor_can_consult_and_download_deliveries_of_the_assigned_semillero(): void
    {
        Storage::fake();
        $tutor = $this->createUserWithRole('Docente/Tutor');
        $otroTutor = $this->createUserWithRole('Docente/Tutor');
        $estudiante = $this->createUserWithRole('Estudiante');
        $proyecto = ProyectoParaPostulacion::crear($estudiante, $tutor);
        $anterior = ProyectoParaPostulacion::versionAprobada($proyecto, $tutor, 'primera.pdf');
        $reciente = ProyectoParaPostulacion::versionAprobada($proyecto, $tutor, 'ultima.pdf');
        $miSemillero = route('mis-semilleros.show', $proyecto->semillero_id);

        $this->actingAs($tutor)->get(route('proyectos.show', $proyecto))->assertRedirect($miSemillero);
        $this->get($miSemillero)->assertInertia(fn ($page) => $page
            ->has('proyectos.0.versiones', 2)
            ->where('proyectos.0.versiones.0.id', $reciente->id)
            ->where('proyectos.0.versiones.1.id', $anterior->id)
            ->missing('proyectos.0.versiones.0.estado_revision')
        );
        $descargar = route('versiones.download', $anterior);
        $this->get($descargar)->assertDownload('primera.pdf');
        $this->actingAs($otroTutor)->get($descargar)->assertForbidden();
    }
    public function test_only_the_coordinator_can_assign_students_of_the_semillero_to_the_team(): void
    {
        $tutor = $this->createUserWithRole('Docente/Tutor');
        $autor = $this->createUserWithRole('Estudiante');
        $coautor = $this->createUserWithRole('Estudiante');
        $otro = $this->createUserWithRole('Estudiante');
        $base = ProyectoParaPostulacion::crear($autor, $tutor);
        $semillero = $base->semillero;
        $semillero->update(['facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas']);
        $coordinador = $this->createUserWithRole('Coordinador');
        $coordinador->update(['facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas']);
        $coautor->update(['facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas']);
        $otro->update(['facultad' => 'Ingeniería', 'programa' => 'Ingeniería Civil']);
        $semillero->usuarios()->attach([$coautor->id, $otro->id], [
            'rol_en_semillero' => 'estudiante', 'estado_solicitud' => 'aprobado', 'fecha' => now(),
        ]);
        $datos = [
            'titulo' => 'Investigación en equipo',
            'resumen' => str_repeat('Resumen de la investigación en equipo. ', 3),
            'semillero_id' => $semillero->id,
        ];

        // El proyecto base del helper ocupa al autor: se libera para esta prueba.
        $base->delete();
        $this->actingAs($autor)->post(route('proyectos.store'), $datos + ['coautores' => [$coautor->id]])->assertSessionHasErrors('coautores');
        $this->post(route('proyectos.store'), $datos)->assertSessionHasNoErrors();
        $proyecto = Proyecto::where('titulo', $datos['titulo'])->firstOrFail();
        $editarEquipo = route('proyectos.equipo.update', $proyecto);
        $this->put($editarEquipo, ['coautores' => [$coautor->id]])->assertForbidden();
        $this->actingAs($this->createUserWithRole('Administrador'))->put($editarEquipo, ['coautores' => [$coautor->id]])->assertForbidden();
        $this->actingAs($coordinador)->put($editarEquipo, ['coautores' => [$otro->id]])->assertSessionHasErrors('coautores');
        $this->put($editarEquipo, ['coautores' => [$coautor->id]])->assertSessionHas('success');
        $this->assertSame([$coautor->id], $proyecto->coautores()->pluck('users.id')->all());
        // La edición del estudiante se hace en «Mi Semillero».
        $this->actingAs($autor)->get(route('proyectos.edit', $proyecto))->assertRedirect(route('mi-semillero', ['semillero' => $semillero->id]));
        $this->get(route('mi-semillero', ['semillero' => $semillero->id]))->assertInertia(fn ($page) => $page
            ->where('semillero.proyecto.coautores.0.id', $coautor->id)
        );
        $this->put(route('proyectos.update', $proyecto), $datos + ['coautores' => [$autor->id]])->assertSessionHasErrors('coautores');
        $this->put(route('proyectos.update', $proyecto), $datos)->assertSessionHasNoErrors();
        $this->assertSame([$coautor->id], $proyecto->coautores()->pluck('users.id')->all());
        $this->actingAs($coordinador)->put($editarEquipo, ['coautores' => []])->assertSessionHas('success');
        $this->assertSame([], $proyecto->coautores()->pluck('users.id')->all());
    }

    public function test_only_students_on_the_project_team_can_upload_versions(): void
    {
        $disco = Storage::fake();
        $tutor = $this->createUserWithRole('Docente/Tutor');
        $autor = $this->createUserWithRole('Estudiante');
        $coautor = $this->createUserWithRole('Estudiante');
        $ajeno = $this->createUserWithRole('Estudiante');
        $administrador = $this->createUserWithRole('Administrador');
        $coordinador = $this->createUserWithRole('Coordinador');
        $proyecto = ProyectoParaPostulacion::crear($autor, $tutor);
        $proyecto->coautores()->attach($coautor);
        $proyecto->semillero->update(['facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas', 'coordinador_id' => $coordinador->id]);
        $coordinador->update(['facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas']);
        $subir = route('proyectos.upload-version', $proyecto);
        $archivo = fn () => UploadedFile::fake()->createWithContent('entrega.pdf', "%PDF-1.4\nEntrega");

        foreach ([$administrador, $coordinador, $tutor, $ajeno] as $usuario) {
            $this->actingAs($usuario)->post($subir, ['archivo' => $archivo()])->assertForbidden();
        }
        $this->assertSame([], $disco->allFiles('proyectos'));

        foreach ([$autor, $coautor] as $estudiante) {
            $this->actingAs($estudiante)->post($subir, ['archivo' => $archivo()])->assertSessionHas('success');
        }
        $this->assertSame([$autor->id, $coautor->id], $proyecto->versiones()->orderBy('id')->pluck('creado_por')->all());

        $this->actingAs($administrador)->get(route('proyectos.edit', $proyecto))->assertInertia(fn ($p) => $p
            ->where('puedeAsignarCoautores', false));
        $this->get(route('proyectos.index'))->assertInertia(fn ($p) => $p
            ->where('proyectos.data.0.versiones_count', 2)
            ->where('proyectos.data.0.ultima_version.id', $proyecto->ultimaVersion()->value('versiones_proyecto.id')));
    }

    private function createUserWithRole(string $roleName): User
    {
        $role = Role::findOrCreate($roleName);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
