<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\RuleSetting;
use App\Modules\Core\Models\Term;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Solver\Actions\ProposePlacements;
use App\Modules\Solver\Contract\GroupInput;
use App\Modules\Solver\Contract\ProposedSession;
use App\Modules\Solver\Contract\RunMetrics;
use App\Modules\Solver\Contract\RunStatus;
use App\Modules\Solver\Contract\SessionKind;
use App\Modules\Solver\Contract\SessionSlot;
use App\Modules\Solver\Contract\SoftScore;
use App\Modules\Solver\Contract\SolverInput;
use App\Modules\Solver\Contract\SolverOutput;
use App\Modules\Solver\Engines\EngineRegistry;
use App\Modules\Solver\Engines\FixedEngine;
use App\Modules\Solver\Engines\PhpHeuristic\PhpHeuristicEngine;
use App\Modules\Solver\Engines\SolverEngine;
use App\Modules\Solver\Enums\PlacementStop;
use App\Modules\Solver\Evaluation\ContractEvaluator;
use App\Modules\Solver\Models\SolverRun;
use App\Modules\Solver\Queries\BuildSolverInput;
use App\Modules\Solver\Rules\InputFingerprint;

/*
| ProposePlacements (tareas 8.7 y 8.3b; docs/arquitectura/solver.md, «Acomodos de unos grupos»): pide al motor, directo
| y con un tope chico, acomodos alternativos para unos grupos con todo lo demás fijo. Cada alternativa es completa, sin
| violaciones duras nuevas, distinta de las demás y cambia algo; las siguientes apartan las horas de las anteriores. Dice
| por qué paró (todas, sin más acomodos o el tiempo).
*/

/**
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function placementsGroup(string $id, array $changes = []): array
{
    return array_merge([
        'id' => $id, 'campus_code' => 'C1', 'subject_code' => "MAT-{$id}", 'department_id' => 'd001', 'owner_career_id' => 'c001',
        'study_plan_id' => 'p001', 'semester' => 1, 'weekly_hours' => 4, 'practice_hours' => 0, 'needs_lab' => false, 'capacity' => 30,
        'cohorts' => [], 'movable' => true,
    ], $changes);
}

/**
 * Cuatro sesiones de una hora, de lunes a jueves a la hora dada, en el salón.
 *
 * @return list<array<string, mixed>>
 */
function placementsWeek(string $start, ?string $room = 'r1', array $days = [1, 2, 3, 4]): array
{
    $end = sprintf('%02d:00', (int) substr($start, 0, 2) + 1);

    return array_map(fn (int $day): array => array_filter(['day' => $day, 'starts_at' => $start, 'ends_at' => $end, 'room_id' => $room, 'kind' => 'teoria']), $days);
}

/**
 * Una entrada de un campus (C1, de 7:00 a 14:00 de lunes a viernes, bloques de 60 min) con dos salones y el docente t1.
 *
 * @param  list<array<string, mixed>>  $groups
 * @param  array<string, mixed>  $teacher
 */
function placementsInput(array $groups, array $teacher = []): SolverInput
{
    return SolverInput::fromArray([
        'version' => 1, 'run_id' => 'propuesta', 'term' => ['code' => '20271'], 'modality' => ['code' => 'PRES'],
        'campuses' => [['code' => 'C1', 'block_minutes' => 60, 'day_start' => '07:00', 'day_end' => '14:00', 'days' => [1, 2, 3, 4, 5], 'uses_rooms' => true]],
        'time_limit_seconds' => 5, 'scope' => ['kind' => 'department', 'id' => 'd001'], 'travel_minutes' => 60,
        'groups' => $groups,
        'teachers' => [array_merge(['id' => 't1', 'remaining_hours' => 40, 'honorarios' => false, 'unavailable' => [], 'preferred' => [], 'busy' => []], $teacher)],
        'rooms' => [
            ['id' => 'r1', 'campus_code' => 'C1', 'type' => 'aula', 'capacity' => 40, 'building_id' => 'b001'],
            ['id' => 'r2', 'campus_code' => 'C1', 'type' => 'aula', 'capacity' => 40, 'building_id' => 'b001'],
        ],
        'agreements' => [], 'subject_room_defaults' => [],
        'hard_rules' => ['HC-01', 'HC-02', 'HC-03', 'HC-04', 'HC-05', 'HC-06', 'HC-07', 'HC-08', 'HC-09', 'HC-10', 'HC-11', 'HC-12', 'HC-13'],
        'soft_weights' => ['SC-01' => 10, 'SC-02' => 6, 'SC-03' => 5, 'SC-04' => 4, 'SC-05' => 3, 'SC-06' => 2, 'SC-07' => 3, 'SC-08' => 2, 'SC-09' => 2],
    ]);
}

