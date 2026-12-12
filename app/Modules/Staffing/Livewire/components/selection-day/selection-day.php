<?php

use App\Modules\Core\Actions\SendTemporaryCredentials;
use App\Modules\Core\Models\MailLog;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\TemporaryCredentials;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Queries\MailConnectionQuery;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Faculty\Actions\SendTeacherCredentials;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Actions\Selection\ExtendSelectionTurn;
use App\Modules\Staffing\Actions\Selection\MarkSelectionEntryLoadedByHead;
use App\Modules\Staffing\Actions\Selection\MoveSelectionTurn;
use App\Modules\Staffing\Actions\Selection\SwapSelectionTurns;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use App\Modules\Staffing\Queries\SelectionDayQuery;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * SEL-30 «Turnos del día» (decisión delegada por el usuario el 8 de diciembre de 2026; por confirmar): la pestaña de
 * Administración › Orden de selección donde el admin opera un día de la selección. Una línea de tiempo de los turnos del
 * día (SelectionDayQuery; pueden encimarse, decisión del usuario del 8 de diciembre de 2026) que se refresca cada 10 s,
 * y por docente: «Dar más tiempo» (ExtendSelectionTurn, SEL-28), «Cambiar turno» con el atajo «Al final de hoy»
 * (MoveSelectionTurn, SEL-25), «Intercambiar con…» (SwapSelectionTurns, SEL-29), «Lo carga el jefe»
 * (MarkSelectionEntryLoadedByHead, SEL-33: le quita el turno, con confirmación) y «Enviar credenciales»
 * (SendTeacherCredentials, CF-11), que siempre pide confirmar con el correo de destino a la vista; y para todo el día,
 * «Enviar credenciales a los de este día» (los que tienen usuario, nunca han entrado y nunca las recibieron;
 * SelectionDayQuery decide quiénes). Lo que no aplica dice por qué, con el motivo de las Actions. Terminada o en ronda
 * extra, solo se mandan credenciales; en borrador es la vista previa de los turnos propuestos, también solo con
 * credenciales (las Actions de turno rechazan un borrador).
 *
 * Es su propio punto de entrada: cada acción y cada render pregunta a SelectionPolicy (`manage`) por la selección de
 * `selectionId` (bloqueado), y todo id que llega del navegador (renglón o docente) se busca dentro de esa selección. La
 * contraseña temporal nunca pasa por aquí: la Action solo devuelve el correo.
 */
