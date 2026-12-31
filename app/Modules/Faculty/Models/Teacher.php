<?php

namespace App\Modules\Faculty\Models;

use App\Modules\Core\Models\User;
use App\Modules\Faculty\Database\Factories\TeacherFactory;
use App\Modules\Faculty\Enums\PositionKind;
use App\Modules\Faculty\Enums\TeacherDeactivationReason;
use App\Modules\Faculty\Enums\TeacherDegree;
use App\Modules\Faculty\Rules\HeadLoadsByPosition;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Persona que imparte grupos, en cualquier campus o modalidad. Sus departamentos los dan sus adscripciones (puede
 * quedarse sin ninguna y seguir activo); sus horas base, sus plazas. El usuario es opcional: algunos docentes son
 * solo registro para RH. Su correo institucional (AC-06) es al que va la invitación de acceso.
 */
#[Fillable(['rfc', 'user_id', 'name', 'email', 'institutional_email', 'degree', 'hired_on', 'is_active', 'loaded_by_head'])]
#[UseFactory(TeacherFactory::class)]
class Teacher extends Model
{
    /** @use HasFactory<TeacherFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'degree' => TeacherDegree::class,
            'hired_on' => 'immutable_date',
            'is_active' => 'boolean',
            'loaded_by_head' => 'boolean',
            'deactivation_reason' => TeacherDeactivationReason::class,
        ];
    }

    /**
     * La palabra del estado de un docente inactivo: «Fallecido» o «Inhabilitado» si lo inhabilitó un jefe (CV19), y
     * «Inactivo» si no. Activo: «Activo».
     */
    public function statusLabel(): string
    {
        return match (true) {
            $this->is_active => 'Activo',
            default => $this->deactivation_reason?->label() ?? 'Inactivo',
        };
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<TeacherDepartment, $this>
     */
    public function adscriptions(): HasMany
    {
        return $this->hasMany(TeacherDepartment::class);
    }

    /**
     * La adscripción principal, la del SII.
     *
     * @return HasOne<TeacherDepartment, $this>
     */
    public function primaryAdscription(): HasOne
    {
        return $this->hasOne(TeacherDepartment::class)->where('is_primary', true);
    }

    /**
     * @return HasMany<TeacherPosition, $this>
     */
    public function positions(): HasMany
    {
        return $this->hasMany(TeacherPosition::class);
    }

    /**
     * Sus datos laborales según el SII (HT-01).
     *
     * @return HasOne<TeacherEmploymentRecord, $this>
     */
    public function employment(): HasOne
    {
        return $this->hasOne(TeacherEmploymentRecord::class);
    }

    /**
     * @return HasMany<TeacherAvailability, $this>
     */
    public function availability(): HasMany
    {
        return $this->hasMany(TeacherAvailability::class);
    }

    /**
     * @return HasMany<TeacherExternalLoad, $this>
     */
    public function externalLoads(): HasMany
    {
        return $this->hasMany(TeacherExternalLoad::class);
    }

    /**
     * @return HasMany<TeacherSubjectHistory, $this>
     */
    public function history(): HasMany
    {
        return $this->hasMany(TeacherSubjectHistory::class);
    }

    /**
     * La experiencia académica: las materias que el jefe declara que puede dar.
     *
     * @return HasMany<TeacherSubjectQualification, $this>
     */
    public function qualifications(): HasMany
    {
        return $this->hasMany(TeacherSubjectQualification::class);
    }

    /**
     * @return HasMany<TeacherEvaluation, $this>
     */
    public function evaluations(): HasMany
    {
        return $this->hasMany(TeacherEvaluation::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * SEL-27: los que carga el jefe en el orden de selección: su ficha dice «Lo carga el jefe» (`loaded_by_head`) o, con
     * el parámetro «Los de honorarios los carga el jefe» encendido (HeadLoadsByPosition, apagado por omisión), «Según su
     * plaza» (nulo) y tiene plazas vigentes al inicio del periodo, todas de honorarios. Una sola consulta.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function loadedByHead(Builder $query, CarbonInterface $termStart): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('teachers.loaded_by_head', true)
            ->when(HeadLoadsByPosition::enabled(), fn (Builder $query) => $query->orWhere(fn (Builder $byPosition) => $byPosition
                ->whereNull('teachers.loaded_by_head')
                ->whereHas('positions', fn (Builder $position) => $position->currentOn($termStart))
                ->whereDoesntHave('positions', fn (Builder $position) => $position->currentOn($termStart)->where('kind', '!=', PositionKind::Honorarios->value)))));
    }
}
