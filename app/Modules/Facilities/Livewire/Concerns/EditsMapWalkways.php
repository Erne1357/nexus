<?php

namespace App\Modules\Facilities\Livewire\Concerns;

use App\Modules\Facilities\Models\MapElement;

/**
 * La pestaña Andadores del formulario del editor del mapa (`facilities::components.map-element-form`, MP-06): todo lo
 * que esa pestaña sabe está aquí, en `walkwaysTab()`, con la forma que el componente describe en su `tab()`.
 *
 * Un andador es una línea de 2 a 60 puntos con su ancho en metros (por omisión 3; la regla de 0.5 a 20 m es de la
 * Action). No tiene nombre —en la lista sale con su tipo y el número de su llave—, ni foto, ni catálogo.
 *
 * Usa del componente `form`, `plainSave()`.
 */
trait EditsMapWalkways
{
    /**
     * @return array<string, mixed> lo que describe `tab()` en el componente
     */
    private function walkwaysTab(): array
    {
        return [
            'view' => 'walkway',
            'photo' => false,
            'hideable' => fn (): bool => true,
            'fields' => [],
            'attributes' => ['width'],
            'errors' => [],
            'load' => $this->loadWalkway(...),
            'rules' => fn (): array => ['form.width' => ['required', 'numeric']],
            'options' => fn (): array => [],
            'data' => fn (): array => ['attributes' => ['width' => $this->form['width']]],
            'save' => $this->plainSave(),
        ];
    }

    /**
     * Un alta abre con el ancho por omisión, 3 m; un andador que ya existe trae el suyo (el componente lo lee de `attributes`).
     */
    private function loadWalkway(?MapElement $element): void
    {
        if ($element === null) {
            $this->form['width'] = 3;
        }
    }
}
