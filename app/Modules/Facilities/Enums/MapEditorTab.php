<?php

namespace App\Modules\Facilities\Enums;

/**
 * Las pestañas del editor del mapa (MP-06) y lo que cada una dice de sí misma, escrito una sola vez para la página y
 * para el formulario: su etiqueta, los tipos que lista y edita, si van dentro de un edificio y el botón de su alta. El
 * valor es el que viaja en la dirección (`?tab=`).
 */
enum MapEditorTab: string
{
    case Buildings = 'buildings';
    case Spaces = 'spaces';
    case Entrances = 'entrances';
    case Walkways = 'walkways';
    case Areas = 'areas';
    case Parkings = 'parkings';

    public function label(): string
    {
        return match ($this) {
            self::Buildings => 'Edificios',
            self::Spaces => 'Espacios',
            self::Entrances => 'Entradas',
            self::Walkways => 'Andadores',
            self::Areas => 'Áreas',
            self::Parkings => 'Estacionamientos',
        };
    }

    /**
     * Los tipos de la pestaña; en Áreas el terreno del campus va primero y no se da de alta.
     *
     * @return list<MapElementKind>
     */
    public function kinds(): array
    {
        return match ($this) {
            self::Buildings => [MapElementKind::Building],
            self::Spaces => MapElementKind::insideBuilding(),
            self::Entrances => [MapElementKind::Entrance],
            self::Walkways => [MapElementKind::Walkway],
            self::Areas => [MapElementKind::Terrain, MapElementKind::Parking, MapElementKind::Court, MapElementKind::Green],
            self::Parkings => [MapElementKind::StallRow],
        };
    }

    /**
     * Si lo que lista va dentro de un edificio (true), afuera (false) o da igual (null).
     */
    public function inBuilding(): ?bool
    {
        return match ($this) {
            self::Spaces => true,
            self::Areas => false,
            default => null,
        };
    }

    /**
     * Si un elemento de ese tipo, dentro de un edificio o afuera, es de la pestaña: lo que su formulario abre y lo que un
     * toque en el visor elige.
     */
    public function holds(MapElementKind $kind, bool $inBuilding): bool
    {
        return in_array($kind, $this->kinds(), true) && in_array($this->inBuilding(), [null, $inBuilding], true);
    }

    /**
     * El botón y el encabezado de un alta; null en la pestaña que todavía no se edita.
     */
    public function newLabel(): ?string
    {
        return match ($this) {
            self::Buildings => 'Nuevo edificio',
            self::Spaces => 'Nuevo espacio',
            self::Entrances => 'Nueva entrada',
            self::Walkways => 'Nuevo andador',
            self::Areas => 'Nueva área',
            self::Parkings => null,
        };
    }
}
