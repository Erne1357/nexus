<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\AgreementStatus;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\AcademicLoad\Models\InterdepartmentalAgreement;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Actions\Quotas\AcceptSharedGroup;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Events\GroupQuotasChanged;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupQuota;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| AcceptSharedGroup (tarea 3.6, HC-07): Scheduling orquesta la aceptación de un acuerdo de grupo compartido: revisa
| que los lugares quepan, acepta el acuerdo y crea el cupo de la carrera, todo en una transacción. La propuesta ya
| apartaba sus lugares (confirmado el 8 de noviembre de 2026): la revisión al aceptar es una red de seguridad.
*/

beforeEach(function () {
    $this->actor = User::factory()->create();
    $this->imparte = Department::factory()->create();
    $this->otro = Department::factory()->create();
    $this->foreign = Career::factory()->create(['department_id' => $this->otro->id]);
    $this->group = Group::factory()->withQuota(30)->create([
        'capacity' => 40,
        'subject_id' => Subject::factory()->create(['department_id' => $this->imparte->id])->id,
    ]);
    $this->load = AcademicLoad::factory()->inStatus(LoadStatus::Proposed)->create(['term_id' => $this->group->term_id, 'modality_id' => $this->group->modality_id, 'department_id' => $this->imparte->id]);
});

function proposedFor(int $seats = 8, AgreementStatus $status = AgreementStatus::Proposed): InterdepartmentalAgreement
{
    return InterdepartmentalAgreement::factory()->sharedGroup($seats)->inStatus($status)->create([
        'term_id' => test()->group->term_id, 'group_id' => test()->group->id,
        'from_department_id' => test()->imparte->id, 'to_department_id' => test()->otro->id, 'career_id' => test()->foreign->id,
    ]);
}

it('acepta el acuerdo y crea el cupo de la carrera con los lugares acordados', function () {
    $agreement = proposedFor(8);

    $quota = app(AcceptSharedGroup::class)->handle($agreement, $this->actor);

    expect($quota->group_id)->toBe($this->group->id)
        ->and($quota->career_id)->toBe($this->foreign->id)
        ->and($quota->max_seats)->toBe(8)
        ->and($quota->is_owner)->toBeFalse()
        ->and($agreement->fresh()->status)->toBe(AgreementStatus::Accepted)
        ->and($agreement->fresh()->decided_by)->toBe($this->actor->id);
});

it('HC-07 (red de seguridad): no acepta si los lugares ya no caben, sin dejar nada a medias', function () {
    $agreement = proposedFor(11);

    try {
        app(AcceptSharedGroup::class)->handle($agreement, $this->actor);
        $errors = null;
    } catch (ValidationException $e) {
        $errors = $e->errors();
    }

    expect($errors)->toBe(['max_seats' => ['HC-07: el grupo ya tiene 30 de 40 lugares repartidos; caben 10. Baja 1 lugar de los cupos para poder aceptarlo.']])
        ->and($agreement->fresh()->status)->toBe(AgreementStatus::Proposed)
        ->and(GroupQuota::query()->count())->toBe(1);
});

it('HC-07 (red de seguridad): al aceptar cuenta también lo que apartan las demás propuestas del grupo', function () {
    InterdepartmentalAgreement::factory()->sharedGroup(5)->create([
        'term_id' => $this->group->term_id, 'group_id' => $this->group->id,
        'from_department_id' => $this->imparte->id, 'to_department_id' => $this->otro->id,
        'career_id' => Career::factory()->create(['department_id' => $this->otro->id])->id,
    ]);
    $agreement = proposedFor(8);

    try {
        app(AcceptSharedGroup::class)->handle($agreement, $this->actor);
        $errors = null;
    } catch (ValidationException $e) {
        $errors = $e->errors();
    }

    expect($errors)->toBe(['max_seats' => ['HC-07: el grupo ya tiene 35 de 40 lugares repartidos o apartados; caben 5. Rechaza o retira 3 lugares de otras propuestas (o baja cupos) para poder aceptarlo.']])
        ->and($agreement->fresh()->status)->toBe(AgreementStatus::Proposed)
        ->and(GroupQuota::query()->count())->toBe(1);
});

it('HC-07: cabe justo en la capacidad', function () {
    expect(app(AcceptSharedGroup::class)->handle(proposedFor(10), $this->actor)->max_seats)->toBe(10);
});

it('no acepta un acuerdo ya decidido, sin crear cupo', function () {
    $agreement = proposedFor(8, AgreementStatus::Rejected);

    expect(fn () => app(AcceptSharedGroup::class)->handle($agreement, $this->actor))->toThrow(ValidationException::class)
        ->and(GroupQuota::query()->count())->toBe(1);
});

