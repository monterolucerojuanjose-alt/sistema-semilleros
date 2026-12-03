<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * El módulo de auditoría se retiró del sistema (no se va a utilizar).
 * Se elimina su tabla. Las alertas para los usuarios siguen funcionando:
 * ahora las genera App\Observers\AlertasObserver.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('auditorias');
    }

    public function down(): void
    {
        // No se restaura: el módulo ya no existe.
    }
};
