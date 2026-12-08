<?php

use App\Modules\Academic\Enums\AcademicPermission;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\Core\Actions\UpdateSetting;
use App\Modules\Core\Authorization\AcademicLoadVisibility;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\PermissionRegistry;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Staffing\Actions\ChangeRequests\RequestChange;
use App\Modules\Staffing\Enums\ChangeRequestKind;
use App\Modules\Staffing\Enums\ChangeRequestStatus;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\ChangeRequest;
use App\Modules\Staffing\Queries\MyChangeRequestsQuery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/ChangeRequestScreensSupport.php';

/*
| «Mis solicitudes» y «Solicitar cambio» en Mi carga (tarea 3.11, maqueta C): el docente pide un cambio de horario o de
| salón en un grupo suyo con la carga del departamento en Asignación o Ajustes; una solicitud abierta por grupo
| (confirmado el 7 de noviembre de 2026).
*/

/**
 * Cómo viene el radio del grupo en el modal: 'enabled', 'disabled' o 'missing'.
 */
function crOption(Testable $page, string $groupId): string
{
    $option = domOf($page->html())->querySelector('input[name="request-group"][value="'.$groupId.'"]');

    return $option === null ? 'missing' : ($option->hasAttribute('disabled') ? 'disabled' : 'enabled');
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 10:00', 'America/Ciudad_Juarez'));
    $this->w = crWorld();
    $this->group = crGroup($this->w, '1A', 'Fundamentos de Programación', $this->w->sc, $this->w->isc, $this->w->teacher);
});

it('lista sus solicitudes con grupo, tipo, lo que propuso, estado, fecha y el comentario del jefe al rechazarla', function () {
    $other = crGroup($this->w, '3B', 'Estructura de Datos', $this->w->sc, $this->w->isc, $this->w->teacher);
    crRequest($this->group, $this->w->teacherUser, 'pending', ['proposed' => ['description' => 'Martes y jueves de 10 a 12'], 'created_at' => '2026-11-05 10:00']);
    crRequest($other, $this->w->teacherUser, 'rejected', ['kind' => 'room', 'proposed' => ['description' => 'Un laboratorio de cómputo'], 'decision_comment' => 'No hay laboratorio libre en ese horario.', 'created_at' => '2026-11-02 10:00']);
    crRequest(crGroup($this->w, '5A', 'Redes', $this->w->sc, $this->w->isc, $this->w->otherTeacher), $this->w->otherTeacherUser, 'pending', ['proposed' => ['description' => 'Solicitud de otro docente']]);

    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->assertSeeHtml('data-testid="my-requests"')
        ->assertSeeInOrder(['Mis solicitudes', 'Fundamentos de Programación', '1A', 'Horario', 'Martes y jueves de 10 a 12', 'Pendiente', '5 nov. 2026'])
        ->assertSeeInOrder(['Estructura de Datos', '3B', 'Salón', 'Un laboratorio de cómputo', 'Rechazada', 'No hay laboratorio libre en ese horario.', '2 nov. 2026'])
        ->assertDontSee('Solicitud de otro docente');
});

it('LV-02: la materia de cada solicitud es x-core::subject-link y se resuelve sin consultas sueltas', function () {
    crRequest($this->group, $this->w->teacherUser, 'pending', ['proposed' => ['description' => 'Martes y jueves de 10 a 12']]);

    $page = Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load');
    $subject = domOf($page->html())->querySelector('[data-testid="my-requests"] [data-entity="subject"]');

    expect($subject)->not->toBeNull()
        ->and(textOf($subject))->toBe('Fundamentos de Programación')
        ->and(app(EntityLinkUrls::class)->unprimed())->toBe(0);
});

it('sin solicitudes dice que todavía no ha pedido cambios', function () {
    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->assertSee('Todavía no has pedido cambios en este periodo.');
});

