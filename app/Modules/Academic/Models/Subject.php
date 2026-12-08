<?php

namespace App\Modules\Academic\Models;

use App\Modules\Academic\Database\Factories\SubjectFactory;
use App\Modules\Academic\Enums\RequiredSpace;
use App\Modules\Academic\Enums\SubjectKind;
use App\Modules\Academic\Rules\SubjectNameKey;
use App\Modules\Academic\Rules\SubjectTeacherHours;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Materia global, con el departamento que la imparte. `code` es la clave natural. Su posición y su
 * seriación son de cada plan. `kind` puede venir vacío: la exportación del SII no lo trae. `counts_teacher_hours` dice
 * si sus horas cuentan en la carga del docente (PL-02; en falso las tutorías): `teacher_hours` son las que le cuenta.
 * `name_key` es la llave de su nombre normalizado (EXP-02, SubjectNameKey): se escribe sola al poner el nombre.
 */
#[Fillable(['code', 'name', 'department_id', 'theory_hours', 'practice_hours', 'credits', 'kind', 'needs_lab', 'required_space', 'counts_teacher_hours', 'is_active'])]
#[UseFactory(SubjectFactory::class)]
class Subject extends Model
{
    /** @use HasFactory<SubjectFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'theory_hours' => 'integer',
            'practice_hours' => 'integer',
            'credits' => 'integer',
            'kind' => SubjectKind::class,
            'needs_lab' => 'boolean',
            'required_space' => RequiredSpace::class,
            'counts_teacher_hours' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Poner el nombre pone también su llave normalizada (EXP-02), así la mantienen las Actions de Materia y las
     * importaciones sin repetirlo.
     *
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::set(fn (string $value): array => ['name' => $value, 'name_key' => SubjectNameKey::of($value)]);
    }

    /**
     * Las horas que la materia le cuenta al docente en su carga (PL-02): teoría más práctica, o 0 si no cuenta.
     *
     * @return Attribute<int, never>
     */
    protected function teacherHours(): Attribute
    {
        return Attribute::get(fn (): int => SubjectTeacherHours::of((int) $this->theory_hours, (int) $this->practice_hours, $this->counts_teacher_hours ?? true));
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Los planes en cuya retícula está, con su posición en `pivot`; sin los que la quitaron. Solo para leer: attach(), detach() y sync() borrarían filas de verdad o chocarían con una
     * borrada. La retícula se edita por StudyPlanSubject, con borrado lógico y restore().
     *
     * @return BelongsToMany<StudyPlan, $this>
     */
    public function studyPlans(): BelongsToMany
    {
        return $this->belongsToMany(StudyPlan::class, 'study_plan_subjects')
            ->withPivot(['semester', 'specialty_id', 'is_required'])
            ->withTimestamps()
            ->wherePivotNull('deleted_at');
    }

    /**
     * Las claves con que el SII la conoce.
     *
     * @return HasMany<SubjectAlias, $this>
     */
    public function aliases(): HasMany
    {
        return $this->hasMany(SubjectAlias::class);
    }
}
