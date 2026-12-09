<?php

namespace App\Modules\Faculty\DataOperations;

use App\Modules\Core\DataPackages\DataOperation;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\DataPackages\PreparedOperation;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Actions\AddExternalLoad;
use App\Modules\Faculty\Actions\UpdateExternalLoad;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherExternalLoad;

/**
 * `faculty.external_load` (paquetes de datos, ADR-0042; tarea 1.139): que un docente tenga, en un periodo, tantas horas
 * en otra modalidad u otro departamento con ese origen (`teacher_external_loads`, S16). Las cuenta HC-08 y, desde SEL-31,
 * la banda de la orden de selección: no tiene que elegirlas. Pasa por AddExternalLoad (que también restaura un origen
 * quitado) o, si el origen ya tiene horas distintas, por UpdateExternalLoad, con su bitácora a nombre de quien aplica.
 * El origen se compara sin distinguir mayúsculas. Quitar horas sigue en la ficha del docente.
 */
final class ExternalLoad implements DataOperation
{
    public function __construct(
        private readonly AddExternalLoad $add,
        private readonly UpdateExternalLoad $update,
    ) {}

    public static function type(): string
    {
        return 'faculty.external_load';
    }

    public static function summary(): string
    {
        return 'Pone las horas de un docente en otra modalidad u otro departamento en un periodo (con su origen).';
    }

    public static function rules(): array
    {
        return [
            'docente' => ['required', 'string'],
            'periodo' => ['required', 'string'],
            'origen' => ['required', 'string', 'max:255'],
            'horas' => ['required', 'string', 'regex:/^[1-9]\d?$/'],
            'notas' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function prepare(array $fields): PreparedOperation
    {
        $term = Term::query()->where('code', $fields['periodo'])->first()
            ?? throw new InvalidDataPackage("no existe el periodo {$fields['periodo']}");
        $teacher = Teacher::query()->where('rfc', mb_strtoupper(trim($fields['docente'])))->first()
            ?? throw new InvalidDataPackage("no existe el docente {$fields['docente']} (o está dado de baja)");
        $data = ['source' => trim($fields['origen']), 'hours' => (int) $fields['horas'], 'notes' => isset($fields['notas']) && trim((string) $fields['notas']) !== '' ? trim((string) $fields['notas']) : null];

        return new readonly class($this->add, $this->update, $teacher, $term, $data) implements PreparedOperation
        {
            /**
             * @param  array{source: string, hours: int, notes: ?string}  $data
             */
            public function __construct(private AddExternalLoad $add, private UpdateExternalLoad $update, private Teacher $teacher, private Term $term, private array $data) {}

            public function apply(User $actor): OperationOutcome
            {
                $label = "{$this->teacher->name} ({$this->teacher->rfc}) en {$this->term->code}";
                $existing = TeacherExternalLoad::query()
                    ->where('teacher_id', $this->teacher->getKey())
                    ->where('term_id', $this->term->getKey())
                    ->whereRaw('lower(source) = lower(?)', [$this->data['source']])
                    ->first();

                if ($existing === null) {
                    $this->add->handle($this->teacher, $this->term, $this->data, $actor);

                    return OperationOutcome::changed("{$label}: {$this->data['hours']} h en {$this->data['source']}");
                }

                if ((int) $existing->hours === $this->data['hours'] && $existing->notes === $this->data['notes']) {
                    return OperationOutcome::unchanged("{$label} ya tiene {$this->data['hours']} h en {$this->data['source']}");
                }

                $before = (int) $existing->hours;
                $this->update->handle($existing, $this->data, $actor);

                return OperationOutcome::changed("{$label}: {$before} h → {$this->data['hours']} h en {$this->data['source']}");
            }
        };
    }
}
