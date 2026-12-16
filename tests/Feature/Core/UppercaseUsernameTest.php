<?php

use App\Modules\Core\Actions\CreateStaffUser;
use App\Modules\Core\Actions\SendPasswordResetLink;
use App\Modules\Core\Database\Seeders\AdminUserSeeder;
use App\Modules\Core\Models\User;
use App\Modules\Core\Notifications\PasswordResetLink;
use App\Modules\Core\Support\LoginThrottle;
use App\Modules\Core\Support\PasswordResetTokens;
use App\Modules\Core\Support\Username;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/*
| AC-26: el usuario (`users.username`) siempre va en mayúsculas. Un mutador de User lo normaliza al guardar; el login, el
| restablecimiento de contraseña y toda búsqueda por usuario normalizan lo escrito; la migración convierte los que ya
| existían y el CHECK `users_username_uppercase` no deja guardar otro.
*/

/**
 * La migración que convierte los usuarios y agrega el CHECK.
 */
function uppercaseUsernamesMigration(): object
{
    return require base_path('app/Modules/Core/Database/Migrations/2026_12_09_000001_uppercase_usernames.php');
}

/**
 * Inserta un usuario saltándose el modelo, con el username tal cual.
 */
function insertRawUser(string $username): string
{
    $id = (string) Str::uuid7();

    DB::table('users')->insert(['id' => $id, 'username' => $username, 'name' => 'Persona de prueba', 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

it('AC-26: el normalizador recorta y pasa a mayúsculas, con acentos incluidos', function () {
    expect(Username::normalize('  prueba.docente '))->toBe('PRUEBA.DOCENTE')
        ->and(Username::normalize('ñandú'))->toBe('ÑANDÚ')
        ->and(Username::normalize(null))->toBe('');
});

it('AC-26: el modelo guarda el usuario en mayúsculas, lo cree la factory o forceFill', function () {
    $created = User::factory()->create(['username' => 'rosa.perez']);
    $forced = (new User)->forceFill(['username' => ' ada ', 'name' => 'Ada', 'must_change_password' => false]);
    $forced->save();

    expect($created->fresh()->username)->toBe('ROSA.PEREZ')
        ->and($forced->fresh()->username)->toBe('ADA')
        ->and(User::query()->whereUsername('rosa.perez')->value('id'))->toBe($created->id);
});

it('AC-26: CreateStaffUser guarda el usuario en mayúsculas y detecta el duplicado sin distinguir mayúsculas', function () {
    $user = app(CreateStaffUser::class)->handle(' peaa800101xx1 ', 'Ana Pérez');

    expect($user->fresh()->username)->toBe('PEAA800101XX1')
        ->and(fn () => app(CreateStaffUser::class)->handle('Peaa800101xx1', 'Otra Ana'))
        ->toThrow(ValidationException::class);
});

it('AC-26: el admin del seeder nace como ADMIN y se vuelve a encontrar al repetir el seeder', function () {
    $this->seed(AdminUserSeeder::class);
    $this->seed(AdminUserSeeder::class);

    expect(User::query()->where('username', 'ADMIN')->count())->toBe(1)
        ->and(User::query()->whereUsername('admin')->exists())->toBeTrue();
});

it('AC-26: entra aunque el usuario se escriba en minúsculas o con espacios', function () {
    $user = User::factory()->create(['username' => 'prueba.docente']);

    $this->post(route('login'), ['username' => 'prueba.docente', 'password' => 'password'])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);

    $this->post('/logout');
    $this->post(route('login'), ['username' => '  Prueba.Docente ', 'password' => 'password'])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
});

it('AC-26: la espera por fallos de ADMIN también frena al que escribe admin', function () {
    User::factory()->create(['username' => 'ADMIN']);

    foreach (range(1, 5) as $ignored) {
        app(LoginThrottle::class)->failed('ADMIN');
    }

    $this->from(route('login'))
        ->post(route('login'), ['username' => 'admin', 'password' => 'password'])
        ->assertSessionHasErrors('username');
    $this->assertGuest();
});

it('AC-26: el enlace de restablecer sirve con el usuario en minúsculas (los enlaces ya enviados lo traen así)', function () {
    mailDispatchOn('core.password_reset_self');
    $user = User::factory()->create(['username' => 'ADMIN', 'email' => 'admin@cdjuarez.tecnm.mx']);
    Notification::fake();

    app(SendPasswordResetLink::class)->handle('admin');

    $token = null;
    Notification::assertSentTo($user, PasswordResetLink::class, function (PasswordResetLink $mail) use (&$token): bool {
        parse_str((string) parse_url($mail->url, PHP_URL_QUERY), $query);
        $token = $query['token'] ?? null;

        return true;
    });

    expect($token)->not->toBeNull()
        ->and(app(PasswordResetTokens::class)->userFor('admin', (string) $token)?->is($user))->toBeTrue();
});

it('AC-26: la migración pasa a mayúsculas los usuarios en minúsculas y deja el CHECK', function () {
    $migration = uppercaseUsernamesMigration();
    $migration->down();

    $lower = insertRawUser('prueba.alumno');
    $mixed = insertRawUser('Prueba.Docente');
    $upper = insertRawUser('19110001');

    $migration->up();

    expect(DB::table('users')->where('id', $lower)->value('username'))->toBe('PRUEBA.ALUMNO')
        ->and(DB::table('users')->where('id', $mixed)->value('username'))->toBe('PRUEBA.DOCENTE')
        ->and(DB::table('users')->where('id', $upper)->value('username'))->toBe('19110001');
});

it('AC-26: el CHECK users_username_uppercase rechaza un usuario en minúsculas insertado con SQL directo', function () {
    expect(fn () => DB::transaction(fn () => insertRawUser('minusculas')))
        ->toThrow(QueryException::class, 'users_username_uppercase');
});

it('AC-26: la migración se detiene, sin tocar nada, si dos usuarios solo difieren en mayúsculas', function () {
    $migration = uppercaseUsernamesMigration();
    $migration->down();

    $a = insertRawUser('colision');
    $b = insertRawUser('COLISION');
    $other = insertRawUser('otro.usuario');

    expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'users_username_uppercase');

    expect(DB::table('users')->where('id', $a)->value('username'))->toBe('colision')
        ->and(DB::table('users')->where('id', $b)->value('username'))->toBe('COLISION')
        ->and(DB::table('users')->where('id', $other)->value('username'))->toBe('otro.usuario');
});

it('AC-26: el campo Usuario del login y el del olvido de contraseña piden mayúsculas', function () {
    mailDispatchOn('core.password_reset_self');

    foreach ([route('login'), route('password.request')] as $path) {
        $dom = new DOMDocument;
        @$dom->loadHTML($this->get($path)->assertOk()->getContent());
        $input = (new DOMXPath($dom))->query('//input[@name="username"][not(@type="hidden")]')->item(0);

        expect($input)->not->toBeNull()
            ->and($input->getAttribute('autocapitalize'))->toBe('characters')
            ->and(explode(' ', $input->getAttribute('class')))->toContain('uppercase');

        if ($path === route('login')) {
            expect($input->getAttribute('x-on:input'))->toContain('toUpperCase()');
        }
    }
});
