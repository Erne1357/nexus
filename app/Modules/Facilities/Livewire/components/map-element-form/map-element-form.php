<?php

use App\Modules\Core\Exceptions\InvalidPhoto;
use App\Modules\Core\Exceptions\PhotoNotSaved;
use App\Modules\Core\Models\Campus;
use App\Modules\Facilities\Actions\CreateMapElement;
use App\Modules\Facilities\Actions\DeleteMapElement;
use App\Modules\Facilities\Actions\UpdateMapElement;
use App\Modules\Facilities\Enums\MapEditorTab;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Enums\MapShape;
use App\Modules\Facilities\Livewire\Concerns\EditsMapAreas;
use App\Modules\Facilities\Livewire\Concerns\EditsMapBuildings;
use App\Modules\Facilities\Livewire\Concerns\EditsMapEntrances;
use App\Modules\Facilities\Livewire\Concerns\EditsMapSpaces;
use App\Modules\Facilities\Livewire\Concerns\EditsMapStallRows;
use App\Modules\Facilities\Livewire\Concerns\EditsMapWalkways;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Rules\MapElementRules;
use App\Modules\Facilities\Support\MapCoordinate;
use App\Modules\Facilities\Support\MapPhotos;
use App\Modules\Facilities\Support\MapProjection;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * El formulario del editor del mapa (MP-06): alta o edición de un elemento de la pestaña, con sus coordenadas tecleadas
 * como «latitud, longitud», un renglón por punto (no se dibuja).
 *
 * Lo que cada pestaña sabe (sus tipos, sus campos, cómo carga un elemento, qué manda, con qué Action guarda y dónde
 * caen sus errores) vive en un solo lugar: su trait de `Livewire/Concerns`, que lo entrega con la forma de `tab()`. Qué
 * pestañas hay, sus tipos, su lugar y el encabezado de su alta están en MapEditorTab, que también lee la página: una
 * pestaña nueva es un caso ahí, un trait y un renglón en `tab()`. Aquí queda lo que es igual para todas: las
 * coordenadas, la foto, ocultar y mostrar, el guardado sobre un cambio más nuevo, la autorización, la vista previa y los
 * avisos.
 *
 * El componente valida la forma de lo que se teclea (campos, coordenadas y foto en una sola vuelta: con cualquier falta
 * no escribe nada), llama a las Actions y pinta; las reglas del mapa son de las Actions y sus errores caen en el campo
 * del formulario (`failWith`). Cada método autoriza con MapElementPolicy: `create` sobre el campus del mapa en un alta,
 * `update` sobre el elemento en lo demás (MP-06); y la pestaña pide además la policy del catálogo que su guardado
 * escribe (MP-09).
 *
 * Guardar manda el `updated_at` que se vio al abrir: si otra sesión cambió el elemento, la Action no guarda. Y manda solo
 * lo que el admin cambió: cada pestaña compara sus campos con `loaded` (`changed()`), y de las coordenadas, el renglón
 * que no se tocó lleva el punto guardado con todos sus decimales y solo el tocado o agregado sale de lo tecleado (6
 * decimales). Avisa al visor con `map-editor-preview` (en metros) y `map-editor-reload`, y a la página con
 * `map-element-saved`.
 */
