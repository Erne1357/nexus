<?php

use App\Modules\Core\Tutorials\Tutorial;
use App\Modules\Core\Tutorials\TutorialRegistry;
use App\Modules\Core\Tutorials\TutorialScript;
use Symfony\Component\Finder\Finder;

/*
| Los guiones de todos los tutoriales registrados (TU-01, TU-04): cargan sin errores y cada `data-testid` que señalan
| existe en algún Blade, para que un cambio de pantalla no deje un paso sin su elemento.
*/

it('TU-04: todos los guiones cargan y señalan elementos que existen', function () {
    $blade = '';

    foreach (Finder::create()->files()->in([base_path('app/Modules'), base_path('resources/views')])->name('*.blade.php') as $file) {
        $blade .= $file->getContents();
    }

    $missing = [];
    $tutorials = app(TutorialRegistry::class)->all();

    foreach ($tutorials as $tutorial) {
        $script = TutorialScript::load($tutorial->script);

        foreach ($script->rawSteps() as $step) {
            $selectors = implode(' ', array_filter([$step['target'] ?? null, $step['targetPhone'] ?? null, $step['await']['selector'] ?? null, $step['await']['then'] ?? null]));
            preg_match_all('/data-testid=([a-z0-9-]+)/', $selectors, $matches);

            foreach ($matches[1] as $testid) {
                $dynamic = array_filter(['selection-card-', 'selection-strip-', 'selection-picks-', 'order-tier-'], fn (string $prefix): bool => str_starts_with($testid, $prefix)) !== [];

                if (! $dynamic && ! str_contains($blade, 'data-testid="'.$testid.'"')) {
                    $missing[] = "{$tutorial->key}/{$step['id']}: {$testid}";
                }
            }
        }
    }

    expect(array_map(fn (Tutorial $tutorial): string => $tutorial->key, $tutorials))->toContain('eleccion', 'credencial')
        ->and($missing)->toBe([]);
});
