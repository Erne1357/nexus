<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Rules\SubjectTeacherHours;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Faculty\Enums\PositionKind;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Validation\Minutes;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\LoadTeacherReview;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Models\TeacherTermLoad;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lee el tablero de carga por docente (tarea 3.12) de un departamento y un periodo, en un número fijo de consultas sin
 * importar cuántos docentes haya: los docentes activos con adscripción al departamento (en cualquier campus, porque no
 * son de un campus), sus filas de `teacher_term_loads`, sus plazas vigentes al inicio del periodo, sus grupos activos
 * con materia y campus, las sesiones de esos grupos, sus horas extra y la marca de revisión de este departamento
 * (VC-07). Un docente sin fila todavía no se calculó: no entra a los mosaicos y solo se cuenta en `pending`.
 */
final class TeacherLoadsBoardQuery
{
    public function __construct(private readonly ExtraHoursStatusQuery $extraHours) {}

    public function forDepartment(Term $term, Department $department): TeacherLoadsBoard
    {
        $teachers = Teacher::query()
            ->where('is_active', true)
            ->whereHas('adscriptions', fn ($adscription) => $adscription->where('department_id', $department->getKey()))
            ->orderBy('name')
            ->get(['id', 'name', 'rfc', 'user_id']);

        $ids = $teachers->modelKeys();

        $loads = TeacherTermLoad::query()->where('term_id', $term->getKey())->whereIn('teacher_id', $ids)->get()->keyBy('teacher_id');

        $positions = TeacherPosition::query()->currentOn($term->starts_on)->whereIn('teacher_id', $ids)
            ->orderBy('kind')->orderBy('id')
            ->get(['teacher_id', 'kind', 'base_hours'])->groupBy('teacher_id');

        $groups = $this->groupsOf($term, $ids)
            ->join('subjects', 'subjects.id', '=', 'groups.subject_id')
            ->join('campuses', 'campuses.id', '=', 'groups.campus_id')
            ->orderBy('campuses.code')->orderBy('groups.code')
            ->toBase()
            ->get(['groups.id', 'groups.teacher_id', 'groups.subject_id', 'groups.code', 'campuses.code as campus', 'subjects.code as subject_code', 'subjects.name as subject', DB::raw(SubjectTeacherHours::SQL.' as hours'), 'subjects.counts_teacher_hours']);

        $sessions = GroupSession::query()->whereIn('group_id', $groups->pluck('id')->all())
            ->orderBy('day')->orderBy('starts_at')
            ->get(['group_id', 'day', 'starts_at', 'ends_at'])->groupBy('group_id');

        $extra = $this->extraHours->forTerm($term, $ids, $loads->map->extra_hours->all(), $teachers->pluck('user_id', 'id')->all(), $loads->map->honorarios_eligible->all());
        $reviews = LoadTeacherReview::query()->where('term_id', $term->getKey())->where('department_id', $department->getKey())->whereIn('teacher_id', $ids)
            ->with('reviewer:id,name')->get()->keyBy('teacher_id')->all();
        $rows = [];

        foreach ($teachers as $teacher) {
            $load = $loads->get($teacher->id);

            if ($load === null) {
                continue;
            }

            $kinds = $positions->get($teacher->id, collect());
            $mine = $groups->where('teacher_id', $teacher->id);
            $byCampus = [];
            $weekly = [];

            foreach ($mine as $group) {
                $byCampus[$group->campus] = ($byCampus[$group->campus] ?? 0) + (int) $group->hours;

                foreach ($sessions->get($group->id, collect()) as $session) {
                    $weekly[] = ['day' => (int) $session->day, 'from' => Minutes::of($session->starts_at), 'to' => Minutes::of($session->ends_at),
                        'campus' => $group->campus, 'code' => $group->code, 'subject' => $group->subject];
                }
            }

            ksort($byCampus);

            $rows[] = new TeacherLoadRow(
                $teacher->id,
                $teacher->name,
                (string) $teacher->rfc,
                $load->base_hours,
                $load->external_hours,
                $load->assigned_hours,
                $load->limit_hours,
                $load->remaining_hours,
                $load->groups_count,
                $kinds->map(fn (TeacherPosition $position): string => $position->kind->value)->unique()->values()->all(),
                self::labelsOf($kinds),
                $kinds->contains(fn (TeacherPosition $position): bool => $position->kind === PositionKind::Honorarios),
                $byCampus,
                $mine->map(fn (object $group): array => ['id' => $group->id, 'code' => $group->code, 'subject_id' => $group->subject_id, 'subject' => $group->subject, 'subject_code' => $group->subject_code,
                    'campus' => $group->campus, 'hours' => (int) $group->hours, 'counts_teacher_hours' => (bool) $group->counts_teacher_hours])->values()->all(),
                $weekly,
                $load->teaching_hours,
                $load->band_limit_hours,
                $load->honorarios_cap_hours,
                $load->administrative_hours,
                $load->administrative_cap_hours,
                $extra[$teacher->id] ?? null,
                $load->honorarios_eligible,
            );
        }

        return new TeacherLoadsBoard($rows, $teachers->count() - count($rows), $reviews);
    }

