<?php

use App\Modules\Academic\Enums\RequiredSpace;
use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;
use App\Modules\Scheduling\Models\ScheduleConflict;
use App\Modules\Scheduling\Rules\QuotaRules;
use App\Modules\Staffing\Actions\Validation\MarkGroupsReviewed;
use App\Modules\Staffing\Models\GroupTeacherAssignment;
use App\Modules\Staffing\Models\LoadGroupReview;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Staffing\AssignmentWorld;

/*
| El cajón del grupo de «Validar la carga» y «Carga actual» (SEL-18, fila 1.226): horario por patrón con un salón para
| todas las sesiones (las mismas Actions y validador del editor de horarios), cupo, espacio de la materia y docente con
| el motivo de HC-16, todo con un solo «Guardar». Edita el jefe y el JPD (VC-05); en revisión también marca revisado.
*/

beforeEach(function () {
    $this->world = AssignmentWorld::create();
    $this->isc = $this->world->career('ISC');
    $this->poo = $this->world->subject('SCC-1013', 'Programación Orientada a Objetos');
    $this->room = Room::factory()->for(Building::factory()->create(['campus_id' => $this->world->campus->id]))->create(['code' => '703', 'capacity' => 40]);

    $this->d = $this->world->group($this->poo, $this->isc, 'D', 2, [[1, '10:00', '11:00'], [3, '10:00', '11:00']], ['capacity' => 25]);
    $this->teachers = collect(['Ana Ruiz', 'Beto Salas', 'Carla Díaz'])->map(fn (string $name) => $this->world->teacher($name));
    $this->world->rank($this->d, $this->teachers->all());

    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();
    $this->proyecto = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->world->campus->id, 'department_id' => $this->world->department->id])->create();
});

function loadDrawer(User $user, bool $open = true, bool $reviewing = false): Testable
{
    onCampusPage(test()->world->campus);
    $drawer = Livewire::actingAs($user)->test('staffing::components.current-load-drawer', [
        'termId' => test()->world->term->id,
        'modalityId' => modalityOf('PRES')->id,
        'departmentId' => test()->world->department->id,
    ]);

    return $open ? $drawer->dispatch('open-load-group', id: test()->d->id, reviewing: $reviewing) : $drawer;
}

describe('apertura', function () {
    it('SEL-18: abre con la materia, la clave, el horario del grupo y sus choques duros', function () {
        ScheduleConflict::factory()->forGroup($this->d)->create(['rule' => 'HC-01', 'message' => 'Docente ocupado.']);

        loadDrawer($this->jefe)
            ->assertSet('show', true)
            ->assertSeeText(['SCC-1013', 'grupo D', 'ISC', 'Sem. 2', 'Programación Orientada a Objetos', 'Horario', 'Cupo', 'Espacio de la materia', 'Docente'])
            ->assertSeeHtml('data-testid="schedule-row"')
            ->assertSeeHtml('data-testid="load-drawer-conflicts"')
            ->assertSeeText('HC-01')
            ->assertSet('rows.0.days', [1, 3])
            ->assertSet('capacity', '25');
    });

    it('el jefe de otro departamento no abre un grupo ajeno en el cajón (404)', function () {
        $cb = Department::factory()->create(['code' => 'CB', 'name' => 'Ciencias Básicas']);
        $jefeCb = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $cb->id])->create();

        loadDrawer($jefeCb, open: false)->call('open', $this->d->id)->assertForbidden();
    });

    it('VC-08: en revisión, un grupo revisado que cambió dice «Cambió desde la última revisión»; sin cambios o sin revisión no dice nada', function () {
        app(MarkGroupsReviewed::class)->handle($this->jefe, $this->world->term->id, modalityOf('PRES')->id, $this->world->department->id, [$this->d->id]);

        loadDrawer($this->jefe, reviewing: true)->assertDontSeeHtml('data-testid="load-drawer-changed"');

        $this->d->update(['capacity' => 35]);

        loadDrawer($this->jefe, reviewing: true)->assertSeeHtml('data-testid="load-drawer-changed"')->assertSeeText('Cambió desde la última revisión: Cupo 25 → 35');
        loadDrawer($this->jefe)->assertDontSeeHtml('data-testid="load-drawer-changed"');
    });

    it('VC-08: guardar en revisión un grupo que cambió renueva la marca y su huella, una sola vez', function () {
        $mark = fn () => app(MarkGroupsReviewed::class)->handle($this->jefe, $this->world->term->id, modalityOf('PRES')->id, $this->world->department->id, [$this->d->id]);
        $mark();
        $this->d->update(['capacity' => 35]);

        loadDrawer($this->jefe, reviewing: true)->call('save');

        $review = LoadGroupReview::query()->where('group_id', $this->d->id)->sole();
        expect($review->snapshot['capacity'])->toBe(35)
            ->and($mark())->toBe(0);
    });

    it('el pie dice «Guardar y marcar revisado» en revisión y solo «Guardar» en Carga actual', function () {
        loadDrawer($this->jefe, reviewing: true)->assertSeeText('Guardar y marcar revisado');
        loadDrawer($this->jefe)->assertSeeText('Guardar')->assertDontSeeText('marcar revisado');
    });
});

