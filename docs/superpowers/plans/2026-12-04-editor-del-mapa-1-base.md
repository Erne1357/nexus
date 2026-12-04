# Editor del mapa · Plan 1 de 2: el mapa sale de la base (etapas 1 y 2)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Que el mapa del campus lea una sola publicación en JSON que arma el servidor, primero desde los archivos actuales y después desde tablas editables, sin que el mapa cambie a la vista.

**Architecture:** El servidor convierte la geometría a una lista de elementos (`MapElementData`) y de ahí arma un JSON compacto en metros (`CampusMapPayload`). La lista sale de los archivos de hoy (`LegacyCampusMap`) o de la tabla `map_elements`. Publicar guarda ese JSON en `map_publications`; una ruta con sesión lo sirve con una dirección que lleva su hash, para que el navegador lo guarde para siempre.

**Tech Stack:** Laravel 13 + Octane, Livewire 4, PostgreSQL 18, Valkey, Pest 5, three.js 0.184 compilado por Vite. Todo corre en Docker.

**Spec:** `docs/superpowers/specs/2026-12-03-editor-del-mapa-design.md`. Quien ejecuta lee los dos documentos. El plan 2 (`2026-12-04-editor-del-mapa-2-editor.md`) construye el editor sobre lo que este entrega.

## Global Constraints

- Todo comando corre en el contenedor, dentro del worktree de la tarea. En este plan `dx` abrevia `docker compose exec -w /app/.worktrees/<rama> app`.
- Módulo Facilities. Escrituras solo por Actions (transacción, bitácora con `activity()`, evento `ShouldDispatchAfterCommit`); lecturas de pantallas por Queries; Policies con `AuthorizesActor`.
- Llaves UUIDv7 (`HasUuids`, `default uuidv7()`), `is_active` y `SoftDeletes`. Nada se borra físicamente.
- Sin dependencias nuevas de Composer ni de npm.
- Migraciones expand/contract: solo tablas nuevas y columnas con `nullable()` o `default()`. Ningún dato en migraciones.
- Código, tablas, rutas y commits en inglés; interfaz, mensajes de validación, documentación y descripciones de pruebas en español.
- Pruebas con Pest contra PostgreSQL. `phpunit.xml` apaga el visor 3D (`CAMPUS_MAP_3D=false`); una prueba que lo necesite lo enciende con `config(['nexus.campus_map_3d' => true])`.
- Las funciones auxiliares de un archivo de Pest son globales: cada una lleva un nombre único (`tests/Arch/TestHelpersTest.php`).
- Pint antes de cada commit: `dx ./vendor/bin/pint`.
- Cada PR va al riel `riel/editor-mapa` con squash, de preferencia con menos de 400 líneas netas.
- Valores del diseño, sin cambiarlos:
  - Proyección: `LAT0 = 31.719543`, `LNG0 = -106.421424`, `KX = 111320 · cos(LAT0)`, `KZ = 110540`. `x = (lng − LNG0) · KX`, `z = −(lat − LAT0) · KZ`.
  - Metros con 2 decimales en la publicación.
  - Polígono: 3 a 60 esquinas. Andador: 2 a 60 puntos. Pisos: 1 o 2.
  - Tolerancias: 0.5 m (espacio dentro del edificio, fila dentro del estacionamiento), 10 m (entrada al contorno de su edificio), 100 m (toda coordenada al terreno del campus), 1.5 km (esquinas del terreno al origen).
  - Fila de cajones: 1 a 200 cajones; ancho por cajón de 0.8 a 4 m; fondo por omisión 5 m, 2.2 m para motos.
  - Se conservan 20 publicaciones por campus.
  - Encabezado de la publicación: `Cache-Control: private, max-age=31536000, immutable`.

## Review Focus

Cinco condiciones que el diseño implica y que ninguna prueba cubriría por sí sola. Cada una tiene su prueba en la tarea indicada.

1. **Una pestaña abierta pide un hash viejo después de publicar.** Debe recibir esa publicación, no un 404. Tarea 10.
2. **La carga inicial se corre dos veces, o se interrumpe y se repite.** No duplica elementos ni publica dos veces lo mismo. Tarea 11.
3. **Se publica un borrador sin terreno, o vacío.** Publicar se niega con un mensaje; no guarda un JSON que tumbe el visor. Tarea 10.
4. **Faltan los archivos actuales y no hay publicación** (instalación a medias, limpieza adelantada). El Inicio muestra el marcador estático, no un error de JavaScript. Tarea 5.
5. **Un polígono degenerado:** esquinas repetidas o en línea recta (área cero). Se rechaza al guardar. Tarea 8.

## Modelos por tarea

El diseño pide asignar el modelo según la tarea. En el campo **Modelo** de cada tarea: `fable` es el más capaz, `sonnet` el intermedio y `haiku` el económico. La revisión de cada PR la hace `fable`.

| Tarea | Modelo |
|---|---|
| 1 Proyección y geometría | fable |
| 2 Tipos y datos de los edificios | haiku |
| 3 Lector de los archivos actuales | fable |
| 4 Armado de la publicación | fable |
| 5 Ruta de la publicación y página | fable |
| 6 El visor lee un solo JSON | fable |
| 7 Tablas y modelos | sonnet |
| 8 Reglas de un elemento | sonnet |
| 9 Alta y edición de elementos | fable |
| 10 Publicar y activar | fable |
| 11 Carga inicial | sonnet |
| 12 La normalización sigue al editor | fable |
| 13 Permiso, policy y documentación | sonnet |

## Antes de empezar

Ya está hecho (4 de diciembre de 2026):

- El riel `riel/editor-mapa` existe, sale de `develop` y trae el diseño y los dos planes.
- La tarea **1.105 Editor del mapa del campus** está registrada en `docs/plan/fase-1-catalogos-importacion.md`. Sus subtareas: 1.105.1 (el visor lee un solo JSON, tareas 1 a 6), 1.105.2 (tablas, reglas, acciones y publicación, tareas 7 a 10 y 13) y 1.105.3 (carga inicial y normalización, tareas 11 y 12). Las del plan 2 siguen la numeración.

Falta, y lo decide una persona:

1. Abrir un issue por subtarea y avisar en el de 1.105.3 a quien lleva Imports: cambia lo que hace el paso `mapa` de `imports:migrate-sii`.
2. Por cada PR, su worktree, como dice CONTRIBUTING.md:

```bash
git worktree add -b feature/<issue>-<slug> .worktrees/feature-<issue>-<slug> origin/riel/editor-mapa
cp .env .worktrees/feature-<issue>-<slug>/.env
docker compose exec -w /app/.worktrees/feature-<issue>-<slug> app composer install
docker compose exec -w /app/.worktrees/feature-<issue>-<slug> vite npm install
```

## Estructura de archivos

| Archivo | Responsabilidad |
|---|---|
| `app/Modules/Facilities/Support/MapProjection.php` | Latitud y longitud ↔ metros |
| `app/Modules/Facilities/Support/MapGeometry.php` | Punto en polígono, distancias, centroide, envolvente, desplazar y girar |
| `app/Modules/Facilities/Support/MapElementData.php` | Un elemento del mapa como dato, venga de archivos o de la base |
| `app/Modules/Facilities/Support/LegacyCampusMap.php` | Lee los archivos actuales y entrega elementos |
| `app/Modules/Facilities/Support/CampusMapPayload.php` | Arma, codifica y firma el JSON de la publicación |
| `app/Modules/Facilities/Enums/MapElementKind.php`, `MapShape.php` | Tipos de elemento y forma de cada uno |
| `app/Modules/Facilities/Database/Seeders/data/campus-map-c1-info.php` | Lo que hoy está en `BINFO`, `SPACE_INFO`, `DEPT_IMG` y `ROT_FIX` |
| `app/Modules/Facilities/Queries/CampusMapPublicationQuery.php` | Cuál es la publicación vigente y su dirección |
| `app/Modules/Facilities/Http/Controllers/CampusMapPublication.php` | Sirve una publicación por su hash |
| `app/Modules/Facilities/Models/MapElement.php`, `MapPublication.php` | Borrador y publicaciones |
| `app/Modules/Facilities/Rules/MapElementRules.php` | Reglas de captura por tipo |
| `app/Modules/Facilities/Queries/MapElementQuery.php` | Borrador como datos, faltas y cambios sin publicar |
| `app/Modules/Facilities/Actions/{CreateMapElement,UpdateMapElement,PublishCampusMap,ActivateMapPublication,ImportCampusMap}.php` | Escrituras |
| `app/Modules/Facilities/Console/ImportCampusMapCommand.php` | `facilities:import-campus-map` |
| `app/Modules/Facilities/Policies/MapElementPolicy.php` | Quién edita y publica |
| `resources/js/ubicatec/data.js`, `app.js`, `main.js` | El visor lee la publicación |

---

## Etapa 1 — El visor lee un solo JSON (PR 1.105.1)

### Task 1: Proyección y geometría

**Modelo:** fable

**Files:**
- Create: `app/Modules/Facilities/Support/MapProjection.php`
- Create: `app/Modules/Facilities/Support/MapGeometry.php`
- Test: `tests/Unit/Facilities/MapProjectionTest.php`, `tests/Unit/Facilities/MapGeometryTest.php`

**Interfaces:**
- Produces:

```php
final class MapProjection
{
    public const float LAT0 = 31.719543;
    public const float LNG0 = -106.421424;
    public const float KZ = 110540.0;

    /** @return array{0: float, 1: float} [x, z] en metros: x al este, z al sur */
    public function toMeters(float $lat, float $lng): array;

    /** @return array{0: float, 1: float} [lat, lng] */
    public function toLatLng(float $x, float $z): array;

    /** Distancia en metros del punto al origen del campus. */
    public function metersFromOrigin(float $lat, float $lng): float;
}

/** Todos los puntos son [x, z] en metros; un polígono es una lista de puntos sin repetir el primero al final. */
final class MapGeometry
{
    public function contains(array $polygon, array $point): bool;
    /** 0 si el punto está dentro; si no, su distancia al borde más cercano. */
    public function distanceOutside(array $polygon, array $point): float;
    /** Distancia al borde más cercano, esté dentro o fuera. */
    public function distanceToOutline(array $polygon, array $point): float;
    public function area(array $polygon): float;              // valor absoluto
    public function centroid(array $polygon): array;
    public function convexHull(array $points): array;
    public function offset(array $polygon, float $distance): array;
    public function rotate(array $point, array $center, float $degrees): array;
}
```

`centroid`, `convexHull` y `offset` son el mismo algoritmo, con el mismo orden de salida, que `centroid` (`data.js`), `hull` y `offsetPoly` (`app.js`): cópialos de ahí, no los reinventes. `contains` es el `inPoly` de `app.js`.

- [ ] **Step 1: Escribir las pruebas que fallan**

```php
// tests/Unit/Facilities/MapProjectionTest.php
it('proyecta latitud y longitud a metros con el origen del Campus I', function () {
    $projection = new MapProjection;

    expect($projection->toMeters(31.719543, -106.421424))->toEqualWithDelta([0.0, 0.0], 0.0001)
        ->and($projection->toMeters(31.720543, -106.421424))->toEqualWithDelta([0.0, -110.54], 0.0001)
        ->and($projection->toMeters(31.719543, -106.420424))->toEqualWithDelta([94.6923, 0.0], 0.0001)
        ->and($projection->toMeters(31.721530926714863, -106.42312029970506))->toEqualWithDelta([-160.63, -219.75], 0.005);
});

it('regresa de metros a latitud y longitud sin perder un centímetro', function () {
    $projection = new MapProjection;
    [$lat, $lng] = $projection->toLatLng(-289.55, -62.9);

    expect([$lat, $lng])->toEqualWithDelta([31.7201120, -106.4244818], 0.0000002)
        ->and($projection->toMeters($lat, $lng))->toEqualWithDelta([-289.55, -62.9], 0.0001)
        ->and($projection->metersFromOrigin(31.720543, -106.421424))->toEqualWithDelta(110.54, 0.0001);
});
```