/**
 * La Action con su propio registro de motores y, si se da, un reloj.
 *
 * @param  list<SolverEngine>|null  $engines
 */
function placementsAction(?array $engines = null, ?Closure $clock = null): ProposePlacements
{
    return new ProposePlacements(app(BuildSolverInput::class), new EngineRegistry($engines ?? [new PhpHeuristicEngine]), new ContractEvaluator, $clock);
}

/**
 * Las sesiones de un grupo en una alternativa.
 *
 * @return list<ProposedSession>
 */
function placementsOf(SolverOutput $output, string $groupId): array
{
    return array_values(array_filter($output->sessions, fn (ProposedSession $session): bool => $session->groupId === $groupId));
}

/**
 * Si dos listas de sesiones se empalman en algún día.
 *
 * @param  list<ProposedSession>  $a
 * @param  list<ProposedSession>  $b
 */
function placementsOverlap(array $a, array $b): bool
{
    foreach ($a as $x) {
        foreach ($b as $y) {
            if ($x->day === $y->day && $x->startsAt < $y->endsAt && $y->startsAt < $x->endsAt) {
                return true;
            }
        }
    }

    return false;
}

it('da acomodos distintos, completos y sin choques duros, que cambian algo y no repiten la hora del grupo', function () {
    $base = placementsInput([placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('07:00')])]);

    $fingerprint = InputFingerprint::of($base);
    $result = placementsAction()->propose($base, PhpHeuristicEngine::KEY, 3);
    $outputs = $result->alternatives;
    $current = array_map(fn (array $slot): string => "{$slot['day']}|{$slot['starts_at']}", placementsWeek('07:00'));

    expect($result)->toHaveCount(3)
        ->and($result->stop)->toBe(PlacementStop::Complete)
        ->and($result->message())->toBeNull();

    foreach ($outputs as $i => $output) {
        $sessions = placementsOf($output, 'g1');
        $evaluation = (new ContractEvaluator)->evaluate($base, $output->sessions);

        expect($output->hardViolations)->toBe([])
            ->and($output->status)->toBe(RunStatus::Feasible)
            ->and($evaluation->hardViolations)->toBe([])
            ->and($output->softScore->total)->toBe($evaluation->softScore->total)
            ->and(array_sum(array_map(fn (ProposedSession $s): int => (int) substr($s->endsAt, 0, 2) - (int) substr($s->startsAt, 0, 2), $sessions)))->toBe(4)
            ->and(array_map(fn (ProposedSession $s): string => "{$s->day}|{$s->startsAt}", $sessions))->not->toEqualCanonicalizing($current);

        foreach (array_slice($outputs, 0, $i) as $before) {
            expect(placementsOverlap($sessions, placementsOf($before, 'g1')))->toBeFalse();
        }
    }
});