it('un solo botón abre el modal, se elige el grupo y envía la solicitud de horario', function () {
    $page = Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->assertDontSeeHtml('data-testid="request-groups"')
        ->assertSeeHtml('data-testid="request-change"')
        ->call('openRequest')
        ->assertSet('showRequest', true)
        ->assertSet('requestGroupId', $this->group->id);

    expect(crOption($page, $this->group->id))->toBe('enabled');

    $page
        ->assertSee('Solicitar cambio')
        ->assertSet('proposedSessions', [
            ['day' => '1', 'starts_at' => '07:00', 'ends_at' => '09:00'],
            ['day' => '3', 'starts_at' => '07:00', 'ends_at' => '09:00'],
        ])
        ->set('requestKind', 'schedule')
        ->set('proposal', 'Martes y jueves de 10:00 a 12:00')
        ->set('reason', 'Los lunes atiendo residencias en Campus I.')
        ->call('sendRequest')
        ->assertHasNoErrors()
        ->assertSet('showRequest', false);

    $request = ChangeRequest::query()->sole();
    expect($request->group_id)->toBe($this->group->id)
        ->and($request->kind)->toBe(ChangeRequestKind::Schedule)
        ->and($request->status)->toBe(ChangeRequestStatus::Pending)
        ->and($request->teacher_id)->toBe($this->w->teacher->id)
        ->and($request->proposed['description'])->toBe('Martes y jueves de 10:00 a 12:00')
        ->and($request->proposed['sessions'])->toHaveCount(2)
        ->and($request->reason)->toBe('Los lunes atiendo residencias en Campus I.');
});

it('envía una solicitud de salón', function () {
    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->call('openRequest', $this->group->id)
        ->set('requestKind', 'room')
        ->set('proposal', 'Un laboratorio de cómputo')
        ->set('reason', 'Las prácticas necesitan equipo.')
        ->call('sendRequest')
        ->assertHasNoErrors();

    expect(ChangeRequest::query()->sole()->kind)->toBe(ChangeRequestKind::Room);
});

it('el grupo es obligatorio', function () {
    crGroup($this->w, '3B', 'Estructura de Datos', $this->w->sc, $this->w->isc, $this->w->teacher);

    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->call('openRequest')
        ->assertSet('requestGroupId', '')
        ->set('proposal', 'Martes de 10 a 12')
        ->set('reason', 'Motivo')
        ->call('sendRequest')
        ->assertHasErrors(['requestGroupId' => 'required'])
        ->assertSee('Elige el grupo.');

    expect(ChangeRequest::query()->count())->toBe(0);
});

it('el motivo es obligatorio', function () {
    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->call('openRequest', $this->group->id)
        ->set('proposal', 'Martes de 10 a 12')
        ->set('reason', '   ')
        ->call('sendRequest')
        ->assertHasErrors(['reason' => 'required'])
        ->assertSet('showRequest', true)
        ->assertSee('Escribe el motivo del cambio.');

    expect(ChangeRequest::query()->count())->toBe(0);
});

it('lo que propone es obligatorio y el tipo debe ser horario o salón', function () {
    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->call('openRequest', $this->group->id)
        ->set('requestKind', 'otro')
        ->set('proposal', '')
        ->set('reason', 'Motivo')
        ->call('sendRequest')
        ->assertHasErrors(['proposal' => 'required', 'requestKind']);

    expect(ChangeRequest::query()->count())->toBe(0);
});

it('con una solicitud abierta en el grupo, su bloque lleva la insignia y su opción queda deshabilitada con el motivo', function () {
    $other = crGroup($this->w, '3B', 'Estructura de Datos', $this->w->sc, $this->w->isc, $this->w->teacher);
    crRequest($this->group, $this->w->teacherUser, 'approved');

    $page = Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->assertSeeHtml('data-testid="request-open-'.$this->group->id.'"')
        ->assertSee('Solicitud aprobada')
        ->call('openRequest')
        ->assertSet('requestGroupId', $other->id)
        ->assertSee('Solicitud abierta');

    expect(crOption($page, $this->group->id))->toBe('disabled');
});

it('con una solicitud abierta en cada grupo, el botón queda deshabilitado con su motivo', function () {
    crRequest($this->group, $this->w->teacherUser, 'pending');

    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->assertSeeHtml('data-testid="request-change" disabled')
        ->assertSee('Ya tienes una solicitud abierta en cada uno de tus grupos.');
});

it('no abre el modal ni envía con una solicitud abierta en el grupo', function () {
    crRequest($this->group, $this->w->teacherUser, 'pending');

    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->call('openRequest', $this->group->id)
        ->assertSet('showRequest', false);

    expect(ChangeRequest::query()->count())->toBe(1);
});

it('tras una rechazada o aplicada puede pedir otra en el mismo grupo', function () {
    crRequest($this->group, $this->w->teacherUser, 'rejected');
    crRequest($this->group, $this->w->teacherUser, 'applied');

    $page = Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->assertDontSeeHtml('data-testid="request-change" disabled')
        ->call('openRequest', $this->group->id)
        ->assertSet('showRequest', true);

    expect(crOption($page, $this->group->id))->toBe('enabled');
});

