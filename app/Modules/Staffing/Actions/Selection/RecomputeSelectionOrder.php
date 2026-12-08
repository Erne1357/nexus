<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Enums\SelectionEntrySource;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\PriorChoice;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Queries\AdministrativePostsQuery;
use App\Modules\Staffing\Rules\SelectionOrder;
use App\Modules\Staffing\Rules\SelectionSlots;
use App\Modules\Staffing\Rules\TeacherNameMatcher;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Recalcula `position` y `slot_index` de la cola de una selección (SEL-07, SEL-10; los docentes con puesto administrativo, primero) y, si ya tiene fecha de inicio, la
 * hora de cada turno (SEL-08) y el fin de la primera ronda. SEL-16: quien tiene elección previa en el periodo y la
 * modalidad de la selección queda `done` con `prior_choice_at`, sin lugar ni turno, y no entra al orden ni a los turnos
 * (conserva su renglón del CSV, con sus criterios, si lo trae). SEL-27: en cada recálculo del borrador fija en cada
 * renglón si al docente lo carga el jefe (Teacher::loadedByHead, con sus plazas vigentes al inicio del periodo, en una
 * consulta para toda la cola); ese renglón sigue en la cola, esperando, sin lugar ni turno, y no gasta un turno. Publicada
 * la selección, la marca ya no cambia. Lo llaman las Actions que cambian la cola o la ventana, dentro de su transacción;
 * no deja bitácora propia.
 *
 * SEL-22: con el orden fijo del departamento (`order_mode = fixed`) no se agrega a nadie a la fila ni se reordena: cada
 * renglón conserva el lugar y el turno con que lo cargó SetFixedSelectionOrder. Solo entran, sin turno, los docentes del
 * departamento con elección previa (SEL-16) y, en borrador, los del departamento que no vienen en el orden y carga el
 * jefe (SEL-27); en borrador, el que ya no tiene ninguna de las dos marcas se borra, porque no tiene turno en el orden.
 * El orden manda sobre «Según su plaza»: quien viene en él conserva su turno aunque sus plazas sean de honorarios. Un
 * docente con turno en el orden fijo no recibe elección previa ni puede tener en su ficha «Lo carga el jefe» (se
 * rechaza): primero se vuelve a cargar el orden sin él o se cambia su ficha.
 */
final class RecomputeSelectionOrder
{
    public function __construct(private readonly AdministrativePostsQuery $posts) {}

    /**
     * Los docentes que pueden estar en la cola: activos y adscritos al departamento de la selección.
     *
     * @return Builder<Teacher>
     */
    public static function pool(Selection $selection): Builder
    {
        return Teacher::query()
            ->where('is_active', true)
            ->whereHas('adscriptions', fn ($query) => $query->where('department_id', $selection->department_id));
    }

    /**
     * Agrega al final a cada docente del grupo sin renglón que no sea candidato de un renglón del CSV todavía sin
     * resolver (SEL-10): si el admin descarta los renglones dudosos, el docente entra como agregado.
     */
    private function appendMissing(Selection $selection): void
    {
        $present = $selection->entries()->whereNotNull('teacher_id')->pluck('teacher_id')->all();
        $pool = self::pool($selection)->get(['id', 'name', 'hired_on']);
        $contested = [];

        foreach ($selection->entries()->whereNull('teacher_id')->whereNotNull('csv_name')->pluck('csv_name') as $name) {
            array_push($contested, ...TeacherNameMatcher::match($name, $pool)['candidates']);
        }

        foreach ($pool->reject(fn (Teacher $teacher): bool => in_array($teacher->getKey(), [...$present, ...$contested], true)) as $teacher) {
            $selection->entries()->create([
                'teacher_id' => $teacher->getKey(),
                'source' => SelectionEntrySource::Appended,
                'hired_on' => $teacher->hired_on,
                'status' => SelectionEntryStatus::Waiting,
            ]);
        }
    }

    /**
     * Los docentes con elección previa que aplica a esta selección (SEL-16): la marca es del periodo y la modalidad y
     * sus departamentos (los de sus grupos) incluyen alguno de las cargas de la selección, también como carga de apoyo.
     * Un docente cuyos grupos previos son de un solo departamento conserva su turno en la selección de otro.
     *
     * @return list<string>
     */
    public function priorTeachers(Selection $selection): array
    {
        $departments = $selection->loads()->pluck('academic_loads.department_id')->all();

        return PriorChoice::query()
            ->where('term_id', $selection->term_id)
            ->where('modality_id', $selection->modality_id)
            ->get(['teacher_id', 'department_ids'])
            ->filter(fn (PriorChoice $mark): bool => array_intersect($mark->department_ids ?? [], $departments) !== [])
            ->pluck('teacher_id')
            ->values()
            ->all();
    }

