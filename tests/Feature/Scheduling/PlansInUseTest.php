<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\CareerCampus;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Models\InterdepartmentalAgreement;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupQuota;
use App\Modules\Scheduling\Queries\AgreementsInboxQuery;
use App\Modules\Scheduling\Queries\PlanSemestersQuery;
use App\Modules\Scheduling\Queries\ScheduleEditorQuery;
use App\Modules\Scheduling\Queries\ScheduleStateQuery;
use App\Modules\Scheduling\Rules\Constraints\OfferableGroup;
use App\Modules\Scheduling\Rules\QuotaRules;
use App\Modules\Scheduling\Validation\ValidationScope;
use App\Modules\Students\Models\Student;
use Illuminate\Validation\ValidationException;

/*
| CV20 y HC-13: un plan o una carrera inactivos solo cierran el nuevo ingreso. Los grupos, el editor, los acuerdos y los
| cupos siguen para quien ya los cursa.
*/

beforeEach(function () {
    $this->term = Term::factory()->create();
    $this->campus = Campus::factory()->create();
    $this->career = Career::factory()->create(['code' => 'ISC']);
    CareerCampus::factory()->create(['career_id' => $this->career->id, 'campus_id' => $this->campus->id]);
    $this->kept = StudyPlan::factory()->inactive()->create(['career_id' => $this->career->id]);
    $this->closed = StudyPlan::factory()->inactive()->create(['career_id' => $this->career->id]);
    Student::factory()->for($this->kept)->create(['campus_id' => $this->campus->id]);
});

/**
 * @return list<string>
 */
function plansInUseReasons(Group $group): array
{
    $state = app(ScheduleStateQuery::class)->forModality(test()->term, $group->modality_id);

    return collect([...(new OfferableGroup)->check($state, ValidationScope::groups($group->id))])
        ->map(fn ($violation): string => $violation->related['reason'] ?? '')->all();
}

it('CV20 y HC-13: un grupo de un plan inactivo con alumnos activos no choca; uno de un plan inactivo sin alumnos sí', function () {
    $base = ['term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'owner_career_id' => $this->career->id];
    $keeps = Group::factory()->create([...$base, 'study_plan_id' => $this->kept->id]);
    $drops = Group::factory()->create([...$base, 'study_plan_id' => $this->closed->id]);

    expect(plansInUseReasons($keeps))->not->toContain('plan_inactive')
        ->and(plansInUseReasons($drops))->toContain('plan_inactive');
});

it('CV20: el editor y la bandeja de acuerdos ubican el grupo en un plan inactivo con alumnos activos', function () {
    $subject = Subject::factory()->create();
    placeInPlan($this->kept, $subject, 4);
    placeInPlan($this->closed, $subject, 6);
    $other = Career::factory()->create();
    $group = Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id, 'subject_id' => $subject->id, 'owner_career_id' => $other->id]);
    GroupQuota::factory()->for($group)->create(['career_id' => $this->career->id, 'is_owner' => false]);
    $actor = app(Actor::class)->forUser(User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => $this->career->id])->create());
    $agreement = InterdepartmentalAgreement::factory()->make(['career_id' => $this->career->id]);

    $entry = app(ScheduleEditorQuery::class)->entryOf($actor, $this->term, $this->campus, $group->modality, $group);
    $placement = (new ReflectionMethod(AgreementsInboxQuery::class, 'placement'))->invoke(app(AgreementsInboxQuery::class), $group, $agreement);

    expect($entry)->toMatchArray(['career' => $this->career->id, 'plan' => $this->kept->id, 'semester' => '4'])
        ->and(array_column($placement['career'], 'semester'))->toBe([4]);
});

it('CV20: las retículas alcanzables incluyen el plan inactivo con alumnos activos', function () {
    $actor = app(Actor::class)->forUser(User::factory()->admin()->create());
    $this->actingAs($actor->user());

    $plans = app(PlanSemestersQuery::class)->plans($this->career, $this->term, $this->campus, modalityOf('PRES'));

    expect(array_column($plans, 'id'))->toContain($this->kept->id)->not->toContain($this->closed->id);
});

it('CV20 y HC-13: una carrera inactiva que se sigue ofreciendo en el campus gana cupo', function () {
    $this->career->update(['is_active' => false]);
    $group = Group::factory()->create(['term_id' => $this->term->id, 'campus_id' => $this->campus->id]);

    app(QuotaRules::class)->ensureOffered($this->career->fresh(), $group);
    CareerCampus::query()->where('career_id', $this->career->id)->update(['is_active' => false]);

    expect(fn () => app(QuotaRules::class)->ensureOffered($this->career->fresh(), $group))
        ->toThrow(ValidationException::class, 'La carrera no se ofrece en el campus del grupo.');
});
