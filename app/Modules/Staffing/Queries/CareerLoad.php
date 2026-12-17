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
     * @param  array{changed: array<string, list<string>>, added: list<string>, canceled: list<string>, canceled_text: array<string, string>, removed: list<string>, removed_text: array<string, string>}|null  $validationChanges  VC-08: lo que cambió desde la validación vigente; null sin validación
     */
    public function __construct(
        public Term $term,
        public Modality $modality,
        public Career $career,
        public array $subjects,
        public array $observations,
        public ?LoadValidation $validation,
        public ?array $validationChanges = null,
    ) {}

    public function groups(): int
    {
        return array_sum(array_map(fn (CareerLoadSubject $subject): int => count($subject->groups), $this->subjects));
    }

    public function seats(): int
    {
        return array_sum(array_map(fn (CareerLoadSubject $subject): int => $subject->seats, $this->subjects));
    }

    /**
     * VC-08: lo que cambió en un grupo desde la validación vigente («Grupo nuevo» o el detalle); null si no cambió.
     *
     * @return list<string>|null
     */
    public function changeOf(string $groupId): ?array
    {
        if ($this->validationChanges === null) {
            return null;
        }

        return $this->validationChanges['changed'][$groupId] ?? (in_array($groupId, $this->validationChanges['added'], true) ? ['Grupo nuevo'] : null);
    }

    /**
     * VC-08: si algún grupo de la materia cambió o es nuevo desde la validación.
     */
    public function subjectChanged(CareerLoadSubject $subject): bool
    {
        foreach ($subject->groups as $line) {
            if ($this->changeOf((string) $line['group']->getKey()) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * VC-08: las materias con algún grupo que cambió o es nuevo desde la validación.
     */
    public function changedSubjects(): int
    {
        return count(array_filter($this->subjects, fn (CareerLoadSubject $subject): bool => $this->subjectChanged($subject)));
    }

    /**
     * VC-08: si algo cambió desde la validación vigente (grupos cambiados, nuevos o cancelados).
     */
    public function changedSinceValidation(): bool
    {
        return $this->validationChanges !== null
            && ($this->validationChanges['changed'] !== [] || $this->validationChanges['added'] !== [] || $this->validationChanges['canceled'] !== [] || $this->validationChanges['removed'] !== []);
    }

    public function pendingObservations(): int
    {
        return count(array_filter($this->observations, fn (LoadObservation $observation): bool => $observation->isPending()));
    }

    /**
     * Las materias del semestre ('' todos) y del segmento ('todas', 'con-observacion', la que tiene una observación
     * visible, o 'cambiaron', la que tiene un grupo que cambió desde la validación) cuyo nombre, clave o grupos coinciden con la búsqueda (sin acentos ni mayúsculas).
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
                && ($segment !== 'cambiaron' || $this->subjectChanged($subject))
                && ($needle === '' || str_contains(self::fold("{$subject->subject->name} {$subject->subject->code} {$codes}"), $needle));
        }));
    }

    private static function fold(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }
}
