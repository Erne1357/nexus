<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Staffing\Models\LoadGroupReview;
use App\Modules\Staffing\Models\LoadObservation;
use App\Modules\Staffing\Models\LoadValidation;

/**
 * Todo lo que muestra «Validar la carga» de un departamento (DepartmentLoadReviewQuery): la carga actual con las
 * marcas de revisado por grupo (VC-03), las observaciones de las coordinaciones dirigidas al departamento (VC-02) y
 * las validaciones vigentes de las carreras y del departamento. Solo lectura; validar no bloquea nada (VC-04).
 */
final readonly class DepartmentLoadReview
{
    public const array SEGMENTS = ['por-revisar', 'revisados', 'con-observacion', 'todos'];

    /**
     * @param  array<string, LoadGroupReview>  $marks  por id de grupo no cancelado, con quien revisó
     * @param  list<LoadObservation>  $observations  visibles (pendientes y atendidas) de este departamento
     * @param  array<string, LoadValidation>  $careerValidations  la última de cada carrera con grupos aquí, por clave de carrera
     * @param  list<string>  $ownCareerCodes  las claves de las carreras del departamento (`Career::department_id`)
     */
    public function __construct(
        public CurrentLoad $load,
        public array $marks,
        public array $observations,
        public array $careerValidations,
        public ?LoadValidation $validation,
        public array $ownCareerCodes = [],
    ) {}

    public function total(): int
    {
        return $this->load->total();
    }

    /**
     * VC-03: grupos no cancelados con marca; la marca de un grupo cancelado no cuenta.
     */
    public function reviewed(): int
    {
        return count($this->marks);
    }

    /**
     * Lo que falta en todo el departamento (el panel «Lo que falta»): grupos sin revisar, sin docente, sin salón y con
     * choque. Cuentan los grupos no cancelados de la carga, sin importar el filtro de la pantalla.
     *
     * @return array{pending: int, no_teacher: int, no_room: int, clash: int}
     */
    public function missingCounts(): array
    {
        return [
            'pending' => $this->total() - $this->reviewed(),
            'no_teacher' => $this->load->count('sin_docente'),
            'no_room' => $this->load->count('sin_salon'),
            'clash' => $this->load->count('choque'),
        ];
    }

    /**
     * Las carreras dueñas de los grupos a la vista, con sus grupos: `own` las del departamento y `others` las de otros
     * departamentos donde este imparte materias.
     *
     * @return array{own: list<array{code: string, name: string, count: int}>, others: list<array{code: string, name: string, count: int}>}
     */
    public function careerGroups(): array
    {
        $found = [];

        foreach ($this->load->subjects as $subject) {
            foreach ($subject->groups as $row) {
                $career = $row->group->ownerCareer;

                if ($career === null) {
                    continue;
                }

                $found[$career->code] ??= ['code' => $career->code, 'name' => (string) $career->name, 'count' => 0];
                $found[$career->code]['count']++;
            }
        }

        ksort($found);
        $out = ['own' => [], 'others' => []];

        foreach ($found as $code => $career) {
            $out[in_array($code, $this->ownCareerCodes, true) ? 'own' : 'others'][] = $career;
        }

        return $out;
    }

    public function pendingObservations(): int
    {
        return count(array_filter($this->observations, fn (LoadObservation $observation): bool => $observation->isPending()));
    }

    /**
     * Los ids de los grupos a la vista del segmento y los filtros que aún no tienen marca.
     *
     * @return list<string>
     */
    public function pendingIds(string $segment, string $state, string $career, string $search): array
    {
        $ids = [];

        foreach ($this->rows($segment, $state, $career, $search) as $row) {
            if ($row['mark'] === null) {
                $ids[] = (string) $row['row']->group->getKey();
            }
        }

        return $ids;
    }

    /**
     * @return array{por-revisar: int, revisados: int, con-observacion: int, todos: int}
     */
    public function segmentCounts(): array
    {
        $counts = ['por-revisar' => 0, 'revisados' => 0, 'con-observacion' => 0, 'todos' => 0];

        foreach ($this->load->subjects as $subject) {
            foreach ($subject->groups as $row) {
                $counts['todos']++;
                $counts[isset($this->marks[$row->group->getKey()]) ? 'revisados' : 'por-revisar']++;
                $counts['con-observacion'] += $this->pendingObservationOf($subject->subject->getKey(), (string) $row->group->getKey()) !== null ? 1 : 0;
            }
        }

        return $counts;
    }

    /**
     * Una fila por grupo: los filtros rápidos, la carrera y la búsqueda de «Carga actual» (CurrentLoad::filtered) y
     * después el segmento. `checks` es lo que Nexus ya sabe del grupo; vacío significa «Todo en orden».
     *
     * @return list<array{subject: CurrentLoadSubject, row: CurrentLoadGroup, mark: ?LoadGroupReview, observation: ?LoadObservation, checks: list<array{tone: 'warning'|'error', label: string, rule?: string, message?: string}>}>
     */
    public function rows(string $segment, string $state, string $career, string $search): array
    {
        $out = [];

        foreach ($this->load->filtered($state, $career, $search) as $subject) {
            foreach ($subject->groups as $row) {
                $mark = $this->marks[$row->group->getKey()] ?? null;
                $observation = $this->pendingObservationOf($subject->subject->getKey(), (string) $row->group->getKey());

                $visible = match ($segment) {
                    'por-revisar' => $mark === null,
                    'revisados' => $mark !== null,
                    'con-observacion' => $observation !== null,
                    default => true,
                };

                if ($visible) {
                    $out[] = [
                        'subject' => $subject,
                        'row' => $row,
                        'mark' => $mark,
                        'observation' => $observation,
                        'checks' => $this->checks($subject, $row),
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * Los grupos por revisar de la lista a la vista cuando toda ella es de una sola materia (el lote «Marcar revisados los
     * N»); vacío si hay varias materias o nada por revisar.
     *
     * @return list<string>
     */
    public function subjectBatchIds(string $segment, string $state, string $career, string $search): array
    {
        $rows = $this->rows($segment, $state, $career, $search);

        if ($rows === [] || count(array_unique(array_map(fn (array $row): string => (string) $row['subject']->subject->getKey(), $rows))) !== 1) {
            return [];
        }

        return $this->pendingIds($segment, $state, $career, $search);
    }

    /**
     * La observación pendiente de la materia (sin grupo) o del grupo.
     */
    private function pendingObservationOf(string $subjectId, string $groupId): ?LoadObservation
    {
        foreach ($this->observations as $observation) {
            if ($observation->isPending() && (string) $observation->subject_id === $subjectId && ($observation->group_id === null || (string) $observation->group_id === $groupId)) {
                return $observation;
            }
        }

        return null;
    }

    /**
     * @return list<array{tone: 'warning'|'error', label: string, rule?: string, message?: string}>
     */
    private function checks(CurrentLoadSubject $subject, CurrentLoadGroup $row): array
    {
        $checks = [];

        if ($row->unscheduled) {
            $checks[] = ['tone' => 'warning', 'label' => 'Sin horario'];
        }

        if ($row->withoutRoom) {
            $checks[] = ['tone' => 'warning', 'label' => 'Sin salón'];
        }

        if (! $row->hasTeacher()) {
            $checks[] = ['tone' => 'warning', 'label' => 'Sin docente'];
        }

        foreach ($row->conflicts as $conflict) {
            $checks[] = ['tone' => 'error', 'label' => "{$conflict['rule']} · {$conflict['message']}", 'rule' => $conflict['rule'], 'message' => $conflict['message']];
        }

        if ($subject->subject->required_space === null) {
            $checks[] = ['tone' => 'warning', 'label' => 'Espacio sin marcar'];
        }

        return $checks;
    }
}
