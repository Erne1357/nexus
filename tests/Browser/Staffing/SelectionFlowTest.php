<?php

use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\RoleAssignment;
use App\Modules\Faculty\Models\Teacher;
use App\Modules\Scheduling\Models\GroupSession;
use App\Modules\Staffing\Enums\SelectionEntryStatus;
use Carbon\CarbonImmutable;
use Tests\Support\Staffing\SelectionWorld;

/*
| Flujo de la orden de selección en el navegador (tarea 1.33): con la selección publicada, el docente en turno abre la
| oferta, busca el salón en la pestaña Lista, toma el grupo con él y termina su carga; el docente siguiente ve el grupo tomado.
| Son dos pruebas, cada una con su sesión. Nombres ficticios.
*/

function selectionFlowTeacher(Teacher $teacher, string $username): void
{
    RoleAssignment::factory()->for($teacher->user)->create(['role' => Role::Docente]);
    $teacher->user->update(['username' => $username]);
}

it('el docente en su turno busca el salón, toma grupo y salón y termina su carga', function () {
    $world = SelectionWorld::create();
    $uno = $world->teacher(base: 5, name: 'Docente Uno');
    selectionFlowTeacher($uno, 'docente.uno');
    $group = $world->group('A', [[1, '09:00', '10:00'], [3, '09:00', '10:00']]);
    $room = $world->room('A1');
    $other = $world->room('B7');

    visit(route('login', absolute: false))
        ->fill('username', 'docente.uno')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate('/mi-espacio/oferta')
        ->assertSee('Es tu turno')
        ->click('[data-testid="selection-card-'.$group->id.'"]')
        ->assertVisible('[data-testid="selection-rooms"]')
        // El buscador filtra la lista de salones en el navegador.
        ->type('[data-testid="selection-room-search"]', 'b7')
        ->assertMissing('input[name="selection-room"][value="'.$room->id.'"]')
        ->assertVisible('input[name="selection-room"][value="'.$other->id.'"]')
        ->type('[data-testid="selection-room-search"]', 'zz')
        ->assertVisible('[data-testid="selection-room-search-empty"]')
        ->type('[data-testid="selection-room-search"]', '')
        ->click('input[name="selection-room"][value="'.$room->id.'"]')
        ->click('[data-testid="selection-take"]')
        ->assertVisible('[data-testid="selection-finish"]')
        ->click('[data-testid="selection-finish"]')
        ->assertVisible('[data-testid="selection-finish-confirm"]')
        ->click('[data-testid="selection-finish-confirm"]')
        ->waitForText('Terminaste tu carga')
        ->assertNoJavaScriptErrors();

    expect($group->fresh()->teacher_id)->toBe($uno->id)
        ->and($world->entryOf($uno)->status)->not->toBe(SelectionEntryStatus::Waiting);
});

