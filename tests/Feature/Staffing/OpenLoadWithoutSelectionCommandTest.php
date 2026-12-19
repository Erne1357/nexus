<?php

use App\Modules\Academic\Models\Career;
use App\Modules\Academic\Models\Department;
use App\Modules\Academic\Models\Subject;
use App\Modules\AcademicLoad\Enums\LoadStatus;
use App\Modules\AcademicLoad\Models\AcademicLoad;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Scheduling\Models\Group;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\PendingCommand;
use Spatie\Activitylog\Models\Activity;

/*
| SEL-20 (tarea 1.92): `academic-load:open-without-selection` abre la carga de un departamento a Asignación sin publicar
| una selección, con la transición de SEL-11.
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create(['code' => '20271']);
    $this->department = Department::factory()->create(['code' => '110600']);
    $this->admin = User::factory()->admin()->create(['username' => 'admin-cf']);
    $this->load = AcademicLoad::factory()->inStatus(LoadStatus::Draft)->create([
        'term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $this->department->id,
    ]);
    $subject = Subject::factory()->create(['department_id' => $this->department->id]);
    Group::factory()->count(2)->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $this->department->id, 'subject_id' => $subject->id]);
    Group::factory()->cancelled()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $this->department->id, 'subject_id' => $subject->id]);
});

function openWithoutSelection(array $options = []): PendingCommand
{
    return test()->artisan('academic-load:open-without-selection', ['term' => '20271', '--department' => '110600', '--modality' => 'PRES', '--user' => 'admin-cf', ...$options]);
}

it('SEL-20 y GD-01: los grupos de la carga son los que imparte el departamento, no los de sus materias', function () {
    $teaching = Department::factory()->create();
    Group::query()->where('department_id', $this->department->id)->where('status', '<>', 'cancelled')->limit(1)->update(['teaching_department_id' => $teaching->id]);

    openWithoutSelection(['--dry-run' => true])
        ->expectsOutputToContain('110600 '.$this->department->name.': Borrador -> Asignación, 1 grupos no cancelados')
        ->assertSuccessful();
});

it('SEL-20: con --dry-run dice el cambio y los grupos no cancelados, y no escribe', function () {
    openWithoutSelection(['--dry-run' => true])
        ->expectsOutputToContain('Simulacro, no se escribió nada.')
        ->expectsOutputToContain('110600 '.$this->department->name.': Borrador -> Asignación, 2 grupos no cancelados')
        ->assertSuccessful();

    expect($this->load->fresh()->status)->toBe(LoadStatus::Draft)
        ->and($this->load->transitions()->count())->toBe(0);
});

it('SEL-20: abre de borrador a asignación con su motivo, su historial y su bitácora, sin avisar a nadie', function () {
    Notification::fake();

    openWithoutSelection()->expectsOutputToContain('Se abrieron 1 cargas a Asignación')->assertSuccessful();

    expect($this->load->fresh()->status)->toBe(LoadStatus::Staffing);
    $row = $this->load->transitions()->firstOrFail();
    expect($row->from_status)->toBe(LoadStatus::Draft)
        ->and($row->to_status)->toBe(LoadStatus::Staffing)
        ->and($row->comment)->toBe('Carga definitiva, sin orden de selección')
        ->and($row->user_id)->toBe($this->admin->id);
    expect(Activity::query()->where('event', 'transitioned')->where('subject_id', $this->load->id)->count())->toBe(1);
    Notification::assertNothingSent();
});

it('SEL-20: es idempotente: ya en asignación lo dice y no escribe otra transición', function () {
    openWithoutSelection()->assertSuccessful();
    openWithoutSelection()->expectsOutputToContain('Todas ya están en Asignación')->assertSuccessful();

    expect($this->load->transitions()->count())->toBe(1);
});

it('SEL-20: rechaza una carga cerrada, aprobada, publicada o en re-análisis', function (LoadStatus $from) {
    $this->load->update(['status' => $from]);

    openWithoutSelection()->assertFailed();

    expect($this->load->fresh()->status)->toBe($from);
})->with([LoadStatus::Closed, LoadStatus::Approved, LoadStatus::Published, LoadStatus::Reanalysis]);

it('SEL-20: falla con mensaje si no existe la carga, el periodo, el departamento o el usuario', function () {
    openWithoutSelection(['--department' => 'NOEXISTE'])->expectsOutputToContain('No existe el departamento NOEXISTE.')->assertFailed();
    openWithoutSelection(['--user' => 'nadie'])->expectsOutputToContain('Indica con --user')->assertFailed();
    $this->artisan('academic-load:open-without-selection', ['term' => '29991', '--department' => '110600', '--user' => 'admin-cf'])->expectsOutputToContain('No existe el periodo 29991.')->assertFailed();

    $this->load->forceDelete();
    openWithoutSelection()->expectsOutputToContain('No existe la carga')->assertFailed();
});

/**
 * Una carga de otro departamento con (o sin) grupos de una carrera del departamento 110600.
 */
function otherDepartmentLoad(bool $withCareerGroup, LoadStatus $status = LoadStatus::Draft): AcademicLoad
{
    $other = Department::factory()->create();
    $load = AcademicLoad::factory()->inStatus($status)->create([
        'term_id' => test()->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $other->id,
    ]);
    $career = $withCareerGroup ? Career::factory()->create(['department_id' => test()->department->id]) : Career::factory()->create();
    Group::factory()->create(['term_id' => test()->term->id, 'modality_id' => modalityOf('PRES')->id, 'department_id' => $other->id, 'subject_id' => Subject::factory()->create(['department_id' => $other->id])->id, 'owner_career_id' => $career->id]);

    return $load;
}

it('SEL-20: abre también la carga de otro departamento con grupos de sus carreras y no la de uno sin ellos', function () {
    $fed = otherDepartmentLoad(true);
    $unrelated = otherDepartmentLoad(false);

    openWithoutSelection(['--dry-run' => true])->expectsOutputToContain('Borrador -> Asignación, 1 grupos no cancelados')->assertSuccessful();
    expect($fed->fresh()->status)->toBe(LoadStatus::Draft);

    openWithoutSelection()->expectsOutputToContain('Se abrieron 2 cargas')->assertSuccessful();

    expect($this->load->fresh()->status)->toBe(LoadStatus::Staffing)
        ->and($fed->fresh()->status)->toBe(LoadStatus::Staffing)
        ->and($unrelated->fresh()->status)->toBe(LoadStatus::Draft);
});

it('SEL-20: si una de las cargas incluidas no puede abrirse no abre ninguna y dice cuál', function () {
    $fed = otherDepartmentLoad(true, LoadStatus::Published);

    openWithoutSelection()->expectsOutputToContain($fed->department->name)->assertFailed();

    expect($this->load->fresh()->status)->toBe(LoadStatus::Draft)
        ->and($this->load->transitions()->count())->toBe(0);
});
