<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Por qué quedó inactivo un docente que el jefe inhabilitó (CV19, tarea 1.95): `deceased` o `unknown`. Nulo en un
 * activo y en uno dado de baja por otro camino (expand-safe: nadie lo exige todavía).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->string('deactivation_reason', 16)->nullable()->after('is_active');
        });

        DB::statement("ALTER TABLE teachers ADD CONSTRAINT teachers_deactivation_reason_check CHECK (deactivation_reason IS NULL OR deactivation_reason IN ('deceased', 'unknown'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE teachers DROP CONSTRAINT IF EXISTS teachers_deactivation_reason_check');

        Schema::table('teachers', function (Blueprint $table) {
            $table->dropColumn('deactivation_reason');
        });
    }
};
