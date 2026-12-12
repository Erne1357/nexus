<?php

use App\Modules\Academic\Actions\AddPrerequisite;
use App\Modules\Academic\Actions\MovePlacement;
use App\Modules\Academic\Actions\PlaceSubject;
use App\Modules\Academic\Actions\RemovePlacement;
use App\Modules\Academic\Actions\RemovePrerequisite;
use App\Modules\Academic\Actions\UpdatePlacement;
use App\Modules\Academic\Actions\UpdatePrerequisite;
use App\Modules\Academic\Actions\UpdateSpecialty;
use App\Modules\Academic\Enums\PrerequisiteKind;
use App\Modules\Academic\Enums\StudyPlanStanding;
use App\Modules\Academic\Enums\SubjectKind;
use App\Modules\Academic\Models\Specialty;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Models\SubjectPrerequisite;
use App\Modules\Academic\Queries\PlanGridEditorQuery;
use App\Modules\Academic\Queries\StudyPlanFactsQuery;
use App\Modules\Academic\Queries\SubjectAliasQuery;
use App\Modules\Academic\Rules\PlacementRules;
use App\Modules\Academic\Rules\SeriationRules;
use App\Modules\CatalogValidation\Actions\CorrectPlanSubject;
use App\Modules\CatalogValidation\Actions\EditPlanFromReview;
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
use App\Modules\CatalogValidation\Rules\CatalogReviewRules;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Support\SemesterGrid;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
 * colocar (RE5, que hace cumplir MarkRecordsReviewed). Quien corrige (CatalogReviewPolicy::correct) edita la retícula aquí
 * mismo (tarea 1.167, CV23, RE3, RE8, #278): arrastra una materia a otro semestre y altura (`moveTile`, MovePlacement), la
 * reordena con «Altura» en el panel, cambia su lugar, agrega y quita materias, edita su seriación y activa o desactiva
 * las especialidades. Todo pasa por EditPlanFromReview con la Action de Academic y reusa los parciales del editor del plan
 * (academic::plan.*) con las mismas propiedades; los de los pendientes (1.168) van en la bandeja. Se abren el tronco común y
 * la primera especialidad; las demás bandas están plegadas debajo, con «Desplegar todas».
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

    /** El tipo de la materia del drawer: `$kind` es el del requisito (como en academic::pages.plan). */
    public string $subjectKind = '';

    public bool $needs_lab = false;

    public bool $is_active = true;

    /** El semestre de la materia del panel (lo que manda el select); se llena al elegirla. */
    public string $semester = '';

    /** La especialidad de la materia del panel; '' es el tronco común. */
    public string $specialty_id = '';

    /** La altura de la materia del panel dentro de su sección del semestre (D21, #278). */
    public string $height = '';

    public bool $is_required = true;

    /** La confirmación de quitar de la retícula la materia del panel. */
    public bool $showRemove = false;

    /** «Agregar materia»: el modal con la búsqueda en el catálogo. */
    public bool $showAdd = false;

    public string $addSearch = '';

    #[Locked]
    public ?string $addSubjectId = null;

    #[Locked]
    public string $addSubjectCode = '';

    public string $addSemester = '1';

    public string $addSpecialtyId = '';

    public bool $addIsRequired = true;

    /** «Agregar requisito»: lo que se busca entre las materias de esta retícula. */
    public string $requisiteSearch = '';

    #[Locked]
    public ?string $prerequisite_subject_id = null;

    /** El tipo del REQUISITO nuevo (`seriacion` o `correquisito`); el de la materia es `$subjectKind`. */
    public string $kind = 'seriacion';

    /**
     * El tipo de cada requisito de la materia del panel, por id de la seriación. Al pintar vuelve a tener lo de la base.
     *
     * @var array<string, string>
     */
    public array $kinds = [];

    /**
     * La seriación rechazada por cerrar un ciclo, para pintar su cadena.
     *
     * @var array{subject_id: string, prerequisite_subject_id: string}|null
     */
    #[Locked]
    public ?array $cycle = null;

    /** Cuántas materias de la retícula muestra «Agregar requisito». */
    private const int REQUISITE_LIMIT = 8;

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
        $validated = $review->status === ReviewStatus::Validated;
        $canCorrect = Gate::allows('correct', $review) && ! $validated;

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
            // Quien edita ve también las especialidades sin materias: son las que necesita activar o desactivar (RE8).
            fn (array $specialty): bool => ($specialty['subjects'] > 0 || $canCorrect) && ! in_array($specialty['id'], $this->openBands, true),
        ));
        $open = array_values(array_filter(
            array_map(fn (array $specialty): array => [...$specialty, 'subjects' => $subjectCounts[$specialty['id']] ?? 0], $grid['specialties']),
            fn (array $specialty): bool => $specialty['subjects'] > 0 && in_array($specialty['id'], $this->openBands, true),
        ));

        $pending = $facts->pendingPlacements([$plan->getKey()])[$plan->getKey()] ?? 0;
        $selectedSubject = $selected === null ? null : KeyLookup::find(Subject::query(), $selected['subject_id']);
        $alsoIn = $selected === null ? 0 : max(0, count($records->subjectPlans([$selected['subject_id']])[$selected['subject_id']] ?? []) - 1);
        $marks = $records->marksOf($review, [$plan->getKey()]);
        $canMark = Gate::allows('mark', $review);

        // Meta 8: los paneles (seriación, quitar) muestran la clave del SII; el mosaico recibe la fila original.
        $panelRows = array_map($this->forPanels(...), $rows);
        $panel = $selected === null ? null : collect($panelRows)->firstWhere('placement_id', $selected['placement_id']);
        $offeredSemesters = PlacementRules::offeredSemesters($plan->semesters_count, $grid['semesters_count']);
        $this->kinds = $panel === null ? [] : array_column($panel['requires'], 'kind', 'prerequisite_id');

        if ($panel === null) {
            $this->showRemove = false;
        }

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
            'canEditGrid' => $canCorrect,
            'panel' => $panel,
            'offeredSemesters' => $offeredSemesters,
            'placementOptions' => $panel === null ? null : [
                'semesters' => $this->semesterOptions(max($offeredSemesters, $panel['semester'])),
                'specialties' => $this->specialtyOptions($grid['specialties'], $panel['specialty_id']),
                'heights' => $this->heightOptions($grid['semesters']),
            ],
            'removal' => $this->showRemove && $panel !== null ? ['orphans' => PlanGridEditorQuery::removalOrphans($panelRows, $panel)] : null,
            'addOptions' => $this->showAdd ? [
                'semesters' => $this->semesterOptions($offeredSemesters),
                'specialties' => $this->specialtyOptions($grid['specialties']),
            ] : null,
            'catalog' => $this->showAdd ? $grids->catalog($plan, $this->addSearch) : null,
            'kindOptions' => array_map(fn (PrerequisiteKind $kind): array => ['id' => $kind->value, 'name' => $kind->label()], PrerequisiteKind::cases()),
            'requisiteOptions' => $panel === null ? null : PlanGridEditorQuery::requisiteOptions($panelRows, $panel, $this->requisiteSearch, $this->prerequisite_subject_id, self::REQUISITE_LIMIT),
            'cyclePath' => $panel === null || $this->cycle === null ? null : SeriationRules::cycleCodes($panelRows, $this->cycle['subject_id'], $this->cycle['prerequisite_subject_id']),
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
        $this->fillPlace($placement, $grids->forPlan($this->plan($contents))['semesters']);
        $this->showRemove = false;
        $this->resetRequisiteForm();
        $this->showDrawer = true;
    }

    public function closeDrawer(): void
    {
        $this->showDrawer = false;
        $this->showRemove = false;
        $this->selectedId = null;
        $this->resetValidation();
        $this->resetRequisiteForm();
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

        try {
            $subject = $correct->handle($review, $plan, $subject, [
                'name' => $data['name'],
                'theory_hours' => (int) $data['theory_hours'],
                'practice_hours' => (int) $data['practice_hours'],
                'credits' => (int) $data['credits'],
                'kind' => (string) $data['subjectKind'],
                'needs_lab' => (bool) $data['needs_lab'],
                'is_active' => (bool) $data['is_active'],
            ], $this->user());
        } catch (ValidationException $exception) {
            // El campo del tipo de la materia se llama `subjectKind`: `kind` es el tipo del requisito.
            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(fn (array $messages, string $key): array => [$key === 'kind' ? 'subjectKind' : $key => $messages])->all());
        }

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
     * Suelta una materia en otro lugar de la retícula (`wire:sort`, grupo `reticula`, el semestre como `groupId`; CV23, RE3,
     * #278): `$position` es el lugar que ocupa entre las materias que se ven del semestre destino (`$semester`; null es el
     * suyo), empezando en 0. La deja a esa altura dentro de su sección con MovePlacement; soltarla en otra sección no la
     * cambia de sección, la deja al principio o al final de la suya y lo avisa. Una fila de otro plan no existe (404).
     */
    public function moveTile(string $id, int $position, ?string $semester = null): void
    {
        $review = $this->review();
        $this->authorize('correct', $review);
        $grids = app(PlanGridEditorQuery::class);
        $plan = $this->plan(app(CatalogContentsQuery::class));
        $placement = $grids->placementOrFail($plan, $id);

        if ($semester !== null && $semester !== '' && ! ctype_digit($semester)) {
            throw ValidationException::withMessages(['semester' => 'El semestre no es válido.']);
        }

        $target = $semester === null || $semester === '' ? $placement->semester : (int) $semester;
        // Lo que se pinta del semestre destino: tronco común y especialidades abiertas, sin la arrastrada.
        $shown = array_values(array_filter(
            $grids->forPlan($plan)['semesters'][$target] ?? [],
            fn (array $row): bool => $row['placement_id'] !== $id && ($row['specialty_id'] === null || in_array($row['specialty_id'], $this->openBands, true)),
        ));
        $drop = PlanGridEditorQuery::heightFromDrop($shown, $placement->specialty_id, $position);
        $user = $this->user();

        try {
            $this->edit($review, $plan, fn () => app(MovePlacement::class)->handle($placement, $target, $drop['height'], $user));
        } catch (ValidationException $exception) {
            if (! isset($exception->errors()['placements'])) {
                throw $exception;
            }

            $this->info('La retícula cambió', 'La retícula ya está al día; vuelve a intentarlo.');

            return;
        }

        if ($drop['crossed']) {
            $this->info('Se queda en su sección', 'Para cambiarla de especialidad, usa «Especialidad» en el panel.');
        }
    }

    /**
     * Guarda el lugar de la materia de la fila `$id` (la del drawer): su semestre, su especialidad, si es obligatoria y, si
     * el usuario la cambió, su altura dentro de su sección del semestre (D21, #278; cambiar de semestre sin elegir altura la
     * deja al final). Los errores de las Actions caen en su campo.
     */
    public function savePlace(string $id): void
    {
        $review = $this->review();
        $this->authorize('correct', $review);
        $grids = app(PlanGridEditorQuery::class);
        $plan = $this->plan(app(CatalogContentsQuery::class));
        $placement = $grids->placementOrFail($plan, $id);
        $data = $this->validate([
            'semester' => ['required', 'integer'],
            'specialty_id' => ['nullable', 'string'],
            'is_required' => ['boolean'],
            'height' => ['nullable', 'integer', 'min:1'],
        ]);
        $heightBefore = $this->heightOfPlacement($grids->forPlan($plan)['semesters'], $placement->getKey());
        $user = $this->user();

        [$result, $changed] = $this->edit($review, $plan, function () use ($placement, $data, $heightBefore, $user): array {
            $placement = app(UpdatePlacement::class)->handle($placement, [
                'semester' => (int) $data['semester'],
                'specialty_id' => $data['specialty_id'] ?? null,
                'is_required' => (bool) $data['is_required'],
            ]);
            $changed = $placement->wasChanged();

            if (($data['height'] ?? '') !== '' && (string) $data['height'] !== (string) $heightBefore) {
                $placement = app(MovePlacement::class)->handle($placement, $placement->semester, (int) $data['height'], $user);
                $changed = true;
            }

            return [$placement, $changed];
        });

        $this->fillPlace($result, $grids->forPlan($plan)['semesters']);
        $subject = $result->subject()->withTrashed()->firstOrFail();

        if (! $changed) {
            $this->info('Sin cambios', e("{$subject->code} {$subject->name} ya estaba así."));

            return;
        }

        $this->success('Lugar guardado', e("{$subject->code} {$subject->name} queda en el semestre {$result->semester}."));
        $this->dispatch('review-plan-changed');
    }

    /**
     * Abre «Agregar materia» en el semestre `$semester`, sin búsqueda ni materia elegida.
     */
    public function openAdd(int $semester): void
    {
        $this->authorize('correct', $this->review());

        $this->resetValidation(['addSubjectId', 'addSemester', 'addSpecialtyId', 'addIsRequired']);
        $this->reset('addSearch', 'addSubjectId', 'addSubjectCode', 'addSpecialtyId', 'addIsRequired');
        $this->addSemester = (string) max(1, $semester);
        $this->showAdd = true;
    }

    /**
     * Elige la materia del catálogo que se va a agregar. Si no se puede poner, lo dice PlaceSubject al agregarla.
     */
    public function pick(string $id): void
    {
        $this->authorize('correct', $this->review());

        $subject = app(PlanGridEditorQuery::class)->subjectOrFail($id);

        $this->resetValidation('addSubjectId');
        $this->addSubjectId = $subject->id;
        $this->addSubjectCode = $subject->code;
    }

    /**
     * Otra búsqueda suelta la materia elegida: puede ya no estar en la lista.
     */
    public function updatedAddSearch(): void
    {
        $this->reset('addSubjectId', 'addSubjectCode');
    }

    /**
     * Agrega la materia elegida en el semestre, con su especialidad y si es obligatoria (la deja al final de su semestre).
     */
    public function place(): void
    {
        $review = $this->review();
        $this->authorize('correct', $review);
        $grids = app(PlanGridEditorQuery::class);
        $plan = $this->plan(app(CatalogContentsQuery::class));
        $data = $this->validate([
            'addSubjectId' => ['required', 'string'],
            'addSemester' => ['required', 'integer'],
            'addSpecialtyId' => ['nullable', 'string'],
            'addIsRequired' => ['boolean'],
        ], ['addSubjectId.required' => 'Elige una materia del catálogo.']);
        $subject = $grids->subjectOrFail($data['addSubjectId']);

        try {
            $specialty = ($data['addSpecialtyId'] ?? '') === '' ? null : $grids->specialtyOrFail($plan, $data['addSpecialtyId']);
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages(['addSpecialtyId' => PlacementRules::SPECIALTY_GONE]);
        }

        try {
            $placement = $this->edit($review, $plan, fn () => app(PlaceSubject::class)->handle($plan, $subject, (int) $data['addSemester'], $specialty, (bool) $data['addIsRequired']));
        } catch (ValidationException $exception) {
            $fields = ['subject_id' => 'addSubjectId', 'semester' => 'addSemester', 'specialty_id' => 'addSpecialtyId'];

            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(fn (array $messages, string $key): array => [$fields[$key] ?? $key => $messages])->all());
        }

        $this->reset('showAdd', 'addSearch', 'addSubjectId', 'addSubjectCode', 'addSpecialtyId', 'addIsRequired');
        $this->success('Materia agregada', e("{$subject->code} {$subject->name} quedó en el semestre {$placement->semester}."));
        $this->dispatch('review-plan-changed');
    }

    /**
     * Pide confirmar que se quita de la retícula la materia del drawer; la confirmación lista la seriación que se va con ella.
     */
    public function confirmRemove(): void
    {
        $this->authorize('correct', $this->review());

        $this->showRemove = $this->selectedId !== null;
    }

    /**
     * Quita de la retícula la materia de la fila `$id`, con su seriación, y cierra el drawer.
     */
    public function removePlacement(string $id): void
    {
        $review = $this->review();
        $this->authorize('correct', $review);
        $plan = $this->plan(app(CatalogContentsQuery::class));
        $placement = app(PlanGridEditorQuery::class)->placementOrFail($plan, $id);

        $removed = $this->edit($review, $plan, fn () => app(RemovePlacement::class)->handle($placement));
        $subject = $placement->subject;

        $this->closeDrawer();
        $this->success('Materia quitada', e("{$subject->code} {$subject->name} ya no está en la retícula".match ($removed) {
            0 => '.',
            1 => ' ni su seriación.',
            default => " ni sus {$removed} seriaciones.",
        }));
        $this->dispatch('review-plan-changed');
    }

    /**
     * Elige la materia de esta retícula que se agrega como requisito de la materia del drawer.
     */
    public function pickRequisite(string $id): void
    {
        $this->authorize('correct', $this->review());

        $subject = app(PlanGridEditorQuery::class)->subjectOrFail($id);

        $this->resetValidation(['prerequisite_subject_id', 'kind']);
        $this->cycle = null;
        $this->prerequisite_subject_id = $subject->id;
        $this->requisiteSearch = "{$subject->code} · {$subject->name}";
    }

    /**
     * Otra búsqueda suelta la materia elegida y su error: puede ya no estar en la lista.
     */
    public function updatedRequisiteSearch(): void
    {
        $this->resetValidation(['prerequisite_subject_id', 'kind']);
        $this->reset('prerequisite_subject_id', 'cycle');
    }

    /**
     * Agrega a la materia del drawer el requisito elegido, con su tipo. Los errores caen en `prerequisite_subject_id` o en
     * `kind` (el ciclo, que el drawer muestra con su cadena).
     */
    public function addPrerequisite(): void
    {
        $review = $this->review();
        $this->authorize('correct', $review);

        if ($this->selectedId === null) {
            return;
        }

        $grids = app(PlanGridEditorQuery::class);
        $plan = $this->plan(app(CatalogContentsQuery::class));
        $placement = $grids->placementOrFail($plan, $this->selectedId);
        $this->cycle = null;
        $data = $this->validate([
            'prerequisite_subject_id' => ['required', 'string'],
            'kind' => ['required', Rule::enum(PrerequisiteKind::class)],
        ], [
            'prerequisite_subject_id.required' => 'Elige una materia de esta retícula.',
            'kind.enum' => 'El tipo debe ser seriación o correquisito.',
        ]);
        $subject = $placement->subject;
        $prerequisite = $grids->subjectOrFail($data['prerequisite_subject_id']);

        try {
            $row = $this->edit($review, $plan, fn () => app(AddPrerequisite::class)->handle($plan, $subject, $prerequisite, PrerequisiteKind::from($data['kind'])));
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['kind'])) {
                $this->cycle = ['subject_id' => $subject->id, 'prerequisite_subject_id' => $prerequisite->id];
            }

            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(fn (array $messages, string $key): array => [$key === 'subject_id' ? 'prerequisite_subject_id' : $key => $messages])->all());
        }

        $this->resetRequisiteForm();
        $this->success('Requisito agregado', e("{$subject->code} pide {$prerequisite->code} (".mb_strtolower($row->kind->label()).').'));
        $this->dispatch('review-plan-changed');
    }

    /**
     * El select de tipo de un requisito (`kinds.{id}`): cambiarlo es changeKind(). Un `kinds` entero que llega del navegador
     * no cambia nada: al pintar vuelve a tener lo de la base.
     */
    public function updatedKinds(mixed $kind, ?string $id = null): void
    {
        if ($id === null) {
            return;
        }

        $this->changeKind($id, is_string($kind) ? $kind : '');
    }

    /**
     * Cambia el tipo del requisito `$id` a `$kind`. Si como seriación cierra un ciclo, el error cae en `kind` y el drawer lo
     * muestra con su cadena; el select regresa al tipo que tiene.
     */
    public function changeKind(string $id, string $kind): void
    {
        $review = $this->review();
        $this->authorize('correct', $review);
        $plan = $this->plan(app(CatalogContentsQuery::class));
        $prerequisite = $this->prerequisite($plan, $id);

        if ($prerequisite === null) {
            return;
        }

        $this->resetValidation('kind');
        $this->cycle = null;
        $newKind = PrerequisiteKind::tryFrom($kind) ?? throw ValidationException::withMessages(['kind' => 'El tipo debe ser seriación o correquisito.']);

        try {
            $prerequisite = $this->edit($review, $plan, fn () => app(UpdatePrerequisite::class)->handle($prerequisite, $newKind));
        } catch (ValidationException $exception) {
            $this->cycle = ['subject_id' => $prerequisite->subject_id, 'prerequisite_subject_id' => $prerequisite->prerequisite_subject_id];

            throw $exception;
        }

        $description = e("{$prerequisite->subject->code} pide {$prerequisite->prerequisite->code} como ".mb_strtolower($newKind->label()).'.');

        if (! $prerequisite->wasChanged()) {
            $this->info('Sin cambios', $description);

            return;
        }

        $this->success('Tipo cambiado', $description);
        $this->dispatch('review-plan-changed');
    }

    /**
     * Quita el requisito `$id` del plan: la materia deja de pedirlo.
     */
    public function removePrerequisite(string $id): void
    {
        $review = $this->review();
        $this->authorize('correct', $review);
        $plan = $this->plan(app(CatalogContentsQuery::class));
        $prerequisite = $this->prerequisite($plan, $id);

        if ($prerequisite === null) {
            return;
        }

        $this->edit($review, $plan, fn () => app(RemovePrerequisite::class)->handle($prerequisite));

        $this->resetValidation('kind');
        $this->cycle = null;
        $this->success('Requisito quitado', e("{$prerequisite->subject->code} ya no pide {$prerequisite->prerequisite->code}."));
        $this->dispatch('review-plan-changed');
    }

    /**
     * RE8: activa o desactiva la especialidad `$id` del plan. Desactivada no recibe materias nuevas; las que tiene se quedan.
     */
    public function toggleSpecialty(string $id): void
    {
        $review = $this->review();
        $this->authorize('correct', $review);
        $plan = $this->plan(app(CatalogContentsQuery::class));
        $specialty = app(PlanGridEditorQuery::class)->specialtyOrFail($plan, $id);

        $specialty = $this->edit($review, $plan, fn (): Specialty => app(UpdateSpecialty::class)->handle($specialty, ['is_active' => ! $specialty->is_active]));

        $this->success($specialty->is_active ? 'Especialidad activada' : 'Especialidad desactivada', e("{$specialty->code} · {$specialty->name}"));
        $this->dispatch('review-plan-changed');
    }

    /**
     * El navegador solo cierra «Agregar materia» (Esc, el velo o la X); abrirlo es de openAdd(), y una petición que lo abre
     * pide `correct` como ella.
     */
    public function updatedShowAdd(bool $open): void
    {
        if ($open) {
            $this->authorize('correct', $this->review());
        }
    }

    /**
     * El navegador solo cierra la confirmación de quitar; abrirla es de confirmRemove().
     */
    public function updatedShowRemove(bool $open): void
    {
        if (! $open) {
            return;
        }

        $this->authorize('correct', $this->review());

        if ($this->selectedId === null) {
            $this->showRemove = false;
        }
    }

    /**
     * Otra parte de la página (la bandeja) cambió el plan: al pintar, todo se pone al día.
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
            'semester' => 'semestre',
            'specialty_id' => 'especialidad',
            'height' => 'altura',
            'addSubjectId' => 'materia',
            'addSemester' => 'semestre',
            'addSpecialtyId' => 'especialidad',
            'prerequisite_subject_id' => 'requisito',
            'kind' => 'tipo',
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
     * Toda edición de la retícula pasa por EditPlanFromReview: revisión de Planes abierta (RE6), plan de ella (CV23) y la
     * revisión en curso (CV-S4); la marca del plan se conserva (RE11).
     *
     * @template T
     *
     * @param  callable(): T  $change
     * @return T
     */
    private function edit(CatalogReview $review, StudyPlan $plan, callable $change): mixed
    {
        return app(EditPlanFromReview::class)->handle($review, $plan, $this->user(), $change);
    }

    /**
     * Un requisito sin quitar del plan; uno de otro plan no existe (404). Si otra sesión lo quitó mientras el drawer lo
     * mostraba, lo dice y devuelve null.
     */
    private function prerequisite(StudyPlan $plan, string $id): ?SubjectPrerequisite
    {
        $grids = app(PlanGridEditorQuery::class);

        try {
            return $grids->prerequisiteOrFail($plan, $id);
        } catch (ModelNotFoundException $exception) {
            if (! $grids->prerequisiteWasRemoved($plan, $id)) {
                throw $exception;
            }

            $this->resetValidation('kind');
            $this->cycle = null;
            $this->info('Ese requisito ya no está.', 'La retícula ya está al día.');

            return null;
        }
    }

    /**
     * Deja «Agregar requisito» como al abrir el drawer: sin búsqueda, sin materia elegida, seriación y sin error.
     */
    private function resetRequisiteForm(): void
    {
        $this->resetValidation(['prerequisite_subject_id', 'kind']);
        $this->reset('requisiteSearch', 'prerequisite_subject_id', 'kind', 'cycle');
    }

    /**
     * Llena el formulario del lugar con el de la fila y le quita sus errores.
     *
     * @param  array<int, list<array<string, mixed>>>  $semesters
     */
    private function fillPlace(StudyPlanSubject $placement, array $semesters): void
    {
        $this->resetValidation(['semester', 'specialty_id', 'is_required', 'height']);
        $this->semester = (string) $placement->semester;
        $this->specialty_id = (string) $placement->specialty_id;
        $this->is_required = $placement->is_required;
        $this->height = (string) $this->heightOfPlacement($semesters, $placement->getKey());
    }

    /**
     * La altura de la fila `$placementId` en su semestre: su lugar de arriba abajo entre las de su misma sección.
     *
     * @param  array<int, list<array<string, mixed>>>  $semesters
     */
    private function heightOfPlacement(array $semesters, string $placementId): int
    {
        foreach ($semesters as $rows) {
            $row = collect($rows)->firstWhere('placement_id', $placementId);

            if ($row !== null) {
                return $this->heightOf($rows, $row);
            }
        }

        return 1;
    }

    /**
     * Las alturas que ofrece el select «Altura»: de 1 a una más que la sección más llena de cualquier semestre.
     *
     * @param  array<int, list<array<string, mixed>>>  $semesters
     * @return list<array{id: string, name: string}>
     */
    private function heightOptions(array $semesters): array
    {
        $most = 0;

        foreach ($semesters as $rows) {
            $most = max($most, 0, ...array_values(array_count_values(array_map(fn (array $row): string => (string) $row['specialty_id'], $rows))));
        }

        return array_map(fn (int $height): array => ['id' => (string) $height, 'name' => (string) $height], range(1, $most + 1));
    }

    /**
     * Los semestres del 1 al `$last` para un select.
     *
     * @return list<array{id: string, name: string}>
     */
    private function semesterOptions(int $last): array
    {
        return array_map(fn (int $semester): array => ['id' => (string) $semester, 'name' => (string) $semester], range(1, max(1, $last)));
    }

    /**
     * Las especialidades del plan para un select; una inactiva no se puede elegir, salvo la que ya tiene la materia.
     *
     * @param  list<array{id: string, code: string, name: string, is_active: bool, subjects: int}>  $specialties
     * @return list<array{id: string, name: string, disabled: bool}>
     */
    private function specialtyOptions(array $specialties, ?string $current = null): array
    {
        return array_map(fn (array $specialty): array => [
            'id' => $specialty['id'],
            'name' => $specialty['name'].($specialty['is_active'] ? '' : ' (inactiva)'),
            'disabled' => ! $specialty['is_active'] && $specialty['id'] !== $current,
        ], $specialties);
    }

    /**
     * La fila para los paneles que reusa de Academic: con la clave del SII donde esos parciales pintan `code` (meta 8).
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function forPanels(array $row): array
    {
        $shown = fn (array $requisite): array => [...$requisite, 'code' => $requisite['sii_code'] ?? $requisite['code']];

        return [...$row, 'code' => $row['sii_code'] ?? $row['code'], 'requires' => array_map($shown, $row['requires']), 'required_by' => array_map($shown, $row['required_by'])];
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

        return CatalogReviewRules::pendingPlacementsMessage((string) StudyPlan::query()->whereKey($this->planId)->value('code'), $pending);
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
