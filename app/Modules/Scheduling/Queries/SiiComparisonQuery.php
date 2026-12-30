<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Models\OfferGroup;
use App\Modules\AcademicLoad\Models\OfferSession;
use App\Modules\AcademicLoad\Queries\OfferSchedule;
use App\Modules\Core\Models\Term;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Enums\SiiDifference;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupQuota;
use App\Modules\Scheduling\Models\GroupSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * La carga de un departamento en Nexus contra la oferta del SII (tarea 1.233). En el SII cada carrera tiene su grupo y los
 * paralelos apuntan a un padre; en Nexus hay un grupo con cupos por carrera. Por eso cada grupo de Nexus se compara con el
 * padre de su materia y su letra, y sus carreras con las del padre y sus paralelos. Si dos padres tienen la misma materia y
 * letra (dos claves del SII de una sola materia de Nexus), vale el que tenga el mismo horario. Solo lee.
 */
final class SiiComparisonQuery
{
    /**
     * Los departamentos con grupos en la carga del periodo, primero el que tiene más.
     *
     * @return Collection<int, Department>
     */
    public function departments(Term $term): Collection
    {
        $groups = Group::query()
            ->where('term_id', $term->id)
            ->where('status', '<>', GroupStatus::Cancelled)
            ->toBase()
            ->selectRaw('department_id, count(*) as groups')
            ->groupBy('department_id')
            ->pluck('groups', 'department_id');

        return Department::query()
            ->whereIn('id', $groups->keys())
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->sortByDesc(fn (Department $department): int => (int) $groups[$department->id])
            ->values();
    }

    public function compare(Term $term, Department $department): SiiComparison
    {
        $groups = Group::query()
            ->where('term_id', $term->id)
            ->where('department_id', $department->id)
            ->where('status', '<>', GroupStatus::Cancelled)
            ->with([
                'subject' => fn (BelongsTo $subject) => $subject->withTrashed(),
                'teacher', 'quotas.career', 'sessions.room',
            ])
            ->get()
            ->sortBy([fn (Group $a, Group $b): int => [$a->subject->name, $a->code] <=> [$b->subject->name, $b->code]]);
        $classes = $this->classes($term, $department, $groups->pluck('subject_id')->unique()->values()->all());
        $careers = $this->careers($classes);
        $teachers = Teacher::query()->whereIn('rfc', $classes->flatMap(fn (OfferGroup $class): array => $this->siiTeachers($class))->unique())->pluck('name', 'rfc')->all();
        $byKey = $classes->groupBy(fn (OfferGroup $class): string => $class->subject_id.'|'.$class->code);
        $rows = array_fill_keys(array_column(SiiDifference::cases(), 'value'), []);
        $used = [];
        $different = 0;

        foreach ($groups as $group) {
            $schedule = $this->nexusSchedule($group);
            $candidates = $byKey->get($group->subject_id.'|'.$group->code, collect())->reject(fn (OfferGroup $class): bool => isset($used[$class->id]));
            $class = $candidates->first(fn (OfferGroup $class): bool => self::hours($this->siiSchedule($class)) === self::hours($schedule)) ?? $candidates->first();

            if ($class === null) {
                $different++;
                $rows[($schedule === [] ? SiiDifference::Unscheduled : SiiDifference::Missing)->value][] = $this->row($group->id, $group->subject->name, $group->code, OfferSchedule::describe(implode(',', $schedule)), 'No está');

                continue;
            }

            $used[$class->id] = true;
            $found = $this->differences($group, $schedule, $class, $careers[$class->id] ?? [], $teachers);
            $different += $found === [] ? 0 : 1;

            foreach ($found as $difference => [$nexus, $sii]) {
                $rows[$difference][] = $this->row($group->id, $group->subject->name, $group->code, $nexus, $sii);
            }
        }

        foreach ($classes as $class) {
            if (! isset($used[$class->id]) && $class->subject->department_id === $department->id) {
                $rows[SiiDifference::OnlyInSii->value][] = $this->row($class->id, $class->subject->name, $class->code, 'No está', OfferSchedule::describe(implode(',', $this->siiSchedule($class))));
            }
        }

        return new SiiComparison($groups->count(), $different, $rows);
    }

    /**
     * @param  list<string>  $schedule
     * @param  array<string, string>  $siiCareers  clave → nombre
     * @param  array<string, string>  $teachers  RFC → nombre
     * @return array<string, array{string, string}> valor de SiiDifference → lo de Nexus y lo del SII
     */
    private function differences(Group $group, array $schedule, OfferGroup $class, array $siiCareers, array $teachers): array
    {
        $sii = $this->siiSchedule($class);
        $found = [];

        if (self::hours($schedule) !== self::hours($sii)) {
            $found[SiiDifference::Schedule->value] = [self::describeHours($schedule), self::describeHours($sii)];
        }

        if (self::rooms($schedule) !== self::rooms($sii)) {
            $found[SiiDifference::Room->value] = [implode(', ', self::rooms($schedule)) ?: 'Sin salón', implode(', ', self::rooms($sii)) ?: 'Sin salón'];
        }

        $careers = $group->quotas->mapWithKeys(fn (GroupQuota $quota): array => [$quota->career->code => $quota->career->name])->sortKeys()->all();

        if (array_keys($careers) !== array_keys($siiCareers)) {
            $found[SiiDifference::Careers->value] = [implode(', ', $careers) ?: 'Ninguna', implode(', ', $siiCareers) ?: 'Ninguna'];
        }

        if ($group->capacity !== $class->capacity) {
            $found[SiiDifference::Capacity->value] = [(string) ($group->capacity ?? 'Sin cupo'), (string) ($class->capacity ?? 'Sin cupo')];
        }

        $siiTeachers = $this->siiTeachers($class);

        if (($group->teacher === null ? [] : [$group->teacher->rfc]) !== $siiTeachers) {
            $names = implode(', ', array_map(fn (string $rfc): string => $teachers[$rfc] ?? 'Un docente que no está en Nexus', $siiTeachers)) ?: 'Por asignar';
            $mine = $group->teacher->name ?? 'Por asignar';
            // Los dos registros de una misma persona se leen igual: sin decirlo, el renglón parecería no tener diferencia.
            $found[SiiDifference::Teacher->value] = [$mine, $names === $mine ? "{$names}, con otro RFC" : $names];
        }

        return $found;
    }

