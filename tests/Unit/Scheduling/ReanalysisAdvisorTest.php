<?php

use App\Modules\AcademicLoad\Queries\ReanalysisRow;
use App\Modules\Core\Support\RuleConfig;
use App\Modules\Demand\Enums\DemandBalance;
use App\Modules\Demand\Rules\DemandSettings;
use App\Modules\Scheduling\Enums\ReanalysisSuggestionKind;
use App\Modules\Scheduling\Rules\Reanalysis\AdvisorGroup;
use App\Modules\Scheduling\Rules\Reanalysis\AdvisorRoom;
use App\Modules\Scheduling\Rules\Reanalysis\AdvisorSession;
use App\Modules\Scheduling\Rules\Reanalysis\NewGroupBase;
use App\Modules\Scheduling\Rules\Reanalysis\ReanalysisSuggestion;
use App\Modules\Scheduling\Rules\ReanalysisAdvisor;

/*
| Las sugerencias del re-análisis de una materia en un campus (tarea 8.3a): con lo esperado de cada carrera (RA-04) y los
| grupos vivos, propone ampliar un cupo dentro de HC-05 y HC-07, cambiar a un salón más grande libre a la misma hora,
| propone abrir un grupo para cada carrera que sigue faltante (8.3b; su horario y salón los trae el motor) y cerrar un grupo
| sobrante reubicando sus lugares.
| Las carreras de primer semestre no se clasifican (RA-09) y no dan sugerencias.
*/

function advisorRow(string $career, int $expected, bool $firstSemester = false): ReanalysisRow
{
    return new ReanalysisRow(
        campusId: 'C2', campusCode: 'C2', campusName: 'Campus II',
        careerId: $career, careerCode: $career, careerName: $career,
        subjectId: 'S', subjectCode: 'ACF-0902', subjectName: 'Cálculo Integral',
        semester: $firstSemester ? 1 : 2, forecasted: true, expectedStudents: $expected, suggestedGroups: 1, newStudents: null,
        offeredSeats: 0, offeredGroups: 0, isFirstSemester: $firstSemester,
        balance: $firstSemester ? null : DemandBalance::Adjusted, needsReview: false, insufficientHistory: false, computedAt: null,
    );
}

function advisorRoom(string $code, int $capacity, ?string $loanFrom = null): AdvisorRoom
{
    return new AdvisorRoom("room-{$code}", $code, $capacity, $loanFrom);
}

/**
 * @param  list<AdvisorRoom>  $larger
 */
function advisorSession(string $id, ?AdvisorRoom $room, array $larger = [], int $day = 1, string $startsAt = '07:00', string $endsAt = '09:00'): AdvisorSession
{
    return new AdvisorSession($id, $day, $startsAt, $endsAt, $room, $larger);
}

/**
 * @param  array<string, int>  $quotas
 * @param  list<AdvisorSession>|null  $sessions  por omisión, una sesión en un salón de 50
 */
function advisorGroup(string $code, int $capacity, array $quotas, ?array $sessions = null, ?string $teacher = null, int $held = 0): AdvisorGroup
{
    return new AdvisorGroup("group-{$code}", $code, $capacity, $quotas, $sessions ?? [advisorSession("s-{$code}", advisorRoom("R-{$code}", 50))], $held, $teacher);
}

/**
 * Cálculo Integral en C2 con grupos de 35, con el plan vigente de las carreras dadas (semestre 2).
 *
 * @param  list<string>  $careers
 */
function advisorOpening(array $careers = ['ISIC', 'IIND'], int $capacity = 35): NewGroupBase
{
    return new NewGroupBase('S', 'ACF-0902', 'C2', 'C2', $capacity, array_fill_keys($careers, ['studyPlanId' => 'plan', 'semester' => 2]));
}

/**
 * @param  list<ReanalysisRow>  $rows
 * @param  list<AdvisorGroup>  $groups
 * @return array<string, ReanalysisSuggestion>
 */
function adviseBlock(array $rows, array $groups, ?NewGroupBase $opening = null, ?RuleConfig $rules = null): array
{
    $suggestions = (new ReanalysisAdvisor)->advise($rows, $groups, [], DemandSettings::fromValues([]), $opening, $rules);

    return array_column(array_map(fn (ReanalysisSuggestion $suggestion): array => [$suggestion->key, $suggestion], $suggestions), 1, 0);
}

