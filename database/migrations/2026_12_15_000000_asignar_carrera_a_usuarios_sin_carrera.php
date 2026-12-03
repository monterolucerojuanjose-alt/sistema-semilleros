<?php

use App\Support\CompletarCarreras;
use Illuminate\Database\Migrations\Migration;

/**
 * Todos los usuarios deben tener facultad y carrera (algunas pantallas
 * filtran y agrupan por ellas). El administrador y los jurados se habían
 * creado sin carrera: se les asigna una de su facultad. El administrador
 * puede cambiarla después desde Usuarios → Editar.
 */
return new class extends Migration
{
    public function up(): void
    {
        CompletarCarreras::ejecutar();
    }

    public function down(): void
    {
        // Es una corrección de datos: no se deshace.
    }
};
