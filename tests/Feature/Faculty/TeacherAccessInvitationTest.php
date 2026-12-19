<?php

use App\Modules\Academic\Models\Department;
use App\Modules\CatalogValidation\Enums\Catalog;
use App\Modules\CatalogValidation\Enums\ReviewStatus;
use App\Modules\CatalogValidation\Models\CatalogReview;
use App\Modules\Core\Actions\SendAccessInvitation;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\AccessInvitation;
use App\Modules\Faculty\Actions\InviteTeacherAccess;
use App\Modules\Faculty\Actions\UpdateTeacher;
use App\Modules\Faculty\Models\Teacher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| El correo institucional del docente (AC-06) y su invitación de acceso desde Faculty (AC-07): lo captura en la ficha
| el jefe de un departamento del docente o el admin, y el de un docente con otro puesto, solo el admin; solo del
| dominio institucional y único sin importar mayúsculas. Cambiarlo invalida la invitación que tenía. «Reenviar
| invitación» es del jefe de su departamento y del admin. A quien tiene otro puesto solo lo invita el admin (CF-07).
*/

beforeEach(function () {
    // D2 (1.161): su botón solo manda ese correo; apagado se deshabilita.
    mailDispatchOn('core.access_invitation', 'faculty.invitation_on_email_change');
    invitationsOnValidation();
    Notification::fake();
    $this->sc = Department::factory()->create(['code' => 'SC']);
    $this->cb = Department::factory()->create(['code' => 'CB']);
    $this->user = User::factory()->withRole(Role::Docente)->create(['username' => 'PEAA800101XX1', 'email' => null, 'password' => null, 'must_change_password' => true]);
    $this->teacher = Teacher::factory()->adscribedTo($this->sc)->create(['rfc' => 'PEAA800101XX1', 'name' => 'Ana Pérez', 'user_id' => $this->user->id]);
    $this->admin = User::factory()->admin()->create();
    $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sc->id])->create();
    $this->jefeCb = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->cb->id])->create();
    $this->subdireccion = User::factory()->withRole(Role::Subdireccion)->create();
    $this->jpd = User::factory()->withRole(Role::JefeProyectoDocente, ['department_id' => $this->sc->id, 'campus_id' => Campus::factory()->create()->id])->create();
});

/**
 * El usuario del docente es además jefe de otro departamento: tiene un puesto distinto de docente, vigente.
 */
function makeTeacherHeadElsewhere(): void
{
    RoleAssignment::factory()->for(test()->user)->create(['role' => Role::JefeDepartamento, 'org_unit_id' => Department::factory()->create()->id, 'valid_from' => today()->subMonth()->toDateString()]);
}