```php
// tests/Unit/Facilities/MapGeometryTest.php
beforeEach(function () {
    $this->geometry = new MapGeometry;
    $this->square = [[0, 0], [10, 0], [10, 10], [0, 10]];
});

it('sabe si un punto cae dentro y a qué distancia queda del contorno', function () {
    expect($this->geometry->contains($this->square, [5, 5]))->toBeTrue()
        ->and($this->geometry->contains($this->square, [10.3, 5]))->toBeFalse()
        ->and($this->geometry->distanceOutside($this->square, [5, 5]))->toBe(0.0)
        ->and($this->geometry->distanceOutside($this->square, [10.3, 5]))->toEqualWithDelta(0.3, 0.0001)
        ->and($this->geometry->distanceToOutline($this->square, [5, 5]))->toEqualWithDelta(5.0, 0.0001);
});

it('calcula área, centroide y envolvente', function () {
    expect($this->geometry->area($this->square))->toEqualWithDelta(100.0, 0.0001)
        ->and($this->geometry->area([[0, 0], [5, 5], [10, 10]]))->toEqualWithDelta(0.0, 0.0001)
        ->and($this->geometry->centroid($this->square))->toEqualWithDelta([5.0, 5.0], 0.0001)
        ->and($this->geometry->convexHull([[0, 0], [10, 0], [10, 10], [0, 10], [5, 5]]))->toBe([[0, 0], [10, 0], [10, 10], [0, 10]]);
});

it('desplaza un contorno hacia afuera con distancia negativa y hacia adentro con positiva, como offsetPoly', function () {
    expect($this->geometry->offset($this->square, -1))->toEqualWithDelta([[-1, -1], [11, -1], [11, 11], [-1, 11]], 0.0001)
        ->and($this->geometry->offset($this->square, 1))->toEqualWithDelta([[1, 1], [9, 1], [9, 9], [1, 9]], 0.0001);
});

it('gira un punto alrededor de un centro', function () {
    expect($this->geometry->rotate([10, 0], [0, 0], 180))->toEqualWithDelta([-10.0, 0.0], 0.0001);
});
```

- [ ] **Step 2: Correr y ver que fallan**

Run: `dx php artisan test --compact tests/Unit/Facilities/MapProjectionTest.php tests/Unit/Facilities/MapGeometryTest.php`
Expected: FAIL, las clases no existen.

- [ ] **Step 3: Implementar `MapProjection` y `MapGeometry`** con las firmas de arriba.

- [ ] **Step 4: Correr y ver que pasan**

Run: el mismo comando. Expected: PASS (6 pruebas).

- [ ] **Step 5: Commit**

```bash
git add app/Modules/Facilities/Support tests/Unit/Facilities
git commit -m "feat(facilities): add campus map projection and geometry helpers"
```

### Task 2: Tipos de elemento y datos de los edificios

**Modelo:** haiku

**Files:**
- Create: `app/Modules/Facilities/Enums/MapShape.php`, `app/Modules/Facilities/Enums/MapElementKind.php`
- Create: `app/Modules/Facilities/Support/MapElementData.php`
- Create: `app/Modules/Facilities/Database/Seeders/data/campus-map-c1-info.php`
- Test: `tests/Unit/Facilities/MapElementKindTest.php`, `tests/Unit/Facilities/CampusMapInfoTest.php`

**Interfaces:**
- Produces:

```php
enum MapShape: string
{
    case Polygon = 'polygon';   // 3 a 60 puntos
    case Line = 'line';         // 2 a 60
    case Point = 'point';       // 1
    case Segment = 'segment';   // 2

    public function minPoints(): int;
    public function maxPoints(): int;
}

enum MapElementKind: string
{
    public function label(): string;
    public function legacyCode(): ?int;
    public static function fromLegacyCode(int $code): self;   // lanza ValueError si no existe
    public function shape(): MapShape;
    public function isInterior(): bool;      // exige edificio y piso
    public function hasCatalogRoom(): bool;  // Classroom y Laboratory
}

final readonly class MapElementData
{
    /**
     * @param  list<array{0: float, 1: float}>  $points  pares [lat, lng]
     * @param  array<string, mixed>  $attributes
     */
    public function __construct(
        public MapElementKind $kind,
        public string $key,
        public ?string $name = null,
        public ?string $buildingKey = null,
        public ?int $floor = null,
        public ?string $parentKey = null,
        public array $points = [],
        public array $attributes = [],
        public ?string $id = null,
    ) {}
}
```

Casos de `MapElementKind`:

| Caso | Valor | Código actual | Forma | Etiqueta | Interior |
|---|---|---|---|---|---|
| Terrain | `terrain` | — | Polygon | Terreno del campus | no |
| Building | `building` | 0 | Polygon | Edificio | no |
| Classroom | `classroom` | 3 | Polygon | Salón | sí |
| Laboratory | `laboratory` | 12 | Polygon | Laboratorio | sí |
| Office | `office` | 6 | Polygon | Oficina | sí |
| Restroom | `restroom` | 5 | Polygon | Baños | sí |
| RestroomMen | `restroom_men` | 8 | Polygon | Baños hombres | sí |
| RestroomWomen | `restroom_women` | 9 | Polygon | Baños mujeres | sí |
| Stairs | `stairs` | 2 | Polygon | Escalera | sí |
| Elevator | `elevator` | 10 | Polygon | Elevador | sí |
| Hallway | `hallway` | 4 | Polygon | Pasillo | sí |
| Storage | `storage` | 14 | Polygon | Bodega | sí |
| Shop | `shop` | 11 | Polygon | Punto de venta | sí |
| Lounge | `lounge` | 13 | Polygon | Área de descanso | sí |
| Parking | `parking` | 7 | Polygon | Estacionamiento | no |
| Court | `court` | 15 | Polygon | Cancha | no |
| Green | `green` | — | Polygon | Área verde | no |
| Entrance | `entrance` | — | Point | Entrada | no |
| Walkway | `walkway` | — | Line | Andador | no |
| StallRow | `stall_row` | — | Segment | Fila de cajones | no |

Nombres de `attributes` (en inglés, los usa todo el plan):

| Tipo | Llaves |
|---|---|
| Building | `category`, `floors`, `height`, `description`, `phone`, `synonyms`, `departments` (lista de claves), `photo`, `code` (clave de respaldo si no hay catálogo) |
| Espacios | `description`, `synonyms`, `photo` |
| Walkway | `width` |
| Entrance | `estimated` (bool) |
| Court | `sport`: `soccer`, `american_football`, `baseball`, `basketball` |
| StallRow | `count`, `stall` (`normal`, `accessible`, `motorcycle`), `side` (`left`, `right`, `both`), `depth` |

`photo` es una ruta desde la raíz del sitio, lista para usarse como `src` (por ejemplo `/ubicatec/img/rivera_lara.webp`).

Forma de `campus-map-c1-info.php`, copiando los valores de `resources/js/ubicatec/data.js`:

```php
return [
    // Llave: nombre del polígono en piso0.json. De BINFO.
    'buildings' => [
        'Edificio Rivera Lara' => [
            'code' => 'RL', 'name' => null, 'category' => 'Salones',
            'departments' => ['110600', '110300', '112300', '110700', '111300', '111200', '110500'],
            'photo' => 'rivera_lara.webp', 'description' => '…', 'phone' => null, 'synonyms' => null, 'height' => null,
        ],
        // … los 25
    ],
    // Llave: nombre del espacio. De SPACE_INFO.
    'spaces' => ['Consultorio Médico' => ['photo' => 'consultorio-medico.webp', 'description' => '…', 'synonyms' => 'doctor enfermeria'], /* … */],
    // Llave: «polígono|espacio» de la oficina del departamento. De DEPT_IMG (110700).
    'office_photos' => ['Edificio Rivera Lara|Departamento Economico Administrativo' => 'eco-admin.webp'],
    // De ROT_FIX.
    'rotations' => ['Edificio Guillot' => 180],
];
```

- `name` es el `display` de `BINFO` cuando existe; si no, `null`.
- `departments` son las `areas` de `BINFO` pasadas por `OLD_AREA`, sin repetir y en el mismo orden. Un área sin equivalente (`IDI`) se omite.
- `height` es `h`; `synonyms` es `syn`. El campo `dept` de `BINFO` no se copia: el visor no lo lee.

- [ ] **Step 1: Escribir las pruebas que fallan**

```php
// tests/Unit/Facilities/MapElementKindTest.php
it('conserva los códigos numéricos que ya usa el visor', function () {
    expect(MapElementKind::Building->legacyCode())->toBe(0)
        ->and(MapElementKind::fromLegacyCode(12))->toBe(MapElementKind::Laboratory)
        ->and(MapElementKind::fromLegacyCode(9))->toBe(MapElementKind::RestroomWomen)
        ->and(MapElementKind::Walkway->legacyCode())->toBeNull()
        ->and(fn () => MapElementKind::fromLegacyCode(1))->toThrow(ValueError::class);
});

it('dice la forma, si es interior y si lleva salón del catálogo', function () {
    expect(MapElementKind::Walkway->shape())->toBe(MapShape::Line)
        ->and(MapElementKind::Entrance->shape())->toBe(MapShape::Point)
        ->and(MapElementKind::StallRow->shape())->toBe(MapShape::Segment)
        ->and(MapShape::Polygon->minPoints())->toBe(3)->and(MapShape::Polygon->maxPoints())->toBe(60)
        ->and(MapShape::Line->minPoints())->toBe(2)
        ->and(MapElementKind::Stairs->isInterior())->toBeTrue()
        ->and(MapElementKind::Parking->isInterior())->toBeFalse()
        ->and(MapElementKind::Laboratory->hasCatalogRoom())->toBeTrue()
        ->and(MapElementKind::Office->hasCatalogRoom())->toBeFalse()
        ->and(MapElementKind::Terrain->label())->toBe('Terreno del campus');
});
```

```php
// tests/Unit/Facilities/CampusMapInfoTest.php
beforeEach(fn () => $this->info = require base_path('app/Modules/Facilities/Database/Seeders/data/campus-map-c1-info.php'));

it('trae los 25 edificios con lo que hoy está en BINFO', function () {
    expect($this->info['buildings'])->toHaveCount(25)
        ->and($this->info['buildings']['Edificio Rivera Lara']['departments'])->toBe(['110600', '110300', '112300', '110700', '111300', '111200', '110500'])
        ->and($this->info['buildings']['Edificio Eléctrica']['departments'])->toBe(['110500'])
        ->and($this->info['buildings']['Edificio V - Centro de idiomas']['departments'])->toBe([])
        ->and($this->info['buildings']['Gimnasio']['height'])->toBe(15)
        ->and($this->info['buildings']['Centro de Información'])->toMatchArray(['code' => 'CI', 'name' => 'Centro de Información (Biblioteca)', 'category' => 'Servicios', 'phone' => '(656) 688-2500 Ext. 2181', 'synonyms' => 'biblioteca ci', 'photo' => 'Biblioteca.webp'])
        ->and($this->info['buildings']['Edificio Q - Editorial']['photo'])->toBeNull();
});

it('trae los espacios con ficha, la foto de la oficina del departamento y el giro de Guillot', function () {
    expect(array_keys($this->info['spaces']))->toBe(['Consultorio Médico', 'Liebre Shop', 'Sala de alumnos'])
        ->and($this->info['office_photos'])->toBe(['Edificio Rivera Lara|Departamento Economico Administrativo' => 'eco-admin.webp'])
        ->and($this->info['rotations'])->toBe(['Edificio Guillot' => 180]);
});
```

- [ ] **Step 2: Correr y ver que fallan.** Run: `dx php artisan test --compact tests/Unit/Facilities/MapElementKindTest.php tests/Unit/Facilities/CampusMapInfoTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar** los dos enums, `MapElementData` y el archivo de datos.
- [ ] **Step 4: Correr y ver que pasan.** Expected: PASS (4 pruebas).
- [ ] **Step 5: Commit** — `feat(facilities): add map element kinds and the campus map info dataset`

### Task 3: Lector de los archivos actuales

**Modelo:** fable

**Files:**
- Create: `app/Modules/Facilities/Support/LegacyCampusMap.php`
- Test: `tests/Feature/Facilities/LegacyCampusMapTest.php`
- Modify: `tests/Pest.php` (auxiliar `mapMeters()`)

**Interfaces:**
- Consumes: `MapProjection`, `MapGeometry` (Task 1); `MapElementKind`, `MapElementData`, `campus-map-c1-info.php` (Task 2).
- Produces:

```php
final class LegacyCampusMap
{
    public function __construct(private readonly MapProjection $projection, private readonly MapGeometry $geometry) {}

