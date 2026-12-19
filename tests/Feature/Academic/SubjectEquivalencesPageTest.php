<?php

use App\Modules\Academic\Enums\SubjectEquivalenceKind;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectEquivalence;
use App\Modules\Academic\Queries\SubjectEquivalencesQuery;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Core\Navigation\Navigation;
use App\Modules\Core\Navigation\NavigationItem;
use Livewire\Livewire;

/*
| «Equivalencias de materias» (`/academic/subject-equivalences`, tarea 1.118, EXP-02 a EXP-04): por ahora solo el admin
| (confirmado el 8 de diciembre de 2026). Ve las familias que casan solas por nombre y las veta; acepta o descarta las
| sugerencias por parecido; declara un par nuevo desde el drawer y revoca lo declarado. Nadie más la ve ni la usa.
*/

beforeEach(function () {
    $this->sis = Department::factory()->create(['code' => 'SIS']);
    $this->old = Subject::factory()->create(['code' => 'AEF-1031', 'name' => 'Fundamentos de Bases de Datos', 'department_id' => $this->sis->id]);
    $this->new = Subject::factory()->create(['code' => 'CBD-2416', 'name' => 'Fundamentos de Base de Datos', 'department_id' => $this->sis->id]);
    $this->algorithms = Subject::factory()->create(['code' => 'INC-1005', 'name' => 'Algoritmos y Lenguajes de Programación']);
    $this->programming = Subject::factory()->create(['code' => 'MEA-1001', 'name' => 'Algoritmos y Programación']);
    $this->unrelated = Subject::factory()->create(['code' => 'QUI-1001', 'name' => 'Química Orgánica']);
    $this->admin = User::factory()->admin()->create();
});

function seesEquivalencesMenu(User $user): bool
{
    test()->actingAs($user);
    app(Actor::class)->refresh();

    return collect(app(Navigation::class)->visibleTo(app(Actor::class)))
        ->contains(fn (NavigationItem $item): bool => $item->route === 'academic.subject-equivalences');
}

it('EXP-02: el admin ve en Académico las materias que casan solas por su nombre', function () {
    expect(seesEquivalencesMenu($this->admin))->toBeTrue();

    $this->actingAs($this->admin)->get(route('academic.subject-equivalences'))
        ->assertOk()
        ->assertSee('Equivalencias de materias')
        ->assertSeeInOrder(['AEF-1031', 'Fundamentos de Bases de Datos', 'CBD-2416'])
        ->assertDontSee('QUI-1001');
});

it('alcance: el jefe de departamento, el directivo y el docente no ven la pantalla ni la usan', function (Role $role) {
    $user = User::factory()->withRole($role, $role === Role::JefeDepartamento ? ['department_id' => $this->sis->id] : [])->create();

    expect(seesEquivalencesMenu($user))->toBeFalse();

    $this->actingAs($user)->get(route('academic.subject-equivalences'))->assertForbidden();
})->with([Role::JefeDepartamento, Role::Directivo, Role::Docente]);

it('EXP-04: en el drawer de una familia el admin veta un par y después quita el veto', function () {
    $component = Livewire::actingAs($this->admin)->test('academic::pages.subject-equivalences')
        ->call('openFamily', $this->old->name_key)
        ->assertSet('showDrawer', true)
        ->assertSeeHtml('data-testid="family-panel"')
        ->set('vetoA', $this->old->id)
        ->set('vetoB', $this->new->id)
        ->call('veto')
        ->assertHasNoErrors();

    $veto = SubjectEquivalence::query()->sole();

    expect($veto->kind)->toBe(SubjectEquivalenceKind::NotEquivalent)
        ->and($veto->declared_by)->toBe($this->admin->id);

    $component->assertSeeHtml('data-testid="veto-'.$veto->id.'"')
        ->call('revoke', $veto->id)
        ->assertHasNoErrors();

    expect($veto->fresh()->is_active)->toBeFalse();
});

it('EXP-04: no se veta una materia consigo misma ni una de fuera de la familia', function () {
    Livewire::actingAs($this->admin)->test('academic::pages.subject-equivalences')
        ->call('openFamily', $this->old->name_key)
        ->set('vetoA', $this->old->id)
        ->set('vetoB', $this->old->id)
        ->call('veto')
        ->assertHasErrors('vetoB')
        ->set('vetoB', $this->unrelated->id)
        ->call('veto')
        ->assertHasErrors('vetoB');

    expect(SubjectEquivalence::query()->count())->toBe(0);
});

it('EXP-02: la familia por nombre muestra sus materias inactivas y borradas, marcadas, y el admin las puede vetar', function () {
    $this->old->update(['is_active' => false]);
    $deleted = Subject::factory()->create(['code' => 'AEF-0002', 'name' => 'Fundamentos de Base de Datos']);
    $deleted->delete();

    $this->actingAs($this->admin)->get(route('academic.subject-equivalences'))
        ->assertOk()
        ->assertSeeInOrder(['AEF-0002', 'AEF-1031', 'CBD-2416']);

    Livewire::actingAs($this->admin)->test('academic::pages.subject-equivalences')
        ->call('openFamily', $this->new->name_key)
        ->assertSeeHtml('data-testid="family-panel"')
        ->assertSeeInOrder(['AEF-0002', 'Borrada', 'AEF-1031', 'Inactiva', 'CBD-2416'])
        ->set('vetoA', $this->new->id)
        ->set('vetoB', $deleted->id)
        ->call('veto')
        ->assertHasNoErrors()
        ->set('vetoA', $this->new->id)
        ->set('vetoB', $this->old->id)
        ->call('veto')
        ->assertHasNoErrors();

    expect(SubjectEquivalence::query()->where('kind', SubjectEquivalenceKind::NotEquivalent)->count())->toBe(2);
});

