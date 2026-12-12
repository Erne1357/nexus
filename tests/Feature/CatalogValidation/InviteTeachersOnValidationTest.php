<?php

use App\Modules\Academic\Models\Department;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Jobs\InviteReviewTeachersJob;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Queries\TeacherInvitationReleaseQuery;
use App\Modules\Core\Actions\SendAccessInvitation;
use App\Modules\Core\Actions\UpdateSetting;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\AccessInvitation;
use App\Modules\Core\Settings\SettingRegistry;
use App\Modules\Faculty\Actions\AddAdscription;
use App\Modules\Faculty\Actions\InviteTeacherAccess;
use App\Modules\Faculty\Actions\SetTeacherActive;
use App\Modules\Faculty\Actions\SyncTeacherAccess;
use App\Modules\Faculty\Actions\UpdateTeacher;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Models\TeacherDepartment;
use App\Modules\Faculty\Models\TeacherPosition;
use App\Modules\Faculty\Queries\InvitationRelease;
use App\Modules\Faculty\Queries\TeacherAccessQuery;
use App\Modules\Faculty\Rules\HeadLoadsByPosition;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| AC-09: cuando el jefe valida la revisión de docentes de su departamento, cada docente activo asignado a él que no
| tiene acceso ni una invitación vigente recibe la suya en su correo institucional (decisión 3, confirmada el 11 de
| noviembre de 2026). Supuestos por confirmar: validar no se bloquea por los que no tienen correo institucional (el
| aviso dice cuántos); un docente en dos departamentos se invita con la primera validación; y si el jefe captura el
| correo después de validar, la invitación sale en ese momento.
*/

beforeEach(function () {
    invitationsOnValidation();
    Notification::fake();
    $this->term = Term::factory()->current()->create();
    Campus::factory()->create(['code' => 'C2']);
    $this->sc = Department::factory()->create(['code' => 'SC']);
    $this->cb = Department::factory()->create(['code' => 'CB']);
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sc->id])->create();
    $this->review = CatalogReview::factory()->create(['term_id' => $this->term->id, 'department_id' => $this->sc->id, 'catalog' => Catalog::Teachers]);
});

/**
 * Un docente activo de `$department` con usuario sin contraseña y, si se da, correo institucional.
 *
 * @param  array<string, mixed>  $user
 */
function teacherWithoutAccess(Department $department, string $rfc, ?string $email, array $user = []): Teacher
{
    $account = User::factory()->create(['username' => $rfc, 'email' => null, 'password' => null, 'must_change_password' => true, ...$user]);

    return Teacher::factory()->adscribedTo($department)->create(['rfc' => $rfc, 'institutional_email' => $email, 'user_id' => $account->id]);
}

/**
 * Los correos a los que se mandó una invitación, en orden.
 *
 * @return list<string>
 */
function invitedEmails(): array
{
    $emails = [];

    Notification::assertSentOnDemand(AccessInvitation::class, function (AccessInvitation $invitation, array $channels, AnonymousNotifiable $notifiable) use (&$emails): bool {
        $emails[] = $notifiable->routes['mail'];

        return true;
    });

    sort($emails);

    return $emails;
}

it('AC-09: validar la revisión de docentes invita a los activos del departamento sin acceso ni invitación vigente, con correo institucional y sin otro puesto (AC-07)', function () {
    teacherWithoutAccess($this->sc, 'AAAA800101AA1', 'ana@cdjuarez.tecnm.mx');
    teacherWithoutAccess($this->sc, 'BBBB800101BB1', null);
    teacherWithoutAccess($this->sc, 'CCCC800101CC1', 'cora@cdjuarez.tecnm.mx', ['password' => 'otra-clave-123']);
    teacherWithoutAccess($this->sc, 'DDDD800101DD1', 'dani@cdjuarez.tecnm.mx')->update(['is_active' => false]);
    teacherWithoutAccess($this->cb, 'EEEE800101EE1', 'eli@cdjuarez.tecnm.mx');
    teacherWithoutAccess($this->sc, 'FFFF800101FF1', 'fer@cdjuarez.tecnm.mx', ['access_invited_at' => now()->subDays(2)]);
    teacherWithoutAccess($this->sc, 'GGGG800101GG1', 'gil@cdjuarez.tecnm.mx', ['access_invited_at' => now()->subDays(8)]);
    $head = teacherWithoutAccess($this->sc, 'HHHH800101HH1', 'hugo@cdjuarez.tecnm.mx');
    RoleAssignment::factory()->for($head->user)->create(['role' => Role::JefeDepartamento, 'org_unit_id' => Department::factory()->create()->id, 'valid_from' => today()->addMonth()->toDateString()]);

    validateAllReviewed($this->review, $this->jefe);

    $log = Activity::where('event', 'teachers-invited')->sole();

    expect(invitedEmails())->toBe(['ana@cdjuarez.tecnm.mx', 'gil@cdjuarez.tecnm.mx'])
        ->and($log->subject->is($this->review))->toBeTrue()
        ->and($log->causer_id)->toBe($this->jefe->id)
        ->and($log->properties['invited'])->toBe(2)
        ->and($log->properties['failed'])->toBe([])
        ->and($log->description)->toBe("Invitó a 2 docentes a activar su acceso al validar «{$this->review->title}»");
});

