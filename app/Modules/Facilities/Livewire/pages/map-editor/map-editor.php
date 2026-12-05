<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Facilities\Enums\MapElementKind;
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

/**
 * El editor del mapa del campus (MP-06): pestañas por grupo de elementos, la lista de la pestaña a la izquierda y, a la
 * derecha, el visor leyendo el borrador con los ids. Lo usa quien tiene `facilities.map.edit` en el campus del mapa
 * (MapElementPolicy); sin mapa en la base solo dice qué comando correr. Aquí no se escribe: el formulario (`editingId` o
 * `creating`, con el componente map-element-form), el modo de edición del visor y la publicación llegan después. Lee con MapElementQuery.
 */
new #[Title('Editor del mapa')] class extends Component
{
    use WithPagination;

    /** Pestaña → etiqueta, tipos y si van dentro de un edificio (true), afuera (false) o da igual (null). */
    private const array TABS = [
        'buildings' => ['Edificios', [MapElementKind::Building], null],
        'spaces' => ['Espacios', [], true],
        'entrances' => ['Entradas', [MapElementKind::Entrance], null],
        'walkways' => ['Andadores', [MapElementKind::Walkway], null],
        'areas' => ['Áreas', [MapElementKind::Terrain, MapElementKind::Parking, MapElementKind::Court, MapElementKind::Green], false],
        'parkings' => ['Cajones', [MapElementKind::StallRow], null],
    ];

    /** Uno de buildings, spaces, entrances, walkways, areas o parkings. */
    #[Url]
    public string $tab = 'buildings';

    #[Session]
    public string $search = '';

    #[Session]
    public bool $withHidden = true;

    /** El elemento que se edita; el navegador no lo puede cambiar. */
    #[Locked]
    public ?string $editingId = null;

    public bool $creating = false;

    /** La última coordenada leída en el visor, como «lat, lng». */
    public ?string $pointRead = null;

    public function mount(MapElementQuery $elements): void
    {
        $this->authorizeEditing($elements->mapCampus());

        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'buildings';
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function with(MapElementQuery $elements): array
    {
        $campus = $elements->mapCampus();
        [, $kinds, $inBuilding] = self::TABS[$this->tab] ?? self::TABS['buildings'];

        return [
            'campus' => $campus,
            'tabs' => array_map(fn (array $tab): string => $tab[0], self::TABS),
            'rows' => $campus === null ? null : $elements->forList(
                $campus->id,
                $this->tab === 'spaces' ? [...array_filter(MapElementKind::cases(), fn (MapElementKind $kind): bool => $kind->isInterior()), MapElementKind::Parking, MapElementKind::Court] : $kinds,
                $this->search,
                $this->withHidden,
                inBuilding: $inBuilding,
            ),
        ];
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'search', 'withHidden'], true)) {
            $this->resetPage();
        }

        if ($property === 'tab') {
            $this->closeForm();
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
        $this->open($id, $elements);
    }

    /**
     * El formulario guardó parte de un elemento y sigue abierto: solo se vuelve a leer la lista.
     */
    #[On('map-element-changed')]
    public function refreshList(): void {}

    #[On('map-element-saved')]
    public function closeForm(): void
    {
        $this->editingId = null;
        $this->creating = false;
    }

    /**
     * El elemento que se tocó en el visor: cambia a su pestaña y lo abre. Con un formulario abierto no hace nada: ahí un
     * clic en el mapa solo lee el punto (`readPoint`), para no perder lo tecleado.
     */
    public function pickElement(string $id, MapElementQuery $elements): void
    {
        if ($this->editingId !== null || $this->creating) {
            return;
        }

        $element = $this->open($id, $elements);

        if ($element !== null) {
            $this->tab = $this->tabOf($element);
        }
    }

    /**
     * La coordenada de un punto del visor, en metros desde el origen, como «lat, lng» para copiar.
     */
    public function readPoint(float $x, float $z, MapProjection $projection): void
    {
        $this->pointRead = MapCoordinate::format(...$projection->toLatLng($x, $z));
    }

    private function open(string $id, MapElementQuery $elements): ?MapElement
    {
        $campus = $elements->mapCampus();
        $this->authorizeEditing($campus);
        $element = $campus === null ? null : KeyLookup::find(MapElement::query()->where('campus_id', $campus->id), $id);

        if ($element !== null) {
            $this->authorize('update', $element);
            $this->creating = false;
            $this->editingId = $element->id;
        }

        return $element;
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
