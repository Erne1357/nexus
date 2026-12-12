<?php

use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Actions\AssignTeacher;
use App\Modules\Staffing\Actions\RecordPriorChoice;
use App\Modules\Staffing\Actions\Selection\PickSelectionGroup;
use App\Modules\Staffing\Actions\Selection\ReleaseSelectionGroup;
use App\Modules\Staffing\Actions\UnassignTeacher;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Notifications\TeacherAssignmentChanged;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\SentMessage;
use Tests\Support\Staffing\SelectionWorld;

/*
| VC-06 (decisión delegada por el usuario el 8 de diciembre de 2026; por confirmar): cuando la jefatura asigna, quita o
| reemplaza al docente de un grupo, el docente afectado recibe un aviso por la campana y, con su envío
| `staffing.teacher_assignment_changed` encendido (CE-03), por su correo institucional. No se avisa lo que hace el docente en su turno ni la elección previa. Nombres ficticios.
*/

beforeEach(function () {
    config(['nexus.institutional_email_domain' => 'cdjuarez.tecnm.mx']);
    Notification::fake();
    $this->world = SelectionWorld::create(SelectionStatus::Draft);
    $this->first = $this->world->teacher(base: 20, name: 'Docente Uno', position: 1);
    $this->second = $this->world->teacher(base: 20, name: 'Docente Dos', position: 2);
    $this->group = $this->world->group('A', [[1, '09:00', '10:00']]);
});

function assignmentNoticesTo(Teacher $teacher): array
{
    return Notification::sent($teacher->user, TeacherAssignmentChanged::class)->all();
}

it('VC-06: avisa al docente al que la jefatura asigna el grupo', function () {
    app(AssignTeacher::class)->handle($this->group, $this->first, $this->world->admin, 'Motivo de prueba');

    $notice = assignmentNoticesTo($this->first)[0];

    expect(assignmentNoticesTo($this->first))->toHaveCount(1)
        ->and($notice->message($this->first->user)->title)->toContain('Te asignaron')->toContain($this->group->code)
        ->and($notice->message($this->first->user)->body)->toStartWith('Se te asignó el grupo')
        ->and($notice->message($this->first->user)->icon)->toBe('o-user-plus')
        ->and($notice->message($this->first->user)->route)->toBe('staffing.my-load');
});

it('VC-06: avisa al docente al que la jefatura le quita el grupo, con el motivo', function () {
    app(AssignTeacher::class)->handle($this->group, $this->first, $this->world->admin, 'Motivo de prueba');
    Notification::fake();

    app(UnassignTeacher::class)->handle($this->group->fresh(), $this->world->admin, 'Ya no puede impartirlo');

    $message = assignmentNoticesTo($this->first)[0]->message($this->first->user);

    expect($message->title)->toContain('Te quitaron')->and($message->body)->toContain('Ya no puede impartirlo')
        ->and($message->body)->toStartWith('Se te quitó el grupo')->and($message->icon)->toBe('o-user-minus');
});

it('VC-06: al reemplazar avisa a los dos docentes', function () {
    app(AssignTeacher::class)->handle($this->group, $this->first, $this->world->admin, 'Motivo de prueba');
    Notification::fake();

    app(AssignTeacher::class)->handle($this->group->fresh(), $this->second, $this->world->admin, 'Cambio de plan');

    expect(assignmentNoticesTo($this->second)[0]->message($this->second->user)->title)->toContain('Te asignaron')
        ->and(assignmentNoticesTo($this->first)[0]->message($this->first->user)->title)->toContain('Te quitaron');
});

it('VC-06: con una selección viva con su renglón el aviso lleva a Oferta', function () {
    $this->world->selection->update(['status' => SelectionStatus::Running]);

    app(AssignTeacher::class)->handle($this->group, $this->first, $this->world->admin, 'Motivo de prueba');

    expect(assignmentNoticesTo($this->first)[0]->message($this->first->user)->route)->toBe('staffing.offer');
});

