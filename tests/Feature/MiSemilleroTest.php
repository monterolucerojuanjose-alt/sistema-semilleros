<?php

namespace Tests\Feature;

use App\Models\Proyecto;
use App\Models\Semillero;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * «Mi Semillero»: el estudiante crea y gestiona su único proyecto del
 * semillero; el docente asignado puede consultar las entregas.
 */
class MiSemilleroTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol): User
    {
        $u = User::factory()->create(['facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas']);
        $u->assignRole(Role::findOrCreate($rol));

        return $u;
    }

    private function semilleroCon(User $tutor, array $estudiantes): Semillero
    {
        $s = Semillero::create(['nombre' => 'Semillero IA', 'descripcion' => 'x', 'linea_tematica' => 'IA', 'tutor_id' => $tutor->id, 'facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas', 'estado' => 'activo']);
        foreach ($estudiantes as $e) {
            $s->usuarios()->attach($e->id, ['rol_en_semillero' => 'estudiante', 'estado_solicitud' => 'aprobado', 'fecha' => now()]);
        }

        return $s;
    }

    public function test_el_estudiante_crea_y_gestiona_su_proyecto_desde_mi_semillero(): void
    {
        Storage::fake();
        $tutor = $this->usuario('Docente/Tutor');
        $coordinador = $this->usuario('Coordinador');
        [$ana, $luis, $eva] = [$this->usuario('Estudiante'), $this->usuario('Estudiante'), $this->usuario('Estudiante')];
        $semillero = $this->semilleroCon($tutor, [$ana, $luis, $eva]);
        $semillero->update(['coordinador_id' => $coordinador->id]);

        // El autor puede crear el proyecto desde su semillero.
        $this->actingAs($ana)->get(route('mi-semillero'))->assertInertia(fn ($p) => $p
            ->component('MiSemillero/Index')
            ->where('semillero.proyecto', null)
            ->where('semillero.coordinador.id', $coordinador->id)
            ->missing('semillero.integrantes'));

        // «Mis proyectos» y «Nuevo proyecto» llevan ahora a Mi Semillero.
        $this->get(route('proyectos.index'))->assertRedirect(route('mi-semillero'));
        $this->get(route('proyectos.create'))->assertRedirect(route('mi-semillero'));

        $this->post(route('proyectos.store'), [
            'titulo' => 'Detección de plagas', 'resumen' => str_repeat('Resumen del proyecto de investigación. ', 3),
            'semillero_id' => $semillero->id,
        ])->assertRedirect(route('mi-semillero', ['semillero' => $semillero->id]));
        $proyecto = Proyecto::firstOrFail();
        $this->actingAs($coordinador)->put(route('proyectos.equipo.update', $proyecto), [
            'coautores' => [$luis->id],
        ])->assertSessionHas('success');

        $this->actingAs($ana)->get(route('mi-semillero'))->assertInertia(fn ($p) => $p
            ->missing('semillero.integrantes')
            ->where('semillero.coordinador.id', $coordinador->id)
            ->where('semillero.proyecto.autor.id', $ana->id)
            ->where('semillero.proyecto.coautores.0.id', $luis->id)
            ->has('semillero.proyecto.coautores', 1));

        // El coautor también lo ve y puede subir entregas.
        $this->actingAs($luis)->get(route('mi-semillero'))->assertInertia(fn ($p) => $p
            ->where('semillero.proyecto.id', $proyecto->id)->where('semillero.esAutor', false));
        $this->post(route('proyectos.upload-version', $proyecto), [
            'archivo' => UploadedFile::fake()->create('avance.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $proyecto->versiones()->count());

        // Editar (solo el autor) devuelve a Mi Semillero, no a la página vieja.
        $this->actingAs($ana)->put(route('proyectos.update', $proyecto), [
            'titulo' => 'Detección temprana de plagas', 'resumen' => str_repeat('Resumen actualizado del proyecto. ', 3),
        ])->assertRedirect(route('mi-semillero', ['semillero' => $semillero->id]));
        $this->assertSame('Detección temprana de plagas', $proyecto->fresh()->titulo);
        $this->get(route('proyectos.edit', $proyecto))->assertRedirect(route('mi-semillero', ['semillero' => $semillero->id]));

        // Eva ya solo puede sumarse a su propio proyecto: Ana y Luis no están disponibles.
        $this->actingAs($eva)->get(route('mi-semillero'))->assertInertia(fn ($p) => $p->where('semillero.proyecto', null));
    }

    public function test_coordinacion_inscribe_estudiantes_y_consulta_sus_distintos_proyectos_en_el_mismo_semillero(): void
    {
        $coordinador = $this->usuario('Coordinador');
        $otroCoordinador = $this->usuario('Coordinador');
        $otroCoordinador->update(['programa' => 'Ingeniería Civil']);
        $tutor = $this->usuario('Docente/Tutor');
        [$ana, $luis, $eva] = [$this->usuario('Estudiante'), $this->usuario('Estudiante'), $this->usuario('Estudiante')];
        $semillero = $this->semilleroCon($tutor, []);
        $semillero->update(['nombre' => 'Élite', 'coordinador_id' => $coordinador->id]);

        $agregar = route('semilleros.miembros.agregar', $semillero);
        $ficha = route('semilleros.show', $semillero);
        $miSemillero = route('mi-semillero', ['semillero' => $semillero->id]);
        $this->actingAs($otroCoordinador)->post($agregar, ['user_id' => $ana->id])->assertForbidden();
        $this->actingAs($ana)->get($ficha)->assertForbidden();

        $this->actingAs($coordinador)->get($ficha)->assertInertia(fn ($p) => $p
            ->where('puedeGestionarMiembros', true)
            ->where('puedeAmpliarBusqueda', false)
            ->missing('proyectos')
            ->has('semillero.miembros_aprobados', 0));
        foreach ([$ana, $luis, $eva] as $estudiante) {
            $this->post($agregar, ['user_id' => $estudiante->id])->assertSessionHas('success');
        }

        $datos = [
            'semillero_id' => $semillero->id,
            'resumen' => str_repeat('Resumen del proyecto de investigación. ', 3),
        ];
        $this->actingAs($ana)->get($ficha)->assertRedirect($miSemillero);
        $this->get($miSemillero)->assertInertia(fn ($p) => $p
            ->where('semillero.nombre', 'Élite')
            ->where('semillero.proyecto', null));
        $this->post(route('proyectos.store'), $datos + [
            'titulo' => 'Aplicación de riego',
        ])->assertRedirect($miSemillero);
        $riego = Proyecto::where('titulo', 'Aplicación de riego')->firstOrFail();
        $editarEquipo = route('proyectos.equipo.update', $riego);
        $this->actingAs($otroCoordinador)->put($editarEquipo, ['coautores' => [$luis->id]])->assertForbidden();
        $this->get(route('proyectos.edit', $riego))->assertForbidden();
        $this->put(route('proyectos.update', $riego), $datos + ['titulo' => 'Cambio fuera del programa'])->assertForbidden();
        $this->delete(route('proyectos.destroy', $riego))->assertForbidden();
        $this->actingAs($coordinador)->get(route('proyectos.show', $riego))->assertInertia(fn ($p) => $p
            ->missing('puedeGestionarEquipo')
            ->missing('coautoresDisponibles'));
        $this->get(route('proyectos.edit', $riego))->assertInertia(fn ($p) => $p
            ->where('puedeAsignarCoautores', true)
            ->where('coautoresDisponibles', fn ($opciones) => collect($opciones)->pluck('id')->sort()->values()->all() === [$luis->id, $eva->id]));
        $this->put($editarEquipo, ['coautores' => [$luis->id]])->assertRedirect(route('proyectos.show', $riego))->assertSessionHas('success');
        $this->actingAs($eva)->post(route('proyectos.store'), $datos + [
            'titulo' => 'Monitoreo ambiental',
        ])->assertRedirect($miSemillero);

        $this->actingAs($coordinador)->get($ficha)->assertInertia(fn ($p) => $p
            ->missing('proyectos')
            ->has('semillero.miembros_aprobados', 3));
        $filtro = ['semillero' => $semillero->id];
        $this->get(route('proyectos.index', $filtro))->assertInertia(fn ($p) => $p
            ->has('proyectos.data', 2));
        $this->get(route('proyectos.index', $filtro + ['search' => $luis->email]))->assertInertia(fn ($p) => $p
            ->has('proyectos.data', 1)
            ->where('proyectos.data.0.titulo', 'Aplicación de riego')
            ->where('proyectos.data.0.autor.id', $ana->id)
            ->where('proyectos.data.0.coautores.0.id', $luis->id));
        $this->get(route('proyectos.edit', $riego))->assertInertia(fn ($p) => $p
            ->where('coautoresDisponibles.0.id', $luis->id)
            ->has('coautoresDisponibles', 1));
        $this->actingAs($luis)->get($miSemillero)->assertInertia(fn ($p) => $p
            ->where('semillero.proyecto.titulo', 'Aplicación de riego')
            ->where('semillero.esAutor', false));
    }

    public function test_acepta_un_word_real_y_rechaza_el_archivo_temporal_de_word(): void
    {
        Storage::fake();
        $tutor = $this->usuario('Docente/Tutor');
        $ana = $this->usuario('Estudiante');
        $semillero = $this->semilleroCon($tutor, [$ana]);
        $proyecto = Proyecto::crearConCodigo(['titulo' => 'Riego', 'resumen' => 'x', 'semillero_id' => $semillero->id, 'autor_id' => $ana->id, 'estado' => 'Inscrito']);

        // «~$…docx» es el archivo de bloqueo que crea Word: no es el documento.
        $temporal = UploadedFile::fake()->createWithContent('~$RMATO DE EVOLUCIÓN.docx', str_repeat("\0", 162));
        $this->actingAs($ana)->post(route('proyectos.upload-version', $proyecto), ['archivo' => $temporal])
            ->assertSessionHasErrors(['archivo' => 'Ese es un archivo temporal de Word (empieza por «~$»). Elige el documento original.']);

        // Un .docx de verdad sí se acepta.
        $docx = new UploadedFile(base_path('demo_exposicion/Correccion_01_Registro_y_Correo.docx'), 'FORMATO DE EVOLUCIÓN.docx', null, null, true);
        $this->post(route('proyectos.upload-version', $proyecto), ['archivo' => $docx])->assertSessionHasNoErrors();
        $this->assertSame(1, $proyecto->versiones()->count());
    }

    public function test_se_aceptan_tesis_de_hasta_50_mb(): void
    {
        Storage::fake();
        $tutor = $this->usuario('Docente/Tutor');
        $ana = $this->usuario('Estudiante');
        $semillero = $this->semilleroCon($tutor, [$ana]);
        $proyecto = Proyecto::crearConCodigo(['titulo' => 'Tesis', 'resumen' => 'x', 'semillero_id' => $semillero->id, 'autor_id' => $ana->id, 'estado' => 'Inscrito']);

        $this->actingAs($ana)->post(route('proyectos.upload-version', $proyecto), [
            'archivo' => UploadedFile::fake()->create('tesis.pdf', 30 * 1024, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $this->post(route('proyectos.upload-version', $proyecto), [
            'archivo' => UploadedFile::fake()->create('muy_grande.pdf', 51 * 1024, 'application/pdf'),
        ])->assertSessionHasErrors(['archivo' => 'El archivo pesa más de 50 MB. Comprímelo o divídelo e inténtalo de nuevo.']);

        $this->assertSame(1, $proyecto->versiones()->count());
    }

    public function test_cada_estudiante_maneja_un_solo_proyecto_por_semillero(): void
    {
        $tutor = $this->usuario('Docente/Tutor');
        $coordinador = $this->usuario('Coordinador');
        [$ana, $luis] = [$this->usuario('Estudiante'), $this->usuario('Estudiante')];
        $semillero = $this->semilleroCon($tutor, [$ana, $luis]);
        $datos = fn ($titulo) => ['titulo' => $titulo, 'resumen' => str_repeat('Resumen suficientemente largo. ', 3), 'semillero_id' => $semillero->id];

        $this->actingAs($ana)->post(route('proyectos.store'), $datos('Primero'))->assertSessionHasNoErrors();
        $this->actingAs($coordinador)->put(route('proyectos.equipo.update', Proyecto::firstOrFail()), [
            'coautores' => [$luis->id],
        ])->assertSessionHas('success');

        $this->actingAs($ana)->post(route('proyectos.store'), $datos('Segundo'))->assertSessionHasErrors('titulo');
        $this->actingAs($luis)->post(route('proyectos.store'), $datos('Del coautor'))->assertSessionHasErrors('titulo');
        $this->assertSame(1, Proyecto::count());
    }

    public function test_el_tutor_consulta_las_entregas_desde_el_semillero(): void
    {
        $tutor = $this->usuario('Docente/Tutor');
        $ana = $this->usuario('Estudiante');
        $semillero = $this->semilleroCon($tutor, [$ana]);
        $proyecto = Proyecto::crearConCodigo(['titulo' => 'Riego', 'resumen' => 'x', 'semillero_id' => $semillero->id, 'autor_id' => $ana->id, 'estado' => 'Inscrito']);
        Storage::fake();
        Storage::put('p/doc.pdf', '%PDF');
        $version = $proyecto->versiones()->create(['archivo' => 'p/doc.pdf', 'creado_por' => $ana->id]);

        // El docente entra por «Mis Semilleros» (la página vieja lo redirige).
        $this->actingAs($tutor)->get(route('semilleros.index'))->assertRedirect(route('mis-semilleros'));
        $this->get(route('semilleros.show', $semillero))->assertRedirect(route('mis-semilleros.show', $semillero));
        $this->get(route('mis-semilleros'))->assertInertia(fn ($p) => $p
            ->component('MisSemilleros/Index')->has('semilleros', 1)->missing('semilleros.0.por_revisar'));
        $this->get(route('mis-semilleros.show', $semillero))->assertInertia(fn ($p) => $p
            ->component('MisSemilleros/Show')
            ->has('proyectos', 1)
            ->where('proyectos.0.estado', 'con_entrega')
            ->where('proyectos.0.versiones.0.id', $version->id));

        // Otro docente no puede abrir un semillero que no está a su cargo.
        $this->actingAs($this->usuario('Docente/Tutor'))->get(route('mis-semilleros.show', $semillero))->assertForbidden();
    }
}
