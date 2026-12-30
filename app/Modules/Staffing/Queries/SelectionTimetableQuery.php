<?php

namespace App\Modules\Staffing\Queries;

use App\Modules\Academic\Models\Subject;
use App\Modules\Academic\Queries\EquivalentSubjectsQuery;
use App\Modules\Academic\Rules\SubjectTeacherHours;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Enums\ConflictRuleFamily;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Enums\PositionKind;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Faculty\Models\TeacherSubjectHistory;
use App\Modules\Faculty\Models\TeacherSubjectQualification;
use App\Modules\Scheduling\Enums\GroupStatus;
use App\Modules\Scheduling\Enums\SessionKind;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Validation\Minutes;
use App\Modules\Scheduling\Validation\ScheduleValidator;
use App\Modules\Scheduling\Validation\Violation;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Rules\AdministrativeCap;
use App\Modules\Staffing\Rules\ScheduleSummary;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * El horario de la orden de selección (tarea 1.33, diseño 6.4 y maqueta A «Franjas por hora»): los grupos de las
 * cargas incluidas (SelectionGroupsQuery) por día y hora, con lo que el docente necesita para elegir: si es suyo, si
 * le choca con lo que ya tiene en el periodo (HC-01, de cualquier carga o campus), si la materia está en su experiencia académica o en
 * su historial, sus horas contra su base (SEL-05) y el turno de ahora (SelectionTurnQuery, con la hora que se le da).
 * La experiencia cuenta también por una materia equivalente (EquivalentSubjectsQuery, EXP-02 y EXP-03); `profile_via` dice
 * su clave (EXP-06). Sin docente (la jefatura sin renglón en la cola) no hay «tuyo», choques ni experiencia académica. El periodo es el de la selección,
 * no el de la credencial. Un número constante de consultas, sin importar los grupos.
 *
 * `cells` va por sesión con llave `"{día}|{H:i}"`; strips() lo junta en un renglón por hora con los días de cada grupo
 * como marcas, que es lo que pinta la pantalla.
 *
 * @phpstan-type Cell array{group_id: string, subject_code: string, subject_name: string, group_code: string, capacity: int, required_space: string, teacher: ?string, taken: bool, mine: bool, prior: bool, subject_id: ?string, room: ?string, in_profile: bool, profile_via: ?string, clashes: bool, clash_with: ?string, teacher_id: ?string, semester: ?int, hours: int, department_id: ?string, modality_id: ?string, campus_id: ?string, ends_at: string}
 */
final class SelectionTimetableQuery
{
    /** La primera hora del horario y la hora en que acaba el último renglón (decisión del usuario: de 7:00 a 21:00). */
    public const int FIRST_HOUR = 7;

    public const int LAST_HOUR = 21;

    public function __construct(
        private readonly SelectionGroupsQuery $groups,
        private readonly SelectionTurnQuery $turns,
        private readonly TeachingTargetQuery $targets,
        private readonly EquivalentSubjectsQuery $equivalents,
    ) {}

    /**
     * Las selecciones que se muestran en el horario: las vivas (cualquier periodo) y, de cada departamento y modalidad
     * sin una viva, la última terminada del periodo de carga `$term` (decisión 8: lo que siga sin resolver lo asignan a
     * mano el jefe o el JPD, desde este horario). Las vivas van primero. Quién ve cada una lo decide SelectionPolicy::view.
     * Una consulta.
     *
     * @return Collection<int, Selection>
     */
    public function onScreen(?Term $term): Collection
    {
        $selections = Selection::query()
            ->where(fn (Builder $query) => $query
                ->whereIn('status', array_map(fn (SelectionStatus $status): string => $status->value, SelectionStatus::live()))
                ->when($term !== null, fn (Builder $query) => $query->orWhere(fn (Builder $finished) => $finished
                    ->where('status', SelectionStatus::Finished->value)
                    ->where('term_id', $term->getKey()))))
            ->with(['department:id,code,name', 'term:id,code,name', 'modality:id,code,name'])
            ->orderBy('starts_at')
            ->get();

        [$live, $finished] = $selections->partition(fn (Selection $selection): bool => $selection->status->isLive());
        $scope = fn (Selection $selection): string => "{$selection->department_id}|{$selection->modality_id}";
        $liveScopes = $live->map($scope)->all();
        $finished = $finished
            ->sortByDesc(fn (Selection $selection): int => $selection->finished_at?->getTimestamp() ?? 0)
            ->unique($scope)
            ->reject(fn (Selection $selection): bool => in_array($scope($selection), $liveScopes, true));

        return new Collection([...$live->values()->all(), ...$finished->values()->all()]);
    }

