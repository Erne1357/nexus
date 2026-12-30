<?php

use App\Modules\Core\Actions\Procedures\InstallStoredProcedure;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Procedures\ProcedureRegistry;
use App\Modules\Core\Procedures\StoredProcedure;
use App\Modules\Imports\Actions\StudentUploads\ApplyStudentUpload;
use App\Modules\Imports\Actions\StudentUploads\FailStudentUpload;
use App\Modules\Imports\Actions\StudentUploads\ReviewStudentUpload;
use App\Modules\Imports\Actions\StudentUploads\StoreStudentUpload;
use App\Modules\Imports\Enums\StudentUploadStatus;
use App\Modules\Imports\Jobs\ApplyStudentUploadJob;
use App\Modules\Imports\Jobs\ReviewStudentUploadJob;
use App\Modules\Imports\Models\StudentUpload;
use App\Modules\Imports\Sii\SiiFile;
use App\Modules\Students\Jobs\RecomputeStudentProgress;
use App\Modules\Students\Jobs\SyncStudentAccountsJob;
use App\Modules\Students\Models\Student;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| «Alumnos y kárdex del SII» (tarea 1.237): el administrador sube los archivos, la cola los revisa y los aplica. Los
| procedimientos son de mentira; los de verdad se prueban en su repositorio.
*/

beforeEach(function () {
    Storage::fake('imports');
    $this->admin = User::factory()->admin()->create();
});

/** Instala los procedimientos de mentira; `$apply` es el cuerpo del de aplicar y `$summary` cambia lo que dice la revisión. */
function studentUploadProcedures(array $summary = [], ?string $reject = null): void
{
    $review = json_encode(array_replace_recursive(studentUploadSummary(), $summary));
    $body = $reject === null
        ? "update student_uploads set status = 'applied', applied_at = clock_timestamp() where id = p_upload; return '{$review}'::jsonb;"
        : "raise exception '{$reject}' using errcode = 'NX001';";
    $sources = [
        'sii_student_prepare' => 'create or replace function sp.sii_student_prepare(p_upload uuid) returns void language sql as $$ select $$;',
        'sii_student_review' => "create or replace function sp.sii_student_review(p_upload uuid) returns jsonb language sql as \$\$ select '{$review}'::jsonb \$\$;",
        'sii_student_apply' => "create or replace function sp.sii_student_apply(p_upload uuid, p_confirm_removals boolean default false) returns jsonb language plpgsql as \$\$ begin {$body} end \$\$;",
    ];
    app()->instance(ProcedureRegistry::class, $registry = ProcedureRegistry::fromList(array_map(
        fn (string $name): StoredProcedure => new StoredProcedure($name, 1, StoredProcedure::fingerprint($sources[$name]), 'Prueba', 'Prueba'),
        array_keys($sources),
    )));

    foreach ($sources as $name => $sql) {
        app(InstallStoredProcedure::class)->handle($registry->find($name), $sql);
    }
}

function studentUploadSummary(): array
{
    return [
        'counts' => ['students' => 2, 'history' => 1, 'selection' => 0, 'current_kardex' => 10, 'missing_students' => 0],
        'students' => ['added' => 1, 'status' => 3, 'semester' => 0, 'plan' => 0, 'specialty' => 0, 'campus' => 0, 'name' => 0],
        'kardex' => ['added' => 4, 'changed' => 1234, 'removed' => 0, 'same' => 5, 'approved' => 1200, 'failed' => 30, 'ungraded' => 0, 'terms' => [['term' => '20263', 'added' => 4, 'changed' => 1234, 'removed' => 0]]],
        'errors' => [],
        'warnings' => [],
        'needs_confirmation' => false,
    ];
}

/** Un archivo del SII con esos renglones; lo que no se da va vacío. */
function studentUploadCsv(SiiFile $file, array ...$rows): string
{
    $lines = array_map(fn (array $row): string => implode(',', array_map(fn (string $column): string => "'".($row[$column] ?? '')."'", $file->headers())), $rows);

    return implode("\r\n", [implode(',', $file->headers()), ...$lines])."\r\n";
}

function studentsCsv(string $control = '21110001', string $nip = '4321'): string
{
    return studentUploadCsv(SiiFile::Alumnos, ['no_de_control' => $control, 'carrera' => 'ISC', 'reticula' => '10', 'estatus_alumno' => 'ACT', 'nombre_alumno' => 'ANA', 'campus' => '1', 'nip' => $nip, 'curp_alumno' => 'XEXX010101HNEXXXA4']);
}

function historyCsv(): string
{
    return studentUploadCsv(SiiFile::HistoriaAlumno, ['periodo' => '20263', 'no_de_control' => '21110001', 'materia' => '1AA', 'calificacion' => '90', 'tipo_evaluacion' => 'O1', 'estatus_materia' => 'A']);
}

