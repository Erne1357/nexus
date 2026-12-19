<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Links\EntityLinkUrls;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\AssignedSurface;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Staffing\Actions\RefreshTeacherTermLoads;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Staffing\AssignmentWorld;

require_once __DIR__.'/ChangeRequests/ChangeRequestScreensSupport.php';

/*
| Lenguaje visual de la carga (tarea 1.121.3; DESIGN.md, «Lenguaje de la carga») en «Asignación docente», «Carga por
| docente» y «Solicitudes de cambio»: todo grupo con docente va en la superficie «asignado» (LV-01), el docente y la
| materia enlazan solo si quien mira puede abrirlos (LV-02) y lo que falta va en la ficha única (LV-03). Cada pantalla
| pide que ningún enlace se resuelva fuera de `prime()` (`unprimed()` en cero) y lleva su prueba negativa de alcance.
*/

/**
 * @param  array<string, string>  $query
 */
function lvAssignPage(array $query = []): Testable
{
    onCampusPage(test()->world->campus);

    return Livewire::withQueryParams(['estado' => 'todos', ...$query])->actingAs(test()->jefe)->test('staffing::pages.assign');
}

describe('Asignación docente', function () {
    beforeEach(function () {
        departmentHeadFocus(false);

        $this->world = AssignmentWorld::create();
        $isc = $this->world->career('ISC');
        $this->poo = $this->world->subject('SCC-1013', 'Programación Orientada a Objetos');
        $this->free = $this->world->group($this->poo, $isc, 'D', 2, [[1, '10:00', '11:00']]);
        $this->taken = $this->world->group($this->poo, $isc, 'G', 2, [[2, '13:00', '15:00']]);
        $this->ana = $this->world->teacher('Ana Ruiz');
        $this->beto = $this->world->teacher('Beto Salas');
        $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();
        $this->world->rank($this->free, [$this->ana, $this->beto]);
        $this->world->rank($this->taken, [$this->ana, $this->beto]);
        $this->world->assign($this->taken, $this->ana, $this->jefe);
    });

    it('LV-01: por materia, el grupo con docente va en la superficie «asignado» y su clave en lila; el que no tiene, no', function () {
        $dom = domOf(lvAssignPage());
        $assigned = $dom->querySelector('[data-group="'.$this->taken->id.'"]');
        $free = $dom->querySelector('[data-group="'.$this->free->id.'"]');

        expect($assigned->getAttribute('class'))->toContain(AssignedSurface::SURFACE)
            ->and($assigned->hasAttribute('data-assigned'))->toBeTrue()
            ->and($assigned->querySelector('[data-group-key]')->getAttribute('class'))->toContain(AssignedSurface::KEY)
            ->and(textOf($assigned->querySelector('[data-group-key]')))->toBe('SCC-1013 · grupo G')
            ->and($free->getAttribute('class'))->not->toContain('bg-assigned')
            ->and($free->hasAttribute('data-assigned'))->toBeFalse()
            ->and($free->querySelector('[data-group-key]')->getAttribute('class'))->not->toContain(AssignedSurface::KEY);
    });

    it('LV-02: el docente asignado es la ficha lila con enlace a su ficha, la materia enlaza al catálogo y la «Con docente» ya no es verde', function () {
        placeInActivePlan($this->poo);
        $dom = domOf(lvAssignPage());
        $card = $dom->querySelector('[data-group="'.$this->taken->id.'"] [data-testid="assigned-card"]');
        $chip = $card->querySelector('a[data-entity="teacher"]');

        expect($chip->getAttribute('href'))->toBe(route('faculty.teachers.show', $this->ana->id))
            ->and(textOf($chip))->toBe('Ana Ruiz')
            ->and(textOf($card))->toContain('Con docente')
            ->and($card->innerHTML)->not->toContain('badge-success')
            ->and($dom->querySelector('[data-subject="SCC-1013"] a[data-entity="subject"]')?->getAttribute('href'))->toBe(route('academic.subjects', ['q' => 'SCC-1013']))
            ->and(app(EntityLinkUrls::class)->unprimed())->toBe(0);
    });

    it('LV-02: los tres primeros lugares, el ranking completo y el historial enlazan al docente; el asignado va en la superficie lila', function () {
        $dom = domOf(lvAssignPage()->call('toggleRanking', $this->taken->id));
        $current = $dom->querySelector('#ranking-'.$this->taken->id.' [data-teacher="'.$this->ana->id.'"]');
        $other = $dom->querySelector('#ranking-'.$this->taken->id.' [data-teacher="'.$this->beto->id.'"]');
        $history = $dom->querySelector('#ranking-'.$this->taken->id.' [data-testid="history-row"] a[data-entity="teacher"]');

        expect($current->getAttribute('class'))->toContain(AssignedSurface::SURFACE)
            ->and(textOf($current->querySelector('[data-testid="current-teacher"]')))->toBe('Asignado')
            ->and($current->querySelector('a[data-entity="teacher"]')->getAttribute('href'))->toBe(route('faculty.teachers.show', $this->ana->id))
            ->and($other->getAttribute('class') ?? '')->not->toContain('bg-assigned')
            ->and($other->querySelector('a[data-entity="teacher"]')->getAttribute('href'))->toBe(route('faculty.teachers.show', $this->beto->id))
            ->and($history->getAttribute('href'))->toBe(route('faculty.teachers.show', $this->ana->id));

        $cards = domOf(lvAssignPage());
        expect($cards->querySelector('[data-group="'.$this->free->id.'"] [data-testid="candidate"][data-teacher="'.$this->beto->id.'"] a[data-entity="teacher"]')->getAttribute('href'))
            ->toBe(route('faculty.teachers.show', $this->beto->id))
            ->and(app(EntityLinkUrls::class)->unprimed())->toBe(0);
    });

    it('dos paneles: el grupo con docente va lila en la lista (ficha sin enlace dentro del botón), «Sin docente» es el faltante y el panel enlaza al docente', function () {
        $dom = domOf(lvAssignPage(['vista' => 'paneles', 'grupo' => $this->taken->id]));
        $item = $dom->querySelector('li[data-assigned] [data-group-item="'.$this->taken->id.'"]');
        $free = $dom->querySelector('[data-group-item="'.$this->free->id.'"]');
        $panel = $dom->querySelector('[data-testid="group-panel"]');

        expect($item)->not->toBeNull()
            ->and($item->querySelector('a'))->toBeNull()
            ->and($item->querySelector('span[data-entity="teacher"]'))->not->toBeNull()
            ->and($free->closest('li')->hasAttribute('data-assigned'))->toBeFalse()
            ->and($free->querySelector('[data-missing]'))->not->toBeNull()
            ->and(textOf($free->querySelector('[data-missing]')))->toBe('Sin docente')
            ->and($panel->querySelector('header')->hasAttribute('data-assigned'))->toBeTrue()
            ->and($panel->querySelector('header a[data-entity="teacher"]')->getAttribute('href'))->toBe(route('faculty.teachers.show', $this->ana->id))
            ->and(app(EntityLinkUrls::class)->unprimed())->toBe(0);

        $freePanel = domOf(lvAssignPage(['vista' => 'paneles', 'grupo' => $this->free->id]))->querySelector('[data-testid="group-panel"] header');
        expect($freePanel->hasAttribute('data-assigned'))->toBeFalse()
            ->and($freePanel->querySelector('[data-missing]'))->not->toBeNull();
    });

    it('LV-02, alcance: un docente de otro departamento (que el jefe no puede abrir) sale como texto, sin enlace', function () {
        $outsider = Teacher::factory()->adscribedTo(Department::factory()->create(['code' => 'CB2']))->create(['name' => 'Luis Paz']);
        $this->taken->update(['teacher_id' => $outsider->id]);

        $dom = domOf(lvAssignPage());
        $chip = $dom->querySelector('[data-group="'.$this->taken->id.'"] [data-entity="teacher"]');

        expect($chip->tagName)->toBe('SPAN')
            ->and(textOf($chip))->toBe('Luis Paz')
            ->and($dom->querySelector('[data-group="'.$this->taken->id.'"] a[data-entity="teacher"]'))->toBeNull();
    });
});