    /**
     * Si el «Orden de selección» de «Mi espacio» es una entrada para quien está en el contexto: ve las selecciones de sus
     * departamentos y no es docente con oferta ni quien las maneja (ellos llegan por «Oferta» y por «Administración»).
     * Lo usan el menú y la franja de «Validar la carga».
     */
    public function isLinkFor(Actor $context): bool
    {
        return $context->allowsAny(StaffingPermission::SelectionView)
            && ! $context->allowsAny(StaffingPermission::OfferView)
            && ! $context->allowsAny(StaffingPermission::SelectionManage);
    }

    /**
     * Si hay una selección a la vista que el usuario del contexto puede ver (onScreen del periodo de su carga). Lo usan
     * el menú (la entrada sale marcada si no) y la franja de «Validar la carga».
     */
    public function hasOneInViewFor(Actor $context): bool
    {
        $gate = Gate::forUser($context->user());

        return $this->onScreen($context->loadTerm())->contains(fn (Selection $selection): bool => $gate->allows('view', $selection));
    }

    /**
     * Si hay una orden de selección viva (publicada o en curso) que el usuario del contexto puede ver. Sin ella, «Oferta
     * Académica» sale en gris en el menú del docente (MN-13).
     */
    public function hasLiveFor(Actor $context): bool
    {
        $gate = Gate::forUser($context->user());

        return Selection::query()
            ->whereIn('status', array_map(fn (SelectionStatus $status): string => $status->value, SelectionStatus::live()))
            ->get()
            ->contains(fn (Selection $selection): bool => $gate->allows('view', $selection));
    }

    /**
     * Una selección que el horario puede mostrar (viva o terminada) por su id del cliente, o null: no un borrador ni una
     * cancelada.
     */
    public function shownSelection(string $id): ?Selection
    {
        $selection = KeyLookup::find(Selection::query()->with(['department:id,code,name', 'term:id,code,name', 'modality:id,code,name']), $id);

        return $selection !== null && ($selection->status->isLive() || $selection->status === SelectionStatus::Finished) ? $selection : null;
    }

    /**
     * La ficha de docente activa del usuario de la sesión: el docente que elige sale siempre de ahí, nunca del
     * navegador.
     */
    public function activeTeacherOf(User $user): ?Teacher
    {
        return Teacher::query()->where('user_id', $user->getKey())->where('is_active', true)->first();
    }

    public function entryOf(Selection $selection, Teacher $teacher): ?SelectionEntry
    {
        return SelectionEntry::query()->where('selection_id', $selection->getKey())->where('teacher_id', $teacher->getKey())->first();
    }

    /**
     * Los renglones del docente en varias selecciones, por id de selección, en una consulta.
     *
     * @param  Collection<int, Selection>  $selections
     * @return BaseCollection<string, SelectionEntry>
     */
    public function entriesOf(Collection $selections, Teacher $teacher): BaseCollection
    {
        return SelectionEntry::query()
            ->whereIn('selection_id', $selections->modelKeys())
            ->where('teacher_id', $teacher->getKey())
            ->get()
            ->keyBy('selection_id')
            ->toBase();
    }

    /**
     * Un grupo de la selección por su id del cliente, o null si no es de sus cargas incluidas.
     */
    public function group(Selection $selection, string $id): ?Group
    {
        return KeyLookup::find($this->groups->of($selection), $id);
    }

    /**
     * Un docente de la cola de la selección por su id del cliente, o null: la jefatura asigna a mano solo a quien está
     * en el orden.
     */
    public function queueTeacher(Selection $selection, string $id): ?Teacher
    {
        return KeyLookup::find(Teacher::query()->whereIn('id', SelectionEntry::query()->where('selection_id', $selection->getKey())->select('teacher_id')), $id);
    }

    /**
     * Un salón por su id del cliente, o null. Si se puede elegir lo deciden SelectionRoomOptionsQuery y las Actions.
     */
    public function room(string $id): ?Room
    {
        return KeyLookup::find(Room::query(), $id);
    }

