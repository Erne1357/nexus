<?php

namespace App\Modules\Imports\Actions;

use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherEmploymentRecord;
use App\Modules\Imports\Sii\TeacherRoster;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Activitylog\Enums\ActivityEvent;

/**
 * Llena los datos laborales de los docentes (HT-01, tarea 1.235) con lo que ya está archivado del SII: `docentes2` da plazas,
 * nombramiento, ingreso a la SEP y estudios, y `docentes`, la tarjeta de control. Deja la ficha como el SII, sin borrar un
 * dato que el SII trae vacío. La fecha de ingreso al Instituto (`teachers.hired_on`) solo se llena si falta. Es
 * idempotente y cada cambio deja bitácora; con `$dryRun` solo cuenta.
 */
final class FillEmploymentRecords
{
    public const string STAFF = 'sii_archivo.docentes';

    public const string POSITIONS = 'sii_archivo.docentes2';

    /**
     * @return array{created: int, updated: int, unchanged: int, hired_on: int, without_plaza: int, without_card: int}
     *                                                                                                                 without_plaza y without_card: docentes activos que se quedan sin ese dato.
     */
    public function handle(bool $dryRun = false): array
    {
        foreach ([self::STAFF, self::POSITIONS] as $table) {
            if (! Schema::hasTable($table)) {
                throw new RuntimeException("No existe {$table}: corra antes imports:migrate-sii.");
            }
        }

        $source = $this->source();
        $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'hired_on' => 0, 'without_plaza' => 0, 'without_card' => 0];

        $write = function () use ($source, $dryRun, &$result): void {
            foreach (Teacher::query()->with('employment')->orderBy('id')->get() as $teacher) {
                $data = $source[TeacherRoster::normalizeRfc((string) $teacher->rfc)] ?? [];
                $hiredOn = $data['hired_on'] ?? null;
                unset($data['hired_on']);

                if ($hiredOn !== null && $teacher->hired_on === null) {
                    $result['hired_on']++;
                    $dryRun || $this->save($teacher, ['hired_on' => $hiredOn], $teacher->id);
                }

                $record = $teacher->employment ?? new TeacherEmploymentRecord(['teacher_id' => $teacher->id]);
                $result['without_plaza'] += (int) ($teacher->is_active && ($data['plaza_keys'] ?? $record->plaza_keys) === null);
                $result['without_card'] += (int) ($teacher->is_active && ($data['control_card'] ?? $record->control_card) === null);

                if ($data === []) {
                    continue;
                }

                $kind = $record->exists ? ($record->fill($data)->isDirty() ? 'updated' : 'unchanged') : 'created';
                $result[$kind]++;

                if ($kind !== 'unchanged' && ! $dryRun) {
                    $this->save($record, $data, $teacher->id);
                }
            }
        };

        $dryRun ? $write() : DB::transaction($write);

        return $result;
    }

    /**
     * @param  array<string, string|int>  $data
     */
    private function save(Teacher|TeacherEmploymentRecord $model, array $data, string $teacherId): void
    {
        $created = ! $model->exists;
        $model->fill($data);
        $old = array_intersect_key($model->getRawOriginal(), $model->getDirty());
        $new = $model->getDirty();
        $model->save();

        activity()
            ->performedOn($model)
            ->event($created ? ActivityEvent::Created : ActivityEvent::Updated)
            ->withChanges(['attributes' => $new, 'old' => $old])
            ->withProperties(['teacher_id' => $teacherId])
            ->log('Llenó los datos laborales desde la exportación del SII (HT-01)');
    }

    /**
     * Lo que el SII trae de cada RFC, sin los campos vacíos. Con un RFC repetido vale el primer dato que no esté vacío.
     *
     * @return array<string, array<string, string|int>>
     */
    private function source(): array
    {
        $source = [];

        foreach (DB::table(self::POSITIONS)->orderBy('_linea')->get(['rfc', 'claves_plazas', 'tipo_nombramiento', 'cantidad_horas_nombramiento', 'fecha_ingreso_sep', 'fecha_ingreso_institucion', 'grado_academico', 'nombre_carrera_cursada', 'pasante_titulado']) as $row) {
            $type = self::text($row->tipo_nombramiento);
            $hours = (int) self::text($row->cantidad_horas_nombramiento);
            $level = self::text($row->grado_academico);
            $status = self::text($row->pasante_titulado);

            $source[TeacherRoster::normalizeRfc((string) $row->rfc)] = ($source[TeacherRoster::normalizeRfc((string) $row->rfc)] ?? []) + array_filter([
                'plaza_keys' => self::text(str_replace(['\\x09', ','], ' ', (string) $row->claves_plazas)),
                // Algunos renglones traen aquí la clave del área.
                'appointment_type' => $type !== null && preg_match('/^\d{2}$/', $type) === 1 ? $type : null,
                'appointment_hours' => $hours >= 1 && $hours <= 60 ? $hours : null,
                'sep_joined_on' => self::date($row->fecha_ingreso_sep),
                'hired_on' => self::date($row->fecha_ingreso_institucion),
                'studies_level' => $level !== null && preg_match('/^[A-Z]$/', $level) === 1 ? $level : null,
                'studies_name' => self::text($row->nombre_carrera_cursada),
                'studies_status' => $status !== null && preg_match('/^[A-Z]{2}$/', $status) === 1 ? $status : null,
            ], fn (string|int|null $value): bool => $value !== null);
        }

        foreach (DB::table(self::STAFF)->orderBy('_linea')->get(['rfc', 'no_tarjeta']) as $row) {
            $card = self::text($row->no_tarjeta);

            if ($card !== null && preg_match('/^\d{1,10}$/', $card) === 1 && (int) $card > 0) {
                $rfc = TeacherRoster::normalizeRfc((string) $row->rfc);
                $source[$rfc] = ($source[$rfc] ?? []) + ['control_card' => $card];
            }
        }

        return $source;
    }

    private static function text(?string $value): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', trim((string) $value, " \t\n\r'")));

        return in_array(mb_strtoupper($value), ['', 'NULL'], true) ? null : mb_substr($value, 0, 255);
    }

    private static function date(?string $value): ?string
    {
        if (preg_match('/(\d{4})-(\d{2})-(\d{2})/', (string) $value, $match) !== 1 || ! checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            return null;
        }

        // El SII usa 1900 como fecha vacía.
        return $match[1] >= '1940' && $match[0] <= CarbonImmutable::today()->toDateString() ? $match[0] : null;
    }
}