it('EXP-04: el número de vetos de una familia solo cuenta los vetos entre sus propias materias', function () {
    $twin = Subject::factory()->create(['code' => 'QUI-2001', 'name' => 'Quimica organica']);
    SubjectEquivalence::factory()->between($this->old, $this->unrelated)->veto()->create();
    SubjectEquivalence::factory()->between($this->new, $twin)->veto()->create();
    $inside = SubjectEquivalence::factory()->between($this->unrelated, $twin)->veto()->create();

    $this->actingAs($this->admin);
    $vetoes = collect(app(SubjectEquivalencesQuery::class)->families()->items())->pluck('vetoes', 'key')->all();

    expect($vetoes)->toBe([$this->new->name_key => 0, $twin->name_key => 1]);

    Livewire::actingAs($this->admin)->test('academic::pages.subject-equivalences')
        ->call('openFamily', $twin->name_key)
        ->assertSeeHtml('data-testid="veto-'.$inside->id.'"');
});

it('EXP-03: aceptar una sugerencia es todo o nada: si falla un par, no queda ninguno', function () {
    Subject::factory()->create(['code' => 'INC-2005', 'name' => 'Algoritmos y Lenguajes de Programacion']);
    $saves = 0;
    SubjectEquivalence::saving(function () use (&$saves): void {
        if (++$saves === 2) {
            throw new RuntimeException('Falla a propósito el segundo par.');
        }
    });

    expect(fn () => Livewire::actingAs($this->admin)->test('academic::pages.subject-equivalences')
        ->call('accept', $this->algorithms->name_key, $this->programming->name_key))
        ->toThrow(RuntimeException::class);

    SubjectEquivalence::flushEventListeners();

    expect(SubjectEquivalence::query()->withTrashed()->count())->toBe(0);
});

it('el drawer de una familia que ya no casa por nombre conserva su título y su botón de cerrar', function () {
    Livewire::actingAs($this->admin)->test('academic::pages.subject-equivalences')
        ->call('openFamily', 'YA NO EXISTE')
        ->assertSee('Estas materias ya no casan por nombre.')
        ->assertSeeHtml('id="equivalences-drawer-title"')
        ->assertSeeHtml('aria-label="Cerrar el panel"');
});

it('EXP-03: sugiere los pares parecidos (Jaccard de 0.6 o más); aceptar los declara y descartar los veta', function () {
    $component = Livewire::actingAs($this->admin)->test('academic::pages.subject-equivalences')
        ->call('setView', 'suggestions')
        ->assertSee(['INC-1005', 'MEA-1001'])
        ->assertDontSee('QUI-1001');

    $component->call('accept', $this->algorithms->name_key, $this->programming->name_key)->assertHasNoErrors()
        ->assertDontSeeHtml('data-testid="suggestion-'.$this->algorithms->name_key.'|'.$this->programming->name_key.'"');

    expect(SubjectEquivalence::query()->sole())
        ->kind->toBe(SubjectEquivalenceKind::Equivalent)
        ->notes->toBe('Aceptada de las sugerencias por parecido');

    $other = Subject::factory()->create(['code' => 'ETD-1024', 'name' => 'Programación Estructurada Básica']);
    $twin = Subject::factory()->create(['code' => 'SED-2319', 'name' => 'Programación Estructurada']);

    $component->call('dismiss', $twin->name_key, $other->name_key)->assertHasNoErrors();

    expect(SubjectEquivalence::query()->where('kind', SubjectEquivalenceKind::NotEquivalent)->sole()->notes)->toBe('Descartada de las sugerencias por parecido');
});

it('EXP-03: el admin declara un par nuevo desde el drawer y lo revoca desde «Declaradas»', function () {
    $component = Livewire::actingAs($this->admin)->test('academic::pages.subject-equivalences')
        ->call('openDeclare')
        ->assertSeeHtml('data-testid="declare-panel"')
        ->set('searchA', 'QUI')
        ->assertSee('Química Orgánica')
        ->call('pick', 'a', $this->unrelated->id)
        ->call('pick', 'b', $this->programming->id)
        ->set('notes', 'Mismo temario')
        ->call('declare')
        ->assertHasNoErrors()
        ->assertSet('showDrawer', false);

    $declared = SubjectEquivalence::query()->sole();

    expect($declared->kind)->toBe(SubjectEquivalenceKind::Equivalent)->and($declared->notes)->toBe('Mismo temario');

    $component->call('setView', 'declared')
        ->assertSeeHtml('data-testid="declared-'.$declared->id.'"')
        ->call('revoke', $declared->id);

    expect($declared->fresh()->is_active)->toBeFalse();
});

it('EXP-03: declarar pide dos materias distintas', function () {
    Livewire::actingAs($this->admin)->test('academic::pages.subject-equivalences')
        ->call('openDeclare')
        ->call('pick', 'a', $this->old->id)
        ->call('declare')
        ->assertHasErrors('subjectB')
        ->call('pick', 'b', $this->old->id)
        ->call('declare')
        ->assertHasErrors('subjectB');

    expect(SubjectEquivalence::query()->count())->toBe(0);
});

it('alcance: el jefe no llega a las acciones aunque llame al componente', function () {
    $head = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sis->id])->create();

    Livewire::actingAs($head)->test('academic::pages.subject-equivalences')->assertForbidden();
});
