<?php

use App\Modules\Academic\Models\Department;
use App\Modules\CatalogValidation\Actions\CreateTermReviews;
use App\Modules\CatalogValidation\Actions\DisableReviewTeacher;
use App\Modules\CatalogValidation\Actions\DisableReviewTeachers;
use App\Modules\CatalogValidation\Actions\MarkRecordsReviewed;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewMark;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermOpening;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Enums\TeacherDeactivationReason;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| «Inhabilitar» y «Fallecido» en la revisión de docentes (CV19, tarea 1.95, confirmado el 2 de diciembre de 2026) y el
| rename de «Quitar de» a «Desasignar de» (CV8). El docente queda inactivo en todo el Tec con su cuenta inhabilitada,
| aunque esté en otro departamento; se le quita la marca y la revisión vuelve a en revisión (CV-S4, CV-S7); se sigue
| viendo con «Inactivos» (CV14). CV-S8: no a quien ocupa un puesto, y nadie a sí mismo.
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    Campus::factory()->create(['code' => 'C2']);
    $this->sis = Department::factory()->create(['code' => 'SIS', 'name' => 'Sistemas y Computación']);
    $this->ele = Department::factory()->create(['code' => 'ELE', 'name' => 'Eléctrica-Electrónica']);
    TermOpening::factory()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id]);
    app(CreateTermReviews::class)->handle($this->term, Catalog::cases());
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sis->id])->create();
    $this->review = CatalogReview::query()->where('term_id', $this->term->id)->where('department_id', $this->sis->id)->where('catalog', Catalog::Teachers)->sole();
});

function disablePage(?User $user = null, array $query = [])
{
    return Livewire::withQueryParams(['catalogo' => 'teachers', ...$query])->actingAs($user ?? test()->jefe)->test('catalog-validation::pages.review');
}

describe('DisableReviewTeacher', function () {
    it('CV19: deja al docente inactivo en todo el Tec con su cuenta inhabilitada, aunque siga adscrito a otro departamento', function () {
        $user = User::factory()->create();
        $teacher = Teacher::factory()->adscribedTo($this->sis)->adscribedTo($this->ele, primary: false)->create(['user_id' => $user->id]);

        app(DisableReviewTeacher::class)->handle($this->review, $teacher, $this->jefe, TeacherDeactivationReason::Deceased);

        $entry = Activity::query()->where('event', 'disabled')->sole();

        expect($teacher->fresh()->is_active)->toBeFalse()
            ->and($teacher->fresh()->deactivation_reason)->toBe(TeacherDeactivationReason::Deceased)
            ->and($teacher->adscriptions()->count())->toBe(2)
            ->and($user->fresh()->is_active)->toBeFalse()
            ->and($entry->properties['review_id'])->toBe($this->review->id)
            ->and($entry->properties['department_id'])->toBe($this->sis->id);
    });

    it('CV-S7, CV-S4: le quita la marca y la revisión vuelve a en revisión', function () {
        $teacher = Teacher::factory()->adscribedTo($this->sis)->create();
        app(MarkRecordsReviewed::class)->handle($this->review, [$teacher->id], $this->jefe);

        app(DisableReviewTeacher::class)->handle($this->review, $teacher, $this->jefe, TeacherDeactivationReason::Unknown);

        expect(CatalogReviewMark::query()->where('record_id', $teacher->id)->exists())->toBeFalse()
            ->and($this->review->fresh()->status)->toBe(ReviewStatus::InReview);
    });

    it('rechaza una revisión validada, un docente de otro departamento y uno ya inactivo (CV14)', function () {
        $teacher = Teacher::factory()->adscribedTo($this->sis)->create();
        $other = Teacher::factory()->adscribedTo($this->ele)->create();
        $inactive = Teacher::factory()->adscribedTo($this->sis)->inactive()->create();
        $action = app(DisableReviewTeacher::class);

        expect(fn () => $action->handle($this->review, $other, $this->jefe, TeacherDeactivationReason::Unknown))->toThrow(ValidationException::class)
            ->and(fn () => $action->handle($this->review, $inactive, $this->jefe, TeacherDeactivationReason::Unknown))->toThrow(ValidationException::class);

        $this->review->forceFill(['status' => ReviewStatus::Validated])->save();

        expect(fn () => $action->handle($this->review, $teacher, $this->jefe, TeacherDeactivationReason::Unknown))->toThrow(ValidationException::class)
            ->and($teacher->fresh()->is_active)->toBeTrue();
    });
});

