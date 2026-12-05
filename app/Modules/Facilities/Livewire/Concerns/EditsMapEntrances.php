<?php

namespace App\Modules\Facilities\Livewire\Concerns;

use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
use Illuminate\Support\Arr;

/**
 * La pestaña Entradas del formulario del editor del mapa (`facilities::components.map-element-form`, MP-06): todo lo que
 * esa pestaña sabe está aquí, en `entrancesTab()`, con la forma que el componente describe en su `tab()`.
 *
 * Una entrada es un punto sobre el borde de un edificio del mapa, a 10 m o menos de su contorno (MP-08): edificio (se
 * elige en un alta; después es de solo lectura), nombre (por omisión «Entrada») y una coordenada. No lleva foto ni
 * escribe ningún catálogo. Una entrada nace confirmada y guardarla desde el formulario manda siempre `estimated` en
 * false, aunque nada más cambie: el admin ya la vio. Por eso el formulario de una estimada lo dice arriba de «Guardar»
 * (`saveNote`); el nombre no se toca: una confirmada que se llama «Acceso estimado» la renombra el admin.
 *
 * Usa del componente `form`, `parentId`, `changedName()`, `plainSave()` y `campus()`.
 */
trait EditsMapEntrances
{
    /**
     * @return array<string, mixed> lo que describe `tab()` en el componente
     */
    private function entrancesTab(): array
    {
        return [
            'view' => 'entrance',
            'photo' => false,
            'hideable' => fn (): bool => true,
            'fields' => ['building_id', 'name'],
            // Solo para decir que es estimada: el formulario no lo edita y el guardado manda siempre false.
            'attributes' => ['estimated'],
            'errors' => [],
            'load' => $this->loadEntrance(...),
            'rules' => fn (): array => ['form.building_id' => ['required', 'string'], 'form.name' => ['nullable', 'string', 'max:255']],
            'options' => $this->entranceOptions(...),
            'data' => $this->entranceData(...),
            'save' => $this->plainSave(),
        ];
    }

    /**
     * Un alta abre con el edificio que el llamador pase (`parentId`) y el nombre «Entrada»; una entrada que ya existe, con lo suyo.
     */
    private function loadEntrance(?MapElement $element, ?int $floor): void
    {
        $this->form = [...$this->form, 'building_id' => $element?->building_id ?? $this->parentId, 'name' => $element === null ? 'Entrada' : $element->name];
    }

    /**
     * @return array<string, mixed>
     */
    private function entranceOptions(): array
    {
        $buildings = app(MapElementQuery::class)->buildingOptions($this->campus()->id);

        return [
            'buildingOptions' => $buildings,
            'buildingName' => Arr::first($buildings, fn (array $building): bool => $building['id'] === $this->form['building_id'])['name'] ?? '',
            'saveNote' => ($this->form['estimated'] ?? false) ? 'Esta entrada es estimada. Revisa su coordenada: al guardar queda confirmada, aunque no cambies nada.' : null,
        ];
    }

    /**
     * Lo que viaja, sin las coordenadas: el nombre si cambió, `estimated` en false siempre y, solo en un alta, el edificio.
     *
     * @return array<string, mixed>
     */
    private function entranceData(?MapElement $element): array
    {
        return $this->changedName() + ['attributes' => ['estimated' => false]]
            + ($element === null ? Arr::only($this->form, ['building_id']) : []);
    }
}