it('AC-09 y SEL-27: validar no invita al docente que carga el jefe; desde su ficha se le puede invitar a mano', function () {
    app(UpdateSetting::class)->handle(app(SettingRegistry::class)->get(HeadLoadsByPosition::SETTING), true);
    teacherWithoutAccess($this->sc, 'AAAA800101AA1', 'ana@cdjuarez.tecnm.mx');
    $marked = teacherWithoutAccess($this->sc, 'BBBB800101BB1', 'beto@cdjuarez.tecnm.mx');
    $marked->update(['loaded_by_head' => true]);
    $byPosition = teacherWithoutAccess($this->sc, 'CCCC800101CC1', 'cora@cdjuarez.tecnm.mx');
    TeacherPosition::factory()->for($byPosition)->honorarios()->create();

    validateAllReviewed($this->review, $this->jefe);

    expect(invitedEmails())->toBe(['ana@cdjuarez.tecnm.mx'])
        ->and(app(TeacherAccessQuery::class)->invitationBlocker($marked->fresh()))->toBeNull()
        ->and(app(TeacherAccessQuery::class)->invitationBlocker($byPosition->fresh()))->toBeNull();
});

it('AC-09 y SEL-27: con «Los de honorarios los carga el jefe» apagado, al de honorarios con «Según su plaza» se le invita como a cualquiera', function () {
    $byPosition = teacherWithoutAccess($this->sc, 'CCCC800101CC1', 'cora@cdjuarez.tecnm.mx');
    TeacherPosition::factory()->for($byPosition)->honorarios()->create();

    validateAllReviewed($this->review, $this->jefe);

    expect(HeadLoadsByPosition::enabled())->toBeFalse()
        ->and($byPosition->fresh()->loaded_by_head)->toBeNull()
        ->and(invitedEmails())->toBe(['cora@cdjuarez.tecnm.mx']);
});

it('AC-09: validar otro catálogo no invita a nadie', function () {
    teacherWithoutAccess($this->sc, 'AAAA800101AA1', 'ana@cdjuarez.tecnm.mx');
    $subjects = CatalogReview::factory()->general(Catalog::Subjects)->create(['term_id' => $this->term->id]);

    validateAllReviewed($subjects, $this->jefe);

    Notification::assertNothingSent();
});

it('AC-09: un docente en dos departamentos se invita con la primera validación', function () {
    $teacher = teacherWithoutAccess($this->sc, 'AAAA800101AA1', 'ana@cdjuarez.tecnm.mx');
    TeacherDepartment::factory()->for($teacher)->for($this->cb)->create(['is_primary' => false]);
    $jefeCb = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cb->id])->create();
    $other = CatalogReview::factory()->create(['term_id' => $this->term->id, 'department_id' => $this->cb->id, 'catalog' => Catalog::Teachers]);

    validateAllReviewed($this->review, $this->jefe);
    validateAllReviewed($other, $jefeCb);

    Notification::assertSentOnDemandTimes(AccessInvitation::class, 1);
});

