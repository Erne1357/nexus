<?php

use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

/**
 * Las listas de ids de regla (HC-xx, SC-xx) viven en un solo lugar: el catálogo de choques. Quien necesite
 * «las reglas de salón» las pide por familia (RC-01 a RC-03), no las copia en una lista literal.
 *
 * Exentos, con motivo:
 * - Core/Rules/Conflicts: es el catálogo mismo.
 * - Scheduling/Rules/Constraints: cada clase Constraint nombra las reglas que emite.
 * - Core/Guidelines/content: los artículos de los lineamientos se ligan a los ids de reglas que los aplican (L3).
 * - Database/Seeders: datos de demostración.
 *
 * @return list<string> «archivo:línea → lista»
 */
function ruleIdListViolations(string $code, string $file): array
{
    $ast = (new ParserFactory)->createForNewestSupportedVersion()->parse($code) ?? [];
    $found = [];

    foreach ((new NodeFinder)->findInstanceOf($ast, Array_::class) as $array) {
        $ids = [];
        foreach ($array->items as $item) {
            if ($item->key === null && $item->value instanceof String_ && preg_match('/^(HC|SC)-\d+$/', $item->value->value) === 1) {
                $ids[] = $item->value->value;
            }
        }
        if ($ids !== []) {
            $found[] = $file.':'.$array->getStartLine().' → ['.implode(', ', $ids).']';
        }
    }

    return $found;
}

it('ninguna lista literal de ids HC- o SC- vive fuera del catálogo, las Constraint y los seeders', function () {
    $root = dirname(__DIR__, 2).'/app';
    $exempt = ['/Modules/Core/Rules/Conflicts/', '/Modules/Core/Guidelines/content/', '/Modules/Scheduling/Rules/Constraints/', '/Database/Seeders/'];
    $violations = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $path = str_replace('\\', '/', $file->getPathname());
        if ($file->getExtension() !== 'php' || collect($exempt)->contains(fn (string $part): bool => str_contains($path, $part))) {
            continue;
        }
        array_push($violations, ...ruleIdListViolations(file_get_contents($path), substr($path, strlen($root) + 1)));
    }

    expect($violations)->toBe([]);
});

it('el detector encuentra una lista literal y no marca mapas con llave ni accesos', function () {
    expect(ruleIdListViolations("<?php return ['HC-01', 'HC-02'];", 'x.php'))->toHaveCount(1)
        ->and(ruleIdListViolations("<?php return ['HC-01' => 'x'];", 'x.php'))->toBe([])
        ->and(ruleIdListViolations("<?php return \$a['HC-01'];", 'x.php'))->toBe([]);
});
