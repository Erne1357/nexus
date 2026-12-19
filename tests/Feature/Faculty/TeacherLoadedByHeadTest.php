<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Actions\UpdateSetting;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Faculty\Enums\FacultyPermission;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Faculty\Rules\HeadLoadsByPosition;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| SEL-27 «Docentes que carga el jefe» (tarea 1.132): la ficha del docente dice si elige en su turno del orden de
| selección o si su carga la captura el jefe. Tres lecturas: «Según su plaza» (nulo: lo carga el jefe si todas sus plazas
| vigentes al inicio del periodo son de honorarios), «Lo carga el jefe» y «Elige en su turno». Nombres ficticios.
*/

beforeEach(function () {
    $this->term = Term::factory()->create(['starts_on' => '2031-01-20', 'ends_on' => '2031-06-13']);
});

/**
 * Los docentes, de `$teachers`, que carga el jefe al inicio del periodo.
 *
 * @param  list<Teacher>  $teachers
 * @return list<string>
 */
function loadedByHeadAmong(array $teachers): array
{
    return Teacher::query()->whereKey(array_map(fn (Teacher $teacher): string => $teacher->id, $teachers))
        ->loadedByHead(test()->term->starts_on)
        ->orderBy('name')
        ->pluck('name')
        ->all();
}

it('SEL-27: con «Los de honorarios los carga el jefe» encendido, «Según su plaza» lo carga el jefe solo si todas sus plazas vigentes al inicio del periodo son de honorarios', function () {
    app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get(HeadLoadsByPosition::SETTING), true);
    $honorarios = Teacher::factory()->create(['name' => 'A Honorarios']);
    TeacherPosition::factory()->for($honorarios)->honorarios()->create();
    $mixed = Teacher::factory()->create(['name' => 'B Mixta']);
    TeacherPosition::factory()->for($mixed)->honorarios()->create();
    TeacherPosition::factory()->for($mixed)->asignatura(10)->create();
    $withoutPositions = Teacher::factory()->create(['name' => 'C Sin plazas']);
    $ended = Teacher::factory()->create(['name' => 'D Asignatura vencida']);
    TeacherPosition::factory()->for($ended)->honorarios()->create();
    TeacherPosition::factory()->for($ended)->asignatura(10)->create(['valid_to' => '2031-01-19']);
    $later = Teacher::factory()->create(['name' => 'E Honorarios después']);
    TeacherPosition::factory()->for($later)->honorarios()->create(['valid_from' => '2031-01-21']);

    expect($honorarios->loaded_by_head)->toBeNull()
        ->and(loadedByHeadAmong([$honorarios, $mixed, $withoutPositions, $ended, $later]))->toBe(['A Honorarios', 'D Asignatura vencida']);
});

it('SEL-27: con «Los de honorarios los carga el jefe» apagado, que es lo normal, «Según su plaza» elige en su turno y «Lo carga el jefe» aplica igual', function () {
    $honorarios = Teacher::factory()->create(['name' => 'A Honorarios']);
    TeacherPosition::factory()->for($honorarios)->honorarios()->create();
    $marked = Teacher::factory()->create(['name' => 'B Marcado', 'loaded_by_head' => true]);
    TeacherPosition::factory()->for($marked)->honorarios()->create();

    expect(HeadLoadsByPosition::enabled())->toBeFalse()
        ->and(app(SettingRegistry::class)->get(HeadLoadsByPosition::SETTING)->default)->toBeFalse()
        ->and(loadedByHeadAmong([$honorarios, $marked]))->toBe(['B Marcado']);
});

