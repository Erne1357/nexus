<?php

namespace App\Modules\Staffing\Models;

use App\Modules\Core\Models\User;
use App\Modules\Staffing\Database\Factories\LoadTeacherReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * VC-07: la marca de «revisada» de la carga de un docente en un periodo, puesta por la jefatura de un departamento, con
 * los grupos que tenía al marcar. A lo más una por docente, periodo y departamento.
 */
#[Fillable(['teacher_id', 'term_id', 'department_id', 'group_ids', 'reviewed_by', 'reviewed_at'])]
#[UseFactory(LoadTeacherReviewFactory::class)]
class LoadTeacherReview extends Model
{
    /** @use HasFactory<LoadTeacherReviewFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['group_ids' => 'array', 'reviewed_at' => 'immutable_datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
