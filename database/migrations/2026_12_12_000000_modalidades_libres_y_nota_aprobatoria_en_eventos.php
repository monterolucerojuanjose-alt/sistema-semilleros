<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajustes al crear eventos (pedidos del coordinador):
 *
 *  1. Modalidades propias: además de las del catálogo institucional, cada
 *     evento puede agregar modalidades nuevas. Las columnas «modalidad» eran
 *     ENUM con el catálogo fijo, así que una modalidad nueva no cabía; pasan a
 *     texto (máx. 150). Los valores que ya existían no cambian.
 *  2. Nota aprobatoria por evento: cada evento define con cuánto se aprueba
 *     el proyecto (sobre 100). Los eventos existentes quedan con 60, que era
 *     la nota fija del sistema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evento_participantes', function (Blueprint $table) {
            $table->string('modalidad', 150)->nullable()->change();
        });

        Schema::table('rubricas', function (Blueprint $table) {
            $table->string('modalidad', 150)->nullable()->change();
        });

        Schema::table('eventos', function (Blueprint $table) {
            $table->decimal('nota_aprobatoria', 5, 2)->default(60);
        });
    }

    public function down(): void
    {
        Schema::table('eventos', function (Blueprint $table) {
            $table->dropColumn('nota_aprobatoria');
        });
        // Las columnas de modalidad se dejan como texto: volver a ENUM
        // fallaría si ya hay modalidades propias guardadas.
    }
};
