<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El departamento que imparte el grupo (tarea 1.120; reglas-de-negocio.md, GD-01): nulo es el de la materia
 * (`department_id`, atado a la materia por `groups_subject_department_foreign`, que no se toca). Lo escribe solo
 * SetGroupTeachingDepartment. Expand-safe: la columna nace nula y el release anterior la ignora. El índice sigue la
 * expresión con que se leen las cargas (periodo, modalidad y departamento que imparte).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('groups', function (Blueprint $table) {
            $table->foreignUuid('teaching_department_id')->nullable()->constrained('departments');
        });

        DB::statement('create index groups_teaching_department_index on groups (term_id, modality_id, (coalesce(teaching_department_id, department_id)))');
    }

    public function down(): void
    {
        DB::statement('drop index if exists groups_teaching_department_index');

        Schema::table('groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('teaching_department_id');
        });
    }
};
