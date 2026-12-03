<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Formato oficial de inscripción (RedCOLSI, convocatoria institucional 2025)
 * que el estudiante diligencia al postular, según la modalidad: datos
 * generales, integrantes y ponentes, contenido del proyecto y
 * consentimiento de tratamiento de datos. Ver App\Support\FormatosInscripcion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evento_participantes', function (Blueprint $table) {
            $table->json('formato_inscripcion')->nullable()->after('participantes');
        });
    }

    public function down(): void
    {
        Schema::table('evento_participantes', function (Blueprint $table) {
            $table->dropColumn('formato_inscripcion');
        });
    }
};