new class extends Component
{
    use EditsMapAreas, EditsMapBuildings, EditsMapEntrances, EditsMapSpaces, EditsMapStallRows, EditsMapWalkways, WithFileUploads;

    private const string POINT_MESSAGE = 'Escribe la coordenada como latitud, longitud; por ejemplo 31.720694, -106.423461.';

    #[Locked]
    public string $tab = 'buildings';

    /** El elemento que se edita; null es un alta. */
    #[Locked]
    public ?string $elementId = null;

    /** De quién cuelga un alta: en Espacios, el edificio del catálogo (`building_id`) y en Estacionamientos, el elemento del estacionamiento, los que la página tiene en su filtro. */
    #[Locked]
    public ?string $parentId = null;

    /** El `updated_at` del elemento al abrirlo. */
    #[Locked]
    public ?string $loadedAt = null;

    /** Los textos de las coordenadas tal como se abrieron. */
    #[Locked]
    public array $loadedPoints = [];

    /** Los campos y atributos de la pestaña (`fields` y `attributes`) tal como se abrieron; vacío en un alta. */
    #[Locked]
    public array $loaded = [];

    /** La ruta de la foto guardada. */
    #[Locked]
    public ?string $photoPath = null;

    #[Locked]
    public bool $isActive = true;

    /** Si el elemento abierto se puede ocultar (`hideable` de la pestaña): el terreno del campus no. */
    #[Locked]
    public bool $hideable = true;

    /** Si el elemento abierto se elimina desde el editor (MP-07, `MapElementKind::deletable`). */
    #[Locked]
    public bool $deletable = false;

    /** Cuántas filas de cajones se van con un estacionamiento que se elimina. */
    #[Locked]
    public int $rowCount = 0;

    /** El elemento del edificio abierto, si tiene edificio del catálogo: la sección «Espacios» lo abre. */
    #[Locked]
    public ?string $spacesOf = null;

    /** El modal de «Eliminar». */
    public bool $showDelete = false;

    /** Lo que se edita: la etiqueta del elemento o, en un alta, la de la pestaña («Nuevo edificio», «Nuevo espacio»). */
    #[Locked]
    public string $heading = '';

    /** @var array<string, mixed> */
    public array $form = [];

    /** El archivo temporal de la foto nueva. */
    public $photo = null;

    /**
     * @param  ?int  $floor  el piso con que la página abre un alta (el de su filtro)
     */
    public function mount(string $tab, ?string $elementId = null, ?string $parentId = null, ?int $floor = null): void
    {
        abort_if(MapEditorTab::tryFrom($tab) === null, 404);

        $this->tab = $tab;
        $this->elementId = $elementId;
        $this->parentId = $parentId;
        $element = $this->guard();
        $definition = $this->tab();
        $editorTab = $this->editorTab();
        // Un elemento que no es de esta pestaña, por su tipo o por su lugar (dentro de un edificio o afuera), no se abre con su formulario.
        abort_if($element !== null && ! $editorTab->holds($element->kind, $element->building_id !== null), 404);

        $this->form = array_fill_keys([...$definition['fields'], ...$definition['attributes']], null);
        $this->heading = $element?->listLabel ?? $editorTab->newLabel() ?? '';
        $this->hideable = $definition['hideable']($element);

        if ($element !== null) {
            $this->form = [...$this->form, ...Arr::only($element->attributes, $definition['attributes'])];
            $this->form['points'] = array_map(fn (array $point): string => MapCoordinate::format($point[0], $point[1]), $element->points);
            $this->photoPath = $element->attributes['photo'] ?? null;
            $this->isActive = $element->is_active;
            $this->spacesOf = $element->kind === MapElementKind::Building && $element->building_id !== null ? $element->id : null;
            $this->deletable = $element->kind->deletable($element->building_id);
            $this->rowCount = $element->kind === MapElementKind::Parking ? app(MapElementQuery::class)->stallRowCount($element->id) : 0;
            $this->loadedAt = $element->updated_at?->toIso8601String();
        }

        $definition['load']($element, $floor);
        // Después de `load`: en un alta, el tipo que la pestaña deja elegido decide cuántos renglones abren.
        $this->form['points'] ??= array_fill(0, $this->defaultRows(), '');
        $this->previewPoints();

        if ($element !== null) {
            $this->loadedPoints = $this->form['points'];
            $this->loaded = Arr::only($this->form, [...$definition['fields'], ...$definition['attributes']]);
        }
    }

    public function addPoint(): void
    {
        $this->guard();

        if (count($this->form['points']) < $this->shape()->maxPoints()) {
            $this->form['points'][] = '';
        }
    }

    public function removePoint(int $index): void
    {
        $this->guard();

        if (count($this->form['points']) > $this->shape()->minPoints()) {
            unset($this->form['points'][$index]);
            $this->form['points'] = array_values($this->form['points']);
            $this->previewPoints();
        }
    }

    public function updatedForm(mixed $value, string $key): void
    {
        if (str_starts_with($key, 'points')) {
            $this->previewPoints();

            return;
        }

        if ($key === 'count') {
            $this->countTouched = true;
        }

        $updated = $this->tab()['updated'] ?? null;

        if ($updated !== null) {
            $updated($key);
        }

        if (in_array($key, ['kind', 'count', 'stall', 'side', 'depth'], true)) {
            $this->previewPoints();
        }
    }

    /**
     * El visor devuelve lo que el admin dibujó (metros): se vuelven los renglones del formulario. El renglón que no se
     * movió (a 0.06 m o menos) conserva su texto; `$seq` vuelve en la vista previa para que el visor reconozca su eco.
     *
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function drawn(array $points, bool $closed = false, int $seq = 0): void
    {
        $this->guard();

        $valid = array_is_list($points) && count($points) <= $this->shape()->maxPoints() && array_all($points, fn (mixed $point): bool => is_array($point)
            && array_is_list($point) && count($point) === 2 && is_numeric($point[0]) && is_numeric($point[1]) && is_finite((float) $point[0]) && is_finite((float) $point[1]));

        if (! $valid) {
            $this->failWith(ValidationException::withMessages(['points' => 'El dibujo no es una lista de puntos válida.']));

            return;
        }

        $this->resetErrorBag('form.points');
        $projection = app(MapProjection::class);
        $texts = [];

        foreach (array_values($points) as $index => [$x, $z]) {
            $old = MapCoordinate::parse((string) ($this->form['points'][$index] ?? ''));
            $kept = $old !== null && hypot(...array_map(fn (float $a, float $b): float => $a - $b, $projection->toMeters(...$old), [(float) $x, (float) $z])) <= 0.06;
            $texts[] = $kept ? $this->form['points'][$index] : MapCoordinate::format(...$projection->toLatLng((float) $x, (float) $z));
        }

        $this->form['points'] = $texts;

        if ($this->kind() === MapElementKind::StallRow && count($points) === 2) {
            $this->proposeStallCount(hypot($points[1][0] - $points[0][0], $points[1][1] - $points[0][1]));
        }

        $this->previewPoints($seq);
    }

    public function saveElement(): void
    {
        $element = $this->guard();
        $definition = $this->tab();
        // Una pestaña sin foto no la recibe.
        $this->photo = $definition['photo'] ? $this->photo : null;
        // Campos, coordenadas y foto en una sola vuelta: con cualquier falta no se escribe nada.
        $this->validate($definition['rules']() + $this->pointRules() + ($this->photo === null ? [] : ['photo' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240']]), $this->messages());

        $data = $definition['data']($element);

        // Sin cambios en los textos, `points` no viaja y los guardados quedan exactos.
        if ($element === null || $this->form['points'] !== $this->loadedPoints) {
            $data['points'] = $this->points($element);
        }

        $authorize = $definition['authorize'] ?? null;

        try {
            if ($authorize !== null) {
                $authorize($element, $data);
            }

            $saved = $definition['save']($this->campus(), $element, $data, $element === null ? null : $this->loadedAtDate());
        } catch (ValidationException $e) {
            $this->failWith($e);

            return;
        }

        if ($this->photo !== null && ! $this->attachPhoto($saved)) {
            return;
        }

        $this->finish();
    }

    public function hideElement(): void
    {
        $this->toggleActive(false);
    }

    public function showElement(): void
    {
        $this->toggleActive(true);
    }

    public function deleteElement(): void
    {
        $element = $this->guard();

        if ($element === null) {
            return;
        }

        abort_unless($this->deletable, 403);
        $this->authorize('delete', $element);

        try {
            app(DeleteMapElement::class)->handle($element);
        } catch (ValidationException $e) {
            $this->failWith($e);

            return;
        }

        $this->showDelete = false;
        $this->finish();
    }

    /**
     * Quita la foto de una vez, sin esperar a «Guardar».
     */
    public function removePhoto(): void
    {
        $element = $this->guard();
        abort_unless($this->tab()['photo'], 403);

        if ($element === null) {
            return;
        }

        try {
            $element = app(UpdateMapElement::class)->handle($element, ['attributes' => ['photo' => null]], $this->loadedAtDate());
        } catch (ValidationException $e) {
            $this->failWith($e);

            return;
        }

        $this->loadedAt = $element->updated_at?->toIso8601String();
        $this->photoPath = null;
        $this->dispatch('map-element-changed');
    }

    /**
     * @return array<string, mixed>
     */
    public function with(): array
    {
        $shape = $this->shape();
        $definition = $this->tab();

        return $definition['options']() + [
            'view' => $definition['view'],
            'hasPhoto' => $definition['photo'],
            'creating' => $this->elementId === null,
            'canAddPoint' => count($this->form['points']) < $shape->maxPoints(),
            'canRemovePoint' => count($this->form['points']) > $shape->minPoints(),
            'draw' => $this->isDrawn(),
            'measures' => $this->measures(),
            'preview' => $this->photo !== null && $this->photo->isPreviewable() ? $this->photo->temporaryUrl() : $this->photoPath,
        ];
    }

    /**
     * Lo que la pestaña sabe, en un solo lugar (su trait):
     *
     * - `view`: el parcial de sus campos (Views/map-editor/fields);
     * - `photo` (opcional, por omisión no): si lleva foto, y `hideable` (opcional, por omisión sí): si el elemento abierto se
     *   puede ocultar (el terreno del campus no);
     * - `fields`: sus campos que no son atributos, y `attributes`: las llaves de `attributes` que lleva el formulario; de
     *   los dos se guarda `loaded`, lo que se abrió;
     * - `load`: pone en `form` lo suyo, del elemento o, en un alta (null), de donde se abrió (`parentId` y el piso);
     * - `updated` (opcional): lo que hace cuando el admin cambia uno de sus campos;
     * - `rules`: la forma de sus campos, y `options`: lo que su parcial lista y, si la tiene, `saveNote`, la línea que va
     *   arriba de «Guardar» con lo que el guardado hará además de guardar;
     * - `data`: lo que manda a su Action, sin las coordenadas;
     * - `authorize` (opcional): la policy del catálogo que su guardado escribe; sin catálogo, no hay nada que pedir;
     * - `save`: su Action, con el campus, el elemento, los datos y el `updated_at` que se vio;
     * - `errors`: llave del error de la Action => campo del formulario, para las que no se llaman como su campo.
     *
     * @return array{view: string, photo: bool, hideable: Closure(?MapElement): bool, fields: list<string>, attributes: list<string>,
     *     errors: array<string, string>, load: Closure(?MapElement, ?int): void, updated?: Closure(string): void, rules: Closure(): array<string, mixed>,
     *     options: Closure(): array<string, mixed>, data: Closure(?MapElement): array<string, mixed>,
     *     authorize?: Closure(?MapElement, array<string, mixed>): void,
     *     save: Closure(Campus, ?MapElement, array<string, mixed>, ?Carbon): MapElement}
     */
    private function tab(): array
    {
        return match ($this->editorTab()) {
            MapEditorTab::Buildings => $this->buildingsTab(),
            MapEditorTab::Spaces => $this->spacesTab(),
            MapEditorTab::Entrances => $this->entrancesTab(),
            MapEditorTab::Walkways => $this->walkwaysTab(),
            MapEditorTab::Areas => $this->areasTab(),
            MapEditorTab::Parkings => $this->stallRowsTab(),
        } + ['photo' => false, 'hideable' => fn (): bool => true];
    }

    private function editorTab(): MapEditorTab
    {
        return MapEditorTab::from($this->tab);
    }

    /**
     * Los campos de `$keys` cuyo texto ya no es el que se abrió (en un alta, todos): es lo que viaja, para no regresar
     * un cambio hecho en el catálogo con el formulario abierto.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function changed(array $keys): array
    {
        return array_diff_assoc(Arr::only($this->form, $keys), $this->loaded);
    }

    /**
     * El nombre, como lo mandan las pestañas que lo llevan: lo que cambió, y vacío es ninguno (null).
     *
     * @return array{name?: ?string}
     */
    private function changedName(): array
    {
        return array_map(fn (mixed $name): ?string => filled($name) ? trim($name) : null, $this->changed(['name']));
    }

    /**
     * El guardado de las pestañas que no escriben catálogo: CreateMapElement en un alta, UpdateMapElement en una edición.
     *
     * @return Closure(Campus, ?MapElement, array<string, mixed>, ?Carbon): MapElement
     */
    private function plainSave(): Closure
    {
        return fn (Campus $campus, ?MapElement $element, array $data, ?Carbon $expected): MapElement => $element === null
            ? app(CreateMapElement::class)->handle($campus, $this->kind(), $data)
            : app(UpdateMapElement::class)->handle($element, $data, $expected);
    }

    /**
     * Quien llama puede con el elemento o, en un alta, con el campus del mapa. Un id que no es del campus es 404.
     */
    private function guard(): ?MapElement
    {
        $campus = $this->campus();

        if ($this->elementId === null) {
            $this->authorize('create', [MapElement::class, $campus]);

            return null;
        }

        $element = app(MapElementQuery::class)->find($campus->id, $this->elementId);
        abort_if($element === null, 404);
        $this->authorize('update', $element);

        return $element;
    }

    private function campus(): Campus
    {
        return app(MapElementQuery::class)->mapCampus() ?? abort(404);
    }

    /**
     * El tipo que el formulario tiene elegido entre los de su pestaña; mientras no haya uno, el primero.
     */
    private function kind(): MapElementKind
    {
        $kinds = $this->editorTab()->kinds();

        return array_find($kinds, fn (MapElementKind $kind): bool => $kind->value === ($this->form['kind'] ?? null)) ?? $kinds[0];
    }

    private function shape(): MapShape
    {
        return $this->kind()->shape();
    }

    private function defaultRows(): int
    {
        return match ($this->shape()) {
            MapShape::Polygon => 4,
            MapShape::Point => 1,
            default => 2,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function pointRules(): array
    {
        return [
            'form.points' => ['array'],
            'form.points.*' => ['bail', 'required', 'string', function (string $attribute, string $value, Closure $fail): void {
                if (MapCoordinate::parse($value) === null) {
                    $fail(self::POINT_MESSAGE);
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'required' => 'Este campo es obligatorio.',
            'integer' => 'Escribe un número entero.',
            'numeric' => 'Escribe un número.',
            'string' => 'Escribe un texto.',
            'in' => 'Elige una opción de la lista.',
            'max' => 'Es demasiado largo.',
            'form.points.*.required' => self::POINT_MESSAGE,
            'form.points.*.string' => self::POINT_MESSAGE,
            'photo.image' => 'Elige una imagen.',
            'photo.mimes' => 'Solo jpg, png o webp.',
            'photo.max' => 'La foto pesa más de 10 MB.',
            'photo.uploaded' => 'No se pudo subir la foto. Revisa que pese menos de 10 MB.',
        ];
    }

    /**
     * Los deportes de una cancha como opciones de x-select.
     *
     * @return list<array{id: string, name: string}>
     */
    private function sportOptions(): array
    {
        return array_map(fn (string $id, string $name): array => ['id' => $id, 'name' => $name], array_keys(MapElementRules::SPORTS), MapElementRules::SPORTS);
    }

    /**
     * Los puntos que viajan: el renglón cuyo texto sigue como se abrió lleva el punto guardado, con todos sus
     * decimales; el que cambió o se agregó, lo tecleado.
     *
     * @return list<array{0: float, 1: float}>
     */
    private function points(?MapElement $element): array
    {
        $stored = $element?->points ?? [];
        $points = [];

        foreach (array_values($this->form['points']) as $index => $text) {
            $untouched = isset($stored[$index]) && $text === ($this->loadedPoints[$index] ?? null);
            $points[] = $untouched ? $stored[$index] : MapCoordinate::parse($text);
        }

        return $points;
    }

    /**
     * La foto va después de guardar el elemento (un rechazo no deja archivos) y su ruta se escribe con el `updated_at`
     * que dejó el primer guardado. Si falla, se borra el archivo, el elemento ya guardado queda abierto en edición y
     * la página se entera de que cambió.
     */
    private function attachPhoto(MapElement $saved): bool
    {
        $path = null;

        try {
            $path = app(MapPhotos::class)->store($saved, $this->photo->getRealPath());
            $saved = app(UpdateMapElement::class)->handle($saved, ['attributes' => ['photo' => $path]], $saved->updated_at);

            return true;
        } catch (ValidationException $e) {
            $this->failWith($e);
        } catch (InvalidPhoto $e) {
            $this->addError('photo', $e->getMessage());
        } catch (PhotoNotSaved) {
            $this->addError('photo', 'No se pudo guardar la foto. Inténtalo otra vez.');
        }

        if ($path !== null) {
            app(MapPhotos::class)->delete($path);
        }

        $this->adopt($saved);
        $this->dispatch('map-element-changed');
        $this->dispatch('map-editor-reload');

        return false;
    }

    /**
     * Deja el formulario abierto en edición sobre el elemento recién guardado, con su `updated_at` y sus coordenadas.
     */
    private function adopt(MapElement $element): void
    {
        $this->elementId = $element->id;
        $this->heading = $element->listLabel;
        $this->loadedAt = $element->updated_at?->toIso8601String();
        $this->loadedPoints = $this->form['points'] = array_map(fn (array $point): string => MapCoordinate::format($point[0], $point[1]), $element->points);
        $definition = $this->tab();
        $this->loaded = Arr::only($this->form, [...$definition['fields'], ...$definition['attributes']]);
    }

    private function toggleActive(bool $active): void
    {
        $element = $this->guard();

        if ($element === null) {
            return;
        }

        abort_unless($this->hideable, 403);

        try {
            app(UpdateMapElement::class)->handle($element, ['is_active' => $active], $this->loadedAtDate());
        } catch (ValidationException $e) {
            $this->failWith($e);

            return;
        }

        $this->finish();
    }

    private function loadedAtDate(): ?Carbon
    {
        return $this->loadedAt === null ? null : Carbon::parse($this->loadedAt);
    }

    private function finish(): void
    {
        $this->dispatch('map-element-saved');
        $this->dispatch('map-editor-reload');
    }

    /**
     * Cada error de las Actions cae en un campo del formulario: el que diga la pestaña (`errors`), el atributo o el campo
     * de la pestaña con su mismo nombre o, si la pestaña no lo tiene, las coordenadas (un error no se pierde).
     */
    private function failWith(ValidationException $e): void
    {
        $definition = $this->tab();

        foreach ($e->errors() as $key => $messages) {
            $field = $definition['errors'][$key] ?? match (true) {
                $key === 'attributes.photo' => 'photo',
                str_starts_with($key, 'attributes.') && in_array(substr($key, 11), $definition['attributes'], true) => 'form.'.substr($key, 11),
                in_array($key, [...$definition['fields'], 'points'], true) => "form.{$key}",
                default => 'form.points',
            };

            foreach ($messages as $message) {
                $this->addError($field, $message);
            }
        }
    }

    /**
     * Si el visor deja trazar este elemento: su tipo se dibuja y no es de un edificio (un estacionamiento interior no).
     */
    private function isDrawn(): bool
    {
        // La pestaña Espacios guarda lo de dentro de un edificio; lo de las demás está afuera.
        $insideBuilding = $this->editorTab() === MapEditorTab::Spaces;

        return $this->kind()->isDrawn() && ! $insideBuilding;
    }

    /**
     * Los puntos legibles del formulario, en metros.
     *
     * @return list<array{0: float, 1: float}>
     */
    private function metersOfPoints(): array
    {
        $projection = app(MapProjection::class);
        $points = [];

        foreach ($this->form['points'] as $text) {
            $point = MapCoordinate::parse((string) $text);

            if ($point !== null) {
                $points[] = $projection->toMeters($point[0], $point[1]);
            }
        }

        return $points;
    }

    /** El largo de la línea que forman los puntos del formulario, en metros. */
    private function pointsLength(): float
    {
        $points = $this->metersOfPoints();
        $length = 0.0;

        for ($i = 1; $i < count($points); $i++) {
            $length += hypot($points[$i][0] - $points[$i - 1][0], $points[$i][1] - $points[$i - 1][1]);
        }

        return $length;
    }

    /**
     * Largo, área y ancho de cajón de lo que hay en el formulario, en metros con un decimal.
     *
     * @return array{length?: float, area?: float, cellWidth?: float, cellWarning?: bool}
     */
    private function measures(): array
    {
        $points = $this->metersOfPoints();
        $measures = [];

        if (in_array($this->shape(), [MapShape::Line, MapShape::Segment], true) && count($points) >= 2) {
            $length = $this->pointsLength();
            $measures['length'] = round($length, 1);
            $count = $this->form['count'] ?? null;

            if ($this->kind() === MapElementKind::StallRow && is_numeric($count) && $count >= 1) {
                $width = $length / (int) $count;
                $measures['cellWidth'] = round($width, 1);
                $measures['cellWarning'] = $width < MapElementRules::MIN_STALL_WIDTH || $width > MapElementRules::MAX_STALL_WIDTH;
            }
        }

        if ($this->shape() === MapShape::Polygon && count($points) >= 3) {
            $twice = 0.0;

            foreach ($points as $i => [$x, $z]) {
                [$nx, $nz] = $points[($i + 1) % count($points)];
                $twice += $x * $nz - $nx * $z;
            }

            $measures['area'] = round(abs($twice) / 2, 1);
        }

        return $measures;
    }

    /**
     * Un campo del formulario como texto. `form` es del navegador: lo que falta o no es un texto es vacío.
     */
    private function text(string $key): string
    {
        $value = $this->form[$key] ?? null;

        return is_string($value) ? $value : '';
    }

    /**
     * El visor dibuja lo que se teclea. Con `draw`, todos los puntos legibles (se está trazando); sin él, nada mientras no
     * alcancen para la forma. `$echo` es el `seq` de `drawn()`.
     */
    private function previewPoints(?int $echo = null): void
    {
        $draw = $this->isDrawn();
        $points = $this->metersOfPoints();
        $detail = [
            'shape' => $this->shape()->value,
            'points' => $draw || count($points) >= $this->shape()->minPoints() ? $points : [],
            'draw' => $draw,
            'snap' => $this->kind() === MapElementKind::Walkway,
            'adding' => $this->elementId === null,
            'stay' => true,
        ];

        if ($echo !== null) {
            $detail['echo'] = $echo;
        }

        if ($this->kind() === MapElementKind::StallRow) {
            // El visor arma un plano por cajón en cada vista previa: no más de los que MP-10 deja guardar.
            $count = is_numeric($this->form['count'] ?? null) ? min((int) $this->form['count'], MapElementRules::MAX_STALLS) : 0;
            $detail['row'] = ['n' => $count, 't' => $this->text('stall'), 'side' => $this->text('side'), 'depth' => (float) ($this->form['depth'] ?? 0)];
        }

        $this->dispatch('map-editor-preview', ...$detail);
    }
};