describe('CV25: la jefatura sola ya no inhabilita ni desasigna', function () {
    it('no ve las bajas en «Acciones» ni en la barra, y pedirlas a mano es 403', function () {
        $teacher = Teacher::factory()->adscribedTo($this->sis)->create(['rfc' => 'AAAA800101AA1']);

        $page = disablePage()->assertDontSee('Desasignar de Sistemas y Computación')
            ->assertDontSeeHtml('askDisable')->assertDontSeeHtml('askDischarge')
            ->assertDontSeeHtml('data-testid="disable-selected"');

        $page->call('askDisableSelected', [$teacher->id])->assertForbidden();
        disablePage()->call('askDisable', $teacher->id, 'unknown')->assertForbidden();
        disablePage()->call('askDischarge', $teacher->id)->assertForbidden();
        disablePage()->call('disableSelected')->assertForbidden();

        expect($teacher->fresh()->is_active)->toBeTrue();
    });
});

describe('la revisión de docentes (CV19)', function () {
    beforeEach(fn () => alsoHeadsHumanResources($this->jefe));

    it('el menú «Acciones» trae «Desasignar de <departamento>», «Inhabilitar» y «Fallecido», y ya no «Quitar de»', function () {
        Teacher::factory()->adscribedTo($this->sis)->create(['rfc' => 'AAAA800101AA1']);

        $html = disablePage()->assertSee('Desasignar de Sistemas y Computación')->assertDontSee('Quitar de Sistemas')->html();
        $dom = domOf($html);

        expect($dom->querySelector('[data-testid="disable-AAAA800101AA1"]')?->closest('[popover]'))->not->toBeNull()
            ->and(textOf($dom->querySelector('[data-testid="disable-AAAA800101AA1"]')))->toBe('Inhabilitar')
            ->and(textOf($dom->querySelector('[data-testid="deceased-AAAA800101AA1"]')))->toBe('Fallecido');
    });

    it('CV19: el modal de Inhabilitar dice la consecuencia y confirmarlo inhabilita al docente', function () {
        $teacher = Teacher::factory()->adscribedTo($this->sis)->adscribedTo($this->ele, primary: false)->create(['name' => 'Ana Beltrán']);

        $component = disablePage()
            ->call('askDisable', $teacher->id, 'unknown')
            ->assertSet('showDisable', true)
            ->assertSee('¿Inhabilitar a Ana Beltrán?')
            ->assertSee('Queda inactivo en todo el Tec y su cuenta se inhabilita, aunque esté en otro departamento. Úsalo cuando no sepas qué pasó con el docente.')
            ->assertSee('Lo reactivan el admin o la Subdirección.')
            ->call('disableTeacher')
            ->assertHasNoErrors()
            ->assertSet('showDisable', false);

        expect($teacher->fresh()->deactivation_reason)->toBe(TeacherDeactivationReason::Unknown)
            ->and($teacher->fresh()->is_active)->toBeFalse()
            ->and(lastToastOf($component)['title'])->toBe('Docente inhabilitado');
    });

    it('CV19: el modal de Fallecido registra el fallecimiento y la lista de inactivos dice «Fallecido»', function () {
        $teacher = Teacher::factory()->adscribedTo($this->sis)->create(['name' => 'Ana Beltrán']);

        $component = disablePage()
            ->call('askDisable', $teacher->id, 'deceased')
            ->assertSee('¿Registrar que Ana Beltrán falleció?')
            ->assertSee('Su ficha dice «Fallecido».')
            ->call('disableTeacher')
            ->assertHasNoErrors();

        expect(lastToastOf($component)['title'])->toBe('Fallecimiento registrado');

        disablePage(query: ['estado' => 'inactivos'])->assertSee('Ana Beltrán')->assertSee('Fallecido')->assertDontSeeHtml('askDisable');
    });

    it('CV-S8: a quien ocupa un puesto se le ve «Inhabilitar» y «Fallecido» deshabilitados con su motivo y no se puede pedir', function () {
        $holder = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->ele->id])->create();
        $teacher = Teacher::factory()->adscribedTo($this->sis)->create(['user_id' => $holder->id]);

        $items = collect(iterator_to_array(domOf(disablePage()->html())->querySelectorAll('[role="menuitem"][aria-disabled="true"]')))
            ->map(fn ($element): string => textOf($element))
            ->all();

        expect($items)->toContain('Inhabilitar Ocupa un puesto: lo inhabilitan el administrador o la Subdirección.')
            ->and($items)->toContain('Fallecido Ocupa un puesto: lo inhabilitan el administrador o la Subdirección.');

        disablePage()->call('askDisable', $teacher->id, 'unknown')->assertForbidden();
    });

    it('nadie se inhabilita a sí mismo', function () {
        $self = Teacher::factory()->adscribedTo($this->sis)->create(['user_id' => $this->jefe->id]);

        disablePage()->call('askDisable', $self->id, 'deceased')->assertForbidden();
    });

    it('un tipo desconocido es 404 y cancelar cierra el modal', function () {
        $teacher = Teacher::factory()->adscribedTo($this->sis)->create();

        disablePage()->call('askDisable', $teacher->id, 'otro')->assertNotFound();
        disablePage()->call('askDisable', $teacher->id, 'unknown')->call('cancelDisable')->assertSet('showDisable', false)->assertSet('disableId', null);
    });

    it('negativo de alcance: el jefe de otro departamento no encuentra a mis docentes', function () {
        $teacher = Teacher::factory()->adscribedTo($this->sis)->create();
        $other = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->ele->id])->create();

        disablePage($other)->call('askDisable', $teacher->id, 'unknown')->assertNotFound();

        expect($teacher->fresh()->is_active)->toBeTrue();
    });

    it('admin y Subdirección, que solo miran, no ven «Inhabilitar»', function (string $who) {
        Teacher::factory()->adscribedTo($this->sis)->create();
        $viewer = $who === 'admin' ? User::factory()->admin()->create() : User::factory()->withRole(Role::Subdireccion, [])->create();

        disablePage($viewer, ['department' => $this->sis->id])->assertDontSeeHtml('askDisable');
    })->with(['admin', 'subdirección']);
});