    /**
     * Las sesiones del grupo que llevan salón (todas menos las virtuales): un salón por grupo, como PickSelectionGroup.
     *
     * @return list<string>
     */
    public function roomSessionIds(Group $group): array
    {
        return GroupSession::query()->where('group_id', $group->getKey())->where('kind', '!=', SessionKind::Virtual->value)->pluck('id')->all();
    }

    /**
     * Los avisos de salón del grupo con lo que tiene ahora (HC-05 cupo, HC-06 tipo, HC-11 bloqueo): AssignSessionRoom
     * guarda el salón y los deja marcados; la jefatura los ve al asignar a mano.
     *
     * @return list<string>
     */
    public function roomWarnings(Group $group): array
    {
        $validator = app(ScheduleValidator::class);
        $validator->forget();

        return array_values(array_unique(array_map(
            fn (Violation $violation): string => $violation->message,
            array_filter($validator->validateGroup($group->fresh())->violations(), fn (Violation $violation): bool => self::isRoomWarning($violation->rule)),
        )));
    }

    /**
     * Una regla de salón del catálogo sin candado físico (HC-02 es duro y no un aviso): sale de la familia, no de una lista.
     */
    private static function isRoomWarning(string $rule): bool
    {
        return ConflictRuleCatalog::has($rule)
            && ConflictRuleCatalog::get($rule)->family === ConflictRuleFamily::Rooms
            && ConflictRuleCatalog::get($rule)->lock?->kind !== 'physical';
    }

    /**
     * Las horas del docente en la selección y su base (SEL-05), para «Con este grupo llevarías…».
     *
     * @return array{hours: int, base: int, administrative: ?int}
     */
    public function hoursOf(Selection $selection, SelectionEntry $entry): array
    {
        $hours = (int) $this->groups->of($selection)
            ->where('groups.teacher_id', $entry->teacher_id)
            ->join('subjects', 'subjects.id', '=', 'groups.subject_id')
            ->sum(DB::raw(SubjectTeacherHours::SQL));

        return ['hours' => $hours, 'base' => $this->baseOf($selection, $entry), 'administrative' => $this->administrativeOf($selection, $entry)];
    }

    /**
     * `$entry` es el renglón del docente si quien llama ya lo tiene (la pantalla lo busca una vez por refresco); si no,
     * se busca aquí. `$reveals` dice, por grupo, si quien mira puede ver el nombre de su docente (la jefatura que asigna);
     * sin él, el nombre no sale de la consulta (SEL-05: el docente solo sabe que ya fue asignado).
     *
     * @param  (Closure(Group): bool)|null  $reveals
     * @return array{days: list<int>, hours: list<string>, cells: array<string, list<Cell>>, my_hours: int, base_hours: int, administrative_hours: ?int, administrative_cap: int, my_groups: list<array<string, mixed>>, groups: int, free: int, turn: array<string, mixed>}
     */
    public function forTeacher(Selection $selection, ?Teacher $teacher, CarbonImmutable $now, ?SelectionEntry $entry = null, ?Closure $reveals = null): array
    {
        $entry ??= $teacher === null ? null : $this->entryOf($selection, $teacher);
        $groups = $this->load($this->groups->of($selection));
        $context = $this->teacherContext($selection, $teacher, $groups->pluck('subject_id')->all());
        $prior = $this->priorTeachers($selection);
        $cells = [];
        $days = [1, 2, 3, 4, 5];
        $hours = range(self::FIRST_HOUR, self::LAST_HOUR - 1);
        $mine = [];

        foreach ($groups as $group) {
            $card = $this->describe($group, $teacher, $context, $reveals !== null && $reveals($group), $prior);

            if ($card['mine']) {
                $mine[] = $this->summary($group, $card);
            }

            foreach ($group->sessions as $session) {
                $start = Minutes::clock($session->starts_at);
                $cells["{$session->day}|{$start}"][] = $card + ['room' => $session->room?->code, 'ends_at' => Minutes::clock($session->ends_at)];
                $days[] = $session->day;
                $hours[] = intdiv(Minutes::of($session->starts_at), 60);
            }
        }

        $days = array_values(array_unique($days));
        $hours = array_values(array_unique($hours));
        sort($days);
        sort($hours);
        ksort($cells, SORT_NATURAL);
        // Su carga en el orden del día: de la clase más temprana a la más tarde.
        usort($mine, fn (array $a, array $b): int => [$a['starts'], $a['subject_code'], $a['group_code']] <=> [$b['starts'], $b['subject_code'], $b['group_code']]);

        return [
            'days' => $days,
            'hours' => array_map(fn (int $hour): string => sprintf('%02d:00', $hour), $hours),
            'cells' => $cells,
            'my_hours' => array_sum(array_column($mine, 'hours')),
            'base_hours' => $entry === null ? 0 : $this->baseOf($selection, $entry),
            // PL-03: las horas administrativas de quien tiene plaza administrativa (sin banda), o null.
            'administrative_hours' => $entry === null ? null : $this->administrativeOf($selection, $entry),
            'administrative_cap' => AdministrativeCap::current(),
            // A2: con plaza de carrera, pasar la banda pide oficio de conformidad y no es de honorarios.
            'career_plaza' => $entry !== null && $this->careerOf($selection, $entry),
            'my_groups' => $mine,
            'groups' => $groups->count(),
            'free' => $groups->whereNull('teacher_id')->count(),
            'turn' => $this->turn($selection, $entry, $now),
        ];
    }

