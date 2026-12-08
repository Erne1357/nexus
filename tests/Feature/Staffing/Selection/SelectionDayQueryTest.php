<?php

use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Queries\SelectionDayQuery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\Staffing\SelectionWorld;

/*
| SEL-30 «Turnos del día» (decisión delegada por el usuario el 8 de diciembre de 2026; por confirmar): SelectionDayQuery
| arma la línea de tiempo de un día de la selección: los turnos en orden de hora, quién está en su turno (cada uno por su
| propio inicio y fin: los turnos pueden encimarse, decisión del usuario del 8 de diciembre de 2026), el avance como el
| monitor, el acceso de cada docente, los días con turnos y la primera hora libre después del último turno. Nombres
| ficticios.
*/

beforeEach(fn () => CarbonImmutable::setTestNow(selectionDayClock('2027-01-04 09:05')));

afterEach(fn () => CarbonImmutable::setTestNow());

/** Una fecha y hora en la zona de la selección. */
function selectionDayClock(string $at): CarbonImmutable
{
    return CarbonImmutable::parse($at, 'America/Ciudad_Juarez');
}

/**
 * @return array<string, mixed>
 */
function selectionDayOf(SelectionWorld $world, string $day = ''): array
{
    return app(SelectionDayQuery::class)->for($world->selection->fresh(), $day, CarbonImmutable::now());
}

/**
 * @param  array<string, mixed>  $turn
 * @return list<string>
 */
function selectionDayNames(array $turn): array
{
    return array_map(fn (array $row): string => $row['name'], $turn['teachers']);
}

it('SEL-30: da los turnos del día en orden de hora; un empate es un solo turno con sus docentes por lugar; otros días y la elección previa no salen', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:30'), position: 3, name: 'Docente Tres Ficticio');
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:00'), position: 2, name: 'Docente Dos Ficticio', entry: ['slot_index' => 0]);
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:00'), position: 1, name: 'Docente Uno Ficticio');
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-05 09:00'), position: 4, name: 'Docente Mañana Ficticio');
    $world->teacher(name: 'Docente Previa Ficticia', entry: ['prior_choice_at' => now(), 'status' => SelectionEntryStatus::Done, 'slot_starts_at' => null, 'slot_ends_at' => null, 'position' => 5]);

    $day = selectionDayOf($world, '2027-01-04');

    expect($day['day'])->toBe('2027-01-04')
        ->and($day['days'])->toBe(['2027-01-04', '2027-01-05'])
        ->and($day['turns'])->toHaveCount(2)
        ->and($day['turns'][0]['starts_at']->format('H:i'))->toBe('09:00')
        ->and($day['turns'][0]['ends_at']->format('H:i'))->toBe('09:30')
        ->and($day['turns'][0]['minutes'])->toBe(30)
        ->and(selectionDayNames($day['turns'][0]))->toBe(['Docente Uno Ficticio', 'Docente Dos Ficticio'])
        ->and($day['turns'][0]['teachers'][0]['position'])->toBe(1)
        ->and(selectionDayNames($day['turns'][1]))->toBe(['Docente Tres Ficticio'])
        ->and($day['turns'][0]['overlaps'])->toBe([])
        ->and(collect($day['rows'])->pluck('name')->all())->not->toContain('Docente Previa Ficticia');

    expect(selectionDayNames(selectionDayOf($world, '2027-01-05')['turns'][0]))->toBe(['Docente Mañana Ficticio']);
});

