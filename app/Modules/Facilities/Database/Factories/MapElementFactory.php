<?php

namespace App\Modules\Facilities\Database\Factories;

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Support\MapProjection;
use Illuminate\Database\Eloquent\Factories\Attributes\UseModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Área verde de 20 × 20 m centrada en el origen del campus. La geometría se arma en metros [x, z] y se guarda como
 * pares [lat, lng]. Los estados dan formas coherentes entre sí: terreno de 600 × 600 m centrado en el origen, edificio
 * de 40 × 20 m con una esquina en [0, 0], estacionamiento de 60 × 30 m con una esquina en [100, 0].
 *
 * @extends Factory<MapElement>
 */
#[UseModel(MapElement::class)]
class MapElementFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'campus_id' => Campus::factory(),
            'kind' => MapElementKind::Green,
            'key' => fake()->unique()->bothify('el-####'),
            'name' => null,
            'building_id' => null,
            'floor' => null,
            'room_id' => null,
            'parent_id' => null,
            'points' => self::latLng([[-10, -10], [10, -10], [10, 10], [-10, 10]]),
            'attributes' => [],
            'position' => 0,
            'is_active' => true,
        ];
    }

    public function terrain(): static
    {
        return $this->state([
            'kind' => MapElementKind::Terrain,
            'key' => 'terrain',
            'points' => self::latLng([[-300, -300], [300, -300], [300, 300], [-300, 300]]),
        ]);
    }

    /**
     * Edificio de 40 × 20 m ligado a su edificio del catálogo; sin uno, crea el suyo en el campus del elemento.
     */
    public function building(?Building $building = null): static
    {
        return $this->state(function (array $attributes) use ($building): array {
            // Con `for()` campus_id ya es un id; sin él todavía es la fábrica: se crea una vez para los dos.
            $campusId = $attributes['campus_id'] instanceof Factory ? $attributes['campus_id']->create()->id : $attributes['campus_id'];
            $building ??= Building::factory()->create(['campus_id' => $campusId]);

            return [
                'campus_id' => $campusId,
                'kind' => MapElementKind::Building,
                'building_id' => $building->id,
                'key' => $building->code,
                'name' => $building->name,
                'points' => self::latLng([[0, 0], [40, 0], [40, 20], [0, 20]]),
                'attributes' => ['category' => 'Salones', 'floors' => 1],
            ];
        });
    }

    /**
     * Oficina de 6 × 8 m (un salón exige salón del catálogo, MP-09: pasa `kind` y `room_id`) dentro del edificio, en el piso dado; toma el edificio y el campus del elemento del edificio.
     */
    public function space(MapElement $building, int $floor = 1): static
    {
        return $this->state([
            'campus_id' => $building->campus_id,
            'kind' => MapElementKind::Office,
            'building_id' => $building->building_id,
            'floor' => $floor,
            'points' => self::latLng([[2, 2], [8, 2], [8, 10], [2, 10]]),
        ]);
    }

    public function parking(): static
    {
        return $this->state([
            'kind' => MapElementKind::Parking,
            'points' => self::latLng([[100, 0], [160, 0], [160, 30], [100, 30]]),
        ]);
    }

    public function planter(): static
    {
        return $this->state([
            'kind' => MapElementKind::Planter,
            'points' => self::latLng([[100, 40], [104, 40], [104, 44], [100, 44]]),
        ]);
    }

    /**
     * Árbol en [60, 10]: libre de los estados de edificio y estacionamiento.
     */
    public function tree(): static
    {
        return $this->state([
            'kind' => MapElementKind::Tree,
            'key' => fake()->unique()->bothify('tree-####'),
            'points' => self::latLng([[60, 10]]),
        ]);
    }

    public function walkway(): static
    {
        return $this->state([
            'kind' => MapElementKind::Walkway,
            'points' => self::latLng([[0, -5], [100, -5]]),
            'attributes' => ['width' => 3],
        ]);
    }

    /**
     * Entrada: un punto sobre el borde del edificio; toma el edificio y el campus del elemento del edificio.
     */
    public function entrance(MapElement $building): static
    {
        return $this->state([
            'campus_id' => $building->campus_id,
            'kind' => MapElementKind::Entrance,
            'building_id' => $building->building_id,
            'points' => self::latLng([[20, 0]]),
            'attributes' => ['estimated' => false],
        ]);
    }

    /**
     * Fila de 10 cajones de [105, 5] a [130, 5], hija del estacionamiento.
     */
    public function stallRow(MapElement $parking): static
    {
        return $this->state([
            'campus_id' => $parking->campus_id,
            'kind' => MapElementKind::StallRow,
            'parent_id' => $parking->id,
            'points' => self::latLng([[105, 5], [130, 5]]),
            'attributes' => ['count' => 10, 'stall' => 'normal', 'side' => 'left', 'depth' => 5],
        ]);
    }

    public function hidden(): static
    {
        return $this->state(['is_active' => false]);
    }

    /**
     * @param  list<array{0: float|int, 1: float|int}>  $meters
     * @return list<array{0: float, 1: float}>
     */
    private static function latLng(array $meters): array
    {
        return array_map(fn (array $point): array => (new MapProjection)->toLatLng(...$point), $meters);
    }
}