it('deja bitácora en el grupo con el cupo nuevo', function () {
    app(AcceptSharedGroup::class)->handle(proposedFor(8), $this->actor);

    $activity = Activity::query()->where('event', 'quotas_updated')->sole();
    expect($activity->subject_id)->toBe($this->group->id)
        ->and($activity->causer_id)->toBe($this->actor->id)
        ->and($activity->attribute_changes['attributes']['quotas'][$this->foreign->id])->toBe(8);
});

it('avisa con GroupQuotasChanged solo después del commit', function () {
    Event::fake([GroupQuotasChanged::class]);
    $agreement = proposedFor();

    try {
        DB::transaction(function () use ($agreement) {
            app(AcceptSharedGroup::class)->handle($agreement, $this->actor);
            throw new RuntimeException('revertir');
        });
    } catch (RuntimeException) {
    }
    Event::assertNotDispatched(GroupQuotasChanged::class);

    app(AcceptSharedGroup::class)->handle($agreement->fresh(), $this->actor);
    Event::assertDispatched(GroupQuotasChanged::class, fn (GroupQuotasChanged $event): bool => $event->group->is($this->group));
});

it('no acepta si la carrera ya tiene cupo en el grupo', function () {
    GroupQuota::factory()->create(['group_id' => $this->group->id, 'career_id' => $this->foreign->id, 'max_seats' => 3]);
    $agreement = proposedFor(8);

    try {
        app(AcceptSharedGroup::class)->handle($agreement, $this->actor);
        $errors = null;
    } catch (ValidationException $e) {
        $errors = $e->errors();
    }

    expect($errors)->toBe(['career_id' => ['La carrera ya tiene cupo en este grupo.']])
        ->and($agreement->fresh()->status)->toBe(AgreementStatus::Proposed);
});

it('HC-07: si lo dice la base, el error también sale en max_seats', function () {
    $other = Career::factory()->create(['department_id' => $this->imparte->id]);
    GroupQuota::factory()->create(['group_id' => $this->group->id, 'career_id' => $other->id, 'max_seats' => 5]);
    GroupQuota::addGlobalScope('hide', fn ($query) => $query->where('is_owner', true));
    $agreement = proposedFor(8);

    try {
        expect(fn () => app(AcceptSharedGroup::class)->handle($agreement, $this->actor))
            ->toThrow(fn (ValidationException $e) => expect(array_keys($e->errors()))->toBe(['max_seats']));
    } finally {
        GroupQuota::clearBootedModels();
    }
});

it('no acepta en un grupo cancelado ni con la carga fuera de proposed, staffing o adjusting', function () {
    $agreement = proposedFor(8);
    $this->group->update(['status' => GroupStatus::Cancelled]);

    expect(fn () => app(AcceptSharedGroup::class)->handle($agreement, $this->actor))->toThrow(ValidationException::class, 'cancelado')
        ->and($agreement->fresh()->status)->toBe(AgreementStatus::Proposed);

    $this->group->update(['status' => GroupStatus::Planned]);
    $this->load->update(['status' => LoadStatus::Closed]);

    expect(fn () => app(AcceptSharedGroup::class)->handle($agreement, $this->actor))->toThrow(ValidationException::class, 'no se editan cupos.');
});

it('RC-01, HC-07: con HC-07 en Apagado acepta un cupo que deja la suma sobre la capacidad sin tropezar con el trigger', function () {
    RuleSetting::factory()->create(['rule' => 'HC-07', 'state' => RuleState::Off]);
    app()->forgetInstance(RuleConfig::class);

    $quota = app(AcceptSharedGroup::class)->handle(proposedFor(15), $this->actor);

    expect($quota->max_seats)->toBe(15)
        ->and(GroupQuota::query()->where('group_id', $this->group->id)->sum('max_seats'))->toBe(45);
});

it('RC-01, HC-07: con Bloquea y sobrecupo de 10 % acepta hasta el límite (44 de 40) y rechaza lo que lo pasa', function () {
    RuleSetting::factory()->create(['rule' => 'HC-07', 'state' => RuleState::Blocks]);
    Setting::query()->create(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => 'scheduling.quota_overbooking_pct', 'value' => 10]);
    app()->forgetInstance(RuleConfig::class);

    app(AcceptSharedGroup::class)->handle(proposedFor(14), $this->actor);

    expect(GroupQuota::query()->where('group_id', $this->group->id)->sum('max_seats'))->toBe(44);

    $otra = InterdepartmentalAgreement::factory()->sharedGroup(1)->create([
        'term_id' => $this->group->term_id, 'group_id' => $this->group->id,
        'from_department_id' => $this->imparte->id, 'to_department_id' => $this->otro->id,
        'career_id' => Career::factory()->create(['department_id' => $this->otro->id])->id,
    ]);

    expect(fn () => app(AcceptSharedGroup::class)->handle($otra, $this->actor))->toThrow(ValidationException::class, 'HC-07')
        ->and($otra->fresh()->status)->toBe(AgreementStatus::Proposed);
});