    /**
     * Un grupo de la selección como lo ve el docente (o la jefatura, sin docente), para el drawer: los datos de su ficha,
     * su horario, sus días y su salón.
     *
     * @return array<string, mixed>
     */
    public function card(Selection $selection, Group $group, ?Teacher $teacher, bool $reveal = false): array
    {
        $group = $this->load(Group::query()->whereKey($group->getKey()))->firstOrFail();
        $card = $this->describe($group, $teacher, $this->teacherContext($selection, $teacher, [$group->subject_id]), $reveal, $this->priorTeachers($selection));
        $sessions = $group->sessions;

        return $card + $this->summary($group, $card) + [
            'days' => $sessions->pluck('day')->unique()->sort()->values()->all(),
            'department' => $group->teachingDepartmentId() === $selection->department_id ? null : ($group->teachingDepartment ?? $group->department)?->name,
        ];
    }

    /**
     * Los docentes de la cola para «Asignar a…» de la jefatura, en el orden de selección: sus horas en la selección
     * contra su base y con cuál de sus grupos del periodo le choca este (HC-01; no veta en la lista, lo veta
     * AssignTeacher). `$order` es SelectionOrderQuery::forSelection().
     *
     * @param  list<array<string, mixed>>  $order
     * @return list<array{teacher_id: string, position: int, name: string, tier_label: ?string, hours: int, base_hours: int, administrative_hours: ?int, status: string, in_turn: bool, clash_with: ?string}>
     */
    public function candidates(Selection $selection, Group $group, array $order): array
    {
        $order = array_values(array_filter($order, fn (array $row): bool => $row['teacher_id'] !== null));
        $ids = array_column($order, 'teacher_id');
        $hours = $this->groups->of($selection)
            ->whereIn('groups.teacher_id', $ids)
            ->join('subjects', 'subjects.id', '=', 'groups.subject_id')
            ->groupBy('groups.teacher_id')
            ->selectRaw('groups.teacher_id, sum('.SubjectTeacherHours::SQL.') as hours')
            ->toBase()
            ->pluck('hours', 'teacher_id');
        $targets = $this->targets->forTerm($this->term($selection), array_column(array_map(fn (array $row): array => ['id' => $row['teacher_id'], 'csv' => (int) $row['base_hours']], $order), 'csv', 'id'));
        $administrative = $this->targets->administrativeForTerm($this->term($selection), $ids);
        $clashes = $this->clashesFor($selection, $group, $ids);

        return array_map(fn (array $row): array => [
            'teacher_id' => $row['teacher_id'],
            'position' => $row['position'],
            'name' => $row['name'],
            'tier_label' => $row['tier_label'],
            'hours' => (int) ($hours[$row['teacher_id']] ?? 0),
            'base_hours' => $targets[$row['teacher_id']] ?? 0,
            'administrative_hours' => $administrative[$row['teacher_id']] ?? null,
            'status' => $row['status'],
            'in_turn' => $row['in_turn'],
            'clash_with' => $clashes[$row['teacher_id']] ?? null,
        ], $order);
    }

