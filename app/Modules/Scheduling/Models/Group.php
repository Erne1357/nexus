<?php

namespace App\Modules\Scheduling\Models;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Models\ProposalItem;
use App\Modules\AcademicLoad\Models\ProposalPackage;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Database\Factories\GroupFactory;
use App\Modules\Scheduling\Enums\GroupStatus;
use Closure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Oferta concreta de una materia en un periodo y campus (glosario, «Grupo»): su carrera dueña, el plan y semestre
 * reticular donde se acomoda, su clave del SII, su docente vigente, su capacidad y su estado. Su departamento
 * (`department_id`) es el de la materia; el que lo imparte (GD-01) es `teaching_department_id` o, si es nulo, ese mismo:
 * teachingDepartmentId() en PHP y TEACHING_DEPARTMENT en SQL. El que imparte es el que decide «de quién es» el grupo:
 * su carga, sus salones propios (HC-10, SEL-01), quién lo asigna y valida y en qué selección entra.
 */
#[Fillable(['term_id', 'campus_id', 'modality_id', 'subject_id', 'department_id', 'teaching_department_id', 'owner_career_id', 'study_plan_id', 'semester', 'code', 'code_is_manual', 'teacher_id', 'capacity', 'status', 'proposal_item_id', 'package_id', 'package_number', 'notes', 'close_justification', 'close_justified_by', 'close_justified_at'])]
#[UseFactory(GroupFactory::class)]
class Group extends Model
{
    /** @use HasFactory<GroupFactory> */
    use HasFactory, HasUuids;

    /**
     * GD-01 en SQL: el departamento que imparte el grupo, sobre la tabla `groups` sin alias.
     */
    public const string TEACHING_DEPARTMENT = 'coalesce(groups.teaching_department_id, groups.department_id)';

    /**
     * GD-01 en SQL con otro alias de la tabla `groups`.
     */
    public static function teachingDepartmentSql(string $alias): string
    {
        return "coalesce({$alias}.teaching_department_id, {$alias}.department_id)";
    }

    /**
     * GD-01 para Actor::constrain(): la dimensión «unidad» del grupo es el departamento que lo imparte.
     *
     * @return Closure(QueryBuilder|Builder<self>, list<string>): void
     */
    public static function teachingDepartmentIn(): Closure
    {
        return fn (QueryBuilder|Builder $query, array $ids) => $query->whereIn(DB::raw(self::TEACHING_DEPARTMENT), $ids);
    }

    /**
     * GD-01: el departamento que imparte el grupo; sin uno puesto, el de la materia. Quien lea el grupo con columnas
     * escogidas debe traer `teaching_department_id`.
     */
    public function teachingDepartmentId(): string
    {
        return $this->teaching_department_id ?? $this->department_id;
    }

    /**
     * Si lo imparte un departamento distinto al de su materia (GD-01).
     */
    public function isTaughtByAnotherDepartment(): bool
    {
        return $this->teaching_department_id !== null && $this->teaching_department_id !== $this->department_id;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'semester' => 'integer',
            'capacity' => 'integer',
            'package_number' => 'integer',
            'code_is_manual' => 'boolean',
            'status' => GroupStatus::class,
            'close_justified_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /**
     * @return BelongsTo<Campus, $this>
     */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    /**
     * Su modalidad del catálogo (ADR-0025): la de la propuesta de donde nace o, en los grupos anteriores a la ronda 2, la
     * de su campus (la copian sus sesiones). Liga el grupo a la carga de su departamento en esa modalidad (M1) y su
     * perfil decide si el grupo usa salones y bloques de tiempo.
     *
     * @return BelongsTo<Modality, $this>
     */
    public function modality(): BelongsTo
    {
        return $this->belongsTo(Modality::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * El departamento que imparte el grupo cuando no es el de la materia (GD-01); nulo si es el de la materia.
     *
     * @return BelongsTo<Department, $this>
     */
    public function teachingDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'teaching_department_id');
    }

    /**
     * @return BelongsTo<Career, $this>
     */
    public function ownerCareer(): BelongsTo
    {
        return $this->belongsTo(Career::class, 'owner_career_id');
    }

    /**
     * @return BelongsTo<StudyPlan, $this>
     */
    public function studyPlan(): BelongsTo
    {
        return $this->belongsTo(StudyPlan::class);
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    /**
     * El paquete del que nace el grupo (5.6b); nulo en un grupo suelto.
     *
     * @return BelongsTo<ProposalPackage, $this>
     */
    public function package(): BelongsTo
    {
        return $this->belongsTo(ProposalPackage::class, 'package_id');
    }

    /**
     * @return BelongsTo<ProposalItem, $this>
     */
    public function proposalItem(): BelongsTo
    {
        return $this->belongsTo(ProposalItem::class);
    }

    /**
     * @return HasMany<GroupSession, $this>
     */
    /**
     * Quien escribió la justificación de HC-15 (JustifyGroup).
     *
     * @return BelongsTo<User, $this>
     */
    public function justifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'close_justified_by');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(GroupSession::class);
    }

    /**
     * @return HasMany<GroupQuota, $this>
     */
    public function quotas(): HasMany
    {
        return $this->hasMany(GroupQuota::class);
    }

    /**
     * @return HasMany<ScheduleConflict, $this>
     */
    public function conflicts(): HasMany
    {
        return $this->hasMany(ScheduleConflict::class);
    }

    /**
     * GD-01: los grupos que imparte el departamento (o alguno de los departamentos).
     *
     * @param  Builder<self>  $query
     * @param  string|list<string>  $departmentIds
     */
    #[Scope]
    protected function taughtBy(Builder $query, string|array $departmentIds): void
    {
        $query->whereIn(DB::raw(self::TEACHING_DEPARTMENT), (array) $departmentIds);
    }

    /**
     * Los grupos que cuentan: todos menos los cancelados.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('groups.status', '<>', GroupStatus::Cancelled->value);
    }
}
