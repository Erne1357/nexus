<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cargas de alumnos y kárdex del SII (tarea 1.237, ADR-0044). `student_uploads` es el registro de cada subida; los renglones
 * de los tres archivos esperan en tablas de paso, solo con las columnas que se usan (nunca el NIP, la CURP ni el domicilio), y
 * se borran al aplicar o descartar. Las tablas de paso no se registran en el WAL: son dos millones de renglones que, si el
 * servidor se cae, se vuelven a subir.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const array STAGING = [
        'student_upload_students' => ['no_de_control', 'carrera', 'reticula', 'especialidad', 'semestre', 'estatus_alumno', 'apellido_paterno', 'apellido_materno', 'nombre_alumno', 'campus'],
        'student_upload_history' => ['periodo', 'no_de_control', 'materia', 'grupo', 'calificacion', 'tipo_evaluacion', 'estatus_materia'],
        'student_upload_selection' => ['periodo', 'no_de_control', 'materia', 'grupo', 'repeticion', 'status_seleccion'],
    ];

    public function up(): void
    {
        Schema::create('student_uploads', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('uuidv7()'));
            $table->foreignUuid('user_id')->constrained('users');
            $table->jsonb('files');
            $table->string('status', 16);
            $table->jsonb('summary')->nullable();
            $table->text('failure')->nullable();
            $table->uuid('base_upload_id')->nullable();
            $table->foreignUuid('applied_by')->nullable()->constrained('users');
            $table->timestampTz('applied_at', 6)->nullable();
            $table->timestampsTz();

            $table->index(['status', 'applied_at']);
        });
        Schema::table('student_uploads', fn (Blueprint $table) => $table->foreign('base_upload_id')->references('id')->on('student_uploads'));
        DB::statement("alter table student_uploads add constraint student_uploads_status_check check (status in ('reviewing', 'reviewed', 'applying', 'applied', 'discarded', 'failed'))");
        DB::statement("alter table student_uploads add constraint student_uploads_applied_check check ((status = 'applied') = (applied_at is not null))");
        // Una sola a la vez: las tablas de paso son de la subida abierta.
        DB::statement("create unique index student_uploads_one_open on student_uploads ((true)) where status in ('reviewing', 'reviewed', 'applying')");

        foreach (self::STAGING as $table => $columns) {
            DB::statement("create unlogged table {$table} (student_upload_id uuid not null, line integer not null, ".implode(', ', array_map(fn (string $column): string => "{$column} text", $columns)).')');
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::STAGING) as $table) {
            Schema::dropIfExists($table);
        }

        Schema::dropIfExists('student_uploads');
    }
};
