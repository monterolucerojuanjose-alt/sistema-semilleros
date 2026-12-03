<?php

namespace App\Services;

use App\Models\EventoParticipante;
use App\Models\Notificacion;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Alertas (notificaciones) del sistema con una lógica única:
 *
 *  - Cada alerta llega SOLO a quien debe actuar o enterarse (el tutor del
     *    semillero, el equipo de la propuesta, los coordinadores de la carrera…),
 *    no a todo un rol.
 *  - Nunca se avisa a quien hizo la acción (no tiene sentido avisarte lo que
 *    tú mismo acabas de hacer).
 *  - Cada alerta lleva el enlace a la pantalla donde se atiende: al pulsarla
 *    se abre esa pantalla y queda marcada como leída.
 *  - El tipo dice qué tan urgente es: exito (buena noticia), info (para
 *    enterarse), alerta (requiere acción o atención), error (algo salió mal).
 */
class Alertas
{
    /**
     * @param  int|iterable<int>  $destinatarios
     * @param  string|null  $url  Ruta relativa de la pantalla que se abre al pulsarla.
     */
    public static function enviar($destinatarios, string $titulo, string $mensaje, string $tipo = 'info', ?string $url = null, array $datos = [], bool $automatico = false): void
    {
        $actor = $automatico ? null : Auth::id();
        $ids = collect(is_iterable($destinatarios) ? $destinatarios : [$destinatarios])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->reject(fn ($id) => $id === $actor)
            ->values();

        if ($ids->isEmpty()) {
            return;
        }

        $datos = array_filter($datos + ['url' => $url], fn ($v) => $v !== null);
        Notificacion::crearParaUsuarios($ids, $titulo, $mensaje, $tipo, $datos ?: null, $actor);
    }

    /** Ruta relativa (sin dominio) para guardar en la alerta. */
    public static function ruta(string $nombre, $parametros = []): string
    {
        return route($nombre, $parametros, false);
    }

    /** Autor de la propuesta y demás integrantes del equipo (registrados). */
    public static function equipo(EventoParticipante $propuesta): Collection
    {
        $correos = collect($propuesta->participantes ?? [])->pluck('email')->filter()->map(fn ($c) => mb_strtolower($c));

        return User::query()
            ->where('id', $propuesta->user_id)
            ->when($correos->isNotEmpty(), fn ($q) => $q->orWhereIn('email', $correos))
            ->pluck('id');
    }

    /**
     * Los administradores atienden las propuestas sin coordinación asignada.
     */
    public static function coordinadoresDePropuesta(EventoParticipante $propuesta): Collection
    {
        $programa = $propuesta->sectorAcademico()['programa'];
        $coordinadores = filled($programa)
            ? User::whereHas('roles', fn ($q) => $q->where('name', 'Coordinador'))
                ->where('programa', $programa)->where('estado', 'activo')->pluck('id')
            : collect();

        return $coordinadores->isNotEmpty() ? $coordinadores : User::whereHas('roles', fn ($q) => $q->where('name', 'Administrador'))
            ->where('estado', 'activo')->pluck('id');
    }
}