    /**
     * La maqueta A: un renglón por hora, de FIRST_HOUR a LAST_HOUR (y las horas de fuera que tengan grupos), con los
     * grupos que empiezan a esa hora como fichas; los días de cada ficha son los de sus sesiones a esa hora, y sus
     * salones, los de esas sesiones. Las fichas van por grupo y materia.
     *
     * @param  array{hours: list<string>, cells: array<string, list<array<string, mixed>>>}  $timetable
     * @return list<array{hour: string, until: string, groups: list<array<string, mixed>>, free: int, mine: bool}>
     */
    public static function strips(array $timetable): array
    {
        $byHour = [];

        foreach ($timetable['cells'] as $key => $items) {
            [$day, $start] = explode('|', $key);
            $hour = substr($start, 0, 2).':00';

            foreach ($items as $item) {
                $card = $byHour[$hour][$item['group_id']] ?? $item + ['days' => [], 'rooms' => [], 'starts_at' => $start];
                $card['days'][] = (int) $day;
                $card['rooms'][] = $item['room'];
                $card['starts_at'] = min($card['starts_at'], $start);
                $card['ends_at'] = max($card['ends_at'], $item['ends_at']);
                $byHour[$hour][$item['group_id']] = $card;
            }
        }

        return array_map(function (string $hour) use ($byHour): array {
            $until = sprintf('%02d:00', (int) substr($hour, 0, 2) + 1);
            $cards = array_map(function (array $card) use ($hour, $until): array {
                $card['days'] = array_values(array_unique($card['days']));
                sort($card['days']);
                $card['rooms'] = array_values(array_unique(array_filter($card['rooms'])));
                $card['time'] = $card['starts_at'] === $hour && $card['ends_at'] === $until ? null : Minutes::labelOf($card['starts_at']).'–'.Minutes::labelOf($card['ends_at']);
                unset($card['room']);

                return $card;
            }, array_values($byHour[$hour] ?? []));

            usort($cards, fn (array $a, array $b): int => strnatcmp($a['group_code'], $b['group_code']) ?: strcmp($a['subject_code'], $b['subject_code']));

            return [
                'hour' => $hour,
                'until' => $until,
                'groups' => $cards,
                'free' => count(array_filter($cards, fn (array $card): bool => ! $card['taken'])),
                'mine' => in_array(true, array_column($cards, 'mine'), true),
            ];
        }, $timetable['hours']);
    }

    /**
     * Los grupos con lo que pinta la ficha, en tres consultas.
     *
     * @param  Builder<Group>  $query
     * @return Collection<int, Group>
     */
    private function load(Builder $query): Collection
    {
        return $query
            ->with([
                'subject' => fn ($subject) => $subject->withTrashed()->select(['id', 'code', 'name', 'theory_hours', 'practice_hours', 'required_space', 'counts_teacher_hours']),
                'teacher' => fn ($teacher) => $teacher->withTrashed()->select(['id', 'name']),
                'department:id,name',
                'sessions' => fn ($sessions) => $sessions->whereNotNull('starts_at')->whereNotNull('ends_at')->orderBy('day')->orderBy('starts_at')->with('room:id,code'),
            ])
            ->get();
    }

    /**
     * Lo del docente que se cruza con cada ficha: de las materias de las fichas, las que están en su experiencia académica
     * o su historial, por ellas mismas (null) o por la clave de una equivalente (EXP-06), y sus sesiones del periodo (de
     * cualquier carga, modalidad o campus) para HC-01.
     *
     * @param  list<string>  $subjectIds  las materias de las fichas
     * @return array{profile: array<string, ?string>, own: BaseCollection<int, object>}
     */
    private function teacherContext(Selection $selection, ?Teacher $teacher, array $subjectIds): array
    {
        if ($teacher === null) {
            return ['profile' => [], 'own' => collect()];
        }

        $known = TeacherSubjectQualification::query()->where('teacher_id', $teacher->getKey())->pluck('subject_id')
            ->merge(TeacherSubjectHistory::query()->where('teacher_id', $teacher->getKey())->distinct()->pluck('subject_id'))
            ->filter()
            ->mapWithKeys(fn (string $id): array => [$id => true])
            ->all();
        $profile = [];

        foreach ($this->equivalents->for($subjectIds) as $subjectId => $equivalents) {
            $match = isset($known[$subjectId]) ? $subjectId : array_find_key($equivalents, fn ($origin, string $id): bool => isset($known[$id]));

            if ($match !== null) {
                $profile[$subjectId] = $match === $subjectId ? null : $match;
            }
        }

        $via = array_values(array_filter($profile));
        $codes = $via === [] ? collect() : Subject::query()->withTrashed()->whereIn('id', $via)->pluck('code', 'id');
        $profile = array_map(fn (?string $id): ?string => $id === null ? null : $codes[$id] ?? null, $profile);

        $own = GroupSession::query()
            ->join('groups', 'groups.id', '=', 'group_sessions.group_id')
            ->join('subjects', 'subjects.id', '=', 'groups.subject_id')
            ->where('groups.term_id', $selection->term_id)
            ->where('groups.teacher_id', $teacher->getKey())
            ->where('groups.status', '<>', GroupStatus::Cancelled->value)
            ->whereNotNull('group_sessions.starts_at')
            ->whereNotNull('group_sessions.ends_at')
            ->toBase()
            ->get(['group_sessions.group_id', 'group_sessions.day', 'group_sessions.starts_at', 'group_sessions.ends_at', 'groups.code', 'subjects.code as subject_code']);

        return ['profile' => $profile, 'own' => $own];
    }

