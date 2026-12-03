<?php

namespace Tests\Feature;

use App\Models\Semillero;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Corrección 2 de los jurados:
 *   - el administrador ve todos los semilleros y los filtra por facultad;
 *   - el coordinador solo ve, crea y gestiona los de su facultad;
 *   - tutor y estudiantes deben ser de la misma facultad del semillero;
 *   - los correos llevan los logos de la universidad incrustados.
 */
class SemillerosPorFacultadTest extends TestCase
{
    use RefreshDatabase;

    private const ING = 'Ingeniería';
    private const SALUD = 'Ciencias de la Salud';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Administrador', 'Coordinador', 'Docente/Tutor', 'Estudiante', 'Jurado'] as $rol) {
            Role::findOrCreate($rol);
        }
    }

    private function usuario(string $rol, string $facultad, ?string $programa = null): User
    {
        $u = User::factory()->create(['facultad' => $facultad, 'programa' => $programa]);
        $u->assignRole($rol);

        return $u;
    }

    private function semillero(string $facultad, User $tutor, string $nombre): Semillero
    {
        return Semillero::create([
            'nombre' => $nombre,
            'descripcion' => 'Descripción de prueba',
            'linea_tematica' => 'Pruebas',
            'facultad' => $facultad,
            'tutor_id' => $tutor->id,
            'estado' => 'activo',
        ]);
    }

    /** Escenario: un semillero en Ingeniería y otro en Salud, con sus docentes. */
    private function escenario(): array
    {
        $tutorIng = $this->usuario('Docente/Tutor', self::ING, 'Ingeniería de Sistemas');
        $tutorSalud = $this->usuario('Docente/Tutor', self::SALUD, 'Enfermería');

        return [
            'tutorIng' => $tutorIng,
            'tutorSalud' => $tutorSalud,
            'semIng' => $this->semillero(self::ING, $tutorIng, 'Semillero Ingeniería'),
            'semSalud' => $this->semillero(self::SALUD, $tutorSalud, 'Semillero Salud'),
        ];
    }

    private function nombresListados($respuesta): array
    {
        return collect($respuesta->viewData('page')['props']['semilleros']['data'])->pluck('nombre')->all();
    }

    public function test_el_administrador_ve_todos_y_filtra_por_facultad(): void
    {
        $this->escenario();
        $admin = $this->usuario('Administrador', self::ING);

        $todos = $this->actingAs($admin)->get('/semilleros');
        $this->assertEqualsCanonicalizing(['Semillero Ingeniería', 'Semillero Salud'], $this->nombresListados($todos));

        $filtrado = $this->actingAs($admin)->get('/semilleros?facultad=' . urlencode(self::SALUD));
        $this->assertSame(['Semillero Salud'], $this->nombresListados($filtrado));
    }

    public function test_el_coordinador_solo_ve_su_facultad_aunque_cambie_la_direccion(): void
    {
        ['semSalud' => $semSalud] = $this->escenario();
        $coord = $this->usuario('Coordinador', self::ING);

        $respuesta = $this->actingAs($coord)->get('/semilleros?facultad=' . urlencode(self::SALUD));
        $this->assertSame(['Semillero Ingeniería'], $this->nombresListados($respuesta));

        // Tampoco puede abrir, editar ni eliminar uno de otra facultad.
        $this->actingAs($coord)->get("/semilleros/{$semSalud->id}")->assertForbidden();
        $this->actingAs($coord)->get("/semilleros/{$semSalud->id}/edit")->assertForbidden();
        $this->actingAs($coord)->delete("/semilleros/{$semSalud->id}")->assertForbidden();
    }

    public function test_el_coordinador_crea_semilleros_solo_en_su_facultad(): void
    {
        ['tutorIng' => $tutorIng] = $this->escenario();
        $coord = $this->usuario('Coordinador', self::ING, 'Ingeniería de Sistemas');

        // Aunque envíe otra facultad, el semillero queda en la suya.
        $this->actingAs($coord)->post('/semilleros', [
            'nombre' => 'Nuevo de Ingeniería',
            'descripcion' => 'Prueba',
            'linea_tematica' => 'Pruebas',
            'facultad' => self::SALUD,
            'programa' => 'Ingeniería Civil',
            'tutor_id' => $tutorIng->id,
            'estudiantes' => [$this->usuario('Estudiante', self::ING, 'Ingeniería de Sistemas')->id],
        ])->assertSessionHasNoErrors();

        $this->assertSame(self::ING, Semillero::where('nombre', 'Nuevo de Ingeniería')->value('facultad'));
        $this->assertSame('Ingeniería de Sistemas', Semillero::where('nombre', 'Nuevo de Ingeniería')->value('programa'));
    }

    public function test_el_tutor_debe_ser_de_la_misma_facultad(): void
    {
        ['tutorSalud' => $tutorSalud] = $this->escenario();
        $admin = $this->usuario('Administrador', self::ING);

        $this->actingAs($admin)->post('/semilleros', [
            'nombre' => 'Mal tutor',
            'descripcion' => 'Prueba',
            'linea_tematica' => 'Pruebas',
            'facultad' => self::ING,
            'programa' => 'Ingeniería de Sistemas',
            'tutor_id' => $tutorSalud->id,
            'estudiantes' => [$this->usuario('Estudiante', self::ING, 'Ingeniería de Sistemas')->id],
        ])->assertSessionHasErrors('tutor_id');

        $this->assertDatabaseMissing('semilleros', ['nombre' => 'Mal tutor']);
    }

    public function test_el_coordinador_inscribe_personas_solo_de_su_programa_y_no_puede_eliminar_el_semillero(): void
    {
        ['semIng' => $semIng, 'semSalud' => $semSalud] = $this->escenario();
        $semIng->update(['programa' => 'Ingeniería de Sistemas']);
        $coord = $this->usuario('Coordinador', self::ING, 'Ingeniería de Sistemas');
        $estIng = $this->usuario('Estudiante', self::ING, 'Ingeniería de Sistemas');
        $estCivil = $this->usuario('Estudiante', self::ING, 'Ingeniería Civil');
        $docenteCivil = $this->usuario('Docente/Tutor', self::ING, 'Ingeniería Civil');
        $estSalud = $this->usuario('Estudiante', self::SALUD, 'Fisioterapia');

        $this->actingAs($coord)->get(route('semilleros.show', $semIng))->assertInertia(fn ($p) => $p
            ->has('candidatos', 1)
            ->where('candidatos.0.id', $estIng->id));
        $this->get(route('semilleros.index'))->assertInertia(fn ($p) => $p->where('semilleros.data.0.puede_eliminar', false));
        $this->delete(route('semilleros.destroy', $semIng))->assertForbidden();
        $this->assertModelExists($semIng);
        $this->post("/semilleros/{$semIng->id}/miembros", ['user_id' => $estIng->id])->assertSessionHas('success');
        $this->assertTrue($semIng->miembrosAprobados()->where('users.id', $estIng->id)->exists());

        foreach ([$estCivil, $docenteCivil, $estSalud] as $persona) {
            $this->post("/semilleros/{$semIng->id}/miembros", ['user_id' => $persona->id, 'otra_facultad' => true])
                ->assertSessionHas('error', 'Solo puedes agregar personas de tu programa académico.');
            $this->assertFalse($semIng->usuarios()->whereKey($persona->id)->exists());
        }

        // Y no puede gestionar integrantes de un semillero de otra facultad.
        $this->actingAs($coord)->post("/semilleros/{$semSalud->id}/miembros", ['user_id' => $estSalud->id])
            ->assertForbidden();

        // Puede retirar al estudiante que inscribió (aunque sea el único).
        $this->actingAs($coord)->delete("/semilleros/{$semIng->id}/miembros/{$estIng->id}")->assertSessionHas('success');
        $this->assertFalse($semIng->usuarios()->where('users.id', $estIng->id)->exists());
    }

    public function test_el_estudiante_solo_ve_semilleros_donde_ya_esta_inscrito(): void
    {
        ['semIng' => $semIng, 'semSalud' => $semSalud] = $this->escenario();
        $est = $this->usuario('Estudiante', self::ING, 'Ingeniería de Sistemas');
        $this->actingAs($est);

        $this->get('/semilleros')->assertRedirect(route('mi-semillero'));
        $this->get(route('mi-semillero'))->assertInertia(fn ($page) => $page->has('semilleros', 0)->where('semillero', null));
        $this->get("/semilleros/{$semIng->id}")->assertForbidden();
        $this->post("/semilleros/{$semIng->id}/solicitud")->assertNotFound();
        $this->assertFalse($semIng->usuarios()->whereKey($est->id)->exists());

        $semIng->solicitudesPendientes()->attach($est->id, [
            'rol_en_semillero' => 'estudiante',
            'estado_solicitud' => 'pendiente',
            'fecha' => now(),
        ]);
        $this->inscribir($semSalud, $est);

        $this->get(route('mi-semillero'))->assertInertia(fn ($page) => $page
            ->where('semilleros', fn ($s) => collect($s)->pluck('nombre')->all() === ['Semillero Salud']));
        $this->get("/semilleros/{$semIng->id}")->assertForbidden();
        $this->get("/semilleros/{$semSalud->id}")->assertRedirect(route('mi-semillero', ['semillero' => $semSalud->id]));
        // «Nuevo proyecto» ahora vive en «Mi Semillero», con su único semillero.
        $this->get("/nuevo-proyecto?semillero_id={$semSalud->id}")->assertRedirect(route('mi-semillero', ['semillero' => $semSalud->id]));
        $this->get(route('mi-semillero'))->assertInertia(fn ($page) => $page
            ->has('semilleros', 1)
            ->where('semillero.id', $semSalud->id)
        );
        $this->get('/mis-inscripciones')->assertInertia(fn ($page) => $page
            ->has('semilleros', 1)
            ->where('semilleros.0.id', $semSalud->id)
        );
    }

    public function test_el_tutor_solo_ve_semilleros_a_su_cargo(): void
    {
        ['tutorIng' => $tutor, 'tutorSalud' => $otro, 'semIng' => $propio] = $this->escenario();
        $externo = $this->semillero(self::ING, $otro, 'Otro semillero de Ingeniería');

        // El docente usa «Mis Semilleros»: solo ve los que tiene a cargo.
        $this->actingAs($tutor)->get('/semilleros')->assertRedirect('/mis-semilleros');
        $this->get('/mis-semilleros')->assertInertia(fn ($page) => $page
            ->has('semilleros', 1)->where('semilleros.0.nombre', $propio->nombre));
        $this->get("/semilleros/{$propio->id}")->assertRedirect("/mis-semilleros/{$propio->id}");
        $this->get("/mis-semilleros/{$propio->id}")->assertOk();
        $this->get("/semilleros/{$externo->id}")->assertForbidden();
        $this->get("/mis-semilleros/{$externo->id}")->assertForbidden();
        $this->get('/solicitudes')->assertNotFound();
    }

    private function datosSemillero(array $extra = []): array
    {
        return array_merge([
            'nombre' => 'Semillero Formulario',
            'descripcion' => 'Prueba',
            'linea_tematica' => 'Pruebas',
            'facultad' => self::ING,
            'programa' => 'Ingeniería de Sistemas',
        ], $extra);
    }

    private function inscribir(Semillero $semillero, User $estudiante): void
    {
        $semillero->usuarios()->attach($estudiante->id, [
            'rol_en_semillero' => 'estudiante',
            'estado_solicitud' => 'aprobado',
            'fecha' => now(),
        ]);
    }

    public function test_el_programa_del_semillero_es_obligatorio(): void
    {
        ['tutorIng' => $tutorIng] = $this->escenario();
        $admin = $this->usuario('Administrador', self::ING);

        $this->actingAs($admin)->post('/semilleros', $this->datosSemillero([
            'programa' => '',
            'tutor_id' => $tutorIng->id,
        ]))->assertSessionHasErrors('programa');
    }

    public function test_un_coordinador_del_programa_puede_ser_tutor(): void
    {
        $this->escenario();
        $coord = $this->usuario('Coordinador', self::ING, 'Ingeniería de Sistemas');

        $tutores = $this->actingAs($coord)->get('/semilleros/create')->viewData('page')['props']['tutores'];
        $this->assertContains($coord->id, array_column($tutores, 'id'));
        $this->assertSame(['Ingeniería de Sistemas'], array_values(array_unique(array_column($tutores, 'programa'))));

        $this->actingAs($coord)->post('/semilleros', $this->datosSemillero([
            'tutor_id' => $coord->id,
            'estudiantes' => [$this->usuario('Estudiante', self::ING, 'Ingeniería de Sistemas')->id],
        ]))->assertSessionHasNoErrors();
    }

    public function test_al_crear_el_semillero_los_estudiantes_quedan_inscritos(): void
    {
        ['tutorIng' => $tutorIng] = $this->escenario();
        $coord = $this->usuario('Coordinador', self::ING, 'Ingeniería de Sistemas');
        $est1 = $this->usuario('Estudiante', self::ING, 'Ingeniería de Sistemas');
        $est2 = $this->usuario('Estudiante', self::ING, 'Ingeniería de Sistemas');
        $estCivil = $this->usuario('Estudiante', self::ING, 'Ingeniería Civil');
        $estSalud = $this->usuario('Estudiante', self::SALUD, 'Fisioterapia');

        $ofrecidos = $this->actingAs($coord)->get('/semilleros/create')->viewData('page')['props']['estudiantes'];
        $this->assertEqualsCanonicalizing([$est1->id, $est2->id], array_column($ofrecidos, 'id'));

        $this->actingAs($coord)->post('/semilleros', $this->datosSemillero([
            'tutor_id' => $tutorIng->id,
            'estudiantes' => [$est1->id, $est2->id],
        ]))->assertSessionHasNoErrors();

        $semillero = Semillero::where('nombre', 'Semillero Formulario')->firstOrFail();
        $this->assertSame($tutorIng->id, $semillero->tutor_id);
        $this->assertEqualsCanonicalizing(
            [$est1->id, $est2->id],
            $semillero->miembrosAprobados()->pluck('users.id')->all(),
            'Los estudiantes marcados deben quedar inscritos y aprobados.'
        );

        $this->actingAs($est1)->get(route('mi-semillero'))->assertInertia(fn ($page) => $page
            ->where('semilleros', fn ($s) => collect($s)->pluck('nombre')->all() === [$semillero->nombre]));

        $this->actingAs($coord)->post('/semilleros', $this->datosSemillero([
            'nombre' => 'Con intruso',
            'tutor_id' => $tutorIng->id,
            'estudiantes' => [$estCivil->id, $estSalud->id],
            'permitir_otras_facultades' => true,
        ]))->assertSessionHasErrors('estudiantes');
        $this->assertDatabaseMissing('semilleros', ['nombre' => 'Con intruso']);
    }

    public function test_al_editar_desmarcar_retira_y_marcar_inscribe(): void
    {
        ['tutorIng' => $tutorIng, 'semIng' => $semIng] = $this->escenario();
        $semIng->update(['programa' => 'Ingeniería de Sistemas']);
        $coord = $this->usuario('Coordinador', self::ING, 'Ingeniería de Sistemas');
        $est1 = $this->usuario('Estudiante', self::ING, 'Ingeniería de Sistemas');
        $est2 = $this->usuario('Estudiante', self::ING, 'Ingeniería de Sistemas');
        $inscritoAnteriormente = $this->usuario('Estudiante', self::ING, 'Ingeniería Civil');
        $this->inscribir($semIng, $est1);
        $this->inscribir($semIng, $inscritoAnteriormente);

        $props = $this->actingAs($coord)->get("/semilleros/{$semIng->id}/edit")->viewData('page')['props'];
        $this->assertEqualsCanonicalizing([$est1->id, $inscritoAnteriormente->id], $props['estudiantesInscritos']);

        $this->actingAs($coord)->put("/semilleros/{$semIng->id}", $this->datosSemillero([
            'nombre' => $semIng->nombre,
            'tutor_id' => $tutorIng->id,
            'estado' => 'activo',
            'estudiantes' => [$est2->id, $inscritoAnteriormente->id],
        ]))->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing([$est2->id, $inscritoAnteriormente->id], $semIng->miembrosAprobados()->pluck('users.id')->all());
    }

    public function test_el_tutor_edita_su_semillero_sin_tocar_los_integrantes(): void
    {
        ['tutorIng' => $tutorIng, 'tutorSalud' => $otroTutor, 'semIng' => $semIng, 'semSalud' => $otroSemillero] = $this->escenario();
        $est = $this->usuario('Estudiante', self::ING, 'Ingeniería de Sistemas');
        $this->inscribir($semIng, $est);
        $tutorIng->update(['facultad' => null]);

        $this->actingAs($tutorIng)->get('/estudiantes')->assertRedirect(route('mis-semilleros'));
        $this->get("/semilleros/{$semIng->id}/edit")->assertInertia(fn ($page) => $page
            ->component('Semilleros/Edit')
            ->where('puedeGestionarMiembros', false)
            ->where('semillero.programa', null)
        );
        $this->put("/semilleros/{$semIng->id}", [
            'nombre' => 'Renombrado por el tutor',
            'descripcion' => 'Descripción actualizada',
            'linea_tematica' => 'Investigación aplicada',
            'estado' => 'inactivo',
            'tutor_id' => $otroTutor->id,
            'facultad' => self::SALUD,
            'programa' => 'Enfermería',
            'estudiantes' => [],
        ])->assertSessionHasNoErrors()->assertRedirect(route('semilleros.show', $semIng));

        $semIng->refresh();
        $this->assertSame('Renombrado por el tutor', $semIng->nombre);
        $this->assertSame('inactivo', $semIng->estado);
        $this->assertSame($tutorIng->id, $semIng->tutor_id);
        $this->assertSame(self::ING, $semIng->facultad);
        $this->assertNull($semIng->programa);

        $this->assertTrue($semIng->miembrosAprobados()->where('users.id', $est->id)->exists());
        $this->get("/semilleros/{$otroSemillero->id}/edit")->assertForbidden();
        $this->put("/semilleros/{$otroSemillero->id}", ['nombre' => 'Fuera de alcance'])->assertForbidden();
    }

    public function test_el_administrador_filtra_usuarios_por_carrera(): void
    {
        $admin = $this->usuario('Administrador', self::ING);
        $civil = $this->usuario('Estudiante', self::ING, 'Ingeniería Civil');
        $this->usuario('Estudiante', self::ING, 'Ingeniería de Sistemas');

        $datos = $this->actingAs($admin)->get('/users?programa=' . urlencode('Ingeniería Civil'))->viewData('page')['props'];
        $this->assertSame([$civil->id], array_column($datos['users']['data'], 'id'));
        $this->assertSame('Ingeniería Civil', $datos['filters']['programa']);
    }

    public function test_los_correos_llevan_los_logos_incrustados(): void
    {
        $usuario = User::factory()->unverified()->create(['email' => 'persona.real@gmail.com']);

        $usuario->notify(new VerifyEmail);

        $mensajes = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $mensajes);

        $correo = $mensajes[0]->getOriginalMessage();
        $nombres = collect($correo->getAttachments())->map(fn ($a) => $a->getName())->all();

        $this->assertContains('logo-umariana', $nombres, 'El correo no lleva el logo de la universidad.');
        $this->assertContains('logo-acreditada', $nombres, 'El correo no lleva el sello de acreditación.');
        $this->assertStringContainsString('#004E9D', (string) $correo->getHtmlBody());
    }
}
