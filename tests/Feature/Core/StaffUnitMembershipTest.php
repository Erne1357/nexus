<?php

use App\Modules\Core\Actions\AddStaffUnitMembership;
use App\Modules\Core\Actions\RemoveStaffUnitMembership;
use App\Modules\Core\Enums\MembershipSource;
use App\Modules\Core\Enums\OrgUnitKind;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\OrgUnit;
use App\Modules\Core\Models\StaffUnitMembership;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\StaffUnitMembershipQuery;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| CO-13 (confirmado el 8 de diciembre de 2026 en que la jefa solo nombra a personal adscrito a su unidad; lo demás,
| supuesto por confirmar): la adscripción del personal a una unidad del organigrama. Sale del SII o del admin, que la
| corrige en la ficha de «Personas y puestos». Quitarla la desactiva; nunca se borra.
*/

beforeEach(function () {
    $this->unit = communicationUnit();
    $this->hr = OrgUnit::factory()->create(['code' => 'RECURSOS-HUMANOS', 'name' => 'Departamento de Recursos Humanos', 'kind' => OrgUnitKind::Departamento]);
    $this->admin = User::factory()->admin()->create();
    $this->rosa = User::factory()->create(['name' => 'Rosa Ruiz', 'username' => 'RURR800101AAA']);
});

it('CO-13: el admin adscribe a una persona a una unidad, a mano y con bitácora; adscribirla otra vez no cambia nada', function () {
    $this->actingAs($this->admin);

    expect(app(AddStaffUnitMembership::class)->handle($this->rosa, $this->unit))->toBeTrue()
        ->and(app(AddStaffUnitMembership::class)->handle($this->rosa, $this->unit))->toBeFalse();

    expect(StaffUnitMembership::query()->sole())
        ->user_id->toBe($this->rosa->id)->org_unit_id->toBe($this->unit->id)->source->toBe(MembershipSource::Manual)->is_active->toBeTrue()
        ->and(Activity::query()->where('subject_id', $this->rosa->id)->pluck('description')->all())->toBe(['Adscribió a Rosa Ruiz a Departamento de Comunicación y Difusión']);
});

it('CO-13: quitar una adscripción la desactiva y volver a agregarla reactiva el mismo renglón', function () {
    $this->actingAs($this->admin);
    $membership = StaffUnitMembership::factory()->fromSii()->create(['user_id' => $this->rosa->id, 'org_unit_id' => $this->unit->id]);

    expect(app(RemoveStaffUnitMembership::class)->handle($membership))->toBeTrue()
        ->and(app(RemoveStaffUnitMembership::class)->handle($membership))->toBeFalse()
        ->and($membership->fresh()->is_active)->toBeFalse();

    app(AddStaffUnitMembership::class)->handle($this->rosa, $this->unit);

    expect(StaffUnitMembership::query()->sole())->id->toBe($membership->id)->is_active->toBeTrue()->source->toBe(MembershipSource::Manual);
});

it('CO-13: no adscribe a un alumno ni a una unidad inactiva, y la base no deja dos renglones de la misma persona y unidad', function () {
    $student = User::factory()->withRole(Role::Alumno)->create();
    $closed = OrgUnit::factory()->create(['is_active' => false]);

    expect(fn () => app(AddStaffUnitMembership::class)->handle($student, $this->unit))->toThrow(ValidationException::class, 'Un alumno no se adscribe a una unidad.')
        ->and(fn () => app(AddStaffUnitMembership::class)->handle($this->rosa, $closed))->toThrow(ValidationException::class, 'La unidad no existe o está inactiva.');

    StaffUnitMembership::factory()->create(['user_id' => $this->rosa->id, 'org_unit_id' => $this->unit->id]);

    expect(fn () => StaffUnitMembership::factory()->create(['user_id' => $this->rosa->id, 'org_unit_id' => $this->unit->id]))->toThrow(QueryException::class, 'staff_unit_memberships_one_per_unit');
});

