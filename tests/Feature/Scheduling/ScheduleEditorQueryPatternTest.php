<?php

use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Models\ModalityProfile;
use App\Modules\Core\Models\Term;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Queries\ScheduleEditorQuery;

/*
| ScheduleEditorQuery::patternDays() (D3, «Colocar por patrón»): los días que la barra del editor marca para colocar un
| grupo. PS-01 y PS-03: los primeros días del perfil de la modalidad, una hora por día, tantos como horas le faltan al
| grupo, sin los días donde ya tiene sesión.
*/

beforeEach(function () {
    $this->term = Term::factory()->create();
});

function patternDaysGroup(int $theory, int $practice = 0): Group
{
    return Group::factory()->create([
        'term_id' => test()->term->id,
        'subject_id' => Subject::factory()->create(['theory_hours' => $theory, 'practice_hours' => $practice])->id,
    ]);
}

/**
 * @return list<int>
 */
function patternDaysOf(Group $group): array
{
    return app(ScheduleEditorQuery::class)->patternDays($group);
}

it('PS-01: un grupo de 4 h marca lunes a jueves y uno de 5 h, lunes a viernes', function () {
    expect(patternDaysOf(patternDaysGroup(theory: 4)))->toBe([1, 2, 3, 4])
        ->and(patternDaysOf(patternDaysGroup(theory: 3, practice: 2)))->toBe([1, 2, 3, 4, 5]);
});

it('PS-03: con 3 horas, lunes a miércoles; con más horas que días del perfil, todos sus días', function () {
    expect(patternDaysOf(patternDaysGroup(theory: 3)))->toBe([1, 2, 3])
        ->and(patternDaysOf(patternDaysGroup(theory: 4, practice: 3)))->toBe([1, 2, 3, 4, 5]);
});

it('marca solo los días que faltan: un grupo de 4 h con sesión el lunes y el martes marca miércoles y jueves', function () {
    $group = patternDaysGroup(theory: 4);
    GroupSession::factory()->for($group)->on(1, '07:00', '08:00')->create();
    GroupSession::factory()->for($group)->on(2, '10:00', '11:00')->create();

    expect(patternDaysOf($group))->toBe([3, 4]);
});

it('cuenta las horas que ya tiene, no sus sesiones: una de 2 h deja dos días por marcar', function () {
    $group = patternDaysGroup(theory: 4);
    GroupSession::factory()->for($group)->on(3, '07:00', '09:00')->create();

    expect(patternDaysOf($group))->toBe([1, 2]);
});

it('un grupo con todas sus horas no marca días', function () {
    $group = patternDaysGroup(theory: 2);
    GroupSession::factory()->for($group)->on(1, '07:00', '09:00')->create();

    expect(patternDaysOf($group))->toBe([]);
});

it('sigue los días del perfil de la modalidad del grupo, no un calendario fijo', function () {
    $group = patternDaysGroup(theory: 4);
    $group->modality->update(['settings' => [...ModalityProfile::DEFAULTS, 'days' => [2, 4, 6]]]);

    expect(patternDaysOf($group))->toBe([2, 4, 6]);
});
