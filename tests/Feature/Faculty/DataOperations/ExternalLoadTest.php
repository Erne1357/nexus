<?php

use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\DataOperations\ExternalLoad;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherExternalLoad;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| `faculty.external_load` (paquetes de datos, ADR-0042; tarea 1.139): las horas de un docente en otra modalidad u otro
| departamento en un periodo, con su origen. Pasa por AddExternalLoad o UpdateExternalLoad con su bitácora a nombre de
| quien aplica. Claves ficticias.
*/

beforeEach(function () {
    $this->actor = User::factory()->create();
    $this->term = Term::factory()->create(['code' => '20271']);
    $this->teacher = Teacher::factory()->create(['rfc' => 'XAXX010101AB1', 'name' => 'Docente Ficticio']);
});

function externalLoadApply(array $fields = []): OperationOutcome
{
    return app(ExternalLoad::class)
        ->prepare([...['docente' => 'xaxx010101ab1', 'periodo' => '20271', 'origen' => 'Ciencias Básicas', 'horas' => '10'], ...$fields])
        ->apply(test()->actor);
}

it('agrega las horas del docente en el periodo con su origen y deja la bitácora a nombre de quien aplica', function () {
    $outcome = externalLoadApply();

    $load = TeacherExternalLoad::query()->sole();

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toBe('Docente Ficticio (XAXX010101AB1) en 20271: 10 h en Ciencias Básicas')
        ->and([$load->teacher_id, $load->term_id, $load->source, $load->hours])->toBe([$this->teacher->id, $this->term->id, 'Ciencias Básicas', 10])
        ->and(Activity::query()->where('subject_id', $load->id)->sole()->causer_id)->toBe($this->actor->id);
});

it('repetirla no cambia nada, aunque el origen venga con otras mayúsculas', function () {
    externalLoadApply();
    $activities = Activity::query()->count();

    $outcome = externalLoadApply(['origen' => 'CIENCIAS BÁSICAS']);

    expect($outcome->changed)->toBeFalse()
        ->and(Activity::query()->count())->toBe($activities);
});

it('con otras horas para el mismo origen las cambia', function () {
    externalLoadApply();

    $outcome = externalLoadApply(['horas' => '4']);

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toBe('Docente Ficticio (XAXX010101AB1) en 20271: 10 h → 4 h en Ciencias Básicas')
        ->and(TeacherExternalLoad::query()->sole()->hours)->toBe(4);
});

it('restaura un origen que se había quitado', function () {
    TeacherExternalLoad::factory()->for($this->teacher)->create(['term_id' => $this->term->id, 'source' => 'Ciencias Básicas', 'hours' => 3])->delete();

    externalLoadApply();

    expect(TeacherExternalLoad::query()->sole()->hours)->toBe(10)
        ->and(TeacherExternalLoad::onlyTrashed()->count())->toBe(0);
});

it('rechaza un docente o un periodo que no existen', function (array $fields, string $message) {
    expect(fn () => externalLoadApply($fields))->toThrow(InvalidDataPackage::class, $message);
})->with([
    'docente' => [['docente' => 'ZZZZ990101ZZ9'], 'no existe el docente ZZZZ990101ZZ9'],
    'periodo' => [['periodo' => '20999'], 'no existe el periodo 20999'],
]);

it('las horas van entre comillas y de 1 a 40', function (string $hours, bool $valid) {
    $fields = ['docente' => 'XAXX010101AB1', 'periodo' => '20271', 'origen' => 'Industrial', 'horas' => $hours];

    expect(Validator::make($fields, ExternalLoad::rules())->passes())->toBe($valid);
})->with([['10', true], ['0', false], ['100', false], ['4.5', false]]);

it('pasar de 40 lo rechaza la regla de la Action', function () {
    expect(fn () => externalLoadApply(['horas' => '41']))->toThrow(ValidationException::class);
});
