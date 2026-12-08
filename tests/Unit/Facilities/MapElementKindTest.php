<?php

use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Enums\MapShape;

it('conserva los códigos numéricos que ya usa el visor', function () {
    expect(MapElementKind::Building->legacyCode())->toBe(0)
        ->and(MapElementKind::fromLegacyCode(12))->toBe(MapElementKind::Laboratory)
        ->and(MapElementKind::fromLegacyCode(9))->toBe(MapElementKind::RestroomWomen)
        ->and(MapElementKind::Walkway->legacyCode())->toBeNull()
        ->and(fn () => MapElementKind::fromLegacyCode(1))->toThrow(ValueError::class);
});

it('dice la forma, si es interior y si lleva salón del catálogo', function () {
    expect(MapElementKind::Walkway->shape())->toBe(MapShape::Line)
        ->and(MapElementKind::Entrance->shape())->toBe(MapShape::Point)
        ->and(MapElementKind::StallRow->shape())->toBe(MapShape::Segment)
        ->and(MapShape::Polygon->minPoints())->toBe(3)->and(MapShape::Polygon->maxPoints())->toBe(60)
        ->and(MapShape::Line->minPoints())->toBe(2)
        ->and(MapElementKind::Stairs->isInterior())->toBeTrue()
        ->and(MapElementKind::Parking->isInterior())->toBeFalse()
        ->and(MapElementKind::Laboratory->hasCatalogRoom())->toBeTrue()
        ->and(MapElementKind::Office->hasCatalogRoom())->toBeFalse()
        ->and(MapElementKind::Terrain->label())->toBe('Terreno del campus');
});

it('MP-08: dentro de un edificio van los tipos interiores, el estacionamiento y la cancha, y nada de lo de afuera', function () {
    $inside = MapElementKind::insideBuilding();

    expect($inside)->toHaveCount(14)->toContain(MapElementKind::Classroom, MapElementKind::Lounge, MapElementKind::Parking, MapElementKind::Court)
        ->not->toContain(MapElementKind::Building, MapElementKind::Terrain, MapElementKind::Green, MapElementKind::Entrance, MapElementKind::Walkway, MapElementKind::StallRow);
});

it('la jardinera es un polígono sin código del visor que se dibuja y se puede eliminar', function () {
    expect(MapElementKind::Planter->label())->toBe('Jardinera')
        ->and(MapElementKind::Planter->legacyCode())->toBeNull()
        ->and(MapElementKind::Planter->shape())->toBe(MapShape::Polygon)
        ->and(MapElementKind::Planter->isDrawn())->toBeTrue()
        ->and(MapElementKind::Planter->deletable(null))->toBeTrue();
});