function zippedUpload(string $name, array $entries): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);

    foreach ($entries as $entry => $content) {
        $zip->addFromString($entry, $content);
    }

    $zip->close();

    return new UploadedFile($path, $name, 'application/zip', test: true);
}

function csvUpload(string $name, string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $content);
}

function storedStudentUpload(): StudentUpload
{
    return app(StoreStudentUpload::class)->handle(test()->admin, csvUpload('alumnos.csv', studentsCsv()), zippedUpload('historia.zip', ['historia alumno.txt' => historyCsv()]));
}

it('solo entra el administrador', function (Role $role) {
    $this->actingAs(User::factory()->withRole($role)->create())->get(route('imports.sii-students'))->assertForbidden();
})->with([Role::Subdireccion, Role::Directivo, Role::Docente]);

it('guarda los archivos, también en ZIP, y manda la revisión a la cola', function () {
    studentUploadProcedures();
    Queue::fake();

    $upload = storedStudentUpload();

    expect($upload->status)->toBe(StudentUploadStatus::Reviewing)
        ->and($upload->files['history']['name'])->toBe('historia.zip')
        ->and(Storage::disk('imports')->get("student-uploads/{$upload->id}/history.csv"))->toBe(historyCsv());
    Queue::assertPushed(ReviewStudentUploadJob::class, 1);
});

it('al revisar pasa los renglones sin el NIP ni la CURP y borra la historia', function () {
    studentUploadProcedures();
    Queue::fake();
    $upload = storedStudentUpload();

    app(ReviewStudentUpload::class)->handle($upload);

    $row = DB::table('student_upload_students')->sole();
    expect($upload->refresh()->status)->toBe(StudentUploadStatus::Reviewed)
        ->and($upload->summary['kardex']['changed'])->toBe(1234)
        ->and($row->no_de_control)->toBe('21110001')
        ->and(json_encode($row))->not->toContain('4321')->not->toContain('XEXX010101HNEXXXA4')
        ->and(DB::table('student_upload_history')->sole()->calificacion)->toBe('90');
    Storage::disk('imports')->assertMissing("student-uploads/{$upload->id}/history.csv");
    Storage::disk('imports')->assertExists("student-uploads/{$upload->id}/students.csv");
});

it('rechaza un archivo que no es, un ZIP con varios y no deja nada guardado', function (Closure $history, string $message) {
    studentUploadProcedures();
    Queue::fake();

    expect(fn () => app(StoreStudentUpload::class)->handle($this->admin, csvUpload('alumnos.csv', studentsCsv()), $history()))
        ->toThrow(fn (ValidationException $e) => expect($e->errors()['history'][0])->toContain($message));

    expect(StudentUpload::query()->count())->toBe(0)
        ->and(Storage::disk('imports')->allFiles())->toBe([]);
    Queue::assertNothingPushed();
})->with([
    'otro archivo' => [fn () => csvUpload('historia.csv', studentsCsv()), 'No es el archivo historia_alumno del SII'],
    'dos en el ZIP' => [fn () => zippedUpload('h.zip', ['a.csv' => historyCsv(), 'b.csv' => historyCsv()]), 'un solo archivo'],
    'un ZIP roto' => [fn () => csvUpload('h.zip', 'no es un zip'), 'No se pudo abrir el ZIP'],
    'vacío' => [fn () => zippedUpload('h.zip', ['a.csv' => '']), 'está vacío'],
]);

it('no sube sin los procedimientos instalados', function () {
    expect(fn () => storedStudentUpload())->toThrow(ValidationException::class, 'sii_student_prepare');
});

it('descarta la que estaba por aplicar y espera a la que está en proceso', function () {
    studentUploadProcedures();
    Queue::fake();
    $first = storedStudentUpload();

    expect(fn () => storedStudentUpload())->toThrow(ValidationException::class, 'Hay otra subida en proceso');

    app(ReviewStudentUpload::class)->handle($first);
    $second = storedStudentUpload();

    expect($first->refresh()->status)->toBe(StudentUploadStatus::Discarded)
        ->and($second->status)->toBe(StudentUploadStatus::Reviewing)
        ->and(DB::table('student_upload_students')->count())->toBe(0)
        ->and(Activity::query()->where('event', 'student_upload_discarded')->count())->toBe(1);
    Storage::disk('imports')->assertMissing("student-uploads/{$first->id}/students.csv");
});