describe('faltante', function () {
    it('HC-07: amplía el cupo de la carrera con lo que el grupo tiene libre, sin subir la capacidad', function () {
        $suggestions = adviseBlock([advisorRow('ISIC', 50)], [advisorGroup('A', 50, ['ISIC' => 40])]);

        $expand = $suggestions['expand_quota:group-A:ISIC'];

        expect(array_keys($suggestions))->toBe(['expand_quota:group-A:ISIC'])
            ->and($expand->kind)->toBe(ReanalysisSuggestionKind::ExpandQuota)
            ->and($expand->title)->toBe('Ampliar el cupo de ISIC en el grupo A de 40 a 50')
            ->and($expand->seats)->toBe(10)
            ->and($expand->maxSeats)->toBe(10)
            ->and($expand->raisesCapacity)->toBeFalse()
            ->and($expand->evidence)->toContain('ISIC: 50 esperados · 40 lugares · faltan 10')
            ->and($expand->effect)->not->toContain('La capacidad del grupo A sube de 50 a 50.');
    });

    it('HC-05: si el grupo está lleno, sube su capacidad hasta su salón y da los lugares nuevos a la carrera', function () {
        $suggestions = adviseBlock([advisorRow('ISIC', 50)], [advisorGroup('A', 40, ['ISIC' => 40], teacher: 'Ana Ruiz')]);

        $expand = $suggestions['expand_quota:group-A:ISIC'];

        expect($expand->seats)->toBe(10)
            ->and($expand->raisesCapacity)->toBeTrue()
            ->and($expand->evidence)->toContain('Grupo A: 40 de 40 lugares repartidos · salón R-A de 50 (HC-05)')
            ->and($expand->effect)->toContain('La capacidad del grupo A sube de 40 a 50, dentro de su salón (HC-05, HC-07).')
            ->and($expand->effect)->toContain('Toca a ISIC y a Ana Ruiz, que conserva su horario.');
    });

    it('HC-07: lo que apartan las propuestas de grupo compartido no se reparte', function () {
        $suggestions = adviseBlock([advisorRow('ISIC', 60)], [advisorGroup('A', 50, ['ISIC' => 40], held: 5)]);

        expect($suggestions['expand_quota:group-A:ISIC']->seats)->toBe(5);
    });

    it('si no cabe en su salón, sugiere uno más grande libre a la misma hora y subir el cupo hasta él', function () {
        $sessions = [advisorSession('s-A', advisorRoom('R-A', 50), [advisorRoom('L-60', 60), advisorRoom('L-80', 80)])];
        $suggestions = adviseBlock([advisorRow('ISIC', 65)], [advisorGroup('A', 50, ['ISIC' => 50], $sessions)]);

        $room = $suggestions['change_room:group-A:ISIC'];

        expect(array_keys($suggestions))->toBe(['change_room:group-A:ISIC'])
            ->and($room->title)->toBe('Cambiar el salón del grupo A: R-A → L-80')
            ->and($room->seats)->toBe(15)
            ->and($room->maxSeats)->toBe(30)
            ->and($room->moves)->toHaveCount(1)
            ->and($room->moves[0]['to']->code)->toBe('L-80')
            ->and($room->evidence)->toContain('L-80: 80 lugares · libre lun 7:00–9:00')
            ->and($room->effect)->toContain('La capacidad del grupo A sube de 50 a 65 y ISIC pasa de 50 a 65 lugares.');
    });

    it('elige el salón más chico que alcanza', function () {
        $sessions = [advisorSession('s-A', advisorRoom('R-A', 40), [advisorRoom('L-60', 60), advisorRoom('L-80', 80)])];
        $suggestions = adviseBlock([advisorRow('ISIC', 55)], [advisorGroup('A', 40, ['ISIC' => 40], $sessions)]);

        $room = $suggestions['change_room:group-A:ISIC'];

        expect($room->moves[0]['to']->code)->toBe('L-60')
            ->and($room->seats)->toBe(15)
            ->and($room->maxSeats)->toBe(20)
            ->and($room->effect)->not->toContain('Pide el préstamo de L-60 a Sistemas (HC-10).')
            ->and($room->asksLoan())->toBeFalse();
    });

    it('HC-10: un salón de otro departamento se sugiere diciendo que pide préstamo', function () {
        $sessions = [advisorSession('s-A', advisorRoom('R-A', 40), [advisorRoom('L-60', 60, 'Sistemas')])];
        $suggestions = adviseBlock([advisorRow('ISIC', 55)], [advisorGroup('A', 40, ['ISIC' => 40], $sessions)]);

        expect($suggestions['change_room:group-A:ISIC']->effect)->toContain('Pide el préstamo de L-60 a Sistemas (HC-10).')
            ->and($suggestions['change_room:group-A:ISIC']->asksLoan())->toBeTrue();
    });

    it('si nada de lo anterior alcanza, propone abrir un grupo para cada carrera que sigue faltante, con lo que le falta como cupo', function () {
        $suggestions = adviseBlock([advisorRow('ISIC', 70), advisorRow('IIND', 20)], [
            advisorGroup('A', 40, ['ISIC' => 40]),
            advisorGroup('B', 10, ['IIND' => 10], [advisorSession('s-B', null)]),
        ], advisorOpening());

        $open = $suggestions['open_group:ISIC'];

        expect(array_keys($suggestions))->toBe(['expand_quota:group-A:ISIC', 'open_group:ISIC', 'open_group:IIND'])
            ->and($open->isApplicable())->toBeTrue()
            ->and($open->title)->toBe('Abrir un grupo de ACF-0902 para ISIC')
            ->and($open->careerId)->toBe('ISIC')
            ->and($open->seats)->toBe(20)
            ->and($open->newGroup->capacity)->toBe(35)
            ->and($open->newGroup->seats)->toBe(20)
            ->and($open->newGroup->studyPlanId)->toBe('plan')
            ->and($open->newGroup->cohortKey())->toBe('plan:plan:2:C2')
            ->and($open->evidence)->toBe(['ISIC: faltan 20 lugares aunque se amplíen los grupos que caben', 'Ningún grupo crece más: su salón no da para más y no hay uno mayor libre a su hora (HC-05)'])
            ->and($open->effect)->toBe(['Grupo nuevo en C2, suelto, con la clave que le toque por su hora.', 'Capacidad 35 · 20 lugares para ISIC (semestre 2).', 'Sin docente: asígnalo en Asignación docente.'])
            ->and(array_keys($open->expected))->toBe(['group-A', 'group-B'])
            ->and($suggestions['open_group:IIND']->seats)->toBe(10);
    });

    it('el cupo del grupo nuevo llega hasta su capacidad', function () {
        $suggestions = adviseBlock([advisorRow('ISIC', 150)], [advisorGroup('A', 50, ['ISIC' => 50])], advisorOpening(capacity: 30));

        expect($suggestions['open_group:ISIC']->seats)->toBe(30)
            ->and($suggestions['open_group:ISIC']->evidence[0])->toBe('ISIC: faltan 100 lugares aunque se amplíen los grupos que caben');
    });

    it('sin campus o sin plan vigente de la carrera, solo avisa que hace falta abrir un grupo, sin acción', function () {
        $rows = [advisorRow('ISIC', 70)];
        $groups = [advisorGroup('A', 50, ['ISIC' => 50])];
        $withoutCampus = adviseBlock($rows, $groups)['open_group:ISIC'];
        $withoutPlan = adviseBlock($rows, $groups, advisorOpening(['IIND']))['open_group:ISIC'];

        expect($withoutCampus->isApplicable())->toBeFalse()
            ->and($withoutCampus->newGroup)->toBeNull()
            ->and($withoutCampus->title)->toBe('Hace falta abrir un grupo para ISIC')
            ->and($withoutCampus->effect)->toBe(['Ábrelo en Horarios: la materia no tiene campus en esta modalidad.'])
            ->and($withoutPlan->isApplicable())->toBeFalse()
            ->and($withoutPlan->effect)->toBe(['Ábrelo en Horarios: ISIC no tiene un plan vigente con la materia.']);
    });

    it('dos grupos no se llevan el mismo salón a la misma hora', function () {
        $big = advisorRoom('L-90', 90);
        $suggestions = adviseBlock([advisorRow('ISIC', 200)], [
            advisorGroup('A', 50, ['ISIC' => 50], [advisorSession('s-A', advisorRoom('R-A', 50), [$big])]),
            advisorGroup('B', 50, ['ISIC' => 50], [advisorSession('s-B', advisorRoom('R-B', 50), [$big])]),
        ]);

        expect(array_keys($suggestions))->toBe(['change_room:group-A:ISIC', 'open_group:ISIC'])
            ->and($suggestions['change_room:group-A:ISIC']->seats)->toBe(40)
            ->and($suggestions['open_group:ISIC']->evidence[0])->toBe('ISIC: faltan 60 lugares aunque se amplíen los grupos que caben');
    });
});

