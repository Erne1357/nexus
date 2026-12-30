<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Scheduling\Enums\SchedulingPermission;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * La vista «Por materia» del editor de horarios (D2, confirmado el 15 de diciembre de 2026): las materias cuyos grupos
 * imparte el departamento del actor en el periodo, el campus y la modalidad de la página, sin importar de qué carrera
 * sean los grupos (el jefe o la JPD de Ciencias Básicas no tiene carreras propias, D1), y, de una materia, sus grupos en
 * cualquier carrera.
 *
 * El alcance es el de «Ver los horarios» (SchedulingPermission::ScheduleView) sobre el departamento que imparte el grupo
 * (GD-01), la modalidad del grupo y su carrera dueña: el coordinador solo ve los de su carrera. Grupos activos (sin
 * cancelar). Un grupo tiene horas sin acomodar si sus sesiones suman menos que las de su materia (teoría + práctica).
 *
 * `scoped` en el provider: una consulta por petición.
 */
final class DepartmentSubjectsQuery
{
    /**
     * @return list<array{id: string, code: string, name: string, groups: int, unscheduled: int}>
     */
    public function subjects(Actor $actor, Term $term, Campus $campus, Modality $modality, string $search = ''): array
    {
        $text = trim($search);

        return $this->scoped($actor, $term, $campus, $modality)
            ->join('subjects', 'subjects.id', '=', 'groups.subject_id')
            ->leftJoinSub($this->placed($term, $campus), 'placed', 'placed.group_id', '=', 'groups.id')
            ->when($text !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereRaw('subjects.code ilike ?', ['%'.addcslashes($text, '%_\\').'%'])
                ->orWhereRaw('subjects.name ilike ?', ['%'.addcslashes($text, '%_\\').'%'])))
            ->groupBy('subjects.id', 'subjects.code', 'subjects.name')
            ->orderBy('subjects.code')
            ->selectRaw('subjects.id, subjects.code, subjects.name, count(*) as groups')
            ->selectRaw('count(*) filter (where coalesce(placed.minutes, 0) <= 0) as unscheduled')
            ->toBase()
            ->get()
            ->map(fn (object $row): array => [
                'id' => $row->id,
                'code' => $row->code,
                'name' => $row->name,
                'groups' => (int) $row->groups,
                'unscheduled' => (int) $row->unscheduled,
            ])
            ->all();
    }

    /**
     * Los grupos de una materia que el departamento del actor imparte, de cualquier carrera. El id llega del cliente.
     *
     * @return list<array{id: string, label: string, career_code: string, semester: int|null, placed: int|float, required: int, teacher: ?string}>
     */
    public function groups(Actor $actor, Term $term, Campus $campus, Modality $modality, string $subjectId): array
    {
        $subject = KeyLookup::findOrFail(
            Subject::query()->withTrashed()->whereIn('id', $this->scoped($actor, $term, $campus, $modality)->select('groups.subject_id')),
            $subjectId,
        );

        return $this->scoped($actor, $term, $campus, $modality)
            ->where('groups.subject_id', $subject->id)
            ->join('careers as owner', 'owner.id', '=', 'groups.owner_career_id')
            ->leftJoin('teachers', 'teachers.id', '=', 'groups.teacher_id')
            ->leftJoinSub($this->placed($term, $campus), 'placed', 'placed.group_id', '=', 'groups.id')
            ->orderBy('owner.code')
            ->orderBy('groups.semester')
            ->orderBy('groups.code')
            ->toBase()
            ->get(['groups.id', 'groups.code', 'groups.semester', 'owner.code as career_code', 'teachers.name as teacher', 'placed.minutes'])
            ->map(fn (object $row): array => [
                'id' => $row->id,
                'label' => $subject->code.' · '.$row->code,
                'career_code' => $row->career_code,
                'semester' => $row->semester === null ? null : (int) $row->semester,
                'placed' => round(((float) $row->minutes) / 60, 2),
                'required' => $subject->theory_hours + $subject->practice_hours,
                'teacher' => $row->teacher,
            ])
            ->all();
    }

    /**
     * Si el departamento del actor imparte el grupo en la página: lo que decide que «Por materia» abra su carrera dueña
     * aunque el actor no la vea por puesto.
     */
    public function teaches(Actor $actor, Term $term, Campus $campus, Modality $modality, string $groupId): bool
    {
        return $this->scoped($actor, $term, $campus, $modality)->where('groups.id', $groupId)->exists();
    }

    /**
     * @return Builder<Group>
     */
    private function scoped(Actor $actor, Term $term, Campus $campus, Modality $modality): Builder
    {
        return $actor->constrain(
            Group::query()->active()->where('groups.term_id', $term->id)->where('groups.campus_id', $campus->id)->where('groups.modality_id', $modality->id),
            SchedulingPermission::ScheduleView,
            ['modality' => 'groups.modality_id', 'unit' => Group::teachingDepartmentIn(), 'career' => 'groups.owner_career_id'],
        );
    }

    /**
     * Los minutos colocados por grupo en el periodo y campus.
     */
    private function placed(Term $term, Campus $campus): QueryBuilder
    {
        return GroupSession::query()->toBase()
            ->where('group_sessions.term_id', $term->id)
            ->where('group_sessions.campus_id', $campus->id)
            ->groupBy('group_sessions.group_id')
            ->selectRaw('group_sessions.group_id, sum(extract(epoch from group_sessions.ends_at - group_sessions.starts_at)) / 60 as minutes');
    }
}
