<?php

namespace App\Modules\Facilities\DataOperations;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Actions\AddRoomBlock;
use App\Modules\Facilities\Models\Room;
use App\Modules\Facilities\Models\RoomBlock;

/**
 * `facilities.room_block` (paquetes de datos, ADR-0042; tarea 1.142): que un salón tenga un bloqueo un día de la semana
 * en un rango de horas, para un periodo o para todos (`periodo: null`), con AddRoomBlock y sus reglas (la jornada de los
 * salones). Mientras el bloqueo exista, la orden de selección no ofrece ese salón a un grupo que caiga ahí (SEL-01) y
 * HC-11 lo marca. Si ya hay un bloqueo igual (salón, periodo, día y horas) no cambia nada. Quitarlo sigue en la pantalla
 * de salones.
 */
final class RoomBlockSlot implements DataOperation
{
    public function __construct(private readonly AddRoomBlock $add) {}

    public static function type(): string
    {
        return 'facilities.room_block';
    }

    public static function summary(): string
    {
        return 'Bloquea un salón un día de la semana en un rango de horas, para un periodo o para todos.';
    }

    public static function rules(): array
    {
        return [
            'campus' => ['required', 'string'],
            'salon' => ['required', 'string'],
            'periodo' => ['present', 'nullable', 'string'],
            'dia' => ['required', 'string', 'in:1,2,3,4,5,6'],
            'inicio' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'fin' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'motivo' => ['required', 'string', 'max:255'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        $campus = Campus::query()->where('code', $fields['campus'])->first()
            ?? throw new InvalidDataPackage("no existe el campus {$fields['campus']}");
        $room = Room::query()->where('campus_id', $campus->getKey())->where('code', $fields['salon'])->first()
            ?? throw new InvalidDataPackage("no existe el salón {$fields['salon']} en {$campus->code}");
        $term = $fields['periodo'] === null ? null : (Term::query()->where('code', $fields['periodo'])->first()
            ?? throw new InvalidDataPackage("no existe el periodo {$fields['periodo']}"));

        return new readonly class($this->add, $room, $term, (int) $fields['dia'], $fields['inicio'], $fields['fin'], trim($fields['motivo'])) implements PreparedOperation
        {
            public function __construct(private AddRoomBlock $add, private Room $room, private ?Term $term, private int $day, private string $starts, private string $ends, private string $reason) {}

            public function apply(User $actor): OperationOutcome
            {
                $label = "El salón {$this->room->code} el día {$this->day} de {$this->starts} a {$this->ends}".($this->term === null ? '' : " en {$this->term->code}");
                $exists = RoomBlock::query()
                    ->where('room_id', $this->room->getKey())
                    ->where('term_id', $this->term?->getKey())
                    ->where('day', $this->day)
                    ->where('starts_at', $this->starts)
                    ->where('ends_at', $this->ends)
                    ->exists();

                if ($exists) {
                    return OperationOutcome::unchanged("{$label} ya está bloqueado");
                }

                $this->add->handle($this->room, ['term_id' => $this->term?->getKey() ?? '', 'day' => $this->day, 'starts_at' => $this->starts, 'ends_at' => $this->ends, 'reason' => $this->reason], $actor);

                return OperationOutcome::changed("{$label} queda bloqueado ({$this->reason})");
            }
        };
    }
}
