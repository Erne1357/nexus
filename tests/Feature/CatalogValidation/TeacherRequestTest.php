<?php

use App\Modules\Academic\Models\Department;
use App\Modules\CatalogValidation\Actions\CreateTermReviews;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\ReviewFlag;
use App\Modules\CatalogValidation\Enums\TeacherRequest;
use App\Modules\CatalogValidation\Enums\TeacherRequestReason;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\CatalogValidation\Models\CatalogReviewFlag;
use App\Modules\CatalogValidation\Models\CatalogReviewMark;
use App\Modules\CatalogValidation\Notifications\TeacherChangeNotice;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\TermOpening;
use App\Modules\Core\Models\User;
use App\Modules\Core\Rules\MailDispatches;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
| Solicitudes del jefe a Recursos Humanos (CV26, tarea 1.241): la baja de un docente y la plaza que falta. Son
| observaciones de la revisión; la bandeja de Recursos Humanos es por ahora el administrador (decisión del 30 de
| diciembre de 2026).
*/

beforeEach(function () {
    $this->term = Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    Campus::factory()->create(['code' => 'C2']);
    $this->sis = Department::factory()->create(['code' => 'SIS', 'name' => 'Sistemas y Computación']);
    $this->ele = Department::factory()->create(['code' => 'ELE', 'name' => 'Eléctrica-Electrónica']);
    TermOpening::factory()->create(['term_id' => $this->term->id, 'modality_id' => modalityOf('PRES')->id]);
    app(CreateTermReviews::class)->handle($this->term, Catalog::cases());
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sis->id])->create(['name' => 'Julia Jefa']);
    $this->admin = User::factory()->admin()->create(['email' => 'admin@cdjuarez.tecnm.mx']);
    $this->review = CatalogReview::query()->where('term_id', $this->term->id)->where('department_id', $this->sis->id)->where('catalog', Catalog::Teachers)->sole();
    $this->teacher = Teacher::factory()->adscribedTo($this->sis)->create(['rfc' => 'AAAA800101AA1', 'name' => 'Ana Beltrán']);
    Notification::fake();
});

function requestPage(?User $user = null, array $query = [])
{
    return Livewire::withQueryParams(['catalogo' => 'teachers', ...$query])->actingAs($user ?? test()->jefe)->test('catalog-validation::pages.review');
}

it('CV26: «Solicitar baja» crea la observación, deja revisado al docente y avisa solo al administrador', function () {
    $page = requestPage()
        ->assertSeeHtml('data-testid="request-discharge-AAAA800101AA1"')
        ->call('askRequest', $this->teacher->id)
        ->set('requestReason', 'retirement')
        ->set('requestComment', 'Desde enero')
        ->call('sendRequests')
        ->assertHasNoErrors()
        ->assertSet('showRequest', false);

    $flag = CatalogReviewFlag::query()->sole();

    expect($flag->request)->toBe(TeacherRequest::Discharge)
        ->and($flag->request_reason)->toBe(TeacherRequestReason::Retirement)
        ->and($flag->label())->toBe('Solicitud de baja')
        ->and($flag->comment)->toBe('Desde enero')
        ->and($flag->flagged_by)->toBe($this->jefe->id)
        ->and(CatalogReviewMark::query()->where('record_id', $this->teacher->id)->exists())->toBeTrue()
        ->and($this->teacher->fresh()->is_active)->toBeTrue()
        ->and(lastToastOf($page)['title'])->toBe('Solicitud enviada. La atenderá el administrador.');

    Notification::assertSentTo($this->admin, TeacherChangeNotice::class, function (TeacherChangeNotice $notice): bool {
        $message = $notice->message($this->admin);

        return $message->title === 'Solicitud de baja'
            && str_contains($message->body, 'Ana Beltrán (Sistemas y Computación): Jubilación. La pidió Julia Jefa.')
            && str_contains($message->body, 'Desde enero')
            && $message->parameters === ['teacher' => $this->teacher->id];
    });
    Notification::assertNotSentTo($this->jefe, TeacherChangeNotice::class);
});

