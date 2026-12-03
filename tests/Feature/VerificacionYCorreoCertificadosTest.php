<?php

namespace Tests\Feature;

use App\Mail\CertificadoEmitidoMail;
use App\Models\Certificate;
use App\Models\Evento;
use App\Models\User;
use App\Services\EmisionCertificadosEventos;
use App\Support\CodigoQr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Verificación pública con QR y envío del certificado por correo. */
class VerificacionYCorreoCertificadosTest extends TestCase
{
    use RefreshDatabase;

    private function certificado(string $estado = 'activo'): Certificate
    {
        $emisor = User::factory()->create();
        $titular = User::factory()->create(['name' => 'Ana Titular', 'email' => 'ana@umariana.edu.co']);

        return Certificate::create([
            'codigo' => Certificate::generarCodigo(), 'titulo' => 'Ponencia: Proyecto X', 'tipo' => 'ponencia',
            'fecha_emision' => now(), 'estado' => $estado, 'user_id' => $titular->id, 'emitido_por' => $emisor->id,
        ]);
    }

    public function test_cualquiera_puede_verificar_un_certificado_sin_iniciar_sesion(): void
    {
        $certificado = $this->certificado();

        $this->get(route('certificados.verificar', $certificado->codigo))->assertOk()->assertInertia(fn ($page) => $page
            ->component('Certificados/Verificar')
            ->where('resultado.valido', true)
            ->where('resultado.titular', 'Ana Titular')
            ->missing('resultado.email')
        );

        // Código en minúsculas o con espacios: también lo encuentra.
        $this->get(route('certificados.verificar.form', ['codigo' => strtolower($certificado->codigo)]))
            ->assertRedirect(route('certificados.verificar', $certificado->codigo));
    }

    public function test_un_certificado_revocado_o_inexistente_no_pasa_por_valido(): void
    {
        $revocado = $this->certificado('revocado');

        $this->get(route('certificados.verificar', $revocado->codigo))->assertInertia(fn ($page) => $page->where('resultado.valido', false));
        $this->get(route('certificados.verificar', 'CERT-NOEXISTE123'))->assertInertia(fn ($page) => $page->where('resultado.encontrado', false));
    }

    public function test_el_qr_se_genera_y_el_pdf_lo_incluye(): void
    {
        $this->assertStringStartsWith('data:image/png;base64,', CodigoQr::pngDataUri('https://ejemplo.test/verificar/CERT-1'));

        $certificado = $this->certificado();
        $html = view('certificados.pdf', [
            'certificado' => $certificado->load('usuario'),
            'qr' => 'data:image/png;base64,QR', 'urlVerificacion' => route('certificados.verificar', $certificado->codigo),
        ])->render();
        $this->assertStringContainsString('data:image/png;base64,QR', $html);
        $this->assertStringContainsString($certificado->codigo, $html);
        $this->assertStringContainsString('Escanee el QR', $html);
    }

    public function test_al_emitir_automaticamente_se_envia_el_certificado_por_correo(): void
    {
        Mail::fake();
        $coordinador = User::factory()->create();
        $coordinador->assignRole(Role::findOrCreate('Coordinador'));
        $estudiante = User::factory()->create();
        $evento = Evento::create([
            'titulo' => 'Encuentro', 'descripcion' => 'x', 'fecha_inicio' => now()->subDays(3), 'fecha_fin' => now()->subDay(),
            'estado' => 'activo', 'creado_por' => $coordinador->id,
        ]);
        $evento->participantes()->create([
            'user_id' => $estudiante->id, 'titulo_proyecto' => 'P', 'descripcion_proyecto' => 'x',
            'estado' => 'aprobado', 'estado_evaluacion' => 'evaluado', 'nota_final' => 80,
        ]);

        app(EmisionCertificadosEventos::class)->emitirPendientes();

        Mail::assertQueued(CertificadoEmitidoMail::class, function (CertificadoEmitidoMail $correo) use ($estudiante) {
            $adjuntos = $correo->attachments();

            return $correo->hasTo($estudiante->email) && count($adjuntos) === 1;
        });
    }
}
