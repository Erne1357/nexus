<?php

use App\Modules\Academic\Models\StudyPlan;
use App\Modules\AcademicLoad\Queries\OfferQuery;
use App\Modules\AcademicLoad\Rules\PublishedThrottle;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * «Oferta académica» (tarea 1.232; DESIGN.md, «Oferta académica del alumno»; maqueta aprobada por el usuario el 28 de
 * diciembre de 2026): los grupos del SII de una carrera, por hora o por materia, y los posibles horarios que el alumno arma.
 *
 * Es pública (OF-2). Con sesión, el alumno abre en su plan y su semestre. `?plan=` es la clave del plan. La página lleva los
 * grupos del plan completos y todo lo demás pasa en el navegador (`academicOffer` en resources/js/offer.js): los filtros,
 * las dos vistas y los posibles horarios, que se guardan solo en ese dispositivo (OF-9) y no son una inscripción.
 */
new class extends Component
{
    #[Url(as: 'plan', except: '')]
    public string $plan = '';

    public function hydrate(): void
    {
        PublishedThrottle::hit();
    }

    public function render(OfferQuery $offer): View
    {
        $term = $offer->term();
        $plans = $term === null ? collect() : $offer->plans($term);
        $student = $term === null ? null : $offer->student(auth()->user());
        $plan = $plans->firstWhere('code', $this->plan) ?? $plans->firstWhere('id', $student?->study_plan_id) ?? ($plans->count() === 1 ? $plans->first() : null);
        $subjects = $plan === null ? [] : $offer->subjects($term, $plan);
        $repeated = $plans->countBy('career_id');

        return $this->view([
            'term' => $term,
            'updated' => $term === null ? null : $offer->updatedAt($term)?->applied_at,
            'plans' => $plans->map(fn (StudyPlan $option): array => [
                'code' => $option->code,
                'name' => $option->career->name.($repeated[$option->career_id] > 1 ? ", plan {$option->code}" : ''),
            ]),
            'chosen' => $plan,
            'config' => $plan === null ? null : [
                'key' => "nexus.oferta.{$term->code}.{$plan->code}",
                'semester' => $student?->study_plan_id === $plan->id ? $student->current_semester : null,
                'subjects' => $subjects,
            ],
        ])->layout('core::components.layouts.public', ['title' => 'Oferta académica', 'trail' => 'Oferta académica']);
    }
};