it('SEL-30: marca «En su turno» a cada docente dentro de su propio turno aunque dos turnos se encimen, y da el estado de cada uno', function () {
    CarbonImmutable::setTestNow(selectionDayClock('2027-01-04 09:40'));
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:00'), position: 1, name: 'Docente Alargado Ficticio', entry: ['slot_ends_at' => selectionDayClock('2027-01-04 09:50')]);
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:30'), position: 2, name: 'Docente Siguiente Ficticio');
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 10:00'), position: 3, name: 'Docente Después Ficticio');
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 08:00'), position: 4, name: 'Docente Faltó Ficticio', entry: ['status' => SelectionEntryStatus::PendingExtra]);
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 08:00'), position: 5, name: 'Docente Corto Ficticio', entry: ['slot_index' => 3, 'status' => SelectionEntryStatus::PendingExtra, 'closed_at' => selectionDayClock('2027-01-04 08:20')]);
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 08:30'), position: 6, name: 'Docente Terminó Ficticio', entry: ['status' => SelectionEntryStatus::Done]);

    $rows = collect(selectionDayOf($world)['rows'])->keyBy('name');

    expect($rows['Docente Alargado Ficticio'])->in_turn->toBeTrue()->passed->toBeFalse()->state->toBe('in_turn')
        ->and($rows['Docente Siguiente Ficticio'])->in_turn->toBeTrue()->state->toBe('in_turn')
        ->and($rows['Docente Después Ficticio'])->in_turn->toBeFalse()->passed->toBeFalse()->state->toBe('waiting')
        ->and($rows['Docente Faltó Ficticio'])->in_turn->toBeFalse()->passed->toBeTrue()->state->toBe('missed')
        ->and($rows['Docente Corto Ficticio'])->state->toBe('closed_short')
        ->and($rows['Docente Terminó Ficticio'])->state->toBe('done');

    $turns = collect(selectionDayOf($world)['turns'])->keyBy(fn (array $turn): string => $turn['starts_at']->format('H:i'));

    expect($turns['09:00'])->now->toBeTrue()->past->toBeFalse()->minutes->toBe(50)->overlaps->toBe(['Docente Siguiente Ficticio'])
        ->and($turns['09:30'])->now->toBeTrue()->overlaps->toBe(['Docente Alargado Ficticio'])
        ->and($turns['10:00'])->now->toBeFalse()->past->toBeFalse()->overlaps->toBe([])
        ->and($turns['08:00'])->now->toBeFalse()->past->toBeTrue();
});

it('SEL-30: con la ronda extra, la selección terminada o sin resolver, nadie está «En su turno» de la primera ronda', function () {
    $world = SelectionWorld::create(SelectionStatus::Finished);
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:00'), name: 'Docente Uno Ficticio');
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 08:00'), position: 2, name: 'Docente Dos Ficticio', entry: ['status' => SelectionEntryStatus::Unresolved]);

    $rows = collect(selectionDayOf($world)['rows'])->keyBy('name');

    expect($rows['Docente Uno Ficticio']['in_turn'])->toBeFalse()
        ->and($rows['Docente Dos Ficticio']['state'])->toBe('unresolved');
});

it('SEL-30: da el acceso de cada docente: invitación, credenciales, último acceso, si debe cambiar su contraseña, si ya eligió la suya y por qué no se le pueden mandar credenciales', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $invited = $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:00'), position: 1, name: 'Docente Invitado Ficticio');
    $invited->forceFill(['institutional_email' => 'invitado@cdjuarez.tecnm.mx'])->save();
    $invited->user->forceFill(['password' => null, 'access_invited_at' => selectionDayClock('2027-01-03 10:00')])->save();
    $sent = $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:30'), position: 2, name: 'Docente Credenciales Ficticio');
    $sent->forceFill(['institutional_email' => 'credenciales@cdjuarez.tecnm.mx'])->save();
    $sent->user->forceFill(['password_origin' => PasswordOrigin::Temporary, 'must_change_password' => true, 'credentials_sent_at' => selectionDayClock('2027-01-04 08:00'), 'last_login_at' => selectionDayClock('2027-01-04 08:10')])->save();
    $own = $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 10:00'), position: 3, name: 'Docente Propia Ficticia');
    $own->forceFill(['institutional_email' => 'propia@cdjuarez.tecnm.mx'])->save();
    $own->user->forceFill(['password_origin' => PasswordOrigin::User, 'last_login_at' => selectionDayClock('2027-01-02 12:00')])->save();
    $noUser = $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 10:30'), position: 4, name: 'Docente Sin Usuario Ficticio');
    $noUser->forceFill(['user_id' => null])->save();
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 11:00'), position: 5, name: 'Docente Sin Correo Ficticio');

    $rows = collect(selectionDayOf($world)['rows'])->keyBy('name');

    expect($rows['Docente Invitado Ficticio']['access'])
        ->has_user->toBeTrue()->has_password->toBeFalse()->own_password->toBeFalse()->blocker->toBeNull()->email->toBe('invitado@cdjuarez.tecnm.mx')
        ->and($rows['Docente Invitado Ficticio']['access']['invited_at']->equalTo(selectionDayClock('2027-01-03 10:00')))->toBeTrue()
        ->and($rows['Docente Invitado Ficticio']['access']['credentials_at'])->toBeNull()
        ->and($rows['Docente Invitado Ficticio']['access']['login_at'])->toBeNull();

    expect($rows['Docente Credenciales Ficticio']['access'])
        ->has_password->toBeTrue()->must_change->toBeTrue()->own_password->toBeFalse()
        ->and($rows['Docente Credenciales Ficticio']['access']['credentials_at']->equalTo(selectionDayClock('2027-01-04 08:00')))->toBeTrue()
        ->and($rows['Docente Credenciales Ficticio']['access']['login_at']->equalTo(selectionDayClock('2027-01-04 08:10')))->toBeTrue();

    expect($rows['Docente Propia Ficticia']['access'])->own_password->toBeTrue()->must_change->toBeFalse()
        ->and($rows['Docente Sin Usuario Ficticio']['access'])->has_user->toBeFalse()->blocker->toBe('El docente no tiene usuario.')
        ->and($rows['Docente Sin Correo Ficticio']['access']['blocker'])->toBe('Falta su correo institucional.');
});