it('AC-09: si una invitación falla, sigue con los demás y la falla queda en la bitácora', function () {
    User::factory()->create(['email' => 'ana@cdjuarez.tecnm.mx']);
    teacherWithoutAccess($this->sc, 'AAAA800101AA1', 'ana@cdjuarez.tecnm.mx');
    teacherWithoutAccess($this->sc, 'BBBB800101BB1', 'beto@cdjuarez.tecnm.mx');

    validateAllReviewed($this->review, $this->jefe);

    $log = Activity::where('event', 'teachers-invited')->sole();

    expect(invitedEmails())->toBe(['beto@cdjuarez.tecnm.mx'])
        ->and($log->properties['failed'])->toBe(['AAAA800101AA1' => 'Otro usuario ya tiene el correo ana@cdjuarez.tecnm.mx.'])
        ->and($log->description)->toBe("Invitó a 1 docente a activar su acceso al validar «{$this->review->title}»; 1 no se pudo invitar");
});

it('AC-09: capturar el correo institucional después de validar manda la invitación en ese momento; antes, no', function () {
    $teacher = teacherWithoutAccess($this->sc, 'AAAA800101AA1', null);
    $this->actingAs($this->jefe);

    app(UpdateTeacher::class)->handle($teacher, ['institutional_email' => 'ana@cdjuarez.tecnm.mx']);

    Notification::assertNothingSent();

    app(UpdateTeacher::class)->handle($teacher, ['institutional_email' => '']);
    validateAllReviewed($this->review, $this->jefe);
    app(UpdateTeacher::class)->handle($teacher, ['institutional_email' => 'ana@cdjuarez.tecnm.mx']);

    expect(invitedEmails())->toBe(['ana@cdjuarez.tecnm.mx']);
});

it('AC-09: capturarlo en «Editar docente» de la lista de Docentes después de validar también la manda, a nombre del jefe', function () {
    $teacher = teacherWithoutAccess($this->sc, 'AAAA800101AA1', null);
    validateAllReviewed($this->review, $this->jefe);

    Livewire::actingAs($this->jefe)->test('faculty::pages.teachers')
        ->call('edit', $teacher->id)
        ->set('institutional_email', 'ana@cdjuarez.tecnm.mx')
        ->call('save')
        ->assertHasNoErrors();

    expect(invitedEmails())->toBe(['ana@cdjuarez.tecnm.mx'])
        ->and(Activity::query()->where('event', 'access-invited')->where('subject_id', $teacher->user_id)->sole()->causer_id)->toBe($this->jefe->id);
});

it('AC-09: TeacherInvitationReleaseQuery libera la invitación con la primera revisión de docentes validada de un departamento del docente, en un periodo que no ha terminado', function () {
    $teacher = teacherWithoutAccess($this->sc, 'AAAA800101AA1', 'ana@cdjuarez.tecnm.mx');
    $releases = app(InvitationRelease::class);

    expect($releases)->toBeInstanceOf(TeacherInvitationReleaseQuery::class)
        ->and($releases->isReleased($teacher))->toBeFalse();

    CatalogReview::factory()->validated()->create(['term_id' => Term::factory()->create(['ends_on' => today()->subDay()->toDateString(), 'starts_on' => today()->subMonths(5)->toDateString()])->id, 'department_id' => $this->sc->id, 'catalog' => Catalog::Teachers]);
    CatalogReview::factory()->validated()->create(['term_id' => $this->term->id, 'department_id' => $this->sc->id, 'catalog' => Catalog::Rooms]);

    expect($releases->isReleased($teacher))->toBeFalse();

    validateAllReviewed($this->review, $this->jefe);

    expect($releases->isReleased($teacher))->toBeTrue()
        ->and($releases->releasingReview($teacher)->id)->toBe($this->review->id);
});

it('AC-09: el docente que queda en condiciones después de validar se invita a nombre de quien hizo el cambio', function (Closure $after) {
    $teacher = teacherWithoutAccess($this->cb, 'AAAA800101AA1', 'ana@cdjuarez.tecnm.mx');
    validateAllReviewed($this->review, $this->jefe);
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $after($teacher, $this);

    $log = Activity::where('event', 'access-invited')->sole();

    expect(invitedEmails())->toBe(['ana@cdjuarez.tecnm.mx'])
        ->and($log->causer_id)->toBe($admin->id);
})->with([
    'asignado al departamento' => [fn (Teacher $teacher, $test) => app(AddAdscription::class)->handle($teacher, $test->sc)],
    'reactivado' => [function (Teacher $teacher) {
        app(SetTeacherActive::class)->handle($teacher, false);
        TeacherDepartment::factory()->for($teacher)->for(test()->sc)->create(['is_primary' => false]);
        app(SetTeacherActive::class)->handle($teacher->fresh(), true);
    }],
]);