describe('Carga por docente', function () {
    beforeEach(function () {
        departmentHeadFocus(false);

        $this->world = crWorld();
        $this->teacher = Teacher::factory()->adscribedTo($this->world->sc)->create(['name' => 'Olga Carga']);
        TeacherPosition::factory()->for($this->teacher)->tiempoCompleto()->create();
        $this->groupA = crGroup($this->world, 'A1', 'Cálculo Integral', $this->world->sc, $this->world->isc, $this->teacher);
        $this->groupB = crGroup($this->world, 'B1', 'Álgebra Lineal', $this->world->sc, $this->world->isc, $this->teacher);
        app(RefreshTeacherTermLoads::class)->handle($this->world->term);
        $this->open = fn () => Livewire::actingAs($this->world->jefeSc)->test('staffing::pages.teacher-loads')->call('open', $this->teacher->id);
    });

    it('LV-01 y LV-02: en el cajón, el nombre enlaza a su ficha y cada grupo (todos con docente) va en la superficie «asignado» con su materia enlazada', function () {
        placeInActivePlan($this->groupA->subject);
        $dom = domOf(($this->open)());
        $title = $dom->querySelector('#teacher-drawer-title a[data-entity="teacher"]');
        $rows = $dom->querySelectorAll('[data-testid="teacher-panel"] li[data-group]');

        expect($title->getAttribute('href'))->toBe(route('faculty.teachers.show', $this->teacher->id))
            ->and(textOf($title))->toBe('Olga Carga')
            ->and(count($rows))->toBe(2);

        foreach ($rows as $row) {
            expect($row->getAttribute('class'))->toContain(AssignedSurface::SURFACE)
                ->and($row->querySelector('[data-group-key]')->getAttribute('class'))->toContain(AssignedSurface::KEY)
                ->and($row->querySelector('[data-entity="subject"]'))->not->toBeNull();
        }

        expect($dom->querySelector('li[data-group="'.$this->groupA->id.'"] a[data-entity="subject"]')?->getAttribute('href'))->toBe(route('academic.subjects', ['q' => $this->groupA->subject->code]))
            ->and(textOf($dom->querySelector('li[data-group="'.$this->groupA->id.'"] [data-group-key]')))->toBe($this->groupA->subject->code.' · grupo A1')
            ->and(app(EntityLinkUrls::class)->unprimed())->toBe(0);
    });
});

