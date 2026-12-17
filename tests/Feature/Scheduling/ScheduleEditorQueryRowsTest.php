<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Scheduling\Models\Group;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Scheduling\Queries\ScheduleEditorQuery;

/*
| ScheduleEditorQuery::scheduleRows() (D4, «Cajón del grupo»): el horario de un grupo como lo edita su cajón, un renglón
| por horario. Las sesiones con las mismas horas, el mismo tipo y el mismo salón van juntas, con sus días.
*/

beforeEach(function () {
    $this->campus = Campus::factory()->create();
    $this->group = Group::factory()->create(['term_id' => Term::factory()->create()->id, 'campus_id' => $this->campus->id]);
    $this->room = Room::factory()->create(['building_id' => Building::factory()->create(['campus_id' => $this->campus->id])->id]);
});

it('junta lunes a jueves de 10:00 a 11:00 en el mismo salón en un renglón', function () {
    foreach ([4, 1, 3, 2] as $day) {
        GroupSession::factory()->for($this->group)->inRoom($this->room)->on($day, '10:00', '11:00')->create();
    }

    expect(app(ScheduleEditorQuery::class)->scheduleRows($this->group))->toBe([
        ['days' => [1, 2, 3, 4], 'starts_at' => '10:00', 'ends_at' => '11:00', 'kind' => 'teoria', 'room_id' => $this->room->id],
    ]);
});

it('un viernes distinto (otra hora, otro tipo o sin salón) va en su propio renglón', function () {
    foreach ([1, 2, 3, 4] as $day) {
        GroupSession::factory()->for($this->group)->inRoom($this->room)->on($day, '10:00', '11:00')->create();
    }
    GroupSession::factory()->for($this->group)->practica()->on(5, '12:00', '14:00')->create();

    expect(app(ScheduleEditorQuery::class)->scheduleRows($this->group))->toBe([
        ['days' => [1, 2, 3, 4], 'starts_at' => '10:00', 'ends_at' => '11:00', 'kind' => 'teoria', 'room_id' => $this->room->id],
        ['days' => [5], 'starts_at' => '12:00', 'ends_at' => '14:00', 'kind' => 'practica', 'room_id' => null],
    ]);
});

it('un grupo sin sesiones no tiene renglones', function () {
    expect(app(ScheduleEditorQuery::class)->scheduleRows($this->group))->toBe([]);
});
