<?php

namespace App\Services;

use App\Models\Evento;
use App\Models\EventoParticipante;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Cierra la admisión pendiente al llegar la fecha de inicio del evento.
 *
 * El programador revisa todos los eventos. Las pantallas y las acciones de
 * revisión pueden aplicar la regla sobre un grupo más pequeño de propuestas.
 * La actualización conserva el motivo del vencimiento y dispara el aviso
 * del observador para el equipo que presentó la propuesta.
 */
class VencimientoPropuestas
{
    public function rechazarPendientes(?Builder $propuestas = null): int
    {
        $total = 0;

        ($propuestas ?? EventoParticipante::query())
            ->pendientes()
            ->whereHas('evento', fn (Builder $eventos) => $eventos
                ->where('estado', '!=', 'inactivo')
                ->where('fecha_inicio', '<=', now()))
            ->select('id', 'evento_id')
            ->eachById(function (EventoParticipante $candidata) use (&$total) {
                $rechazada = DB::transaction(function () use ($candidata) {
                    $evento = Evento::lockForUpdate()->find($candidata->evento_id);
                    $propuesta = EventoParticipante::lockForUpdate()->find($candidata->id);

                    return $evento && $propuesta && $this->rechazarSiVencio($propuesta, $evento);
                }, 3);

                $total += (int) $rechazada;
            });

        return $total;
    }

    /**
     * Los llamadores bloquean primero el evento y luego la propuesta dentro
     * de una transacción, como al aprobar o cancelar una inscripción.
     */
    public function rechazarSiVencio(EventoParticipante $propuesta, Evento $evento): bool
    {
        if ($propuesta->estado !== 'pendiente' || $evento->estado === 'inactivo' || $evento->fecha_inicio > now()) {
            return false;
        }

        return $propuesta->update([
            'estado' => 'rechazado',
            'motivo_rechazo' => EventoParticipante::MOTIVO_VENCIMIENTO,
            'fecha_revision' => now(),
            'revisado_por' => null,
        ]);
    }
}
