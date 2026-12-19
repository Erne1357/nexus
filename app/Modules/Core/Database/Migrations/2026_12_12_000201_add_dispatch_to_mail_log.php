<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `mail_log.dispatch`: la llave del envío al que pertenece cada correo (CE-03, 1.160), para el último envío y el conteo
 * de cada renglón de «Envíos» y para filtrar el registro por envío. Nula en los correos de antes y en los que no la traen.
 * Solo agrega (expand/contract, ADR-0033): el release anterior no la conoce y sigue insertando sin ella. El índice se
 * crea con CONCURRENTLY, fuera de una transacción, para no bloquear las escrituras del registro durante el despliegue.
 */
return new class extends Migration
{
    /** CREATE INDEX CONCURRENTLY no corre dentro de una transacción. */
    public $withinTransaction = false;

    public function up(): void
    {
        Schema::table('mail_log', function (Blueprint $table) {
            $table->string('dispatch')->nullable();
        });

        DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS mail_log_dispatch_sent_at_index ON mail_log (dispatch, sent_at)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX CONCURRENTLY IF EXISTS mail_log_dispatch_sent_at_index');

        Schema::table('mail_log', function (Blueprint $table) {
            $table->dropColumn('dispatch');
        });
    }
};
