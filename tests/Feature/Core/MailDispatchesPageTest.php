<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Mail\Dispatch\MailDispatchRegistry;
use App\Modules\Core\Models\MailConnection;
use App\Modules\Core\Models\MailDispatchState;
use App\Modules\Core\Models\MailLog;
use App\Modules\Core\Models\User;
use App\Modules\Core\Queries\MailDispatchesQuery;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| La pestaña «Envíos» de «Correos y colas» (1.162, CE-03): los envíos del catálogo por área con su interruptor, su último
| envío (de `mail_log.dispatch`) y su drawer «Información». Los interruptores son de quien administra la cuenta de envío
| (`core.mail.connect`); quien solo ve el registro (`core.mail.view`) los ve deshabilitados.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->registry = app(MailDispatchRegistry::class);
});

function mailViewerOnly(): User
{
    // Hoy `core.mail.view` y `core.mail.connect` solo los tiene el admin; la pantalla los separa igual, así que se simula quien ve sin administrar.
    Gate::before(fn (User $user, string $ability, array $arguments) => $ability === 'manage' && ($arguments[0] ?? null) === MailConnection::class ? false : null);

    return User::factory()->admin()->create();
}

it('lista los 24 envíos agrupados por área, todos apagados al inicio', function () {
    $total = count($this->registry->all());
    $page = Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->call('showTab', 'dispatches')
        ->assertSee("0 de {$total} encendidos")
        ->assertSee('Información de '.$this->registry->get('core.access_invitation')->name);

    expect($total)->toBe(24);

    foreach ($this->registry->areas() as $area => $dispatches) {
        $page->assertSee($area)->assertSee('0 de '.count($dispatches).' encendidos');

        foreach ($dispatches as $dispatch) {
            $page->assertSeeHtml('data-testid="dispatch-'.$dispatch->key.'"');
        }
    }
});

it('quien administra la cuenta de envío enciende un envío y queda en bitácora', function () {
    $dispatch = $this->registry->get('core.access_invitation');

    $page = Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->call('showTab', 'dispatches')
        ->call('toggle', $dispatch->key, true)
        ->assertSee('1 de 24 encendidos');

    expect(lastToastOf($page)['title'])->toBe('Encendiste el envío «'.$dispatch->name.'»');

    expect(MailDispatchState::query()->where('key', $dispatch->key)->value('enabled'))->toBeTrue()
        ->and(Activity::query()->where('event', 'mail_dispatch_toggled')->where('causer_id', $this->admin->id)->exists())->toBeTrue();

    $page = Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->call('showTab', 'dispatches')
        ->call('toggle', $dispatch->key, false);

    expect(lastToastOf($page)['title'])->toBe('Apagaste el envío «'.$dispatch->name.'»');

    expect(MailDispatchState::query()->where('key', $dispatch->key)->value('enabled'))->toBeFalse();
});

it('rechaza una llave que ningún módulo declaró', function () {
    Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->call('toggle', 'core.inventado', true)
        ->assertNotFound();

    expect(MailDispatchState::query()->count())->toBe(0);
});

it('quien solo ve el registro ve los interruptores deshabilitados y no puede cambiarlos', function () {
    $viewer = mailViewerOnly();
    $key = $this->registry->get('core.access_invitation')->key;

    Livewire::actingAs($viewer)->test('core::pages.mail-and-queues')
        ->call('showTab', 'dispatches')
        ->assertSeeHtml('data-testid="switch-'.$key.'"')
        ->assertSeeHtml('disabled')
        ->call('toggle', $key, true)
        ->assertForbidden();

    expect(MailDispatchState::query()->count())->toBe(0);
});

it('quien no ve el registro de correos no ve la pestaña ni entra', function () {
    $other = User::factory()->withRole(Role::Docente)->create();

    $this->actingAs($other)->get(route('core.mail-and-queues'))->assertForbidden();

    Livewire::actingAs($other)->test('core::pages.mail-and-queues')->assertForbidden();

    $this->actingAs($this->admin)->get(route('core.mail-and-queues'))->assertOk();

    Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->assertSeeHtml('data-testid="tab-dispatches"');
});

