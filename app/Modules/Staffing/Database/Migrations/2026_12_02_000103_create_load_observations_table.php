<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * VC-02 (tarea 1.93): lo que el coordinador observa de la carga de su carrera (falta o sobra un grupo, cambiar lugares,
 * falta una materia, otra). La retira su autor o la atiende el departamento; no ambas. Una observación «otra» lleva
 * nota y la cantidad, si va, es mayor que cero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('load_observations', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('term_id')->constrained();
            $table->foreignUuid('modality_id')->constrained();
            $table->foreignUuid('career_id')->constrained();
            $table->foreignUuid('department_id')->constrained();
            $table->foreignUuid('subject_id')->constrained();
            $table->foreignUuid('group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind');
            $table->unsignedSmallInteger('quantity')->nullable();
            $table->text('note')->nullable();
            $table->foreignUuid('created_by')->constrained('users');
            $table->timestampTz('withdrawn_at')->nullable();
            $table->foreignUuid('withdrawn_by')->nullable()->constrained('users');
            $table->timestampTz('resolved_at')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users');
            $table->text('resolution_note')->nullable();
            $table->timestampsTz();

            $table->index(['term_id', 'modality_id', 'career_id']);
            $table->index(['term_id', 'modality_id', 'department_id']);
            $table->index('group_id');
        });

        DB::statement("alter table load_observations add constraint load_observations_kind_check check (kind in ('missing_group', 'extra_group', 'change_seats', 'missing_subject', 'other'))");
        DB::statement('alter table load_observations add constraint load_observations_withdrawn_pair_check check ((withdrawn_at is null) = (withdrawn_by is null))');
        DB::statement('alter table load_observations add constraint load_observations_resolved_pair_check check ((resolved_at is null) = (resolved_by is null))');
        DB::statement('alter table load_observations add constraint load_observations_not_both_check check (not (withdrawn_at is not null and resolved_at is not null))');
        DB::statement("alter table load_observations add constraint load_observations_other_note_check check (kind <> 'other' or note is not null)");
        DB::statement('alter table load_observations add constraint load_observations_quantity_check check (quantity is null or quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('load_observations');
    }
};
