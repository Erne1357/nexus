<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\User;
use App\Modules\Students\Enums\StudentsPermission;

/*
| CO-14 y CO-15 en el navegador: la jefa de Comunicación le deja a una persona dos pestañas desde «Editar pestañas», y
| quien tiene solo «Fotos de alumnos» ve solo esa entrada en su menú.
*/

beforeEach(function () {
    departmentHeadFocus(false);

    communicationHead(['username' => 'jefacom', 'name' => 'Carla Comunicación']);
    $this->sara = communicationStaff(['username' => 'saracom', 'name' => 'Sara Soto']);
});

function signInToCommunication(string $username)
{
    return visit('/login')
        ->fill('username', $username)
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto');
}

it('CO-14: la jefa deja a una persona con dos pestañas y la lista lo muestra', function () {
    $assignment = RoleAssignment::query()->where('user_id', $this->sara->id)->sole();

    signInToCommunication('jefacom')
        ->navigate('/comunicacion/personal')
        ->assertSee('Sara Soto')
        ->click('@staff-edit-tabs')
        ->assertSee('Editar pestañas')
        ->click('[data-testid="tab-option-staff_photos"] input')
        ->click('[data-testid="tab-option-credential_requests"] input')
        ->click('[data-testid="tab-option-login_shortcuts"] input')
        ->click('@tabs-save')
        ->assertSee('Pestañas guardadas')
        ->assertNoJavaScriptErrors();

    expect($assignment->fresh()->permission_limit)->toBe(['students.photo.manage', 'core.login_notice.view', 'core.login_notice.manage']);
});

it('CO-15: quien solo tiene «Fotos de alumnos» ve solo esa entrada de Comunicación en su menú', function () {
    RoleAssignment::query()->where('user_id', $this->sara->id)->update(['permission_limit' => json_encode([StudentsPermission::PhotoManage->value])]);

    signInToCommunication('saracom')
        ->click('@hare')
        ->assertScript('document.querySelector(\'#nexus-menu a[data-label="Fotos de alumnos"]\') !== null')
        ->assertScript('document.querySelector(\'#nexus-menu a[data-label="Fotos del personal"]\') === null')
        ->assertScript('document.querySelector(\'#nexus-menu a[data-label="Avisos y atajos"]\') === null')
        ->assertNoJavaScriptErrors();

    expect(User::find($this->sara->id)->roleAssignments()->sole()->role)->toBe(Role::Personal);
});