describe('guardar', function () {
    it('guardar el horario por patrón reemplaza las sesiones y pone un salón a todas', function () {
        loadDrawer($this->jefe)
            ->set('rows.0.days', [1, 2, 3, 4])->set('rows.0.starts_at', '11:00')->set('rows.0.ends_at', '12:00')
            ->set('roomId', $this->room->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('current-load-changed')
            ->assertSet('show', false);

        $sessions = $this->d->sessions()->orderBy('day')->get();
        expect($sessions)->toHaveCount(4)
            ->and($sessions->pluck('day')->all())->toBe([1, 2, 3, 4])
            ->and($sessions->every(fn ($session) => $session->room_id === $this->room->id && substr((string) $session->starts_at, 0, 5) === '11:00'))->toBeTrue();
    });

    it('HC-01: un choque duro no guarda nada, ni cupo, ni espacio, ni docente, ni revisado', function () {
        $other = $this->world->group($this->poo, $this->isc, 'E', 2, [[2, '10:00', '11:00']]);
        $this->d->update(['teacher_id' => $this->teachers[0]->id]);
        $other->update(['teacher_id' => $this->teachers[0]->id]);

        loadDrawer($this->jefe, reviewing: true)
            ->set('rows.0.days', [2, 3])
            ->set('capacity', '30')
            ->call('setSpaceChoice', RequiredSpace::Laboratorio->value)
            ->call('toggleRemoving')->set('reason', 'Cambio.')
            ->call('save')
            ->assertSet('show', true)
            ->assertSeeHtml('data-testid="group-schedule-error"')
            ->assertNotDispatched('current-load-changed');

        expect($this->d->sessions()->pluck('day')->sort()->values()->all())->toBe([1, 3])
            ->and($this->d->fresh()->capacity)->toBe(25)
            ->and($this->d->fresh()->teacher_id)->toBe($this->teachers[0]->id)
            ->and($this->poo->fresh()->required_space)->toBeNull()
            ->and(LoadGroupReview::query()->where('group_id', $this->d->id)->exists())->toBeFalse();
    });

    it('guardar en revisión marca revisado; en Carga actual no', function () {
        loadDrawer($this->jefe)->call('save');
        expect(LoadGroupReview::query()->where('group_id', $this->d->id)->exists())->toBeFalse();

        loadDrawer($this->jefe, reviewing: true)->call('save')->assertDispatched('current-load-changed');
        expect(LoadGroupReview::query()->where('group_id', $this->d->id)->exists())->toBeTrue();
    });

    it('VC-05: el cupo y el espacio se guardan con el mismo botón', function () {
        loadDrawer($this->proyecto)
            ->call('stepCapacity', 5)
            ->call('setSpaceChoice', RequiredSpace::SalaComputo->value)
            ->call('save')
            ->assertHasNoErrors();

        expect($this->d->fresh()->capacity)->toBe(30)
            ->and($this->poo->fresh()->required_space)->toBe(RequiredSpace::SalaComputo);
    });

    it('HC-07: un cupo inválido no guarda nada y se lee en el cajón', function () {
        loadDrawer($this->jefe)
            ->set('capacity', 'abc')->call('setSpaceChoice', RequiredSpace::Aula->value)
            ->call('save')
            ->assertHasErrors('capacity')
            ->assertSet('show', true);

        expect($this->d->fresh()->capacity)->toBe(25)->and($this->poo->fresh()->required_space)->toBeNull();
    });

    it('HC-07: un cupo fuera de rango no deja escrito el horario: se rechaza antes de guardar nada', function () {
        $out = (string) (QuotaRules::MAX_SEATS + 1);

        foreach (['0', $out] as $capacity) {
            loadDrawer($this->jefe)
                ->set('rows.0.days', [2, 4])->set('rows.0.starts_at', '11:00')
                ->set('capacity', $capacity)
                ->call('save')
                ->assertHasErrors('capacity')
                ->assertNotDispatched('current-load-changed')
                ->assertSet('show', true);
        }

        expect($this->d->sessions()->pluck('day')->sort()->values()->all())->toBe([1, 3])
            ->and($this->d->fresh()->capacity)->toBe(25);
    });

    it('si el horario ya se guardó y el docente falla, el cajón avisa a la página que cambió', function () {
        $this->world->load->update(['status' => LoadStatus::Draft]);

        loadDrawer($this->jefe)
            ->set('rows.0.starts_at', '11:00')
            ->call('chooseTeacher', $this->teachers[0]->id)
            ->call('save')
            ->assertHasErrors('assignment')
            ->assertDispatched('current-load-changed')
            ->assertSet('show', true);

        expect(substr((string) $this->d->sessions()->orderBy('day')->first()->starts_at, 0, 5))->toBe('11:00')
            ->and($this->d->fresh()->teacher_id)->toBeNull();
    });

    it('descartar regresa el horario a lo guardado', function () {
        loadDrawer($this->jefe)->set('rows.0.days', [1])->call('discard')->assertSet('rows.0.days', [1, 3]);
    });

    it('1.62: con la carga en borrador el jefe guarda el horario y el cupo, pero no asigna docente', function () {
        $this->world->load->update(['status' => LoadStatus::Draft]);

        loadDrawer($this->jefe)->set('rows.0.starts_at', '11:00')->set('capacity', '26')->call('save')->assertHasNoErrors();
        expect(substr((string) $this->d->sessions()->orderBy('day')->first()->starts_at, 0, 5))->toBe('11:00')
            ->and($this->d->fresh()->capacity)->toBe(26);

        loadDrawer($this->jefe)->assertSeeHtml('data-testid="teacher-reason"')->call('chooseTeacher', $this->teachers[0]->id)->call('save')->assertHasErrors('assignment')->assertSet('show', true);
        expect($this->d->fresh()->teacher_id)->toBeNull();
    });

    it('con la carga que no acepta ediciones el jefe la ve de solo lectura con el motivo', function () {
        $this->world->load->update(['status' => LoadStatus::Published]);

        loadDrawer($this->jefe)->assertSeeHtml('data-testid="group-schedule-reason"')->assertDontSeeHtml('data-testid="add-schedule-row"');
    });
});

describe('docente', function () {
    it('HC-16: el primer lugar del ranking se asigna sin motivo al guardar', function () {
        $drawer = loadDrawer($this->jefe)
            ->assertSeeHtml('data-testid="ranking-list"')
            ->call('chooseTeacher', $this->teachers[0]->id)
            ->call('save')
            ->assertDispatched('current-load-changed');

        $assignment = GroupTeacherAssignment::query()->current()->where('group_id', $this->d->id)->sole();

        expect($this->d->fresh()->teacher_id)->toBe($this->teachers[0]->id)
            ->and($assignment->reason)->toBeNull()
            ->and(lastToastOf($drawer))->type->toBe('success');
    });

    it('el docente se cambia al guardar: otro lugar del ranking exige motivo y lo manda a AssignTeacher', function () {
        loadDrawer($this->jefe)
            ->call('chooseTeacher', $this->teachers[2]->id)
            ->assertSeeHtml('data-testid="reason-form"')
            ->call('save')->assertHasErrors('reason')
            ->set('reason', 'Coordina el laboratorio.')
            ->call('save')->assertHasNoErrors();

        $assignment = GroupTeacherAssignment::query()->current()->where('group_id', $this->d->id)->sole();
        expect($this->d->fresh()->teacher_id)->toBe($this->teachers[2]->id)
            ->and($assignment->reason)->toBe('Coordina el laboratorio.')
            ->and($assignment->ranking_position_at_assignment)->toBe(3);
    });

    it('HC-21: un docente buscado entra por el mismo flujo, con motivo', function () {
        $outsider = $this->world->teacher('Zoila Fuera');

        loadDrawer($this->jefe)
            ->dispatch('teacher-picked', groupId: $this->d->id, teacherId: $outsider->id)
            ->assertSet('newTeacher', $outsider->id)
            ->call('save')->assertHasErrors('reason')
            ->set('reason', 'Lo pidió el jefe de otro departamento.')
            ->call('save');

        expect($this->d->fresh()->teacher_id)->toBe($outsider->id);
    });

    it('el JPD asigna docente desde el cajón', function () {
        loadDrawer($this->proyecto)->call('chooseTeacher', $this->teachers[0]->id)->call('save');

        expect($this->d->fresh()->teacher_id)->toBe($this->teachers[0]->id);
    });

    it('«Quitar» exige motivo y quita al docente al guardar', function () {
        $this->world->assign($this->d, $this->teachers[0], $this->jefe);

        loadDrawer($this->jefe)
            ->call('toggleRemoving')
            ->call('save')->assertHasErrors('reason')
            ->set('reason', 'Cambio de plan.')
            ->call('save')->assertHasNoErrors();

        expect($this->d->fresh()->teacher_id)->toBeNull();
    });

    it('con la carga en borrador no se asigna y el cajón lo dice', function () {
        $this->world->load->update(['status' => LoadStatus::Draft]);

        loadDrawer($this->jefe)->assertSeeHtml('data-testid="teacher-reason"');
    });

    it('el coordinador y el docente no pueden usar el cajón', function () {
        $coordinador = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isc->id])->create();

        loadDrawer($coordinador, open: false)->call('open', $this->d->id)->assertForbidden();
        loadDrawer($coordinador, open: false)->call('save')->assertForbidden();
        expect($this->d->fresh()->teacher_id)->toBeNull();
    });
});
