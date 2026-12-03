<?php

namespace Tests\Usabilidad;

use App\Models\Semillero;
use App\Models\User;

/**
 * Rol Docente/Tutor — módulos: Gestión de semilleros y proyectos.
 */
class DocenteTutorTest extends UsabilidadTestCase
{
    /**
     * Devuelve un tutor que efectivamente tenga un semillero a su cargo,
     * creando uno si en los datos de prueba ninguno lo tiene.
     */
    private function tutorConSemillero(): array
    {
        $tutor = $this->usuarioConRol('Docente/Tutor');

        $semillero = Semillero::where('tutor_id', $tutor->id)->first()
            ?? Semillero::create([
                'nombre' => 'Semillero del Tutor (prueba)',
                'descripcion' => 'Semillero creado para la prueba de usabilidad.',
                'linea_tematica' => 'Pruebas',
                'tutor_id' => $tutor->id,
                'facultad' => $tutor->facultad,
                'estado' => 'activo',
            ]);

        return [$tutor, $semillero];
    }

    /** HU-18. Consultar los semilleros a su cargo. */
    public function test_hu18_consultar_sus_semilleros(): void
    {
        [$tutor, $semillero] = $this->tutorConSemillero();

        $props = $this->abrirPagina($tutor, '/mis-semilleros', 'HU-18');
        $this->assertArrayHasKey('semilleros', $props, 'HU-18: la pantalla no entrega semilleros.');

        $ids = collect($props['semilleros'])->pluck('id');
        $this->assertTrue($ids->contains($semillero->id), 'HU-18: el tutor no ve el semillero que tiene a su cargo.');

        // Sólo debe ver los suyos, no los de otros tutores.
        $ajenos = Semillero::where('tutor_id', '!=', $tutor->id)->pluck('id');
        $this->assertTrue(
            $ids->intersect($ajenos)->isEmpty(),
            'HU-18: el tutor está viendo semilleros que no están a su cargo.'
        );

        $this->abrirPagina($tutor, "/mis-semilleros/{$semillero->id}", 'HU-18');
    }

    /** HU-20. Gestión de las solicitudes registradas antes de la asignación directa. */
    public function test_hu20_solo_gestion_puede_resolver_una_solicitud_antigua(): void
    {
        [$tutor, $semillero] = $this->tutorConSemillero();

        // Solicitud registrada antes de la asignación directa por coordinación.
        $estudiante = $this->estudianteSinSemillero($semillero->facultad);

        $semillero->usuarios()->attach($estudiante->id, [
            'rol_en_semillero' => 'estudiante',
            'estado_solicitud' => 'pendiente',
            'fecha' => now(),
        ]);

        $this->actingAs($tutor)->get('/solicitudes')->assertNotFound();
        $props = $this->abrirPagina($tutor, "/mis-semilleros/{$semillero->id}", 'HU-20');
        $this->assertArrayNotHasKey('solicitudes_pendientes', $props['semillero']);

        $this->actingAs($tutor)
            ->put("/semilleros/{$semillero->id}/aprobar/{$estudiante->id}", ['estado' => 'aprobado'])
            ->assertForbidden();
        $this->actingAs($this->usuarioConRol('Administrador'))
            ->put("/semilleros/{$semillero->id}/aprobar/{$estudiante->id}", ['estado' => 'aprobado'])
            ->assertSessionHasNoErrors();

        $this->assertTrue(
            $semillero->miembrosAprobados()->where('users.id', $estudiante->id)->exists(),
            'HU-20: el estudiante no quedó como miembro aprobado.'
        );
    }

    /** HU-21. Consultar proyectos y resultados de evaluación de sus estudiantes. */
    public function test_hu21_consultar_proyectos_y_resultados(): void
    {
        [$tutor, $semillero] = $this->tutorConSemillero();

        // Los proyectos se consultan dentro de «Mis Semilleros».
        $this->actingAs($tutor)->get('/proyectos')->assertRedirect('/mis-semilleros');
        $props = $this->abrirPagina($tutor, "/mis-semilleros/{$semillero->id}", 'HU-21');
        $this->assertArrayHasKey('proyectos', $props, 'HU-21: el semillero no entrega proyectos.');

        // Debe poder consultar los resultados de evaluación para orientar.
        $this->abrirPagina($tutor, '/resultados-evaluacion', 'HU-21');
        $this->abrirPagina($tutor, '/evaluaciones/ranking', 'HU-21');
    }

    /** Un tutor no debe entrar a las pantallas de gestión (usuarios, reportes). */
    public function test_el_tutor_no_accede_a_funciones_de_otros_roles(): void
    {
        [$tutor] = $this->tutorConSemillero();

        foreach (['/users', '/reportes'] as $url) {
            $respuesta = $this->actingAs($tutor)->get($url);
            $this->assertContains($respuesta->getStatusCode(), [403, 302], "Seguridad: un tutor alcanzó {$url}.");
        }
    }
}
