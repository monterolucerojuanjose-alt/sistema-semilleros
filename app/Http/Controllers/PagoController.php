<?php

namespace App\Http\Controllers;

use App\Models\Pago;
use App\Services\Pagos\ConfirmacionPagos;
use App\Services\Pagos\PasarelaDePruebas;
use App\Services\Pagos\Wompi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pagos de inscripción a eventos.
 *
 *  - pagar():            el estudiante va a la pasarela con su orden firmada.
 *  - webhookWompi():     la pasarela avisa el resultado (servidor a servidor).
 *  - confirmarManual():  respaldo del coordinador si no hay pasarela.
 *  - pasarelaPruebas():  checkout de PRUEBAS (PAGOS_DEMO=true), sin dinero real.
 */
class PagoController extends Controller
{
    public function __construct(private Wompi $wompi, private ConfirmacionPagos $confirmacion, private PasarelaDePruebas $pruebas)
    {
    }

    /** Lleva al estudiante a pagar SU orden. */
    public function pagar(Request $request, Pago $pago): RedirectResponse
    {
        $pago->loadMissing('participante.evento');
        abort_unless($pago->participante?->user_id === $request->user()->id, 403, 'Esta orden de pago no es tuya.');

        if ($pago->estado === 'aprobado') {
            return redirect()->route('mis-inscripciones')->with('success', 'Este pago ya fue confirmado.');
        }

        // Un intento rechazado/anulado no se reutiliza: la pasarela exige una
        // referencia nueva por intento, así que se crea otra orden igual.
        if (in_array($pago->estado, ['rechazado', 'anulado', 'error'], true)) {
            $pago = Pago::create([
                'evento_participante_id' => $pago->evento_participante_id,
                'referencia' => Pago::nuevaReferencia($pago->evento_participante_id),
                'monto' => $pago->monto,
                'moneda' => $pago->moneda,
            ])->load('participante.evento');
        }

        if ($this->wompi->configurada()) {
            // Checkout de Wompi con la referencia y el monto firmados: el
            // estudiante no puede cambiarlos. Al terminar vuelve a «Mis inscripciones».
            return redirect()->away($this->wompi->urlCheckout($pago, route('mis-inscripciones')));
        }

        if ($this->pruebas->activa()) {
            return redirect()->route('pagos.pasarela-pruebas', $pago);
        }

        // Sin pasarela configurada: el enlace manual que puso el coordinador.
        $enlace = $pago->participante->evento?->opcionParaModalidad($pago->participante->modalidad)['enlace_pago'] ?? null;

        return $enlace
            ? redirect()->away($enlace)
            : redirect()->route('mis-inscripciones')->with('error', 'Consulta al coordinador cómo realizar el pago.');
    }

    /** Checkout de la pasarela de PRUEBAS (o el comprobante, si ya se pagó). */
    public function pasarelaPruebas(Request $request, Pago $pago): Response
    {
        $this->autorizarPasarelaPruebas($request, $pago);
        $pago->loadMissing('participante.evento', 'participante.usuario');

        return Inertia::render('Pagos/PasarelaPruebas', [
            'pago' => [
                'id' => $pago->id,
                'referencia' => $pago->referencia,
                'monto' => (float) $pago->monto,
                'moneda' => $pago->moneda,
                'estado' => $pago->estado,
                'metodo_pago' => $pago->metodo_pago,
                'transaccion_id' => $pago->transaccion_id,
                'pagado_en' => $pago->pagado_en?->toIso8601String(),
            ],
            'evento' => $pago->participante->evento?->titulo,
            'modalidad' => $pago->participante->modalidad,
            'proyecto' => $pago->participante->titulo_proyecto,
            'pagador' => ['nombre' => $pago->participante->usuario?->name, 'email' => $pago->participante->usuario?->email],
            'estadoInscripcion' => $pago->participante->estado_pago,
        ]);
    }

    /** «Pagar» en la pasarela de pruebas: genera el aviso firmado y lo procesa. */
    public function procesarPasarelaPruebas(Request $request, Pago $pago): RedirectResponse
    {
        $this->autorizarPasarelaPruebas($request, $pago);

        if ($pago->estado !== 'pendiente') {
            return redirect()->route('pagos.pasarela-pruebas', $pago);
        }

        $datos = $request->validate([
            'metodo' => ['required', 'in:CARD,NEQUI,PSE'],
            'dato' => ['required_unless:metodo,PSE', 'nullable', 'string', 'max:30'],
        ]);

        // Solo medios de PRUEBA: una tarjeta real nunca se procesa ni se guarda.
        $estado = $this->pruebas->resultadoPara($datos['metodo'], $datos['dato'] ?? null);
        if ($estado === null) {
            return back()->withErrors(['dato' => $datos['metodo'] === 'NEQUI'
                ? 'Usa un celular de prueba: 399 111 1111 (aprobado) o 399 222 2222 (rechazado).'
                : 'Usa una tarjeta de prueba: 4242 4242 4242 4242 (aprobada) o 4111 1111 1111 1111 (rechazada).']);
        }

        $respuesta = $this->pruebas->notificar($pago, $estado, $datos['metodo']);

        return redirect()->route('pagos.pasarela-pruebas', $pago)->with(
            $respuesta['resultado'] === 'pagado' ? 'success' : 'error',
            match ($respuesta['resultado']) {
                'pagado' => 'Pago aprobado. Tu inscripción quedó confirmada automáticamente.',
                'pagado_sin_cupo' => 'El pago fue aprobado, pero el evento ya no tiene cupo: el coordinador gestionará el reembolso.',
                'rechazado' => 'La entidad rechazó el pago. Puedes intentarlo de nuevo.',
                default => 'No se pudo confirmar el pago (' . $respuesta['resultado'] . ').',
            }
        );
    }

    private function autorizarPasarelaPruebas(Request $request, Pago $pago): void
    {
        abort_unless($this->pruebas->activa(), 404);
        $pago->loadMissing('participante');
        abort_unless($pago->participante?->user_id === $request->user()->id, 403, 'Esta orden de pago no es tuya.');
    }

    /**
     * Webhook de Wompi: POST /webhooks/pagos/wompi (sin sesión ni token CSRF;
     * la seguridad la da la firma del evento, que se valida antes de todo).
     */
    public function webhookWompi(Request $request): JsonResponse
    {
        [$codigo, $mensaje] = $this->confirmacion->procesarEventoWompi($request->json()->all());

        return response()->json(['resultado' => $mensaje], $codigo);
    }

    /** El coordinador confirma un pago recibido por otro medio. */
    public function confirmarManual(Request $request, Pago $pago): RedirectResponse
    {
        $resultado = $this->confirmacion->confirmarManual($pago, $request->user());

        return back()->with($resultado === 'pagado_sin_cupo' ? 'error' : 'success', match ($resultado) {
            'pagado' => 'Pago confirmado. La inscripción quedó confirmada.',
            'pagado_sin_cupo' => 'Pago registrado, pero el evento ya no tiene cupo: gestiona el reembolso.',
            default => 'Este pago ya estaba confirmado.',
        });
    }
}
