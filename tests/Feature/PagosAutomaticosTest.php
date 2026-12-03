<?php

namespace Tests\Feature;

use App\Mail\PagoConfirmadoMail;
use App\Models\Evento;
use App\Models\EventoParticipante;
use App\Models\Pago;
use App\Models\User;
use App\Support\CatalogosEvento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Support\ProyectoParaPostulacion;
use Tests\TestCase;

/**
 * Pagos de inscripción confirmados automáticamente por la pasarela (webhook).
 */
class PagosAutomaticosTest extends TestCase
{
    use RefreshDatabase;

    private const SECRETO_EVENTOS = 'secreto_eventos_prueba';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.wompi.public_key' => 'pub_test_123',
            'services.wompi.integrity_secret' => 'secreto_integridad_prueba',
            'services.wompi.events_secret' => self::SECRETO_EVENTOS,
        ]);
        Mail::fake();
    }

    private function usuario(string $rol): User
    {
        $u = User::factory()->create(['facultad' => 'Ingeniería', 'programa' => 'Ingeniería de Sistemas']);
        $u->assignRole(Role::findOrCreate($rol));

        return $u;
    }

    /** Evento con una modalidad paga de $50.000 y una propuesta con su orden de pago. */
    private function propuestaConOrden(?int $cupo = null): array
    {
        $coordinador = $this->usuario('Coordinador');
        $estudiante = $this->usuario('Estudiante');
        $evento = Evento::create([
            'titulo' => 'Encuentro con inscripción', 'descripcion' => 'x', 'fecha_inicio' => now()->addDays(5),
            'estado' => 'activo', 'creado_por' => $coordinador->id, 'cupo_maximo' => $cupo,
            'modalidades_participacion' => [['modalidad' => CatalogosEvento::MODALIDADES[1], 'precio' => 50000, 'enlace_pago' => null]],
        ]);
        $propuesta = $evento->participantes()->create([
            'user_id' => $estudiante->id, 'titulo_proyecto' => 'Proyecto', 'descripcion_proyecto' => 'x',
            'estado' => 'pendiente', 'estado_pago' => 'pendiente', 'modalidad' => CatalogosEvento::MODALIDADES[1],
        ]);
        $pago = Pago::create(['evento_participante_id' => $propuesta->id, 'referencia' => Pago::nuevaReferencia($propuesta->id), 'monto' => 50000]);

        return compact('coordinador', 'estudiante', 'evento', 'propuesta', 'pago');
    }

    /** Evento de webhook firmado como lo hace Wompi. */
    private function eventoWompi(Pago $pago, string $estado = 'APPROVED', ?int $centavos = null, string $secreto = self::SECRETO_EVENTOS): array
    {
        $evento = [
            'event' => 'transaction.updated',
            'data' => ['transaction' => [
                'id' => '1234-' . $pago->id . '-' . $estado, 'status' => $estado,
                'amount_in_cents' => $centavos ?? $pago->montoEnCentavos(), 'currency' => 'COP',
                'reference' => $pago->referencia, 'payment_method_type' => 'NEQUI',
            ]],
            'timestamp' => 1735000000,
            'signature' => ['properties' => ['transaction.id', 'transaction.status', 'transaction.amount_in_cents']],
        ];
        $t = $evento['data']['transaction'];
        $evento['signature']['checksum'] = strtoupper(hash('sha256', $t['id'] . $t['status'] . $t['amount_in_cents'] . $evento['timestamp'] . $secreto));

        return $evento;
    }

    public function test_al_postular_en_modalidad_paga_se_crea_la_orden_de_pago(): void
    {
        Storage::fake();
        $coordinador = $this->usuario('Coordinador');
        $estudiante = $this->usuario('Estudiante');
        $tutor = $this->usuario('Docente/Tutor');
        $version = ProyectoParaPostulacion::versionAprobada(ProyectoParaPostulacion::crear($estudiante, $tutor), $tutor);
        $evento = Evento::create([
            'titulo' => 'Evento pago', 'descripcion' => 'x', 'fecha_inicio' => now()->addDay(), 'estado' => 'activo', 'creado_por' => $coordinador->id,
            'modalidades_participacion' => [['modalidad' => 'Póster', 'precio' => 30000, 'enlace_pago' => null]],
        ]);

        $this->actingAs($estudiante)->post(route('eventos.inscribir', $evento), $this->conFormato([
            'titulo_proyecto' => 'P', 'descripcion_proyecto' => 'x', 'version_proyecto_id' => $version->id, 'modalidad' => 'Póster',
        ]))->assertSessionHas('success');

        $propuesta = EventoParticipante::firstOrFail();
        $this->assertSame('pendiente', $propuesta->estado_pago);
        $pago = $propuesta->pagos()->firstOrFail();
        $this->assertSame('pendiente', $pago->estado);
        $this->assertSame(3000000, $pago->montoEnCentavos());
        $this->assertStringStartsWith("SEM-{$propuesta->id}-", $pago->referencia);
    }

    public function test_el_webhook_firmado_confirma_el_pago_y_la_inscripcion(): void
    {
        ['pago' => $pago, 'propuesta' => $propuesta, 'estudiante' => $estudiante, 'coordinador' => $coordinador] = $this->propuestaConOrden();

        $this->postJson(route('webhooks.pagos.wompi'), $this->eventoWompi($pago))->assertOk()->assertJson(['resultado' => 'pagado']);

        $pago->refresh();
        $this->assertSame('aprobado', $pago->estado);
        $this->assertSame('NEQUI', $pago->metodo_pago);
        $this->assertNotNull($pago->pagado_en);
        $this->assertSame('pagado', $propuesta->fresh()->estado_pago);
        // La revisión académica sigue su curso: el pago no aprueba la propuesta.
        $this->assertSame('pendiente', $propuesta->fresh()->estado);

        Mail::assertQueued(PagoConfirmadoMail::class, fn ($m) => $m->hasTo($estudiante->email));
        $this->assertDatabaseHas('notificaciones', ['usuario_id' => $estudiante->id, 'titulo' => 'Pago confirmado']);
        $this->assertDatabaseHas('notificaciones', ['usuario_id' => $coordinador->id, 'titulo' => 'Pago recibido']);

        // Un aviso repetido no vuelve a procesar nada (idempotente).
        $this->postJson(route('webhooks.pagos.wompi'), $this->eventoWompi($pago))->assertOk()->assertJson(['resultado' => 'ya_procesado']);
        Mail::assertQueued(PagoConfirmadoMail::class, 1);
    }

    public function test_un_aviso_con_firma_falsa_se_rechaza(): void
    {
        ['pago' => $pago, 'propuesta' => $propuesta] = $this->propuestaConOrden();

        $this->postJson(route('webhooks.pagos.wompi'), $this->eventoWompi($pago, secreto: 'secreto_inventado'))->assertStatus(401);

        $this->assertSame('pendiente', $pago->fresh()->estado);
        $this->assertSame('pendiente', $propuesta->fresh()->estado_pago);
    }

    public function test_si_el_monto_no_coincide_no_se_confirma(): void
    {
        ['pago' => $pago, 'propuesta' => $propuesta] = $this->propuestaConOrden();

        $this->postJson(route('webhooks.pagos.wompi'), $this->eventoWompi($pago, centavos: 100))->assertOk()->assertJson(['resultado' => 'inconsistente']);

        $this->assertSame('error', $pago->fresh()->estado);
        $this->assertSame('pendiente', $propuesta->fresh()->estado_pago);
    }

    public function test_si_el_evento_se_lleno_el_pago_queda_para_reembolso(): void
    {
        ['pago' => $pago, 'propuesta' => $propuesta, 'evento' => $evento] = $this->propuestaConOrden(cupo: 1);
        $evento->participantes()->create([
            'user_id' => $this->usuario('Estudiante')->id, 'titulo_proyecto' => 'Otro', 'descripcion_proyecto' => 'x',
            'estado' => 'pendiente', 'estado_pago' => 'pagado',
        ]);

        $this->postJson(route('webhooks.pagos.wompi'), $this->eventoWompi($pago))->assertOk()->assertJson(['resultado' => 'pagado_sin_cupo']);

        $this->assertSame('pagado_sin_cupo', $propuesta->fresh()->estado_pago);
        $this->assertDatabaseHas('notificaciones', ['titulo' => 'Reembolso pendiente']);
    }

    public function test_un_pago_rechazado_permite_reintentar_con_otra_referencia(): void
    {
        ['pago' => $pago, 'estudiante' => $estudiante] = $this->propuestaConOrden();

        $this->postJson(route('webhooks.pagos.wompi'), $this->eventoWompi($pago, 'DECLINED'))->assertOk()->assertJson(['resultado' => 'rechazado']);
        $this->assertSame('rechazado', $pago->fresh()->estado);

        $respuesta = $this->actingAs($estudiante)->get(route('pagos.pagar', $pago));
        $nuevo = Pago::latest('id')->first();
        $this->assertNotSame($pago->referencia, $nuevo->referencia);
        $this->assertStringContainsString('reference=' . $nuevo->referencia, $respuesta->headers->get('Location'));
    }

    public function test_pagar_lleva_al_checkout_con_la_firma_de_integridad(): void
    {
        ['pago' => $pago, 'estudiante' => $estudiante] = $this->propuestaConOrden();

        $destino = $this->actingAs($estudiante)->get(route('pagos.pagar', $pago))->assertRedirect()->headers->get('Location');
        parse_str(parse_url($destino, PHP_URL_QUERY), $q);

        $this->assertStringStartsWith('https://checkout.wompi.co/p/', $destino);
        $this->assertSame('5000000', $q['amount-in-cents']);
        $this->assertSame(hash('sha256', $pago->referencia . '5000000COP' . 'secreto_integridad_prueba'), $q['signature:integrity']);

        // Nadie puede pagar (ni ver) la orden de otro estudiante.
        $this->actingAs($this->usuario('Estudiante'))->get(route('pagos.pagar', $pago))->assertForbidden();
    }

    public function test_el_coordinador_puede_confirmar_un_pago_manual(): void
    {
        ['pago' => $pago, 'propuesta' => $propuesta, 'coordinador' => $coordinador] = $this->propuestaConOrden();

        $this->actingAs($coordinador)->post(route('pagos.confirmar', $pago))->assertSessionHas('success');

        $this->assertSame('aprobado', $pago->fresh()->estado);
        $this->assertSame($coordinador->id, $pago->fresh()->confirmado_por);
        $this->assertSame('pagado', $propuesta->fresh()->estado_pago);
    }

    public function test_wompi_verificar_comprueba_la_llave_publica(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'sandbox.wompi.co/v1/merchants/pub_test_123' => \Illuminate\Support\Facades\Http::response(['data' => ['name' => 'Universidad Mariana']]),
        ]);

        $this->artisan('wompi:verificar')
            ->expectsOutputToContain('PRUEBAS')
            ->expectsOutputToContain('Comercio: Universidad Mariana')
            ->expectsOutputToContain('/webhooks/pagos/wompi')
            ->assertSuccessful();

        // Los secretos nunca se envían a Wompi: solo la llave pública.
        \Illuminate\Support\Facades\Http::assertSent(fn ($peticion) => ! str_contains($peticion->url() . json_encode($peticion->data()), 'secreto'));
    }

    public function test_la_pasarela_de_pruebas_aprueba_con_la_tarjeta_de_prueba(): void
    {
        config(['services.wompi.public_key' => null, 'services.wompi.integrity_secret' => null, 'services.wompi.events_secret' => null, 'services.pagos.demo' => true]);
        ['pago' => $pago, 'propuesta' => $propuesta, 'estudiante' => $estudiante] = $this->propuestaConOrden();

        $this->actingAs($estudiante)->get(route('pagos.pagar', $pago))->assertRedirect(route('pagos.pasarela-pruebas', $pago));
        $this->actingAs($estudiante)->get(route('pagos.pasarela-pruebas', $pago))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Pagos/PasarelaPruebas')->where('pago.referencia', $pago->referencia));

        // Una tarjeta que no es de prueba nunca se procesa.
        $this->actingAs($estudiante)->post(route('pagos.pasarela-pruebas.procesar', $pago), ['metodo' => 'CARD', 'dato' => '5555 5555 5555 4444'])
            ->assertSessionHasErrors('dato');
        $this->assertSame('pendiente', $pago->fresh()->estado);

        $this->actingAs($estudiante)->post(route('pagos.pasarela-pruebas.procesar', $pago), ['metodo' => 'CARD', 'dato' => '4242 4242 4242 4242'])
            ->assertRedirect(route('pagos.pasarela-pruebas', $pago))->assertSessionHas('success');

        $this->assertSame('aprobado', $pago->fresh()->estado);
        $this->assertSame('CARD', $pago->fresh()->metodo_pago);
        $this->assertSame('pagado', $propuesta->fresh()->estado_pago);
        Mail::assertQueued(PagoConfirmadoMail::class);
        $this->assertDatabaseMissing('pagos', ['datos_pasarela' => '%4242%']);
    }

    public function test_la_pasarela_de_pruebas_rechaza_y_permite_reintentar(): void
    {
        config(['services.pagos.demo' => true, 'services.wompi.public_key' => null]);
        ['pago' => $pago, 'propuesta' => $propuesta, 'estudiante' => $estudiante] = $this->propuestaConOrden();

        $this->actingAs($estudiante)->post(route('pagos.pasarela-pruebas.procesar', $pago), ['metodo' => 'NEQUI', 'dato' => '3992222222'])
            ->assertSessionHas('error');
        $this->assertSame('rechazado', $pago->fresh()->estado);
        $this->assertSame('pendiente', $propuesta->fresh()->estado_pago);

        // Reintentar crea otra orden y vuelve a la pasarela de pruebas.
        $this->actingAs($estudiante)->get(route('pagos.pagar', $pago));
        $nuevo = Pago::latest('id')->first();
        $this->assertNotSame($pago->id, $nuevo->id);
        $this->actingAs($estudiante)->post(route('pagos.pasarela-pruebas.procesar', $nuevo), ['metodo' => 'PSE'])->assertSessionHas('success');
        $this->assertSame('pagado', $propuesta->fresh()->estado_pago);
    }

    public function test_la_pasarela_de_pruebas_esta_apagada_por_defecto_y_es_solo_del_dueno(): void
    {
        ['pago' => $pago, 'estudiante' => $estudiante] = $this->propuestaConOrden();

        // Con Wompi configurado (setUp) la pasarela de pruebas no existe.
        config(['services.pagos.demo' => true]);
        $this->actingAs($estudiante)->get(route('pagos.pasarela-pruebas', $pago))->assertNotFound();

        config(['services.wompi.public_key' => null]);
        $this->actingAs($this->usuario('Estudiante'))->post(route('pagos.pasarela-pruebas.procesar', $pago), ['metodo' => 'PSE'])->assertForbidden();
        $this->assertSame('pendiente', $pago->fresh()->estado);
    }

    public function test_el_simulador_confirma_el_pago(): void
    {
        ['pago' => $pago, 'propuesta' => $propuesta] = $this->propuestaConOrden();

        $this->artisan('pagos:simular', ['referencia' => $pago->referencia])->assertSuccessful();

        $this->assertSame('pagado', $propuesta->fresh()->estado_pago);
    }
}