describe('correo institucional', function () {
    it('AC-06: se guarda sin espacios y en minúsculas', function () {
        app(UpdateTeacher::class)->handle($this->teacher, ['institutional_email' => '  Ana.Perez@CDJuarez.TecNM.mx ']);

        expect($this->teacher->fresh()->institutional_email)->toBe('ana.perez@cdjuarez.tecnm.mx');
    });

    it('AC-06: solo acepta el dominio institucional configurado', function (string $email) {
        expect(fn () => app(UpdateTeacher::class)->handle($this->teacher, ['institutional_email' => $email]))
            ->toThrow(ValidationException::class, 'El correo institucional debe terminar en @cdjuarez.tecnm.mx.');
    })->with(['ana@itcj.edu.mx', 'ana@gmail.com', 'ana@cdjuarez.tecnm.mx.evil.test']);

    it('AC-06: lo que no es un correo dice qué va antes de la arroba', function () {
        expect(fn () => app(UpdateTeacher::class)->handle($this->teacher, ['institutional_email' => 'no es correo']))
            ->toThrow(ValidationException::class, 'Antes de @cdjuarez.tecnm.mx solo van letras');
    });

    it('AC-06: el dominio sale de la configuración', function () {
        config(['nexus.institutional_email_domain' => 'otro.tecnm.mx']);

        app(UpdateTeacher::class)->handle($this->teacher, ['institutional_email' => 'ana@otro.tecnm.mx']);

        expect($this->teacher->fresh()->institutional_email)->toBe('ana@otro.tecnm.mx');
    });

    it('AC-06: dos docentes no comparten el correo, sin importar mayúsculas, aunque uno esté borrado', function () {
        $other = Teacher::factory()->create(['institutional_email' => 'ana.perez@cdjuarez.tecnm.mx']);
        $other->delete();

        expect(fn () => app(UpdateTeacher::class)->handle($this->teacher, ['institutional_email' => 'ANA.PEREZ@cdjuarez.tecnm.mx']))
            ->toThrow(ValidationException::class, 'Otro docente ya tiene el correo institucional ana.perez@cdjuarez.tecnm.mx.');

        expect(fn () => DB::table('teachers')->where('id', $this->teacher->id)->update(['institutional_email' => 'Ana.Perez@cdjuarez.tecnm.mx']))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('AC-07: cambiar el correo de un docente invitado le manda la invitación al correo nuevo', function () {
        $this->teacher->update(['institutional_email' => 'ana.perez@cdjuarez.tecnm.mx']);
        app(SendAccessInvitation::class)->handle($this->user, 'ana.perez@cdjuarez.tecnm.mx');
        $first = $this->user->fresh()->access_invited_at;

        app(UpdateTeacher::class)->handle($this->teacher, ['institutional_email' => 'ana.perez2@cdjuarez.tecnm.mx']);

        expect($this->user->fresh())->email->toBe('ana.perez2@cdjuarez.tecnm.mx')
            ->and($this->user->fresh()->access_invited_at->gt($first))->toBeTrue();
        Notification::assertSentOnDemand(AccessInvitation::class, fn (AccessInvitation $invitation, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'ana.perez2@cdjuarez.tecnm.mx');
    });

    it('AC-07: borrar el correo de un docente invitado deja sin efecto su invitación; cambiar solo mayúsculas no la toca', function () {
        $this->teacher->update(['institutional_email' => 'ana.perez@cdjuarez.tecnm.mx']);
        app(SendAccessInvitation::class)->handle($this->user, 'ana.perez@cdjuarez.tecnm.mx');

        app(UpdateTeacher::class)->handle($this->teacher, ['institutional_email' => 'ANA.PEREZ@cdjuarez.tecnm.mx']);

        expect($this->user->fresh()->access_invited_at)->not->toBeNull();

        app(UpdateTeacher::class)->handle($this->teacher, ['institutional_email' => '']);

        expect($this->user->fresh()->access_invited_at)->toBeNull()
            ->and(Activity::where('event', 'access-invitation-cancelled')->where('subject_id', $this->user->id)->exists())->toBeTrue();
        Notification::assertSentOnDemandTimes(AccessInvitation::class, 1);
    });

    it('el jefe lo captura en «Editar datos» y la ficha lo muestra', function () {
        $page = Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])
            ->call('editData')
            ->set('institutional_email', 'ana.perez@cdjuarez.tecnm.mx')
            ->call('saveData')
            ->assertHasNoErrors();

        expect($this->teacher->fresh()->institutional_email)->toBe('ana.perez@cdjuarez.tecnm.mx')
            ->and(lastToastOf($page))->type->toBe('success');

        $this->actingAs($this->jefe)->get(route('faculty.teachers.show', $this->teacher->id))->assertSee('ana.perez@cdjuarez.tecnm.mx');
    });

    it('AC-06: la Subdirección y el jefe de proyecto docente editan los datos, pero no el correo institucional', function (string $who) {
        $dom = domOf(Livewire::actingAs($this->{$who})->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('editData')->html());

        expect($dom->querySelector('input[name="institutional_email"]')?->hasAttribute('disabled'))->toBeTrue();

        Livewire::actingAs($this->{$who})->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])
            ->call('editData')
            ->set('institutional_email', 'otro@cdjuarez.tecnm.mx')
            ->call('saveData')
            ->assertHasErrors(['institutional_email']);

        expect($this->teacher->fresh()->institutional_email)->toBeNull();
    })->with(['subdireccion', 'jpd']);

    it('AC-06: el correo institucional de un docente que es jefe en otro lado solo lo cambia el admin, y a él no se le invita (AC-07)', function () {
        makeTeacherHeadElsewhere();

        Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])
            ->call('editData')
            ->set('institutional_email', 'buzon.ajeno@cdjuarez.tecnm.mx')
            ->call('saveData')
            ->assertHasErrors(['institutional_email']);

        expect($this->teacher->fresh()->institutional_email)->toBeNull();

        Livewire::actingAs($this->admin)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])
            ->call('editData')
            ->set('institutional_email', 'ana.perez@cdjuarez.tecnm.mx')
            ->call('saveData')
            ->assertHasNoErrors();

        expect($this->teacher->fresh()->institutional_email)->toBe('ana.perez@cdjuarez.tecnm.mx');
        expect(fn () => app(InviteTeacherAccess::class)->handle($this->teacher->fresh()))->toThrow(ValidationException::class);
        Notification::assertNothingSent();
    });

    it('AC-07: si el docente invitado pasa a tener otro puesto, cambiarle el correo deja sin efecto la invitación en vez de reenviarla', function () {
        $this->teacher->update(['institutional_email' => 'ana.perez@cdjuarez.tecnm.mx']);
        app(SendAccessInvitation::class)->handle($this->user, 'ana.perez@cdjuarez.tecnm.mx');
        makeTeacherHeadElsewhere();

        app(UpdateTeacher::class)->handle($this->teacher, ['institutional_email' => 'ana.p@cdjuarez.tecnm.mx']);

        expect($this->user->fresh()->access_invited_at)->toBeNull();
        Notification::assertSentOnDemandTimes(AccessInvitation::class, 1);
    });

    it('un correo de otro dominio sale como error en su campo', function () {
        Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])
            ->call('editData')
            ->set('institutional_email', 'ana@itcj.edu.mx')
            ->call('saveData')
            ->assertHasErrors(['institutional_email']);

        expect($this->teacher->fresh()->institutional_email)->toBeNull();
    });
});

