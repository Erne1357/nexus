<?php

use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherEmploymentRecord;
use App\Modules\Imports\Actions\FillEmploymentRecords;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/*
| `imports:fill-employment-records` (HT-01, tarea 1.235): plazas, tarjeta, fechas de ingreso y estudios desde lo archivado del
| SII. Arman un `sii_archivo` mínimo dentro de la transacción de la prueba. RFC, claves y fechas inventados.
*/

beforeEach(function () {
    DB::unprepared('create schema if not exists sii_archivo');
    DB::unprepared('drop table if exists sii_archivo.docentes2; drop table if exists sii_archivo.docentes');
    DB::unprepared('create table sii_archivo.docentes2 (_linea integer primary key, rfc text, claves_plazas text, tipo_nombramiento text, cantidad_horas_nombramiento text, fecha_ingreso_sep text, fecha_ingreso_institucion text, grado_academico text, nombre_carrera_cursada text, pasante_titulado text)');
    DB::unprepared('create table sii_archivo.docentes (_linea integer primary key, rfc text, no_tarjeta text)');

    $this->teacher = Teacher::factory()->create(['rfc' => 'PRUE800101AB1', 'hired_on' => null]);
    siiPosition(2, 'PRUE800101AB1');
    DB::table('sii_archivo.docentes')->insert(['_linea' => 2, 'rfc' => 'PRUE800101AB1', 'no_tarjeta' => '901']);
});

/** @param  array<string, ?string>  $with */
function siiPosition(int $line, string $rfc, array $with = []): void
{
    DB::table('sii_archivo.docentes2')->insert([...[
        '_linea' => $line, 'rfc' => $rfc, 'claves_plazas' => '1403 E381700.0100001\\x09  1403 E351904.0100002', 'tipo_nombramiento' => '10', 'cantidad_horas_nombramiento' => '40',
        'fecha_ingreso_sep' => '2001-02-03 00:00:00.0', 'fecha_ingreso_institucion' => '2002-03-04 00:00:00.0', 'grado_academico' => 'J', 'nombre_carrera_cursada' => 'PRUEBAS', 'pasante_titulado' => 'TL',
    ], ...$with]);
}

it('HT-01: llena los datos laborales y la fecha de ingreso que falta, y deja bitácora', function () {
    $result = app(FillEmploymentRecords::class)->handle();
    $record = $this->teacher->refresh()->employment;

    expect($result)->toMatchArray(['created' => 1, 'updated' => 0, 'hired_on' => 1])
        ->and($record->plaza_keys)->toBe('1403 E381700.0100001 1403 E351904.0100002')
        ->and($record->appointment_type)->toBe('10')
        ->and($record->appointment_hours)->toBe(40)
        ->and($record->control_card)->toBe('901')
        ->and($record->sep_joined_on->toDateString())->toBe('2001-02-03')
        ->and($record->studies())->toBe('MAESTRIA EN PRUEBAS')
        ->and($this->teacher->hired_on->toDateString())->toBe('2002-03-04')
        ->and(Activity::query()->where('subject_type', (new TeacherEmploymentRecord)->getMorphClass())->count())->toBe(1);
});

it('HT-01: repetirlo no cambia nada, y un dato nuevo del SII actualiza sin borrar lo que venga vacío', function () {
    $fill = app(FillEmploymentRecords::class);
    $fill->handle();
    expect($fill->handle())->toMatchArray(['created' => 0, 'updated' => 0, 'unchanged' => 1, 'hired_on' => 0]);

    DB::table('sii_archivo.docentes2')->update(['cantidad_horas_nombramiento' => '20', 'claves_plazas' => '', 'fecha_ingreso_institucion' => '2010-01-01 00:00:00.0']);

    expect($fill->handle())->toMatchArray(['updated' => 1, 'hired_on' => 0])
        ->and($this->teacher->refresh()->employment->appointment_hours)->toBe(20)
        ->and($this->teacher->employment->plaza_keys)->toStartWith('1403 E381700')
        ->and($this->teacher->hired_on->toDateString())->toBe('2002-03-04');
});

it('HT-01: descarta lo que no es un dato: fechas de 1900, la clave de un área como nombramiento y NULL', function () {
    $other = Teacher::factory()->create(['rfc' => 'PRUE800101AB2', 'hired_on' => null]);
    siiPosition(3, 'PRUE800101AB2', ['claves_plazas' => 'NULL', 'tipo_nombramiento' => '120100', 'fecha_ingreso_sep' => '1900-01-01 00:00:00.0', 'fecha_ingreso_institucion' => null, 'grado_academico' => '0', 'nombre_carrera_cursada' => 'NULL']);

    app(FillEmploymentRecords::class)->handle();
    $record = $other->refresh()->employment;

    expect($record->only(['plaza_keys', 'appointment_type', 'sep_joined_on', 'studies_level', 'studies_name', 'control_card']))->each->toBeNull()
        ->and($record->appointment_hours)->toBe(40)
        ->and($other->hired_on)->toBeNull();
});

it('HT-01: con --dry-run solo cuenta, y sin lo archivado avisa y falla', function () {
    $this->artisan('imports:fill-employment-records', ['--dry-run' => true])->expectsOutputToContain('no se escribió nada')->assertSuccessful();
    expect(TeacherEmploymentRecord::query()->count())->toBe(0)->and($this->teacher->refresh()->hired_on)->toBeNull();

    DB::unprepared('drop table sii_archivo.docentes');
    $this->artisan('imports:fill-employment-records')->expectsOutputToContain('No existe sii_archivo.docentes')->assertFailed();
});
