<?php

namespace App\Modules\AcademicLoad\Queries;

use App\Modules\AcademicLoad\Models\OfferGroup;
use App\Modules\AcademicLoad\Models\OfferSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Las clases de la oferta del SII (tarea 1.234): cada una es un grupo padre con sus paralelos, que son la misma clase para
 * otras carreras. Solo lee.
 */
final class OfferClassesQuery
{
    /** Si el periodo tiene oferta del SII. */
    public function exists(string $termId): bool
    {
        return OfferGroup::query()->where('term_id', $termId)->whereNull('removed_at')->exists();
    }

    /** Si la inscripción ya abrió en el SII: algún grupo del periodo tiene inscritos. */
    public function hasEnrollment(string $termId): bool
    {
        return OfferGroup::query()->where('term_id', $termId)->whereNull('removed_at')->where('enrolled', '>', 0)->exists();
    }

    /**
     * Las clases vigentes que da un docente, por su RFC en el grupo, en un paralelo o en una sesión.
     *
     * @return Collection<int, OfferGroup>
     */
    public function ofTeacher(string $termId, string $rfc): Collection
    {
        $mine = OfferGroup::query()
            ->where('term_id', $termId)
            ->whereNull('removed_at')
            ->where(fn (Builder $query) => $query
                ->whereRaw('upper(teacher_rfc) = ?', [mb_strtoupper($rfc)])
                ->orWhereHas('sessions', fn (Builder $sessions) => $sessions->whereRaw('upper(teacher_rfc) = ?', [mb_strtoupper($rfc)])))
            ->toBase()
            ->selectRaw('coalesce(parent_id, id) as class_id');

        return $this->detailed()->whereIn('id', $mine)->whereNull('removed_at')->get();
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<int, OfferGroup>
     */
    public function byIds(array $ids): Collection
    {
        return $this->detailed()->whereIn('id', $ids)->get();
    }

    /**
     * La clase vigente de una materia y letra. Si hay varias (dos claves del SII de una sola materia de Nexus), la del
     * docente o, si ninguna es suya, la primera.
     */
    public function current(string $termId, string $subjectId, string $code, ?string $rfc): ?OfferGroup
    {
        $classes = OfferGroup::query()
            ->where('term_id', $termId)
            ->where('subject_id', $subjectId)
            ->where('code', $code)
            ->whereNull('parent_id')
            ->whereNull('removed_at')
            ->with('sessions')
            ->orderBy('sii_code')
            ->get();

        return $classes->first(fn (OfferGroup $class): bool => $rfc !== null && $class->teacher_rfc === $rfc) ?? $classes->first();
    }

    /**
     * La huella de lo que el docente ve de la clase: su letra, su docente, su horario y sus salones. Los inscritos y el
     * cupo cambian a diario y no cuentan.
     */
    public static function state(OfferGroup $class): string
    {
        $sessions = $class->sessions
            ->map(fn (OfferSession $session): string => implode('/', [$session->day, $session->starts_at, $session->ends_at, $session->room_code, $session->teacher_rfc]))
            ->sort()
            ->values()
            ->all();

        return hash('sha256', json_encode([$class->code, $class->teacher_rfc, $class->removed_at !== null, $sessions], JSON_THROW_ON_ERROR));
    }

    /**
     * @return Builder<OfferGroup>
     */
    private function detailed(): Builder
    {
        $career = fn (BelongsTo $plan) => $plan->withTrashed()->with(['career' => fn (BelongsTo $career) => $career->withTrashed()]);

        return OfferGroup::query()->with([
            'subject' => fn (BelongsTo $subject) => $subject->withTrashed()->with('department'),
            'sessions',
            'studyPlan' => $career,
            'parallels.studyPlan' => $career,
        ]);
    }
}
