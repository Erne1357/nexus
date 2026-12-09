<?php

use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\DataOperations\RoomBlockSlot;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Facilities\Models\RoomBlock;
use Spatie\Activitylog\Models\Activity;

/*
| `facilities.room_block` (paquetes de datos, ADR-0042; tarea 1.142): un bloqueo de un salón un día en un rango de horas,
| con AddRoomBlock y su bitácora a nombre de quien aplica; uno igual no se repite. Claves ficticias.
*/

beforeEach(function () {
    $this->actor = User::factory()->admin()->create();
    $this->term = Term::factory()->create(['code' => '20271']);
    $campus = Campus::factory()->create(['code' => 'C9']);
    $this->room = Room::factory()->for(Building::factory()->for($campus))->create(['code' => '106', 'campus_id' => $campus->id]);
});

function roomBlockApply(array $fields = []): OperationOutcome
{
    return app(RoomBlockSlot::class)
        ->prepare([...['campus' => 'C9', 'salon' => '106', 'periodo' => '20271', 'dia' => '1', 'inicio' => '08:00', 'fin' => '10:00', 'motivo' => 'Horario B y C'], ...$fields])
        ->apply(test()->actor);
}

it('bloquea el salón ese día y esas horas en el periodo, con la bitácora a nombre de quien aplica', function () {
    $outcome = roomBlockApply();

    $block = RoomBlock::query()->sole();

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toBe('El salón 106 el día 1 de 08:00 a 10:00 en 20271 queda bloqueado (Horario B y C)')
        ->and([$block->room_id, $block->term_id, $block->day, substr((string) $block->starts_at, 0, 5), substr((string) $block->ends_at, 0, 5)])
        ->toBe([$this->room->id, $this->term->id, 1, '08:00', '10:00'])
        ->and(Activity::query()->where('subject_id', $block->id)->sole()->causer_id)->toBe($this->actor->id);
});

it('repetirla no cambia nada', function () {
    roomBlockApply();

    $outcome = roomBlockApply();

    expect($outcome->changed)->toBeFalse()
        ->and($outcome->line)->toBe('El salón 106 el día 1 de 08:00 a 10:00 en 20271 ya está bloqueado')
        ->and(RoomBlock::query()->count())->toBe(1);
});

it('rechaza un salón o un periodo que no existen', function (array $fields, string $message) {
    expect(fn () => roomBlockApply($fields))->toThrow(InvalidDataPackage::class, $message);
})->with([
    'salón' => [['salon' => '999'], 'no existe el salón 999 en C9'],
    'periodo' => [['periodo' => '20999'], 'no existe el periodo 20999'],
]);
