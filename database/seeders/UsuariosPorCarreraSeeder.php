<?php

namespace Database\Seeders;

use App\Models\Evaluacion;
use App\Models\Evento;
use App\Models\EventoParticipante;
use App\Models\Proyecto;
use App\Models\Semillero;
use App\Models\User;
use App\Models\VersionProyecto;
use App\Services\EmisionCertificadosEventos;
use App\Support\CatalogoAcademico;
use App\Support\CatalogosEvento;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * Usuarios de demostración POR CARRERA, para mostrar que cada rol ve solo lo
 * suyo. Por cada una de las 18 carreras del catálogo crea:
 *
 *   demo.coordinador.<carrera>@umariana.edu.co   Coordinador de la carrera
 *   demo.tutor.<carrera>@umariana.edu.co         Docente/Tutor
 *   demo.estudiante.<carrera>@umariana.edu.co    Estudiante (autor)
 *   demo.estudiante2.<carrera>@umariana.edu.co   Estudiante (coautor)
 *   demo.jurado.<carrera>@umariana.edu.co        Jurado
 *
 * y sus datos: un semillero de la carrera con el tutor y los dos
 * estudiantes, un proyecto aprobado por el tutor, una propuesta calificada
 * (con certificado) en un evento ya terminado y una propuesta pendiente en
 * un evento próximo. El administrador sigue siendo uno solo.
 *
 * Todas las cuentas usan la contraseña CLAVE (solo para la demostración).
 * Es idempotente: se puede ejecutar varias veces sin duplicar nada.
 *
 *   php artisan db:seed --class=UsuariosPorCarreraSeeder
 */
class UsuariosPorCarreraSeeder extends Seeder
{
    public const CLAVE = 'Semilleros2026';

    private const ROLES = [
        'coordinador' => 'Coordinador',
        'tutor' => 'Docente/Tutor',
        'estudiante' => 'Estudiante',
        'estudiante2' => 'Estudiante',
        'jurado' => 'Jurado',
    ];

    private const NOMBRES = [
        'coordinador' => 'Coordinador(a)', 'tutor' => 'Tutor(a)', 'estudiante' => 'Estudiante',
        'estudiante2' => 'Estudiante coautor(a)', 'jurado' => 'Jurado',
    ];

    /** Parte corta del correo para cada carrera. */
    public static function slug(string $programa): string
    {
        if (str_contains($programa, 'Radiodiagnóstico')) {
            return 'radiologia';
        }
        $limpio = Str::of($programa)->ascii()->lower()
            ->replaceMatches('/^(ingenieria|tecnologia en) (de )?/', '')
            ->replace(['administracion de negocios internacionales', ' y ', ' de ', ' en '], ['negocios', ' ', ' ', ' ']);

        return (string) $limpio->replace(' ', '')->trim();
    }

    public static function correo(string $rol, string $programa): string
    {
        return "demo.{$rol}." . self::slug($programa) . CatalogoAcademico::DOMINIO_INSTITUCIONAL;
    }

    public function run(): void
    {
        // Nunca se envían correos reales a estas cuentas de demostración.
        Mail::fake();

        foreach (array_unique(self::ROLES) as $rol) {
            Role::findOrCreate($rol);
        }

        $admin = User::role('Administrador')->orderBy('id')->firstOrFail();
        [$terminado, $proximo] = $this->eventos($admin);

        foreach (CatalogoAcademico::FACULTADES as $facultad => $programas) {
            foreach ($programas as $i => $programa) {
                $this->carrera($facultad, $programa, $terminado, $proximo, $admin, $i);
            }
        }

        // Al terminar el evento, cada propuesta calificada recibe su certificado.
        app(EmisionCertificadosEventos::class)->emitirParaEvento($terminado->fresh());
    }

