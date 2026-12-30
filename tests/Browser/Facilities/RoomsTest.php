<?php

use App\Modules\Academic\Models\Department;
use App\Modules\Core\Enums\Role;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Models\User;
use App\Modules\Facilities\Enums\RoomType;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\Room;

/*
| Salones en el navegador: la Subdirección de C2 (su único campus, así que es el activo) entra por el
| menú, da de alta un salón, lo edita y le agrega un bloqueo en el panel lateral; un coordinador no ve la
| entrada. Salones es de Administración › Catálogos: se llega abriendo el menú con la liebre.
*/

beforeEach(function () {
    $this->c2 = Campus::factory()->create(['code' => 'C2', 'name' => 'Campus II']);
    $this->edificio = Building::factory()->for($this->c2)->create(['code' => 'A', 'name' => 'Edificio A']);
    Room::factory()->for($this->edificio)->create(['code' => 'A-101']);

    User::factory()->withRole(Role::Subdireccion, ['campus_id' => $this->c2->id])->create(['username' => 'subdireccion', 'name' => 'Sara Subdirección']);
    User::factory()->withRole(Role::Coordinador, ['campus_id' => $this->c2->id, 'career_id' => careerKey(20)])->create(['username' => '19110001', 'name' => 'Carlos Coordinador']);
});

function signInToRooms(string $username)
{
    return visit(route('login', absolute: false))
        ->fill('username', $username)
        ->fill('password', 'password')
        ->press('Entrar')
        ->assertPathIs($username === 'admin' ? '/' : '/mi-puesto')
        ->assertScript('window.Alpine?.$data(document.body).menuOpen === false');
}

it('la subdirección de C2 da de alta un salón, lo edita y le agrega un bloqueo desde la UI', function () {
    $page = signInToRooms('subdireccion')
        ->click('@hare')
        ->click('#nexus-menu a[data-label="Salones"]')
        ->assertPathIs(route('facilities.rooms', absolute: false))
        ->assertSee('A-101')
        ->press('Nuevo salón')
        ->select('building_id', $this->edificio->id)
        ->fill('code', 'a-102')
        ->select('type', 'laboratorio')
        ->fill('capacity', '24')
        ->fill('features', 'Proyector, Pizarrón')
        ->press('Guardar')
        ->waitForText('Salón creado')
        ->assertSee('A-102')
        ->assertNoJavaScriptErrors();

    expect(Room::where('code', 'A-102')->sole())->type->toBe(RoomType::Laboratorio)->capacity->toBe(24)->features->toBe(['Proyector', 'Pizarrón']);

    $page->click('@edit-A-102')
        ->assertValue('code', 'A-102')
        ->fill('capacity', '28')
        ->press('Guardar')
        ->waitForText('Salón actualizado')
        ->assertNoJavaScriptErrors();

    expect(Room::where('code', 'A-102')->sole()->capacity)->toBe(28);

    $page->click('table [aria-label="Acciones de A-102"]')
        ->click('@blocks-A-102')
        ->waitForText('Bloqueos de')
        ->select('day', '2')
        ->fill('starts_at', '09:00')
        ->fill('ends_at', '11:00')
        ->fill('reason', 'Mantenimiento')
        ->press('Agregar bloqueo')
        ->waitForText('Bloqueo agregado')
        ->assertSee('09:00 a 11:00')
        ->assertNoJavaScriptErrors();

    expect(Room::where('code', 'A-102')->sole()->blocks()->count())->toBe(1);
});

it('un coordinador no ve la opción Salones en el menú', function () {
    signInToRooms('19110001')
        ->assertDontSee('Salones')
        ->assertNoJavaScriptErrors();
});

it('a 1440 px la búsqueda, los cuatro filtros y la acción de Salones caben en un renglón sin cortar textos', function () {
    signInToRooms('subdireccion')
        ->resize(1440, 900)
        ->navigate(route('facilities.rooms', absolute: false))
        ->assertScript(catalogToolbarInOneRowScript(), true)
        ->assertNoJavaScriptErrors();
});

it('con dos campus, Edificios y Salones siguen en un renglón a 1440 px con el filtro de campus sin cortar', function (string $path, string $label) {
    $c1 = Campus::factory()->create(['code' => 'C1', 'name' => 'Campus I']);
    $this->c2->update(['name' => 'Campus II']);
    User::factory()->admin()->create(['username' => 'admin', 'name' => 'Ana Admin']);

    signInToRooms('admin')
        ->resize(1440, 900)
        ->navigate($path)
        ->assertScript(catalogToolbarInOneRowScript(), true)
        ->assertScript("(() => { const select = document.querySelector('[data-testid=catalog-filters] select[aria-label={$label}]'); return select !== null && [...select.options].every((option) => option.text.length > 0) && select.scrollWidth <= select.clientWidth; })()", true)
        ->assertNoJavaScriptErrors();
})->with(['salones' => ['/salones', 'Edificio'], 'edificios' => ['/edificios', 'Campus']]);

it('la subdirección de C2 elige todos los salones de la lista y les asigna un departamento dueño (S12)', function () {
    $sistemas = Department::factory()->create(['code' => 'SIS', 'name' => 'Sistemas y Computación']);
    Room::factory()->for($this->edificio)->create(['code' => 'A-102']);

    signInToRooms('subdireccion')
        ->navigate(route('facilities.rooms', absolute: false))
        ->click('table tbody tr:first-child input[type=checkbox]')
        ->waitForText('1 elegido')
        ->click('@choose-all')
        ->waitForText('2 elegidos')
        ->click('@assign-owner')
        ->waitForText('Asignar dueño')
        ->select('bulkOwner', $sistemas->id)
        ->click('@confirm-assign-owner')
        ->waitForText('Dueño asignado')
        ->assertNoJavaScriptErrors();

    expect(Room::where('department_id', $sistemas->id)->count())->toBe(2);
});

it('la barra de selección queda pegada al pie de la ventana al elegir el primer salón (S12)', function (int $width, int $height, string $checkbox) {
    foreach (range(102, 125) as $number) {
        Room::factory()->for($this->edificio)->create(['code' => "A-{$number}"]);
    }

    signInToRooms('subdireccion')
        ->resize($width, $height)
        ->navigate(route('facilities.rooms', absolute: false))
        ->click($checkbox)
        ->waitForText('1 elegido')
        ->assertScript("(() => { const bar = document.querySelector('[data-testid=selection-bar]').getBoundingClientRect(); return bar.top >= 0 && bar.bottom <= window.innerHeight; })()", true)
        ->assertScript('document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertNoJavaScriptErrors();
})->with([
    '1440 px' => [1440, 900, 'table tbody tr:first-child input[type=checkbox]'],
    '390 px' => [390, 844, '[data-testid=select-card-A-101]'],
]);
