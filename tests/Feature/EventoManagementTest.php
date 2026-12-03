<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\EventoParticipante;
use App\Models\InscripcionEvento;
use App\Models\Rubrica;
use App\Models\User;
use App\Support\CatalogosEvento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Support\ProyectoParaPostulacion;
use Tests\TestCase;

class EventoManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admin_or_coordinator_can_store_events(): void
    {
        $student = $this->createUserWithRole('Estudiante');

        $response = $this->actingAs($student)->post(route('eventos.store'), [
            'titulo' => 'Evento restringido',
            'descripcion' => 'Descripcion valida para el evento.',
            'precio' => 0,
            'fecha_inicio' => now()->addDay()->format('Y-m-d H:i:s'),
            'estado' => 'activo',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('eventos', ['titulo' => 'Evento restringido']);
    }

    public function test_admin_can_store_events(): void
    {
        $admin = $this->createUserWithRole('Administrador');

        $response = $this->actingAs($admin)->post(route('eventos.store'), [
            'titulo' => 'Encuentro de Semilleros',
            'descripcion' => 'Evento institucional para presentar avances de investigacion.',
            'modalidades_participacion' => [['modalidad' => CatalogosEvento::MODALIDADES[0]]],
            'fecha_inicio' => now()->addDay()->format('Y-m-d H:i:s'),
            'fecha_fin' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'ubicacion' => 'Auditorio Central',
            'cupo_maximo' => 100,
            'estado' => 'activo',
            'rubrica' => $this->datosRubrica(),
        ]);

        $response->assertRedirect(route('eventos.index'));
        $this->assertDatabaseHas('eventos', [
            'titulo' => 'Encuentro de Semilleros',
            'creado_por' => $admin->id,
        ]);
    }

    public function test_admin_can_store_and_update_events_without_estado(): void
    {
        $admin = $this->createUserWithRole('Administrador');

        $storeResponse = $this->actingAs($admin)->post(route('eventos.store'), [
            'titulo' => 'Congreso Automático',
            'descripcion' => 'Evento sin campo estado en el formulario.',
            'modalidades_participacion' => [['modalidad' => CatalogosEvento::MODALIDADES[0]]],
            'fecha_inicio' => now()->addDay()->format('Y-m-d H:i:s'),
            'fecha_fin' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'ubicacion' => 'Auditorio Central',
            'cupo_maximo' => 50,
            'rubrica' => $this->datosRubrica(),
        ]);

        $storeResponse->assertRedirect(route('eventos.index'));
        $this->assertDatabaseHas('eventos', [
            'titulo' => 'Congreso Automático',
            'estado' => 'activo',
        ]);

        $evento = Evento::where('titulo', 'Congreso Automático')->firstOrFail();

        $updateResponse = $this->actingAs($admin)->put(route('eventos.update', $evento), [
            'titulo' => 'Congreso Automático Actualizado',
            'descripcion' => 'Descripción actualizada.',
            'precio' => 0,
            'fecha_inicio' => now()->addDays(3)->format('Y-m-d H:i:s'),
            'fecha_fin' => now()->addDays(4)->format('Y-m-d H:i:s'),
        ]);

        $updateResponse->assertRedirect(route('eventos.index'));
        $this->assertSame('Congreso Automático Actualizado', $evento->fresh()->titulo);
        $this->assertSame('activo', $evento->fresh()->estado);
    }

    public function test_restricted_event_is_visible_and_open_for_enrollment_only_to_allowed_faculties(): void
    {
        Storage::fake();
        Storage::fake('public');
        $coordinador = $this->createUserWithRole('Coordinador', 'Ciencias de la Salud');
        $estudiante = $this->createUserWithRole('Estudiante', 'Ingeniería');
        $estudiante->update(['programa' => 'Ingeniería de Sistemas']);
        $excluido = $this->createUserWithRole('Estudiante', 'Ciencias de la Salud');
        $sinFacultad = $this->createUserWithRole('Estudiante');
        $evento = [
            'titulo' => 'Encuentro de Investigación',
            'descripcion' => 'Presentación de propuestas de semilleros.',
            'precio' => 0,
            'fecha_inicio' => now()->addDay()->toDateTimeString(),
        ];
        $alcance = [
            'alcance_facultades' => 'seleccionadas',
            'rubrica' => $this->datosRubrica(),
            'modalidades_participacion' => [['modalidad' => CatalogosEvento::MODALIDADES[0]]],
        ];

        $this->actingAs($coordinador)->get(route('eventos.create'))->assertOk();
        $this->post(route('eventos.store'), $evento + $alcance)
            ->assertSessionHasErrors('facultades_permitidas');
        $this->post(route('eventos.store'), $evento + $alcance + ['facultades_permitidas' => ['Facultad inexistente']])
            ->assertSessionHasErrors('facultades_permitidas.0');

        $permitidas = ['Ingeniería', 'Humanidades y Ciencias Sociales'];
        $this->post(route('eventos.store'), $evento + $alcance + ['facultades_permitidas' => $permitidas])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('eventos.index'));

        $restringido = Evento::firstOrFail();
        $this->assertSame($permitidas, $restringido->facultades_permitidas);
        $abierto = Evento::create(array_replace($evento, [
            'titulo' => 'Encuentro abierto',
            'estado' => 'activo',
            'creado_por' => $coordinador->id,
        ]));

        $detalle = route('eventos.show', $restringido);
        $inscripcion = route('eventos.inscribir', $restringido);
        $this->get($detalle)->assertOk();

        foreach ([$excluido, $sinFacultad] as $usuario) {
            $this->actingAs($usuario)->get(route('eventos.index'))->assertInertia(fn ($page) => $page
                ->has('eventos', 1)
                ->where('eventos.0.id', $abierto->id)
            );
            $this->get(route('dashboard'))->assertInertia(fn ($page) => $page
                ->has('proximosEventos', 1)
                ->where('proximosEventos.0.id', $abierto->id)
            );
            $this->get($detalle)->assertNotFound();
            $this->post($inscripcion)->assertNotFound();
        }

        $this->actingAs($estudiante)->get(route('eventos.index'))
            ->assertInertia(fn ($page) => $page
                ->has('eventos', 2)
                ->where('eventos', fn ($eventos) => collect($eventos)->pluck('id')->contains($restringido->id))
            );
        $this->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->has('proximosEventos', 2)
            ->where('proximosEventos', fn ($eventos) => collect($eventos)->pluck('id')->contains($restringido->id))
        );
        $this->get($detalle)->assertOk();
        $tutor = $this->createUserWithRole('Docente/Tutor', 'Ingeniería');
        $proyecto = ProyectoParaPostulacion::crear($estudiante, $tutor);
        $version = ProyectoParaPostulacion::versionAprobada($proyecto, $tutor);
        $this->post($inscripcion, $this->conFormato([
            'titulo_proyecto' => 'Proyecto de Ingeniería',
            'descripcion_proyecto' => 'Propuesta de investigación.',
            'version_proyecto_id' => $version->id,
            'modalidad' => CatalogosEvento::MODALIDADES[0],
            'area_participacion' => CatalogosEvento::AREAS_PARTICIPACION[0],
            'participantes' => [['nombre' => $estudiante->name, 'email' => $estudiante->email]],
        ]))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertDatabaseHas('evento_participantes', ['evento_id' => $restringido->id, 'user_id' => $estudiante->id]);

        $this->actingAs($coordinador)->put(route('eventos.update', $restringido), $evento + [
            'alcance_facultades' => 'todas',
            'facultades_permitidas' => $permitidas,
        ])->assertSessionHasNoErrors()->assertRedirect(route('eventos.index'));
        $this->assertNull($restringido->fresh()->facultades_permitidas);
        $this->actingAs($excluido)->get($detalle)->assertOk();
    }

    public function test_el_evento_adjunta_la_ultima_entrega_sin_aprobacion_previa(): void
    {
        Storage::fake();
        Storage::fake('public');
        $tutor = $this->createUserWithRole('Docente/Tutor', 'Ingeniería');
        $estudiante = $this->createUserWithRole('Estudiante', 'Ingeniería');
        $otroEstudiante = $this->createUserWithRole('Estudiante', 'Ingeniería');
        $proyecto = ProyectoParaPostulacion::crear($estudiante, $tutor);
        $evento = Evento::create([
            'titulo' => 'Encuentro con entrega automática',
            'descripcion' => 'Encuentro institucional.',
            'precio' => 0,
            'fecha_inicio' => now()->addDay(),
            'estado' => 'activo',
            'creado_por' => $tutor->id,
        ]);
        $postular = route('eventos.inscribir', $evento);
        $datos = [
            'titulo_proyecto' => $proyecto->titulo,
            'descripcion_proyecto' => $proyecto->resumen,
            'modalidad' => CatalogosEvento::MODALIDADES[0],
            'area_participacion' => CatalogosEvento::AREAS_PARTICIPACION[0],
            'participantes' => [['nombre' => $estudiante->name, 'email' => $estudiante->email]],
        ];

        $this->actingAs($estudiante)->post($postular, $datos)->assertSessionHasErrors('version_proyecto_id');

        $subir = route('proyectos.upload-version', $proyecto);
        $this->actingAs($estudiante)->post($subir, [
            'archivo' => UploadedFile::fake()->createWithContent('avance.pdf', "%PDF-1.4\nPrimera entrega"),
        ])->assertSessionHasNoErrors();
        $primera = $proyecto->ultimaVersion()->firstOrFail();
        $primeraPostulacion = $datos + ['version_proyecto_id' => $primera->id];

        $this->actingAs($otroEstudiante)->post($postular, $this->conFormato($primeraPostulacion))->assertSessionHasErrors('version_proyecto_id');

        $this->actingAs($estudiante)->post($subir, [
            'archivo' => UploadedFile::fake()->createWithContent('avance.pdf', "%PDF-1.4\nSegunda entrega"),
        ])->assertSessionHasNoErrors();
        $segunda = $proyecto->ultimaVersion()->firstOrFail();
        $this->assertNotSame($primera->archivo, $segunda->archivo);
        $this->post($postular, $this->conFormato($primeraPostulacion))->assertSessionHasErrors('version_proyecto_id');

        $segundaPostulacion = $datos + ['version_proyecto_id' => $segunda->id];
        $this->actingAs($estudiante)->get(route('eventos.show', $evento))->assertInertia(fn ($page) => $page
            ->has('documentosParaPostular', 1)
            ->where('documentosParaPostular.0.id', $segunda->id)
        );
        $this->post($postular, $this->conFormato($segundaPostulacion + [
            'archivo_proyecto' => UploadedFile::fake()->create('sin-validar.pdf', 20, 'application/pdf'),
        ]))->assertSessionHasErrors('archivo_proyecto');
        $this->assertNull($segunda->estado_revision);
        $automatica = $this->conFormato($segundaPostulacion);
        unset($automatica['version_proyecto_id']);
        $this->post($postular, $automatica)->assertSessionHasNoErrors()->assertSessionHas('success');

        $participacion = EventoParticipante::firstOrFail();
        $this->assertSame($segunda->id, $participacion->version_proyecto_id);
        $this->assertSame(Storage::get($segunda->archivo), Storage::disk('public')->get($participacion->archivo_proyecto));
        $this->assertSame([['nombre' => $estudiante->name, 'email' => $estudiante->email, 'programa' => $estudiante->programa]], $participacion->participantes);
    }

    public function test_event_uses_the_project_team_and_protects_the_submitted_document_until_all_events_end(): void
    {
        Storage::fake();
        Storage::fake('public');
        $tutor = $this->createUserWithRole('Docente/Tutor', 'Ingeniería');
        $autor = $this->createUserWithRole('Estudiante', 'Ingeniería');
        $coautor = $this->createUserWithRole('Estudiante', 'Ingeniería');
        $proyecto = ProyectoParaPostulacion::crear($autor, $tutor);
        $proyecto->coautores()->attach($coautor);
        $anterior = ProyectoParaPostulacion::versionAprobada($proyecto, $tutor, 'anterior.pdf');
        $version = ProyectoParaPostulacion::versionAprobada($proyecto, $tutor, 'actual.pdf');
        $evento = Evento::create([
            'titulo' => 'Primer evento',
            'descripcion' => 'Prueba de inscripción del equipo.',
            'fecha_inicio' => now()->addDay(),
            'fecha_fin' => now()->addDays(2),
            'estado' => 'activo',
            'creado_por' => $tutor->id,
        ]);
        $segundoEvento = $evento->replicate()->fill([
            'titulo' => 'Segundo evento',
            'fecha_inicio' => now()->addDays(3),
            'fecha_fin' => now()->addDays(4),
        ]);
        $segundoEvento->save();
        $equipo = [
            ['nombre' => $autor->name, 'email' => $autor->email, 'programa' => $autor->programa],
            ['nombre' => $coautor->name, 'email' => $coautor->email, 'programa' => $coautor->programa],
        ];
        $datos = [
            'titulo_proyecto' => $proyecto->titulo,
            'descripcion_proyecto' => $proyecto->resumen,
            'modalidad' => CatalogosEvento::MODALIDADES[0],
            'area_participacion' => CatalogosEvento::AREAS_PARTICIPACION[0],
            'version_proyecto_id' => $version->id,
        ];

        $this->actingAs($autor)->get(route('eventos.index'))->assertInertia(fn ($page) => $page
            ->where('documentosParaPostular.0.participantes', $equipo)
        );
        $this->get(route('eventos.show', $evento))->assertInertia(fn ($page) => $page
            ->where('documentosParaPostular.0.participantes', $equipo)
        );
        $this->post(route('eventos.inscribir', $evento), $this->conFormato($datos))->assertSessionHas('success');
        $this->post(route('eventos.inscribir', $segundoEvento), $this->conFormato($datos + [
            'participantes' => [['nombre' => 'Nombre ajeno', 'email' => 'otra.persona@example.test']],
        ]))->assertSessionHas('success');
        $this->assertSame($equipo, $evento->participantes()->firstOrFail()->participantes);
        $this->assertSame($equipo, $segundoEvento->participantes()->firstOrFail()->participantes);
        $this->assertSame(2, EventoParticipante::count());

        $this->actingAs($tutor)->get(route('proyectos.history', $proyecto))->assertInertia(fn ($page) => $page
            ->where('versiones.0.inscrita_en_evento_vigente', true)
            ->where('versiones.1.inscrita_en_evento_vigente', false)
        );
        $this->delete(route('versiones.delete', $version))->assertSessionHas('error');
        $this->delete(route('versiones.delete', $anterior))->assertSessionHas('success');

        $this->travelTo($evento->fecha_fin->copy()->addMinute());
        $this->delete(route('versiones.delete', $version))->assertSessionHas('error');
        $this->travelTo($segundoEvento->fecha_fin->copy()->addMinute());
        $this->delete(route('versiones.delete', $version))->assertSessionHas('success');
        Storage::disk('public')->assertExists($evento->participantes()->firstOrFail()->archivo_proyecto);
    }

    public function test_tutors_can_consult_events_without_sending_proposals(): void
    {
        $tutor = $this->createUserWithRole('Docente/Tutor', 'Ingeniería');
        $evento = Evento::create([
            'titulo' => 'Evento para consultar',
            'descripcion' => 'Programación institucional.',
            'precio' => 0,
            'fecha_inicio' => now()->addDay(),
            'estado' => 'activo',
            'creado_por' => $tutor->id,
        ]);

        $this->actingAs($tutor)->get(route('eventos.index'))->assertInertia(fn ($page) => $page
            ->where('puedePostular', false)
            ->has('eventos', 1)
        );
        $this->get(route('eventos.show', $evento))->assertInertia(fn ($page) => $page
            ->where('puedePostular', false)
            ->missing('evento.participantes')
            ->has('documentosParaPostular', 0)
        );
        $this->post(route('eventos.inscribir', $evento))->assertForbidden();
        $tutor->assignRole(Role::findOrCreate('Estudiante'));
        $this->actingAs($tutor)->post(route('eventos.inscribir', $evento))->assertForbidden();
    }

    public function test_a_tutor_can_evaluate_assigned_proposals_and_consult_only_personal_grades(): void
    {
        $tutor = $this->createUserWithRole('Docente/Tutor', 'Ingeniería');
        $jurado = $this->createUserWithRole('Jurado');
        $evento = Evento::create([
            'titulo' => 'Encuentro para evaluación',
            'descripcion' => 'Propuestas asignadas a distintos evaluadores.',
            'fecha_inicio' => now()->subHour(),
            'fecha_fin' => now()->addHour(),
            'estado' => 'activo',
            'creado_por' => $jurado->id,
        ]);

        $crearPropuesta = fn (User $evaluador, string $titulo) => EventoParticipante::create([
            'evento_id' => $evento->id,
            'user_id' => $this->createUserWithRole('Estudiante')->id,
            'estado' => 'aprobado',
            'estado_evaluacion' => 'sin_evaluar',
            'evaluador_id' => $evaluador->id,
            'titulo_proyecto' => $titulo,
            'modalidad' => CatalogosEvento::MODALIDADES[0],
        ]);
        $propia = $crearPropuesta($tutor, 'Propuesta asignada al tutor');
        $ajena = $crearPropuesta($jurado, 'Propuesta asignada al jurado');

        $rubrica = Rubrica::create(['nombre' => 'Rúbrica del encuentro']);
        $criterio = $rubrica->criterios()->create(['criterio' => 'Claridad', 'peso' => 50, 'puntaje_maximo' => 5]);
        $segundoCriterio = $rubrica->criterios()->create(['criterio' => 'Pertinencia', 'peso' => 50, 'puntaje_maximo' => 5]);
        $calificacion = [
            'rubrica_id' => $rubrica->id,
            'puntajes' => [$criterio->id => 5, $segundoCriterio->id => 5],
            'analisis_proyecto' => 'El proyecto está bien fundamentado.',
            'fortalezas' => 'Objetivos claros.',
            'debilidades' => 'Poca bibliografía.',
            'recomendaciones' => 'Ampliar las referencias.',
        ];

        $this->actingAs($jurado)->post(route('proyectos.evaluar', $ajena), $calificacion)->assertSessionHasNoErrors();
        $this->actingAs($tutor)->get(route('proyectos.asignados'))->assertInertia(fn ($page) => $page
            ->component('Eventos/ProyectosAsignados')->has('proyectos', 1)->where('proyectos.0.id', $propia->id)
        );
        $this->get(route('proyectos.formulario-evaluacion', $ajena))->assertForbidden();
        $this->get(route('proyectos.formulario-evaluacion', $propia))->assertInertia(fn ($page) => $page
            ->component('Eventos/EvaluarProyecto')->where('rubricas.0.id', $rubrica->id)
        );
        $this->post(route('proyectos.evaluar', $propia), array_replace($calificacion, ['puntajes' => [$criterio->id => 5]]))
            ->assertSessionHasErrors('puntajes');
        $this->assertFalse($propia->evaluaciones()->exists());
        $this->post(route('proyectos.evaluar', $propia), $calificacion)->assertSessionHasNoErrors();

        $evaluacion = $propia->evaluaciones()->firstOrFail();
        $this->get(route('evaluaciones.index'))->assertInertia(fn ($page) => $page
            ->component('Evaluaciones/Index')
            ->where('soloEventos', true)
            ->where('resumen.total', 1)
            ->where('resumen.promedio', 100)
            ->has('evaluacionesEventos', 1)
            ->where('evaluacionesEventos.0.evaluacion_id', $evaluacion->id)
        );
        $this->get(route('evaluaciones.index', ['search' => 'asignada al tutor', 'rubrica_id' => $rubrica->id]))
            ->assertInertia(fn ($page) => $page->has('evaluacionesEventos', 1));
        $this->get(route('evaluaciones.index', ['search' => 'asignada al jurado']))
            ->assertInertia(fn ($page) => $page->has('evaluacionesEventos', 0));
        $this->get(route('evaluaciones.show', $evaluacion))->assertOk();
        $this->get(route('evaluaciones.show', $ajena->evaluaciones()->firstOrFail()))->assertForbidden();
        // La sección de rúbricas es solo del administrador y el coordinador;
        // el tutor ve la rúbrica dentro del formulario de evaluación.
        $this->get(route('rubricas.show', $rubrica))->assertForbidden();
    }

    public function test_coordinator_assigns_two_matching_evaluators_and_grades_are_only_allowed_during_the_event(): void
    {
        Storage::fake();
        $coordinador = $this->createUserWithRole('Coordinador', 'Ingeniería');
        $coordinador->update(['programa' => 'Ingeniería de Sistemas']);
        $estudiante = $this->createUserWithRole('Estudiante', 'Ingeniería');
        $tutor = $this->createUserWithRole('Docente/Tutor', 'Ingeniería');
        $jurado = $this->createUserWithRole('Jurado', 'Ingeniería');
        $otroPrograma = $this->createUserWithRole('Jurado', 'Ingeniería');
        $tutor->update(['programa' => 'Ingeniería de Sistemas']);
        $jurado->update(['programa' => 'Ingeniería de Sistemas']);
        $otroPrograma->update(['programa' => 'Ingeniería Civil']);
        $proyecto = ProyectoParaPostulacion::crear($estudiante, $tutor);
        $proyecto->semillero->update(['programa' => 'Ingeniería de Sistemas']);
        $version = ProyectoParaPostulacion::versionAprobada($proyecto, $tutor);
        $evento = Evento::create([
            'titulo' => 'Evento de ingeniería',
            'descripcion' => 'Calificación con dos evaluadores.',
            'fecha_inicio' => now()->addHour()->startOfSecond(),
            'fecha_fin' => now()->addHours(2)->startOfSecond(),
            'estado' => 'activo',
            'creado_por' => $coordinador->id,
        ]);
        $this->actingAs($estudiante)->post(route('eventos.inscribir', $evento), $this->conFormato([
            'titulo_proyecto' => $proyecto->titulo,
            'descripcion_proyecto' => $proyecto->resumen,
            'version_proyecto_id' => $version->id,
            'modalidad' => CatalogosEvento::MODALIDADES[0],
            'area_participacion' => 'Ingeniería',
        ]))->assertSessionHas('success');
        $propuesta = $evento->participantes()->firstOrFail();
        $this->assertSame('Ingeniería de Sistemas', $propuesta->programa_proyecto);

        $aprobar = route('propuestas.aprobar', $propuesta);
        $programacion = ['programacion' => 'Ponencia', 'aula' => 'B1', 'horario' => '09:00'];
        $this->actingAs($coordinador)->get(route('propuestas.ver', $propuesta))->assertInertia(fn ($page) => $page
            ->missing('revisadaPorTutor')
            ->where('sector.programa', 'Ingeniería de Sistemas')
            ->has('evaluadores', 2)
        );
        foreach (['por la mañana', '24:00', '09:00 - 09:30', ''] as $horario) {
            $this->post($aprobar, array_replace($programacion, ['horario' => $horario]) + ['evaluador_id' => $jurado->id])
                ->assertSessionHasErrors('horario');
            $this->assertSame('pendiente', $propuesta->fresh()->estado);
        }
        $this->post($aprobar, $programacion + ['evaluador_id' => $otroPrograma->id])->assertSessionHasErrors('evaluador_id');
        $this->post($aprobar, $programacion + ['evaluador_id' => $jurado->id, 'segundo_evaluador_id' => $otroPrograma->id])->assertSessionHasErrors('segundo_evaluador_id');
        $this->post($aprobar, $programacion + ['evaluador_id' => $jurado->id, 'segundo_evaluador_id' => $jurado->id])->assertSessionHasErrors('segundo_evaluador_id');
        $this->post($aprobar, $programacion + ['evaluador_id' => $jurado->id, 'segundo_evaluador_id' => $tutor->id])->assertSessionHas('success');
        $this->assertSame([$jurado->id, $tutor->id], $propuesta->refresh()->evaluadorIds());
        $this->assertSame('09:00', $propuesta->horario);
        foreach ([$jurado, $tutor] as $evaluador) {
            $this->assertDatabaseHas('notificaciones', [
                'usuario_id' => $evaluador->id, 'titulo' => 'Tienes un proyecto nuevo por evaluar',
            ]);
        }

        $rubrica = Rubrica::create(['nombre' => 'Rúbrica de prueba']);
        $criterio = $rubrica->criterios()->create(['criterio' => 'Claridad', 'peso' => 100, 'puntaje_maximo' => 5]);
        $datos = [
            'rubrica_id' => $rubrica->id,
            'puntajes' => [$criterio->id => 5],
            'analisis_proyecto' => 'Primer análisis',
            'fortalezas' => 'Presentación correcta.',
            'debilidades' => 'Faltan referencias.',
            'recomendaciones' => 'Revisar fuentes.',
        ];
        $formulario = route('proyectos.formulario-evaluacion', $propuesta);
        $calificar = route('proyectos.evaluar', $propuesta);
        $this->actingAs($tutor)->get(route('proyectos.asignados'))->assertInertia(fn ($page) => $page
            ->where('proyectos.0.id', $propuesta->id)->where('proyectos.0.ventana_evaluacion', 'pendiente')
        );
        $this->get($formulario)->assertInertia(fn ($page) => $page->where('ventanaEvaluacion', 'pendiente')->has('rubricas', 0));
        $this->post($calificar, $datos)->assertSessionHas('error');
        $this->assertFalse($propuesta->evaluaciones()->exists());

        $this->travelTo($evento->fecha_inicio);
        $this->actingAs($otroPrograma)->post($calificar, $datos)->assertForbidden();
        $this->actingAs($jurado)->post($calificar, $datos)->assertSessionHas('success');
        $this->assertSame('en_revision', $propuesta->refresh()->estado_evaluacion);
        $this->assertNull($propuesta->nota_final);
        $this->post($calificar, $datos)->assertSessionHas('error');
        $this->get(route('evaluaciones.index'))->assertInertia(fn ($page) => $page
            ->where('evaluacionesEventos.0.nota_final', '100.00')->where('evaluacionesEventos.0.analisis_proyecto', 'Primer análisis')
        );
        $this->actingAs($tutor)->post($calificar, array_replace($datos, [
            'puntajes' => [$criterio->id => 3], 'analisis_proyecto' => 'Segundo análisis',
        ]))->assertSessionHas('success');
        $this->assertSame('evaluado', $propuesta->refresh()->estado_evaluacion);
        $this->assertEquals(80, $propuesta->nota_final);
        $this->assertSame(2, $propuesta->evaluaciones()->count());
        $this->actingAs($coordinador)->getJson(route('resultados-evaluacion.estadisticas'))
            ->assertJsonPath('por_evaluador.0.evaluador', $jurado->name)
            ->assertJsonPath('por_evaluador.1.evaluador', $tutor->name);

        $this->travelTo($evento->fecha_fin);
        $this->actingAs($tutor)->get($formulario)->assertInertia(fn ($page) => $page
            ->where('ventanaEvaluacion', 'cerrada')->where('calificacion.nota_final', '60.00')->where('calificacion.analisis_proyecto', 'Segundo análisis')
        );
        $this->post($calificar, $datos)->assertSessionHas('error');
        $this->actingAs($estudiante)->get(route('mis-notas.show', $propuesta))->assertInertia(fn ($page) => $page
            ->has('nota.rubricas', 2)->where('nota.nota', 80)
        );
    }

    public function test_new_event_publishes_one_rubric_and_evaluators_can_only_use_it(): void
    {
        $this->travelTo(today()->setHour(12));

        $coordinador = $this->createUserWithRole('Coordinador');
        $estudiante = $this->createUserWithRole('Estudiante');
        $jurado = $this->createUserWithRole('Jurado');
        $datosEvento = [
            'titulo' => 'Evento con rúbrica propia',
            'descripcion' => 'Evento organizado por coordinación.',
            'modalidades_participacion' => [['modalidad' => CatalogosEvento::MODALIDADES[0]]],
            'fecha_inicio' => now()->addHour()->toDateTimeString(),
            'fecha_fin' => now()->addHours(3)->toDateTimeString(),
        ];
        $crear = route('eventos.store');
        $this->actingAs($coordinador)->post($crear, $datosEvento)->assertSessionHasErrors('rubrica');
        $rubrica = $this->datosRubrica();
        $rubrica['criterios'][0]['peso'] = 95;
        $this->post($crear, $datosEvento + ['rubrica' => $rubrica])->assertSessionHasErrors('rubrica.criterios');
        $rubrica['criterios'][0]['peso'] = 'abc';
        $this->post($crear, $datosEvento + ['rubrica' => $rubrica])->assertSessionHasErrors('rubrica.criterios.0.peso');
        $this->assertDatabaseCount('eventos', 0);
        $this->assertDatabaseCount('rubricas', 0);

        $this->post($crear, $datosEvento + ['rubrica' => $this->datosRubrica()])
            ->assertSessionHasNoErrors()->assertRedirect(route('eventos.index'));
        $evento = Evento::firstOrFail();
        $publicada = $evento->rubricas()->firstOrFail();
        $this->assertTrue($publicada->es_principal);
        $this->assertNull($publicada->modalidad);
        $criterio = $publicada->criterios()->firstOrFail();

        $alternativa = Rubrica::create(['nombre' => 'Rúbrica anterior', 'evento_id' => $evento->id, 'modalidad' => CatalogosEvento::MODALIDADES[0]]);
        $otroCriterio = $alternativa->criterios()->create(['criterio' => 'Criterio anterior', 'peso' => 100, 'puntaje_maximo' => 5]);
        $this->delete(route('rubricas.destroy', $publicada))->assertSessionHas('error');
        $this->put(route('rubricas.update', $publicada), array_replace($this->datosRubrica(), [
            'modalidad' => CatalogosEvento::MODALIDADES[0],
        ]))->assertSessionHasErrors('evento_id');
        $this->actingAs($estudiante)->get(route('eventos.show', $evento))->assertInertia(fn ($page) => $page
            ->has('rubricasEvaluacion', 1)
            ->where('rubricasEvaluacion.0.id', $publicada->id)
            ->where('rubricasEvaluacion.0.criterios.0.criterio', 'Calidad de la propuesta')
        );

        $propuesta = $evento->participantes()->create([
            'user_id' => $estudiante->id,
            'estado' => 'aprobado',
            'evaluador_id' => $jurado->id,
            'modalidad' => CatalogosEvento::MODALIDADES[0],
        ]);
        $this->travelTo($evento->fecha_inicio->copy()->addMinute());
        $this->actingAs($jurado)->get(route('proyectos.formulario-evaluacion', $propuesta))
            ->assertInertia(fn ($page) => $page
                ->has('rubricas', 1)->where('rubricas.0.id', $publicada->id)
            );
        $calificar = route('proyectos.evaluar', $propuesta);
        $retroalimentacion = [
            'analisis_proyecto' => 'Análisis de la propuesta.',
            'fortalezas' => 'Presentación clara.',
            'debilidades' => 'Revisar resultados.',
            'recomendaciones' => 'Complementar las fuentes.',
        ];
        $this->post($calificar, $retroalimentacion + [
            'rubrica_id' => $alternativa->id,
            'puntajes' => [$otroCriterio->id => 5],
        ])->assertSessionHasErrors('rubrica_id');
        $this->post($calificar, $retroalimentacion + [
            'puntajes' => [$criterio->id => 5],
        ])->assertSessionHasNoErrors()->assertRedirect(route('proyectos.asignados'));
        $this->assertSame($publicada->id, $propuesta->evaluaciones()->firstOrFail()->rubrica_id);

        $this->actingAs($coordinador)->get(route('eventos.edit', $evento))->assertInertia(fn ($page) => $page
            ->where('rubricaEvento.evaluaciones_exists', true));
        $datos = $datosEvento + ['rubrica' => ['id' => $publicada->id] + $this->datosRubrica()];
        $datos['rubrica']['nombre'] = 'Título corregido';
        $datos['rubrica']['criterios'][0]['peso'] = 100;
        $datos['rubrica']['criterios'][0]['criterio'] = 'Criterio distinto';
        $this->put(route('eventos.update', $evento), $datos)->assertSessionHasErrors('rubrica.criterios');
        unset($datos['rubrica']['criterios']);
        $this->put(route('eventos.update', $evento), $datos)->assertSessionHasNoErrors();
        $this->assertSame('Título corregido', $publicada->fresh()->nombre);
        $this->assertSame($criterio->id, $publicada->criterios()->sole()->id);
    }

    public function test_event_configures_free_and_paid_modalities_for_student_proposals(): void
    {
        Storage::fake();
        Storage::fake('public');
        $coordinador = $this->createUserWithRole('Coordinador', 'Ingeniería');
        $estudiante = $this->createUserWithRole('Estudiante', 'Ingeniería');
        $tutor = $this->createUserWithRole('Docente/Tutor', 'Ingeniería');
        [$gratuita, $pagada, $excluida] = CatalogosEvento::MODALIDADES;
        $inicio = now()->addDay()->setTime(9, 30);
        $fin = $inicio->copy()->addHours(3);
        $datos = [
            'titulo' => 'Congreso con tarifas por modalidad',
            'descripcion' => 'Participación con tarifas diferenciadas.',
            'fecha_inicio' => $inicio->toDateTimeString(),
            'fecha_fin' => $fin->toDateTimeString(),
            'rubrica' => $this->datosRubrica(),
        ];
        $crear = route('eventos.store');
        $this->actingAs($coordinador)->post($crear, $datos)->assertSessionHasErrors('modalidades_participacion');
        $this->post($crear, $datos + ['modalidades_participacion' => [
            ['modalidad' => $pagada],
            ['modalidad' => $pagada, 'precio' => '0.001', 'enlace_pago' => 'javascript:alert(1)'],
        ]])->assertSessionHasErrors([
            'modalidades_participacion.1.modalidad',
            'modalidades_participacion.1.precio',
            'modalidades_participacion.1.enlace_pago',
        ]);
        $this->assertDatabaseCount('eventos', 0);

        $enlace = 'https://pagos.example.test/congreso';
        $opciones = [
            ['modalidad' => $gratuita, 'precio' => '', 'enlace_pago' => ''],
            ['modalidad' => $pagada, 'precio' => '25000.50', 'enlace_pago' => $enlace],
        ];
        $this->post($crear, $datos + ['modalidades_participacion' => $opciones])
            ->assertSessionHasNoErrors()->assertRedirect(route('eventos.index'));
        $evento = Evento::firstOrFail();

        $this->actingAs($estudiante)->get(route('eventos.index'))
            ->assertInertia(fn ($page) => $page->has('eventos.0.opciones_participacion', 2));
        $this->get(route('eventos.show', $evento))->assertInertia(fn ($page) => $page
            ->has('evento.opciones_participacion', 2)
            ->where('evento.opciones_participacion.0.modalidad', $gratuita)
            ->where('evento.opciones_participacion.0.precio', null)
            ->where('evento.opciones_participacion.0.enlace_pago', null)
            ->where('evento.opciones_participacion.1.modalidad', $pagada)
            ->where('evento.opciones_participacion.1.precio', 25000.5)
            ->where('evento.opciones_participacion.1.enlace_pago', $enlace)
        );

        $version = ProyectoParaPostulacion::versionAprobada(ProyectoParaPostulacion::crear($estudiante, $tutor), $tutor);
        $propuesta = [
            'titulo_proyecto' => 'Propuesta de investigación',
            'descripcion_proyecto' => 'Documento aprobado para postular.',
            'version_proyecto_id' => $version->id,
            'area_participacion' => CatalogosEvento::AREAS_PARTICIPACION[0],
        ];
        $postular = route('eventos.inscribir', $evento);
        $this->post($postular, $this->conFormato($propuesta + ['modalidad' => $excluida]))->assertSessionHasErrors('modalidad');
        $this->assertDatabaseCount('evento_participantes', 0);
        $this->post($postular, $this->conFormato($propuesta + ['modalidad' => $pagada]))
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertDatabaseHas('evento_participantes', ['evento_id' => $evento->id, 'modalidad' => $pagada]);

        $this->actingAs($coordinador)->get(route('eventos.edit', $evento))->assertInertia(fn ($page) => $page
            ->where('fechaInicioLocal', $inicio->format('Y-m-d\TH:i'))
            ->where('fechaFinLocal', $fin->format('Y-m-d\TH:i'))
        );
        $this->put(route('eventos.update', $evento), $datos + [
            'modalidades_participacion' => [['modalidad' => $pagada, 'precio' => 35000]],
        ])->assertSessionHasNoErrors()->assertRedirect(route('eventos.index'));
        $this->assertSame([
            ['modalidad' => $pagada, 'precio' => 35000, 'enlace_pago' => null],
        ], $evento->fresh()->opcionesParticipacion());
        $this->assertDatabaseHas('evento_participantes', ['evento_id' => $evento->id, 'modalidad' => $pagada]);
    }

    public function test_al_postular_en_modalidad_paga_se_informa_el_pago_y_su_enlace(): void
    {
        Storage::fake();
        $coordinador = $this->createUserWithRole('Coordinador', 'Ingeniería');
        $estudiante = $this->createUserWithRole('Estudiante', 'Ingeniería');
        $tutor = $this->createUserWithRole('Docente/Tutor', 'Ingeniería');
        $version = ProyectoParaPostulacion::versionAprobada(ProyectoParaPostulacion::crear($estudiante, $tutor), $tutor);
        [$gratis, $pagada] = CatalogosEvento::MODALIDADES;
        $evento = Evento::create([
            'titulo' => 'Encuentro con inscripción paga',
            'descripcion' => 'Una modalidad gratis y otra paga.',
            'fecha_inicio' => now()->addDay()->startOfSecond(),
            'estado' => 'activo',
            'creado_por' => $coordinador->id,
            'modalidades_participacion' => [
                ['modalidad' => $gratis, 'precio' => null, 'enlace_pago' => null],
                ['modalidad' => $pagada, 'precio' => 50000, 'enlace_pago' => 'https://pagos.umariana.edu.co/evento'],
            ],
        ]);

        $this->actingAs($estudiante)->post(route('eventos.inscribir', $evento), $this->conFormato([
            'titulo_proyecto' => 'Proyecto pago',
            'descripcion_proyecto' => 'Descripción de la propuesta.',
            'version_proyecto_id' => $version->id,
            'modalidad' => $pagada,
            'area_participacion' => 'Ingeniería',
        ]))->assertSessionHas('success', fn (string $mensaje) => str_contains($mensaje, '$50.000 COP')
            && str_contains($mensaje, 'Pagar'));

        // En «Mis inscripciones» la propuesta trae el precio y el enlace de pago.
        $this->actingAs($estudiante)->get(route('mis-inscripciones'))->assertInertia(fn ($page) => $page
            ->where('propuestasPendientesRechazadas.0.pago.precio', 50000)
            ->where('propuestasPendientesRechazadas.0.pago.enlace_pago', 'https://pagos.umariana.edu.co/evento')
        );

        // Una modalidad gratis no menciona pago.
        $this->assertNull($evento->opcionParaModalidad($gratis)['precio']);
    }

    private function datosEventoNuevo(array $extra = []): array
    {
        return array_merge([
            'titulo' => 'Evento con modalidades',
            'descripcion' => 'Evento para probar modalidades, fecha y nota mínima.',
            'modalidades_participacion' => [['modalidad' => CatalogosEvento::MODALIDADES[0]]],
            'fecha_inicio' => now()->addDay()->format('Y-m-d H:i:s'),
            'estado' => 'activo',
            'rubrica' => $this->datosRubrica(),
        ], $extra);
    }

    public function test_no_se_puede_crear_un_evento_con_fecha_pasada(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-03 12:18:23'));
        $coordinador = $this->createUserWithRole('Coordinador', 'Ingeniería');

        $this->actingAs($coordinador)->post(route('eventos.store'), $this->datosEventoNuevo([
            'titulo' => 'Evento en el pasado',
            'fecha_inicio' => now()->subMonths(2)->format('Y-m-d H:i:s'),
        ]))->assertSessionHasErrors('fecha_inicio');
        $this->assertDatabaseMissing('eventos', ['titulo' => 'Evento en el pasado']);

        $this->post(route('eventos.store'), $this->datosEventoNuevo([
            'fecha_inicio' => '2026-12-03T11:18',
        ]))->assertSessionHasErrors('fecha_inicio');

        // El selector permite programar desde el minuto actual.
        $this->post(route('eventos.store'), $this->datosEventoNuevo([
            'titulo' => 'Evento de hoy',
            'fecha_inicio' => '2026-12-03T12:18',
        ]))->assertSessionHasNoErrors();

        // Un evento que ya empezó se puede editar sin cambiarle la fecha…
        $pasado = Evento::create([
            'titulo' => 'Evento que ya empezó', 'descripcion' => 'x',
            'fecha_inicio' => '2026-12-03 09:00:42', 'estado' => 'activo', 'creado_por' => $coordinador->id,
        ]);
        $this->put(route('eventos.update', $pasado), [
            'titulo' => 'Evento que ya empezó (corregido)', 'descripcion' => 'x',
            'fecha_inicio' => '2026-12-03T09:00',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-03 09:00:42', $pasado->fresh()->fecha_inicio->toDateTimeString());

        $this->put(route('eventos.update', $pasado), [
            'titulo' => 'Evento que ya empezó', 'descripcion' => 'x',
            'fecha_inicio' => '2026-12-03T11:18',
        ])->assertSessionHasErrors('fecha_inicio');
        $this->put(route('eventos.update', $pasado), [
            'titulo' => $pasado->titulo, 'descripcion' => 'x',
            'fecha_inicio' => '2026-12-03T09:00',
            'fecha_fin' => '2026-12-03T11:18',
        ])->assertSessionHasErrors('fecha_fin');
        $this->put(route('eventos.update', $pasado), [
            'titulo' => $pasado->titulo, 'descripcion' => 'x',
            'fecha_inicio' => '2026-12-03T13:00',
            'fecha_fin' => '2026-12-03T14:00',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-03 13:00:00', $pasado->fresh()->fecha_inicio->toDateTimeString());
    }

    public function test_coordinacion_edita_la_rubrica_propia_desde_el_evento(): void
    {
        $coordinador = $this->createUserWithRole('Coordinador', 'Ingeniería');
        $datos = $this->datosEventoNuevo();
        $this->actingAs($coordinador)->post(route('eventos.store'), $datos)->assertSessionHasNoErrors();
        $evento = Evento::sole();
        $rubrica = $evento->rubricas()->sole();
        $otra = Rubrica::create(['nombre' => 'Rúbrica externa', 'descripcion' => 'Rúbrica de otro contexto.']);

        $this->get(route('eventos.edit', $evento))->assertInertia(fn ($page) => $page
            ->where('rubricaEvento.id', $rubrica->id)
            ->where('rubricaEvento.criterios.0.criterio', 'Calidad de la propuesta')
            ->where('rubricaEvento.evaluaciones_exists', false));

        $datos['titulo'] = 'Título actualizado';
        $datos['rubrica']['id'] = $otra->id;
        $datos['rubrica']['nombre'] = 'Rúbrica actualizada';
        $guardar = route('eventos.update', $evento);
        $this->put($guardar, $datos)->assertSessionHasErrors('rubrica');
        $this->assertNotSame($datos['titulo'], $evento->fresh()->titulo);

        $datos['rubrica']['id'] = $rubrica->id;
        $datos['rubrica']['criterios'] = [
            ['criterio' => 'Metodología', 'peso' => 60, 'puntaje_maximo' => 5],
            ['criterio' => 'Presentación', 'peso' => 30, 'puntaje_maximo' => 10],
        ];
        $this->put($guardar, $datos)->assertSessionHasErrors('rubrica.criterios');
        $datos['rubrica']['criterios'][1]['peso'] = 40;
        $this->put($guardar, $datos)->assertSessionHasNoErrors()->assertRedirect(route('eventos.index'));
        $this->assertSame('Título actualizado', $evento->fresh()->titulo);
        $this->assertSame('Rúbrica actualizada', $rubrica->fresh()->nombre);
        $this->assertSame('Rúbrica externa', $otra->fresh()->nombre);
        $this->assertSame(
            ['Metodología', 'Presentación'],
            $evento->fresh()->rubricaParaModalidad($datos['modalidades_participacion'][0]['modalidad'])->criterios->pluck('criterio')->all()
        );
    }

    public function test_el_coordinador_agrega_modalidades_propias_y_el_estudiante_postula_en_ellas(): void
    {
        Storage::fake();
        $coordinador = $this->createUserWithRole('Coordinador', 'Ingeniería');
        $estudiante = $this->createUserWithRole('Estudiante', 'Ingeniería');
        $tutor = $this->createUserWithRole('Docente/Tutor', 'Ingeniería');
        $version = ProyectoParaPostulacion::versionAprobada(ProyectoParaPostulacion::crear($estudiante, $tutor), $tutor);

        $this->actingAs($coordinador)->post(route('eventos.store'), $this->datosEventoNuevo([
            'titulo' => 'Evento con modalidad propia',
            'modalidades_participacion' => [
                ['modalidad' => CatalogosEvento::MODALIDADES[0]],
                ['modalidad' => 'Póster científico', 'precio' => 20000],
            ],
        ]))->assertSessionHasNoErrors();
        $evento = Evento::where('titulo', 'Evento con modalidad propia')->firstOrFail();
        $this->assertSame(20000.0, (float) $evento->opcionParaModalidad('Póster científico')['precio']);

        // La misma modalidad repetida (sin importar mayúsculas) se rechaza.
        $this->post(route('eventos.store'), $this->datosEventoNuevo([
            'modalidades_participacion' => [['modalidad' => 'Póster científico'], ['modalidad' => 'póster CIENTÍFICO']],
        ]))->assertSessionHasErrors('modalidades_participacion.1.modalidad');

        $this->actingAs($estudiante)->post(route('eventos.inscribir', $evento), $this->conFormato([
            'titulo_proyecto' => 'Proyecto en póster',
            'descripcion_proyecto' => 'Descripción.',
            'version_proyecto_id' => $version->id,
            'modalidad' => 'Póster científico',
            'area_participacion' => 'Ingeniería',
        ]))->assertSessionHas('success');
        $this->assertDatabaseHas('evento_participantes', ['evento_id' => $evento->id, 'modalidad' => 'Póster científico']);
    }

    public function test_cada_evento_define_su_nota_minima_para_aprobar(): void
    {
        $coordinador = $this->createUserWithRole('Coordinador', 'Ingeniería');

        $this->actingAs($coordinador)->post(route('eventos.store'), $this->datosEventoNuevo([
            'titulo' => 'Evento exigente', 'nota_aprobatoria' => 75,
        ]))->assertSessionHasNoErrors();
        $this->assertSame(75.0, Evento::where('titulo', 'Evento exigente')->value('nota_aprobatoria') + 0.0);

        // Sin indicarla queda en 60, la nota institucional de siempre.
        $this->post(route('eventos.store'), $this->datosEventoNuevo(['titulo' => 'Evento normal']))->assertSessionHasNoErrors();
        $this->assertSame(60.0, Evento::where('titulo', 'Evento normal')->value('nota_aprobatoria') + 0.0);

        $this->post(route('eventos.store'), $this->datosEventoNuevo(['titulo' => 'Evento imposible', 'nota_aprobatoria' => 120]))
            ->assertSessionHasErrors('nota_aprobatoria');

        // En «Mis notas», 70 aprueba en un evento con mínimo 60 pero no en uno con mínimo 75.
        $estudiante = $this->createUserWithRole('Estudiante', 'Ingeniería');
        $jurado = $this->createUserWithRole('Jurado', 'Ingeniería');
        foreach (['Evento exigente', 'Evento normal'] as $titulo) {
            Evento::where('titulo', $titulo)->firstOrFail()->participantes()->create([
                'user_id' => $estudiante->id, 'titulo_proyecto' => "Proyecto en {$titulo}", 'descripcion_proyecto' => 'x',
                'estado' => 'aprobado', 'evaluador_id' => $jurado->id, 'estado_evaluacion' => 'evaluado',
                'nota_final' => 70, 'fecha_evaluacion' => now(),
            ]);
        }
        $this->actingAs($estudiante)->get(route('mis-notas'))->assertInertia(fn ($page) => $page
            ->where('resumen.aprobadas', 1)
            ->where('evaluadas', fn ($filas) => collect($filas)->pluck('nota_aprobatoria')->map(fn ($n) => (float) $n)->sort()->values()->all() === [60.0, 75.0])
        );
    }

    public function test_mis_inscripciones_reune_los_estados_y_el_historial_del_estudiante(): void
    {
        $admin = $this->createUserWithRole('Administrador');
        $estudiante = $this->createUserWithRole('Estudiante');
        $otro = $this->createUserWithRole('Estudiante');
        $tutor = $this->createUserWithRole('Docente/Tutor');
        $proyecto = ProyectoParaPostulacion::crear($estudiante, $tutor);
        $proyectoAjeno = ProyectoParaPostulacion::crear($otro, $tutor);
        $propuestas = [];
        foreach (['aprobado', 'asistio', 'pendiente', 'rechazado', 'cancelado'] as $estado) {
            $evento = Evento::create($this->datosEventoNuevo(['creado_por' => $admin->id]));
            $propuestas[$estado] = $evento->participantes()->create(['user_id' => $estudiante->id, 'estado' => $estado]);
            $evento->participantes()->create(['user_id' => $otro->id, 'estado' => 'pendiente']);
        }
        foreach (range(1, 16) as $numero) {
            InscripcionEvento::create([
                'proyecto_id' => $proyecto->id,
                'evento_id' => $evento->id,
                'codigo_inscripcion' => "HISTORIAL-{$numero}",
                'tipo' => 'ponencia',
                'estado' => 'Aceptado',
            ]);
        }
        InscripcionEvento::create([
            'proyecto_id' => $proyectoAjeno->id,
            'evento_id' => $evento->id,
            'codigo_inscripcion' => 'HISTORIAL-AJENO',
            'tipo' => 'ponencia',
            'estado' => 'En revisión',
        ]);

        $this->actingAs($estudiante)->get(route('mis-inscripciones', ['estado' => 'Rechazado']))
            ->assertInertia(fn ($page) => $page->component('Inscripciones/MisInscripciones')
                ->has('inscripciones.data', 16)
                ->where('inscripciones.data.0.evento.id', $evento->id)
                ->has('propuestasEventosAprobadas', 2)
                ->has('propuestasPendientesRechazadas', 2)
                ->where('propuestasPendientesRechazadas.0.id', $propuestas['rechazado']->id)
                ->where('propuestasPendientesRechazadas.1.id', $propuestas['pendiente']->id)
                ->where('resumen.total', 20)
                ->where('resumen.aceptadas', 18)
                ->where('resumen.en_revision', 1)
                ->where('resumen.rechazadas', 1)
                ->where('filtros.estado', 'Rechazado'));
    }

    public function test_el_programador_rechaza_solo_las_propuestas_pendientes_al_comenzar_el_evento(): void
    {
        $admin = $this->createUserWithRole('Administrador');
        $autor = $this->createUserWithRole('Estudiante');
        $aceptado = $this->createUserWithRole('Estudiante');
        $rechazado = $this->createUserWithRole('Estudiante');
        $inicio = now()->addHour()->startOfSecond();
        $evento = Evento::create($this->datosEventoNuevo([
            'creado_por' => $admin->id,
            'fecha_inicio' => $inicio,
            'fecha_fin' => $inicio->copy()->addHour(),
            'estado' => 'activo',
        ]));
        $pendiente = $evento->participantes()->create(['user_id' => $autor->id, 'estado' => 'pendiente']);
        $aprobada = $evento->participantes()->create(['user_id' => $aceptado->id, 'estado' => 'aprobado']);
        $revisionManual = $evento->participantes()->create([
            'user_id' => $rechazado->id,
            'estado' => 'rechazado',
            'revisado_por' => $admin->id,
            'motivo_rechazo' => 'Falta completar el documento.',
        ]);

        $this->travelTo($inicio->copy()->subSecond());
        $this->artisan('propuestas:rechazar-vencidas')->assertSuccessful();
        $this->assertSame('pendiente', $pendiente->fresh()->estado);

        $this->travelTo($inicio);
        $this->artisan('propuestas:rechazar-vencidas')->assertSuccessful();
        $this->artisan('propuestas:rechazar-vencidas')->assertSuccessful();
        $this->assertTrue($pendiente->refresh()->rechazo_por_plazo);
        $this->assertEquals($inicio, $pendiente->fecha_revision);
        $this->assertSame('aprobado', $aprobada->fresh()->estado);
        $this->assertSame('Falta completar el documento.', $revisionManual->fresh()->motivo_rechazo);
        $this->assertSame(1, \App\Models\Notificacion::where('usuario_id', $autor->id)
            ->where('titulo', 'Propuesta rechazada por límite de tiempo')->count());

        $this->actingAs($autor)->get(route('eventos.show', $evento))->assertInertia(fn ($page) => $page
            ->where('evento.puede_cancelar_inscripcion', false)
            ->where('evento.propuesta_rechazada.motivo_rechazo', EventoParticipante::MOTIVO_VENCIMIENTO));
        $this->get(route('mis-inscripciones'))->assertInertia(fn ($page) => $page
            ->where('propuestasPendientesRechazadas.0.rechazo_por_plazo', true)
            ->where('propuestasPendientesRechazadas.0.evento.estado_dinamico', 'en_curso'));
    }

    public function test_un_coordinador_no_puede_aprobar_ni_reemplazar_el_motivo_una_vez_iniciado_el_evento(): void
    {
        $coordinador = $this->createUserWithRole('Coordinador', 'Ingeniería');
        $coordinador->update(['programa' => 'Ingeniería de Sistemas']);
        $autor = $this->createUserWithRole('Estudiante', 'Ingeniería');
        $autor->update(['programa' => $coordinador->programa]);
        $jurado = $this->createUserWithRole('Jurado', 'Ingeniería');
        $jurado->update(['programa' => $coordinador->programa]);
        $inicio = now()->startOfSecond();
        $evento = Evento::create($this->datosEventoNuevo([
            'creado_por' => $coordinador->id,
            'fecha_inicio' => $inicio,
            'fecha_fin' => $inicio->copy()->addHour(),
            'estado' => 'activo',
        ]));
        $pendiente = $evento->participantes()->create(['user_id' => $autor->id, 'estado' => 'pendiente']);

        $this->travelTo($inicio);
        $this->actingAs($coordinador)->post(route('propuestas.aprobar', $pendiente), [
            'programacion' => 'Ponencia',
            'aula' => 'B1',
            'horario' => '09:00',
            'evaluador_id' => $jurado->id,
        ])->assertSessionHas('error', EventoParticipante::MOTIVO_VENCIMIENTO);
        $this->post(route('propuestas.rechazar', $pendiente), [
            'motivo_rechazo' => 'Observación de coordinación.',
        ])->assertSessionHas('error', EventoParticipante::MOTIVO_VENCIMIENTO);
        $this->assertTrue($pendiente->refresh()->rechazo_por_plazo);
        $this->assertNull($pendiente->evaluador_id);
    }

    public function test_el_estudiante_solo_puede_cancelar_una_propuesta_pendiente_antes_del_inicio(): void
    {
        $admin = $this->createUserWithRole('Administrador');
        $estudiante = $this->createUserWithRole('Estudiante');
        $inicio = now()->addHour()->startOfSecond();
        $evento = Evento::create($this->datosEventoNuevo([
            'creado_por' => $admin->id,
            'fecha_inicio' => $inicio,
            'fecha_fin' => $inicio->copy()->addHour(),
            'estado' => 'activo',
        ]));
        $propuesta = $evento->participantes()->create(['user_id' => $estudiante->id, 'estado' => 'aprobado']);
        $cancelar = route('eventos.cancelar-inscripcion', $evento);

        $this->actingAs($estudiante)->get(route('eventos.index'))->assertInertia(fn ($page) => $page
            ->where('eventos.0.puede_cancelar_inscripcion', false));
        $this->post($cancelar)->assertSessionHas('error', 'Una inscripción aceptada no se puede cancelar.');
        $this->assertSame('aprobado', $propuesta->fresh()->estado);

        $propuesta->update(['estado' => 'pendiente']);
        $this->get(route('eventos.show', $evento))->assertInertia(fn ($page) => $page
            ->where('evento.puede_cancelar_inscripcion', true));
        $this->post($cancelar)->assertSessionHas('success');
        $this->assertSame('cancelado', $propuesta->fresh()->estado);

        $propuesta->refresh()->update(['estado' => 'pendiente']);
        $this->travelTo($inicio);
        $this->post($cancelar)->assertSessionHas('error', EventoParticipante::MOTIVO_VENCIMIENTO);
        $this->assertTrue($propuesta->refresh()->rechazo_por_plazo);
        $this->assertDatabaseHas('notificaciones', [
            'usuario_id' => $estudiante->id,
            'remitente_id' => null,
            'titulo' => 'Propuesta rechazada por límite de tiempo',
        ]);
    }

    private function datosRubrica(): array
    {
        return [
            'nombre' => 'Rúbrica institucional del evento',
            'descripcion' => 'Aplica los criterios a la versión presentada.',
            'criterios' => [['criterio' => 'Calidad de la propuesta', 'peso' => 100, 'puntaje_maximo' => 5]],
        ];
    }

    private function createUserWithRole(string $roleName, ?string $facultad = null): User
    {
        $role = Role::findOrCreate($roleName);
        $user = User::factory()->create(['facultad' => $facultad]);
        $user->assignRole($role);

        return $user;
    }
}
