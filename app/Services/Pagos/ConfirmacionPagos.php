<?php

namespace App\Services\Pagos;

use App\Mail\PagoConfirmadoMail;
use App\Models\Evento;
use App\Models\EventoParticipante;
use App\Models\Notificacion;
use App\Models\Pago;
use App\Models\User;
use App\Services\Alertas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Confirmación AUTOMÁTICA de pagos de inscripción.
 *
 * Flujo (webhook de la pasarela, servidor a servidor):
 *   1. Se valida la firma criptográfica del aviso (Wompi::firmaValida).
 *   2. Se busca la orden por su referencia y se bloquea (lockForUpdate).
 *   3. Se comprueba que monto y moneda coincidan con la orden.
 *   4. Dentro de UNA transacción (DB::transaction):
 *        - la orden pasa a «aprobado» con fecha y datos de la transacción;
 *        - se verifica que el evento aún tenga cupo;
 *        - la inscripción queda confirmada (estado_pago = pagado), o
 *          «pagado_sin_cupo» si el evento se llenó (hay que reembolsar).
 *   5. Fuera de la transacción, ya confirmada: notificación y correo al
 *      estudiante y aviso al coordinador.
 *
 * Es idempotente: si la pasarela repite el aviso (lo hace si no recibe 200),
 * un pago ya aprobado no se vuelve a procesar.
 */
class ConfirmacionPagos
{
    public function __construct(private Wompi $wompi)
    {
    }

    /** @return array{0: int, 1: string} código HTTP y mensaje para la pasarela */
    public function procesarEventoWompi(array $evento): array
    {
        if (! $this->wompi->firmaValida($evento)) {
            Log::warning('Webhook de pago con firma inválida', ['referencia' => data_get($evento, 'data.transaction.reference')]);

            return [401, 'Firma inválida'];
        }

        if (data_get($evento, 'event') !== 'transaction.updated') {
            return [200, 'Evento ignorado'];
        }

        $tx = (array) data_get($evento, 'data.transaction', []);
        $referencia = $tx['reference'] ?? null;
        if (! $referencia) {
            return [200, 'Sin referencia'];
        }

        $datos = array_intersect_key($tx, array_flip([
            'id', 'status', 'amount_in_cents', 'currency', 'payment_method_type', 'reference', 'created_at', 'finalized_at',
        ]));

        [$resultado, $pago] = DB::transaction(function () use ($tx, $referencia, $datos) {
            $pago = Pago::where('referencia', $referencia)->lockForUpdate()->first();

            if (! $pago) {
                return ['sin_orden', null];
            }
            if ($pago->estado === 'aprobado') {
                return ['ya_procesado', $pago];
            }

            // El monto y la moneda deben ser EXACTAMENTE los de la orden.
            if ((int) ($tx['amount_in_cents'] ?? -1) !== $pago->montoEnCentavos()
                || strtoupper((string) ($tx['currency'] ?? '')) !== $pago->moneda) {
                $pago->update(['estado' => 'error', 'datos_pasarela' => $datos + ['motivo' => 'El monto o la moneda no coinciden con la orden']]);

                return ['inconsistente', $pago];
            }

            $estado = match ($tx['status'] ?? '') {
                'APPROVED' => 'aprobado',
                'DECLINED', 'ERROR' => 'rechazado',
                'VOIDED' => 'anulado',
                default => 'pendiente',
            };

            if ($estado !== 'aprobado') {
                $pago->update(['estado' => $estado, 'transaccion_id' => $tx['id'] ?? null, 'datos_pasarela' => $datos]);

                return [$estado, $pago];
            }

            return [$this->aprobar($pago, $tx['id'] ?? null, $tx['payment_method_type'] ?? null, $datos), $pago];
        });

        if ($pago) {
            $this->efectos($pago->fresh(['participante.evento', 'participante.usuario']), $resultado);
        } else {
            Log::warning('Webhook de pago sin orden en el sistema', ['referencia' => $referencia]);
        }

        return [200, $resultado];
    }

    /**
     * Confirmación manual del coordinador (cuando no hay pasarela configurada
     * o el estudiante pagó por otro medio). Pasa por las mismas reglas.
     */
    public function confirmarManual(Pago $pago, User $coordinador): string
    {
        $resultado = DB::transaction(function () use ($pago, $coordinador) {
            $pago = Pago::lockForUpdate()->findOrFail($pago->id);
            EventoParticipante::paraGestion($coordinador)->lockForUpdate()->findOrFail($pago->evento_participante_id);
            if ($pago->estado === 'aprobado') {
                return 'ya_procesado';
            }

            return $this->aprobar($pago, null, 'MANUAL', ['confirmado_manualmente_por' => $coordinador->name], $coordinador->id);
        });

        $this->efectos($pago->fresh(['participante.evento', 'participante.usuario']), $resultado, $coordinador);

        return $resultado;
    }

