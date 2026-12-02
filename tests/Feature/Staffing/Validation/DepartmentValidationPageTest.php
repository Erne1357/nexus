<?php

use App\Modules\Academic\Enums\RequiredSpace;
use App\Modules\Academic\Models\Department;
use App\Modules\Core\Actions\UpdateSetting;
use App\Modules\Core\Authorization\AcademicLoadVisibility;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Navigation\Navigation;
use App\Modules\Core\Navigation\NavigationItem;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Staffing\Enums\LoadObservationKind;
use App\Modules\Staffing\Models\LoadGroupReview;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Models\LoadValidation;
use Livewire\Livewire;
use Tests\Support\Staffing\AssignmentWorld;

/*
| «Validar la carga» del departamento (tarea 1.94, VC-02, VC-03; maqueta 2-depto-b «Tabla de revisión»): el jefe y el
| JPD revisan grupo por grupo la carga de su departamento, atienden las observaciones de las coordinaciones y validan
| con confirmación si quedan pendientes.
*/

beforeEach(function () {
    $this->world = AssignmentWorld::create();
    $this->isc = $this->world->career('ISC');
    $this->poo = $this->world->subject('SCC-1013', 'Programación Orientada a Objetos');
    $this->redes = $this->world->subject('SCD-1021', 'Redes de Computadoras');
    $this->b = $this->world->group($this->poo, $this->isc, 'B', 2, [[1, '08:00', '09:00']], ['capacity' => 30]);
    $this->c = $this->world->group($this->poo, $this->isc, 'C', 2, [[1, '09:00', '10:00']], ['capacity' => 30]);
    $this->h = $this->world->group($this->redes, $this->isc, 'H', 5, [[5, '16:00', '18:00']], ['capacity' => 20]);
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();
    $this->proyecto = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->world->campus->id, 'department_id' => $this->world->department->id])->create();
    $this->coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])->create();
    $this->observe = fn (array $attributes = []) => LoadObservation::factory()->create([
        'term_id' => $this->world->term->id,
        'modality_id' => modalityOf('PRES')->id,
        'career_id' => $this->isc->id,
        'department_id' => $this->world->department->id,
        'subject_id' => $this->poo->id,
        'created_by' => $this->coordinator->id,
        ...$attributes,
    ]);
});

function departmentValidationPage(User $user, array $query = [])
{
    onCampusPage(test()->world->campus);

    return Livewire::withQueryParams($query)->actingAs($user)->test('staffing::pages.validation-department');
}

function departmentValidationMenuOf(User $user): array
{
    test()->actingAs($user);
    app(Actor::class)->refresh();

    return array_values(array_map(
        fn (NavigationItem $item): string => $item->label.'|'.$item->route,
        array_filter(app(Navigation::class)->visibleTo(app(Actor::class)), fn (NavigationItem $item): bool => $item->label === 'Validar la carga'),
    ));
}

it('VC-03: el JPD de Sistemas ve sus grupos, el avance y «Para revisar»', function () {
    $this->actingAs($this->proyecto)->get(route('staffing.validation.department'))
        ->assertOk()
        ->assertSee('Validar la carga')
        ->assertSee('Sin validar');

    departmentValidationPage($this->proyecto)
        ->assertSeeText('Sistemas y Computación')
        ->assertSeeText('0 de 3 revisados')
        ->assertSeeText('Programación Orientada a Objetos')
        ->assertSeeText('Redes de Computadoras')
        ->assertSeeTextInOrder(['Por revisar', '3', 'Revisados', '0', 'Con observación', '0', 'Todos', '3'])
        ->assertSeeText('Sin docente')
        ->assertSeeText('Sin salón')
        ->assertSeeText('Quedan 3 grupos sin revisar: puedes validar y quedará anotado.');
});

it('VC-03: el jefe de Sistemas también valida', function () {
    departmentValidationPage($this->jefe)
        ->assertOk()
        ->assertSeeText('0 de 3 revisados')
        ->call('validateLoad')
        ->assertSet('showValidate', false);

    expect(LoadValidation::query()->where('validated_by', $this->jefe->id)->count())->toBe(1);
});

it('se abre con la carga oculta para todos y el cajón guarda', function () {
    foreach ([AcademicLoadVisibility::SETTING, AcademicLoadVisibility::HEADS_SETTING] as $key) {
        app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get($key), false);
    }

    $this->actingAs($this->jefe)->get(route('staffing.validation.department'))
        ->assertOk()
        ->assertSee('Programación Orientada a Objetos')
        ->assertSeeHtml('current-load-drawer');

    departmentValidationPage($this->jefe)
        ->set("capacities.{$this->b->id}", '27')
        ->call('saveCapacity', $this->b->id)
        ->call('setReviewed', $this->b->id, true);

    expect($this->b->fresh()->capacity)->toBe(27)
        ->and(LoadGroupReview::query()->where('group_id', $this->b->id)->exists())->toBeTrue();
});