    /**
     * Las clases del SII (los padres) de las materias del departamento o de las que dan sus grupos.
     *
     * @param  list<string>  $subjectIds
     * @return Collection<int, OfferGroup>
     */
    private function classes(Term $term, Department $department, array $subjectIds): Collection
    {
        return OfferGroup::query()
            ->where('term_id', $term->id)
            ->whereNull('removed_at')
            ->whereNull('parent_id')
            ->where(fn (Builder $query) => $query
                ->whereIn('subject_id', $subjectIds)
                ->orWhereHas('subject', fn (Builder $subject) => $subject->withTrashed()->where('department_id', $department->id)))
            ->with(['subject' => fn (BelongsTo $subject) => $subject->withTrashed(), 'sessions'])
            ->orderBy('sii_code')
            ->orderBy('code')
            ->get()
            ->sortBy(fn (OfferGroup $class): string => $class->subject->name)
            ->values();
    }

    /**
     * Las carreras de cada clase: la del padre y las de sus paralelos.
     *
     * @param  Collection<int, OfferGroup>  $classes
     * @return array<string, array<string, string>> id del padre → clave → nombre, por clave
     */
    private function careers(Collection $classes): array
    {
        $ids = $classes->modelKeys();
        $out = [];

        OfferGroup::query()
            ->whereNull('removed_at')
            ->where(fn (Builder $query) => $query->whereIn('id', $ids)->orWhereIn('parent_id', $ids))
            ->with(['studyPlan' => fn (BelongsTo $plan) => $plan->withTrashed()->with(['career' => fn (BelongsTo $career) => $career->withTrashed()])])
            ->get()
            ->each(function (OfferGroup $group) use (&$out): void {
                /** @var Career $career */
                $career = $group->studyPlan->career;
                $out[$group->parent_id ?? $group->id][$career->code] = $career->name;
            });

        return array_map(function (array $careers): array {
            ksort($careers);

            return $careers;
        }, $out);
    }

    /**
     * El horario como lo lee OfferSchedule: «día/inicio/fin/aula».
     *
     * @return list<string>
     */
    private function nexusSchedule(Group $group): array
    {
        return self::sorted($group->sessions
            ->filter(fn (GroupSession $session): bool => $session->is_active && $session->starts_at !== null && $session->ends_at !== null)
            ->map(fn (GroupSession $session): string => self::session($session->day, $session->starts_at, $session->ends_at, $session->room?->code)));
    }

    /**
     * @return list<string>
     */
    private function siiSchedule(OfferGroup $class): array
    {
        return self::sorted($class->sessions->map(fn (OfferSession $session): string => self::session((int) $session->day, $session->starts_at, $session->ends_at, $session->room_code)));
    }

    /**
     * @return list<string> los RFC de la clase
     */
    private function siiTeachers(OfferGroup $class): array
    {
        return $class->sessions->pluck('teacher_rfc')->push($class->teacher_rfc)->filter()->unique()->sort()->values()->all();
    }

    private static function session(int $day, string $start, string $end, ?string $room): string
    {
        return $day.'/'.substr($start, 0, 5).'/'.substr($end, 0, 5).'/'.($room ?? '-');
    }

    /**
     * @param  Collection<int, string>  $sessions
     * @return list<string>
     */
    private static function sorted(Collection $sessions): array
    {
        return $sessions->unique()->sort()->values()->all();
    }

    /**
     * Días y horas, sin salón.
     *
     * @param  list<string>  $schedule
     * @return list<string>
     */
    private static function hours(array $schedule): array
    {
        return array_values(array_unique(array_map(fn (string $session): string => implode('/', array_slice(explode('/', $session, 4), 0, 3)), $schedule)));
    }

    /**
     * @param  list<string>  $schedule
     * @return list<string>
     */
    private static function rooms(array $schedule): array
    {
        $rooms = array_values(array_unique(array_filter(array_map(fn (string $session): string => explode('/', $session, 4)[3], $schedule), fn (string $room): bool => $room !== '-')));
        sort($rooms);

        return $rooms;
    }

    /**
     * @param  list<string>  $schedule
     */
    private static function describeHours(array $schedule): string
    {
        return OfferSchedule::describe(implode(',', array_map(fn (string $hours): string => $hours.'/', self::hours($schedule))));
    }

    /**
     * @return array{key: string, subject: string, code: string, nexus: string, sii: string}
     */
    private function row(string $key, string $subject, string $code, string $nexus, string $sii): array
    {
        return ['key' => $key, 'subject' => $subject, 'code' => $code, 'nexus' => $nexus, 'sii' => $sii];
    }
}