it('CV26: «Solicitar plaza» exige decir cuál y avisa', function () {
    $page = requestPage()->call('edit', $this->teacher->id)->assertSeeHtml('data-testid="request-position"');

    $page->call('requestPosition')->assertHasErrors('positionRequest');

    $page->set('positionRequest', 'Asignatura, 10 h, desde agosto')->call('requestPosition')->assertHasNoErrors();

    expect(CatalogReviewFlag::query()->sole()->request)->toBe(TeacherRequest::MissingPosition)
        ->and(CatalogReviewFlag::query()->sole()->request_reason)->toBeNull();
    Notification::assertSentTo($this->admin, TeacherChangeNotice::class, fn (TeacherChangeNotice $notice): bool => str_contains($notice->message($this->admin)->body, 'Falta una plaza de Ana Beltrán (Sistemas y Computación). La pidió Julia Jefa. Asignatura, 10 h, desde agosto'));
});

it('CV26: el motivo es obligatorio y «Otro» exige comentario', function () {
    requestPage()->call('askRequest', $this->teacher->id)->set('requestReason', '')->call('sendRequests')->assertHasErrors('requestReason');
    requestPage()->call('askRequest', $this->teacher->id)->set('requestReason', 'vacaciones')->call('sendRequests')->assertHasErrors('requestReason');
    requestPage()->call('askRequest', $this->teacher->id)->set('requestReason', 'other')->set('requestComment', '  ')->call('sendRequests')->assertHasErrors('requestComment');

    expect(CatalogReviewFlag::query()->count())->toBe(0);
});

it('CV26: una solicitud abierta del mismo tipo no se repite', function () {
    requestPage()->call('askRequest', $this->teacher->id)->set('requestReason', 'retirement')->call('sendRequests');
    requestPage()->call('askRequest', $this->teacher->id)->set('requestReason', 'resignation')->call('sendRequests')->assertHasErrors('request');
    requestPage()->call('edit', $this->teacher->id)->set('positionRequest', 'Medio tiempo')->call('requestPosition')->assertHasNoErrors();

    expect(CatalogReviewFlag::query()->count())->toBe(2);
});

it('CV26: en bloque usa un motivo para todos y omite, con aviso, inactivos y ya solicitados', function () {
    $second = Teacher::factory()->adscribedTo($this->sis)->create(['rfc' => 'BBBB800101BB2']);
    $inactive = Teacher::factory()->adscribedTo($this->sis)->inactive()->create(['rfc' => 'CCCC800101CC3']);
    requestPage()->call('askRequest', $this->teacher->id)->set('requestReason', 'retirement')->call('sendRequests');

    $page = requestPage()
        ->assertSeeHtml('data-testid="request-selected"')
        ->call('askRequestSelected', [$this->teacher->id, $second->id, $inactive->id])
        ->assertSet('requestReason', 'no_longer_works')
        ->call('sendRequests')
        ->assertHasNoErrors();

    expect(CatalogReviewFlag::query()->count())->toBe(2)
        ->and(CatalogReviewFlag::query()->where('flaggable_id', $second->id)->sole()->request_reason)->toBe(TeacherRequestReason::NoLongerWorks);
    Notification::assertSentToTimes($this->admin, TeacherChangeNotice::class, 2);
    $page->assertDispatched('review-teachers-requested');
});

it('CV26: en bloque manda un solo aviso con todos los docentes, que lleva a Docentes', function () {
    $second = Teacher::factory()->adscribedTo($this->sis)->create(['rfc' => 'BBBB800101BB2', 'name' => 'Beto Bravo']);
    $third = Teacher::factory()->adscribedTo($this->sis)->create(['rfc' => 'DDDD800101DD4', 'name' => 'Dora Díaz']);

    requestPage()
        ->call('askRequestSelected', [$this->teacher->id, $second->id, $third->id])
        ->call('sendRequests')
        ->assertHasNoErrors();

    expect(CatalogReviewFlag::query()->count())->toBe(3);
    Notification::assertSentToTimes($this->admin, TeacherChangeNotice::class, 1);
    Notification::assertSentTo($this->admin, TeacherChangeNotice::class, function (TeacherChangeNotice $notice): bool {
        $message = $notice->message($this->admin);

        return $message->title === 'Solicitudes de baja'
            && str_starts_with($message->body, 'Solicitud de baja de 3 docentes de Sistemas y Computación: Ya no trabaja en el Tec. La pidió Julia Jefa.')
            && str_contains($message->body, 'Beto Bravo') && str_contains($message->body, 'Dora Díaz')
            && $message->route === 'faculty.teachers';
    });
});

