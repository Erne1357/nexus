<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SEL-22 (tarea 1.122): `order_mode` dice de dónde sale el orden de la selección: `criteria`, calculado con el CSV de
 * criterios y la antigüedad (SEL-06, SEL-07, SEL-10), o `fixed`, el que armó el departamento, con su turno por docente,
 * cargado con un paquete de datos. Columna con valor por omisión, compatible con el release anterior.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staffing_selections', function (Blueprint $table) {
            $table->string('order_mode', 10)->default('criteria');
        });

        DB::statement("alter table staffing_selections add constraint staffing_selections_order_mode_check check (order_mode in ('criteria','fixed'))");
    }

    public function down(): void
    {
        Schema::table('staffing_selections', function (Blueprint $table) {
            $table->dropColumn('order_mode');
        });
    }
};
