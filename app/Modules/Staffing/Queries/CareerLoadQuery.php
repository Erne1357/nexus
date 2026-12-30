<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Queries\StudyPlansInUseQuery;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Scheduling\Enums\SessionKind;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Enums\LoadValidationScope;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Models\LoadValidation;
use App\Modules\Staffing\Rules\SessionChips;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Lecturas de «Revisar la carga» del coordinador (VC-01, tarea 1.93): los grupos de su carrera en el periodo y la
 * modalidad, de todos los departamentos y campus (VC-S1), por materia y departamento que la imparte (GD-01), con las
 * observaciones y la validación vigente.
 * Un número fijo de consultas sin importar cuántos grupos haya. Quién la ve lo decide
 * StaffingPermission::LoadValidationCareer con la carrera.
 */
final class CareerLoadQuery
{
    public function __construct(private readonly StudyPlansInUseQuery $plansInUse, private readonly LoadChangesQuery $changes) {}

    /**
     * VC-S1: las carreras activas, o inactivas con un plan en uso (CV20), cuya carga puede validar el usuario en la modalidad, por clave.
     *
     * @return Collection<int, Career>
     */
    public function careersFor(Actor $actor, string $modalityId): Collection
    {
        // La carrera se valida en todos sus campus (VC-S1): un nombramiento con campus cubre el objetivo con el suyo.
        $campuses = $actor->campuses()->modelKeys();

        return Career::query()
            ->where(fn ($careers) => $careers->where('is_active', true)
                ->orWhereHas('studyPlans', fn ($plans) => $plans->whereIn('study_plans.id', $this->plansInUse->query())))
            ->orderBy('code')
            ->get()
            ->filter(fn (Career $career): bool => $actor->allows(StaffingPermission::LoadValidationCareer, Target::of(campus: $campuses, modality: $modalityId, career: $career->getKey())))
            ->values();
    }

    public function board(string $termId, string $modalityId, string $careerId): CareerLoad
    {
        /** @var Term $term */
        $term = KeyLookup::findOrFail(Term::query(), $termId);
        /** @var Modality $modality */
        $modality = KeyLookup::findOrFail(Modality::query()->withTrashed(), $modalityId);
        /** @var Career $career */
        $career = KeyLookup::findOrFail(Career::query()->withTrashed(), $careerId);

        $groups = Group::query()->active()
            ->where('groups.term_id', $term->getKey())
            ->where('groups.modality_id', $modality->getKey())
            ->where('groups.owner_career_id', $career->getKey())
            ->with([
                'subject' => fn ($query) => $query->withTrashed(),
                'department' => fn ($query) => $query->withTrashed(),
                'teachingDepartment' => fn ($query) => $query->withTrashed(),
                'teacher:id,name',
                'sessions' => fn ($query) => $query->where('is_active', true)->with('room:id,code')->orderBy('day')->orderBy('starts_at'),
            ])
            ->get();

        $observations = LoadObservation::query()->visible()
            ->where('term_id', $term->getKey())
            ->where('modality_id', $modality->getKey())
            ->where('career_id', $career->getKey())
            ->with(['subject' => fn ($query) => $query->withTrashed(), 'resolver:id,name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $bySubject = $observations->groupBy(fn (LoadObservation $observation): string => $observation->subject_id.'|'.$observation->department_id);

        // GD-01: una fila por materia y departamento que la imparte, para no mezclar grupos que atienden departamentos distintos.
        $subjects = $groups->groupBy(fn (Group $group): string => $group->subject_id.'|'.$group->teachingDepartmentId())
            ->map(function (Collection $rows) use ($bySubject): CareerLoadSubject {
                $rows = $rows->sortBy(fn (Group $group): array => [$group->semester, $group->code])->values();
                $first = $rows->first();

                return new CareerLoadSubject(
                    subject: $first->subject,
                    semester: (int) $rows->min('semester'),
                    department: $first->teachingDepartment ?? $first->department,
                    groups: $rows->map(fn (Group $group): array => [
                        'group' => $group,
                        'chips' => SessionChips::of($group->sessions->map(fn ($session): array => [
                            'day' => $session->day,
                            'starts_at' => $session->starts_at,
                            'ends_at' => $session->ends_at,
                            'room' => $session->room?->code,
                            'room_id' => $session->room_id,
                            'virtual' => $session->kind === SessionKind::Virtual,
                        ])),
                    ])->all(),
                    seats: (int) $rows->sum('capacity'),
                    observation: $bySubject->get($first->subject_id.'|'.$first->teachingDepartmentId())?->first(),
                );
            })
            ->sortBy(fn (CareerLoadSubject $subject): array => [$subject->semester, Str::lower(Str::ascii((string) $subject->subject->name)), $subject->subject->id])
            ->values()
            ->all();

        $validation = LoadValidation::query()->latestFor($term->getKey(), $modality->getKey(), LoadValidationScope::Career, $career->getKey())->first();

        return new CareerLoad(
            $term,
            $modality,
            $career,
            $subjects,
            $observations->all(),
            $validation,
            // VC-08: lo que cambió desde la validación vigente.
            $validation === null ? null : $this->changes->sinceValidation($validation, $groups),
        );
    }

    /**
     * VC-02: las materias de los planes en uso de la carrera (CV20) que no tienen ningún grupo no cancelado de la carrera en
     * el periodo y la modalidad, por semestre y nombre.
     *
     * @return Collection<int, Subject>
     */
    public function missingSubjects(string $termId, string $modalityId, string $careerId): Collection
    {
        $placements = StudyPlanSubject::query()
            ->whereHas('studyPlan', fn ($query) => $query->where('career_id', $careerId)->whereIn('study_plans.id', $this->plansInUse->query()))
            ->whereNotIn('subject_id', Group::query()->active()
                ->where('term_id', $termId)
                ->where('modality_id', $modalityId)
                ->where('owner_career_id', $careerId)
                ->select('subject_id'))
            ->with('subject')
            ->get();

        return $placements
            ->groupBy('subject_id')
            ->map(fn (Collection $rows): array => ['semester' => (int) $rows->min('semester'), 'subject' => $rows->first()->subject])
            ->filter(fn (array $row): bool => $row['subject'] !== null)
            ->sortBy(fn (array $row): array => [$row['semester'], Str::lower(Str::ascii((string) $row['subject']->name))])
            ->map(fn (array $row): Subject => $row['subject'])
            ->values();
    }
}
