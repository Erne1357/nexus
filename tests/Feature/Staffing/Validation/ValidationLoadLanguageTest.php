<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AssignedSurface;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Models\ScheduleConflict;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Staffing\AssignmentWorld;

/*
| Lenguaje de la carga (tarea 1.121; LV-01, LV-02, LV-03) en las dos pantallas de «Validar la carga»: la del departamento
| (fila de la tabla y tarjeta con las mismas piezas) y la de la coordinación (grupos por materia). Cada grupo con docente
| va en la superficie «asignado»; el docente, el salón y la materia enlazan solo si quien mira puede abrir el destino; lo
| que falta y el choque son una sola ficha. Las consultas no crecen con el número de grupos.
*/

beforeEach(function () {
    departmentHeadFocus(false);

    $this->world = AssignmentWorld::create();
    $this->isc = $this->world->career('ISC');
    $this->poo = $this->world->subject('SCC-1013', 'Programación Orientada a Objetos');
    $this->room = Room::factory()->for(Building::factory()->create(['campus_id' => $this->world->campus->id]))->create(['code' => '703']);
    $this->teacher = $this->world->teacher('Ana Ruiz');
    $this->assigned = $this->world->group($this->poo, $this->isc, 'G', 2, [[2, '13:00', '15:00']], ['capacity' => 30]);
    $this->assigned->update(['teacher_id' => $this->teacher->id]);
    $this->assigned->sessions()->update(['room_id' => $this->room->id]);
    $this->free = $this->world->group($this->poo, $this->isc, 'D', 2, [[1, '10:00', '11:00']], ['capacity' => 25]);
    $this->unscheduled = $this->world->group($this->poo, $this->isc, 'E', 2, [], ['capacity' => 25]);
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();
    $this->coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])->create();
});

function departmentValidationDom(User $user): HTMLDocument
{
    onCampusPage(test()->world->campus);

    return domOf(Livewire::actingAs($user)->test('staffing::pages.validation-department'));
}

function careerValidationDom(User $user): HTMLDocument
{
    onCampusPage(test()->world->campus);

    return domOf(Livewire::actingAs($user)->test('staffing::pages.validation-career'));
}

describe('departamento', function () {
    it('LV-01: el grupo con docente va en la superficie «asignado» en la fila y en la tarjeta; el que no tiene, no', function () {
        $dom = departmentValidationDom($this->jefe);

        foreach (['tr[data-row="'.$this->assigned->id.'"]', 'li[data-group="'.$this->assigned->id.'"]'] as $selector) {
            $node = $dom->querySelector($selector);

            expect($node->hasAttribute('data-assigned'))->toBeTrue()
                ->and($node->outerHTML)->toContain('bg-assigned')
                ->and($node->querySelector('[data-group-key]')->getAttribute('class'))->toContain(AssignedSurface::KEY);
        }

        foreach (['tr[data-row="'.$this->free->id.'"]', 'li[data-group="'.$this->free->id.'"]'] as $selector) {
            $node = $dom->querySelector($selector);

            expect($node->hasAttribute('data-assigned'))->toBeFalse()
                ->and($node->outerHTML)->not->toContain('bg-assigned')
                ->and($node->querySelector('[data-group-key]')->getAttribute('class'))->not->toContain(AssignedSurface::KEY);
        }
    });

    it('LV-02 y LV-03: docente, salón y materia enlazan; lo que falta es el faltante único; Enter y la clave siguen abriendo el cajón', function () {
        placeInActivePlan($this->poo);
        $this->room->building->update(['map_key' => 'edificio-7']);
        $this->room->update(['map_key' => 'aula-703']);
        $dom = departmentValidationDom($this->jefe);
        $row = $dom->querySelector('tr[data-row="'.$this->assigned->id.'"]');
        $free = $dom->querySelector('tr[data-row="'.$this->free->id.'"]');

        expect($row->querySelector('a[data-entity="teacher"]')->getAttribute('href'))->toBe(route('faculty.teachers.show', $this->teacher->id))
            ->and($row->querySelector('a[data-entity="room"]')->getAttribute('href'))->toBe(route('home', ['lugar' => 's:aula-703']))
            ->and($row->querySelector('a[data-entity="subject"]')->getAttribute('href'))->toBe(route('academic.subjects', ['q' => 'SCC-1013']))
            ->and($row->querySelector('[data-row-enter]')->getAttribute('wire:click'))->toContain('open-load-group')
            ->and(textOf($free->querySelector('[data-testid="no-teacher"]')))->toBe('Sin docente')
            ->and($free->querySelector('[data-testid="no-teacher"]')->hasAttribute('data-missing'))->toBeTrue()
            ->and(textOf($free->querySelector('[data-testid="group-checks"] [data-missing]')))->toBe('Sin salón')
            ->and(textOf($dom->querySelector('tr[data-row="'.$this->unscheduled->id.'"] [data-testid="group-checks"] [data-missing]')))->toBe('Sin horario')
            ->and(app(EntityLinkUrls::class)->unprimed())->toBe(0);
    });

    it('LV-02, alcance: el docente de otro departamento sale como texto; la tarjeta usa las mismas piezas que la fila', function () {
        $outsider = Teacher::factory()->adscribedTo(Department::factory()->create(['code' => 'CB2']))->create(['name' => 'Luis Paz']);
        $this->free->update(['teacher_id' => $outsider->id]);
        $dom = departmentValidationDom($this->jefe);

        foreach (['tr[data-row="'.$this->free->id.'"]', 'li[data-group="'.$this->free->id.'"]'] as $selector) {
            $chip = $dom->querySelector($selector.' [data-entity="teacher"]');

            expect($chip->tagName)->toBe('SPAN')
                ->and(textOf($chip))->toBe('Luis Paz')
                ->and($dom->querySelector($selector.' a[data-entity="teacher"]'))->toBeNull();
        }

        expect(textOf($dom->querySelector('li[data-group="'.$this->assigned->id.'"] a[data-entity="teacher"]')))->toBe('Ana Ruiz');
    });

    it('LV-03: el choque duro es la ficha de choque con su mensaje en el título, y la carga sin pendientes dice «Todo en orden»', function () {
        ScheduleConflict::factory()->forGroup($this->free)->create();
        $dom = departmentValidationDom($this->jefe);
        $conflict = $dom->querySelector('tr[data-row="'.$this->free->id.'"] [data-testid="group-checks"] [data-conflict]');

        expect($conflict)->not->toBeNull()
            ->and($conflict->getAttribute('title'))->not->toBe('')
            ->and(textOf($conflict))->toStartWith('Choque · ')
            ->and($dom->querySelector('tr[data-row="'.$this->assigned->id.'"] [data-testid="group-checks"] [data-conflict]'))->toBeNull();
    });

    it('las consultas de la página no crecen con el número de grupos (los enlaces se resuelven de una vez)', function () {
        $count = fn () => (function () {
            // El `EntityLinkUrls` recuerda cada enlace en la petición: se suelta para contar la resolución de cada vuelta.
            app()->forgetScopedInstances();
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::actingAs($this->jefe)->test('staffing::pages.validation-department');

            return count(DB::getQueryLog());
        })->call($this);

        onCampusPage($this->world->campus);
        $count();
        $small = $count();

        foreach (range(1, 25) as $n) {
            $group = $this->world->group($this->world->subject("VOL-{$n}", "Materia {$n}"), $this->isc, 'A', 3, [[1, '07:00', '08:00'], [3, '07:00', '08:00']]);
            $group->sessions()->update(['room_id' => Room::factory()->for($this->room->building)->create()->id]);
            $group->update(['teacher_id' => $this->world->teacher("Docente {$n}")->id]);
        }

        expect($count())->toBe($small);
    });
});