    /** Marca la orden como pagada y confirma la inscripción si hay cupo. */
    private function aprobar(Pago $pago, ?string $transaccionId, ?string $metodo, array $datos, ?int $confirmadoPor = null): string
    {
        $participante = EventoParticipante::lockForUpdate()->findOrFail($pago->evento_participante_id);
        // Bloquear el evento serializa los pagos simultáneos del mismo evento:
        // dos personas no pueden quedarse a la vez con el último cupo.
        $evento = Evento::lockForUpdate()->findOrFail($participante->evento_id);

        $pago->update([
            'estado' => 'aprobado',
            'transaccion_id' => $transaccionId,
            'metodo_pago' => $metodo,
            'datos_pasarela' => $datos,
            'pagado_en' => now(),
            'confirmado_por' => $confirmadoPor,
        ]);

        $confirmados = $evento->participantes()
            ->where('estado_pago', 'pagado')
            ->whereKeyNot($participante->id)
            ->count();
        $hayCupo = ! $evento->cupo_maximo || $confirmados < $evento->cupo_maximo;

        $participante->update(['estado_pago' => $hayCupo ? 'pagado' : 'pagado_sin_cupo']);

        return $participante->estado_pago;
    }

    /** Efectos posteriores, solo después de confirmar la transacción. */
    private function efectos(Pago $pago, string $resultado, ?User $actor = null): void
    {
        $participante = $pago->participante;
        $evento = $participante?->evento;
        $estudiante = $participante?->usuario;
        if (! $participante || ! $evento) {
            return;
        }

        $monto = '$' . number_format((float) $pago->monto, 0, ',', '.') . ' ' . $pago->moneda;
        $coordinadores = Alertas::coordinadoresDePropuesta($participante);
        $urlPropuesta = Alertas::ruta('propuestas.ver', $participante->id);
        $datos = ['pago_id' => $pago->id, 'evento_participante_id' => $participante->id];

        match ($resultado) {
            'pagado' => (function () use ($pago, $estudiante, $evento, $coordinadores, $monto, $urlPropuesta, $datos) {
                Notificacion::crear($estudiante->id, 'Pago confirmado', "Recibimos tu pago de {$monto} para «{$evento->titulo}». Tu inscripción quedó confirmada.", 'exito', ['pago_id' => $pago->id, 'url' => route('mis-inscripciones', [], false)]);
                Mail::to($estudiante->email)->queue(new PagoConfirmadoMail($pago));
                Alertas::enviar($coordinadores, 'Pago recibido', "{$estudiante->name} pagó {$monto} en «{$evento->titulo}» (ref. {$pago->referencia}).", 'info', $urlPropuesta, $datos);
            })(),
            'pagado_sin_cupo' => (function () use ($pago, $estudiante, $evento, $coordinadores, $monto, $urlPropuesta, $datos) {
                Notificacion::crear($estudiante->id, 'Pago recibido sin cupo', "Recibimos tu pago de {$monto}, pero «{$evento->titulo}» ya no tenía cupo. La coordinación gestionará tu reembolso.", 'alerta', ['pago_id' => $pago->id, 'url' => route('mis-inscripciones', [], false)]);
                Alertas::enviar($coordinadores, 'Reembolso pendiente', "{$estudiante->name} pagó {$monto} pero «{$evento->titulo}» estaba lleno. Ref. {$pago->referencia}.", 'alerta', $urlPropuesta, $datos);
            })(),
            'rechazado', 'anulado' => Notificacion::crear($estudiante->id, 'Pago no aprobado', "Tu pago para «{$evento->titulo}» fue {$resultado}. Puedes intentarlo de nuevo desde Mis inscripciones.", 'alerta', ['pago_id' => $pago->id, 'url' => route('mis-inscripciones', [], false)]),
            'inconsistente' => Alertas::enviar($coordinadores, 'Pago con inconsistencias', "El pago con referencia {$pago->referencia} no coincide con la orden. Revísalo en la pasarela.", 'alerta', $urlPropuesta, $datos),
            default => null,
        };

    }
}
