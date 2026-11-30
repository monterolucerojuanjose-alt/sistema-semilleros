<?php

namespace Database\Seeders;

use App\Models\Certificate;
use App\Models\CriterioRubrica;
use App\Models\DetalleEvaluacion;
use App\Models\Evaluacion;
use App\Models\Evento;
use App\Models\EventoParticipante;
use App\Models\Rubrica;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/**
 * Escenario de la prueba de usabilidad con un coordinador de semilleros y un
 * jurado docente (18 de noviembre de 2026).
 *
 * Crea:
 *  - Las cuentas «Coordinador de prueba» y «Jurado de prueba».
 *  - Tres estudiantes autores de propuestas.
 *  - Un evento activo con su rúbrica (modalidad «Investigación en curso»).
 *  - Propuesta A: pendiente, para que el coordinador la revise y la apruebe.
 *  - Propuesta B: aprobada y asignada al jurado, sin evaluar, para el jurado.
 *  - Propuesta C: ya evaluada por el jurado, para que el coordinador consulte
 *    resultados, emita el certificado y genere el reporte.
 *
 * Se puede ejecutar varias veces: borra el escenario anterior y lo crea de
 * nuevo. No toca los demás datos del sistema.
 *
 * Ejecutar: php artisan db:seed --class=PruebaUsabilidadSeeder
 */
class PruebaUsabilidadSeeder extends Seeder
{
    public const CLAVE = 'Semilleros2026';
    public const EVENTO = 'Encuentro de Semilleros de Investigación 2026 (prueba de usabilidad)';
    private const MODALIDAD = 'Investigación en curso';

    public function run(): void
    {
        foreach (['Administrador', 'Coordinador', 'Docente/Tutor', 'Estudiante', 'Jurado'] as $rol) {
            Role::firstOrCreate(['name' => $rol, 'guard_name' => 'web']);
        }

        DB::transaction(function () {
            $coordinador = $this->usuario('Coordinador de prueba', 'coordinador.prueba@umariana.edu.co', 'Coordinador');
            $jurado = $this->usuario('Jurado de prueba', 'jurado.prueba@umariana.edu.co', 'Jurado');
            $estA = $this->usuario('Valentina Rosero', 'estudiante1.prueba@umariana.edu.co', 'Estudiante');
            $estB = $this->usuario('Andrés Benavides', 'estudiante2.prueba@umariana.edu.co', 'Estudiante');
            $estC = $this->usuario('Camila Erazo', 'estudiante3.prueba@umariana.edu.co', 'Estudiante');

            // --- borrar el escenario anterior, si existe ---
            foreach (Evento::where('titulo', self::EVENTO)->get() as $viejo) {
                Certificate::where('evento_id', $viejo->id)->delete();
                $ids = EventoParticipante::where('evento_id', $viejo->id)->pluck('id');
                Evaluacion::whereIn('evento_participante_id', $ids)->delete();
                foreach (EventoParticipante::whereIn('id', $ids)->get() as $p) {
                    if ($p->archivo_proyecto) {
                        Storage::disk('public')->delete($p->archivo_proyecto);
                    }
                    $p->delete();
                }
                Rubrica::where('evento_id', $viejo->id)->delete();
                $viejo->delete();
            }
            // eventos de práctica que el coordinador haya creado en una sesión anterior
            Evento::where('creado_por', $coordinador->id)->where('titulo', '!=', self::EVENTO)->delete();
            Certificate::whereIn('user_id', [$estA->id, $estB->id, $estC->id])->delete();

            // --- evento y rúbrica ---
            $evento = Evento::create([
                'titulo' => self::EVENTO,
                'descripcion' => 'Encuentro institucional de semilleros de investigación en el que los estudiantes presentan sus proyectos ante jurados. Evento creado para la prueba de usabilidad del sistema.',
                'precio' => 0,
                'fecha_inicio' => '2026-11-27 08:00:00',
                'fecha_fin' => '2026-11-27 17:00:00',
                'ubicacion' => 'Universidad Mariana, Pasto',
                'cupo_maximo' => 50,
                'estado' => 'activo',
                'creado_por' => $coordinador->id,
            ]);

            $rubrica = Rubrica::create([
                'nombre' => 'Rúbrica de proyectos en curso',
                'descripcion' => 'Rúbrica para evaluar los proyectos de la modalidad «Investigación en curso».',
                'evento_id' => $evento->id,
                'modalidad' => self::MODALIDAD,
            ]);
            $criterios = [];
            foreach ([
                ['Planteamiento del problema y objetivos', 25],
                ['Metodología', 25],
                ['Resultados o avances', 30],
                ['Presentación y dominio del tema', 20],
            ] as [$nombre, $peso]) {
                $criterios[] = CriterioRubrica::create([
                    'rubrica_id' => $rubrica->id, 'criterio' => $nombre, 'peso' => $peso, 'puntaje_maximo' => 5,
                ]);
            }

            // --- propuestas ---
            $base = [
                'evento_id' => $evento->id,
                'carrera' => 'Ingenieria de Sistemas',
                'modalidad' => self::MODALIDAD,
                'area_participacion' => 'Ingeniería',
                'intentos_envio' => 1,
            ];

            // A: pendiente (tarea C2 del coordinador)
            EventoParticipante::create($base + [
                'user_id' => $estA->id,
                'estado' => 'pendiente',
                'titulo_proyecto' => 'Aplicación móvil para el registro de asistencia en los semilleros',
                'descripcion_proyecto' => 'Aplicación móvil que permite a los líderes registrar la asistencia de los semilleristas a cada sesión mediante un código QR y consultar reportes de participación.',
                'archivo_proyecto' => $this->pdf('A', 'Aplicación móvil para el registro de asistencia en los semilleros', 'Valentina Rosero'),
                'participantes' => [['nombre' => 'Valentina Rosero', 'email' => 'estudiante1.prueba@umariana.edu.co']],
            ]);

            $aprobada = [
                'estado' => 'aprobado',
                'programacion' => 'Presentación oral de 10 minutos y 5 minutos de preguntas del jurado.',
                'aula' => 'Sala de sistemas 1',
                'fecha_revision' => now(),
                'revisado_por' => $coordinador->id,
                'evaluador_id' => $jurado->id,
            ];

            // B: aprobada y asignada al jurado, sin evaluar (tareas J1 a J3)
            EventoParticipante::create($base + $aprobada + [
                'user_id' => $estB->id,
                'horario' => '27 de noviembre de 2026, 9:00 a. m.',
                'titulo_proyecto' => 'Chatbot de orientación académica para estudiantes de primer semestre',
                'descripcion_proyecto' => 'Asistente conversacional que responde las preguntas frecuentes de los estudiantes de primer semestre sobre trámites, horarios y servicios de la Universidad.',
                'archivo_proyecto' => $this->pdf('B', 'Chatbot de orientación académica para estudiantes de primer semestre', 'Andrés Benavides'),
                'participantes' => [['nombre' => 'Andrés Benavides', 'email' => 'estudiante2.prueba@umariana.edu.co']],
                'estado_evaluacion' => 'sin_evaluar',
            ]);

            // C: ya evaluada por el jurado (tareas C3 a C5 del coordinador)
            $c = EventoParticipante::create($base + $aprobada + [
                'user_id' => $estC->id,
                'horario' => '27 de noviembre de 2026, 10:00 a. m.',
                'titulo_proyecto' => 'Sistema de alertas tempranas de deserción estudiantil con análisis de datos',
                'descripcion_proyecto' => 'Modelo de análisis de datos que identifica a los estudiantes con riesgo de deserción a partir de sus notas y asistencia, y genera alertas para los docentes consejeros.',
                'archivo_proyecto' => $this->pdf('C', 'Sistema de alertas tempranas de deserción estudiantil con análisis de datos', 'Camila Erazo'),
                'participantes' => [['nombre' => 'Camila Erazo', 'email' => 'estudiante3.prueba@umariana.edu.co']],
                'estado_evaluacion' => 'sin_evaluar',
            ]);
            $evaluacion = Evaluacion::create([
                'evento_participante_id' => $c->id,
                'jurado_id' => $jurado->id,
                'rubrica_id' => $rubrica->id,
                'observaciones' => 'Proyecto pertinente, con una metodología clara y avances verificables.',
                'estado' => 'Pendiente',
            ]);
            foreach ([4, 4, 5, 4] as $i => $puntaje) {
                DetalleEvaluacion::create(['evaluacion_id' => $evaluacion->id, 'criterio_id' => $criterios[$i]->id, 'puntaje' => $puntaje]);
            }
            $evaluacion = $evaluacion->fresh();
            $evaluacion->completarEvaluacion();
            $c->update([
                'nota_final' => $evaluacion->nota_final,
                'analisis_proyecto' => 'Proyecto pertinente, con una metodología clara y avances verificables.',
                'fortalezas' => 'Buen uso de los datos institucionales y resultados preliminares bien presentados.',
                'debilidades' => 'Falta validar el modelo con datos de más semestres.',
                'recomendaciones' => 'Ampliar la muestra de datos y comparar el modelo con otros algoritmos.',
                'estado_evaluacion' => 'evaluado',
                'fecha_evaluacion' => now(),
            ]);
        });

        $this->command?->newLine();
        $this->command?->info('Escenario de la prueba de usabilidad listo.');
        $this->command?->line('  Coordinador: coordinador.prueba@umariana.edu.co');
        $this->command?->line('  Jurado:      jurado.prueba@umariana.edu.co');
        $this->command?->line('  Contraseña de ambos: '.self::CLAVE);
        $this->command?->line('  Evento: '.self::EVENTO);
    }

