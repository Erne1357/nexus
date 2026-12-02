<?php

namespace App\Modules\Staffing\Models;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Database\Factories\LoadObservationFactory;
use App\Modules\Staffing\Enums\LoadObservationKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * VC-02: una observación del coordinador sobre la carga de su carrera. Pendiente mientras no la retire su autor
 * (`withdrawn_*`) ni la atienda el departamento (`resolved_*`, con nota).
 */
#[Fillable(['term_id', 'modality_id', 'career_id', 'department_id', 'subject_id', 'group_id', 'kind', 'quantity', 'note', 'created_by', 'withdrawn_at', 'withdrawn_by', 'resolved_at', 'resolved_by', 'resolution_note'])]
#[UseFactory(LoadObservationFactory::class)]
class LoadObservation extends Model
{
    /** @use HasFactory<LoadObservationFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'kind' => LoadObservationKind::class,
            'quantity' => 'integer',
            'withdrawn_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }

    /**
     * Ni retiradas ni atendidas.
     *
     * @param  Builder<LoadObservation>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('withdrawn_at')->whereNull('resolved_at');
    }

    /**
     * Las que no se retiraron (pendientes y atendidas).
     *
     * @param  Builder<LoadObservation>  $query
     */
    #[Scope]
    protected function visible(Builder $query): void
    {
        $query->whereNull('withdrawn_at');
    }

    public function isPending(): bool
    {
        return $this->withdrawn_at === null && $this->resolved_at === null;
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * @return BelongsTo<Career, $this>
     */
    public function career(): BelongsTo
    {
        return $this->belongsTo(Career::class);
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /**
     * @return BelongsTo<Modality, $this>
     */
    public function modality(): BelongsTo
    {
        return $this->belongsTo(Modality::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
