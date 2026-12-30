<?php

use App\Modules\AcademicLoad\Enums\AgreementKind;
use App\Modules\AcademicLoad\Enums\AgreementStatus;
use App\Modules\AcademicLoad\Models\InterdepartmentalAgreement;
use App\Modules\AcademicLoad\Rules\AgreementRules;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Links\EntityType;
use App\Modules\Core\Livewire\Concerns\WithModalityCampusFilter;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Scheduling\Actions\Agreements\AcceptRoomLoan;
use App\Modules\Scheduling\Actions\Agreements\CancelRoomLoan;
use App\Modules\Scheduling\Actions\Agreements\RejectRoomLoan;
use App\Modules\Scheduling\Actions\Agreements\RejectSharedGroup;
use App\Modules\Scheduling\Actions\Quotas\AcceptSharedGroup;
use App\Modules\Scheduling\Actions\Quotas\WithdrawGroupQuotaProposal;
use App\Modules\Scheduling\Queries\AgreementsInboxQuery;
use App\Modules\Scheduling\Validation\Minutes;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * Acuerdos entre departamentos (tareas 3.6 y 3.7, reglas-de-negocio.md, "Acuerdos entre departamentos"; maqueta B
 * «Bandeja de dos paneles», decidida por el usuario el 7 de noviembre de 2026): los préstamos de salón y los grupos
 * compartidos del periodo activo en la modalidad de la página (`?modalidad=`, M1; select «Modalidad» con más de una,
 * MS16), con el campus como filtro (`?campus=`, «Todos» sin él; los campus de la modalidad con sus acuerdos, maqueta U2,
 * opción A; quien tiene un nombramiento con campus lee los de toda su modalidad, MS6). A la izquierda la lista agrupada («Por decidir»,
 * «Enviados», «Decididos») con búsqueda y filtro de tipo; a la derecha el detalle, con la semana del salón en un
 * préstamo, y las acciones al pie.
 *
 * `?acuerdo=<uuid>` abre uno (con el que llega el aviso) y `?tipo=` y `?buscar=` filtran. Ve la pantalla quien ve
 * acuerdos (InterdepartmentalAgreementPolicy::viewAny) y solo los de su alcance; decide el jefe del departamento al que
 * va dirigido (`decide`) y cancela el que lo pidió (`cancel`). Cada método vuelve a autorizar: ver, que el acuerdo sea
 * del alcance (404 si no) y la ability. Todo lo que se pinta sale de AgreementsInboxQuery; las escrituras, de
 * AcceptRoomLoan, RejectRoomLoan, CancelRoomLoan, AcceptSharedGroup, RejectSharedGroup y WithdrawGroupQuotaProposal.
 *
 * Al aceptar o rechazar se abre el siguiente por decidir de la lista (o el primero, si era el último); si ya no queda
 * ninguno, el panel se queda en el decidido. El jefe acepta varios a la vez con `acceptMany` (confirmado el 8 de
 * noviembre de 2026): cada uno pasa por su Action y su transacción, con su bitácora y su aviso, y uno que falla no
 * deshace los demás. Rechazar es uno por uno porque pide motivo. Una solicitud de préstamo (D9) es una tarjeta con un
 * día por renglón: cada día se acepta o se rechaza (con motivo) aparte, `acceptAll` acepta los que se pueden y deja los
 * demás por decidir con su motivo, y `cancel` cancela los días por decidir. Elegir la tarjeta para aceptar N elige todos
 * sus días por decidir. La selección vive en el navegador (`wire:model` sin
 * `.live`) y viaja con `acceptMany`. La bandeja se lee una vez por petición.
 */