it('AC-09: al docente que recibe su usuario después de validar lo invita, a nombre de quien validó', function () {
    $teacher = Teacher::factory()->adscribedTo($this->sc)->create(['rfc' => 'AAAA800101AA1', 'institutional_email' => 'ana@cdjuarez.tecnm.mx']);
    validateAllReviewed($this->review, $this->jefe);

    Notification::assertNothingSent();

    app(SyncTeacherAccess::class)->handle($teacher);

    expect(invitedEmails())->toBe(['ana@cdjuarez.tecnm.mx'])
        ->and(Activity::where('event', 'access-invited')->sole()->causer_id)->toBe($this->jefe->id);
});

it('AC-07: la invitación va al correo que tiene el docente en la base, aunque el modelo que llega sea viejo', function () {
    mailDispatchOn('core.access_invitation');
    $teacher = teacherWithoutAccess($this->sc, 'AAAA800101AA1', 'ana@cdjuarez.tecnm.mx');
    $stale = Teacher::query()->find($teacher->id);
    $teacher->update(['institutional_email' => 'ana.nueva@cdjuarez.tecnm.mx']);

    app(InviteTeacherAccess::class)->handle($stale);

    expect(invitedEmails())->toBe(['ana.nueva@cdjuarez.tecnm.mx']);
});

it('AC-09: un periodo ya terminado no cuenta para invitar después', function () {
    $this->term->update(['starts_on' => today()->subYear()->toDateString(), 'ends_on' => today()->subDay()->toDateString()]);
    $teacher = teacherWithoutAccess($this->sc, 'AAAA800101AA1', null);
    $this->review->forceFill(['status' => ReviewStatus::Validated, 'validated_by' => $this->jefe->id, 'validated_at' => now()->subMonth()])->save();
    $this->actingAs($this->jefe);

    app(UpdateTeacher::class)->handle($teacher, ['institutional_email' => 'ana@cdjuarez.tecnm.mx']);

    Notification::assertNothingSent();
});

it('AC-09: cambiar el correo de un docente ya invitado no le manda dos invitaciones', function () {
    $teacher = teacherWithoutAccess($this->sc, 'AAAA800101AA1', 'ana@cdjuarez.tecnm.mx');
    validateAllReviewed($this->review, $this->jefe);
    $this->actingAs($this->jefe);

    app(UpdateTeacher::class)->handle($teacher, ['institutional_email' => 'ana.p@cdjuarez.tecnm.mx']);

    expect(invitedEmails())->toBe(['ana.p@cdjuarez.tecnm.mx', 'ana@cdjuarez.tecnm.mx']);
});

it('AC-09: antes de validar, el aviso dice cuántos docentes activos sin acceso no tienen correo institucional y cuántos le tocan al administrador', function () {
    teacherWithoutAccess($this->sc, 'AAAA800101AA1', 'ana@cdjuarez.tecnm.mx');
    teacherWithoutAccess($this->sc, 'BBBB800101BB1', null);
    teacherWithoutAccess($this->sc, 'CCCC800101CC1', null);
    teacherWithoutAccess($this->sc, 'DDDD800101DD1', null, ['password' => 'otra-clave-123']);
    teacherWithoutAccess($this->sc, 'EEEE800101EE1', null)->update(['is_active' => false]);
    teacherWithoutAccess($this->sc, 'FFFF800101FF1', 'fer@cdjuarez.tecnm.mx', ['is_active' => false]);
    Teacher::factory()->adscribedTo($this->sc)->create(['rfc' => 'GGGG800101GG1', 'institutional_email' => 'gil@cdjuarez.tecnm.mx']);
    $head = teacherWithoutAccess($this->sc, 'HHHH800101HH1', 'hugo@cdjuarez.tecnm.mx');
    RoleAssignment::factory()->for($head->user)->create(['role' => Role::JefeDepartamento, 'org_unit_id' => Department::factory()->create()->id, 'valid_from' => today()->toDateString()]);
    markAllReviewed($this->review, $this->jefe);

    Livewire::withQueryParams(['department' => $this->sc->id])
        ->actingAs($this->jefe)
        ->test('catalog-validation::pages.review')
        ->call('confirm', 'validate', 'teachers')
        ->assertSeeText('2 docentes activos sin correo institucional no recibirán su acceso.')
        ->assertSeeText('3 docentes activos no recibirán su invitación porque no tienen un usuario activo o tienen otro puesto: les da acceso el administrador.');
});

