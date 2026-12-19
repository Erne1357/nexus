<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * VC-07 (tarea 1.131): la marca de «revisada» que el jefe o el JPD ponen a la carga del periodo de un docente en
 * «Carga por docente», con los grupos que tenía al marcar (`group_ids`). Una por docente, periodo y departamento; el
 * estado («Por revisar», «Revisada», «Cambió desde la revisión») se calcula, no se guarda. Tabla nueva, expand-safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('load_teacher_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('teacher_id')->constrained();
            $table->foreignUuid('term_id')->constrained();
            $table->foreignUuid('department_id')->constrained();
            $table->jsonb('group_ids')->default('[]');
            $table->foreignUuid('reviewed_by')->constrained('users');
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();

            $table->unique(['teacher_id', 'term_id', 'department_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('load_teacher_reviews');
    }
};
