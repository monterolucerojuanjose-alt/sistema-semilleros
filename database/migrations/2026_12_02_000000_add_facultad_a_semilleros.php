<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Corrección 2 de los jurados (roles y semilleros por facultad):
 *
 *  1. Cada semillero pertenece a una facultad (y opcionalmente a un programa).
 *     Con eso el administrador filtra por facultad y el coordinador solo ve y
 *     gestiona los semilleros de la suya.
 *
 *  2. Los usuarios y semilleros que ya existían reciben una facultad, para que
 *     las nuevas reglas no los dejen por fuera. Todos los semilleros actuales
 *     son de tecnología, así que van a Ingeniería / Ingeniería de Sistemas.
 *     A los usuarios se les pone la misma facultad; el programa solo a
 *     estudiantes y docentes (administradores, coordinadores y jurados no
 *     cursan un programa). El administrador puede cambiarlos después en
 *     «Usuarios».
 */
return new class extends Migration
{
    private const FACULTAD = 'Ingeniería';
    private const PROGRAMA = 'Ingeniería de Sistemas';

    public function up(): void
    {
        Schema::table('semilleros', function (Blueprint $table) {
            $table->string('facultad')->nullable()->after('linea_tematica');
            $table->string('programa')->nullable()->after('facultad');
            $table->index('facultad');
        });

        DB::table('semilleros')->whereNull('facultad')->update([
            'facultad' => self::FACULTAD,
            'programa' => self::PROGRAMA,
        ]);

        // Usuarios sin facultad → Ingeniería.
        DB::table('users')->whereNull('facultad')->update(['facultad' => self::FACULTAD]);

        // Programa solo para estudiantes y docentes que no lo tengan.
        $conPrograma = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereIn('roles.name', ['Estudiante', 'Docente/Tutor'])
            ->where('model_has_roles.model_type', 'App\Models\User')
            ->pluck('model_has_roles.model_id');

        DB::table('users')
            ->whereIn('id', $conPrograma)
            ->where('facultad', self::FACULTAD)
            ->whereNull('programa')
            ->update(['programa' => self::PROGRAMA]);
    }

    public function down(): void
    {
        Schema::table('semilleros', function (Blueprint $table) {
            $table->dropIndex(['facultad']);
            $table->dropColumn(['facultad', 'programa']);
        });
    }
};
