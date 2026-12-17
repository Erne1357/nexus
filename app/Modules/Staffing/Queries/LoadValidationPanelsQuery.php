<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Position\PendingWork;
use App\Modules\Core\Position\ProgressMetric;
use App\Modules\Staffing\Enums\StaffingPermission;

/**
 * Lo que «Validar la carga» pone en «Mi puesto» (tarea 1.229, VC-03, VC-08): del jefe de departamento y del JPD, los
 * grupos por revisar, las observaciones de las coordinaciones por atender y los grupos que cambiaron después de
 * revisarlos, con «Grupos revisados» como medidor; de la coordinadora, validar la carga de su carrera o, si ya la
 * validó y cambió, avisarlo, con «Observaciones atendidas» como medidor. Reusa DepartmentLoadReviewQuery y
 * CareerLoadQuery. Sin periodo de carga, sin carga, o en otro puesto (admin, Subdirección, directivo), no devuelve nada.
 * Los dos paneles (pendientes y medidores) comparten lo leído: una lectura por usuario, puesto y periodo en la petición
 * (`scoped`, Octane; se olvida al terminar cada una).
 */
final class LoadValidationPanelsQuery
{
    /** @var array<string, array{pending: list<PendingWork>, progress: list<ProgressMetric>}> */
    private array $memo = [];

    public function __construct(private readonly DepartmentLoadReviewQuery $departments, private readonly CareerLoadQuery $careers) {}

    public function forget(): void
    {
        $this->memo = [];
    }

    /**
     * @return list<PendingWork>
     */
    public function pending(Actor $context): array
    {
        return $this->read($context)['pending'];
    }

    /**
     * @return list<ProgressMetric>
     */
    public function progress(Actor $context): array
    {
        return $this->read($context)['progress'];
    }

    /**
     * @return array{pending: list<PendingWork>, progress: list<ProgressMetric>}
     */
    private function read(Actor $context): array
    {
        $term = $context->loadTerm();
        $role = $context->activeRole();
        $user = $context->user();

        if ($term === null || $role === null || $user === null) {
            return ['pending' => [], 'progress' => []];
        }

        return $this->memo["{$user->getKey()}|{$role->value}|{$term->getKey()}"] ??= match (true) {
            $context->allowsAny(StaffingPermission::LoadValidationDepartment) => $this->forDepartment($context, $term->getKey()),
            $context->allowsAny(StaffingPermission::LoadValidationCareer) => $this->forCareers($context, $term->getKey()),
            default => ['pending' => [], 'progress' => []],
        };
    }

    /**
     * Como la pantalla: el primer departamento que puede validar, en la primera modalidad donde tiene alguno.
     *
     * @return array{pending: list<PendingWork>, progress: list<ProgressMetric>}
     */
    private function forDepartment(Actor $context, string $termId): array
    {
        foreach ($context->modalities()->sortBy('code') as $modality) {
            /** @var Modality $modality */
            $department = $this->departments->departmentsFor($context, $modality->getKey())->first();

            if ($department === null) {
                continue;
            }

            $review = $this->departments->board($termId, $modality->getKey(), $department->getKey());

            if ($review->total() === 0) {
                return ['pending' => [], 'progress' => []];
            }

            $params = ['depto' => $department->code, 'modalidad' => $modality->code];
            $route = 'staffing.validation.department';

            return [
                'pending' => [
                    new PendingWork(self::plural($review->missingCounts()['pending'], 'grupo por revisar', 'grupos por revisar'), $review->missingCounts()['pending'], $route, $params + ['revision' => 'por-revisar'], 'info', true),
                    new PendingWork(self::plural($review->pendingObservations(), 'observación de coordinación por atender', 'observaciones de coordinación por atender'), $review->pendingObservations(), $route, $params + ['revision' => 'con-observacion'], 'warning'),
                    new PendingWork(self::plural($review->changedCount(), 'grupo cambió después de revisarlo', 'grupos cambiaron después de revisarlos'), $review->changedCount(), $route, $params + ['revision' => 'cambiaron'], 'warning'),
                ],
                'progress' => [new ProgressMetric('Grupos revisados', $review->reviewed(), $review->total())],
            ];
        }

        return ['pending' => [], 'progress' => []];
    }

    /**
     * Cada carrera que puede validar y tiene grupos, en cada modalidad donde trabaja.
     *
     * @return array{pending: list<PendingWork>, progress: list<ProgressMetric>}
     */
    private function forCareers(Actor $context, string $termId): array
    {
        $pending = [];
        $observations = 0;
        $attended = 0;

        foreach ($context->modalities()->sortBy('code') as $modality) {
            /** @var Modality $modality */
            foreach ($this->careers->careersFor($context, $modality->getKey()) as $career) {
                $load = $this->careers->board($termId, $modality->getKey(), $career->getKey());

                if ($load->groups() === 0) {
                    continue;
                }

                $params = ['carrera' => $career->code, 'modalidad' => $modality->code];
                $route = 'staffing.validation.career';
                $observations += count($load->observations);
                $attended += count($load->observations) - $load->pendingObservations();

                if ($load->validation === null) {
                    $pending[] = new PendingWork("carga de {$career->code} por validar", 1, $route, $params, 'info', true);
                } elseif ($load->changedSinceValidation()) {
                    $changes = $load->validationChanges ?? ['changed' => [], 'added' => [], 'canceled' => []];
                    $count = count($changes['changed']) + count($changes['added']) + count($changes['canceled']);
                    $pending[] = new PendingWork(self::plural($count, 'grupo cambió desde tu validación', 'grupos cambiaron desde tu validación'), $count, $route, $params + ['segmento' => 'cambiaron'], 'warning');
                }
            }
        }

        return [
            'pending' => $pending,
            'progress' => $observations === 0 ? [] : [new ProgressMetric('Observaciones atendidas', $attended, $observations)],
        ];
    }

    /** El texto del pendiente concuerda con su cifra: «1 grupo por revisar», «3 grupos por revisar». */
    private static function plural(int $count, string $one, string $many): string
    {
        return $count === 1 ? $one : $many;
    }
}
