<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\Evento;
use App\Models\Proyecto;
use App\Models\Semillero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Cada coordinador ve solo lo de SU programa en Resultados de evaluación,
 * Historial de inscripciones, Propuestas pendientes, Certificados y
 * Reportes. Solo el administrador ve todo el sistema.
 */
class CoordinadorPorProgramaTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol, string $programa, string $facultad = 'Ingeniería'): User
    {
        $u = User::factory()->create(['facultad' => $facultad, 'programa' => $programa]);
        $u->assignRole(Role::findOrCreate($rol));

        return $u;
    }

    /** Un semillero, un proyecto, una propuesta (evaluada) y un certificado del programa dado. */
    private function datosDelPrograma(string $programa, Evento $evento, User $jurado): array
    {
        $tutor = $this->usuario('Docente/Tutor', $programa);
        $estudiante = $this->usuario('Estudiante', $programa);
        $semillero = Semillero::create(['nombre' => "Semillero {$programa}", 'descripcion' => 'x', 'linea_tematica' => 'x', 'facultad' => 'Ingeniería', 'programa' => $programa, 'tutor_id' => $tutor->id, 'estado' => 'activo']);
        $proyecto = Proyecto::crearConCodigo(['titulo' => "Proyecto {$programa}", 'resumen' => 'x', 'semillero_id' => $semillero->id, 'autor_id' => $estudiante->id, 'estado' => 'Inscrito']);
        $propuesta = $evento->participantes()->create([
            'user_id' => $estudiante->id, 'titulo_proyecto' => "Propuesta {$programa}", 'descripcion_proyecto' => 'x',
            'estado' => 'pendiente', 'facultad_proyecto' => 'Ingeniería', 'programa_proyecto' => $programa,
            'evaluador_id' => $jurado->id, 'estado_evaluacion' => 'evaluado', 'nota_final' => 80,
        ]);
        $certificado = Certificate::create([
            'codigo' => Certificate::generarCodigo(), 'titulo' => "Certificado {$programa}", 'tipo' => 'ponencia',
            'fecha_emision' => now(), 'user_id' => $estudiante->id, 'emitido_por' => $jurado->id, 'estado' => 'activo',
        ]);

        return compact('semillero', 'proyecto', 'propuesta', 'certificado', 'estudiante');
    }

    public function test_cada_coordinador_ve_solo_su_programa_y_el_admin_todo(): void
    {
        $admin = $this->usuario('Administrador', 'Ingeniería de Sistemas');
        $jurado = $this->usuario('Jurado', 'Ingeniería de Sistemas');
        $evento = Evento::create(['titulo' => 'Encuentro', 'descripcion' => 'x', 'fecha_inicio' => now()->addDay(), 'estado' => 'activo', 'creado_por' => $admin->id]);
        $sistemas = $this->datosDelPrograma('Ingeniería de Sistemas', $evento, $jurado);
        $civil = $this->datosDelPrograma('Ingeniería Civil', $evento, $jurado);

        $coordSistemas = $this->usuario('Coordinador', 'Ingeniería de Sistemas');
        $this->actingAs($coordSistemas);

        // Propuestas pendientes
        $this->get(route('propuestas.pendientes'))->assertInertia(fn ($p) => $p
            ->where('propuestas', fn ($d) => collect($d)->pluck('id')->all() === [$sistemas['propuesta']->id]));
        $this->get(route('propuestas.ver', $civil['propuesta']))->assertNotFound();

        // Historial de inscripciones
        $this->get(route('historial-inscripciones.index'))->assertInertia(fn ($p) => $p
            ->where('inscripciones.data', fn ($d) => collect($d)->pluck('id')->all() === [$sistemas['propuesta']->id]));

        // Resultados de evaluación
        $this->get(route('resultados-evaluacion.index'))->assertInertia(fn ($p) => $p
            ->where('resultados.data', fn ($d) => collect($d)->pluck('id')->all() === [$sistemas['propuesta']->id]));

        // Certificados
        $this->get(route('certificados.index'))->assertInertia(fn ($p) => $p
            ->where('certificados.data', fn ($d) => collect($d)->pluck('id')->all() === [$sistemas['certificado']->id])
            ->where('resumen.total', 1));
        $this->get(route('certificados.show', $civil['certificado']))->assertForbidden();
        $this->get(route('certificados.create'))->assertInertia(fn ($p) => $p
            ->where('estudiantes', fn ($d) => ! collect($d)->pluck('id')->contains($civil['estudiante']->id)));

        // Reportes: aunque pida otro programa, solo recibe el suyo.
        $this->getJson(route('reportes.preview', ['tipo_reporte' => 'proyectos']))->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('datos.0.id', $sistemas['proyecto']->id);
        $this->getJson(route('reportes.preview', ['tipo_reporte' => 'semilleros']))->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('datos.0.id', $sistemas['semillero']->id);
        $this->getJson(route('reportes.preview', ['tipo_reporte' => 'postulaciones', 'programa' => 'Ingeniería Civil']))->assertOk()
            ->assertJsonPath('total', 1);

        // El panorama de Reportes también es solo de su programa.
        $this->get(route('reportes.index'))->assertInertia(fn ($p) => $p
            ->where('panorama.cifras', fn ($c) => collect($c)->pluck('valor', 'clave')->only(['semilleros', 'proyectos', 'propuestas', 'certificados'])->all()
                === ['semilleros' => 1, 'proyectos' => 1, 'propuestas' => 1, 'certificados' => 1]));

        // El administrador ve todo.
        $this->actingAs($admin);
        $this->get(route('propuestas.pendientes'))->assertInertia(fn ($p) => $p->has('propuestas', 2));
        $this->get(route('certificados.index'))->assertInertia(fn ($p) => $p->where('resumen.total', 2));
        $this->getJson(route('reportes.preview', ['tipo_reporte' => 'proyectos']))->assertJsonPath('total', 2);
    }
}