it('con la carga fuera de Asignación y Ajustes el botón queda deshabilitado y dice por qué', function (LoadStatus $status) {
    $this->w->scLoad->update(['status' => $status]);

    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->assertSeeHtml('data-testid="request-change" disabled')
        ->assertSee('La carga está en '.$status->label().': los cambios se piden en Asignación o Ajustes.')
        ->call('openRequest', $this->group->id)
        ->assertForbidden();
})->with([LoadStatus::Proposed, LoadStatus::Closed, LoadStatus::Published]);

it('con la carga en Ajustes sí ofrece el botón', function () {
    $this->w->scLoad->update(['status' => LoadStatus::Adjusting]);

    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->assertSeeHtml('data-testid="request-change"')
        ->assertDontSeeHtml('data-testid="request-change" disabled');
});

it('sin el permiso de pedir no ve el botón ni puede abrir el modal', function () {
    // Academic declara sus permisos porque Mi carga enlaza la materia de cada bloque al catálogo (LV-02) y pregunta por ellos.
    app()->instance(PermissionRegistry::class, PermissionRegistry::fromDeclarations([StaffingPermission::class, AcademicPermission::class], [
        Role::Docente->value => [StaffingPermission::OfferView, StaffingPermission::MyLoadView],
    ], []));
    app()->forgetScopedInstances();

    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->assertDontSeeHtml('data-testid="request-change"')
        ->call('openRequest', $this->group->id)
        ->assertForbidden();
});

it('un grupo que no es suyo no se puede pedir desde Mi carga', function () {
    $foreign = crGroup($this->w, '5A', 'Redes', $this->w->sc, $this->w->isc, $this->w->otherTeacher);

    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->call('openRequest')
        ->assertDontSeeHtml('value="'.$foreign->id.'"')
        ->set('requestGroupId', $foreign->id)
        ->set('proposal', 'Martes de 10 a 12')
        ->set('reason', 'Motivo')
        ->call('sendRequest')
        ->assertNotFound();

    expect(ChangeRequest::query()->count())->toBe(0);
});

it('la consulta de sus solicitudes hace un número constante de consultas', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(MyChangeRequestsQuery::class)->forTeacher($this->w->teacher, (string) $this->w->teacherUser->id, $this->w->term);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    crRequest($this->group, $this->w->teacherUser, 'pending');
    $few = $count();

    foreach (range(1, 6) as $n) {
        $group = crGroup($this->w, "G{$n}", "Materia {$n}", $n % 2 === 0 ? $this->w->sc : $this->w->cb, $this->w->isc, $this->w->teacher);
        crRequest($group, $this->w->teacherUser, $n % 2 === 0 ? 'rejected' : 'pending');
    }

    expect($count())->toBe($few)->toBeLessThanOrEqual(6);
});

/**
 * El admin oculta o muestra la carga académica (MN-05).
 */
function crSetLoadVisible(bool $visible): void
{
    app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get(AcademicLoadVisibility::SETTING), $visible);
}

it('MN-05: con la carga oculta Mi carga es de solo lectura: sin botón ni modal, con su línea, y el servidor rechaza pedir', function () {
    crSetLoadVisible(false);

    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->assertDontSeeHtml('data-testid="request-change"')
        ->assertDontSeeHtml('data-testid="request-modal"')
        ->assertSee('Las solicitudes de cambio no están disponibles por ahora.')
        ->assertSee('Mis solicitudes');

    $open = fn () => Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load');

    $open()->call('openRequest')->assertForbidden();
    $open()->call('openRequest', groupId: $this->group->id)->assertForbidden();
    $open()->set('requestGroupId', $this->group->id)->set('proposal', 'Martes de 10 a 12')->set('reason', 'Motivo')->call('sendRequest')->assertForbidden();

    $this->actingAs($this->w->teacherUser);
    app(Actor::class)->refresh();

    expect(fn () => app(RequestChange::class)->handle($this->group, $this->w->teacherUser, ChangeRequestKind::Schedule, 'Martes de 10 a 12', 'Motivo'))
        ->toThrow(HttpException::class)
        ->and(ChangeRequest::query()->count())->toBe(0);
});

it('MN-05: con la carga visible el botón aparece, sin la línea, y la Action crea la solicitud', function () {
    Livewire::actingAs($this->w->teacherUser)->test('staffing::pages.my-load')
        ->assertSeeHtml('data-testid="request-change"')
        ->assertDontSee('Las solicitudes de cambio no están disponibles por ahora.');

    $this->actingAs($this->w->teacherUser);
    app(Actor::class)->refresh();
    app(RequestChange::class)->handle($this->group, $this->w->teacherUser, ChangeRequestKind::Schedule, 'Martes de 10 a 12', 'Motivo');

    expect(ChangeRequest::query()->count())->toBe(1);
});
