<?php

use App\Modules\Core\Tutorials\TutorialRegistry;
use App\Modules\Core\Tutorials\TutorialScript;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Tutorials\SelectionTutorial;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Finder\Finder;

/*
| El escenario y los pasos de «Elección de materias» (TU-04, TU-09): el JSON de ejemplo es válido, cada paso apunta a
| algo que existe (sus grupos en el escenario, sus `data-testid` en el Blade) y las acciones del ejemplo siguen las
| reglas de la selección (SEL-01 a SEL-05, SEL-12, HC-01) con sus mismos mensajes.
*/

function selectionScript(): TutorialScript
{
    return TutorialScript::load(app(TutorialRegistry::class)->find(SelectionTutorial::KEY)->script);
}

it('TU-09: el escenario y los pasos de la elección son válidos', function () {
    expect(SelectionTutorial::errors(SelectionTutorial::scenario()))->toBe([])
        ->and(selectionScript()->rawSteps())->toHaveCount(27)
        ->and(selectionScript()->title())->toBe('Elección de materias');
});

it('TU-09: el escenario es ficticio: la docente es la Mtra. Ejemplo y todos los nombres dicen «Ejemplo»', function () {
    $scenario = SelectionTutorial::scenario();
    $names = [...array_column($scenario['order'], 'name'), ...array_column($scenario['prior_rows'], 'name'), $scenario['turns']['other']['name']];

    expect($scenario['teacher']['name'])->toBe('Mtra. Ejemplo')
        ->and(array_filter($names, fn (string $name): bool => ! str_contains($name, 'Ejemplo')))->toBe([])
        ->and(array_filter(array_column($scenario['groups'], 'name'), fn (string $name): bool => ! str_contains($name, 'de ejemplo')))->toBe([]);
});

it('TU-04: cada paso apunta a grupos del escenario y a elementos que existen en el Blade', function () {
    $groups = array_column(SelectionTutorial::scenario()['groups'], 'id');
    $blade = '';

    foreach (Finder::create()->files()->in([base_path('app/Modules'), base_path('resources/views')])->name('*.blade.php') as $file) {
        $blade .= $file->getContents();
    }

    $missing = [];

    foreach (selectionScript()->rawSteps() as $step) {
        foreach ([...$step['scene']['mine'] ?? [], ...isset($step['scene']['group']) ? [$step['scene']['group']] : []] as $id) {
            if (! in_array($id, $groups, true)) {
                $missing[] = "{$step['id']}: grupo {$id}";
            }
        }

        $selectors = implode(' ', array_filter([$step['target'] ?? null, $step['targetPhone'] ?? null, $step['await']['selector'] ?? null, $step['await']['then'] ?? null]));
        preg_match_all('/data-testid=([a-z0-9-]+)/', $selectors, $matches);

        foreach ($matches[1] as $testid) {
            $card = str_starts_with($testid, 'selection-card-') ? substr($testid, strlen('selection-card-')) : null;
            $found = match (true) {
                $card !== null => in_array($card, $groups, true),
                str_starts_with($testid, 'selection-strip-'), str_starts_with($testid, 'selection-picks-'), str_starts_with($testid, 'order-tier-') => true,
                default => str_contains($blade, 'data-testid="'.$testid.'"'),
            };

            if (! $found) {
                $missing[] = "{$step['id']}: {$testid}";
            }
        }
    }

    expect($missing)->toBe([]);
});

it('TU-09: el texto incluye lo confirmado y deja fuera el tope de 44 h, el lugar en el ranking y el aviso de 10 minutos', function () {
    $text = mb_strtolower(implode(' ', array_map(fn (array $step): string => $step['title'].' '.$step['body'].' '.($step['bodyPhone'] ?? ''), selectionScript()->rawSteps())));

    expect($text)->toContain('solo puedes soltar los grupos que tú tomaste')
        ->toContain('42 h')
        ->not->toContain('44 h')
        ->not->toContain('ranking')
        ->not->toContain('10 minutos');
});

