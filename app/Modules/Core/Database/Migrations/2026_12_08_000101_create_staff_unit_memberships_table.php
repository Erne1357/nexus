<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La adscripción del personal a una unidad del organigrama (CO-13, tarea 1.114): `user_id` trabaja en `org_unit_id`.
 * Una persona puede estar adscrita a varias (el SII trae un renglón por plaza y área). `source` dice de dónde salió:
 * `sii` (lo llena `imports:fill-staff-units` desde `sii_archivo.docentes.clave_area`) o `manual` (el admin, en la ficha de
 * «Personas y puestos»). Es catálogo: `is_active` y borrado lógico, nunca borrado físico; quitar una adscripción la
 * desactiva. Un solo renglón por persona y unidad sin borrar (índice único parcial), así que volver a adscribir a quien
 * se quitó reactiva el suyo.
 *
 * Solo agrega una tabla: el release anterior no la conoce ni la necesita (expand/contract, ADR-0033).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_unit_memberships', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('user_id')->constrained('users');
            $table->foreignUuid('org_unit_id')->constrained('org_units');
            $table->string('source', 10);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index('org_unit_id');
        });

        DB::statement("ALTER TABLE staff_unit_memberships ADD CONSTRAINT staff_unit_memberships_source_check CHECK (source IN ('sii', 'manual'))");
        DB::statement('CREATE UNIQUE INDEX staff_unit_memberships_one_per_unit ON staff_unit_memberships (user_id, org_unit_id) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_unit_memberships');
    }
};
