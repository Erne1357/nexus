<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Database\Factories\TutorialProgressFactory;
use App\Modules\Core\Enums\TutorialStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hasta dónde llegó un usuario en un tutorial, o en el aviso del primer ingreso (TU-05, TU-06). Lo escribe solo
 * RecordTutorialProgress.
 */
#[Table('tutorial_progress')]
#[Fillable(['user_id', 'tutorial', 'status', 'step', 'started_at', 'completed_at', 'dismissed_at'])]
#[UseFactory(TutorialProgressFactory::class)]
class TutorialProgress extends Model
{
    /** @use HasFactory<TutorialProgressFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TutorialStatus::class,
            'step' => 'integer',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'dismissed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
