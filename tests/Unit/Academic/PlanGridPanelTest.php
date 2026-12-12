<?php

use App\Modules\Academic\Queries\PlanGridEditorQuery;
use App\Modules\Academic\Rules\SeriationRules;

/*
| Las piezas puras del panel y del arrastre de la retícula (tarea 1.167; #278, RE3): la altura a la que cae lo que se suelta,
| lo que ofrece «Agregar requisito», las materias que se quedan sin requisito al quitar y la cadena de un ciclo.
*/

/**
 * @return list<array{placement_id: string, specialty_id: ?string}>
 */
function shownRows(?string ...$specialties): array
{
    return array_map(fn (?string $specialty, int $index): array => ['placement_id' => "p{$index}", 'specialty_id' => $specialty], $specialties, array_keys($specialties));
}

describe('heightFromDrop', function () {
    it('dentro de su sección: la altura es el lugar que ocupa entre las de su sección', function () {
        $shown = shownRows(null, null, null, 'sw', 'sw');

        expect(PlanGridEditorQuery::heightFromDrop($shown, null, 0))->toBe(['height' => 1, 'crossed' => false])
            ->and(PlanGridEditorQuery::heightFromDrop($shown, null, 2))->toBe(['height' => 3, 'crossed' => false])
            ->and(PlanGridEditorQuery::heightFromDrop($shown, null, 3))->toBe(['height' => 4, 'crossed' => false])
            ->and(PlanGridEditorQuery::heightFromDrop($shown, 'sw', 3))->toBe(['height' => 1, 'crossed' => false])
            ->and(PlanGridEditorQuery::heightFromDrop($shown, 'sw', 5))->toBe(['height' => 3, 'crossed' => false]);
    });

    it('antes o después de su sección: la deja al principio o al final y avisa que cruzó', function () {
        $shown = shownRows(null, null, 'sw', 'sw');

        expect(PlanGridEditorQuery::heightFromDrop($shown, 'sw', 0))->toBe(['height' => 1, 'crossed' => true])
            ->and(PlanGridEditorQuery::heightFromDrop($shown, 'sw', 1))->toBe(['height' => 1, 'crossed' => true])
            ->and(PlanGridEditorQuery::heightFromDrop(shownRows('sw', 'sw', null), null, 0))->toBe(['height' => 1, 'crossed' => true])
            ->and(PlanGridEditorQuery::heightFromDrop(shownRows('sw', null, null), null, 3))->toBe(['height' => 3, 'crossed' => false]);
    });

    it('soltada tras la última de otra sección cruza', function () {
        expect(PlanGridEditorQuery::heightFromDrop(shownRows(null, 'sw', 'sw'), null, 3))->toBe(['height' => 2, 'crossed' => true]);
    });

    it('con especialidades plegadas (sin sus filas) la altura es la posición del tronco', function () {
        expect(PlanGridEditorQuery::heightFromDrop(shownRows(null, null, null), null, 2))->toBe(['height' => 3, 'crossed' => false]);
    });

    it('sin filas de su sección en el semestre queda en la altura 1; cruza si la soltó antes del tronco o el tronco tras una especialidad', function () {
        expect(PlanGridEditorQuery::heightFromDrop(shownRows(null, null), 'sw', 2))->toBe(['height' => 1, 'crossed' => false])
            ->and(PlanGridEditorQuery::heightFromDrop(shownRows(null, null), 'sw', 1))->toBe(['height' => 1, 'crossed' => true])
            ->and(PlanGridEditorQuery::heightFromDrop(shownRows('sw', 'sw'), null, 0))->toBe(['height' => 1, 'crossed' => false])
            ->and(PlanGridEditorQuery::heightFromDrop(shownRows('sw', 'sw'), null, 2))->toBe(['height' => 1, 'crossed' => true])
            ->and(PlanGridEditorQuery::heightFromDrop([], null, 5))->toBe(['height' => 1, 'crossed' => false])
            ->and(PlanGridEditorQuery::heightFromDrop(shownRows(null, null), null, -4))->toBe(['height' => 1, 'crossed' => false])
            ->and(PlanGridEditorQuery::heightFromDrop(shownRows(null, null), null, 99))->toBe(['height' => 3, 'crossed' => false]);
    });
});

/** @return list<array<string, mixed>> */
function panelRows(): array
{
    $row = fn (string $id, string $code, string $name, int $semester, array $requires = [], array $requiredBy = []): array => [
        'subject_id' => $id, 'code' => $code, 'name' => $name, 'semester' => $semester, 'requires' => $requires, 'required_by' => $requiredBy,
    ];
    $edge = fn (string $id, string $code, string $kind = 'seriacion'): array => ['subject_id' => $id, 'code' => $code, 'kind' => $kind];

    return [
        $row('a', 'ACF-0901', 'Cálculo Diferencial', 1, [], [$edge('b', 'ACF-0902')]),
        $row('b', 'ACF-0902', 'Cálculo Integral', 2, [$edge('a', 'ACF-0901')], [$edge('c', 'ACF-0904'), $edge('d', 'SCC-1017')]),
        $row('c', 'ACF-0904', 'Cálculo Vectorial', 3, [$edge('b', 'ACF-0902')]),
        $row('d', 'SCC-1017', 'Métodos Numéricos', 3, [$edge('b', 'ACF-0902'), $edge('a', 'ACF-0901')]),
    ];
}

it('requisiteOptions: ofrece las que coinciden sin la propia ni las que ya pide, sin acentos ni mayúsculas', function () {
    $rows = panelRows();

    expect(PlanGridEditorQuery::requisiteOptions($rows, $rows[3], 'CALCULO', null, 8))->toBe([
        ['subject_id' => 'c', 'code' => 'ACF-0904', 'name' => 'Cálculo Vectorial', 'semester' => 3],
    ])
        ->and(PlanGridEditorQuery::requisiteOptions($rows, $rows[2], 'calculo', null, 1))->toHaveCount(1)
        ->and(PlanGridEditorQuery::requisiteOptions($rows, $rows[2], 'metodos numericos', null, 8))->toHaveCount(1)
        ->and(PlanGridEditorQuery::requisiteOptions($rows, $rows[2], 'calculo', 'a', 8))->toBeNull()
        ->and(PlanGridEditorQuery::requisiteOptions($rows, $rows[2], '   ', null, 8))->toBeNull();
});

it('removalOrphans: las que piden la elegida y se quedan sin ningún requisito', function () {
    $rows = panelRows();

    expect(PlanGridEditorQuery::removalOrphans($rows, $rows[1]))->toBe(['ACF-0904'])
        ->and(PlanGridEditorQuery::removalOrphans($rows, $rows[2]))->toBe([]);
});

it('cycleCodes: la cadena del requisito a la materia, solo por seriación', function () {
    $rows = panelRows();

    expect(SeriationRules::cycleCodes($rows, 'a', 'c'))->toBe(['ACF-0904', 'ACF-0902', 'ACF-0901'])
        ->and(SeriationRules::cycleCodes($rows, 'c', 'a'))->toBeNull();
});
