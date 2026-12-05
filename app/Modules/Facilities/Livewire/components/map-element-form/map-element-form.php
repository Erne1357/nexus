<?php

use App\Modules\Academic\Queries\DepartmentQuery;
use App\Modules\Core\Exceptions\InvalidPhoto;
use App\Modules\Core\Exceptions\PhotoNotSaved;
use App\Modules\Core\Models\Campus;
use App\Modules\Core\Queries\KeyLookup;
use App\Modules\Facilities\Actions\SaveMapBuilding;
use App\Modules\Facilities\Actions\UpdateMapElement;
use App\Modules\Facilities\Enums\MapElementKind;
use App\Modules\Facilities\Enums\MapShape;
use App\Modules\Facilities\Models\Building;
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\BuildingQuery;
use App\Modules\Facilities\Queries\MapElementQuery;
use App\Modules\Facilities\Rules\BuildingRules;
use App\Modules\Facilities\Rules\MapElementRules;
use App\Modules\Facilities\Support\MapCoordinate;
use App\Modules\Facilities\Support\MapPhotos;
use App\Modules\Facilities\Support\MapProjection;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * El formulario del editor del mapa (MP-06): alta o edición de un elemento de la pestaña, con sus coordenadas tecleadas
 * como «latitud, longitud», un renglón por punto (no se dibuja). Hoy solo trae la pestaña de edificios; cada pestaña
 * nueva es una fila de TABS (tipo, vista de campos, llaves de `attributes`), un caso de `rules()` y uno de `persist()`.
 *
 * El componente valida la forma de lo que se teclea (campos, coordenadas y foto en una sola vuelta: con cualquier falta
 * no escribe nada), llama a las Actions y pinta; las reglas del mapa son de las Actions y sus errores caen en el campo
 * del formulario (`failWith`). Cada método autoriza con MapElementPolicy: `create` sobre el campus del mapa en un alta,
 * `update` sobre el elemento en lo demás (MP-06); y como guardar un edificio también escribe el catálogo de Edificios,
 * `authorizeCatalog` pide además BuildingPolicy cuando el guardado va a crear, restaurar o renombrar un edificio (MP-09).
 *
 * Guardar manda el `updated_at` que se vio al abrir: si otra sesión cambió el elemento, la Action no guarda. Y manda solo
 * lo que el admin cambió: la clave y el nombre del catálogo viajan únicamente si su texto ya no es el que se abrió (un
 * cambio hecho en Edificios con el formulario abierto no se regresa), y de las coordenadas, el renglón que no se tocó
 * lleva el punto guardado con todos sus decimales y solo el tocado o agregado sale de lo tecleado (6 decimales). Avisa
 * al visor con `map-editor-preview` (en metros) y `map-editor-reload`, y a la página con `map-element-saved`.
 */
