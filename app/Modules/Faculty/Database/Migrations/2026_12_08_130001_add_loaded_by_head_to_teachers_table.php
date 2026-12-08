<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEL-27 (tarea 1.132): quién carga al docente en el orden de selección. Nulo es «Según su plaza» (lo carga el jefe si
 * todas sus plazas vigentes al inicio del periodo son de honorarios), `true` «Lo carga el jefe» y `false` «Elige en su
 * turno». Columna nula, compatible con el release anterior.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->boolean('loaded_by_head')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn('loaded_by_head');
        });
    }
};
