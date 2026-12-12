<?php

use App\Modules\Academic\Actions\SetSubjectRequiredSpace;
use App\Modules\Academic\Enums\RequiredSpace;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\CatalogValidation\Queries\ConfirmedRoomsQuery;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Links\EntityType;
use App\Modules\Core\Models\MailLog;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\AccessInvitation;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Facilities\Actions\UpdateRoom;
use App\Modules\Facilities\Enums\RoomType;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Actions\InviteTeacherAccess;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Actions\Selection\CancelSelection;
use App\Modules\Staffing\Actions\Selection\CreateSelection;
use App\Modules\Staffing\Actions\Selection\ImportSelectionCsv;
use App\Modules\Staffing\Actions\Selection\InviteSelectionTeachers;
use App\Modules\Staffing\Actions\Selection\MoveSelectionTurn;
use App\Modules\Staffing\Actions\Selection\PublishSelection;
use App\Modules\Staffing\Actions\Selection\RecomputeSelectionOrder;
use App\Modules\Staffing\Actions\Selection\ResolveSelectionEntry;
use App\Modules\Staffing\Actions\Selection\ReturnSelectionTurn;
use App\Modules\Staffing\Actions\Selection\ScheduleSelection;
use App\Modules\Staffing\Actions\Selection\SetSelectionLoads;
use App\Modules\Staffing\Enums\SelectionEntrySource;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Notifications\SelectionCancelled;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use App\Modules\Staffing\Queries\OpenSelectionsQuery;
use App\Modules\Staffing\Queries\SelectionGroupsQuery;
use App\Modules\Staffing\Queries\SelectionMonitorQuery;
use App\Modules\Staffing\Rules\SelectionSlots;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Mary\Traits\Toast;

/**
 * Orden de selección (tarea 1.33, diseño 6.8; maqueta admin elegida por el usuario): el admin prepara la selección de
 * un departamento en siete pasos (alcance, CSV, tipo de espacio de las materias, tipo de los salones, horario de
 * turnos, vista previa del orden y publicar) y, ya publicada, la sigue en un monitor que se refresca cada 10 s.
 *
 * Solo con `staffing.selection.manage` (admin), sobre el departamento y la modalidad de la selección: start() lo revisa
 * antes de crear el borrador y toda lectura de `selectionId` (que el navegador puede cambiar) también. Todo lo que
 * escribe pasa por una Action; el CSV se lee de la carga temporal y se borra enseguida, y también si no pasa la
 * validación, si se sube otro en su lugar o si sale del paso sin importarlo: nunca se guarda ni se registra (lleva datos
 * personales).
 */