new class extends Component
{
    use WithFileUploads;

    /** Pestaña → tipo, vista de campos (Views/map-editor/fields), encabezado de un alta y llaves de `attributes` que lleva. */
    private const array TABS = [
        'buildings' => [
            'kind' => MapElementKind::Building,
            'view' => 'building',
            'new' => 'Nuevo edificio',
            'attributes' => ['category', 'floors', 'height', 'description', 'phone', 'synonyms', 'departments'],
        ],
    ];

    private const string POINT_MESSAGE = 'Escribe la coordenada como latitud, longitud; por ejemplo 31.720694, -106.423461.';

    #[Locked]
    public string $tab = 'buildings';

    /** El elemento que se edita; null es un alta. */
    #[Locked]
    public ?string $elementId = null;

    #[Locked]
    public ?string $parentId = null;

    /** El `updated_at` del elemento al abrirlo. */
    #[Locked]
    public ?string $loadedAt = null;

    /** Los textos de las coordenadas tal como se abrieron. */
    #[Locked]
    public array $loadedPoints = [];

    /** La clave y el nombre del catálogo tal como se abrieron; vacío en un alta. */
    #[Locked]
    public array $loadedCatalog = [];

    /** La ruta de la foto guardada. */
    #[Locked]
    public ?string $photoPath = null;

    /** Las claves de departamento guardadas al abrir: se ofrecen aunque ya no estén en el catálogo. */
    #[Locked]
    public array $storedDepartments = [];

    #[Locked]
    public bool $isActive = true;

    /** Lo que se edita: la etiqueta del elemento o, en un alta, la de la pestaña («Nuevo edificio»). */
    #[Locked]
    public string $heading = '';

    /** @var array<string, mixed> */
    public array $form = [];

    /** El archivo temporal de la foto nueva. */
    public $photo = null;

    public function mount(string $tab, ?string $elementId = null, ?string $parentId = null): void
    {
        abort_unless(array_key_exists($tab, self::TABS), 404);

        $this->tab = $tab;
        $this->elementId = $elementId;
        $this->parentId = $parentId;
        $element = $this->guard();

        $this->form = array_fill_keys(['name', 'code', 'category', 'floors', 'height', 'description', 'phone', 'synonyms', 'kind', 'building_id', 'floor',
            'room_code', 'room_type', 'capacity', 'department_id', 'width', 'sport', 'count', 'stall', 'side', 'depth'], null);
        $this->form['departments'] = [];
        $this->form['points'] = array_fill(0, $this->defaultRows(), '');
        $this->heading = $element?->label ?? self::TABS[$tab]['new'];

        if ($element !== null) {
            $this->load($element);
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
        }
    }

    public function saveElement(): void
    {
        $element = $this->guard();
        // Campos, coordenadas y foto en una sola vuelta: con cualquier falta no se escribe nada.
        $this->validate($this->rules() + ($this->photo === null ? [] : ['photo' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240']]), $this->messages());

        // La clave y el nombre viajan solo si su texto cambió: lo que el admin no tocó se queda como esté en el catálogo.
        $data = ['attributes' => $this->attributeValues()] + array_diff_assoc(Arr::only($this->form, ['code', 'name']), $this->loadedCatalog);

        // Sin cambios en los textos, `points` no viaja y los guardados quedan exactos.
        if ($element === null || $this->form['points'] !== $this->loadedPoints) {
            $data['points'] = $this->points($element);
        }

        try {
            $this->authorizeCatalog($element, $data);
            $saved = $this->persist($element, $data);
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

    /**
     * Quita la foto de una vez, sin esperar a «Guardar».
     */
    public function removePhoto(): void
    {
        $element = $this->guard();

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
    public function with(DepartmentQuery $departments): array
    {
        $shape = $this->shape();

        return [
            'view' => self::TABS[$this->tab]['view'],
            'creating' => $this->elementId === null,
            'categories' => array_map(fn (string $label, string $value): array => ['id' => $value, 'name' => $label], MapElementRules::CATEGORIES, array_keys(MapElementRules::CATEGORIES)),
            'floorOptions' => [['id' => 1, 'name' => '1 piso'], ['id' => 2, 'name' => '2 pisos']],
            'departmentOptions' => $this->departmentOptions($departments),
            'canAddPoint' => count($this->form['points']) < $shape->maxPoints(),
            'canRemovePoint' => count($this->form['points']) > $shape->minPoints(),
            'preview' => $this->photo !== null && $this->photo->isPreviewable() ? $this->photo->temporaryUrl() : $this->photoPath,
        ];
    }

    /**
     * Los departamentos activos como «clave · nombre» y, al final, los guardados que no están entre ellos.
     *
     * @return list<array{id: string, name: string}>
     */
    private function departmentOptions(DepartmentQuery $departments): array
    {
        $options = $departments->codeOptions();
        $known = array_column($options, 'id');

        foreach ($this->storedDepartments as $code) {
            if (! in_array($code, $known, true)) {
                $options[] = ['id' => $code, 'name' => "{$code} (inactivo o fuera del catálogo)"];
            }
        }

        return $options;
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

        $element = KeyLookup::find(MapElement::query()->where('campus_id', $campus->id)->with('building'), $this->elementId);
        abort_if($element === null, 404);
        $this->authorize('update', $element);

        return $element;
    }

    private function campus(): Campus
    {
        return app(MapElementQuery::class)->mapCampus() ?? abort(404);
    }

    private function kind(): MapElementKind
    {
        return self::TABS[$this->tab]['kind'];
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

    private function load(MapElement $element): void
    {
        $attributes = $element->attributes;

        $this->form['name'] = $element->building?->name ?? $element->name;
        $this->form['code'] = $element->building?->code;
        $this->form['points'] = array_map(fn (array $point): string => MapCoordinate::format($point[0], $point[1]), $element->points);

        foreach (self::TABS[$this->tab]['attributes'] as $key) {
            $this->form[$key] = $attributes[$key] ?? ($key === 'departments' ? [] : null);
        }

        $this->loadedPoints = $this->form['points'];
        $this->loadedCatalog = Arr::only($this->form, ['code', 'name']);
        $this->storedDepartments = $this->form['departments'];
        $this->photoPath = $attributes['photo'] ?? null;
        $this->isActive = $element->is_active;
        $this->loadedAt = $element->updated_at?->toIso8601String();
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return match ($this->tab) {
            'buildings' => [
                'form.code' => ['required', 'string', 'max:20'],
                // Los límites de la clave y el nombre son los del catálogo de Edificios.
                'form.name' => ['required', 'string', 'max:255'],
                'form.category' => ['required', Rule::in(array_keys(MapElementRules::CATEGORIES))],
                'form.floors' => ['required', 'integer'],
                'form.height' => ['nullable', 'numeric'],
                'form.description' => ['nullable', 'string'],
                'form.phone' => ['nullable', 'string'],
                'form.synonyms' => ['nullable', 'string'],
                'form.departments' => ['array'],
                'form.departments.*' => ['string'],
                'form.points' => ['array'],
                'form.points.*' => ['bail', 'required', 'string', function (string $attribute, string $value, Closure $fail): void {
                    if (MapCoordinate::parse($value) === null) {
                        $fail(self::POINT_MESSAGE);
                    }
                }],
            ],
        };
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
     * Guardar un edificio también escribe el catálogo de Edificios, así que además pide su policy (MP-06, MP-09):
     * `create` sobre el campus si el guardado va a crear o restaurar un edificio, y `update` sobre el edificio ligado
     * si le va a cambiar la clave o el nombre. Lo que solo toca el mapa no pide nada del catálogo.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException si la clave o el nombre no pasan las reglas del catálogo
     */
    private function authorizeCatalog(?MapElement $element, array $data): void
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

    /**
     * @return array<string, mixed>
     */
    private function attributeValues(): array
    {
        return Arr::only($this->form, self::TABS[$this->tab]['attributes']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function persist(?MapElement $element, array $data): MapElement
    {
        return match ($this->tab) {
            'buildings' => app(SaveMapBuilding::class)->handle($this->campus(), $element, $data, $element === null ? null : $this->loadedAtDate()),
        };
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
        $this->heading = $element->label;
        $this->loadedAt = $element->updated_at?->toIso8601String();
        $this->loadedPoints = $this->form['points'] = array_map(fn (array $point): string => MapCoordinate::format($point[0], $point[1]), $element->points);
        $this->loadedCatalog = Arr::only($this->form, ['code', 'name']);
    }

    private function toggleActive(bool $active): void
    {
        $element = $this->guard();

        if ($element === null) {
            return;
        }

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
     * Cada error de las Actions cae en un campo del formulario: la llave del atributo, el campo con su mismo nombre o,
     * si no se conoce, las coordenadas (un error no se pierde).
     */
    private function failWith(ValidationException $e): void
    {
        foreach ($e->errors() as $key => $messages) {
            $field = match (true) {
                $key === 'attributes.photo' => 'photo',
                str_starts_with($key, 'attributes.') => 'form.'.substr($key, 11),
                in_array($key, ['name', 'code', 'kind', 'floor', 'building_id', 'room_id', 'parent_id', 'points'], true) => "form.{$key}",
                default => 'form.points',
            };

            foreach ($messages as $message) {
                $this->addError($field, $message);
            }
        }
    }

    /**
     * El visor dibuja lo que se teclea: las coordenadas legibles en metros, o nada si no alcanzan para la forma.
     */
    private function previewPoints(): void
    {
        $projection = app(MapProjection::class);
        $points = [];

        foreach ($this->form['points'] as $text) {
            $point = MapCoordinate::parse((string) $text);

            if ($point !== null) {
                $points[] = $projection->toMeters($point[0], $point[1]);
            }
        }

        $this->dispatch('map-editor-preview', shape: $this->shape()->value, points: count($points) < $this->shape()->minPoints() ? [] : $points);
    }
};
