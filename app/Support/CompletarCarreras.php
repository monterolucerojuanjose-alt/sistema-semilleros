<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Asigna facultad y carrera a los usuarios que no las tienen (todos los
 * usuarios deben tenerlas). Lo usan la migración de corrección y el seeder
 * de demostración. La carrera puede cambiarse luego en Usuarios → Editar.
 */
class CompletarCarreras
{
    /** Carrera por defecto de cada facultad (la primera de su lista, salvo estas). */
    private const POR_DEFECTO = ['Ingeniería' => 'Ingeniería de Sistemas'];

    public static function carreraPorDefecto(string $facultad): string
    {
        return self::POR_DEFECTO[$facultad] ?? CatalogoAcademico::FACULTADES[$facultad][0];
    }

    /** @return int usuarios actualizados */
    public static function ejecutar(): int
    {
        $actualizados = 0;

        DB::table('users')
            ->where(fn ($q) => $q->whereNull('programa')->orWhere('programa', '')
                ->orWhereNull('facultad')->orWhere('facultad', ''))
            ->orderBy('id')
            ->get(['id', 'facultad'])
            ->each(function ($usuario) use (&$actualizados) {
                $facultad = array_key_exists((string) $usuario->facultad, CatalogoAcademico::FACULTADES) ? $usuario->facultad : 'Ingeniería';
                $actualizados += DB::table('users')->where('id', $usuario->id)
                    ->update(['facultad' => $facultad, 'programa' => self::carreraPorDefecto($facultad)]);
            });

        return $actualizados;
    }
}
