<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Enums\MapEditorTab;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Livewire\Concerns\PlacesMapTrees;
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
 * La pestaña Espacios ya no sale en la barra: se entra por el botón «Espacios» del formulario de un edificio
 * (`openBuildingSpaces`), que deja el edificio y el piso en `buildingFilter` y `floorFilter` (en la dirección), y sin un
 * edificio válido abre Edificios. El visor abre por dentro el edificio del filtro (`interiorId`). La pestaña
 * Estacionamientos acota la suya por estacionamiento de afuera (`parkingFilter`) y su alta pide primero el estacionamiento.
 * Los dos filtros guardan ids distintos (el edificio del catálogo; el elemento del estacionamiento) y son de su pestaña:
 * al cambiar a otra se quitan.
 *
 * Revisar todo el borrador contra las reglas de captura (MP-12) corre geometría sobre cientos de elementos, así que no se
 * hace en cada render: `checkDraft()` lo hace al abrir la pantalla, cuando el formulario avisa que guardó o cambió algo y
 * cuando una publicación se niega, y deja en el estado la cuenta de elementos fuera de regla y sus ids.
 */
new #[Title('Editor del mapa')] class extends Component
{
    use PlacesMapTrees, PublishesMap, Toast, WithPagination;

    /** Uno de buildings, spaces, entrances, walkways, areas, parkings o trees. */
    #[Url]
    public string $tab = 'buildings';

    #[Session]
    public string $search = '';

    #[Session]
    public bool $withHidden = true;

    /** Espacios: el edificio del catálogo (`building_id`) cuyos espacios se listan y en el que se da de alta; null fuera de esa pestaña (sin un edificio válido, Espacios abre Edificios). */
    #[Url]
    public ?string $buildingFilter = null;

    /** Espacios: el piso que se lista y que el visor abre, 1 o 2 (el 1 si el edificio no tiene el que llega); null fuera de esa pestaña. */
    #[Url]
    public ?int $floorFilter = null;

    /** Estacionamientos: el id del elemento del estacionamiento de afuera cuyas filas se listan y en el que se da de alta; null, todos. */
    #[Url]
    public ?string $parkingFilter = null;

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
        $this->requireBuildingForSpaces();
    }

    /**
     * @return array<string, mixed>
     */
    public function with(MapElementQuery $elements): array
    {
        $campus = $elements->mapCampus();
        $tab = $this->editorTab();
        $container = $tab->container();

        return $this->publishingData($campus, $elements) + [
            'campus' => $campus,
            'tabs' => collect(MapEditorTab::cases())->filter(fn (MapEditorTab $tab): bool => $tab->inTabBar())->mapWithKeys(fn (MapEditorTab $tab): array => [$tab->value => $tab->label()])->all(),
            // Espacios se entra por su edificio: en la barra queda marcada Edificios.
            'activeTab' => $tab === MapEditorTab::Spaces ? MapEditorTab::Buildings->value : $tab->value,
            'buildingElement' => $container === MapElementKind::Building && $campus !== null && $this->interiorId !== null ? $elements->find($campus->id, $this->interiorId) : null,
            'rows' => $campus === null || $tab === MapEditorTab::Trees ? null : $elements->forList(
                $campus->id,
                $tab->kinds(),
                $this->search,
                $this->withHidden,
                buildingId: $this->buildingFilter,
                parentId: $this->parkingFilter,
                floor: $this->floorFilter,
                inBuilding: $tab->inBuilding(),
            ),
            // Donde el alta cuelga de un contenedor, pide primero el del filtro.
            'newLabel' => $container !== null && $this->containerId() === null ? null : $tab->newLabel(),
            // Árboles no lleva lista ni formulario: solo la cuenta.
            'treeCount' => $tab === MapEditorTab::Trees && $campus !== null ? $elements->treeCount($campus->id) : null,
            'containerId' => $this->containerId(),
            // null fuera de Estacionamientos.
            'parkingOptions' => $container === MapElementKind::Parking && $campus !== null ? $elements->parkingOptions($campus->id) : null,
            'formKey' => implode('-', array_filter(['form', $this->tab, $this->editingId ?? 'new', $this->buildingFilter, $this->floorFilter, $this->parkingFilter])),
        ];
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'search', 'withHidden', 'buildingFilter', 'floorFilter', 'parkingFilter'], true)) {
            $this->resetPage();
        }

        if ($property === 'tab') {
            $this->normalizeTab();
            $this->closeForm();
            $this->reset('buildingFilter', 'floorFilter', 'parkingFilter', 'selectedTreeId');
            $this->refreshMarkedTrees(app(MapElementQuery::class));
        }

        if (in_array($property, ['tab', 'buildingFilter', 'floorFilter', 'parkingFilter'], true)) {
            $this->normalizeFilters(app(MapElementQuery::class));
            $this->requireBuildingForSpaces();
        }
    }

    /**
     * Abre los espacios de un edificio, en su piso 1; lo manda el formulario del edificio. Recibe el id del elemento
     * del edificio, que no es el del catálogo (`building_id`) que queda en el filtro.
     */
    #[On('open-building-spaces')]
    public function openBuildingSpaces(string $elementId, MapElementQuery $elements): void
    {
        $element = $this->editable($elementId, $elements);

        if ($element === null || $element->kind !== MapElementKind::Building || $element->building_id === null) {
            return;
        }

        $this->closeForm();
        // La búsqueda de Edificios no vale para sus espacios (el nombre del edificio no los lista).
        $this->search = '';
        $this->tab = MapEditorTab::Spaces->value;
        $this->buildingFilter = $element->building_id;
        $this->floorFilter = 1;
        $this->normalizeFilters($elements);
        $this->resetPage();
    }

    /**
     * De los espacios al formulario de su edificio.
     */
    public function backToBuilding(MapElementQuery $elements): void
    {
        $id = $this->interiorId;
        $this->closeForm();
        $this->tab = MapEditorTab::Buildings->value;
        $this->reset('buildingFilter', 'floorFilter', 'parkingFilter');
        $this->normalizeFilters($elements);
        $this->resetPage();

        if ($id !== null) {
            $this->edit($id, $elements);
        }
    }

    public function startCreating(MapElementQuery $elements): void
    {
        $this->authorizeEditing($elements->mapCampus());

        if ($this->editorTab()->newLabel() === null) {
            return;
        }

        $this->editingId = null;
        $this->creating = true;
    }

    /**
     * Abre el elemento si es del campus del mapa; un id desconocido, mal formado o de otro campus no cambia nada.
     */
    public function edit(string $id, MapElementQuery $elements): void
    {
        $this->openIfHeld($this->editable($id, $elements));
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
        $this->refreshMarkedTrees($elements);
    }

    public function closeForm(): void
    {
        $this->editingId = null;
        $this->creating = false;
    }

    /**
     * El elemento que se tocó en el visor: lo abre si es de la pestaña activa (por su tipo y su lugar, como el
     * formulario); el de otra pestaña no hace nada, y la pestaña nunca cambia. En Espacios, tocar un edificio no abre su
     * formulario: deja la lista en ese edificio, que es el que el visor acaba de abrir por dentro. Con un formulario
     * abierto no hace nada: ahí un clic en el mapa solo lee el punto (`readPoint`), para no perder lo tecleado.
     */
    public function pickElement(string $id, MapElementQuery $elements): void
    {
        if ($this->editingId !== null || $this->creating) {
            return;
        }

        $element = $this->editable($id, $elements);
        $tab = $this->editorTab();

        if ($element !== null && $element->kind === $tab->container()) {
            $this->pickContainer($element, $elements);

            return;
        }

        $this->openIfHeld($element);
    }

    /**
     * Un contenedor tocado en el visor queda en el filtro de la pestaña. Un edificio sin edificio del catálogo no tiene
     * espacios que listar, y un estacionamiento dentro de un edificio no lleva filas.
     */
    private function pickContainer(MapElement $container, MapElementQuery $elements): void
    {
        if ($container->kind === MapElementKind::Building && $container->building_id !== null) {
            $this->buildingFilter = $container->building_id;
        } elseif ($container->kind === MapElementKind::Parking && $container->building_id === null) {
            $this->parkingFilter = $container->id;
        } else {
            return;
        }

        $this->normalizeFilters($elements);
        $this->resetPage();
    }

    /**
     * Abre el elemento si es de la pestaña activa, por su tipo y su lugar, como el formulario.
     */
    private function openIfHeld(?MapElement $element): void
    {
        // Un árbol no tiene formulario: tocarlo lo elige.
        if ($this->editorTab() === MapEditorTab::Trees) {
            $this->selectedTreeId = $element?->kind === MapElementKind::Tree ? $element->id : $this->selectedTreeId;

            return;
        }

        if ($element !== null && $this->editorTab()->holds($element->kind, $element->building_id !== null)) {
            $this->open($element);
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
        $this->tab = $this->editorTab()->value;
    }

    private function editorTab(): MapEditorTab
    {
        return MapEditorTab::tryFrom($this->tab) ?? MapEditorTab::Buildings;
    }

    /**
     * El contenedor que la pestaña tiene elegido en su filtro: el edificio del catálogo (`building_id`) en Espacios, el
     * elemento del estacionamiento en Estacionamientos; null si no lo hay o la pestaña no cuelga de nada.
     */
    private function containerId(): ?string
    {
        return match ($this->editorTab()->container()) {
            MapElementKind::Building => $this->buildingFilter,
            MapElementKind::Parking => $this->parkingFilter,
            default => null,
        };
    }

    /**
     * Los filtros llegan en la dirección o del navegador, y cada uno es de su pestaña: fuera de ella queda en null. En
     * Espacios, un edificio que no está en el mapa de este campus se quita, y el piso que ese edificio no tiene pasa a
     * ser el 1; deja también el elemento de ese edificio, que es el que el visor abre por dentro. En Estacionamientos, un
     * estacionamiento que no es uno de afuera de este campus se quita.
     */
    private function normalizeFilters(MapElementQuery $elements): void
    {
        $filtered = $this->editorTab()->container() === MapElementKind::Building;
        $building = $filtered && $this->buildingFilter !== null ? $elements->buildingElement($this->buildingFilter) : null;

        if ($building !== null && $building->campus_id !== $elements->mapCampusId()) {
            $building = null;
        }

        $this->buildingFilter = $building?->building_id;
        $this->interiorId = $building?->id;
        $this->parkingFilter = $this->editorTab()->container() === MapElementKind::Parking && $this->parkingFilter !== null && $elements->mapCampusId() !== null
            ? $elements->exteriorParking($elements->mapCampusId(), $this->parkingFilter)?->id
            : null;
        $floors = min(2, max(1, (int) ($building?->attributes['floors'] ?? 1)));
        $this->floorFilter = $building === null ? null : (in_array($this->floorFilter, range(1, $floors), true) ? $this->floorFilter : 1);
    }

    /**
     * Espacios solo se ve dentro de un edificio del mapa: sin uno válido en el filtro abre Edificios.
     */
    private function requireBuildingForSpaces(): void
    {
        if ($this->editorTab() === MapEditorTab::Spaces && $this->buildingFilter === null) {
            $this->tab = MapEditorTab::Buildings->value;
        }
    }

    private function authorizeEditing(?Campus $campus): void
    {
        $campus === null ? $this->authorize('viewAny', MapElement::class) : $this->authorize('create', [MapElement::class, $campus]);
    }
};
