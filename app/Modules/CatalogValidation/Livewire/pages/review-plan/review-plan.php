<?php

use App\Modules\Academic\Enums\StudyPlanStanding;
use App\Modules\Academic\Enums\SubjectKind;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Queries\PlanGridEditorQuery;
use App\Modules\Academic\Queries\StudyPlanFactsQuery;
use App\Modules\Academic\Queries\SubjectAliasQuery;
use App\Modules\CatalogValidation\Actions\CorrectPlanSubject;
use App\Modules\CatalogValidation\Actions\MarkRecordsReviewed;
use App\Modules\CatalogValidation\Actions\UnmarkRecordReviewed;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\CatalogValidationPermission;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Queries\CatalogContentsQuery;
use App\Modules\CatalogValidation\Queries\CatalogRecordsQuery;
use App\Modules\CatalogValidation\Queries\CatalogReviewQuery;
use App\Modules\CatalogValidation\Queries\ReviewOwner;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Support\SemesterGrid;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * La página de un plan en la revisión de Planes de Servicios Escolares (tarea 1.166; CV22, RE1, RE5, RE10; maqueta A de
 * `.impeccable/mocks/decision/revision-escolares-2026-12/a-plan.html`): el encabezado del plan (tipo, si es obligatorio y
 * con cuántos alumnos activos, vigencia, créditos, semestres, carga, materias y por colocar), su retícula con la clave del
 * SII grande y la de Nexus chica en cada mosaico (meta 8), la bandeja «Por colocar» a la izquierda y, al tocar una materia,
 * un drawer para corregirla («También en N planes»: el cambio vale en todos).
 *
 * Sin marca ni avance por materia (RE10): el jefe marca el plan revisado cuando quiera, y solo lo bloquean las materias por
 * colocar (RE5, que hace cumplir MarkRecordsReviewed). En esta tarea la retícula es de solo lectura; las ediciones del lugar
 * y la seriación (1.167) y de los pendientes (1.168) pasan por EditPlanFromReview. Se abren el tronco común y la primera
 * especialidad; las demás bandas están plegadas debajo, con «Desplegar todas».
 *
 * Quien corrige y marca es el jefe de Servicios Escolares (CatalogReviewPolicy::correct y ::mark); el admin y quien
 * pueda ver la revisión la leen sin formulario (CV-S1); el jefe de un departamento académico no entra (CV15). Cada método
 * público vuelve a autorizar, porque la petición puede llegar con una pantalla que abrió otra sesión.
 */
