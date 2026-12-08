<?php

use App\Modules\Core\Actions\AppointRole;
use App\Modules\Core\Actions\SetAssignmentPermissions;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\AuthorizationSnapshots;
use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\User;
use App\Modules\Students\Enums\StudentsPermission;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| CO-14 y CO-15 (confirmado el 8 de diciembre de 2026 que la jefa da pestañas por persona; el mecanismo, supuesto por
| confirmar): `role_assignments.permission_limit` deja a un nombramiento de personal de área solo esos permisos de su
| puesto. Nulo es todo lo del puesto. Lo aplica Actor::contributing(), así que vale para allows(), allowsAny(),
| constrain() y rolesAllowing(). El límite solo resta.
*/

beforeEach(function () {
    $this->unit = communicationUnit();
});

/**
 * El contexto de `$user` como en su siguiente petición: instancias por petición nuevas y el usuario leído de la base.
 */
function limitedActorOf(User $user): Actor
{
    app()->forgetScopedInstances();
    test()->actingAs(User::find($user->id));

    return app(Actor::class);
}

/**
 * Personal de área de Comunicación con ese límite.
 *
 * @param  list<string>|null  $limit
 */
function communicationStaffWithLimit(?array $limit): User
{
    return User::factory()->withRole(Role::Personal, ['org_unit_id' => communicationUnit()->id, 'permission_limit' => $limit])->create();
}

it('CO-15: con el límite solo tiene esos permisos de su puesto, en el menú, en un objetivo y en quién recibe un aviso', function () {
    $sara = communicationStaffWithLimit([StudentsPermission::PhotoManage->value]);
    $actor = limitedActorOf($sara);
    $target = Target::of(unit: $this->unit->id);

    expect($actor->allowsAny(StudentsPermission::PhotoManage))->toBeTrue()
        ->and($actor->allows(StudentsPermission::PhotoManage, $target))->toBeTrue()
        ->and($actor->allowsAny(CorePermission::StaffPhotoManage))->toBeFalse()
        ->and($actor->allowsAny(CorePermission::LoginNoticeView))->toBeFalse()
        ->and($actor->allowsAny(StudentsPermission::CredentialRequestManage))->toBeFalse()
        ->and($actor->allows(CorePermission::LoginShortcutManage, $target))->toBeFalse()
        ->and($actor->rolesAllowing(StudentsPermission::PhotoManage, $target))->toBe([Role::Personal])
        ->and($actor->rolesAllowing(CorePermission::StaffPhotoManage, $target))->toBe([]);

    $rows = $actor->constrain(User::query(), CorePermission::StaffPhotoManage, ['unit' => fn ($query, array $units) => $query->whereRaw('true')]);

    expect($rows->count())->toBe(0);
});

it('CO-15: sin límite tiene todo lo de su puesto, como los nombramientos de antes y los del admin', function () {
    $actor = limitedActorOf(communicationStaffWithLimit(null));

    expect($actor->allowsAny(StudentsPermission::PhotoManage))->toBeTrue()
        ->and($actor->allowsAny(CorePermission::StaffPhotoManage))->toBeTrue()
        ->and($actor->allowsAny(CorePermission::LoginNoticeManage))->toBeTrue()
        ->and($actor->allowsAny(CorePermission::LoginShortcutView))->toBeTrue()
        ->and($actor->allowsAny(StudentsPermission::CredentialRequestManage))->toBeTrue()
        ->and($actor->allowsAny(CorePermission::UnitStaffAppoint))->toBeFalse();
});

it('CO-15: el límite solo resta: una clave que el puesto no concede no da nada, y una lista vacía deja sin pestañas', function () {
    $actor = limitedActorOf(communicationStaffWithLimit([CorePermission::UnitStaffAppoint->value, CorePermission::AssignmentAppoint->value]));

    expect($actor->allowsAny(CorePermission::UnitStaffAppoint))->toBeFalse()
        ->and($actor->allowsAny(CorePermission::AssignmentAppoint))->toBeFalse();

    $empty = limitedActorOf(communicationStaffWithLimit([]));

    expect($empty->heldRoles())->toBe([Role::Personal])
        ->and($empty->allowsAny(StudentsPermission::PhotoManage))->toBeFalse()
        ->and($empty->allowsAny(CorePermission::StaffPhotoManage))->toBeFalse();
});

it('CO-15: el snapshot en caché guarda el límite y un cambio cuenta desde la siguiente petición', function () {
    $sara = communicationStaffWithLimit([StudentsPermission::PhotoManage->value]);
    $head = communicationHead();

    expect(limitedActorOf($sara)->allowsAny(CorePermission::StaffPhotoManage))->toBeFalse()
        ->and(Cache::get('authz:user:v'.AuthorizationSnapshots::FORMAT.":{$sara->id}:".User::find($sara->id)->authz_version)['scopes'][0]['permissions'])->toBe([StudentsPermission::PhotoManage->value]);

    $assignment = RoleAssignment::query()->where('user_id', $sara->id)->sole();
    app(SetAssignmentPermissions::class)->handle($assignment, ['student_photos', 'staff_photos'], limitedActorOf($head));

    expect(limitedActorOf($sara)->allowsAny(CorePermission::StaffPhotoManage))->toBeTrue()
        ->and(limitedActorOf($sara)->allowsAny(CorePermission::LoginNoticeView))->toBeFalse();
});