    /** Si están los cuatro archivos de public/ubicatec/geo y el de datos. */
    public function exists(): bool;

    /** Cambia cuando cambia alguno de esos archivos (tamaño y fecha): sirve de llave de caché. */
    public function signature(): string;

    /** @return list<MapElementData> en este orden: terreno, edificios, áreas, espacios (piso 1 y luego 2), áreas verdes, andadores, entradas */
    public function elements(): array;
}

// tests/Pest.php: los puntos [lat, lng] de un elemento, proyectados a metros con 2 decimales.
function mapMeters(MapElementData $element): array;
```

Reglas del lector (son las de `load()` en `data.js`, hechas una vez en el servidor):

- **Edificios** (`kind` 0 de `piso0.json`): `key` es el nombre del polígono; `name` y `attributes` salen del archivo de datos; `floors` es 2 si algún espacio de `piso2.json` es suyo, si no 1. Un polígono sin entrada en el archivo de datos lleva `code` = sus dos primeras letras en mayúsculas, `category` «Servicios» y lo demás vacío.
- **Áreas** (`kind` 7 y 15 de `piso0.json`): `key` y `name` son el nombre. El deporte de una cancha sale de su nombre sin acentos y en minúsculas: contiene `basquet` → `basketball`; `americano` → `american_football`; `baseball` → `baseball`; si no, `soccer`.
- **Espacios** (`piso1.json`, `piso2.json`): el edificio se busca por nombre sin acentos ni mayúsculas; un espacio sin edificio se descarta. `name` es el nombre crudo. `key` es el nombre crudo, y desde la segunda vez que se repite en el mismo edificio (contando piso 1 y luego piso 2, en el orden del archivo) lleva `#2`, `#3`… El tipo sale de `fromLegacyCode`. Una cancha o estacionamiento interior no lleva `sport`.
- **Fotos:** `photo` = `/ubicatec/img/<archivo>`. La de `office_photos` va en el espacio con esa llave.
- **Giro:** cada edificio de `rotations` se gira sobre su centroide (calculado antes de girar), con sus espacios y sus entradas.
- **`accesos.json`** ya está en metros: se convierte a latitud y longitud con `toLatLng`. Andadores: `key` `walk-<n>`, `attributes.width` = `w`. Entradas: `key` `door-<n>`, `buildingKey` = `b`, `name` = `name`, `attributes.estimated` = `! declared`. Áreas verdes: `key` `green-<n>`. `n` empieza en 1. `plazas` y `theta` se ignoran.
- **Terreno:** `key` `terrain`. Es `offset(convexHull(P), -18)`, donde `P` son todos los puntos de edificios (ya girados) y de áreas exteriores, en metros.

- [ ] **Step 1: Escribir la prueba que falla**

```php
// tests/Feature/Facilities/LegacyCampusMapTest.php
beforeEach(function () {
    $this->elements = collect(app(LegacyCampusMap::class)->elements());
    $this->byKind = fn (MapElementKind $kind) => $this->elements->where('kind', $kind)->values();
    $this->named = fn (string $key, ?string $building = null) => $this->elements->first(fn (MapElementData $e): bool => $e->key === $key && $e->buildingKey === $building);
});

it('entrega todo lo que hoy dibuja el mapa', function () {
    expect(($this->byKind)(MapElementKind::Terrain))->toHaveCount(1)
        ->and(($this->byKind)(MapElementKind::Building))->toHaveCount(25)
        ->and($this->elements->filter(fn (MapElementData $e): bool => $e->floor !== null))->toHaveCount(497)
        ->and($this->elements->filter(fn (MapElementData $e): bool => in_array($e->kind, [MapElementKind::Parking, MapElementKind::Court], true) && $e->buildingKey === null))->toHaveCount(8)
        ->and(($this->byKind)(MapElementKind::Green))->toHaveCount(5)
        ->and(($this->byKind)(MapElementKind::Walkway))->toHaveCount(384)
        ->and(($this->byKind)(MapElementKind::Entrance))->toHaveCount(44)
        ->and($this->elements->first()->kind)->toBe(MapElementKind::Terrain);
});

it('numera las llaves repetidas dentro de un edificio y conserva el nombre crudo', function () {
    expect($this->elements->filter(fn (MapElementData $e): bool => str_contains($e->key, '#')))->toHaveCount(60)
        ->and(($this->named)('Escaleras#3', 'Gimnasio')->name)->toBe('Escaleras')
        ->and(($this->named)('105', 'Edificio Rivera Lara')->kind)->toBe(MapElementKind::Classroom);
});

it('deja las coordenadas donde hoy las calcula el visor', function () {
    expect(mapMeters(($this->named)('Edificio Rivera Lara'))[0])->toBe([-160.63, -219.75])
        ->and(($this->named)('Edificio Rivera Lara')->points)->toHaveCount(8)
        ->and(mapMeters(($this->named)('105', 'Edificio Rivera Lara'))[0])->toBe([-184.51, -166.94])
        ->and(mapMeters(($this->byKind)(MapElementKind::Walkway)[0]))->toBe([[-276.45, -250.5], [-276.21, -245.82]])
        ->and(($this->byKind)(MapElementKind::Walkway)[0]->attributes['width'])->toBe(4.5);
});

it('gira Guillot con sus entradas, como el ROT_FIX del visor', function () {
    $door = ($this->byKind)(MapElementKind::Entrance)->first(fn (MapElementData $e): bool => $e->buildingKey === 'Edificio Guillot');

    expect(mapMeters(($this->named)('Edificio Guillot'))[0])->toBe([-82.8, -3.04])
        ->and(mapMeters($door))->toBe([[-96.1, -45.67]])
        ->and($door->attributes['estimated'])->toBeFalse();
});

it('arma el terreno como la envolvente más 18 m', function () {
    $terrain = mapMeters($this->elements->first());

    expect($terrain)->toHaveCount(12)
        ->and($terrain[0])->toBe([-289.55, -62.9])
        ->and($terrain[11])->toBe([-62.22, 252.51]);
});

it('resuelve una sola vez el deporte, los pisos, las fotos y las entradas estimadas', function () {
    $sports = ($this->byKind)(MapElementKind::Court)->whereNull('buildingKey')->mapWithKeys(fn (MapElementData $e): array => [$e->key => $e->attributes['sport']]);

    expect($sports->all())->toBe([
        'Cancha de Futbol' => 'soccer', 'Cancha de Futbol Americano/Futbol Rapido' => 'american_football', 'Cancha de Baseball' => 'baseball',
        'Canchas de basquetball' => 'basketball', 'Canchas de Basquetball' => 'basketball',
    ])
        ->and(($this->byKind)(MapElementKind::Building)->filter(fn (MapElementData $e): bool => $e->attributes['floors'] === 2))->toHaveCount(12)
        ->and(($this->byKind)(MapElementKind::Entrance)->filter(fn (MapElementData $e): bool => $e->attributes['estimated']))->toHaveCount(39)
        ->and(($this->named)('Edificio Rivera Lara')->attributes['photo'])->toBe('/ubicatec/img/rivera_lara.webp')
        ->and(($this->named)('Departamento Economico Administrativo', 'Edificio Rivera Lara')->attributes['photo'])->toBe('/ubicatec/img/eco-admin.webp')
        ->and(($this->named)('Cancha Principal', 'Gimnasio')->attributes)->not->toHaveKey('sport');
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Feature/Facilities/LegacyCampusMapTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar `LegacyCampusMap`** y `mapMeters()` en `tests/Pest.php`.
- [ ] **Step 4: Correr y ver que pasa.** Expected: PASS (6 pruebas). Si un valor de coordenadas difiere en un centímetro, revisa el orden de las operaciones contra `data.js`; no cambies el valor esperado.
- [ ] **Step 5: Commit** — `feat(facilities): read the legacy campus map files as map elements`

### Task 4: Armado de la publicación

**Modelo:** fable

**Files:**
- Create: `app/Modules/Facilities/Support/CampusMapPayload.php`
- Test: `tests/Feature/Facilities/CampusMapPayloadTest.php`

**Interfaces:**
- Consumes: `MapElementData`, `MapProjection`, `MapGeometry`, `LegacyCampusMap`.
- Produces:

```php
final class CampusMapPayload
{
    public const int VERSION = 1;

    public function __construct(private readonly MapProjection $projection, private readonly MapGeometry $geometry) {}

    /**
     * @param  iterable<MapElementData>  $elements  en el orden en que deben salir
     * @param  bool  $withIds  agrega `id` a cada elemento (solo el borrador del editor)
     * @return array<string, mixed>
     */
    public function build(iterable $elements, bool $withIds = false): array;

    public function encode(array $payload): string;   // JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    public function hash(string $json): string;       // 16 primeros caracteres del sha256
}
```

Forma del JSON. Todos los puntos son `[x, z]` en metros con 2 decimales. Las llaves opcionales se omiten cuando su valor es nulo o una lista vacía.

| Llave | Contenido |
|---|---|
| `v` | `1` |
| `t` | Terreno: lista de puntos |
| `c` | Centro: promedio de los vértices de `convexHull` de los puntos de edificios y áreas exteriores. Lo usan la cámara y la luz |
| `s` | Punto de partida: centroide de la primera área exterior de tipo estacionamiento cuyo nombre contiene «principal» (sin distinguir mayúsculas); si no hay, `[0, 0]` |
| `b` | Edificios: `{k, n, c, cat, fl, p}` y, opcionales, `h`, `desc`, `img`, `tel`, `syn`, `deps`. `n` es `name` o, si es nulo, `key`; `c` es `attributes.code` |
| `sp` | Espacios (todo elemento con edificio y piso): `{b, f, t, k, n, p}` y, opcionales, `desc`, `img`, `syn`. `t` es el código numérico; `n`, el nombre crudo |
| `g` | Áreas exteriores (estacionamiento o cancha sin edificio): `{t, n, p}` y `sport` si es cancha |
| `gr` | Áreas verdes: lista de listas de puntos |
| `w` | Andadores: `{w, p}` |
| `d` | Entradas: `{b, c, n}` y `est: true` si es estimada. `c` es su punto |
| `st` | Filas de cajones: `{a, b, n, t, side, depth}`. Vacía en este plan |

Con `$withIds`, cada objeto de `b`, `sp`, `g`, `w`, `d` y `st` lleva además `id`; `gr` pasa a ser `{id, p}` y se agrega `tid` con el id del terreno.

- [ ] **Step 1: Escribir la prueba que falla**

```php
// tests/Feature/Facilities/CampusMapPayloadTest.php
beforeEach(function () {
    $this->builder = app(CampusMapPayload::class);
    $this->payload = $this->builder->build(app(LegacyCampusMap::class)->elements());
});

it('MP-05: la publicación armada desde los archivos actuales trae el mapa de hoy', function () {
    $rivera = collect($this->payload['b'])->firstWhere('k', 'Edificio Rivera Lara');
    $guillot = collect($this->payload['b'])->firstWhere('k', 'Edificio Guillot');

    expect($this->payload['v'])->toBe(1)
        ->and($this->payload['b'])->toHaveCount(25)
        ->and($this->payload['sp'])->toHaveCount(497)
        ->and($this->payload['g'])->toHaveCount(8)
        ->and($this->payload['gr'])->toHaveCount(5)
        ->and($this->payload['w'])->toHaveCount(384)
        ->and($this->payload['d'])->toHaveCount(44)
        ->and($this->payload['st'])->toBe([])
        ->and($this->payload['t'])->toHaveCount(12)
        ->and($this->payload['t'][0])->toBe([-289.55, -62.9])
        ->and($this->payload['c'])->toBe([22.47, 11.56])
        ->and($this->payload['s'])->toBe([-118.18, -2.96])
        ->and($rivera['p'][0])->toBe([-160.63, -219.75])
        ->and($rivera)->toMatchArray(['n' => 'Edificio Rivera Lara', 'c' => 'RL', 'cat' => 'Salones', 'img' => '/ubicatec/img/rivera_lara.webp'])
        ->and($guillot['p'][0])->toBe([-82.8, -3.04])
        ->and($guillot)->not->toHaveKey('deps');
});

