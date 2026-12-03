<?php

namespace Tests\Feature;

use App\Models\Certificate;
use App\Models\Proyecto;
use App\Models\Semillero;
use App\Models\User;
use App\Support\CatalogoAcademico;
use Database\Seeders\UsuariosPorCarreraSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Prueba con CADA carrera los usuarios de demostración: cada coordinador,
 * tutor, estudiante y jurado ve solo lo de su carrera, y el administrador
 * (único) ve todo.
 */
class UsuariosPorCarreraTest extends TestCase
{
    use RefreshDatabase;

    private function cuenta(string $rol, string $programa): User
    {
        return User::where('email', UsuariosPorCarreraSeeder::correo($rol, $programa))->firstOrFail();
    }

    public function test_cada_carrera_ve_solo_lo_suyo(): void
    {
        Storage::fake();
        $admin = User::factory()->create(['email' => 'admin@umariana.edu.co', 'facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas']);
        $admin->assignRole(Role::findOrCreate('Administrador'));
        $this->seed(UsuariosPorCarreraSeeder::class);

        $programas = collect(CatalogoAcademico::FACULTADES)->flatten();
        $this->assertSame(20, $programas->count(), '5 facultades, 20 programas (incluida Educación).');
        $this->assertSame(1, User::role('Administrador')->count(), 'Debe haber un solo administrador.');
        $this->assertSame(0, User::doesntHave('roles')->count(), 'Todos los usuarios deben tener rol.');
        $this->assertSame(0, User::where('email', 'not like', '%@umariana.edu.co')->count(), 'Todos los correos deben ser institucionales.');

        foreach ($programas as $programa) {
            $semillero = Semillero::where('nombre', "Semillero de {$programa}")->firstOrFail();
            $proyecto = Proyecto::where('semillero_id', $semillero->id)->firstOrFail();

            // Coordinador: solo su carrera en todas las pantallas de gestión.
            $this->actingAs($this->cuenta('coordinador', $programa));
            $this->get(route('semilleros.index'))->assertInertia(fn ($p) => $p
                ->where('programaFijo', $programa)
                ->where('semilleros.data', fn ($d) => collect($d)->pluck('id')->all() === [$semillero->id]));
            $this->get(route('proyectos.index'))->assertInertia(fn ($p) => $p
                ->where('proyectos.data', fn ($d) => collect($d)->pluck('id')->all() === [$proyecto->id]));
            $this->get(route('propuestas.pendientes'))->assertInertia(fn ($p) => $p
                ->where('propuestas', fn ($d) => count($d) === 2 && collect($d)->every(fn ($x) => $x['programa_proyecto'] === $programa)
                    && collect($d)->where('estado', 'pendiente')->count() === 1));
            $this->get(route('historial-inscripciones.index'))->assertInertia(fn ($p) => $p->where('inscripciones.total', 2));
            $this->get(route('resultados-evaluacion.index'))->assertInertia(fn ($p) => $p->where('resultados.total', 1));
            $this->get(route('certificados.index'))->assertInertia(fn ($p) => $p->where('resumen.total', 2));
            $this->getJson(route('reportes.preview', ['tipo_reporte' => 'postulaciones']))->assertOk()->assertJsonPath('total', 2);
            $this->getJson(route('reportes.preview', ['tipo_reporte' => 'proyectos']))->assertOk()->assertJsonPath('total', 1);

            // Tutor: su semillero en «Mis Semilleros».
            $this->actingAs($this->cuenta('tutor', $programa));
            $this->get(route('mis-semilleros'))->assertInertia(fn ($p) => $p
                ->where('semilleros', fn ($d) => collect($d)->pluck('id')->all() === [$semillero->id]));

            // Estudiantes (autor y coautor): su proyecto en «Mi Semillero» y su certificado.
            foreach (['estudiante', 'estudiante2'] as $rol) {
                $estudiante = $this->cuenta($rol, $programa);
                $this->actingAs($estudiante)->get(route('mi-semillero'))->assertInertia(fn ($p) => $p->where('semillero.proyecto.id', $proyecto->id));
                $this->assertSame(1, Certificate::where('user_id', $estudiante->id)->count());
            }

            // Jurado: solo la propuesta que se le asignó (ya calificada).
            $this->actingAs($this->cuenta('jurado', $programa));
            $this->get(route('evaluaciones.index'))->assertInertia(fn ($p) => $p->has('evaluacionesEventos', 1));
        }

        // El administrador ve todo el sistema.
        $this->actingAs($admin);
        $this->get(route('semilleros.index'))->assertInertia(fn ($p) => $p->where('semilleros.total', $programas->count()));
        $this->get(route('propuestas.pendientes'))->assertInertia(fn ($p) => $p->has('propuestas', 2 * $programas->count()));
        $this->get(route('certificados.index'))->assertInertia(fn ($p) => $p->where('resumen.total', 2 * $programas->count()));
    }
}