describe('sobrante', function () {
    it('cierra el grupo que sobra y reubica en los que quedan los lugares que hacen falta (HC-07)', function () {
        $suggestions = adviseBlock([advisorRow('ISIC', 50)], [
            advisorGroup('D', 50, ['ISIC' => 40], teacher: 'Ana Ruiz'),
            advisorGroup('E', 45, ['ISIC' => 25]),
        ]);

        $close = $suggestions['close_group:group-E'];

        expect(array_keys($suggestions))->toBe(['close_group:group-E'])
            ->and($close->title)->toBe('Cerrar el grupo E')
            ->and($close->warning)->toBeNull()
            ->and($close->blockedReason)->toBeNull()
            ->and($close->relocations)->toBe([['groupId' => 'group-D', 'groupCode' => 'D', 'careerId' => 'ISIC', 'careerCode' => 'ISIC', 'seats' => 10]])
            ->and($close->evidence)->toContain('ISIC: 50 esperados · 65 lugares · sobran 15')
            ->and($close->effect)->toContain('Sus lugares pasan a: grupo D (ISIC +10).')
            ->and($close->effect)->toContain('Toca a ISIC.');
    });

    it('sugiere cerrar el que no deja a ninguna carrera en faltante; si tiene docente, lo advierte y no se aplica hasta quitárselo', function () {
        $suggestions = adviseBlock([advisorRow('ISIC', 30)], [
            advisorGroup('D', 45, ['ISIC' => 45], teacher: 'Ana Ruiz'),
            advisorGroup('E', 20, ['ISIC' => 20], teacher: 'Luis Soto'),
        ]);

        $close = $suggestions['close_group:group-E'];

        expect(array_keys($suggestions))->toBe(['close_group:group-E'])
            ->and($close->relocations)->toBe([])
            ->and($close->effect)->toContain('Nadie pierde lugar: los grupos que quedan alcanzan.')
            ->and($close->warning)->toBe('Luis Soto imparte el grupo E (2 h a la semana): al cerrarlo deja de impartirlo y se le avisa al republicar (RA-05).')
            ->and($close->blockedReason)->toBe('Primero quita a Luis Soto del grupo E en Asignación docente; luego lo puedes cerrar.');
    });

    it('no sugiere cerrar un grupo que otra sugerencia amplía, y cuenta lo que queda con los lugares de ahora', function () {
        $suggestions = adviseBlock([advisorRow('X', 50), advisorRow('Y', 10)], [
            advisorGroup('A', 40, ['X' => 20, 'Y' => 15]),
            advisorGroup('B', 60, ['X' => 20, 'Y' => 5], [advisorSession('s-B', advisorRoom('R-B', 60))], teacher: 'Ana Ruiz'),
        ]);

        expect(array_keys($suggestions))->toBe(['expand_quota:group-A:X']);
    });

    it('al cerrar, dice que se cancelan las propuestas de grupo compartido que apartan lugares en él', function () {
        $suggestions = adviseBlock([advisorRow('Y', 10)], [
            advisorGroup('D', 30, ['Y' => 20]),
            advisorGroup('E', 30, ['Y' => 15], held: 5),
        ]);

        expect($suggestions['close_group:group-E']->effect)->toContain('Se cancelan sus propuestas de grupo compartido, que apartan 5 lugares.');
    });

    it('no sugiere cerrar si dejaría a una carrera en faltante', function () {
        expect(adviseBlock([advisorRow('ISIC', 30)], [advisorGroup('D', 45, ['ISIC' => 45])]))->toBe([]);
    });

    it('al cerrar, una carrera sin clasificar conserva todos sus lugares o no se cierra', function () {
        $suggestions = adviseBlock([advisorRow('ISIC', 10), advisorRow('IIND', 30, firstSemester: true)], [
            advisorGroup('D', 45, ['ISIC' => 10, 'IIND' => 15]),
            advisorGroup('E', 45, ['ISIC' => 30]),
        ]);

        expect(array_keys($suggestions))->toBe(['close_group:group-E']);
    });
});

