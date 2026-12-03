<?php

namespace Tests\Feature;

use App\Models\Semillero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Listado de semilleros: el administrador ve todas las facultades; el
 * coordinador, solo los de SU programa (y sus proyectos). Con buscador y de
 * a 9 por página.
 */
class SemillerosListadoTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol, string $facultad, string $programa): User
    {
        $u = User::factory()->create(['facultad' => $facultad, 'programa' => $programa]);
        $u->assignRole(Role::findOrCreate($rol));

        return $u;
    }

    private function semillero(string $nombre, string $facultad, string $programa, User $tutor): Semillero
    {
        return Semillero::create(['nombre' => $nombre, 'descripcion' => 'x', 'linea_tematica' => 'Línea', 'facultad' => $facultad, 'programa' => $programa, 'tutor_id' => $tutor->id, 'estado' => 'activo']);
    }

    public function test_coordinador_ve_solo_su_programa_y_el_admin_todas(): void
    {
        $tutor = $this->usuario('Docente/Tutor', 'Ingeniería', 'Ingeniería Civil');
        $sistemas = $this->semillero('Sistemas IA', 'Ingeniería', 'Ingeniería de Sistemas', $tutor);
        $civil = $this->semillero('Puentes', 'Ingeniería', 'Ingeniería Civil', $tutor);
        $this->semillero('Enfermería Comunitaria', 'Ciencias de la Salud', 'Enfermería', $tutor);
        $estudiante = $this->usuario('Estudiante', 'Ingeniería', 'Ingeniería Civil');
        $proyectoCivil = \App\Models\Proyecto::crearConCodigo(['titulo' => 'Puente colgante', 'resumen' => 'x', 'semillero_id' => $civil->id, 'autor_id' => $estudiante->id, 'estado' => 'Inscrito']);
        $proyectoSistemas = \App\Models\Proyecto::crearConCodigo(['titulo' => 'Red neuronal', 'resumen' => 'x', 'semillero_id' => $sistemas->id, 'autor_id' => $estudiante->id, 'estado' => 'Inscrito']);

        // Coordinador de Ingeniería de Sistemas: solo lo de SU programa.
        $coord = $this->usuario('Coordinador', 'Ingeniería', 'Ingeniería de Sistemas');
        $this->actingAs($coord)->get(route('semilleros.index'))->assertInertia(fn ($p) => $p
            ->component('Semilleros/Index')
            ->where('facultadFija', 'Ingeniería')
            ->where('programaFijo', 'Ingeniería de Sistemas')
            ->has('semilleros.data', 1)
            ->where('semilleros.data.0.nombre', 'Sistemas IA')
            ->where('resumen.semilleros', 1));
        // Aunque pida otro programa u otra facultad, se ignora.
        $this->get(route('semilleros.index', ['programa' => 'Ingeniería Civil', 'facultad' => 'Ciencias de la Salud']))
            ->assertInertia(fn ($p) => $p->has('semilleros.data', 1)->where('semilleros.data.0.nombre', 'Sistemas IA'));
        $this->get(route('semilleros.show', $civil))->assertForbidden();
        $this->get(route('semilleros.show', $sistemas))->assertOk();

        // Sus proyectos también son solo los de su programa.
        $this->get(route('proyectos.index'))->assertInertia(fn ($p) => $p
            ->where('proyectos.data', fn ($d) => collect($d)->pluck('id')->all() === [$proyectoSistemas->id]));
        $this->get(route('proyectos.show', $proyectoCivil))->assertForbidden();

        // Al crear, el semillero queda en su programa aunque envíe otro.
        $this->post(route('semilleros.store'), [
            'nombre' => 'Nuevo de Sistemas', 'descripcion' => 'x', 'linea_tematica' => 'IA',
            'facultad' => 'Ingeniería', 'programa' => 'Ingeniería Civil',
            'tutor_id' => $this->usuario('Docente/Tutor', 'Ingeniería', 'Ingeniería de Sistemas')->id,
            'estudiantes' => [$this->usuario('Estudiante', 'Ingeniería', 'Ingeniería de Sistemas')->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame('Ingeniería de Sistemas', Semillero::where('nombre', 'Nuevo de Sistemas')->value('programa'));

        // Administrador: todas.
        $admin = $this->usuario('Administrador', 'Ingeniería', 'Ingeniería de Sistemas');
        $this->actingAs($admin)->get(route('semilleros.index'))->assertInertia(fn ($p) => $p
            ->where('facultadFija', null)->where('programaFijo', null)->has('semilleros.data', 4));
        $this->get(route('semilleros.index', ['facultad' => 'Ciencias de la Salud']))->assertInertia(fn ($p) => $p->has('semilleros.data', 1));

        // El jurado ya no ve todas las facultades.
        $jurado = $this->usuario('Jurado', 'Ciencias de la Salud', 'Enfermería');
        $this->actingAs($jurado)->get(route('semilleros.index'))->assertInertia(fn ($p) => $p->has('semilleros.data', 1));
    }

    public function test_el_listado_se_pagina_de_a_nueve(): void
    {
        $tutor = $this->usuario('Docente/Tutor', 'Ingeniería', 'Ingeniería de Sistemas');
        foreach (range(1, 20) as $n) {
            $this->semillero(sprintf('Semillero %02d', $n), 'Ingeniería', 'Ingeniería de Sistemas', $tutor);
        }
        $coord = $this->usuario('Coordinador', 'Ingeniería', 'Ingeniería de Sistemas');

        $this->actingAs($coord)->get(route('semilleros.index'))->assertInertia(fn ($p) => $p
            ->has('semilleros.data', 9)->where('semilleros.last_page', 3)->where('semilleros.total', 20));
        $this->get(route('semilleros.index', ['page' => 3]))->assertInertia(fn ($p) => $p->has('semilleros.data', 2));
    }
}