it('nada de las horas apartadas (avoid:) sale en la salida, el log, las métricas ni la huella de la entrada', function () {
    $base = placementsInput([placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('07:00')])]);
    $fingerprint = InputFingerprint::of($base);

    $outputs = placementsAction()->propose($base, PhpHeuristicEngine::KEY, 3)->alternatives;

    expect($outputs)->toHaveCount(3)
        ->and(InputFingerprint::of($base))->toBe($fingerprint)
        ->and(collect($base->groups)->pluck('id')->all())->toBe(['g1'])
        ->and($base->groups[0]->cohorts)->toBe([]);

    foreach ($outputs as $output) {
        expect(json_encode($output->toArray()))->not->toContain(ProposePlacements::AVOID_PREFIX)
            ->and(collect($output->sessions)->pluck('groupId')->unique()->all())->toBe(['g1']);
    }
});

it('fija las sesiones propuestas de un grupo y mueve a los demás para dejarlo sin choques (la cadena)', function () {
    $base = placementsInput([
        placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('07:00')]),
        placementsGroup('g2', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('09:00', 'r2')]),
    ]);
    $pinned = array_map(fn (array $slot): SessionSlot => SessionSlot::fromArray($slot), placementsWeek('09:00'));

    $outputs = placementsAction()->propose($base, PhpHeuristicEngine::KEY, 1, ['g1' => $pinned])->alternatives;

    expect($outputs)->toHaveCount(1)
        ->and(array_map(fn (ProposedSession $s): array => [$s->day, $s->startsAt, $s->roomId, $s->changed], placementsOf($outputs[0], 'g1')))
        ->toBe([[1, '09:00', 'r1', true], [2, '09:00', 'r1', true], [3, '09:00', 'r1', true], [4, '09:00', 'r1', true]])
        ->and(placementsOf($outputs[0], 'g2'))->toHaveCount(4)
        ->and(placementsOverlap(placementsOf($outputs[0], 'g1'), placementsOf($outputs[0], 'g2')))->toBeFalse()
        ->and((new ContractEvaluator)->evaluate($base, $outputs[0]->sessions)->hardViolations)->toBe([]);
});

it('sin alternativa: lo fijado choca con un grupo que no se mueve', function () {
    $base = placementsInput([
        placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('07:00')]),
        placementsGroup('otro', ['teacher_id' => 't1', 'movable' => false, 'fixed_sessions' => placementsWeek('09:00', 'r2')]),
    ]);
    $pinned = array_map(fn (array $slot): SessionSlot => SessionSlot::fromArray($slot), placementsWeek('09:00'));

    $result = placementsAction()->propose($base, PhpHeuristicEngine::KEY, 2, ['g1' => $pinned]);

    expect($result->alternatives)->toBe([])
        ->and($result->stop)->toBe(PlacementStop::NoPlacement)
        ->and($result->message())->toBe('El motor no encontró acomodos sin choques.');
});

it('sin alternativa: el único lugar posible es el actual', function () {
    $blocked = array_merge(
        array_map(fn (int $day): array => ['day' => $day, 'starts_at' => '08:00', 'ends_at' => '14:00'], [1, 2, 3, 4]),
        [['day' => 5, 'starts_at' => '07:00', 'ends_at' => '14:00']],
    );
    $base = placementsInput([placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('07:00')])], ['unavailable' => $blocked]);

    $result = placementsAction()->propose($base, PhpHeuristicEngine::KEY, 3);

    expect($result->alternatives)->toBe([])->and($result->stop)->toBe(PlacementStop::NoPlacement);
});

/**
 * Un motor que deja cada grupo movible donde está, pero con sus sesiones partidas en horas sueltas: lunes de 7:00 a 9:00
 * sale como 7:00 a 8:00 y 8:00 a 9:00, en el mismo salón.
 */