    /** Un evento ya terminado (con notas) y otro próximo (propuestas pendientes). */
    private function eventos(User $admin): array
    {
        $crear = function (string $titulo, array $datos) use ($admin): Evento {
            $evento = Evento::where('titulo', $titulo)->first();
            if ($evento) {
                return $evento;
            }

            // Sin alertas de «nuevo evento» para los datos de demostración.
            $evento = Evento::withoutEvents(fn () => Evento::create($datos + [
                'titulo' => $titulo, 'estado' => 'activo', 'creado_por' => $admin->id, 'nota_aprobatoria' => 70,
                'ubicacion' => 'Universidad Mariana – Sede principal',
                'modalidades_participacion' => [
                    ['modalidad' => 'Ponencia oral', 'precio' => null, 'enlace_pago' => null],
                    ['modalidad' => 'Póster', 'precio' => null, 'enlace_pago' => null],
                ],
            ]));
            $rubrica = $evento->rubricas()->create(['nombre' => "Rúbrica – {$titulo}", 'descripcion' => 'Califique cada criterio de 1 a 5.', 'es_principal' => true]);
            $rubrica->criterios()->createMany([
                ['criterio' => 'Planteamiento del problema', 'peso' => 30, 'puntaje_maximo' => 5],
                ['criterio' => 'Metodología', 'peso' => 30, 'puntaje_maximo' => 5],
                ['criterio' => 'Resultados y presentación', 'peso' => 40, 'puntaje_maximo' => 5],
            ]);

            return $evento;
        };

        return [
            $crear('Encuentro de Semilleros por Carrera 2026', [
                'descripcion' => 'Evento de demostración ya terminado: cada carrera presentó un proyecto, fue calificado y recibió su certificado.',
                'fecha_inicio' => now()->subDays(6)->setTime(8, 0), 'fecha_fin' => now()->subDays(5)->setTime(18, 0),
            ]),
            $crear('Feria de Proyectos por Carrera 2027', [
                'descripcion' => 'Evento de demostración próximo: cada carrera tiene una propuesta pendiente de revisión.',
                'fecha_inicio' => now()->addDays(20)->setTime(8, 0), 'fecha_fin' => now()->addDays(21)->setTime(18, 0),
            ]),
        ];
    }

    private function carrera(string $facultad, string $programa, Evento $terminado, Evento $proximo, User $admin, int $indice): void
    {
        $u = [];
        foreach (self::ROLES as $clave => $rol) {
            $u[$clave] = User::updateOrCreate(['email' => self::correo($clave, $programa)], [
                'name' => self::NOMBRES[$clave] . ' – ' . $programa,
                'password' => Hash::make(self::CLAVE),
                'facultad' => $facultad,
                'programa' => $programa,
                'estado' => 'activo',
                'email_verified_at' => now(),
            ]);
            $u[$clave]->syncRoles([$rol]);
        }

        $semillero = Semillero::firstOrCreate(['nombre' => "Semillero de {$programa}"], [
            'descripcion' => "Semillero de investigación del programa de {$programa}.",
            'linea_tematica' => "Investigación aplicada en {$programa}",
            'facultad' => $facultad, 'programa' => $programa, 'tutor_id' => $u['tutor']->id, 'estado' => 'activo',
        ]);
        $semillero->usuarios()->syncWithoutDetaching(collect([$u['estudiante'], $u['estudiante2']])->mapWithKeys(fn ($e) => [
            $e->id => ['rol_en_semillero' => 'estudiante', 'estado_solicitud' => 'aprobado', 'fecha' => now()],
        ])->all());

        $titulo = "Proyecto de investigación en {$programa}";
        $proyecto = Proyecto::where('titulo', $titulo)->first() ?? Proyecto::crearConCodigo([
            'titulo' => $titulo,
            'resumen' => "Proyecto del semillero de {$programa}: plantea un problema de la región, la metodología para abordarlo y los resultados esperados.",
            'semillero_id' => $semillero->id, 'autor_id' => $u['estudiante']->id, 'estado' => 'Aprobado',
        ]);
        $proyecto->coautores()->syncWithoutDetaching([$u['estudiante2']->id]);

        $version = $proyecto->versiones()->latest('id')->first();
        if (! $version) {
            $ruta = "proyectos/{$proyecto->id}/" . Str::uuid() . '/proyecto.pdf';
            Storage::put($ruta, Pdf::loadHTML('<h1 style="font-family:sans-serif">' . e($titulo) . '</h1><p style="font-family:sans-serif">Documento de demostración del programa de ' . e($programa) . '.</p>')->output());
            $version = $proyecto->versiones()->create(['archivo' => $ruta, 'creado_por' => $u['estudiante']->id, 'comentario' => 'Versión para postular a eventos.']);
            $version->forceFill(['estado_revision' => VersionProyecto::APROBADA_PARA_EVENTOS, 'observaciones_tutor' => 'Aprobado para presentarse en eventos.', 'revisado_por' => $u['tutor']->id, 'revisado_en' => now()])->save();
        }

        $base = [
            'titulo_proyecto' => $titulo,
            'descripcion_proyecto' => "Presentación del proyecto del semillero de {$programa}.",
            'version_proyecto_id' => $version->id,
            'area_participacion' => CatalogosEvento::areaParaFacultad($facultad),
            'participantes' => $proyecto->fresh()->participantesParaEvento(),
            'facultad_proyecto' => $facultad,
            'programa_proyecto' => $programa,
        ];

        // Evento terminado: aprobada, calificada por el jurado de la carrera.
        $calificada = EventoParticipante::firstOrCreate(['evento_id' => $terminado->id, 'user_id' => $u['estudiante']->id], $base + [
            'modalidad' => $indice % 2 ? 'Póster' : 'Ponencia oral', 'estado' => 'pendiente',
        ]);
        if ($calificada->estado_evaluacion !== 'evaluado') {
            $calificada->update([
                'estado' => 'aprobado', 'revisado_por' => $admin->id, 'fecha_revision' => now()->subDays(8),
                'programacion' => 'Jornada de la mañana', 'aula' => 'Auditorio Principal', 'horario' => '9:00 a 9:20',
                'evaluador_id' => $u['jurado']->id, 'estado_evaluacion' => 'sin_evaluar',
            ]);
            $this->calificar($calificada, $u['jurado'], $terminado, $programa);
        }

        // Evento próximo: propuesta pendiente de revisión del coordinador.
        EventoParticipante::firstOrCreate(['evento_id' => $proximo->id, 'user_id' => $u['estudiante']->id], $base + [
            'modalidad' => 'Ponencia oral', 'estado' => 'pendiente',
        ]);
    }

