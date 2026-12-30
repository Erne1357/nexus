<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\StudyPlanSubjectPending;
use App\Modules\Academic\Models\Subject;
use App\Modules\CatalogValidation\Actions\CreateTermReviews;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewMark;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermOpening;
use App\Modules\Students\Models\Student;

/*
| 1.170 (#1142), CV20 a CV24 (RE4 a RE6, RE12, RE13): el jefe de Servicios Escolares revisa un plan de punta a punta: corrige
| una materia, coloca un pendiente, descarta otro, marca el plan revisado y desactiva una carrera con el aviso de sus alumnos.
*/

it('el jefe de Servicios Escolares revisa un plan: corrige una materia, coloca un pendiente, descarta otro, marca el plan revisado y desactiva una carrera con el aviso de sus alumnos', function () {
    $term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    Campus::factory()->create(['code' => 'C2']);
    TermOpening::factory()->create(['term_id' => $term->id, 'modality_id' => modalityOf('PRES')->id]);
    app(CreateTermReviews::class)->handle($term, Catalog::cases());
    schoolServicesHead(['username' => 'escolares']);
    $plansReview = CatalogReview::query()->where('term_id', $term->id)->whereNull('department_id')->where('catalog', Catalog::StudyPlans)->sole();

    $career = Career::factory()->create(['code' => 'ISIC', 'name' => 'Ingeniería en Sistemas Computacionales']);
    $plan = StudyPlan::factory()->for($career)->create(['code' => 'ISIC-2010-224', 'is_current' => true, 'semesters_count' => 9]);
    Student::factory()->count(2)->create(['study_plan_id' => $plan->id]);
    $physics = Subject::factory()->create(['code' => 'SCF-1006', 'name' => 'Física General']);
    StudyPlanSubject::factory()->create(['study_plan_id' => $plan->id, 'subject_id' => $physics->id, 'semester' => 1]);
    $toPlace = StudyPlanSubjectPending::factory()->create(['study_plan_id' => $plan->id, 'subject_id' => Subject::factory()->create(['code' => 'ACD-0001', 'name' => 'Cálculo Pendiente'])->id]);
    $toDiscard = StudyPlanSubjectPending::factory()->create(['study_plan_id' => $plan->id, 'subject_id' => Subject::factory()->create(['code' => 'ACD-0002', 'name' => 'Ajena al Plan'])->id]);

    $page = visit(route('login', absolute: false))
        ->fill('username', 'escolares')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate(route('catalog-validation.review', absolute: false).'?department=servicios-escolares&catalogo=study_plans&revision=todos')
        ->click('@plan-grid-ISIC-2010-224')
        ->waitForText('Física General')
        ->click('Física General')
        ->waitForText('Datos de la materia')
        ->fill('name', 'Física General I')
        ->click('@save-subject')
        ->waitForText('Física General I')
        ->click('[data-testid="tray-pick"][aria-label*="Cálculo Pendiente"]')
        ->waitForText('Agregar a la retícula')
        ->select('[data-testid="place-semester"]', '2')
        ->click('@confirm-place')
        ->waitForText('Cálculo Pendiente')
        ->click('@tray-discard')
        ->waitForText('No es de este plan')
        ->click('@confirm-discard')
        ->waitForText('Nada por colocar')
        ->click('@mark-plan')
        ->waitForText('Revisado por')
        ->navigate(route('catalog-validation.review', absolute: false).'?department=servicios-escolares&catalogo=careers')
        ->click('[data-testid="review-table"] [aria-label="Acciones de ISIC"]')
        ->click('@toggle-ISIC')
        ->waitForText('Tiene 2 alumnos activos.')
        ->assertSee('Desactivarla solo cierra el nuevo ingreso')
        ->click('@confirm-active')
        ->waitForText('Carrera desactivada');

    $page->assertNoJavaScriptErrors();

    expect($physics->fresh()->name)->toBe('Física General I')
        ->and(StudyPlanSubject::query()->where('study_plan_id', $plan->id)->where('subject_id', $toPlace->subject_id)->value('semester'))->toBe(2)
        ->and($toPlace->fresh()->resolved_at)->not->toBeNull()
        ->and($toDiscard->fresh()->discarded_at)->not->toBeNull()
        ->and(CatalogReviewMark::query()->where('catalog_review_id', $plansReview->id)->where('record_id', $plan->id)->exists())->toBeTrue()
        ->and($career->fresh()->is_active)->toBeFalse();
});
