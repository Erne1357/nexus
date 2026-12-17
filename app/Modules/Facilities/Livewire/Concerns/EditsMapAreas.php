<?php

namespace App\Modules\Facilities\Livewire\Concerns;

use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Rules\MapElementRules;
use Illuminate\Validation\Rule;

/**
 * La pestaña Áreas del formulario del editor del mapa (`facilities::components.map-element-form`, MP-06): todo lo que
 * esa pestaña sabe está aquí, en `areasTab()`, con la forma que el componente describe en su `tab()`.
 *
 * Un área es un estacionamiento, una cancha o un área verde de afuera (nunca lleva edificio: lo de adentro es de
 * Espacios): tipo (se elige en un alta; después es de solo lectura), nombre (obligatorio; no para un área verde),
 * esquinas y, en una cancha, el deporte, también obligatorio. No lleva foto ni catálogo. El terreno del campus sale en su lista, pero su formulario solo tiene
 * las esquinas: no se da de alta otro, no se le cambia el tipo y no se oculta (sin él no hay contra qué medir).
 *
 * Usa del componente `form`, `loaded`, `elementId`, `kind()`, `changedName()`, `plainSave()` y `sportOptions()`.
 */
trait EditsMapAreas
{
    /** Los tipos que un alta ofrece: el terreno nunca. */
    private const array NEW_AREA_KINDS = [MapElementKind::Parking, MapElementKind::Court, MapElementKind::Green, MapElementKind::Planter, MapElementKind::CommonArea];

    /**
     * @return array<string, mixed> lo que describe `tab()` en el componente
     */
    private function areasTab(): array
    {
        return [
            'view' => 'area',
            'hideable' => fn (?MapElement $element): bool => $element?->kind !== MapElementKind::Terrain,
            'fields' => ['kind', 'name'],
            'attributes' => ['sport', 'height'],
            'errors' => [],
            'load' => $this->loadArea(...),
            'rules' => $this->areaRules(...),
            'options' => $this->areaOptions(...),
            'data' => $this->areaData(...),
            'save' => $this->plainSave(),
        ];
    }

    private function loadArea(?MapElement $element): void
    {
        $this->form = [...$this->form, 'kind' => $element?->kind->value ?? self::NEW_AREA_KINDS[0]->value, 'name' => $element?->name];
    }

    /**
     * El tipo del área: el elegido en un alta; en una edición, el guardado (el formulario no lo cambia).
     */
    private function areaKind(): MapElementKind
    {
        return $this->elementId === null ? $this->kind() : MapElementKind::from($this->loaded['kind']);
    }

    private function areaHasName(): bool
    {
        return ! in_array($this->areaKind(), [MapElementKind::Green, MapElementKind::Planter, MapElementKind::Terrain], true);
    }

    /**
     * Una cancha pide su deporte: sin él la publicación la dibuja como cancha de fútbol con pista, 7 m más allá de su
     * contorno.
     *
     * @return array<string, mixed>
     */
    private function areaRules(): array
    {
        return [
            'form.sport' => [$this->areaKind() === MapElementKind::Court ? 'required' : 'nullable', Rule::in(array_keys(MapElementRules::SPORTS))],
            'form.height' => ['nullable', 'numeric'],
            ...($this->elementId === null ? ['form.kind' => ['required', Rule::in(array_column(self::NEW_AREA_KINDS, 'value'))]] : []),
            ...($this->areaHasName() ? ['form.name' => ['required', 'string', 'max:255']] : []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function areaOptions(): array
    {
        $kind = $this->areaKind();

        return [
            'kindOptions' => array_map(fn (MapElementKind $option): array => ['id' => $option->value, 'name' => $option->label()], self::NEW_AREA_KINDS),
            'kindLabel' => $kind->label(),
            'isTerrain' => $kind === MapElementKind::Terrain,
            'withName' => $this->areaHasName(),
            'withSport' => $kind === MapElementKind::Court,
            'withHeight' => $kind === MapElementKind::CommonArea,
            'sportOptions' => $this->sportOptions(),
        ];
    }

    /**
     * Lo que viaja, sin las coordenadas: el nombre si el tipo lo lleva y cambió, el deporte de una cancha y la altura de un
     * área común si cambiaron.
     *
     * @return array<string, mixed>
     */
    private function areaData(): array
    {
        return ($this->areaHasName() ? $this->changedName() : [])
            + match ($this->areaKind()) {
                MapElementKind::Court => ['attributes' => $this->changed(['sport'])],
                MapElementKind::CommonArea => ['attributes' => $this->changed(['height'])],
                default => [],
            };
    }
}
