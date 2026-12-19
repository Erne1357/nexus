<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherDepartment;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Actions\RefreshTeacherTermLoads;
use App\Modules\Staffing\Actions\Validation\MarkTeacherLoadReviewed;
use App\Modules\Staffing\Actions\Validation\UnmarkTeacherLoadReviewed;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Enums\TeacherLoadReviewState;
use App\Modules\Staffing\Models\LoadTeacherReview;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Queries\TeacherLoadsBoardQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| VC-07 (tarea 1.131): el jefe o el JPD marcan revisada la carga del periodo de un docente de su departamento desde
| «Carga por docente». El estado se calcula con los grupos que el tablero le cuenta: «Por revisar», «Revisada» o
| «Cambió desde la revisión». No detiene el cierre ni avisa a nadie.
*/

beforeEach(function () {
    departmentHeadFocus(false);

    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027', 'starts_on' => '2027-01-18']);
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    $this->sc = Department::factory()->create(['code' => 'SC', 'name' => 'Sistemas y Computación']);
    $this->cb = Department::factory()->create(['code' => 'CB', 'name' => 'Ciencias Básicas']);
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['campus_id' => $this->campus->id, 'department_id' => $this->sc->id])->create(['name' => 'Laura Ramos']);
    $this->teacher = reviewTeacher('Pablo Libre');
    $this->first = reviewGroup($this->teacher, 'A1');
    app(RefreshTeacherTermLoads::class)->handle($this->term);
});

function reviewTeacher(string $name): Teacher
{
    $teacher = Teacher::factory()->adscribedTo(test()->sc)->create(['name' => $name]);
    TeacherPosition::factory()->for($teacher)->tiempoCompleto()->create();

    return $teacher;
}

/**
 * @param  array<string, mixed>  $attributes
 */
function reviewGroup(Teacher $teacher, string $code, array $attributes = []): Group
{
    return Group::factory()->create([
        'term_id' => test()->term->id, 'campus_id' => test()->campus->id, 'teacher_id' => $teacher->id, 'code' => $code,
        'subject_id' => Subject::factory()->create(['theory_hours' => 4, 'practice_hours' => 0, 'name' => "Materia {$code}"])->id,
        ...$attributes,
    ]);
}

function markLoadReviewed(?Teacher $teacher = null, ?User $by = null, ?Department $department = null): LoadTeacherReview
{
    return app(MarkTeacherLoadReviewed::class)->handle($by ?? test()->jefe, test()->term, $department ?? test()->sc, $teacher ?? test()->teacher);
}

function loadReviewState(?Teacher $teacher = null, ?Department $department = null): TeacherLoadReviewState
{
    $board = app(TeacherLoadsBoardQuery::class)->forDepartment(test()->term, $department ?? test()->sc);

    return $board->reviewOf(collect($board->rows)->firstWhere('teacherId', ($teacher ?? test()->teacher)->id));
}

function reviewsPage(?User $user = null, array $query = []): Testable
{
    return Livewire::withQueryParams($query)->actingAs($user ?? test()->jefe)->test('staffing::pages.teacher-loads');
}

