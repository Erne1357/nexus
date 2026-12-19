<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SEL-27 (tarea 1.132): `loaded_by_head` marca el renglón del docente que carga el jefe: sigue en la cola, sin lugar ni
 * turno. RecomputeSelectionOrder la fija en cada recálculo del borrador con la ficha del docente (`teachers.loaded_by_head`
 * y sus plazas); publicada la selección, no cambia. Columna con valor por omisión, compatible con el release anterior.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staffing_selection_entries', function (Blueprint $table) {
            $table->boolean('loaded_by_head')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('staffing_selection_entries', function (Blueprint $table) {
            $table->dropColumn('loaded_by_head');
        });
    }
};
