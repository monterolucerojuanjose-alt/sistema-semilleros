<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Orden de pago de una inscripción a evento (modalidad paga).
 *
 * La crea el sistema cuando el estudiante postula en una modalidad con costo;
 * la confirma la pasarela por webhook (App\Services\Pagos\ConfirmacionPagos)
 * o, si no hay pasarela configurada, el coordinador a mano.
 *
 * @property string $referencia  Única; es lo que la pasarela devuelve en el webhook.
 * @property string $estado      pendiente, aprobado, rechazado, anulado, error.
 */
class Pago extends Model
{
    public const ESTADOS = [
        'pendiente' => 'Pendiente',
        'aprobado' => 'Aprobado',
        'rechazado' => 'Rechazado',
        'anulado' => 'Anulado',
        'error' => 'Con inconsistencias',
    ];

    protected $fillable = [
        'evento_participante_id', 'referencia', 'monto', 'moneda', 'estado', 'pasarela',
        'transaccion_id', 'metodo_pago', 'datos_pasarela', 'pagado_en', 'confirmado_por',
    ];

    protected $casts = [
        'monto' => 'decimal:2',
        'datos_pasarela' => 'array',
        'pagado_en' => 'datetime',
    ];

    public function participante(): BelongsTo
    {
        return $this->belongsTo(EventoParticipante::class, 'evento_participante_id');
    }

    /** Monto en centavos, como lo manejan las pasarelas. */
    public function montoEnCentavos(): int
    {
        return (int) round(((float) $this->monto) * 100);
    }

    /** Referencia única y difícil de adivinar: SEM-<propuesta>-<aleatorio>. */
    public static function nuevaReferencia(int $participanteId): string
    {
        do {
            $referencia = 'SEM-' . $participanteId . '-' . Str::upper(Str::random(10));
        } while (self::where('referencia', $referencia)->exists());

        return $referencia;
    }
}
