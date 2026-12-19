<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Links\EntityType;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Staffing\Actions\Selection\ConfirmPriorChoiceHours;
use App\Modules\Staffing\Actions\Selection\FinishMyLoad;
use App\Modules\Staffing\Enums\RankingMark;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Enums\StaffingPermission;
use App\Modules\Staffing\Models\GroupTeacherAssignment;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Queries\PriorChoiceHoursQuery;
use App\Modules\Staffing\Queries\SelectionOrderQuery;
use App\Modules\Staffing\Queries\SelectionTimetableQuery;
use App\Modules\Staffing\Queries\TeacherOfferQuery;
use App\Modules\Staffing\Rules\LoadBand;
use App\Modules\Staffing\Rules\OfferRankingVisibility;
use App\Modules\Staffing\Support\PublishedStamps;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Mary\Traits\Toast;

/**
 * Oferta del departamento (HC-17, tarea 3.10): lo que un docente ve de los departamentos donde está adscrito (maqueta B
 * «Fichas por semestre»). Lo ve quien tiene el permiso personal `staffing.offer.view` (el puesto de docente) y una
 * ficha de docente con su usuario; sin la ficha, un aviso. Los filtros (materia en `?q=`, semestre y «Todos · Sin
 * docente» en `?estado=`, cada uno con su cifra) solo ocultan fichas en pantalla: la consulta trae todo y no hay forma
 * de esconder un grupo.
 *
 * **Su lugar en el ranking** (SEL-21, tarea 1.104): solo con «Mostrar al docente su lugar en el ranking (Oferta)»
 * encendido (OfferRankingVisibility, apagado por omisión) ve su lugar en cada ficha, «Tu mejor lugar» por materia, el
 * filtro «Entre tus 3 primeros» (`?estado=top`) y, en el panel, su lugar y su desglose. Apagado, `?estado=top` vuelve a
 * «Todos» y el panel deja sus avisos y sus horas. «Entre tus 3 primeros» son los grupos que no son suyos donde ocupa del
 * lugar 1 al 3 sin una marca (pasa su banda, choque, no disponible; reglas-de-negocio.md, «Oferta del departamento»,
 * supuesto por confirmar): la cifra del filtro cuenta exactamente lo que muestra. Las marcas de cada ficha son las de la
 * asignación (RankingMark) y se ven siempre, con el parámetro o sin él. El panel muestra solo lo del propio docente y,
 * con la marca «choque», con cuál de sus grupos y a qué hora choca (TeacherOfferQuery::clashesWith).
 *
 * Con la carga del departamento publicada, las fichas son las de su última versión publicada (P8) y el encabezado lo
 * dice en una línea discreta, «Publicado el 8 dic. 2026 · v2» (PublishedStamps); si la pestaña junta cargas de varios
 * campus, cada línea lleva su campus.
 *
 * **Orden de selección** (tarea 1.33, diseño 6.4 a 6.7; maqueta A «Franjas por hora» con el orden en un drawer, como la
 * B): con una selección viva (publicada, en curso o en ronda extra) que el usuario ve (SelectionPolicy::view: el docente
 * con renglón en la cola de su departamento, o la jefatura y el JPD con `staffing.selection.view`), la pantalla es el
 * horario de la selección y no la oferta de arriba. El periodo de una viva es el de la selección, no el de la credencial.
 * Ya terminada (decisión 8), sigue a la vista la última de cada departamento en el periodo de carga, o la de
 * `?seleccion=` (el aviso de pendientes) en cualquier periodo: de solo lectura para el docente y, para quien asigna,
 * con «Asignar a…» y «Quitar docente». Quien solo tiene `staffing.selection.view` (el jefe, el JPD) llega por «Mi
 * espacio › Orden de selección», aunque la carga académica esté oculta (MN-05). Un
 * renglón por hora de 7:00 a 21:00 con los grupos como fichas (SelectionTimetableQuery), la barra del turno pegada
 * arriba con la cuenta regresiva (Alpine, desde `ends_at` del servidor), la cuenta de horas contra la base (SEL-05),
 * «Orden de selección» (SelectionOrderQuery, en un drawer) y «Terminar mi carga» (FinishMyLoad, en un modal con la
 * casilla fuera del margen y el aviso de cada grupo sin salón); con la selección terminada, quien quedó sin resolver
 * usa el mismo modal como «Confirmar mi carga» (SEL-14, FinishMyLoad::confirm). Se refresca cada 5 s. Al tocar una ficha se abre el
 * drawer del grupo (`staffing::components.selection-group-drawer`), que toma, suelta o, para quien tiene
 * `staffing.teacher.assign` sobre el grupo, asigna a mano. El docente sale siempre del usuario de la sesión. Filtros:
 * materia en `?q=` y «Mis grupos de {periodo}», «Grupos libres» y «Todos los grupos» en `?grupos=` (sin elegir: el
 * docente con algún grupo en el horario, los suyos; los demás, todos). Con varias selecciones a la vista, `?depto=` elige.
 */
