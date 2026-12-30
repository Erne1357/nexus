<?php

namespace App\Modules\Staffing\Models;

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Database\Factories\LoadValidationFactory;
use App\Modules\Staffing\Enums\LoadValidationScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * VC-01: una validación de la carga de una carrera (su coordinador) o de un departamento (el jefe o el JPD) en un
 * periodo y modalidad; la última del dueño es la vigente. `summary` guarda la foto de lo validado y `snapshot` la huella de cada grupo al validar (`{groups: {id: huella}}`, VC-08);
 * nulo en las validaciones anteriores.
 */
#[Fillable(['term_id', 'modality_id', 'scope', 'career_id', 'department_id', 'validated_by', 'validated_at', 'summary', 'snapshot'])]
#[UseFactory(LoadValidationFactory::class)]
class LoadValidation extends Model
{
    /** @use HasFactory<LoadValidationFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'scope' => LoadValidationScope::class,
            'summary' => 'array',
            'snapshot' => 'array',
            'validated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Las validaciones del dueño (carrera o departamento según el alcance), la más reciente primero.
     *
     * @param  Builder<LoadValidation>  $query
     */
    #[Scope]
    protected function latestFor(Builder $query, string $termId, string $modalityId, LoadValidationScope $scope, string $ownerId): void
    {
        $query->where('term_id', $termId)
            ->where('modality_id', $modalityId)
            ->where('scope', $scope->value)
            ->where($scope === LoadValidationScope::Career ? 'career_id' : 'department_id', $ownerId)
            ->orderByDesc('validated_at')
            ->orderByDesc('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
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
}
