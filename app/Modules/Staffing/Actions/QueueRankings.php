<?php

namespace App\Modules\Staffing\Actions;

use App\Modules\Academic\Queries\EquivalentSubjectsQuery;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Faculty\Enums\QualificationLevel;
use App\Modules\Faculty\Models\TeacherDepartment;
use App\Modules\Faculty\Models\TeacherSubjectQualification;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Jobs\ComputeRankings;
use App\Modules\Staffing\Models\StaffingRanking;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Encola ComputeRankings para los alcances (periodo, modalidad y departamento; M1: con los grupos de todos sus campus)
 * cuyo ranking docente cambió, cada uno una sola vez y con 5 segundos de retraso para que una ráfaga de cambios espere
 * un solo recálculo. No escribe nada.
 *
 * Los alcances de un docente son los departamentos donde es candidato (adscripciones vigentes, departamentos de las
 * materias donde es `preferente` y de los grupos de sus materias equivalentes, EXP-05) en cada modalidad con grupos no cancelados de ellos en el periodo, más los alcances
 * donde todavía aparece en el ranking: así se recalcula también donde dejó de ser candidato (perdió la adscripción
 * o la experiencia académica). Sin periodo, cuentan los periodos con alguna carga en `proposed`, `staffing` o `adjusting`.
 */
final class QueueRankings
{
    public const int DELAY_SECONDS = 5;

    /**
     * Los estados de la carga en los que el ranking todavía sirve.
     *
     * @var list<LoadStatus>
     */
    public const array OPEN_STATUSES = [LoadStatus::Proposed, LoadStatus::Staffing, LoadStatus::Adjusting, LoadStatus::Reanalysis];

    public function __construct(private readonly EquivalentSubjectsQuery $equivalents) {}

    /**
     * Los alcances de los grupos de esas materias (EXP-03, EXP-04: cambió una equivalencia), en los periodos con carga
     * abierta. El departamento del alcance es el que imparte el grupo (GD-01), como en RankGroups.
     *
     * @param  list<string>  $subjectIds
     */
    public function forSubjects(array $subjectIds): void
    {
        if ($subjectIds === []) {
            return;
        }

        $this->dispatch(Group::query()->active()->toBase()
            ->whereIn('subject_id', $subjectIds)
            ->whereIn('term_id', AcademicLoad::query()->whereIn('status', self::OPEN_STATUSES)->select('term_id'))
            ->select(['term_id', 'modality_id'])
            ->selectRaw(Group::TEACHING_DEPARTMENT.' as department_id')
            ->distinct()
            ->get()
            ->map(fn (object $row): array => [$row->term_id, $row->modality_id, $row->department_id])
            ->all());
    }

    public function forScope(string $termId, string $modalityId, string $departmentId): void
    {
        $this->dispatch([[$termId, $modalityId, $departmentId]]);
    }

    /**
     * El alcance del grupo y los de los docentes indicados (los del grupo, antes y después), en el periodo del grupo.
     *
     * @param  list<?string>  $teacherIds
     */
    public function forGroup(Group $group, array $teacherIds = []): void
    {
        $this->dispatch([
            [$group->term_id, $group->modality_id, $group->teachingDepartmentId()],
            ...$this->teacherScopes(array_values(array_filter($teacherIds)), $group->term_id),
        ]);
    }

    /**
     * Los alcances de los docentes en un periodo o, sin él, en los periodos con carga abierta.
     *
     * @param  list<string>  $teacherIds
     */
    public function forTeachers(array $teacherIds, ?string $termId = null): void
    {
        $this->dispatch($this->teacherScopes($teacherIds, $termId));
    }

    /**
     * @param  list<string>  $teacherIds
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private function teacherScopes(array $teacherIds, ?string $termId): array
    {
        if ($teacherIds === []) {
            return [];
        }

        $terms = fn (Builder $query, string $column) => $termId === null
            ? $query->whereIn($column, AcademicLoad::query()->whereIn('status', self::OPEN_STATUSES)->select('term_id'))
            : $query->where($column, $termId);

        $preferred = TeacherSubjectQualification::query()
            ->whereIn('teacher_id', $teacherIds)
            ->where('level', QualificationLevel::Preferente)
            ->distinct()
            ->pluck('subject_id')
            ->all();
        $equivalent = array_values(array_unique(array_merge(...array_map(array_keys(...), array_values($this->equivalents->for($preferred))))));

        $candidate = Group::query()->active()->toBase()
            ->where(fn (Builder $query) => $query
                ->whereIn(DB::raw(Group::TEACHING_DEPARTMENT), TeacherDepartment::query()->whereIn('teacher_id', $teacherIds)->select('department_id'))
                ->orWhereIn(DB::raw(Group::TEACHING_DEPARTMENT), TeacherSubjectQualification::query()
                    ->join('subjects', 'subjects.id', '=', 'teacher_subject_qualifications.subject_id')
                    ->whereIn('teacher_subject_qualifications.teacher_id', $teacherIds)
                    ->where('teacher_subject_qualifications.level', QualificationLevel::Preferente)
                    ->select('subjects.department_id'))
                ->when($equivalent !== [], fn (Builder $query) => $query->orWhereIn('subject_id', $equivalent)))
            ->tap(fn (Builder $query) => $terms($query, 'groups.term_id'))
            ->select(['groups.term_id', 'groups.modality_id'])
            ->selectRaw(Group::TEACHING_DEPARTMENT.' as department_id');

        $ranked = StaffingRanking::query()->toBase()
            ->join('groups', 'groups.id', '=', 'staffing_rankings.group_id')
            ->whereIn('staffing_rankings.teacher_id', $teacherIds)
            ->tap(fn (Builder $query) => $terms($query, 'staffing_rankings.term_id'))
            ->select(['groups.term_id', 'groups.modality_id'])
            ->selectRaw(Group::TEACHING_DEPARTMENT.' as department_id');

        return $candidate->union($ranked)->get()
            ->map(fn (object $row): array => [$row->term_id, $row->modality_id, $row->department_id])
            ->all();
    }

    /**
     * @param  iterable<array{0: string, 1: string, 2: string}>  $scopes
     */
    private function dispatch(iterable $scopes): void
    {
        $queued = [];

        foreach ($scopes as [$termId, $modalityId, $departmentId]) {
            if (isset($queued[$key = "{$termId}:{$modalityId}:{$departmentId}"])) {
                continue;
            }

            $queued[$key] = true;
            ComputeRankings::dispatch($termId, $modalityId, $departmentId)->delay(self::DELAY_SECONDS);
        }
    }
}