it('las tarjetas (debajo de lg) traen el cupo y el menú de espacio, y «Falta la materia» no ofrece «Ver grupos»', function () {
    ($this->observe)(['kind' => LoadObservationKind::MissingSubject]);

    departmentValidationPage($this->jefe)
        ->assertSeeHtml('data-testid="card-capacity-B"')
        ->assertSeeHtml('Cambiar espacio de SCC-1013')
        ->assertDontSeeHtml('data-testid="see-groups"')
        ->assertSeeText('Toca la clave del grupo para editar horario, salones y docente en su cajón');
});

it('el JPD de otro departamento no abre Sistemas (403)', function () {
    $cea = Department::factory()->create(['code' => 'CEA', 'name' => 'Ciencias de la Tierra']);
    $other = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->world->campus->id, 'department_id' => $cea->id])->create();

    $this->actingAs($other)->get(route('staffing.validation.department', ['depto' => 'SC']))->assertForbidden();
});

it('el coordinador y el docente no la abren (403)', function (Role $role) {
    $user = match ($role) {
        Role::Coordinador => $this->coordinator,
        default => User::factory()->withRole($role, ['campus_id' => $this->world->campus->id])->create(),
    };

    $this->actingAs($user)->get(route('staffing.validation.department'))->assertForbidden();
})->with([
    'coordinador' => [Role::Coordinador],
    'docente' => [Role::Docente],
]);

it('VC-03: marca uno, marca varios y quita la marca', function () {
    departmentValidationPage($this->proyecto)
        ->call('setReviewed', $this->b->id, true)
        ->assertSeeText('1 de 3 revisados')
        ->call('markSelected', [$this->c->id, $this->h->id, $this->b->id])
        ->assertSeeText('3 de 3 revisados')
        ->call('setReviewed', $this->c->id, false)
        ->assertSeeText('2 de 3 revisados');

    expect(LoadGroupReview::query()->pluck('group_id')->all())->toContain($this->b->id, $this->h->id)->not->toContain($this->c->id);
});

it('VC-03: no marca un grupo de otro departamento', function () {
    $cea = Department::factory()->create(['code' => 'CEA', 'name' => 'Ciencias de la Tierra']);
    $calculo = $this->world->subject('ACF-0901', 'Cálculo Diferencial', $cea);
    $foreign = $this->world->group($calculo, $this->isc, 'Z', 1);

    departmentValidationPage($this->proyecto)->call('setReviewed', $foreign->id, true)->assertNotFound();
    departmentValidationPage($this->proyecto)->call('markSelected', [$foreign->id]);

    expect(LoadGroupReview::query()->count())->toBe(0);
});

it('VC-S3: guardar en el cajón deja el grupo revisado', function () {
    departmentValidationPage($this->proyecto)
        ->dispatch('current-load-changed', groupId: $this->b->id)
        ->assertSeeText('1 de 3 revisados');

    expect(LoadGroupReview::query()->where('group_id', $this->b->id)->exists())->toBeTrue();
});

it('VC-02: marca atendida una observación de la coordinación', function () {
    $observation = ($this->observe)(['kind' => LoadObservationKind::MissingGroup, 'quantity' => 1, 'note' => 'Hace falta uno en la tarde']);

    departmentValidationPage($this->proyecto)
        ->assertSeeText('Observaciones de las coordinaciones')
        ->assertSeeText('Falta un grupo')
        ->call('openResolve', $observation->id)
        ->assertSet('showResolve', true)
        ->set('resolutionNote', 'Se abre el lunes')
        ->call('resolve')
        ->assertSet('showResolve', false);

    $fresh = $observation->fresh();
    expect($fresh->resolved_at)->not->toBeNull()
        ->and($fresh->resolved_by)->toBe($this->proyecto->id)
        ->and($fresh->resolution_note)->toBe('Se abre el lunes');
});

it('VC-02: no atiende una observación de otro departamento', function () {
    $cea = Department::factory()->create(['code' => 'CEA', 'name' => 'Ciencias de la Tierra']);
    $foreign = ($this->observe)(['department_id' => $cea->id]);

    departmentValidationPage($this->proyecto)->call('openResolve', $foreign->id)->assertNotFound();
    expect($foreign->fresh()->resolved_at)->toBeNull();
});

it('«Ver grupos» filtra por la clave de la materia y muestra todos', function () {
    departmentValidationPage($this->proyecto)
        ->call('showSubject', 'SCC-1013')
        ->assertSet('q', 'SCC-1013')
        ->assertSet('revision', 'todos')
        ->assertSeeText('Programación Orientada a Objetos')
        ->assertDontSeeText('Redes de Computadoras');
});

