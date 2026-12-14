<?php

arch('el catálogo de choques no usa Eloquent ni la base')
    ->expect('App\Modules\Core\Rules\Conflicts')
    ->not->toUse(['Illuminate\Database', 'App\Modules\Core\Models']);

arch('RuleState y las familias de choques son enums de string')
    ->expect([
        'App\Modules\Core\Enums\RuleState',
        'App\Modules\Core\Enums\ConflictRuleFamily',
        'App\Modules\Core\Enums\ConflictRuleKind',
    ])
    ->toBeStringBackedEnums();

arch('RuleConfig es inmutable')
    ->expect('App\Modules\Core\Support\RuleConfig')
    ->toBeFinal()
    ->toBeReadonly();

it('RuleConfig se registra scoped, no singleton', function () {
    $provider = file_get_contents(dirname(__DIR__, 2).'/app/Modules/Core/CoreServiceProvider.php');

    expect($provider)->toContain('scoped(RuleConfig::class')
        ->and($provider)->not->toContain('singleton(RuleConfig::class');
});