    private function usuario(string $nombre, string $correo, string $rol): User
    {
        $u = User::updateOrCreate(['email' => $correo], [
            'name' => $nombre,
            'password' => Hash::make(self::CLAVE),
            'estado' => 'activo',
            'role' => $rol,
            'email_verified_at' => now(),
        ]);
        $u->syncRoles([$rol]);

        return $u;
    }

    /** Genera el PDF del proyecto y devuelve su ruta en el disco público. */
    private function pdf(string $letra, string $titulo, string $autor): string
    {
        $html = '<html><body style="font-family: DejaVu Sans; font-size: 12px;">'
            .'<h2 style="text-align:center">Universidad Mariana<br>Encuentro de Semilleros de Investigación 2026</h2>'
            .'<h3>'.e($titulo).'</h3><p><b>Autor:</b> '.e($autor).'<br><b>Programa:</b> Ingeniería de Sistemas<br>'
            .'<b>Modalidad:</b> '.self::MODALIDAD.'</p>'
            .'<h4>1. Planteamiento del problema</h4><p>Documento de ejemplo para la prueba de usabilidad del sistema. Describe brevemente el problema que aborda el proyecto y su justificación.</p>'
            .'<h4>2. Objetivos</h4><p>Objetivo general y objetivos específicos del proyecto.</p>'
            .'<h4>3. Metodología</h4><p>Enfoque, fases y técnicas de recolección de información.</p>'
            .'<h4>4. Avances</h4><p>Resultados obtenidos hasta la fecha.</p></body></html>';
        $ruta = 'proyectos_eventos/prueba_usabilidad_'.$letra.'.pdf';
        Storage::disk('public')->put($ruta, Pdf::loadHTML($html)->output());

        return $ruta;
    }
}