describe('Actions', function () {
    it('VC-07: marcar guarda quién, cuándo y los grupos del docente, y va a la bitácora; marcar otra vez sin cambios no escribe', function () {
        $second = reviewGroup($this->teacher, 'A2');
        reviewGroup($this->teacher, 'A3', ['status' => GroupStatus::Cancelled]);
        reviewGroup(reviewTeacher('Otra Docente'), 'B1');

        $review = markLoadReviewed();

        expect($review->teacher_id)->toBe($this->teacher->id)
            ->and($review->term_id)->toBe($this->term->id)
            ->and($review->department_id)->toBe($this->sc->id)
            ->and($review->reviewed_by)->toBe($this->jefe->id)
            ->and($review->reviewed_at)->not->toBeNull()
            ->and($review->fresh()->group_ids)->toEqualCanonicalizing([$this->first->id, $second->id]);

        $log = Activity::query()->where('event', 'teacher_load_reviewed')->sole();
        expect($log->causer_id)->toBe($this->jefe->id)
            ->and($log->subject_id)->toBe($this->teacher->id)
            ->and($log->properties['group_ids'])->toEqualCanonicalizing([$this->first->id, $second->id]);

        $this->travel(5)->minutes();
        $again = markLoadReviewed(by: User::factory()->withRole(Role::JefeProyectoDocente, ['department_id' => $this->sc->id])->create());

        expect($again->id)->toBe($review->id)
            ->and($again->reviewed_by)->toBe($this->jefe->id)
            ->and($again->reviewed_at->equalTo($review->reviewed_at))->toBeTrue()
            ->and(LoadTeacherReview::query()->count())->toBe(1)
            ->and(Activity::query()->where('event', 'teacher_load_reviewed')->count())->toBe(1);
    });

    it('VC-07: quitar la revisión borra la marca y deja en la bitácora sus grupos, quién y cuándo; sin marca no hace nada', function () {
        $review = markLoadReviewed();

        app(UnmarkTeacherLoadReviewed::class)->handle($this->jefe, $this->term, $this->sc, $this->teacher);
        app(UnmarkTeacherLoadReviewed::class)->handle($this->jefe, $this->term, $this->sc, $this->teacher);

        $log = Activity::query()->where('event', 'teacher_load_unreviewed')->sole();

        expect(LoadTeacherReview::query()->count())->toBe(0)
            ->and($log->subject_id)->toBe($this->teacher->id)
            ->and($log->properties['group_ids'])->toBe([$this->first->id])
            ->and($log->properties['reviewed_by'])->toBe($this->jefe->id)
            ->and($log->properties['reviewed_at'])->toBe($review->reviewed_at->toIso8601String())
            ->and(loadReviewState())->toBe(TeacherLoadReviewState::Pending);
    });
});

describe('estados', function () {
    it('VC-07: «Por revisar» sin marca, «Revisada» con sus grupos de hoy y «Cambió desde la revisión» si cambian; marcar otra vez la deja revisada', function () {
        expect(loadReviewState())->toBe(TeacherLoadReviewState::Pending);

        markLoadReviewed();
        expect(loadReviewState())->toBe(TeacherLoadReviewState::Reviewed);

        $added = reviewGroup($this->teacher, 'A2');
        expect(loadReviewState())->toBe(TeacherLoadReviewState::Changed);

        markLoadReviewed();
        expect(loadReviewState())->toBe(TeacherLoadReviewState::Reviewed)
            ->and(Activity::query()->where('event', 'teacher_load_reviewed')->count())->toBe(2);

        $added->update(['status' => GroupStatus::Cancelled]);
        expect(loadReviewState())->toBe(TeacherLoadReviewState::Changed);

        $added->update(['status' => GroupStatus::Planned]);
        $this->first->update(['teacher_id' => null]);
        expect(loadReviewState())->toBe(TeacherLoadReviewState::Changed);
    });

    it('VC-07: cuenta los grupos que el tablero le muestra, también los que imparte otro departamento (GD-01)', function () {
        $foreign = reviewGroup($this->teacher, 'E1', ['teaching_department_id' => $this->cb->id]);

        expect(markLoadReviewed()->fresh()->group_ids)->toEqualCanonicalizing([$this->first->id, $foreign->id])
            ->and(loadReviewState())->toBe(TeacherLoadReviewState::Reviewed);
    });

    it('VC-07: la marca es del departamento que revisa: la del jefe de Sistemas no cuenta en Ciencias Básicas', function () {
        TeacherDepartment::factory()->create(['teacher_id' => $this->teacher->id, 'department_id' => $this->cb->id, 'is_primary' => false]);
        markLoadReviewed();

        expect(loadReviewState())->toBe(TeacherLoadReviewState::Reviewed)
            ->and(loadReviewState(department: $this->cb))->toBe(TeacherLoadReviewState::Pending);
    });

    it('VC-07: el estado de todos los docentes sale de una consulta, sin importar cuántos haya', function () {
        markLoadReviewed();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(TeacherLoadsBoardQuery::class)->forDepartment($this->term, $this->sc);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $before = $count();

        foreach (range(1, 4) as $i) {
            reviewGroup($teacher = reviewTeacher("Docente {$i}"), "Z{$i}");
            LoadTeacherReview::factory()->create(['teacher_id' => $teacher->id, 'term_id' => $this->term->id, 'department_id' => $this->sc->id, 'reviewed_by' => $this->jefe->id]);
        }

        app(RefreshTeacherTermLoads::class)->handle($this->term);

        expect($count())->toBe($before);
    });
});