it('abre directo la pestaña Envíos con ?tab=dispatches', function () {
    Livewire::withQueryParams(['tab' => 'dispatches'])->actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->assertSet('tab', 'dispatches')
        ->assertSee('encendidos');
});

it('Información abre el drawer con qué lo dispara, a quién, si está apagado, reglas y último envío', function () {
    $dispatch = $this->registry->get('staffing.selection_turn_starting');

    Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->call('showTab', 'dispatches')
        ->call('openInfo', $dispatch->key)
        ->assertSet('showInfo', true)
        ->assertSeeHtml('data-testid="dispatch-info"')
        ->assertSee('Qué lo dispara')
        ->assertSee($dispatch->trigger)
        ->assertSee($dispatch->recipients)
        ->assertSee($dispatch->whenOff)
        ->assertSee($dispatch->rules[0])
        ->assertSee('Nunca')
        ->assertSee('Sin cambios: apagado desde el inicio')
        ->assertSee($dispatch->schedule);
});

it('el drawer dice quién cambió el interruptor y la llave abierta no se puede cambiar desde el navegador', function () {
    $dispatch = $this->registry->get('core.access_invitation');
    $admin = $this->admin;

    $page = Livewire::actingAs($admin)->test('core::pages.mail-and-queues')
        ->call('showTab', 'dispatches')
        ->call('toggle', $dispatch->key, true)
        ->call('openInfo', $dispatch->key)
        ->assertSee('Lo cambió '.$admin->name);

    expect(fn () => $page->set('infoKey', 'core.mail_test'))->toThrow(Exception::class);

    $page->call('openInfo', 'core.inventado')->assertNotFound();
});

it('filtra por texto, tipo y encendido', function () {
    $first = $this->registry->get('core.access_invitation');
    $scheduled = $this->registry->get('staffing.selection_turn_starting');
    mailDispatchOn($first->key);

    Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->call('showTab', 'dispatches')
        ->set('dispatchSearch', 'INVITACIÓN DE ACCESO')
        ->assertSee($first->name)
        ->assertDontSee($scheduled->name)
        ->set('dispatchSearch', 'invitacion de acceso')
        ->assertSee($first->name)
        ->set('dispatchSearch', '')
        ->set('dispatchKind', 'scheduled')
        ->assertSee($scheduled->name)
        ->assertDontSee($first->name)
        ->set('dispatchKind', '')
        ->set('dispatchState', 'on')
        ->assertSee($first->name)
        ->assertDontSee($scheduled->name)
        ->set('dispatchSearch', 'zzzz')
        ->assertSee('Ningún envío coincide con la búsqueda.');
});

it('el último envío y el conteo de 30 días salen de mail_log.dispatch', function () {
    $key = 'core.access_invitation';
    MailLog::factory()->create(['dispatch' => $key, 'sent_at' => now()->subDays(2)]);
    MailLog::factory()->create(['dispatch' => $key, 'sent_at' => now()->subDays(10)]);
    MailLog::factory()->create(['dispatch' => $key, 'sent_at' => now()->subDays(45)]);
    MailLog::factory()->failed()->create(['dispatch' => $key, 'sent_at' => now()->subHour()]);
    MailLog::factory()->create(['dispatch' => 'core.mail_test', 'sent_at' => now()]);

    $rows = collect(app(MailDispatchesQuery::class)->forTable())->flatten(1)->keyBy(fn (array $row): string => $row['dispatch']->key);

    expect($rows[$key]['sentLast30Days'])->toBe(2)
        ->and($rows[$key]['lastSentAt']->isSameDay(now()->subDays(2)))->toBeTrue()
        ->and($rows['staffing.selection_turn_starting']['lastSentAt'])->toBeNull()
        ->and($rows['staffing.selection_turn_starting']['sentLast30Days'])->toBe(0);

    Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->call('showTab', 'dispatches')
        ->assertSee('2 en 30 días');
});

