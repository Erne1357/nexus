<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Academic\Models\StudyPlanSubject;
use App\Modules\Academic\Models\Subject;
use App\Modules\Core\Models\Term;

/*
| «Oferta académica» en un celular y sin sesión (tarea 1.232): se eligen grupos por hora, se ve el posible horario con sus
| huecos y su empalme, y al volver se avisa de lo que una carga del SII cambió o quitó.
*/

require_once __DIR__.'/../../Feature/AcademicLoad/OfferTestHelpers.php';

beforeEach(function () {
    $plan = StudyPlan::factory()->for(Career::factory()->create(['name' => 'Ingeniería de Prueba']))->create(['code' => 'IPRU-2010-001']);
    $upload = appliedOffer(Term::factory()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']));
    $place = fn (string $code, string $name): StudyPlanSubject => StudyPlanSubject::factory()->for($plan)->for(Subject::factory()->create(['code' => $code, 'name' => $name]))->create(['semester' => 1]);
    $this->first = offeredGroup($upload, $place('AAA-0001', 'Dibujo'), 'A', [[1, '07:00', '08:00', '101']]);
    $this->second = offeredGroup($upload, $place('BBB-0002', 'Física'), 'B', [[1, '10:00', '11:00', '102']]);
    offeredGroup($upload, $place('CCC-0003', 'Química'), 'C', [[1, '10:00', '11:00', '103']]);
});

it('OF-9 y OF-10: un alumno arma un posible horario en su celular y ve sus huecos, empalmes y cambios', function () {
    $page = visit('/oferta')->on()->mobile()
        ->assertSee('3 grupos de 3 materias')
        ->click('[data-group="SAAA-0001 A"]')
        ->click('[data-group="SBBB-0002 B"]')
        ->assertSee('Opción 1: 2 materias')
        ->click('[data-testid="offer-open"]')
        ->assertSee('No es una inscripción y no aparta lugar.')
        ->assertSee('2 horas de hueco a la semana')
        ->click('[data-testid="offer-sheet"] [aria-label="Cerrar"]')
        ->click('[data-group="SCCC-0003 C"]')
        ->assertSee('Opción 1: hay empalmes')
        ->assertNoJavaScriptErrors();

    $this->first->sessions()->toBase()->update(['room_code' => '205']);
    $this->second->forceFill(['removed_at' => now()])->save();

    $page->navigate('/oferta?plan=IPRU-2010-001')
        ->click('[data-testid="offer-open"]')
        ->assertSee('Cambió su horario o su salón')
        ->assertSee('Este grupo ya no está en la oferta')
        ->assertNoJavaScriptErrors();
});
