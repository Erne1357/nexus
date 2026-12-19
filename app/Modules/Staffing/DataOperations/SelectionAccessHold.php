<?php

namespace App\Modules\Staffing\DataOperations;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\DataOperations\Concerns\ResolvesBusinessKeys;
use App\Modules\Staffing\Actions\Selection\HoldSelectionAccess;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Notifications\SelectionAccessHeld;

/**
 * `staffing.selection_access_hold` (paquetes de datos, ADR-0042; SEL-32): quita el acceso a los docentes de la cola de
 * una selección cuyo turno cae en los días dados y les manda la corrección («tu acceso llega N minutos antes de tu
 * turno»), con HoldSelectionAccess. Solo con la selección publicada, en curso o en ronda extra. Correrla otra vez no
 * repite el correo. D2: con el envío de la corrección apagado el acceso se quita igual y el reporte dice que el aviso llegó
 * solo por la campana.
 */
final class SelectionAccessHold implements DataOperation
{
    use ResolvesBusinessKeys;

    public function __construct(private readonly HoldSelectionAccess $hold) {}

    public static function type(): string
    {
        return 'staffing.selection_access_hold';
    }

    public static function summary(): string
    {
        return 'Quita el acceso a los docentes con turno en ciertos días y les avisa que llega N minutos antes de su turno.';
    }

    public static function rules(): array
    {
        return [
            'periodo' => ['required', 'string'],
            'modalidad' => ['required', 'string'],
            'departamento' => ['required', 'string'],
            'dias' => ['required', 'array', 'min:1'],
            'dias.*' => ['required', 'string', 'date_format:Y-m-d'],
            'minutos_antes' => ['required', 'string', 'regex:/^[1-9]\d?$|^1[01]\d$|^120$/'],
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
            ->whereIn('status', [SelectionStatus::Published->value, SelectionStatus::Running->value, SelectionStatus::ExtraRound->value])
            ->first() ?? throw new InvalidDataPackage("no hay una orden de selección publicada o en curso de {$label}");

        return new readonly class($this->hold, $selection, array_values($fields['dias']), (int) $fields['minutos_antes'], $label) implements PreparedOperation
        {
            /**
             * @param  list<string>  $dates
             */
            public function __construct(private HoldSelectionAccess $hold, private Selection $selection, private array $dates, private int $minutes, private string $label) {}

            public function apply(User $actor): OperationOutcome
            {
                $t = $this->hold->handle($this->selection, $this->dates, $this->minutes, $actor);
                $days = implode(' y ', $this->dates);

                if ($t['teachers'] === $t['already']) {
                    return OperationOutcome::unchanged("Los {$t['teachers']} docentes con turno el {$days} en la selección de {$this->label} ya tienen el acceso retenido");
                }

                // D2: con el envío de la corrección apagado el aviso llega solo por la campana y el reporte lo dice.
                $notice = $t['mail_off'] > 0
                    ? "corrección solo por la campana a {$t['mail_off']}: el correo no salió porque el envío «".app(MailDispatchRegistry::class)->get(SelectionAccessHeld::DISPATCH)->name.'» está apagado en Correos y colas'
                    : "corrección por correo a {$t['notified']}";

                return OperationOutcome::changed("Selección de {$this->label}, turnos del {$days}: {$t['teachers']} docentes; acceso quitado a {$t['revoked']} ({$t['had_password']} ya habían entrado); {$notice}, sin correo {$t['without_mail']}; ya retenidos antes {$t['already']}; su acceso, {$this->minutes} min antes de su turno");
            }
        };
    }
}
