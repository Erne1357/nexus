<?php

namespace App\Modules\Facilities\Livewire\Concerns;

use App\Modules\Academic\Queries\DepartmentQuery;
use App\Modules\Facilities\Actions\SaveMapBuilding;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\BuildingQuery;
use App\Modules\Facilities\Rules\BuildingRules;
use App\Modules\Facilities\Rules\MapElementRules;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * La pestaña de edificios del formulario del editor del mapa (`facilities::components.map-element-form`, MP-06): todo
 * lo que esa pestaña sabe está aquí, en `buildingsTab()`, con la forma que el componente describe en su `tab()`.
 *
 * Un edificio se guarda con su registro del catálogo (SaveMapBuilding, MP-09). La clave y el nombre del catálogo viajan
 * solo si su texto ya no es el que se abrió: un cambio hecho en Edificios con el formulario abierto no se regresa. Y
 * como guardar también escribe el catálogo de Edificios, además de MapElementPolicy pide BuildingPolicy.
 *
 * Usa del componente `form`, `changed()`, `campus()` y `authorize()`.
 */
trait EditsMapBuildings
{
    /** Las claves de departamento guardadas al abrir: se ofrecen aunque ya no estén en el catálogo. */
    #[Locked]
    public array $storedDepartments = [];

    /**
     * @return array<string, mixed> lo que describe `tab()` en el componente
     */
    private function buildingsTab(): array
    {
        $attributes = ['category', 'floors', 'height', 'description', 'phone', 'synonyms', 'departments'];

        return [
            'kinds' => [MapElementKind::Building],
            'view' => 'building',
            'new' => 'Nuevo edificio',
            'fields' => ['code', 'name'],
            'attributes' => $attributes,
            'errors' => [],
            'load' => function (?MapElement $element): void {
                $this->form['departments'] ??= [];
                $this->storedDepartments = $this->form['departments'];

                if ($element !== null) {
                    $this->form['name'] = $element->building?->name ?? $element->name;
                    $this->form['code'] = $element->building?->code;
                }
            },
            'rules' => fn (): array => [
                // Los límites de la clave y el nombre son los del catálogo de Edificios.
                'form.code' => ['required', 'string', 'max:20'],
                'form.name' => ['required', 'string', 'max:255'],
                'form.category' => ['required', Rule::in(array_keys(MapElementRules::CATEGORIES))],
                'form.floors' => ['required', 'integer'],
                'form.height' => ['nullable', 'numeric'],
                'form.description' => ['nullable', 'string'],
                'form.phone' => ['nullable', 'string'],
                'form.synonyms' => ['nullable', 'string'],
                'form.departments' => ['array'],
                'form.departments.*' => ['string'],
            ],
            'options' => fn (): array => [
                'categories' => array_map(fn (string $label, string $value): array => ['id' => $value, 'name' => $label], MapElementRules::CATEGORIES, array_keys(MapElementRules::CATEGORIES)),
                'floorOptions' => [['id' => 1, 'name' => '1 piso'], ['id' => 2, 'name' => '2 pisos']],
                'departmentOptions' => $this->buildingDepartmentOptions(),
                'photoAlt' => 'Foto del edificio',
            ],
            'data' => fn (?MapElement $element): array => ['attributes' => Arr::only($this->form, $attributes)] + $this->changed(['code', 'name']),
            'authorize' => $this->authorizeBuildingCatalog(...),
            'save' => fn (mixed ...$arguments): MapElement => app(SaveMapBuilding::class)->handle(...$arguments),
        ];
    }

    /**
     * Los departamentos activos como «clave · nombre» y, al final, los guardados que no están entre ellos.
     *
     * @return list<array{id: string, name: string}>
     */
    private function buildingDepartmentOptions(): array
    {
        $options = app(DepartmentQuery::class)->codeOptions();
        $known = array_column($options, 'id');

        foreach ($this->storedDepartments as $code) {
            if (! in_array($code, $known, true)) {
                $options[] = ['id' => $code, 'name' => "{$code} (inactivo o fuera del catálogo)"];
            }
        }

        return $options;
    }

    /**
     * Guardar un edificio también escribe el catálogo de Edificios, así que además pide su policy (MP-06, MP-09):
     * `create` sobre el campus si el guardado va a crear o restaurar un edificio, y `update` sobre el edificio ligado
     * si le va a cambiar la clave o el nombre. Lo que solo toca el mapa no pide nada del catálogo.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException si la clave o el nombre no pasan las reglas del catálogo
     */
    private function authorizeBuildingCatalog(?MapElement $element, array $data): void
    {
        $rules = app(BuildingRules::class);
        $campus = $this->campus();
        $building = $element === null ? app(BuildingQuery::class)->byCode($campus->id, $rules->normalizeCode($data['code'])) : $element->building;

        if ($element === null && ($building === null || $building->trashed())) {
            $this->authorize('create', [Building::class, $campus]);

            return;
        }

        $renames = $building !== null && (
            (isset($data['code']) && $rules->normalizeCode($data['code']) !== $building->code)
            || (isset($data['name']) && $rules->normalizeName($data['name']) !== $building->name)
        );

        if ($renames) {
            $this->authorize('update', $building);
        }
    }
}