    /**
     * VC-07: los ids de los grupos que el tablero le cuenta al docente (los mismos de su cajón), los que guarda la marca.
     *
     * @return list<string>
     */
    public function groupIdsOf(Term $term, Teacher $teacher): array
    {
        return $this->groupsOf($term, [$teacher->getKey()])->orderBy('groups.id')->pluck('groups.id')->all();
    }

    /**
     * El estado del docente en la selección viva (publicada, en curso o en ronda extra) del departamento en el periodo y
     * la modalidad, como lo dice el cajón, o null si no hay o no está en ella: «Elección previa» si ya trae sus grupos
     * (SEL-16, como el orden y el monitor), «Lo carga el jefe» si su carga la captura la jefatura (SEL-27); si no, el de
     * su renglón. Una consulta, solo para el cajón.
     */
    public function liveSelectionStatusOf(Term $term, Department $department, Modality $modality, Teacher $teacher): ?string
    {
        $entry = SelectionEntry::query()
            ->where('teacher_id', $teacher->getKey())
            ->whereHas('selection', fn (Builder $selection) => $selection->where('term_id', $term->getKey())->where('department_id', $department->getKey())
                ->where('modality_id', $modality->getKey())->whereIn('status', array_map(fn (SelectionStatus $status): string => $status->value, SelectionStatus::live())))
            ->first(['status', 'prior_choice_at', 'loaded_by_head']);

        return match (true) {
            $entry === null => null,
            $entry->isPriorChoice() => 'Elección previa',
            $entry->isLoadedByHead() => 'Lo carga el jefe',
            default => $entry->status->label(),
        };
    }

    /**
     * Los grupos de los docentes en el periodo, de todos los campus, modalidades y departamentos que los imparten,
     * menos los cancelados: lo que el tablero muestra y lo que la marca de revisión compara (VC-07).
     *
     * @param  list<string>  $teacherIds
     * @return Builder<Group>
     */
    private function groupsOf(Term $term, array $teacherIds): Builder
    {
        return Group::query()->active()->where('groups.term_id', $term->getKey())->whereIn('groups.teacher_id', $teacherIds);
    }

    /**
     * El nombre corto de cada tipo de plaza vigente: TC, 3/4, MT, «Asig. 12 h» (con sus horas), Hon. y Apoyo.
     *
     * @param  Collection<int, TeacherPosition>  $positions
     * @return list<string>
     */
    public static function labelsOf($positions): array
    {
        return $positions->groupBy(fn (TeacherPosition $position): string => $position->kind->value)
            ->map(fn ($group, string $kind): string => match (PositionKind::from($kind)) {
                PositionKind::TiempoCompleto => 'TC',
                PositionKind::TresCuartos => '3/4',
                PositionKind::MedioTiempo => 'MT',
                PositionKind::Asignatura => 'Asig. '.$group->sum('base_hours').' h',
                PositionKind::Honorarios => 'Hon.',
                PositionKind::Apoyo => 'Apoyo',
            })
            ->values()
            ->all();
    }
}
