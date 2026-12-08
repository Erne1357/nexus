<?php

use App\Modules\Core\Enums\CorePermission;
use App\Modules\Core\Enums\OrgUnitKind;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\StaffUnitMembership;
use App\Modules\Core\Models\User;
use App\Modules\Students\Enums\StudentsPermission;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| CO-14 (confirmado el 8 de diciembre de 2026: la jefa da permisos por pestaña, a tres personas en pestañas distintas;
| la forma de la pantalla y los detalles, supuesto por confirmar): «Personal» muestra las pestañas de cada persona en
| chips, «Editar pestañas» las cambia en un cajón y «Nombrar» pide al menos una. La jefa solo da lo que ella tiene en su
| unidad y el puesto concede; «Personal» nunca se reparte. CO-15: la persona ve en su menú y abre solo sus pestañas.
*/

beforeEach(function () {
    departmentHeadFocus(false);

    $this->unit = communicationUnit();
    $this->head = communicationHead(['name' => 'Carla Comunicación']);
    $this->pablo = User::factory()->create(['name' => 'Pablo Pérez', 'username' => 'PEPP800101AAA']);
    StaffUnitMembership::factory()->create(['user_id' => $this->pablo->id, 'org_unit_id' => $this->unit->id]);
});

/**
 * Un nombramiento de personal de área de Comunicación con ese límite, para una persona nueva con ese nombre.
 *
 * @param  list<string>|null  $limit
 */
function staffAssignment(string $name, ?array $limit): RoleAssignment
{
    return RoleAssignment::factory()->create([
        'user_id' => User::factory()->create(['name' => $name])->id,
        'role' => Role::Personal,
        'org_unit_id' => communicationUnit()->id,
        'permission_limit' => $limit,
    ]);
}

it('CO-14: la lista muestra las pestañas de cada persona; sin límite, todas; con una lista vacía, «Sin pestañas»', function () {
    $mariana = staffAssignment('Mariana Rivera', [StudentsPermission::PhotoManage->value, StudentsPermission::CredentialRequestManage->value]);
    $andres = staffAssignment('Andrés Galván', null);
    $luis = staffAssignment('Luis Saucedo', []);

    $dom = domOf(Livewire::actingAs($this->head)->test('communication::pages.staff'));
    $chips = fn (RoleAssignment $assignment): string => textOf($dom->querySelector('[wire\\:key="staff-'.$assignment->id.'"] [data-testid="staff-tabs"]'));

    expect($chips($mariana))->toBe('Fotos de alumnos Solicitudes de credencial')
        ->and($chips($andres))->toBe('Fotos de alumnos Fotos del personal Solicitudes de credencial Avisos Atajos')
        ->and($chips($luis))->toBe('Sin pestañas')
        ->and(textOf($dom->querySelector('[data-testid="staff-footer"]')))->toContain('3 personas · 3 vigentes');
});

it('CO-14: «Nombrar» no marca ninguna pestaña de inicio y pide al menos una; guarda solo las elegidas', function () {
    $page = Livewire::actingAs($this->head)->test('communication::pages.staff')
        ->call('openAppoint')
        ->assertSet('tabs', [])
        ->call('choosePerson', $this->pablo->id)
        ->call('appoint')
        ->assertHasErrors(['tabs' => 'Elige al menos una pestaña.']);

    expect(RoleAssignment::query()->where('user_id', $this->pablo->id)->exists())->toBeFalse();

    $page->set('tabs', ['student_photos', 'login_notices'])->call('appoint')->assertHasNoErrors();

    expect(RoleAssignment::query()->where('user_id', $this->pablo->id)->sole()->permission_limit)
        ->toBe([StudentsPermission::PhotoManage->value, CorePermission::LoginNoticeView->value, CorePermission::LoginNoticeManage->value]);
});

it('CO-14: «Personal» sale deshabilitada y no se reparte ni con la clave armada a mano', function () {
    $page = Livewire::actingAs($this->head)->test('communication::pages.staff')->call('openAppoint');
    $personal = domOf($page)->querySelector('[data-testid="tab-option-personal"] input');

    expect($personal->hasAttribute('disabled'))->toBeTrue();

    $page->call('choosePerson', $this->pablo->id)
        ->set('tabs', ['personal', 'unit_staff'])
        ->call('appoint')
        ->assertHasErrors(['tabs' => 'Esa pestaña no existe.']);

    $sara = staffAssignment('Sara Soto', [StudentsPermission::PhotoManage->value]);

    Livewire::actingAs($this->head)->test('communication::pages.staff')
        ->call('openTabs', $sara->id)
        ->set('editTabs', ['student_photos', 'personal'])
        ->call('saveTabs')
        ->assertHasErrors(['editTabs' => 'Esa pestaña no existe.']);

    expect($sara->fresh()->permission_limit)->toBe([StudentsPermission::PhotoManage->value])
        ->and(RoleAssignment::query()->where('user_id', $this->pablo->id)->exists())->toBeFalse();
});

