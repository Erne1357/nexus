<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Borrador editable del mapa del campus: una fila por contorno de edificio, espacio, andador, entrada, fila de
 * cajones, etc. `points` son pares [lat, lng]. Únicos parciales (sin borrados): un terreno por campus, un elemento por
 * edificio del catálogo y uno por salón.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('map_elements', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('campus_id')->constrained();
            $table->string('kind');
            $table->string('key');
            $table->string('name')->nullable();
            $table->foreignUuid('building_id')->nullable()->constrained();
            $table->smallInteger('floor')->nullable();
            $table->foreignUuid('room_id')->nullable()->constrained();
            $table->uuid('parent_id')->nullable();
            $table->jsonb('points');
            $table->jsonb('attributes')->default('{}');
            $table->integer('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['campus_id', 'kind']);
            $table->index('building_id');
        });

        // La llave a sí misma va aparte: en el mismo CREATE la llave primaria aún no existe.
        Schema::table('map_elements', fn (Blueprint $table) => $table->foreign('parent_id')->references('id')->on('map_elements'));

        DB::statement('create unique index map_elements_room_unique on map_elements (room_id) where room_id is not null and deleted_at is null');
        DB::statement("create unique index map_elements_building_unique on map_elements (building_id) where kind = 'building' and deleted_at is null");
        DB::statement("create unique index map_elements_terrain_unique on map_elements (campus_id) where kind = 'terrain' and deleted_at is null");
    }

    public function down(): void
    {
        Schema::dropIfExists('map_elements');
    }
};