    /** Calificación con la rúbrica del evento, igual que la registra un jurado. */
    private function calificar(EventoParticipante $propuesta, User $jurado, Evento $evento, string $programa): void
    {
        $rubrica = $evento->rubricaParaModalidad($propuesta->modalidad);
        // Puntajes variados por carrera: algunas aprueban (≥ 70) y otras no.
        $semilla = crc32($programa);
        $evaluacion = Evaluacion::updateOrCreate(
            ['evento_participante_id' => $propuesta->id, 'jurado_id' => $jurado->id],
            ['rubrica_id' => $rubrica->id, 'observaciones' => "Proyecto pertinente para el programa de {$programa}.",
                'retroalimentacion_evento' => ['fortalezas' => 'Buen planteamiento del problema.', 'debilidades' => 'Puede profundizar en la validación.', 'recomendaciones' => 'Ampliar la muestra y documentar mejor la metodología.'],
                'estado' => 'Pendiente'],
        );
        $evaluacion->detalleEvaluaciones()->delete();
        foreach ($rubrica->criterios as $k => $criterio) {
            $evaluacion->detalleEvaluaciones()->create(['criterio_id' => $criterio->id, 'puntaje' => 3 + (($semilla >> ($k * 3)) % 3)]);
        }
        $evaluacion->load('detalleEvaluaciones.criterio')->completarEvaluacion();

        $propuesta->update([
            'nota_final' => $evaluacion->nota_final, 'estado_evaluacion' => 'evaluado', 'fecha_evaluacion' => $evento->fecha_inicio->copy()->addHours(3),
            'analisis_proyecto' => $evaluacion->observaciones, 'fortalezas' => $evaluacion->retroalimentacion_evento['fortalezas'],
            'debilidades' => $evaluacion->retroalimentacion_evento['debilidades'], 'recomendaciones' => $evaluacion->retroalimentacion_evento['recomendaciones'],
        ]);
    }
}
