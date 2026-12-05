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
use App\Modules\Facilities\Models\MapElement;
use App\Modules\Facilities\Queries\MapElementQuery;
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
 * El componente valida la forma de lo que se teclea, llama a las Actions y pinta; las reglas del mapa son de las Actions
 * y sus errores caen en el campo del formulario (`failWith`). Cada método autoriza con MapElementPolicy: `create` sobre
 * el campus del mapa en un alta, `update` sobre el elemento en lo demás (MP-06). Guardar manda el `updated_at` que se vio
 * al abrir: si otra sesión cambió el elemento, la Action no guarda. Los puntos solo se mandan si el texto de alguna
 * coordenada cambió, para no redondear a 6 decimales los que se importaron. Avisa al visor con `map-editor-preview`
 * (en metros) y `map-editor-reload`, y a la página con `map-element-saved`.
 */
new class extends Component
{
    use WithFileUploads;

    /** Pestaña → tipo, vista de campos (Views/map-editor/fields) y llaves de `attributes` que lleva. */
    private const array TABS = [
        'buildings' => [
            'kind' => MapElementKind::Building,
            'view' => 'building',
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

    /** La ruta de la foto guardada. */
    #[Locked]
    public ?string $photoPath = null;

    /** Las claves de departamento guardadas al abrir: se ofrecen aunque ya no estén en el catálogo. */
    #[Locked]
    public array $storedDepartments = [];

    #[Locked]
    public bool $isActive = true;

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
        $this->resetErrorBag();
        $this->validate($this->rules(), $this->messages());
        $this->validatePhoto();

        $points = $this->parsePoints();

        if ($points === null || $this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $data = ['code' => (string) $this->form['code'], 'name' => (string) $this->form['name'], 'attributes' => $this->attributeValues()];

        // Sin cambios en los textos, `points` no viaja y los guardados quedan exactos.
        if ($element === null || $this->form['points'] !== $this->loadedPoints) {
            $data['points'] = $points;
        }

        try {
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
                'form.name' => ['required', 'string', 'max:120'],
                'form.category' => ['required', Rule::in(array_keys(MapElementRules::CATEGORIES))],
                'form.floors' => ['required', 'integer'],
                'form.height' => ['nullable', 'numeric'],
                'form.description' => ['nullable', 'string'],
                'form.phone' => ['nullable', 'string'],
                'form.synonyms' => ['nullable', 'string'],
                'form.departments' => ['array'],
                'form.departments.*' => ['string'],
                'form.points' => ['array'],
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
        ];
    }

    /**
     * Las coordenadas del formulario como pares [lat, lng]; un renglón ilegible es un error en `form.points.<i>`.
     *
     * @return list<array{0: float, 1: float}>|null null si alguno no se pudo leer
     */
    private function parsePoints(): ?array
    {
        $points = [];

        foreach (array_values($this->form['points']) as $index => $text) {
            $point = MapCoordinate::parse((string) $text);

            if ($point === null) {
                $this->addError("form.points.{$index}", self::POINT_MESSAGE);
            }

            $points[] = $point;
        }

        return in_array(null, $points, true) ? null : $points;
    }

    private function validatePhoto(): void
    {
        if ($this->photo === null) {
            return;
        }

        try {
            $this->validate(['photo' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240']], [
                'photo.image' => 'Elige una imagen.',
                'photo.mimes' => 'Solo jpg, png o webp.',
                'photo.max' => 'La foto pesa más de 10 MB.',
                'photo.uploaded' => 'No se pudo subir la foto. Revisa que pese menos de 10 MB.',
            ]);
        } catch (ValidationException) {
            // Los mensajes ya quedaron en el error bag.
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
        $this->loadedAt = $element->updated_at?->toIso8601String();
        $this->loadedPoints = $this->form['points'] = array_map(fn (array $point): string => MapCoordinate::format($point[0], $point[1]), $element->points);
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
