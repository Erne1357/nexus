<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use Illuminate\Support\Str;

/**
 * Todo lo que muestra «Carga actual» de un departamento en un periodo y modalidad (CurrentLoadQuery), agrupado por
 * materia, con las cuentas de los filtros rápidos y el filtrado por estado, carrera y búsqueda.
 */
final readonly class CurrentLoad
{
    public const array STATES = ['todos', 'sin_docente', 'sin_salon', 'choque', 'sin_espacio'];

    /**
     * @param  list<CurrentLoadSubject>  $subjects  por semestre más bajo de la materia, nombre y clave
     */
    public function __construct(
        public Term $term,
        public Modality $modality,
        public ?Campus $campus,
        public Department $department,
        public ?AcademicLoad $load,
        public array $subjects,
    ) {}

    public function total(): int
    {
        return $this->count('todos');
    }

    public function withTeacher(): int
    {
        return $this->total() - $this->count('sin_docente');
    }

    /**
     * Cuántos grupos entran en un filtro rápido, sin los otros filtros.
     */
    public function count(string $state): int
    {
        $n = 0;

        foreach ($this->subjects as $subject) {
            foreach ($subject->groups as $row) {
                $n += self::matchesState($subject, $row, $state) ? 1 : 0;
            }
        }

        return $n;
    }

    /**
     * Las materias con los grupos que cumplen el filtro rápido, la carrera dueña (clave; '' todas) y la búsqueda
     * (grupo, materia o docente, sin importar acentos ni mayúsculas). Una materia sin grupos a la vista se omite.
     *
     * @return list<CurrentLoadSubject>
     */
    public function filtered(string $state, string $career, string $search): array
    {
        $needle = self::fold(trim($search));
        $out = [];

        foreach ($this->subjects as $subject) {
            $groups = array_values(array_filter($subject->groups, function (CurrentLoadGroup $row) use ($subject, $state, $career, $needle): bool {
                $group = $row->group;

                return self::matchesState($subject, $row, $state)
                    && ($career === '' || $group->ownerCareer?->code === $career)
                    && ($needle === '' || str_contains(self::fold("{$group->code} {$subject->subject->name} {$subject->subject->code} {$group->teacher?->name}"), $needle));
            }));

            if ($groups !== []) {
                $out[] = new CurrentLoadSubject($subject->subject, $groups);
            }
        }

        return $out;
    }

    /**
     * Lo que deja a la vista `filtered()` reacomodado por docente (sin consultas): secciones por nombre sin acentos y luego
     * id, «Sin docente» al final; dentro, los grupos por materia y luego por clave de grupo.
     *
     * @param  list<CurrentLoadSubject>  $visible
     * @return list<CurrentLoadTeacher>
     */
    public static function byTeacher(array $visible): array
    {
        $buckets = [];

        foreach ($visible as $subject) {
            foreach ($subject->groups as $row) {
                $buckets[$row->group->teacher_id ?? ''][] = $row;
            }
        }

        $sections = [];

        foreach ($buckets as $teacherId => $rows) {
            usort($rows, fn (CurrentLoadGroup $a, CurrentLoadGroup $b): int => [self::fold($a->group->subject->name), $a->group->code] <=> [self::fold($b->group->subject->name), $b->group->code]);
            $sections[] = new CurrentLoadTeacher(
                $rows[0]->group->teacher,
                $rows,
                array_sum(array_map(fn (CurrentLoadGroup $row): int => (int) $row->group->subject->credits, $rows)),
                array_sum(array_map(fn (CurrentLoadGroup $row): int => $row->group->subject->teacher_hours, $rows)),
            );
        }

        usort($sections, fn (CurrentLoadTeacher $a, CurrentLoadTeacher $b): int => match (true) {
            $a->teacher === null => 1,
            $b->teacher === null => -1,
            default => [self::fold($a->teacher->name), $a->teacher->id] <=> [self::fold($b->teacher->name), $b->teacher->id],
        });

        return $sections;
    }

    /** Cuántos campus distintos tienen grupos en la carga (el chip de campus solo se pinta si son varios). */
    public function campusCount(): int
    {
        $campuses = [];

        foreach ($this->subjects as $subject) {
            foreach ($subject->groups as $row) {
                $campuses[$row->group->campus_id] = true;
            }
        }

        return count($campuses);
    }

    /**
     * @return array<string, string> clave de carrera → nombre, de los grupos de la carga
     */
    public function careers(): array
    {
        $careers = [];

        foreach ($this->subjects as $subject) {
            foreach ($subject->groups as $row) {
                if ($row->group->ownerCareer !== null) {
                    $careers[$row->group->ownerCareer->code] = $row->group->ownerCareer->code;
                }
            }
        }

        ksort($careers);

        return $careers;
    }

    private static function matchesState(CurrentLoadSubject $subject, CurrentLoadGroup $row, string $state): bool
    {
        return match ($state) {
            'sin_docente' => ! $row->hasTeacher(),
            'sin_salon' => $row->withoutRoom,
            'choque' => $row->conflicts !== [],
            'sin_espacio' => $subject->subject->required_space === null,
            default => true,
        };
    }

    private static function fold(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }
}
