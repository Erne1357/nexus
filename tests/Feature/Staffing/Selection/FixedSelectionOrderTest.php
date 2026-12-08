<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherDepartment;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Staffing\Actions\RecordPriorChoice;
use App\Modules\Staffing\Actions\Selection\ImportSelectionCsv;
use App\Modules\Staffing\Actions\Selection\PickSelectionGroup;
use App\Modules\Staffing\Actions\Selection\PublishSelection;
use App\Modules\Staffing\Actions\Selection\ResetSelectionToDraft;
use App\Modules\Staffing\Actions\Selection\ScheduleSelection;
use App\Modules\Staffing\Actions\Selection\SetFixedSelectionOrder;
use App\Modules\Staffing\Enums\SelectionEntrySource;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use App\Modules\Staffing\Enums\SelectionOrderMode;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\SelectionEntry;
use App\Modules\Staffing\Notifications\SelectionTurnPublished;
use App\Modules\Staffing\Rules\SelectionSlotMinutes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Staffing\SelectionWorld;

/*
| SEL-22 «Orden fijo del departamento» (tarea 1.122, decisión del usuario del 8 de diciembre de 2026): el departamento ya
| armó su orden. Se carga tal cual, con un turno por docente, sin recalcular por criterios ni agregar a los que no vienen;
| solo entran sin turno los de elección previa (SEL-16). Nombres ficticios.
*/

beforeEach(function () {
    $this->world = SelectionWorld::create(SelectionStatus::Draft);
    $this->start = CarbonImmutable::now('America/Ciudad_Juarez')->addDays(2)->setTime(8, 0);
});

function fixedTeacher(SelectionWorld $world, string $name, ?Department $department = null, array $attributes = []): Teacher
{
    $teacher = Teacher::factory()->create(['name' => $name, 'user_id' => User::factory()->create()->id, ...$attributes]);
    TeacherPosition::factory()->for($teacher)->asignatura(20)->create();
    TeacherDepartment::factory()->create(['teacher_id' => $teacher->id, 'department_id' => ($department ?? $world->department)->id]);

    return $teacher;
}

/**
 * @param  list<Teacher>  $teachers
 * @return list<array{teacher: Teacher, starts_at: CarbonImmutable, ends_at: CarbonImmutable}>
 */
function fixedTurns(array $teachers, CarbonImmutable $start, int $minutes = 40): array
{
    return array_map(fn (Teacher $teacher, int $i): array => [
        'teacher' => $teacher,
        'starts_at' => $start->addMinutes($i * $minutes),
        'ends_at' => $start->addMinutes(($i + 1) * $minutes),
    ], $teachers, array_keys($teachers));
}

function setFixedOrder(SelectionWorld $world, array $turns, int $minutes = 40): array
{
    return app(SetFixedSelectionOrder::class)->handle($world->selection, $turns, $minutes, '08:00', '15:00', [1, 2, 3, 4, 5], $world->admin);
}

it('SEL-22: carga el orden fijo tal cual: reemplaza la cola y no agrega a los del departamento que no vienen', function () {
    $this->world->teacher(name: 'Renglón del CSV');
    $absent = fixedTeacher($this->world, 'Fuera del orden');
    $first = fixedTeacher($this->world, 'Primera');
    $second = fixedTeacher($this->world, 'Segundo');
    $guest = fixedTeacher($this->world, 'De otro departamento', Department::factory()->create());

    $counts = setFixedOrder($this->world, fixedTurns([$first, $second, $guest], $this->start));

    $selection = $this->world->selection->fresh();
    $entries = SelectionEntry::query()->where('selection_id', $selection->id)->orderBy('position')->get();

    expect($counts)->toBe(['entries' => 3, 'prior' => 0])
        ->and($selection->order_mode)->toBe(SelectionOrderMode::Fixed)
        ->and($selection->slot_minutes)->toBe(40)
        ->and($selection->starts_at->equalTo($this->start))->toBeTrue()
        ->and($selection->first_round_ends_at->equalTo($this->start->addMinutes(120)))->toBeTrue()
        ->and($entries->pluck('teacher_id')->all())->toBe([$first->id, $second->id, $guest->id])
        ->and($entries->pluck('position')->all())->toBe([1, 2, 3])
        ->and($entries->pluck('slot_index')->all())->toBe([0, 1, 2])
        ->and($entries->every(fn (SelectionEntry $entry): bool => $entry->source === SelectionEntrySource::Appended && $entry->status === SelectionEntryStatus::Waiting))->toBeTrue()
        ->and($entries[1]->slot_starts_at->equalTo($this->start->addMinutes(40)))->toBeTrue()
        ->and($entries->pluck('teacher_id'))->not->toContain($absent->id)
        ->and(Activity::query()->where('event', 'selection_fixed_order_set')->sole()->causer_id)->toBe($this->world->admin->id);
});

