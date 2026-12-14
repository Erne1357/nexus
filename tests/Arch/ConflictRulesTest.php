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
