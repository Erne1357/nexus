<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\Modality;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Staffing\Actions\Selection\CreateSelection;
use App\Modules\Staffing\Actions\Selection\ImportSelectionCsv;
use App\Modules\Staffing\Actions\Selection\ResetSelectionToDraft;
use App\Modules\Staffing\Actions\Selection\ScheduleSelection;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use App\Modules\Staffing\Rules\SelectionSlotMinutes;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| SEL-08 (enmienda, tarea 1.127): la duración del turno es por selección, nace del parámetro
| `staffing.selection_slot_minutes` (40 por omisión) y se cambia en borrador.
*/

beforeEach(function () {
    $this->actor = User::factory()->admin()->create();
    $this->start = CarbonImmutable::parse('2027-01-11 09:00', 'America/Ciudad_Juarez');
});

function slotMinutesSetting(int $minutes): void
{
    Setting::query()->updateOrCreate(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => SelectionSlotMinutes::SETTING], ['value' => $minutes]);
}

it('SEL-08: una selección nueva toma el parámetro, 40 minutos por omisión', function () {
    $args = [Term::factory()->create(), Modality::factory()->create(), Department::factory()->create(), $this->actor];

    expect(app(CreateSelection::class)->handle(...$args)->slot_minutes)->toBe(40);

    slotMinutesSetting(25);
    $other = [Term::factory()->create(), Modality::factory()->create(), Department::factory()->create(), $this->actor];

    expect(app(CreateSelection::class)->handle(...$other)->slot_minutes)->toBe(25);
});

it('SEL-08: un valor inválido del parámetro usa el 40', function () {
    slotMinutesSetting(500);

    expect(SelectionSlotMinutes::current())->toBe(40);
});

it('SEL-08: cambiar la duración en borrador recalcula los turnos', function () {
    $selection = Selection::factory()->create();
    foreach (['Ana Pérez', 'Luis Gómez'] as $i => $name) {
        Teacher::factory()->adscribedTo($selection->department)->create(['name' => $name]);
    }
    app(ImportSelectionCsv::class)->handle($selection, "Nombre completo;horas;auto ev;cumpl asig;C1;C2;antiguedad\nAna Pérez;40;si;si;si;si;10\nLuis Gómez;40;si;si;si;si;3\n", $this->actor);

    app(ScheduleSelection::class)->handle($selection, $this->start, '09:00', '14:00', [1, 2, 3, 4, 5], $this->actor, 45);

    $selection->refresh();
    $entries = $selection->entries()->orderBy('position')->get();
    expect($selection->slot_minutes)->toBe(45)
        ->and($entries[1]->slot_starts_at->equalTo($this->start->addMinutes(45)))->toBeTrue()
        ->and($selection->first_round_ends_at->equalTo($this->start->addMinutes(90)))->toBeTrue();
});

it('SEL-08: la duración del turno se rechaza fuera de 10 a 120 minutos y sin cambiar nada', function (int $minutes) {
    $selection = Selection::factory()->create(['slot_minutes' => 30]);

    expect(fn () => app(ScheduleSelection::class)->handle($selection, $this->start, '09:00', '14:00', [1, 2, 3, 4, 5], $this->actor, $minutes))
        ->toThrow(ValidationException::class);

    expect($selection->fresh()->slot_minutes)->toBe(30);
})->with([9, 121, 0]);

it('SEL-08: con la selección publicada se rechaza cambiar la duración', function () {
    $selection = Selection::factory()->create(['status' => SelectionStatus::Published, 'slot_minutes' => 30]);

    expect(fn () => app(ScheduleSelection::class)->handle($selection, $this->start, '09:00', '14:00', [1, 2, 3, 4, 5], $this->actor, 40))
        ->toThrow(ValidationException::class);

    expect($selection->fresh()->slot_minutes)->toBe(30);
});

it('SEL-08: regresar a borrador conserva la duración del turno', function () {
    $selection = Selection::factory()->create(['status' => SelectionStatus::Published, 'slot_minutes' => 55]);

    app(ResetSelectionToDraft::class)->handle($selection, $this->actor);

    expect($selection->fresh()->slot_minutes)->toBe(55);
});

it('SEL-08: el administrador cambia la duración en el paso de horario y un docente no puede', function () {
    $selection = Selection::factory()->create();

    Livewire::actingAs($this->actor)->test('staffing::pages.selection-admin', ['seleccion' => $selection->id])
        ->set('startsOn', '2027-01-11')
        ->set('slotMinutes', 50)
        ->assertHasNoErrors();

    expect($selection->fresh()->slot_minutes)->toBe(50);

    Livewire::actingAs(User::factory()->create())->test('staffing::pages.selection-admin', ['seleccion' => $selection->id])
        ->assertForbidden();
});

it('SEL-08: guardar el horario desde la pantalla sin tocar la duración conserva la guardada', function () {
    $selection = Selection::factory()->create(['slot_minutes' => 25]);

    Livewire::actingAs($this->actor)->test('staffing::pages.selection-admin', ['seleccion' => $selection->id])
        ->set('startsOn', '2027-01-11')
        ->assertHasNoErrors();

    $selection = $selection->fresh();

    expect($selection->slot_minutes)->toBe(25)
        ->and($selection->starts_at)->not->toBeNull();
});
