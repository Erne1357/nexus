<?php

use App\Modules\Core\Actions\UpdateSettings;
use App\Modules\Core\Authorization\Actor;
use App\Modules\Core\Authorization\SessionTimeout;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Enums\SettingScope;
use App\Modules\Core\Http\Middleware\CloseIdleSession;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\Term;
use App\Modules\Core\Models\User;
use App\Modules\Core\Settings\SettingRegistry;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| AC-25 (tarea 1.102, decisión del usuario del 2 de diciembre de 2026): la sesión se cierra tras 15 minutos sin actividad;
| mientras la persona trabaja, no. Se configura en «Parámetros» › «Sesión» con un valor general, uno por perfil (alumno o
| personal) y uno por puesto, y gana el más específico: el del puesto activo, luego el del perfil y luego el general.
*/

beforeEach(function () {
    // Reloj congelado: los plazos se miden al segundo y `travel()` parte de `now()`; con el reloj corriendo, un segundo
    // real del CI entre dos peticiones movía el borde (299 en vez de 300, cierre a los 14:59).
    $this->freezeTime();
    $this->campus = Campus::factory()->create(['code' => 'C2']);
    Term::factory()->current()->create(['code' => '20271', 'name' => 'Ene-Jun 2027']);
    $this->admin = User::factory()->admin()->create();
    $this->docente = User::factory()->withRole(Role::Docente)->create();
});

/**
 * El admin guarda la tarjeta «Sesión» con la Action de la pantalla: `$profiles` y `$roles` son campo => minutos; los
 * campos que no se dan quedan vacíos (sin valor).
 *
 * @param  array<string, int>  $profiles
 * @param  array<string, int>  $roles
 */
function setIdleMinutes(int $general = SessionTimeout::DEFAULT_MINUTES, array $profiles = [], array $roles = []): void
{
    $registry = app(SettingRegistry::class);
    $profile = $registry->get(SessionTimeout::PROFILE_SETTING);
    $role = $registry->get(SessionTimeout::ROLE_SETTING);

    app(UpdateSettings::class)->handle(
        [$registry->get(SessionTimeout::GENERAL_SETTING), $profile, $role],
        [
            SessionTimeout::GENERAL_SETTING => $general,
            SessionTimeout::PROFILE_SETTING => [...array_fill_keys(array_keys($profile->fields), null), ...$profiles],
            SessionTimeout::ROLE_SETTING => [...array_fill_keys(array_keys($role->fields), null), ...$roles],
        ],
    );
}

function idleSettingValue(string $key): mixed
{
    return Setting::query()->where('scope', SettingScope::Global)->whereNull('scope_id')->where('key', $key)->value('value');
}

