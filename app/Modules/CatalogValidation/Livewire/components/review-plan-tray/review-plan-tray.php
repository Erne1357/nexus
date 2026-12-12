<?php

use App\Modules\Academic\Actions\DiscardPendingPlacement;
use App\Modules\Academic\Actions\ResolvePendingPlacement;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Queries\PendingPlacementsQuery;
use App\Modules\Academic\Queries\PlanGridEditorQuery;
use App\Modules\Academic\Queries\SubjectAliasQuery;
use App\Modules\Academic\Rules\PlacementRules;
use App\Modules\CatalogValidation\Actions\EditPlanFromReview;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Queries\CatalogContentsQuery;
use App\Modules\Core\Queries\KeyLookup;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * La bandeja «Por colocar» de la página de un plan en la revisión (CV24, RE5, D19): las materias de la migración del SII
 * que esperan semestre en el plan, con su clave del SII, horas y créditos, departamento y el semestre que sugirió la
 * migración. Servicios Escolares coloca una en un semestre (ResolvePendingPlacement) o la descarta con «No es de este plan»
 * (DiscardPendingPlacement), siempre por EditPlanFromReview (RE6, CV23). Sin permiso de corregir (el admin) o con la revisión
 * validada se ve sin acciones. Al terminar avisa a la página con `review-plan-changed`; `?colocar=<id>` abre el panel de ese
 * pendiente. Lee con PendingPlacementsQuery y autoriza `view` de la revisión; el plan debe ser de ella.
 */