it('CO-14: solo el personal de área lleva pestañas: AppointRole y la base lo rechazan en otro puesto', function () {
    $this->actingAs(User::factory()->admin()->create());
    $rosa = User::factory()->create();

    expect(fn () => app(AppointRole::class)->handle($rosa, Role::JefeDepartamento, null, $this->unit, null, CarbonImmutable::today(), permissionLimit: []))
        ->toThrow(ValidationException::class, 'Solo el personal de área lleva pestañas.');

    $assignment = app(AppointRole::class)->handle($rosa, Role::Personal, null, $this->unit, null, CarbonImmutable::today(), permissionLimit: [CorePermission::StaffPhotoManage->value]);

    expect($assignment->fresh()->permission_limit)->toBe([CorePermission::StaffPhotoManage->value])
        ->and(Activity::query()->where('subject_id', $rosa->id)->sole()->attribute_changes['attributes']['permission_limit'] ?? null)->toBe([CorePermission::StaffPhotoManage->value])
        ->and(fn () => RoleAssignment::factory()->create(['role' => Role::JefeDepartamento, 'org_unit_id' => communicationUnit()->id, 'permission_limit' => []]))
        ->toThrow(QueryException::class, 'role_assignments_permission_limit_check');
});

it('CO-14: cambiar las pestañas deja bitácora con antes y después; con las mismas no escribe', function () {
    $head = communicationHead();
    $sara = communicationStaffWithLimit(null);
    $assignment = RoleAssignment::query()->where('user_id', $sara->id)->sole();

    expect(app(SetAssignmentPermissions::class)->handle($assignment, ['credential_requests'], limitedActorOf($head)))->toBeTrue()
        ->and($assignment->fresh()->permission_limit)->toBe([StudentsPermission::CredentialRequestManage->value])
        ->and(app(SetAssignmentPermissions::class)->handle($assignment, ['credential_requests'], limitedActorOf($head)))->toBeFalse();

    $log = Activity::query()->where('subject_id', $sara->id)->where('description', 'like', 'Cambió las pestañas%')->sole();

    expect($log->description)->toBe("Cambió las pestañas de {$sara->name}: Solicitudes de credencial")
        ->and($log->properties['before'])->toBe(['Fotos de alumnos', 'Fotos del personal', 'Solicitudes de credencial', 'Avisos', 'Atajos'])
        ->and($log->properties['after'])->toBe(['Solicitudes de credencial']);

    app(SetAssignmentPermissions::class)->handle($assignment, [], limitedActorOf($head));

    expect($assignment->fresh()->permission_limit)->toBe([]);
});

it('CO-14: sin límite y con todas las pestañas marcadas no escribe: sigue siendo todo lo del puesto', function () {
    $sara = communicationStaffWithLimit(null);
    $assignment = RoleAssignment::query()->where('user_id', $sara->id)->sole();
    $all = ['student_photos', 'staff_photos', 'credential_requests', 'login_notices', 'login_shortcuts'];

    expect(app(SetAssignmentPermissions::class)->handle($assignment, $all, limitedActorOf(communicationHead())))->toBeFalse()
        ->and($assignment->fresh()->permission_limit)->toBeNull();
});

it('CO-14: quien no nombra al personal de la unidad no cambia sus pestañas, aunque la llamada llegue', function () {
    $sara = communicationStaffWithLimit([]);
    $assignment = RoleAssignment::query()->where('user_id', $sara->id)->sole();
    $other = communicationStaffWithLimit(null);

    expect(fn () => app(SetAssignmentPermissions::class)->handle($assignment, ['student_photos'], limitedActorOf($other)))
        ->toThrow(ValidationException::class, 'No repartes las pestañas del personal de esta unidad.')
        ->and($assignment->fresh()->permission_limit)->toBe([]);
});

it('CO-14: la jefa no da ni quita lo que ella no tiene en su unidad; lo que ya dio se queda', function () {
    $head = communicationHead();
    $sara = communicationStaffWithLimit([CorePermission::StaffPhotoManage->value]);
    $assignment = RoleAssignment::query()->where('user_id', $sara->id)->sole();
    positionOnlyWith(Role::JefeDepartamento, [CorePermission::UnitStaffAppoint, StudentsPermission::PhotoManage]);

    $jefa = limitedActorOf($head);

    expect($jefa->allowsAny(CorePermission::StaffPhotoManage))->toBeFalse()
        ->and(fn () => app(SetAssignmentPermissions::class)->handle($assignment, ['student_photos'], $jefa))
        ->toThrow(ValidationException::class, 'No puedes quitar «Fotos del personal»: No la tienes en tu unidad.')
        ->and(fn () => app(SetAssignmentPermissions::class)->handle($assignment, ['staff_photos', 'login_notices'], $jefa))
        ->toThrow(ValidationException::class, 'No puedes dar «Avisos»: No la tienes en tu unidad.');

    app(SetAssignmentPermissions::class)->handle($assignment, ['student_photos', 'staff_photos'], $jefa);

    expect($assignment->fresh()->permission_limit)->toBe([StudentsPermission::PhotoManage->value, CorePermission::StaffPhotoManage->value]);
});

it('CO-14: nadie da una pestaña que el puesto Personal de área ya no concede, ni el admin', function () {
    $sara = communicationStaffWithLimit([]);
    $assignment = RoleAssignment::query()->where('user_id', $sara->id)->sole();
    positionOnlyWith(Role::Personal, [StudentsPermission::PhotoManage]);

    $admin = limitedActorOf(User::factory()->admin()->create());

    expect(fn () => app(SetAssignmentPermissions::class)->handle($assignment, ['staff_photos'], $admin))
        ->toThrow(ValidationException::class, 'No puedes dar «Fotos del personal»: El puesto Personal de área ya no la tiene.');

    app(SetAssignmentPermissions::class)->handle($assignment, ['student_photos'], $admin);

    expect($assignment->fresh()->permission_limit)->toBe([StudentsPermission::PhotoManage->value]);
});
