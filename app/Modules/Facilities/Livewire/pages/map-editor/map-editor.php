<?php

use App\Modules\Core\Models\Campus;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Facilities\Actions\ActivateMapPublication;
use App\Modules\Facilities\Actions\PublishCampusMap;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Models\MapPublication;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Support\MapCoordinate;
use App\Modules\Facilities\Support\MapProjection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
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
 * componente map-element-form) escribe el elemento; aquí solo se publica el borrador (PublishCampusMap, MP-05) y se vuelve
 * a una versión anterior (ActivateMapPublication), con `publish` de la policy sobre el campus del mapa. Las dos cambian el
 * Inicio de todos, así que las dos preguntan antes en un `x-modal`: volver a una versión guarda cuál en `activatingId`
 * (`askActivation`) y solo `activatePublication` la activa. Lee con MapElementQuery.
 *
 * Revisar todo el borrador contra las reglas de captura (MP-12) corre geometría sobre cientos de elementos, así que no se
 * hace en cada render: `checkDraft()` lo hace al abrir la pantalla, cuando el formulario avisa que guardó o cambió algo y
 * cuando una publicación se niega, y deja en el estado la cuenta de elementos fuera de regla y sus ids.
 */
new #[Title('Editor del mapa')] class extends Component
{
    use Toast, WithPagination;

    /** Pestaña → etiqueta, tipos y si van dentro de un edificio (true), afuera (false) o da igual (null). */
    private const array TABS = [
        'buildings' => ['Edificios', [MapElementKind::Building], null],
        'spaces' => ['Espacios', [], true],
        'entrances' => ['Entradas', [MapElementKind::Entrance], null],
        'walkways' => ['Andadores', [MapElementKind::Walkway], null],
        'areas' => ['Áreas', [MapElementKind::Terrain, MapElementKind::Parking, MapElementKind::Court, MapElementKind::Green], false],
        'parkings' => ['Estacionamientos', [MapElementKind::StallRow], null],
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

    public bool $showPublish = false;

    public bool $showVersions = false;

    public bool $showActivation = false;

    /** La versión a la que se pidió volver y espera la confirmación; el navegador no la puede cambiar. */
    #[Locked]
    public ?string $activatingId = null;

    /** Su fecha y hora, para la pregunta. */
    #[Locked]
    public ?string $activatingAt = null;

    /** Las faltas con que `publishMap` se negó, un mensaje por cada una (MP-12). */
    #[Locked]
    public array $publishErrors = [];

    /** Cuántos elementos del borrador rompen una regla (no cuántos mensajes), en la última revisión. */
    #[Locked]
    public int $violationCount = 0;

    /** @var list<string> */
    #[Locked]
    public array $violationIds = [];

    /** El campus no tiene terreno activo: no se puede revisar ni publicar. */
    #[Locked]
    public bool $missingTerrain = false;

    /** Lo que pasó al volver a una versión, si no se pudo. */
    #[Locked]
    public ?string $versionsNotice = null;

    public function mount(MapElementQuery $elements): void
    {
        $campus = $elements->mapCampus();
        $this->authorizeEditing($campus);
        $this->checkDraft($elements);
        $this->normalizeTab();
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
            'unpublished' => $campus === null ? 0 : $elements->unpublishedCount($campus->id),
            'publications' => $campus === null || ! $this->showVersions ? collect() : $elements->publications($campus->id),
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

        if ($property === 'showPublish') {
            $this->publishErrors = [];
        }

        if ($property === 'showVersions') {
            $this->versionsNotice = null;
        }

        // Cerrar la pregunta la olvida: una versión solo se activa con su pregunta a la vista.
        if ($property === 'showActivation' && ! $this->showActivation) {
            $this->reset('activatingId', 'activatingAt');
        }

        if ($property === 'tab') {
            $this->normalizeTab();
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

    /**
     * Publica el borrador (MP-05). Si rompe una regla (MP-12) no publica: deja el modal abierto con las faltas. Con un
     * formulario abierto no lo toca.
     */
    public function publishMap(MapElementQuery $elements, PublishCampusMap $publish): void
    {
        $campus = $this->publishingCampus($elements);

        try {
            $publish->handle($campus);
        } catch (ValidationException $e) {
            $this->publishErrors = array_values($e->errors()['map'] ?? []);
            $this->showPublish = true;
            $this->checkDraft($elements);

            return;
        }

        $this->publishErrors = [];
        $this->showPublish = false;
        $this->violationIds = [];
        $this->violationCount = 0;
        $this->missingTerrain = false;
        $this->success('Mapa publicado', 'El Inicio ya muestra esta versión.');
    }

    /**
     * Pregunta antes de volver a una versión del campus del mapa: guarda cuál y abre el modal. Una que ya se borró (se
     * guardan 20) o de otro campus es un aviso.
     */
    public function askActivation(string $id, MapElementQuery $elements): void
    {
        $campus = $this->publishingCampus($elements);
        $publication = KeyLookup::find(MapPublication::query()->select(['id', 'created_at'])->where('campus_id', $campus->id), $id);

        if ($publication === null) {
            $this->versionsNotice = 'Esa versión ya no está guardada.';

            return;
        }

        $this->activatingId = $publication->id;
        $this->activatingAt = $publication->created_at->timezone(config('app.timezone'))->translatedFormat('j M Y, H:i');
        $this->showActivation = true;
    }

    /**
     * Vuelve viva la versión que se preguntó (`activatingId`); sin pregunta no hace nada. Si se borró entre la pregunta
     * y la confirmación, es un aviso.
     */
    public function activatePublication(MapElementQuery $elements, ActivateMapPublication $activate): void
    {
        $campus = $this->publishingCampus($elements);
        $id = $this->activatingId;
        $this->reset('activatingId', 'activatingAt', 'showActivation');

        if ($id === null) {
            return;
        }

        try {
            $activate->handle(KeyLookup::findOrFail(MapPublication::query()->where('campus_id', $campus->id), $id));
        } catch (ModelNotFoundException) {
            $this->versionsNotice = 'Esa versión ya no está guardada.';

            return;
        }

        $this->versionsNotice = null;
        $this->showVersions = false;
        $this->success('Versión activada', 'El Inicio muestra de nuevo esa versión.');
    }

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

        if ($element !== null && $this->tab !== $this->tabOf($element)) {
            $this->tab = $this->tabOf($element);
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

    /**
     * El campus del mapa, para quien puede publicarlo (MP-06); sin mapa en la base es 404.
     */
    private function publishingCampus(MapElementQuery $elements): Campus
    {
        $campus = $elements->mapCampus() ?? abort(404);
        $this->authorize('publish', [MapElement::class, $campus]);

        return $campus;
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
