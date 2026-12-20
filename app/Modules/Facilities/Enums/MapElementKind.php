<?php

namespace App\Modules\Facilities\Enums;

use ValueError;

/**
 * Tipo de elemento del mapa del campus. El código numérico (legacyCode) es el que ya usa el visor de ubicaTec en piso0.json
 * y se conserva para leer la geometría existente.
 */
enum MapElementKind: string
{
    case Terrain = 'terrain';
    case Building = 'building';
    case Classroom = 'classroom';
    case Laboratory = 'laboratory';
    case Office = 'office';
    case Restroom = 'restroom';
    case RestroomMen = 'restroom_men';
    case RestroomWomen = 'restroom_women';
    case Stairs = 'stairs';
    case Elevator = 'elevator';
    case Hallway = 'hallway';
    case Storage = 'storage';
    case Shop = 'shop';
    case Lounge = 'lounge';
    case Parking = 'parking';
    case Court = 'court';
    case Green = 'green';
    case CommonArea = 'common_area';
    case Entrance = 'entrance';
    case Walkway = 'walkway';
    case StallRow = 'stall_row';
    case Planter = 'planter';
    case Tree = 'tree';

    public function label(): string
    {
        return match ($this) {
            self::Terrain => 'Terreno del campus',
            self::Building => 'Edificio',
            self::Classroom => 'Salón',
            self::Laboratory => 'Laboratorio',
            self::Office => 'Oficina',
            self::Restroom => 'Baños',
            self::RestroomMen => 'Baños hombres',
            self::RestroomWomen => 'Baños mujeres',
            self::Stairs => 'Escalera',
            self::Elevator => 'Elevador',
            self::Hallway => 'Pasillo',
            self::Storage => 'Bodega',
            self::Shop => 'Punto de venta',
            self::Lounge => 'Área de descanso',
            self::Parking => 'Estacionamiento',
            self::Court => 'Cancha',
            self::Green => 'Área verde',
            self::CommonArea => 'Área común',
            self::Entrance => 'Entrada',
            self::Walkway => 'Andador',
            self::StallRow => 'Fila de cajones',
            self::Planter => 'Jardinera',
            self::Tree => 'Árbol',
        };
    }

    /**
     * Código numérico del visor actual; null si el tipo no existía en él.
     */
    public function legacyCode(): ?int
    {
        return match ($this) {
            self::Building => 0,
            self::Stairs => 2,
            self::Classroom => 3,
            self::Hallway => 4,
            self::Restroom => 5,
            self::Office => 6,
            self::Parking => 7,
            self::RestroomMen => 8,
            self::RestroomWomen => 9,
            self::Elevator => 10,
            self::Shop => 11,
            self::Laboratory => 12,
            self::Lounge => 13,
            self::Storage => 14,
            self::Court => 15,
            self::CommonArea => 16,
            self::Terrain, self::Green, self::Entrance, self::Walkway, self::StallRow, self::Planter, self::Tree => null,
        };
    }

    /**
     * Tipo a partir del código numérico del visor.
     *
     * @throws ValueError si ningún tipo usa ese código
     */
    public static function fromLegacyCode(int $code): self
    {
        foreach (self::cases() as $kind) {
            if ($kind->legacyCode() === $code) {
                return $kind;
            }
        }

        throw new ValueError("Código de elemento del mapa inexistente: {$code}");
    }

    public function shape(): MapShape
    {
        return match ($this) {
            self::Entrance, self::Tree => MapShape::Point,
            self::Walkway => MapShape::Line,
            self::StallRow => MapShape::Segment,
            default => MapShape::Polygon,
        };
    }

    /**
     * Si el elemento vive dentro de un edificio y piso (exige ambos).
     */
    public function isInterior(): bool
    {
        return match ($this) {
            self::Classroom, self::Laboratory, self::Office, self::Restroom, self::RestroomMen,
            self::RestroomWomen, self::Stairs, self::Elevator, self::Hallway, self::Storage,
            self::Shop, self::Lounge => true,
            default => false,
        };
    }

    /**
     * Los tipos que pueden ir dentro de un edificio, en un piso: los interiores y, cuando llevan edificio, el
     * estacionamiento y la cancha (MP-08). Son los de la pestaña Espacios del editor del mapa.
     *
     * @return list<self>
     */
    public static function insideBuilding(): array
    {
        return [...array_values(array_filter(self::cases(), fn (self $kind): bool => $kind->isInterior())), self::Parking, self::Court];
    }

    /**
     * Si lleva salón del catálogo de Facilities: salones y laboratorios.
     */
    public function hasCatalogRoom(): bool
    {
        return match ($this) {
            self::Classroom, self::Laboratory => true,
            default => false,
        };
    }

    /**
     * Si el editor puede eliminarlo (MP-07): no el terreno ni el edificio; la entrada sí; lo demás, solo si no es de un
     * edificio (un espacio se liga a los catálogos, MP-09).
     */
    public function deletable(?string $buildingId): bool
    {
        return match ($this) {
            self::Terrain, self::Building => false,
            self::Entrance => true,
            default => $buildingId === null,
        };
    }

    /**
     * Si el admin lo traza en el visor, punto por punto, en vez de solo teclear sus coordenadas.
     */
    public function isDrawn(): bool
    {
        return match ($this) {
            self::Walkway, self::StallRow, self::Green, self::Parking, self::Planter, self::CommonArea => true,
            default => false,
        };
    }
}
