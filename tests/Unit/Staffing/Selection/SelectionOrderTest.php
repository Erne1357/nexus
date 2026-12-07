<?php

use App\Modules\Staffing\Rules\SelectionOrder;

function selEntry(string $key, string $source, ?int $tier, ?float $seniority, ?string $hiredOn, string $name = 'Nombre', ?int $failed = null): array
{
    return ['key' => $key, 'source' => $source, 'tier' => $tier, 'failed' => $failed, 'seniority' => $seniority, 'hired_on' => $hiredOn, 'name' => $name];
}

it('SEL-07: mismo escalón y misma antigüedad comparten turno', function () {
    $ranked = SelectionOrder::rank([
        selEntry('a', 'csv', 0, 10.0, null),
        selEntry('b', 'csv', 0, 10.0, null),
        selEntry('c', 'csv', 0, 5.0, null),
        selEntry('d', 'csv', 1, 30.0, null),
    ]);

    expect($ranked)->toBe([
        ['key' => 'a', 'position' => 1, 'slot_index' => 0],
        ['key' => 'b', 'position' => 2, 'slot_index' => 0],
        ['key' => 'c', 'position' => 3, 'slot_index' => 1],
        ['key' => 'd', 'position' => 4, 'slot_index' => 2],
    ]);
});

it('SEL-07: a igual escalón va primero la mayor antigüedad', function () {
    $ranked = SelectionOrder::rank([
        selEntry('junior', 'csv', 2, 3.0, null),
        selEntry('senior', 'csv', 2, 20.5, null),
    ]);

    expect(array_column($ranked, 'key'))->toBe(['senior', 'junior']);
});

it('SEL-07: dentro del escalón va antes quien cumple más criterios', function () {
    $ranked = SelectionOrder::rank([
        selEntry('con-falla', 'csv', 1, 30.0, null, 'A', 1),
        selEntry('sin-falla', 'csv', 1, 5.0, null, 'B', 0),
    ]);

    expect(array_column($ranked, 'key'))->toBe(['sin-falla', 'con-falla']);
});

it('SEL-07: comparten turno solo con escalón, criterios y antigüedad iguales', function () {
    $ranked = SelectionOrder::rank([
        selEntry('a', 'csv', 1, 10.0, null, 'A', 0),
        selEntry('b', 'csv', 1, 10.0, null, 'B', 0),
        selEntry('c', 'csv', 1, 10.0, null, 'C', 1),
    ]);

    expect(array_column($ranked, 'slot_index', 'key'))->toBe(['a' => 0, 'b' => 0, 'c' => 1]);
});

it('SEL-06: TC con 4 fallas queda después de Asignatura sin fallas', function () {
    $ranked = SelectionOrder::rank([
        selEntry('tc-fallas', 'csv', 4, 40.0, null, 'A', 4),
        selEntry('asig', 'csv', 3, 1.0, null),
    ]);

    expect(array_column($ranked, 'key'))->toBe(['asig', 'tc-fallas']);
});

it('SEL-10: los que no vienen en el CSV van al final por fecha de contratación', function () {
    $ranked = SelectionOrder::rank([
        selEntry('nuevo-sin-fecha', 'appended', null, null, null, 'Zoe Prueba'),
        selEntry('nuevo-2022', 'appended', null, null, '2022-08-01', 'Luis Ejemplo'),
        selEntry('csv-peor', 'csv', 9, 0.0, null),
        selEntry('nuevo-2022-b', 'appended', null, null, '2022-08-01', 'Ana Ejemplo'),
        selEntry('nuevo-2019', 'appended', null, null, '2019-01-10', 'Eva Ejemplo'),
        selEntry('nuevo-sin-fecha-a', 'appended', null, null, null, 'Ada Prueba'),
    ]);

    expect(array_column($ranked, 'key'))->toBe(['csv-peor', 'nuevo-2019', 'nuevo-2022', 'nuevo-2022-b', 'nuevo-sin-fecha-a', 'nuevo-sin-fecha']);
    $slots = array_column($ranked, 'slot_index', 'key');
    expect($slots['nuevo-2022'])->toBe($slots['nuevo-2022-b'])
        ->and($slots['nuevo-2019'])->toBe($slots['csv-peor'] + 1)
        ->and($slots['nuevo-sin-fecha-a'])->not->toBe($slots['nuevo-sin-fecha']);
});

it('SEL-10: los nombres con acento se ordenan sin acentos en los empates', function () {
    $ranked = SelectionOrder::rank([
        selEntry('zeta', 'appended', null, null, null, 'Zoe Prueba'),
        selEntry('nandu', 'appended', null, null, null, 'Ñandú Prueba'),
        selEntry('alvaro', 'appended', null, null, null, 'Álvaro Prueba'),
        selEntry('beto', 'appended', null, null, null, 'Beto Prueba'),
    ]);

    expect(array_column($ranked, 'key'))->toBe(['alvaro', 'beto', 'nandu', 'zeta']);
});