it('conserva lo que el visor necesita de cada espacio, área y entrada', function () {
    $room = collect($this->payload['sp'])->first(fn (array $s): bool => $s['b'] === 'Edificio Rivera Lara' && $s['n'] === '105');
    $stairs = collect($this->payload['sp'])->first(fn (array $s): bool => $s['k'] === 'Escaleras#3');

    expect($room)->toMatchArray(['f' => 1, 't' => 3, 'k' => '105'])
        ->and($room['p'][0])->toBe([-184.51, -166.94])
        ->and($stairs['n'])->toBe('Escaleras')
        ->and(collect($this->payload['g'])->firstWhere('n', 'Cancha de Baseball'))->toMatchArray(['t' => 15, 'sport' => 'baseball'])
        ->and(collect($this->payload['g'])->firstWhere('n', 'Estacionamiento principal'))->not->toHaveKey('sport')
        ->and(collect($this->payload['d'])->where('est', true))->toHaveCount(39)
        ->and($this->payload['w'][0])->toBe(['w' => 4.5, 'p' => [[-276.45, -250.5], [-276.21, -245.82]]]);
});

it('no pesa más que los cuatro archivos de hoy y su hash solo depende del contenido', function () {
    $json = $this->builder->encode($this->payload);

    expect(strlen(gzencode($json, 9)))->toBeLessThan(28500)
        ->and($this->builder->hash($json))->toMatch('/^[a-f0-9]{16}$/')
        ->and($this->builder->hash($this->builder->encode($this->builder->build(app(LegacyCampusMap::class)->elements()))))->toBe($this->builder->hash($json));
});

