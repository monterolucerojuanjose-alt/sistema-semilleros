<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

/**
 * Roles que el sistema ofrece en pantalla. El rol Docente/Tutor se puede
 * apagar (config/semilleros.php, DOCENTES_ACTIVOS): sigue existiendo en la
 * base de datos, pero no se muestra ni se puede asignar.
 */
class RolesDisponibles
{
    public const DOCENTE = 'Docente/Tutor';

    public const TODOS = ['Administrador', 'Coordinador', self::DOCENTE, 'Estudiante', 'Jurado'];

    public static function docentesActivos(): bool
    {
        return (bool) config('semilleros.docentes_activos', false);
    }

    /** Nombres de los roles en uso, en el orden de siempre. */
    public static function nombres(): array
    {
        return array_values(array_filter(self::TODOS, fn ($rol) => $rol !== self::DOCENTE || self::docentesActivos()));
    }

    /** Modelos de los roles en uso (para las pantallas que los listan). */
    public static function modelos(): Collection
    {
        return Role::whereIn('name', self::nombres())->get()
            ->sortBy(fn (Role $rol) => array_search($rol->name, self::TODOS, true))->values();
    }

    /** Quita el rol docente de una lista si está apagado. */
    public static function filtrar(array $roles): array
    {
        return array_values(array_filter($roles, fn ($rol) => $rol !== self::DOCENTE || self::docentesActivos()));
    }
}
