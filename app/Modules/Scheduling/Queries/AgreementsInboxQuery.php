<?php

namespace App\Modules\Scheduling\Queries;

use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Queries\StudyPlansInUseQuery;
use App\Modules\AcademicLoad\Enums\AcademicLoadPermission;
use App\Modules\AcademicLoad\Enums\AgreementKind;
use App\Modules\AcademicLoad\Enums\AgreementStatus;
use App\Modules\AcademicLoad\Models\InterdepartmentalAgreement;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Queries\TextSearch;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Scheduling\Actions\Agreements\CancelRoomLoan;
use App\Modules\Scheduling\Actions\Agreements\RejectRoomLoan;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Rules\RoomLoanFree;
use App\Modules\Scheduling\Validation\Minutes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\Relation;
use Spatie\Activitylog\Models\Activity;

/**
 * Lo que muestra la pantalla Acuerdos (tareas 3.6 y 3.7, reglas-de-negocio.md, "Acuerdos entre departamentos"): los
 * préstamos de salón y los grupos compartidos del periodo y la modalidad de la página (M1: la carga de cada departamento
 * en ella) que el actor ve (`academic_load.agreement.view` sobre la modalidad y el departamento que lo pide o el que lo
 * decide, con `constrain()`, sin el campus: MS6), y con un campus, solo los de ese campus (el filtro de la página,
 * maqueta U2), en tres grupos: «Por decidir» (propuestos
 * dirigidos a un departamento que el actor decide), «Enviados» (los demás propuestos: los que pidió un departamento
 * suyo y, para quien solo ve, los que esperan respuesta; supuesto por confirmar) y «Decididos» (aceptados, rechazados y
 * cancelados de cualquiera de los dos lados). Quién puede actuar lo decide InterdepartmentalAgreementPolicy en la página.
 *
 * Los pendientes van del más antiguo al más reciente, sin importar el tipo, para que el que más espera quede arriba y
 * ningún préstamo se pierda detrás de una serie de grupos compartidos; los decididos, del más reciente al más antiguo.
 */
final class AgreementsInboxQuery
{
    public const string DECIDE = 'decide';

    public const string SENT = 'sent';

    public const string DONE = 'done';

    /** Los días de «Lu Ma Mi Ju 13:00–14:00» (la tarjeta de una solicitud). */
    private const array DAYS = [1 => 'Lu', 2 => 'Ma', 3 => 'Mi', 4 => 'Ju', 5 => 'Vi', 6 => 'Sá'];

    public function __construct(
        private readonly RoomScheduleQuery $rooms,
        private readonly RoomLoanFree $free,
        private readonly AgreementPlaceQuery $place,
        private readonly StudyPlansInUseQuery $plansInUse,
    ) {}

    /**
     * Los acuerdos visibles, filtrados por tipo y texto (salón, grupo, materia, departamentos o carrera) y agrupados.
     * Cada renglón dice de qué lado está el actor (`side`): `to` si decide el departamento al que va, `from` si pide por
     * el que lo pidió y `null` si solo lo ve.
     *
     * @return array{decide: list<array<string, mixed>>, sent: list<array<string, mixed>>, done: list<array<string, mixed>>}
     */
    public function inbox(Actor $actor, Term $term, Modality $modality, ?Campus $campus = null, ?AgreementKind $kind = null, string $search = ''): array
    {
        $agreements = $this->visible($actor, $term, $modality, $campus)
            ->when($kind !== null, fn (Builder $query) => $query->where('kind', $kind->value))
            ->when(trim($search) !== '', fn (Builder $query) => $this->search($query, trim($search), $term, $modality))
            ->get();

        $rows = $this->collapse($this->rows($agreements));
        $deciders = [];
        $requesters = [];
        $grouped = [self::DECIDE => [], self::SENT => [], self::DONE => []];

        foreach ($rows as $row) {
            $deciders[$row['to']['id']] ??= $actor->allows(AcademicLoadPermission::AgreementDecide, Target::of(modality: $modality->getKey(), unit: $row['to']['id']));
            // Pide con el campus del lugar: el del salón en un préstamo y el del grupo en un grupo compartido (como
            // InterdepartmentalAgreementPolicy::cancel con el campus del grupo).
            $requested = $row['campus']['id'] ?? null;
            $requesters[$row['from']['id'].'|'.$requested] ??= $actor->allows(AcademicLoadPermission::AgreementRequest, Target::of(modality: $modality->getKey(), campus: $requested, unit: $row['from']['id']));
            $row['side'] = $deciders[$row['to']['id']] ? 'to' : ($requesters[$row['from']['id'].'|'.$requested] ? 'from' : null);

            if ($row['status'] !== AgreementStatus::Proposed) {
                $grouped[self::DONE][] = $row;
            } else {
                $grouped[$deciders[$row['to']['id']] ? self::DECIDE : self::SENT][] = $row;
            }
        }

        $oldestFirst = fn (array $list): array => collect($list)->sortBy([['sortKey', 'asc'], ['id', 'asc']])->values()->all();

        return [
            self::DECIDE => $oldestFirst($grouped[self::DECIDE]),
            self::SENT => $oldestFirst($grouped[self::SENT]),
            self::DONE => collect($grouped[self::DONE])->sortBy([['sortKey', 'desc'], ['id', 'desc']])->values()->all(),
        ];
    }

