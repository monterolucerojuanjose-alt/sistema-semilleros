<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\Proyecto;
use App\Models\Semillero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Errores encontrados en la revisión general del proyecto (1 dic 2026).
 */
class RevisionGeneralTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol, ?string $facultad = 'Ingeniería'): User
    {
        $u = User::factory()->create(['facultad' => $facultad]);
        $u->assignRole(Role::findOrCreate($rol));

        return $u;
    }

    private function proyectoEn(string $facultad, User $autor): Proyecto
    {
        $tutor = $this->usuario('Docente/Tutor', $facultad);
        $semillero = Semillero::create([
            'nombre' => "Semillero de {$facultad}", 'descripcion' => 'x', 'linea_tematica' => 'x',
            'facultad' => $facultad, 'tutor_id' => $tutor->id, 'estado' => 'activo',
        ]);

        return Proyecto::crearConCodigo([
            'semillero_id' => $semillero->id, 'autor_id' => $autor->id,
            'titulo' => "Proyecto de {$facultad}", 'resumen' => str_repeat('Resumen del proyecto. ', 4), 'estado' => 'Inscrito',
        ]);
    }

    public function test_el_coordinador_solo_ve_proyectos_de_su_facultad(): void
    {
        $coordinador = $this->usuario('Coordinador', 'Ingeniería');
        $propio = $this->proyectoEn('Ingeniería', $this->usuario('Estudiante'));
        $ajeno = $this->proyectoEn('Ciencias de la Salud', $this->usuario('Estudiante', 'Ciencias de la Salud'));

        $this->actingAs($coordinador)->get(route('proyectos.show', $propio))->assertOk();
        $this->actingAs($coordinador)->get(route('proyectos.show', $ajeno))->assertForbidden();
        $this->actingAs($coordinador)->put(route('proyectos.change-status', $ajeno), ['estado' => 'Aprobado'])->assertForbidden();

        $listado = $this->actingAs($coordinador)->get(route('proyectos.index'))->viewData('page')['props'];
        $titulos = collect(data_get($listado, 'proyectos.data', []))->pluck('titulo')->all();
        $this->assertContains('Proyecto de Ingeniería', $titulos);
        $this->assertNotContains('Proyecto de Ciencias de la Salud', $titulos);
    }

    public function test_el_coautor_puede_ver_el_proyecto(): void
    {
        $autor = $this->usuario('Estudiante');
        $coautor = $this->usuario('Estudiante');
        $extrano = $this->usuario('Estudiante');
        $proyecto = $this->proyectoEn('Ingeniería', $autor);
        $proyecto->coautores()->attach($coautor->id);

        $this->actingAs($coautor)->get(route('proyectos.show', $proyecto))->assertRedirect(route('mi-semillero', ['semillero' => $proyecto->semillero_id]));
        $this->actingAs($extrano)->get(route('proyectos.show', $proyecto))->assertForbidden();
    }

    public function test_la_ficha_de_usuario_cuenta_los_certificados_vigentes(): void
    {
        $admin = $this->usuario('Administrador');
        $estudiante = $this->usuario('Estudiante');
        foreach (['activo', 'activo', 'revocado'] as $estado) {
            Certificate::create([
                'codigo' => Certificate::generarCodigo(), 'titulo' => 'Ponencia', 'tipo' => 'ponencia',
                'fecha_emision' => now(), 'estado' => $estado, 'user_id' => $estudiante->id, 'emitido_por' => $admin->id,
            ]);
        }

        $this->actingAs($admin)->get(route('users.show', $estudiante))
            ->assertInertia(fn ($page) => $page->where('resumen.certificados', 2));
    }

    public function test_la_ruta_de_editar_inscripcion_ya_no_existe(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('inscripciones.edit'));
    }

    public function test_el_programador_procesa_la_cola_de_correos(): void
    {
        // Las tareas son Schedule::call (en el mismo proceso, porque Hostinger
        // desactiva proc_open); se identifican por su nombre.
        $eventos = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->map(fn ($evento) => $evento->description ?? $evento->command)->implode(' | ');
        $this->assertStringContainsString('queue:work', $eventos);
        $this->assertStringContainsString('certificados:emitir-eventos', $eventos);
        $this->assertStringContainsString('propuestas:rechazar-vencidas', $eventos);
        $this->assertStringNotContainsString('inspire', $eventos);
    }
}