it('a 390 px, el docente sin grupos abre su turno en «Todos los grupos» con los tres filtros a la vista, la franja de 180 px o menos y una ficha libre debajo, y la toma sin que se vaya', function () {
    $world = SelectionWorld::create();
    $uno = $world->teacher(base: 5, name: 'Docente Uno');
    selectionFlowTeacher($uno, 'docente.uno');
    $group = $world->group('A', [[1, '09:00', '10:00'], [3, '09:00', '10:00']]);
    $room = $world->room('A1');
    $box = fn (string $selector): string => "document.querySelector('{$selector}').getBoundingClientRect()";
    $bar = $box('[data-testid="selection-turn-bar"]');
    $card = $box('[data-testid="selection-card-'.$group->id.'"]');
    $subject = $box('[data-testid="selection-card-'.$group->id.'"] .line-clamp-2');

    visit(route('login', absolute: false))
        ->resize(390, 844)
        ->fill('username', 'docente.uno')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate('/mi-espacio/oferta')
        ->assertSee('Es tu turno')
        ->assertSee('Tu turno termina a las')
        ->assertAttribute('[data-testid="selection-picks-todos"]', 'aria-pressed', 'true')
        // Los tres filtros caben a lo ancho, sin desplazar su caja.
        ->assertScript("[...document.querySelectorAll('[data-testid=\"selection-picks\"] button')].every((chip) => { const r = chip.getBoundingClientRect(); return r.left >= 0 && r.right <= document.documentElement.clientWidth }) && document.querySelectorAll('[data-testid=\"selection-picks\"] button').length === 3")
        ->assertScript("(() => { const box = document.querySelector('[data-testid=\"selection-picks\"]').parentElement; return box.scrollWidth <= box.clientWidth })()")
        ->assertScript("{$bar}.height <= 180")
        // El primer renglón de hora y la materia de la ficha libre se ven al abrir, debajo de la franja.
        ->assertScript("document.querySelector('[data-testid^=\"selection-strip-\"]').getBoundingClientRect().bottom <= window.innerHeight")
        ->assertScript("{$card}.top >= {$bar}.bottom && {$subject}.bottom <= window.innerHeight")
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->screenshot(filename: 'oferta-seleccion-turno-390')
        ->resize(1280, 900)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->screenshot(filename: 'oferta-seleccion-turno-1280')
        ->resize(390, 844)
        ->click('[data-testid="selection-card-'.$group->id.'"]')
        ->assertVisible('[data-testid="selection-rooms"]')
        ->click('input[name="selection-room"][value="'.$room->id.'"]')
        ->click('[data-testid="selection-take"]')
        ->waitForText('Tomaste')
        // Tomar el primer grupo no cambia el filtro y su ficha sigue a la vista, ya como suya.
        ->assertAttribute('[data-testid="selection-picks-todos"]', 'aria-pressed', 'true')
        ->assertVisible('[data-testid="selection-card-'.$group->id.'"] [data-assigned-mark="mine"]')
        // En el cajón de su grupo, «Eliminar selección» cabe entero en 390 px y la página no se desborda.
        ->click('[data-testid="selection-card-'.$group->id.'"]')
        ->assertVisible('[data-testid="selection-release"]')
        ->assertSeeIn('[data-testid="selection-release"]', 'Eliminar selección')
        ->assertScript("(() => { const r = document.querySelector('[data-testid=\"selection-release\"]').getBoundingClientRect(); return r.left >= 0 && r.right <= document.documentElement.clientWidth })()")
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->screenshot(filename: 'oferta-seleccion-cajon-propio-390')
        ->assertNoJavaScriptErrors();

    expect($group->fresh()->teacher_id)->toBe($uno->id);
});

it('a 390 px, con más horas que su margen, la franja de su turno sigue en 180 px o menos', function () {
    $world = SelectionWorld::create();
    $uno = $world->teacher(base: 5, name: 'Docente Uno');
    selectionFlowTeacher($uno, 'docente.uno');
    $world->group('A', [[1, '09:00', '10:00']], attributes: ['teacher_id' => $uno->id]);
    $world->group('B', [[2, '09:00', '10:00']], attributes: ['teacher_id' => $uno->id]);

    visit(route('login', absolute: false))
        ->resize(390, 844)
        ->fill('username', 'docente.uno')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate('/mi-espacio/oferta')
        ->assertSee('Pasas tu margen por 3 h: honorarios por autorizar')
        ->assertScript("document.querySelector('[data-testid=\"selection-turn-bar\"]').getBoundingClientRect().height <= 180")
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->screenshot(filename: 'oferta-seleccion-margen-390')
        ->assertNoJavaScriptErrors();
});

