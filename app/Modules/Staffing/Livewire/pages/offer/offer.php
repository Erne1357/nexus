<?php

use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\Target;
use App\Modules\Core\Tutorials\TutorialRegistry;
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
use App\Modules\Staffing\Tutorials\SelectionTutorial;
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
 * materia en `?q=` y «Todos · Libres · Míos» en `?grupos=`. Con varias selecciones a la vista, `?depto=` elige.
 *
 * **Modo tutorial** (TU-02, TU-09; diseño de tutoriales del 7 de diciembre de 2026): con `?tutorial=eleccion` y el
 * permiso de la Oferta (TutorialRegistry::opens), la pantalla es el horario de selección de la Mtra. Ejemplo, leído de
 * SelectionTutorial y no de la base. Tomar, soltar, terminar y confirmar se simulan sobre `$tutorialSim`, en memoria:
 * nunca llaman una Action ni escriben nada. El recorrido (core::components.tutorial-guide) cambia la escena de cada paso
 * con tutorialScene(). Sin `?tutorial` la pantalla es la de siempre; junto al título va «¿Cómo funciona?» (TU-08).
 */
new #[Title('Oferta Académica')] class extends Component
{
    use Toast;

    /** Valores de `?estado=`; 'top' solo con el lugar en el ranking a la vista (SEL-21). */
    private const array STATES = ['todos', 'sin', 'top'];

    /** Cuánto dura un aviso en el modo tutorial: corto, para que no tape el paso siguiente. */
    private const int TUTORIAL_TOAST_MS = 2000;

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

    /** En el horario de selección: 'todos', 'libres' o 'mios'. */
    #[Url(as: 'grupos')]
    public string $picks = 'todos';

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

    /** `?tutorial=eleccion`: la pantalla en modo tutorial (TU-02); '' la de siempre. */
    #[Url(as: 'tutorial', except: '')]
    public string $tutorial = '';

    /**
     * El estado del ejemplo en modo tutorial (SelectionTutorial::state): la etapa, los grupos de la Mtra. Ejemplo y si
     * confirmó su elección previa. Solo lo cambian los métodos de aquí; vacío fuera del modo tutorial.
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $tutorialSim = [];

    /** La selección de esta petición, para no buscarla dos veces (no viaja al navegador). */
    private ?Selection $selectionMemo = null;

    private bool $selectionResolved = false;

    /** La ficha de docente del usuario y su renglón en la cola de la selección, una vez por petición. */
    private ?Teacher $teacherMemo = null;

    private ?SelectionEntry $entryMemo = null;

    /** Si ve su lugar en el ranking (SEL-21), una vez por petición. */
    private ?bool $rankingMemo = null;

    public function mount(Actor $context): void
    {
        abort_unless($context->allowsAny(StaffingPermission::OfferView) || $context->allowsAny(StaffingPermission::SelectionView), 403);

        // TU-03: el modo tutorial solo con el tutorial de esta pantalla y quien lo puede abrir; si no, la de siempre.
        $opens = $this->tutorial === SelectionTutorial::KEY && app(TutorialRegistry::class)->opens($context, $this->tutorial, 'staffing.offer') !== null;
        $this->tutorial = $opens ? $this->tutorial : '';
        $this->tutorialSim = $opens ? SelectionTutorial::initialState() : [];

        $this->updatedState();
        $this->updatedPicks();
    }

    public function updatedState(): void
    {
        $this->state = in_array($this->state, $this->states(), true) ? $this->state : 'todos';
    }

    public function updatedPicks(): void
    {
        $this->picks = in_array($this->picks, self::PICK_FILTERS, true) ? $this->picks : 'todos';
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
        if ($this->inTutorial()) {
            $this->simulateFinish();

            return;
        }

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
        if ($this->inTutorial()) {
            $this->simulateFinish();

            return;
        }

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
        if ($this->inTutorial()) {
            $this->simulateConfirmPrior();

            return;
        }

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

    public function with(Actor $context, TeacherOfferQuery $query, SelectionTimetableQuery $timetable, SelectionOrderQuery $order, PriorChoiceHoursQuery $priorHours, TutorialRegistry $tutorials): array
    {
        if ($this->inTutorial()) {
            return $this->tutorialView();
        }

        // TU-08: «¿Cómo funciona?» junto al título, para quien puede abrir el tutorial de la elección.
        $chip = $tutorials->opens($context, SelectionTutorial::KEY, 'staffing.offer')?->url();
        $selection = $this->selection($context, $timetable);

        if ($selection !== null) {
            return $this->selectionView($selection, $timetable, $order, $context, $priorHours) + ['tutorialMode' => false, 'tutorialChip' => $chip];
        }

        $user = $context->user();
        abort_unless($user !== null && $context->allows(StaffingPermission::OfferView, Target::ownedBy((string) $user->getKey())), 403);

        $term = $context->loadTerm();
        $teacher = Teacher::query()->where('user_id', $user->getKey())->where('is_active', true)->first();

        if ($term === null || $teacher === null) {
            return ['selection' => null, 'term' => $term, 'teacher' => $teacher, 'offer' => null, 'departments' => [], 'current' => null, 'groups' => [], 'visible' => [], 'semesters' => [], 'counts' => [], 'mine' => 0, 'published' => [], 'selected' => null, 'clashes' => [], 'showRanking' => false, 'tutorialMode' => false, 'tutorialChip' => $chip];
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

        return [
            'selection' => null,
            'term' => $term,
            'teacher' => $teacher,
            'offer' => $offer,
            'departments' => $departments,
            'current' => $current,
            'groups' => $groups,
            'visible' => $byState[$this->state] ?? $byState['todos'],
            'semesters' => array_values(array_unique(array_column($groups, 'semester'))),
            'counts' => array_map(count(...), $byState),
            'mine' => count(array_filter($groups, fn (array $group): bool => $group['is_mine'])),
            'published' => PublishedStamps::of(array_map(fn (array $group): array => ['department' => $current['name'], 'campus' => $group['campus_code'], 'published' => $group['published']], $groups)),
            'selected' => $selected,
            'clashes' => $selected !== null && in_array(RankingMark::Clash, $selected['marks'], true) ? $query->clashesWith($teacher, $term, $selected['id']) : [],
            'showRanking' => $showRanking,
            'tutorialMode' => false,
            'tutorialChip' => $chip,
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
        // SEL-05: el nombre de quien tiene un grupo solo sale para quien asigna; el docente ve «Asignado».
        $data = $timetable->forTeacher($selection, $teacher, $now, $entry, fn (Group $group): bool => $canAssignIn($group->modality_id, $group->campus_id, $group->department_id));

        return $this->timetableView($selection, $teacher, $data, $canAssign) + [
            'bar' => $this->turnBar($selection, $entry !== null, $data['turn'], $data, $now),
            'band' => $entry === null ? null : LoadBand::classify($data['my_hours'], $data['base_hours'], $data['administrative_hours'] !== null),
            'prior' => $entry?->isPriorChoice() ? ($priorHours->forSelection($selection, collect([$entry]))[$entry->getKey()] ?? null) : null,
            'order' => $this->showOrder ? $order->forSelection($selection, $now) : [],
        ];
    }

    /**
     * Lo que pinta el horario de cualquier selección (la real o la del tutorial) a partir de su `$data`: los renglones
     * por hora con el filtro y la búsqueda, y sus cifras.
     *
     * @param  array<string, mixed>  $data
     * @param  Closure(array<string, mixed>): bool  $canAssign
     * @return array<string, mixed>
     */
    private function timetableView(Selection $selection, ?Teacher $teacher, array $data, Closure $canAssign): array
    {
        $needle = self::fold($this->search);
        $matches = fn (array $card): bool => $needle === '' || str_contains(self::fold("{$card['subject_name']} {$card['subject_code']} {$card['group_code']}"), $needle);
        $filters = [
            'todos' => fn (array $card): bool => true,
            'libres' => fn (array $card): bool => ! $card['taken'],
            'mios' => fn (array $card): bool => $card['mine'],
        ];
        $strips = array_map(fn (array $strip): array => $strip + [
            'visible' => array_values(array_filter($strip['groups'], fn (array $card): bool => $matches($card) && $filters[$this->picks]($card))),
        ], SelectionTimetableQuery::strips($data));
        $all = collect($strips)->flatMap(fn (array $strip): array => $strip['groups'])->filter($matches)->unique('group_id');
        $strips = array_map(fn (array $strip): array => ['visible' => array_map(fn (array $card): array => $card + ['can_assign' => $canAssign($card)], $strip['visible'])] + $strip, $strips);

        return [
            'selection' => $selection,
            'teacher' => $teacher,
            'data' => $data,
            'strips' => $strips,
            'pickCounts' => array_map(fn (Closure $filter): int => $all->filter($filter)->count(), $filters),
            'shown' => array_sum(array_map(fn (array $strip): int => count($strip['visible']), $strips)),
            'assigns' => collect($strips)->flatMap(fn (array $strip): array => $strip['visible'])->contains('can_assign', true),
        ];
    }

    /**
     * Lo que pinta la Oferta en modo tutorial (TU-02): el horario de selección de la Mtra. Ejemplo, todo de
     * SelectionTutorial; nadie asigna y no hay consultas a la selección real.
     *
     * @return array<string, mixed>
     */
    private function tutorialView(): array
    {
        $scenario = SelectionTutorial::of($this->tutorialSim);
        $data = $scenario->timetable();

        return $this->timetableView($scenario->selection(), $scenario->teacher(), $data, fn (array $card): bool => false) + [
            'bar' => $scenario->bar(CarbonImmutable::now()),
            'band' => LoadBand::classify($data['my_hours'], $data['base_hours']),
            'prior' => $scenario->prior(),
            'order' => $this->showOrder ? $scenario->order() : [],
            'tutorialMode' => true,
            'tutorialChip' => null,
        ];
    }

    /**
     * La escena de un paso del tutorial (TU-04), que pide el recorrido: la etapa y los grupos del ejemplo
     * (SelectionTutorial::withScene), el filtro, y qué está abierto: el orden (`order`), «Terminar mi carga» (`finish`)
     * o el drawer de un grupo (`group`); lo que el paso no abre se cierra. Fuera del modo tutorial no hace nada.
     *
     * @param  array<string, mixed>  $scene
     */
    public function tutorialScene(array $scene): void
    {
        if (! $this->inTutorial()) {
            return;
        }

        $this->tutorialSim = SelectionTutorial::of($this->tutorialSim)->withScene($scene)->state();
        $this->picks = in_array($scene['filter'] ?? null, self::PICK_FILTERS, true) ? $scene['filter'] : 'todos';
        $this->search = '';
        $this->showOrder = ($scene['order'] ?? false) === true;
        $this->showFinish = ($scene['finish'] ?? false) === true;
        $this->acknowledged = false;
        $this->priorAcknowledged = false;
        $this->resetValidation();
        $group = is_string($scene['group'] ?? null) ? $scene['group'] : null;
        $this->dispatch('tutorial-group', id: $group)->to('staffing::components.selection-group-drawer');
    }

    /**
     * El drawer del grupo tomó o soltó en el ejemplo: su nuevo estado (revisado por SelectionTutorial::of).
     *
     * @param  array<string, mixed>  $state
     */
    #[On('tutorial-state')]
    public function tutorialState(array $state): void
    {
        if ($this->inTutorial()) {
            $this->tutorialSim = SelectionTutorial::of($state)->state();
        }
    }

    private function inTutorial(): bool
    {
        return $this->tutorial === SelectionTutorial::KEY && $this->tutorialSim !== [];
    }

    /**
     * «Terminar mi carga» o «Confirmar mi carga» del ejemplo (SEL-05, SEL-12, SEL-14): las mismas reglas, en memoria.
     */
    private function simulateFinish(): void
    {
        $this->resetValidation();

        try {
            [$scenario, $outcome] = SelectionTutorial::of($this->tutorialSim)->finish($this->acknowledged);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key, $messages[0]);
            }

            $this->error('No se terminó tu carga (ejemplo)', e(collect($e->errors())->flatten()->first()), timeout: self::TUTORIAL_TOAST_MS);

            return;
        }

        $this->tutorialSim = $scenario->state();
        $this->showFinish = false;
        $this->acknowledged = false;
        $outcome === 'done'
            ? $this->success('Terminaste tu carga (ejemplo)', 'Es un tutorial: no se guardó nada.', timeout: self::TUTORIAL_TOAST_MS)
            : $this->warning('Cerraste con menos horas (ejemplo)', 'Volverías a elegir en la ronda extra. Es un tutorial: no se guardó nada.', timeout: self::TUTORIAL_TOAST_MS);
    }

    /**
     * «Confirmar» de la elección previa del ejemplo (SEL-16 ampliada), en memoria.
     */
    private function simulateConfirmPrior(): void
    {
        $this->resetValidation();

        try {
            $this->tutorialSim = SelectionTutorial::of($this->tutorialSim)->confirmPrior($this->priorAcknowledged)->state();
        } catch (ValidationException $e) {
            $this->addError('acknowledged', collect($e->errors())->flatten()->first());

            return;
        }

        $this->priorAcknowledged = false;
        $this->success('Confirmaste tus horas (ejemplo)', 'Es un tutorial: no se guardó nada.', timeout: self::TUTORIAL_TOAST_MS);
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
