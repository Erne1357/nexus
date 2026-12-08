<?php

namespace App\Modules\Staffing\Actions;

use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Notifications\TeacherAssignmentChanged;
use App\Modules\Staffing\Queries\SelectionGroupsQuery;
use App\Modules\Staffing\Support\ChangeAlternatives;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * VC-06: avisa al docente que la jefatura le asignó o le quitó un grupo (TeacherAssignmentChanged). No avisa si quien
 * actúa es el propio docente (toma y suelta en su turno pasan por otras Actions o con él como actor) ni a un docente sin
 * usuario. Lleva a «Oferta» si hay una selección viva de la carga con renglón del docente; si no, a «Mi carga».
 * La llaman AssignTeacher y UnassignTeacher dentro de su transacción, pero todo el trabajo (buscar al docente, su
 * selección, mandar) se hace después del commit y un fallo se reporta sin deshacer la asignación (como PublishSelection).
 * Los paquetes de datos, los importadores y los datos de demostración no avisan (`notify: false` en las Actions).
 */
final class NotifyTeacherAssignmentChange
{
    public function __construct(private readonly SelectionGroupsQuery $groups) {}

    /**
     * @param  bool  $replaced  el docente pierde el grupo porque se le asignó a otro
     */
    public function handle(Group $group, ?AcademicLoad $load, string $teacherId, User $actor, bool $assigned, ?string $reason, bool $replaced = false): void
    {
        DB::afterCommit(function () use ($group, $load, $teacherId, $actor, $assigned, $reason, $replaced): void {
            try {
                $user = Teacher::query()->with('user')->find($teacherId)?->user;

                if ($user === null || $user->is($actor)) {
                    return;
                }

                $selection = $this->groups->liveSelectionFor($load);
                $toOffer = $selection !== null && SelectionEntry::query()->where('selection_id', $selection->id)->where('teacher_id', $teacherId)->exists();

                $group->loadMissing('subject:id,code,name');

                $user->notify(new TeacherAssignmentChanged($assigned, ChangeAlternatives::label($group), $group->subject?->name, $reason, $group->term_id, $group->modality_id, $toOffer, $replaced));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }
}