it('con ids marca cada elemento para el editor', function () {
    $elements = [new MapElementData(MapElementKind::Terrain, 'terrain', points: [[31.72, -106.42], [31.72, -106.43], [31.71, -106.43]], id: 'T1'),
        new MapElementData(MapElementKind::Green, 'green-1', points: [[31.72, -106.42], [31.72, -106.43], [31.71, -106.43]], id: 'G1')];
    $payload = $this->builder->build($elements, withIds: true);

    expect($payload['tid'])->toBe('T1')->and($payload['gr'][0]['id'])->toBe('G1')->and($payload['gr'][0]['p'])->toHaveCount(3);
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Feature/Facilities/CampusMapPayloadTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar `CampusMapPayload`.**
- [ ] **Step 4: Correr y ver que pasa.** Expected: PASS (4 pruebas).
- [ ] **Step 5: Commit** — `feat(facilities): build the compact campus map payload`

### Task 5: Ruta de la publicación y página

**Modelo:** fable

**Files:**
- Create: `app/Modules/Facilities/Queries/CampusMapPublicationQuery.php`
- Create: `app/Modules/Facilities/Http/Controllers/CampusMapPublication.php`
- Modify: `app/Modules/Facilities/Routes/web.php`
- Modify: `app/Modules/Scheduling/Queries/CampusMapQuery.php` (`mapCampusId()` pasa a `public`)
- Modify: `app/Modules/Scheduling/Livewire/pages/map/map.php`, `map.blade.php`
- Modify: `app/Modules/Scheduling/Livewire/components/map-picker/map-picker.php`, `map-picker.blade.php`
- Modify: `app/Modules/Scheduling/Views/map/stage.blade.php`
- Modify: `docs/decisiones/0030-three-js-para-el-mapa-del-campus.md`
- Test: `tests/Feature/Facilities/CampusMapPublicationRouteTest.php`; `tests/Feature/Scheduling/CampusMapPageTest.php`

**Interfaces:**
- Consumes: `LegacyCampusMap`, `CampusMapPayload`.
- Produces:

```php
final class CampusMapPublicationQuery
{
    /** La publicación vigente: en este plan, hasta la Task 10, la que sale de los archivos actuales. Null si no hay de dónde. */
    /** @return array{hash: string, json: string}|null */
    public function current(?string $campusId = null): ?array;

    /** El JSON de una publicación por su hash, o null. */
    public function find(string $hash): ?string;

    /** Ruta relativa `/mapa/<hash>.json` de la vigente, o null. */
    public function url(?string $campusId = null): ?string;
}
```

- Ruta: `GET /mapa/{hash}.json`, nombre `facilities.map.publication`, middleware `auth`, `{hash}` con `[a-f0-9]{16}`. Responde el JSON con `Content-Type: application/json` y `Cache-Control: private, max-age=31536000, immutable`; un hash desconocido, 404.
- La publicación de los archivos actuales se guarda en caché para siempre con la llave `facilities:campus-map:legacy:<signature()>`.
- Las dos vistas que incluyen `scheduling::map.stage` le pasan `mapUrl`; el marco lo pone en `data-map`. Si `mapUrl` es nulo, la página muestra el marcador estático que ya existe para `CAMPUS_MAP_3D=false`.
- ADR-0030: un párrafo en «Decisión» que diga que la geometría se sirve como recurso versionado por hash (`/mapa/<hash>.json`), equivalente a los `geo/*.json`, y que no es una API de la interfaz.

- [ ] **Step 1: Escribir las pruebas que fallan**

```php
// tests/Feature/Facilities/CampusMapPublicationRouteTest.php
beforeEach(function () {
    $this->user = User::factory()->admin()->create();
    $this->current = app(CampusMapPublicationQuery::class)->current();
});

it('sin sesión no entrega la publicación', function () {
    $this->get("/mapa/{$this->current['hash']}.json")->assertRedirect(route('login'));
});

it('MP-05: entrega la publicación vigente con caché para siempre', function () {
    $response = $this->actingAs($this->user)->get(app(CampusMapPublicationQuery::class)->url());

    $response->assertOk()->assertHeader('Content-Type', 'application/json')->assertJsonPath('v', 1)->assertJsonCount(25, 'b');
    expect($response->headers->get('Cache-Control'))->toContain('private')->toContain('max-age=31536000')->toContain('immutable');
});

it('responde 404 a un hash que no existe', function () {
    $this->actingAs($this->user)->get('/mapa/0000000000000000.json')->assertNotFound();
});

it('sin archivos actuales ni publicación no hay dirección del mapa', function () {
    $legacy = Mockery::mock(LegacyCampusMap::class);
    $legacy->shouldReceive('exists')->andReturnFalse();
    $this->app->instance(LegacyCampusMap::class, $legacy);

    expect(app(CampusMapPublicationQuery::class)->current())->toBeNull()
        ->and(app(CampusMapPublicationQuery::class)->url())->toBeNull();
});
```

```php
// tests/Feature/Scheduling/CampusMapPageTest.php (agregar)
it('el Inicio le da al visor la dirección de la publicación del mapa', function () {
    config(['nexus.campus_map_3d' => true]);
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();
    $url = app(CampusMapPublicationQuery::class)->url();

    actingAsRole($user, Role::Docente)->get('/')->assertOk()->assertSee('data-map="'.$url.'"', false);
});

it('sin publicación del mapa el Inicio muestra el marcador estático', function () {
    config(['nexus.campus_map_3d' => true]);
    $legacy = Mockery::mock(LegacyCampusMap::class);
    $legacy->shouldReceive('exists')->andReturnFalse();
    $this->app->instance(LegacyCampusMap::class, $legacy);
    $user = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();

    actingAsRole($user, Role::Docente)->get('/')->assertOk()
        ->assertSee('data-testid="campus-map-static"', false)->assertDontSee('id="ubicatec-root"', false);
});
```

- [ ] **Step 2: Correr y ver que fallan.** Run: `dx php artisan test --compact tests/Feature/Facilities/CampusMapPublicationRouteTest.php tests/Feature/Scheduling/CampusMapPageTest.php`. Expected: FAIL en las pruebas nuevas.
- [ ] **Step 3: Implementar** la Query, el controlador, la ruta, el paso de `mapUrl` a las dos vistas y el párrafo del ADR.
- [ ] **Step 4: Correr y ver que pasan**, más `tests/Feature/Scheduling/MapPickerTest.php` y `tests/Arch`. Expected: PASS.
- [ ] **Step 5: Commit** — `feat(facilities): serve the campus map publication by its hash`

### Task 6: El visor lee un solo JSON

**Modelo:** fable

**Files:**
- Modify: `resources/js/ubicatec/data.js`, `resources/js/ubicatec/app.js`
- Test: `tests/Browser/Scheduling/CampusMapTest.php`

**Interfaces:**
- Consumes: `data-map` del marco (Task 5) y la forma del JSON (Task 4).
- Produces: `load(srv, url)` en `data.js` entrega la misma estructura `D` de hoy, más `D.TERRAIN` (lista de puntos), `D.CENTER` (`[x, z]`) y `D.STALLS` (lista, vacía por ahora). `D.PLAZAS` desaparece. `window.UbicaTec.data` sigue siendo `D`.

Cambios, todos dentro de lo que ya hay:

- `data.js`
  - `load(srv = readServer(), url)` hace un solo `fetch(url)`. Ya no proyecta ni gira: los puntos llegan en metros.
  - Se eliminan `BINFO`, `SPACE_INFO`, `DEPT_IMG`, `OLD_AREA`, `proj`, `flat`, `ROT_FIX`, `IMG` y `setBase`.
  - Edificio: `id` = `k`; `name` = `srv.buildings[k]?.name || n`; `code` = `srv.buildings[k]?.code || c`; `cat`, `floors` = `fl`, `h`, `desc`, `img`, `phone` = `tel`, `syn`; `areas` = `deps` filtrado a los departamentos que existen en `AREAS`.
  - Espacio: `id` = `` `${b}|${k}` ``; `raw` = `n`; `name` = el del catálogo o, si no hay, `n` (con «Salón » delante cuando el tipo es 3 y `n` son solo dígitos); `kind` = `t`; `floor` = `f`; lo del catálogo (`srv.rooms[`${b}|${n}`]`) igual que hoy.
  - Área: `{id: 'g' + i, name: n, kind: t, poly: p, c, sport}`.
  - Entrada: `{b, c, name: n, declared: !est}`.
  - Departamento: `img` = la foto de su espacio de oficina o, si no tiene, la del edificio.
- `app.js`
  - El terreno: `hullOut = D.TERRAIN` y `Hc = D.CENTER`; la banqueta es `offsetPoly(hullOut, -3)`. Se van `allPts` y `H0`.
  - `sportField` elige por `g.sport` (`basketball`, `american_football`, `baseball`; cualquier otro, fútbol), no por el nombre.
  - Se quita el dibujo y el costo de ruta de `D.PLAZAS`.
  - `boot()` llama `DD.load(DD.readServer(), rootEl.dataset.map)` y ya no llama `setBase`.

Una diferencia a la vista, aceptada: la ficha de la oficina del departamento Económico-Administrativo ahora muestra la foto del departamento.

- [ ] **Step 1: Escribir la prueba que falla** (agregar a `tests/Browser/Scheduling/CampusMapTest.php`; confirma el nombre de la aserción de script con `search-docs` de Boost, «browser testing assertScript»)

```php
it('el visor arma el mapa completo desde la publicación', function () {
    config(['nexus.campus_map_3d' => true]);
    $campus = Campus::factory()->create(['code' => 'C2']);
    User::factory()->withRole(Role::Docente, ['campus_id' => $campus->id])->create(['username' => '19110002']);

    visit('/login')->fill('username', '19110002')->fill('password', 'password')->press('Entrar')
        ->assertPathIs('/')
        ->wait(3)
        ->assertScript('window.UbicaTec.data.BUILDINGS.length', 25)
        ->assertScript('window.UbicaTec.data.SPACES.length', 497)
        ->assertScript('window.UbicaTec.data.WALKS.length', 384)
        ->assertScript('window.UbicaTec.data.DOORS.filter(d => d.declared).length', 5)
        ->assertScript('window.UbicaTec.data.TERRAIN.length', 12)
        ->assertScript('window.UbicaTec.data.BUILDINGS.find(b => b.id === "Gimnasio").h', 15)
        ->assertNoJavaScriptErrors();
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Browser/Scheduling/CampusMapTest.php`. Expected: FAIL (`TERRAIN` no existe).
- [ ] **Step 3: Aplicar los cambios** de `data.js` y `app.js`.
- [ ] **Step 4: Compilar y correr.** Run: `docker compose exec vite npx vite build` y luego la prueba. Expected: PASS, sin errores de JavaScript.
- [ ] **Step 5: Revisión a la vista** (la hace una persona con GPU): abrir `/` antes y después del cambio y comparar el campus completo, el interior de Rivera Lara en sus dos plantas, Guillot, una ruta a un salón del piso 2, el modo ocupación y el selector de salón. Deben verse iguales.
- [ ] **Step 6: Commit** — `refactor(scheduling): load the campus map from a single published payload`

---

## Etapa 2 — Tablas, reglas, acciones y publicación (PR 1.105.2 y 1.105.3)

### Task 7: Tablas y modelos

**Modelo:** sonnet

**Files:**
- Create: `app/Modules/Facilities/Database/Migrations/2026_12_04_000001_create_map_elements_table.php`
- Create: `app/Modules/Facilities/Database/Migrations/2026_12_04_000002_create_map_publications_table.php`
- Create: `app/Modules/Facilities/Models/MapElement.php`, `MapPublication.php`
- Create: `app/Modules/Facilities/Database/Factories/MapElementFactory.php`, `MapPublicationFactory.php`
- Modify: `docs/dominio/modelo-de-datos.md` (sección «Facilities»)
- Modify: `tests/Pest.php` (auxiliar `mapLatLng()`)
- Test: `tests/Feature/Facilities/MapSchemaTest.php`

**Interfaces:**
- Produces:

`map_elements`: `id` uuid v7; `campus_id` FK; `kind` string; `key` string; `name` string nulo; `building_id` FK a `buildings` nulo; `floor` smallint nulo; `room_id` FK a `rooms` nulo; `parent_id` FK a `map_elements` nulo; `points` jsonb; `attributes` jsonb con default `'{}'`; `position` integer con default 0; `is_active` boolean con default true; `timestampsTz`; `softDeletesTz`.
Índices: `(campus_id, kind)`, `(building_id)`. Únicos parciales, todos con `deleted_at is null`: `(room_id)` donde `room_id is not null`; `(building_id)` donde `kind = 'building'`; `(campus_id)` donde `kind = 'terrain'`.

`map_publications`: `id` uuid v7; `campus_id` FK; `hash` string(16); `payload` longText; `published_by` FK a `users` nulo; `is_live` boolean con default false; `timestampsTz`. Índice `(hash)`. Único parcial `(campus_id)` donde `is_live`.

```php
class MapElement extends Model   // HasFactory, HasUuids, SoftDeletes
{
    // casts: kind => MapElementKind, points => array, attributes => array, floor => integer, position => integer, is_active => boolean
    public function campus(): BelongsTo;
    public function building(): BelongsTo;   // Building
    public function room(): BelongsTo;       // Room
    public function parent(): BelongsTo;     // MapElement
    public function children(): HasMany;     // MapElement por parent_id
}

class MapPublication extends Model   // HasFactory, HasUuids
{
    // casts: is_live => boolean
    public function campus(): BelongsTo;
    public function publisher(): BelongsTo;  // User, por published_by
}

// MapElementFactory: estados terrain(), building(?Building), space(MapElement $building, int $floor = 1), parking(), walkway(), entrance(MapElement $building), stallRow(MapElement $parking), hidden().
// El estado por omisión es un área verde de 20 × 20 m centrada en el origen del campus.

// tests/Pest.php: convierte puntos en metros a [lat, lng], para escribir las pruebas en metros.
function mapLatLng(array $meters): array;
```

Los estados de la factory arman geometría coherente en metros: terreno de 600 × 600 m centrado en el origen; edificio de 40 × 20 m con una esquina en `[0, 0]`; espacio de 6 × 8 m dentro del edificio; estacionamiento de 60 × 30 m con una esquina en `[100, 0]`; fila de cajones de `[105, 5]` a `[130, 5]` con 10 cajones.

- [ ] **Step 1: Escribir la prueba que falla**

```php
// tests/Feature/Facilities/MapSchemaTest.php
beforeEach(fn () => $this->campus = Campus::factory()->create(['code' => 'C1']));

it('guarda un elemento con sus puntos y atributos y lo liga al catálogo', function () {
    $building = MapElement::factory()->for($this->campus)->building()->create();
    $space = MapElement::factory()->for($this->campus)->space($building)->create(['kind' => MapElementKind::Classroom]);

    expect($space->fresh())->kind->toBe(MapElementKind::Classroom)->floor->toBe(1)->is_active->toBeTrue()
        ->and($space->points)->toHaveCount(4)
        ->and($space->building->is($building->building))->toBeTrue()
        ->and($building->fresh()->attributes)->toMatchArray(['floors' => 1]);
});

it('no admite dos terrenos en un campus, dos elementos para un edificio ni dos para un salón', function () {
    $building = MapElement::factory()->for($this->campus)->building()->create();
    $room = Room::factory()->for($this->campus)->for($building->building)->create();
    MapElement::factory()->for($this->campus)->terrain()->create();
    MapElement::factory()->for($this->campus)->space($building)->create(['room_id' => $room->id]);

    expect(fn () => MapElement::factory()->for($this->campus)->terrain()->create())->toThrow(UniqueConstraintViolationException::class)
        ->and(fn () => MapElement::factory()->for($this->campus)->building($building->building)->create())->toThrow(UniqueConstraintViolationException::class)
        ->and(fn () => MapElement::factory()->for($this->campus)->space($building)->create(['room_id' => $room->id]))->toThrow(UniqueConstraintViolationException::class);
});

it('MP-05: solo una publicación está viva por campus', function () {
    MapPublication::factory()->for($this->campus)->create(['is_live' => true]);

    expect(fn () => MapPublication::factory()->for($this->campus)->create(['is_live' => true]))->toThrow(UniqueConstraintViolationException::class)
        ->and(MapPublication::factory()->for($this->campus)->create(['is_live' => false])->exists)->toBeTrue();
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Feature/Facilities/MapSchemaTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar** migraciones, modelos, factories, `mapLatLng()` y la tabla de las dos tablas nuevas en `modelo-de-datos.md`.
- [ ] **Step 4: Correr y ver que pasa**, más `tests/Arch/MigrationSafetyTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** — `feat(facilities): add map elements and map publications tables`

### Task 8: Reglas de un elemento

**Modelo:** sonnet

**Files:**
- Create: `app/Modules/Facilities/Rules/MapElementRules.php`
- Test: `tests/Feature/Facilities/MapElementRulesTest.php`

**Interfaces:**
- Consumes: `MapElement`, `MapElementKind`, `MapShape`, `MapProjection`, `MapGeometry`.
- Produces:

```php
final class MapElementRules
{
    /**
     * Las faltas de un elemento contra sus reglas, por campo (`points`, `floor`, `attributes.<llave>`). Vacío si cumple.
     *
     * @param  array{points: list<array{0: float, 1: float}>, floor?: ?int, attributes?: array<string, mixed>}  $data
     * @param  ?MapElement  $terrain  el terreno del campus; null solo si $kind es Terrain o aún no existe
     * @param  ?MapElement  $container  el elemento de su edificio (espacios y entradas) o de su estacionamiento (filas)
     * @return array<string, string>
     */
    public function check(MapElementKind $kind, array $data, ?MapElement $terrain, ?MapElement $container = null): array;

    /** @throws ValidationException con lo que devuelva check() */
    public function ensure(MapElementKind $kind, array $data, ?MapElement $terrain, ?MapElement $container = null): void;

    /** La `key` libre para un elemento nuevo: `$base`, o `$base#2`, `#3`… si ya existe en ese tipo y edificio. */
    public function freeKey(string $campusId, MapElementKind $kind, ?string $buildingId, string $base): string;
}
```

Reglas y su mensaje exacto. `:n` es el número de la coordenada, desde 1.

| Regla | Campo | Mensaje |
|---|---|---|
| Número de puntos de un polígono (3 a 60) | `points` | Un contorno lleva de 3 a 60 esquinas. |
| Número de puntos de un andador (2 a 60) | `points` | Un andador lleva de 2 a 60 puntos. |
| Una entrada lleva 1 punto; una fila, 2 | `points` | Captura exactamente :count coordenada(s). |
| Polígono con área menor a 0.5 m² | `points` | Las esquinas no forman un contorno: están repetidas o en línea recta. |
| MP-11: cada punto dentro del terreno o a 100 m o menos | `points` | La coordenada :n queda a más de 100 m del terreno del campus. |
| Sin terreno capturado (y el tipo no es terreno) | `points` | Primero captura el terreno del campus. |
| Terreno: cada esquina a 1.5 km o menos del origen | `points` | La esquina :n queda a más de 1.5 km del origen del campus. |
| MP-08: espacio dentro del contorno de su edificio, tolerancia 0.5 m | `points` | La esquina :n queda fuera del contorno del edificio. |
| Piso 1 o 2 y no mayor que los pisos del edificio | `floor` | El piso es 1 o 2 y no puede pasar de los pisos del edificio. |
| Entrada a 10 m o menos del contorno de su edificio | `points` | La entrada queda a más de 10 m del contorno de su edificio. |
| MP-10: fila dentro de su estacionamiento, tolerancia 0.5 m | `points` | La fila de cajones se sale de su estacionamiento. |
| Fila: de 1 a 200 cajones | `attributes.count` | Una fila lleva de 1 a 200 cajones. |
| Fila: ancho por cajón (largo ÷ cajones) de 0.8 a 4 m | `attributes.count` | Cada cajón quedaría de :w m de ancho; debe medir entre 0.8 y 4 m. |
| Andador: ancho de 0.5 a 20 m | `attributes.width` | El ancho del andador va de 0.5 a 20 m. |
| Edificio: 1 o 2 pisos | `attributes.floors` | Un edificio tiene 1 o 2 pisos. |
| Edificio: altura vacía o de 2 a 60 m | `attributes.height` | La altura va de 2 a 60 m. |

`check` devuelve la primera falta de cada campo. Los puntos llegan como `[lat, lng]`; la geometría se revisa en metros.

- [ ] **Step 1: Escribir la prueba que falla**

```php
// tests/Feature/Facilities/MapElementRulesTest.php
beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->terrain = MapElement::factory()->for($this->campus)->terrain()->create();          // 600 × 600 m
    $this->building = MapElement::factory()->for($this->campus)->building()->create();        // [0,0] a [40,20], 1 piso
    $this->parking = MapElement::factory()->for($this->campus)->parking()->create();          // [100,0] a [160,30]
    $this->rules = app(MapElementRules::class);
    $this->box = fn (float $x, float $z, float $w = 6, float $d = 8): array => mapLatLng([[$x, $z], [$x + $w, $z], [$x + $w, $z + $d], [$x, $z + $d]]);
});

it('MP-08: acepta un espacio dentro del edificio con 0.5 m de tolerancia y rechaza el que se sale', function () {
    $check = fn (array $points): array => $this->rules->check(MapElementKind::Office, ['points' => $points, 'floor' => 1], $this->terrain, $this->building);

    expect($check(($this->box)(2, 2)))->toBe([])
        ->and($check(($this->box)(-0.4, 2)))->toBe([])
        ->and($check(($this->box)(-0.7, 2)))->toBe(['points' => 'La esquina 1 queda fuera del contorno del edificio.']);
});

it('rechaza un piso que el edificio no tiene', function () {
    $check = fn (int $floor): array => $this->rules->check(MapElementKind::Office, ['points' => ($this->box)(2, 2), 'floor' => $floor], $this->terrain, $this->building);

    expect($check(2))->toBe(['floor' => 'El piso es 1 o 2 y no puede pasar de los pisos del edificio.'])
        ->and($check(3))->toHaveKey('floor')
        ->and($check(1))->toBe([]);
});

