<?php

namespace App\Modules\Faculty\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Datos laborales del docente según el SII (HT-01): claves de sus plazas, nombramiento, tarjeta de control, ingreso a la SEP
 * y estudios. Los llena FillEmploymentRecords. `studies_level` y `studies_status` son las letras del SII.
 */
#[Fillable(['teacher_id', 'plaza_keys', 'appointment_type', 'appointment_hours', 'control_card', 'sep_joined_on', 'studies_level', 'studies_name', 'studies_status'])]
class TeacherEmploymentRecord extends Model
{
    use HasUuids;

    /** Titulado en `studies_status`. */
    public const string GRADUATED = 'TL';

    /** Los niveles de estudio del SII que se conocen; faltan los demás del catálogo. */
    private const array LEVELS = ['E' => 'ESTUDIOS TECNICOS EN', 'J' => 'MAESTRIA EN'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['appointment_hours' => 'integer', 'sep_joined_on' => 'immutable_date'];
    }

    /**
     * Los estudios como los escribe el SII en el horario; de un nivel que no se conoce, solo la carrera.
     */
    public function studies(): string
    {
        return trim((self::LEVELS[$this->studies_level] ?? '').' '.$this->studies_name);
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