new #[Title('Oferta Académica')] class extends Component
{
    use Toast;

    /** Valores de `?estado=`; 'top' solo con el lugar en el ranking a la vista (SEL-21). */
    private const array STATES = ['todos', 'sin', 'top'];

    /** Valores de `?grupos=` en el horario de selección. */
    private const array PICK_FILTERS = ['todos', 'libres', 'mios'];

    /** Código del departamento de la pestaña; '' el primero. */
    #[Url(as: 'depto')]
    public string $department = '';

    /** Una selección en particular (`?seleccion=<id>`, el enlace del aviso de pendientes), viva o terminada; '' ninguna. */
    #[Url(as: 'seleccion')]
    public string $selectionKey = '';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'semestre')]
    public string $semester = '';

    /** 'todos', 'sin' (sin docente) o, con el lugar a la vista (SEL-21), 'top' (entre sus 3 primeros). */
    #[Url(as: 'estado')]
    public string $state = 'todos';

    /**
     * En el horario de selección: 'mios', 'libres' o 'todos'; '' sin elegir, y se resuelve una sola vez al pintar el
     * horario por primera vez (selectionView), igual que un «mios» que al abrir saldría vacío.
     */
    #[Url(as: 'grupos', except: '')]
    public string $picks = '';

    #[Locked]
    public ?string $groupId = null;

    public bool $showDrawer = false;

    /** El drawer «Orden de selección». */
    public bool $showOrder = false;

    /** El modal «Terminar mi carga» y su casilla de responsabilidad (SEL-05). */
    public bool $showFinish = false;

    public bool $acknowledged = false;

    /** La casilla de «Confirmar» de la elección previa con horas de más (SEL-16 ampliada, 1.45). */
    public bool $priorAcknowledged = false;

    /** La selección de esta petición, para no buscarla dos veces (no viaja al navegador). */
    private ?Selection $selectionMemo = null;

    private bool $selectionResolved = false;

    /** La ficha de docente del usuario y su renglón en la cola de la selección, una vez por petición. */
    private ?Teacher $teacherMemo = null;

    private ?SelectionEntry $entryMemo = null;

    /** Si ve su lugar en el ranking (SEL-21), una vez por petición. */
    private ?bool $rankingMemo = null;

    /** Si esta petición abre la página (mount): solo entonces se revisa el «mios» que trae la URL. */
    private bool $opening = false;

    public function mount(Actor $context): void
    {
        abort_unless($context->allowsAny(StaffingPermission::OfferView) || $context->allowsAny(StaffingPermission::SelectionView), 403);

        $this->updatedState();
        $this->updatedPicks();
        $this->opening = true;
    }

    public function updatedState(): void
    {
        $this->state = in_array($this->state, $this->states(), true) ? $this->state : 'todos';
    }

    public function updatedPicks(): void
    {
        $this->picks = in_array($this->picks, self::PICK_FILTERS, true) ? $this->picks : '';
    }

    public function updatedShowFinish(): void
    {
        $this->acknowledged = false;
        $this->resetValidation('acknowledged');
    }

    /**
     * El drawer del grupo tomó, soltó o asignó: se vuelve a pintar el horario sin esperar el refresco.
     */
    #[On('selection-changed')]
    public function selectionChanged(): void {}

    /**
     * «Terminar mi carga» (SEL-05): el docente de la sesión, en su turno, con la casilla si está fuera del margen.
     */
    public function finish(Actor $context, SelectionTimetableQuery $timetable, FinishMyLoad $action): void
    {
        $user = $context->user() ?? abort(403);
        $selection = $this->selection($context, $timetable) ?? abort(404);
        $this->authorize('pickOwn', $selection);
        $teacher = $this->teacherMemo ?? abort(403);
        $this->resetValidation();

        try {
            $entry = $action->handle($selection, $teacher, $this->acknowledged, $user);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key, $messages[0]);
            }

            $this->error('No se terminó tu carga', e(collect($e->errors())->flatten()->first()));

            return;
        }

        $this->showFinish = false;
        $this->acknowledged = false;
        $entry->status === SelectionEntryStatus::Done
            ? $this->success('Terminaste tu carga', "{$entry->closed_hours} h. Tus grupos quedan a tu nombre.")
            : $this->warning('Cerraste con menos horas', 'Vuelves a elegir en la ronda extra, en el mismo orden.');
    }

    /**
     * «Confirmar mi carga» (SEL-14): el docente que quedó sin resolver al terminar la selección cierra con lo que lleva,
     * con la casilla si está fuera del margen; no toma ni suelta nada.
     */
    public function confirm(Actor $context, SelectionTimetableQuery $timetable, FinishMyLoad $action): void
    {
        $context->user() ?? abort(403);
        $selection = $this->selection($context, $timetable) ?? abort(404);
        $this->authorize('pickOwn', $selection);
        $teacher = $this->teacherMemo ?? abort(403);
        $this->resetValidation();

        try {
            $entry = $action->confirm($selection, $teacher, $this->acknowledged, $context->user());
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key, $messages[0]);
            }

            $this->error('No se confirmó tu carga', e(collect($e->errors())->flatten()->first()));

            return;
        }

        $this->showFinish = false;
        $this->acknowledged = false;
        $this->success('Confirmaste tu carga', "{$entry->closed_hours} h. Tus grupos quedan a tu nombre.");
    }

    /**
     * SEL-16 ampliada (1.45): el docente con elección previa arriba de la banda de su base confirma con la casilla; no
     * toma ni suelta nada.
     */
    public function confirmPrior(int $seenHours, Actor $context, SelectionTimetableQuery $timetable, ConfirmPriorChoiceHours $action): void
    {
        $user = $context->user() ?? abort(403);
        $selection = $this->selection($context, $timetable) ?? abort(403);
        $this->authorize('pickOwn', $selection);
        $teacher = $this->teacherMemo ?? abort(403);
        $this->resetValidation();

        try {
            $entry = $action->handle($selection, $teacher, $this->priorAcknowledged, $user, $seenHours);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key, $messages[0]);
            }

            $this->error('No se confirmaron tus horas', e(collect($e->errors())->flatten()->first()));

            return;
        }

        $this->priorAcknowledged = false;
        $this->entryMemo = $entry;
        $this->success('Confirmaste tus horas', "{$entry->closed_hours} h de tu elección previa quedan justificadas.");
    }

    public function open(string $id): void
    {
        $this->groupId = $id;
        $this->showDrawer = true;
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'semester', 'state');
    }

    public function with(Actor $context, TeacherOfferQuery $query, SelectionTimetableQuery $timetable, SelectionOrderQuery $order, PriorChoiceHoursQuery $priorHours, EntityLinkUrls $links): array
    {
        $selection = $this->selection($context, $timetable);

        if ($selection !== null) {
            $view = $this->selectionView($selection, $timetable, $order, $context, $priorHours);
            // LV-02: el orden nombra a los docentes de la cola; su ficha se enlaza si quien mira la puede abrir.
            $links->prime(EntityType::Teacher, array_column($view['order'], 'teacher_id'));

            return $view;
        }

        $user = $context->user();
        abort_unless($user !== null && $context->allows(StaffingPermission::OfferView, Target::ownedBy((string) $user->getKey())), 403);

        $term = $context->loadTerm();
        $teacher = Teacher::query()->where('user_id', $user->getKey())->where('is_active', true)->first();

        if ($term === null || $teacher === null) {
            return ['selection' => null, 'term' => $term, 'teacher' => $teacher, 'offer' => null, 'departments' => [], 'current' => null, 'groups' => [], 'visible' => [], 'semesters' => [], 'counts' => [], 'mine' => 0, 'published' => [], 'selected' => null, 'clashes' => [], 'showRanking' => false];
        }

        $showRanking = $this->showsRanking();
        $offer = $query->forTeacher($teacher, $term);
        $all = array_map(fn (array $group): array => $group + ['marks' => RankingMark::fromFlags($group['flags'])], $offer['groups']);
        $all = array_map(fn (array $group): array => $group + ['top' => $showRanking && self::isTopThree($group)], $all);
        $departments = $offer['departments'];
        $current = collect($departments)->firstWhere('code', $this->department) ?? ($departments[0] ?? null);
        $groups = $current === null ? [] : array_values(array_filter($all, fn (array $group): bool => $group['department_id'] === $current['id']));

        $needle = self::fold($this->search);
        $matching = array_values(array_filter($groups, fn (array $group): bool => ($needle === '' || str_contains(self::fold($group['subject_name'].' '.$group['subject_code']), $needle))
            && ($this->semester === '' || (string) $group['semester'] === $this->semester)));
        $byState = [
            'todos' => $matching,
            'sin' => array_values(array_filter($matching, fn (array $group): bool => ! $group['taken'])),
        ] + ($showRanking ? ['top' => array_values(array_filter($matching, fn (array $group): bool => $group['top']))] : []);
        $selected = $this->groupId === null ? null : collect($all)->firstWhere('id', $this->groupId);
        $visible = $byState[$this->state] ?? $byState['todos'];
        // LV-02: la materia de cada renglón y, en el panel, la materia y los salones del grupo abierto.
        $links->prime(EntityType::Subject, [...array_column($visible, 'subject_id'), $selected['subject_id'] ?? null]);
        $links->prime(EntityType::Room, array_column($selected['room_refs'] ?? [], 'id'));

        return [
            'selection' => null,
            'term' => $term,
            'teacher' => $teacher,
            'offer' => $offer,
            'departments' => $departments,
            'current' => $current,
            'groups' => $groups,
            'visible' => $visible,
            'semesters' => array_values(array_unique(array_column($groups, 'semester'))),
            'counts' => array_map(count(...), $byState),
            'mine' => count(array_filter($groups, fn (array $group): bool => $group['is_mine'])),
            'published' => PublishedStamps::of(array_map(fn (array $group): array => ['department' => $current['name'], 'campus' => $group['campus_code'], 'published' => $group['published']], $groups)),
            'selected' => $selected,
            'clashes' => $selected !== null && in_array(RankingMark::Clash, $selected['marks'], true) ? $query->clashesWith($teacher, $term, $selected['id']) : [],
            'showRanking' => $showRanking,
        ];
    }

    /**
     * Si el docente ve su lugar en el ranking (SEL-21): el parámetro, una vez por petición.
     */
    private function showsRanking(): bool
    {
        return $this->rankingMemo ??= OfferRankingVisibility::shown();
    }

    /**
     * Los valores de `?estado=` que valen: sin su lugar a la vista, no hay «Entre tus 3 primeros».
     *
     * @return list<string>
     */
    private function states(): array
    {
        return $this->showsRanking() ? self::STATES : array_values(array_diff(self::STATES, ['top']));
    }

    /**
     * La selección que ve el usuario (SelectionPolicy::view), o null: la de `?seleccion=` si la ve; si no, de las que se
     * muestran (SelectionTimetableQuery::onScreen: las vivas y la última terminada de su periodo de carga, decisión 8)
     * primero una donde está en la cola y, con varias, la del departamento de `?depto=` o la primera. Las vivas van antes
     * que las terminadas.
     */
    private function selection(Actor $context, SelectionTimetableQuery $timetable): ?Selection
    {
        if ($this->selectionResolved) {
            return $this->selectionMemo;
        }

        $this->selectionResolved = true;
        $user = $context->user();

        if ($user === null) {
            return null;
        }

        $visible = $timetable->onScreen($context->loadTerm())->filter(fn (Selection $selection): bool => Gate::allows('view', $selection))->values();
        $explicit = $this->selectionKey === '' ? null : $timetable->shownSelection($this->selectionKey);
        $explicit = $explicit !== null && Gate::allows('view', $explicit) ? $explicit : null;

        if ($explicit !== null) {
            $visible = $visible->reject(fn (Selection $selection): bool => $selection->is($explicit))->prepend($explicit)->values();
        }

        $this->teacherMemo = $visible->isEmpty() ? null : $timetable->activeTeacherOf($user);
        $entries = $this->teacherMemo === null ? collect() : $timetable->entriesOf($visible, $this->teacherMemo);
        [$own, $others] = $visible->partition(fn (Selection $selection): bool => $entries->has($selection->getKey()));
        $pool = $own->merge($others);
        $this->selectionMemo = $explicit
            ?? $pool->first(fn (Selection $selection): bool => $selection->department?->code === $this->department)
            ?? $pool->first();
        $this->entryMemo = $this->selectionMemo === null ? null : $entries->get($this->selectionMemo->getKey());

        return $this->selectionMemo;
    }

    /**
     * Lo que pinta el horario de selección.
     *
     * @return array<string, mixed>
     */
    private function selectionView(Selection $selection, SelectionTimetableQuery $timetable, SelectionOrderQuery $order, Actor $context, PriorChoiceHoursQuery $priorHours): array
    {
        $now = CarbonImmutable::now();
        // Ya terminada, quien la ve como jefatura (el jefe o el JPD que también está en la cola) la ve como jefatura y no
        // como «Solo consulta» (decisión 8): su renglón ya no le deja elegir nada.
        $managing = $selection->status === SelectionStatus::Finished
            && $context->allows(StaffingPermission::SelectionView, Target::of(modality: $selection->modality_id, unit: $selection->department_id));
        $entry = $managing ? null : $this->entryMemo;
        $teacher = $entry === null ? null : $this->teacherMemo;
        $assignable = [];
        $canAssignIn = function (?string $modality, ?string $campus, ?string $department) use (&$assignable): bool {
            $key = "{$modality}|{$campus}|{$department}";

            return $assignable[$key] ??= Gate::allows('create', [GroupTeacherAssignment::class, new Group(['modality_id' => $modality, 'campus_id' => $campus, 'department_id' => $department])]);
        };
        $canAssign = fn (array $card): bool => $canAssignIn($card['modality_id'], $card['campus_id'], $card['department_id']);
        // SEL-05: el nombre de quien tiene un grupo solo sale para quien asigna; el docente en la cola ve «Asignada» (o «Elección previa»).
        $data = $timetable->forTeacher($selection, $teacher, $now, $entry, fn (Group $group): bool => $canAssignIn($group->modality_id, $group->campus_id, $group->teachingDepartmentId()));

        $needle = self::fold($this->search);
        $matches = fn (array $card): bool => $needle === '' || str_contains(self::fold("{$card['subject_name']} {$card['subject_code']} {$card['group_code']}"), $needle);
        $filters = [
            'todos' => fn (array $card): bool => true,
            'libres' => fn (array $card): bool => ! $card['taken'],
            'mios' => fn (array $card): bool => $card['mine'],
        ];
        $strips = SelectionTimetableQuery::strips($data);
        $own = in_array(true, array_column($strips, 'mine'), true);
        // Una sola vez (ni el refresco ni tomar o soltar un grupo lo mueven): sin elegir, o al abrir con un «mios» que hoy
        // saldría vacío (una pestaña de ayer), quien tiene grupos en el horario ve los suyos y los demás, la jefatura
        // incluida, todos: el horario nunca abre vacío y el grupo que toma se queda a la vista. Quien deja de verla como
        // docente (la selección terminó y es jefatura, decisión 8) ya no tiene «Mis grupos de …»: pasa a todos.
        if ($this->picks === '' || ($this->opening && $this->picks === 'mios' && ! $own) || ($teacher === null && $this->picks === 'mios')) {
            $this->picks = $own ? 'mios' : 'todos';
        }
        $strips = array_map(fn (array $strip): array => $strip + [
            'visible' => array_values(array_filter($strip['groups'], fn (array $card): bool => $matches($card) && $filters[$this->picks]($card))),
        ], $strips);
        $all = collect($strips)->flatMap(fn (array $strip): array => $strip['groups'])->filter($matches)->unique('group_id');
        $strips = array_map(fn (array $strip): array => ['visible' => array_map(fn (array $card): array => $card + ['can_assign' => $canAssign($card)], $strip['visible'])] + $strip, $strips);
        $turn = $data['turn'];

        return [
            'selection' => $selection,
            'teacher' => $teacher,
            'data' => $data,
            'strips' => $strips,
            // El valor recién resuelto: las propiedades públicas llegan a la vista antes de with().
            'picks' => $this->picks,
            'pickCounts' => array_map(fn (Closure $filter): int => $all->filter($filter)->count(), $filters),
            'shown' => array_sum(array_map(fn (array $strip): int => count($strip['visible']), $strips)),
            'assigns' => collect($strips)->flatMap(fn (array $strip): array => $strip['visible'])->contains('can_assign', true),
            'bar' => $this->turnBar($selection, $entry !== null, $turn, $data, $now),
            'band' => $entry === null ? null : LoadBand::classify($data['my_hours'], $data['base_hours'], $data['administrative_hours'] !== null),
            'prior' => $entry?->isPriorChoice() ? ($priorHours->forSelection($selection, collect([$entry]))[$entry->getKey()] ?? null) : null,
            // SEL-27: lo carga el jefe (si además trae elección previa, gana la elección previa).
            'headLoaded' => $entry?->isLoadedByHead() ?? false,
            // El drawer lista solo a quienes tienen turno: ni elección previa (SEL-16) ni «Lo carga el jefe» (SEL-27).
            'order' => $this->showOrder ? array_values(array_filter($order->forSelection($selection, $context, $now), fn (array $row): bool => ! $row['prior'] && ! $row['head'])) : [],
        ];
    }

    /**
     * Lo que dice la barra del turno, ya con sus horas en texto. `kind`: `finished` (la selección terminó: solo consulta
     * para el docente; la jefatura asigna o quita lo que quedó sin resolver), `mine` (su turno), `other` (el de otro),
     * `published` (aún no empieza), `idle` (en curso sin nadie en turno), `done` (ya terminó), `extra` (cerró con menos
     * y espera la ronda extra) o `manager` (la jefatura sin renglón en la cola).
     *
     * @param  array<string, mixed>  $turn
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function turnBar(Selection $selection, bool $inQueue, array $turn, array $data, CarbonImmutable $now): array
    {
        $at = fn (?string $iso): ?CarbonImmutable => $iso === null ? null : CarbonImmutable::parse($iso)->setTimezone(config('app.timezone'));
        $extra = $selection->status === SelectionStatus::ExtraRound;
        $mySlot = $at($extra ? $turn['my_extra_slot'] : $turn['my_slot']);
        $mySlotEnds = $at($turn['my_slot_ends']);
        $endsAt = $at($turn['ends_at']);
        $left = $endsAt === null ? null : max(0, (int) ceil($now->diffInSeconds($endsAt, false)));

        $kind = match (true) {
            $selection->status === SelectionStatus::Finished => 'finished',
            ! $inQueue => 'manager',
            $turn['is_mine'] => 'mine',
            $turn['entry_status'] === SelectionEntryStatus::Done->value || $turn['entry_status'] === SelectionEntryStatus::Unresolved->value => 'done',
            $turn['entry_status'] === SelectionEntryStatus::PendingExtra->value && ! $extra => 'extra',
            $selection->status === SelectionStatus::Published => 'published',
            $turn['current'] !== null => 'other',
            default => 'idle',
        };

        return [
            'kind' => $kind,
            'current' => $turn['current'],
            'until' => $endsAt?->format('G:i'),
            'ends_at' => $turn['ends_at'],
            'ends_ms' => $endsAt?->getTimestampMs(),
            'now_ms' => $now->getTimestampMs(),
            'left' => $left === null ? null : self::countdown($left),
            'mine_day' => $mySlot === null ? null : $mySlot->isoFormat('dddd D'),
            'mine_time' => $mySlot === null ? null : $mySlot->format('G:i').($mySlotEnds === null ? '' : '–'.$mySlotEnds->format('G:i')),
            'mine_in' => $mySlot === null || $mySlot->lessThanOrEqualTo($now) ? null : self::minutesFrom($now, $mySlot),
            'starts' => $selection->starts_at?->setTimezone(config('app.timezone')),
            'published' => $selection->published_at?->setTimezone(config('app.timezone')),
            'next' => $turn['next'] === null ? null : ['name' => $turn['next']['name'], 'at' => $at($turn['next']['at'])],
            'position' => $turn['position'],
            'current_position' => $turn['current_position'],
            'total' => $turn['total'],
            'done' => $turn['done'],
            'unresolved' => $turn['unresolved'],
            'in_queue' => $inQueue,
            'confirmable' => $selection->status === SelectionStatus::Finished && $turn['entry_status'] === SelectionEntryStatus::Unresolved->value,
            'extra' => $extra,
        ];
    }

    /**
     * Cuánto falta para su turno, como se dice: hoy, «en 43 min» o «en 2 h 10 min»; el día siguiente, «mañana» (la hora
     * va justo arriba); después, «en 3 días», por días de calendario.
     */
    /**
     * La cuenta regresiva del turno: «15:00» en minutos y segundos; desde una hora, con las horas («19:46:01»). La
     * barra la sigue en el navegador con la misma forma.
     */
    private static function countdown(int $seconds): string
    {
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours > 0 ? sprintf('%d:%02d:%02d', $hours, $minutes, $seconds % 60) : sprintf('%d:%02d', $minutes, $seconds % 60);
    }

    private static function minutesFrom(CarbonImmutable $now, CarbonImmutable $then): string
    {
        $days = (int) round($now->startOfDay()->diffInDays($then->setTimezone($now->getTimezone())->startOfDay()));

        if ($days >= 1) {
            return $days === 1 ? 'mañana' : "en {$days} días";
        }

        $minutes = (int) ceil($now->diffInSeconds($then) / 60);

        return $minutes < 60
            ? "en {$minutes} min"
            : 'en '.intdiv($minutes, 60).' h'.($minutes % 60 === 0 ? '' : ' '.($minutes % 60).' min');
    }

    /**
     * Si cuenta en «Entre tus 3 primeros»: no es suyo, ocupa del lugar 1 al 3 y no tiene una marca que lo baje.
     *
     * @param  array{is_mine: bool, rank: ?int, marks: list<RankingMark>}  $group
     */
    private static function isTopThree(array $group): bool
    {
        return ! $group['is_mine'] && $group['rank'] !== null && $group['rank'] <= 3 && $group['marks'] === [];
    }

    private static function fold(string $text): string
    {
        $ascii = transliterator_transliterate('NFD; [:Nonspacing Mark:] Remove; NFC; Lower()', $text);

        return trim($ascii === false ? mb_strtolower($text) : $ascii);
    }
};