function placementsSplittingEngine(string $key = 'parte'): SolverEngine
{
    return new class($key) implements SolverEngine
    {
        public function __construct(private readonly string $engineKey) {}

        public function key(): string
        {
            return $this->engineKey;
        }

        public function label(): string
        {
            return 'Parte las sesiones';
        }

        public function supportedVersions(): array
        {
            return [1];
        }

        public function checksHardRules(): bool
        {
            return true;
        }

        public function solve(SolverInput $input, ?Closure $progress = null): SolverOutput
        {
            $sessions = [];

            foreach ($input->groups as $group) {
                if (! $group->movable) {
                    continue;
                }

                foreach ($group->currentSessions as $slot) {
                    for ($hour = (int) substr($slot->startsAt, 0, 2); $hour < (int) substr($slot->endsAt, 0, 2); $hour++) {
                        $sessions[] = new ProposedSession($group->id, $slot->day, sprintf('%02d:00', $hour), sprintf('%02d:00', $hour + 1), $slot->roomId, $slot->kind, false);
                    }
                }
            }

            return new SolverOutput(1, $input->runId, RunStatus::Feasible, $sessions, [], [], [], new SoftScore(0, []), [], new RunMetrics(0.0, $this->engineKey, '1'), []);
        }
    };
}

it('CR-02: partir una sesión de 2 h en dos de 1 h a las mismas horas y en el mismo salón no cuenta como alternativa', function () {
    $current = [['day' => 1, 'starts_at' => '07:00', 'ends_at' => '09:00', 'room_id' => 'r1', 'kind' => 'teoria'], ['day' => 3, 'starts_at' => '07:00', 'ends_at' => '09:00', 'room_id' => 'r1', 'kind' => 'teoria']];
    $base = placementsInput([placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => $current])]);

    $result = placementsAction([placementsSplittingEngine()])->propose($base, 'parte', 3);

    expect($result->alternatives)->toBe([])
        ->and($result->stop)->toBe(PlacementStop::NoPlacement);
});

it('respeta el plazo: cada vuelta le da al motor los segundos que quedan y no empieza otra con menos de uno', function () {
    $time = new stdClass;
    $time->now = 100.0;
    $time->limits = [];
    $clock = fn (): float => $time->now;
    $engine = new class(new PhpHeuristicEngine(clock: $clock), $time) implements SolverEngine
    {
        public function __construct(private readonly PhpHeuristicEngine $inner, private readonly stdClass $time) {}

        public function key(): string
        {
            return 'reloj';
        }

        public function label(): string
        {
            return 'Con reloj';
        }

        public function supportedVersions(): array
        {
            return [1];
        }

        public function checksHardRules(): bool
        {
            return true;
        }

        public function solve(SolverInput $input, ?Closure $progress = null): SolverOutput
        {
            $this->time->limits[] = $input->timeLimitSeconds;
            $output = $this->inner->solve($input, $progress);
            $this->time->now += 1.6;

            return $output;
        }
    };
    $base = placementsInput([placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('07:00')])]);

    $result = placementsAction([$engine], $clock)->propose($base, 'reloj', 5);

    expect(ProposePlacements::TIME_LIMIT_SECONDS)->toBe(5)
        ->and($time->limits)->toBe([5, 3, 1])
        ->and($result->stop)->toBe(PlacementStop::TimeLimit)
        ->and(count($result))->toBeGreaterThanOrEqual(2)
        ->and($result->message())->toBe('Se acabó el tiempo del motor antes de encontrar más acomodos sin choques.');
});

it('plazo con el motor real: el reloj de la Action llega a la heurística y, si vence a mitad de una vuelta, lo dice', function () {
    $time = new stdClass;
    $time->now = 0.0;
    $clock = function () use ($time): float {
        $time->now += 0.5;

        return $time->now;
    };
    $groups = array_map(fn (int $n): array => placementsGroup("g{$n}", ['current_sessions' => placementsWeek(sprintf('%02d:00', 7 + $n % 6), $n % 2 === 0 ? 'r1' : 'r2')]), range(1, 10));

    $result = placementsAction(null, $clock)->propose(placementsInput($groups), PhpHeuristicEngine::KEY, 3);

    expect(placementsAction()->propose(placementsInput($groups), PhpHeuristicEngine::KEY, 3)->alternatives)->not->toBeEmpty()
        ->and($result->alternatives)->toBe([])
        ->and($result->stop)->toBe(PlacementStop::TimeLimit)
        ->and($result->message())->toBe('Se acabó el tiempo del motor antes de encontrar un acomodo sin choques.');
});