it('SEL-22: los del departamento con elección previa entran sin turno', function () {
    $prior = fixedTeacher($this->world, 'Con elección previa');
    $listed = fixedTeacher($this->world, 'En el orden');
    app(RecordPriorChoice::class)->handle($this->world->term, $this->world->selection->modality, $prior, [['group' => $this->world->group('A')]], $this->world->admin);

    $counts = setFixedOrder($this->world, fixedTurns([$listed], $this->start));

    $row = $this->world->entryOf($prior);

    expect($counts['prior'])->toBe(1)
        ->and($row->isPriorChoice())->toBeTrue()
        ->and($row->status)->toBe(SelectionEntryStatus::Done)
        ->and($row->slot_starts_at)->toBeNull();
});

it('SEL-22: quien tiene elección previa no puede venir en el orden', function () {
    $prior = fixedTeacher($this->world, 'Con elección previa');
    app(RecordPriorChoice::class)->handle($this->world->term, $this->world->selection->modality, $prior, [['group' => $this->world->group('A')]], $this->world->admin);

    expect(fn () => setFixedOrder($this->world, fixedTurns([$prior], $this->start)))
        ->toThrow(ValidationException::class, 'Con elección previa tiene elección previa (SEL-16)');
});

it('SEL-22: rechaza un docente de baja, uno repetido y turnos encimados', function () {
    $active = fixedTeacher($this->world, 'Activa');
    $inactive = fixedTeacher($this->world, 'Inactiva', attributes: ['is_active' => false]);

    expect(fn () => setFixedOrder($this->world, fixedTurns([$active, $inactive], $this->start)))->toThrow(ValidationException::class, 'Inactiva está dado de baja')
        ->and(fn () => setFixedOrder($this->world, fixedTurns([$active, $active], $this->start)))->toThrow(ValidationException::class, 'viene dos veces')
        ->and(fn () => setFixedOrder($this->world, [
            ['teacher' => $active, 'starts_at' => $this->start, 'ends_at' => $this->start->addMinutes(40)],
            ['teacher' => fixedTeacher($this->world, 'Encimada'), 'starts_at' => $this->start->addMinutes(20), 'ends_at' => $this->start->addMinutes(60)],
        ]))->toThrow(ValidationException::class, 'empieza antes de que termine el de Activa');
});

it('SEL-22: solo con la selección en borrador', function () {
    $this->world->selection->update(['status' => SelectionStatus::Published]);

    expect(fn () => setFixedOrder($this->world, fixedTurns([fixedTeacher($this->world, 'Una')], $this->start)))
        ->toThrow(ValidationException::class, 'solo se carga con la selección en borrador');
});

it('SEL-22: con orden fijo no se importa el CSV ni se programa la ventana', function () {
    setFixedOrder($this->world, fixedTurns([fixedTeacher($this->world, 'Una')], $this->start));
    $selection = $this->world->selection->fresh();

    expect(fn () => app(ImportSelectionCsv::class)->handle($selection, "Nombre completo;horas;auto ev;cumpl asig;C1;C2;antiguedad\nUna;40;si;si;si;si;10", $this->world->admin))
        ->toThrow(ValidationException::class, 'orden fijo')
        ->and(fn () => app(ScheduleSelection::class)->handle($selection, $this->start, '09:00', '14:00', [1, 2, 3, 4, 5], $this->world->admin))
        ->toThrow(ValidationException::class, 'orden fijo');
});

