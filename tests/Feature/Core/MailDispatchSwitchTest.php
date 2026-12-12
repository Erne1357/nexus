<?php

use App\Modules\Core\Actions\ToggleMailDispatch;
use App\Modules\Core\Mail\Dispatch\MailDispatch;
use App\Modules\Core\Mail\Dispatch\MailDispatchKind;
use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Models\MailDispatchState;
use App\Modules\Core\Rules\MailDispatches;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

/*
| Los interruptores de los envíos de correo (1.158; D1, D4): apagados por omisión, solo se encienden con la Action.
*/

beforeEach(function () {
    app()->instance(MailDispatchRegistry::class, MailDispatchRegistry::fromDefinitions([
        new MailDispatch('core.mail_test', 'core', 'Accesos', 'Prueba', MailDispatchKind::Manual, 'Un botón', 'Quien lo pide', 'No sale nada'),
    ]));
});

it('un envío sin renglón está apagado (D1, D4)', function () {
    expect(MailDispatches::enabled('core.mail_test'))->toBeFalse()
        ->and(MailDispatches::enabled('core.no_declarado'))->toBeFalse();
});

it('ToggleMailDispatch lo enciende y deja bitácora', function () {
    expect(app(ToggleMailDispatch::class)->handle('core.mail_test', true))->toBeTrue()
        ->and(MailDispatches::enabled('core.mail_test'))->toBeTrue();

    $log = Activity::query()->where('event', 'mail_dispatch_toggled')->sole();

    expect($log->description)->toBe('Encendió el envío «Prueba»');

    expect($log->properties['key'])->toBe('core.mail_test')
        ->and($log->properties['old'])->toBeFalse()
        ->and($log->properties['new'])->toBeTrue();

    expect(app(ToggleMailDispatch::class)->handle('core.mail_test', false))->toBeTrue()
        ->and(MailDispatches::enabled('core.mail_test'))->toBeFalse()
        ->and(Activity::query()->where('event', 'mail_dispatch_toggled')->latest('id')->first()->description)->toBe('Apagó el envío «Prueba»')
        ->and(MailDispatchState::query()->count())->toBe(1);
});

it('una llave no registrada se rechaza', function () {
    try {
        app(ToggleMailDispatch::class)->handle('core.no_declarado', true);
        $this->fail('Debió rechazar la llave.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('key');
    }

    expect(MailDispatchState::query()->count())->toBe(0);
});

it('apagar un envío ya apagado no deja bitácora', function () {
    expect(app(ToggleMailDispatch::class)->handle('core.mail_test', false))->toBeFalse()
        ->and(Activity::query()->where('event', 'mail_dispatch_toggled')->count())->toBe(0)
        ->and(MailDispatchState::query()->count())->toBe(0);
});