it('CV26: alcance — ni otra jefatura, ni quien solo mira, ni con la revisión de otro departamento', function () {
    $other = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->ele->id])->create();

    requestPage($other)->call('askRequest', $this->teacher->id)->assertNotFound();
    requestPage($this->admin, ['department' => $this->sis->id])
        ->assertDontSeeHtml('askRequest')
        ->call('askRequest', $this->teacher->id)->assertForbidden();
    requestPage($this->admin, ['department' => $this->sis->id])->call('sendRequests')->assertForbidden();

    expect(CatalogReviewFlag::query()->count())->toBe(0);
});

it('CV26: el correo sale solo con su envío encendido', function () {
    $notice = new TeacherChangeNotice('Solicitud de baja', 'x', $this->teacher->id);

    expect($notice->mailDispatch())->toBe('catalog_validation.teacher_change_notice')
        ->and($notice->via($this->admin))->toBe(['database', 'mail'])
        ->and(MailDispatches::allowsMail($notice))->toBeFalse()
        ->and($notice->toMail($this->admin)->metadata[MailDispatches::HEADER])->toBe('catalog_validation.teacher_change_notice');

    mailDispatchOn('catalog_validation.teacher_change_notice');

    expect(MailDispatches::allowsMail($notice))->toBeTrue();
});

it('CV26: la observación resuelta y la insignia dicen «Solicitud de baja»', function () {
    requestPage()->call('askRequest', $this->teacher->id)->set('requestReason', 'deceased')->call('sendRequests');

    requestPage(query: ['revision' => 'con-observacion'])->assertSee('Solicitud de baja')->call('edit', $this->teacher->id)->assertSee('Falleció');

    expect(CatalogReviewFlag::query()->sole()->flag)->toBe(ReviewFlag::Inactive);
});

it('CV26: un docente ya revisado también se elige para pedir su baja', function () {
    CatalogReviewMark::query()->create(['catalog_review_id' => $this->review->id, 'record_id' => $this->teacher->id, 'reviewed_by' => $this->jefe->id, 'reviewed_at' => now()]);

    requestPage(query: ['revision' => 'todos'])->assertSeeHtml('data-testid="select-AAAA800101AA1"');
});

describe('CV27: aviso cuando el jefe agrega a un docente', function () {
    it('dice quién, qué y cuándo al administrador', function () {
        $this->travelTo('2026-12-30 18:30:00');
        $other = Teacher::factory()->adscribedTo($this->ele)->create(['name' => 'Beto Ruiz']);

        requestPage()->call('addTeacher', $other->id)->assertHasNoErrors();

        Notification::assertSentTo($this->admin, TeacherChangeNotice::class, function (TeacherChangeNotice $notice) use ($other): bool {
            $message = $notice->message($this->admin);

            return $message->title === 'Docente agregado'
                && $message->body === 'Julia Jefa agregó a Beto Ruiz a Sistemas y Computación el '.now()->timezone(config('app.timezone'))->translatedFormat('j M Y, H:i').'.'
                && $message->parameters === ['teacher' => $other->id];
        });
    });

    it('al reactivarlo dice «reactivó y agregó»', function () {
        $gone = Teacher::factory()->inactive()->create(['name' => 'Beto Ruiz']);

        requestPage()->call('addTeacher', $gone->id)->assertHasNoErrors();

        Notification::assertSentTo($this->admin, TeacherChangeNotice::class, fn (TeacherChangeNotice $notice): bool => str_starts_with($notice->message($this->admin)->body, 'Julia Jefa reactivó y agregó a Beto Ruiz a Sistemas y Computación'));
    });

    it('no avisa si no lo pudo agregar', function () {
        requestPage()->call('addTeacher', $this->teacher->id)->assertHasErrors('candidate');

        Notification::assertNothingSent();
    });
});
