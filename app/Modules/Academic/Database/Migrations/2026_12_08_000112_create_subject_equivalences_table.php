<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * EXP-03 y EXP-04 (tarea 1.118): un par de materias que el admin declara equivalentes para la experiencia académica
 * (`equivalent`) o que veta aunque su nombre case (`not_equivalent`). El par se guarda una vez, en orden canónico (la
 * llave menor primero), así que una materia nunca es equivalente de sí misma. Revocar lo desactiva (`is_active`);
 * declararlo otra vez reusa el renglón.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subject_equivalences', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('subject_id')->constrained();
            $table->foreignUuid('equivalent_subject_id')->constrained('subjects');
            $table->string('kind');
            $table->foreignUuid('declared_by')->nullable()->constrained('users');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->unique(['subject_id', 'equivalent_subject_id']);
            $table->index('equivalent_subject_id');
        });

        DB::statement("alter table subject_equivalences add constraint subject_equivalences_kind_check check (kind in ('equivalent', 'not_equivalent'))");
        DB::statement('alter table subject_equivalences add constraint subject_equivalences_order_check check (subject_id < equivalent_subject_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('subject_equivalences');
    }
};
