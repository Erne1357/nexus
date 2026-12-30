<?php

namespace App\Modules\Staffing\Actions\Validation;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Core\Actions\NotifyHolders;
use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\RecipientsQuery;
use App\Modules\Staffing\Enums\LoadValidationScope;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\LoadValidation;
use App\Modules\Staffing\Notifications\CareerLoadValidated;
use App\Modules\Staffing\Queries\CareerLoadQuery;
use App\Modules\Staffing\Support\GroupFingerprint;
use Illuminate\Support\Facades\DB;

/**
 * VC-01: la coordinación valida la carga de su carrera. Guarda un renglón con la foto de lo validado (materias,
 * grupos, lugares y observaciones pendientes, más la huella de cada grupo para decir qué cambió después, VC-08); validar otra vez deja otro renglón y la vigente es la última. Avisa al
 * jefe y al JPD de cada departamento que tiene grupos u observaciones de la carrera (VC-S4: solo campana). No cambia el
 * estado de la carga (VC-04) ni exige que no haya observaciones. Quién puede lo decide StaffingPermission::LoadValidationCareer.
 */
final class ValidateCareerLoad
{
    public function __construct(
        private readonly CareerLoadQuery $careerLoad,
        private readonly RecipientsQuery $recipients,
        private readonly NotifyHolders $notifyHolders,
    ) {}

    public function handle(User $actor, string $termId, string $modalityId, Career $career): LoadValidation
    {
        return DB::transaction(function () use ($actor, $termId, $modalityId, $career): LoadValidation {
            $board = $this->careerLoad->board($termId, $modalityId, (string) $career->getKey());
            $pending = $board->pendingObservations();

            $validation = LoadValidation::query()->create([
                'term_id' => $termId,
                'modality_id' => $modalityId,
                'scope' => LoadValidationScope::Career,
                'career_id' => $career->getKey(),
                'department_id' => null,
                'validated_by' => $actor->getKey(),
                'validated_at' => now(),
                'summary' => [
                    'subjects' => count($board->subjects),
                    'groups' => $board->groups(),
                    'seats' => $board->seats(),
                    'pending_observations' => $pending,
                ],
                'snapshot' => ['groups' => collect($board->subjects)
                    ->flatMap(fn ($subject): array => $subject->groups)
                    ->mapWithKeys(fn (array $line): array => [(string) $line['group']->getKey() => GroupFingerprint::of($line['group'])])
                    ->all()],
            ]);

            activity()
                ->performedOn($validation)
                ->causedBy($actor)
                ->event('career_load_validated')
                ->withProperties($validation->summary)
                ->log("Validó la carga de {$career->code}");

            $departments = collect($board->subjects)->map(fn ($subject): string => (string) $subject->department->getKey())
                ->merge(array_map(fn ($observation): string => (string) $observation->department_id, $board->observations))
                ->unique()
                ->values();

            // Cada departamento tiene su jefe y su JPD en cualquier campus (VC-S1): el objetivo lleva todos los activos.
            $campuses = Campus::query()->where('is_active', true)->pluck('id')->all();

            // holdersByKey() da cada persona una sola vez por departamento (el primer puesto que cubre).
            $targets = $departments->mapWithKeys(fn (string $departmentId): array => [$departmentId => Target::of(campus: $campuses, modality: $modalityId, unit: $departmentId)])->all();

            $codes = Department::query()->withTrashed()->whereIn('id', $departments->all())->pluck('code', 'id');

            foreach ($this->recipients->holdersByKey(StaffingPermission::LoadValidationDepartment, $targets) as $departmentId => $holders) {
                $own = count(array_filter($board->observations, fn ($observation): bool => $observation->isPending() && (string) $observation->department_id === (string) $departmentId));
                $this->notifyHolders->handle($holders, new CareerLoadValidated($termId, $modalityId, $career->code, $own, (string) ($codes[$departmentId] ?? '')));
            }

            return $validation;
        });
    }
}
