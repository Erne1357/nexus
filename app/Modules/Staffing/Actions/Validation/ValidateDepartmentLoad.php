<?php

namespace App\Modules\Staffing\Actions\Validation;

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Enums\LoadValidationScope;
use App\Modules\Staffing\Models\LoadValidation;
use App\Modules\Staffing\Queries\DepartmentLoadReview;
use App\Modules\Staffing\Queries\DepartmentLoadReviewQuery;
use App\Modules\Staffing\Support\GroupFingerprint;
use Illuminate\Support\Facades\DB;

/**
 * VC-03: el jefe o el JPD validan la carga de su departamento, aunque queden grupos sin revisar (la página avisa y
 * pide confirmar). Guarda un renglón con la foto: grupos, revisados y observaciones pendientes; validar otra vez deja
 * otro renglón y la vigente es la última. Guarda también la huella de cada grupo (VC-08) para decir qué cambió después. No cambia el estado de la carga ni de la selección (VC-04) y no manda avisos
 * (VC-S4). Quién puede lo decide StaffingPermission::LoadValidationDepartment.
 */
final class ValidateDepartmentLoad
{
    public function __construct(private readonly DepartmentLoadReviewQuery $review) {}

    public function handle(User $actor, string $termId, string $modalityId, Department $department): LoadValidation
    {
        return DB::transaction(function () use ($actor, $termId, $modalityId, $department): LoadValidation {
            $board = $this->review->board($termId, $modalityId, (string) $department->getKey());

            $validation = LoadValidation::query()->create([
                'term_id' => $termId,
                'modality_id' => $modalityId,
                'scope' => LoadValidationScope::Department,
                'career_id' => null,
                'department_id' => $department->getKey(),
                'validated_by' => $actor->getKey(),
                'validated_at' => now(),
                'summary' => [
                    'groups' => $board->total(),
                    'reviewed' => $board->reviewed(),
                    'pending_observations' => $board->pendingObservations(),
                ],
                'snapshot' => ['groups' => $this->snapshot($board)],
            ]);

            activity()
                ->performedOn($validation)
                ->causedBy($actor)
                ->event('department_load_validated')
                ->withProperties($validation->summary)
                ->log("Validó la carga de {$department->code}");

            return $validation;
        });
    }

    /**
     * VC-08: la huella de cada grupo a la vista, para decir después qué cambió.
     *
     * @return array<string, array<string, mixed>>
     */
    private function snapshot(DepartmentLoadReview $board): array
    {
        $snapshot = [];

        foreach ($board->load->subjects as $subject) {
            foreach ($subject->groups as $row) {
                $snapshot[(string) $row->group->getKey()] = GroupFingerprint::of($row->group);
            }
        }

        return $snapshot;
    }
}