new class extends Component
{
    use Toast;

    #[Locked]
    public string $selectionId = '';

    /** Y-m-d; vacío o sin turnos, el que elige SelectionDayQuery. */
    public string $day = '';

    /** El renglón del cajón o del modal abierto: más tiempo, cambiar, intercambiar o «Lo carga el jefe». */
    #[Locked]
    public string $entryId = '';

    public bool $showExtend = false;

    public string $minutes = '';

    public bool $showMove = false;

    public string $moveOn = '';

    public string $moveAt = '';

    public bool $showSwap = false;

    public string $swapWith = '';

    public bool $showLoadedByHead = false;

    /** El docente del modal de credenciales. */
    #[Locked]
    public string $teacherId = '';

    public bool $showCredentials = false;

    public bool $showDayCredentials = false;

    /** @var array{total: int, sent: int, failed: list<array{name: string, reason: string}>}|null */
    #[Locked]
    public ?array $dayResult = null;

    public function mount(string $selectionId): void
    {
        $this->selectionId = $selectionId;
        $this->managed();
    }

    public function openExtend(string $entryId): void
    {
        $this->open($this->queueEntry($entryId));
        $this->minutes = '';
        $this->showExtend = true;
    }

    /**
     * SEL-28: con `$add` (los botones +5, +10, +20) o los minutos escritos.
     */
    public function extend(?int $add = null): void
    {
        $entry = $this->queueEntry($this->entryId);
        $this->resetErrorBag('minutes');
        $minutes = $add ?? filter_var($this->minutes, FILTER_VALIDATE_INT, ['options' => ['default' => null]]);

        if ($minutes === null) {
            $this->addError('minutes', 'Escribe cuántos minutos más.');

            return;
        }

        try {
            $entry = app(ExtendSelectionTurn::class)->handle($entry, $minutes, $this->actor());
        } catch (ValidationException $e) {
            $this->addError('minutes', collect($e->errors())->flatten()->first());

            return;
        }

        $this->showExtend = false;
        $this->success('Turno alargado', e("{$entry->teacher?->name}: su turno ahora termina a las {$this->clock($entry->slot_ends_at)}. Los demás turnos se quedan a su hora."));
    }

    public function openMove(string $entryId): void
    {
        $entry = $this->queueEntry($entryId);
        $this->open($entry);
        $this->moveOn = (string) $entry->slot_starts_at?->setTimezone(config('app.timezone'))->format('Y-m-d');
        $this->moveAt = $this->clock($entry->slot_starts_at);
        $this->showMove = true;
    }

    /**
     * «Al final de hoy»: el inicio nuevo es el fin del último turno del día que se ve.
     */
    public function endOfDay(): void
    {
        $freeAt = app(SelectionDayQuery::class)->for($this->managed(), $this->day, CarbonImmutable::now())['free_at'];

        if ($freeAt !== null) {
            $this->moveOn = $freeAt->format('Y-m-d');
            $this->moveAt = $freeAt->format('H:i');
        }
    }

    /**
     * SEL-25, como el «Cambiar turno» del monitor: un rechazo sale como error del campo.
     */
    public function moveTurn(): void
    {
        $entry = $this->queueEntry($this->entryId);
        $this->resetErrorBag('moveOn');
        $startsAt = $this->moveStart();

        if ($startsAt === null) {
            $this->addError('moveOn', 'Escribe la fecha y la hora de inicio.');

            return;
        }

        try {
            app(MoveSelectionTurn::class)->handle($entry, $startsAt, $this->actor());
        } catch (ValidationException $e) {
            $this->addError('moveOn', collect($e->errors())->flatten()->first());

            return;
        }

        $this->showMove = false;
        $this->success('Turno cambiado', e("{$entry->teacher?->name}: ahora elige el ".$startsAt->locale('es')->isoFormat('dddd D [de] MMMM [a las] H:mm').'.'));
    }

    public function openSwap(string $entryId): void
    {
        $this->open($this->queueEntry($entryId));
        $this->swapWith = '';
        $this->showSwap = true;
    }

    /**
     * SEL-29: el otro renglón también se busca en esta selección.
     */
    public function swap(): void
    {
        $entry = $this->queueEntry($this->entryId);
        $this->resetErrorBag('swapWith');

        if ($this->swapWith === '') {
            $this->addError('swapWith', 'Elige con quién intercambiar el turno.');

            return;
        }

        $other = $this->queueEntry($this->swapWith);

        try {
            app(SwapSelectionTurns::class)->handle($entry, $other, $this->actor());
        } catch (ValidationException $e) {
            $this->addError('swapWith', collect($e->errors())->flatten()->first());

            return;
        }

        $this->showSwap = false;
        $this->success('Turnos intercambiados', e("{$entry->teacher?->name} y {$other->teacher?->name} ya tienen su turno nuevo."));
    }

    /**
     * Abre la confirmación de «Lo carga el jefe» (SEL-33).
     */
    public function askLoadedByHead(string $entryId): void
    {
        $this->open($this->queueEntry($entryId));
        $this->showLoadedByHead = true;
    }

    /**
     * SEL-33: el docente del modal pierde su turno y sale de la pestaña; un rechazo sale en el modal.
     */
    public function markLoadedByHead(): void
    {
        $entry = $this->queueEntry($this->entryId);
        $this->resetErrorBag('loadedByHead');

        try {
            app(MarkSelectionEntryLoadedByHead::class)->handle($entry, $this->actor());
        } catch (ValidationException $e) {
            $this->addError('loadedByHead', collect($e->errors())->flatten()->first());

            return;
        }

        $this->showLoadedByHead = false;
        $this->success('Turno quitado', e("{$entry->teacher?->name} ya no elige: su carga la captura la jefatura."));
    }

    /**
     * Abre la confirmación de «Enviar credenciales» (CF-11): siempre, para que el admin vea a qué correo van.
     */
    public function askCredentials(string $teacherId): void
    {
        $this->teacherId = (string) $this->queueTeacher($teacherId)->getKey();
        $this->resetErrorBag('credentials');
        $this->showCredentials = MailDispatches::enabled(TemporaryCredentials::DISPATCH);
    }

    /**
     * Manda las credenciales del docente del modal. Solo a uno de la pestaña (un renglón con turno): queueTeacher no
     * encuentra a otro.
     */
    public function sendCredentials(): void
    {
        $teacher = $this->queueTeacher($this->teacherId);
        $this->resetErrorBag('credentials');

        try {
            $sent = app(SendTeacherCredentials::class)->byAdmin($teacher, $this->actor());
        } catch (Throwable $e) {
            $this->addError('credentials', $this->failure($e).' No cambió nada.');

            return;
        }

        $this->showCredentials = false;
        $this->success('Credenciales en camino', e("{$teacher->name}: el correo a {$sent['email']} quedó en la cola y suele salir en unos segundos."));
    }

    public function askDayCredentials(): void
    {
        $this->managed();
        $this->dayResult = null;
        $this->showDayCredentials = MailDispatches::enabled(TemporaryCredentials::DISPATCH);
    }

    /**
     * Las credenciales a cada docente del día que SelectionDayQuery dice (`credentials.to_send`: con usuario, nunca ha
     * entrado y nunca se le mandaron), una por una: lo que una no pudo no detiene a las demás, y cada una queda o no
     * queda entera (CF-11).
     */
    public function sendDayCredentials(): void
    {
        $selection = $this->managed();

        if (! MailDispatches::enabled(TemporaryCredentials::DISPATCH)) {
            $this->showDayCredentials = false;

            return;
        }

        $pending = app(SelectionDayQuery::class)->for($selection, $this->day, CarbonImmutable::now())['credentials']['to_send'];
        $teachers = Teacher::query()->whereIn('id', $selection->entries()->select('teacher_id'))->whereIn('id', array_column(array_column($pending, 'entry'), 'teacher_id'))->get()->keyBy('id');
        $failed = [];

        foreach ($pending as $row) {
            try {
                app(SendTeacherCredentials::class)->byAdmin($teachers->get($row['entry']->teacher_id) ?? throw ValidationException::withMessages(['access' => 'El docente ya no está.']), $this->actor());
            } catch (Throwable $e) {
                $failed[] = ['name' => $row['name'], 'reason' => $this->failure($e)];
            }
        }

        $this->dayResult = ['total' => count($pending), 'sent' => count($pending) - count($failed), 'failed' => $failed];
    }

    public function with(): array
    {
        $selection = $this->managed();
        $data = app(SelectionDayQuery::class)->for($selection, $this->day, CarbonImmutable::now());
        $this->day = $data['day'];
        $rows = collect($data['rows']);
        $current = $rows->first(fn (array $row): bool => (string) $row['entry']->getKey() === $this->entryId);
        $today = CarbonImmutable::now()->setTimezone(config('app.timezone'))->format('Y-m-d');
        $moveStart = $this->showMove && $current !== null ? $this->moveStart() : null;

        return [
            'selection' => $selection,
            'canSeeLog' => Gate::allows('viewAny', MailLog::class),
            'draft' => $selection->status === SelectionStatus::Draft,
            'scheduled' => $data['days'] !== [],
            'turns' => $data['turns'],
            'today' => $today,
            // El día elegido sale aunque ya no tenga turnos (se movió su último turno).
            'dayOptions' => collect([...$data['days'], $data['day']])->unique()->sort()->map(fn (string $day): array => [
                'id' => $day,
                'name' => ucfirst(CarbonImmutable::parse($day)->locale('es')->isoFormat('dddd D [de] MMMM')).($day === $today ? ' (hoy)' : ''),
            ])->values()->all(),
            // Terminada o en ronda extra (o en borrador): de solo lectura, salvo las credenciales.
            'readOnly' => MoveSelectionTurn::selectionRefusal($selection),
            'current' => $current,
            'swapOptions' => $this->showSwap ? $rows->filter(fn (array $row): bool => $row['refusals']['swap'] === null && (string) $row['entry']->getKey() !== $this->entryId)->values()->all() : [],
            // La misma lectura que la línea de tiempo: se encima con quien todavía puede elegir. Se avisa, no se rechaza (SEL-25).
            // SEL-25: un turno movido antes del inicio de la selección la hace empezar a esa hora.
            'moveBeforeStart' => MoveSelectionTurn::startsSelectionEarlier($selection, $moveStart),
            'moveOverlaps' => $moveStart === null ? [] : SelectionDayQuery::overlapsWith($data['rows'], $moveStart, $moveStart->addMinutes((int) $selection->slot_minutes), [$this->entryId]),
            'credentialsRow' => $rows->first(fn (array $row): bool => $row['entry']->teacher_id === $this->teacherId),
            'dayCredentials' => $data['credentials'],
            // CE-03: el cajón no promete el correo del cambio de turno si su envío está apagado.
            'turnChangeMail' => MailDispatches::enabled(SelectionTurnPublished::CHANGED),
            // CF-11: lo que impide hoy mandar credenciales a cualquiera, en el orden de SendTemporaryCredentials.
            // D2: «Enviar credenciales» solo manda el correo de `core.temporary_credentials`; apagado, sus botones salen deshabilitados.
            'credentialsOff' => ! MailDispatches::enabled(TemporaryCredentials::DISPATCH),
            'mailBlocker' => MailConnectionQuery::keepsMailInClear() ? SendTemporaryCredentials::MAIL_NOT_REAL : app(MailConnectionQuery::class)->sendingBlocker(),
        ];
    }

    private function moveStart(): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m-d H:i', "{$this->moveOn} {$this->moveAt}", config('app.timezone')) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Lo que se le dice al admin cuando no salieron unas credenciales; lo inesperado además se reporta.
     */
    private function failure(Throwable $e): string
    {
        if ($e instanceof ValidationException) {
            return (string) collect($e->errors())->flatten()->first();
        }

        if ($e instanceof AuthorizationException) {
            return 'No puedes mandarle credenciales.';
        }

        report($e);

        return 'El correo no se pudo poner en la cola.';
    }

    private function open(SelectionEntry $entry): void
    {
        $this->entryId = (string) $entry->getKey();
        $this->resetErrorBag();
        $this->showExtend = $this->showMove = $this->showSwap = $this->showLoadedByHead = false;
    }

    private function clock(?CarbonInterface $at): string
    {
        return (string) $at?->setTimezone(config('app.timezone'))->format('H:i');
    }

    private function managed(): Selection
    {
        $selection = KeyLookup::findOrFail(Selection::query(), $this->selectionId);
        Gate::authorize('manage', $selection);

        return $selection;
    }

    /**
     * Un renglón de la cola de la selección que se maneja (el id viene del navegador).
     */
    private function queueEntry(string $entryId): SelectionEntry
    {
        return KeyLookup::findOrFail(SelectionEntry::query()->with('teacher:id,name')->where('selection_id', $this->managed()->getKey()), $entryId);
    }

    /**
     * Un docente de la pestaña: con renglón con turno en la selección que se maneja (el id viene del navegador). Quien no
     * tiene turno (elección previa, SEL-16, o lo carga el jefe, SEL-27) no sale en la pestaña y no se encuentra.
     */
    private function queueTeacher(string $teacherId): Teacher
    {
        $entries = $this->managed()->entries()->withTurn()->whereNotNull('slot_starts_at')->select('teacher_id');

        return KeyLookup::findOrFail(Teacher::query()->whereIn('id', $entries), $teacherId);
    }

    private function actor(): User
    {
        return Auth::user();
    }
};
