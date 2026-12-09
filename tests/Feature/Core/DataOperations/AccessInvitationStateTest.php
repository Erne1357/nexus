<?php

use App\Modules\Core\DataOperations\AccessInvitationState;
use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\Models\User;
use Illuminate\Support\Facades\Validator;
use Spatie\Activitylog\Models\Activity;

/*
| `core.access_invitation` (paquetes de datos, ADR-0042; tarea 1.141): deja sin efecto la invitación de acceso de un
| usuario sin contraseña, con la bitácora a nombre de quien aplica; a quien ya activó su cuenta no lo toca. Usuarios
| ficticios.
*/

beforeEach(function () {
    $this->actor = User::factory()->admin()->create();
});

function accessInvitationApply(string $username): OperationOutcome
{
    return app(AccessInvitationState::class)->prepare(['usuario' => $username, 'estado' => 'sin_efecto'])->apply(test()->actor);
}

it('deja sin efecto la invitación vigente: su enlace deja de servir y queda la bitácora a nombre de quien aplica', function () {
    $user = User::factory()->create(['username' => 'XAXX010101AB1', 'name' => 'Docente Uno', 'password' => null, 'access_invited_at' => now()->subHour()]);

    $outcome = accessInvitationApply('xaxx010101ab1');

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toBe('XAXX010101AB1 (Docente Uno): su invitación de acceso queda sin efecto')
        ->and($user->fresh()->access_invited_at)->toBeNull()
        ->and($user->fresh()->password)->toBeNull()
        ->and(Activity::query()->where('event', 'access-invitation-cancelled')->sole()->causer_id)->toBe($this->actor->id);
});

it('repetirla no cambia nada', function () {
    User::factory()->create(['username' => 'XAXX010101AB1', 'name' => 'Docente Uno', 'password' => null, 'access_invited_at' => now()->subHour()]);
    accessInvitationApply('XAXX010101AB1');

    $outcome = accessInvitationApply('XAXX010101AB1');

    expect($outcome->changed)->toBeFalse()
        ->and($outcome->line)->toBe('XAXX010101AB1 (Docente Uno) no tiene invitación vigente');
});

it('no toca a quien ya activó su cuenta y lo dice', function () {
    $user = User::factory()->create(['username' => 'XAXX010101AB2', 'name' => 'Docente Dos', 'access_invited_at' => now()->subHour()]);

    $outcome = accessInvitationApply('XAXX010101AB2');

    expect($outcome->changed)->toBeFalse()
        ->and($outcome->line)->toBe('XAXX010101AB2 (Docente Dos) ya tiene contraseña: su acceso no se toca')
        ->and($user->fresh()->access_invited_at)->not->toBeNull();
});

it('rechaza un usuario que no existe y un estado distinto de sin_efecto', function () {
    expect(fn () => accessInvitationApply('ZZZZ990101ZZ9'))->toThrow(InvalidDataPackage::class, 'no existe el usuario ZZZZ990101ZZ9')
        ->and(Validator::make(['usuario' => 'X', 'estado' => 'vigente'], AccessInvitationState::rules())->passes())->toBeFalse();
});
