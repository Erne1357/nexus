<?php

namespace App\Modules\Facilities\Support;

use App\Modules\Facilities\Enums\MapElementKind;

/**
 * Elemento del mapa tal como llega a la capa de datos: tipo, llave estable y geometría en pares [lat, lng].
 */
final readonly class MapElementData
{
    /**
     * @param  list<array{0: float, 1: float}>  $points  pares [lat, lng]
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(
        public MapElementKind $kind,
        public string $key,
        public ?string $name = null,
        public ?string $buildingKey = null,
        public ?int $floor = null,
        public ?string $parentKey = null,
        public array $points = [],
        public array $attributes = [],
        public ?string $id = null,
    ) {}
}
