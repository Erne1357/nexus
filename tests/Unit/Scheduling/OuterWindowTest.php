<?php

use App\Modules\Core\Models\ModalityProfile;
use App\Modules\Scheduling\Rules\OuterWindow;

/*
| HC-04, límite exterior (art. 157 del Reglamento docente, C13).
*/

it('HC-04: la ventana exterior de una modalidad sin sábado es de lunes a viernes de 7:00 a 22:00', function () {
    $window = OuterWindow::of(ModalityProfile::fromArray(['day_start' => '08:00', 'day_end' => '14:00']));

    expect($window->contains(1, 420, 1320))->toBeTrue()
        ->and($window->contains(6, 420, 480))->toBeFalse()
        ->and($window->contains(1, 360, 420))->toBeFalse()
        ->and($window->contains(1, 1260, 1380))->toBeFalse();
});

it('HC-04: una modalidad cuya ventana trae sábado conserva la suya', function () {
    $window = OuterWindow::of(ModalityProfile::fromArray(['days' => [1, 2, 3, 4, 5, 6], 'day_start' => '07:00', 'day_end' => '21:00']));

    expect($window->contains(6, 420, 480))->toBeTrue()
        ->and($window->contains(1, 1260, 1320))->toBeFalse();
});
