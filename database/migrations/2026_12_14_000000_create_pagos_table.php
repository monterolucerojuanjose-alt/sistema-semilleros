<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pagos de inscripción a eventos, confirmados automáticamente por la pasarela.
 *
 * Cada propuesta en una modalidad paga genera una ORDEN de pago con una
 * referencia única. El estudiante paga en la pasarela (Wompi) con esa
 * referencia y la pasarela avisa al sistema por webhook; con la referencia se
 * sabe exactamente qué inscripción se pagó.
 *
 * evento_participantes.estado_pago resume el estado para las pantallas:
 *   null              → la modalidad es gratuita, no requiere pago
 *   pendiente         → falta pagar
 *   pagado            → pago aprobado: inscripción confirmada
 *   pagado_sin_cupo   → pagó, pero el evento ya estaba lleno: hay que reembolsar
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evento_participante_id')->constrained('evento_participantes')->cascadeOnDelete();
            $table->string('referencia', 64)->unique();
            $table->decimal('monto', 12, 2);
            $table->string('moneda', 3)->default('COP');
            $table->string('estado', 20)->default('pendiente'); // pendiente, aprobado, rechazado, anulado, error
            $table->string('pasarela', 20)->default('wompi');
            $table->string('transaccion_id', 100)->nullable()->unique();
            $table->string('metodo_pago', 40)->nullable();
            $table->json('datos_pasarela')->nullable();
            $table->dateTime('pagado_en')->nullable();
            $table->foreignId('confirmado_por')->nullable()->constrained('users')->nullOnDelete(); // confirmación manual
            $table->timestamps();

            $table->index(['evento_participante_id', 'estado']);
        });

        Schema::table('evento_participantes', function (Blueprint $table) {
            $table->string('estado_pago', 20)->nullable()->after('estado');
        });
    }

    public function down(): void
    {
        Schema::table('evento_participantes', function (Blueprint $table) {
            $table->dropColumn('estado_pago');
        });
        Schema::dropIfExists('pagos');
    }
};