describe('el cierre en el servidor', function () {
    it('AC-25: tras 15 minutos sin actividad cierra la sesión y lleva al login con el aviso', function () {
        $this->actingAs($this->docente)->get('/')->assertOk();

        $this->travel(15)->minutes();

        $this->get('/')->assertRedirect(route('login'))->assertCookie(SessionTimeout::COOKIE, '1');
        $this->assertGuest();
    });

    it('AC-25: el login dice que la sesión se cerró por inactividad, también en una segunda carga seguida, y la cookie queda a un minuto', function () {
        $this->get(route('login'))->assertOk()->assertDontSee(SessionTimeout::NOTICE);

        $this->withCookie(SessionTimeout::COOKIE, '1')
            ->get(route('login'))
            ->assertOk()
            ->assertSee(SessionTimeout::NOTICE)
            ->assertCookie(SessionTimeout::COOKIE, '1');

        $this->withCookie(SessionTimeout::COOKIE, '1')->get(route('login'))->assertSee(SessionTimeout::NOTICE);

        $cookie = $this->withCookie(SessionTimeout::COOKIE, '1')->get(route('login'))->getCookie(SessionTimeout::COOKIE);
        expect($cookie->getExpiresTime())->toBeLessThanOrEqual(now()->addMinutes(SessionTimeout::COOKIE_GRACE_MINUTES)->getTimestamp());
    });

    it('AC-25: antes de los 15 minutos la sesión sigue abierta', function () {
        $this->actingAs($this->docente)->get('/')->assertOk();

        $this->travel(14)->minutes();
        $this->travel(59)->seconds();

        $this->get('/')->assertOk();
        $this->assertAuthenticatedAs($this->docente);
    });

    it('AC-25: cada petición renueva el plazo: mientras trabaja, la sesión no se cierra', function () {
        $this->actingAs($this->docente)->get('/')->assertOk();

        foreach (range(1, 4) as $ignored) {
            $this->travel(10)->minutes();
            $this->get('/')->assertOk();
        }

        $this->travel(15)->minutes();
        $this->get('/')->assertRedirect(route('login'));
    });

    it('AC-25: una petición de fondo (la campana, el estado de la sesión) no renueva el plazo', function () {
        $this->actingAs($this->docente)->get('/')->assertOk();

        $this->travel(10)->minutes();
        $this->getJson(route('core.session.status'), [CloseIdleSession::PASSIVE_HEADER => '1'])->assertOk()->assertExactJson(['remaining' => 300]);

        $this->travel(5)->minutes();
        $this->get('/')->assertRedirect(route('login'));
    });

    it('AC-25: el estado de la sesión dice cuántos segundos le quedan y, sin la marca de fondo, renueva el plazo', function () {
        $this->actingAs($this->docente)->get('/')->assertOk();

        $this->travel(4)->minutes();
        $this->getJson(route('core.session.status'), [CloseIdleSession::PASSIVE_HEADER => '1'])->assertExactJson(['remaining' => 660]);
        $this->getJson(route('core.session.status'))->assertExactJson(['remaining' => 900]);
    });

    it('AC-25: a una petición de Livewire le responde 419 con X-Nexus-Session-Idle, como al cambio de perfil', function () {
        $this->actingAs($this->docente)->get('/')->assertOk();

        $this->travel(16)->minutes();

        $this->get('/', ['X-Livewire' => 'true'])->assertStatus(419)->assertHeader(CloseIdleSession::HEADER, '1')->assertCookie(SessionTimeout::COOKIE, '1');
        $this->assertGuest();
    });

    it('AC-25: a una petición JSON le responde 401 con el aviso', function () {
        $this->actingAs($this->docente)->get('/')->assertOk();

        $this->travel(16)->minutes();

        $this->getJson(route('core.session.status'))->assertUnauthorized()
            ->assertHeader(CloseIdleSession::HEADER, '1')
            ->assertCookie(SessionTimeout::COOKIE, '1')
            ->assertJson(['message' => SessionTimeout::NOTICE]);
        $this->assertGuest();
    });

    it('AC-25: «Recordarme» no salta el cierre: la sesión que vuelve con la cookie de recordar se cierra (supuesto por confirmar)', function () {
        $user = User::factory()->withRole(Role::Docente)->create(['remember_token' => Str::random(60)]);
        $recaller = Auth::guard(config('fortify.guard'))->getRecallerName();

        $this->withCookie($recaller, $user->id.'|'.$user->remember_token.'|'.$user->password)
            ->get('/')
            ->assertRedirect(route('login'))
            ->assertCookie(SessionTimeout::COOKIE, '1');
        $this->assertGuest();
    });

    it('AC-25: sin sesión no hace nada', function () {
        $this->travel(1)->days();

        $this->get(route('login'))->assertOk()->assertCookieMissing(SessionTimeout::COOKIE)->assertDontSee(SessionTimeout::NOTICE);
    });
});