    /**
     * Los préstamos propuestos de una lista que no se pueden aceptar porque su bloque empalma con la sesión de otro
     * grupo (HC-02) o con un bloqueo del salón (HC-11), con lo que lo ocupa: la revisión de AcceptRoomLoan
     * (RoomLoanFree), en dos consultas para toda la lista. Los grupos compartidos no entran. Cada día por decidir de una solicitud
     * cuenta aparte: lo devuelve por el id de ese día (en un préstamo de un solo día, el del renglón).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, array{day: int, starts_at: string, ends_at: string, label: string, rule: string}>
     */
    public function blocked(array $rows): array
    {
        $loans = [];

        foreach ($rows as $row) {
            if ($row['kind'] !== AgreementKind::RoomLoan || $row['room_id'] === null) {
                continue;
            }

            // D9: una solicitud trae un día por renglón; se revisa cada día por decidir.
            foreach (($row['days'] ?? []) === [] ? [$row] : $row['days'] as $day) {
                if ($day['status'] === AgreementStatus::Proposed && $day['day'] !== null) {
                    $loans[] = [...$row, ...$day];
                }
            }
        }

        if ($loans === []) {
            return [];
        }

        $busy = $this->free->busy(
            array_values(array_unique(array_column($loans, 'room_id'))),
            array_values(array_unique(array_column($loans, 'term_id'))),
        );
        $blocked = [];

        $config = app(RuleConfig::class);

        foreach ($loans as $loan) {
            // HC-11 (RC-01, S8): el bloqueo solo cuenta con Bloquea para los dos departamentos del acuerdo.
            $slots = $config->blocks('HC-11', [$loan['to']['id'], $loan['from']['id']])
                ? $busy
                : array_values(array_filter($busy, fn (array $slot): bool => $slot['rule'] !== 'HC-11'));
            $clash = $this->free->clash([...$loan, 'group_id' => $loan['group']['id'] ?? null], $slots);

            if ($clash !== null) {
                $blocked[$loan['id']] = ['day' => $clash['day'], 'starts_at' => $clash['starts_at'], 'ends_at' => $clash['ends_at'], 'label' => $clash['label'], 'rule' => $clash['rule']];
            }
        }

        return $blocked;
    }

    /**
     * Un acuerdo visible para el actor en el periodo y la modalidad (y el campus del filtro, si hay) por un id que llega
     * del cliente; uno que no ve no existe.
     *
     * @throws ModelNotFoundException<InterdepartmentalAgreement>
     */
    public function findOrFail(Actor $actor, Term $term, Modality $modality, ?Campus $campus, string $id): InterdepartmentalAgreement
    {
        return KeyLookup::findOrFail($this->visible($actor, $term, $modality, $campus), $id);
    }

