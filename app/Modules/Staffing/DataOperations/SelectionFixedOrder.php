<?php

namespace App\Modules\Staffing\DataOperations;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\DataOperations\Concerns\ResolvesBusinessKeys;
use App\Modules\Staffing\Actions\Selection\SetFixedSelectionOrder;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Rules\FixedSelectionTurns;
use Carbon\CarbonImmutable;

/**
 * `staffing.selection_fixed_order` (paquetes de datos, ADR-0042; SEL-22): que la orden de selección de un departamento,
 * en borrador, tenga el orden fijo que armó el departamento. Cada día trae su fecha, su hora de inicio y los RFC en orden;
 * cada docente tiene un turno de `minutos` uno tras otro, sin huecos (FixedSelectionTurns). `ventana` (inicio y fin) y
 * `dias_semana` son los de la ronda extra (SEL-09): por omisión, del primer inicio al último fin del orden, de lunes a
 * viernes (la ventana, del inicio más temprano al fin más tardío de los días). Lo aplica SetFixedSelectionOrder; si la
 * selección ya tiene ese orden, ese turno y esa ventana, no cambia, aunque ya esté publicada.
 */
final class SelectionFixedOrder implements DataOperation
{
    use ResolvesBusinessKeys;

    public function __construct(private readonly SetFixedSelectionOrder $action) {}

    public static function type(): string
    {
        return 'staffing.selection_fixed_order';
    }

    public static function summary(): string
    {
        return 'Carga en la orden de selección en borrador de un departamento el orden fijo que armó (SEL-22): por día, hora de inicio y RFC en orden, con turnos de los minutos dados.';
    }

    public static function rules(): array
    {
        return [
            'periodo' => ['required', 'string'],
            'modalidad' => ['required', 'string'],
            'departamento' => ['required', 'string'],
            'minutos' => ['required', 'string', 'regex:/^[1-9]\d{0,2}$/'],
            'ventana' => ['sometimes', 'array:inicio,fin'],
            'ventana.inicio' => ['required_with:ventana', 'string'],
            'ventana.fin' => ['required_with:ventana', 'string'],
            'dias_semana' => ['sometimes', 'array', 'min:1'],
            'dias_semana.*' => ['string', 'in:1,2,3,4,5,6,7'],
            'dias' => ['required', 'array', 'min:1'],
            'dias.*' => ['array:fecha,inicio,docentes'],
            'dias.*.fecha' => ['required', 'string'],
            'dias.*.inicio' => ['required', 'string'],
            'dias.*.docentes' => ['required', 'array', 'min:1'],
            'dias.*.docentes.*' => ['string'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        $term = $this->term($fields['periodo']);
        $modality = $this->modality($fields['modalidad']);
        $department = $this->department($fields['departamento']);
        $label = "{$department->code} {$term->code} {$modality->code}";

        $selection = Selection::query()
            ->where('term_id', $term->getKey())->where('modality_id', $modality->getKey())->where('department_id', $department->getKey())
            ->where('status', '!=', SelectionStatus::Cancelled->value)
            ->first() ?? throw new InvalidDataPackage("no hay una orden de selección sin cancelar de {$label}");

        $minutes = (int) $fields['minutos'];
        $teachers = [];

        foreach ($fields['dias'] as $day) {
            foreach ($day['docentes'] as $rfc) {
                $teacher = $this->teacher($rfc);
                $teachers[$teacher->getKey()] = $teacher;
            }
        }

        try {
            $layout = FixedSelectionTurns::layout(array_map(fn (array $day): array => [
                'date' => $day['fecha'],
                'starts' => $day['inicio'],
                'keys' => array_map(fn (string $rfc): string => (string) $this->teacher($rfc)->getKey(), $day['docentes']),
            ], array_values($fields['dias'])), $minutes);
        } catch (\InvalidArgumentException $e) {
            throw new InvalidDataPackage(str_replace(array_keys($teachers), array_map(fn (Teacher $teacher): string => $teacher->rfc, $teachers), $e->getMessage()));
        }

        $turns = array_map(fn (array $turn): array => ['teacher' => $teachers[$turn['key']], 'starts_at' => $turn['starts_at'], 'ends_at' => $turn['ends_at']], $layout);
        $window = [
            $fields['ventana']['inicio'] ?? min(array_map(fn (array $turn): string => $turn['starts_at']->format('H:i'), $turns)),
            $fields['ventana']['fin'] ?? max(array_map(fn (array $turn): string => $turn['ends_at']->format('H:i'), $turns)),
        ];
        $weekdays = array_values(array_unique(array_map('intval', $fields['dias_semana'] ?? ['1', '2', '3', '4', '5'])));
        sort($weekdays);

        return new readonly class($this->action, $selection, $turns, $minutes, $window, $weekdays, $label) implements PreparedOperation
        {
            /**
             * @param  list<array{teacher: Teacher, starts_at: CarbonImmutable, ends_at: CarbonImmutable}>  $turns
             * @param  array{0: string, 1: string}  $window
             * @param  list<int>  $weekdays
             */
            public function __construct(
                private SetFixedSelectionOrder $action,
                private Selection $selection,
                private array $turns,
                private int $minutes,
                private array $window,
                private array $weekdays,
                private string $label,
            ) {}

            public function apply(User $actor): OperationOutcome
            {
                $selection = $this->selection->fresh();
                $span = $this->turns[0]['starts_at']->format('Y-m-d H:i').' al '.$this->turns[count($this->turns) - 1]['ends_at']->format('Y-m-d H:i');

                if ($this->alreadySet($selection)) {
                    $state = $selection->status === SelectionStatus::Draft ? '' : " ({$selection->status->label()})";

                    return OperationOutcome::unchanged("La selección de {$this->label} ya tiene ese orden fijo{$state}: ".count($this->turns)." docentes del {$span}");
                }

                $counts = $this->action->handle($selection, $this->turns, $this->minutes, $this->window[0], $this->window[1], $this->weekdays, $actor);
                $prior = $counts['prior'] === 0 ? '' : "; {$counts['prior']} con elección previa, sin turno";

                return OperationOutcome::changed("La selección de {$this->label} queda con el orden fijo del departamento: {$counts['entries']} docentes del {$span}, turnos de {$this->minutes} min{$prior}");
            }

            /**
             * Ya tiene este orden, en cualquier estado: los mismos docentes con turno, en el mismo orden y horario, y la
             * misma ventana. Así repetir el paquete después de publicar dice «sin cambios»; uno distinto lo rechaza la Action.
             */
            private function alreadySet(Selection $selection): bool
            {
                if (! $selection->hasFixedOrder() || $selection->slot_minutes !== $this->minutes
                    || substr((string) $selection->window_starts, 0, 5) !== $this->window[0] || substr((string) $selection->window_ends, 0, 5) !== $this->window[1]
                    || array_map('intval', $selection->weekdays ?? []) !== $this->weekdays) {
                    return false;
                }

                $current = $selection->entries()->whereNull('prior_choice_at')->orderBy('position')->get(['teacher_id', 'slot_starts_at', 'slot_ends_at']);

                if ($current->count() !== count($this->turns)) {
                    return false;
                }

                foreach ($this->turns as $i => $turn) {
                    $row = $current[$i];

                    if ($row->teacher_id !== $turn['teacher']->getKey() || ! $row->slot_starts_at?->equalTo($turn['starts_at']) || ! $row->slot_ends_at?->equalTo($turn['ends_at'])) {
                        return false;
                    }
                }

                return true;
            }
        };
    }
}