describe('el límite de cada quien', function () {
    it('AC-25: por omisión son 15 minutos para todos', function (?Role $role) {
        expect(SessionTimeout::minutesFor($role, null, null, null))->toBe(15);
    })->with([...array_map(fn (Role $role): array => [$role], Role::cases()), 'sin puesto' => [null]]);

    it('AC-25: el puesto le gana al perfil y el perfil al general', function (?Role $role, int $expected) {
        $profiles = ['alumno' => 60, 'personal' => 30];
        $roles = ['coordinador' => 45, 'admin' => 240, 'docente' => null];

        expect(SessionTimeout::minutesFor($role, 20, $profiles, $roles))->toBe($expected);
    })->with([
        'coordinador: su puesto' => [Role::Coordinador, 45],
        'admin: su puesto' => [Role::Admin, 240],
        'docente: sin valor de puesto, el del personal' => [Role::Docente, 30],
        'jefe de departamento: el del personal' => [Role::JefeDepartamento, 30],
        'alumno: el del alumno' => [Role::Alumno, 60],
        'personal sin puesto: el del personal' => [null, 30],
    ]);

    it('AC-25: sin valor de perfil, usa el general', function () {
        expect(SessionTimeout::minutesFor(Role::Docente, 20, ['alumno' => null, 'personal' => null], []))->toBe(20)
            ->and(SessionTimeout::minutesFor(Role::Alumno, 25, null, null))->toBe(25);
    });

    it('AC-25: un valor guardado que no es válido se ignora y vale el siguiente', function () {
        expect(SessionTimeout::minutesFor(Role::Docente, 2, ['personal' => 'treinta'], ['docente' => 9000]))->toBe(15)
            ->and(SessionTimeout::minutesFor(Role::Docente, 20, ['personal' => 4], ['docente' => '30']))->toBe(20);
    });

    it('AC-25: cuenta el puesto activo: el coordinador que también es docente se cierra según el puesto con que actúa', function () {
        setIdleMinutes(profiles: ['personal' => 30], roles: ['coordinador' => 45]);
        $user = User::factory()
            ->withRole(Role::Docente)
            ->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => careerKey(20)])
            ->create();

        $this->actingAs($user)->withSession([Actor::ACTIVE_ROLE => Role::Coordinador->value])->get('/')->assertOk();
        $this->travel(44)->minutes();
        $this->get('/')->assertOk();

        $this->withSession([Actor::ACTIVE_ROLE => Role::Docente->value])->get('/')->assertOk();
        $this->travel(30)->minutes();
        $this->get('/')->assertRedirect(route('login'));
    });

    it('AC-25: toda página con sesión le dice al navegador su límite en segundos y la de acceso no', function () {
        setIdleMinutes(roles: ['coordinador' => 45]);
        $user = User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->campus->id, 'career_id' => careerKey(20)])->create();

        $meta = domOf($this->actingAs($user)->get('/')->assertOk())->querySelector('meta[name="nexus-session-timeout"]');

        expect($meta?->getAttribute('content'))->toBe('2700')
            ->and($meta?->getAttribute('data-status-url'))->toBe(route('core.session.status'))
            ->and($meta?->getAttribute('data-login-url'))->toBe(route('login'));

        Auth::logout();
        expect(domOf($this->get(route('login')))->querySelector('meta[name="nexus-session-timeout"]'))->toBeNull();
    });

    it('AC-25: la sesión de Laravel dura por lo menos el tope que se puede configurar, para que no se borre antes', function () {
        expect(config('session.lifetime'))->toBeGreaterThanOrEqual(SessionTimeout::MAX_MINUTES);
    });
});

