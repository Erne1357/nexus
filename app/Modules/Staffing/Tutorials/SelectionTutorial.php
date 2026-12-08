<?php

namespace App\Modules\Staffing\Tutorials;

use App\Modules\Academic\Enums\RequiredSpace;
use App\Modules\Academic\Models\Department;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Term;
use App\Modules\Facilities\Enums\RoomType;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Validation\Minutes;
use App\Modules\Staffing\Actions\Selection\FinishMyLoad;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Queries\SelectionOrderQuery;
use App\Modules\Staffing\Queries\SelectionTimetableQuery;
use App\Modules\Staffing\Rules\AdministrativeCap;
use App\Modules\Staffing\Rules\LoadBand;
use App\Modules\Staffing\Rules\RoomEligibility;
use App\Modules\Staffing\Rules\ScheduleSummary;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * El escenario del tutorial «Elección de materias» (TU-02, TU-09): la Oferta de la Mtra. Ejemplo durante una orden de
 * selección, leída de `eleccion.escenario.json` (datos ficticios) y no de la base. Produce los mismos arreglos que las
 * Queries del horario de selección (SelectionTimetableQuery, SelectionOrderQuery, SelectionRoomOptionsQuery,
 * PriorChoiceHoursQuery), así que la Oferta y el drawer del grupo pintan el mismo Blade.
 *
 * El estado es chico y vive en la página (`$tutorialSim`): la etapa (`stage`), los grupos de la docente con su salón
 * (`mine`) y si ya confirmó su elección previa. Tomar, soltar, terminar y confirmar lo cambian aquí, en memoria, con las
 * mismas reglas puras de la selección (RoomEligibility, LoadBand) y sus mismos mensajes; **nunca** llaman una Action ni
 * escriben en la base (TU-02).
 *
 * Etapas: `publicada` (aún no empieza), `otro` (es el turno de otro docente), `turno` (es su turno), `hecho` (terminó),
 * `extra` (vuelve en la ronda extra), `terminada` (la selección terminó y quedó sin resolver) y `previa` (trae su
 * elección previa).
 *
 * @phpstan-type State array{stage: string, mine: array<string, ?string>, prior_confirmed: bool}
 */
final class SelectionTutorial
{
    public const string KEY = 'eleccion';

    public const array STAGES = ['publicada', 'otro', 'turno', 'hecho', 'extra', 'terminada', 'previa'];

    /** El id de la docente de ejemplo: no es un uuid, así que nunca coincide con una ficha real. */
    public const string TEACHER_ID = 'ejemplo-docente';

    private const string BUILDING = 'Ejemplo';

    /**
     * @param  array<string, mixed>  $scenario
     * @param  array{stage: string, mine: array<string, ?string>, prior_confirmed: bool}  $state
     */
    private function __construct(private array $scenario, private array $state) {}

    public static function scenarioPath(): string
    {
        return __DIR__.'/eleccion.escenario.json';
    }

    /**
     * El escenario revisado.
     *
     * @return array<string, mixed>
     */
    public static function scenario(): array
    {
        $data = json_decode((string) file_get_contents(self::scenarioPath()), true);
        $errors = is_array($data) ? self::errors($data) : ['No es JSON válido.'];

        if ($errors !== []) {
            throw new InvalidArgumentException('El escenario de la elección tiene errores: '.implode(' ', $errors));
        }

        return $data;
    }

