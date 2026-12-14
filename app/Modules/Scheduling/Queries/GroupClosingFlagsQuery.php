<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Enums\ConflictSeverity;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Enums\SessionKind;
use App\Modules\Scheduling\Models\Group;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Las banderas de HC-15 de cada grupo activo (no cancelado), en una consulta: la única definición en SQL de lo que el
 * cierre revisa por grupo (sesiones, salones, docente dado de baja, justificación y choque duro vigente: los que están
 * en Avisa se guardan como suaves y no cuentan, RC-01). La regla que
 * decide con ellas es GroupClosingFlags; la leen el veto (ClosingBlockersQuery), «Cierre de la carga» (LoadClosingQuery)
 * y «Avance del cierre» (ClosingBoardQuery).
 */
final class GroupClosingFlagsQuery
{
    /**
     * Los grupos activos de la carga (los del departamento en su modalidad, de todos los campus, M1; o solo `$groupIds`
     * de ellos), por id.
     *
     * @param  list<string>|null  $groupIds
     * @return Collection<string, GroupClosingFlags>
     */
    public function ofLoad(AcademicLoad $load, ?array $groupIds = null): Collection
    {
        return $this->read($this->query()
            ->where('groups.term_id', $load->term_id)
            ->where('groups.modality_id', $load->modality_id)
            ->whereRaw(Group::TEACHING_DEPARTMENT.' = ?', [$load->department_id])
            ->when($groupIds !== null, fn (Builder $query) => $query->whereIn('groups.id', $groupIds)))
            ->keyBy('id');
    }

    /**
     * Los grupos activos de todo el periodo (el tablero de todo el Tec).
     *
     * @return Collection<int, GroupClosingFlags>
     */
    public function ofTerm(string $termId): Collection
    {
        return $this->read($this->query()->where('groups.term_id', $termId));
    }

    private function query(): Builder
    {
        return Group::query()->toBase()
            ->where('groups.status', '<>', GroupStatus::Cancelled->value)
            ->select(['groups.id', 'groups.campus_id', 'groups.modality_id', 'groups.teacher_id'])
            ->selectRaw(Group::TEACHING_DEPARTMENT.' as department_id')
            ->selectRaw('exists (select 1 from group_sessions s where s.group_id = groups.id and s.is_active) as has_sessions')
            ->selectRaw('(select count(*) from group_sessions s where s.group_id = groups.id and s.is_active and s.room_id is null and s.kind <> ?) as roomless_sessions', [SessionKind::Virtual->value])
            ->selectRaw('exists (select 1 from teachers t where t.id = groups.teacher_id and (not t.is_active or t.deleted_at is not null)) as inactive_teacher')
            ->selectRaw("coalesce(btrim(groups.close_justification), '') <> '' as justified")
            ->selectRaw("(select array_agg(distinct c.rule || '|' || coalesce(c.department_id::text, '')) from schedule_conflicts c where c.group_id = groups.id and c.resolved_at is null and c.severity = ?) as stored_hard_rules", [ConflictSeverity::Hard->value]);
    }

    /**
     * Un choque duro guardado cuenta solo si su regla hoy está en Bloquea para su departamento (RC-01, RC-02): las filas
     * que quedaron guardadas como duras de una regla que ahora está en Avisa (HC-03 y HC-12, C7) no cuentan, aunque
     * todavía no se recalcule, y así el tablero coincide con el veto, que usa el validador.
     *
     * @return Collection<int, GroupClosingFlags>
     */
    private function read(Builder $query): Collection
    {
        $config = app(RuleConfig::class);

        return $query->get()->map(fn (object $row): GroupClosingFlags => new GroupClosingFlags(
            id: $row->id,
            campusId: $row->campus_id,
            modalityId: $row->modality_id,
            departmentId: $row->department_id,
            teacherId: $row->teacher_id,
            hasSessions: (bool) $row->has_sessions,
            roomlessSessions: (int) $row->roomless_sessions,
            inactiveTeacher: (bool) $row->inactive_teacher,
            justified: (bool) $row->justified,
            storedHardConflict: $this->blocksNow($config, $row->stored_hard_rules),
        ));
    }

    /**
     * @param  string|null  $stored  literal de arreglo de Postgres con `regla|departamento`
     */
    private function blocksNow(RuleConfig $config, ?string $stored): bool
    {
        foreach (str_getcsv(trim((string) $stored, '{}')) as $pair) {
            if ($pair === null || $pair === '') {
                continue;
            }

            [$rule, $department] = explode('|', $pair, 2) + [1 => ''];

            if ($config->blocks($rule, $department === '' ? [] : [$department])) {
                return true;
            }
        }

        return false;
    }
}
