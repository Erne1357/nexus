<?php

namespace App\Modules\Staffing\DataOperations;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\DataOperations\Concerns\ResolvesBusinessKeys;
use App\Modules\Staffing\Actions\Selection\ResetSelectionToDraft;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\GroupTeacherAssignment;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Queries\SelectionGroupsQuery;
use Illuminate\Database\Query\Builder;

/**
 * `staffing.selection_draft` (paquetes de datos, ADR-0042): que la orden de selección de un departamento en un periodo y
 * modalidad esté en borrador, con ResetSelectionToDraft (con `vaciar_cola: true`, también sin renglones, aunque ya fuera
 * un borrador). Una operación posterior que recalcula la cola (la elección previa) la vuelve a llenar con agregados. No suelta los grupos
 * que los docentes ya tomaron: la línea dice cuántos de la selección siguen con una asignación de la orden («Orden de
 * selección, turno N»), para soltarlos con operaciones `staffing.group_teacher` explícitas.
 */
final class SelectionDraft implements DataOperation
{
    use ResolvesBusinessKeys;

    public function __construct(private readonly ResetSelectionToDraft $reset, private readonly SelectionGroupsQuery $groups) {}

    public static function type(): string
    {
        return 'staffing.selection_draft';
    }

    public static function summary(): string
    {
        return 'Se regresa a borrador la orden de selección de un departamento (vaciar_cola: true borra todos sus renglones).';
    }

    public static function rules(): array
    {
        return [
            'periodo' => ['required', 'string'],
            'modalidad' => ['required', 'string'],
            'departamento' => ['required', 'string'],
            'vaciar_cola' => ['sometimes', 'boolean'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        $term = $this->term($fields['periodo']);
        $modality = $this->modality($fields['modalidad']);
        $department = $this->department($fields['departamento']);

        $selection = Selection::query()
            ->where('term_id', $term->getKey())->where('modality_id', $modality->getKey())->where('department_id', $department->getKey())
            ->where('status', '!=', SelectionStatus::Cancelled->value)
            ->first() ?? throw new InvalidDataPackage("no hay una orden de selección sin cancelar de {$department->code} en {$term->code} {$modality->code}");

        return new readonly class($this->reset, $this->groups, $selection, (bool) ($fields['vaciar_cola'] ?? false), "{$department->code} {$term->code} {$modality->code}") implements PreparedOperation
        {
            public function __construct(
                private ResetSelectionToDraft $reset,
                private SelectionGroupsQuery $groups,
                private Selection $selection,
                private bool $emptyQueue,
                private string $label,
            ) {}

            public function apply(User $actor): OperationOutcome
            {
                $from = $this->selection->fresh()->status;
                $counts = $this->reset->handle($this->selection, $actor, $this->emptyQueue);
                $taken = $this->groupsTakenInTurn();
                $still = $taken === 0 ? '' : "; {$taken} grupos siguen con el docente que los tomó en su turno";

                if ($from === SelectionStatus::Draft) {
                    return $counts['entries'] === 0
                        ? OperationOutcome::unchanged("La selección de {$this->label} ya está en borrador{$still}")
                        : OperationOutcome::changed("La selección de {$this->label} ya estaba en borrador: vacía su cola ({$counts['entries']} renglones){$still}");
                }

                $kept = $counts['kept_allowances'] === 0 ? '' : " ({$counts['kept_allowances']} se conservan: sus docentes están en otra selección del periodo)";

                return OperationOutcome::changed("La selección de {$this->label} pasa de {$from->label()} a borrador: quita {$counts['entries']} renglones, {$counts['allowances']} autorizaciones de horas{$kept} y {$counts['notifications']} avisos{$still}");
            }

            private function groupsTakenInTurn(): int
            {
                return $this->groups->of($this->selection)
                    ->whereNotNull('groups.teacher_id')
                    ->whereExists(fn (Builder $query) => $query->selectRaw('1')
                        ->from((new GroupTeacherAssignment)->getTable())
                        ->whereColumn('group_id', 'groups.id')
                        ->whereColumn('teacher_id', 'groups.teacher_id')
                        ->whereNull('replaced_at')
                        ->where('reason', 'like', 'Orden de selección%'))
                    ->count();
            }
        };
    }
}
