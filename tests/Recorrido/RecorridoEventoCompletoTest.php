<?php

namespace Tests\Recorrido;

use App\Models\Certificate;
use App\Models\Evento;
use App\Models\EventoParticipante;
use App\Models\Proyecto;
use App\Models\Semillero;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Recorrido completo de un evento, de principio a fin, con 20 estudiantes:
 *
 *   1. El coordinador crea el evento (modalidades, precio, rúbrica y nota mínima).
 *   2. El administrador crea las cuentas de 20 estudiantes y 2 jurados.
 *   3. El coordinador crea el semillero con el tutor y los 20 estudiantes.
 *   4. Cada pareja registra su proyecto y sube el documento (10 proyectos).
 *   5. El tutor revisa y aprueba cada documento para eventos.
 *   6. Cada pareja postula su proyecto al evento (5 en modalidad paga, 5 gratis).
 *   7. Los de modalidad paga pagan en la pasarela de pruebas.
 *   8. El coordinador aprueba las 10 propuestas y asigna 2 jurados a cada una.
 *   9. Empieza el evento (hora real) y los 2 jurados califican las 10 propuestas.
 *  10. Termina el evento (hora real) y el sistema emite los certificados.
 *
 * Todo va por las rutas reales de la aplicación con el usuario de cada rol, y
 * queda guardado en la base de datos del sistema para verlo después.
 * Ver phpunit.recorrido.xml para ejecutarlo.
 */
class RecorridoEventoCompletoTest extends TestCase
{
    private const DOMINIO = '@umariana.edu.co';

    /** Minutos desde que se crea el evento hasta que empieza, y lo que dura. */
    private const MINUTOS_PARA_EMPEZAR = 4;

    private const MINUTOS_DE_DURACION = 4;

    private const ESTUDIANTES = [
        'Valentina Rosero Muñoz', 'Santiago Benavides Ortiz', 'Camila Erazo Guerrero', 'Mateo Burbano Díaz',
        'Isabella Chamorro Pérez', 'Samuel Insuasty López', 'Mariana Delgado Rosas', 'Nicolás Ordóñez Vela',
        'Sofía Cabrera Narváez', 'Juan Pablo Jojoa Arcos', 'Daniela Mora Bastidas', 'Alejandro Pantoja Ruiz',
        'Gabriela Villota Cerón', 'Tomás Ibarra Paz', 'Laura Montenegro Ríos', 'Sebastián Enríquez Mejía',
        'Natalia Guerrero Solarte', 'David Tobar Ceballos', 'Paula Andrea Revelo Gómez', 'Andrés Felipe Caicedo Luna',
    ];

    private const PROYECTOS = [
        'Detección temprana de plagas en cultivos de papa con visión artificial',
        'Chatbot para la orientación académica de estudiantes de primer semestre',
        'Monitoreo de la calidad del aire en Pasto con sensores de bajo costo',
        'Sistema de recomendación de rutas para el transporte público de Pasto',
        'Aplicación móvil para el seguimiento de la salud mental universitaria',
        'Predicción de deserción estudiantil con aprendizaje automático',
        'Plataforma de trazabilidad para pequeños productores de café de Nariño',
        'Realidad aumentada para la enseñanza de la anatomía humana',
        'Gestión inteligente del consumo de agua en el campus universitario',
        'Análisis de sentimiento en redes sociales sobre el turismo en Nariño',
    ];

    /** Puntajes (sobre 5) de cada jurado por proyecto: se ven notas variadas. */
    private const PUNTAJES = [
        [5, 5, 4, 5], [4, 4, 4, 3], [5, 4, 5, 4], [3, 3, 4, 3], [4, 5, 4, 4],
        [5, 5, 5, 5], [3, 4, 3, 3], [4, 4, 5, 4], [2, 3, 3, 2], [5, 4, 4, 5],
    ];

    private function paso(string $texto): void
    {
        fwrite(STDERR, "\n[" . now()->format('H:i:s') . "] {$texto}");
    }

    private function correo(string $usuario): string
    {
        return $usuario . self::DOMINIO;
    }

    private function cuenta(string $correo): User
    {
        return User::where('email', $correo)->firstOrFail();
    }

    private function esperarHasta(\DateTimeInterface $momento, string $motivo): void
    {
        $segundos = max(0, $momento->getTimestamp() - time()) + 2;
        $this->paso("Esperando {$segundos} s hasta {$momento->format('H:i')} ({$motivo})…");
        sleep($segundos);
    }