it('SEL-07: los docentes con puesto administrativo van antes que los demás, sin importar su escalón', function () {
    $ranked = SelectionOrder::rank([
        [...selEntry('tc', 'csv', 0, 30.0, null, 'A', 0), 'admin' => false],
        [...selEntry('admin-bajo', 'csv', 3, 1.0, null, 'B', 0), 'admin' => true],
        [...selEntry('admin-alto', 'csv', 1, 5.0, null, 'C', 0), 'admin' => true],
    ]);

    expect(array_column($ranked, 'key'))->toBe(['admin-alto', 'admin-bajo', 'tc']);
});

it('SEL-07: dentro de cada grupo rige el orden de siempre, con el CSV antes que los agregados', function () {
    $ranked = SelectionOrder::rank([
        [...selEntry('agregado', 'appended', null, null, '2010-01-01', 'Z'), 'admin' => false],
        [...selEntry('csv', 'csv', 2, 3.0, null, 'Y'), 'admin' => false],
        [...selEntry('admin-agregado', 'appended', null, null, '2015-01-01', 'X'), 'admin' => true],
        [...selEntry('admin-csv', 'csv', 3, 3.0, null, 'W'), 'admin' => true],
    ]);

    expect(array_column($ranked, 'key'))->toBe(['admin-csv', 'admin-agregado', 'csv', 'agregado']);
});

it('SEL-07: el turno compartido exige los cuatro valores iguales, el puesto administrativo incluido', function () {
    $ranked = SelectionOrder::rank([
        [...selEntry('a', 'csv', 0, 10.0, null, 'A', 0), 'admin' => true],
        [...selEntry('b', 'csv', 0, 10.0, null, 'B', 0), 'admin' => true],
        [...selEntry('c', 'csv', 0, 10.0, null, 'C', 0), 'admin' => false],
    ]);

    expect(array_column($ranked, 'slot_index'))->toBe([0, 0, 1]);
});

it('SEL-06: quien falla al menos un criterio va al final de todo, después de los que no vienen en el CSV', function () {
    $ranked = SelectionOrder::rank([
        selEntry('tc-una-falla', 'csv', 1, 30.0, null, 'A', 1),
        selEntry('agregado', 'appended', null, null, '2010-01-01', 'B'),
        selEntry('asig-cumple', 'csv', 3, 1.0, null, 'C', 0),
    ]);

    expect(array_column($ranked, 'key'))->toBe(['asig-cumple', 'agregado', 'tc-una-falla']);
});

it('SEL-06: el puesto administrativo no salva de ir al final a quien falla un criterio', function () {
    $ranked = SelectionOrder::rank([
        [...selEntry('admin-falla', 'csv', 1, 30.0, null, 'A', 1), 'admin' => true],
        [...selEntry('admin-cumple', 'csv', 3, 1.0, null, 'B', 0), 'admin' => true],
        [...selEntry('cumple', 'csv', 3, 1.0, null, 'C', 0), 'admin' => false],
        [...selEntry('agregado', 'appended', null, null, null, 'D'), 'admin' => false],
    ]);

    expect(array_column($ranked, 'key'))->toBe(['admin-cumple', 'cumple', 'agregado', 'admin-falla']);
});

it('SEL-06: al final se ordenan por escalón, criterios y antigüedad, y comparten turno sin importar el puesto', function () {
    $ranked = SelectionOrder::rank([
        [...selEntry('asig-2', 'csv', 5, 9.0, null, 'A', 2), 'admin' => false],
        [...selEntry('tc-1-admin', 'csv', 1, 4.0, null, 'B', 1), 'admin' => true],
        [...selEntry('tc-1', 'csv', 1, 4.0, null, 'C', 1), 'admin' => false],
        [...selEntry('tc-1-senior', 'csv', 1, 20.0, null, 'D', 1), 'admin' => false],
        [...selEntry('cumple', 'csv', 2, 1.0, null, 'E', 0), 'admin' => false],
    ]);

    expect(array_column($ranked, 'key'))->toBe(['cumple', 'tc-1-senior', 'tc-1-admin', 'tc-1', 'asig-2']);
    $slots = array_column($ranked, 'slot_index', 'key');
    expect($slots['tc-1-admin'])->toBe($slots['tc-1'])
        ->and($slots['tc-1-senior'])->toBe($slots['cumple'] + 1)
        ->and($slots['asig-2'])->toBe($slots['tc-1'] + 1);
});
