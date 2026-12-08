<?php

use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Actions\AssignTeacher;
use App\Modules\Staffing\Actions\RecordPriorChoice;
use App\Modules\Staffing\Actions\Selection\PickSelectionGroup;
use App\Modules\Staffing\Actions\Selection\ReleaseSelectionGroup;
use App\Modules\Staffing\Actions\UnassignTeacher;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Notifications\TeacherAssignmentChanged;
use App\Modules\Staffing\Rules\SelectionMail;
use App\Modules\Staffing\Rules\TeacherAssignmentMail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Support\Staffing\SelectionWorld;

/*
| VC-06 (decisión delegada por el usuario el 8 de diciembre de 2026; por confirmar): cuando la jefatura asigna, quita o
| reemplaza al docente de un grupo, el docente afectado recibe un aviso por la campana y, si los parámetros lo permiten,
| por su correo institucional. No se avisa lo que hace el docente en su turno ni la elección previa. Nombres ficticios.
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
        ->and($notice->message($this->first->user)->route)->toBe('staffing.my-load');
});

it('VC-06: avisa al docente al que la jefatura le quita el grupo, con el motivo', function () {
    app(AssignTeacher::class)->handle($this->group, $this->first, $this->world->admin, 'Motivo de prueba');
    Notification::fake();

    app(UnassignTeacher::class)->handle($this->group->fresh(), $this->world->admin, 'Ya no puede impartirlo');

    $message = assignmentNoticesTo($this->first)[0]->message($this->first->user);

    expect($message->title)->toContain('Te quitaron')->and($message->body)->toContain('Ya no puede impartirlo');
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

function setAssignmentSetting(string $key, bool $value): void
{
    Setting::query()->updateOrCreate(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => $key], ['value' => $value]);
}

it('VC-06: el correo exige los dos parámetros y la campana sale siempre', function (?string $off, array $channels) {
    $this->first->update(['institutional_email' => 'docente.uno@cdjuarez.tecnm.mx']);
    $user = User::query()->findOrFail($this->first->user_id);
    $notice = new TeacherAssignmentChanged(true, 'A', 'Materia', null, $this->world->term->id, $this->group->modality_id, false);

    expect($notice->via($user))->toBe(['database', 'mail']);

    if ($off !== null) {
        setAssignmentSetting($off, false);
    }

    expect($notice->via($user))->toBe($channels);
})->with([
    'ambos encendidos' => [null, ['database', 'mail']],
    'aviso apagado' => [TeacherAssignmentMail::SETTING, ['database']],
    'correos automáticos apagados' => [SelectionMail::SETTING, ['database']],
]);
