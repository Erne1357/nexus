<?php

namespace App\Modules\AcademicLoad\Models;

use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Models\Term;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un grupo de la oferta académica del SII (tarea 1.231). `sii_code` es la clave de la materia en el SII, distinta en cada
 * plan; `parent_id`, el grupo con el que comparte clase. Solo lo escribe `sp.sii_offer_apply` (ADR-0044).
 */
class OfferGroup extends Model
{
    use HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['capacity' => 'integer', 'enrolled' => 'integer', 'removed_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<StudyPlan, $this>
     */
    public function studyPlan(): BelongsTo
    {
        return $this->belongsTo(StudyPlan::class);
    }

    /**
     * @return BelongsTo<OfferGroup, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * Los grupos vigentes de otras carreras que toman esta misma clase.
     *
     * @return HasMany<OfferGroup, $this>
     */
    public function parallels(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->whereNull('removed_at');
    }

    /**
     * @return HasMany<OfferSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(OfferSession::class);
    }
}
