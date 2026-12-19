<?php

namespace App\Modules\Staffing\Models;

use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Database\Factories\LoadGroupReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * VC-03: la marca de «revisado» de un grupo al validar la carga de un departamento; a lo más una por grupo. `snapshot` es la huella del grupo al marcarlo (VC-08, GroupFingerprint); nula en las marcas anteriores.
 */
#[Fillable(['group_id', 'reviewed_by', 'reviewed_at', 'snapshot'])]
#[UseFactory(LoadGroupReviewFactory::class)]
class LoadGroupReview extends Model
{
    /** @use HasFactory<LoadGroupReviewFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['reviewed_at' => 'immutable_datetime', 'snapshot' => 'array'];
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