it('LV-01: en su turno, a 1280 y 390 px y en el tema oscuro, el docente ve la señalética y distingue su grupo, el de otro docente, el que se empalma y el libre', function () {
    $world = SelectionWorld::create();
    $uno = $world->teacher(base: 5, name: 'Docente Uno');
    $dos = $world->teacher(base: 5, slotStartsAt: CarbonImmutable::now()->addMinutes(25), position: 2, name: 'Docente Dos');
    selectionFlowTeacher($uno, 'docente.uno');
    $own = $world->group('A', [[1, '09:00', '10:00'], [3, '09:00', '10:00']], attributes: ['teacher_id' => $uno->id]);
    $theirs = $world->group('B', [[2, '09:00', '10:00']], attributes: ['teacher_id' => $dos->id]);
    $world->group('C', [[1, '09:00', '10:00']]);
    $world->group('D', [[4, '09:00', '10:00']]);
    $states = "[...document.querySelectorAll('[data-testid=\"selection-timetable\"] [data-state]')].map((card) => card.dataset.state).sort().join()";
    $noOverflow = 'document.documentElement.scrollWidth <= document.documentElement.clientWidth';
    // Las peticiones de Livewire que ya salieron: el refresco de cada 5 s es una más.
    $updates = "performance.getEntriesByType('resource').filter((entry) => entry.initiatorType === 'fetch' && entry.name.includes('/update')).length";

    $page = visit(route('login', absolute: false))
        ->resize(1280, 900)
        ->fill('username', 'docente.uno')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate('/mi-espacio/oferta?grupos=todos')
        ->assertSee('Es tu turno')
        ->assertVisible('[data-testid="selection-legend"]')
        ->assertSee('Significado de los colores')
        ->assertScript($states, 'clash,free,mine,taken')
        ->assertScript($noOverflow)
        ->screenshot(filename: 'oferta-seleccion-estados-1280')
        // El cajón dice lo mismo que la ficha: el grupo de otro docente en azul, el suyo con «Tu grupo».
        ->click('[data-testid="selection-card-'.$theirs->id.'"]')
        ->assertVisible('[data-testid="selection-owner"]')
        ->assertSeeIn('[data-testid="selection-owner"]', 'Asignada')
        ->assertAttributeContains('[data-testid="selection-owner"]', 'class', 'bg-info/45')
        ->screenshot(filename: 'oferta-seleccion-cajon-otro-1280')
        ->click('[data-testid="selection-group-panel"] [aria-label="Cerrar el panel"]')
        ->click('[data-testid="selection-card-'.$own->id.'"]')
        ->assertVisible('[data-testid="selection-mine"]')
        ->assertSeeIn('[data-testid="selection-mine"]', 'Tu grupo')
        ->screenshot(filename: 'oferta-seleccion-cajon-propio-1280')
        ->click('[data-testid="selection-group-panel"] [aria-label="Cerrar el panel"]')
        ->resize(390, 844)
        // En celular la señalética va plegada tras su botón de 24 px, que se toca en 44 px (sigue 20 px hacia abajo), y se
        // abre con él; el refresco de cada 5 s no la vuelve a plegar.
        ->assertVisible('[data-testid="selection-legend-toggle"]')
        ->assertMissing('#selection-legend-list')
        ->screenshot(filename: 'oferta-seleccion-plegada-390')
        ->assertScript("(() => { const r = document.querySelector('[data-testid=\"selection-legend-toggle\"]').getBoundingClientRect(); return r.height + 20 >= 44 && document.elementFromPoint(r.left + r.width / 2, r.bottom + 18)?.closest('[data-testid=\"selection-legend-toggle\"]') !== null })()")
        ->click('[data-testid="selection-legend-toggle"]')
        ->assertVisible('#selection-legend-list')
        // Abierta, el botón ya no se extiende sobre el primer renglón: lo que hay 18 px debajo no es el botón.
        ->assertScript("(() => { const r = document.querySelector('[data-testid=\"selection-legend-toggle\"]').getBoundingClientRect(); return document.elementFromPoint(r.left + r.width / 2, r.bottom + 18)?.closest('[data-testid=\"selection-legend-toggle\"]') === null })()");

    // Se espera a que el refresco de cada 5 s haya salido de verdad (hasta unos 15 s), no un tiempo fijo.
    $before = $page->script($updates);

    for ($waited = 0; $waited < 15 && $page->script($updates) <= $before; $waited++) {
        $page->wait(1);
    }

    $page->assertScript("{$updates} > {$before}")
        ->assertVisible('#selection-legend-list')
        ->assertAttribute('[data-testid="selection-legend-toggle"]', 'aria-expanded', 'true')
        ->assertScript($states, 'clash,free,mine,taken')
        ->assertScript($noOverflow)
        ->screenshot(filename: 'oferta-seleccion-estados-390')
        ->resize(1280, 900);

    $page->script("document.documentElement.dataset.theme = 'nexus-dark'");
    $page->assertScript($noOverflow)
        ->screenshot(filename: 'oferta-seleccion-estados-oscuro-1280')
        ->assertNoJavaScriptErrors();
});