it('SEL-27: «Lo carga el jefe» y «Elige en su turno» mandan sobre sus plazas', function () {
    app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get(HeadLoadsByPosition::SETTING), true);

    $head = Teacher::factory()->create(['name' => 'A Tiempo completo', 'loaded_by_head' => true]);
    TeacherPosition::factory()->for($head)->tiempoCompleto()->create();
    $turn = Teacher::factory()->create(['name' => 'B Honorarios', 'loaded_by_head' => false]);
    TeacherPosition::factory()->for($turn)->honorarios()->create();

    expect(loadedByHeadAmong([$head, $turn]))->toBe(['A Tiempo completo']);
});

describe('«Editar datos» de la ficha', function () {
    beforeEach(function () {
        $this->department = Department::factory()->create();
        $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->department->id])->create();
        $this->teacher = Teacher::factory()->adscribedTo($this->department)->create(['name' => 'Docente Ficticia']);
    });

    it('SEL-27: el jefe cambia en «Editar datos» quién carga al docente y la bitácora guarda el antes y el después', function () {
        $page = Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])
            ->call('editData')
            ->assertSet('loaded_by_head', 'position')
            ->assertSee('Según su plaza')
            ->assertSee('Lo carga el jefe')
            ->assertSee('Elige en su turno')
            ->set('loaded_by_head', 'head')
            ->call('saveData')
            ->assertHasNoErrors();

        expect($this->teacher->fresh()->loaded_by_head)->toBeTrue()
            ->and(Activity::query()->where('subject_id', $this->teacher->id)->where('event', 'updated')->sole()->attribute_changes->toArray())
            ->toBe(['attributes' => ['loaded_by_head' => true], 'old' => ['loaded_by_head' => null]]);

        $page->call('editData')->assertSet('loaded_by_head', 'head')->set('loaded_by_head', 'turn')->call('saveData')->assertHasNoErrors();
        expect($this->teacher->fresh()->loaded_by_head)->toBeFalse();

        $page->call('editData')->set('loaded_by_head', 'position')->call('saveData')->assertHasNoErrors();
        expect($this->teacher->fresh()->loaded_by_head)->toBeNull();
    });

    it('SEL-27: la ayuda de «Según su plaza» dice lo que hace hoy, según «Los de honorarios los carga el jefe»', function (bool $on, string $says, string $doesNotSay) {
        app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get(HeadLoadsByPosition::SETTING), $on);

        Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])
            ->call('editData')
            ->assertSee($says)
            ->assertDontSee($doesNotSay);
    })->with([
        'encendido' => [true, 'lo carga el jefe si todas sus plazas vigentes son de honorarios', 'hoy elige en su turno'],
        'apagado' => [false, 'hoy elige en su turno, porque «Los de honorarios los carga el jefe» está apagado en Parámetros', 'lo carga el jefe si todas sus plazas'],
    ]);

    it('SEL-27: rechaza un valor que no es de las tres lecturas', function () {
        Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])
            ->call('editData')
            ->set('loaded_by_head', 'otro')
            ->call('saveData')
            ->assertHasErrors(['loaded_by_head']);

        expect($this->teacher->fresh()->loaded_by_head)->toBeNull();
    });

    it('SEL-27: quien edita los datos sin administrar las plazas ve el campo deshabilitado y no lo cambia', function () {
        positionOnlyWith(Role::JefeDepartamento, [FacultyPermission::TeacherView, FacultyPermission::TeacherUpdate]);

        $page = Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('editData');

        expect(domOf($page->html())->querySelector('[data-testid="teacher-loaded-by-head"]')?->hasAttribute('disabled'))->toBeTrue();

        $page->set('name', 'Docente Renombrada')->set('loaded_by_head', 'head')->call('saveData')->assertHasNoErrors();

        expect($this->teacher->fresh())->name->toBe('Docente Renombrada')->loaded_by_head->toBeNull();
    });

    it('SEL-27: el jefe de otro departamento no abre la ficha ni guarda el campo', function () {
        $other = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => Department::factory()->create()->id])->create();

        Livewire::actingAs($other)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->assertForbidden();

        expect($this->teacher->fresh()->loaded_by_head)->toBeNull();
    });
});
