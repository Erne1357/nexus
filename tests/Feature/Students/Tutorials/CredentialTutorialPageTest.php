<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\StudyPlan;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Students\Actions\SyncStudentAccounts;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Tutorials\CredentialTutorial;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/*
| «Tu credencial» en modo tutorial (TU-02, TU-03, TU-08, TU-10): con `?tutorial=credencial` la pestaña «Credencial» es
| la de Ana Ejemplo, leída del escenario JSON; pedir y cancelar se simulan en memoria y no escriben nada. Sin el
| parámetro la pantalla es la de siempre, con «¿Cómo funciona?» junto al título en «Credencial».
*/

function credentialStudentUser(): User
{
    return User::factory()->withRole(Role::Alumno)->create();
}

function credentialTutorialPage(User $user): Testable
{
    return Livewire::withQueryParams(['tutorial' => CredentialTutorial::KEY])->actingAs($user)->test('students::pages.my-record');
}

/** Un alumno de verdad con su cuenta, con el estatus dado (activo: credencial vigente). */
function credentialRealStudentUser(StudentStatus $status): User
{
    $career = Career::factory()->for(Department::factory())->create();
    Student::factory()->create([
        'control_number' => '21111182', 'status' => $status, 'career_id' => $career->id,
        'study_plan_id' => StudyPlan::factory()->for($career)->create()->id, 'campus_id' => Campus::factory()->create()->id,
    ]);
    app(SyncStudentAccounts::class)->handle(['21111182' => '4821']);

    return settledStudentUser(Student::query()->where('control_number', '21111182')->sole()->user);
}

/**
 * @return array<string, int>
 */
function credentialRowCounts(): array
{
    $counts = [];

    foreach (DB::select("select table_schema, table_name from information_schema.tables where table_type = 'BASE TABLE' and table_schema not in ('pg_catalog', 'information_schema')") as $table) {
        $counts["{$table->table_schema}.{$table->table_name}"] = (int) DB::table("{$table->table_schema}.{$table->table_name}")->count();
    }

    return $counts;
}

it('TU-02: con ?tutorial=credencial la pestaña Credencial es la de Ana Ejemplo; sin alumno detrás, con el QR fijo de ejemplo', function () {
    credentialTutorialPage(credentialStudentUser())
        ->assertOk()
        ->assertSet('tab', 'credencial')
        ->assertSeeHtml('data-tutorial-page="credencial"')
        ->assertSee('Ana Ejemplo')
        ->assertSee('De ejemplo: el tuyo se renueva cada 30 s')
        ->assertSee('Entregada')
        ->assertDontSeeHtml('data-testid="tutorial-chip"');
});

it('TU-02: el alumno con credencial vigente ve en el tutorial su QR real, no el de ejemplo', function () {
    credentialTutorialPage(credentialRealStudentUser(StudentStatus::Activo))
        ->assertSee('Ana Ejemplo')
        ->assertSeeLivewire('students::components.credential-qr')
        ->assertSeeHtml('data-testid="credential-live-qr-note"')
        ->assertDontSee('De ejemplo: el tuyo se renueva cada 30 s');
});

it('TU-02: el alumno sin credencial vigente ve en el tutorial el QR fijo de ejemplo', function () {
    credentialTutorialPage(credentialRealStudentUser(StudentStatus::BajaTemporal))
        ->assertDontSeeLivewire('students::components.credential-qr')
        ->assertSee('De ejemplo: el tuyo se renueva cada 30 s');
});

it('TU-08: sin ?tutorial «Mis datos» es la de siempre y «¿Cómo funciona?» va solo en Credencial', function () {
    $user = credentialStudentUser();

    Livewire::withQueryParams(['tab' => 'credencial'])->actingAs($user)->test('students::pages.my-record')
        ->assertSet('tutorial', '')
        ->assertDontSeeHtml('data-tutorial-page')
        ->assertDontSee('Ana Ejemplo')
        ->assertSeeHtml('data-testid="tutorial-chip"')
        ->assertSeeHtml('href="'.e(route('students.my-record', ['tutorial' => 'credencial'])).'"');

});

it('TU-08: en las otras pestañas de «Mis datos» no va «¿Cómo funciona?»', function () {
    Livewire::withQueryParams(['tab' => 'datos'])->actingAs(credentialStudentUser())->test('students::pages.my-record')
        ->assertSet('tab', 'datos')
        ->assertDontSeeHtml('data-testid="tutorial-chip"');
});

it('TU-03: un docente no ve «Mis datos» ni su tutorial; un alumno no abre el de la elección', function () {
    $this->actingAs(User::factory()->withRole(Role::Docente)->create())
        ->get(route('students.my-record', ['tutorial' => 'credencial']))
        ->assertForbidden();

    $this->actingAs(credentialStudentUser())
        ->get(route('staffing.offer', ['tutorial' => 'eleccion']))
        ->assertForbidden();
});

it('TU-04: cada escena pone la etapa de la solicitud, la vigencia y el drawer', function () {
    credentialTutorialPage(credentialStudentUser())
        ->call('tutorialScene', ['stage' => 'citada', 'back' => true])
        ->assertSee('Citada')
        ->assertSee('Comunicación y Difusión, edificio de ejemplo')
        ->assertDispatched('tutorial-card', back: true)
        ->call('tutorialScene', ['stage' => 'sin', 'current' => false])
        ->assertSee('Credencial no vigente')
        ->assertDontSeeHtml('data-testid="credential-request-open"')
        ->call('tutorialScene', ['stage' => 'sin', 'request' => true, 'fill' => true])
        ->assertSet('showRequest', true)
        ->assertSet('wantsReposition', true)
        ->assertSet('repositionReason', 'lost_not_santander')
        ->call('tutorialScene', ['stage' => 'solicitada', 'request' => true])
        ->assertSee('Ya tienes una abierta.');
});

it('TU-02: en el ejemplo, pedir y cancelar no escriben nada ni avisan a nadie', function () {
    Notification::fake();
    Queue::fake();
    $user = credentialStudentUser();
    $before = credentialRowCounts();

    credentialTutorialPage($user)
        ->set('wantsReposition', true)
        ->call('requestCredential')
        ->assertHasErrors('request')
        ->set('repositionReason', 'first_time')
        ->set('siisaePhotoVisible', 'si')
        ->set('siisaeDataCorrect', 'si')
        ->call('requestCredential')
        ->assertHasNoErrors()
        ->assertSet('tutorialSim.stage', 'solicitada')
        ->assertSee('Solicitada')
        ->call('cancelRequest', 'ejemplo-abierta')
        ->assertHasNoErrors()
        ->assertSet('tutorialSim.stage', 'sin')
        ->assertSet('tutorialSim.cancelled', true)
        ->assertSee('Cancelada')
        ->call('tutorialScene', ['stage' => 'citada'])
        ->call('cancelRequest', 'ejemplo-abierta')
        ->assertHasErrors('request');

    expect(credentialRowCounts())->toBe($before);
    Notification::assertNothingSent();
    Queue::assertNothingPushed();
});

it('TU-10: el escenario de la credencial es válido y ficticio', function () {
    $scenario = CredentialTutorial::scenario();

    expect(CredentialTutorial::errors($scenario))->toBe([])
        ->and($scenario['student']['name'])->toBe('Ana Ejemplo');
});