it('MP-11: rechaza una coordenada a más de 100 m del terreno y acepta la que queda a 90 m', function () {
    $check = fn (float $x): array => $this->rules->check(MapElementKind::Green, ['points' => ($this->box)($x, 0, 5, 5)], $this->terrain);

    expect($check(385))->toBe([])                       // el terreno llega a x = 300; la esquina más lejana queda a 90 m
        ->and($check(400))->toBe(['points' => 'La coordenada 2 queda a más de 100 m del terreno del campus.'])
        ->and($this->rules->check(MapElementKind::Green, ['points' => ($this->box)(0, 0)], null))->toBe(['points' => 'Primero captura el terreno del campus.']);
});

it('revisa el terreno contra el origen del campus, no contra sí mismo', function () {
    expect($this->rules->check(MapElementKind::Terrain, ['points' => ($this->box)(-300, -300, 600, 600)], null))->toBe([])
        ->and($this->rules->check(MapElementKind::Terrain, ['points' => ($this->box)(1400, 0, 200, 200)], null))->toBe(['points' => 'La esquina 2 queda a más de 1.5 km del origen del campus.']);
});

it('rechaza un contorno con menos de 3 esquinas, con más de 60 o sin área', function () {
    $line = mapLatLng([[0, 0], [5, 5], [10, 10]]);

    expect($this->rules->check(MapElementKind::Green, ['points' => array_slice(($this->box)(0, 0), 0, 2)], $this->terrain))->toBe(['points' => 'Un contorno lleva de 3 a 60 esquinas.'])
        ->and($this->rules->check(MapElementKind::Green, ['points' => array_fill(0, 61, mapLatLng([[0, 0]])[0])], $this->terrain))->toHaveKey('points')
        ->and($this->rules->check(MapElementKind::Green, ['points' => $line], $this->terrain))->toBe(['points' => 'Las esquinas no forman un contorno: están repetidas o en línea recta.']);
});

it('revisa entradas, andadores y edificios', function () {
    expect($this->rules->check(MapElementKind::Entrance, ['points' => mapLatLng([[20, 28]])], $this->terrain, $this->building))->toBe([])
        ->and($this->rules->check(MapElementKind::Entrance, ['points' => mapLatLng([[20, 31]])], $this->terrain, $this->building))->toBe(['points' => 'La entrada queda a más de 10 m del contorno de su edificio.'])
        ->and($this->rules->check(MapElementKind::Walkway, ['points' => mapLatLng([[0, 30], [50, 30]]), 'attributes' => ['width' => 0.3]], $this->terrain))->toBe(['attributes.width' => 'El ancho del andador va de 0.5 a 20 m.'])
        ->and($this->rules->check(MapElementKind::Building, ['points' => ($this->box)(200, 0, 30, 30), 'attributes' => ['floors' => 3, 'height' => 80]], $this->terrain))->toBe(['attributes.floors' => 'Un edificio tiene 1 o 2 pisos.', 'attributes.height' => 'La altura va de 2 a 60 m.']);
});

it('MP-10: la fila de cajones cae dentro de su estacionamiento y sus cajones miden de 0.8 a 4 m', function () {
    $row = fn (array $meters, int $count): array => $this->rules->check(MapElementKind::StallRow, ['points' => mapLatLng($meters), 'attributes' => ['count' => $count, 'stall' => 'normal', 'side' => 'left', 'depth' => 5]], $this->terrain, $this->parking);

    expect($row([[105, 5], [130, 5]], 10))->toBe([])
        ->and($row([[95, 5], [130, 5]], 10))->toBe(['points' => 'La fila de cajones se sale de su estacionamiento.'])
        ->and($row([[105, 5], [130, 5]], 0))->toBe(['attributes.count' => 'Una fila lleva de 1 a 200 cajones.'])
        ->and($row([[105, 5], [130, 5]], 50))->toBe(['attributes.count' => 'Cada cajón quedaría de 0.5 m de ancho; debe medir entre 0.8 y 4 m.']);
});

