<?php

use App\Modules\Core\Enums\ConflictRuleFamily;
use App\Modules\Core\Enums\ConflictRuleKind;
use App\Modules\Core\Enums\RuleState;
use App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog;
use App\Modules\Core\Rules\Conflicts\ConflictRuleDefinition;
use App\Modules\Core\Rules\Conflicts\ConflictRuleLock;

it('RC-01: lista todos los choques de la tabla 5.1 en orden', function () {
    $hc = array_map(fn (int $n) => sprintf('HC-%02d', $n), range(1, 13));
    $sc = array_map(fn (int $n) => sprintf('SC-%02d', $n), range(1, 9));

    expect(array_keys(ConflictRuleCatalog::all()))->toBe([...$hc, 'HC-22', 'HC-23', 'HC-24', ...$sc]);
});

it('RC-03: HC-01 y HC-02 son físicos y solo admiten Bloquea', function () {
    foreach (['HC-01', 'HC-02'] as $id) {
        $rule = ConflictRuleCatalog::get($id);
        expect($rule->lock->kind)->toBe('physical')
            ->and($rule->allowedStates)->toBe([RuleState::Blocks]);
    }
});

it('RC-03: HC-08 y HC-24 llevan candado de lineamiento y no admiten Apagado', function () {
    foreach (['HC-08' => 'reglamento-docente-tecnm#art-147', 'HC-24' => 'reglamento-docente-tecnm#art-156'] as $id => $article) {
        $rule = ConflictRuleCatalog::get($id);
        expect($rule->lock->kind)->toBe('guideline')
            ->and($rule->lock->guidelineArticle)->toBe($article)
            ->and($rule->allows(RuleState::Off))->toBeFalse()
            ->and($rule->allows(RuleState::Warns))->toBeTrue();
    }
});

it('C7: HC-03 y HC-12 arrancan en Avisa; HC-08, HC-23 y HC-24 también; el resto, Bloquea', function () {
    $warns = ['HC-03', 'HC-12', 'HC-08', 'HC-23', 'HC-24'];

    foreach (ConflictRuleCatalog::all() as $id => $rule) {
        $expected = $rule->kind === ConflictRuleKind::Soft || in_array($id, $warns, true) ? RuleState::Warns : RuleState::Blocks;
        expect($rule->defaultState)->toBe($expected, $id);
    }
});

it('C6: HC-24 de fábrica es Avisa y permite Bloquea', function () {
    $rule = ConflictRuleCatalog::get('HC-24');

    expect($rule->defaultState)->toBe(RuleState::Warns)->and($rule->allows(RuleState::Blocks))->toBeTrue();
});

it('las reglas blandas admiten solo Avisa y Apagado', function () {
    foreach (range(1, 9) as $n) {
        $rule = ConflictRuleCatalog::get(sprintf('SC-%02d', $n));
        expect($rule->kind)->toBe(ConflictRuleKind::Soft)
            ->and($rule->allowedStates)->toBe([RuleState::Warns, RuleState::Off]);
    }
});

it('cada parámetro citado por una regla es una llave válida y cada regla aplica en algún lugar', function () {
    foreach (ConflictRuleCatalog::all() as $id => $rule) {
        foreach ($rule->parameters as $key) {
            expect($key)->toMatch('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $id);
        }
        expect($rule->appliesTo)->not->toBeEmpty($id)
            ->and($rule->label)->not->toBe('')
            ->and($rule->summary)->not->toBe('');
    }
});

it('el motor no recibe HC-22, HC-23 ni HC-24', function () {
    foreach (['HC-22', 'HC-23', 'HC-24'] as $id) {
        expect(ConflictRuleCatalog::get($id)->appliesTo)->not->toContain('motor');
    }
    expect(ConflictRuleCatalog::get('HC-01')->appliesTo)->toContain('motor');
});

it('agrupa en las cuatro familias', function () {
    $families = array_unique(array_map(fn ($r) => $r->family, ConflictRuleCatalog::all()), SORT_REGULAR);

    expect($families)->toHaveCount(count(ConflictRuleFamily::cases()));
});

it('get de un id desconocido lanza OutOfBoundsException', function () {
    expect(ConflictRuleCatalog::has('HC-99'))->toBeFalse();
    ConflictRuleCatalog::get('HC-99');
})->throws(OutOfBoundsException::class, 'La regla «HC-99» no está en el catálogo de choques.');

it('el constructor rechaza un estado de fábrica no permitido o un candado físico con otros estados', function () {
    $make = fn (array $states, RuleState $default, ?ConflictRuleLock $lock) => new ConflictRuleDefinition(
        'HC-99', ConflictRuleKind::Hard, ConflictRuleFamily::Groups, 'x', 'x', $states, $default, $lock, [], 'Supuesto', ['editor'],
    );

    expect(fn () => $make([RuleState::Blocks], RuleState::Warns, null))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $make([RuleState::Blocks, RuleState::Warns], RuleState::Blocks, ConflictRuleLock::physical()))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $make([RuleState::Warns, RuleState::Off], RuleState::Warns, ConflictRuleLock::guideline('a#b')))->toThrow(InvalidArgumentException::class);
});

it('el candado exige artículo solo si es de lineamiento', function () {
    expect(fn () => new ConflictRuleLock('guideline'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new ConflictRuleLock('physical', 'x'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new ConflictRuleLock('otro'))->toThrow(InvalidArgumentException::class);
});

it('processRules lista HC-14 a HC-21 y los umbrales que viven en el código', function () {
    $rules = ConflictRuleCatalog::processRules();
    $ids = array_column($rules, 'id');

    expect($rules)->toHaveCount(10)
        ->and($ids[0])->toBe('HC-14')
        ->and(end($ids))->toBe('SV-01');
    foreach ($rules as $rule) {
        expect($rule['label'])->not->toBe('')->and($rule['summary'])->not->toBe('');
    }
});

it('reutiliza las mismas definiciones entre llamadas (memoizado)', function () {
    expect(ConflictRuleCatalog::get('HC-01'))->toBe(ConflictRuleCatalog::get('HC-01'))
        ->and(ConflictRuleCatalog::all()['HC-01'])->toBe(ConflictRuleCatalog::get('HC-01'));
});

it('RC-01: los helpers de ids salen del catálogo', function () {
    expect(ConflictRuleCatalog::softIds())->toBe(array_map(fn (int $n) => sprintf('SC-%02d', $n), range(1, 9)))
        ->and(ConflictRuleCatalog::idsOf(ConflictRuleFamily::Rooms, ConflictRuleKind::Hard, RuleState::Blocks))
        ->toBe(['HC-02', 'HC-05', 'HC-06', 'HC-10', 'HC-11'])
        ->and(ConflictRuleCatalog::idsOf(ConflictRuleFamily::Teachers, ConflictRuleKind::Hard, RuleState::Blocks))
        ->toBe(['HC-01', 'HC-09', 'HC-22']);
});

it('RC-03: physicalIds son HC-01 y HC-02', function () {
    expect(ConflictRuleCatalog::physicalIds())->toBe(['HC-01', 'HC-02']);
});

it('RC-02: groupScopedIds son reglas duras que existen en el catálogo', function () {
    $ids = ConflictRuleCatalog::groupScopedIds();

    expect($ids)->not->toBeEmpty();
    foreach ($ids as $id) {
        expect(ConflictRuleCatalog::has($id))->toBeTrue()
            ->and(ConflictRuleCatalog::get($id)->kind)->toBe(ConflictRuleKind::Hard);
    }
});