it('SEL-30: el administrador abre «Turnos del día» y da más tiempo a un turno; ve su fin nuevo, el siguiente no se mueve, el cajón sobrevive al refresco y no hay desborde a 390 px', function () {
    $world = SelectionWorld::create();
    $world->selection->update(['starts_at' => CarbonImmutable::now()->subHour()]);
    $world->admin->update(['username' => 'admin.seleccion']);
    $uno = $world->teacher(name: 'Docente Uno');
    $dos = $world->teacher(slotStartsAt: CarbonImmutable::now()->addMinutes(25), position: 2, name: 'Docente Dos');
    $entry = $world->entryOf($uno);
    $next = $world->entryOf($dos);
    $endsAt = $entry->slot_ends_at->addMinutes(15)->setTimezone(config('app.timezone'))->format('H:i');

    visit(route('login', absolute: false))
        ->fill('username', 'admin.seleccion')
        ->fill('password', 'password')
        ->press('Entrar')
        ->navigate(route('staffing.selection.admin', absolute: false).'?seleccion='.$world->selection->id)
        ->click('[data-testid="tab-day"]')
        ->waitForText('En su turno')
        ->click('[data-testid="day-extend-'.$entry->id.'"]')
        ->waitForText('Otros minutos')
        ->fill('[data-testid="extend-turn-minutes"]', '15')
        // Pasa un refresco (wire:poll.10s): el cajón sigue abierto y conserva lo escrito.
        ->wait(11)
        ->assertVisible('[data-testid="extend-turn-save"]')
        ->assertValue('[data-testid="extend-turn-minutes"]', '15')
        ->click('[data-testid="extend-turn-save"]')
        ->waitForText('Turno alargado')
        ->assertSee($endsAt)
        ->screenshot(filename: 'selection-day-desktop')
        ->resize(390, 844)
        ->screenshot(filename: 'selection-day-390')
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth')
        ->assertNoJavaScriptErrors();

    expect($world->entryOf($uno)->slot_ends_at->equalTo($entry->slot_ends_at->addMinutes(15)))->toBeTrue()
        ->and($world->entryOf($dos)->slot_starts_at->equalTo($next->slot_starts_at))->toBeTrue()
        ->and($world->entryOf($dos)->slot_ends_at->equalTo($next->slot_ends_at))->toBeTrue();
});

it('el docente siguiente ve el grupo tomado por el anterior', function () {
    $world = SelectionWorld::create();
    $uno = $world->teacher(base: 5, name: 'Docente Uno');
    $dos = $world->teacher(base: 5, slotStartsAt: CarbonImmutable::now()->addMinutes(25), position: 2, name: 'Docente Dos');
    selectionFlowTeacher($uno, 'docente.uno');
    selectionFlowTeacher($dos, 'docente.dos');
    $group = $world->group('A', [[1, '09:00', '10:00'], [3, '09:00', '10:00']]);
    $room = $world->room('A1');
    $group->update(['teacher_id' => $uno->id]);
    GroupSession::query()->where('group_id', $group->id)->update(['room_id' => $room->id]);

    visit(route('login', absolute: false))
        ->fill('username', 'docente.dos')
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs('/mi-puesto')
        ->navigate('/mi-espacio/oferta')
        ->assertSee('En turno: Docente Uno')
        ->assertSee('Docente Uno')
        // Sin grupos abre en «Todos los grupos», con el grupo tomado a la vista.
        ->assertAttribute('[data-testid="selection-picks-todos"]', 'aria-pressed', 'true')
        ->assertVisible('[data-testid="selection-card-'.$group->id.'"]')
        ->assertNoJavaScriptErrors();
});
