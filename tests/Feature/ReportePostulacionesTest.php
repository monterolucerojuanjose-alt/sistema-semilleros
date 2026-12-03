<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\User;
use App\Support\CatalogosEvento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\Support\ProyectoParaPostulacion;
use Tests\TestCase;

class ReportePostulacionesTest extends TestCase
{
    use RefreshDatabase;

    public function test_coordinator_reports_team_members_and_filters_admission_consistently(): void
    {
        Storage::fake();
        $coordinador = User::factory()->create(['facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas'])
            ->assignRole(Role::findOrCreate('Coordinador'));
        $tutor = User::factory()->create(['facultad' => 'Ingeniería']);
        $estudiante = User::factory()->create(['facultad' => 'Ingeniería']);
        $coautor = User::factory()->create(['name' => 'Coautora de prueba', 'facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas']);
        $evaluadores = User::factory()->count(2)->create();
        $proyecto = ProyectoParaPostulacion::crear($estudiante, $tutor);
        // Todo semillero tiene programa; el del coordinador es Ingeniería de Sistemas.
        $proyecto->semillero->update(['programa' => 'Ingeniería de Sistemas']);
        $proyecto->coautores()->attach($coautor->id);
        $version = ProyectoParaPostulacion::versionAprobada($proyecto, $tutor);
        $evento = Evento::create([
            'titulo' => 'Encuentro con postulaciones',
            'descripcion' => 'Evento de prueba.',
            'fecha_inicio' => now()->subDays(2),
            'fecha_fin' => now()->subDay(),
            'estado' => 'activo',
            'modalidades_participacion' => [
                ['modalidad' => CatalogosEvento::MODALIDADES[0], 'precio' => 25000, 'enlace_pago' => null],
            ],
        ]);
        $evento->rubricas()->create(['nombre' => 'Criterios del encuentro', 'es_principal' => true]);
        $evento->participantes()->create([
            'user_id' => $estudiante->id,
            'version_proyecto_id' => $version->id,
            'titulo_proyecto' => '=Proyecto aprobado en equipo',
            'participantes' => $proyecto->participantesParaEvento(),
            'facultad_proyecto' => 'Ingeniería',
            'programa_proyecto' => 'Ingeniería de Sistemas',
            'modalidad' => CatalogosEvento::MODALIDADES[0],
            'estado' => 'aprobado',
            'evaluador_id' => $evaluadores[0]->id,
            'segundo_evaluador_id' => $evaluadores[1]->id,
            'estado_evaluacion' => 'evaluado',
            'nota_final' => 88.5,
        ]);
        $evento->participantes()->create([
            'user_id' => $coautor->id,
            'titulo_proyecto' => 'Propuesta rechazada',
            'estado' => 'rechazado',
            'motivo_rechazo' => 'La metodología requiere ajustes.',
        ]);

        $filtros = ['tipo_reporte' => 'postulaciones', 'evento_id' => $evento->id];
        $this->actingAs($estudiante)->getJson(route('reportes.preview', $filtros))->assertForbidden();
        $this->actingAs($coordinador)->getJson(route('reportes.preview', $filtros))
            ->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('indicadores.1.valor', 2)
            ->assertJsonPath('indicadores.2.valor', 2)
            ->assertJsonPath('indicadores.3.valor', 1)
            ->assertJsonPath('indicadores.5.valor', 1);

        $filtrosAprobadas = $filtros + [
            'estado' => 'aprobado',
            'modalidad' => CatalogosEvento::MODALIDADES[0],
            'facultad' => 'Ingeniería',
            'programa' => 'Ingeniería de Sistemas',
            'semillero_id' => $proyecto->semillero_id,
            'estado_evaluacion' => 'evaluado',
            'fecha_fin' => now()->toDateString(),
        ];
        $this->getJson(route('reportes.preview', $filtrosAprobadas))
            ->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('datos.0.documento', $version->nombre_archivo)
            ->assertJsonPath('datos.0.integrantes.1.nombre', $coautor->name)
            ->assertJsonPath('datos.0.evaluadores', $evaluadores->pluck('name')->implode(', '))
            ->assertJsonPath('datos.0.nota_final', 88.5);
        $this->getJson(route('reportes.preview', $filtros + ['estado' => 'rechazado']))
            ->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('datos.0.motivo_rechazo', 'La metodología requiere ajustes.');
        $this->getJson(route('reportes.preview', $filtros + ['estado' => 'admitidos']))
            ->assertOk()->assertJsonPath('total', 1);
        $this->getJson(route('reportes.preview', ['tipo_reporte' => 'proyectos', 'evento_id' => $evento->id]))
            ->assertOk()->assertJsonPath('datos.0.id', $proyecto->id);
        $this->getJson(route('reportes.preview', ['tipo_reporte' => 'eventos', 'estado' => 'finalizado']))
            ->assertOk()->assertJsonPath('datos.0.estado_dinamico', 'finalizado')
            ->assertJsonPath('datos.0.propuestas_rechazadas_count', 1)
            ->assertJsonPath('datos.0.rubricas_reporte', 'Criterios del encuentro')
            ->assertJsonPath('datos.0.tarifas_reporte.0', CatalogosEvento::MODALIDADES[0] . ' · COP 25.000');

        $this->post(route('reportes.exportar'), $filtrosAprobadas + ['formato' => 'pdf'])
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $respuesta = $this->post(route('reportes.exportar'), $filtrosAprobadas + ['formato' => 'excel']);
        $respuesta->assertOk()->assertDownload();
        Cell::setValueBinder(new DefaultValueBinder());
        $libro = IOFactory::load($respuesta->baseResponse->getFile()->getPathname());
        $hoja = $libro->getActiveSheet();
        // Columnas por su encabezado (fila 5), no por letra: así el orden de
        // las columnas puede cambiar sin romper la comprobación.
        $columna = fn (string $titulo) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(
            array_search($titulo, $hoja->rangeToArray('A5:Z5')[0], true) + 1);
        $proyecto = $columna('Proyecto');
        $this->assertSame('=Proyecto aprobado en equipo', $hoja->getCell("{$proyecto}6")->getValue());
        $this->assertSame(DataType::TYPE_STRING, $hoja->getCell("{$proyecto}6")->getDataType());
        $this->assertStringContainsString($coautor->name, $hoja->getCell($columna('Estudiantes') . '6')->getValue());
        $this->assertSame('Aprobado', $hoja->getCell($columna('Admisión') . '6')->getValue());
        $this->assertSame(88.5, $hoja->getCell($columna('Nota (0-100)') . '6')->getValue());
        $this->assertNull($hoja->getCell("{$proyecto}7")->getValue());
        $libro->disconnectWorksheets();
    }
}