new #[Title('Orden de selección')] class extends Component
{
    use Toast, WithFileUploads;

    public const int STEPS = 7;

    public string $termId = '';

    public string $modalityId = '';

    public string $departmentId = '';

    #[Url(as: 'seleccion', except: '')]
    public string $selectionId = '';

    public int $step = 1;

    /** 'preparar', 'monitor' o 'dia' (SEL-30, «Turnos del día»: el componente `staffing::components.selection-day`). */
    public string $tab = 'preparar';

    public $csvFile = null;

    /** 'todas', 'pendientes' o 'resueltas'. */
    public string $csvFilter = 'todas';

    /** @var array<string, string> renglón => docente elegido en su select */
    public array $picks = [];

    /** @var array<string, string> renglón => docente parecido que propuso la importación */
    public array $candidates = [];

    /** @var array<string, bool> renglones que el admin confirmó a mano */
    public array $confirmed = [];

    /** @var list<array{line: int, message: string}> */
    public array $csvErrors = [];

    public string $startsOn = '';

    public string $startsAt = '13:00';

    public string $windowStarts = '09:00';

    public string $windowEnds = '14:00';

    public ?int $slotMinutes = null;

    /** @var list<int> */
    public array $weekdays = [1, 2, 3, 4, 5];

    public bool $showPublish = false;

    public bool $showCancel = false;

    /** SEL-25: el renglón cuyo turno se cambia en el drawer, y la fecha y hora del inicio nuevo. */
    public string $moveEntryId = '';

    /** SEL-34: el drawer se abrió como «Devolver turno» (el renglón estaba en «Lo carga el jefe»). Manda sobre lo que el renglón sea al guardar. */
    public bool $moveReturning = false;

    public string $moveOn = '';

    public string $moveAt = '';

    public bool $showMove = false;

    public function mount(string $seleccion = ''): void
    {
        abort_unless(app(Actor::class)->allowsAny(StaffingPermission::SelectionManage), 403);

        $this->termId = (string) Term::query()->where('is_current', true)->value('id');
        $this->modalityId = (string) Modality::query()->where('is_active', true)->orderBy('name')->value('id');

        if ($seleccion !== '') {
            $this->selectionId = $seleccion;
        }

        $selection = $this->selection();

        if ($selection === null) {
            $this->selectionId = '';

            return;
        }

        $this->fillFrom($selection);
    }

    /**
     * Abre la selección del periodo, modalidad y departamento elegidos (la viva, si ya hay) o crea el borrador.
     */
    public function start(CreateSelection $create): void
    {
        $this->validate([
            'termId' => ['required', 'exists:terms,id'],
            'modalityId' => ['required', 'exists:modalities,id'],
            'departmentId' => ['required', 'exists:departments,id'],
        ], attributes: ['termId' => 'periodo', 'modalityId' => 'modalidad', 'departmentId' => 'departamento']);

        // Antes de crear nada: el permiso sobre el departamento y la modalidad elegidos, no solo el de la página.
        abort_unless(app(Actor::class)->allows(StaffingPermission::SelectionManage, Target::of(modality: $this->modalityId, unit: $this->departmentId)), 403);

        $existing = app(OpenSelectionsQuery::class)->existing($this->termId, $this->modalityId, $this->departmentId);

        $selection = $existing ?? $create->handle(KeyLookup::findOrFail(Term::query(), $this->termId), KeyLookup::findOrFail(Modality::query(), $this->modalityId), KeyLookup::findOrFail(Department::query(), $this->departmentId), $this->actor());

        $this->authorizeManage($selection);
        $this->selectionId = (string) $selection->getKey();
        $this->fillFrom($selection);
    }

    public function goTo(int $step): void
    {
        $selection = $this->selection();

        if ($selection === null) {
            return;
        }

        $target = max(1, min(self::STEPS, $step));

        for ($from = $this->step; $from < $target; $from++) {
            if ($this->blockers($selection, $from) !== []) {
                $target = $from;
                break;
            }
        }

        if ($target !== 2) {
            $this->discardCsv();
        }

        $this->step = $target;
    }

    public function next(): void
    {
        $selection = $this->managed();

        if ($this->blockers($selection, $this->step) !== []) {
            return;
        }

        $this->goTo($this->step + 1);
    }

    public function removeLoad(string $loadId): void
    {
        $selection = $this->managed();
        $keep = $selection->loads()->pluck('academic_loads.id')->reject(fn (string $id): bool => $id === $loadId)->values()->all();

        app(SetSelectionLoads::class)->handle($selection, $keep, $this->actor());
    }

    public function importCsv(): void
    {
        $selection = $this->managed();

        try {
            $this->validate(['csvFile' => ['required', 'file', 'max:2048', 'extensions:csv,txt']], attributes: ['csvFile' => 'archivo']);
        } catch (ValidationException $e) {
            $this->discardCsv();

            throw $e;
        }

        $contents = (string) file_get_contents($this->csvFile->getRealPath());
        $this->discardCsv();

        $result = app(ImportSelectionCsv::class)->handle($selection, $contents, $this->actor());

        $this->csvErrors = $result['errors'];
        $this->confirmed = [];
        $this->picks = [];
        $this->candidates = [];

        foreach ($result['unresolved'] as $row) {
            $this->candidates[$row['entry_id']] = $row['candidates'][0] ?? '';
            $this->picks[$row['entry_id']] = $row['candidates'][0] ?? '';
        }
    }

    /**
     * Otro archivo en lugar del que ya estaba: el anterior se borra de la carga temporal (lleva datos personales).
     */
    public function updatingCsvFile(): void
    {
        $this->discardCsv();
    }

    public function updatedPicks(mixed $value, string $entryId): void
    {
        if ($value !== '' && $value !== null) {
            $this->resolve($entryId, (string) $value);
        }
    }

    /**
     * Liga un renglón del CSV con un docente; con null lo descarta de la cola (SEL-06).
     */
    public function resolve(string $entryId, ?string $teacherId): void
    {
        $selection = $this->managed();
        $entry = KeyLookup::findOrFail(SelectionEntry::query()->where('selection_id', $selection->getKey()), $entryId);
        $teacher = $teacherId === null || $teacherId === '' ? null : KeyLookup::findOrFail(RecomputeSelectionOrder::pool($selection), $teacherId);

        app(ResolveSelectionEntry::class)->handle($entry, $teacher, $this->actor());

        unset($this->picks[$entryId], $this->candidates[$entryId]);

        if ($teacher !== null) {
            $this->confirmed[$entryId] = true;
        }
    }

    public function setSpace(string $subjectId, string $space): void
    {
        $selection = $this->managed();
        $subject = KeyLookup::findOrFail(Subject::query()->whereIn('id', app(SelectionGroupsQuery::class)->of($selection)->select('subject_id')), $subjectId);
        Gate::authorize('update', $subject);

        app(SetSubjectRequiredSpace::class)->handle($subject, RequiredSpace::from($space), $this->actor());
    }

    public function setRoomType(string $roomId, string $type): void
    {
        $selection = $this->managed();
        $room = KeyLookup::findOrFail($this->rooms($selection, app(ConfirmedRoomsQuery::class)->ids($selection->term_id, $selection->department_id, keepLastValidation: $selection->status->isLive()) ?? []), $roomId);
        Gate::authorize('update', $room);

        app(UpdateRoom::class)->handle($room, ['type' => RoomType::from($type)->value]);
    }

    public function toggleDay(int $day): void
    {
        $days = in_array($day, $this->weekdays, true) ? array_diff($this->weekdays, [$day]) : [...$this->weekdays, $day];
        sort($days);
        $this->weekdays = array_values($days);

        $this->schedule();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['startsOn', 'startsAt', 'windowStarts', 'windowEnds', 'slotMinutes'], true) && $this->selectionId !== '') {
            $this->schedule();
        }
    }

    /**
     * Guarda la ventana de turnos y recalcula las horas (SEL-08); la vista previa sale de lo guardado.
     */
    public function schedule(): void
    {
        $selection = $this->managed();

        if ($this->startsOn === '') {
            return;
        }

        try {
            $startsAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$this->startsOn} {$this->startsAt}", config('app.timezone'));
        } catch (Throwable) {
            $startsAt = false;
        }

        if ($startsAt === false) {
            $this->addError('startsOn', 'Escribe la fecha y la hora de inicio.');

            return;
        }

        app(ScheduleSelection::class)->handle($selection, $startsAt, $this->windowStarts, $this->windowEnds, $this->weekdays, $this->actor(), $this->slotMinutes);
    }

    public function publish(): void
    {
        $selection = $this->managed();

        try {
            app(PublishSelection::class)->handle($selection, $this->actor());
        } catch (ValidationException $e) {
            $this->addError('publish', implode(' ', array_merge(...array_values($e->errors()))));
            $this->showPublish = false;

            return;
        }

        $this->showPublish = false;
        $this->tab = 'monitor';
        $this->success('Orden publicado.', 'Los docentes ya ven su turno.');
    }

    public function cancel(): void
    {
        $selection = $this->managed();

        try {
            app(CancelSelection::class)->handle($selection, $this->actor());
        } catch (ValidationException $e) {
            $this->addError('publish', implode(' ', array_merge(...array_values($e->errors()))));
            $this->showCancel = false;

            return;
        }

        $this->showCancel = false;
        $this->selectionId = '';
        $this->step = 1;
        $this->tab = 'preparar';
        $this->info('Selección cancelada.');
    }

    /**
     * «Cambiar turno» del monitor (SEL-25): abre el drawer con el turno actual del renglón. También es «Devolver turno»
     * de quien carga el jefe (SEL-34), que no tiene turno: la fecha y la hora salen vacías.
     */
    public function openMove(string $entryId): void
    {
        $entry = $this->queueEntry($entryId);

        $this->moveEntryId = (string) $entry->getKey();
        $this->moveReturning = $entry->isLoadedByHead();
        $this->moveOn = (string) $entry->slot_starts_at?->format('Y-m-d');
        $this->moveAt = (string) $entry->slot_starts_at?->format('H:i');
        $this->resetErrorBag('moveOn');
        $this->showMove = true;
    }

    /**
     * Guarda el turno nuevo (MoveSelectionTurn) o, si el drawer se abrió para quien carga el jefe, se lo devuelve
     * (ReturnSelectionTurn, SEL-34). Hace lo que el drawer decía al abrirse: si el renglón cambió mientras tanto, la
     * Action lo rechaza. Un rechazo sale como error del campo.
     */
    public function moveTurn(MoveSelectionTurn $move, ReturnSelectionTurn $return): void
    {
        $entry = $this->queueEntry($this->moveEntryId);
        $this->resetErrorBag('moveOn');

        try {
            $startsAt = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$this->moveOn} {$this->moveAt}", config('app.timezone'));
        } catch (Throwable) {
            $startsAt = false;
        }

        if ($startsAt === false) {
            $this->addError('moveOn', 'Escribe la fecha y la hora de inicio.');

            return;
        }

        try {
            ($this->moveReturning ? $return : $move)->handle($entry, $startsAt, $this->actor());
        } catch (ValidationException $e) {
            $this->addError('moveOn', collect($e->errors())->flatten()->first());

            return;
        }

        $this->showMove = false;
        $this->success($this->moveReturning ? 'Turno devuelto.' : 'Turno cambiado.', e((string) $entry->teacher?->name));
    }

    public function with(): array
    {
        $selection = $this->selection();
        $data = [
            'selection' => $selection,
            'canSeeLog' => Gate::allows('viewAny', MailLog::class),
            'terms' => Term::query()->orderByDesc('starts_on')->get(['id', 'name', 'code']),
            'modalities' => Modality::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'departments' => Department::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
        ];

        if ($selection === null) {
            // SEL-30: a dónde volver, y si el paso 1 abre una que ya existe o crea el borrador (lo mismo que start()).
            return $data + ['blockers' => [], 'monitor' => null, 'draft' => false, 'cancellable' => false,
                'openSelections' => app(OpenSelectionsQuery::class)->for(app(Actor::class)),
                // Solo si quien entra la maneja: fuera de su alcance no se revela que existe (start() da el 403 de siempre).
                'opensExisting' => ($existing = app(OpenSelectionsQuery::class)->existing($this->termId, $this->modalityId, $this->departmentId)) !== null && Gate::allows('manage', $existing)];
        }

        $selection->load('term:id,name', 'modality:id,name', 'department:id,code,name');
        $draft = $selection->status === SelectionStatus::Draft;
        $data['selection'] = $selection;
        $data['draft'] = $draft;
        $data['blockers'] = $draft ? $this->blockers($selection, $this->step) : [];
        // Lo mismo que permite CancelSelection: borrador o publicada, antes de su primera hora.
        $data['cancellable'] = in_array($selection->status, [SelectionStatus::Draft, SelectionStatus::Published], true)
            && ($selection->starts_at === null || $selection->starts_at->isFuture());

        if ($draft) {
            $data += $this->stepData($selection);
        }

        $data['monitor'] = $selection->status !== SelectionStatus::Draft && $selection->status !== SelectionStatus::Cancelled
            ? app(SelectionMonitorQuery::class)->for($selection, CarbonImmutable::now())
            : null;
        // SEL-25: las filas del monitor que admiten «Cambiar turno», y la del drawer.
        $rows = collect($data['monitor']['rows'] ?? []);
        $data['movable'] = $rows->filter(fn (array $row): bool => MoveSelectionTurn::refusal($selection, $row['entry']) === null)->map(fn (array $row): string => (string) $row['entry']->getKey())->values()->all();
        $data['moving'] = $rows->concat($data['monitor']['head'] ?? [])->first(fn (array $row): bool => (string) $row['entry']->getKey() === $this->moveEntryId);
        // SEL-34: «Devolver turno» a quien carga el jefe, mientras los turnos se pueden cambiar.
        $data['returnable'] = MoveSelectionTurn::selectionRefusal($selection) === null;
        // El mismo aviso que el cajón de «Turnos del día»: la hora elegida hace empezar antes la selección.
        $data['moveStartsEarlier'] = $this->showMove && MoveSelectionTurn::startsSelectionEarlier($selection, rescue(fn () => CarbonImmutable::createFromFormat('Y-m-d H:i', "{$this->moveOn} {$this->moveAt}", config('app.timezone')) ?: null, null, false));
        // CE-03: los textos no prometen un correo cuyo envío está apagado.
        $data['mailOn'] = [
            'invitation' => MailDispatches::enabled(InviteSelectionTeachers::DISPATCH),
            'turnPublished' => MailDispatches::enabled(SelectionTurnPublished::PUBLISHED),
            'turnChanged' => MailDispatches::enabled(SelectionTurnPublished::CHANGED),
            'cancelled' => MailDispatches::enabled(SelectionCancelled::DISPATCH),
            // D2: «Enviar/Reenviar invitación» del monitor solo manda el correo de `core.access_invitation`.
            'manualInvitation' => MailDispatches::enabled(AccessInvitation::MANUAL),
        ];

        return $data;
    }

    /**
     * «Enviar invitación» o «Reenviar invitación» del monitor (SEL-13) a un docente de la cola sin acceso: con
     * correo institucional, la de siempre (la del admin si la puede mandar, CF-07; si no, la de AC-07); sin él, a su
     * correo personal (InviteTeacherAccess::resendToPersonal). Es del envío `core.access_invitation` (CE-03), no del de
     * la publicación; con él apagado el botón sale deshabilitado y las Actions lo rechazan (D2). Quién puede lo decide
     * TeacherPolicy (`inviteAccess`). Un rechazo, en un toast.
     */
    public function resendInvitation(string $teacherId, InviteTeacherAccess $invite): void
    {
        $selection = $this->managed();
        $teacher = KeyLookup::findOrFail(Teacher::query()->whereIn('id', $selection->entries()->select('teacher_id')), $teacherId);
        $this->authorize('inviteAccess', $teacher);
        $actor = $this->actor();
        $invited = $teacher->user?->access_invited_at !== null;

        try {
            if ($teacher->institutional_email === null) {
                $email = $invite->resendToPersonal($teacher, $actor);
            } elseif ($teacher->user !== null && Gate::allows('invite', $teacher->user)) {
                $email = $invite->byAdmin($teacher, $actor);
            } else {
                $invite->resend($teacher, $actor);
                $email = $teacher->institutional_email;
            }
        } catch (ValidationException $e) {
            $this->error($invited ? 'No se reenvió la invitación' : 'No se envió la invitación', e(collect($e->errors())->flatten()->first()));

            return;
        }

        $this->success($invited ? 'Invitación reenviada' : 'Invitación enviada', e("{$teacher->name}: a {$email}.".($invited ? ' El enlace anterior ya no sirve.' : '')));
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['monitor', 'dia'], true) ? $tab : 'preparar';
    }

    /**
     * La selección de `selectionId`, que el navegador puede cambiar (`?seleccion=`): solo si quien la pide la maneja; si
     * no, 403.
     */
    private function selection(): ?Selection
    {
        $selection = $this->selectionId === '' ? null : KeyLookup::find(Selection::query(), $this->selectionId);

        if ($selection !== null) {
            $this->authorizeManage($selection);
        }

        return $selection;
    }

    /**
     * Borra de la carga temporal el CSV que no se importó (validación fallida, otro archivo, salir del paso) o que ya se
     * leyó: nunca se queda guardado.
     */
    private function discardCsv(): void
    {
        if ($this->csvFile instanceof TemporaryUploadedFile) {
            $this->csvFile->delete();
        }

        $this->csvFile = null;
    }

    private function managed(): Selection
    {
        $selection = KeyLookup::findOrFail(Selection::query(), $this->selectionId);
        $this->authorizeManage($selection);

        return $selection;
    }

    /**
     * Un renglón de la cola de la selección que se maneja (el id viene del navegador).
     */
    private function queueEntry(string $entryId): SelectionEntry
    {
        return KeyLookup::findOrFail(SelectionEntry::query()->with('teacher:id,name')->where('selection_id', $this->managed()->getKey()), $entryId);
    }

    private function authorizeManage(Selection $selection): void
    {
        Gate::authorize('manage', $selection);
    }

    private function actor(): User
    {
        return Auth::user();
    }

    private function fillFrom(Selection $selection): void
    {
        $this->termId = (string) $selection->term_id;
        $this->modalityId = (string) $selection->modality_id;
        $this->departmentId = (string) $selection->department_id;

        if ($selection->starts_at !== null) {
            $this->startsOn = $selection->starts_at->format('Y-m-d');
            $this->startsAt = $selection->starts_at->format('H:i');
        }

        $this->slotMinutes = (int) $selection->slot_minutes;

        if ($selection->window_starts !== null) {
            $this->windowStarts = substr((string) $selection->window_starts, 0, 5);
            $this->windowEnds = substr((string) $selection->window_ends, 0, 5);
            $this->weekdays = array_map('intval', $selection->weekdays ?? $this->weekdays);
        }

        if ($selection->status !== SelectionStatus::Draft) {
            $this->tab = 'monitor';
        }
    }

    /**
     * Lo que sale por paso: renglones del CSV, materias, salones, turnos y orden.
     *
     * @return array<string, mixed>
     */
    private function stepData(Selection $selection): array
    {
        $groups = app(SelectionGroupsQuery::class);
        $confirmedRooms = app(ConfirmedRoomsQuery::class)->ids($selection->term_id, $selection->department_id, keepLastValidation: $selection->status->isLive());
        $entries = $selection->entries()->with('teacher:id,name')->orderBy('position')->get();
        $csv = $entries->where('source', SelectionEntrySource::Csv)->sortBy('csv_line')->values();
        $unresolved = $csv->whereNull('teacher_id')->count();
        // LV-02: los docentes de las listas del CSV (paso 2) y de la vista previa (paso 6), preguntados una sola vez.
        if (in_array($this->step, [2, 6], true)) {
            app(EntityLinkUrls::class)->prime(EntityType::Teacher, $entries->pluck('teacher_id')->filter()->all());
        }

        $subjects = Subject::query()
            ->whereIn('id', $groups->of($selection)->select('subject_id'))
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'required_space']);

        $counts = $groups->of($selection)->selectRaw('subject_id, count(*) as n')->groupBy('subject_id')->pluck('n', 'subject_id');

        return [
            'loads' => $selection->loads()->with('department:id,code,name')->get(),
            'facts' => [
                'groups' => $groups->of($selection)->count(),
                'hours' => (int) $groups->of($selection)->join('subjects', 'subjects.id', '=', 'groups.subject_id')->sum(DB::raw('subjects.theory_hours + subjects.practice_hours')),
                'teachers' => RecomputeSelectionOrder::pool($selection)->count(),
            ],
            'csvRows' => $csv,
            'unresolved' => $unresolved,
            // Los que van al final: los agregados con turno (no quien trae elección previa ni quien carga el jefe, SEL-27).
            'appended' => $entries->where('source', SelectionEntrySource::Appended)->filter(fn (SelectionEntry $entry): bool => $entry->hasTurn())->values(),
            'poolTeachers' => RecomputeSelectionOrder::pool($selection)->orderBy('name')->get(['id', 'name']),
            'subjects' => $subjects,
            'groupCounts' => $counts,
            'ownRooms' => $this->rooms($selection, $confirmedRooms ?? [])->get(),
            'roomsValidated' => $confirmedRooms !== null,
            'entries' => $entries,
            'priorHours' => $groups->hoursByTeacher($selection, $entries->whereNotNull('prior_choice_at')->pluck('teacher_id')->filter()->values()->all()),
            'slotPreview' => $this->slotPreview($entries, $selection),
        ];
    }

    /**
     * Salones que se ofrecen: los del departamento confirmados en su revisión de salones validada, de los campus de los
     * grupos (SEL-01, tarea 1.53); sin esa revisión validada, ninguno.
     *
     * @param  list<string>  $confirmed  ConfirmedRoomsQuery::ids()
     * @return Builder<Room>
     */
    private function rooms(Selection $selection, array $confirmed): Builder
    {
        return Room::query()
            ->with('building:id,code')
            ->where('is_active', true)
            ->whereIn('type', [RoomType::Aula->value, RoomType::Laboratorio->value, RoomType::SalaComputo->value])
            ->whereIn('campus_id', app(SelectionGroupsQuery::class)->of($selection)->select('campus_id'))
            ->where('department_id', $selection->department_id)
            ->whereIn('id', $confirmed)
            ->orderBy('code');
    }

    /**
     * @param  Collection<int, SelectionEntry>  $entries
     * @return array{days: list<array{key: string, label: string}>, times: list<string>, cells: array<string, list<int>>, turns: int, people: int, ties: int, last: ?string, extra: ?string}|null
     */
    private function slotPreview($entries, Selection $selection): ?array
    {
        $timed = $entries->whereNotNull('slot_starts_at')->values();

        if ($timed->isEmpty()) {
            return null;
        }

        $cells = [];
        $days = [];
        $times = [];

        foreach ($timed as $entry) {
            $day = $entry->slot_starts_at->format('Y-m-d');
            $time = $entry->slot_starts_at->format('H:i');
            $days[$day] = ucfirst($entry->slot_starts_at->locale('es')->isoFormat('dddd D'));
            $times[$time] = true;
            $cells["{$day} {$time}"][] = (int) $entry->position;
        }

        ksort($days);
        ksort($times);

        $last = $timed->sortByDesc('slot_starts_at')->first();
        // Antes de cerrar la primera ronda, la ronda extra cae donde la pondrá el reloj (SEL-08, SelectionSlots), no al terminar el último turno.
        $extra = $selection->extra_round_starts_at ?? ($selection->first_round_ends_at === null ? null : SelectionSlots::extraRoundStart(
            CarbonImmutable::instance($selection->first_round_ends_at),
            substr((string) $selection->window_starts, 0, 5),
            substr((string) $selection->window_ends, 0, 5),
            array_map('intval', $selection->weekdays ?? []),
            (int) $selection->slot_minutes,
        ));

        return [
            'days' => array_map(fn (string $key, string $label): array => ['key' => $key, 'label' => $label], array_keys($days), $days),
            'times' => array_keys($times),
            'cells' => $cells,
            'turns' => $timed->pluck('slot_index')->unique()->count(),
            'people' => $timed->count(),
            'ties' => count(array_filter($cells, fn (array $positions): bool => count($positions) > 1)),
            'last' => $last->slot_starts_at->locale('es')->isoFormat('dddd D [de] MMMM [a las] H:mm'),
            'extra' => $extra?->locale('es')->isoFormat('dddd D [de] MMMM [a las] H:mm'),
        ];
    }

    /**
     * Lo que impide pasar al paso siguiente (vacío = se puede).
     *
     * @return list<string>
     */
    private function blockers(Selection $selection, int $step): array
    {
        return match ($step) {
            1 => $selection->loads()->exists() ? [] : ['Deja al menos una carga incluida.'],
            2 => $this->csvBlockers($selection),
            3 => ($n = $this->unreviewed($selection)) > 0 ? ["Faltan {$n} ".($n === 1 ? 'materia' : 'materias').' por revisar.'] : [],
            5 => $this->withoutTurns($selection) ? [] : ($selection->starts_at === null ? ['Elige cuándo empieza.'] : ($selection->starts_at->isFuture() ? [] : ['La fecha de inicio debe estar en el futuro.'])),
            default => [],
        };
    }

    /**
     * SEL-16 y SEL-27: si nadie de la cola tiene turno no se pide fecha de inicio (como PublishSelection).
     */
    private function withoutTurns(Selection $selection): bool
    {
        return $selection->entries()->exists() && ! $selection->entries()->withTurn()->exists();
    }

    /**
     * @return list<string>
     */
    private function csvBlockers(Selection $selection): array
    {
        // SEL-22: el orden fijo del departamento no sale del CSV.
        if ($selection->hasFixedOrder()) {
            return [];
        }

        if (! $selection->entries()->where('source', SelectionEntrySource::Csv)->exists()) {
            return ['Sube el CSV de criterios.'];
        }

        $n = $selection->entries()->whereNull('teacher_id')->count();

        return $n > 0 ? [$n === 1 ? 'Falta 1 fila por resolver.' : "Faltan {$n} filas por resolver."] : [];
    }

    private function unreviewed(Selection $selection): int
    {
        return Subject::query()->whereNull('required_space')->whereIn('id', app(SelectionGroupsQuery::class)->of($selection)->select('subject_id'))->count();
    }
};
