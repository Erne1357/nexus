<?php

namespace App\Modules\Staffing\DataOperations;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\DataOperations\Concerns\ResolvesBusinessKeys;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Actions\RecordPriorChoice;
use App\Modules\Staffing\Actions\RemovePriorChoice;
use App\Modules\Staffing\Models\PriorChoice;

/**
 * `staffing.prior_choice` (paquetes de datos, ADR-0042): que un docente tenga o no la marca de «Elección previa» (SEL-16)
 * en un periodo y modalidad. `presente` registra la marca y le asigna sus grupos con RecordPriorChoice (HC-01 duro, las
 * selecciones del periodo en borrador); `ausente` quita la marca con RemovePriorChoice, sin soltar sus grupos (eso va en
 * operaciones `staffing.group_teacher`).
 */
final class PriorChoiceState implements DataOperation
{
    use ResolvesBusinessKeys;

    public function __construct(private readonly RecordPriorChoice $record, private readonly RemovePriorChoice $remove) {}

    public static function type(): string
    {
        return 'staffing.prior_choice';
    }

    public static function summary(): string
    {
        return 'Pone (presente, con sus grupos) o quita (ausente) la elección previa de un docente en un periodo y modalidad.';
    }

    public static function rules(): array
    {
        return [
            'periodo' => ['required', 'string'],
            'modalidad' => ['required', 'string'],
            'docente' => ['required', 'string'],
            'estado' => ['required', 'in:presente,ausente'],
            'grupos' => ['required_if:estado,presente', 'prohibited_if:estado,ausente', 'array', 'min:1'],
            'grupos.*' => ['array:materia,codigo,campus'],
            'grupos.*.materia' => ['required', 'string'],
            'grupos.*.codigo' => ['required', 'string'],
            'grupos.*.campus' => ['nullable', 'string'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        $term = $this->term($fields['periodo']);
        $groups = array_map(fn (array $key): Group => $this->group($term, $key), $fields['grupos'] ?? []);

        return new readonly class($this->record, $this->remove, $term, $this->modality($fields['modalidad']), $this->teacher($fields['docente']), $fields['estado'] === 'presente', $groups) implements PreparedOperation
        {
            /**
             * @param  list<Group>  $groups
             */
            public function __construct(
                private RecordPriorChoice $record,
                private RemovePriorChoice $remove,
                private Term $term,
                private Modality $modality,
                private Teacher $teacher,
                private bool $present,
                private array $groups,
            ) {}

            public function apply(User $actor): OperationOutcome
            {
                $who = "{$this->teacher->name} ({$this->teacher->rfc})";
                $where = "{$this->term->code} {$this->modality->code}";
                $mark = PriorChoice::query()->where('term_id', $this->term->getKey())->where('modality_id', $this->modality->getKey())->where('teacher_id', $this->teacher->getKey())->first();

                if (! $this->present) {
                    if ($mark === null) {
                        return OperationOutcome::unchanged("{$who} ya no tiene elección previa en {$where}");
                    }

                    $this->remove->handle($this->term, $this->modality, $this->teacher, $actor);

                    return OperationOutcome::changed("Quita la elección previa de {$who} en {$where}");
                }

                $groups = Group::query()->whereKey(array_map(fn (Group $group): string => $group->getKey(), $this->groups))->get();
                $labels = $groups->map(fn (Group $group): string => self::label($group))->sort()->implode(', ');

                if ($mark !== null
                    && $groups->every(fn (Group $group): bool => $group->teacher_id === $this->teacher->getKey())
                    && array_diff($groups->map(fn (Group $group): string => $group->teachingDepartmentId())->unique()->all(), $mark->department_ids ?? []) === []) {
                    return OperationOutcome::unchanged("{$who} ya tiene elección previa en {$where} con {$labels}");
                }

                $this->record->handle($this->term, $this->modality, $this->teacher, $groups->map(fn (Group $group): array => ['group' => $group])->values()->all(), $actor);

                return OperationOutcome::changed("Registra la elección previa de {$who} en {$where} con {$labels}");
            }

            private static function label(Group $group): string
            {
                return $group->subject()->withTrashed()->value('code')." {$group->code}";
            }
        };
    }
}