it('AC-09: con todos los correos capturados, el aviso no sale', function () {
    teacherWithoutAccess($this->sc, 'AAAA800101AA1', 'ana@cdjuarez.tecnm.mx');
    markAllReviewed($this->review, $this->jefe);

    Livewire::withQueryParams(['department' => $this->sc->id])
        ->actingAs($this->jefe)
        ->test('catalog-validation::pages.review')
        ->call('confirm', 'validate', 'teachers')
        ->assertSet('showConfirm', true)
        ->assertDontSeeText('sin correo institucional')
        ->assertDontSeeText('les da acceso el administrador');
});

it('AC-09: una invitación ya enviada al validar no se repite al reenviar el mismo correo', function () {
    mailDispatchOn('core.access_invitation');
    $teacher = teacherWithoutAccess($this->sc, 'AAAA800101AA1', 'ana@cdjuarez.tecnm.mx');
    app(SendAccessInvitation::class)->handle($teacher->user, 'ana@cdjuarez.tecnm.mx');

    validateAllReviewed($this->review, $this->jefe);

    Notification::assertSentOnDemandTimes(AccessInvitation::class, 1);
    expect(Activity::where('event', 'teachers-invited')->exists())->toBeFalse();
});

it('AC-09 y CE-03: con su envío `catalog_validation.teacher_invitation` apagado, validar encola el trabajo, que no invita ni marca a nadie', function () {
    invitationsOnValidation(false);
    Queue::fake();
    $teacher = teacherWithoutAccess($this->sc, 'AAAA800101AA1', 'ana@cdjuarez.tecnm.mx');
    markAllReviewed($this->review, $this->jefe);

    Livewire::withQueryParams(['department' => $this->sc->id])->actingAs($this->jefe)->test('catalog-validation::pages.review')
        ->call('confirm', 'validate', 'teachers')
        ->assertDontSeeText('no recibirá su acceso')
        ->call('confirmed');

    Queue::assertPushed(InviteReviewTeachersJob::class, 1);
    Queue::pushed(InviteReviewTeachersJob::class)->each(fn (InviteReviewTeachersJob $job) => app()->call([$job, 'handle']));

    Notification::assertNothingSent();
    expect($this->review->fresh()->status)->toBe(ReviewStatus::Validated)
        ->and($teacher->fresh()->user->access_invited_at)->toBeNull()
        ->and(Activity::where('event', 'teachers-invited')->exists())->toBeFalse();
});

it('AC-09 (tarea 1.96): apagado, capturar el correo, adscribir o crear el usuario después de validar tampoco invita', function () {
    invitationsOnValidation(false);
    $teacher = teacherWithoutAccess($this->sc, 'AAAA800101AA1', null);
    validateAllReviewed($this->review, $this->jefe);
    Queue::fake();

    app(UpdateTeacher::class)->handle($teacher, ['institutional_email' => 'ana@cdjuarez.tecnm.mx']);

    // El listener ya no busca la revisión ni encola el trabajo cuando el envío está apagado.
    Queue::assertNotPushed(InviteReviewTeachersJob::class);
    Notification::assertNothingSent();
    expect($teacher->fresh()->user->access_invited_at)->toBeNull();
});

it('AC-09: encendido, capturar el correo después de validar sí encola el trabajo de ese docente', function () {
    $teacher = teacherWithoutAccess($this->sc, 'AAAA800101AA1', null);
    validateAllReviewed($this->review, $this->jefe);
    Queue::fake();

    app(UpdateTeacher::class)->handle($teacher, ['institutional_email' => 'ana@cdjuarez.tecnm.mx']);

    Queue::assertPushed(InviteReviewTeachersJob::class, 1);
});

it('AC-09 (tarea 1.96): apagado, el recuadro del correo y el aviso de guardar no prometen la invitación', function () {
    invitationsOnValidation(false);
    teacherWithoutAccess($this->sc, 'AAAA800101AA1', null);
    markAllReviewed($this->review, $this->jefe);

    Livewire::withQueryParams(['department' => $this->sc->id, 'catalogo' => 'teachers'])->actingAs($this->jefe)->test('catalog-validation::pages.review')
        ->assertSee('el acceso lo da el admin')
        ->assertDontSee('Le llega su invitación a Nexus');
});
