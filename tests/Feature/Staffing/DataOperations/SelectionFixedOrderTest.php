<?php

use App\Modules\Core\DataPackages\InvalidDataPackage;
use App\Modules\Core\DataPackages\OperationOutcome;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherDepartment;
use App\Modules\Staffing\DataOperations\SelectionFixedOrder;
use App\Modules\Staffing\Enums\SelectionOrderMode;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\SelectionEntry;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| `staffing.selection_fixed_order` (paquetes de datos, ADR-0042; SEL-22): que la orden de selección en borrador tenga el
| orden fijo del departamento, por día, con turnos de los minutos dados. Datos ficticios.
*/

beforeEach(function () {
    $this->world = SelectionWorld::create(SelectionStatus::Draft);
    $this->world->department->update(['code' => '990000']);
    $this->day = CarbonImmutable::now('America/Ciudad_Juarez')->addDays(3)->format('Y-m-d');
    $this->nextDay = CarbonImmutable::now('America/Ciudad_Juarez')->addDays(4)->format('Y-m-d');

    foreach (['XAXX010101000', 'XAXX010101001', 'XAXX010101002'] as $rfc) {
        $teacher = Teacher::factory()->create(['rfc' => $rfc, 'user_id' => User::factory()->create()->id]);
        TeacherDepartment::factory()->create(['teacher_id' => $teacher->id, 'department_id' => $this->world->department->id]);
    }
});

function fixedOrderApply(array $fields = []): OperationOutcome
{
    return app(SelectionFixedOrder::class)->prepare([
        'periodo' => test()->world->term->code, 'modalidad' => 'PRES', 'departamento' => '990000', 'minutos' => '40',
        'dias' => [
            ['fecha' => test()->day, 'inicio' => '08:00', 'docentes' => ['XAXX010101000', 'XAXX010101001']],
            ['fecha' => test()->nextDay, 'inicio' => '08:00', 'docentes' => ['XAXX010101002']],
        ],
        ...$fields,
    ])->apply(test()->world->admin);
}

it('carga el orden fijo por día y dice qué quedó', function () {
    $outcome = fixedOrderApply();

    $selection = $this->world->selection->fresh();
    $slots = SelectionEntry::query()->where('selection_id', $selection->id)->orderBy('position')->get()
        ->map(fn (SelectionEntry $entry): string => $entry->teacher->rfc.' '.$entry->slot_starts_at->setTimezone('America/Ciudad_Juarez')->format('Y-m-d H:i'))->all();

    expect($outcome->changed)->toBeTrue()
        ->and($outcome->line)->toBe("La selección de 990000 {$this->world->term->code} PRES queda con el orden fijo del departamento: 3 docentes del {$this->day} 08:00 al {$this->nextDay} 08:40, turnos de 40 min")
        ->and($slots)->toBe(["XAXX010101000 {$this->day} 08:00", "XAXX010101001 {$this->day} 08:40", "XAXX010101002 {$this->nextDay} 08:00"])
        ->and($selection->order_mode)->toBe(SelectionOrderMode::Fixed)
        ->and(substr((string) $selection->window_starts, 0, 5).'-'.substr((string) $selection->window_ends, 0, 5))->toBe('08:00-09:20')
        ->and($selection->weekdays)->toBe([1, 2, 3, 4, 5])
        ->and(Activity::query()->where('event', 'selection_fixed_order_set')->sole()->causer_id)->toBe($this->world->admin->id);
});

it('SEL-27: con un docente del departamento que carga el jefe, sin turno, repetirla no cambia nada', function () {
    $head = Teacher::factory()->create(['rfc' => 'XAXX010101003', 'loaded_by_head' => true, 'user_id' => User::factory()->create()->id]);
    TeacherDepartment::factory()->create(['teacher_id' => $head->id, 'department_id' => $this->world->department->id]);
    fixedOrderApply();

    $outcome = fixedOrderApply();

    expect(SelectionEntry::query()->where('teacher_id', $head->id)->sole())->loaded_by_head->toBeTrue()->slot_starts_at->toBeNull()
        ->and($outcome->changed)->toBeFalse();
});

it('usa la ventana y los días de la ronda extra que se den', function () {
    fixedOrderApply(['ventana' => ['inicio' => '08:00', 'fin' => '15:00'], 'dias_semana' => ['5', '1']]);

    $selection = $this->world->selection->fresh();

    expect(substr((string) $selection->window_ends, 0, 5))->toBe('15:00')
        ->and($selection->weekdays)->toBe([1, 5]);
});

it('repetirla no cambia nada', function () {
    fixedOrderApply();
    $activities = Activity::query()->count();

    $outcome = fixedOrderApply();

    expect($outcome->changed)->toBeFalse()
        ->and($outcome->line)->toContain('ya tiene ese orden fijo')
        ->and(Activity::query()->count())->toBe($activities);
});

it('repetirla ya publicada no cambia nada; otra ya publicada la rechaza la Action', function () {
    fixedOrderApply();
    $this->world->selection->update(['status' => SelectionStatus::Published]);

    $outcome = fixedOrderApply();

    expect($outcome->changed)->toBeFalse()
        ->and($outcome->line)->toContain('ya tiene ese orden fijo (Publicada)')
        ->and(fn () => fixedOrderApply(['minutos' => '30']))->toThrow(ValidationException::class, 'solo se carga con la selección en borrador');
});

it('la ventana por omisión va del inicio más temprano al fin más tardío de los días', function () {
    fixedOrderApply(['dias' => [
        ['fecha' => $this->day, 'inicio' => '10:00', 'docentes' => ['XAXX010101000']],
        ['fecha' => $this->nextDay, 'inicio' => '09:00', 'docentes' => ['XAXX010101001']],
    ]]);

    $selection = $this->world->selection->fresh();

    expect(substr((string) $selection->window_starts, 0, 5).'-'.substr((string) $selection->window_ends, 0, 5))->toBe('09:00-10:40');
});

it('con otro orden la vuelve a cargar', function () {
    fixedOrderApply();

    $outcome = fixedOrderApply(['dias' => [['fecha' => $this->day, 'inicio' => '09:00', 'docentes' => ['XAXX010101002', 'XAXX010101000']]]]);

    expect($outcome->changed)->toBeTrue()
        ->and(SelectionEntry::query()->where('selection_id', $this->world->selection->id)->count())->toBe(2);
});

it('una clave que no existe o un orden que no cuadra falla al resolver', function (array $fields, string $message) {
    expect(fn () => fixedOrderApply($fields))->toThrow(InvalidDataPackage::class, $message);
})->with([
    'periodo' => [['periodo' => '19991'], 'no existe el periodo 19991'],
    'departamento' => [['departamento' => '000000'], 'no existe el departamento 000000'],
    'docente' => [['dias' => [['fecha' => '2030-01-09', 'inicio' => '08:00', 'docentes' => ['XAXX999999999']]]], 'no existe el docente XAXX999999999'],
    'repetido' => [['dias' => [['fecha' => '2030-01-09', 'inicio' => '08:00', 'docentes' => ['XAXX010101000', 'XAXX010101000']]]], 'XAXX010101000 viene dos veces'],
]);

it('la regla del dominio que bloquea se propaga: solo en borrador', function () {
    $this->world->selection->update(['status' => SelectionStatus::Published]);

    expect(fn () => fixedOrderApply())->toThrow(ValidationException::class, 'solo se carga con la selección en borrador');
});
