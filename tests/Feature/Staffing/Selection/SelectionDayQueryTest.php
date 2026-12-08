<?php

use App\Modules\Core\Enums\MailStatus;
use App\Modules\Core\Enums\PasswordOrigin;
use App\Modules\Core\Models\MailLog;
use App\Modules\Core\Models\User;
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
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:00'), position: 7, name: 'Docente Vencido Ficticio', entry: ['slot_index' => 6]);
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:20'), position: 8, name: 'Docente Listo Ficticio', entry: ['slot_index' => 7, 'status' => SelectionEntryStatus::Done]);

    $rows = collect(selectionDayOf($world)['rows'])->keyBy('name');

    expect($rows['Docente Alargado Ficticio'])->in_turn->toBeTrue()->passed->toBeFalse()->state->toBe('in_turn')
        ->and($rows['Docente Siguiente Ficticio'])->in_turn->toBeTrue()->state->toBe('in_turn')
        ->and($rows['Docente Después Ficticio'])->in_turn->toBeFalse()->passed->toBeFalse()->state->toBe('waiting')
        ->and($rows['Docente Faltó Ficticio'])->in_turn->toBeFalse()->passed->toBeTrue()->state->toBe('missed')
        ->and($rows['Docente Corto Ficticio'])->state->toBe('closed_short')
        ->and($rows['Docente Terminó Ficticio'])->state->toBe('done')
        ->and($rows['Docente Vencido Ficticio'])->state->toBe('expired')->passed->toBeTrue()->in_turn->toBeFalse();

    // SEL-30: el motivo de cada acción de turno que no aplica (null si aplica), de las Actions mismas.
    expect($rows['Docente Alargado Ficticio']['refusals'])->toBe(['move' => null, 'extend' => null, 'swap' => 'Su turno ya empezó: ya no se intercambia.'])
        ->and($rows['Docente Después Ficticio']['refusals'])->toBe(['move' => null, 'extend' => null, 'swap' => null])
        ->and($rows['Docente Vencido Ficticio']['refusals'])->toBe(['move' => null, 'extend' => 'Su turno ya terminó: para darle otro, usa «Cambiar turno».', 'swap' => 'Su turno ya empezó: ya no se intercambia.'])
        ->and($rows['Docente Terminó Ficticio']['refusals']['move'])->toBe('Ya terminó su carga: su turno ya no se mueve.');

    $turns = collect(selectionDayOf($world)['turns'])->keyBy(fn (array $turn): string => $turn['starts_at']->format('H:i').'-'.$turn['ends_at']->format('H:i'));

    // «Ahora» solo si alguien del turno está en su turno; se encima solo con quien todavía puede elegir.
    expect($turns['09:00-09:50'])->now->toBeTrue()->past->toBeFalse()->minutes->toBe(50)->overlaps->toBe(['Docente Siguiente Ficticio'])
        ->and($turns['09:30-10:00'])->now->toBeTrue()->overlaps->toBe(['Docente Alargado Ficticio'])
        ->and($turns['09:20-09:50'])->now->toBeFalse()->overlaps->toBe([])
        ->and($turns['09:00-09:30'])->now->toBeFalse()->past->toBeTrue()->overlaps->toBe([])
        ->and($turns['10:00-10:30'])->now->toBeFalse()->past->toBeFalse()->overlaps->toBe([])
        ->and($turns['08:00-08:30'])->now->toBeFalse()->past->toBeTrue();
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

    // Hoy, si el último turno ya terminó, la primera hora libre es ahora, redondeada al minuto siguiente.
    CarbonImmutable::setTestNow(selectionDayClock('2027-01-04 10:40:30'));

    expect(selectionDayOf($world, '2027-01-04')['free_at']->equalTo(selectionDayClock('2027-01-04 10:41')))->toBeTrue()
        ->and(selectionDayOf($world, '2027-01-05')['free_at']->equalTo(selectionDayClock('2027-01-05 13:30')))->toBeTrue();
});

