<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Datos laborales del docente según el SII (tarea 1.235, HT-01): los que pide el encabezado del horario de trabajo y no
 * están en su ficha. Una fila por docente; la fecha de ingreso al Instituto sigue en `teachers.hired_on`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_employment_records', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('teacher_id')->unique()->constrained();
            $table->text('plaza_keys')->nullable();
            $table->string('appointment_type', 10)->nullable();
            $table->unsignedSmallInteger('appointment_hours')->nullable();
            $table->string('control_card', 20)->nullable();
            $table->date('sep_joined_on')->nullable();
            $table->string('studies_level', 5)->nullable();
            $table->string('studies_name')->nullable();
            $table->string('studies_status', 5)->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_employment_records');
    }
};