    /**
     * SEL-27: los docentes que carga el jefe al inicio del periodo de la selección, como subconsulta.
     *
     * @return Builder<Teacher>
     */
    private function headLoadedTeachers(Selection $selection): Builder
    {
        return Teacher::query()->loadedByHead($selection->term()->firstOrFail(['id', 'starts_on'])->starts_on)->select('teachers.id');
    }

    public function handle(Selection $selection): void
    {
        if ($selection->hasFixedOrder()) {
            $this->handleFixed($selection);

            return;
        }

        $this->appendMissing($selection);

        $prior = $this->priorTeachers($selection);

        // Solo en borrador: una marca que ya no aplica (se quitó, RemovePriorChoice) devuelve al docente a la fila.
        if ($selection->status === SelectionStatus::Draft) {
            $selection->entries()->whereNotNull('prior_choice_at')->whereNotIn('teacher_id', $prior)->update([
                'prior_choice_at' => null,
                'status' => SelectionEntryStatus::Waiting,
            ]);
            $this->markHeadLoaded($selection);
        }

        $selection->entries()->whereIn('teacher_id', $prior)->whereNull('prior_choice_at')->update(['prior_choice_at' => now()]);
        $selection->entries()->whereIn('teacher_id', $prior)->update([
            'status' => SelectionEntryStatus::Done,
            'position' => 0,
            'slot_index' => 0,
            'slot_starts_at' => null,
            'slot_ends_at' => null,
        ]);
        $this->clearHeadLoadedTurns($selection);

        $entries = $selection->entries()->with('teacher:id,name,hired_on')
            ->withTurn()
            ->get();

        // SEL-07: los docentes con puesto administrativo vigente al inicio de la selección (o hoy, sin fecha) van primero.
        // La marca se fija en cada recálculo del borrador y después se lee guardada (monitor, vista previa y drawer).
        if ($selection->status === SelectionStatus::Draft) {
            $posts = $this->posts->forTeachers($entries->pluck('teacher_id')->filter()->values()->all(), $selection->starts_at ?? CarbonImmutable::now());

            foreach ($entries as $entry) {
                $post = $posts[$entry->teacher_id] ?? null;

                if ($entry->administrative_post !== $post) {
                    $entry->update(['administrative_post' => $post]);
                }
            }
        }

        $ranked = collect(SelectionOrder::rank($entries->map(fn ($entry): array => [
            'admin' => $entry->administrative_post !== null,
            'key' => (string) $entry->getKey(),
            'source' => $entry->source->value,
            'tier' => $entry->tier,
            'failed' => (int) $entry->failed_criteria,
            'seniority' => $entry->seniority_years === null ? null : (float) $entry->seniority_years,
            'hired_on' => ($entry->hired_on ?? $entry->teacher?->hired_on)?->toDateString(),
            'name' => (string) ($entry->teacher?->name ?? $entry->csv_name ?? ''),
        ])->all()))->keyBy('key');

        $slots = $selection->starts_at === null || $ranked->isEmpty()
            ? []
            : SelectionSlots::layout(
                CarbonImmutable::instance($selection->starts_at),
                substr((string) $selection->window_starts, 0, 5),
                substr((string) $selection->window_ends, 0, 5),
                array_map('intval', $selection->weekdays),
                (int) $selection->slot_minutes,
                $ranked->max('slot_index') + 1,
            );

        foreach ($entries as $entry) {
            $place = $ranked[(string) $entry->getKey()];
            $slot = $slots[$place['slot_index']] ?? null;
            $entry->update([
                'position' => $place['position'],
                'slot_index' => $place['slot_index'],
                'slot_starts_at' => $slot['starts_at'] ?? null,
                'slot_ends_at' => $slot['ends_at'] ?? null,
            ]);
        }

        $selection->update(['first_round_ends_at' => $slots === [] ? null : end($slots)['ends_at']]);
    }