it('duras previas de la base: HC-08 (no depende del acomodo) no descarta las alternativas y sale como problema de la entrada', function () {
    $base = placementsInput([placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('07:00')])], ['remaining_hours' => 2]);

    $outputs = placementsAction()->propose($base, PhpHeuristicEngine::KEY, 2)->alternatives;

    expect($outputs)->toHaveCount(2);

    foreach ($outputs as $output) {
        expect($output->status)->toBe(RunStatus::Partial)
            ->and(array_unique(array_map(fn ($violation) => $violation->rule, $output->hardViolations)))->toBe(['HC-08']);
    }
});

it('rechaza un motor que no revisa reglas duras, varias alternativas sin HC-03 y fijar mal', function (string $case) {
    $base = placementsInput([
        placementsGroup('g1', ['teacher_id' => 't1']),
        placementsGroup('otro', ['movable' => false, 'fixed_sessions' => placementsWeek('09:00', 'r2')]),
    ]);
    $slots = fn (array $days): array => array_map(fn (array $slot): SessionSlot => SessionSlot::fromArray($slot), placementsWeek('10:00', 'r1', $days));

    match ($case) {
        'motor' => placementsAction([new FixedEngine])->propose($base, 'fixed'),
        'sin HC-03' => placementsAction()->propose(SolverInput::fromArray([...$base->toArray(), 'hard_rules' => ['HC-01', 'HC-02']]), PhpHeuristicEngine::KEY, 2),
        'fijar un fijo' => placementsAction()->propose($base, PhpHeuristicEngine::KEY, 1, ['otro' => $slots([1, 2, 3, 4])]),
        'fijar vacío' => placementsAction()->propose($base, PhpHeuristicEngine::KEY, 1, ['g1' => []]),
        'fijar otras horas' => placementsAction()->propose($base, PhpHeuristicEngine::KEY, 1, ['g1' => $slots([1, 2, 3])]),
    };
})->with(['motor', 'sin HC-03', 'fijar un fijo', 'fijar vacío', 'fijar otras horas'])->throws(InvalidArgumentException::class);

it('HC-03 en Avisa acepta pedir varias alternativas: las cohortes que apartan lo ya propuesto Bloquean en el motor', function () {
    $base = placementsInput([placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('07:00')])]);
    $warned = SolverInput::fromArray([...$base->toArray(), 'version' => 2, 'rule_states' => ['HC-01' => 'blocks', 'HC-02' => 'blocks', 'HC-03' => 'warns']]);

    expect(placementsAction()->propose($warned, PhpHeuristicEngine::KEY, 2)->alternatives)->not->toBeEmpty();
});

it('HC-03 en Bloquea acepta pedir varias alternativas', function () {
    $base = placementsInput([placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('07:00')])]);
    $blocks = SolverInput::fromArray([...$base->toArray(), 'version' => 2, 'rule_states' => ['HC-01' => 'blocks', 'HC-02' => 'blocks', 'HC-03' => 'blocks']]);

    expect(placementsAction()->propose($blocks, PhpHeuristicEngine::KEY, 2)->alternatives)->not->toBeEmpty();
});

it('HC-03 en Avisa en la base pero en Bloquea en el departamento del grupo movible permite varias alternativas', function () {
    $base = placementsInput([placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('07:00')])]);
    $input = SolverInput::fromArray([...$base->toArray(), 'version' => 2,
        'rule_states' => ['HC-01' => 'blocks', 'HC-02' => 'blocks', 'HC-03' => 'warns'],
        'department_rule_states' => ['d001' => ['HC-03' => 'blocks']]]);

    expect(placementsAction()->propose($input, PhpHeuristicEngine::KEY, 2)->alternatives)->not->toBeEmpty();
});