it('SEL-30: la primera hora libre del día es el fin del último turno, aunque sea uno alargado', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:00'), position: 1, name: 'Docente Uno Ficticio', entry: ['slot_ends_at' => selectionDayClock('2027-01-04 10:20')]);
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:30'), position: 2, name: 'Docente Dos Ficticio');
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-05 13:00'), position: 3, name: 'Docente Tres Ficticio');

    expect(selectionDayOf($world, '2027-01-04')['free_at']->equalTo(selectionDayClock('2027-01-04 10:20')))->toBeTrue()
        ->and(selectionDayOf($world, '2027-01-05')['free_at']->equalTo(selectionDayClock('2027-01-05 13:30')))->toBeTrue();
});

it('SEL-30: el día por omisión es hoy si hoy tiene turnos, si no el siguiente con turnos, y si ya pasaron todos el último; el día es el de la zona de la selección', function () {
    $world = SelectionWorld::create(SelectionStatus::Published);
    // 18:30 en Ciudad Juárez ya es el día siguiente en UTC.
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-05 18:30'), position: 1, name: 'Docente Tarde Ficticio');
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-07 09:00'), position: 2, name: 'Docente Jueves Ficticio');

    expect(selectionDayOf($world))->day->toBe('2027-01-05')->days->toBe(['2027-01-05', '2027-01-07'])
        ->and(selectionDayOf($world, '2027-02-01')['day'])->toBe('2027-01-05');

    CarbonImmutable::setTestNow(selectionDayClock('2027-01-07 08:00'));
    expect(selectionDayOf($world)['day'])->toBe('2027-01-07');

    CarbonImmutable::setTestNow(selectionDayClock('2027-01-09 08:00'));
    expect(selectionDayOf($world)['day'])->toBe('2027-01-07');
});

it('SEL-30: lleva los grupos y las horas que lleva cada docente, como el monitor', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $teacher = $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:00'), name: 'Docente Uno Ficticio');
    $world->group('G1', theory: 3, practice: 2)->update(['teacher_id' => $teacher->id]);
    $world->group('G2');

    $row = selectionDayOf($world)['rows'][0];

    expect($row['hours'])->toBe(5)->and($row['groups'])->toBe(['G1']);
});

it('SEL-30: arma el día con las mismas consultas sin importar cuántos docentes tenga (sin N+1)', function () {
    $count = function (int $teachers): int {
        $world = SelectionWorld::create(SelectionStatus::Running);

        foreach (range(1, $teachers) as $n) {
            $teacher = $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:00')->addMinutes(30 * $n), position: $n, name: "Docente {$n} Ficticio");
            $teacher->forceFill(['institutional_email' => "docente{$teachers}.{$n}@cdjuarez.tecnm.mx"])->save();
            $world->group("G{$n}")->update(['teacher_id' => $teacher->id]);
        }

        $selection = $world->selection->fresh();
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(SelectionDayQuery::class)->for($selection, '', CarbonImmutable::now());
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    expect($count(6))->toBe($count(2));
});