    /**
     * Los docentes de la selección que ya traen sus grupos por elección previa (SEL-16): sus grupos dicen «Elección
     * previa» en lugar de «Asignado» (LV-01), sin decir de quién son (SEL-05).
     *
     * @return array<string, true>
     */
    private function priorTeachers(Selection $selection): array
    {
        return SelectionEntry::query()
            ->where('selection_id', $selection->getKey())
            ->whereNotNull('prior_choice_at')
            ->whereNotNull('teacher_id')
            ->pluck('teacher_id')
            ->mapWithKeys(fn (string $id): array => [$id => true])
            ->all();
    }

    /**
     * @param  array{profile: array<string, ?string>, own: BaseCollection<int, object>}  $context
     * @param  array<string, true>  $prior
     * @return array<string, mixed>
     */
    private function describe(Group $group, ?Teacher $teacher, array $context, bool $reveal, array $prior = []): array
    {
        $mine = $teacher !== null && $group->teacher_id === $teacher->getKey();
        $clash = $teacher === null || $mine ? null : $context['own']->first(fn (object $own): bool => $own->group_id !== $group->id
            && $group->sessions->contains(fn (GroupSession $session): bool => (int) $own->day === $session->day
                && Minutes::overlap(Minutes::of($session->starts_at), Minutes::of($session->ends_at), Minutes::of($own->starts_at), Minutes::of($own->ends_at))));

        return [
            'group_id' => $group->id,
            'subject_code' => (string) $group->subject?->code,
            'subject_name' => (string) $group->subject?->name,
            'group_code' => $group->code,
            'capacity' => (int) $group->capacity,
            'required_space' => $group->subject?->required_space?->value ?? 'aula',
            'teacher' => $reveal ? $group->teacher?->name : null,
            'taken' => $group->teacher_id !== null,
            'mine' => $mine,
            // LV-01: el grupo lo trae su docente por elección previa (SEL-16).
            'prior' => $group->teacher_id !== null && isset($prior[$group->teacher_id]),
            'subject_id' => $group->subject_id,
            'in_profile' => $teacher === null || array_key_exists($group->subject_id, $context['profile']),
            'profile_via' => $context['profile'][$group->subject_id] ?? null,
            'clashes' => $clash !== null,
            'clash_with' => $clash === null ? null : "{$clash->subject_code} {$clash->code}",
            'teacher_id' => $reveal ? $group->teacher_id : null,
            'semester' => $group->semester,
            'hours' => (int) ($group->subject?->theory_hours ?? 0) + (int) ($group->subject?->practice_hours ?? 0),
            // Las que le cuenta al docente en su banda (PL-02): las de la materia, o 0 si no cuenta en su carga (tutorías).
            'teacher_hours' => (int) ($group->subject?->teacher_hours ?? 0),
            'counts_teacher_hours' => (bool) ($group->subject?->counts_teacher_hours ?? true),
            'department_id' => $group->teachingDepartmentId(),
            'modality_id' => $group->modality_id,
            'campus_id' => $group->campus_id,
        ];
    }

