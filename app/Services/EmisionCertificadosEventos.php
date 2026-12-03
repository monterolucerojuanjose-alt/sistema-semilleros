<?php

namespace App\Services;

use App\Mail\CertificadoEmitidoMail;
use App\Models\Certificate;
use Illuminate\Support\Facades\Mail;
use App\Models\Evento;
use App\Models\EventoParticipante;
use App\Models\Notificacion;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Emisión AUTOMÁTICA de certificados de los eventos académicos.
 *
 * Al terminar un evento, cada propuesta admitida y completamente evaluada
 * genera un certificado de ponencia por integrante con cuenta. El cálculo de
 * la nota mínima corresponde a los resultados académicos de la propuesta.
 *
 * Cada emisión comprueba si existe un certificado con el mismo titular,
 * evento y propuesta de origen antes de crearlo. La propuesta se identifica
 * en metadata.evento_participante_id.
 *
 * Lo disparan:
 *   - el programador de tareas, cada 5 minutos (routes/console.php);
 *   - la pantalla de certificados, al abrirse, por si el programador no está
 *     corriendo (CertificateController::index).
 *   - a mano: php artisan certificados:emitir-eventos
 *
 * PdfCertificado renderiza el PDF al descargarlo y al adjuntarlo al correo.
 * El recorrido completo está documentado en docs/MAPA_TECNICO.md.
 */
class EmisionCertificadosEventos
{
    /** Emite lo pendiente de todos los eventos terminados. Devuelve cuántos emitió. */
    public function emitirPendientes(): int
    {
        return Evento::query()
            ->where(fn (Builder $q) => $this->terminados($q))
            ->whereHas('participantes', fn (Builder $p) => $this->certificables($p))
            ->get()
            ->sum(fn (Evento $evento) => $this->emitirParaEvento($evento));
    }

    /** Emite los certificados de un evento ya terminado. */
    public function emitirParaEvento(Evento $evento): int
    {
        if (! $this->haTerminado($evento)) {
            return 0;
        }

        $emisor = $evento->creado_por
            ?? User::role('Administrador')->orderBy('id')->value('id');
        if (! $emisor) {
            return 0;
        }

        $emitidos = 0;

        $evento->participantes()
            ->where(fn (Builder $p) => $this->certificables($p))
            ->get()
            ->each(function (EventoParticipante $propuesta) use ($evento, $emisor, &$emitidos) {
                foreach ($this->integrantes($propuesta) as $usuario) {
                    $emitidos += $this->emitir($evento, $propuesta, $usuario, $emisor) ? 1 : 0;
                }
            });

        return $emitidos;
    }

    /** Propuestas que dan derecho a certificado: aceptadas y ya calificadas. */
    private function certificables(Builder $propuestas): Builder
    {
        return $propuestas->where('estado', 'aprobado')->where('estado_evaluacion', 'evaluado');
    }

    /**
     * Un evento termina en su fecha de fin; si no tiene, al acabar el día en
     * que empezó.
     */
    private function terminados(Builder $eventos): Builder
    {
        return $eventos
            ->where(fn (Builder $q) => $q->whereNotNull('fecha_fin')->where('fecha_fin', '<=', now()))
            ->orWhere(fn (Builder $q) => $q->whereNull('fecha_fin')->where('fecha_inicio', '<', now()->startOfDay()));
    }

    private function haTerminado(Evento $evento): bool
    {
        return $evento->fecha_fin
            ? $evento->fecha_fin->lte(now())
            : ($evento->fecha_inicio && $evento->fecha_inicio->lt(now()->startOfDay()));
    }

    /**
     * Autor de la propuesta y demás integrantes del equipo (se guardan por
     * correo en «participantes»), sin repetir.
     *
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function integrantes(EventoParticipante $propuesta)
    {
        $correos = collect($propuesta->participantes ?? [])->pluck('email')->filter()->all();

        return User::query()
            ->where('id', $propuesta->user_id)
            ->when($correos, fn ($q) => $q->orWhereIn('email', $correos))
            ->get()
            ->unique('id');
    }

    private function emitir(Evento $evento, EventoParticipante $propuesta, User $usuario, int $emisor): bool
    {
        return DB::transaction(function () use ($evento, $propuesta, $usuario, $emisor) {
            $yaExiste = Certificate::query()
                ->where('user_id', $usuario->id)
                ->where('evento_id', $evento->id)
                ->where('metadata->evento_participante_id', $propuesta->id)
                ->lockForUpdate()
                ->exists();

            if ($yaExiste) {
                return false;
            }

            $certificado = Certificate::create([
                'codigo' => Certificate::generarCodigo(),
                'titulo' => 'Ponencia: ' . $propuesta->titulo_proyecto,
                'descripcion' => 'Proyecto «' . $propuesta->titulo_proyecto . '»'
                    . ($propuesta->modalidad ? ', modalidad ' . $propuesta->modalidad : '')
                    . ($propuesta->area_participacion ? ', área de ' . $propuesta->area_participacion : '')
                    . '.',
                'tipo' => 'ponencia',
                'fecha_emision' => now()->toDateString(),
                'estado' => 'activo',
                'user_id' => $usuario->id,
                'evento_id' => $evento->id,
                'emitido_por' => $emisor,
                'metadata' => [
                    'origen' => 'automatico',
                    'evento_participante_id' => $propuesta->id,
                    'modalidad' => $propuesta->modalidad,
                ],
            ]);

            // Correo con el PDF adjunto (va por la cola, no demora la pantalla).
            // afterCommit: se encola solo si la transacción se confirma.
            Mail::to($usuario->email)->queue((new CertificadoEmitidoMail($certificado))->afterCommit());

            // La alerta «Tu certificado está listo» la crea AlertasObserver.

            return true;
        });
    }
}
