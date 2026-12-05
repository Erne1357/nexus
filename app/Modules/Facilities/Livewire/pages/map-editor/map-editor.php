<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Livewire\Concerns\PublishesMap;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Support\MapCoordinate;
use App\Modules\Facilities\Support\MapProjection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Mary\Traits\Toast;

/**
 * El editor del mapa del campus (MP-06): pestañas por grupo de elementos, la lista de la pestaña a la izquierda y, a la
 * derecha, el visor leyendo el borrador con los ids. Lo usa quien tiene `facilities.map.edit` en el campus del mapa
 * (MapElementPolicy); sin mapa en la base solo dice qué comando correr. El formulario (`editingId` o `creating`, con el
 * componente map-element-form) escribe el elemento; publicar el borrador y volver a una versión anterior están en el
 * trait PublishesMap. Lee con MapElementQuery.
 *
 * La pestaña Espacios acota su lista por edificio y piso (`buildingFilter`, `floorFilter`, en la dirección): el alta de
 * un espacio pide primero el edificio, y el visor abre por dentro el edificio del filtro (`interiorId`). Los filtros son
 * de esa pestaña: al cambiar a otra se quitan.
 *
 * Revisar todo el borrador contra las reglas de captura (MP-12) corre geometría sobre cientos de elementos, así que no se
 * hace en cada render: `checkDraft()` lo hace al abrir la pantalla, cuando el formulario avisa que guardó o cambió algo y
 * cuando una publicación se niega, y deja en el estado la cuenta de elementos fuera de regla y sus ids.
 */
