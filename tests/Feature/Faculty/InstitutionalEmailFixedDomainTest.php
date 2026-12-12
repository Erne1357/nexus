<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\MailConnection;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\AccessInvitation;
use App\Modules\Core\Rules\UserAccountRules;
use App\Modules\Core\Support\EmailAddress;
use App\Modules\Faculty\Actions\UpdateTeacher;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Faculty\Rules\TeacherRules;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| El correo institucional del docente con el dominio fijo y letras como la «ñ» (AC-06, 1.123; confirmado el 8 de
| diciembre de 2026): quien captura escribe solo la parte antes de la arroba y el sistema pone `@<dominio>`; un correo
| completo del dominio se acepta, otro dominio no; la «ñ» y las letras con acento valen y los espacios no. Una sola regla
| (TeacherRules::institutionalEmail) para la ficha, la lista, la revisión del jefe, la plantilla de importación y las
| personas; el correo con «ñ» llega hasta el envío por Microsoft Graph.
*/

beforeEach(function () {
    config(['nexus.institutional_email_domain' => 'cdjuarez.tecnm.mx', 'nexus.institutional_email_domains' => ['cdjuarez.tecnm.mx']]);
});

describe('TeacherRules::institutionalEmail', function () {
    it('AC-06: acepta solo la parte local y le pone el dominio institucional', function () {
        expect(app(TeacherRules::class)->institutionalEmail('ana.perez'))->toBe('ana.perez@cdjuarez.tecnm.mx');
    });

    it('AC-06: acepta el correo completo del dominio', function () {
        expect(app(TeacherRules::class)->institutionalEmail('ana.perez@cdjuarez.tecnm.mx'))->toBe('ana.perez@cdjuarez.tecnm.mx');
    });

    it('AC-06: acepta la «ñ» y las letras con acento, con la parte local o con el correo completo', function (string $input, string $expected) {
        expect(app(TeacherRules::class)->institutionalEmail($input))->toBe($expected);
    })->with([
        'local con ñ' => ['muñoz', 'muñoz@cdjuarez.tecnm.mx'],
        'completo con ñ' => ['peña.núñez@cdjuarez.tecnm.mx', 'peña.núñez@cdjuarez.tecnm.mx'],
        'mayúscula Ñ' => ['  MUÑOZ.PEÑA ', 'muñoz.peña@cdjuarez.tecnm.mx'],
        'con acentos' => ['José.Ángel', 'josé.ángel@cdjuarez.tecnm.mx'],
    ]);

    it('AC-06: rechaza otro dominio con el mensaje del dominio', function (string $input) {
        expect(fn () => app(TeacherRules::class)->institutionalEmail($input))
            ->toThrow(ValidationException::class, 'El correo institucional debe terminar en @cdjuarez.tecnm.mx.');
    })->with(['ana@itcj.edu.mx', 'ana@gmail.com', 'muñoz@gmail.com', 'ana@cdjuarez.tecnm.mx.evil.test', 'ana@sub.cdjuarez.tecnm.mx']);

    it('AC-06: rechaza espacios y caracteres que no son de un correo', function (string $input) {
        expect(fn () => app(TeacherRules::class)->institutionalEmail($input))->toThrow(ValidationException::class);
    })->with(['con espacio' => ['ana perez'], 'completo con espacio' => ['ana perez@cdjuarez.tecnm.mx'], 'paréntesis' => ['ana(1)'], 'dos arrobas' => ['a@b@cdjuarez.tecnm.mx'], 'coma' => ['ana,perez']]);

    it('AC-06: una parte local inválida dice qué se escribe antes de la arroba y no habla de otro dominio', function (string $input) {
        expect(fn () => app(TeacherRules::class)->institutionalEmail($input))
            ->toThrow(ValidationException::class, 'Antes de @cdjuarez.tecnm.mx solo van letras (con acento y «ñ»), números y . _ - +.');
    })->with(['con espacio' => ['ana perez'], 'signo' => ['peña(1)'], 'completo con espacio' => ['ana perez@cdjuarez.tecnm.mx']]);

    it('AC-06: la «ñ» descompuesta (n + tilde) se guarda compuesta y cuenta como la misma dirección', function () {
        $decomposed = "mun\u{303}oz";

        expect(app(TeacherRules::class)->institutionalEmail($decomposed))->toBe('muñoz@cdjuarez.tecnm.mx')
            ->and(app(TeacherRules::class)->institutionalEmail("MUN\u{303}OZ@cdjuarez.tecnm.mx"))->toBe('muñoz@cdjuarez.tecnm.mx');
    });

    it('AC-06: vacío es sin correo', function () {
        expect(app(TeacherRules::class)->institutionalEmail('  '))->toBeNull()
            ->and(app(TeacherRules::class)->institutionalEmail(null))->toBeNull();
    });

    it('AC-06: la «ñ» no rompe la unicidad sin importar mayúsculas', function () {
        $other = Teacher::factory()->create(['institutional_email' => 'muñoz@cdjuarez.tecnm.mx']);
        $teacher = Teacher::factory()->create(['institutional_email' => null]);

        expect(fn () => app(UpdateTeacher::class)->handle($teacher, ['institutional_email' => 'MUÑOZ']))
            ->toThrow(ValidationException::class, 'Otro docente ya tiene el correo institucional muñoz@cdjuarez.tecnm.mx.')
            ->and($other->fresh()->institutional_email)->toBe('muñoz@cdjuarez.tecnm.mx');

        app(UpdateTeacher::class)->handle($teacher, ['institutional_email' => 'Muñoz.Peña']);

        expect($teacher->fresh()->institutional_email)->toBe('muñoz.peña@cdjuarez.tecnm.mx');
    });
});

