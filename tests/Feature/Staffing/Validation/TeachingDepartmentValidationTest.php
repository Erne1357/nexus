<?php

use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Jobs\RecomputeScheduleConflicts;
use App\Modules\Scheduling\Notifications\TeachingDepartmentChanged;
use App\Modules\Staffing\Jobs\ComputeRankings;
use App\Modules\Staffing\Models\LoadObservation;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\Staffing\AssignmentWorld;

/*
| GD-01 en «Validar la carga» del coordinador (tarea 1.120, confirmado el 8 de diciembre de 2026): cada grupo de la
| carrera con materia de otro departamento se puede pasar a que lo imparta el departamento de la carrera, desde el cajón
| «Departamento que imparte», mientras no tenga docente. La fila dice «La imparte …» y se avisa a los dos jefes. Nombres
| y claves ficticios.
*/

beforeEach(function () {
    Queue::fake([ComputeRankings::class, RecomputeScheduleConflicts::class]);
    $this->world = AssignmentWorld::create();
    $this->cea = Department::factory()->create(['code' => 'CEA', 'name' => 'Ciencias Económico Administrativas']);
    AcademicLoad::factory()->inStatus(LoadStatus::Staffing)->create(['term_id' => $this->world->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $this->cea->id]);
    $this->isic = $this->world->career('ISIC');
    $this->isic->update(['department_id' => $this->world->department->id]);
    $this->etica = $this->world->subject('ACH-2307', 'Taller de Ética', $this->cea);
    $this->grupoG = $this->world->group($this->etica, $this->isic, 'G', 1, [[1, '13:00', '14:00']]);
    $this->coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $this->isic->id])->create();
});

function teachingPage(User $user)
{
    return Livewire::actingAs($user)->test('staffing::pages.validation-career');
}

it('GD-01: la coordinadora pasa el grupo a Sistemas desde el cajón y la fila dice «La imparte Sistemas y Computación»', function () {
    Notification::fake();
    $jefeSistemas = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->world->department->id])->create();
    $jefeCea = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cea->id])->create();

    $page = teachingPage($this->coordinator)
        ->assertDontSee('La imparte Sistemas y Computación')
        ->call('openTeaching', $this->etica->id)
        ->assertSet('showTeaching', true)
        ->assertSet("teachingChoice.{$this->grupoG->id}", $this->cea->id)
        ->assertSee('Ciencias Económico Administrativas (de la materia)')
        ->set("teachingChoice.{$this->grupoG->id}", $this->world->department->id)
        ->call('saveTeaching', $this->grupoG->id)
        ->assertHasNoErrors();

    expect($this->grupoG->fresh()->teaching_department_id)->toBe($this->world->department->id);
    $page->assertSee('La imparte Sistemas y Computación');
    Notification::assertSentTo([$jefeSistemas, $jefeCea], TeachingDepartmentChanged::class);
});

it('GD-01: con docente el selector sale deshabilitado con el motivo y guardar no cambia nada', function () {
    $this->grupoG->update(['teacher_id' => $this->world->teacher('Docente Ficticio')->id]);

    teachingPage($this->coordinator)
        ->call('openTeaching', $this->etica->id)
        ->assertSee('Ya tiene docente: el departamento que lo imparte solo se cambia mientras no tenga (GD-01).')
        ->set("teachingChoice.{$this->grupoG->id}", $this->world->department->id)
        ->call('saveTeaching', $this->grupoG->id)
        ->assertHasErrors("teaching.{$this->grupoG->id}");

    expect($this->grupoG->fresh()->teaching_department_id)->toBeNull();
});

it('GD-01: la observación de un grupo que imparte Sistemas va a Sistemas', function () {
    $this->grupoG->update(['teaching_department_id' => $this->world->department->id]);

    teachingPage($this->coordinator)
        ->call('openObservation', $this->etica->id)
        ->set('kind', 'missing_group')
        ->set('quantity', '1')
        ->call('saveObservation')
        ->assertHasNoErrors();

    expect(LoadObservation::query()->sole()->department_id)->toBe($this->world->department->id);
});

it('GD-01: el coordinador de otra carrera no abre el cajón ni cambia el grupo (403)', function () {
    $itic = $this->world->career('ITIC');
    $this->world->group($this->world->subject('SCC-1020', 'Redes de Computadoras'), $itic, 'A');
    $other = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => $itic->id])->create();

    teachingPage($other)->assertDontSee('Taller de Ética')->call('openTeaching', $this->etica->id)->assertNotFound();
    teachingPage($other)->call('saveTeaching', $this->grupoG->id)->assertNotFound();

    expect($this->grupoG->fresh()->teaching_department_id)->toBeNull();
});