describe('Solicitudes de cambio', function () {
    beforeEach(function () {
        departmentHeadFocus(false);

        $this->w = crWorld();
        $this->withTeacher = crGroup($this->w, '1A', 'Fundamentos de Programación', $this->w->sc, $this->w->isc, $this->w->teacher);
        $this->without = crGroup($this->w, '5A', 'Bases de Datos', $this->w->sc, $this->w->iind, null);
        $this->page = fn (array $query = []) => Livewire::withQueryParams($query)->actingAs($this->w->jefeSc)->test('staffing::pages.change-requests');
    });

    it('LV-01: la solicitud de un grupo con docente va en la superficie «asignado» en la lista y en el encabezado del detalle; la de uno sin docente, no', function () {
        $with = crRequest($this->withTeacher, $this->w->teacherUser, 'pending');
        $without = crRequest($this->without, $this->w->coordIind, 'pending');

        $dom = domOf(($this->page)(['solicitud' => $with->id]));
        $withItem = $dom->querySelector('[data-request="'.$with->id.'"]')->closest('li');
        $withoutItem = $dom->querySelector('[data-request="'.$without->id.'"]')->closest('li');

        expect($withItem->getAttribute('class'))->toContain(AssignedSurface::SURFACE)
            ->and($withItem->hasAttribute('data-assigned'))->toBeTrue()
            ->and($withoutItem->getAttribute('class'))->not->toContain('bg-assigned')
            ->and($dom->querySelector('[data-testid="request-detail-body"] header')->hasAttribute('data-assigned'))->toBeTrue();

        $detail = domOf(($this->page)(['solicitud' => $without->id]))->querySelector('[data-testid="request-detail-body"] header');
        expect($detail->hasAttribute('data-assigned'))->toBeFalse()
            ->and(textOf($detail->querySelector('[data-testid="request-teacher"] [data-missing]')))->toBe('Sin docente');
    });

    it('LV-02: el detalle enlaza al docente del grupo y a su materia', function () {
        placeInActivePlan($this->withTeacher->subject);
        $request = crRequest($this->withTeacher, $this->w->teacherUser, 'pending');
        $dom = domOf(($this->page)(['solicitud' => $request->id]));
        $teacher = $dom->querySelector('[data-testid="request-teacher"] a[data-entity="teacher"]');

        expect($teacher->getAttribute('href'))->toBe(route('faculty.teachers.show', $this->w->teacher->id))
            ->and(textOf($teacher))->toBe('Marisol Quiñones Duarte')
            ->and($dom->querySelector('[data-testid="request-detail-title"] a[data-entity="subject"]')?->getAttribute('href'))->toBe(route('academic.subjects', ['q' => $this->withTeacher->subject->code]))
            ->and(app(EntityLinkUrls::class)->unprimed())->toBe(0);
    });

    it('LV-02, alcance: un docente de otro departamento sale como texto y el jefe de otro departamento no abre la solicitud', function () {
        $outsider = Teacher::factory()->adscribedTo($this->w->cb)->create(['name' => 'Luis Paz']);
        $this->withTeacher->update(['teacher_id' => $outsider->id]);
        $request = crRequest($this->withTeacher, $this->w->coordIsc, 'pending');

        $chip = domOf(($this->page)(['solicitud' => $request->id]))->querySelector('[data-testid="request-teacher"] [data-entity="teacher"]');

        expect($chip->tagName)->toBe('SPAN')
            ->and(textOf($chip))->toBe('Luis Paz');

        Livewire::withQueryParams(['solicitud' => $request->id])->actingAs($this->w->jefeCb)->test('staffing::pages.change-requests')->assertNotFound();
    });
});