it('VC-06: no avisa al docente que toma o suelta su grupo en su turno', function () {
    $this->world->selection->update(['status' => SelectionStatus::Running]);
    $room = $this->world->room('A1');

    app(PickSelectionGroup::class)->handle($this->world->selection, $this->first, $this->group, $room, $this->first->user);
    app(ReleaseSelectionGroup::class)->handle($this->world->selection, $this->first, $this->group->fresh(), $this->first->user);

    Notification::assertNothingSentTo($this->first->user);
});

it('VC-06: no avisa de la elección previa', function () {
    app(RecordPriorChoice::class)->handle($this->world->term, $this->world->selection->modality, $this->first, [['group' => $this->group]], $this->world->admin);

    Notification::assertNothingSentTo($this->first->user);
});

it('VC-06: un docente sin usuario no recibe nada y la asignación sigue', function () {
    $this->first->update(['user_id' => null]);

    app(AssignTeacher::class)->handle($this->group, $this->first->fresh(), $this->world->admin, 'Motivo de prueba');

    Notification::assertNothingSent();
    expect($this->group->fresh()->teacher_id)->toBe($this->first->id);
});

it('VC-06: no avisa si la asignación se rechaza', function () {
    $this->first->update(['is_active' => false]);

    expect(fn () => app(AssignTeacher::class)->handle($this->group, $this->first->fresh(), $this->world->admin, 'x'))->toThrow(ValidationException::class);

    Notification::assertNothingSent();
});

it('VC-06 y CE-03: la campana sale siempre y el correo solo con su envío encendido', function (bool $on) {
    Notification::swap(new ChannelManager(app()));
    $on && mailDispatchOn('staffing.teacher_assignment_changed');
    $this->first->update(['institutional_email' => 'docente.uno@cdjuarez.tecnm.mx']);
    $user = User::query()->findOrFail($this->first->user_id);
    $notice = new TeacherAssignmentChanged(true, 'A', 'Materia', null, $this->world->term->id, $this->group->modality_id, false);

    expect($notice->via($user))->toBe(['database', 'mail']);

    $user->notify($notice);

    $mails = app('mail.manager')->mailer()->getSymfonyTransport()->messages()
        ->filter(fn (SentMessage $message): bool => $message->getOriginalMessage()->getTo()[0]->getAddress() === 'docente.uno@cdjuarez.tecnm.mx');

    expect($mails)->toHaveCount($on ? 1 : 0)
        ->and(DatabaseNotification::query()->where('notifiable_id', $user->id)->where('type', TeacherAssignmentChanged::class)->count())->toBe(1);
})->with(['encendido' => true, 'apagado' => false]);

it('VC-06: si el aviso falla, la asignación y el quitar se guardan igual', function () {
    $dispatcher = Mockery::mock(Dispatcher::class);
    $dispatcher->shouldReceive('send')->andThrow(new RuntimeException('correo caído'));
    app()->instance(Dispatcher::class, $dispatcher);

    app(AssignTeacher::class)->handle($this->group, $this->first, $this->world->admin, 'Motivo de prueba');
    expect($this->group->fresh()->teacher_id)->toBe($this->first->id);

    app(UnassignTeacher::class)->handle($this->group->fresh(), $this->world->admin, 'Ya no puede');
    expect($this->group->fresh()->teacher_id)->toBeNull();
});

it('VC-06: con el aviso apagado en la llamada (paquetes, importadores, demostración) no sale ninguno', function () {
    app(AssignTeacher::class)->handle($this->group, $this->first, $this->world->admin, 'Motivo de prueba', notify: false);
    app(AssignTeacher::class)->handle($this->group->fresh(), $this->second, $this->world->admin, 'Cambio', notify: false);
    app(UnassignTeacher::class)->handle($this->group->fresh(), $this->world->admin, 'Ya no puede', notify: false);

    Notification::assertNothingSent();
});

