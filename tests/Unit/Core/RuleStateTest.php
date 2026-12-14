<?php

use App\Modules\Core\Enums\RuleState;

it('ordena Bloquea por encima de Avisa y Apagado (RC-01)', function () {
    expect(RuleState::Blocks->rank())->toBe(2)
        ->and(RuleState::Warns->rank())->toBe(1)
        ->and(RuleState::Off->rank())->toBe(0);
});

it('strictest devuelve el más estricto de varios (RC-02, C5)', function () {
    expect(RuleState::strictest(RuleState::Off, RuleState::Warns, RuleState::Blocks))->toBe(RuleState::Blocks)
        ->and(RuleState::strictest(RuleState::Off, RuleState::Warns))->toBe(RuleState::Warns)
        ->and(RuleState::strictest(RuleState::Off))->toBe(RuleState::Off);
});

it('strictest sin argumentos lanza InvalidArgumentException', function () {
    RuleState::strictest();
})->throws(InvalidArgumentException::class);

it('etiqueta los tres estados', function () {
    expect(RuleState::Blocks->label())->toBe('Bloquea')
        ->and(RuleState::Warns->label())->toBe('Avisa')
        ->and(RuleState::Off->label())->toBe('Apagado');
});