it('CO-13: adscrito a una unidad es estarlo, activo, en ella o en una de sus oficinas', function () {
    $office = OrgUnit::factory()->create(['code' => 'OF-DIFUSION', 'name' => 'Oficina de Difusión', 'kind' => OrgUnitKind::Oficina, 'parent_id' => $this->unit->id]);
    app()->forgetScopedInstances();
    $beto = User::factory()->create();
    $carla = User::factory()->create();
    $dana = User::factory()->create();
    StaffUnitMembership::factory()->create(['user_id' => $this->rosa->id, 'org_unit_id' => $this->unit->id]);
    StaffUnitMembership::factory()->create(['user_id' => $beto->id, 'org_unit_id' => $office->id]);
    StaffUnitMembership::factory()->inactive()->create(['user_id' => $carla->id, 'org_unit_id' => $this->unit->id]);
    StaffUnitMembership::factory()->create(['user_id' => $dana->id, 'org_unit_id' => $this->hr->id]);

    $ids = app(StaffUnitMembershipQuery::class)->adscribedTo(User::query(), $this->unit)->pluck('id')->sort()->values()->all();

    expect($ids)->toBe(collect([$this->rosa->id, $beto->id])->sort()->values()->all());
});

it('CO-13: el admin agrega y quita la adscripción desde la ficha de la persona', function () {
    $page = Livewire::actingAs($this->admin)->test('core::components.unit-memberships', ['personId' => $this->rosa->id])
        ->assertSee('Sin unidad de adscripción.')
        ->call('add')
        ->assertHasErrors(['unitId'])
        ->set('unitId', $this->unit->id)
        ->call('add')
        ->assertHasNoErrors()
        ->assertSee('Departamento de Comunicación y Difusión')
        ->assertSee('A mano');

    $membership = StaffUnitMembership::query()->sole();

    expect(lastToastOf($page)['title'])->toBe('Adscripción agregada');

    $page->call('confirmRemove', $membership->id)
        ->assertSet('showRemove', true)
        ->assertSee('¿Quitar la adscripción a')
        ->call('remove')
        ->assertSee('Sin unidad de adscripción.');

    expect($membership->fresh()->is_active)->toBeFalse()
        ->and(lastToastOf($page)['title'])->toBe('Adscripción quitada');

    $this->actingAs($this->admin)->get(route('core.people.show', $this->rosa->id))->assertOk()->assertSee('Unidad de adscripción');
});

it('CO-13: el directivo la ve sin poder cambiarla; la jefa de la unidad ni la ve', function () {
    $membership = StaffUnitMembership::factory()->create(['user_id' => $this->rosa->id, 'org_unit_id' => $this->unit->id]);
    $directivo = User::factory()->withRole(Role::Directivo)->create();
    $head = communicationHead();

    $page = Livewire::actingAs($directivo)->test('core::components.unit-memberships', ['personId' => $this->rosa->id])
        ->assertSee('Departamento de Comunicación y Difusión')
        ->assertDontSee('Agregar unidad');

    $page->set('unitId', $this->hr->id)->call('add')->assertForbidden();
    Livewire::actingAs($directivo)->test('core::components.unit-memberships', ['personId' => $this->rosa->id])->call('confirmRemove', $membership->id)->assertForbidden();
    Livewire::actingAs($head)->test('core::components.unit-memberships', ['personId' => $this->rosa->id])->assertForbidden();

    expect(StaffUnitMembership::query()->count())->toBe(1)->and($membership->fresh()->is_active)->toBeTrue();
});

it('CO-13: la ficha no quita la adscripción de otra persona con un id armado a mano', function () {
    $other = StaffUnitMembership::factory()->create(['org_unit_id' => $this->unit->id]);

    Livewire::actingAs($this->admin)->test('core::components.unit-memberships', ['personId' => $this->rosa->id])
        ->call('confirmRemove', $other->id)
        ->assertNotFound();

    expect($other->fresh()->is_active)->toBeTrue();
});
