<?php

namespace App\Policies;

use App\Models\Semillero;
use App\Models\User;

/**
 * ============================================================================
 * POLÍTICA DE ACCESO A LOS SEMILLEROS
 * ============================================================================
 *
 * Reúne en un solo sitio la respuesta a «¿puede este usuario hacer esto con
 * este semillero?». Los controladores consultan esta clase en lugar de
 * repetir las comprobaciones, de modo que si cambia una regla se cambia aquí
 * y queda aplicada en todo el sistema.
 *
 * Criterio general (corrección 2 de los jurados: semilleros por facultad):
 *   - Administrador: todo, en todas las facultades.
 *   - Coordinador: crea, edita y gestiona integrantes de los semilleros
 *     de su programa.
 *   - Docente/Tutor: ve y edita los semilleros que tiene a cargo.
 *   - Estudiante: ve los semilleros donde tiene una membresía aprobada.
 *   - Jurado: ve todos (evalúa proyectos de cualquier facultad).
 *
 * Laravel llama a estos métodos por su nombre, así que no deben renombrarse
 * aunque estén en inglés: «view», «create», «update» y «delete» son los
 * nombres que el framework espera encontrar.
 */
class SemilleroPolicy
{
    /**
     * ¿El usuario ve semilleros de todas las facultades?
     */
    public static function veTodasLasFacultades(User $user): bool
    {
        // Solo el administrador ve los semilleros de todas las facultades.
        return $user->hasRole('Administrador');
    }

    public static function soloSemillerosInscritos(User $user): bool
    {
        return $user->hasRole('Estudiante')
            && ! $user->hasRole(['Administrador', 'Coordinador', 'Docente/Tutor', 'Jurado']);
    }

    public static function soloSemillerosACargo(User $user): bool
    {
        return $user->hasRole('Docente/Tutor')
            && ! $user->hasRole(['Administrador', 'Coordinador', 'Jurado']);
    }

    /**
     * Programa al que queda limitado un coordinador: maneja solo los
     * semilleros (y proyectos) de SU programa, no de toda la facultad.
     * null = no se limita por programa (administrador u otros roles).
     */
    public static function programaDelCoordinador(User $user): ?string
    {
        return $user->hasRole('Coordinador') && ! $user->hasRole('Administrador') && filled($user->programa)
            ? $user->programa
            : null;
    }

    /**
     * ¿El semillero es de la misma facultad que el usuario? Para el
     * coordinador, además, del mismo programa.
     */
    private function mismaFacultad(User $user, Semillero $semillero): bool
    {
        if ($user->facultad === null || $user->facultad !== $semillero->facultad) {
            return false;
        }
        $programa = self::programaDelCoordinador($user);

        return $programa === null || $programa === $semillero->programa;
    }

    /**
     * ¿Es coordinador de la facultad de este semillero?
     */
    private function coordinaEsteSemillero(User $user, Semillero $semillero): bool
    {
        return $user->hasRole('Coordinador') && $this->mismaFacultad($user, $semillero);
    }

    public function viewAny(User $user): bool
    {
        // El listado se abre para todos; el controlador filtra por facultad
        // con Semillero::scopeVisiblesPara().
        return true;
    }

    /**
     * ¿Puede ver el detalle de un semillero concreto?
     */
    public function view(User $user, Semillero $semillero): bool
    {
        if (self::soloSemillerosInscritos($user)) {
            return $user->semillerosAprobados()->whereKey($semillero->getKey())->exists();
        }
        if (self::soloSemillerosACargo($user)) {
            return $semillero->tutor_id === $user->getKey();
        }

        if (self::veTodasLasFacultades($user) || $this->mismaFacultad($user, $semillero)) {
            return true;
        }

        // Excepción: quien ya es tutor o integrante lo sigue viendo aunque
        // sea de otra facultad (datos anteriores a esta corrección).
        return $user->id === $semillero->tutor_id
            || $semillero->usuarios()->where('users.id', $user->id)->exists();
    }

    /**
     * ¿Puede crear un semillero nuevo?
     *
     * El coordinador solo puede si tiene facultad: el semillero se crea en ella.
     */
    public function create(User $user): bool
    {
        return $user->hasRole('Administrador')
            || ($user->hasRole('Coordinador') && $user->facultad !== null);
    }

    /**
     * ¿Puede modificar este semillero?
     */
    public function update(User $user, Semillero $semillero): bool
    {
        // El tutor conserva la autonomía sobre su propio semillero.
        return $user->hasRole('Administrador')
            || $this->coordinaEsteSemillero($user, $semillero)
            || $user->id === $semillero->tutor_id;
    }

    /**
     * ¿Puede eliminar este semillero?
     */
    public function delete(User $user, Semillero $semillero): bool
    {
        return $user->hasRole('Administrador');
    }

    /**
     * ¿Puede aprobar o rechazar solicitudes de ingreso al semillero?
     */
    public function approveJoin(User $user, Semillero $semillero): bool
    {
        return $this->gestionarMiembros($user, $semillero);
    }

    /**
     * ¿Puede inscribir o retirar estudiantes directamente? (corrección 2)
     *
     * Lo hace el coordinador de la facultad (o el administrador), sin que el
     * estudiante tenga que enviar una solicitud.
     */
    public function gestionarMiembros(User $user, Semillero $semillero): bool
    {
        return $user->hasRole('Administrador') || $this->coordinaEsteSemillero($user, $semillero);
    }

    public function gestionarEquipos(User $user, Semillero $semillero): bool
    {
        return $this->coordinaEsteSemillero($user, $semillero);
    }

    public function restore(User $user, Semillero $semillero): bool
    {
        // El sistema no usa borrado lógico: no hay nada que restaurar.
        return false;
    }

    public function forceDelete(User $user, Semillero $semillero): bool
    {
        // Nadie borra de forma irreversible desde la aplicación.
        return false;
    }
}
