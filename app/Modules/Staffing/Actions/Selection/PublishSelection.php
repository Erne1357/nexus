<?php

namespace App\Modules\Staffing\Actions\Selection;

use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Actions\Transitions\OpenLoadForSelection;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Actions\GrantHourAllowance;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Validation\ScheduleValidator;
use App\Modules\Staffing\Enums\SelectionEntrySource;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Jobs\InviteSelectionTeachersJob;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Notifications\PriorChoiceHoursPending;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use App\Modules\Staffing\Queries\PriorChoiceHoursQuery;
use App\Modules\Staffing\Rules\SelectionMail;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * SEL-11. Publica la selección: exige borrador, renglones del CSV (salvo con el orden fijo del departamento, SEL-22), un
 * docente en cada renglón, hora de inicio futura y que cada materia de
 * los grupos de las cargas incluidas tenga revisado su tipo de espacio (`subjects.required_space` no nulo; confirmar un
 * aula guarda `aula`). En una transacción abre cada carga incluida a la asignación sin HC-14
 * (OpenLoadForSelection), deja la selección publicada y, ya confirmada, avisa a cada docente con cuenta su hora.
 *
 * Toma primero el candado de la selección (pg_advisory_xact_lock sobre `staffing_selection:{id}`), el mismo que usan
 * los turnos de los docentes y el reloj, antes de cualquier bloqueo de fila. Ya con el candado recalcula la cola
 * (RecomputeSelectionOrder): así entra al final quien se adscribió al departamento después del último CSV (SEL-10).
 * Ya confirmada, encola las invitaciones de acceso de la cola (InviteSelectionTeachersJob, SEL-13), salvo con
 * «Correos automáticos del orden de selección» apagado (SEL-24).
 *
 * SEL-16: los renglones de elección previa (`prior_choice_at`, ya `done`) quedan cerrados al publicar, con `closed_at` y las horas de
 * sus grupos en las cargas incluidas (`closed_hours`); se autoriza el total de HC-08 en el periodo con la
 * justificación «Elección previa», igual que SEL-12 al terminar la carga. No reciben aviso de
 * turno (no tienen) pero sí la invitación de acceso. SEL-27: quien carga el jefe tampoco tiene turno ni aviso, y no
 * recibe la invitación (InviteSelectionTeachers). Si nadie de la cola tiene turno (SelectionEntry::hasTurn), la
 * selección se publica ya terminada (`finished_at`), sin pedir hora de inicio.
 */
final class PublishSelection
{
    public function __construct(
        private readonly OpenLoadForSelection $openLoad,
        private readonly RecomputeSelectionOrder $recompute,
        private readonly GrantHourAllowance $grantHours,
        private readonly ScheduleValidator $validator,
        private readonly PriorChoiceHoursQuery $priorHours,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Selection $selection, User $actor): Selection
    {
        /** @var Collection<int, array{entry: SelectionEntry, hours: int, base: int}> $pendingConfirmation SEL-16: elección previa arriba de su banda, a quien se avisa */
        $pendingConfirmation = collect();

        $published = DB::transaction(function () use ($selection, $actor, &$pendingConfirmation): Selection {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["staffing_selection:{$selection->getKey()}"]);

            $selection->setRawAttributes(Selection::query()->lockForUpdate()->findOrFail($selection->getKey())->getAttributes(), sync: true);

            if ($selection->status !== SelectionStatus::Draft) {
                throw ValidationException::withMessages(['status' => "La selección está {$selection->status->label()}: solo se publica un borrador."]);
            }

            // La hora de la publicación, tomada antes de escribir nada: lo que se autoriza al publicar (SEL-16) queda en
            // `published_at` o después, aunque el reloj avance y las fechas se guarden al segundo. ResetSelectionToDraft
            // reconoce así lo que esta publicación autorizó.
            $now = now();

            // La cola se congela con lo de este momento (SEL-10): un docente adscrito después del último CSV o de la
            // última programación entra al final. Si algo de abajo rechaza publicar, la transacción lo deshace.
            $this->recompute->handle($selection);

            // SEL-16 y SEL-27: si nadie de la cola tiene turno no hay turnos que correr: no se pide hora de inicio y la
            // selección termina de una vez, con sus renglones cerrados.
            $withoutTurns = ! $selection->entries()->withTurn()->exists();

            $this->guard($selection, requireStart: ! $withoutTurns);

            $loads = $selection->loads()->get();

            foreach ($loads as $load) {
                $this->openLoad->handle($load, $actor);
            }

            $pendingConfirmation = $this->closePriorChoices($selection, $actor, $now);

            $selection->update($withoutTurns
                ? ['status' => SelectionStatus::Finished, 'published_at' => $now, 'finished_at' => $now]
                : ['status' => SelectionStatus::Published, 'published_at' => $now]);

            activity()
                ->performedOn($selection)
                ->causedBy($actor)
                ->event('selection_published')
                ->withProperties(['loads' => $loads->pluck('id')->all(), 'entries' => $selection->entries()->count()])
                ->log($withoutTurns
                    ? 'Publicó la selección, sin turnos porque todos tienen elección previa (SEL-16): terminó y abrió '.$loads->count().' cargas a la asignación'
                    : 'Publicó la selección y abrió '.$loads->count().' cargas a la asignación');

            return $selection;
        });

