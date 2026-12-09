<?php

namespace App\Modules\Facilities\Livewire\Concerns;

use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Rules\MapElementRules;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

/**
 * La pestaña Estacionamientos del formulario del editor del mapa (`facilities::components.map-element-form`, MP-10):
 * todo lo que esa pestaña sabe está aquí, en `stallRowsTab()`, con la forma que el componente describe en su `tab()`.
 *
 * Una fila de cajones es una línea de dos puntos (inicio y fin) dentro de un estacionamiento de afuera, con su número de
 * cajones, su tipo, su lado (visto del inicio al fin) y su fondo en metros; solo se dibuja, ningún cajón es un registro.
 * Un alta nace con lado izquierdo, tipo normal y fondo 6, y elegir el tipo pone el fondo de ese tipo (4 para motos, 6
 * para los demás) sin pisar el que el admin tecleó mientras el tipo no cambie de grupo. Las reglas (1 a 200 cajones, de
 * 0.8 a 4 m por cajón, la fila dentro de su estacionamiento) son de la Action y sus errores caen en el campo.
 *
 * Usa del componente `form`, `parentId`, `elementId`, `changed()`, `campus()`, `text()` y `plainSave()`. Manda solo lo que
 * cambió y, en un alta, el estacionamiento.
 */
trait EditsMapStallRows
{
    /** El tipo para el que se puso el fondo por última vez: de él depende si elegir otro tipo cambia el fondo. */
    #[Locked]
    public ?string $stallSeen = null;

    /** Si el admin ya tecleó el número de cajones: dibujar la fila ya no lo propone. */
    #[Locked]
    public bool $countTouched = false;

    /** El nombre del estacionamiento de la fila, de solo lectura. */
    #[Locked]
    public string $parkingName = '';

    /**
     * @return array<string, mixed> lo que describe `tab()` en el componente
     */
    private function stallRowsTab(): array
    {
        return [
            'view' => 'stall-row',
            'fields' => [],
            'attributes' => ['count', 'stall', 'side', 'depth'],
            'errors' => [],
            'load' => $this->loadStallRow(...),
            'updated' => $this->stallRowFieldUpdated(...),
            'rules' => fn (): array => [
                'form.count' => ['required', 'integer'],
                'form.stall' => ['required', Rule::in(array_keys(MapElementRules::STALLS))],
                'form.side' => ['required', Rule::in(array_keys(MapElementRules::SIDES))],
                'form.depth' => ['required', 'numeric'],
            ],
            'options' => $this->stallRowOptions(...),
            'data' => fn (): array => ['attributes' => $this->changed(['count', 'stall', 'side', 'depth'])]
                + ($this->elementId === null ? ['parent_id' => $this->parentId] : []),
            'save' => $this->plainSave(),
        ];
    }

    /**
     * Un alta cuelga de un estacionamiento de afuera de este campus (el de la página); otro no abre el formulario. Una
     * fila que ya existe trae lo suyo y el nombre de su estacionamiento.
     */
    private function loadStallRow(?MapElement $element): void
    {
        if ($element === null) {
            $parking = $this->parentId === null ? null : app(MapElementQuery::class)->exteriorParking($this->campus()->id, $this->parentId);
            abort_if($parking === null, 404);
            $this->form = [...$this->form, 'count' => null, 'stall' => 'normal', 'side' => 'left', 'depth' => 6];
        } else {
            $parking = $element->parent;
        }

        $this->parkingName = $parking?->listLabel ?? '';
        $this->stallSeen = $this->form['stall'];
    }

    /**
     * Al elegir el tipo el fondo pasa al de ese tipo, salvo que el tipo nuevo pida el mismo que el anterior: ahí queda el
     * que el admin tecleó.
     */
    private function stallRowFieldUpdated(string $key): void
    {
        if ($key !== 'stall') {
            return;
        }

        if (($length = $this->pointsLength()) > 0) {
            $this->proposeStallCount($length);
        }

        $depth = fn (?string $stall): float|int => $stall === 'motorcycle' ? 4 : 6;
        $stall = $this->text('stall');

        if ($depth($stall) !== $depth($this->stallSeen)) {
            $this->form['depth'] = $depth($stall);
        }

        $this->stallSeen = $stall;
    }

    /**
     * @return array<string, mixed>
     */
    private function stallRowOptions(): array
    {
        $options = fn (array $list): array => array_map(fn (string $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($list), $list);

        return [
            'stallOptions' => $options(MapElementRules::STALLS),
            'sideOptions' => $options(MapElementRules::SIDES),
            'parkingName' => $this->parkingName,
        ];
    }

    /**
     * Propone cuántos cajones caben en `$length` metros con el ancho usual del tipo (y los suficientes para que ninguno pase del ancho máximo, MP-10), mientras el admin no teclee el número.
     * Sin un tipo de la lista (el formulario es del navegador: puede llegar vacío o no ser un texto) no propone nada.
     */
    private function proposeStallCount(float $length): void
    {
        $width = MapElementRules::STALL_WIDTHS[$this->text('stall')] ?? null;

        if ($width !== null && ! $this->countTouched) {
            $this->form['count'] = max(1, (int) floor($length / $width + 1e-9), (int) ceil($length / MapElementRules::MAX_STALL_WIDTH - 1e-9));
        }
    }
}