    /**
     * SEL-22: el orden fijo no se recalcula. Agrega sin turno a los docentes del departamento con elección previa que
     * aplica (SEL-16), quita en borrador a los que ya no la tienen y deja el fin de la primera ronda en el último turno.
     */
    private function handleFixed(Selection $selection): void
    {
        $prior = $this->priorTeachers($selection);
        $withTurn = $selection->entries()->with('teacher:id,name')->whereIn('teacher_id', $prior)->whereNull('prior_choice_at')->whereNotNull('slot_starts_at')->get();

        if ($withTurn->isNotEmpty()) {
            throw ValidationException::withMessages(['teacher' => $withTurn->map(fn ($entry): string => "{$entry->teacher?->name} tiene turno en el orden fijo del departamento (SEL-22): para darle elección previa, primero vuelve a cargar el orden sin él.")->all()]);
        }

        $draft = $selection->status === SelectionStatus::Draft;

        if ($draft) {
            $selection->entries()->whereNotNull('prior_choice_at')->whereNotIn('teacher_id', $prior)->delete();
        }

        $present = $selection->entries()->whereNotNull('teacher_id')->pluck('teacher_id')->all();
        $appended = self::pool($selection)->whereKeyNot($present)
            ->where(fn (Builder $query) => $query->whereKey($prior)->when($draft, fn (Builder $query) => $query->orWhereIn('teachers.id', $this->headLoadedTeachers($selection))))
            ->get(['id', 'hired_on']);

        foreach ($appended as $teacher) {
            $selection->entries()->create([
                'teacher_id' => $teacher->getKey(),
                'source' => SelectionEntrySource::Appended,
                'hired_on' => $teacher->hired_on,
                'status' => SelectionEntryStatus::Waiting,
            ]);
        }

        if ($draft) {
            // SEL-27, como SEL-16: quien tiene turno en el orden fijo no puede tener en su ficha «Lo carga el jefe».
            $listed = $selection->entries()->with('teacher:id,name')->whereNull('prior_choice_at')->whereNotNull('slot_starts_at')
                ->whereHas('teacher', fn (Builder $teacher) => $teacher->where('loaded_by_head', true))->get();

            if ($listed->isNotEmpty()) {
                throw ValidationException::withMessages(['teacher' => $listed->map(fn ($entry): string => "{$entry->teacher?->name} tiene turno en el orden fijo del departamento (SEL-22) y su ficha dice que lo carga el jefe (SEL-27): vuelve a cargar el orden sin él o cambia su ficha a «Elige en su turno» o «Según su plaza».")->all()]);
            }

            $this->markHeadLoaded($selection);
            // El orden del departamento manda sobre «Según su plaza»: quien viene en él conserva su turno.
            $selection->entries()->where('loaded_by_head', true)->whereNotNull('slot_starts_at')->update(['loaded_by_head' => false]);

            // Sin turno en el orden, sin elección previa y sin que lo cargue el jefe ya no tiene lugar en la cola.
            $selection->entries()->whereNull('slot_starts_at')->where('loaded_by_head', false)->whereNotIn('teacher_id', $prior)->delete();
        }

        $selection->entries()->whereIn('teacher_id', $prior)->whereNull('prior_choice_at')->update(['prior_choice_at' => now()]);
        $selection->entries()->whereIn('teacher_id', $prior)->update([
            'status' => SelectionEntryStatus::Done,
            'position' => 0,
            'slot_index' => 0,
            'slot_starts_at' => null,
            'slot_ends_at' => null,
        ]);

        $this->refreshFirstRoundEnd($selection);
    }

    /**
     * SEL-27: fija en cada renglón con docente si lo carga el jefe, con dos escrituras para toda la cola.
     */
    private function markHeadLoaded(Selection $selection): void
    {
        $heads = $this->headLoadedTeachers($selection);

        $selection->entries()->where('loaded_by_head', false)->whereIn('teacher_id', $heads)->update(['loaded_by_head' => true]);
        $selection->entries()->where('loaded_by_head', true)->whereNotIn('teacher_id', $heads)->update(['loaded_by_head' => false]);
    }

    /**
     * SEL-27: quien carga el jefe sigue esperando en la cola, sin lugar ni turno.
     */
    private function clearHeadLoadedTurns(Selection $selection): void
    {
        $selection->entries()->where('loaded_by_head', true)->update([
            'position' => 0,
            'slot_index' => 0,
            'slot_starts_at' => null,
            'slot_ends_at' => null,
        ]);
    }

    /**
     * El primer turno de la cola (el inicio más temprano de los renglones con turno, SelectionEntry::hasTurn), o null si
     * nadie tiene turno: con él
     * el reloj arranca una selección publicada (AdvanceSelections) y, mientras está publicada, es su inicio (`starts_at`,
     * MoveSelectionTurn).
     */
    public static function firstTurnStart(Selection $selection): ?CarbonImmutable
    {
        $first = $selection->entries()->withTurn()->min('slot_starts_at');

        return $first === null ? null : CarbonImmutable::parse($first);
    }

    /**
     * El fin de la primera ronda: el del último turno de la cola (quien no tiene turno, SEL-16 y SEL-27, no cuenta). Lo
     * usan el orden fijo (SEL-22) y el cambio de un turno ya publicado (SEL-25, MoveSelectionTurn).
     */
    public function refreshFirstRoundEnd(Selection $selection): void
    {
        $last = $selection->entries()->withTurn()->whereNotNull('slot_ends_at')->orderByDesc('slot_ends_at')->first(['id', 'slot_ends_at']);

        $selection->update(['first_round_ends_at' => $last?->slot_ends_at]);
    }
}