        // SEL-13: los docentes de la cola sin acceso reciben su invitación, en la cola y ya confirmada la publicación.
        // SEL-24: con el correo automático apagado no sale; el admin invita a cada uno desde el monitor.
        if (SelectionMail::automatic()) {
            InviteSelectionTeachersJob::dispatch((string) $published->getKey(), (string) $actor->getKey());
        }

        $department = (string) $published->department()->value('name');

        // SEL-16 (1.45): un aviso único a quien debe confirmar sus horas de más (llamada del coordinador, supuesto por confirmar).
        foreach ($pendingConfirmation as ['entry' => $entry, 'hours' => $hours, 'base' => $base]) {
            if ($entry->teacher?->user === null) {
                continue;
            }

            try {
                $entry->teacher->user->notify((new PriorChoiceHoursPending($published->term_id, $published->modality_id, $department, $hours, $base))->ofSelection((string) $published->getKey()));
            } catch (Throwable $e) {
                report($e);
            }
        }

        foreach ($published->entries()->withTurn()->with('teacher.user')->get() as $entry) {
            if ($entry->slot_starts_at === null || $entry->slot_ends_at === null || $entry->teacher?->user === null) {
                continue;
            }

            try {
                $entry->teacher->user->notify((new SelectionTurnPublished($published->term_id, $published->modality_id, $department, $entry->slot_starts_at, $entry->slot_ends_at))->ofSelection((string) $published->getKey()));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $published;
    }

    /**
     * SEL-16: cierra los renglones de elección previa con las horas de sus grupos y justifica en HC-08 las que queden
     * (SEL-12), salvo a quien quedó arriba de la banda de sus horas frente a grupo sin confirmar: ese queda cerrado pero
     * con el aviso de HC-08 y el oficio pendiente hasta que confirme con la casilla (ConfirmPriorChoiceHours, ampliación de SEL-16 del 25 de noviembre de 2026).
     *
     * @return Collection<int, array{entry: SelectionEntry, hours: int, base: int}> los renglones que deben confirmar
     */
    private function closePriorChoices(Selection $selection, User $actor, CarbonInterface $now): Collection
    {
        $entries = $selection->entries()->with('teacher.user')->whereNotNull('prior_choice_at')->get();

        if ($entries->isEmpty()) {
            return collect();
        }

        $term = Term::query()->findOrFail($selection->term_id);
        $measured = $this->priorHours->forSelection($selection, $entries, $term);
        $pending = collect();

        foreach ($entries as $entry) {
            $taken = $measured[$entry->getKey()]['hours'] ?? 0;
            $base = $measured[$entry->getKey()]['base'] ?? $entry->base_hours;

            $over = ($measured[$entry->getKey()]['band'] ?? null) === 'over';
            // La foto al publicar: quien queda arriba de la banda debe confirmar, pase lo que pase después con sus grupos.
            $entry->update(['closed_at' => $now, 'closed_hours' => $taken, 'prior_choice_confirm_required_at' => $over ? $now : null]);

            if ($over) {
                $pending->push(['entry' => $entry, 'hours' => $taken, 'base' => $base]);

                continue;
            }

            // Igual que SEL-12 al terminar: se autoriza todo lo que HC-08 le cuenta en el periodo.
            $this->validator->forget();
            $count = $this->validator->teacherTermHours($entry->teacher, $term);
            $total = $count === null ? 0 : $count['assigned_hours'] + $count['external_hours'];

            if ($total > 0) {
                $this->grantHours->handle($entry->teacher, $term, $total, "Elección previa: {$total} h de HC-08 (asignadas y externas) con base de {$base} h (SEL-16, como SEL-12).", $actor);
                $this->validator->forget();
            }
        }

        return $pending;
    }

    /**
     * @throws ValidationException
     */
    private function guard(Selection $selection, bool $requireStart = true): void
    {
        if ($selection->status !== SelectionStatus::Draft) {
            throw ValidationException::withMessages(['status' => "La selección está {$selection->status->label()}: solo se publica un borrador."]);
        }

        $reasons = [];

        if ($requireStart && ($selection->starts_at === null || ! $selection->starts_at->isFuture())) {
            $reasons[] = $selection->hasFixedOrder()
                ? 'El primer turno del orden fijo ya pasó: vuelve a cargar el orden del departamento con fechas nuevas (SEL-22).'
                : 'La fecha de inicio debe estar en el futuro.';
        }

        // SEL-22: con el orden fijo del departamento la cola no sale del CSV.
        if (! $selection->hasFixedOrder() && ! $selection->entries()->where('source', SelectionEntrySource::Csv)->exists()) {
            $reasons[] = 'La cola no tiene renglones del CSV: importa el CSV de criterios.';
        }

        $unresolved = $selection->entries()->whereNull('teacher_id')->count();

        // SEL-27 con el orden fijo (SEL-22): quien tiene turno en el orden no puede tener en su ficha «Lo carga el jefe».
        if ($selection->hasFixedOrder()) {
            $listed = $selection->entries()->with('teacher:id,name')->withTurn()->whereNotNull('slot_starts_at')
                ->whereHas('teacher', fn (Builder $teacher) => $teacher->where('loaded_by_head', true))->orderBy('position')->get();

            foreach ($listed as $entry) {
                $reasons[] = "{$entry->teacher?->name} tiene turno en el orden fijo del departamento (SEL-22) y su ficha dice que lo carga el jefe (SEL-27): vuelve a cargar el orden sin él o cambia su ficha a «Elige en su turno» o «Según su plaza».";
            }
        }

        if ($unresolved > 0) {
            $reasons[] = "Hay {$unresolved} nombres sin empatar con un docente: resuélvelos o descártalos.";
        }

        $loads = $selection->loads()->with('department')->get();

        if ($loads->isEmpty()) {
            $reasons[] = 'La selección no tiene cargas incluidas.';
        }

        foreach ($loads as $load) {
            if (! $load->status->opensForSelection() && $load->status !== LoadStatus::Staffing) {
                $reasons[] = "La carga de {$load->department->code} {$load->status->predicate()}: ya no puede abrirse a la selección.";
            }
        }

        $unreviewed = $loads->isEmpty() ? [] : $this->unreviewedSubjects($loads);

        if ($unreviewed !== []) {
            $reasons[] = 'Falta revisar el tipo de espacio de: '.implode(', ', $unreviewed).'.';
        }

        if ($reasons !== []) {
            throw ValidationException::withMessages(['status' => $reasons]);
        }
    }

    /**
     * @param  Collection<int, AcademicLoad>  $loads
     * @return list<string> códigos de las materias de los grupos de las cargas (los que imparte su departamento, GD-01)
     *                      con el tipo de espacio sin revisar
     */
    private function unreviewedSubjects($loads): array
    {
        $loads->load('department');

        $subjects = Subject::query()
            ->whereNull('required_space')
            ->whereIn('id', Group::query()
                ->where('status', '!=', GroupStatus::Cancelled->value)
                ->where(fn ($query) => $loads->each(fn (AcademicLoad $load) => $query->orWhere(fn ($pair) => $pair
                    ->where('term_id', $load->term_id)
                    ->where('modality_id', $load->modality_id)
                    ->whereRaw(Group::TEACHING_DEPARTMENT.' = ?', [$load->department_id])))
                )
                ->select('subject_id'))
            ->orderBy('code')
            ->pluck('code');

        return $subjects->all();
    }
}
