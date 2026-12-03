<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\Notificacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Lógica de las alertas: llegan a quien corresponde, nunca a quien hizo la
 * acción, con el tipo adecuado y con el enlace a la pantalla donde se atiende.
 */
class AlertasTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol, string $facultad = 'Ingeniería', string $programa = 'Ingeniería de Sistemas'): User
    {
        $u = User::factory()->create(['facultad' => $facultad, 'programa' => $programa]);
        $u->assignRole(Role::findOrCreate($rol));

        return $u;
    }

    private function alertaDe(User $u, string $titulo): ?Notificacion
    {
        return Notificacion::where('usuario_id', $u->id)->where('titulo', $titulo)->first();
    }

    public function test_la_propuesta_avisa_solo_a_los_coordinadores_de_su_carrera_y_el_resultado_al_equipo(): void
    {
        $coordIng = $this->usuario('Coordinador');
        $coordCivil = $this->usuario('Coordinador', 'Ingeniería', 'Ingeniería Civil');
        $coordSalud = $this->usuario('Coordinador', 'Ciencias de la Salud', 'Enfermería');
        $autor = $this->usuario('Estudiante');
        $companero = $this->usuario('Estudiante');
        $evento = Evento::create(['titulo' => 'Encuentro', 'descripcion' => 'x', 'fecha_inicio' => now()->addDay(), 'estado' => 'activo', 'creado_por' => $coordIng->id, 'nota_aprobatoria' => 70]);

        $this->actingAs($autor);
        $propuesta = $evento->participantes()->create([
            'user_id' => $autor->id, 'titulo_proyecto' => 'Riego inteligente', 'descripcion_proyecto' => 'x', 'estado' => 'pendiente',
            'participantes' => [['nombre' => $companero->name, 'email' => $companero->email]],
        ]);

        $alerta = $this->alertaDe($coordIng, 'Nueva propuesta por revisar');
        $this->assertNotNull($alerta);
        $this->assertSame('alerta', $alerta->tipo);
        $this->assertSame(route('propuestas.ver', $propuesta, false), $alerta->datos_adicionales['url']);
        $this->assertNull($this->alertaDe($coordSalud, 'Nueva propuesta por revisar'), 'No debe avisar a coordinadores de otra facultad.');
        $this->assertNull($this->alertaDe($coordCivil, 'Nueva propuesta por revisar'), 'No debe avisar a coordinadores de otra carrera.');

        // El coordinador la aprueba: se entera TODO el equipo, no el coordinador.
        $this->actingAs($coordIng);
        $propuesta->update(['estado' => 'aprobado']);
        foreach ([$autor, $companero] as $integrante) {
            $this->assertSame(route('mis-inscripciones', [], false), $this->alertaDe($integrante, 'Tu propuesta fue aprobada')?->datos_adicionales['url']);
        }
        $this->assertNull($this->alertaDe($coordIng, 'Tu propuesta fue aprobada'));

        // La nota se compara con la nota mínima DEL EVENTO (70), no con 60.
        $propuesta->update(['estado_evaluacion' => 'evaluado', 'nota_final' => 65]);
        $alertaNota = $this->alertaDe($autor, 'Ya calificaron tu proyecto');
        $this->assertSame('alerta', $alertaNota->tipo);
        $this->assertStringContainsString('mínimo para aprobar: 70', $alertaNota->mensaje);
    }

    public function test_nadie_recibe_alertas_de_lo_que_el_mismo_hizo(): void
    {
        $coordinador = $this->usuario('Coordinador');
        $this->actingAs($coordinador);
        Evento::create(['titulo' => 'Propio', 'descripcion' => 'x', 'fecha_inicio' => now()->addDay(), 'estado' => 'activo', 'creado_por' => $coordinador->id]);

        $this->assertSame(0, Notificacion::where('usuario_id', $coordinador->id)->count());
    }

    public function test_un_evento_nuevo_avisa_solo_a_los_estudiantes_de_las_facultades_admitidas(): void
    {
        $ing = $this->usuario('Estudiante');
        $salud = $this->usuario('Estudiante', 'Ciencias de la Salud', 'Enfermería');
        $coordinador = $this->usuario('Coordinador');

        $this->actingAs($coordinador);
        $evento = Evento::create(['titulo' => 'Solo salud', 'descripcion' => 'x', 'fecha_inicio' => now()->addDay(), 'estado' => 'activo', 'creado_por' => $coordinador->id, 'facultades_permitidas' => ['Ciencias de la Salud']]);

        $this->assertSame(route('eventos.show', $evento, false), $this->alertaDe($salud, 'Nuevo evento disponible')?->datos_adicionales['url']);
        $this->assertNull($this->alertaDe($ing, 'Nuevo evento disponible'));
    }

    public function test_la_campana_entrega_el_enlace_de_cada_alerta(): void
    {
        $u = $this->usuario('Estudiante');
        Notificacion::crear($u->id, 'Con enlace', 'x', 'info', ['url' => '/mis-notas']);

        $this->actingAs($u)->getJson('/api/notificaciones/no-leidas')
            ->assertOk()->assertJsonPath('notificaciones.0.datos_adicionales.url', '/mis-notas');
    }
}
