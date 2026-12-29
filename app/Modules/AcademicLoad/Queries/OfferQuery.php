<?php

namespace App\Modules\AcademicLoad\Queries;

use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\AcademicLoad\Enums\OfferUploadStatus;
use App\Modules\AcademicLoad\Models\OfferGroup;
use App\Modules\AcademicLoad\Models\OfferSession;
use App\Modules\AcademicLoad\Models\OfferUpload;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\WeekTime;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Collection;

/**
 * La oferta académica que ven los alumnos (tarea 1.232), de lo que dejó `sp.sii_offer_apply`. Es pública: no lleva cupos ni
 * inscritos (OF-3) ni el RFC de nadie.
 */
final class OfferQuery
{
    /** El último periodo con oferta; null si todavía no hay ninguna. */
    public function term(): ?Term
    {
        return Term::query()
            ->whereIn('id', OfferGroup::query()->whereNull('removed_at')->select('term_id'))
            ->orderByDesc('code')
            ->first();
    }

    /** Cuándo se aplicó la última subida del periodo. */
    public function updatedAt(Term $term): ?OfferUpload
    {
        return OfferUpload::query()->where('term_id', $term->id)->where('status', OfferUploadStatus::Applied)->latest('applied_at')->first();
    }

    /**
     * Los planes con grupos, con su carrera, por nombre de carrera.
     *
     * @return Collection<int, StudyPlan>
     */
    public function plans(Term $term): Collection
    {
        return StudyPlan::query()
            ->whereIn('id', OfferGroup::query()->where('term_id', $term->id)->whereNull('removed_at')->select('study_plan_id'))
            ->with('career')
            ->get()
            ->sortBy(fn (StudyPlan $plan): string => $plan->career->name.' '.$plan->code)
            ->values();
    }

    /** El alumno que entró con sesión; null si no hay sesión o el usuario no es alumno. */
    public function student(?User $user): ?Student
    {
        return $user === null ? null : Student::query()->where('user_id', $user->id)->first();
    }

    /**
     * Las materias del plan con sus grupos, en el orden de la retícula. Las llaves son cortas porque la página las lleva
     * completas: `c` clave del SII, `n` nombre, `s` semestre, `cr` créditos, `e` especialidad y `g` sus grupos: `k` grupo,
     * `t` docente y `h` sus sesiones [día, minuto de inicio, minuto de fin, salón].
     *
     * @return list<array{c: string, n: string, s: int, cr: int, e: ?string, g: list<array{k: string, t: ?string, h: list<array{int, int, int, ?string}>}>}>
     */
    public function subjects(Term $term, StudyPlan $plan): array
    {
        $groups = OfferGroup::query()
            ->where('term_id', $term->id)
            ->where('study_plan_id', $plan->id)
            ->whereNull('removed_at')
            ->whereHas('sessions')
            ->with(['subject', 'sessions'])
            ->orderBy('code')
            ->get();
        $placed = StudyPlanSubject::query()->where('study_plan_id', $plan->id)->with('specialty')->get()->keyBy('subject_id');
        $rfcs = $groups->flatMap(fn (OfferGroup $group): Collection => $group->sessions->pluck('teacher_rfc'))->filter()->unique();
        $teachers = Teacher::query()->whereIn('rfc', $rfcs)->pluck('name', 'rfc');

        return $groups
            ->groupBy('sii_code')
            ->map(function (Collection $offered, string $code) use ($placed, $teachers): array {
                $subject = $offered->first()->subject;
                $place = $placed->get($subject->id);

                return [
                    'c' => $code,
                    'n' => $subject->name,
                    's' => $place->semester ?? 0,
                    'cr' => (int) $subject->credits,
                    'e' => $place?->specialty?->name,
                    'g' => $offered->map(fn (OfferGroup $group): array => $this->group($group, $teachers))->values()->all(),
                    'position' => $place->position ?? PHP_INT_MAX,
                ];
            })
            ->sortBy([['s', 'asc'], ['position', 'asc'], ['n', 'asc']])
            ->map(fn (array $subject): array => array_diff_key($subject, ['position' => true]))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<string, string>  $teachers  nombre por RFC
     * @return array{k: string, t: ?string, h: list<array{int, int, int, ?string}>}
     */
    private function group(OfferGroup $group, Collection $teachers): array
    {
        $sessions = $group->sessions->sortBy([['day', 'asc'], ['starts_at', 'asc'], ['room_code', 'asc']]);

        return [
            'k' => $group->code,
            't' => $sessions->map(fn (OfferSession $session): ?string => $teachers->get($session->teacher_rfc))->filter()->unique()->implode(', ') ?: null,
            'h' => $sessions->map(fn (OfferSession $session): array => [
                $session->day, WeekTime::minutes($session->starts_at), WeekTime::minutes($session->ends_at), $session->room_code,
            ])->values()->all(),
        ];
    }
}
