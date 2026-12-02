<?php

use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Actions\AssignGroupCode;
use App\Modules\Scheduling\Actions\SetGroupCode;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| SetGroupCode y `scheduling:set-group-code` (1.91, GN-01, confirmado el 2 de diciembre de 2026): el nombre propio de un
| grupo («E5», «H5», «D5»), que AssignGroupCode ya no recalcula por la hora.
*/

beforeEach(function () {
    $this->subject = Subject::factory()->create();
    $this->group = Group::factory()->create(['subject_id' => $this->subject->id, 'code' => 'E']);
    $this->actor = User::factory()->create();
});

it('GN-01: pone la clave a mano, marca el grupo y deja la bitácora con la anterior y la nueva', function () {
    $group = app(SetGroupCode::class)->handle($this->group, 'E5', $this->actor);

    expect($group->code)->toBe('E5')
        ->and($group->fresh()->code_is_manual)->toBeTrue();

    $entry = Activity::query()->where('subject_id', $this->group->id)->where('event', 'updated')->sole();
    expect($entry->causer_id)->toBe($this->actor->id)
        ->and($entry->attribute_changes->toArray())->toBe(['attributes' => ['code' => 'E5', 'code_is_manual' => true], 'old' => ['code' => 'E']]);
});

it('GN-01: es idempotente si el grupo ya tiene esa clave puesta a mano', function () {
    app(SetGroupCode::class)->handle($this->group, 'E5', $this->actor);
    $before = Activity::query()->count();

    app(SetGroupCode::class)->handle($this->group->fresh(), 'E5', $this->actor);

    expect(Activity::query()->count())->toBe($before);
});

it('GN-01: rechaza una clave que ya tiene otro grupo de la materia y el periodo, pero no la de otra materia', function () {
    Group::factory()->create(['subject_id' => $this->subject->id, 'term_id' => $this->group->term_id, 'code' => 'H5']);
    Group::factory()->create(['code' => 'D5']);

    expect(fn () => app(SetGroupCode::class)->handle($this->group, 'H5'))->toThrow(ValidationException::class);
    expect($this->group->fresh()->code)->toBe('E')
        ->and(app(SetGroupCode::class)->handle($this->group, 'D5')->code)->toBe('D5');
});

it('GN-01: rechaza un formato que no sea de 1 a 6 mayúsculas o dígitos', function (string $code) {
    expect(fn () => app(SetGroupCode::class)->handle($this->group, $code))->toThrow(ValidationException::class);
    expect($this->group->fresh()->code)->toBe('E');
})->with(['', 'e5', 'E 5', 'ABCDEFG', 'É5']);

it('GN-01: rechaza un grupo cancelado y el de una carga publicada', function () {
    $cancelled = Group::factory()->create(['status' => GroupStatus::Cancelled, 'code' => 'Z']);
    expect(fn () => app(SetGroupCode::class)->handle($cancelled, 'Z5'))->toThrow(ValidationException::class);

    AcademicLoad::factory()->create(['term_id' => $this->group->term_id, 'modality_id' => $this->group->modality_id, 'department_id' => $this->group->department_id, 'status' => LoadStatus::Published]);

    expect(fn () => app(SetGroupCode::class)->handle($this->group, 'E5'))->toThrow(ValidationException::class);
    expect($this->group->fresh()->code)->toBe('E')->and($this->group->fresh()->code_is_manual)->toBeFalse();
});

it('GN-01: AssignGroupCode no recalcula un grupo con nombre propio al cambiar las horas, y su clave cuenta como tomada', function () {
    app(SetGroupCode::class)->handle($this->group, 'D', $this->actor);
    GroupSession::factory()->for($this->group)->on(1, '12:00', '13:00')->create();

    expect(app(AssignGroupCode::class)->handle($this->group)->code)->toBe('D');

    $other = Group::factory()->create(['subject_id' => $this->subject->id, 'term_id' => $this->group->term_id, 'code' => '1']);
    GroupSession::factory()->for($other)->on(1, '10:00', '11:00')->create();

    expect(app(AssignGroupCode::class)->handle($other)->code)->toBe('D2');
});

describe('scheduling:set-group-code', function () {
    beforeEach(function () {
        $campus = Campus::factory()->create(['code' => 'C1']);
        $plan = StudyPlan::factory()->create(['code' => 'ISIC-2010-224']);
        $this->group->update(['campus_id' => $campus->id, 'study_plan_id' => $plan->id, 'owner_career_id' => $plan->career_id]);
        $this->args = ['--term' => $this->group->term->code, 'campus' => 'C1', '--modality' => $this->group->modality->code, '--subject' => $this->subject->code, '--plan' => 'ISIC-2010-224', '--code' => 'E', '--to' => 'E5', '--user' => $this->actor->username];
        $this->args['--campus'] = 'C1';
        unset($this->args['campus']);
    });

    it('con --dry-run dice qué haría y no escribe', function () {
        $this->artisan('scheduling:set-group-code', [...$this->args, '--dry-run' => true])->expectsOutputToContain('quedaría con el nombre E5')->assertSuccessful();

        expect($this->group->fresh()->code)->toBe('E')->and($this->group->fresh()->code_is_manual)->toBeFalse();
    });

    it('sin --dry-run pone el nombre por la Action', function () {
        $this->artisan('scheduling:set-group-code', $this->args)->assertSuccessful();

        expect($this->group->fresh()->code)->toBe('E5')->and($this->group->fresh()->code_is_manual)->toBeTrue();
    });

    it('falla sin escribir si no encuentra exactamente un grupo', function () {
        $this->artisan('scheduling:set-group-code', [...$this->args, '--code' => 'Q'])->expectsOutputToContain('exactamente un grupo')->assertFailed();
        $this->artisan('scheduling:set-group-code', [...$this->args, '--plan' => 'OTRO-2000-000'])->assertFailed();

        expect($this->group->fresh()->code)->toBe('E');
    });
});