it('CO-14: «Editar pestañas» abre el cajón con las de la persona, guarda con bitácora y puede dejarla sin pestañas', function () {
    $sara = staffAssignment('Sara Soto', [StudentsPermission::PhotoManage->value]);

    $page = Livewire::actingAs($this->head)->test('communication::pages.staff')
        ->call('openTabs', $sara->id)
        ->assertSet('showTabs', true)
        ->assertSet('editTabs', ['student_photos'])
        ->assertSee('Editar pestañas')
        ->set('editTabs', ['staff_photos', 'login_shortcuts'])
        ->call('saveTabs')
        ->assertHasNoErrors()
        ->assertSet('showTabs', false);

    expect($sara->fresh()->permission_limit)->toBe([CorePermission::StaffPhotoManage->value, CorePermission::LoginShortcutView->value, CorePermission::LoginShortcutManage->value])
        ->and(lastToastOf($page)['title'])->toBe('Pestañas guardadas')
        ->and(Activity::query()->where('subject_id', $sara->user_id)->latest('id')->first()->description)->toBe('Cambió las pestañas de Sara Soto: Fotos del personal, Atajos');

    $page->call('openTabs', $sara->id)->set('editTabs', [])->call('saveTabs')->assertHasNoErrors();

    expect($sara->fresh()->permission_limit)->toBe([])
        ->and(textOf(domOf($page)->querySelector('[wire\\:key="staff-'.$sara->id.'"] [data-testid="staff-tabs"]')))->toBe('Sin pestañas');
});

it('CO-14: la jefa no da lo que ella no tiene: la casilla sale deshabilitada con su motivo y la petición armada se rechaza', function () {
    positionOnlyWith(Role::JefeDepartamento, [CorePermission::UnitStaffAppoint, StudentsPermission::PhotoManage]);
    $sara = staffAssignment('Sara Soto', [StudentsPermission::PhotoManage->value]);

    $page = Livewire::actingAs($this->head)->test('communication::pages.staff')->call('openTabs', $sara->id);
    $dom = domOf($page);

    expect($dom->querySelector('[data-testid="tab-option-staff_photos"] input')->hasAttribute('disabled'))->toBeTrue()
        ->and(textOf($dom->querySelector('[data-testid="tab-option-staff_photos"]')))->toContain('No la tienes en tu unidad.')
        ->and($dom->querySelector('[data-testid="tab-option-student_photos"] input')->hasAttribute('disabled'))->toBeFalse();

    $page->set('editTabs', ['student_photos', 'staff_photos'])->call('saveTabs')->assertHasErrors(['editTabs']);

    expect($page->errors()->first('editTabs'))->toBe('No puedes dar «Fotos del personal»: No la tienes en tu unidad.')
        ->and($sara->fresh()->permission_limit)->toBe([StudentsPermission::PhotoManage->value]);
});

it('CO-15: quien solo tiene «Fotos de alumnos» ve solo esa entrada del menú y no abre las demás pestañas', function () {
    $sara = staffAssignment('Sara Soto', [StudentsPermission::PhotoManage->value])->user;

    expect(communicationMenuOf($sara))->toBe(['Fotos de alumnos']);

    $this->actingAs($sara)->get(route('communication.student-photos'))->assertOk();

    foreach (['communication.staff-photos', 'communication.credential-requests', 'communication.staff', 'core.login-content'] as $route) {
        $this->actingAs($sara)->get(route($route))->assertForbidden();
    }
});

it('CO-15: con solo «Avisos» ve «Avisos y atajos» sin la pestaña de atajos', function () {
    $sara = staffAssignment('Sara Soto', [CorePermission::LoginNoticeView->value, CorePermission::LoginNoticeManage->value])->user;

    expect(communicationMenuOf($sara))->toBe(['Avisos y atajos']);

    $dom = domOf($this->actingAs($sara)->get(route('core.login-content'))->assertOk());

    expect($dom->querySelector('[data-testid="tab-notices"]'))->not->toBeNull()
        ->and($dom->querySelector('[data-testid="tab-shortcuts"]'))->toBeNull();
});