it('SEL-22: publicar no pide CSV ni reordena; cada quien recibe su turno', function () {
    Notification::fake();
    Bus::fake();
    $first = fixedTeacher($this->world, 'Primera');
    $second = fixedTeacher($this->world, 'Segundo');
    fixedTeacher($this->world, 'Fuera del orden');
    setFixedOrder($this->world, fixedTurns([$first, $second], $this->start));

    app(PublishSelection::class)->handle($this->world->selection->fresh(), $this->world->admin);

    $entries = SelectionEntry::query()->where('selection_id', $this->world->selection->id)->orderBy('position')->get();

    expect($this->world->selection->fresh()->status)->toBe(SelectionStatus::Published)
        ->and($entries->pluck('teacher_id')->all())->toBe([$first->id, $second->id])
        ->and($entries[1]->slot_starts_at->equalTo($this->start->addMinutes(40)))->toBeTrue();

    Notification::assertSentTo($second->user, SelectionTurnPublished::class);
});

it('SEL-22: regresar a borrador conserva el orden fijo; vaciar la cola vuelve al orden por criterios', function () {
    Notification::fake();
    Bus::fake();
    $first = fixedTeacher($this->world, 'Primera');
    setFixedOrder($this->world, fixedTurns([$first], $this->start));
    app(PublishSelection::class)->handle($this->world->selection->fresh(), $this->world->admin);

    app(ResetSelectionToDraft::class)->handle($this->world->selection->fresh(), $this->world->admin);

    $selection = $this->world->selection->fresh();
    $entry = $this->world->entryOf($first);

    expect($selection->status)->toBe(SelectionStatus::Draft)
        ->and($selection->order_mode)->toBe(SelectionOrderMode::Fixed)
        ->and($selection->starts_at->equalTo($this->start))->toBeTrue()
        ->and($selection->slot_minutes)->toBe(40)
        ->and($entry->status)->toBe(SelectionEntryStatus::Waiting)
        ->and($entry->slot_starts_at->equalTo($this->start))->toBeTrue();

    app(ResetSelectionToDraft::class)->handle($selection, $this->world->admin, emptyQueue: true);

    $selection->refresh();

    expect($selection->order_mode)->toBe(SelectionOrderMode::Criteria)
        ->and($selection->starts_at)->toBeNull()
        ->and($selection->slot_minutes)->toBe(40)
        ->and(SelectionEntry::query()->where('selection_id', $selection->id)->exists())->toBeFalse();
});

it('SEL-22: el drawer «Orden de selección» va por día, con el turno y sin escalón ni criterios', function () {
    $first = fixedTeacher($this->world, 'Primera', Department::factory()->create());
    $second = fixedTeacher($this->world, 'Segundo');
    RoleAssignment::factory()->for($first->user)->create(['role' => Role::Docente]);
    setFixedOrder($this->world, [
        ['teacher' => $first, 'starts_at' => $this->start, 'ends_at' => $this->start->addMinutes(40)],
        ['teacher' => $second, 'starts_at' => $this->start->addDay(), 'ends_at' => $this->start->addDay()->addMinutes(40)],
    ]);
    $this->world->selection->update(['status' => SelectionStatus::Published]);

    $page = Livewire::actingAs($first->user)->test('staffing::pages.offer')->set('showOrder', true);
    $text = preg_replace('/\s+/u', ' ', domOf($page->html())->querySelector('[data-testid="selection-order"]')->textContent);

    expect($text)->toContain('El departamento armó este orden')
        ->toContain(ucfirst($this->start->locale('es')->isoFormat('dddd D [de] MMMM')))
        ->toContain(ucfirst($this->start->addDay()->locale('es')->isoFormat('dddd D [de] MMMM')))
        ->toContain('turnos de 40 min')
        ->not->toContain('Autoevaluación')
        ->not->toContain('no viene en el CSV');
});