it('da una llave libre y numera la repetida dentro del mismo edificio', function () {
    MapElement::factory()->for($this->campus)->space($this->building)->create(['key' => 'Baños']);

    expect($this->rules->freeKey($this->campus->id, MapElementKind::Restroom, $this->building->building_id, 'Baños'))->toBe('Baños#2')
        ->and($this->rules->freeKey($this->campus->id, MapElementKind::Restroom, $this->building->building_id, 'Bodega'))->toBe('Bodega');
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Feature/Facilities/MapElementRulesTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar `MapElementRules`.**
- [ ] **Step 4: Correr y ver que pasa.** Expected: PASS (8 pruebas).
- [ ] **Step 5: Commit** — `feat(facilities): add the capture rules of a map element (MP-08, MP-10, MP-11)`

### Task 9: Alta y edición de elementos

**Modelo:** fable

**Files:**
- Create: `app/Modules/Facilities/Actions/CreateMapElement.php`, `UpdateMapElement.php`
- Create: `app/Modules/Facilities/Events/MapElementCreated.php`, `MapElementUpdated.php`
- Create: `app/Modules/Facilities/Queries/MapElementQuery.php`
- Modify: `app/Modules/Facilities/FacilitiesServiceProvider.php` (`activityAttributes()`)
- Test: `tests/Feature/Facilities/MapElementActionsTest.php`

**Interfaces:**
- Consumes: `MapElementRules` (Task 8), `MapElement`.
- Produces:

```php
final class CreateMapElement
{
    /**
     * @param  array{name?: ?string, key?: string, building_id?: ?string, floor?: ?int, room_id?: ?string, parent_id?: ?string,
     *     points: list<array{0: float, 1: float}>, attributes?: array<string, mixed>}  $data
     *
     * @throws ValidationException
     */
    public function handle(Campus $campus, MapElementKind $kind, array $data): MapElement;
}

final class UpdateMapElement
{
    /**
     * @param  array{name?: ?string, kind?: MapElementKind, floor?: ?int, room_id?: ?string, points?: list<array{0: float, 1: float}>,
     *     attributes?: array<string, mixed>, is_active?: bool}  $data  `attributes` se mezcla con lo guardado; una llave en null se quita
     *
     * @throws ValidationException
     */
    public function handle(MapElement $element, array $data): MapElement;
}

final class MapElementQuery
{
    public function terrain(string $campusId): ?MapElement;
    /** El elemento de tipo edificio de un edificio del catálogo. */
    public function buildingElement(string $buildingId): ?MapElement;
    /** El contenedor contra el que se revisa un elemento: el de su edificio o su estacionamiento. */
    public function containerOf(MapElement $element): ?MapElement;
}
```

Comportamiento:

- `CreateMapElement`: revisa con `MapElementRules::ensure`; toma `key` de `$data['key']`, de `name` o, si no hay ninguno, del valor del tipo más un consecutivo (`walkway-385`), siempre pasada por `freeKey`; `position` es el máximo del campus más 1; `is_active` nace en true. Un tipo interior exige `building_id` y `floor`; una entrada, `building_id`; una fila, `parent_id` de un estacionamiento. Si falta, `ValidationException` sobre ese campo.
- `UpdateMapElement`: relee con `lockForUpdate`, como `UpdateBuilding`. Si nada cambió no escribe, no registra ni avisa.
  - No acepta `building_id`, `parent_id` ni `key`: no cambian después del alta.
  - `kind` solo cambia entre tipos de espacio. Un elemento con `room_id` solo puede cambiar entre `Classroom` y `Laboratory`; cualquier otro cambio es `ValidationException` en `kind`: «Este espacio tiene un salón del catálogo. Ocúltalo y crea otro.»
  - Cambiar los puntos de un edificio, un estacionamiento o el terreno no revisa a los elementos de adentro (eso lo hace publicar).
  - Bajar `attributes.floors` de un edificio por debajo del piso de un espacio activo suyo es `ValidationException` en `attributes.floors`: «Hay espacios activos en el piso 2 de este edificio.»
  - Guardar una entrada con `points` nuevos pone `attributes.estimated` en false.
- Bitácora, con `<etiqueta>` = `kind->label()` y `<nombre>` = `name` o, si es nulo, `key`:
  - alta: «Dio de alta en el mapa: <etiqueta> <nombre>»;
  - cambio: «Actualizó en el mapa: <etiqueta> <nombre>»;
  - solo `is_active` a false: «Ocultó del mapa: <etiqueta> <nombre>»; a true: «Mostró en el mapa: <etiqueta> <nombre>».
- Eventos `MapElementCreated($element)` y `MapElementUpdated($element, $changed)`, con `ShouldDispatchAfterCommit`.

- [ ] **Step 1: Escribir la prueba que falla**

```php
// tests/Feature/Facilities/MapElementActionsTest.php
beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->terrain = MapElement::factory()->for($this->campus)->terrain()->create();
    $this->building = MapElement::factory()->for($this->campus)->building()->create();
    $this->actingAs($this->admin = User::factory()->admin()->create());
    $this->office = fn (array $overrides = []): MapElement => app(CreateMapElement::class)->handle($this->campus, MapElementKind::Office, [
        'name' => 'Cubículo 1', 'building_id' => $this->building->building_id, 'floor' => 1,
        'points' => mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]]), ...$overrides,
    ]);
});

it('da de alta un elemento activo, con su llave, su posición y su bitácora', function () {
    Event::fake([MapElementCreated::class]);
    $first = ($this->office)();
    $second = ($this->office)();

    expect($first->fresh())->key->toBe('Cubículo 1')->is_active->toBeTrue()->kind->toBe(MapElementKind::Office)
        ->and($second->key)->toBe('Cubículo 1#2')
        ->and($second->position)->toBe($first->position + 1)
        ->and(Activity::query()->where('subject_id', $first->id)->sole()->description)->toBe('Dio de alta en el mapa: Oficina Cubículo 1');
    Event::assertDispatched(MapElementCreated::class, 2);
});

it('MP-08: no da de alta un espacio fuera de su edificio ni sin edificio', function () {
    expect(fn () => ($this->office)(['points' => mapLatLng([[50, 2], [56, 2], [56, 10], [50, 10]])]))->toThrow(ValidationException::class, 'queda fuera del contorno del edificio')
        ->and(fn () => ($this->office)(['building_id' => null]))->toThrow(ValidationException::class)
        ->and(MapElement::query()->where('kind', MapElementKind::Office)->count())->toBe(0);
});

it('MP-07: ocultar y mostrar no borra el elemento y queda en la bitácora', function () {
    $office = ($this->office)();
    app(UpdateMapElement::class)->handle($office, ['is_active' => false]);
    app(UpdateMapElement::class)->handle($office, ['is_active' => true]);

    expect($office->fresh())->is_active->toBeTrue()->deleted_at->toBeNull()
        ->and(Activity::query()->where('subject_id', $office->id)->orderBy('id')->pluck('description')->all())
        ->toBe(['Dio de alta en el mapa: Oficina Cubículo 1', 'Ocultó del mapa: Oficina Cubículo 1', 'Mostró en el mapa: Oficina Cubículo 1']);
});

it('cambia el contorno de un edificio aunque deje espacios fuera, pero no le baja los pisos con espacios arriba', function () {
    $building = app(UpdateMapElement::class)->handle($this->building, ['attributes' => ['floors' => 2]]);
    ($this->office)(['floor' => 2]);
    app(UpdateMapElement::class)->handle($building, ['points' => mapLatLng([[100, 100], [140, 100], [140, 120], [100, 120]])]);

    expect(mapMetersOf($building->fresh())[0])->toBe([100.0, 100.0])
        ->and(fn () => app(UpdateMapElement::class)->handle($building, ['attributes' => ['floors' => 1]]))->toThrow(ValidationException::class, 'Hay espacios activos en el piso 2 de este edificio.');
});

it('no cambia el edificio de un espacio ni saca de salón a uno con catálogo', function () {
    $room = Room::factory()->for($this->campus)->for($this->building->building)->create();
    $classroom = app(CreateMapElement::class)->handle($this->campus, MapElementKind::Classroom, ['key' => '910', 'building_id' => $this->building->building_id, 'floor' => 1, 'room_id' => $room->id, 'points' => mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]])]);
    $other = MapElement::factory()->for($this->campus)->building()->create();

    app(UpdateMapElement::class)->handle($classroom, ['building_id' => $other->building_id, 'kind' => MapElementKind::Laboratory]);

    expect($classroom->fresh())->building_id->toBe($this->building->building_id)->kind->toBe(MapElementKind::Laboratory)
        ->and(fn () => app(UpdateMapElement::class)->handle($classroom, ['kind' => MapElementKind::Office]))->toThrow(ValidationException::class, 'Este espacio tiene un salón del catálogo. Ocúltalo y crea otro.');
});

it('una entrada deja de ser estimada cuando se le guardan coordenadas, y sin cambios no se escribe nada', function () {
    $door = MapElement::factory()->for($this->campus)->entrance($this->building)->create(['attributes' => ['estimated' => true]]);
    app(UpdateMapElement::class)->handle($door, ['points' => mapLatLng([[20, 21]])]);
    $before = Activity::count();
    app(UpdateMapElement::class)->handle($door, ['points' => mapLatLng([[20, 21]])]);

    expect($door->fresh()->attributes['estimated'])->toBeFalse()->and(Activity::count())->toBe($before);
});
```

`mapMetersOf(MapElement $element): array` es otro auxiliar de `tests/Pest.php`: los puntos del modelo en metros con 2 decimales.

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Feature/Facilities/MapElementActionsTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar** las dos Actions, los dos eventos, `MapElementQuery` y `activityAttributes()` (`MapElement::class => ['name' => 'Nombre', 'kind' => ['Tipo', MapElementKind::class]]`).
- [ ] **Step 4: Correr y ver que pasa.** Expected: PASS (6 pruebas).
- [ ] **Step 5: Commit** — `feat(facilities): create, update, hide and show map elements`

### Task 10: Publicar y activar

**Modelo:** fable

**Files:**
- Create: `app/Modules/Facilities/Actions/PublishCampusMap.php`, `ActivateMapPublication.php`
- Create: `app/Modules/Facilities/Events/CampusMapPublished.php`
- Modify: `app/Modules/Facilities/Queries/MapElementQuery.php`, `CampusMapPublicationQuery.php`
- Test: `tests/Feature/Facilities/MapPublicationTest.php`

**Interfaces:**
- Consumes: `CampusMapPayload` (Task 4), `MapElementRules` (Task 8), `MapElementQuery` (Task 9).
- Produces:

```php
// MapElementQuery, agregados
/**
 * El borrador como datos, en orden de `position` e `id`: los elementos activos, sin los espacios y entradas de un edificio
 * oculto ni las filas de un estacionamiento oculto. Un edificio ligado al catálogo lleva el nombre y la clave del catálogo.
 *
 * @return Collection<int, MapElementData>
 */
public function draft(string $campusId, bool $withIds = false): Collection;

/** @return list<array{element: MapElement, message: string}> los elementos activos que rompen una regla */
public function violations(string $campusId): array;

/** Elementos modificados después de la publicación viva; todos, si no hay ninguna. */
public function unpublishedCount(string $campusId): int;

final class PublishCampusMap
{
    /** @throws ValidationException en `map`, con un mensaje por elemento que falla, si el borrador rompe una regla (MP-12) */
    public function handle(Campus $campus): MapPublication;
}

final class ActivateMapPublication
{
    public function handle(MapPublication $publication): MapPublication;
}
```

Comportamiento:

- `PublishCampusMap`, en una transacción: si no hay terreno activo, `ValidationException` en `map`: «Falta el terreno del campus.» Si `violations()` no está vacío, `ValidationException` en `map` con «<etiqueta> <nombre>: <mensaje>» por cada una. Arma y guarda la publicación con `published_by` = quien tiene la sesión, la deja viva y apaga la anterior. Si el hash es igual al de la viva, no crea otra fila y devuelve la viva. Conserva las 20 más nuevas del campus, sin borrar nunca la viva. Bitácora: «Publicó el mapa del campus <clave> (<n> elementos)». Evento `CampusMapPublished($publication)`.
- `ActivateMapPublication`: la deja viva y apaga la otra. Bitácora: «Activó la publicación del mapa del <fecha y hora de publicada>».
- Las dos olvidan la caché `facilities:campus-map:live:<campusId>` después del commit.
- `CampusMapPublicationQuery`:
  - `current($campusId)` es la publicación viva de ese campus (en caché con esa llave) y, si no hay, la de los archivos actuales;
  - `find($hash)` busca primero en `map_publications`, viva o no, y luego compara con la de los archivos actuales. Lo guarda en caché para siempre con `facilities:campus-map:pub:<hash>`.

- [ ] **Step 1: Escribir la prueba que falla**

```php
// tests/Feature/Facilities/MapPublicationTest.php
beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->terrain = MapElement::factory()->for($this->campus)->terrain()->create();
    $this->building = MapElement::factory()->for($this->campus)->building()->create();
    $this->actingAs($this->admin = User::factory()->admin()->create());
    $this->publish = fn (): MapPublication => app(PublishCampusMap::class)->handle($this->campus);
});

it('MP-05: publicar guarda el JSON del borrador como la publicación viva y deja bitácora', function () {
    $publication = ($this->publish)();
    $payload = json_decode($publication->payload, true);

    expect($publication)->is_live->toBeTrue()->published_by->toBe($this->admin->id)
        ->and($payload['b'])->toHaveCount(1)
        ->and($payload['b'][0])->toMatchArray(['k' => $this->building->key, 'n' => $this->building->building->name, 'c' => $this->building->building->code])
        ->and(app(CampusMapPublicationQuery::class)->current($this->campus->id)['hash'])->toBe($publication->hash)
        ->and(Activity::query()->where('subject_id', $publication->id)->sole()->description)->toBe("Publicó el mapa del campus C1 (2 elementos)");
});

it('MP-05: lo oculto y lo de adentro de un edificio oculto no se publican', function () {
    MapElement::factory()->for($this->campus)->space($this->building)->create();
    MapElement::factory()->for($this->campus)->hidden()->create();
    app(UpdateMapElement::class)->handle($this->building, ['is_active' => false]);

    $payload = json_decode(($this->publish)()->payload, true);

    expect($payload['b'])->toBe([])->and($payload['sp'])->toBe([])->and($payload['gr'])->toBe([]);
});

it('MP-12: no publica un borrador que rompe una regla y dice qué elemento falla', function () {
    $space = MapElement::factory()->for($this->campus)->space($this->building)->create(['name' => 'Cubículo 9', 'kind' => MapElementKind::Office]);
    app(UpdateMapElement::class)->handle($this->building, ['points' => mapLatLng([[100, 100], [140, 100], [140, 120], [100, 120]])]);

    expect($this->publish)->toThrow(ValidationException::class, 'Oficina Cubículo 9: La esquina 1 queda fuera del contorno del edificio.')
        ->and(MapPublication::count())->toBe(0)
        ->and(app(MapElementQuery::class)->violations($this->campus->id))->toHaveCount(1);

    app(UpdateMapElement::class)->handle($space, ['is_active' => false]);
    expect(($this->publish)()->is_live)->toBeTrue();
});

it('no publica sin terreno', function () {
    app(UpdateMapElement::class)->handle($this->terrain, ['is_active' => false]);

    expect($this->publish)->toThrow(ValidationException::class, 'Falta el terreno del campus.');
});

it('una publicación anterior sigue disponible por su hash y se puede volver a activar', function () {
    $first = ($this->publish)();
    MapElement::factory()->for($this->campus)->create();
    $second = ($this->publish)();

    expect(app(CampusMapPublicationQuery::class)->find($first->hash))->toBe($first->payload)
        ->and(MapPublication::query()->where('is_live', true)->sole()->id)->toBe($second->id);

    app(ActivateMapPublication::class)->handle($first->fresh());

    expect(app(CampusMapPublicationQuery::class)->current($this->campus->id)['hash'])->toBe($first->hash)
        ->and(MapPublication::query()->where('is_live', true)->sole()->id)->toBe($first->id);
});

it('publicar sin cambios no crea otra publicación, y se conservan 20', function () {
    $first = ($this->publish)();
    expect(($this->publish)()->id)->toBe($first->id);

    foreach (range(1, 22) as $i) {
        MapElement::factory()->for($this->campus)->create();
        ($this->publish)();
    }

    expect(MapPublication::query()->where('campus_id', $this->campus->id)->count())->toBe(20)
        ->and(MapPublication::query()->where('is_live', true)->count())->toBe(1);
});

it('cuenta los cambios sin publicar', function () {
    expect(app(MapElementQuery::class)->unpublishedCount($this->campus->id))->toBe(2);
    $this->travel(1)->minutes();
    ($this->publish)();
    $this->travel(1)->minutes();
    app(UpdateMapElement::class)->handle($this->building, ['attributes' => ['description' => 'Nuevo']]);

    expect(app(MapElementQuery::class)->unpublishedCount($this->campus->id))->toBe(1);
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Feature/Facilities/MapPublicationTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar** las dos Actions, el evento y los agregados de las dos Queries.
- [ ] **Step 4: Correr y ver que pasa**, más `tests/Feature/Facilities/CampusMapPublicationRouteTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** — `feat(facilities): publish the campus map and reactivate an earlier publication (MP-05, MP-12)`

### Task 11: Carga inicial

**Modelo:** sonnet

**Files:**
- Create: `app/Modules/Facilities/Actions/ImportCampusMap.php`
- Create: `app/Modules/Facilities/Console/ImportCampusMapCommand.php`
- Modify: `app/Modules/Facilities/FacilitiesServiceProvider.php` (registrar el comando)
- Modify: `docs/operacion/despliegue.md` («Comandos de una sola vez»)
- Test: `tests/Feature/Facilities/ImportCampusMapTest.php`

**Interfaces:**
- Consumes: `LegacyCampusMap`, `SyncCampusMap`, `CreateMapElement`, `PublishCampusMap`, `CampusMapPayload`.
- Produces:

```php
final class ImportCampusMap
{
    /**
     * @return array{created: array<string, int>, skipped: int, unlinked: list<string>, published: ?string}
     *     `created` por valor de tipo; `unlinked`, los `map_key` de salones y laboratorios sin registro en el catálogo; `published`, el hash
     */
    public function handle(string $campusCode = 'C1', bool $dryRun = false): array;
}
```

Comando: `facilities:import-campus-map {campus=C1} {--dry-run : Calcula el resumen sin escribir}`. Imprime una tabla con lo creado por tipo, lo omitido, la lista de `unlinked` y el hash publicado.

Comportamiento, todo en una transacción que con `$dryRun` se revierte:

1. Corre `SyncCampusMap::handle(false, null, $campusCode)`.
2. Recorre `LegacyCampusMap::elements()` en su orden y da de alta cada uno con `CreateMapElement`, pasando su `key`.
   - Edificio: `building_id` es el edificio del campus con ese `map_key`.
   - Espacio y entrada: `building_id` es el del edificio de su `buildingKey`.
   - Salón o laboratorio: `room_id` es el salón con `map_key` = `<buildingKey>|<key>`. Si no existe, se importa sin liga y su llave va a `unlinked`.
   - Ya existe (mismo campus, tipo, `building_id` y `key`): no se toca y cuenta en `skipped`.
3. Publica con `PublishCampusMap`.

En `despliegue.md`, una fila nueva en «Comandos de una sola vez»: el comando, que va después de un respaldo, y que antes de correrlo el mapa ya funciona con los archivos actuales.

- [ ] **Step 1: Escribir la prueba que falla**

```php
// tests/Feature/Facilities/ImportCampusMapTest.php
beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->actingAs(User::factory()->admin()->create());
    $this->import = fn (bool $dryRun = false): array => app(ImportCampusMap::class)->handle('C1', $dryRun);
});

it('MP-05: la carga inicial publica el mismo mapa que hoy sale de los archivos', function () {
    $report = ($this->import)();
    $live = json_decode(MapPublication::query()->where('is_live', true)->sole()->payload, true);
    $legacy = app(CampusMapPayload::class)->build(app(LegacyCampusMap::class)->elements());

    expect($report['created'])->toMatchArray(['terrain' => 1, 'building' => 25, 'walkway' => 384, 'entrance' => 44, 'green' => 5])
        ->and(array_sum($report['created']))->toBe(964)
        ->and($report['unlinked'])->toBe([])
        ->and($report['published'])->toBe(MapPublication::query()->where('is_live', true)->value('hash'))
        ->and($live['t'])->toBe($legacy['t'])->and($live['c'])->toBe($legacy['c'])->and($live['s'])->toBe($legacy['s'])
        ->and(array_column($live['b'], 'p', 'k'))->toBe(array_column($legacy['b'], 'p', 'k'))
        ->and(array_column($live['sp'], 'p'))->toBe(array_column($legacy['sp'], 'p'))
        ->and(array_column($live['sp'], 'k'))->toBe(array_column($legacy['sp'], 'k'))
        ->and($live['w'])->toBe($legacy['w'])->and($live['gr'])->toBe($legacy['gr'])
        ->and(array_column($live['d'], 'c'))->toBe(array_column($legacy['d'], 'c'));
});

it('MP-09: liga cada edificio y cada salón del mapa con su registro del catálogo', function () {
    ($this->import)();
    $classroom = MapElement::query()->where('kind', MapElementKind::Classroom)->where('key', '105')->sole();

    expect(MapElement::query()->where('kind', MapElementKind::Building)->whereNull('building_id')->count())->toBe(0)
        ->and($classroom->room->map_key)->toBe('Edificio Rivera Lara|105')
        ->and(MapElement::query()->whereIn('kind', [MapElementKind::Classroom, MapElementKind::Laboratory])->whereNull('room_id')->count())->toBe(0);
});

it('correrla otra vez no duplica ni vuelve a publicar', function () {
    ($this->import)();
    $elements = MapElement::count();
    $report = ($this->import)();

    expect(MapElement::count())->toBe($elements)
        ->and(array_sum($report['created']))->toBe(0)->and($report['skipped'])->toBe(964)
        ->and(MapPublication::count())->toBe(1);
});

it('con --dry-run dice lo que haría y no escribe nada', function () {
    $this->artisan('facilities:import-campus-map', ['--dry-run' => true])->expectsOutputToContain('Simulación')->assertSuccessful();

    expect(MapElement::count())->toBe(0)->and(MapPublication::count())->toBe(0)->and(Building::count())->toBe(0);
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Feature/Facilities/ImportCampusMapTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar** la Action, el comando, su registro y la fila de `despliegue.md`.
- [ ] **Step 4: Correr y ver que pasa.** Expected: PASS (4 pruebas). Son 964 elementos: 1 terreno, 25 edificios, 8 áreas, 497 espacios, 5 áreas verdes, 384 andadores y 44 entradas.
- [ ] **Step 5: Commit** — `feat(facilities): import the current campus map into map elements`

### Task 12: La normalización sigue al editor

**Modelo:** fable

**Files:**
- Modify: `app/Modules/Facilities/Actions/SyncCampusMap.php`
- Modify: `app/Modules/Imports/Sii/Steps/CampusMapStep.php` (solo la nota del reporte)
- Test: `tests/Feature/Facilities/SyncCampusMapTest.php`, `tests/Feature/Imports/Sii/CampusMapStepTest.php`

**Interfaces:**
- Consumes: `MapElement`, `ImportCampusMap`.
- Produces: `SyncCampusMap::handle()` conserva firma y llaves del reporte. Agrega al reporte `'follows_editor' => bool`.

Comportamiento cuando el campus del mapa tiene al menos un elemento en `map_elements` (MP-13):

- No usa `$map['buildings']` ni `$map['rooms']`: no crea, renombra ni reactiva edificios o salones.
- Por cada elemento activo con `room_id`: si el salón no está en el edificio del elemento o su `map_key` no es `<key del edificio>|<key del espacio>`, lo corrige con `UpdateRoom` y cuenta en `rooms_moved`.
- Desactiva un edificio activo del campus solo si no tiene elemento de mapa y no tiene salones activos.
- El reparto de Campus II y los departamentos no cambian.
- `CampusMapStep` agrega la nota «El mapa ya se administra en el editor: solo se regresaron a su lugar los salones movidos.» cuando `follows_editor` es true.

Sin elementos, todo sigue como hoy: las pruebas actuales de `SyncCampusMapTest` no se tocan.

- [ ] **Step 1: Escribir las pruebas que fallan** (agregar a `SyncCampusMapTest.php`)

```php
describe('MP-13: con el mapa en el editor', function () {
    beforeEach(function () {
        $this->campusOne = Campus::query()->firstWhere('code', 'C1') ?? Campus::factory()->create(['code' => 'C1']);
        $this->actingAs(User::factory()->admin()->create());
        app(ImportCampusMap::class)->handle('C1');
    });

    it('no desactiva un edificio creado en el editor ni le regresa el nombre a uno renombrado', function () {
        $new = MapElement::factory()->for($this->campusOne)->building()->create();
        $renamed = Building::query()->where('campus_id', $this->campusOne->id)->firstWhere('code', 'Y');
        app(UpdateBuilding::class)->handle($renamed, ['name' => 'Mecatrónica']);

        $report = app(SyncCampusMap::class)->handle();

        expect($report['follows_editor'])->toBeTrue()
            ->and($new->building->fresh()->is_active)->toBeTrue()
            ->and($renamed->fresh()->name)->toBe('Mecatrónica')
            ->and($report['buildings_updated'])->toBe(0)->and($report['rooms_created'])->toBe(0);
    });

    it('regresa a su edificio y a su map_key el salón que una migración movió', function () {
        $room = Room::query()->firstWhere('map_key', 'Edificio Rivera Lara|105');
        $stray = Building::factory()->for($this->campusOne)->create(['code' => 'VIEJO']);
        app(UpdateRoom::class)->handle($room, ['building_id' => $stray->id, 'map_key' => null]);

        $report = app(SyncCampusMap::class)->handle();

        expect($room->fresh())->map_key->toBe('Edificio Rivera Lara|105')
            ->and($room->fresh()->building->code)->toBe('RL')
            ->and($report['rooms_moved'])->toBe(1)
            ->and($stray->fresh()->is_active)->toBeFalse();
    });
});
```

En `CampusMapStepTest.php`, una prueba que importe el mapa, corra el paso y espere la nota nueva en `notes`.

- [ ] **Step 2: Correr y ver que fallan.** Run: `dx php artisan test --compact tests/Feature/Facilities/SyncCampusMapTest.php tests/Feature/Imports/Sii/CampusMapStepTest.php`. Expected: FAIL en las nuevas; las actuales siguen en verde.
- [ ] **Step 3: Implementar** la rama nueva de `SyncCampusMap` y la nota del paso.
- [ ] **Step 4: Correr y ver que pasan** todas las del archivo. Expected: PASS.
- [ ] **Step 5: Commit** — `feat(facilities): make the campus map sync follow the editor (MP-13)`

### Task 13: Permiso, policy y documentación

**Modelo:** sonnet

**Files:**
- Modify: `app/Modules/Facilities/Enums/FacilitiesPermission.php`
- Modify: `app/Modules/Facilities/FacilitiesServiceProvider.php` (`grants()`)
- Create: `app/Modules/Facilities/Policies/MapElementPolicy.php`
- Modify: `docs/dominio/reglas-de-negocio.md`, `docs/plan/fase-1-catalogos-importacion.md`
- Test: `tests/Feature/Facilities/MapElementPolicyTest.php`

**Interfaces:**
- Produces:

```php
// FacilitiesPermission
case MapEdit = 'facilities.map.edit';   // label(): 'Editar y publicar el mapa del campus'

final class MapElementPolicy   // AuthorizesActor
{
    public function viewAny(User $user): bool;                       // MapEdit en algún campus
    public function create(User $user, Campus $campus): bool;
    public function update(User $user, MapElement $element): bool;
    public function publish(User $user, Campus $campus): bool;
}
```

- `grants()`: la Subdirección recibe la lista explícita de los seis permisos actuales, ya no `FacilitiesPermission::cases()`. `MapEdit` no se concede de fábrica a ningún puesto y no es candado (`adminOnly()` queda igual).
- `reglas-de-negocio.md`, junto a MP-01…MP-04, con los textos de la sección 6.8 del diseño:

| Id | Regla |
|---|---|
| MP-05 | El mapa público muestra la publicación viva; los cambios del editor no se ven hasta publicar |
| MP-06 | Solo quien tiene el permiso del mapa (de fábrica, el admin) edita y publica |
| MP-07 | Un elemento del mapa no se borra: se oculta y se puede volver a mostrar |
| MP-08 | Un espacio interior cae dentro del contorno de su edificio (tolerancia de 0.5 m) |
| MP-09 | Un salón o laboratorio del mapa tiene su salón en el catálogo |
| MP-10 | Una fila de cajones cae dentro de su estacionamiento |
| MP-11 | Toda coordenada cae dentro del terreno del campus o a no más de 100 m de su contorno |
| MP-12 | No se publica un borrador con algún elemento activo que rompa una regla |
| MP-13 | Con elementos de mapa en el campus, `SyncCampusMap` sigue al editor y no al dataset fijo |

Si alguno de esos ids ya está ocupado al llegar a esta tarea, se usan los siguientes libres y se renombran en las pruebas de las tareas 4 a 12.

- [ ] **Step 1: Escribir la prueba que falla**

```php
// tests/Feature/Facilities/MapElementPolicyTest.php
beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->element = MapElement::factory()->for($this->campus)->create();
});

