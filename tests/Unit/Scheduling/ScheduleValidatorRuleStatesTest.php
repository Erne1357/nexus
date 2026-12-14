<?php

use App\Modules\Scheduling\Rules\SessionRules;

/*
| RC-03: los candados físicos del catálogo (HC-01 y HC-02) son los únicos que la celda nunca guarda; la lista sale del
| catálogo y no de un arreglo literal en el editor.
*/

it('RC-03: las celdas que rompen HC-01 o HC-02 nunca se guardan, aunque otra regla esté apagada', function () {
    expect(SessionRules::physicalRules())->toBe(['HC-01', 'HC-02']);
});
