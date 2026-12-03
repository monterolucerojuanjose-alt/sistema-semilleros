<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Corrección de los jurados (registro):
 *
 *  1. Agrega a cada usuario su facultad y su programa académico. Son
 *     opcionales en la base (nullable) porque hay usuarios que no son
 *     estudiantes de un programa, por ejemplo un jurado externo; el
 *     formulario de registro sí los exige.
 *
 *  2. Marca como verificados los usuarios que ya existían. A partir de esta
 *     corrección el sistema exige verificar el correo; las cuentas creadas
 *     antes no recibieron ese correo, y sin este paso quedarían bloqueadas
 *     (incluidas las cuentas de demostración).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('facultad')->nullable()->after('email');
            $table->string('programa')->nullable()->after('facultad');
        });

        DB::table('users')
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['facultad', 'programa']);
        });
    }
};