it('MP-06: el admin edita y publica el mapa', function () {
    $admin = User::factory()->admin()->create();

    expect($admin->can('viewAny', MapElement::class))->toBeTrue()
        ->and($admin->can('create', [MapElement::class, $this->campus]))->toBeTrue()
        ->and($admin->can('update', $this->element))->toBeTrue()
        ->and($admin->can('publish', [MapElement::class, $this->campus]))->toBeTrue();
});

it('MP-06: la Subdirección, el jefe de departamento y el docente no editan el mapa', function (Role $role) {
    $user = User::factory()->withRole($role, ['campus_id' => $this->campus->id, 'department_id' => departmentKey(10)])->create();

    expect($user->can('viewAny', MapElement::class))->toBeFalse()
        ->and($user->can('update', $this->element))->toBeFalse()
        ->and($user->can('publish', [MapElement::class, $this->campus]))->toBeFalse();
})->with([Role::Subdireccion, Role::JefeDepartamento, Role::Docente]);

it('la Subdirección conserva sus permisos de edificios y salones', function () {
    $user = User::factory()->withRole(Role::Subdireccion, ['campus_id' => $this->campus->id])->create();

    expect($user->can('viewAny', Building::class))->toBeTrue()
        ->and($user->can('create', [Room::class, $this->campus]))->toBeTrue();
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Feature/Facilities/MapElementPolicyTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar** el permiso, `grants()`, la policy, las reglas MP-05 a MP-13 y marcar 1.105.1 a 1.105.3 en el plan de la fase.
- [ ] **Step 4: Correr y ver que pasa**, más `tests/Arch` y `tests/Feature/Core` (las pruebas que congelan la lista de permisos pueden pedir agregar el nuevo). Expected: PASS.
- [ ] **Step 5: Suite completa y formato.** Run: `dx php artisan test --compact` y `dx ./vendor/bin/pint`. Expected: PASS y sin cambios de formato.
- [ ] **Step 6: Commit** — `feat(facilities): add the map editing permission and policy (MP-06)`

---

## Al terminar este plan

- El Inicio lee `/mapa/<hash>.json` y se ve como hoy.
- En producción, después del release: un respaldo y `php artisan facilities:import-campus-map --dry-run`, luego sin `--dry-run`.
- Los archivos de `public/ubicatec/geo/` siguen en su lugar; se quitan en la última etapa del plan 2.
