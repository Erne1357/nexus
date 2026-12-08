<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\User;
use App\Modules\Staffing\Enums\SelectionStatus;
use App\Modules\Staffing\Models\Selection;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\Staffing\ClosingWorld;

/*
| La franja de «Validar la carga» del departamento (tarea 1.130; decisión del usuario del 8 de diciembre de 2026): el
| jefe enfocado (MN-09) no tiene «Cierre de la carga» ni «Carga por docente» en el menú, así que la pantalla de
| validación le dice cómo va el cierre (con la cuenta de la pantalla del cierre) y lo lleva a ellas. Cada enlace sale
| solo con el permiso de su pantalla.
*/

beforeEach(function () {
    $this->world = ClosingWorld::create();
    $this->jefe = $this->world->head();
});

function closingStrip(User $user, ?string $loadId = null): Testable
{
    return Livewire::actingAs($user)->test('staffing::components.closing-strip', ['loadId' => $loadId ?? test()->world->load->getKey()]);
}

it('la pantalla de validación monta la franja de su carga', function () {
    $this->world->group();
    onCampusPage($this->world->campus);

    Livewire::actingAs($this->jefe)->test('staffing::pages.validation-department')
        ->assertSeeLivewire('staffing::components.closing-strip');
});

it('en asignación con faltantes dice cuántos faltan y lleva al cierre y a la carga por docente', function () {
    $this->world->group();
    $this->world->group(teacher: false);

    closingStrip($this->jefe)
        ->assertSee('Falta 1 grupo para cerrar')
        ->assertSee('Cierre de la carga')
        ->assertSee(route('staffing.closing'), false)
        ->assertSee('Carga por docente')
        ->assertSee(route('staffing.teacher-loads'), false)
        ->assertDontSee('Re-análisis de la carga')
        ->assertDontSee('Orden de selección');
});

it('en asignación sin faltantes dice que está lista para cerrar', function () {
    $this->world->group();

    closingStrip($this->jefe)->assertSee('Lista para cerrar')->assertDontSee('Falta');
});

it('con la carga publicada lleva al re-análisis y dice las dos salidas', function () {
    $this->world->group();
    $this->world->load->forceFill(['status' => LoadStatus::Published])->save();

    closingStrip($this->jefe)
        ->assertSee('Re-análisis de la carga')
        ->assertSee(route('scheduling.reanalysis'), false)
        ->assertSee('Para cambiarla hay dos salidas: que Subdirección la reabra o iniciar un re-análisis.')
        ->assertDontSee('para cerrar');
});

it('con una selección a la vista del departamento ofrece «Orden de selección»', function () {
    $this->world->group();
    Selection::factory()->create([
        'term_id' => $this->world->term->id,
        'modality_id' => $this->world->load->modality_id,
        'department_id' => $this->world->department->id,
        'status' => SelectionStatus::Running,
    ]);

    closingStrip($this->jefe)->assertSee('Orden de selección')->assertSee(route('staffing.offer'), false);
});

it('VC-07: lleva a quien marca revisiones a «Carga por docente» filtrada «Por revisar», en el departamento y la modalidad de la carga', function () {
    $this->world->group();
    $otherHead = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => Department::factory()->create()->id])->create();
    $scope = ['depto' => $this->world->department->code, 'modalidad' => $this->world->load->modality->code];

    // MaryUI pinta el href del botón sin escapar (`{!! $link !!}`).
    closingStrip($this->jefe)
        ->assertSee('href="'.route('staffing.teacher-loads', $scope).'"', false)
        ->assertSee('Revisar por docente')
        ->assertSee('href="'.route('staffing.teacher-loads', [...$scope, 'estado' => 'por-revisar']).'"', false);
    closingStrip(User::factory()->withRole(Role::Subdireccion)->create())->assertDontSee('Revisar por docente');
    closingStrip($otherHead)->assertDontSee('Revisar por docente');
});

it('MN-06: con la carga publicada no lleva a «Carga por docente» ni a «Revisar por docente», que ya no abren en esa etapa', function () {
    $this->world->group();
    $this->world->load->forceFill(['status' => LoadStatus::Published])->save();

    closingStrip($this->jefe)
        ->assertSee('Re-análisis de la carga')
        ->assertDontSee('Carga por docente')
        ->assertDontSee('Revisar por docente');
});

it('quien no tiene el permiso de una pantalla no ve su enlace ni la cuenta del cierre', function () {
    $this->world->group(teacher: false);
    $coordinator = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->world->campus->id, 'career_id' => Career::factory()->create()->id])->create();

    closingStrip($coordinator)
        ->assertDontSee('Cierre de la carga')
        ->assertDontSee('Carga por docente')
        ->assertDontSee('Orden de selección')
        ->assertDontSee('Falta');
});

it('el jefe de proyecto docente no ve el enlace al cierre, que no es suyo', function () {
    $this->world->group();
    $jpd = User::factory()->withRole(Role::JefeProyectoDocente, ['campus_id' => $this->world->campus->id, 'department_id' => $this->world->department->id])->create();

    closingStrip($jpd)->assertDontSee('Cierre de la carga')->assertDontSee('Lista para cerrar');
});

it('el jefe de otro departamento no ve la cuenta ni el cierre de esta carga', function () {
    $this->world->group(teacher: false);
    $otherHead = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => Department::factory()->create()->id])->create();

    closingStrip($otherHead)->assertDontSee('Falta')->assertDontSee('Lista para cerrar');
});