describe('coordinación', function () {
    it('LV-01: el grupo con docente va en la superficie «asignado» y dice quién es (D2, solo lectura); el que no tiene, no', function () {
        $dom = careerValidationDom($this->coordinator);
        $assigned = $dom->querySelector('[data-testid="validation-table"] [data-group="'.$this->assigned->id.'"]');
        $free = $dom->querySelector('[data-testid="validation-table"] [data-group="'.$this->free->id.'"]');

        expect($assigned->hasAttribute('data-assigned'))->toBeTrue()
            ->and($assigned->getAttribute('class'))->toContain(AssignedSurface::SURFACE)
            ->and($assigned->querySelector('[data-group-key]')->getAttribute('class'))->toContain(AssignedSurface::KEY)
            ->and($free->hasAttribute('data-assigned'))->toBeFalse()
            ->and($free->getAttribute('class'))->not->toContain('bg-assigned')
            ->and(textOf($assigned->querySelector('[data-testid="group-teacher"]')))->toBe('Ana Ruiz')
            ->and(textOf($free->querySelector('[data-testid="group-teacher"] [data-missing]')))->toBe('Sin docente');
    });

    it('LV-02 y LV-03: la materia enlaza al catálogo si se puede, «Sin horario» y «Sin marcar» son el faltante único', function () {
        $dom = careerValidationDom($this->coordinator);
        $table = $dom->querySelector('[data-testid="validation-table"]');

        expect(textOf($table->querySelector('[data-group="'.$this->unscheduled->id.'"] [data-testid="group-sessions"] [data-missing]')))->toBe('Sin horario')
            ->and(textOf($table->querySelector('[data-subject] > div > div:first-of-type + div [data-missing]')))->toBe('Sin marcar')
            ->and(app(EntityLinkUrls::class)->unprimed())->toBe(0);
    });

    it('LV-02: la materia que quien mira no puede abrir es texto, nunca un enlace que acabe en 403', function () {
        $dom = careerValidationDom($this->coordinator);
        $subject = $dom->querySelector('[data-testid="validation-table"] [data-entity="subject"]');

        expect($subject)->not->toBeNull()
            ->and(textOf($subject))->toBe('Programación Orientada a Objetos');

        if ($subject->tagName === 'A') {
            expect($subject->getAttribute('href'))->toBe(route('academic.subjects', ['q' => 'SCC-1013']));
        }
    });

    it('las consultas de la página no crecen con el número de materias', function () {
        $count = fn () => (function () {
            app()->forgetScopedInstances();
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::actingAs($this->coordinator)->test('staffing::pages.validation-career');

            return count(DB::getQueryLog());
        })->call($this);

        onCampusPage($this->world->campus);
        $count();
        $small = $count();

        foreach (range(1, 25) as $n) {
            $this->world->group($this->world->subject("VOL-{$n}", "Materia {$n}"), $this->isc, 'A', 3, [[1, '07:00', '08:00']])->update(['teacher_id' => $this->world->teacher("Docente {$n}")->id]);
        }

        expect($count())->toBe($small);
    });
});
