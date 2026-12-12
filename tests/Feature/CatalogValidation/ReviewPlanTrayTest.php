<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\StudyPlanSubjectPending;
use App\Modules\Academic\Models\Subject;
use App\Modules\CatalogValidation\Actions\CreateTermReviews;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermOpening;
use App\Modules\Core\Models\User;
use Illuminate\Support\Arr;
use Livewire\Livewire;

/*
| 1.168 (#1139), D19, CV24, RE5, RE6 y CV-S1: la bandeja «Por colocar» de la página del plan en la revisión. Coloca un
| pendiente en un semestre (ResolvePendingPlacement) o lo descarta con «No es de este plan» (DiscardPendingPlacement), todo
| por EditPlanFromReview. Sin permiso de corregir (el admin) la bandeja se ve sin acciones.
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    Campus::factory()->create(['code' => 'C2']);
    TermOpening::factory()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id]);
    app(CreateTermReviews::class)->handle($this->term, Catalog::cases());
    $this->escolares = schoolServicesHead(['name' => 'Sara Escolar']);
    $this->plansReview = CatalogReview::query()->where('term_id', $this->term->id)->whereNull('department_id')->where('catalog', Catalog::StudyPlans)->sole();
    $this->plan = StudyPlan::factory()->for(Career::factory()->create())->create(['code' => 'ISIC-2010-224', 'semesters_count' => 3]);
    $this->placed = StudyPlanSubject::factory()->create(['study_plan_id' => $this->plan->id, 'subject_id' => Subject::factory()->create(['name' => 'Cálculo'])->id, 'semester' => 1]);
    $this->subject = Subject::factory()->create(['code' => 'DK9-0001', 'name' => 'Probabilidad']);
    $this->pending = StudyPlanSubjectPending::factory()->create(['study_plan_id' => $this->plan->id, 'subject_id' => $this->subject->id, 'suggested_semester' => 2]);
});

/** Lo que el componente le pidió al navegador (los toasts de MaryUI van como JS). */
function trayToasts($tray): string
{
    return collect($tray->effects['xjs'] ?? [])
        ->map(fn (array $js): string => implode(' ', array_filter(Arr::only(json_decode(substr($js['expression'], 6, -1), true)['toast'], ['title', 'description']))))
        ->implode(' ');
}

function reviewPlanTray(?User $user = null, array $extra = [])
{
    return Livewire::actingAs($user ?? test()->escolares)->test('catalog-validation::components.review-plan-tray', ['planId' => test()->plan->id, 'reviewId' => test()->plansReview->id, ...$extra]);
}

it('D19: coloca un pendiente en el semestre sugerido y la retícula se pone al día', function () {
    reviewPlanTray()
        ->call('pick', $this->pending->id)
        ->assertSet('pickedId', $this->pending->id)
        ->assertSet('showPlace', true)
        ->assertSet('semester', '2')
        ->call('place')
        ->assertHasNoErrors()
        ->assertSet('showPlace', false)
        ->assertSet('pickedId', null)
        ->assertDispatched('review-plan-changed');

    expect(StudyPlanSubject::query()->where('study_plan_id', $this->plan->id)->where('subject_id', $this->subject->id)->value('semester'))->toBe(2)
        ->and($this->pending->fresh()->resolved_by)->toBe($this->escolares->id);
});

it('D19: sin sugerencia el semestre se elige y uno fuera de los que se ofrecen se rechaza', function () {
    $this->pending->update(['suggested_semester' => null]);

    reviewPlanTray()
        ->call('pick', $this->pending->id)
        ->assertSet('showPlace', true)
        ->assertSet('semester', '')
        ->set('semester', '40')
        ->call('place')
        ->assertHasErrors('semester');

    expect($this->pending->fresh()->resolved_at)->toBeNull();
});

it('CV24: «No es de este plan» pide confirmar y lo descarta', function () {
    $tray = reviewPlanTray()
        ->call('askDiscard', $this->pending->id)
        ->assertSet('showDiscard', true)
        ->assertSeeText('la materia sigue en el catálogo')
        ->call('discard')
        ->assertHasNoErrors()
        ->assertSet('showDiscard', false)
        ->assertDispatched('review-plan-changed')
        ->assertDontSeeHtml('data-pending="DK9-0001"');

    expect($this->pending->fresh()->discarded_at)->not->toBeNull()
        ->and($this->pending->fresh()->resolved_by)->toBe($this->escolares->id)
        ->and(trayToasts($tray))->toContain('queda suelta en Materias');
});

