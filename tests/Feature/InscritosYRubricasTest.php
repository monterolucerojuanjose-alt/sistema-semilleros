<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\Rubrica;
use App\Models\User;
use App\Support\CompletarCarreras;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Carrera obligatoria, detalle e inscritos de eventos para la gestión, y
 * rúbricas solo para administrador y coordinador (reutilizables al crear eventos).
 */
class InscritosYRubricasTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol, array $datos = []): User
    {
        $u = User::factory()->create($datos + ['facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas']);
        $u->assignRole(Role::findOrCreate($rol));

        return $u;
    }

    private function evento(User $creador): Evento
    {
        return Evento::create([
            'titulo' => 'Encuentro de prueba', 'descripcion' => 'x', 'fecha_inicio' => now()->addDays(3),
            'estado' => 'activo', 'creado_por' => $creador->id,
        ]);
    }

    public function test_los_usuarios_sin_carrera_reciben_una_de_su_facultad(): void
    {
        $sinCarrera = User::factory()->create(['facultad' => 'Ciencias de la Salud', 'programa' => null]);
        $sinNada = User::factory()->create(['facultad' => null, 'programa' => null]);

        CompletarCarreras::ejecutar();

        $this->assertSame('Enfermería', $sinCarrera->fresh()->programa);
        $this->assertSame(['Ingeniería', 'Ingeniería de Sistemas'], [$sinNada->fresh()->facultad, $sinNada->fresh()->programa]);
    }

    public function test_admin_y_coordinador_ven_el_detalle_y_los_inscritos_con_facultad_y_carrera(): void
    {
        $coordinador = $this->usuario('Coordinador');
        $evento = $this->evento($coordinador);
        $autor = $this->usuario('Estudiante', ['name' => 'Ana Autora']);
        $integrante = $this->usuario('Estudiante', ['name' => 'Luis Integrante', 'facultad' => 'Ciencias de la Salud', 'programa' => 'Enfermería']);
        $evento->participantes()->create([
            'user_id' => $autor->id, 'titulo_proyecto' => 'Proyecto conjunto', 'descripcion_proyecto' => 'x', 'estado' => 'pendiente',
            'participantes' => [['nombre' => $integrante->name, 'email' => $integrante->email]],
        ]);

        foreach ([$coordinador, $this->usuario('Administrador')] as $gestor) {
            $this->actingAs($gestor)->get(route('eventos.show', $evento))->assertOk();
            $this->actingAs($gestor)->get(route('eventos.participantes', $evento))->assertInertia(fn ($p) => $p
                ->component('Eventos/Participantes')
                ->has('participantes', 1)
                ->has('participantes.0.estudiantes', 2)
                ->where('participantes.0.estudiantes.0.es_autor', true)
                ->where('participantes.0.estudiantes.1.programa', 'Enfermería')
                ->where('participantes.0.estudiantes.1.facultad', 'Ciencias de la Salud')
                ->has('facultades.Ingeniería'));
        }

        $this->actingAs($autor)->get(route('eventos.participantes', $evento))->assertForbidden();
    }

    public function test_las_rubricas_son_solo_de_admin_y_coordinador_y_no_se_crean_sueltas(): void
    {
        $rubrica = Rubrica::create(['nombre' => 'General']);

        foreach (['Docente/Tutor', 'Jurado', 'Estudiante'] as $rol) {
            $this->actingAs($this->usuario($rol))->get(route('rubricas.index'))->assertForbidden();
            $this->get(route('rubricas.show', $rubrica))->assertForbidden();
        }

        $this->actingAs($this->usuario('Coordinador'))->get(route('rubricas.index'))->assertOk();
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('rubricas.create'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('rubricas.store'));
        $this->post('/rubricas', ['nombre' => 'Suelta'])->assertStatus(405);
        $this->assertSame(1, Rubrica::count());
    }

    public function test_una_rubrica_de_un_evento_no_se_elimina_hasta_borrar_el_evento(): void
    {
        $coordinador = $this->usuario('Coordinador');
        $evento = $this->evento($coordinador);
        $rubrica = Rubrica::create(['nombre' => 'Del evento', 'evento_id' => $evento->id, 'es_principal' => true]);

        $this->actingAs($coordinador)->delete(route('rubricas.destroy', $rubrica))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'está programada para el evento «Encuentro de prueba»')
                && str_contains($m, 'primero elimina el evento'));
        $this->assertModelExists($rubrica);

        // Al eliminar el evento, la rúbrica queda libre y ya se puede borrar.
        $this->delete(route('eventos.destroy', $evento));
        $this->assertNull($rubrica->fresh()->evento_id);
        $this->delete(route('rubricas.destroy', $rubrica))->assertSessionHas('success');
        $this->assertModelMissing($rubrica);
    }

    public function test_pendientes_resultados_e_historial_filtran_por_facultad_y_carrera(): void
    {
        $coordinador = $this->usuario('Coordinador');
        $evento = $this->evento($coordinador);
        $sistemas = $this->usuario('Estudiante', ['name' => 'Ana Sistemas']);
        $enfermeria = $this->usuario('Estudiante', ['name' => 'Eva Enfermera', 'facultad' => 'Ciencias de la Salud', 'programa' => 'Enfermería']);
        foreach ([$sistemas, $enfermeria] as $e) {
            $evento->participantes()->create(['user_id' => $e->id, 'titulo_proyecto' => "Proyecto de {$e->name}", 'descripcion_proyecto' => 'x', 'estado' => 'pendiente']);
        }

        $this->actingAs($coordinador)->get(route('propuestas.pendientes'))->assertInertia(fn ($p) => $p
            ->component('Eventos/Propuestas')->has('propuestas', 1)
            ->where('propuestas.0.usuario.name', 'Ana Sistemas'));
        $this->get(route('historial-inscripciones.index', ['programa' => 'Enfermería']))
            ->assertInertia(fn ($p) => $p->has('inscripciones.data', 0));

        $this->actingAs($this->usuario('Administrador'))
            ->get(route('historial-inscripciones.index', ['programa' => 'Enfermería']))->assertInertia(fn ($p) => $p
            ->has('inscripciones.data', 1)->where('inscripciones.data.0.usuario.name', 'Eva Enfermera'));
        $this->get(route('historial-inscripciones.index', ['search' => 'Sistemas']))->assertInertia(fn ($p) => $p
            ->has('inscripciones.data', 1)->where('inscripciones.data.0.usuario.name', 'Ana Sistemas'));
        $this->get(route('historial-inscripciones.index', ['facultad' => 'Ciencias de la Salud']))->assertInertia(fn ($p) => $p
            ->has('inscripciones.data', 1));

        $this->get(route('resultados-evaluacion.index', ['facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas']))
            ->assertOk()->assertInertia(fn ($p) => $p->where('filters.programa', 'Ingeniería de Sistemas')->has('estadisticas.aprobados'));
    }

    public function test_propuestas_por_carrera_respetan_el_programa_del_proyecto_y_protegen_las_rutas_directas(): void
    {
        $sistemas = $this->usuario('Coordinador');
        $civil = $this->usuario('Coordinador', ['programa' => 'Ingeniería Civil']);
        $enfermeria = $this->usuario('Coordinador', ['facultad' => 'Ciencias de la Salud', 'programa' => 'Enfermería']);
        $sinPrograma = $this->usuario('Coordinador', ['programa' => null]);
        $administrador = $this->usuario('Administrador');
        $evento = $this->evento($administrador);

        $crear = fn (array $autor, array $datos) => $evento->participantes()->create($datos + [
            'user_id' => $this->usuario('Estudiante', $autor)->id, 'estado' => 'pendiente', 'titulo_proyecto' => 'Propuesta',
        ]);
        $pendiente = $crear([], ['titulo_proyecto' => 'Pendiente de Sistemas']);
        $aceptada = $crear(['programa' => 'Ingeniería Civil'], [
            'titulo_proyecto' => 'Aceptada de Sistemas', 'estado' => 'aprobado',
            'programa_proyecto' => 'Ingeniería de Sistemas', 'facultad_proyecto' => 'Ingeniería', 'horario' => '14:15',
        ]);
        $rechazada = $crear(['programa' => 'Ingeniería Civil'], [
            'titulo_proyecto' => 'Rechazada de Sistemas', 'estado' => 'rechazado', 'carrera' => 'Ingenieria de Sistemas',
        ]);
        $ajena = $crear(['programa' => 'Ingeniería Civil'], ['titulo_proyecto' => 'Pendiente de Civil']);
        $salud = $crear(['facultad' => 'Ciencias de la Salud', 'programa' => 'Enfermería'], ['estado' => 'rechazado']);

        $this->actingAs($sistemas)->get(route('propuestas.index', ['estado' => 'aceptadas']))
            ->assertInertia(fn ($p) => $p->where('vistaInicial', 'aceptadas')->has('propuestas', 3)
                ->where('propuestas', fn ($filas) => collect($filas)->pluck('id')->sort()->values()->all()
                    === [$pendiente->id, $aceptada->id, $rechazada->id]));
        $this->get(route('propuestas.ver', $aceptada))->assertInertia(fn ($p) => $p->where('propuesta.horario', '14:15'));
        $this->get(route('propuestas.ver', $ajena))->assertNotFound();
        $this->post(route('propuestas.aprobar', $ajena), ['horario' => '09:00'])->assertNotFound();
        $this->post(route('propuestas.rechazar', $ajena), ['motivo_rechazo' => 'Motivo válido'])->assertNotFound();
        $this->get(route('historial-inscripciones.show', $ajena))->assertNotFound();
        $this->get(route('resultados-evaluacion.show', $ajena))->assertNotFound();
        $this->get(route('eventos.participantes', $evento))->assertInertia(fn ($p) => $p->has('participantes', 3));
        $this->getJson(route('reportes.preview', ['tipo_reporte' => 'postulaciones']))->assertJsonPath('total', 3);
        $this->assertSame('pendiente', $ajena->fresh()->estado);

        foreach ([[$civil, $ajena], [$enfermeria, $salud]] as [$coordinador, $propuesta]) {
            $this->actingAs($coordinador)->get(route('propuestas.index'))
                ->assertInertia(fn ($p) => $p->has('propuestas', 1)->where('propuestas.0.id', $propuesta->id));
        }

        $this->actingAs($sinPrograma)->get(route('propuestas.index'))->assertInertia(fn ($p) => $p->has('propuestas', 0));
        $this->actingAs($administrador)->get(route('propuestas.index'))->assertInertia(fn ($p) => $p->has('propuestas', 5));
    }

    public function test_al_crear_un_evento_se_ofrecen_las_rubricas_anteriores_para_reutilizar(): void
    {
        $coordinador = $this->usuario('Coordinador');
        $completa = Rubrica::create(['nombre' => 'Rúbrica 2025', 'descripcion' => 'Instrucciones', 'evento_id' => $this->evento($coordinador)->id]);
        $completa->criterios()->createMany([
            ['criterio' => 'Claridad', 'peso' => 60, 'puntaje_maximo' => 5],
            ['criterio' => 'Impacto', 'peso' => 40, 'puntaje_maximo' => 5],
        ]);
        Rubrica::create(['nombre' => 'Incompleta'])->criterios()->create(['criterio' => 'X', 'peso' => 10, 'puntaje_maximo' => 5]);

        $this->actingAs($coordinador)->get(route('eventos.create'))->assertInertia(fn ($p) => $p
            ->has('rubricasReutilizables', 1)
            ->where('rubricasReutilizables.0.nombre', 'Rúbrica 2025')
            ->where('rubricasReutilizables.0.evento', 'Encuentro de prueba')
            ->has('rubricasReutilizables.0.criterios', 2));
    }
}