it('HC-03 en Bloquea en la base pero Apagado en el departamento del grupo movible rechaza varias alternativas', function () {
    $state = 'off';
    $base = placementsInput([placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('07:00')])]);
    $input = SolverInput::fromArray([...$base->toArray(), 'version' => 2,
        'rule_states' => ['HC-01' => 'blocks', 'HC-02' => 'blocks', 'HC-03' => 'blocks'],
        'department_rule_states' => ['d001' => ['HC-03' => $state]]]);

    expect(fn () => placementsAction()->propose($input, PhpHeuristicEngine::KEY, 2))
        ->toThrow(InvalidArgumentException::class, 'HC-03');
});

it('HC-03 en Bloquea en la base pero en Avisa en el departamento del grupo movible acepta varias alternativas', function () {
    $base = placementsInput([placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('07:00')])]);
    $input = SolverInput::fromArray([...$base->toArray(), 'version' => 2,
        'rule_states' => ['HC-01' => 'blocks', 'HC-02' => 'blocks', 'HC-03' => 'blocks'],
        'department_rule_states' => ['d001' => ['HC-03' => 'warns']]]);

    expect(placementsAction()->propose($input, PhpHeuristicEngine::KEY, 2)->alternatives)->not->toBeEmpty();
});

it('sin HC-03 se puede pedir una sola alternativa', function () {
    $base = placementsInput([placementsGroup('g1', ['teacher_id' => 't1', 'current_sessions' => placementsWeek('07:00')])]);

    expect(placementsAction()->propose(SolverInput::fromArray([...$base->toArray(), 'hard_rules' => ['HC-01', 'HC-02']]), PhpHeuristicEngine::KEY, 1)->stop)
        ->not->toBe(PlacementStop::TimeLimit);
});

it('desde la base: arma la entrada de los grupos pedidos, propone para un grupo virtual y no escribe nada', function () {
    RuleSetting::factory()->create(['rule' => 'HC-03', 'department_id' => null, 'state' => RuleState::Blocks]);
    $term = Term::factory()->create(['starts_on' => '2027-01-18']);
    $campus = Campus::factory()->create(['code' => 'P1']);
    $department = Department::factory()->create();
    $career = Career::factory()->create(['department_id' => $department->id]);
    $plan = StudyPlan::factory()->create(['career_id' => $career->id]);
    $subject = Subject::factory()->create(['department_id' => $department->id, 'code' => 'SCC-1', 'theory_hours' => 4, 'practice_hours' => 0]);
    $room = Room::factory()->create(['building_id' => Building::factory()->create(['campus_id' => $campus->id])->id, 'capacity' => 40]);
    $teacher = Teacher::factory()->create();
    TeacherPosition::factory()->for($teacher)->tiempoCompleto()->create();
    $group = Group::factory()->create(['term_id' => $term->id, 'campus_id' => $campus->id, 'modality_id' => modalityOf('PRES')->id, 'subject_id' => $subject->id,
        'owner_career_id' => $career->id, 'study_plan_id' => $plan->id, 'semester' => 1, 'capacity' => 30, 'teacher_id' => $teacher->id]);

    foreach ([1, 2, 3, 4] as $day) {
        GroupSession::factory()->for($group)->inRoom($room)->on($day, '07:00', '08:00')->create();
    }

    $virtual = new GroupInput("new:SCC-1:P1:{$career->id}", 'P1', 'SCC-1', $department->id, $career->id, $plan->id, 1, 4, 0, false, 30, $teacher->id, [], [], [], true);

    $outputs = app(ProposePlacements::class)->handle($term, modalityOf('PRES'), [], PhpHeuristicEngine::KEY, 2, [$virtual])->alternatives;

    expect($outputs)->not->toBeEmpty()
        ->and(placementsOf($outputs[0], $virtual->id))->toHaveCount(4)
        ->and(collect(placementsOf($outputs[0], $virtual->id))->every(fn (ProposedSession $s): bool => $s->startsAt !== '07:00' && $s->kind === SessionKind::Theory))->toBeTrue()
        ->and(GroupSession::query()->count())->toBe(4)
        ->and(SolverRun::query()->count())->toBe(0);
});