describe('pantalla', function () {
    it('VC-07: cada docente dice su estado y el mosaico y el filtro «Por revisar» cuentan los que faltan y los que cambiaron', function () {
        $reviewed = reviewTeacher('Olga Revisada');
        reviewGroup($reviewed, 'R1');
        $changed = reviewTeacher('Nora Cambiada');
        reviewGroup($changed, 'N1');
        app(RefreshTeacherTermLoads::class)->handle($this->term);
        markLoadReviewed($reviewed);
        markLoadReviewed($changed);
        reviewGroup($changed, 'N2');

        $dom = domOf(reviewsPage()->html());
        $state = fn (Teacher $teacher): string => textOf($dom->querySelector("[data-teacher=\"{$teacher->id}\"] [data-testid=tile-review]"));

        expect($state($this->teacher))->toBe('Por revisar')
            ->and($dom->querySelector("[data-teacher=\"{$this->teacher->id}\"]")->querySelector('div'))->toBeNull()
            ->and($state($reviewed))->toBe('Revisada')
            ->and($state($changed))->toBe('Cambió desde la revisión')
            ->and(textOf($dom->querySelector('[data-testid=kpi-por-revisar]')))->toBe('2')
            ->and(textOf($dom->querySelector('[data-testid=state-por-revisar]')))->toContain('2');

        reviewsPage(query: ['estado' => 'por-revisar'])
            ->assertSet('state', 'por-revisar')
            ->assertSee('Pablo Libre')
            ->assertSee('Nora Cambiada')
            ->assertDontSee('Olga Revisada');
    });

    it('VC-07: el jefe marca y quita la revisión desde el cajón del docente', function () {
        $page = reviewsPage()->call('open', $this->teacher->id)
            ->assertSeeHtml('data-testid="review-mark"')
            ->assertDontSeeHtml('data-testid="review-unmark"')
            ->call('markReviewed');

        expect(lastToastOf($page)['title'])->toBe('Carga revisada')
            ->and(loadReviewState())->toBe(TeacherLoadReviewState::Reviewed);
        $page->assertSeeHtml('data-testid="review-unmark"')
            ->assertSee('Revisada por Laura Ramos')
            ->call('unmarkReviewed');

        expect(loadReviewState())->toBe(TeacherLoadReviewState::Pending);
    });

    it('VC-07: el jefe de proyecto docente del departamento también marca', function () {
        $jpd = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->campus->id, 'department_id' => $this->sc->id])->create();

        reviewsPage($jpd)->call('open', $this->teacher->id)->call('markReviewed');

        expect(LoadTeacherReview::query()->sole()->reviewed_by)->toBe($jpd->id);
    });

    it('VC-07: con una selección viva del departamento, el cajón dice el estado del docente en ella', function () {
        reviewsPage()->call('open', $this->teacher->id)->assertDontSeeHtml('data-testid="review-selection"');

        $selection = Selection::factory()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $this->sc->id, 'status' => SelectionStatus::Running]);
        SelectionEntry::factory()->create(['selection_id' => $selection->id, 'teacher_id' => $this->teacher->id, 'status' => SelectionEntryStatus::Done]);

        reviewsPage()->call('open', $this->teacher->id)
            ->assertSeeHtml('data-testid="review-selection"')
            ->assertSee('Terminó');
    });
});