describe('EmailAddress y otras reglas', function () {
    it('EmailAddress: valida con letras unicode, sin espacios, y quita el dominio solo si es el institucional', function () {
        expect(EmailAddress::isValid('muñoz@cdjuarez.tecnm.mx'))->toBeTrue()
            ->and(EmailAddress::isValid('mu ñoz@cdjuarez.tecnm.mx'))->toBeFalse()
            ->and(EmailAddress::isValid('muñoz'))->toBeFalse()
            ->and(EmailAddress::localPart('Muñoz@CDJuarez.tecnm.mx', 'cdjuarez.tecnm.mx'))->toBe('Muñoz')
            ->and(EmailAddress::localPart('ana@gmail.com', 'cdjuarez.tecnm.mx'))->toBe('ana@gmail.com')
            ->and(EmailAddress::localPart(null, 'cdjuarez.tecnm.mx'))->toBe('')
            ->and(EmailAddress::localPart('@cdjuarez.tecnm.mx', 'cdjuarez.tecnm.mx'))->toBe('@cdjuarez.tecnm.mx');
    });

    it('AC-06: pegar solo el dominio no vacía el campo: queda para que el error lo diga', function () {
        $teacher = Teacher::factory()->create(['institutional_email' => 'ana@cdjuarez.tecnm.mx']);

        expect(fn () => app(UpdateTeacher::class)->handle($teacher, ['institutional_email' => '@cdjuarez.tecnm.mx']))
            ->toThrow(ValidationException::class)
            ->and($teacher->fresh()->institutional_email)->toBe('ana@cdjuarez.tecnm.mx');
    });

    it('AC-06: el correo institucional de una persona (Core) sigue la misma regla', function () {
        expect(app(UserAccountRules::class)->institutionalEmail('Peña'))->toBe('peña@cdjuarez.tecnm.mx')
            ->and(fn () => app(UserAccountRules::class)->institutionalEmail('peña@gmail.com'))->toThrow(ValidationException::class);
    });

    it('el correo personal con «ñ» pasa la validación de las pantallas', function () {
        expect(validator(['email' => 'muñoz@correo.com'], ['email' => ['nullable', 'email', 'max:255']])->passes())->toBeTrue();
    });
});

describe('correo personal con «ñ»', function () {
    it('el campo del correo personal no es type=email: el navegador no deja la «ñ» antes de la arroba en ese tipo', function () {
        $department = Department::factory()->create(['code' => 'SC']);
        $teacher = Teacher::factory()->adscribedTo($department)->create(['institutional_email' => null]);
        $admin = User::factory()->admin()->create();
        $personalInput = fn (string $html): ?string => preg_match('/<input\b[^>]*name="email"[^>]*>/', $html, $found) === 1 ? $found[0] : null;

        $ficha = Livewire::actingAs($admin)->test('faculty::pages.teacher', ['teacher' => $teacher->id])->call('editData')->html();
        $editar = Livewire::actingAs($admin)->test('faculty::pages.teachers')->call('edit', $teacher->id)->html();
        $alta = Livewire::actingAs($admin)->test('faculty::pages.teachers')->call('create')->html();

        foreach ([$ficha, $editar, $alta] as $html) {
            expect($personalInput($html))->not->toBeNull()->not->toContain('type="email"')->toContain('inputmode="email"');
        }
    });

    it('la ficha guarda un correo personal con «ñ»', function () {
        $department = Department::factory()->create(['code' => 'SC']);
        $teacher = Teacher::factory()->adscribedTo($department)->create(['institutional_email' => null, 'email' => null]);

        Livewire::actingAs(User::factory()->admin()->create())->test('faculty::pages.teacher', ['teacher' => $teacher->id])
            ->call('editData')
            ->set('email', 'muñoz@gmail.com')
            ->call('saveData')
            ->assertHasNoErrors();

        expect($teacher->fresh()->email)->toBe('muñoz@gmail.com');
    });
});

