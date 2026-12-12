<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `mail_dispatches`: el interruptor de cada envío de correo que declaran los módulos (1.158). Sin renglón, el envío está
 * apagado. Solo agrega una tabla (expand/contract, ADR-0033): el release anterior la ignora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_dispatches', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->string('key')->unique();
            $table->boolean('enabled')->default(false);
            $table->foreignUuid('updated_by')->nullable()->constrained('users');
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_dispatches');
    }
};
