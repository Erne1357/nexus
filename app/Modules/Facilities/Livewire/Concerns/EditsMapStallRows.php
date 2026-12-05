<?php

namespace App\Modules\Facilities\Livewire\Concerns;

use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Rules\MapElementRules;
use App\Modules\Facilities\Support\MapCoordinate;
use App\Modules\Facilities\Support\MapProjection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

/**
 * La pestaña Estacionamientos del formulario del editor del mapa (`facilities::components.map-element-form`, MP-10):
 * todo lo que esa pestaña sabe está aquí, en `stallRowsTab()`, con la forma que el componente describe en su `tab()`.
 *
 * Una fila de cajones es una línea de dos puntos (inicio y fin) dentro de un estacionamiento de afuera, con su número de
 * cajones, su tipo, su lado (visto del inicio al fin) y su fondo en metros; solo se dibuja, ningún cajón es un registro.
 * Un alta nace con lado izquierdo, tipo normal y fondo 5, y elegir el tipo pone el fondo de ese tipo (2.2 para motos, 5
 * para los demás) sin pisar el que el admin tecleó mientras el tipo no cambie de grupo. Las reglas (1 a 200 cajones, de
 * 0.8 a 4 m por cajón, la fila dentro de su estacionamiento) son de la Action y sus errores caen en el campo.
 *
 * Usa del componente `form`, `parentId`, `elementId`, `changed()`, `campus()` y `plainSave()`. Manda solo lo que cambió y,
 * en un alta, el estacionamiento.
 */
trait EditsMapStallRows
{
    /** El tipo para el que se puso el fondo por última vez: de él depende si elegir otro tipo cambia el fondo. */
    #[Locked]
    public ?string $stallSeen = null;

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
            $this->form = [...$this->form, 'count' => null, 'stall' => 'normal', 'side' => 'left', 'depth' => 5];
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

        $depth = fn (?string $stall): float|int => $stall === 'motorcycle' ? 2.2 : 5;
        $stall = (string) $this->form['stall'];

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
            'cellWidth' => $this->cellWidth(),
        ];
    }

    /**
     * Lo que mide cada cajón, en metros y sin ceros de sobra: el largo entre los dos puntos tecleados entre el número de
     * cajones; null mientras falte uno o no se pueda leer.
     */
    private function cellWidth(): ?string
    {
        $count = $this->form['count'] ?? null;
        $from = MapCoordinate::parse((string) ($this->form['points'][0] ?? ''));
        $to = MapCoordinate::parse((string) ($this->form['points'][1] ?? ''));

        if (! is_numeric($count) || $count < 1 || $from === null || $to === null) {
            return null;
        }

        $projection = app(MapProjection::class);
        [$ax, $az] = $projection->toMeters(...$from);
        [$bx, $bz] = $projection->toMeters(...$to);

        return rtrim(rtrim(number_format(hypot($bx - $ax, $bz - $az) / $count, 2, '.', ''), '0'), '.');
    }
}