it('SEL-30: el día por omisión es hoy si hoy tiene turnos, si no el siguiente con turnos, y si ya pasaron todos el último; el día es el de la zona de la selección', function () {
    $world = SelectionWorld::create(SelectionStatus::Published);
    // 18:30 en Ciudad Juárez ya es el día siguiente en UTC.
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-05 18:30'), position: 1, name: 'Docente Tarde Ficticio');
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-07 09:00'), position: 2, name: 'Docente Jueves Ficticio');

    expect(selectionDayOf($world))->day->toBe('2027-01-05')->days->toBe(['2027-01-05', '2027-01-07'])
        ->and(selectionDayOf($world, 'mañana')['day'])->toBe('2027-01-05')
        ->and(selectionDayOf($world, '2027-02-31')['day'])->toBe('2027-01-05');

    // Un día elegido sin turnos se queda (por ejemplo, después de mover su último turno): sin turnos.
    expect(selectionDayOf($world, '2027-01-06'))->day->toBe('2027-01-06')->turns->toBe([]);

    CarbonImmutable::setTestNow(selectionDayClock('2027-01-07 08:00'));
    expect(selectionDayOf($world)['day'])->toBe('2027-01-07');

    CarbonImmutable::setTestNow(selectionDayClock('2027-01-09 08:00'));
    expect(selectionDayOf($world)['day'])->toBe('2027-01-07');
});

it('CF-11: a quién le llegarían las credenciales del día: a los de ese día con usuario que nunca han entrado ni recibido credenciales; los que ya las recibieron quedan aparte', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $nuevo = $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:00'), position: 1, name: 'Docente Nuevo Ficticio');
    $nuevo->forceFill(['institutional_email' => 'nuevo@cdjuarez.tecnm.mx'])->save();
    $nuevo->user->forceFill(['password' => null])->save();
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 11:00'), position: 6, name: 'Docente Sin Correo Ficticio')->user->forceFill(['password' => null])->save();
    $yaRecibio = $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:30'), position: 2, name: 'Docente Ya Recibió Ficticio');
    $yaRecibio->forceFill(['institutional_email' => 'ya.recibio@cdjuarez.tecnm.mx'])->save();
    $yaRecibio->user->forceFill(['credentials_sent_at' => selectionDayClock('2027-01-03 18:00'), 'password_origin' => PasswordOrigin::Temporary])->save();
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 10:00'), position: 3, name: 'Docente Entró Ficticio')->user->forceFill(['last_login_at' => selectionDayClock('2027-01-02 12:00')])->save();
    $sinUsuario = $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 10:30'), position: 4, name: 'Docente Sin Usuario Ficticio');
    $sinUsuario->forceFill(['user_id' => null])->save();
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-05 09:00'), position: 5, name: 'Docente Mañana Ficticio');

    $credentials = selectionDayOf($world, '2027-01-04')['credentials'];

    // Quien no puede recibirlas por un motivo que ya se sabe no cuenta: sale aparte con su motivo.
    expect(array_column($credentials['to_send'], 'name'))->toBe(['Docente Nuevo Ficticio'])
        ->and(array_column($credentials['already_sent'], 'name'))->toBe(['Docente Ya Recibió Ficticio'])
        ->and($credentials['already_sent'][0]['access']['credentials_at']->equalTo(selectionDayClock('2027-01-03 18:00')))->toBeTrue()
        ->and(array_column($credentials['blocked'], 'name'))->toBe(['Docente Sin Correo Ficticio'])
        ->and($credentials['blocked'][0]['access']['blocker'])->toBe('Falta su correo institucional.');
});

