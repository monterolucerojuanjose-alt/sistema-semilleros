<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evento_participantes', function (Blueprint $table) {
            $table->string('programa_proyecto')->nullable();
            $table->string('facultad_proyecto')->nullable();
            $table->foreignId('segundo_evaluador_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('evaluaciones', function (Blueprint $table) {
            $table->json('retroalimentacion_evento')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('evaluaciones', fn (Blueprint $table) => $table->dropColumn('retroalimentacion_evento'));
        Schema::table('evento_participantes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('segundo_evaluador_id');
            $table->dropColumn(['programa_proyecto', 'facultad_proyecto']);
        });
    }
};
