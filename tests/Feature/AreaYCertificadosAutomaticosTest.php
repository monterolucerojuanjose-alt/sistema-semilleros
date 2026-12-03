<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\Evento;
use App\Models\User;
use App\Services\EmisionCertificadosEventos;
use App\Support\CatalogosEvento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Support\ProyectoParaPostulacion;
use Tests\TestCase;

/**
 * 1. El área de participación se asigna sola según el semillero del proyecto.
 * 2. Al terminar un evento, las propuestas aprobadas y evaluadas reciben su
 *    certificado automáticamente, con el logo de la universidad.
 */
class AreaYCertificadosAutomaticosTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol, string $facultad = 'Ingeniería'): User
    {
        $u = User::factory()->create(['facultad' => $facultad]);
        $u->assignRole(Role::findOrCreate($rol));

        return $u;
    }

    public function test_el_area_de_participacion_se_asigna_segun_el_semillero(): void
    {
        Storage::fake();
        $coordinador = $this->usuario('Coordinador');
        $estudiante = $this->usuario('Estudiante');
        $tutor = $this->usuario('Docente/Tutor');
        $proyecto = ProyectoParaPostulacion::crear($estudiante, $tutor);
        $proyecto->semillero->update(['programa' => 'Ingeniería de Sistemas']);
        $version = ProyectoParaPostulacion::versionAprobada($proyecto, $tutor);
        $evento = Evento::create([
            'titulo' => 'Encuentro', 'descripcion' => 'x', 'fecha_inicio' => now()->addDay(),
            'estado' => 'activo', 'creado_por' => $coordinador->id,
        ]);

        // El formulario recibe el área ya calculada para cada proyecto.
        $this->actingAs($estudiante)->get(route('eventos.show', $evento))->assertInertia(fn ($page) => $page
            ->where('documentosParaPostular.0.area_participacion', 'Ingeniería')
            ->where('documentosParaPostular.0.programa', 'Ingeniería de Sistemas')
        );

        // Aunque no la envíe (o envíe otra), se guarda la del semillero.
        $this->post(route('eventos.inscribir', $evento), $this->conFormato([
            'titulo_proyecto' => 'Proyecto', 'descripcion_proyecto' => 'x',
            'version_proyecto_id' => $version->id,
            'modalidad' => CatalogosEvento::MODALIDADES[0],
            'area_participacion' => 'Ciencias Agrarias',
        ]))->assertSessionHas('success');

        $this->assertDatabaseHas('evento_participantes', ['evento_id' => $evento->id, 'area_participacion' => 'Ingeniería']);
    }

    public function test_cada_facultad_tiene_su_area(): void
    {
        $this->assertSame('Ciencias de la Salud', CatalogosEvento::areaParaFacultad('Ciencias de la Salud'));
        $this->assertSame('Ciencias Sociales', CatalogosEvento::areaParaFacultad('Humanidades y Ciencias Sociales'));
        $this->assertSame('Ciencias Sociales', CatalogosEvento::areaParaFacultad('Ciencias Contables, Económicas y Administrativas'));
        $this->assertNull(CatalogosEvento::areaParaFacultad(null));
    }

    /** Evento con una propuesta en cada situación posible. */
    private function eventoConPropuestas(bool $terminado): array
    {
        $coordinador = $this->usuario('Coordinador');
        $jurado = $this->usuario('Jurado');
        $autor = $this->usuario('Estudiante');
        $coautor = $this->usuario('Estudiante');
        $pendiente = $this->usuario('Estudiante');

        $evento = Evento::create([
            'titulo' => 'Encuentro de Semilleros', 'descripcion' => 'x',
            'fecha_inicio' => $terminado ? now()->subDays(3) : now()->addDay(),
            'fecha_fin' => $terminado ? now()->subDay() : now()->addDays(2),
            'estado' => 'activo', 'creado_por' => $coordinador->id,
        ]);

        $base = ['descripcion_proyecto' => 'x', 'evaluador_id' => $jurado->id];
        // Aprobada y evaluada, con equipo de dos: los dos reciben certificado.
        $evento->participantes()->create($base + [
            'user_id' => $autor->id, 'titulo_proyecto' => 'Proyecto evaluado',
            'estado' => 'aprobado', 'estado_evaluacion' => 'evaluado', 'nota_final' => 85,
            'modalidad' => CatalogosEvento::MODALIDADES[0], 'area_participacion' => 'Ingeniería',
            'participantes' => [['nombre' => $autor->name, 'email' => $autor->email], ['nombre' => $coautor->name, 'email' => $coautor->email]],
        ]);
        // Aprobada pero sin evaluar: no recibe.
        $evento->participantes()->create($base + [
            'user_id' => $pendiente->id, 'titulo_proyecto' => 'Proyecto sin calificar',
            'estado' => 'aprobado', 'estado_evaluacion' => 'sin_evaluar',
        ]);

        return compact('evento', 'autor', 'coautor', 'pendiente');
    }

    public function test_al_terminar_el_evento_se_emiten_los_certificados_una_sola_vez(): void
    {
        ['evento' => $evento, 'autor' => $autor, 'coautor' => $coautor, 'pendiente' => $pendiente] = $this->eventoConPropuestas(terminado: true);
        $emision = app(EmisionCertificadosEventos::class);

        $this->assertSame(2, $emision->emitirPendientes());
        $this->assertSame(0, $emision->emitirPendientes(), 'Volver a ejecutarlo no debe duplicar certificados.');

        foreach ([$autor, $coautor] as $integrante) {
            $certificado = Certificate::where('user_id', $integrante->id)->where('evento_id', $evento->id)->firstOrFail();
            $this->assertSame('ponencia', $certificado->tipo);
            $this->assertSame('automatico', $certificado->metadata['origen']);
            $this->assertStringContainsString('Proyecto evaluado', $certificado->titulo);
        }
        $this->assertDatabaseMissing('certificates', ['user_id' => $pendiente->id]);

        // El estudiante recibe una notificación y puede descargar el PDF.
        $this->assertDatabaseHas('notificaciones', ['usuario_id' => $autor->id, 'titulo' => 'Tu certificado está listo']);
        $certificado = Certificate::where('user_id', $autor->id)->firstOrFail();
        $this->actingAs($autor)->get(route('certificados.descargar', $certificado))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_no_se_emiten_antes_de_que_termine_el_evento(): void
    {
        ['autor' => $autor] = $this->eventoConPropuestas(terminado: false);

        $this->assertSame(0, app(EmisionCertificadosEventos::class)->emitirPendientes());
        $this->assertDatabaseMissing('certificates', ['user_id' => $autor->id]);
    }

    public function test_al_abrir_mis_certificados_aparece_sin_esperar_al_programador(): void
    {
        ['autor' => $autor] = $this->eventoConPropuestas(terminado: true);

        $this->actingAs($autor)->get(route('mis-certificados'))->assertInertia(fn ($page) => $page
            ->where('certificados.data.0.tipo', 'ponencia')
        );
    }

    public function test_el_comando_emite_los_pendientes(): void
    {
        $this->eventoConPropuestas(terminado: true);

        $this->artisan('certificados:emitir-eventos')->expectsOutput('Se emitieron 2 certificado(s).')->assertSuccessful();
    }
}