describe('invitar', function () {
    it('AC-07: invita al docente activo sin acceso a su correo institucional', function () {
        $this->teacher->update(['institutional_email' => 'ana.perez@cdjuarez.tecnm.mx']);

        app(InviteTeacherAccess::class)->handle($this->teacher, $this->admin);

        Notification::assertSentOnDemand(AccessInvitation::class, fn (AccessInvitation $invitation, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'ana.perez@cdjuarez.tecnm.mx');
        expect($this->user->fresh()->email)->toBe('ana.perez@cdjuarez.tecnm.mx');
    });

    it('AC-07: sin correo institucional, con acceso, inactivo o sin usuario no invita', function (Closure $spoil, string $message) {
        $this->teacher->update(['institutional_email' => 'ana.perez@cdjuarez.tecnm.mx']);
        $spoil($this);

        expect(fn () => app(InviteTeacherAccess::class)->handle($this->teacher->fresh()))->toThrow(ValidationException::class, $message);

        Notification::assertNothingSent();
    })->with([
        'sin correo institucional' => [fn ($test) => $test->teacher->update(['institutional_email' => null]), 'Falta su correo institucional.'],
        'con acceso' => [fn ($test) => $test->user->forceFill(['password' => 'otra-clave-123'])->save(), 'Ya tiene acceso.'],
        'inactivo' => [fn ($test) => $test->teacher->update(['is_active' => false]), 'El docente está inactivo.'],
        'sin usuario' => [fn ($test) => $test->teacher->update(['user_id' => null]), 'El docente no tiene usuario.'],
    ]);
});

describe('reenviar invitación en la ficha', function () {
    beforeEach(function () {
        $this->teacher->update(['institutional_email' => 'ana.perez@cdjuarez.tecnm.mx']);
        app(SendAccessInvitation::class)->handle($this->user, 'ana.perez@cdjuarez.tecnm.mx');
        $this->travel(1)->minutes();
    });

    it('AC-07: el jefe de su departamento y el admin la reenvían a su correo institucional', function (string $who) {
        $before = $this->user->fresh()->access_invited_at;

        $page = Livewire::actingAs($this->{$who})->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resendInvitation');

        expect(lastToastOf($page))->type->toBe('success')->title->toBe('Invitación reenviada')
            ->and($this->user->fresh()->access_invited_at->gt($before))->toBeTrue();
        Notification::assertSentOnDemandTimes(AccessInvitation::class, 2);
    })->with(['jefe', 'admin']);

    it('CF-07: el jefe nunca deja la invitación como del admin: su reenvío la vuelve automática', function () {
        Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resendInvitation');

        expect($this->user->fresh()->access_invited_by)->toBeNull();

        $this->travel(1)->minutes();
        Livewire::actingAs($this->admin)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resendInvitation');

        expect($this->user->fresh()->access_invited_by)->toBe($this->admin->id);

        $this->travel(1)->minutes();
        Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resendInvitation');

        expect($this->user->fresh()->access_invited_by)->toBeNull();
        Notification::assertSentOnDemandTimes(AccessInvitation::class, 4);
    });

    it('CF-07: cambiar el correo institucional con UpdateTeacher no deja viva la invitación del admin', function (Closure $change, bool $resent) {
        $this->travel(1)->minutes();
        app(InviteTeacherAccess::class)->byAdmin($this->teacher->fresh(), $this->admin);
        $this->travel(1)->minutes();

        $change($this);

        $user = $this->user->fresh();

        expect($user->access_invited_by)->toBeNull()
            ->and($user->access_invited_at !== null)->toBe($resent);
    })->with([
        'a otro correo, sin otro puesto: sale una automática' => [fn ($test) => app(UpdateTeacher::class)->handle($test->teacher->fresh(), ['institutional_email' => 'ana.p@cdjuarez.tecnm.mx']), true],
        'a otro correo, con otro puesto: queda sin efecto' => [function ($test) {
            makeTeacherHeadElsewhere();
            app(UpdateTeacher::class)->handle($test->teacher->fresh(), ['institutional_email' => 'ana.p@cdjuarez.tecnm.mx']);
        }, false],
        'borrarlo: queda sin efecto' => [fn ($test) => app(UpdateTeacher::class)->handle($test->teacher->fresh(), ['institutional_email' => '']), false],
    ]);

    it('AC-07: a la Subdirección y al jefe de proyecto docente les sale deshabilitado con su motivo y reciben 403; el jefe de otro departamento, 403', function () {
        foreach (['subdireccion', 'jpd'] as $who) {
            $dom = domOf($this->actingAs($this->{$who})->get(route('faculty.teachers.show', $this->teacher->id))->assertOk());

            expect(textOf($dom->querySelector('[data-testid="resend-invitation"]')))->toBe('Reenviar invitación Solo su jefe de departamento o el administrador la reenvían.');

            Livewire::actingAs($this->{$who})->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resendInvitation')->assertForbidden();
        }

        $page = Livewire::actingAs($this->admin)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id]);
        $this->actingAs($this->jefeCb);
        $page->call('resendInvitation')->assertForbidden();

        Notification::assertSentOnDemandTimes(AccessInvitation::class, 1);
    });

    it('AC-07: sin invitación previa y con su departamento sin validar, «Enviar invitación» sale deshabilitado: sale con la validación del catálogo', function () {
        $this->user->forceFill(['access_invited_at' => null])->save();
        CatalogReview::factory()->create(['term_id' => Term::factory()->current()->create()->id, 'department_id' => $this->sc->id, 'catalog' => Catalog::Teachers]);

        $dom = domOf($this->actingAs($this->jefe)->get(route('faculty.teachers.show', $this->teacher->id))->assertOk());
        $item = $dom->querySelector('[data-testid="resend-invitation"]');

        expect(textOf($item))->toBe('Enviar invitación Sale cuando su departamento valida el catálogo de docentes.')
            ->and($item->getAttribute('aria-disabled'))->toBe('true');

        Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resendInvitation');

        Notification::assertSentOnDemandTimes(AccessInvitation::class, 1);
    });

    it('AC-07: sin invitación previa y con su departamento ya validado, el jefe la manda desde la ficha', function () {
        $this->user->forceFill(['access_invited_at' => null])->save();
        CatalogReview::factory()->validated()->create(['term_id' => Term::factory()->current()->create()->id, 'department_id' => $this->sc->id, 'catalog' => Catalog::Teachers]);

        $dom = domOf($this->actingAs($this->jefe)->get(route('faculty.teachers.show', $this->teacher->id))->assertOk());
        $item = $dom->querySelector('[data-testid="resend-invitation"]');

        expect(textOf($item))->toBe('Enviar invitación')
            ->and($item->getAttribute('x-confirm'))->toBe('Se manda la invitación a ana.perez@cdjuarez.tecnm.mx.');

        $page = Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resendInvitation');

        expect(lastToastOf($page))->type->toBe('success')->title->toBe('Invitación enviada')
            ->and($this->user->fresh()->access_invited_at)->not->toBeNull();
        Notification::assertSentOnDemandTimes(AccessInvitation::class, 2);
    });

    it('AC-07: con su departamento ya validado pero sin correo institucional, el motivo es que falta el correo, no la validación', function () {
        $this->user->forceFill(['access_invited_at' => null])->save();
        $this->teacher->update(['institutional_email' => null]);
        CatalogReview::factory()->validated()->create(['term_id' => Term::factory()->current()->create()->id, 'department_id' => $this->sc->id, 'catalog' => Catalog::Teachers]);

        $dom = domOf($this->actingAs($this->jefe)->get(route('faculty.teachers.show', $this->teacher->id))->assertOk());

        expect(textOf($dom->querySelector('[data-testid="resend-invitation"]')))->toBe('Enviar invitación Falta su correo institucional: captúralo en «Editar datos».');
    });

    it('AC-07: con una invitación vigente, «Reenviar invitación» queda habilitado y avisa que el enlace anterior deja de servir', function () {
        $item = domOf($this->actingAs($this->jefe)->get(route('faculty.teachers.show', $this->teacher->id))->assertOk())->querySelector('[data-testid="resend-invitation"]');

        expect(textOf($item))->toBe('Reenviar invitación')
            ->and($item->getAttribute('x-confirm'))->toBe('Se manda un enlace nuevo a ana.perez@cdjuarez.tecnm.mx; el anterior deja de servir.');
    });

    it('AC-07 y CF-07: a quien tiene otro puesto, al jefe le sale deshabilitado con su motivo y el admin sí la reenvía', function () {
        makeTeacherHeadElsewhere();

        $item = domOf($this->actingAs($this->jefe)->get(route('faculty.teachers.show', $this->teacher->id))->assertOk())->querySelector('[data-testid="resend-invitation"]');

        expect(textOf($item))->toBe('Reenviar invitación Tiene un puesto además de docente: le da acceso el administrador.');

        Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resendInvitation');
        Notification::assertSentOnDemandTimes(AccessInvitation::class, 1);

        $item = domOf($this->actingAs($this->admin)->get(route('faculty.teachers.show', $this->teacher->id))->assertOk())->querySelector('[data-testid="resend-invitation"]');

        expect(textOf($item))->toBe('Reenviar invitación');

        $page = Livewire::actingAs($this->admin)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resendInvitation');

        expect(lastToastOf($page))->title->toBe('Invitación reenviada')
            ->and($this->user->fresh()->access_invited_by)->toBe($this->admin->id);
        Notification::assertSentOnDemandTimes(AccessInvitation::class, 2);
    });
});

