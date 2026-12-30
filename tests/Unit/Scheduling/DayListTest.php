<?php

use App\Modules\Scheduling\Validation\Minutes;

/*
| Minutes::dayList: unos días para leerlos; sin repetir ni importar el orden.
*/

it('no repite días: [1, 1, 3] no es «lunes a miércoles»', function () {
    expect(Minutes::dayList([1, 1, 3]))->toBe('lunes y miércoles')
        ->and(Minutes::dayList([3, 1, 2, 2]))->toBe('lunes a miércoles');
});