it('el aviso dice si la descartada queda suelta en Materias', function () {
    StudyPlanSubject::factory()->create(['study_plan_id' => StudyPlan::factory()->create()->id, 'subject_id' => $this->subject->id, 'semester' => 1]);

    $tray = reviewPlanTray()
        ->call('askDiscard', $this->pending->id)
        ->call('discard');

    expect(trayToasts($tray))->toContain('La materia sigue en el catálogo')->not->toContain('queda suelta');
});

it('?colocar= abre el panel de ese pendiente', function () {
    reviewPlanTray(extra: ['preselect' => $this->pending->id])
        ->assertSet('pickedId', $this->pending->id)
        ->assertSet('showPlace', true)
        ->assertSet('semester', '2');

    reviewPlanTray(extra: ['preselect' => 'no-es-uuid'])->assertSet('pickedId', null)->assertSet('showPlace', false);
});

it('RE6: con la revisión de Planes validada no coloca ni descarta', function () {
    validateAllReviewed($this->plansReview, $this->escolares);

    $tray = reviewPlanTray()
        ->assertDontSeeHtml('data-testid="tray-discard"');
    $tray->call('pick', $this->pending->id)->assertSet('showPlace', false);
    $tray->call('askDiscard', $this->pending->id)->assertSet('showDiscard', false);

    expect($this->pending->fresh()->resolved_at)->toBeNull();
});

it('RE6: una acción que llega con la pantalla abierta después de validar no escribe', function () {
    $tray = reviewPlanTray()->call('pick', $this->pending->id)->assertSet('showPlace', true);
    validateAllReviewed($this->plansReview, $this->escolares);

    $tray->call('place')->assertHasErrors('pending');

    expect($this->pending->fresh()->resolved_at)->toBeNull();
});

it('RE5: al vaciar la bandeja se puede marcar el plan revisado', function () {
    Livewire::actingAs($this->escolares)->test('catalog-validation::pages.review-plan', ['plan' => $this->plan->id])
        ->call('markPlan')->assertHasErrors();

    reviewPlanTray()->call('askDiscard', $this->pending->id)->call('discard');

    Livewire::actingAs($this->escolares)->test('catalog-validation::pages.review-plan', ['plan' => $this->plan->id])
        ->assertSeeText('Nada por colocar')
        ->call('markPlan')
        ->assertHasNoErrors();
});

it('CV-S1: el admin ve la bandeja sin acciones y no puede colocar ni descartar', function () {
    $admin = User::factory()->admin()->create();

    reviewPlanTray($admin)
        ->assertSeeText('Probabilidad')
        ->assertDontSeeHtml('data-testid="tray-discard"')
        ->call('pick', $this->pending->id)
        ->assertForbidden();

    reviewPlanTray($admin)->call('askDiscard', $this->pending->id)->assertForbidden();
    reviewPlanTray($admin)->call('discard')->assertForbidden();

    expect($this->pending->fresh()->resolved_at)->toBeNull();
});

it('otra sesión ya lo resolvió: lo dice y lo saca de la bandeja', function () {
    $tray = reviewPlanTray()->call('pick', $this->pending->id);
    $this->pending->forceFill(['resolved_at' => now(), 'resolved_by' => $this->escolares->id])->save();

    $tray->call('place')->assertSet('showPlace', false)->assertSet('pickedId', null);
});

it('elegir, cancelar y volver a elegir la misma ficha abre Colocar', function () {
    reviewPlanTray()
        ->call('pick', $this->pending->id)
        ->assertSet('showPlace', true)
        ->call('cancelPlace')
        ->assertSet('showPlace', false)
        ->assertSet('pickedId', null)
        ->assertSet('preselect', '')
        ->call('pick', $this->pending->id)
        ->assertSet('showPlace', true)
        ->assertSet('pickedId', $this->pending->id)
        ->set('showPlace', false)
        ->assertSet('pickedId', null)
        ->call('askDiscard', $this->pending->id)
        ->call('cancelDiscard')
        ->assertSet('pickedId', null)
        ->call('pick', $this->pending->id)
        ->assertSet('showPlace', true);
});

it('RE6: descartar con la pantalla abierta después de validar se rechaza y no escribe', function () {
    $tray = reviewPlanTray()->call('askDiscard', $this->pending->id)->assertSet('showDiscard', true);
    validateAllReviewed($this->plansReview, $this->escolares);

    $tray->call('discard')->assertHasErrors('pending');

    expect($this->pending->fresh()->resolved_at)->toBeNull()->and($this->pending->fresh()->discarded_at)->toBeNull();
});

it('el error de semestre de la Action se muestra en el modal de Colocar', function () {
    $this->pending->update(['suggested_semester' => null]);

    reviewPlanTray()
        ->call('pick', $this->pending->id)
        ->set('semester', '40')
        ->call('place')
        ->assertHasErrors('semester')
        ->assertSet('showPlace', true)
        ->assertSeeHtml('data-testid="place-modal"');
});