it('VC-06: al reemplazar, el docente anterior no ve como motivo el texto genérico de la selección', function () {
    $this->world->selection->update(['status' => SelectionStatus::Running]);
    app(AssignTeacher::class)->handle($this->group, $this->first, $this->world->admin, 'Motivo de prueba');
    Notification::fake();

    app(AssignTeacher::class)->handle($this->group->fresh(), $this->second, $this->world->admin);

    $body = assignmentNoticesTo($this->first)[0]->message($this->first->user)->body;

    expect($body)->toContain('otro docente')->not->toContain('Motivo');
});

it('VC-06: al reemplazar con un motivo escrito, el docente anterior lo ve', function () {
    app(AssignTeacher::class)->handle($this->group, $this->first, $this->world->admin, 'Motivo de prueba');
    Notification::fake();

    app(AssignTeacher::class)->handle($this->group->fresh(), $this->second, $this->world->admin, 'Cambio de plan');

    expect(assignmentNoticesTo($this->first)[0]->message($this->first->user)->body)->toContain('Motivo: Cambio de plan');
});

it('VC-06 y SEL-27: al docente que carga el jefe no le avisa nada, ni por la campana', function (bool $live) {
    $this->first->update(['loaded_by_head' => true]);

    if ($live) {
        $this->world->selection->update(['status' => SelectionStatus::Running]);
        $this->world->entryOf($this->first)->update(['loaded_by_head' => true, 'slot_starts_at' => null, 'slot_ends_at' => null]);
    }

    app(AssignTeacher::class)->handle($this->group, $this->first->fresh(), $this->world->admin, 'Motivo de prueba');
    app(UnassignTeacher::class)->handle($this->group->fresh(), $this->world->admin, 'Ya no puede');

    Notification::assertNothingSentTo($this->first->user);
})->with([
    'con su renglón en la selección viva' => [true],
    'sin selección viva, por su ficha' => [false],
]);

it('VC-06 y SEL-27: con elección previa en la selección viva gana la elección previa y sí se le avisa', function () {
    $this->first->update(['loaded_by_head' => true]);
    $this->world->selection->update(['status' => SelectionStatus::Running]);
    $this->world->entryOf($this->first)->update(['loaded_by_head' => true, 'prior_choice_at' => now()]);

    app(AssignTeacher::class)->handle($this->group, $this->first->fresh(), $this->world->admin, 'Motivo de prueba');

    expect(assignmentNoticesTo($this->first))->toHaveCount(1);
});

it('VC-06 y SEL-27: al reemplazar al docente que carga el jefe solo se avisa al nuevo', function () {
    $this->world->selection->update(['status' => SelectionStatus::Running]);
    $this->world->entryOf($this->first)->update(['loaded_by_head' => true, 'slot_starts_at' => null, 'slot_ends_at' => null]);
    app(AssignTeacher::class)->handle($this->group, $this->first, $this->world->admin, 'Motivo de prueba');
    Notification::fake();

    app(AssignTeacher::class)->handle($this->group->fresh(), $this->second, $this->world->admin, 'Cambio de plan');

    Notification::assertNothingSentTo($this->first->user);
    expect(assignmentNoticesTo($this->second))->toHaveCount(1);
});

it('VC-06: si la asignación vigente ya era del mismo docente no se le avisa que perdió el grupo', function () {
    app(AssignTeacher::class)->handle($this->group, $this->first, $this->world->admin, 'Motivo de prueba');
    Notification::fake();
    $this->group->newQuery()->whereKey($this->group->id)->update(['teacher_id' => null]);

    app(AssignTeacher::class)->handle($this->group->fresh(), $this->first, $this->world->admin, 'Motivo de prueba');

    expect(assignmentNoticesTo($this->first))->toHaveCount(1)
        ->and(assignmentNoticesTo($this->first)[0]->message($this->first->user)->title)->toContain('Te asignaron');
});
