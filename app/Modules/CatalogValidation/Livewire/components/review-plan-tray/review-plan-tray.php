<?php

use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Queries\PendingPlacementsQuery;
use App\Modules\Academic\Queries\SubjectAliasQuery;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Queries\CatalogContentsQuery;
use App\Modules\Core\Queries\KeyLookup;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * La bandeja «Por colocar» de la página de un plan en la revisión (tarea 1.166; CV24, RE5), solo lectura: las materias de
 * la migración del SII que esperan semestre en el plan, con su clave del SII, horas y créditos, departamento y el semestre
 * que sugirió la migración. Colocarlas o descartarlas es de 1.168. Lee con PendingPlacementsQuery y autoriza `view` de la
 * revisión; el plan debe ser de ella.
 */
new class extends Component
{
    #[Locked]
    public string $planId;

    #[Locked]
    public string $reviewId;

    public function mount(string $planId, string $reviewId, CatalogContentsQuery $contents): void
    {
        $this->planId = $planId;
        $this->reviewId = $reviewId;
        $this->plan($contents);
    }

    /**
     * @return array{pendings: list<array{id: string, subject_id: string, primary: string, secondary: ?string, name: string, theory_hours: int, practice_hours: int, credits: int, department: ?string, suggested_semester: ?int, specialty: ?string}>}
     */
    public function with(PendingPlacementsQuery $pending, SubjectAliasQuery $aliases, CatalogContentsQuery $contents): array
    {
        $plan = $this->plan($contents);
        $rows = $pending->forPlan($plan)->load('subject.department');
        $codes = $aliases->primaryCodes($rows->pluck('subject_id')->all(), $plan->getKey());

        return [
            'pendings' => $rows->map(fn ($row): array => [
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
            ])->all(),
        ];
    }

    /**
     * El plan se pone al día cuando la página avisa que algo cambió.
     */
    #[On('review-plan-changed')]
    public function planChanged(): void {}

    private function plan(CatalogContentsQuery $contents): StudyPlan
    {
        $review = KeyLookup::findOrFail(CatalogReview::query(), $this->reviewId);
        abort_unless(Gate::allows('view', $review), 403);

        /** @var StudyPlan */
        return $contents->findOrFail($review, $this->planId);
    }
};
