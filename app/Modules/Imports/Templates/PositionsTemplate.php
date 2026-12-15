<?php

namespace App\Modules\Imports\Templates;

use App\Modules\Faculty\Enums\PositionKind;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Faculty\Rules\PositionRules;
use App\Modules\Faculty\Rules\TeacherRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Plazas del SII (tarea 10): RFC, tipo de plaza, horas base y vigencia (`dd/mm/aaaa`). La clave es
 * el docente, el tipo y «desde»; el archivo trae el RFC y la tabla guarda `teacher_id`, que
 * `recordKey()` traduce. Un docente puede tener varias plazas vigentes a la vez, así que dos del mismo docente
 * con otro tipo u otro «desde» no son repetidas.
 *
 * El tipo se reconoce por el nombre del SII, sin importar acentos ni mayúsculas (`TIEMPO COMPLETO`, `3/4`,
 * `MEDIO TIEMPO`, `ASIGNATURA`, `HONORARIOS`, `APOYO Y ASISTENCIA`). Las horas deben cuadrar con el tipo (S3, supuesto por confirmar)
 * y «hasta» no puede ser anterior a «desde». La categoría (`E3817`, opcional) es la clave del SII sin horas ni número
 * de plaza; si viene vacía no pisa la que ya tiene la plaza (PL-01). Un docente que no existe o está borrado es error.
 */
class PositionsTemplate extends ImportTemplate
{
    use ChecksTeacherRfc;
    use ParsesSiiDates;

    /** @var array<string, Teacher|null> docente por RFC, en esta corrida */
    private array $teachers = [];

    public function key(): string
    {
        return 'positions';
    }

    public function label(): string
    {
        return 'Plazas';
    }

    public function fields(): array
    {
        return [
            'rfc' => 'RFC',
            'kind' => 'tipo de plaza',
            'base_hours' => 'horas base',
            'category' => 'categoría',
            'valid_from' => 'desde',
            'valid_to' => 'hasta',
        ];
    }

    public function naturalKey(): array
    {
        return ['rfc', 'kind', 'valid_from'];
    }

    public function model(): string
    {
        return TeacherPosition::class;
    }

    public function rules(): array
    {
        return [
            'rfc' => $this->rfcRules(),
            'kind' => ['required', Rule::enum(PositionKind::class)],
            'base_hours' => ['required', 'integer', 'min:0', 'max:'.PositionKind::MAX_HOURS],
            'category' => ['nullable', 'regex:/^[A-Z]{1,2}\d{4,5}$/'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function normalize(array $row): array
    {
        $row = parent::normalize($row);
        $row['rfc'] = self::asText($row['rfc']);

        if (is_string($row['rfc'])) {
            try {
                $row['rfc'] = app(TeacherRules::class)->normalizeRfc($row['rfc']);
            } catch (ValidationException) {
                // Texto que no es UTF-8 válido: validate() lo reporta.
            }
        }

        $row['kind'] = is_string($row['kind']) ? ($this->kind($row['kind'])?->value ?? $row['kind']) : $row['kind'];
        $row['base_hours'] = match (true) {
            is_string($row['base_hours']) && ctype_digit($row['base_hours']) => (int) $row['base_hours'],
            is_float($row['base_hours']) && floor($row['base_hours']) === $row['base_hours'] => (int) $row['base_hours'],
            default => $row['base_hours'],
        };
        $row['category'] = is_string($row['category']) ? mb_strtoupper($row['category']) : $row['category'];
        $row['valid_from'] = self::siiDate($row['valid_from']);
        $row['valid_to'] = self::siiDate($row['valid_to']);

        return $row;
    }

    protected function check(array $row, ImportContext $context, RowIssues $issues): RowIssues
    {
        $issues = $this->warnWithoutHomoclave(parent::check($row, $context, $issues), $row['rfc']);
        $teacher = $this->teacher($row['rfc']);

        if ($teacher === null) {
            $issues = $issues->withError('rfc', "No hay un docente con el RFC {$row['rfc']}.");
        } elseif ($teacher->trashed()) {
            $issues = $issues->withError('rfc', "El docente {$row['rfc']} está borrado.");
        }

        $kind = PositionKind::from($row['kind']);

        if (! $kind->allows($row['base_hours'])) {
            $expected = $kind->fixedHours() === null ? 'de 1 a '.PositionKind::MAX_HOURS : (string) $kind->fixedHours();
            $issues = $issues->withError('base_hours', "Una plaza de {$kind->label()} tiene {$expected} horas base, no {$row['base_hours']}.");
        }

        if ($kind->allows($row['base_hours']) && PositionRules::exceedsAssignmentLimit($kind, $row['base_hours'])) {
            $issues = $issues->withWarning('base_hours', PositionRules::assignmentLimitNotice($row['base_hours']));
        }

        if ($row['valid_from'] !== null && $row['valid_to'] !== null && $row['valid_to'] < $row['valid_from']) {
            $issues = $issues->withError('valid_to', 'La vigencia termina antes de empezar: «hasta» es anterior a «desde».');
        }

        return $issues;
    }

    protected function recordKey(array $row, ImportContext $context): ?array
    {
        $teacher = $this->teacher($row['rfc']);

        if ($teacher === null || $teacher->trashed()) {
            return null;
        }

        return ['teacher_id' => $teacher->getKey(), 'kind' => $row['kind'], 'valid_from' => $row['valid_from']];
    }

    protected function attributes(array $row, ImportContext $context): array
    {
        return ['base_hours' => $row['base_hours'], 'category' => $row['category'], 'valid_to' => $row['valid_to']];
    }

    private function teacher(string $number): ?Teacher
    {
        return array_key_exists($number, $this->teachers)
            ? $this->teachers[$number]
            : $this->teachers[$number] = Teacher::withTrashed()->where('rfc', $number)->first(['id', 'deleted_at']);
    }

    private function kind(string $name): ?PositionKind
    {
        return match (self::slug($name)) {
            'tiempo_completo' => PositionKind::TiempoCompleto,
            '3_4', '3_4_de_tiempo', 'tres_cuartos', 'tres_cuartos_de_tiempo' => PositionKind::TresCuartos,
            'medio_tiempo' => PositionKind::MedioTiempo,
            'asignatura' => PositionKind::Asignatura,
            'honorarios' => PositionKind::Honorarios,
            'apoyo', 'apoyo_y_asistencia' => PositionKind::Apoyo,
            default => null,
        };
    }
}