it('RA-09: una materia de primer semestre no se clasifica ni da sugerencias', function () {
    expect(adviseBlock([advisorRow('ISIC', 90, firstSemester: true)], [advisorGroup('A', 40, ['ISIC' => 40])]))->toBe([]);
});

it('deja de sugerir en cuanto la carrera queda dentro del umbral (RA-04)', function () {
    $sessions = [advisorSession('s-A', advisorRoom('R-A', 50), [advisorRoom('L-80', 80)])];

    expect(array_keys(adviseBlock([advisorRow('ISIC', 58)], [advisorGroup('A', 40, ['ISIC' => 40], $sessions)])))->toBe(['expand_quota:group-A:ISIC']);
});

it('una carrera ajustada no da sugerencias', function () {
    expect(adviseBlock([advisorRow('ISIC', 44)], [advisorGroup('A', 40, ['ISIC' => 40])]))->toBe([]);
});

describe('estados de las reglas (RC-01)', function () {
    function advisorRules(array $base): RuleConfig
    {
        $snapshot = RuleConfig::factory()->snapshot();
        $snapshot['base'] = [...$snapshot['base'], ...$base];

        return RuleConfig::fromSnapshot($snapshot);
    }

    it('RC-01: con HC-05 apagado la ampliación de cupo no se limita al salón más chico', function () {
        $group = fn () => [advisorGroup('A', 40, ['ISIC' => 40])];

        $blocks = adviseBlock([advisorRow('ISIC', 60)], $group(), rules: advisorRules(['HC-05' => 'blocks']))['expand_quota:group-A:ISIC'];
        $off = adviseBlock([advisorRow('ISIC', 60)], $group(), rules: advisorRules(['HC-05' => 'off']))['expand_quota:group-A:ISIC'];

        expect($blocks->seats)->toBe(10)
            ->and($blocks->effect)->toContain('La capacidad del grupo A sube de 40 a 50, dentro de su salón (HC-05, HC-07).')
            ->and($off->seats)->toBe(20)
            ->and($off->raisesCapacity)->toBeTrue()
            ->and($off->effect)->toContain('La capacidad del grupo A sube de 40 a 60.')
            ->and($off->evidence)->not->toContain('Grupo A: 40 de 40 lugares repartidos · salón R-A de 50 (HC-05)');
    });

    it('HC-07 apagado: con HC-05 bloqueando el cupo no pasa del salón y se marca la subida de capacidad que Apply hace', function () {
        $group = fn () => [advisorGroup('A', 40, ['ISIC' => 40])];

        $blocks = adviseBlock([advisorRow('ISIC', 60)], $group(), rules: advisorRules(['HC-07' => 'off', 'HC-05' => 'blocks']))['expand_quota:group-A:ISIC'];
        $off = adviseBlock([advisorRow('ISIC', 60)], $group(), rules: advisorRules(['HC-07' => 'off', 'HC-05' => 'off']))['expand_quota:group-A:ISIC'];

        expect($blocks->seats)->toBe(10)
            ->and($blocks->raisesCapacity)->toBeTrue()
            ->and($off->seats)->toBe(20)
            ->and($off->raisesCapacity)->toBeTrue();
    });

    it('de fábrica (null) conserva el comportamiento de hoy', function () {
        $group = fn () => [advisorGroup('A', 40, ['ISIC' => 40])];

        $default = adviseBlock([advisorRow('ISIC', 60)], $group());
        $factory = adviseBlock([advisorRow('ISIC', 60)], $group(), rules: RuleConfig::factory());

        expect($default['expand_quota:group-A:ISIC']->seats)->toBe(10)
            ->and($factory['expand_quota:group-A:ISIC']->seats)->toBe(10);

        it('HC-05: con 10 % de sobrecupo, el grupo sube hasta lo que admite su salón con el sobrecupo', function () {
            $group = new AdvisorGroup('group-A', 'A', 40, ['ISIC' => 40], [advisorSession('s-A', advisorRoom('R-A', 50))], 0, null, null, roomOverbookingPct: 10);

            $expand = adviseBlock([advisorRow('ISIC', 60)], [$group])['expand_quota:group-A:ISIC'];

            expect($expand->seats)->toBe(15) // 50 * 1.10 = 55
                ->and($expand->raisesCapacity)->toBeTrue();
        });
    });
});
