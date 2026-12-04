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
