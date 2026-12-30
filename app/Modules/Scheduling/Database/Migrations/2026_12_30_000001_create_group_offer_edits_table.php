<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Los grupos que se editaron en Nexus cuando su periodo ya tenía la oferta del SII (tarea 1.234, OF-03): el docente ve el
 * de Nexus en lugar de la clase del SII. `offer_group_id` es la clase que reemplaza (nulo si el SII no la tiene) y
 * `offer_state`, la huella que esa clase tenía al editar: si el SII la cambia después, vuelve a valer la del SII.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_offer_edits', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('group_id')->unique()->constrained('groups')->cascadeOnDelete();
            $table->foreignUuid('offer_group_id')->nullable()->index()->constrained('offer_groups');
            $table->char('offer_state', 64)->nullable();
            $table->timestampTz('edited_at');
            $table->timestampsTz();
        });
        DB::statement('alter table group_offer_edits add constraint group_offer_edits_state_check check ((offer_group_id is null) = (offer_state is null))');
    }

    public function down(): void
    {
        Schema::dropIfExists('group_offer_edits');
    }
};