    /**
     * Cuántos acuerdos del periodo y la modalidad ve el actor en cada campus, por clave: la cifra de cada botón del filtro
     * de campus (maqueta U2, opción A).
     *
     * @return array<string, int>
     */
    public function campusCounts(Actor $actor, Term $term, Modality $modality): array
    {
        return $this->visible($actor, $term, $modality, null)
            ->join('campuses', 'campuses.id', '=', $this->place->campusIdColumn())
            ->groupBy('campuses.code')
            ->selectRaw('campuses.code, count(*) as total')
            ->toBase()
            ->pluck('total', 'code')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    /**
     * La fila de un acuerdo, sin la semana del salón: lo que alcanza para resumirlo.
     *
     * @return array<string, mixed>
     */
    public function row(InterdepartmentalAgreement $agreement): array
    {
        return $this->collapse($this->rows($this->request($agreement)), $agreement->getKey())[0];
    }

    /**
     * Los renglones de la solicitud de un préstamo (D9): los que comparten su `request_id` o, en los de antes, los del
     * mismo grupo, salón y departamentos sin `request_id`. Un grupo compartido va solo.
     *
     * @return EloquentCollection<int, InterdepartmentalAgreement>
     */
    public function request(InterdepartmentalAgreement $agreement): EloquentCollection
    {
        if ($agreement->kind !== AgreementKind::RoomLoan) {
            return new EloquentCollection([$agreement]);
        }

        return InterdepartmentalAgreement::query()
            ->where('kind', AgreementKind::RoomLoan->value)
            ->where('term_id', $agreement->term_id)
            ->when(
                $agreement->request_id !== null,
                fn (Builder $query) => $query->where('request_id', $agreement->request_id),
                fn (Builder $query) => $query->whereNull('request_id')
                    ->where('group_id', $agreement->group_id)
                    ->where('room_id', $agreement->room_id)
                    ->where('from_department_id', $agreement->from_department_id)
                    ->where('to_department_id', $agreement->to_department_id),
            )
            ->orderBy('day')
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * Junta en un renglón los días de una misma solicitud de préstamo (D9, «Acuerdos entre departamentos»): los que
     * comparten `request_id` y, los de antes del cambio (sin él), los del mismo grupo, salón y departamentos. El renglón
     * lleva la solicitud entera: `days` (un elemento por día con su estado), `when` («Lu Ma Mi Ju 13:00–14:00»),
     * `request_key` y el `status` de la solicitud (por decidir mientras algún día lo esté). El renglón representante es
     * el `$prefer` si está en la solicitud o, si no, el primer día por decidir; por eso un renglón de un solo día queda
     * como era. Los grupos compartidos no se juntan.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function collapse(array $rows, ?string $prefer = null): array
    {
        $groups = [];

        foreach ($rows as $row) {
            $key = $row['kind'] !== AgreementKind::RoomLoan ? 'one|'.$row['id']
                : ($row['request_id'] !== null ? 'req|'.$row['request_id'] : 'old|'.implode('|', [$row['group']['id'] ?? '', $row['room_id'], $row['from']['id'], $row['to']['id']]));
            $groups[$key][] = $row;
        }

        $out = [];

        foreach ($groups as $key => $members) {
            usort($members, fn (array $a, array $b): int => [$a['day'], $a['starts_at'], $a['id']] <=> [$b['day'], $b['starts_at'], $b['id']]);
            $proposed = array_values(array_filter($members, fn (array $member): bool => $member['status'] === AgreementStatus::Proposed));
            $chosen = collect($members)->first(fn (array $member): bool => $member['id'] === $prefer) ?? $proposed[0] ?? $members[0];
            $isLoan = $chosen['kind'] === AgreementKind::RoomLoan;

            $status = $proposed !== [] ? AgreementStatus::Proposed : $chosen['status'];

            if ($proposed === []) {
                $status = collect([AgreementStatus::Accepted, AgreementStatus::Rejected])->first(fn (AgreementStatus $wanted): bool => collect($members)->contains(fn (array $member): bool => $member['status'] === $wanted)) ?? $chosen['status'];
            }

            $sortKeys = array_column($proposed !== [] ? $proposed : $members, 'sortKey');

            $out[] = [
                ...$chosen,
                'status' => $status,
                'sortKey' => $proposed !== [] ? min($sortKeys) : max($sortKeys),
                'requested_at' => collect($members)->pluck('requested_at')->filter()->min() ?? $chosen['requested_at'],
                'request_key' => $key,
                'days' => $isLoan ? array_map(fn (array $member): array => [
                    'id' => $member['id'], 'day' => $member['day'], 'day_name' => $member['day_name'], 'day_short' => $member['day_short'],
                    'starts_at' => $member['starts_at'], 'ends_at' => $member['ends_at'], 'hours' => $member['hours'], 'status' => $member['status'],
                    'comment' => $member['comment'], 'decided_by' => $member['decided_by'], 'decided_at' => $member['decided_at'],
                    'cancelled_by' => $member['cancelled_by'], 'cancelled_at' => $member['cancelled_at'], 'room_cleared' => $member['room_cleared'],
                ], $members) : [],
                'when' => $isLoan ? self::when($members) : null,
            ];
        }

        return $out;
    }

    /**
     * «Lu Ma Mi Ju 13:00–14:00»: los días que comparten horas juntos y las horas una vez; si las horas difieren, un
     * trozo por horas separados por « · ».
     *
     * @param  list<array<string, mixed>>  $members
     */
    private static function when(array $members): string
    {
        $byHours = [];

        foreach ($members as $member) {
            $byHours[$member['hours']][] = self::DAYS[$member['day']] ?? $member['day_short'];
        }

        return collect($byHours)->map(fn (array $days, string $hours): string => implode(' ', array_unique($days)).' '.$hours)->implode(' · ');
    }

    /**
     * El detalle de un acuerdo para la página: sus datos y, en un préstamo, la semana del salón con el bloque
     * pedido y si choca con otro grupo o un bloqueo del salón (HC-02). En un grupo compartido, la semana del grupo
     * (`schedule`) y dónde está (`placement`): su semestre en el plan de la carrera dueña y en qué semestre lleva la
     * materia la carrera a la que se le abre el cupo, en cada plan suyo que la tiene.
     *
     * @return array<string, mixed>
     */
    public function detail(InterdepartmentalAgreement $agreement): array
    {
        $row = $this->row($agreement);
        $isLoan = $agreement->kind === AgreementKind::RoomLoan;
        $row['week'] = $isLoan ? $this->week($agreement) : null;
        $row['clash'] = $row['week']['clash'] ?? null;
        $group = $isLoan || $agreement->group_id === null ? null : Group::query()->with(['studyPlan' => fn (Relation $plan) => $plan->withTrashed(), 'ownerCareer' => fn (Relation $career) => $career->withTrashed()])->whereKey($agreement->group_id)->first();
        $row['schedule'] = $group === null ? null : $this->schedule($group, $agreement);
        $row['placement'] = $group === null ? null : $this->placement($group, $agreement);

        return $row;
    }

    /**
     * Los acuerdos del periodo y la modalidad (y del campus del filtro, si hay: el lugar de AgreementPlaceQuery, el del
     * salón en un préstamo y el del grupo en un grupo compartido) que el actor ve: `agreement.view` sobre la modalidad y
     * el departamento que lo pide o el que lo decide, sin el campus. El jefe ve y decide los de toda la modalidad de su
     * departamento, de cualquier campus: ningún jefe de departamento está limitado a un campus (M12).
     *
     * @return Builder<InterdepartmentalAgreement>
     */
    private function visible(Actor $actor, Term $term, Modality $modality, ?Campus $campus): Builder
    {
        $query = InterdepartmentalAgreement::query()
            ->where('interdepartmental_agreements.term_id', $term->getKey())
            ->where('interdepartmental_agreements.modality_id', $modality->getKey())
            ->when($campus !== null, fn (Builder $inCampus) => $this->place->in($inCampus, $campus));

        return $actor->constrain($query, AcademicLoadPermission::AgreementView, [
            'modality' => 'interdepartmental_agreements.modality_id',
            'unit' => fn (Builder $scoped, array $ids) => $scoped->where(fn (Builder $either) => $either
                ->whereIn('from_department_id', $ids)
                ->orWhereIn('to_department_id', $ids)),
        ]);
    }

    /**
     * @param  Builder<InterdepartmentalAgreement>  $query
     * @return Builder<InterdepartmentalAgreement>
     */
    private function search(Builder $query, string $term, Term $period, Modality $modality): Builder
    {
        return $query->where(fn (Builder $any) => $any
            ->orWhereHas('room', fn ($room) => TextSearch::apply($room->withTrashed(), ['code'], $term))
            ->orWhereHas('fromDepartment', fn ($department) => TextSearch::apply($department->withTrashed(), ['code', 'name'], $term))
            ->orWhereHas('toDepartment', fn ($department) => TextSearch::apply($department->withTrashed(), ['code', 'name'], $term))
            ->orWhereHas('career', fn ($career) => TextSearch::apply($career->withTrashed(), ['code', 'name'], $term))
            ->orWhereIn('group_id', Group::query()->select('groups.id')
                ->where('groups.term_id', $period->getKey())
                ->where('groups.modality_id', $modality->getKey())
                ->where(fn (Builder $group) => $group
                    ->orWhere(fn (Builder $code) => TextSearch::apply($code, ['groups.code'], $term))
                    ->orWhereHas('subject', fn ($subject) => TextSearch::apply($subject->withTrashed(), ['code', 'name'], $term)))));
    }

    /**
     * Las filas de la lista, con lo que hace falta de grupos, departamentos, carrera, salón y personas en un número
     * fijo de consultas.
     *
     * @param  EloquentCollection<int, InterdepartmentalAgreement>  $agreements
     * @return list<array<string, mixed>>
     */
    private function rows(EloquentCollection $agreements): array
    {
        $trashed = fn (Relation $relation) => $relation->withTrashed();
        $agreements->load([
            'room' => $trashed, 'career' => $trashed, 'fromDepartment' => $trashed, 'toDepartment' => $trashed,
            'campus' => $trashed, 'requester', 'decider', 'canceller',
        ]);
        $groups = Group::query()
            ->whereIn('id', $agreements->pluck('group_id')->filter()->all())
            ->with(['subject' => $trashed, 'campus' => $trashed, 'teacher' => $trashed])
            ->get()
            ->keyBy('id');

        $closedLoans = $agreements->filter(fn (InterdepartmentalAgreement $agreement): bool => $agreement->kind === AgreementKind::RoomLoan
            && in_array($agreement->status, [AgreementStatus::Rejected, AgreementStatus::Cancelled], true));
        $cleared = $closedLoans->isEmpty() ? [] : Activity::query()
            ->where('subject_type', (new Group)->getMorphClass())
            ->whereIn('subject_id', $closedLoans->pluck('group_id')->unique()->all())
            ->whereIn('event', [RejectRoomLoan::EVENT, CancelRoomLoan::EVENT])
            ->get()
            ->map(fn (Activity $entry): ?string => $entry->properties['agreement_id'] ?? null)
            ->all();

        return $agreements->map(function (InterdepartmentalAgreement $agreement) use ($groups, $cleared): array {
            $group = $groups->get($agreement->group_id);
            $closedAt = $agreement->cancelled_at ?? $agreement->decided_at;

            return [
                'id' => $agreement->getKey(),
                'request_id' => $agreement->request_id,
                'kind' => $agreement->kind,
                'status' => $agreement->status,
                'room' => $agreement->room?->code,
                'room_id' => $agreement->room_id,
                'term_id' => $agreement->term_id,
                'campus' => ($place = $this->place->campusOf($agreement, $group)) === null ? null : ['id' => $place->getKey(), 'code' => $place->code, 'name' => $place->name],
                'day' => $agreement->day,
                'starts_at' => $agreement->starts_at === null ? null : substr($agreement->starts_at, 0, 5),
                'ends_at' => $agreement->ends_at === null ? null : substr($agreement->ends_at, 0, 5),
                'hours' => $agreement->starts_at === null ? null : Minutes::labelOf($agreement->starts_at).'–'.Minutes::labelOf($agreement->ends_at),
                'day_name' => $agreement->day === null ? null : Minutes::dayLabel($agreement->day),
                'day_short' => $agreement->day === null ? null : Minutes::dayLabel($agreement->day, short: true),
                'group' => $group === null ? null : [
                    'id' => $group->getKey(),
                    'code' => $group->code,
                    'subject_id' => $group->subject_id,
                    'subject_code' => $group->subject->code,
                    'subject_name' => $group->subject->name,
                    'teacher_id' => $group->teacher_id,
                    'teacher_name' => $group->teacher?->name,
                    'label' => "{$group->subject->code} {$group->code}",
                ],
                'from' => ['id' => $agreement->from_department_id, 'code' => $agreement->fromDepartment->code, 'name' => $agreement->fromDepartment->name],
                'to' => ['id' => $agreement->to_department_id, 'code' => $agreement->toDepartment->code, 'name' => $agreement->toDepartment->name],
                'career' => $agreement->career === null ? null : ['code' => $agreement->career->code, 'name' => $agreement->career->name],
                'seats' => $agreement->max_seats,
                'requested_by' => $agreement->requester?->name,
                'requested_at' => $agreement->created_at,
                'decided_by' => $agreement->decider?->name,
                'decided_at' => $agreement->decided_at,
                'cancelled_by' => $agreement->canceller?->name,
                'cancelled_at' => $agreement->cancelled_at,
                'comment' => $agreement->comment,
                'room_cleared' => in_array($agreement->getKey(), $cleared, true),
                'sortKey' => ($closedAt ?? $agreement->created_at)?->format('Y-m-d H:i:s.u'),
            ];
        })->all();
    }

    /**
     * La semana del salón con lo que ya tiene y el bloque pedido.
     *
     * @return array{
     *     hours: list<int>,
     *     days: list<int>,
     *     day_labels: array<int, string>,
     *     busy: list<array{day: int, starts_at: string, ends_at: string, label: string, rule: string}>,
     *     requested: array{day: int, starts_at: string, ends_at: string},
     *     clash: ?array{day: int, starts_at: string, ends_at: string, label: string, rule: string},
     * }
     */
    private function week(InterdepartmentalAgreement $agreement): array
    {
        $room = $agreement->room()->withTrashed()->firstOrFail();
        $term = KeyLookup::findOrFail(Term::query(), $agreement->term_id);
        $schedule = $this->rooms->for($room, $term);

        $busy = [];

        foreach ($schedule['sessions'] as $session) {
            if ($session['group_id'] === $agreement->group_id) {
                continue;
            }

            $busy[] = ['room_id' => $room->id, 'term_id' => $term->id, 'group_id' => $session['group_id'], 'day' => $session['day'], 'starts_at' => $session['starts_at'], 'ends_at' => $session['ends_at'], 'label' => "{$session['subject_code']} {$session['group_code']}", 'rule' => 'HC-02'];
        }

        foreach ($schedule['blocks'] as $block) {
            $busy[] = ['room_id' => $room->id, 'term_id' => $block['all_terms'] ? null : $term->id, 'group_id' => null, 'day' => $block['day'], 'starts_at' => $block['starts_at'], 'ends_at' => $block['ends_at'], 'label' => $block['reason'] === '' ? 'Bloqueado' : $block['reason'], 'rule' => 'HC-11'];
        }

        $requested = ['day' => (int) $agreement->day, 'starts_at' => substr($agreement->starts_at, 0, 5), 'ends_at' => substr($agreement->ends_at, 0, 5)];
        $slot = $this->free->clash($this->free->loanOf($agreement), $busy);
        $clash = $slot === null ? null : ['day' => $slot['day'], 'starts_at' => $slot['starts_at'], 'ends_at' => $slot['ends_at'], 'label' => $slot['label'], 'rule' => $slot['rule']];
        $busy = array_map(fn (array $slot): array => ['day' => $slot['day'], 'starts_at' => $slot['starts_at'], 'ends_at' => $slot['ends_at'], 'label' => $slot['label'], 'rule' => $slot['rule']], $busy);

        return [...$this->frame($this->modalityOf($agreement), [$requested, ...$busy]), 'busy' => $busy, 'requested' => $requested, 'clash' => $clash];
    }

    /**
     * Las sesiones del grupo de un grupo compartido, en la misma cuadrícula de la semana de un préstamo.
     *
     * @return array{hours: list<int>, days: list<int>, day_labels: array<int, string>, sessions: list<array{day: int, starts_at: string, ends_at: string, hours: string, room: ?string}>}
     */
    private function schedule(Group $group, InterdepartmentalAgreement $agreement): array
    {
        $sessions = GroupSession::query()
            ->where('group_id', $group->id)
            ->where('is_active', true)
            ->with(['room' => fn (Relation $room) => $room->withTrashed()])
            ->orderBy('day')
            ->orderBy('starts_at')
            ->get()
            ->map(fn (GroupSession $session): array => [
                'day' => (int) $session->day,
                'starts_at' => Minutes::clock($session->starts_at),
                'ends_at' => Minutes::clock($session->ends_at),
                'hours' => Minutes::labelOf($session->starts_at).'–'.Minutes::labelOf($session->ends_at),
                'room' => $session->room?->code,
                'room_id' => $session->room_id,
            ])
            ->all();

        return [...$this->frame($this->modalityOf($agreement), $sessions), 'sessions' => $sessions];
    }

    /**
     * Dónde está el grupo: su semestre y el plan de la carrera dueña, y los semestres en que la carrera del cupo lleva
     * la materia en sus planes vigentes (en uso y sin borrar, CV20), del plan actual al más viejo.
     *
     * @return array{semester: int, plan: string, owner: string, career: list<array{plan: string, semester: int}>}
     */
    private function placement(Group $group, InterdepartmentalAgreement $agreement): array
    {
        $career = $agreement->career_id === null ? [] : StudyPlanSubject::query()
            ->join('study_plans', 'study_plans.id', '=', 'study_plan_subjects.study_plan_id')
            ->where('study_plans.career_id', $agreement->career_id)
            ->whereIn('study_plans.id', $this->plansInUse->query())
            ->whereNull('study_plans.deleted_at')
            ->where('study_plan_subjects.subject_id', $group->subject_id)
            ->orderByDesc('study_plans.is_current')
            ->orderBy('study_plans.code')
            ->toBase()
            ->get(['study_plans.code as plan', 'study_plan_subjects.semester'])
            ->map(fn (object $row): array => ['plan' => (string) $row->plan, 'semester' => (int) $row->semester])
            ->all();

        return ['semester' => (int) $group->semester, 'plan' => (string) $group->studyPlan?->code, 'owner' => (string) $group->ownerCareer?->code, 'career' => $career];
    }

    private function modalityOf(InterdepartmentalAgreement $agreement): Modality
    {
        return KeyLookup::findOrFail(Modality::query()->withTrashed(), $agreement->modality_id);
    }

    /**
     * Las horas y los días de una mini semana: los del perfil de la modalidad del acuerdo, extendidos a lo que se pinta
     * fuera de ellos.
     *
     * @param  list<array{day: int, starts_at: string, ends_at: string}>  $slots
     * @return array{hours: list<int>, days: list<int>, day_labels: array<int, string>}
     */
    private function frame(Modality $modality, array $slots): array
    {
        $profile = $modality->profile;
        $starts = [Minutes::of($profile->dayStart), ...array_map(fn (array $slot): int => Minutes::of($slot['starts_at']), $slots)];
        $ends = [Minutes::of($profile->dayEnd), ...array_map(fn (array $slot): int => Minutes::of($slot['ends_at']), $slots)];
        $first = intdiv(min($starts), 60);
        $last = (int) ceil(max($ends) / 60);
        $days = collect([...$profile->days, ...array_column($slots, 'day')])->unique()->sort()->values()->all();

        return [
            'hours' => range($first, $last - 1),
            'days' => $days,
            'day_labels' => collect($days)->mapWithKeys(fn (int $day): array => [$day => Minutes::dayLabel($day, short: true)])->all(),
        ];
    }
}
