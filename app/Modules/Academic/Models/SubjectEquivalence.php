<?php

namespace App\Modules\Academic\Models;

use App\Modules\Academic\Database\Factories\SubjectEquivalenceFactory;
use App\Modules\Academic\Enums\SubjectEquivalenceKind;
use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Un par de materias declarado por el admin (EXP-03, EXP-04): equivalentes para la experiencia académica, o vetadas
 * aunque su nombre case. Un renglón por par, en orden canónico (`subject_id` < `equivalent_subject_id`); revocarlo lo
 * desactiva. Lo escriben solo DeclareSubjectEquivalence y RevokeSubjectEquivalence; se lee con EquivalentSubjectsQuery.
 */
#[Fillable(['subject_id', 'equivalent_subject_id', 'kind', 'declared_by', 'notes', 'is_active'])]
#[UseFactory(SubjectEquivalenceFactory::class)]
class SubjectEquivalence extends Model
{
    /** @use HasFactory<SubjectEquivalenceFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => SubjectEquivalenceKind::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * Los renglones vivos: activos y no borrados.
     *
     * @param  Builder<self>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function equivalentSubject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'equivalent_subject_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function declarer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'declared_by');
    }
}
