<?php

namespace App\Modules\Scheduling\DataOperations;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Room;
use App\Modules\Scheduling\Actions\Sessions\AssignSessionRoom;
use App\Modules\Scheduling\DataOperations\Concerns\ResolvesBusinessKeys;
use App\Modules\Scheduling\Enums\SessionKind;
use App\Modules\Scheduling\Models\Group;

/**
 * `scheduling.group_room` (paquetes de datos, ADR-0041): que todas las sesiones presenciales de un grupo estén en un salón
 * del campus del grupo, o sin salón (`salon: null`). Pasa por AssignSessionRoom::handleMany, con sus guardas (HC-02, el
 * préstamo de otro grupo, la carga editable) y su bitácora por sesión. Las sesiones virtuales no llevan salón.
 */
final class GroupRoom implements DataOperation
{
    use ResolvesBusinessKeys;

    public function __construct(private readonly AssignSessionRoom $assign) {}

    public static function type(): string
    {
        return 'scheduling.group_room';
    }

    public static function summary(): string
    {
        return 'Pone un salón (o ninguno, con null) a las sesiones presenciales de un grupo.';
    }

    public static function rules(): array
    {
        return [
            'periodo' => ['required', 'string'],
            ...self::groupRules('grupo'),
            'salon' => ['present', 'nullable', 'string'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        $group = $this->group($this->term($fields['periodo']), $fields['grupo']);
        $room = $fields['salon'] === null ? null : $this->room($group, $fields['salon']);

        return new readonly class($this->assign, $group, $room, self::groupLabel($group)) implements PreparedOperation
        {
            public function __construct(private AssignSessionRoom $assign, private Group $group, private ?Room $room, private string $label) {}

            public function apply(User $actor): OperationOutcome
            {
                $sessions = $this->group->sessions()->where('kind', '!=', SessionKind::Virtual->value)->orderBy('id')->get(['id', 'room_id']);
                $target = $this->room === null ? 'sin salón' : "en el salón {$this->room->code}";

                if ($sessions->isEmpty()) {
                    return OperationOutcome::unchanged("El grupo {$this->label} no tiene sesiones presenciales");
                }

                if ($sessions->every(fn ($session): bool => $session->room_id === $this->room?->getKey())) {
                    return OperationOutcome::unchanged("El grupo {$this->label} ya está {$target}");
                }

                $this->assign->handleMany($this->group, $sessions->mapWithKeys(fn ($session): array => [$session->id => $this->room])->all(), $actor);

                return OperationOutcome::changed("El grupo {$this->label} queda {$target} ({$sessions->count()} sesiones)");
            }
        };
    }
}