    /**
     * Lo que dice «Terminar mi carga» de un grupo: su horario en una línea, sus salones y el minuto del día en que
     * empieza su primera clase (`starts`, para ordenar; un grupo sin sesiones va al final).
     *
     * @param  array<string, mixed>  $card
     * @return array{group_id: string, subject_code: string, group_code: string, subject_name: string, schedule: string, rooms: list<string>, room_refs: list<array{id: string, code: string}>, hours: int, starts: int}
     */
    private function summary(Group $group, array $card): array
    {
        $sessions = $group->sessions;
        $rooms = $sessions->map(fn (GroupSession $session): ?Room => $session->room)->filter()->unique('id')->values();

        return [
            'group_id' => $group->id,
            'subject_code' => $card['subject_code'],
            'group_code' => $card['group_code'],
            'subject_name' => $card['subject_name'],
            'schedule' => ScheduleSummary::of($sessions->map(fn (GroupSession $session): array => ['day' => $session->day, 'starts_at' => $session->starts_at, 'ends_at' => $session->ends_at]))->label(),
            'rooms' => $sessions->map(fn (GroupSession $session): ?string => $session->room?->code)->filter()->unique()->values()->all(),
            // Los salones con su id para enlazarlos al mapa (LV-02).
            'room_refs' => $rooms->map(fn (Room $room): array => ['id' => $room->id, 'code' => $room->code])->all(),
            'hours' => $card['hours'],
            'starts' => $sessions->min(fn (GroupSession $session): int => Minutes::of($session->starts_at)) ?? PHP_INT_MAX,
        ];
    }

    /**
     * Las horas frente a grupo del docente (SEL-05, PL-01): las de sus plazas en Nexus al inicio del periodo o, si no
     * tiene, las que salen de las horas de su renglón del CSV.
     */
    private function baseOf(Selection $selection, SelectionEntry $entry): int
    {
        return $this->targets->forTerm($this->term($selection), [$entry->teacher_id => (int) $entry->base_hours])[$entry->teacher_id] ?? 0;
    }

    /**
     * PL-03: las horas administrativas del docente (apoyo y asistencia) o null si no tiene plaza administrativa.
     */
    private function administrativeOf(Selection $selection, SelectionEntry $entry): ?int
    {
        return $entry->teacher_id === null ? null : ($this->targets->administrativeForTerm($this->term($selection), [$entry->teacher_id])[$entry->teacher_id] ?? null);
    }

    private function careerOf(Selection $selection, SelectionEntry $entry): bool
    {
        if ($entry->teacher_id === null) {
            return false;
        }

        // La pantalla «Oferta» carga el periodo sin sus fechas: sin `starts_on` se busca completo.
        $term = $this->term($selection);
        $starts = $term->starts_on ?? Term::query()->whereKey($term->getKey())->value('starts_on');

        return $starts !== null
            && TeacherPosition::query()->currentOn($starts)->where('teacher_id', $entry->teacher_id)
                ->whereIn('kind', array_filter(PositionKind::cases(), fn (PositionKind $kind): bool => $kind->isCareer()))->exists();
    }

    private function term(Selection $selection): Term
    {
        return $selection->relationLoaded('term') && $selection->term !== null ? $selection->term : Term::query()->whereKey($selection->term_id)->firstOrFail();
    }

