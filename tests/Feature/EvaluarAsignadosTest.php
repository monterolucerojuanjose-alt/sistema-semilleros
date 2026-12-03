<?php

namespace Tests\Feature;

use App\Models\Proyecto;
use App\Models\Semillero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Jurados y tutores solo califican lo que se les asigna: la pantalla vieja
 * con todos los proyectos aprobados ya no existe y «Mis evaluaciones» no
 * muestra «proyectos de semillero calificados con rúbrica».
 */
class EvaluarAsignadosTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_jurado_no_ve_proyectos_que_no_le_asignaron(): void
    {
        foreach (['Jurado', 'Docente/Tutor'] as $rol) {
            $evaluador = User::factory()->create(['facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas']);
            $evaluador->assignRole(Role::findOrCreate($rol));
            $tutor = User::factory()->create();
            $semillero = Semillero::create(['nombre' => 'S', 'descripcion' => 'x', 'linea_tematica' => 'x', 'tutor_id' => $tutor->id, 'estado' => 'activo']);
            Proyecto::crearConCodigo(['titulo' => 'Aprobado sin asignar', 'resumen' => 'x', 'semillero_id' => $semillero->id, 'autor_id' => $tutor->id, 'estado' => 'Aprobado']);

            $this->actingAs($evaluador)->get(route('evaluaciones.proyectos-asignados'))->assertRedirect(route('proyectos.asignados'));
            $this->get(route('evaluaciones.create'))->assertRedirect(route('proyectos.asignados'));
            $this->post(route('evaluaciones.store'), ['proyecto_id' => Proyecto::latest('id')->value('id'), 'rubrica_id' => 1, 'puntajes' => [1 => 5]])->assertForbidden();
            $this->get(route('proyectos.asignados'))->assertInertia(fn ($p) => $p->component('Eventos/ProyectosAsignados')->has('proyectos', 0));
            $this->get(route('evaluaciones.index'))->assertInertia(fn ($p) => $p
                ->component('Evaluaciones/Index')
                ->where('soloEventos', true)
                ->where('evaluaciones', null)
                ->where('pendientes', 0)
                ->has('evaluacionesEventos', 0));
        }
    }
}