new class extends Component
{
    use Toast;

    #[Locked]
    public string $planId;

    #[Locked]
    public string $reviewId;

    /** El pendiente que se abre al entrar (`?colocar=`); al terminar se limpia. */
    #[Url(as: 'colocar')]
    public string $preselect = '';

    /** El pendiente elegido; solo lo eligen pick() y askDiscard(). */
    #[Locked]
    public ?string $pickedId = null;

    public bool $showPlace = false;

    /** El semestre del panel (lo que manda su select). */
    public string $semester = '';

    public bool $showDiscard = false;

    public function mount(string $planId, string $reviewId, CatalogContentsQuery $contents, PendingPlacementsQuery $pendings, PlanGridEditorQuery $grids): void
    {
        $this->planId = $planId;
        $this->reviewId = $reviewId;
        $plan = $this->plan($contents);

        if ($this->preselect !== '' && $this->canEdit()) {
            try {
                $this->choose($plan, $pendings, $grids, $this->preselect);
            } catch (ModelNotFoundException) {
                $this->preselect = '';
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function with(PendingPlacementsQuery $pending, SubjectAliasQuery $aliases, CatalogContentsQuery $contents, PlanGridEditorQuery $grids): array
    {
        $plan = $this->plan($contents);
        $rows = $pending->forPlan($plan)->load('subject.department');
        $codes = $aliases->primaryCodes($rows->pluck('subject_id')->all(), $plan->getKey());
        $pendings = $rows->map(fn ($row): array => [
            'id' => $row->getKey(),
            'subject_id' => $row->subject_id,
            'primary' => $codes[$row->subject_id]['primary'] ?? $row->subject->code,
            'secondary' => $codes[$row->subject_id]['secondary'] ?? null,
            'name' => $row->subject->name,
            'theory_hours' => (int) $row->subject->theory_hours,
            'practice_hours' => (int) $row->subject->practice_hours,
            'credits' => (int) $row->subject->credits,
            'department' => $row->subject->department?->name,
            'suggested_semester' => $row->suggested_semester,
            'specialty' => $row->specialty?->name,
        ])->all();
        $picked = $this->pickedId === null ? null : (collect($pendings)->firstWhere('id', $this->pickedId));

        $offered = PlacementRules::offeredSemesters($plan->semesters_count, $grids->semestersCount($plan));

        return [
            'pendings' => $pendings,
            'picked' => $picked,
            'canEdit' => $this->canEdit(),
            'planCode' => $plan->code,
            'offeredSemesters' => $offered,
            'semesterOptions' => array_map(fn (int $semester): array => ['id' => (string) $semester, 'name' => "Semestre {$semester}"], range(1, max(1, $offered))),
        ];
    }

    /**
     * Elige un pendiente; con uno sugerido que se ofrece, abre su panel con ese semestre. Tocar el mismo lo suelta.
     */
    public function pick(string $id, CatalogContentsQuery $contents, PendingPlacementsQuery $pendings, PlanGridEditorQuery $grids): void
    {
        $plan = $this->plan($contents);
        abort_unless(Gate::allows('correct', $this->review()), 403);

        if (! $this->canEdit()) {
            return;
        }

        $this->choose($plan, $pendings, $grids, $id, toggle: true);
    }

    public function askDiscard(string $id, CatalogContentsQuery $contents, PendingPlacementsQuery $pendings): void
    {
        $plan = $this->plan($contents);
        abort_unless(Gate::allows('correct', $this->review()), 403);

        if (! $this->canEdit()) {
            return;
        }

        $pending = $pendings->pendingOrFail($plan, $id);

        $this->resetValidation();
        $this->reset('showPlace', 'semester');
        $this->pickedId = $pending->getKey();
        $this->showDiscard = true;
    }

    public function cancelPlace(): void
    {
        $this->closePanels();
    }

    public function cancelDiscard(): void
    {
        $this->closePanels();
    }

    /**
     * Cerrar el modal (la X, el fondo o Esc) suelta la ficha, como Cancelar.
     */
    public function updatedShowPlace(bool $open): void
    {
        if (! $open) {
            $this->closePanels();
        }
    }

    public function updatedShowDiscard(bool $open): void
    {
        if (! $open) {
            $this->closePanels();
        }
    }

    /**
     * «Agregar a la retícula» (D19): el semestre del panel, por EditPlanFromReview.
     */
    public function place(ResolvePendingPlacement $resolve, EditPlanFromReview $edit, CatalogContentsQuery $contents, PendingPlacementsQuery $pendings): void
    {
        $plan = $this->plan($contents);
        $review = $this->review();
        abort_unless(Gate::allows('correct', $review), 403);

        if ($this->pickedId === null) {
            return;
        }

        $data = $this->validate(['semester' => ['required', 'integer']]);

        try {
            $pending = $pendings->pendingOrFail($plan, $this->pickedId);
            $resolution = $edit->handle($review, $plan, auth()->user(), fn () => $resolve->handle($pending, (int) $data['semester'], auth()->user()));
        } catch (ModelNotFoundException) {
            $this->gone();

            return;
        } catch (ValidationException $exception) {
            $this->rethrow($exception);
        }

        $name = $pending->subject->name;
        $semester = $resolution->placement->semester;
        $unchanged = ! $resolution->placement->wasRecentlyCreated && ! $resolution->placement->wasChanged();

        $this->closePanels();
        $this->dispatch('review-plan-changed');
        $unchanged
            ? $this->info(e("«{$name}» ya estaba en el semestre {$semester}"), 'Quedó validada sin moverla.')
            : $this->success(e("«{$name}» agregada al semestre {$semester}"));
    }

    /**
     * «No es de este plan» (CV24): se quita de «Por colocar»; la materia sigue en el catálogo.
     */
    public function discard(DiscardPendingPlacement $discard, EditPlanFromReview $edit, CatalogContentsQuery $contents, PendingPlacementsQuery $pendings): void
    {
        $plan = $this->plan($contents);
        $review = $this->review();
        abort_unless(Gate::allows('correct', $review), 403);

        if ($this->pickedId === null) {
            return;
        }

        try {
            $pending = $pendings->pendingOrFail($plan, $this->pickedId);
            $edit->handle($review, $plan, auth()->user(), fn () => $discard->handle($pending, auth()->user()));
        } catch (ModelNotFoundException) {
            $this->gone();

            return;
        } catch (ValidationException $exception) {
            $this->rethrow($exception);
        }

        $name = $pending->subject->name;
        $loose = $pendings->isLoose($pending->subject_id);

        $this->closePanels();
        $this->dispatch('review-plan-changed');
        $this->success(e("«{$name}» ya no es de este plan"), $loose ? 'La materia sigue en el catálogo y queda suelta en Materias.' : 'La materia sigue en el catálogo.');
    }

    /**
     * El plan se pone al día cuando la página avisa que algo cambió.
     */
    #[On('review-plan-changed')]
    public function planChanged(PendingPlacementsQuery $pendings, CatalogContentsQuery $contents): void
    {
        // Otra sesión resolvió la ficha elegida: sale del panel.
        if ($this->pickedId !== null) {
            try {
                $pendings->pendingOrFail($this->plan($contents), $this->pickedId);
            } catch (ModelNotFoundException) {
                $this->closePanels();
            }
        }
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return ['semester' => 'semestre'];
    }

    private function choose(StudyPlan $plan, PendingPlacementsQuery $pendings, PlanGridEditorQuery $grids, string $id, bool $toggle = false): void
    {
        $pending = $pendings->pendingOrFail($plan, $id);

        $this->resetValidation();
        $this->reset('showPlace', 'showDiscard', 'semester');
        $this->pickedId = $toggle && $this->pickedId === $pending->getKey() ? null : $pending->getKey();

        if ($this->pickedId === null) {
            return;
        }

        $suggested = $plan->is_historical ? null : $pending->suggested_semester;

        if ($suggested !== null && $suggested <= PlacementRules::offeredSemesters($plan->semesters_count, $grids->semestersCount($plan))) {
            $this->semester = (string) $suggested;
        }

        $this->showPlace = true;
    }

    /**
     * Los errores de las Actions: el semestre cae en `semester` y lo demás en `pending`.
     */
    private function rethrow(ValidationException $exception): never
    {
        $errors = [];

        foreach ($exception->errors() as $key => $messages) {
            $field = $key === 'semester' ? 'semester' : 'pending';
            $errors[$field] = [...($errors[$field] ?? []), ...$messages];
        }

        throw ValidationException::withMessages($errors);
    }

    private function gone(): void
    {
        $this->closePanels();
        $this->dispatch('review-plan-changed');
        $this->warning('Otra persona ya resolvió esta materia', 'Salió de «Por colocar».');
    }

    private function closePanels(): void
    {
        $this->reset('pickedId', 'showPlace', 'showDiscard', 'semester', 'preselect');
        $this->resetValidation();
    }

    private function canEdit(): bool
    {
        $review = $this->review();

        return Gate::allows('correct', $review) && $review->status !== ReviewStatus::Validated;
    }

    private function review(): CatalogReview
    {
        $review = KeyLookup::findOrFail(CatalogReview::query(), $this->reviewId);
        abort_unless(Gate::allows('view', $review), 403);

        return $review;
    }

    private function plan(CatalogContentsQuery $contents): StudyPlan
    {
        /** @var StudyPlan */
        return $contents->findOrFail($this->review(), $this->planId);
    }
};