it('CF-11: sabe si el último correo de credenciales no salió, y a ese docente las del día lo vuelven a incluir', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $failed = $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:00'), position: 1, name: 'Docente Falló Ficticio');
    $failed->forceFill(['institutional_email' => 'fallo@cdjuarez.tecnm.mx'])->save();
    $failed->user->forceFill(['credentials_sent_at' => selectionDayClock('2027-01-04 08:00'), 'password_origin' => PasswordOrigin::Temporary])->save();
    $pending = $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 09:30'), position: 2, name: 'Docente Reenviado Ficticio');
    $pending->forceFill(['institutional_email' => 'reenviado@cdjuarez.tecnm.mx'])->save();
    $pending->user->forceFill(['credentials_sent_at' => selectionDayClock('2027-01-04 09:00'), 'password_origin' => PasswordOrigin::Temporary])->save();
    $sent = $world->teacher(slotStartsAt: selectionDayClock('2027-01-04 10:00'), position: 3, name: 'Docente Salió Ficticio');
    $sent->forceFill(['institutional_email' => 'salio@cdjuarez.tecnm.mx'])->save();
    $sent->user->forceFill(['credentials_sent_at' => selectionDayClock('2027-01-04 08:00'), 'password_origin' => PasswordOrigin::Temporary])->save();
    // El registro liga el correo por su destino: aquí el usuario tiene otro correo, así que va sin `user_id`.
    MailLog::factory()->create(['kind' => 'TemporaryCredentials', 'to' => 'fallo@cdjuarez.tecnm.mx', 'user_id' => null, 'status' => MailStatus::Failed, 'error' => 'Unsupported mail transport []', 'sent_at' => selectionDayClock('2027-01-04 08:03')]);
    // Falló uno anterior; el que se mandó después todavía no sale: no es un fallo del último envío.
    MailLog::factory()->create(['kind' => 'TemporaryCredentials', 'to' => 'reenviado@cdjuarez.tecnm.mx', 'user_id' => $pending->user_id, 'status' => MailStatus::Failed, 'sent_at' => selectionDayClock('2027-01-04 08:03')]);
    MailLog::factory()->create(['kind' => 'TemporaryCredentials', 'to' => 'salio@cdjuarez.tecnm.mx', 'user_id' => $sent->user_id, 'status' => MailStatus::Failed, 'sent_at' => selectionDayClock('2027-01-03 08:00')]);
    MailLog::factory()->create(['kind' => 'TemporaryCredentials', 'to' => 'salio@cdjuarez.tecnm.mx', 'user_id' => $sent->user_id, 'status' => MailStatus::Sent, 'sent_at' => selectionDayClock('2027-01-04 08:01')]);
    // Otro tipo de correo fallido no cuenta.
    MailLog::factory()->create(['kind' => 'AccessInvitation', 'to' => 'salio@cdjuarez.tecnm.mx', 'user_id' => $sent->user_id, 'status' => MailStatus::Failed, 'sent_at' => selectionDayClock('2027-01-04 08:30')]);

    $day = selectionDayOf($world, '2027-01-04');
    $rows = collect($day['rows'])->keyBy('name');

    expect($rows['Docente Falló Ficticio']['access']['credentials_failed'])->toBeTrue()
        ->and($rows['Docente Reenviado Ficticio']['access']['credentials_failed'])->toBeFalse()
        ->and($rows['Docente Salió Ficticio']['access']['credentials_failed'])->toBeFalse()
        ->and(array_column($day['credentials']['to_send'], 'name'))->toBe(['Docente Falló Ficticio'])
        ->and(array_column($day['credentials']['already_sent'], 'name'))->toBe(['Docente Reenviado Ficticio', 'Docente Salió Ficticio']);
});