describe('DisableReviewTeachers (CV19, en bloque)', function () {
    it('CV19: inhabilita a varios con el motivo «Inhabilitado» y bitácora, y omite al que ya no se puede sin detener a los demás', function () {
        $first = Teacher::factory()->adscribedTo($this->sis)->create(['rfc' => 'AAAA800101AA1']);
        $second = Teacher::factory()->adscribedTo($this->sis)->create(['rfc' => 'BBBB800101BB2']);
        $inactive = Teacher::factory()->adscribedTo($this->sis)->inactive()->create(['rfc' => 'CCCC800101CC3']);

        $result = app(DisableReviewTeachers::class)->handle($this->review, collect([$first, $inactive, $second]), $this->jefe);

        expect($result['disabled'])->toBe([$first->id, $second->id])
            ->and($result['skipped'])->toBe(['CCCC800101CC3: Los docentes inactivos no se validan: solo se pueden ver.'])
            ->and($first->fresh()->deactivation_reason)->toBe(TeacherDeactivationReason::Unknown)
            ->and($second->fresh()->is_active)->toBeFalse()
            ->and(Activity::query()->where('event', 'disabled')->count())->toBe(2)
            ->and($this->review->fresh()->status)->toBe(ReviewStatus::InReview);
    });
});

describe('«Inhabilitar N» en la revisión de docentes (CV19)', function () {
    beforeEach(fn () => alsoHeadsHumanResources($this->jefe));

    it('CV19: un docente activo ya revisado también se elige y la barra de selección trae «Inhabilitar»', function () {
        $teacher = Teacher::factory()->adscribedTo($this->sis)->create(['rfc' => 'AAAA800101AA1']);
        app(MarkRecordsReviewed::class)->handle($this->review, [$teacher->id], $this->jefe);

        $dom = domOf(disablePage(query: ['revision' => 'todos'])->html());

        expect($dom->querySelector('[data-testid="select-AAAA800101AA1"]'))->not->toBeNull()
            ->and($dom->querySelector('[data-testid="selection-bar"] [data-testid="disable-selected"]'))->not->toBeNull();
    });

    it('CV19: confirmar inhabilita a los elegidos, avisa cuántos y omite, con aviso, a quien ocupa un puesto (CV-S8)', function () {
        $first = Teacher::factory()->adscribedTo($this->sis)->create(['rfc' => 'AAAA800101AA1']);
        $second = Teacher::factory()->adscribedTo($this->sis)->create(['rfc' => 'BBBB800101BB2']);
        $holder = Teacher::factory()->adscribedTo($this->sis)->create([
            'rfc' => 'HHHH800101HH1',
            'user_id' => User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->ele->id])->create()->id,
        ]);

        $component = disablePage()
            ->call('askDisableSelected', [$first->id, $second->id, $holder->id])
            ->assertSet('showDisableSelected', true)
            ->assertSee('¿Inhabilitar a 3 docentes?')
            ->call('disableSelected')
            ->assertHasNoErrors()
            ->assertSet('showDisableSelected', false)
            ->assertDispatched('review-teachers-disabled', ids: [$first->id, $second->id]);

        expect($first->fresh()->is_active)->toBeFalse()
            ->and($second->fresh()->is_active)->toBeFalse()
            ->and($holder->fresh()->is_active)->toBeTrue()
            ->and(lastToastOf($component)['title'])->toBe('Se omitió 1 docente')
            ->and(lastToastOf($component)['description'])->toContain('HHHH800101HH1');
    });

    it('sin elegidos válidos no abre el modal', function () {
        disablePage()->call('askDisableSelected', ['no-es-un-id'])->assertHasErrors('selected.0')->assertSet('showDisableSelected', false);
        disablePage()->call('askDisableSelected', [])->assertHasErrors('selected')->assertSet('showDisableSelected', false);
    });

    it('negativo de alcance: el jefe de otro departamento no inhabilita a mis docentes', function () {
        $teacher = Teacher::factory()->adscribedTo($this->sis)->create();
        $other = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->ele->id])->create();

        disablePage($other)->call('askDisableSelected', [$teacher->id])->assertForbidden();

        expect($teacher->fresh()->is_active)->toBeTrue();
    });
});
