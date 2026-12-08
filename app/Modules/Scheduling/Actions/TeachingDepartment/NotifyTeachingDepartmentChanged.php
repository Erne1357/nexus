<?php

namespace App\Modules\Scheduling\Actions\TeachingDepartment;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\AcademicLoadPermission;
use App\Modules\Core\Actions\NotifyHolders;
use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\RecipientsQuery;
use App\Modules\Scheduling\Events\GroupTeachingDepartmentChanged;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Notifications\TeachingDepartmentChanged;

/**
 * GD-01: avisa por la campana que cambió el departamento que imparte un grupo a los jefes (quien decide la parte del
 * departamento, `academic_load.proposal_review.decide`) del departamento de la materia, del que lo impartía y del que
 * lo imparte ahora (confirmado el 8 de diciembre de 2026), uno por persona. Quien hizo el cambio no recibe aviso. Da a
 * cuántos usuarios avisó.
 */
final class NotifyTeachingDepartmentChanged
{
    public function __construct(private readonly RecipientsQuery $recipients, private readonly NotifyHolders $notifyHolders) {}

    public function handle(GroupTeachingDepartmentChanged $event): int
    {
        $group = Group::query()->find($event->groupId);

        if ($group === null) {
            return 0;
        }

        $departments = array_values(array_unique([$event->subjectDepartmentId, $event->fromDepartmentId, $event->toDepartmentId]));
        $holders = collect($departments)
            ->flatMap(fn (string $id): array => $this->recipients->holders(AcademicLoadPermission::ProposalReviewDecide, Target::of(modality: $event->modalityId, unit: $id)))
            ->reject(fn (array $holder): bool => $holder['user']->getKey() === $event->actorId)
            ->unique(fn (array $holder): string => $holder['user']->getKey())
            ->values()
            ->all();

        if ($holders === []) {
            return 0;
        }

        $names = Department::withTrashed()->whereKey($departments)->pluck('name', 'id');
        $subject = Subject::withTrashed()->find($group->subject_id, ['code', 'name']);
        $career = Career::withTrashed()->whereKey($group->owner_career_id)->value('code') ?? '';
        $actor = User::query()->whereKey($event->actorId)->value('name') ?? 'Alguien';

        $notice = new TeachingDepartmentChanged(
            $event->termId,
            $event->modalityId,
            $group->getKey(),
            trim("{$subject?->code} {$subject?->name} {$group->code}"),
            $career,
            (string) ($names[$event->fromDepartmentId] ?? ''),
            (string) ($names[$event->toDepartmentId] ?? ''),
            $actor,
        );

        return $this->notifyHolders->handle($holders, $notice)->count();
    }
}
