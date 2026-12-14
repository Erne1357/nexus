<?php

use App\Modules\Faculty\Enums\PositionKind;
use App\Modules\Faculty\Rules\PositionRules;

it('PL-05: una plaza de asignatura de 19 h no avisa y una de 20 h sí, pero ambas se aceptan', function () {
    expect(PositionRules::exceedsAssignmentLimit(PositionKind::Asignatura, 19))->toBeFalse()
        ->and(PositionRules::exceedsAssignmentLimit(PositionKind::Asignatura, 20))->toBeTrue()
        ->and(PositionRules::exceedsAssignmentLimit(PositionKind::TiempoCompleto, 40))->toBeFalse()
        ->and((new PositionRules)->normalize(['kind' => 'asignatura', 'base_hours' => 30])['base_hours'])->toBe(30);
});

it('PL-05: el aviso dice las horas y cita los arts. 13 y 155', function () {
    expect(PositionRules::assignmentLimitNotice(23))->toContain('23 h')->toContain('arts. 13 y 155')->toContain('Recursos Humanos');
});