    public function test_recorrido_completo_de_un_evento_con_20_estudiantes(): void
    {
        $clave = (string) env('RECORRIDO_CLAVE');
        $this->assertNotSame('', $clave, 'Falta RECORRIDO_CLAVE en phpunit.recorrido.xml');
        $this->assertContains(config('database.connections.mysql.database'), ['semilleros_expo', 'semilleros_recorrido'], 'El recorrido corre sobre la base del sistema o sobre su copia de prueba.');
        $this->assertFalse(User::where('email', $this->correo('recorrido.est01'))->exists(),
            'El recorrido ya se ejecutó. Restaure la copia de la base de datos antes de repetirlo.');

        $admin = $this->cuenta('admin@umariana.edu.co');
        $coordinador = $this->cuenta('coordinador.rol' . self::DOMINIO);
        $tutor = $this->cuenta('tutor.rol' . self::DOMINIO);

        // ── 1. Evento ───────────────────────────────────────────────────
        $inicio = now()->addMinutes(self::MINUTOS_PARA_EMPEZAR)->startOfMinute()->addMinute();
        $fin = $inicio->copy()->addMinutes(self::MINUTOS_DE_DURACION);
        $this->paso("1. El coordinador crea el evento (empieza {$inicio->format('H:i')}, termina {$fin->format('H:i')}).");
        $this->actingAs($coordinador)->post(route('eventos.store'), [
            'titulo' => 'Encuentro de Semilleros 2026 – Recorrido completo',
            'descripcion' => 'Evento de demostración: 20 estudiantes en 10 proyectos, desde la postulación hasta el certificado.',
            'fecha_inicio' => $inicio->format('Y-m-d\TH:i'),
            'fecha_fin' => $fin->format('Y-m-d\TH:i'),
            'ubicacion' => 'Auditorio Principal – Universidad Mariana',
            'cupo_maximo' => 30,
            'alcance_facultades' => 'todas',
            'nota_aprobatoria' => 70,
            'modalidades_participacion' => [
                ['modalidad' => 'Ponencia oral', 'precio' => 30000, 'enlace_pago' => null],
                ['modalidad' => 'Póster', 'precio' => null, 'enlace_pago' => null],
            ],
            'rubrica' => [
                'nombre' => 'Rúbrica – Encuentro de Semilleros 2026',
                'descripcion' => 'Califique cada criterio de 1 a 5. La nota final es el promedio de los dos jurados, sobre 100.',
                'criterios' => [
                    ['criterio' => 'Planteamiento del problema', 'peso' => 25, 'puntaje_maximo' => 5],
                    ['criterio' => 'Metodología', 'peso' => 25, 'puntaje_maximo' => 5],
                    ['criterio' => 'Resultados e impacto', 'peso' => 30, 'puntaje_maximo' => 5],
                    ['criterio' => 'Presentación y defensa', 'peso' => 20, 'puntaje_maximo' => 5],
                ],
            ],
        ])->assertSessionHasNoErrors();
        $evento = Evento::where('titulo', 'Encuentro de Semilleros 2026 – Recorrido completo')->latest('id')->firstOrFail();
        $rubrica = $evento->rubricaParaModalidad('Póster');
        $this->assertNotNull($rubrica, 'El evento no quedó con su rúbrica.');

        // ── 2. Cuentas ──────────────────────────────────────────────────
        $this->paso('2. El administrador crea 20 estudiantes y 2 jurados.');
        $crear = function (string $nombre, string $correo, string $rol) use ($admin, $clave): User {
            $this->actingAs($admin)->post(route('users.store'), [
                'name' => $nombre, 'email' => $correo, 'role' => $rol,
                'password' => $clave, 'password_confirmation' => $clave,
                'facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas',
            ])->assertSessionHasNoErrors();
            $usuario = $this->cuenta($correo);
            $usuario->markEmailAsVerified(); // como si abriera el enlace del correo

            return $usuario;
        };
        $estudiantes = collect(self::ESTUDIANTES)->values()->map(fn ($nombre, $i) => $crear($nombre, $this->correo(sprintf('recorrido.est%02d', $i + 1)), 'Estudiante'));
        $jurados = collect([['Jurado Recorrido Uno', 'recorrido.jurado1'], ['Jurado Recorrido Dos', 'recorrido.jurado2']])
            ->map(fn ($j) => $crear($j[0], $this->correo($j[1]), 'Jurado'));

        // ── 3. Semillero ────────────────────────────────────────────────
        $this->paso('3. El coordinador crea el semillero con el tutor y los 20 estudiantes.');
        $this->actingAs($coordinador)->post(route('semilleros.store'), [
            'nombre' => 'Semillero Recorrido – Inteligencia Artificial y Datos',
            'descripcion' => 'Semillero de demostración del recorrido completo de un evento.',
            'linea_tematica' => 'Inteligencia artificial aplicada',
            'facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas',
            'tutor_id' => $tutor->id,
            'estudiantes' => $estudiantes->pluck('id')->all(),
        ])->assertSessionHasNoErrors();
        $semillero = Semillero::where('nombre', 'Semillero Recorrido – Inteligencia Artificial y Datos')->latest('id')->firstOrFail();
        $this->assertSame(20, $semillero->miembrosAprobados()->count());

        // ── 4 y 5. Proyectos y documentos ─────────────────────────────
        $this->paso('4. Cada pareja registra su proyecto y sube el documento.');
        $this->paso('5. El tutor revisa y aprueba cada documento para eventos.');
        $equipos = [];
        foreach (self::PROYECTOS as $i => $titulo) {
            [$lider, $companero] = [$estudiantes[$i * 2], $estudiantes[$i * 2 + 1]];
            $this->actingAs($lider)->post(route('proyectos.store'), [
                'titulo' => $titulo,
                'resumen' => "Proyecto del semillero sobre «{$titulo}». Plantea el problema, la metodología y los resultados esperados para presentarlo en el encuentro.",
                'semillero_id' => $semillero->id,
            ])->assertSessionHasNoErrors();
            $proyecto = Proyecto::where('titulo', $titulo)->where('autor_id', $lider->id)->firstOrFail();
            $this->actingAs($coordinador)->put(route('proyectos.equipo.update', $proyecto), [
                'coautores' => [$companero->id],
            ])->assertSessionHasNoErrors();

            $this->actingAs($lider)->post(route('proyectos.upload-version', $proyecto), [
                'archivo' => $this->documentoPdf($titulo, [$lider->name, $companero->name]),
                'comentario' => 'Versión para postular al encuentro.',
            ])->assertSessionHasNoErrors();
            $version = $proyecto->versiones()->latest('id')->firstOrFail();

            $equipos[] = compact('titulo', 'lider', 'companero', 'proyecto', 'version');
        }

        // ── 6 y 7. Postulaciones y pagos ───────────────────────────────
        $this->paso('6. Cada pareja postula su proyecto al evento (5 ponencias pagas, 5 pósteres gratis).');
        $this->paso('7. Las ponencias pagan $30.000 en la pasarela de pruebas.');
        foreach ($equipos as $i => &$equipo) {
            $modalidad = $i % 2 === 0 ? 'Ponencia oral' : 'Póster';
            $this->actingAs($equipo['lider'])->post(route('eventos.inscribir', $evento), $this->conFormato([
                'titulo_proyecto' => $equipo['titulo'],
                'descripcion_proyecto' => "Presentación del proyecto «{$equipo['titulo']}» en modalidad {$modalidad}.",
                'version_proyecto_id' => $equipo['version']->id,
                'modalidad' => $modalidad,
            ]))->assertSessionHasNoErrors()->assertSessionHas('success');
            $propuesta = EventoParticipante::where('evento_id', $evento->id)->where('user_id', $equipo['lider']->id)->firstOrFail();

            if ($modalidad === 'Ponencia oral') {
                $pago = $propuesta->pagoVigente()->firstOrFail();
                $this->actingAs($equipo['lider'])->get(route('pagos.pagar', $pago))->assertRedirect(route('pagos.pasarela-pruebas', $pago));
                $this->actingAs($equipo['lider'])->post(route('pagos.pasarela-pruebas.procesar', $pago), ['metodo' => 'CARD', 'dato' => '4242 4242 4242 4242'])
                    ->assertSessionHas('success');
                $this->assertSame('pagado', $propuesta->fresh()->estado_pago);
            }
            $equipo['propuesta'] = $propuesta;
        }
        unset($equipo);

        // ── 8. Aprobación y asignación de jurados ───────────────────────
        $this->paso('8. El coordinador aprueba las 10 propuestas y asigna 2 jurados a cada una.');
        foreach ($equipos as $i => $equipo) {
            $this->actingAs($coordinador)->post(route('propuestas.aprobar', $equipo['propuesta']), [
                'programacion' => 'Bloque ' . ($i < 5 ? 'de la mañana' : 'de la tarde') . ' – presentación de 15 minutos.',
                'aula' => $i % 2 === 0 ? 'Auditorio Principal' : 'Sala de pósteres – Bloque B',
                'horario' => $inicio->copy()->addMinutes($i)->format('H:i'),
                'evaluador_id' => $jurados[0]->id,
                'segundo_evaluador_id' => $jurados[1]->id,
            ])->assertSessionHasNoErrors()->assertSessionHas('success');
        }

        // ── 9. El evento empieza: calificación ──────────────────────────
        $this->esperarHasta($inicio, 'que empiece el evento');
        $this->paso('9. El evento está en curso: los 2 jurados califican las 10 propuestas.');
        $criterios = $rubrica->criterios()->orderBy('id')->get();
        foreach ($equipos as $i => $equipo) {
            foreach ($jurados as $j => $jurado) {
                $puntajes = self::PUNTAJES[$i];
                if ($j === 1) { // el segundo jurado difiere un poco
                    $puntajes = array_map(fn ($p, $k) => max(1, min(5, $p + (($i + $k) % 3 === 0 ? -1 : 0))), $puntajes, array_keys($puntajes));
                }
                $this->actingAs($jurado)->post(route('proyectos.evaluar', $equipo['propuesta']), [
                    'rubrica_id' => $rubrica->id,
                    'puntajes' => $criterios->pluck('id')->combine($puntajes)->all(),
                    'analisis_proyecto' => "Proyecto pertinente para la línea del semillero. Se presentó con claridad «{$equipo['titulo']}».",
                    'fortalezas' => 'Buen planteamiento del problema y trabajo en equipo.',
                    'debilidades' => 'Puede profundizar en la validación de resultados.',
                    'recomendaciones' => 'Ampliar la muestra y documentar mejor la metodología.',
                ])->assertSessionHasNoErrors();
            }
            $this->assertSame('evaluado', $equipo['propuesta']->fresh()->estado_evaluacion);
        }

        // ── 10. El evento termina: certificados ─────────────────────────
        $this->esperarHasta($fin, 'que termine el evento');
        $this->paso('10. El evento terminó: el sistema emite los certificados (lo mismo que hace cada 5 minutos).');
        Artisan::call('certificados:emitir-eventos');
        $this->paso('    ' . trim(Artisan::output()));

        $certificados = Certificate::where('evento_id', $evento->id)->count();
        $this->assertSame(20, $certificados, 'Cada uno de los 20 estudiantes debía recibir su certificado.');

        // Resumen
        $this->paso('──────── RESUMEN ────────');
        foreach ($equipos as $equipo) {
            $p = $equipo['propuesta']->fresh();
            $aprobo = (float) $p->nota_final >= (float) $evento->nota_aprobatoria ? 'aprobó' : 'no aprobó';
            $this->paso(sprintf('%-62s %6.2f  %s  %s', mb_strimwidth($equipo['titulo'], 0, 60, '…'), $p->nota_final, $aprobo, $p->modalidad));
        }
        $this->paso("Evento #{$evento->id} · 20 estudiantes · 10 propuestas evaluadas · {$certificados} certificados emitidos.\n");
    }

    /** Documento PDF real del proyecto, como el que subiría el estudiante. */
    private function documentoPdf(string $titulo, array $autores): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'doc') . '.pdf';
        file_put_contents($ruta, Pdf::loadHTML(
            '<h1 style="font-family:sans-serif;color:#1e3a8a">' . e($titulo) . '</h1>'
            . '<p style="font-family:sans-serif"><b>Autores:</b> ' . e(implode(' y ', $autores)) . '</p>'
            . '<p style="font-family:sans-serif"><b>Semillero:</b> Inteligencia Artificial y Datos – Universidad Mariana</p>'
            . '<h3 style="font-family:sans-serif">Resumen</h3><p style="font-family:sans-serif">Documento de demostración del recorrido completo de un evento académico.</p>'
        )->output());

        return new UploadedFile($ruta, 'proyecto.pdf', 'application/pdf', null, true);
    }
}