    /**
     * El turno de ahora visto por el docente (o por la jefatura, sin renglón): si es el suyo, quién está en turno (todos
     * los que comparten la media hora, SEL-07: «Ana López y Beto Ruiz») y hasta cuándo, su hora (de la ronda en curso y de la extra), su lugar, cuántos terminaron y, si no hay nadie en
     * turno, quién sigue y a qué hora.
     *
     * Con la selección terminada, `unresolved` son los nombres de quienes quedaron sin resolver, en el orden.
     *
     * @return array{is_mine: bool, current: ?string, ends_at: ?string, my_slot: ?string, my_extra_slot: ?string, my_slot_ends: ?string, position: ?int, total: int, entry_status: ?string, closed: bool, current_position: ?int, done: int, unresolved: list<string>, next: ?array{name: string, at: string}}
     */
    private function turn(Selection $selection, ?SelectionEntry $entry, CarbonImmutable $now): array
    {
        $extra = $selection->status === SelectionStatus::ExtraRound;
        [$startColumn, $endColumn] = $extra ? ['extra_slot_starts_at', 'extra_slot_ends_at'] : ['slot_starts_at', 'slot_ends_at'];
        $inTurn = $this->turns->entriesInTurn($selection, $now);
        $current = $inTurn->first();
        $isMine = $entry !== null && $inTurn->contains('id', $entry->getKey());
        $counts = SelectionEntry::query()->where('selection_id', $selection->getKey())
            ->selectRaw('count(*) filter (where '.SelectionEntry::WITH_TURN.') as total, count(*) filter (where status = ? and '.SelectionEntry::WITH_TURN.') as done, count(*) filter (where status = ?) as unresolved', [SelectionEntryStatus::Done->value, SelectionEntryStatus::Unresolved->value])
            ->toBase()->first();
        $unresolved = $selection->status !== SelectionStatus::Finished || (int) ($counts->unresolved ?? 0) === 0 ? [] : SelectionEntry::query()
            ->where('selection_id', $selection->getKey())
            ->where('status', SelectionEntryStatus::Unresolved->value)
            ->orderBy('position')
            ->with('teacher:id,name')
            ->get()
            ->map(fn (SelectionEntry $row): string => $row->teacher->name ?? (string) $row->csv_name)
            ->all();
        $next = $current !== null ? null : SelectionEntry::query()
            ->where('selection_id', $selection->getKey())
            ->withTurn()
            ->where('status', ($extra ? SelectionEntryStatus::PendingExtra : SelectionEntryStatus::Waiting)->value)
            ->where($startColumn, '>', $now->setTimezone(config('app.timezone')))
            ->orderBy($startColumn)->orderBy('position')
            ->with('teacher:id,name')
            ->first();

        return [
            'is_mine' => $isMine,
            'current' => $inTurn->isEmpty() ? null : Arr::join($inTurn->map(fn (SelectionEntry $row): string => $row->teacher->name ?? (string) $row->csv_name)->all(), ', ', ' y '),
            'ends_at' => ($isMine ? $entry->{$endColumn} : $current?->{$endColumn})?->toIso8601String(),
            'my_slot' => $entry?->slot_starts_at?->toIso8601String(),
            'my_extra_slot' => $entry?->extra_slot_starts_at?->toIso8601String(),
            'my_slot_ends' => $entry?->{$endColumn}?->toIso8601String(),
            'position' => $entry?->position,
            'total' => (int) ($counts->total ?? 0),
            'entry_status' => $entry?->status->value,
            'closed' => $entry?->closed_at !== null,
            'current_position' => $current?->position,
            'done' => (int) ($counts->done ?? 0),
            'unresolved' => $unresolved,
            'next' => $next === null ? null : ['name' => $next->teacher->name ?? (string) $next->csv_name, 'at' => $next->{$startColumn}->toIso8601String()],
        ];
    }

    /**
     * Con cuál de sus grupos del periodo choca este, por docente (HC-01): la primera sesión que se empalma.
     *
     * @param  list<string>  $teacherIds
     * @return array<string, string>
     */
    private function clashesFor(Selection $selection, Group $group, array $teacherIds): array
    {
        $sessions = GroupSession::query()->where('group_id', $group->id)->whereNotNull('starts_at')->whereNotNull('ends_at')->get(['day', 'starts_at', 'ends_at']);

        if ($sessions->isEmpty() || $teacherIds === []) {
            return [];
        }

        $clashes = [];

        GroupSession::query()
            ->join('groups', 'groups.id', '=', 'group_sessions.group_id')
            ->join('subjects', 'subjects.id', '=', 'groups.subject_id')
            ->where('groups.term_id', $selection->term_id)
            ->whereIn('groups.teacher_id', $teacherIds)
            ->where('groups.id', '!=', $group->id)
            ->where('groups.status', '<>', GroupStatus::Cancelled->value)
            ->whereIn('group_sessions.day', $sessions->pluck('day')->unique()->all())
            ->whereNotNull('group_sessions.starts_at')
            ->orderBy('subjects.code')
            ->orderBy('groups.code')
            ->toBase()
            ->get(['groups.teacher_id', 'groups.code', 'subjects.code as subject_code', 'group_sessions.day', 'group_sessions.starts_at', 'group_sessions.ends_at'])
            ->each(function (object $other) use ($sessions, &$clashes): void {
                if (isset($clashes[$other->teacher_id])) {
                    return;
                }

                $overlaps = $sessions->contains(fn (GroupSession $session): bool => $session->day === (int) $other->day
                    && Minutes::overlap(Minutes::of($session->starts_at), Minutes::of($session->ends_at), Minutes::of($other->starts_at), Minutes::of($other->ends_at)));

                if ($overlaps) {
                    $clashes[$other->teacher_id] = "{$other->subject_code} {$other->code}";
                }
            });

        return $clashes;
    }
}