it('arma la lista con consultas fijas, no una por envío', function () {
    DB::enableQueryLog();
    app(MailDispatchesQuery::class)->forTable();

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(2);
});

it('dos pantallas viejas que piden el mismo estado no se lo revierten una a la otra', function () {
    $key = 'core.access_invitation';
    $first = Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')->call('showTab', 'dispatches');
    $second = Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')->call('showTab', 'dispatches');

    $first->call('toggle', $key, true);
    $second->call('toggle', $key, true);

    expect(MailDispatchState::query()->where('key', $key)->value('enabled'))->toBeTrue();

    $second->call('toggle', $key, false);

    expect(MailDispatchState::query()->where('key', $key)->value('enabled'))->toBeFalse();
});

it('el drawer muestra el asunto de ejemplo como texto entre comillas', function () {
    $dispatch = collect($this->registry->all())->first(fn ($d) => $d->subject !== null);

    Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->call('showTab', 'dispatches')
        ->call('openInfo', $dispatch->key)
        ->assertSee('«'.$dispatch->subject.'»');
});

it('ningún texto declarado de los envíos lleva marcas de markdown', function () {
    foreach ($this->registry->all() as $d) {
        foreach ([$d->name, $d->trigger, $d->recipients, $d->whenOff, $d->subject, $d->schedule, ...$d->buttons] as $text) {
            expect((string) $text)->not->toContain('`')->not->toContain('**');
        }
    }
});

it('encender o apagar un envío que ya estaba así avisa que no cambió nada, no «Encendiste»', function () {
    $dispatch = $this->registry->get('core.access_invitation');
    mailDispatchOn($dispatch->key);

    $page = Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->call('showTab', 'dispatches')
        ->call('toggle', $dispatch->key, true);

    expect(lastToastOf($page)['title'])->toBe('El envío «'.$dispatch->name.'» ya estaba encendido');

    $page = Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->call('showTab', 'dispatches')
        ->call('toggle', 'core.mail_test', false);

    expect(lastToastOf($page)['title'])->toBe('El envío «'.$this->registry->get('core.mail_test')->name.'» ya estaba apagado');
});

it('la pestaña Correos filtra por envío, el filtro se queda en la sesión y «N en 30 días» de Envíos lo aplica', function () {
    MailLog::factory()->create(['to' => 'uno@cdjuarez.tecnm.mx', 'dispatch' => 'core.access_invitation', 'sent_at' => now()]);
    MailLog::factory()->create(['to' => 'dos@cdjuarez.tecnm.mx', 'dispatch' => 'core.mail_test', 'sent_at' => now()]);
    MailLog::factory()->create(['to' => 'tres@cdjuarez.tecnm.mx', 'dispatch' => null, 'sent_at' => now()]);

    Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->assertSee('uno@cdjuarez.tecnm.mx')->assertSee('dos@cdjuarez.tecnm.mx')->assertSee('tres@cdjuarez.tecnm.mx')
        ->set('dispatchFilter', 'core.mail_test')
        ->assertSee('dos@cdjuarez.tecnm.mx')->assertDontSee('uno@cdjuarez.tecnm.mx')->assertDontSee('tres@cdjuarez.tecnm.mx');

    // Persistido en la sesión: una pantalla nueva sigue filtrada.
    Livewire::actingAs($this->admin)->test('core::pages.mail-and-queues')
        ->assertSet('dispatchFilter', 'core.mail_test')
        ->call('showTab', 'dispatches')
        ->call('showMailOf', 'core.access_invitation')
        ->assertSet('tab', 'mail')
        ->assertSee('uno@cdjuarez.tecnm.mx')->assertDontSee('dos@cdjuarez.tecnm.mx')
        ->call('showMailOf', 'core.no_declarado')
        ->assertNotFound();
});
