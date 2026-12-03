<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\Support\ProyectoParaPostulacion;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_estudiante_ve_los_proyectos_de_su_equipo_y_su_historial_de_eventos(): void
    {
        $estudiante = $this->usuario('Estudiante');
        $autor = $this->usuario('Estudiante');
        $tutor = $this->usuario('Docente/Tutor');
        $proyecto = ProyectoParaPostulacion::crear($autor, $tutor);
        $proyecto->semillero->usuarios()->attach($estudiante->id, [
            'rol_en_semillero' => 'estudiante',
            'estado_solicitud' => 'aprobado',
            'fecha' => now(),
        ]);
        $proyecto->coautores()->attach($estudiante);
        ProyectoParaPostulacion::crear($autor, $tutor)->coautores()->attach($estudiante);

        $evento = $this->evento($tutor);
        $evento->participantes()->create(['user_id' => $estudiante->id, 'estado' => 'rechazado']);
        $this->evento($tutor)->participantes()->create(['user_id' => $estudiante->id, 'estado' => 'cancelado']);

        $this->actingAs($estudiante)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->component('Dashboard')
            ->where('stats.inscripcionesActivas', 1)
            ->where('stats.misProyectos', 1)
            ->where('stats.misInscripciones', 1)
            ->has('actividadReciente', 1)
            ->where('actividadReciente.0.id', $proyecto->id)
            ->where('actividadReciente.0.url', route('mi-semillero', ['semillero' => $proyecto->semillero_id], false)));
    }

    public function test_el_jurado_solo_ve_sus_propuestas_asignadas_en_inicio(): void
    {
        $jurado = $this->usuario('Jurado');
        $otroJurado = $this->usuario('Jurado');
        $estudiante = $this->usuario('Estudiante');
        $tutor = $this->usuario('Docente/Tutor');
        ProyectoParaPostulacion::crear($estudiante, $tutor);

        $evento = $this->evento($tutor);
        $propuesta = $evento->participantes()->create([
            'user_id' => $estudiante->id,
            'evaluador_id' => $jurado->id,
            'estado' => 'aprobado',
        ]);
        $evento->participantes()->create([
            'user_id' => $this->usuario('Estudiante')->id,
            'evaluador_id' => $otroJurado->id,
            'estado' => 'aprobado',
        ]);

        $this->actingAs($jurado)->get(route('dashboard'))->assertInertia(fn ($page) => $page
            ->where('stats.totalAsignados', 1)
            ->has('pendientesJurado', 1)
            ->where('pendientesJurado.0.id', $propuesta->id)
            ->where('pendientesJurado.0.ventana', 'pendiente')
            ->has('proximosEventos', 0)
            ->has('actividadReciente', 0));
    }

    private function usuario(string $rol): User
    {
        $usuario = User::factory()->create();
        $usuario->assignRole(Role::findOrCreate($rol));

        return $usuario;
    }

    private function evento(User $creador): Evento
    {
        return Evento::create([
            'titulo' => 'Encuentro académico',
            'descripcion' => 'Evento académico para validar Inicio.',
            'estado' => 'activo',
            'fecha_inicio' => now()->addDay(),
            'fecha_fin' => now()->addDays(2),
            'creado_por' => $creador->id,
        ]);
    }
}