describe('el panel', function () {
    it('AC-25: la tarjeta «Sesión» trae el general, el de cada perfil y el de cada puesto, sin valor salvo el general', function () {
        $registry = app(SettingRegistry::class);

        expect($registry->get(SessionTimeout::GENERAL_SETTING)->default)->toBe(15)
            ->and($registry->get(SessionTimeout::GENERAL_SETTING)->module)->toBe('session')
            ->and($registry->get(SessionTimeout::GENERAL_SETTING)->moduleLabel)->toBe('Sesión')
            ->and($registry->get(SessionTimeout::PROFILE_SETTING)->default)->toBe(['alumno' => null, 'personal' => null])
            ->and(array_keys($registry->get(SessionTimeout::ROLE_SETTING)->fields))->toBe(['admin', 'subdireccion', 'directivo', 'jefe_departamento', 'jefe_proyecto_docente', 'coordinador', 'personal', 'docente'])
            ->and($registry->get(SessionTimeout::ROLE_SETTING)->default)->each->toBeNull();

        $dom = domOf($this->actingAs($this->admin)->get('/configuracion/parametros')->assertOk());

        expect(textOf($dom->querySelector('[data-testid="settings-session"] h2')))->toBe('Sesión')
            ->and($dom->querySelectorAll('[data-testid="setting-core.session_idle_by_role"] input[type="number"]'))->toHaveCount(8);
    });

    it('AC-25: el admin cambia el general, el de un perfil y el de un puesto, y cada cambio queda en la bitácora', function () {
        Livewire::actingAs($this->admin)->test('core::pages.settings')
            ->assertSet('values.core__session_idle_minutes', 15)
            ->set('values.core__session_idle_minutes', '20')
            ->set('values.core__session_idle_by_profile.alumno', '60')
            ->set('values.core__session_idle_by_role.coordinador', '45')
            ->call('save', 'session')
            ->assertHasNoErrors();

        expect(idleSettingValue(SessionTimeout::GENERAL_SETTING))->toBe(20)
            ->and(idleSettingValue(SessionTimeout::PROFILE_SETTING))->toBe(['alumno' => 60, 'personal' => null])
            ->and(idleSettingValue(SessionTimeout::ROLE_SETTING)['coordinador'])->toBe(45)
            ->and(Activity::query()->where('description', 'like', 'Cambió el parámetro%')->pluck('description')->all())->toEqualCanonicalizing([
                'Cambió el parámetro «Cierre de sesión por inactividad» (core.session_idle_minutes)',
                'Cambió el parámetro «Cierre por inactividad por perfil» (core.session_idle_by_profile)',
                'Cambió el parámetro «Cierre por inactividad por puesto» (core.session_idle_by_role)',
            ]);
    });

    it('AC-25: vaciar el de un puesto lo deja sin valor', function () {
        setIdleMinutes(roles: ['coordinador' => 45]);

        Livewire::actingAs($this->admin)->test('core::pages.settings')
            ->assertSet('values.core__session_idle_by_role.coordinador', 45)
            ->set('values.core__session_idle_by_role.coordinador', '')
            ->call('save', 'session')
            ->assertHasNoErrors();

        expect(idleSettingValue(SessionTimeout::ROLE_SETTING)['coordinador'])->toBeNull();
    });

    it('AC-25: solo acepta minutos enteros de 5 a 480 y, si uno no lo es, no guarda nada de la tarjeta', function (string $field, mixed $value) {
        Livewire::actingAs($this->admin)->test('core::pages.settings')
            ->set('values.core__session_idle_minutes', '30')
            ->set("values.{$field}", $value)
            ->call('save', 'session')
            ->assertHasErrors(["values.{$field}"]);

        expect(idleSettingValue(SessionTimeout::GENERAL_SETTING))->toBeNull();
    })->with([
        'general de 4' => ['core__session_idle_minutes', '4'],
        'general vacío' => ['core__session_idle_minutes', ''],
        'perfil de 481' => ['core__session_idle_by_profile.personal', '481'],
        'puesto con decimales' => ['core__session_idle_by_role.docente', '7.5'],
    ]);

    it('AC-25: Subdirección, que solo ve los parámetros, ve «Sesión» en solo lectura y guardar le responde 403', function () {
        $subdireccion = User::factory()->withRole(Role::Subdireccion, ['campus_id' => $this->campus->id])->create();

        $dom = domOf($this->actingAs($subdireccion)->get('/configuracion/parametros')->assertOk());

        expect($dom->querySelector('[data-testid="setting-core.session_idle_minutes"] input'))->toBeNull()
            ->and($dom->querySelector('[data-testid="readonly-session"]'))->not->toBeNull()
            ->and($dom->querySelector('[data-testid="save-session"]'))->toBeNull();

        Livewire::actingAs($subdireccion)->test('core::pages.settings')
            ->set('values.core__session_idle_minutes', '60')
            ->call('save', 'session')
            ->assertForbidden();

        expect(idleSettingValue(SessionTimeout::GENERAL_SETTING))->toBeNull();
    });

    it('AC-25: quien no administra la configuración no ve los parámetros de la sesión', function (Role $role, Closure $scope) {
        $user = User::factory()->withRole($role, ['campus_id' => $this->campus->id, ...$scope()])->create();

        $this->actingAs($user)->get('/configuracion/parametros')->assertForbidden();
        Livewire::actingAs($user)->test('core::pages.settings')->assertForbidden();
    })->with([
        'jefe de departamento' => [Role::JefeDepartamento, fn () => ['department_id' => departmentKey(10)]],
        'coordinador' => [Role::Coordinador, fn () => ['career_id' => careerKey(20)]],
        'docente' => [Role::Docente, fn () => []],
    ]);
});
