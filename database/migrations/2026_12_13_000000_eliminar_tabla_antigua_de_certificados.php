<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Elimina el sistema ANTIGUO de certificados (tabla «certificados»).
 *
 * Convivían dos tablas: «certificados» (antigua, solo datos de prueba) y
 * «certificates» (la vigente: pantalla Certificados y emisión automática de
 * los eventos). Tener dos confundía a quien leía el código y hacía que algunas
 * cifras contaran la tabla equivocada. Ahora solo existe «certificates».
 *
 * «down» vuelve a crear la tabla vacía, con su estructura original.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('certificados');
    }

    public function down(): void
    {
        Schema::create('certificados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('proyecto_id')->nullable()->constrained('proyectos')->onDelete('set null');
            $table->enum('tipo', ['Participante', 'Ponente', 'Jurado', 'Coordinador']);
            $table->string('url_pdf');
            $table->string('codigo_qr')->unique();
            $table->datetime('fecha_emision');
            $table->timestamps();
            $table->index(['usuario_id', 'tipo']);
        });
    }
};