    /**
     * Lo que está mal en un escenario; vacío si está bien.
     *
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function errors(array $data): array
    {
        $errors = [];

        foreach (['teacher', 'selection', 'turns', 'rooms', 'groups', 'prior', 'order'] as $key) {
            if (! is_array($data[$key] ?? null)) {
                $errors[] = "Falta «{$key}».";
            }
        }

        if ($errors !== []) {
            return $errors;
        }

        $rooms = [];

        foreach ($data['rooms'] as $room) {
            if (! is_string($room['code'] ?? null) || RoomType::tryFrom((string) ($room['type'] ?? '')) === null || ! is_int($room['capacity'] ?? null)) {
                $errors[] = 'Un salón no tiene código, tipo o lugares.';

                continue;
            }

            $rooms[$room['code']] = true;
        }

        $ids = [];

        foreach ($data['groups'] as $group) {
            $id = $group['id'] ?? null;

            if (! is_string($id) || isset($ids[$id])) {
                $errors[] = 'Un grupo no tiene id o lo repite.';

                continue;
            }

            $ids[$id] = true;

            if (RequiredSpace::tryFrom((string) ($group['space'] ?? '')) === null || ! is_int($group['capacity'] ?? null) || ! is_array($group['sessions'] ?? null) || $group['sessions'] === []) {
                $errors[] = "El grupo {$id} no tiene espacio, cupo o sesiones.";
            }

            foreach ($group['sessions'] ?? [] as $session) {
                if (! is_array($session['days'] ?? null) || preg_match('/^\d{2}:\d{2}$/', (string) ($session['start'] ?? '')) !== 1 || preg_match('/^\d{2}:\d{2}$/', (string) ($session['end'] ?? '')) !== 1) {
                    $errors[] = "El grupo {$id} tiene una sesión sin días u horas.";
                }
            }

            if (isset($group['room']) && ! isset($rooms[$group['room']])) {
                $errors[] = "El grupo {$id} usa el salón {$group['room']}, que no está en el escenario.";
            }

            if (! in_array($group['owner'] ?? null, [null, 'me', 'other'], true)) {
                $errors[] = "El grupo {$id} tiene un dueño desconocido.";
            }
        }

        foreach ($data['prior']['mine'] ?? [] as $id) {
            if (! isset($ids[$id])) {
                $errors[] = "La elección previa usa el grupo {$id}, que no está en el escenario.";
            }
        }

        if (count(array_filter($data['order'], fn (array $row): bool => ($row['me'] ?? false) === true)) !== 1) {
            $errors[] = 'El orden debe tener exactamente un renglón de la docente de ejemplo.';
        }

        return $errors;
    }

    /**
     * El estado de arriba: la selección publicada y sus grupos de siempre.
     *
     * @return array{stage: string, mine: array<string, ?string>, prior_confirmed: bool}
     */
    public static function initialState(): array
    {
        return ['stage' => 'publicada', 'mine' => self::defaultMine(self::scenario()), 'prior_confirmed' => false];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public static function of(array $state): self
    {
        $scenario = self::scenario();
        $ids = array_column($scenario['groups'], 'id');
        $mine = is_array($state['mine'] ?? null) ? $state['mine'] : self::defaultMine($scenario);

        return new self($scenario, [
            'stage' => in_array($state['stage'] ?? null, self::STAGES, true) ? $state['stage'] : 'publicada',
            'mine' => array_filter($mine, fn (mixed $room, mixed $id): bool => in_array($id, $ids, true) && ($room === null || is_string($room)), ARRAY_FILTER_USE_BOTH),
            'prior_confirmed' => (bool) ($state['prior_confirmed'] ?? false),
        ]);
    }

    /**
     * @return array{stage: string, mine: array<string, ?string>, prior_confirmed: bool}
     */
    public function state(): array
    {
        return $this->state;
    }

    /**
     * La escena de un paso (TU-04): `stage` (una de STAGES) y, si viene, `mine` (los grupos que tiene la docente, cada
     * uno con su salón del escenario; con `previa`, los de su elección previa). Otra llave o valor se ignora.
     *
     * @param  array<string, mixed>  $scene
     */
    public function withScene(array $scene): self
    {
        $state = $this->state;

        if (in_array($scene['stage'] ?? null, self::STAGES, true)) {
            $state['stage'] = $scene['stage'];
        }

        if (is_array($scene['mine'] ?? null)) {
            $groups = array_column($this->scenario['groups'], null, 'id');
            $state['mine'] = [];

            foreach ($scene['mine'] as $id) {
                if (is_string($id) && isset($groups[$id])) {
                    $state['mine'][$id] = $groups[$id]['room'] ?? null;
                }
            }
        }

        if ($state['stage'] === 'previa' && ! is_array($scene['mine'] ?? null)) {
            $state['mine'] = array_fill_keys($this->scenario['prior']['mine'], null);
        }

        if (array_key_exists('reset', $scene)) {
            $state['prior_confirmed'] = false;
        }

        return new self($this->scenario, $state);
    }

    public function stage(): string
    {
        return $this->state['stage'];
    }

    public function inTurn(): bool
    {
        return $this->state['stage'] === 'turno';
    }

    /**
     * La selección de ejemplo, sin guardar: lo que el Blade lee de ella (estado, departamento, modalidad, periodo,
     * duración del turno y fechas).
     */
    public function selection(): Selection
    {
        $data = $this->scenario['selection'];
        $status = match ($this->state['stage']) {
            'publicada', 'previa' => SelectionStatus::Published,
            'terminada' => SelectionStatus::Finished,
            default => SelectionStatus::Running,
        };

        $selection = (new Selection)->forceFill([
            'id' => self::KEY,
            'status' => $status,
            'slot_minutes' => $data['slot_minutes'],
            'published_at' => CarbonImmutable::parse($data['published_at']),
            'starts_at' => CarbonImmutable::parse($data['starts_at']),
            'extra_round_starts_at' => $this->state['stage'] === 'extra' ? CarbonImmutable::parse($data['extra_round_starts_at']) : null,
        ]);
        $selection->setRelation('department', (new Department)->forceFill(['code' => $data['department']['code'], 'name' => $data['department']['name']]));
        $selection->setRelation('modality', (new Modality)->forceFill(['name' => $data['modality']]));
        $selection->setRelation('term', (new Term)->forceFill(['name' => $data['term']]));

        return $selection;
    }

    public function teacher(): Teacher
    {
        return (new Teacher)->forceFill(['id' => self::TEACHER_ID, 'name' => $this->scenario['teacher']['name']]);
    }

    /**
     * Su renglón en la cola, sin guardar: lo que el drawer del grupo lee (si ya cerró).
     */
    public function entry(): SelectionEntry
    {
        $closed = in_array($this->state['stage'], ['hecho'], true);

        return (new SelectionEntry)->forceFill([
            'status' => match ($this->state['stage']) {
                'hecho' => SelectionEntryStatus::Done,
                'extra' => SelectionEntryStatus::PendingExtra,
                'terminada' => SelectionEntryStatus::Unresolved,
                default => SelectionEntryStatus::Waiting,
            },
            'slot_starts_at' => $this->state['stage'] === 'previa' ? null : CarbonImmutable::parse($this->scenario['turns']['mine']['starts']),
            'closed_at' => $closed ? CarbonImmutable::now() : null,
        ]);
    }

    /**
     * El horario de la selección como SelectionTimetableQuery::forTeacher (sin `turn`, que la página arma con bar()).
     *
     * @return array<string, mixed>
     */
    public function timetable(): array
    {
        $cells = [];
        $mine = [];
        $hours = range(SelectionTimetableQuery::FIRST_HOUR, SelectionTimetableQuery::LAST_HOUR - 1);

        foreach ($this->scenario['groups'] as $group) {
            $card = $this->describe($group);

            if ($card['mine']) {
                $mine[] = $this->summary($group, $card);
            }

            foreach ($group['sessions'] as $session) {
                foreach ($session['days'] as $day) {
                    $cells["{$day}|{$session['start']}"][] = $card + ['room' => $this->roomOf($group), 'ends_at' => $session['end']];
                }

                $hours[] = intdiv(Minutes::of($session['start']), 60);
            }
        }

        $hours = array_values(array_unique($hours));
        sort($hours);
        ksort($cells, SORT_NATURAL);
        usort($mine, fn (array $a, array $b): int => [$a['starts'], $a['subject_code']] <=> [$b['starts'], $b['subject_code']]);
        $taken = array_filter($this->scenario['groups'], fn (array $group): bool => $this->takenBy($group) !== null);

        return [
            'days' => [1, 2, 3, 4, 5],
            'hours' => array_map(fn (int $hour): string => sprintf('%02d:00', $hour), $hours),
            'cells' => $cells,
            'my_hours' => $this->myHours(),
            'base_hours' => (int) $this->scenario['teacher']['base_hours'],
            'administrative_hours' => null,
            'administrative_cap' => AdministrativeCap::current(),
            'my_groups' => $mine,
            'groups' => count($this->scenario['groups']),
            'free' => count($this->scenario['groups']) - count($taken),
        ];
    }

    /**
     * La barra del turno como la arma la Oferta (`turnBar`), según la etapa.
     *
     * @return array<string, mixed>
     */
    public function bar(CarbonImmutable $now): array
    {
        $tz = (string) config('app.timezone');
        $at = fn (string $iso): CarbonImmutable => CarbonImmutable::parse($iso)->setTimezone($tz);
        $turns = $this->scenario['turns'];
        $stage = $this->state['stage'];
        $slot = $stage === 'extra' ? $turns['extra'] : $turns['mine'];
        $endsAt = match ($stage) {
            'turno' => $now->addSeconds((int) $turns['left_seconds']),
            'otro' => $at($turns['other']['ends']),
            default => null,
        };
        $left = $stage === 'turno' ? (int) $turns['left_seconds'] : null;

        return [
            'kind' => match ($stage) {
                'turno' => 'mine',
                'otro' => 'other',
                'hecho' => 'done',
                'extra' => 'extra',
                'terminada' => 'finished',
                default => 'published',
            },
            'current' => $stage === 'otro' ? $turns['other']['name'] : null,
            'until' => match ($stage) {
                'turno' => $at($turns['mine']['ends'])->format('G:i'),
                'otro' => $at($turns['other']['ends'])->format('G:i'),
                default => null,
            },
            'ends_at' => $endsAt?->toIso8601String(),
            'ends_ms' => $endsAt?->getTimestampMs(),
            'now_ms' => $now->getTimestampMs(),
            'left' => $left === null ? null : sprintf('%d:%02d', intdiv($left, 60), $left % 60),
            'mine_day' => $stage === 'previa' ? null : $at($slot['starts'])->isoFormat('dddd D'),
            'mine_time' => $stage === 'previa' ? null : $at($slot['starts'])->format('G:i').'–'.$at($slot['ends'])->format('G:i'),
            'mine_in' => null,
            'starts' => $at($this->scenario['selection']['starts_at']),
            'published' => $at($this->scenario['selection']['published_at']),
            'next' => null,
            'position' => (int) $this->scenario['teacher']['position'],
            'current_position' => null,
            'total' => (int) $this->scenario['teacher']['total'],
            'done' => 0,
            'unresolved' => [],
            'in_queue' => true,
            'confirmable' => $stage === 'terminada',
            'extra' => false,
        ];
    }

    /**
     * El orden de selección como SelectionOrderQuery::forSelection, con el estado de cada quien según la etapa.
     *
     * @return list<array<string, mixed>>
     */
    public function order(): array
    {
        $stage = $this->state['stage'];
        $current = match ($stage) {
            'otro' => 2,
            'turno' => 3,
            'hecho', 'extra' => 5,
            default => null,
        };
        $start = CarbonImmutable::parse($this->scenario['selection']['starts_at']);
        $minutes = (int) $this->scenario['selection']['slot_minutes'];
        $criteria = ['auto_eval', 'prior_compliance', 'partials_1', 'partials_2'];
        $rows = [];
        $position = 0;
        $slotIndex = -1;
        $ties = [];

        foreach ($this->scenario['order'] as $row) {
            $me = ($row['me'] ?? false) === true;

            if ($me && $stage === 'previa') {
                continue;
            }

            $position++;
            $slotIndex += ($row['tie'] ?? false) ? 0 : 1;
            $ties[$slotIndex] = ($ties[$slotIndex] ?? 0) + 1;
            $appended = ($row['appended'] ?? false) === true;
            $slot = $start->addMinutes($slotIndex * $minutes);
            $status = match (true) {
                $me && $stage === 'hecho' => 'done',
                $me && $stage === 'extra' => 'pending_extra',
                $me && $stage === 'terminada' => 'unresolved',
                $stage === 'terminada' => 'done',
                $current !== null && $position < $current => 'done',
                default => 'waiting',
            };

            $rows[] = [
                'position' => $position,
                'slot_index' => $slotIndex,
                'name' => $row['name'],
                'slot' => $slot->toIso8601String(),
                'extra_slot' => $me && $stage === 'extra' ? CarbonImmutable::parse($this->scenario['turns']['extra']['starts'])->toIso8601String() : null,
                'plaza_tier_label' => $appended ? null : SelectionOrderQuery::tierLabel((int) $row['plaza_tier']),
                'tier_label' => $appended ? null : SelectionOrderQuery::tierLabel((int) $row['tier']),
                'criteria' => $appended ? null : array_combine($criteria, $row['criteria']),
                'seniority' => $appended ? null : (string) $row['seniority'],
                'status' => $status,
                'source' => $appended ? 'appended' : 'csv',
                'teacher_id' => $me ? self::TEACHER_ID : 'ejemplo-'.$position,
                'base_hours' => (int) $row['base_hours'],
                'failed_criteria' => $appended ? 0 : (int) $row['failed'],
                'tier' => $appended ? null : (int) $row['tier'],
                'hired_on' => $appended ? $row['hired_on'] : null,
                'tie' => false,
                'in_turn' => $current !== null && $position === $current,
                'prior' => false,
                'admin_post' => $row['admin_post'] ?? null,
                'last' => ! $appended && (int) $row['failed'] > 0,
                'hours' => null,
                'confirmation' => null,
            ];
        }

        $rows = array_map(fn (array $row): array => ['tie' => $ties[$row['slot_index']] > 1] + $row, $rows);
        $prior = array_map(fn (array $row, int $index): array => $this->priorRow($row['name'], (int) $row['hours'], null, 'ejemplo-previa-'.$index), $this->scenario['prior_rows'] ?? [], array_keys($this->scenario['prior_rows'] ?? []));

        if ($stage === 'previa') {
            $prior[] = $this->priorRow($this->scenario['teacher']['name'], (int) $this->scenario['prior']['hours'], $this->state['prior_confirmed'] ? 'confirmed' : 'pending', self::TEACHER_ID);
        }

        return [...$prior, ...$rows];
    }

    /**
     * La elección previa por confirmar (PriorChoiceHoursQuery), solo en la etapa `previa`.
     *
     * @return array{hours: int, base: int, over_by: int, needs_confirmation: bool, confirmed_at: ?CarbonImmutable}|null
     */
    public function prior(): ?array
    {
        if ($this->state['stage'] !== 'previa') {
            return null;
        }

        $hours = (int) $this->scenario['prior']['hours'];
        $base = (int) $this->scenario['teacher']['base_hours'];

        return [
            'hours' => $hours,
            'base' => $base,
            'over_by' => max(0, $hours - $base - LoadBand::MARGIN),
            'needs_confirmation' => ! $this->state['prior_confirmed'],
            'confirmed_at' => $this->state['prior_confirmed'] ? CarbonImmutable::now() : null,
        ];
    }

    /**
     * Un grupo para su drawer, como SelectionTimetableQuery::card; null si no es del escenario.
     *
     * @return array<string, mixed>|null
     */
    public function card(string $id): ?array
    {
        $group = $this->group($id);

        if ($group === null) {
            return null;
        }

        $card = $this->describe($group);

        return $card + $this->summary($group, $card) + [
            'days' => $this->daysOf($group),
            'department' => null,
        ];
    }

    /**
     * Los salones de un grupo como SelectionRoomOptionsQuery::forGroup, con la regla pura de la selección
     * (RoomEligibility, SEL-02 a SEL-04): libres a todas sus horas (SEL-01) según el escenario.
     *
     * @return array{eligible: list<array<string, mixed>>, rejected: list<array<string, mixed>>, validated: bool}
     */
    public function rooms(string $id): array
    {
        $group = $this->group($id) ?? throw new InvalidArgumentException("No existe el grupo {$id} en el escenario.");
        $rooms = array_map(fn (array $room): array => [
            'id' => 'r-'.$room['code'],
            'code' => $room['code'],
            'type' => RoomType::from($room['type']),
            'capacity' => (int) $room['capacity'],
            'free' => ! $this->busy($room['code'], $group),
            'blocked' => (bool) ($room['blocked'] ?? false),
        ], $this->scenario['rooms']);
        $reserve = ($this->scenario['sala_reserved'] ?? false) ? ['ejemplo' => 0] : [];
        $result = RoomEligibility::evaluate(RequiredSpace::from($group['space']), (int) $group['capacity'], $rooms, $reserve);
        $byId = array_column($rooms, null, 'id');
        $option = fn (string $roomId): array => [
            'id' => $roomId,
            'code' => $byId[$roomId]['code'],
            'building' => self::BUILDING,
            'type' => $byId[$roomId]['type']->value,
            'capacity' => $byId[$roomId]['capacity'],
            'map_key' => null,
        ];

        return [
            'eligible' => array_map($option, $result['eligible']),
            'rejected' => array_values(array_map(fn (string $roomId, string $reason): array => $option($roomId) + ['reason' => $reason], array_keys($result['rejected']), $result['rejected'])),
            'validated' => true,
        ];
    }

    /**
     * Sus horas para el drawer, como SelectionTimetableQuery::hoursOf.
     *
     * @return array{hours: int, base: int, administrative: ?int}
     */
    public function hours(): array
    {
        return ['hours' => $this->myHours(), 'base' => (int) $this->scenario['teacher']['base_hours'], 'administrative' => null];
    }

    /**
     * Tomar un grupo en memoria (TU-02), con lo que revisa PickSelectionGroup: su turno, libre, sin choque y un salón
     * elegible si hay alguno.
     */
    public function pick(string $id, ?string $roomId): self
    {
        $group = $this->group($id);

        if (! $this->inTurn()) {
            throw ValidationException::withMessages(['group' => 'Eliges solo en tu turno.']);
        }

        if ($group === null || $this->takenBy($group) !== null) {
            throw ValidationException::withMessages(['group' => 'Este grupo ya fue asignado.']);
        }

        $card = $this->describe($group);

        if ($card['clashes']) {
            throw ValidationException::withMessages(['teacher' => "Choca con tu {$card['clash_with']}."]);
        }

        $options = $this->rooms($id);
        $room = collect($options['eligible'])->firstWhere('id', $roomId);

        if ($options['eligible'] !== [] && $room === null) {
            throw ValidationException::withMessages(['room' => 'Elige un salón para el grupo.']);
        }

        $state = $this->state;
        $state['mine'][$id] = $room['code'] ?? null;

        return new self($this->scenario, $state);
    }

    /**
     * Soltar un grupo en memoria, con lo que revisa ReleaseSelectionGroup: en su turno y solo uno suyo.
     */
    public function release(string $id): self
    {
        if (! $this->inTurn()) {
            throw ValidationException::withMessages(['group' => 'Sueltas grupos solo en tu turno.']);
        }

        if (! array_key_exists($id, $this->state['mine'])) {
            throw ValidationException::withMessages(['group' => 'Ese grupo no es tuyo.']);
        }

        $state = $this->state;
        unset($state['mine'][$id]);

        return new self($this->scenario, $state);
    }

    /**
     * «Terminar mi carga» en memoria (SEL-05, SEL-12): dentro del margen queda terminada; fuera, solo con la casilla, y
     * con menos horas pasa a la ronda extra. Devuelve el escenario y cómo quedó (`done` o `extra`).
     *
     * @return array{0: self, 1: string}
     */
    public function finish(bool $acknowledged): array
    {
        $band = LoadBand::classify($this->myHours(), (int) $this->scenario['teacher']['base_hours']);

        if ($band !== 'within' && ! $acknowledged) {
            throw ValidationException::withMessages(['acknowledged' => FinishMyLoad::OUT_OF_BAND]);
        }

        $state = $this->state;
        $state['stage'] = $band === 'under' && $this->state['stage'] === 'turno' ? 'extra' : 'hecho';

        return [new self($this->scenario, $state), $state['stage'] === 'extra' ? 'extra' : 'done'];
    }

    /**
     * Confirmar la elección previa con la casilla (SEL-16 ampliada), en memoria.
     */
    public function confirmPrior(bool $acknowledged): self
    {
        if (! $acknowledged) {
            throw ValidationException::withMessages(['acknowledged' => FinishMyLoad::OUT_OF_BAND]);
        }

        $state = $this->state;
        $state['prior_confirmed'] = true;

        return new self($this->scenario, $state);
    }

    /**
     * «ISC-0001 E5».
     */
    public function label(string $id): string
    {
        $group = $this->group($id);

        return $group === null ? $id : "{$group['code']} {$group['group']}";
    }

    /**
     * @param  array<string, mixed>  $scenario
     * @return array<string, ?string>
     */
    private static function defaultMine(array $scenario): array
    {
        $mine = [];

        foreach ($scenario['groups'] as $group) {
            if (($group['owner'] ?? null) === 'me') {
                $mine[$group['id']] = $group['room'] ?? null;
            }
        }

        return $mine;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function group(string $id): ?array
    {
        foreach ($this->scenario['groups'] as $group) {
            if ($group['id'] === $id) {
                return $group;
            }
        }

        return null;
    }

    /**
     * Quién lo tiene: `me`, `other` o null (libre).
     *
     * @param  array<string, mixed>  $group
     */
    private function takenBy(array $group): ?string
    {
        if (array_key_exists($group['id'], $this->state['mine'])) {
            return 'me';
        }

        return ($group['owner'] ?? null) === 'other' ? 'other' : null;
    }

    /**
     * @param  array<string, mixed>  $group
     */
    private function roomOf(array $group): ?string
    {
        return match ($this->takenBy($group)) {
            'me' => $this->state['mine'][$group['id']],
            'other' => $group['room'] ?? null,
            default => null,
        };
    }

    /**
     * Lo que pinta la ficha, como SelectionTimetableQuery::describe.
     *
     * @param  array<string, mixed>  $group
     * @return array<string, mixed>
     */
    private function describe(array $group): array
    {
        $owner = $this->takenBy($group);
        $clash = $owner === 'me' ? null : $this->clashWith($group);
        $hours = $this->hoursOf($group);

        return [
            'group_id' => $group['id'],
            'subject_code' => $group['code'],
            'subject_name' => $group['name'],
            'group_code' => $group['group'],
            'capacity' => (int) $group['capacity'],
            'required_space' => $group['space'],
            'teacher' => null,
            'taken' => $owner !== null,
            'mine' => $owner === 'me',
            'in_profile' => (bool) ($group['in_profile'] ?? true),
            'clashes' => $clash !== null,
            'clash_with' => $clash,
            'teacher_id' => null,
            'semester' => $group['semester'] ?? null,
            'hours' => $hours,
            'teacher_hours' => $hours,
            'counts_teacher_hours' => true,
            'department_id' => self::KEY,
            'modality_id' => self::KEY,
            'campus_id' => self::KEY,
        ];
    }

    /**
     * Lo que dice «Terminar mi carga» de un grupo, como SelectionTimetableQuery::summary.
     *
     * @param  array<string, mixed>  $group
     * @param  array<string, mixed>  $card
     * @return array<string, mixed>
     */
    private function summary(array $group, array $card): array
    {
        $sessions = [];

        foreach ($group['sessions'] as $session) {
            foreach ($session['days'] as $day) {
                $sessions[] = ['day' => $day, 'starts_at' => $session['start'], 'ends_at' => $session['end']];
            }
        }

        $room = $this->roomOf($group);

        return [
            'group_id' => $group['id'],
            'subject_code' => $card['subject_code'],
            'group_code' => $card['group_code'],
            'subject_name' => $card['subject_name'],
            'schedule' => ScheduleSummary::of($sessions)->label(),
            'rooms' => $room === null ? [] : [$room],
            'hours' => $card['hours'],
            'starts' => min(array_map(fn (array $session): int => Minutes::of($session['starts_at']), $sessions)),
        ];
    }

    /**
     * @param  array<string, mixed>  $group
     * @return list<int>
     */
    private function daysOf(array $group): array
    {
        $days = array_merge(...array_map(fn (array $session): array => $session['days'], $group['sessions']));
        $days = array_values(array_unique($days));
        sort($days);

        return $days;
    }

    /**
     * @param  array<string, mixed>  $group
     */
    private function hoursOf(array $group): int
    {
        $minutes = 0;

        foreach ($group['sessions'] as $session) {
            $minutes += count($session['days']) * (Minutes::of($session['end']) - Minutes::of($session['start']));
        }

        return intdiv($minutes, 60);
    }

    private function myHours(): int
    {
        $hours = 0;

        foreach ($this->scenario['groups'] as $group) {
            if (array_key_exists($group['id'], $this->state['mine'])) {
                $hours += $this->hoursOf($group);
            }
        }

        return $hours;
    }

    /**
     * HC-01 en el escenario: «ISC-0002 E3» si cae a la misma hora que uno de sus grupos.
     *
     * @param  array<string, mixed>  $group
     */
    private function clashWith(array $group): ?string
    {
        foreach ($this->scenario['groups'] as $own) {
            if ($own['id'] === $group['id'] || ! array_key_exists($own['id'], $this->state['mine'])) {
                continue;
            }

            if ($this->overlaps($group, $own)) {
                return "{$own['code']} {$own['group']}";
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private function overlaps(array $a, array $b): bool
    {
        foreach ($a['sessions'] as $first) {
            foreach ($b['sessions'] as $second) {
                if (array_intersect($first['days'], $second['days']) !== []
                    && Minutes::overlap(Minutes::of($first['start']), Minutes::of($first['end']), Minutes::of($second['start']), Minutes::of($second['end']))) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Si el salón está ocupado a alguna hora del grupo: por su lista `busy` o por otro grupo con docente en ese salón.
     *
     * @param  array<string, mixed>  $group
     */
    private function busy(string $code, array $group): bool
    {
        foreach ($this->scenario['rooms'] as $room) {
            if ($room['code'] === $code && $this->overlaps($group, ['sessions' => $room['busy'] ?? []])) {
                return true;
            }
        }

        foreach ($this->scenario['groups'] as $other) {
            if ($other['id'] !== $group['id'] && $this->roomOf($other) === $code && $this->overlaps($group, $other)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Un renglón de elección previa en el orden (SEL-16).
     *
     * @return array<string, mixed>
     */
    private function priorRow(string $name, int $hours, ?string $confirmation, string $teacherId): array
    {
        return [
            'position' => 0,
            'slot_index' => null,
            'name' => $name,
            'slot' => null,
            'extra_slot' => null,
            'plaza_tier_label' => null,
            'tier_label' => null,
            'criteria' => null,
            'seniority' => null,
            'status' => 'prior_choice',
            'source' => 'csv',
            'teacher_id' => $teacherId,
            'base_hours' => 0,
            'failed_criteria' => 0,
            'tier' => null,
            'hired_on' => null,
            'tie' => false,
            'in_turn' => false,
            'prior' => true,
            'admin_post' => null,
            'last' => false,
            'hours' => $hours,
            'confirmation' => $confirmation,
        ];
    }
}