it('SEL-02 en el ejemplo: los salones salen con la regla de la selección y sus motivos', function () {
    $rooms = SelectionTutorial::of(SelectionTutorial::initialState())->rooms('g-e5');

    expect(array_column($rooms['eligible'], 'code'))->toBe(['704', '705'])
        ->and(array_column($rooms['rejected'], 'reason', 'code'))->toMatchArray([
            '701' => 'Ocupado a esa hora',
            '702' => 'Bloqueado',
            '703' => 'No le cabe el grupo',
            '708' => 'Apartada para materias de sala',
            'LB1' => 'Solo para materias de laboratorio',
        ]);
});

it('SEL-05 en el ejemplo: solo se toma en su turno, un grupo libre y sin choque (HC-01)', function () {
    $scenario = SelectionTutorial::of(SelectionTutorial::initialState());

    expect(fn () => $scenario->pick('g-e5', 'r-704'))->toThrow(ValidationException::class, 'Eliges solo en tu turno.');

    $turn = $scenario->withScene(['stage' => 'turno']);

    expect(fn () => $turn->pick('g-0007-e2', null))->toThrow(ValidationException::class, 'Este grupo ya fue asignado.')
        ->and(fn () => $turn->pick('g-0010-e1', null))->toThrow(ValidationException::class, 'Choca con tu ISC-0002 E3.')
        ->and(fn () => $turn->pick('g-e5', 'r-701'))->toThrow(ValidationException::class, 'Elige un salón para el grupo.')
        ->and($turn->pick('g-e5', 'r-704')->state()['mine'])->toHaveKey('g-e5', '704')
        ->and($turn->pick('g-0011-e4', null)->state()['mine'])->toHaveKey('g-0011-e4', null);
});

it('SEL-05 en el ejemplo: en su turno suelta solo los grupos suyos', function () {
    $turn = SelectionTutorial::of(SelectionTutorial::initialState())->withScene(['stage' => 'turno']);

    expect($turn->release('g-0002-e3')->state()['mine'])->not->toHaveKey('g-0002-e3')
        ->and(fn () => $turn->release('g-e5'))->toThrow(ValidationException::class, 'Ese grupo no es tuyo.')
        ->and(fn () => $turn->withScene(['stage' => 'otro'])->release('g-0002-e3'))->toThrow(ValidationException::class);
});

it('SEL-12 en el ejemplo: fuera del margen termina solo con la casilla; con menos horas va a la ronda extra', function () {
    $turn = SelectionTutorial::of(SelectionTutorial::initialState())->withScene(['stage' => 'turno']);

    expect(fn () => $turn->finish(false))->toThrow(ValidationException::class, 'marca la casilla para continuar')
        ->and($turn->finish(true)[1])->toBe('extra')
        ->and($turn->pick('g-e5', 'r-704')->finish(false))->sequence(
            fn ($scenario) => $scenario->stage()->toBe('hecho'),
            fn ($outcome) => $outcome->toBe('done'),
        );
});

it('TU-04: cada etapa pinta la barra y la insignia que le tocan', function (string $stage, string $kind, SelectionStatus $status) {
    $scenario = SelectionTutorial::of(SelectionTutorial::initialState())->withScene(['stage' => $stage]);

    expect($scenario->bar(now()->toImmutable())['kind'])->toBe($kind)
        ->and($scenario->selection()->status)->toBe($status)
        ->and($scenario->selection()->exists)->toBeFalse();
})->with([
    ['publicada', 'published', SelectionStatus::Published],
    ['otro', 'other', SelectionStatus::Running],
    ['turno', 'mine', SelectionStatus::Running],
    ['hecho', 'done', SelectionStatus::Running],
    ['extra', 'extra', SelectionStatus::Running],
    ['terminada', 'finished', SelectionStatus::Finished],
    ['previa', 'published', SelectionStatus::Published],
]);