it('SEL-22: el admin ve el orden fijo en lugar del CSV y la ventana, y lo publica', function () {
    Notification::fake();
    Bus::fake();
    $first = fixedTeacher($this->world, 'Primera');
    setFixedOrder($this->world, fixedTurns([$first], $this->start));

    Livewire::actingAs($this->world->admin)->test('staffing::pages.selection-admin', ['seleccion' => $this->world->selection->id])
        ->call('goTo', 2)
        ->assertSeeHtml('data-testid="fixed-order-csv"')
        ->call('goTo', 5)
        ->assertSeeHtml('data-testid="fixed-order-slots"')
        ->call('goTo', 6)
        ->assertSeeHtml('data-testid="preview-fixed"')
        ->assertSee('Primera')
        ->call('goTo', 7)
        ->call('publish')
        ->assertHasNoErrors();

    expect($this->world->selection->fresh()->status)->toBe(SelectionStatus::Published);
});

it('SEL-22: a quien tiene turno en el orden fijo no se le da elección previa', function () {
    $listed = fixedTeacher($this->world, 'En el orden');
    setFixedOrder($this->world, fixedTurns([$listed], $this->start));

    expect(fn () => app(RecordPriorChoice::class)->handle($this->world->term, $this->world->selection->modality, $listed, [['group' => $this->world->group('A')]], $this->world->admin))
        ->toThrow(ValidationException::class, 'En el orden tiene turno en el orden fijo')
        ->and($this->world->entryOf($listed)->slot_starts_at->equalTo($this->start))->toBeTrue();
});

it('SEL-22: el docente de otro departamento toma un grupo en su turno', function () {
    Notification::fake();
    Bus::fake();
    $guest = fixedTeacher($this->world, 'De otro departamento', Department::factory()->create());
    $group = $this->world->group('A');
    $now = CarbonImmutable::now();
    setFixedOrder($this->world, [['teacher' => $guest, 'starts_at' => $now->addMinutes(10), 'ends_at' => $now->addMinutes(50)]]);
    app(PublishSelection::class)->handle($this->world->selection->fresh(), $this->world->admin);
    $this->travel(15)->minutes();

    app(PickSelectionGroup::class)->handle($this->world->selection->fresh(), $guest, $group, null, $guest->user);

    expect($group->fresh()->teacher_id)->toBe($guest->id);
});

it('SEL-22: si el primer turno ya pasó, publicar pide volver a cargar el orden', function () {
    $first = fixedTeacher($this->world, 'Primera');
    setFixedOrder($this->world, fixedTurns([$first], CarbonImmutable::now()->subHour()));

    expect(fn () => app(PublishSelection::class)->handle($this->world->selection->fresh(), $this->world->admin))
        ->toThrow(ValidationException::class, 'El primer turno del orden fijo ya pasó');
});

it('SEL-08: los minutos que trae el paquete del orden fijo ganan al parámetro', function () {
    Setting::query()->updateOrCreate(['scope' => SettingScope::Global, 'scope_id' => null, 'key' => SelectionSlotMinutes::SETTING], ['value' => 40]);
    $first = fixedTeacher($this->world, 'Primera');
    $second = fixedTeacher($this->world, 'Segundo');

    setFixedOrder($this->world, fixedTurns([$first, $second], $this->start, 35), 35);

    $selection = $this->world->selection->fresh();
    $entries = SelectionEntry::query()->where('selection_id', $selection->id)->orderBy('position')->get();

    expect($selection->slot_minutes)->toBe(35)
        ->and($entries[0]->slot_ends_at->equalTo($this->start->addMinutes(35)))->toBeTrue()
        ->and($entries[1]->slot_starts_at->equalTo($this->start->addMinutes(35)))->toBeTrue()
        ->and($entries[1]->slot_ends_at->equalTo($this->start->addMinutes(70)))->toBeTrue();
});
