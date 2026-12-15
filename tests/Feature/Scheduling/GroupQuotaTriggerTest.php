<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\CareerCampus;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Actions\Quotas\SetGroupQuotas;
use App\Modules\Scheduling\Actions\SetGroupCapacity;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupQuota;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/*
| Trigger de HC-07 en la base (expand de ADR-0033): sin la variable de transacción `nexus.hc07_enforce` sigue
| protegiendo la suma de cupos contra la capacidad (el release anterior nunca la pone); con `off` solo se relaja la
| suma, no el cupo dueño. RC-01: las Actions la relajan según el estado de HC-07 y el sobrecupo permitido.
*/

beforeEach(function () {
    $this->actor = User::factory()->create();
    $this->department = Department::factory()->create();
    $this->owner = Career::factory()->create(['department_id' => $this->department->id]);
    $this->other = Career::factory()->create(['department_id' => $this->department->id]);
    $this->group = Group::factory()->withQuota(20)->create([
        'capacity' => 35,
        'owner_career_id' => $this->owner->id,
        'subject_id' => Subject::factory()->create(['department_id' => $this->department->id])->id,
    ]);
    CareerCampus::factory()->create(['career_id' => $this->other->id, 'campus_id' => $this->group->campus_id]);
    AcademicLoad::factory()->inStatus(LoadStatus::Proposed)->create(['term_id' => $this->group->term_id, 'modality_id' => $this->group->modality_id, 'department_id' => $this->department->id]);
});

/**
 * Inserta un cupo en una transacción (savepoint dentro de la de la prueba); `$relax` pone la variable local.
 */
function insertQuota(string $groupId, string $careerId, int $seats, bool $relax = false, bool $owner = false): void
{
    DB::transaction(function () use ($groupId, $careerId, $seats, $relax, $owner): void {
        if ($relax) {
            DB::select("select set_config('nexus.hc07_enforce','off', true)");
        }

        GroupQuota::query()->create(['group_id' => $groupId, 'career_id' => $careerId, 'max_seats' => $seats, 'is_owner' => $owner]);
    });
}

function hc07State(RuleState $state, ?int $pct = null): void
{
    RuleSetting::factory()->create(['rule' => 'HC-07', 'state' => $state]);

    if ($pct !== null) {
        Setting::query()->create(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => 'scheduling.quota_overbooking_pct', 'value' => $pct]);
    }

    app()->forgetInstance(RuleConfig::class);
}

it('HC-07: sin la variable de transacción el trigger sigue rechazando la suma de cupos sobre la capacidad (release anterior)', function () {
    expect(fn () => insertQuota($this->group->id, $this->other->id, 16))
        ->toThrow(QueryException::class, 'HC-07: los cupos del grupo suman 36 y su capacidad es 35');
});

it('HC-07: con nexus.hc07_enforce = off la misma inserción se guarda, y al terminar la transacción vuelve a on', function () {
    // La prueba corre dentro de una transacción externa: un savepoint liberado conservaría la variable; al revertirlo
    // (como al terminar la transacción real) vuelve al valor de antes.
    try {
        DB::transaction(function () {
            insertQuota($this->group->id, $this->other->id, 16, relax: true);

            expect(GroupQuota::query()->where('group_id', $this->group->id)->sum('max_seats'))->toBe(36);

            throw new RuntimeException('revertir');
        });
    } catch (RuntimeException) {
    }

    expect(GroupQuota::query()->where('group_id', $this->group->id)->sum('max_seats'))->toBe(20)
        ->and(fn () => insertQuota($this->group->id, $this->other->id, 16))
        ->toThrow(QueryException::class, 'HC-07: los cupos del grupo suman 36 y su capacidad es 35');
});

it('HC-07: el cupo dueño debe ser de la carrera dueña aunque el trigger esté relajado', function () {
    $this->group->quotas()->delete();

    expect(fn () => insertQuota($this->group->id, $this->other->id, 5, relax: true, owner: true))
        ->toThrow(QueryException::class, 'El cupo dueño del grupo debe ser de su carrera dueña');
});

it('RC-01: SetGroupQuotas relaja el trigger con HC-07 en Apagado y lo deja activo con Bloquea', function () {
    hc07State(RuleState::Off);

    app(SetGroupQuotas::class)->handle($this->group->fresh(), [$this->owner->id => 20, $this->other->id => 18], $this->actor);

    expect(GroupQuota::query()->where('group_id', $this->group->id)->sum('max_seats'))->toBe(38);
});

it('RC-01, HC-07: con Bloquea y sobrecupo de 10 % se guardan 38 en un grupo de 35 y 39 se rechaza con el mensaje de la Action', function () {
    hc07State(RuleState::Blocks, pct: 10);

    app(SetGroupQuotas::class)->handle($this->group->fresh(), [$this->owner->id => 20, $this->other->id => 18], $this->actor);

    expect(GroupQuota::query()->where('group_id', $this->group->id)->sum('max_seats'))->toBe(38);

    expect(fn () => app(SetGroupQuotas::class)->handle($this->group->fresh(), [$this->owner->id => 20, $this->other->id => 19], $this->actor))
        ->toThrow(ValidationException::class, 'HC-07: los cupos suman 39 y el grupo es de 38 lugares.');
});

it('RC-01, HC-07: con Bloquea y sin sobrecupo el trigger queda activo como red de seguridad', function () {
    hc07State(RuleState::Blocks);

    expect(fn () => app(SetGroupQuotas::class)->handle($this->group->fresh(), [$this->owner->id => 20, $this->other->id => 16], $this->actor))
        ->toThrow(ValidationException::class, 'HC-07: los cupos suman 36 y el grupo es de 35 lugares.');
});

it('SetGroupCapacity baja la capacidad bajo lo repartido con HC-07 en Avisa sin tropezar con el trigger', function () {
    hc07State(RuleState::Warns);

    app(SetGroupCapacity::class)->handle($this->group->fresh(), 10, $this->actor);

    expect($this->group->fresh()->capacity)->toBe(10);
});
