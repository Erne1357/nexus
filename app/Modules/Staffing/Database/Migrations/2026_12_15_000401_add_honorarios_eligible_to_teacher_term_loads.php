<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A2 (confirmado el 14 de diciembre de 2026): solo la plaza de asignatura pasa a honorarios. Falso para quien tiene una
 * plaza vigente de carrera: pasar su banda pide oficio de conformidad. Aditiva (expand).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_term_loads', function (Blueprint $table): void {
            $table->boolean('honorarios_eligible')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('teacher_term_loads', function (Blueprint $table): void {
            $table->dropColumn('honorarios_eligible');
        });
    }
};