it('SEL-27: si al docente lo carga el jefe, el cajón lo dice en lugar de su estado de espera', function () {
    $selection = Selection::factory()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $this->sc->id, 'status' => SelectionStatus::Running]);
    SelectionEntry::factory()->create(['selection_id' => $selection->id, 'teacher_id' => $this->teacher->id, 'status' => SelectionEntryStatus::Waiting, 'loaded_by_head' => true]);

    $page = reviewsPage()->call('open', $this->teacher->id);

    expect(textOf(domOf($page->html())->querySelector('[data-testid="review-selection"]')))->toContain('En la orden de selección: Lo carga el jefe')->not->toContain('Esperando');
});

it('VC-07 y SEL-16: si el docente trae elección previa, el cajón dice «Elección previa» como el orden y el monitor, aunque también lo cargue el jefe', function () {
    $selection = Selection::factory()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $this->sc->id, 'status' => SelectionStatus::Running]);
    SelectionEntry::factory()->create(['selection_id' => $selection->id, 'teacher_id' => $this->teacher->id, 'status' => SelectionEntryStatus::Done, 'prior_choice_at' => now(), 'loaded_by_head' => true]);

    $page = reviewsPage()->call('open', $this->teacher->id);

    expect(textOf(domOf($page->html())->querySelector('[data-testid="review-selection"]')))->toContain('En la orden de selección: Elección previa')->not->toContain('Terminó');
});

describe('alcance', function () {
    it('VC-07: el jefe de otro departamento no marca este ni ve sus marcas; un docente no marca', function () {
        TeacherDepartment::factory()->create(['teacher_id' => $this->teacher->id, 'department_id' => $this->cb->id, 'is_primary' => false]);
        markLoadReviewed();
        $otherHead = User::factory()->withRole(Role::JefeDepartamento, ['campus_id' => $this->campus->id, 'department_id' => $this->cb->id])->create();
        $teacherUser = User::factory()->withRole(Role::Docente)->create();
        $modality = modalityOf('PRES');

        expect(Gate::forUser($this->jefe)->allows('review', [LoadTeacherReview::class, $this->sc, $modality]))->toBeTrue()
            ->and(Gate::forUser($otherHead)->allows('review', [LoadTeacherReview::class, $this->sc, $modality]))->toBeFalse()
            ->and(Gate::forUser($teacherUser)->allows('review', [LoadTeacherReview::class, $this->sc, $modality]))->toBeFalse();

        reviewsPage($otherHead, ['depto' => 'SC'])->assertForbidden();

        $dom = domOf(reviewsPage($otherHead)->html());
        expect(textOf($dom->querySelector("[data-teacher=\"{$this->teacher->id}\"] [data-testid=tile-review]")))->toBe('Por revisar');

        reviewsPage($otherHead)->call('open', $this->teacher->id)->call('unmarkReviewed');
        expect(LoadTeacherReview::query()->sole()->department_id)->toBe($this->sc->id);
    });

    it('VC-07: Subdirección ve el estado pero no el botón y no puede marcar', function () {
        $subdireccion = User::factory()->withRole(Role::Subdireccion)->create();

        reviewsPage($subdireccion, ['depto' => 'SC'])->call('open', $this->teacher->id)
            ->assertSee('Por revisar')
            ->assertDontSeeHtml('data-testid="review-mark"')
            ->call('markReviewed')
            ->assertForbidden();

        expect(LoadTeacherReview::query()->count())->toBe(0);
    });

    it('VC-07: marcar no avisa a nadie', function () {
        Notification::fake();

        reviewsPage()->call('open', $this->teacher->id)->call('markReviewed');

        Notification::assertNothingSent();
    });
});
