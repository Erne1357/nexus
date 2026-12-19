<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cada JSON publicado del mapa de un campus. Solo una publicación está viva por campus (MP-05, índice parcial).
 * `synced_at` es la última vez que el borrador quedó igual a la publicación: al crearla y al publicar sin cambios.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('map_publications', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('campus_id')->constrained();
            $table->string('hash', 16);
            $table->longText('payload');
            $table->foreignUuid('published_by')->nullable()->constrained('users');
            $table->boolean('is_live')->default(false);
            $table->timestampTz('synced_at')->nullable();
            $table->timestampsTz();

            $table->index('hash');
        });

        DB::statement('create unique index map_publications_live_unique on map_publications (campus_id) where is_live');
    }

    public function down(): void
    {
        Schema::dropIfExists('map_publications');
    }
};