it('un renglón que no se puede leer deja la subida fallida, sin archivos', function () {
    studentUploadProcedures();
    Queue::fake();
    $upload = app(StoreStudentUpload::class)->handle($this->admin, csvUpload('alumnos.csv', studentsCsv()), csvUpload('historia.csv', historyCsv()."'20263','x'\r\n".substr(historyCsv(), strpos(historyCsv(), "\r\n") + 2)));

    app(ReviewStudentUpload::class)->handle($upload);

    expect($upload->refresh()->status)->toBe(StudentUploadStatus::Failed)
        ->and($upload->failure)->toContain('historia.csv')
        ->and(DB::table('student_upload_students')->count())->toBe(0)
        ->and(Storage::disk('imports')->allFiles())->toBe([]);
});

it('al aplicar deja bitácora, recalcula el avance y manda las cuentas que faltan con su NIP', function () {
    studentUploadProcedures();
    Queue::fake();
    Student::factory()->create(['control_number' => '21110001', 'user_id' => null, 'is_active' => true]);
    $upload = storedStudentUpload();
    app(ReviewStudentUpload::class)->handle($upload);
    $upload->refresh()->update(['status' => StudentUploadStatus::Applying]);
    Bus::fake([RecomputeStudentProgress::class]);

    app(ApplyStudentUpload::class)->handle($upload, $this->admin);

    expect($upload->refresh()->status)->toBe(StudentUploadStatus::Applied)
        ->and(Activity::query()->where('event', 'student_upload_applied')->sole()->description)->toContain('1,234 cambiadas')
        ->and(Storage::disk('imports')->allFiles())->toBe([]);
    Bus::assertDispatched(RecomputeStudentProgress::class);
    Bus::assertBatched(fn ($batch): bool => $batch->jobs->count() === 1 && $batch->jobs->first()->nips === ['21110001' => '4321']);
});

it('si el procedimiento se niega, queda fallida con su motivo', function () {
    studentUploadProcedures(reject: 'Se aplicó otra subida después de revisar esta.');
    Queue::fake();
    $upload = storedStudentUpload();
    app(ReviewStudentUpload::class)->handle($upload);
    $upload->refresh()->update(['status' => StudentUploadStatus::Applying]);

    app(ApplyStudentUpload::class)->handle($upload, $this->admin);

    expect($upload->refresh()->status)->toBe(StudentUploadStatus::Failed)
        ->and($upload->failure)->toBe('Se aplicó otra subida después de revisar esta.');
    Queue::assertNotPushed(RecomputeStudentProgress::class);
    Queue::assertNotPushed(SyncStudentAccountsJob::class);
});

it('una falla tardía de la cola no toca una subida que ya terminó', function () {
    studentUploadProcedures();
    Queue::fake();
    $upload = storedStudentUpload();
    app(ReviewStudentUpload::class)->handle($upload);

    app(FailStudentUpload::class)->handle($upload, 'tarde');

    expect($upload->refresh()->status)->toBe(StudentUploadStatus::Reviewed);
});

it('en la pantalla sube, ve qué cambia y lo manda aplicar', function () {
    studentUploadProcedures();
    Queue::fake();
    $page = Livewire::actingAs($this->admin)->test('imports::pages.sii-students')
        ->assertSee('Todavía no se han subido')
        ->call('openUpload')
        ->set('students', csvUpload('alumnos.csv', studentsCsv()))
        ->call('review')
        ->assertHasErrors(['history' => 'required'])
        ->set('history', csvUpload('historia.csv', historyCsv()))
        ->call('review')
        ->assertHasNoErrors()
        ->assertSee('Revisando los archivos')
        ->assertSeeHtml('wire:poll.3s');

    app(ReviewStudentUpload::class)->handle(StudentUpload::query()->sole());

    $page->call('$refresh')
        ->assertSee('De cursando a aprobada')
        ->assertSee('1,200')
        ->assertDontSeeHtml('wire:poll.3s')
        ->call('apply')
        ->assertHasNoErrors()
        ->assertSee('Aplicando los cambios');
    Queue::assertPushed(ApplyStudentUploadJob::class, 1);
});

it('pide confirmar cuando quita demasiado', function () {
    studentUploadProcedures(['needs_confirmation' => true, 'kardex' => ['removed' => 9000]]);
    Queue::fake();
    $upload = storedStudentUpload();
    app(ReviewStudentUpload::class)->handle($upload);

    Livewire::actingAs($this->admin)->test('imports::pages.sii-students')
        ->call('open', $upload->id)
        ->assertSee('Esta subida quita 9,000 calificaciones')
        ->call('apply')
        ->assertHasErrors('upload')
        ->set('confirmRemovals', true)
        ->call('apply')
        ->assertHasNoErrors();
    Queue::assertPushed(ApplyStudentUploadJob::class, fn ($job): bool => $job->confirmRemovals);
});
