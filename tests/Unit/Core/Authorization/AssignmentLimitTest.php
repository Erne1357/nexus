<?php

use App\Modules\Core\Authorization\AssignmentScope;
use App\Modules\Core\Authorization\AuthorizationSnapshots;
use App\Modules\Core\Authorization\UnitTab;
use App\Modules\Core\Authorization\UnitTabs;
use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\Role;

/*
| CO-14 y CO-15: el límite de un nombramiento como dato plano del snapshot cacheado, y las pestañas que da.
*/

it('CO-15: sin límite permite todo; con límite, solo sus claves', function () {
    $free = new AssignmentScope(Role::Personal, null, 'unidad', null, null);
    $limited = new AssignmentScope(Role::Personal, null, 'unidad', null, null, ['core.staff_photo.manage']);

    expect($free->permits('core.login_notice.view'))->toBeTrue()
        ->and($limited->permits('core.staff_photo.manage'))->toBeTrue()
        ->and($limited->permits('core.login_notice.view'))->toBeFalse()
        ->and((new AssignmentScope(Role::Personal, null, 'unidad', null, null, []))->permits('core.staff_photo.manage'))->toBeFalse();
});

it('CO-15: el límite viaja en el snapshot y uno guardado sin él se descarta, nunca se lee como «sin límite»', function () {
    $limited = new AssignmentScope(Role::Personal, null, 'unidad', null, null, ['core.staff_photo.manage']);
    $data = $limited->toArray();

    expect(AssignmentScope::tryFromArray($data))->toEqual($limited)
        ->and(AssignmentScope::tryFromArray(array_diff_key($data, ['permissions' => true])))->toBeNull()
        ->and(AssignmentScope::tryFromArray([...$data, 'permissions' => ['a' => 'core.staff_photo.manage']]))->toBeNull()
        ->and(AssignmentScope::tryFromArray([...$data, 'permissions' => [7]]))->toBeNull()
        ->and(AuthorizationSnapshots::FORMAT)->toBe(4);
});

it('CO-14: una pestaña está dada si todas sus claves están en el límite; el registro rechaza claves repetidas', function () {
    $notices = new UnitTab('login_notices', 'Avisos', 'Crea avisos.', 'o-megaphone', [CorePermission::LoginNoticeView, CorePermission::LoginNoticeManage], 'COMUNICACION');
    $photos = new UnitTab('staff_photos', 'Fotos del personal', 'Sube fotos.', 'o-camera', [CorePermission::StaffPhotoManage], 'COMUNICACION');
    $tabs = new UnitTabs([$notices, $photos]);

    expect($notices->isIn(null))->toBeTrue()
        ->and($notices->isIn(['core.login_notice.view']))->toBeFalse()
        ->and($notices->isIn(['core.login_notice.view', 'core.login_notice.manage']))->toBeTrue()
        ->and($tabs->given('COMUNICACION', ['core.staff_photo.manage']))->toBe([$photos])
        ->and($tabs->forUnit('RECURSOS-HUMANOS'))->toBe([])
        ->and(fn () => new UnitTabs([$photos, $photos]))->toThrow(LogicException::class)
        ->and(fn () => new UnitTabs([$photos, new UnitTab('more_photos', 'Más fotos', 'Sube fotos.', 'o-camera', [CorePermission::StaffPhotoManage], 'COMUNICACION')]))
        ->toThrow(LogicException::class, 'comparten un permiso');
});