it('AC-07: InviteTeacherAccess::resend manda la primera solo si un departamento del docente ya validó su catálogo de docentes', function () {
    $this->teacher->update(['institutional_email' => 'ana.perez@cdjuarez.tecnm.mx']);
    $term = Term::factory()->current()->create();
    $review = CatalogReview::factory()->create(['term_id' => $term->id, 'department_id' => $this->sc->id, 'catalog' => Catalog::Teachers]);

    expect(fn () => app(InviteTeacherAccess::class)->resend($this->teacher, $this->jefe))->toThrow(ValidationException::class, InviteTeacherAccess::NOT_INVITED);

    $review->update(['status' => ReviewStatus::Validated, 'validated_at' => now(), 'validated_by' => $this->jefe->id]);

    expect(app(InviteTeacherAccess::class)->resend($this->teacher, $this->jefe))->toBeTrue();
    Notification::assertSentOnDemandTimes(AccessInvitation::class, 1);
});

describe('sin invitar al validar (tarea 1.96)', function () {
    beforeEach(function () {
        invitationsOnValidation(false);
        $this->teacher->update(['institutional_email' => 'ana.perez@cdjuarez.tecnm.mx']);
        CatalogReview::factory()->validated()->create(['term_id' => Term::factory()->current()->create()->id, 'department_id' => $this->sc->id, 'catalog' => Catalog::Teachers]);
    });

    it('AC-07: al jefe «Enviar invitación» le sale deshabilitado con «Por ahora el acceso lo da el admin.» aunque su departamento ya validó', function () {
        $item = domOf($this->actingAs($this->jefe)->get(route('faculty.teachers.show', $this->teacher->id))->assertOk())->querySelector('[data-testid="resend-invitation"]');

        expect(textOf($item))->toBe('Enviar invitación Por ahora el acceso lo da el admin.');

        Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resendInvitation');

        Notification::assertNothingSent();
        expect($this->user->fresh()->access_invited_at)->toBeNull();
    });

    it('AC-07: al jefe «Reenviar invitación» también le sale deshabilitado, con el mismo motivo, y no manda nada', function () {
        app(SendAccessInvitation::class)->handle($this->user, 'ana.perez@cdjuarez.tecnm.mx');
        Notification::fake();

        $item = domOf($this->actingAs($this->jefe)->get(route('faculty.teachers.show', $this->teacher->id))->assertOk())->querySelector('[data-testid="resend-invitation"]');

        expect(textOf($item))->toBe('Reenviar invitación Por ahora el acceso lo da el admin.');

        Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resendInvitation');

        Notification::assertNothingSent();
    });

    it('CF-07: el admin sí manda y reenvía la invitación desde la ficha', function () {
        $item = domOf($this->actingAs($this->admin)->get(route('faculty.teachers.show', $this->teacher->id))->assertOk())->querySelector('[data-testid="resend-invitation"]');

        expect(textOf($item))->toBe('Enviar invitación');

        $page = Livewire::actingAs($this->admin)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])->call('resendInvitation');

        expect(lastToastOf($page))->type->toBe('success');
        Notification::assertSentOnDemandTimes(AccessInvitation::class, 1);
    });
});
