<?php

use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Actions\RecordPriorChoice;
use App\Modules\Staffing\DataOperations\PriorChoiceState;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\PriorChoice;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| `staffing.prior_choice` (paquetes de datos, ADR-0041): que un docente tenga o no la elección previa (SEL-16) en un
| periodo y modalidad. `presente` usa RecordPriorChoice (le asigna sus grupos) y `ausente` RemovePriorChoice. Nombres y
| RFC ficticios.
*/

beforeEach(function () {
    $this->world = SelectionWorld::create(SelectionStatus::Draft);
    $this->teacher = $this->world->teacher(name: 'Docente Previo');
    $this->teacher->update(['rfc' => 'XAXX010101000']);
    $this->group = $this->world->group('A');
});

/**
 * @param  list<Group>  $groups
 */
function priorChoiceStateApply(string $state, array $groups = [], string $rfc = 'XAXX010101000'): OperationOutcome
{
    return app(PriorChoiceState::class)->prepare([
        'periodo' => test()->world->term->code,
        'modalidad' => 'PRES',
        'docente' => $rfc,
        'estado' => $state,
        ...($groups === [] ? [] : ['grupos' => array_map(fn (Group $group): array => ['materia' => $group->subject->code, 'codigo' => $group->code], $groups)]),
    ])->apply(test()->world->admin);
}

function priorChoiceStateMark(): ?PriorChoice
{
    return PriorChoice::query()->where('term_id', test()->world->term->id)->where('teacher_id', test()->teacher->id)->first();
}

it('presente registra la marca y le asigna sus grupos', function () {
    $outcome = priorChoiceStateApply('presente', [$this->group]);

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toBe("Registra la elección previa de Docente Previo (XAXX010101000) en {$this->world->term->code} PRES con {$this->group->subject->code} A")
        ->and(priorChoiceStateMark())->not->toBeNull()
        ->and($this->group->fresh()->teacher_id)->toBe($this->teacher->id)
        ->and(Activity::query()->where('event', 'prior_choice_recorded')->sole()->causer_id)->toBe($this->world->admin->id);
});

it('presente otra vez con los mismos grupos no cambia nada', function () {
    priorChoiceStateApply('presente', [$this->group]);
    $activities = Activity::query()->count();

    $outcome = priorChoiceStateApply('presente', [$this->group]);

    expect($outcome->changed)->toBeFalse()
        ->and($outcome->line)->toContain('ya tiene elección previa')
        ->and(Activity::query()->count())->toBe($activities);
});

it('ausente quita la marca sin soltar sus grupos, y repetirla no cambia nada', function () {
    app(RecordPriorChoice::class)->handle($this->world->term, $this->world->selection->modality, $this->teacher, [['group' => $this->group]], $this->world->admin);

    $outcome = priorChoiceStateApply('ausente');
    $again = priorChoiceStateApply('ausente');

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toBe("Quita la elección previa de Docente Previo (XAXX010101000) en {$this->world->term->code} PRES")
        ->and(priorChoiceStateMark())->toBeNull()
        ->and($this->group->fresh()->teacher_id)->toBe($this->teacher->id)
        ->and($again->changed)->toBeFalse();
});

it('una clave que no existe falla al resolver', function () {
    expect(fn () => priorChoiceStateApply('ausente', rfc: 'XEXX010101000'))->toThrow(InvalidDataPackage::class, 'no existe el docente XEXX010101000');
});

it('HC-01: no registra un grupo que se empalma con otro del docente', function () {
    $own = $this->world->group('B');
    $own->update(['teacher_id' => $this->teacher->id]);

    expect(fn () => priorChoiceStateApply('presente', [$this->group]))->toThrow(ValidationException::class, 'HC-01');

    expect(priorChoiceStateMark())->toBeNull()
        ->and($this->group->fresh()->teacher_id)->toBeNull();
});

it('SEL-16: con la selección publicada la regla bloquea', function () {
    $this->world->selection->update(['status' => SelectionStatus::Published]);

    expect(fn () => priorChoiceStateApply('presente', [$this->group]))->toThrow(ValidationException::class, 'no se cambia una elección previa');
});
