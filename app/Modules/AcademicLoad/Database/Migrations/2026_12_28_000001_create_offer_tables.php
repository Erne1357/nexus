<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La oferta académica de un periodo tal como la tiene el SII (tarea 1.231, docs/plan/oferta-academica-20271.md). Va aparte
 * de `groups`, que es la carga que arma Nexus: aquí caben los paralelos y los choques del SII.
 *
 * - `offer_uploads`: cada subida de grupos y horarios, con la huella de sus archivos, quién, su revisión y si se aplicó.
 * - `offer_upload_groups` y `offer_upload_sessions`: los renglones de una subida, en texto, mientras se revisa. Traen RFC: se
 *   borran al aplicarla o descartarla.
 * - `offer_groups` y `offer_sessions`: la oferta vigente. Los escribe el procedimiento `sp.sii_offer_apply` (ADR-0044). Un
 *   grupo que el SII quita queda con `removed_at`. Aula y docente van como texto, igual que en `historical_group_sessions`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offer_uploads', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('term_id')->constrained('terms');
            $table->foreignUuid('user_id')->constrained('users');
            $table->string('groups_file');
            $table->char('groups_sha256', 64);
            $table->string('sessions_file');
            $table->char('sessions_sha256', 64);
            $table->string('status', 16);
            $table->jsonb('summary')->nullable();
            $table->uuid('base_upload_id')->nullable();
            $table->foreignUuid('applied_by')->nullable()->constrained('users');
            $table->timestampTz('applied_at', 6)->nullable();
            $table->timestampsTz();

            $table->index(['term_id', 'status', 'applied_at']);
        });
        Schema::table('offer_uploads', fn (Blueprint $table) => $table->foreign('base_upload_id')->references('id')->on('offer_uploads'));
        DB::statement("alter table offer_uploads add constraint offer_uploads_status_check check (status in ('reviewed', 'applied', 'discarded'))");
        DB::statement("alter table offer_uploads add constraint offer_uploads_applied_check check ((status = 'applied') = (applied_at is not null))");

        Schema::create('offer_upload_groups', function (Blueprint $table) {
            $table->foreignUuid('offer_upload_id')->constrained('offer_uploads')->cascadeOnDelete();
            $table->integer('line');

            foreach (['periodo', 'materia', 'grupo', 'capacidad_grupo', 'alumnos_inscritos', 'paralelo_de', 'rfc'] as $column) {
                $table->text($column)->nullable();
            }

            $table->primary(['offer_upload_id', 'line']);
        });

        Schema::create('offer_upload_sessions', function (Blueprint $table) {
            $table->foreignUuid('offer_upload_id')->constrained('offer_uploads')->cascadeOnDelete();
            $table->integer('line');

            foreach (['periodo', 'rfc', 'tipo_horario', 'dia_semana', 'hora_inicial', 'hora_final', 'materia', 'grupo', 'aula'] as $column) {
                $table->text($column)->nullable();
            }

            $table->primary(['offer_upload_id', 'line']);
        });

        Schema::create('offer_groups', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('term_id')->constrained('terms');
            $table->string('sii_code');
            $table->string('code', 16);
            $table->foreignUuid('subject_id')->constrained('subjects');
            $table->foreignUuid('study_plan_id')->constrained('study_plans');
            $table->uuid('parent_id')->nullable()->index();
            $table->string('teacher_rfc')->nullable();
            $table->integer('capacity')->nullable();
            $table->integer('enrolled')->nullable();
            $table->foreignUuid('offer_upload_id')->constrained('offer_uploads');
            $table->timestampTz('removed_at')->nullable();
            $table->timestampsTz();

            $table->unique(['term_id', 'sii_code', 'code']);
            $table->index(['term_id', 'study_plan_id']);
            $table->index(['term_id', 'teacher_rfc']);
            $table->index('subject_id');
        });
        Schema::table('offer_groups', fn (Blueprint $table) => $table->foreign('parent_id')->references('id')->on('offer_groups'));
        DB::statement('alter table offer_groups add constraint offer_groups_parent_check check (parent_id <> id)');

        Schema::create('offer_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('offer_group_id')->constrained('offer_groups')->cascadeOnDelete();
            $table->smallInteger('day');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('room_code')->nullable();
            $table->string('teacher_rfc')->nullable();

            $table->index('offer_group_id');
        });
        DB::statement('alter table offer_sessions add constraint offer_sessions_day_check check (day between 1 and 6)');
        DB::statement('alter table offer_sessions add constraint offer_sessions_time_check check (ends_at > starts_at)');
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_sessions');
        Schema::dropIfExists('offer_groups');
        Schema::dropIfExists('offer_upload_sessions');
        Schema::dropIfExists('offer_upload_groups');
        Schema::dropIfExists('offer_uploads');
    }
};
