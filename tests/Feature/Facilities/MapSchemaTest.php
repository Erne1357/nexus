<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\MapPublication;
use App\Modules\Facilities\Models\Room;
use Illuminate\Database\UniqueConstraintViolationException;

/*
| Integridad de las tablas del editor del mapa (docs/dominio/modelo-de-datos.md, "Facilities"): `map_elements` es el
| borrador editable y `map_publications` guarda cada JSON publicado. Una violación esperada por prueba: PostgreSQL
| aborta la transacción de la prueba tras la primera.
*/

beforeEach(fn () => $this->campus = Campus::factory()->create(['code' => 'C1']));

it('guarda un elemento con sus puntos y atributos y lo liga al catálogo', function () {
    $building = MapElement::factory()->for($this->campus)->building()->create();
    $space = MapElement::factory()->for($this->campus)->space($building)->create(['kind' => MapElementKind::Classroom]);

    expect($space->fresh())->kind->toBe(MapElementKind::Classroom)->floor->toBe(1)->is_active->toBeTrue()
        ->and($space->points)->toHaveCount(4)
        ->and($space->building->is($building->building))->toBeTrue()
        ->and($building->fresh()->attributes)->toMatchArray(['floors' => 1]);
});

it('no admite dos terrenos en un campus', function () {
    MapElement::factory()->for($this->campus)->terrain()->create();

    expect(fn () => MapElement::factory()->for($this->campus)->terrain()->create())->toThrow(UniqueConstraintViolationException::class);
});

it('no admite dos elementos para un edificio', function () {
    $building = MapElement::factory()->for($this->campus)->building()->create();

    expect(fn () => MapElement::factory()->for($this->campus)->building($building->building)->create())->toThrow(UniqueConstraintViolationException::class);
});

it('no admite dos elementos para un salón', function () {
    $building = MapElement::factory()->for($this->campus)->building()->create();
    $room = Room::factory()->for($this->campus)->for($building->building)->create();
    MapElement::factory()->for($this->campus)->space($building)->create(['room_id' => $room->id]);

    expect(fn () => MapElement::factory()->for($this->campus)->space($building)->create(['room_id' => $room->id]))->toThrow(UniqueConstraintViolationException::class);
});

it('MP-05: solo una publicación está viva por campus', function () {
    MapPublication::factory()->for($this->campus)->create(['is_live' => true]);

    expect(fn () => MapPublication::factory()->for($this->campus)->create(['is_live' => true]))->toThrow(UniqueConstraintViolationException::class);
});

it('MP-05: las publicaciones que no están vivas no tienen tope', function () {
    MapPublication::factory()->for($this->campus)->create(['is_live' => true]);

    expect(MapPublication::factory()->for($this->campus)->create(['is_live' => false])->exists)->toBeTrue();
});

it('cada estado de la factory arma un elemento con los atributos del contrato', function () {
    $building = MapElement::factory()->for($this->campus)->building()->create();
    $parking = MapElement::factory()->for($this->campus)->parking()->create();
    $stallRow = MapElement::factory()->for($this->campus)->stallRow($parking)->create();
    $walkway = MapElement::factory()->for($this->campus)->walkway()->create();
    $entrance = MapElement::factory()->for($this->campus)->entrance($building)->create();
    $space = MapElement::factory()->for($this->campus)->space($building)->create();
    $loose = MapElement::factory()->building()->create();

    expect($stallRow->attributes)->toBe(['count' => 10, 'stall' => 'normal', 'side' => 'left', 'depth' => 5])
        ->and($stallRow->parent_id)->toBe($parking->id)
        ->and($walkway->attributes['width'])->toBe(3)
        ->and($entrance->attributes['estimated'])->toBeFalse()
        ->and($entrance->building_id)->toBe($building->building_id)
        ->and($space->kind)->toBe(MapElementKind::Office)
        ->and($building->attributes)->toHaveKeys(['category', 'floors'])
        ->and($loose->campus_id)->toBe($loose->building->campus_id);
});