describe('correo con «ñ» en el envío', function () {
    it('la invitación de acceso con un correo con «ñ» llega a Microsoft Graph tal cual', function () {
        config([
            'services.microsoft_graph' => ['tenant_id' => 'tenant-prueba', 'client_id' => 'cliente-prueba', 'client_secret' => 'secreto-prueba'],
            'mail.default' => 'microsoft-graph',
        ]);
        MailConnection::factory()->create(['access_token' => 'at-vigente', 'access_token_expires_at' => now()->addHour()]);
        Http::preventStrayRequests();
        Http::fake(['https://graph.microsoft.com/v1.0/me/sendMail' => Http::response(null, 202)]);
        mailDispatchOn('core.access_invitation');

        Notification::route('mail', 'muñoz.peña@cdjuarez.tecnm.mx')->notifyNow(
            new AccessInvitation('MUPA800101XX1', 'Ana Muñoz', 'https://nexus.test/access/x', CarbonImmutable::now()->addDays(7)),
        );

        Http::assertSent(fn (Request $request): bool => $request['message']['toRecipients'] === [['emailAddress' => ['address' => 'muñoz.peña@cdjuarez.tecnm.mx']]]);
    });
});

describe('pantallas', function () {
    beforeEach(function () {
        $this->sc = Department::factory()->create(['code' => 'SC']);
        $this->teacher = Teacher::factory()->adscribedTo($this->sc)->create(['rfc' => 'MUPA800101XX1', 'name' => 'Ana Muñoz', 'institutional_email' => null]);
        $this->admin = User::factory()->admin()->create();
        $this->jefe = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => $this->sc->id])->create();
        $this->other = User::factory()->withRole(Role::JefeDepartamento, ['department_id' => Department::factory()->create()->id])->create();
    });

    it('1.123: la ficha muestra el dominio fijo; guarda la parte local con el correo completo y acepta la «ñ»', function () {
        Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])
            ->call('editData')
            ->assertSeeHtml('@cdjuarez.tecnm.mx')
            ->set('institutional_email', 'Muñoz.Peña')
            ->call('saveData')
            ->assertHasNoErrors();

        expect($this->teacher->fresh()->institutional_email)->toBe('muñoz.peña@cdjuarez.tecnm.mx');
    });

    it('1.123: la ficha carga el correo sin dominio y pegar el completo deja solo la parte local', function () {
        $this->teacher->update(['institutional_email' => 'ana@cdjuarez.tecnm.mx']);

        Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])
            ->call('editData')
            ->assertSet('institutional_email', 'ana')
            ->set('institutional_email', 'beto@CDJuarez.tecnm.mx')
            ->assertSet('institutional_email', 'beto')
            ->call('saveData')
            ->assertHasNoErrors();

        expect($this->teacher->fresh()->institutional_email)->toBe('beto@cdjuarez.tecnm.mx');
    });

    it('1.123: la ficha rechaza otro dominio una sola vez y no guarda', function () {
        $page = Livewire::actingAs($this->jefe)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])
            ->call('editData')
            ->set('institutional_email', 'ana@gmail.com')
            ->call('saveData')
            ->assertHasErrors(['institutional_email']);

        expect(substr_count($page->html(), 'El correo institucional debe terminar en @cdjuarez.tecnm.mx.'))->toBe(1)
            ->and($this->teacher->fresh()->institutional_email)->toBeNull();
    });

    it('1.123: la lista de docentes muestra el dominio fijo y guarda la parte local', function () {
        Livewire::actingAs($this->admin)->test('faculty::pages.teachers')
            ->call('edit', $this->teacher->id)
            ->assertSeeHtml('@cdjuarez.tecnm.mx')
            ->set('institutional_email', 'muñoz')
            ->call('save')
            ->assertHasNoErrors();

        expect($this->teacher->fresh()->institutional_email)->toBe('muñoz@cdjuarez.tecnm.mx');

        Livewire::actingAs($this->admin)->test('faculty::pages.teachers')
            ->call('edit', $this->teacher->id)
            ->assertSet('institutional_email', 'muñoz')
            ->set('institutional_email', 'x@gmail.com')
            ->call('save')
            ->assertHasErrors(['institutional_email']);
    });

    it('1.123: alcance sin cambios: el jefe de otro departamento no edita al docente', function () {
        Livewire::actingAs($this->other)->test('faculty::pages.teacher', ['teacher' => $this->teacher->id])
            ->assertForbidden();

        expect($this->teacher->fresh()->institutional_email)->toBeNull();
    });
});