new #[Title('Editor del mapa')] class extends Component
{
    use PublishesMap, Toast, WithPagination;

    /**
     * Pestaña → etiqueta, tipos (null: los de `MapElementKind::insideBuilding()`), si van dentro de un edificio (true),
     * afuera (false) o da igual (null), y el botón de alta de las que ya se editan aquí (null: todavía no).
     */
    private const array TABS = [
        'buildings' => ['Edificios', [MapElementKind::Building], null, 'Nuevo edificio'],
        'spaces' => ['Espacios', null, true, 'Nuevo espacio'],
        'entrances' => ['Entradas', [MapElementKind::Entrance], null, null],
        'walkways' => ['Andadores', [MapElementKind::Walkway], null, null],
        'areas' => ['Áreas', [MapElementKind::Terrain, MapElementKind::Parking, MapElementKind::Court, MapElementKind::Green], false, null],
        'parkings' => ['Estacionamientos', [MapElementKind::StallRow], null, null],
    ];

    /** Uno de buildings, spaces, entrances, walkways, areas o parkings. */
    #[Url]
    public string $tab = 'buildings';

    #[Session]
    public string $search = '';

    #[Session]
    public bool $withHidden = true;

    /** Espacios: el edificio del catálogo (`building_id`) cuyos espacios se listan y en el que se da de alta; null, todos. */
    #[Url]
    public ?string $buildingFilter = null;

    /** Espacios: el piso que se lista y que el visor abre, 1 o 2; null, los dos. */
    #[Url]
    public ?int $floorFilter = null;

    /** El elemento del edificio del filtro: el que el visor abre por dentro. El navegador no lo puede cambiar. */
    #[Locked]
    public ?string $interiorId = null;

    /** El elemento que se edita; el navegador no lo puede cambiar. */
    #[Locked]
    public ?string $editingId = null;

    public bool $creating = false;

    /** La última coordenada leída en el visor, como «lat, lng». */
    public ?string $pointRead = null;

    /** Cuántos elementos del borrador rompen una regla (no cuántos mensajes), en la última revisión. */
    #[Locked]
    public int $violationCount = 0;

    /** @var list<string> */
    #[Locked]
    public array $violationIds = [];

    /** El campus no tiene terreno activo: no se puede revisar ni publicar. */
    #[Locked]
    public bool $missingTerrain = false;

    public function mount(MapElementQuery $elements): void
    {
        $campus = $elements->mapCampus();
        $this->authorizeEditing($campus);
        $this->checkDraft($elements);
        $this->normalizeTab();
        $this->normalizeFilters($elements);
    }

    /**
     * @return array<string, mixed>
     */
    public function with(MapElementQuery $elements): array
    {
        $campus = $elements->mapCampus();
        [, $kinds, $inBuilding, $new] = self::TABS[$this->tab] ?? self::TABS['buildings'];
        $filtered = $this->filtersByBuilding();

        return $this->publishingData($campus, $elements) + [
            'campus' => $campus,
            'tabs' => array_map(fn (array $tab): string => $tab[0], self::TABS),
            'rows' => $campus === null ? null : $elements->forList(
                $campus->id,
                $kinds ?? MapElementKind::insideBuilding(),
                $this->search,
                $this->withHidden,
                buildingId: $this->buildingFilter,
                floor: $this->floorFilter,
                inBuilding: $inBuilding,
            ),
            'editable' => $new !== null,
            // Donde la lista se acota por edificio, el alta pide primero el edificio del filtro.
            'newLabel' => $filtered && $this->buildingFilter === null ? null : $new,
            // null en las pestañas sin filtros.
            'buildingOptions' => $filtered && $campus !== null ? $elements->buildingOptions($campus->id) : null,
            'formKey' => implode('-', array_filter(['form', $this->tab, $this->editingId ?? 'new', $this->buildingFilter, $this->floorFilter])),
        ];
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'search', 'withHidden', 'buildingFilter', 'floorFilter'], true)) {
            $this->resetPage();
        }

        if ($property === 'tab') {
            $this->normalizeTab();
            $this->closeForm();
            $this->reset('buildingFilter', 'floorFilter');
        }

        if (in_array($property, ['tab', 'buildingFilter', 'floorFilter'], true)) {
            $this->normalizeFilters(app(MapElementQuery::class));
        }
    }

    public function startCreating(MapElementQuery $elements): void
    {
        $this->authorizeEditing($elements->mapCampus());

        $this->editingId = null;
        $this->creating = true;
    }

    /**
     * Abre el elemento si es del campus del mapa; un id desconocido, mal formado o de otro campus no cambia nada.
     */
    public function edit(string $id, MapElementQuery $elements): void
    {
        $this->open($this->editable($id, $elements));
    }

    /**
     * El formulario guardó: se cierra y se revisa el borrador otra vez.
     */
    #[On('map-element-saved')]
    public function elementSaved(MapElementQuery $elements): void
    {
        $this->closeForm();
        $this->checkDraft($elements);
    }

    /**
     * Revisa el borrador entero (MP-12) y guarda la cuenta de elementos fuera de regla y sus ids; sin terreno no revisa
     * elemento por elemento, solo lo dice. Se llama al abrir, cuando el formulario guardó o cambió algo y al negarse una
     * publicación.
     */
    #[On('map-element-changed')]
    public function checkDraft(MapElementQuery $elements): void
    {
        $campus = $elements->mapCampus();
        $this->missingTerrain = $campus !== null && $elements->terrain($campus->id) === null;
        $violations = $campus === null || $this->missingTerrain ? [] : $elements->violations($campus->id);
        $this->violationIds = array_values(array_unique(array_map(fn (array $violation): string => $violation['element']->id, $violations)));
        $this->violationCount = count($this->violationIds);
    }

    public function closeForm(): void
    {
        $this->editingId = null;
        $this->creating = false;
    }

    /**
     * El elemento que se tocó en el visor: cambia a su pestaña y lo abre. En Espacios, tocar un edificio no abre su
     * formulario: deja la lista en ese edificio, que es el que el visor acaba de abrir por dentro. Con un formulario
     * abierto no hace nada: ahí un clic en el mapa solo lee el punto (`readPoint`), para no perder lo tecleado.
     */
    public function pickElement(string $id, MapElementQuery $elements): void
    {
        if ($this->editingId !== null || $this->creating) {
            return;
        }

        $element = $this->editable($id, $elements);

        if ($this->filtersByBuilding() && $element?->kind === MapElementKind::Building) {
            // Un contorno sin edificio del catálogo no tiene espacios que listar.
            if ($element->building_id !== null) {
                $this->buildingFilter = $element->building_id;
                $this->normalizeFilters($elements);
                $this->resetPage();
            }

            return;
        }

        $this->open($element);

        if ($element !== null && $this->tab !== $this->tabOf($element)) {
            $this->tab = $this->tabOf($element);
            $this->reset('buildingFilter', 'floorFilter', 'interiorId');
            $this->resetPage();
        }
    }

    /**
     * La coordenada de un punto del visor, en metros desde el origen, como «lat, lng» para copiar.
     */
    public function readPoint(float $x, float $z, MapProjection $projection): void
    {
        $this->pointRead = MapCoordinate::format(...$projection->toLatLng($x, $z));
    }

    /**
     * El elemento del campus del mapa que quien llama puede editar; un id desconocido, mal formado o de otro campus es
     * null.
     */
    private function editable(string $id, MapElementQuery $elements): ?MapElement
    {
        $campus = $elements->mapCampus();
        $this->authorizeEditing($campus);
        $element = $campus === null ? null : $elements->find($campus->id, $id);

        if ($element !== null) {
            $this->authorize('update', $element);
        }

        return $element;
    }

    private function open(?MapElement $element): void
    {
        if ($element !== null) {
            $this->creating = false;
            $this->editingId = $element->id;
        }
    }

    /**
     * Una pestaña que no existe (llega en la dirección o del navegador) es la de edificios.
     */
    private function normalizeTab(): void
    {
        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'buildings';
        }
    }

    /**
     * Si la lista de la pestaña se acota por edificio y piso: hoy, solo Espacios.
     */
    private function filtersByBuilding(): bool
    {
        return $this->tab === 'spaces';
    }

    /**
     * Los filtros de Espacios llegan en la dirección o del navegador: un edificio que no está en el mapa de este campus
     * y un piso que no es 1 o 2 se ignoran, y fuera de esa pestaña no hay filtros. Deja también el elemento de ese
     * edificio, que es el que el visor abre por dentro.
     */
    private function normalizeFilters(MapElementQuery $elements): void
    {
        $filtered = $this->filtersByBuilding();
        $building = $filtered && $this->buildingFilter !== null ? $elements->buildingElement($this->buildingFilter) : null;

        if ($building !== null && $building->campus_id !== $elements->mapCampusId()) {
            $building = null;
        }

        $this->buildingFilter = $building?->building_id;
        $this->interiorId = $building?->id;
        $this->floorFilter = $filtered && in_array($this->floorFilter, [1, 2], true) ? $this->floorFilter : null;
    }

    private function authorizeEditing(?Campus $campus): void
    {
        $campus === null ? $this->authorize('viewAny', MapElement::class) : $this->authorize('create', [MapElement::class, $campus]);
    }

    private function tabOf(MapElement $element): string
    {
        return match (true) {
            $element->kind === MapElementKind::Building => 'buildings',
            $element->kind === MapElementKind::Entrance => 'entrances',
            $element->kind === MapElementKind::Walkway => 'walkways',
            $element->kind === MapElementKind::StallRow => 'parkings',
            $element->kind->isInterior(), $element->building_id !== null => 'spaces',
            default => 'areas',
        };
    }
};
