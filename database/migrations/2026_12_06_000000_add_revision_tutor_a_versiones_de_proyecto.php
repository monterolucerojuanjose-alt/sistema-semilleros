<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('versiones_proyecto', function (Blueprint $table) {
            $table->string('estado_revision', 20)->nullable();
            $table->text('observaciones_tutor')->nullable();
            $table->foreignId('revisado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('revisado_en')->nullable();
        });

        Schema::table('evento_participantes', function (Blueprint $table) {
            $table->foreignId('version_proyecto_id')->nullable()->constrained('versiones_proyecto')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('evento_participantes', fn (Blueprint $table) => $table->dropConstrainedForeignId('version_proyecto_id'));
        Schema::table('versiones_proyecto', function (Blueprint $table) {
            $table->dropConstrainedForeignId('revisado_por');
            $table->dropColumn(['estado_revision', 'observaciones_tutor', 'revisado_en']);
        });
    }
};
