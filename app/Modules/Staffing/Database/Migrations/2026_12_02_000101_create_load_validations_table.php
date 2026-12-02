<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * VC-01 (tarea 1.93, 1.94): cada vez que el coordinador valida la carga de su carrera, o el jefe o el JPD la de un
 * departamento, se guarda una fila (la última manda; las anteriores quedan de historia). `summary` es la foto de lo
 * validado (grupos, horas, observaciones pendientes). Según el alcance va la carrera o el departamento, nunca los dos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('load_validations', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('term_id')->constrained();
            $table->foreignUuid('modality_id')->constrained();
            $table->string('scope');
            $table->foreignUuid('career_id')->nullable()->constrained();
            $table->foreignUuid('department_id')->nullable()->constrained();
            $table->foreignUuid('validated_by')->constrained('users');
            $table->timestampTz('validated_at');
            $table->jsonb('summary')->default('{}');
            $table->timestampsTz();

            $table->index(['term_id', 'modality_id', 'scope']);
            $table->index('career_id');
            $table->index('department_id');
        });

        DB::statement("alter table load_validations add constraint load_validations_scope_check check (
            (scope = 'career' and career_id is not null and department_id is null)
            or (scope = 'department' and department_id is not null and career_id is null)
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('load_validations');
    }
};