new #[Title('Acuerdos')] class extends Component
{
    use Toast;
    use WithModalityCampusFilter;

    /** Cuántos acuerdos se aceptan juntos a lo más (confirmado el 8 de noviembre de 2026). */
    private const int MAX_BULK = 50;

    /** Id del acuerdo abierto; '' abre el primero por decidir (o enviado). */
    #[Url(as: 'acuerdo')]
    public string $agreementId = '';

    /** 'room_loan', 'shared_group' o '' (todos). */
    #[Url(as: 'tipo')]
    public string $kind = '';

    #[Url(as: 'buscar')]
    public string $search = '';

    /** El periodo con el que entró. El navegador no lo puede cambiar. */
    #[Locked]
    public ?string $termId = null;

    #[Locked]
    public ?string $message = null;

    /** En pantallas angostas, la lista y el detalle van por separado. */
    #[Locked]
    public bool $mobileDetail = false;

    /** Si el panel pide el motivo del rechazo. */
    public bool $rejecting = false;

    public string $comment = '';

    /** @var list<string> Los acuerdos por decidir que el jefe eligió para aceptar juntos. */
    public array $selected = [];

    /** @var array{accepted: int, failed: list<array{label: string, message: string}>}|null Lo que pasó al aceptar varios. */
    #[Locked]
    public ?array $bulkResult = null;

    /** Lo resuelto en esta petición (periodo y acuerdos por id); se suelta al escribir. */
    protected ?Term $loadedTerm = null;

    /** @var array<string, InterdepartmentalAgreement|null> */
    protected array $found = [];

    /** @var array{decide: list<array<string, mixed>>, sent: list<array<string, mixed>>, done: list<array<string, mixed>>}|null La bandeja de esta petición. */
    protected ?array $inbox = null;

    /**
     * Otro campus en el filtro: la lista vuelve a leerse y abre el primero, sin la selección del filtro anterior.
     */
    public function updatedCampus(): void
    {
        $this->changedScope();
    }

    /**
     * Otra modalidad: sus acuerdos, sin la selección de la anterior.
     */
    public function updatedModalidad(): void
    {
        $this->changedScope();
    }

    public function mount(Actor $context, AgreementsInboxQuery $query): void
    {
        abort_unless(Gate::allows('viewAny', InterdepartmentalAgreement::class), 403);

        $this->resolve($context);
        $this->updatedKind();

        if ($this->agreementId !== '' && $this->termId !== null) {
            $this->mobileDetail = true;
            $this->find($this->agreementId, $context, $query);
        }
    }

    public function updatedKind(): void
    {
        $this->kind = AgreementKind::tryFrom($this->kind)?->value ?? '';
        $this->selected = [];
        $this->bulkResult = null;
        $this->inbox = null;
    }

    public function updatedSearch(): void
    {
        $this->selected = [];
        $this->bulkResult = null;
        $this->inbox = null;
    }

    /**
     * Abre un acuerdo de la lista; en pantallas angostas, su detalle.
     */
    public function pick(string $id, Actor $context, AgreementsInboxQuery $query): void
    {
        $this->authorizeView();

        $agreement = $this->find($id, $context, $query);

        $this->agreementId = $agreement->getKey();
        $this->mobileDetail = true;
        $this->rejecting = false;
        $this->comment = '';
        $this->resetErrorBag();
    }

    public function back(): void
    {
        $this->mobileDetail = false;
        $this->rejecting = false;
    }

    public function accept(string $id, Actor $context, AgreementsInboxQuery $query, AcceptRoomLoan $loan, AcceptSharedGroup $shared): void
    {
        $this->authorizeView();
        $agreement = $this->find($id, $context, $query);
        $this->authorize('decide', $agreement);

        $row = $query->row($agreement);

        try {
            $agreement->kind === AgreementKind::RoomLoan ? $loan->handle($agreement, auth()->user()) : $shared->handle($agreement, auth()->user());
        } catch (ValidationException $e) {
            $this->report($e, 'No se aceptó');

            return;
        }

        $this->afterDecision([$id]);
        $this->openNextPending($row, $context, $query);
        $this->success('Aceptaste '.$this->summary($row), e($row['from']['name']));
    }

    /**
     * Acepta todos los días por decidir de una solicitud de préstamo (D9), uno por uno con AcceptRoomLoan, cada uno en
     * su transacción, con su bitácora y su aviso. Un día que no se puede aceptar (HC-02, HC-11 u otro motivo) queda por
     * decidir con su motivo y no detiene a los demás; los motivos van arriba de la lista, como en «Aceptar N».
     */
    public function acceptAll(string $id, Actor $context, AgreementsInboxQuery $query, AcceptRoomLoan $loan): void
    {
        $this->authorizeView();
        $agreement = $this->find($id, $context, $query);
        abort_unless($agreement->kind === AgreementKind::RoomLoan, 404);
        $this->authorize('decide', $agreement);

        $row = $query->row($agreement);
        $accepted = [];
        $failed = [];

        foreach ($this->proposedDays($agreement, $query) as $day) {
            if (Gate::denies('decide', $day)) {
                continue;
            }

            try {
                $loan->handle($day, auth()->user());
                $accepted[] = $day->getKey();

                continue;
            } catch (ValidationException $e) {
                $message = (string) collect($e->errors())->flatten()->first();
            } catch (QueryException|DeadlockException $e) {
                report($e);
                $message = 'No se pudo aceptar por un error de la base de datos; intenta de nuevo.';
            }

            $failed[] = ['label' => Minutes::dayLabel((int) $day->day).' '.Minutes::labelOf($day->starts_at).'–'.Minutes::labelOf($day->ends_at), 'message' => $message];
        }

        $this->afterDecision($accepted);
        $this->bulkResult = ['accepted' => count($accepted), 'failed' => $failed];
        $this->openNextPending($row, $context, $query);

        $failed === []
            ? $this->success('Aceptaste '.$this->summary($row, all: true), e($row['from']['name']))
            : $this->warning('Aceptados '.count($accepted), count($failed) === 1 ? 'Un día no se aceptó: el motivo está arriba de la lista.' : count($failed).' días no se aceptaron: los motivos están arriba de la lista.');
    }

    /**
     * Abre el campo del motivo en el panel.
     */
    public function confirmReject(string $id, Actor $context, AgreementsInboxQuery $query): void
    {
        $this->authorizeView();
        $this->authorize('decide', $this->find($id, $context, $query));

        $this->agreementId = $id;
        $this->comment = '';
        $this->resetErrorBag();
        $this->rejecting = true;
    }

    public function cancelReject(): void
    {
        $this->rejecting = false;
        $this->comment = '';
        $this->resetErrorBag();
    }

    public function reject(string $id, Actor $context, AgreementsInboxQuery $query, RejectRoomLoan $loan, RejectSharedGroup $shared): void
    {
        $this->authorizeView();
        $agreement = $this->find($id, $context, $query);
        $this->authorize('decide', $agreement);

        $this->validate(
            ['comment' => ['required', 'string', 'max:'.AgreementRules::MAX_COMMENT_LENGTH]],
            ['comment.required' => 'Escribe por qué rechazas el acuerdo.', 'comment.max' => 'El motivo lleva hasta '.AgreementRules::MAX_COMMENT_LENGTH.' caracteres.'],
        );

        $row = $query->row($agreement);

        try {
            $cleared = $agreement->kind === AgreementKind::RoomLoan
                ? $loan->handle($agreement, $this->comment, auth()->user())
                : $shared->handle($agreement, $this->comment, auth()->user());
        } catch (ValidationException $e) {
            $this->report($e, 'No se rechazó');

            return;
        }

        $this->afterDecision([$id]);
        $this->openNextPending($row, $context, $query);
        $this->warning('Rechazaste '.$this->summary($row), is_int($cleared) && $cleared > 0 ? 'La sesión se quedó sin salón.' : e($row['from']['name']));
    }

    public function cancel(string $id, Actor $context, AgreementsInboxQuery $query, WithdrawGroupQuotaProposal $withdraw, CancelRoomLoan $cancelLoan): void
    {
        $this->authorizeView();
        $agreement = $this->find($id, $context, $query);
        $row = $query->row($agreement);
        $this->authorize('cancel', [$agreement, $row['campus']['id'] ?? null]);

        // D9: cancelar la solicitud cancela todos sus días por decidir, cada renglón con su aviso.
        $days = $agreement->kind === AgreementKind::RoomLoan ? $this->proposedDays($agreement, $query) : [$agreement];

        if ($days === [] || ($agreement->kind !== AgreementKind::RoomLoan && $agreement->status !== AgreementStatus::Proposed)) {
            $this->error('No se canceló', 'Este acuerdo ya se decidió.');

            return;
        }

        try {
            $cleared = $agreement->kind === AgreementKind::RoomLoan
                ? array_sum(array_map(fn (InterdepartmentalAgreement $day): int => (int) $cancelLoan->handle($day, auth()->user()), $days))
                : $withdraw->handle($agreement, auth()->user());
        } catch (ValidationException $e) {
            $this->report($e, 'No se canceló');

            return;
        }

        $this->afterDecision([$id]);
        $this->mobileDetail = false;
        $this->info('Cancelaste '.$this->summary($row, all: true), is_int($cleared) && $cleared > 0 ? 'La sesión se quedó sin salón.' : e($row['to']['name']));
    }

    /**
     * Acepta los acuerdos elegidos (hasta MAX_BULK), uno por uno, cada uno con su Action en su propia transacción:
     * lleva su bitácora y su aviso como si se aceptara solo, y uno que falla no deshace los demás. Uno que el actor ya
     * no ve o ya no decide (otro departamento, otro campus, un id que no es de un acuerdo) no se acepta ni se nombra:
     * va a los que no se aceptaron como «Ya no está disponible.». Los demás se aceptan en el orden de la lista (del
     * pedido más antiguo al más reciente, y por id), no en el que se eligieron, para que el resultado no dependa de cómo
     * se eligieron. Como las propuestas apartan sus lugares (HC-07), dos ya no compiten por los mismos; si datos de antes
     * de la regla se pasan, AcceptSharedGroup no acepta ninguna de ese grupo. Lo que rechaza la regla se dice con su mensaje; un error de la base o
     * cualquier otro se reporta y se dice sin detalle. Los que fallan y siguen por decidir se quedan elegidos.
     */
    public function acceptMany(Actor $context, AgreementsInboxQuery $query, AcceptRoomLoan $loan, AcceptSharedGroup $shared): void
    {
        $this->authorizeView();
        abort_if($this->termId === null, 404);
        $this->validate(
            ['selected' => ['required', 'array', 'max:'.self::MAX_BULK], 'selected.*' => ['string']],
            ['selected.required' => 'Elige los acuerdos que vas a aceptar.', 'selected.max' => 'Acepta hasta '.self::MAX_BULK.' a la vez.'],
        );

        $open = $this->agreementId === '' ? null : $this->findOrNull($this->agreementId, $context, $query);
        $openRow = $open === null ? null : $query->row($open);
        $accepted = [];
        $failed = [];
        $retry = [];
        $candidates = [];

        foreach (array_values(array_unique($this->selected)) as $id) {
            $agreement = $this->findOrNull($id, $context, $query);

            if ($agreement === null || Gate::denies('decide', $agreement)) {
                $failed[] = ['label' => 'Un acuerdo', 'message' => 'Ya no está disponible.'];

                continue;
            }

            // D9: elegir una solicitud elige todos sus días por decidir; cada uno pasa por su Action.
            array_push($candidates, ...($agreement->kind === AgreementKind::RoomLoan ? ($this->proposedDays($agreement, $query) ?: [$agreement]) : [$agreement]));
        }

        $candidates = array_values(collect($candidates)->unique(fn (InterdepartmentalAgreement $candidate): string => $candidate->getKey())->all());

        $inOrder = collect($candidates)->sortBy([
            fn (InterdepartmentalAgreement $a, InterdepartmentalAgreement $b): int => $a->created_at?->format('Y-m-d H:i:s.u') <=> $b->created_at?->format('Y-m-d H:i:s.u'),
            fn (InterdepartmentalAgreement $a, InterdepartmentalAgreement $b): int => strcmp($a->getKey(), $b->getKey()),
        ]);

        foreach ($inOrder as $agreement) {
            try {
                $agreement->kind === AgreementKind::RoomLoan ? $loan->handle($agreement, auth()->user()) : $shared->handle($agreement, auth()->user());
                $accepted[] = $agreement->getKey();

                continue;
            } catch (ValidationException $e) {
                $message = (string) collect($e->errors())->flatten()->first();
            } catch (QueryException|DeadlockException $e) {
                report($e);
                $message = 'No se pudo aceptar por un error de la base de datos; intenta de nuevo.';
            } catch (Throwable $e) {
                report($e);
                $message = 'No se pudo aceptar por un error inesperado; intenta de nuevo.';
            }

            try {
                $fresh = $agreement->fresh() ?? $agreement;
                $failed[] = ['label' => $this->label($query->row($fresh)), 'message' => $message];

                if ($fresh->status === AgreementStatus::Proposed) {
                    $retry[] = $agreement->getKey();
                }
            } catch (Throwable $e) {
                report($e);
                $failed[] = ['label' => 'Un acuerdo', 'message' => $message];
            }
        }

        $this->afterDecision($accepted);
        $this->selected = $retry;
        $this->bulkResult = ['accepted' => count($accepted), 'failed' => $failed];

        if ($openRow !== null && in_array($openRow['id'], $accepted, true)) {
            $this->openNextPending($openRow, $context, $query);
        }

        $failed === []
            ? $this->success('Aceptados '.count($accepted))
            : $this->warning('Aceptados '.count($accepted), count($failed) === 1 ? 'Uno no se aceptó: el motivo está arriba de la lista.' : count($failed).' no se aceptaron: los motivos están arriba de la lista.');
    }

    public function dismissBulkResult(): void
    {
        $this->bulkResult = null;
    }

    /**
     * @return array<string, mixed>
     */
    public function with(Actor $context, AgreementsInboxQuery $query, EntityLinkUrls $links): array
    {
        if ($this->termId === null) {
            return ['groups' => null, 'campusCounts' => null, ...$this->scopeViewData()];
        }

        $groups = $this->inbox($context, $query);
        $blocked = $query->blocked($groups['decide']);
        $selected = $this->selectedRow($context, $query, $groups);
        $agreement = $selected === null ? null : $this->findOrNull($selected['id'], $context, $query);
        $detail = $agreement === null ? null : $query->detail($agreement);

        if ($detail !== null) {
            // LV-02: el salón, la materia y el docente del grupo del detalle, y los salones de su semana, preguntados una sola vez.
            $links->prime(EntityType::Room, [$detail['room_id'], ...array_column($detail['schedule']['sessions'] ?? [], 'room_id')]);
            $links->prime(EntityType::Subject, [$detail['group']['subject_id'] ?? null]);
            $links->prime(EntityType::Teacher, [$detail['group']['teacher_id'] ?? null]);
        }

        $scope = $this->scopeViewData();

        return [
            'groups' => $groups,
            'term' => $this->term(),
            ...$scope,
            'campusCounts' => $scope['campusOptions']->count() > 1 ? $query->campusCounts($context, $this->term(), $scope['shownModality']) : null,
            'labels' => ['decide' => 'Por decidir', 'sent' => 'Enviados', 'done' => 'Decididos'],
            'selectedId' => $detail['id'] ?? null,
            'detail' => $detail,
            'canDecide' => $agreement !== null && Gate::allows('decide', $agreement),
            'canCancel' => $agreement !== null && Gate::allows('cancel', [$agreement, $detail['campus']['id'] ?? null]),
            'acceptBlock' => $detail === null ? null : $this->acceptBlock($detail, $blocked),
            'maxComment' => AgreementRules::MAX_COMMENT_LENGTH,
            'filtered' => $this->kind !== '' || trim($this->search) !== '',
            'blocked' => $blocked,
            'blockedRows' => $blockedRows = $this->blockedRows($groups['decide'], $blocked),
            'selectable' => $this->selectable($groups['decide'], $blockedRows),
            'maxBulk' => self::MAX_BULK,
        ];
    }

    /**
     * Por qué no se puede aceptar un préstamo propuesto: el bloque pedido empalma con lo que el salón ya tiene (HC-02).
     *
     * @param  array<string, mixed>  $detail
     * @param  array<string, mixed>  $blocked  Lo que da AgreementsInboxQuery::blocked(), por id de día.
     */
    private function acceptBlock(array $detail, array $blocked): ?string
    {
        if (count($detail['days'] ?? []) > 1) {
            // D9: «Aceptar todos los días» solo se detiene si ningún día se puede aceptar.
            $pending = array_values(array_filter($detail['days'], fn (array $day): bool => $day['status'] === AgreementStatus::Proposed));
            $free = array_filter($pending, fn (array $day): bool => ! isset($blocked[$day['id']]));

            return $pending === [] || $free !== [] ? null : 'Ningún día se puede aceptar: cada uno dice por qué.';
        }

        $clash = $detail['clash'] ?? null;

        if ($detail['status'] !== AgreementStatus::Proposed || $clash === null) {
            return null;
        }

        $day = Minutes::dayName($clash['day']);

        return "{$detail['room']} ya está ocupado el {$day} de {$clash['starts_at']} a {$clash['ends_at']} por {$clash['label']} ({$clash['rule']}).";
    }

    /**
     * El renglón que se abre: el elegido, o el primero por decidir o enviado.
     *
     * @param  array{decide: list<array<string, mixed>>, sent: list<array<string, mixed>>, done: list<array<string, mixed>>}  $groups
     * @return array<string, mixed>|null
     */
    private function selectedRow(Actor $context, AgreementsInboxQuery $query, array $groups): ?array
    {
        if ($this->agreementId !== '') {
            $agreement = $this->findOrNull($this->agreementId, $context, $query);

            return $agreement === null ? null : ['id' => $agreement->getKey()];
        }

        return $groups['decide'][0] ?? $groups['sent'][0] ?? null;
    }

    /**
     * Las solicitudes por decidir cuyos días por decidir están todos bloqueados (HC-02 o HC-11), por id del renglón, con
     * el primer choque: la lista las marca como imposibles de elegir. Las que tienen algún día libre se pueden elegir.
     *
     * @param  list<array<string, mixed>>  $decide
     * @param  array<string, mixed>  $blocked  por id de día
     * @return array<string, array<string, mixed>>
     */
    private function blockedRows(array $decide, array $blocked): array
    {
        $rows = [];

        foreach ($decide as $row) {
            $pending = array_values(array_filter($row['days'] ?: [['id' => $row['id'], 'status' => $row['status']]], fn (array $day): bool => $day['status'] === AgreementStatus::Proposed));

            if ($pending !== [] && count(array_filter($pending, fn (array $day): bool => isset($blocked[$day['id']]))) === count($pending)) {
                $rows[$row['id']] = $blocked[$pending[0]['id']];
            }
        }

        return $rows;
    }

    /**
     * Los días por decidir de la solicitud de un préstamo (D9), del primero al último de la semana.
     *
     * @return list<InterdepartmentalAgreement>
     */
    private function proposedDays(InterdepartmentalAgreement $agreement, AgreementsInboxQuery $query): array
    {
        return $query->request($agreement)->filter(fn (InterdepartmentalAgreement $day): bool => $day->status === AgreementStatus::Proposed)->values()->all();
    }

    /**
     * Los por decidir de una lista que se pueden aceptar: todos menos los préstamos cuyo bloque empalma.
     *
     * @param  list<array<string, mixed>>  $decide
     * @param  array<string, mixed>  $blocked  Lo de blockedRows() para esa lista.
     * @return list<string>
     */
    private function selectable(array $decide, array $blocked): array
    {
        return array_values(array_diff(array_column($decide, 'id'), array_keys($blocked)));
    }

    /**
     * La bandeja con el filtro y la búsqueda de ahora, leída una vez por petición; se suelta al decidir.
     *
     * @return array{decide: list<array<string, mixed>>, sent: list<array<string, mixed>>, done: list<array<string, mixed>>}
     */
    private function inbox(Actor $context, AgreementsInboxQuery $query): array
    {
        return $this->inbox ??= $query->inbox($context, $this->term(), $this->requiredModality(), $this->campusFilter(), AgreementKind::tryFrom($this->kind), $this->search);
    }

    /**
     * Después de aceptar o rechazar, abre el siguiente por decidir de la lista (el que seguía al decidido; si era el
     * último, el primero) y lo anuncia al navegador para que lo muestre. Si ya no queda ninguno, se queda en el decidido
     * y, en pantallas angostas, vuelve a la lista.
     *
     * @param  array<string, mixed>  $decided  El renglón del decidido, leído antes de decidir.
     */
    private function openNextPending(array $decided, Actor $context, AgreementsInboxQuery $query): void
    {
        $pending = $this->inbox($context, $query)['decide'];
        $same = collect($pending)->first(fn (array $row): bool => ($row['request_key'] ?? null) === ($decided['request_key'] ?? ''));

        if ($same !== null) {
            // D9: a la solicitud todavía le quedan días por decidir: sigue abierta.
            $this->agreementId = $same['id'];
            $this->dispatch('agreement-shown');

            return;
        }

        $after = fn (array $row): bool => [$row['sortKey'], $row['id']] > [$decided['sortKey'], $decided['id']];
        $next = collect($pending)->first($after) ?? $pending[0] ?? null;

        if ($next === null) {
            $this->agreementId = $decided['id'];
            $this->mobileDetail = false;

            return;
        }

        $this->agreementId = $next['id'];
        $this->dispatch('agreement-shown');
    }

    /**
     * Cómo se nombra un acuerdo en un aviso o en la lista de los que no se aceptaron, sin escapar.
     *
     * @param  array<string, mixed>  $row
     */
    private function label(array $row): string
    {
        return $row['kind'] === AgreementKind::RoomLoan
            ? "{$row['room']} · {$row['day_short']} {$row['hours']} · ".($row['group']['label'] ?? 'Grupo')
            : ($row['group']['label'] ?? 'Grupo')." · {$row['seats']} ".($row['seats'] === 1 ? 'lugar' : 'lugares')." de {$row['career']['code']}";
    }

    /**
     * Ya escapado: MaryUI pinta los toasts como HTML.
     *
     * @param  array<string, mixed>  $detail
     * @param  bool  $all  Todos los días de la solicitud (D9), no solo el del renglón.
     */
    private function summary(array $detail, bool $all = false): string
    {
        return e($detail['kind'] === AgreementKind::RoomLoan
            ? ($all && count($detail['days'] ?? []) > 1 ? "{$detail['room']} · {$detail['when']}" : "{$detail['room']} · el ".mb_strtolower(Minutes::dayName((int) $detail['day'])))
            : "{$detail['career']['code']} en {$detail['group']['label']}");
    }

    /**
     * @param  list<string>  $decided  Los que se acaban de decidir, que salen de la selección.
     */
    private function afterDecision(array $decided): void
    {
        $this->found = [];
        $this->inbox = null;
        $this->bulkResult = null;
        $this->rejecting = false;
        $this->comment = '';
        $this->selected = array_values(array_diff($this->selected, $decided));
        $this->resetErrorBag();
    }

    private function authorizeView(): void
    {
        abort_unless(Gate::allows('viewAny', InterdepartmentalAgreement::class), 403);
    }

    private function find(string $id, Actor $context, AgreementsInboxQuery $query): InterdepartmentalAgreement
    {
        abort_if($this->termId === null, 404);

        return $this->findOrNull($id, $context, $query) ?? abort(404);
    }

    private function findOrNull(string $id, Actor $context, AgreementsInboxQuery $query): ?InterdepartmentalAgreement
    {
        if (array_key_exists($id, $this->found)) {
            return $this->found[$id];
        }

        try {
            return $this->found[$id] = $query->findOrFail($context, $this->term(), $this->requiredModality(), $this->campusFilter(), $id);
        } catch (ModelNotFoundException) {
            return $this->found[$id] = null;
        }
    }

    private function term(): Term
    {
        return $this->loadedTerm ??= KeyLookup::findOrFail(Term::query(), $this->termId);
    }

    /**
     * Cambió el alcance (la modalidad o el campus del filtro): la bandeja se vuelve a leer y abre el primero.
     */
    private function changedScope(): void
    {
        $this->agreementId = '';
        $this->mobileDetail = false;
        $this->rejecting = false;
        $this->comment = '';
        $this->selected = [];
        $this->bulkResult = null;
        $this->inbox = null;
        $this->found = [];
        $this->resetErrorBag();
    }

    /**
     * Resuelve con la credencial el periodo y fija la modalidad de la página (403 sin ninguna; fija, para que no cambie si
     * se abre otra a media sesión, MS30), o deja por qué no hay pantalla que mostrar.
     */
    private function resolve(Actor $context): void
    {
        $this->modalidad = $this->requiredModality()->code;

        $term = $context->loadTerm();

        if ($term === null) {
            $this->message = 'No hay un periodo activo: elige uno en tu credencial.';

            return;
        }

        $this->termId = $term->getKey();
        $this->message = null;
    }

    private function report(ValidationException $e, string $title): void
    {
        foreach ($e->errors() as $field => $messages) {
            $this->addError($field, $messages[0]);
        }

        $this->error($title, e(collect($e->errors())->flatten()->first()));
    }
};
