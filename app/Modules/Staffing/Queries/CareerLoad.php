<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Academic\Models\Career;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Models\LoadValidation;
use Illuminate\Support\Str;

/**
 * VC-01: todo lo que ve el coordinador de «Revisar la carga» en un periodo y modalidad: los grupos de su carrera de
 * todos los departamentos (VC-S1), por materia, con sus observaciones y la validación vigente (CareerLoadQuery).
 */
final readonly class CareerLoad
{
    /**
     * @param  list<CareerLoadSubject>  $subjects  por semestre más bajo y nombre
     * @param  list<LoadObservation>  $observations  visibles, la más reciente primero
     */
    public function __construct(
        public Term $term,
        public Modality $modality,
        public Career $career,
        public array $subjects,
        public array $observations,
        public ?LoadValidation $validation,
    ) {}

    public function groups(): int
    {
        return array_sum(array_map(fn (CareerLoadSubject $subject): int => count($subject->groups), $this->subjects));
    }

    public function seats(): int
    {
        return array_sum(array_map(fn (CareerLoadSubject $subject): int => $subject->seats, $this->subjects));
    }

    public function pendingObservations(): int
    {
        return count(array_filter($this->observations, fn (LoadObservation $observation): bool => $observation->isPending()));
    }

    /**
     * Las materias del semestre ('' todos) y del segmento ('todas' o 'con-observacion', la que tiene una observación
     * visible) cuyo nombre, clave o grupos coinciden con la búsqueda (sin acentos ni mayúsculas).
     *
     * @return list<CareerLoadSubject>
     */
    public function filtered(string $semester, string $segment, string $search): array
    {
        $needle = self::fold(trim($search));

        return array_values(array_filter($this->subjects, function (CareerLoadSubject $subject) use ($semester, $segment, $needle): bool {
            $codes = implode(' ', array_map(fn (array $row): string => $row['group']->code.' '.$row['group']->teacher?->name, $subject->groups));

            return ($semester === '' || $semester === 'todos' || (string) $subject->semester === $semester)
                && ($segment !== 'con-observacion' || $subject->observation !== null)
                && ($needle === '' || str_contains(self::fold("{$subject->subject->name} {$subject->subject->code} {$codes}"), $needle));
        }));
    }

    private static function fold(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }
}