it('CO-14: la jefa de otra unidad, el personal y la jefa sobre otra unidad no editan pestañas', function () {
    $sara = staffAssignment('Sara Soto', [StudentsPermission::PhotoManage->value]);
    $hr = OrgUnit::factory()->create(['code' => 'RECURSOS-HUMANOS', 'name' => 'Departamento de Recursos Humanos', 'kind' => OrgUnitKind::Departamento]);
    $hrHead = User::factory()->withRole(Role::JefeDepartamento, ['org_unit_id' => $hr->id])->create();
    $hrStaff = RoleAssignment::factory()->create(['user_id' => User::factory()->create()->id, 'role' => Role::Personal, 'org_unit_id' => $hr->id]);

    foreach ([$hrHead, $sara->user] as $user) {
        Livewire::actingAs($user)->test('communication::pages.staff')->assertForbidden();
    }

    // Sobre una página que abrió la jefa, guardar se niega si después llega otro.
    $page = Livewire::actingAs($this->head)->test('communication::pages.staff')->call('openTabs', $sara->id)->set('editTabs', []);
    $this->actingAs($hrHead);
    $page->call('saveTabs')->assertForbidden();

    // La jefa no edita al personal de otra unidad ni un nombramiento de otro puesto, ni con el id armado a mano.
    Livewire::actingAs($this->head)->test('communication::pages.staff')->call('openTabs', $hrStaff->id)->assertNotFound();
    Livewire::actingAs($this->head)->test('communication::pages.staff')->call('openTabs', RoleAssignment::query()->where('user_id', $this->head->id)->sole()->id)->assertNotFound();

    expect($sara->fresh()->permission_limit)->toBe([StudentsPermission::PhotoManage->value])
        ->and($hrStaff->fresh()->permission_limit)->toBeNull();
});

it('CO-14: el admin ve y cambia las pestañas desde la ficha de «Personas y puestos»; el directivo solo las ve', function () {
    $sara = staffAssignment('Sara Soto', null);
    $admin = User::factory()->admin()->create();

    $page = Livewire::actingAs($admin)->test('core::pages.person', ['user' => $sara->user_id]);

    expect(textOf(domOf($page)->querySelector('[data-testid="assignment-tabs"]')))->toContain('Fotos de alumnos Fotos del personal Solicitudes de credencial Avisos Atajos');

    $page->call('openTabs', $sara->id)
        ->assertSet('editTabs', ['student_photos', 'staff_photos', 'credential_requests', 'login_notices', 'login_shortcuts'])
        ->set('editTabs', ['credential_requests'])
        ->call('saveTabs')
        ->assertHasNoErrors();

    expect($sara->fresh()->permission_limit)->toBe([StudentsPermission::CredentialRequestManage->value])
        ->and(textOf(domOf($page)->querySelector('[data-testid="assignment-tabs"]')))->toContain('Solicitudes de credencial')
        ->and(lastToastOf($page)['title'])->toBe('Pestañas guardadas');

    // Otro puesto no lleva pestañas.
    $headAssignment = RoleAssignment::query()->where('user_id', $this->head->id)->sole();
    Livewire::actingAs($admin)->test('core::pages.person', ['user' => $this->head->id])->call('openTabs', $headAssignment->id)->assertNotFound();

    $directivo = User::factory()->withRole(Role::Directivo)->create();
    $readOnly = Livewire::actingAs($directivo)->test('core::pages.person', ['user' => $sara->user_id]);

    expect(textOf(domOf($readOnly)->querySelector('[data-testid="assignment-tabs"]')))->toContain('Solicitudes de credencial')
        ->and(domOf($readOnly)->querySelector('[data-testid="edit-tabs-'.$sara->id.'"]'))->toBeNull();

    $readOnly->call('openTabs', $sara->id)->assertForbidden();

    // El personal de área de una unidad que no reparte pestañas no las muestra ni se le editan: conserva todo su puesto.
    $hr = OrgUnit::factory()->create(['code' => 'RECURSOS-HUMANOS', 'name' => 'Departamento de Recursos Humanos', 'kind' => OrgUnitKind::Departamento]);
    $hrStaff = RoleAssignment::factory()->create(['user_id' => User::factory()->create()->id, 'role' => Role::Personal, 'org_unit_id' => $hr->id]);
    $hrPage = Livewire::actingAs($admin)->test('core::pages.person', ['user' => $hrStaff->user_id]);

    expect(domOf($hrPage)->querySelector('[data-testid="assignment-tabs"]'))->toBeNull();

    $hrPage->call('openTabs', $hrStaff->id)->assertNotFound();

    expect($hrStaff->fresh()->permission_limit)->toBeNull();
});