new #[Title('Plan en la revisión')] class extends Component
{
    use Toast;

    /** El plan de la página. El navegador no lo puede cambiar. */
    #[Locked]
    public string $planId;

    /** La fila de la retícula (`study_plan_subjects.id`) que está en el drawer; null sin materia elegida. */
    #[Locked]
    public ?string $selectedId = null;

    public bool $showDrawer = false;

    /**
     * Las especialidades desplegadas (sus ids). Arranca con la primera que tiene materias.
     *
     * @var list<string>
     */
    #[Locked]
    public array $openBands = [];

    public string $name = '';

    public string $theory_hours = '';

    public string $practice_hours = '';

    public string $credits = '';

    /** El tipo de la materia del drawer: `$kind` queda para el tipo de requisito de 1.167. */
    public string $subjectKind = '';

    public bool $needs_lab = false;

    public bool $is_active = true;

    /** La revisión de Planes de la petición, memorizada. */
    private ?CatalogReview $resolvedReview = null;

    public function mount(string $plan, CatalogContentsQuery $contents, PlanGridEditorQuery $grids): void
    {
        $model = $this->plan($contents, $plan);
        $this->planId = $model->getKey();

        $specialties = collect($grids->forPlan($model)['specialties'])->first(fn (array $specialty): bool => $specialty['subjects'] > 0);
        $this->openBands = $specialties === null ? [] : [$specialties['id']];
    }

    /**
     * @return array<string, mixed>
     */
    public function with(PlanGridEditorQuery $grids, StudyPlanFactsQuery $facts, SubjectAliasQuery $aliases, CatalogContentsQuery $contents, CatalogRecordsQuery $records, CatalogReviewQuery $reviews): array
    {
        $review = $this->review();
        $plan = $this->plan($contents);

        $grid = $grids->forPlan($plan);
        $grid = $this->withSiiCodes($grid, $plan, $aliases);
        $rows = array_merge(...array_values($grid['semesters']));
        $selected = $this->selectedId === null ? null : collect($rows)->firstWhere('placement_id', $this->selectedId);

        // Otra sesión quitó la materia que estaba en el drawer.
        if ($this->selectedId !== null && $selected === null) {
            $this->selectedId = null;
            $this->showDrawer = false;
        }

        $specialtiesById = array_column($grid['specialties'], null, 'id');
        $visible = array_map(fn (array $semester): array => array_values(array_filter($semester, fn (array $row): bool => $row['specialty_id'] === null || in_array($row['specialty_id'], $this->openBands, true))), $grid['semesters']);
        $layout = SemesterGrid::place(
            array_map(fn (array $semester): array => array_column($semester, 'specialty_id', 'placement_id'), $visible),
            array_column($grid['specialties'], 'id'),
        );

        $subjectCounts = array_count_values(array_filter(array_column($rows, 'specialty_id')));
        $collapsed = array_values(array_filter(
            array_map(fn (array $specialty): array => [...$specialty, 'subjects' => $subjectCounts[$specialty['id']] ?? 0], $grid['specialties']),
            fn (array $specialty): bool => $specialty['subjects'] > 0 && ! in_array($specialty['id'], $this->openBands, true),
        ));
        $open = array_values(array_filter(
            array_map(fn (array $specialty): array => [...$specialty, 'subjects' => $subjectCounts[$specialty['id']] ?? 0], $grid['specialties']),
            fn (array $specialty): bool => $specialty['subjects'] > 0 && in_array($specialty['id'], $this->openBands, true),
        ));

        $pending = $facts->pendingPlacements([$plan->getKey()])[$plan->getKey()] ?? 0;
        $selectedSubject = $selected === null ? null : KeyLookup::find(Subject::query(), $selected['subject_id']);
        $alsoIn = $selected === null ? 0 : max(0, count($records->subjectPlans([$selected['subject_id']])[$selected['subject_id']] ?? []) - 1);
        $marks = $records->marksOf($review, [$plan->getKey()]);
        $validated = $review->status === ReviewStatus::Validated;
        $canCorrect = Gate::allows('correct', $review) && ! $validated;
        $canMark = Gate::allows('mark', $review);

        return [
            'review' => $review,
            'plan' => $plan,
            'standing' => StudyPlanStanding::of($plan),
            'required' => in_array($plan->getKey(), $facts->withActiveStudentsIds(), true),
            'activeStudents' => $facts->activeStudents()[$plan->getKey()] ?? 0,
            'pending' => $pending,
            'subjectsCount' => count($rows),
            'grid' => ['semesters' => $visible, 'specialties' => $grid['specialties'], 'chains' => $grid['chains'], 'semesters_count' => $grid['semesters_count']],
            'layout' => $layout,
            'bandSubjects' => array_count_values(array_filter(array_column(array_merge(...array_values($visible)), 'specialty_id'))),
            'commonCredits' => array_map(fn (array $semester): int => array_sum(array_column(array_filter($semester, fn (array $row): bool => $row['specialty_id'] === null), 'credits')), $grid['semesters']),
            'collapsed' => $collapsed,
            'openSpecialties' => $open,
            'specialtiesById' => $specialtiesById,
            'selected' => $selected === null ? null : [...$selected, 'height' => $this->heightOf($grid['semesters'][$selected['semester']] ?? [], $selected)],
            'selectedSubject' => $selectedSubject,
            'alsoIn' => $alsoIn,
            'mark' => isset($marks[$plan->getKey()]) ? $this->describeMark($marks[$plan->getKey()]) : null,
            'canCorrect' => $canCorrect,
            'editReason' => $validated ? 'La revisión de Planes ya está validada: reábrela para editar la retícula.' : null,
            'canMark' => $canMark,
            'markReason' => $this->markReason($review, $pending),
            'kinds' => array_map(fn (SubjectKind $kind): array => ['id' => $kind->value, 'name' => $kind->label()], SubjectKind::cases()),
            'tabs' => $this->tabs($review, $reviews, $contents),
            'backUrl' => route('catalog-validation.review', ['department' => ReviewOwner::SCHOOL_SERVICES, 'catalogo' => Catalog::StudyPlans->value]),
        ];
    }

    /**
     * Abre en el drawer la materia de la fila `$id` del plan, con su formulario si quien mira puede corregirla.
     */
    public function select(string $id, CatalogContentsQuery $contents, PlanGridEditorQuery $grids): void
    {
        $this->authorize('view', $this->review());
        $placement = $grids->placementOrFail($this->plan($contents), $id);
        $subject = KeyLookup::findOrFail(Subject::query(), $placement->subject_id);

        $this->resetValidation();
        $this->selectedId = $placement->getKey();
        $this->name = $subject->name;
        $this->theory_hours = (string) $subject->theory_hours;
        $this->practice_hours = (string) $subject->practice_hours;
        $this->credits = (string) $subject->credits;
        $this->subjectKind = $subject->kind?->value ?? '';
        $this->needs_lab = (bool) $subject->needs_lab;
        $this->is_active = (bool) $subject->is_active;
        $this->showDrawer = true;
    }

    public function closeDrawer(): void
    {
        $this->showDrawer = false;
        $this->selectedId = null;
        $this->resetValidation();
    }

    /**
     * Cierra el drawer cuando el navegador lo cierra (Esc, el velo o la X): quita la materia elegida.
     */
    public function updatedShowDrawer(bool $open): void
    {
        if (! $open) {
            $this->closeDrawer();
        }
    }

    /**
     * CV22: corrige la materia del drawer en todos sus planes. No la marca (RE10).
     */
    public function saveSubject(CorrectPlanSubject $correct, CatalogContentsQuery $contents, PlanGridEditorQuery $grids): void
    {
        $review = $this->review();
        $this->authorize('correct', $review);
        $plan = $this->plan($contents);
        $placement = $grids->placementOrFail($plan, (string) $this->selectedId);
        $subject = KeyLookup::findOrFail(Subject::query(), $placement->subject_id);

        $data = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'theory_hours' => ['required', 'integer', 'min:0', 'max:32767'],
            'practice_hours' => ['required', 'integer', 'min:0', 'max:32767'],
            'credits' => ['required', 'integer', 'min:0', 'max:32767'],
            'subjectKind' => ['nullable', Rule::enum(SubjectKind::class)],
            'needs_lab' => ['boolean'],
            'is_active' => ['boolean'],
        ]);

        $subject = $correct->handle($review, $plan, $subject, [
            'name' => $data['name'],
            'theory_hours' => (int) $data['theory_hours'],
            'practice_hours' => (int) $data['practice_hours'],
            'credits' => (int) $data['credits'],
            'kind' => (string) $data['subjectKind'],
            'needs_lab' => (bool) $data['needs_lab'],
            'is_active' => (bool) $data['is_active'],
        ], $this->user());

        $this->success($subject->wasChanged() ? 'Materia actualizada' : 'Sin cambios', e("{$subject->code} · {$subject->name}"));
        $this->closeDrawer();
        $this->dispatch('review-plan-changed');
    }

    /**
     * «Marcar plan revisado» (CV22): su retícula y sus materias están bien. RE5 lo bloquea con materias por colocar.
     */
    public function markPlan(MarkRecordsReviewed $mark, CatalogContentsQuery $contents): void
    {
        $review = $this->review();
        $this->authorize('mark', $review);
        $plan = $this->plan($contents);

        $mark->handle($review, [$plan->getKey()], $this->user());

        $this->success('Plan revisado', e($plan->code));
    }

    public function unmarkPlan(UnmarkRecordReviewed $unmark, CatalogContentsQuery $contents): void
    {
        $review = $this->review();
        $this->authorize('mark', $review);

        $unmark->handle($review, $this->plan($contents), $this->user());
    }

    /**
     * Despliega o pliega la banda de una especialidad del plan.
     */
    public function toggleBand(string $specialtyId, PlanGridEditorQuery $grids, CatalogContentsQuery $contents): void
    {
        $this->authorize('view', $this->review());
        $specialty = $grids->specialtyOrFail($this->plan($contents), $specialtyId);

        $this->openBands = in_array($specialty->getKey(), $this->openBands, true)
            ? array_values(array_diff($this->openBands, [$specialty->getKey()]))
            : [...$this->openBands, $specialty->getKey()];
    }

    public function expandAll(PlanGridEditorQuery $grids, CatalogContentsQuery $contents): void
    {
        $this->authorize('view', $this->review());

        $this->openBands = array_column($grids->forPlan($this->plan($contents))['specialties'], 'id');
    }

    /**
     * Otra parte de la página (la bandeja, 1.167 y 1.168) cambió el plan: al pintar, todo se pone al día.
     */
    #[On('review-plan-changed')]
    public function planChanged(): void
    {
        $this->authorize('view', $this->review());
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => 'nombre',
            'theory_hours' => 'horas de teoría',
            'practice_hours' => 'horas de práctica',
            'credits' => 'créditos',
            'subjectKind' => 'tipo de materia',
        ];
    }

    /**
     * La revisión de Planes de Servicios Escolares del periodo activo: 403 si el usuario no ve las de Servicios Escolares
     * (el jefe de un departamento académico, CV15), 404 si no hay periodo o la revisión no está abierta.
     */
    private function review(): CatalogReview
    {
        if ($this->resolvedReview !== null) {
            return $this->resolvedReview;
        }

        $actor = app(Actor::class);
        abort_unless(CatalogReviewQuery::allowsOn($actor, CatalogValidationPermission::ReviewView, ReviewOwner::SCHOOL_SERVICES), 403);

        $term = $actor->loadTerm() ?? abort(404);
        $review = app(CatalogReviewQuery::class)->forOwner($term, ReviewOwner::schoolServices())
            ->first(fn (CatalogReview $candidate): bool => $candidate->catalog === Catalog::StudyPlans) ?? abort(404);
        $this->authorize('view', $review);

        return $this->resolvedReview = $review->setRelation('term', $term);
    }

    /**
     * El plan de la página, dentro de la revisión (404 si es de otra carrera borrada o no existe).
     */
    private function plan(CatalogContentsQuery $contents, ?string $id = null): StudyPlan
    {
        /** @var StudyPlan $plan */
        $plan = $contents->findOrFail($this->review(), $id ?? $this->planId);

        return $plan->loadMissing('career');
    }

    private function user(): User
    {
        return app(Actor::class)->user() ?? abort(403);
    }

    /**
     * La clave del SII de cada mosaico (meta 8): la del alias de la materia en este plan; si no tiene, el menor alias que
     * tenga en otro plan (SubjectAliasQuery::primaryCodes); si no, queda la de Nexus. También en los requisitos.
     *
     * @param  array{semesters: array<int, list<array<string, mixed>>>, specialties: list<array<string, mixed>>, chains: list<array<string, mixed>>, semesters_count: int}  $grid
     * @return array{semesters: array<int, list<array<string, mixed>>>, specialties: list<array<string, mixed>>, chains: list<array<string, mixed>>, semesters_count: int}
     */
    private function withSiiCodes(array $grid, StudyPlan $plan, SubjectAliasQuery $aliases): array
    {
        $rows = array_merge(...array_values($grid['semesters']));
        $missing = array_column(array_filter($rows, fn (array $row): bool => $row['sii_code'] === null), 'subject_id');
        $primary = $aliases->primaryCodes($missing, $plan->getKey());
        $siiCodes = [];

        foreach ($rows as $row) {
            $siiCodes[$row['subject_id']] = $row['sii_code'] ?? (($primary[$row['subject_id']]['secondary'] ?? null) !== null ? $primary[$row['subject_id']]['primary'] : null);
        }

        foreach ($grid['semesters'] as $semester => $semesterRows) {
            foreach ($semesterRows as $index => $row) {
                $row['sii_code'] = $siiCodes[$row['subject_id']] ?? null;

                foreach (['requires', 'required_by'] as $side) {
                    $row[$side] = array_map(fn (array $requisite): array => [...$requisite, 'sii_code' => $siiCodes[$requisite['subject_id']] ?? null], $row[$side]);
                }

                $grid['semesters'][$semester][$index] = $row;
            }
        }

        return $grid;
    }

    /**
     * La altura de la materia en su semestre: su lugar, de arriba abajo, entre las de su misma sección (tronco común o
     * especialidad).
     *
     * @param  list<array<string, mixed>>  $semester
     * @param  array<string, mixed>  $selected
     */
    private function heightOf(array $semester, array $selected): int
    {
        $section = array_values(array_filter($semester, fn (array $row): bool => $row['specialty_id'] === $selected['specialty_id']));

        return ((int) array_search($selected['placement_id'], array_column($section, 'placement_id'), true)) + 1;
    }

    /**
     * Por qué «Marcar plan revisado» está deshabilitado: la revisión validada (CV-S2) o las materias por colocar (RE5).
     */
    private function markReason(CatalogReview $review, int $pending): ?string
    {
        if ($review->status === ReviewStatus::Validated) {
            return 'La revisión ya está validada: reábrela para corregir u observar.';
        }

        if ($pending === 0) {
            return null;
        }

        $code = StudyPlan::query()->whereKey($this->planId)->value('code');

        return "El plan {$code} tiene ".($pending === 1 ? '1 materia por colocar' : "{$pending} materias por colocar").': colócalas o descártalas antes de marcarlo revisado.';
    }

    /**
     * Quién y cuándo marcó el plan, en la zona de la aplicación. Es el mismo texto que `describeMarks` de la lista de la
     * revisión; lo unifica CatalogRecordsQuery::markLabel (tarea 1.164).
     *
     * TODO(1.170): usar CatalogRecordsQuery::markLabel.
     *
     * @param  array{by: ?string, at: CarbonImmutable}  $mark
     * @return array{short: string, long: string}
     */
    private function describeMark(array $mark): array
    {
        $at = $mark['at']->timezone(config('app.timezone'));
        $by = $mark['by'] ?? 'un usuario ya dado de baja';

        return [
            'short' => "{$by} · {$at->translatedFormat('j M, H:i')}",
            'long' => "Lo marcó {$by} el {$at->translatedFormat('j M Y, H:i')}.",
        ];
    }

    /**
     * Las pestañas del catálogo de Servicios Escolares, como en la lista de la revisión.
     *
     * @return list<array{catalog: Catalog, status: ReviewStatus, reviewed: array{reviewed: int, total: int}}>
     */
    private function tabs(CatalogReview $review, CatalogReviewQuery $reviews, CatalogContentsQuery $contents): array
    {
        $all = $reviews->forOwner($review->term_id, ReviewOwner::schoolServices())->filter(fn (CatalogReview $candidate): bool => Gate::allows('view', $candidate));
        $progress = $contents->progressOf($all);

        return $all->map(fn (CatalogReview $candidate): array => ['catalog' => $candidate->catalog, 'status' => $candidate->status, 'reviewed' => $progress[$candidate->getKey()]])->values()->all();
    }
};
