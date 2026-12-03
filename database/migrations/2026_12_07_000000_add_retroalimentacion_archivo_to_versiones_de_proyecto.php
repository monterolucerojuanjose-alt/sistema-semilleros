<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('versiones_proyecto', function (Blueprint $table) {
            $table->string('retroalimentacion_archivo', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('versiones_proyecto', function (Blueprint $table) {
            $table->dropColumn('retroalimentacion_archivo');
        });
    }
};
