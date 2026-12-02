<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * VC-03 (tarea 1.94): la marca de «revisado» que el jefe o el JPD ponen a un grupo al validar el departamento grupo
 * por grupo. A lo más una por grupo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('load_group_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('group_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignUuid('reviewed_by')->constrained('users');
            $table->timestampTz('reviewed_at');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('load_group_reviews');
    }
};