it('CF-11: no marca como fallido el correo de credenciales si otro envío posterior sí salió, si la persona ya cambió su contraseña o ya entró, ni por un correo de otro usuario a su dirección', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $teacherAt = function (string $time, int $position, string $name, string $email, array $user) use ($world) {
        $teacher = $world->teacher(slotStartsAt: selectionDayClock("2027-01-04 {$time}"), position: $position, name: $name);
        $teacher->forceFill(['institutional_email' => $email])->save();
        $teacher->user->forceFill(['credentials_sent_at' => selectionDayClock('2027-01-04 08:02'), 'password_origin' => PasswordOrigin::Temporary, 'must_change_password' => true, ...$user])->save();

        return $teacher;
    };
    $race = $teacherAt('09:00', 1, 'Docente Carrera Ficticio', 'carrera@cdjuarez.tecnm.mx', []);
    $changed = $teacherAt('09:30', 2, 'Docente Cambió Ficticio', 'cambio@cdjuarez.tecnm.mx', ['password_origin' => PasswordOrigin::User, 'must_change_password' => false]);
    $entered = $teacherAt('10:00', 3, 'Docente Entró Ficticio', 'entro@cdjuarez.tecnm.mx', ['last_login_at' => selectionDayClock('2027-01-04 08:30')]);
    $address = $teacherAt('10:30', 4, 'Docente Dirección Ficticio', 'direccion@cdjuarez.tecnm.mx', []);
    $someoneElse = User::factory()->create();

    // Un reenvío (08:02) que salió a las 08:04, y el envío anterior que se rindió después, a las 08:05.
    MailLog::factory()->create(['kind' => 'TemporaryCredentials', 'to' => 'carrera@cdjuarez.tecnm.mx', 'user_id' => $race->user_id, 'status' => MailStatus::Sent, 'sent_at' => selectionDayClock('2027-01-04 08:04')]);
    MailLog::factory()->create(['kind' => 'TemporaryCredentials', 'to' => 'carrera@cdjuarez.tecnm.mx', 'user_id' => $race->user_id, 'status' => MailStatus::Failed, 'sent_at' => selectionDayClock('2027-01-04 08:05')]);
    MailLog::factory()->create(['kind' => 'TemporaryCredentials', 'to' => 'cambio@cdjuarez.tecnm.mx', 'user_id' => $changed->user_id, 'status' => MailStatus::Failed, 'sent_at' => selectionDayClock('2027-01-04 08:05')]);
    MailLog::factory()->create(['kind' => 'TemporaryCredentials', 'to' => 'entro@cdjuarez.tecnm.mx', 'user_id' => $entered->user_id, 'status' => MailStatus::Failed, 'sent_at' => selectionDayClock('2027-01-04 08:05')]);
    MailLog::factory()->create(['kind' => 'TemporaryCredentials', 'to' => 'direccion@cdjuarez.tecnm.mx', 'user_id' => $someoneElse->id, 'status' => MailStatus::Failed, 'sent_at' => selectionDayClock('2027-01-04 08:05')]);

    $rows = collect(selectionDayOf($world)['rows'])->keyBy('name');

    foreach (['Docente Carrera Ficticio', 'Docente Cambió Ficticio', 'Docente Entró Ficticio', 'Docente Dirección Ficticio'] as $name) {
        expect($rows[$name]['access']['credentials_failed'])->toBeFalse($name);
    }
});

it('SEL-30: en un día que ya pasó, «Al final de …» propone el minuto siguiente, no una hora pasada', function () {
    $world = SelectionWorld::create(SelectionStatus::Running);
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-03 10:00'), position: 1, name: 'Docente Ayer Ficticio', entry: ['status' => SelectionEntryStatus::PendingExtra]);
    $world->teacher(slotStartsAt: selectionDayClock('2027-01-05 10:00'), position: 2, name: 'Docente Mañana Ficticio');

    expect(selectionDayOf($world, '2027-01-03')['free_at']->equalTo(selectionDayClock('2027-01-04 09:06')))->toBeTrue()
        ->and(selectionDayOf($world, '2027-01-05')['free_at']->equalTo(selectionDayClock('2027-01-05 10:30')))->toBeTrue();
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
            MailLog::factory()->create(['kind' => 'TemporaryCredentials', 'to' => "docente{$teachers}.{$n}@cdjuarez.tecnm.mx", 'status' => MailStatus::Failed]);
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