it('VC-03: validar con pendientes pide confirmación y guarda el resumen', function () {
    LoadGroupReview::factory()->create(['group_id' => $this->b->id, 'reviewed_by' => $this->proyecto->id]);
    ($this->observe)();

    departmentValidationPage($this->proyecto)
        ->call('confirmValidate')
        ->assertSet('showValidate', true)
        ->assertSeeText('Quedan 2 grupos sin revisar. La validación queda anotada con ese número.')
        ->call('validateLoad')
        ->assertSet('showValidate', false)
        ->assertSeeText('Validada');

    $validation = LoadValidation::query()->where('validated_by', $this->proyecto->id)->sole();
    expect($validation->summary)->toBe(['groups' => 3, 'reviewed' => 1, 'pending_observations' => 1]);
});

it('el jefe cambia el espacio y el cupo desde la página', function () {
    departmentValidationPage($this->jefe)
        ->call('setSpace', $this->poo->id, RequiredSpace::Aula->value)
        ->set("capacities.{$this->b->id}", '28')
        ->call('saveCapacity', $this->b->id);

    expect($this->poo->fresh()->required_space)->toBe(RequiredSpace::Aula)
        ->and($this->b->fresh()->capacity)->toBe(28);
});

it('VC-05: el JPD cambia el tipo de espacio y el cupo de su departamento', function () {
    departmentValidationPage($this->proyecto)
        ->call('setSpace', $this->poo->id, RequiredSpace::Laboratorio->value)
        ->assertOk()
        ->set("capacities.{$this->c->id}", '27')
        ->call('saveCapacity', $this->c->id)
        ->assertHasNoErrors();

    expect($this->poo->fresh()->required_space)->toBe(RequiredSpace::Laboratorio)
        ->and($this->c->fresh()->capacity)->toBe(27);
});

it('VC-05: el JPD de otro departamento no cambia el espacio ni el cupo de Sistemas', function () {
    $cea = Department::factory()->create(['code' => 'CEA', 'name' => 'Ciencias de la Tierra']);
    $other = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->world->campus->id, 'department_id' => $cea->id])->create();

    departmentValidationPage($other, ['depto' => 'CEA'])
        ->call('setSpace', $this->poo->id, RequiredSpace::Aula->value)
        ->assertNotFound();
    departmentValidationPage($other, ['depto' => 'CEA'])
        ->call('saveCapacity', $this->b->id)
        ->assertNotFound();

    expect($this->poo->fresh()->required_space)->toBeNull()
        ->and($this->b->fresh()->capacity)->toBe(30);
});

it('el menú le muestra «Validar la carga» al jefe y al JPD, no al coordinador', function () {
    expect(departmentValidationMenuOf($this->jefe))->toBe(['Validar la carga|staffing.validation.department'])
        ->and(departmentValidationMenuOf($this->proyecto))->toBe(['Validar la carga|staffing.validation.department'])
        ->and(departmentValidationMenuOf($this->coordinator))->toBe(['Validar la carga|staffing.validation.career']);
});

it('no cambia el espacio ni el cupo de otro departamento', function () {
    $cea = Department::factory()->create(['code' => 'CEA', 'name' => 'Ciencias de la Tierra']);
    $calculo = $this->world->subject('ACF-0901', 'Cálculo Diferencial', $cea);
    $foreign = $this->world->group($calculo, $this->isc, 'Z', 1, [], ['capacity' => 20]);

    departmentValidationPage($this->jefe)
        ->call('setSpace', $calculo->id, RequiredSpace::Aula->value)
        ->assertNotFound();
    departmentValidationPage($this->jefe)
        ->set("capacities.{$foreign->id}", '99')
        ->call('saveCapacity', $foreign->id)
        ->assertNotFound();

    expect($calculo->fresh()->required_space)->toBeNull()
        ->and($foreign->fresh()->capacity)->toBe(20);
});

it('VC-S3: un grupo de otro departamento no queda revisado por el cajón ni se marcan ids ajenos', function () {
    $cea = Department::factory()->create(['code' => 'CEA', 'name' => 'Ciencias de la Tierra']);
    $calculo = $this->world->subject('ACF-0901', 'Cálculo Diferencial', $cea);
    $foreign = $this->world->group($calculo, $this->isc, 'Z', 1);

    departmentValidationPage($this->proyecto)
        ->dispatch('current-load-changed', groupId: $foreign->id)
        ->call('markSelected', [$foreign->id, 'no-es-un-id', 42]);

    expect(LoadGroupReview::query()->count())->toBe(0);
});

it('el admin ve una sola entrada «Validar la carga» en el menú', function () {
    expect(departmentValidationMenuOf(User::factory()->admin()->create()))->toHaveCount(1);
});
