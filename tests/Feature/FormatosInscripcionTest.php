<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\EventoParticipante;
use App\Models\User;
use App\Support\CatalogosEvento;
use App\Support\FormatosInscripcion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Support\ProyectoParaPostulacion;
use Tests\TestCase;

/**
 * Al postular, el estudiante diligencia el formato oficial de inscripción de
 * su modalidad (RedCOLSI Inst2025): investigación, idea de negocio, plan de
 * negocio, empresa puesta en marcha, innovación o artes.
 */
class FormatosInscripcionTest extends TestCase
{
    use RefreshDatabase;

    private User $estudiante;
    private User $coautor;
    private User $tutor;
    private User $coordinador;
    private Evento $evento;
    private int $versionId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        Storage::fake('public');
        $this->coordinador = $this->usuario('Coordinador');
        $this->tutor = $this->usuario('Docente/Tutor');
        $this->estudiante = $this->usuario('Estudiante');
        $this->coautor = $this->usuario('Estudiante');
        $proyecto = ProyectoParaPostulacion::crear($this->estudiante, $this->tutor);
        $proyecto->semillero->update(['programa' => 'Ingeniería de Sistemas']);
        $proyecto->semillero->usuarios()->attach($this->coautor->id, ['rol_en_semillero' => 'estudiante', 'estado_solicitud' => 'aprobado', 'fecha' => now()]);
        $proyecto->coautores()->attach($this->coautor->id);
        $this->versionId = ProyectoParaPostulacion::versionAprobada($proyecto, $this->tutor)->id;
        $this->evento = Evento::create([
            'titulo' => 'Encuentro Institucional', 'descripcion' => 'x', 'fecha_inicio' => now()->addDays(3),
            'fecha_fin' => now()->addDays(4), 'estado' => 'activo', 'creado_por' => $this->coordinador->id,
        ]);
    }

    private function usuario(string $rol, string $programa = 'Ingeniería de Sistemas'): User
    {
        $u = User::factory()->create(['facultad' => 'Ingeniería', 'programa' => $programa]);
        $u->assignRole(Role::findOrCreate($rol));

        return $u;
    }

    private function datos(string $modalidad): array
    {
        return [
            'titulo_proyecto' => 'Proyecto de investigación', 'descripcion_proyecto' => 'Descripción del proyecto.',
            'version_proyecto_id' => $this->versionId, 'modalidad' => $modalidad,
        ];
    }

    private function postular(array $datos)
    {
        return $this->actingAs($this->estudiante)->post(route('eventos.inscribir', $this->evento), $datos);
    }

    public function test_cada_modalidad_guarda_su_formato_oficial(): void
    {
        $casos = [
            ['Propuesta o idea de investigación', false, 'investigacion', 8, 'Propuesta de investigación'],
            ['Investigación en curso', false, 'investigacion', 8, 'Investigación en curso'],
            ['Investigación terminada', false, 'investigacion', 9, 'Investigación terminada'],
            ['Investigación en curso', true, 'artes', 7, 'Investigación en curso'],
            ['Ideas de negocio', false, 'idea_negocio', 18, null],
            ['Plan de negocio', false, 'plan_negocio', 18, null],
            ['Empresa puesta en marcha', false, 'empresa', 18, null],
            ['Proyecto de desarrollo tecnológico e innovación', false, 'innovacion', 10, null],
        ];

        foreach ($casos as [$modalidad, $artes, $clave, $campos, $categoria]) {
            EventoParticipante::query()->delete();
            $this->postular($this->conFormato($this->datos($modalidad), $artes))->assertSessionHasNoErrors()->assertSessionHas('success');

            $formato = EventoParticipante::firstOrFail()->formato_inscripcion;
            $this->assertSame($clave, $formato['formato'], $modalidad);
            $this->assertSame(FormatosInscripcion::VERSION, $formato['version']);
            $this->assertCount($campos, $formato['contenido'], "{$modalidad}: número de preguntas");
            $this->assertSame($categoria, $formato['categoria']);
            $this->assertSame([$this->estudiante->email, $this->coautor->email], array_column($formato['integrantes'], 'email'));
            $this->assertSame('1085000000', $formato['integrantes'][0]['identificacion']);
            $this->assertTrue($formato['consentimiento']['aceptado']);
            if ($clave === 'artes') {
                $this->assertSame(FormatosInscripcion::SUBAREAS_ARTES[0], $formato['generales']['subarea']);
            }
        }

        // La etiqueta de resultados depende de la categoría.
        $this->assertSame('Resultados finales', collect(FormatosInscripcion::camposPara('investigacion', 'Investigación terminada'))->firstWhere('clave', 'resultados')['etiqueta']);
        $this->assertSame('Resultados esperados', collect(FormatosInscripcion::camposPara('investigacion', 'Propuesta o idea de investigación'))->firstWhere('clave', 'resultados')['etiqueta']);
    }

    public function test_sin_formato_o_incompleto_no_se_envia(): void
    {
        $this->postular($this->datos('Investigación terminada'))->assertSessionHasErrors('formato');

        $incompleto = $this->conFormato($this->datos('Investigación terminada'));
        unset($incompleto['formato']['contenido']['conclusiones']);
        $incompleto['formato']['integrantes'][0]['identificacion'] = '1.085.000';
        $incompleto['formato']['consentimiento'] = false;
        $this->postular($incompleto)->assertSessionHasErrors([
            'formato.contenido.conclusiones', 'formato.integrantes.0.identificacion', 'formato.consentimiento',
        ]);
        $this->assertSame(0, EventoParticipante::count());
    }

    public function test_cada_integrante_da_su_semestre_segun_su_programa_y_datos_colombianos(): void
    {
        // Programa tomado del sistema; semestre y nivel propios de cada integrante.
        $this->coautor->update(['programa' => 'Tecnología en Regencia de Farmacia']);
        $datos = $this->conFormato($this->datos('Investigación en curso'));
        $datos['formato']['integrantes'][0]['semestre'] = 9;
        $datos['formato']['integrantes'][1]['semestre'] = 4;
        $datos['formato']['integrantes'][1]['nivel_formacion'] = 'Tecnológico';
        $this->postular($datos)->assertSessionHasNoErrors()->assertSessionHas('success');
        $integrantes = EventoParticipante::firstOrFail()->formato_inscripcion['integrantes'];
        $this->assertSame(['Ingeniería de Sistemas', 9, 'Profesional (pregrado)'], [$integrantes[0]['programa'], $integrantes[0]['semestre'], $integrantes[0]['nivel_formacion']]);
        $this->assertSame(['Tecnología en Regencia de Farmacia', 4, 'Tecnológico'], [$integrantes[1]['programa'], $integrantes[1]['semestre'], $integrantes[1]['nivel_formacion']]);
        // El reporte de postulaciones muestra el semestre de cada integrante.
        $this->actingAs($this->coordinador)->getJson(route('reportes.preview', ['tipo_reporte' => 'postulaciones']))
            ->assertOk()->assertJsonPath('datos.0.integrantes.0.semestre', 9)->assertJsonPath('datos.0.integrantes.1.semestre', 4);
        EventoParticipante::query()->delete();

        // Ingeniería de Sistemas tiene 9 semestres y una tecnología 6: no hay 10.º ni 7.º.
        $datos['formato']['integrantes'][0]['semestre'] = 10;
        $datos['formato']['integrantes'][1]['semestre'] = 7;
        $this->postular($datos)->assertSessionHasErrors(['formato.integrantes.0.semestre', 'formato.integrantes.1.semestre']);
        $datos['formato']['integrantes'][0]['semestre'] = 9;

        // Cédula de 6 a 10 dígitos y celular de 10 dígitos que empieza por 3.
        $datos['formato']['integrantes'][1]['semestre'] = 6;
        $datos['formato']['integrantes'][0]['identificacion'] = '10850';
        $datos['formato']['integrantes'][0]['telefono'] = '6017654321';
        $datos['formato']['integrantes'][1]['telefono'] = '30012345678';
        $this->postular($datos)->assertSessionHasErrors([
            'formato.integrantes.0.identificacion', 'formato.integrantes.0.telefono', 'formato.integrantes.1.telefono',
        ]);
        $this->assertSame(0, EventoParticipante::count());
    }

    public function test_las_respuestas_no_pasan_la_extension_en_hojas_del_formato(): void
    {
        // Propuesta: 2 hojas = 4.500 caracteres entre todas las respuestas.
        $this->assertSame(['hojas' => 2, 'caracteres' => 4500], FormatosInscripcion::limite('investigacion', 'Propuesta o idea de investigación'));
        $this->assertSame(['hojas' => 4, 'caracteres' => 15500], FormatosInscripcion::limite('investigacion', 'Investigación terminada'));
        $this->assertSame(['hojas' => 3, 'caracteres' => 9500], FormatosInscripcion::limite('idea_negocio', 'Ideas de negocio'));

        $datos = $this->conFormato($this->datos('Propuesta o idea de investigación'));
        $claves = array_keys($datos['formato']['contenido']);
        foreach ($claves as $clave) {
            $datos['formato']['contenido'][$clave] = str_repeat('a', 600);
        }
        // 8 respuestas × 600 = 4.800 > 4.500: no se envía.
        $this->postular($datos)->assertSessionHasErrors('formato.contenido');
        $this->assertSame(0, EventoParticipante::count());

        // 8 × 560 = 4.480: cabe.
        foreach ($claves as $clave) {
            $datos['formato']['contenido'][$clave] = str_repeat('a', 560);
        }
        $this->postular($datos)->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    public function test_los_integrantes_son_el_equipo_y_maximo_dos_ponentes(): void
    {
        $ajeno = $this->conFormato($this->datos('Ideas de negocio'));
        $ajeno['formato']['integrantes'][1]['email'] = 'otra.persona@umariana.edu.co';
        $this->postular($ajeno)->assertSessionHasErrors('formato.integrantes');

        $sinPonentes = $this->conFormato($this->datos('Ideas de negocio'));
        foreach ($sinPonentes['formato']['integrantes'] as $i => $_) {
            $sinPonentes['formato']['integrantes'][$i]['ponente'] = false;
        }
        $this->postular($sinPonentes)->assertSessionHasErrors('formato.integrantes');
        $this->assertSame(0, EventoParticipante::count());
    }

    public function test_una_modalidad_propia_del_evento_no_pide_formato(): void
    {
        $this->evento->update(['modalidades_participacion' => [['modalidad' => 'Póster científico']]]);

        $this->postular($this->datos('Póster científico'))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertNull(EventoParticipante::firstOrFail()->formato_inscripcion);
    }

    public function test_quien_puede_ver_y_descargar_el_formato(): void
    {
        $this->postular($this->conFormato($this->datos(CatalogosEvento::MODALIDADES[0])))->assertSessionHas('success');
        $propuesta = EventoParticipante::firstOrFail();
        $jurado = $this->usuario('Jurado');
        $propuesta->update(['estado' => 'aprobado', 'evaluador_id' => $jurado->id]);
        $pdf = route('propuestas.formato', $propuesta);

        // Coordinación del programa, el jurado asignado y el equipo: sí.
        foreach ([$this->coordinador, $jurado, $this->estudiante, $this->coautor] as $usuario) {
            $this->actingAs($usuario)->get($pdf)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        // Otro estudiante o un coordinador de otro programa: no.
        $this->actingAs($this->usuario('Estudiante'))->get($pdf)->assertForbidden();
        $this->actingAs($this->usuario('Coordinador', 'Enfermería'))->get($pdf)->assertForbidden();

        // El coordinador lo ve completo en la propuesta; el jurado, sin identificación ni teléfono.
        $this->actingAs($this->coordinador)->get(route('propuestas.ver', $propuesta))->assertInertia(fn ($p) => $p
            ->where('propuesta.formato_inscripcion.integrantes.0.identificacion', '1085000000'));
        $this->actingAs($jurado)->get(route('proyectos.formulario-evaluacion', $propuesta))->assertInertia(fn ($p) => $p
            ->where('participante.formato_inscripcion.formato', 'investigacion')
            ->missing('participante.formato_inscripcion.integrantes.0.identificacion')
            ->missing('participante.formato_inscripcion.integrantes.0.telefono'));
    }

    public function test_al_postular_el_mismo_proyecto_se_precarga_el_formato_anterior(): void
    {
        $this->postular($this->conFormato($this->datos('Ideas de negocio')))->assertSessionHas('success');

        $this->actingAs($this->estudiante)->get(route('eventos.show', $this->evento))->assertInertia(fn ($p) => $p
            ->where('documentosParaPostular.0.formato_anterior.formato', 'idea_negocio')
            ->where('documentosParaPostular.0.participantes.0.programa', 'Ingeniería de Sistemas')
            ->where('formatosInscripcion.semestresPorPrograma.Ingeniería de Sistemas', 9)
            ->where('formatosInscripcion.porModalidad.Ideas de negocio', 'idea_negocio')
            ->has('formatosInscripcion.formatos.artes'));
    }
}
