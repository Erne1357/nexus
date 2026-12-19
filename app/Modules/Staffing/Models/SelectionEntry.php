<?php

namespace App\Modules\Staffing\Models;

use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Database\Factories\SelectionEntryFactory;
use App\Modules\Staffing\Enums\SelectionEntrySource;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Renglón de un docente en la cola de una selección: sus datos del CSV, su lugar y turno, y cómo cerró (tarea 1.33).
 */
#[Fillable(['selection_id', 'teacher_id', 'source', 'csv_name', 'csv_line', 'base_hours', 'auto_eval', 'prior_compliance', 'partials_1', 'partials_2', 'seniority_years', 'hired_on', 'plaza_tier', 'failed_criteria', 'tier', 'position', 'slot_index', 'slot_starts_at', 'slot_ends_at', 'extra_slot_starts_at', 'extra_slot_ends_at', 'status', 'closed_at', 'closed_hours', 'out_of_band_acknowledged_at', 'notified_soon_at', 'notified_start_at', 'notified_extra_at', 'prior_choice_at', 'prior_choice_confirm_required_at', 'administrative_post', 'loaded_by_head'])]
#[UseFactory(SelectionEntryFactory::class)]
class SelectionEntry extends Model
{
    /** @use HasFactory<SelectionEntryFactory> */
    use HasFactory, HasUuids;

    /** hasTurn() en SQL: ni elección previa (SEL-16) ni lo carga el jefe (SEL-27). */
    public const string WITH_TURN = 'staffing_selection_entries.prior_choice_at is null and not staffing_selection_entries.loaded_by_head';

    protected $table = 'staffing_selection_entries';

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'source' => SelectionEntrySource::class,
            'status' => SelectionEntryStatus::class,
            'csv_line' => 'integer',
            'base_hours' => 'integer',
            'auto_eval' => 'boolean',
            'prior_compliance' => 'boolean',
            'partials_1' => 'boolean',
            'partials_2' => 'boolean',
            'seniority_years' => 'decimal:2',
            'hired_on' => 'immutable_date',
            'plaza_tier' => 'integer',
            'failed_criteria' => 'integer',
            'tier' => 'integer',
            'position' => 'integer',
            'slot_index' => 'integer',
            'slot_starts_at' => 'immutable_datetime',
            'slot_ends_at' => 'immutable_datetime',
            'extra_slot_starts_at' => 'immutable_datetime',
            'extra_slot_ends_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'closed_hours' => 'integer',
            'out_of_band_acknowledged_at' => 'immutable_datetime',
            'notified_soon_at' => 'immutable_datetime',
            'notified_start_at' => 'immutable_datetime',
            'notified_extra_at' => 'immutable_datetime',
            'prior_choice_at' => 'immutable_datetime',
            'prior_choice_confirm_required_at' => 'immutable_datetime',
            'loaded_by_head' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * SEL-16: el docente ya trae sus grupos de la relación de materias (`prior_choice_at`): su renglón está `done`, sin
     * lugar ni turno.
     */
    public function isPriorChoice(): bool
    {
        return $this->prior_choice_at !== null;
    }

    /**
     * Si el renglón tiene lugar y turno en la cola: no trae elección previa (SEL-16) ni lo carga el jefe (SEL-27). El que
     * no tiene turno no recibe avisos de turno ni de cancelación, no elige y no cuenta en el avance de los turnos.
     */
    public function hasTurn(): bool
    {
        return ! $this->isPriorChoice() && ! $this->isLoadedByHead();
    }

    /**
     * SEL-27: lo carga el jefe. Si además trae elección previa, gana la elección previa (SEL-16): ya trae sus grupos y
     * confirma sus horas, así que se trata como elección previa en todos lados.
     */
    public function isLoadedByHead(): bool
    {
        return (bool) $this->loaded_by_head && ! $this->isPriorChoice();
    }

    /**
     * Los renglones con lugar y turno (hasTurn()).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withTurn(Builder $query): void
    {
        $query->whereRaw(self::WITH_TURN);
    }

    /** SEL-06 (confirmado el 7 de diciembre de 2026): viene en el CSV y falla al menos un criterio, así que elige al final de todo. */
    public function failsCriteria(): bool
    {
        return $this->source === SelectionEntrySource::Csv && (int) $this->failed_criteria > 0;
    }

    /**
     * @return BelongsTo<Selection, $this>
     */
    public function selection(): BelongsTo
    {
        return $this->belongsTo(Selection::class);
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }
}
