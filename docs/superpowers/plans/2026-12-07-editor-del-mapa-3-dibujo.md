# Editor del mapa, ronda 2 (dibujo, jardineras, árboles) — plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Dibujar sobre el mapa, en vista de arriba, andadores, filas de cajones, áreas verdes, estacionamientos, jardineras y árboles. Además: editar los espacios dentro de su edificio, eliminar elementos y sumar los tipos jardinera y árbol.

**Architecture:**
- El dibujo vive en un archivo nuevo del modo edición (`resources/js/ubicatec/draw.js`). Lo carga `edit.js`, y el Inicio nunca lo descarga.
- El visor guarda los puntos mientras se dibuja y manda la lista completa, en metros, al formulario Livewire (`drawn()`). El formulario la convierte a latitud y longitud, la valida y la guarda por las Actions de siempre.
- Jardineras y árboles son tipos nuevos de `map_elements`, cada uno con su lista en el JSON publicado. El Inicio los dibuja desde ese JSON.

**Tech Stack:** Laravel 13, Livewire 4 MFC, MaryUI, Pest 5 (feature y browser), three.js (el que ya usa el visor), PostgreSQL 18.

**Spec:** `docs/superpowers/specs/2026-12-07-editor-del-mapa-dibujo-design.md`. Lo leen ejecutores y revisores, junto con este plan.

## Global Constraints

- **Copia de trabajo:** `/home/deigol/repos/nexus/.worktrees/editor-mapa`, rama `riel/editor-mapa`.
  - Nunca se toca `/home/deigol/repos/nexus`: es de otra sesión.
  - Los commits van a la rama; el PR nuevo va a `develop`.
- **Comandos:**
  - Pruebas: `docker compose --project-directory /home/deigol/repos/nexus exec -T -w /app/.worktrees/editor-mapa -e DB_DATABASE=nexus_test_mapa app php artisan test --compact <rutas>`.
  - Build: `docker compose --project-directory /home/deigol/repos/nexus exec -T -w /app/.worktrees/editor-mapa vite npx vite build`. Se corre antes de cualquier prueba de navegador después de tocar JS, CSS o Blade.
  - Pint: `docker compose --project-directory /home/deigol/repos/nexus exec -T -w /app/.worktrees/editor-mapa app ./vendor/bin/pint`.
  - Cada comando de `docker` va solo, sin encadenar con `&&`, porque el sandbox lo bloquea.
- **Arquitectura y convenciones de la ronda 1, vigentes:**
  - escrituras solo por Actions, con transacción, candado del campus (`Campus::withTrashed()->lock('for no key update')`) y bitácora (`activity()->performedOn()->event(ActivityEvent::…)->log(…)`), y un evento `ShouldDispatchAfterCommit`;
  - lecturas por Queries; sin consultas en Blade;
  - sin `confirm()` ni `wire:confirm`: se usa `x-modal` (ADR-0023);
  - permiso `facilities.map.edit` (MP-06).
- **Idioma:** UI, documentación y descripciones de pruebas en español; código y commits en inglés (`feat(facilities): …`). Commits con el pie de atribución de la sesión.
- **Valores del spec, tal cual:**

  | Qué | Valor |
  |---|---|
  | Fondo propuesto de un cajón | 6 m (normal y discapacitados), 4 m (motos) |
  | Fondo permitido | de 1 a 6 m |
  | Ancho usual de un cajón, para proponer cuántos caben | 2.5 m normal, 3.8 m discapacitados, 1.2 m motos |
  | Ancho inicial de un andador | 3 m |
  | Distancia de pegado | 2 m |
  | Altura de una jardinera | 0.4 m |
  | Tope de árboles por campus | 1,500 |

- **Lo que no se elimina desde el editor:** el terreno, los edificios y los espacios (todo elemento con `building_id`). Eliminar un estacionamiento elimina sus filas de cajones.
- **Presupuesto del Inicio:** el JSON publicado crece a lo sumo unos 5 KB comprimido con los árboles de hoy, y `main-*.js` a lo sumo unos 2 KB comprimido. El PR reporta los bytes antes y después.
- **Pruebas de navegador:**
  - en archivos de unos 150 s como máximo en CI, con lo común en `tests/Support/Facilities/MapEditorSupport.php`;
  - cada archivo nuevo anota su tiempo estimado en `tests/.pest/shards.json`, con `.github/scripts/merge-shard-timings.py`;
  - la cámara y los toques usan los ayudantes que ya existen (`$this->listen`, `__tap`, `mapEditorOnce`, `mapEditorCameraStill`).
- **Sin dependencias nuevas.** No se corre `migrate`, la carga inicial ni la sincronización contra la base `nexus` del usuario.
- **Reglas:** cada regla MP nueva o cambiada lleva una prueba que nombra su id y queda escrita en `docs/dominio/reglas-de-negocio.md`. Un cambio al modelo actualiza `docs/dominio/modelo-de-datos.md` (fila `map_elements`, L111).

## Review Focus

1. **Arrastrar una manija mientras el servidor contesta.** Si se arrastra una manija y llega una vista previa vieja (el `map-editor-preview` del cambio anterior), el punto no regresa a donde estaba: el visor ignora las vistas previas mientras arrastra y aplica la última al soltar. Prueba en la Task 6.
2. **Eliminar algo con cambios sin publicar.** Un elemento eliminado cuenta como cambio sin publicar hasta la siguiente publicación, y la publicación ya no lo trae. Prueba en la Task 2.
3. **Cerrar el formulario a medio dibujo.** Al cancelar o cambiar de pestaña con puntos dibujados sin guardar, las manijas y la vista previa desaparecen y un toque ya no agrega puntos. Prueba en la Task 6.
4. **Volver a correr la carga inicial después de eliminar árboles.** Si el campus ya tuvo árboles alguna vez, aunque estén eliminados, la carga no los vuelve a crear. Prueba en la Task 12.
5. **Un toque en la pestaña Árboles sobre un edificio o fuera del terreno.** No crea nada y avisa por qué, sin error de servidor. Prueba en la Task 14.

---

## Etapa 1 — Eliminar, espacios por edificio y fondos de cajón

### Task 1: Fondos propuestos de 6 m y 4 m (MP-10)

**Modelo:** haiku.

**Files:**
- Modify: `app/Modules/Facilities/Livewire/Concerns/EditsMapStallRows.php` (L19–20 docblock, L70 `'depth' => 5`, L89 `fn ($stall) => $stall === 'motorcycle' ? 2.2 : 5`)
- Modify: `docs/dominio/reglas-de-negocio.md` L796 (MP-10: «el fondo de una fila nace de 5 m (2.2 m en una de motos)»)
- Modify: `DESIGN.md` L899 («fondo 5; Motos 2.2»)
- Test: `tests/Feature/Facilities/MapElementFormTest.php`, bloque de Estacionamientos

- [ ] **Step 1:** Cambia en las pruebas que ya fijan el fondo propuesto los valores esperados a 6 (alta y tipo normal o discapacitados) y 4 (motos). Busca con `grep -rn "2.2\|'depth' => 5\|depth.*5" tests/Feature/Facilities/MapElementFormTest.php tests/Browser/Facilities/MapEditorStallsTest.php`. Si no hay una prueba que cambie de tipo y lea el fondo, agrega `it('MP-10: elegir el tipo propone su fondo: 6 m autos y discapacitados, 4 m motos')`: el formulario en alta tiene `form.depth` = 6; `set('form.stall', 'motorcycle')` da 4; `set('form.stall', 'accessible')` da 6.
- [ ] **Step 2:** Corre `tests/Feature/Facilities/MapElementFormTest.php`. Esperado: FALLA con 5 o 2.2.
- [ ] **Step 3:** Pon 6 en L70, y en L89 `$stall === 'motorcycle' ? 4 : 6`. Actualiza el docblock, MP-10 («nace de 6 m (4 m en una de motos)») y DESIGN.md.
- [ ] **Step 4:** Corre `tests/Feature/Facilities` y `tests/Browser/Facilities/MapEditorStallsTest.php` (con build). Esperado: PASA.
- [ ] **Step 5:** Commit: `fix(facilities): propose 6 m stalls for cars and 4 m for motorcycles (MP-10)`.

### Task 2: Eliminar un elemento (MP-07)

**Modelo:** sonnet.

**Files:**
- Create: `app/Modules/Facilities/Actions/DeleteMapElement.php`
- Create: `app/Modules/Facilities/Events/MapElementDeleted.php` (igual que `MapElementUpdated`: `ShouldDispatchAfterCommit`, `Dispatchable`, `SerializesModels`, `__construct(public MapElement $element)`)
- Modify: `app/Modules/Facilities/Enums/MapElementKind.php`, con `deletable(?string $buildingId): bool`
- Modify: `app/Modules/Facilities/Policies/MapElementPolicy.php`, con `delete(User $user, MapElement $element): bool`, igual que `update`
- Modify: `app/Modules/Facilities/Queries/MapElementQuery.php`, en `unpublishedCount()` (L328)
- Modify: `docs/dominio/reglas-de-negocio.md` L793 (MP-07), con el texto de la tabla 6.2 del spec
- Test: `tests/Feature/Facilities/MapElementActionsTest.php`, `tests/Feature/Facilities/MapElementPolicyTest.php`, `tests/Feature/Facilities/MapPublicationTest.php`

**Interfaces:**
- Produces:
  - `DeleteMapElement::handle(MapElement $element): int`, que devuelve cuántos elementos eliminó (1, o 1 más sus filas);
  - `MapElementKind::deletable(?string $buildingId): bool`;
  - `MapElementPolicy::delete(User, MapElement): bool`;
  - el evento `MapElementDeleted`.

- [ ] **Step 1: Pruebas que fallan** en `MapElementActionsTest.php`:
  - `it('MP-07: eliminar un andador lo saca del borrador y de la bitácora queda «Eliminó del mapa»')`:
    - `MapElement::factory()->walkway()` y luego `handle()`;
    - `$walkway->fresh()` es null y `MapElement::withTrashed()->find($id)->trashed()` es true;
    - hay una actividad con event `deleted` y una description que empieza con «Eliminó del mapa:»;
    - `app(MapElementQuery::class)->draft($campusId)` no lo trae.
  - `it('MP-07: eliminar un estacionamiento elimina sus filas de cajones')`: un `parking()` con dos `stallRow($parking)` da `handle()` = 3, con las tres filas trashed.
  - `it('MP-07: el terreno, un edificio y un espacio no se eliminan')`: para `terrain()`, `building()` y `space($building, 1)`, `handle()` lanza `ValidationException` en la llave `element` y nada queda trashed.
  - `it('MP-07: eliminar cuenta como cambio sin publicar')`:
    - publica con `PublishCampusMap`, luego `unpublishedCount()` = 0;
    - elimina un andador, luego `unpublishedCount()` = 1;
    - publica otra vez: la publicación nueva no trae el andador.
- [ ] **Step 2:** En `MapElementPolicyTest.php`: `it('solo quien tiene facilities.map.edit elimina un elemento del mapa')`, con el patrón de las pruebas de `update`, más el caso negativo.
- [ ] **Step 3:** Corre las tres pruebas de feature. Esperado: FALLA (la clase no existe).
- [ ] **Step 4: Implementa `MapElementKind::deletable(?string $buildingId): bool`.** Es falso para Terrain y Building, y para cualquier tipo con `$buildingId !== null`.
- [ ] **Step 5: Implementa `DeleteMapElement::handle`**, con la forma de `UpdateMapElement`:
  - transacción y candado del campus;
  - si `! $element->kind->deletable($element->building_id)`, `ValidationException::withMessages(['element' => 'Este elemento no se elimina desde el editor; se oculta.'])`;
  - si es Parking, elimina también sus `children()` de kind StallRow;
  - `delete()` (soft delete) de cada uno;
  - por cada elemento, una actividad `ActivityEvent::Deleted` con «Eliminó del mapa: {label}»;
  - `MapElementDeleted::dispatch($element)`.
- [ ] **Step 6: `unpublishedCount()`** cuenta además, con `withTrashed()`, los elementos con `deleted_at > $since`. Sin publicación viva, los eliminados no cuentan.
- [ ] **Step 7:** Corre `tests/Feature/Facilities`. Esperado: PASA.
- [ ] **Step 8:** Actualiza MP-07. Commit: `feat(facilities): delete map elements, cascading a parking to its stall rows (MP-07)`.

### Task 3: Botón «Eliminar» en el formulario

**Modelo:** sonnet.

**Files:**
- Modify: `app/Modules/Facilities/Livewire/components/map-element-form/map-element-form.php` (método `deleteElement()`, propiedad `#[Locked] public bool $deletable`)
- Modify: `app/Modules/Facilities/Livewire/components/map-element-form/map-element-form.blade.php` (L26, junto a «Ocultar del mapa»)
- Test: `tests/Feature/Facilities/MapElementFormTest.php`, `tests/Feature/Facilities/MapEditorPageTest.php`

**Interfaces:**
- Consumes: `DeleteMapElement::handle`, `MapElementKind::deletable`, `MapElementPolicy::delete`.
- Produces: `deleteElement(): void` en el formulario, que al terminar llama a `finish()`. `finish()` ya despacha `map-element-saved` y `map-editor-reload`.

- [ ] **Step 1: Pruebas que fallan** en `MapElementFormTest.php`:
  - `it('el formulario de un andador ofrece Eliminar; el de un edificio, no')`: con `assertSee('Eliminar')` y `assertDontSee('Eliminar')`, y el `data-testid="map-element-delete"`.
  - `it('Eliminar un andador desde el formulario lo elimina y cierra el formulario')`: `call('deleteElement')` → `assertDispatched('map-element-saved')`, y el andador queda trashed.
  - `it('Eliminar un estacionamiento avisa cuántas filas se van con él')`: el modal muestra «y sus 2 filas de cajones».
- [ ] **Step 2:** Prueba negativa de alcance en `MapEditorPageTest.php`: un usuario sin el permiso no puede llamar a `deleteElement` (403 o `AuthorizationException`), con el patrón de las pruebas de L33 y L40.
- [ ] **Step 3:** Corre. Esperado: FALLA.
- [ ] **Step 4: Implementa.**
  - `deletable` se calcula al cargar con `kind->deletable(building_id)` y solo en una edición.
  - El botón «Eliminar», con `icon="o-trash"` y `class="btn-ghost text-error"`, abre un `x-modal`. El modal dice «¿Eliminar {label}? Se quita del mapa. El Inicio no cambia hasta publicar.» y, en un estacionamiento con filas, «Se eliminan también sus N filas de cajones.» Tiene dos botones: «Cancelar» y «Eliminar».
  - `deleteElement()` autoriza con `delete`, llama a la Action, y en una `ValidationException` usa `failWith()`.
- [ ] **Step 5:** Corre `tests/Feature/Facilities`. Esperado: PASA. Commit: `feat(facilities): offer Eliminar in the map element form`.

### Task 4: Espacios dentro de su edificio

**Modelo:** sonnet.

La pestaña Espacios deja de verse en la barra, pero su definición se queda: sigue siendo la vista de espacios de un edificio. Así se reusan `EditsMapSpaces`, sus filtros y el interior del visor.

**Files:**
- Modify: `app/Modules/Facilities/Enums/MapEditorTab.php`, con `inTabBar(): bool` (falso solo para Spaces)
- Modify: `app/Modules/Facilities/Livewire/pages/map-editor/map-editor.php` (`normalizeTab` L282, `with()`, nuevo `openBuildingSpaces(string $buildingId)` y `backToBuilding()`)
- Modify: `app/Modules/Facilities/Livewire/pages/map-editor/map-editor.blade.php` (barra de pestañas, L100–103 filtros de Espacios)
- Modify: `app/Modules/Facilities/Livewire/components/map-element-form/map-element-form.blade.php` (secciones del edificio)
- Modify: `DESIGN.md` L886–891
- Test: `tests/Feature/Facilities/MapEditorPageTest.php`, `tests/Browser/Facilities/MapEditorSpacesTest.php`

**Interfaces:**
- Produces:
  - `MapEditorTab::inTabBar(): bool`;
  - en la página, `openBuildingSpaces(string $buildingId): void`, que pone `tab=spaces`, `buildingFilter` = ese edificio y `floorFilter` = 1, y cierra el formulario;
  - en la página, `backToBuilding(): void`, que regresa a `tab=buildings` con el formulario de ese edificio abierto (`edit($buildingId)`).
- Consumes: nada de las tareas anteriores.

- [ ] **Step 1: Pruebas que fallan** en `MapEditorPageTest.php`:
  - `it('la barra de pestañas ya no muestra Espacios')`.
  - `it('el formulario de un edificio tiene las secciones Datos y Espacios')`: con `data-testid="map-building-sections"`.
  - `it('Espacios de un edificio lista solo sus espacios del piso elegido y ofrece Nuevo espacio')`:
    - `call('openBuildingSpaces', $building->id)`;
    - el `tab` es `spaces`, `buildingFilter` es el edificio y `floorFilter` es 1;
    - se ven los espacios del piso 1 de ese edificio y ninguno de otro;
    - aparece el botón de alta.
  - `it('Piso 1 | Piso 2 solo muestra los pisos que tiene el edificio')`: un edificio de 1 piso no ofrece Piso 2.
  - `it('«← Volver» regresa al formulario del edificio')`: `call('backToBuilding')` → tab `buildings`, `editingId` = el elemento del edificio.
  - `it('sin edificio elegido, tab=spaces abre Edificios')`: `->withQueryParams(['tab' => 'spaces'])` sin `buildingFilter` → `tab` = `buildings`.
- [ ] **Step 2:** Corre. Esperado: FALLA.
- [ ] **Step 3: Implementa.**
  - La barra itera `MapEditorTab::cases()` filtrando `inTabBar()`.
  - Con `tab=spaces` y un edificio, la pestaña Edificios se ve activa. La cabecera dice «← {nombre del edificio}» (`backToBuilding`), y el selector de edificio cambia por botones «Piso 1 | Piso 2» (`floorFilter`), solo hasta `attributes.floors` del edificio.
  - El formulario de un edificio en edición muestra arriba dos botones de sección: «Datos» (el formulario de siempre) y «Espacios», que despacha `open-building-spaces` con el id del elemento. La página lo escucha con `#[On('open-building-spaces')]` y llama a `openBuildingSpaces`.
  - En `normalizeTab`, si `tab=spaces` llega sin `buildingFilter`, pasa a `buildings`.
- [ ] **Step 4:** Corre `tests/Feature/Facilities`. Esperado: PASA.
- [ ] **Step 5:** Ajusta `tests/Browser/Facilities/MapEditorSpacesTest.php` para entrar por Edificios: abre el edificio, «Espacios», elige el piso, y sigue el mismo flujo que hoy (filtro, alta, interior abierto, punto leído en el piso 2). Haz el build y corre el archivo. Esperado: PASA.
- [ ] **Step 6:** Actualiza DESIGN.md. Commit: `feat(facilities): edit spaces inside their building in the map editor`.

## Etapa 2 — Motor de dibujo

### Task 5: El formulario recibe puntos dibujados y muestra medidas

**Modelo:** sonnet.

**Files:**
- Modify: `app/Modules/Facilities/Enums/MapElementKind.php`, con `isDrawn(): bool` (Walkway, StallRow, Green y Parking; Planter se suma en la Task 9)
- Modify: `app/Modules/Facilities/Rules/MapElementRules.php`, con `public const array STALL_WIDTHS = ['normal' => 2.5, 'accessible' => 3.8, 'motorcycle' => 1.2];`
- Modify: `app/Modules/Facilities/Livewire/components/map-element-form/map-element-form.php` (`drawn()`, `previewPoints()` L557, `measures` en `with()`)
- Modify: `app/Modules/Facilities/Livewire/Concerns/EditsMapStallRows.php` (`form.side` y `form.depth` pasan a `wire:model.live`, y se propone el número de cajones)
- Modify: `app/Modules/Facilities/Views/map-editor/fields/points.blade.php` y `fields/stall-row.blade.php`
- Test: `tests/Feature/Facilities/MapElementFormTest.php`

**Interfaces:**
- Produces:
  - **`drawn(array $points): void`.** `$points` es `list<array{0: float, 1: float}>` en metros. Rechaza (con `failWith` en `form.points`) lo que no sea una lista de pares numéricos o pase de `shape()->maxPoints()`. Convierte cada par con `MapProjection::toLatLng` y `MapCoordinate::format`, deja `form.points` y llama a `previewPoints()`.
  - **El detalle de `map-editor-preview`** gana campos: `{shape: string, points: list<[x,z]>, draw: bool, snap: bool, adding: bool, row?: {n: int, t: string, side: string, depth: float}}`.
    - `draw` = `kind()->isDrawn()`.
    - `snap` = el tipo es Walkway.
    - `adding` = es un alta y todavía no se cierra la forma. Lo apaga `finishDrawing()`, o una fila de cajones con 2 puntos.
    - `row` solo va en filas de cajones.
  - **`finishDrawing(): void`** (`adding` = false) y **`restartDrawing(): void`** (`form.points` = [] y `adding` = true).
  - **«Deshacer punto»** llama a `removePoint(count - 1)`, que ya existe.
  - **`measures`** en la vista: `{length?: float, area?: float, cellWidth?: float, cellWarning?: bool}`, en metros con 1 decimal. El largo es el de una línea o un segmento, el área la de un polígono, y el ancho de cajón el de una fila; `cellWarning` vale `ancho < 0.8 || ancho > 4`.
- Consumes: `MapElementRules::STALL_WIDTHS`.

- [ ] **Step 1: Pruebas que fallan:**
  - `it('drawn() convierte los metros dibujados en las coordenadas del formulario')`:
    - formulario de andador en alta y `call('drawn', [[10, 20], [30, 20]])`;
    - `form.points` tiene 2 cadenas que `MapCoordinate::parse` devuelve a ±0.01 m de esos metros (por `MapProjection::toMeters`);
    - `assertDispatched('map-editor-preview', fn ($n, $p) => $p['draw'] === true && $p['snap'] === true && count($p['points']) === 2)`.
  - `it('drawn() rechaza puntos que no son pares de números y más de 60')`.
  - `it('un edificio no se dibuja: su vista previa trae draw falso')`.
  - `it('las medidas: largo de un andador, área de un polígono y ancho de cajón con advertencia')`:
    - un andador de 0 a 30 m da «30.0 m»;
    - un cuadrado de 10 m da «100.0 m²»;
    - una fila de 25 m con 10 cajones da «2.5 m»;
    - con 30 cajones da 0.8 y sin advertencia; con 40 cajones da 0.6 y advertencia.
  - `it('al dibujar una fila de cajones se propone cuántos caben con el ancho usual')`:
    - fila normal de 25 m → 10;
    - discapacitados de 19 m → 5;
    - motos de 12 m → 10;
    - si el admin ya tecleó un número, `drawn()` no lo cambia.
  - `it('Terminar, Deshacer punto y Redibujar cambian adding y los puntos')`.
- [ ] **Step 2:** Corre. Esperado: FALLA.
- [ ] **Step 3: Implementa.**
  - Los botones «Terminar», «Deshacer punto» y «Redibujar» van en `fields/points.blade.php`, solo cuando `kind()->isDrawn()`, con `data-testid` `map-draw-finish`, `map-draw-undo` y `map-draw-restart`.
  - Las medidas van bajo los puntos, con `data-testid="map-draw-measures"` y el color `text-warning` cuando `cellWarning`.
  - **El número de cajones propuesto** es `max(1, floor(largo / STALL_WIDTHS[tipo]))`. Solo se aplica mientras el admin no haya editado `form.count`: una bandera `#[Locked] public bool $countTouched`, que se enciende en `updatedForm` con la llave `count`.
- [ ] **Step 4:** Corre `tests/Feature/Facilities`. Esperado: PASA. Commit: `feat(facilities): let the map element form take drawn points and show measures`.

### Task 6: Motor de dibujo en el visor

**Modelo:** fable.

**Files:**
- Create: `resources/js/ubicatec/draw.js`
- Modify: `resources/js/ubicatec/edit.js` (lo carga con `import('./draw.js')` la primera vez que una vista previa trae `draw: true`; reenvía los eventos de puntero, de teclado y de vista previa)
- Modify: `resources/js/ubicatec/app.js` L347–349 (deja que `ED` vea `pointerdown`, `pointermove` y `pointerup` antes de la lógica de toque, y no toca si el motor lo consumió) y L381 (Supr y Ctrl+Z van al motor cuando el modo edición está encendido)
- Modify: `app/Modules/Facilities/Livewire/components/map-element-form/map-element-form.blade.php` (Alpine: `x-on:map-points-drawn.window="$wire.drawn($event.detail.points)"`; los botones despachan `map-draw-command`)
- Modify: `resources/css/ubicatec.css` (`.ut-editor`: el aviso de 3D y las etiquetas de medida, con los tokens de DESIGN.md)
- Create: `tests/Browser/Facilities/MapEditorDrawTest.php`
- Modify: `tests/Support/Facilities/MapEditorSupport.php` (`__drag(fromX, fromZ, toX, toZ)`: pointerdown, varios pointermove y pointerup en `UbicaTec.screenOf`)
- Modify: `tests/.pest/shards.json`

**Interfaces:**
- Consumes:
  - el detalle de `map-editor-preview` de la Task 5;
  - del visor: `THREE`, `camera`, `controls`, `ray`, `setView`, `S.view` y `screenOf`, que `edit.js` ya recibe o publica.
- Produces:
  - `export default function draw(ctx)` en `draw.js`. Devuelve `{preview(detail), pointerDown(e): bool, pointerMove(e): bool, pointerUp(e): bool, tap(point): bool, key(e): bool, command(name), reset()}`, donde `true` significa que el motor consumió el evento.
  - Evento de ventana `map-points-drawn`, con `{points: list<[x, z]>}` en metros con 2 decimales. Lo emite después de cada cambio terminado: agregar, soltar un arrastre, insertar, borrar o deshacer.
  - Evento de ventana `map-draw-command`, con `{name: 'finish' | 'undo' | 'restart'}`. Lo emite el formulario y lo escucha el visor.
  - La sonda `window.UbicaTec.drawState()`, que devuelve `{active: bool, adding: bool, points: number, handles: number, view: '2d' | '3d'}`.

Comportamiento (spec §6.3):
- **Al encenderse:** con `draw: true`, el motor pasa a `setView('2d')`.
- **En 3D** esconde las manijas, un toque no agrega puntos y el visor muestra el aviso «Cambia a la vista de arriba para dibujar» (`data-testid` en el DOM del visor).
- **Agregar puntos:** con `adding`, un toque agrega un punto al final.
  - En un polígono, tocar a 1.5 m o menos de su primer punto lo cierra, como «Terminar».
  - Una línea también termina con doble toque: dos toques a menos de 400 ms y a menos de 1 m uno del otro. El segundo toque no agrega punto.
  - Un segmento se cierra solo al segundo punto.
- **Arrastrar:**
  - `pointerdown` sobre una manija (rayo contra sus mallas) apaga `controls.enabled` y toma el puntero.
  - `pointermove` mueve la manija sobre el plano del suelo, o a la altura del piso abierto si hay un interior.
  - `pointerup` emite `map-points-drawn` y prende `controls.enabled`.
  - Mientras arrastra ignora las vistas previas; al soltar aplica la última.
- **Insertar y borrar puntos:** en el centro de cada lado hay una manija chica; arrastrarla inserta un punto ahí. Una manija tocada queda elegida, y Supr la borra si quedan al menos `minPoints`.
- **Teclado:** Ctrl+Z quita el último punto.
- **Etiquetas de medida:** el largo de cada tramo, como etiquetas del DOM sobre el visor, colocadas con `screenOf` en el centro de cada lado y redibujadas al mover la cámara.
- **Al apagarse:** sin formulario, o con una vista previa sin `draw`, `reset()` quita las manijas, las etiquetas y el aviso.
- **`map-point-picked`:** mientras se dibuja, el visor no lo emite.

- [ ] **Step 1: Pruebas que fallan** en `MapEditorDrawTest.php`, con `beforeEach(mapEditorWorld())`:
  - `it('dibujar un área verde tocando cuatro puntos llena sus coordenadas')`:
    - pestaña Áreas, «Nueva área», tipo área verde;
    - cuatro `__tap` dentro del terreno y «Terminar»;
    - el formulario tiene 4 renglones de coordenadas;
    - `UbicaTec.drawState()` da `{active: true, adding: false, points: 4}`;
    - «Guardar» deja un elemento `green` con 4 puntos.
  - `it('arrastrar una manija cambia esa coordenada del formulario')`: abre el área recién creada, `__drag` del punto 1 a 5 m al este, y el renglón 1 cambia; los demás, no.
  - `it('arrastrar la manija del centro de un lado inserta un punto')`: de 4 a 5 puntos.
  - `it('en 3D no se dibuja y el visor lo dice')`: botón 3D; un `__tap` no agrega puntos; se ve el aviso.
  - `it('un doble toque termina un andador')`: pestaña Andadores, «Nuevo andador», tres toques y un doble toque sobre el tercero → `drawState()` da `{adding: false, points: 3}`.
  - `it('cerrar el formulario a medio dibujo quita las manijas')`: tras 2 toques, «Cancelar»; `drawState().active` es false, y un toque ya no cambia nada.
  - `it('una vista previa vieja no regresa la manija que se arrastra')`:
    - durante un `__drag` se despacha a mano un `map-editor-preview` con los puntos anteriores;
    - al soltar, la coordenada es la del arrastre.
- [ ] **Step 2:** Build y corre `MapEditorDrawTest.php`. Esperado: FALLA.
- [ ] **Step 3:** Implementa `draw.js` y su cableado en `edit.js`, `app.js` y el formulario.
- [ ] **Step 4:** Build y corre `MapEditorDrawTest.php` más los archivos `tests/Browser/Facilities/MapEditor*Test.php`. Esperado: PASA.
- [ ] **Step 5:** Corre `tests/Browser/Scheduling/CampusMapTest.php` y anota el tamaño de `main-*.js` contra el de antes. Esperado: sin cambio en `main-*.js` (todo el dibujo vive en `edit-*.js` y `draw-*.js`).
- [ ] **Step 6:** Anota en `tests/.pest/shards.json` el tiempo del archivo nuevo. Commit: `feat(facilities): draw map elements on the viewer in the top view`.

### Task 7: Pegado de andadores

**Modelo:** fable.

**Files:**
- Modify: `resources/js/ubicatec/draw.js`
- Test: `tests/Browser/Facilities/MapEditorDrawTest.php`, o un archivo propio si el anterior pasa de 150 s

**Interfaces:**
- Consumes:
  - `snap: true` del detalle de vista previa;
  - `D.WALKS` (`{w, p, eid}`) y `D.DOORS` (`{c, eid}`), que el visor del editor ya tiene;
  - el id del elemento abierto (`selected` de `enableEdit`).
- Produces: la sonda `UbicaTec.drawState()` suma `snapped: null | 'vertex' | 'segment' | 'entrance'`, el último pegado.

Comportamiento (spec §6.3):
- Un punto tocado o soltado a 2 m o menos de un vértice de otro andador, de un tramo de otro andador o de una entrada se pega al más cercano de ellos.
- El orden es vértice, luego tramo, luego entrada: un vértice a 2 m gana aunque un tramo quede más cerca.
- El andador abierto no cuenta como «otro».
- Con `e.altKey` no se pega.
- Mientras arrastra, una marca en el punto de pegado.

- [ ] **Step 1: Pruebas que fallan:**
  - `it('un punto a 1.5 m del vértice de otro andador se pega a ese vértice')`:
    - un andador existente de [0,0] a [20,0] (factory);
    - un andador nuevo con un toque en [21.2, 0.8] y otro en [40, 0];
    - el primer punto del formulario es exactamente [20, 0] en metros, a ±0.01;
    - `snapped` es `'vertex'`.
  - `it('a 1.5 m de la mitad de un tramo se pega al tramo')`: [10, 1.5] → [10, 0], `'segment'`.
  - `it('a 1.5 m de una entrada se pega a la entrada')`.
  - `it('con Alt no se pega')`.
  - `it('a más de 2 m no se pega')`: [10, 2.5] se queda.
- [ ] **Step 2:** Build y corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa, en `draw.js`, `snapPoint([x, z], {walks, doors, exceptId}): {p: [x, z], kind: string | null}`.
- [ ] **Step 4:** Build y corre. Esperado: PASA. Commit: `feat(facilities): snap drawn walkway points to walkways and entrances`.

### Task 8: Vista previa de cajones en el editor

**Modelo:** sonnet.

**Files:**
- Modify: `resources/js/ubicatec/edit.js` (con `row` en la vista previa, importa `./stalls.js` y dibuja esa fila con `stallStrips` o `draw`)
- Test: `tests/Browser/Facilities/MapEditorStallsTest.php`

**Interfaces:**
- Consumes: `row: {n, t, side, depth}` de la vista previa (Task 5), y `stallStrips({a, b, n, t, side, depth})` y `draw({THREE, rows, parent, mergeGeoms, line, y})` de `stalls.js`.
- Produces: la sonda `UbicaTec.drawState()` suma `rowStalls: number`, los cajones dibujados en la vista previa.

- [ ] **Step 1: Pruebas que fallan:**
  - `it('al dibujar una fila se ven sus cajones al instante')`:
    - pestaña Estacionamientos, elige el estacionamiento y «Nueva fila»;
    - dos toques a 25 m de distancia;
    - `rowStalls` es 10.
  - `it('cambiar el lado redibuja los cajones del otro lado')`: la sonda de la malla de vista previa cambia el signo de su desplazamiento.
- [ ] **Step 2:** Build y corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa. La malla de vista previa se reemplaza en cada vista previa y se quita en `reset()`.
- [ ] **Step 4:** Build y corre `MapEditorStallsTest.php` y `MapEditorDrawTest.php`. Esperado: PASA. Commit: `feat(facilities): preview a stall row's stalls while drawing it`.

## Etapa 3 — Jardineras

### Task 9: Tipo jardinera y MP-14

**Modelo:** sonnet.

**Files:**
- Modify: `app/Modules/Facilities/Enums/MapElementKind.php`:
  - `case Planter = 'planter'`;
  - `label()` «Jardinera»;
  - `legacyCode()` null;
  - `shape()` Polygon (por omisión);
  - `isDrawn()` true.
- Modify: `app/Modules/Facilities/Enums/MapEditorTab.php` (Areas: `kinds()` suma Planter)
- Modify: `app/Modules/Facilities/Livewire/Concerns/EditsMapAreas.php` (`NEW_AREA_KINDS` suma Planter)
- Modify: `app/Modules/Facilities/Support/MapGeometry.php`, con `public static segmentsCross(array $a1, array $a2, array $b1, array $b2): bool` y `public static polygonsOverlap(array $p, array $q): bool`. Encimarse quiere decir que una esquina de uno cae dentro del otro, o que dos lados se cruzan.
- Modify: `app/Modules/Facilities/Rules/MapElementRules.php`, con el brazo Planter en el `match` de `check()`: `checkPlanter(array $meters, ?MapElement $terrain, array $buildings): array`. Los edificios activos del campus se pasan al checker por el camino que ya usa `checkContainer()`, o con una consulta en `check()`.
- Modify: `app/Modules/Facilities/Support/CampusMapPayload.php`, con la lista `pl`: `['p' => $points]`, o `['id' => …, 'p' => …]` con ids. La llave `pl` va en la carga inicial del arreglo (L28) y en el `match` de L35; `entry()` recibe su brazo.
- Modify: `resources/js/ubicatec/data.js` (`load()` mapea `M.pl` a `D.PLANTERS = [{poly, eid}]`)
- Modify: `docs/dominio/reglas-de-negocio.md` (MP-14, después de MP-13 en L799) y `docs/dominio/modelo-de-datos.md` L111 (los tipos)
- Test: `tests/Unit/Facilities/MapGeometryTest.php`, `tests/Unit/Facilities/MapElementKindTest.php`, `tests/Feature/Facilities/MapElementRulesTest.php`, `tests/Feature/Facilities/CampusMapPayloadTest.php`, `tests/Feature/Facilities/MapElementFormTest.php`

**Interfaces:**
- Produces: `MapElementKind::Planter`, `MapGeometry::segmentsCross`, `MapGeometry::polygonsOverlap`, la lista `pl` del JSON y `D.PLANTERS`.

- [ ] **Step 1: Pruebas que fallan.**
  - **Unit** de `polygonsOverlap`, con cuatro casos:
    - separados → false;
    - una esquina adentro → true;
    - en cruz sin esquinas adentro → true;
    - uno dentro del otro → true.
  - **Reglas:**
    - `it('MP-14: una jardinera va dentro del terreno, sin el margen de 100 m')`: una jardinera a 2 m fuera del contorno → error en `points`.
    - `it('MP-14: una jardinera no se encima con un edificio activo')`.
    - `it('MP-14: un edificio oculto no estorba a una jardinera')`.
  - **Payload:** `it('la publicación trae las jardineras en pl')`.
  - **Formulario:** `it('Áreas da de alta una jardinera y su vista previa trae draw')`.
- [ ] **Step 2:** Corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa. El error de MP-14 dice «Una jardinera va dentro del terreno y sin encimarse con un edificio.»
- [ ] **Step 4:** Corre `tests/Unit/Facilities` y `tests/Feature/Facilities`. Esperado: PASA. `CampusMapPayloadTest` L21 fija las llaves: súmale `pl` = []. La prueba del JSON idéntico (`ImportCampusMapTest` L25) sigue pasando, porque el mapa armado desde archivos trae `pl` vacía igual que la publicación.
- [ ] **Step 5:** Commit: `feat(facilities): add planters to the map (MP-14)`.

### Task 10: Jardineras en el Inicio y en las rutas

**Modelo:** fable.

**Files:**
- Modify: `resources/js/ubicatec/app.js`:
  - dibujo: después de las áreas verdes (L73), cada `D.PLANTERS` se extruye 0.4 m, con la tapa en `MT.pasto` y el borde en `MT.guarnicion`, todo en una sola malla combinada con `mergeGeoms`;
  - rutas: en la cuadrícula (L126–139), las celdas dentro de una jardinera quedan bloqueadas con `grid[k] = -2`, que no se confunde con un índice de edificio (> 0) ni con fuera del terreno (−1).
- Modify: `resources/js/ubicatec/edit.js`, para que `elementAt` en Áreas también elija jardineras, que son polígonos más chicos que el área que las contiene
- Modify: `tests/Browser/Scheduling/CampusMapTest.php`, o un archivo nuevo `CampusMapPlantersTest.php`
- Modify: `tests/.pest/shards.json`

**Interfaces:**
- Consumes: `D.PLANTERS` de la Task 9.
- Produces: la sonda `window.UbicaTec.planters()`, que devuelve `{count: number, blockedCells: number}`.

- [ ] **Step 1: Pruebas que fallan:**
  - `it('el Inicio dibuja una jardinera publicada y sus celdas no se caminan')`:
    - publica una jardinera de 6×3 m;
    - `planters().count` es 1 y `blockedCells` es mayor que 0.
  - `it('sin jardineras el Inicio no crea su malla')`.
  - `it('en Áreas, tocar una jardinera la elige')`: `UbicaTec.elementAt({x, z}, 'areas')` da el id de la jardinera.
- [ ] **Step 2:** Build y corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa.
- [ ] **Step 4:** Build y corre los archivos `tests/Browser/Scheduling/CampusMap*Test.php` y `tests/Browser/Facilities/MapEditor*Test.php`. Esperado: PASA. Anota el tamaño de `main-*.js` antes y después; el crecimiento entra en el presupuesto.
- [ ] **Step 5:** Commit: `feat(facilities): draw planters on the campus map and route around them`.

## Etapa 4 — Árboles

### Task 11: Capturar los árboles de hoy en `arboles.json`

**Modelo:** fable.

**Files:**
- Modify: `resources/js/ubicatec/app.js`. El bloque de árboles (L160–167) se parte en una función pura `seededTrees(): list<[x, z]>`, que devuelve las posiciones del sorteo de hoy en metros con 2 decimales y no dibuja nada, y en el dibujo, que la usa. La sonda `window.UbicaTec.seededTrees()` la devuelve.
- Create: `public/ubicatec/geo/arboles.json`, con `{"trees": [[x, z], …]}` en metros, como `accesos.json`
- Create: `tests/Browser/Scheduling/CampusMapTreesFileTest.php`

**Interfaces:**
- Produces: `public/ubicatec/geo/arboles.json` y `UbicaTec.seededTrees()`.

- [ ] **Step 1:** Prueba que falla: `it('arboles.json trae exactamente los árboles que hoy sortea el visor')`. Carga el Inicio con el mapa armado desde archivos (sin elementos en la base) y compara `UbicaTec.seededTrees()` contra el contenido del archivo, elemento por elemento, a ±0.01.
- [ ] **Step 2:** Build y corre. Esperado: FALLA (no existe el archivo).
- [ ] **Step 3:** Parte el bloque sin cambiar el orden de las llamadas al generador `rr()`, así que las posiciones salen idénticas. Genera el archivo una sola vez: escribe en la consola del navegador de la prueba `JSON.stringify({trees: UbicaTec.seededTrees()})` y guárdalo, por ejemplo con un `file_put_contents` temporal en la prueba, que **no** se commitea.
- [ ] **Step 4:** Build y corre la prueba nueva y `tests/Browser/Scheduling/CampusMapTest.php`. Esperado: PASA, con el mismo número de árboles que antes.
- [ ] **Step 5:** Commit: `feat(facilities): capture today's seeded campus trees in arboles.json`.

### Task 12: Tipo árbol, MP-15, JSON y carga inicial

**Modelo:** sonnet.

**Files:**
- Modify: `app/Modules/Facilities/Enums/MapElementKind.php`:
  - `case Tree = 'tree'`;
  - `label()` «Árbol»;
  - `legacyCode()` null;
  - `shape()` → `MapShape::Point`;
  - `isDrawn()` false, porque se coloca por toque en su pestaña.
- Modify: `app/Modules/Facilities/Rules/MapElementRules.php`:
  - `public const int MAX_TREES = 1500;`;
  - el brazo Tree en `check()`: dentro del contorno del terreno a 0.5 m, sin margen;
  - el tope se revisa en `CreateMapElement` dentro del candado.
  - Un árbol dentro de un edificio activo **no** es error de `check()`.
- Modify: `app/Modules/Facilities/Queries/MapElementQuery.php`:
  - `publishable()` (L188) deja fuera los árboles dentro de un edificio activo;
  - `treesInsideBuildings(string $campusId): list<string>`, con sus ids, para el editor.
- Modify: `app/Modules/Facilities/Actions/CreateMapElement.php` (el tope de MP-15, con un error en `points`: «El campus ya tiene 1,500 árboles.»)
- Modify: `app/Modules/Facilities/Support/CampusMapPayload.php`:
  - `VERSION = 2`;
  - la lista `tr`: `[x, z]`, o `['id' => …, 'p' => [x, z]]` con ids.
- Modify: `app/Modules/Facilities/Support/LegacyCampusMap.php`: `GEO_FILES` suma `arboles.json` (eso cambia `signature()`, que es lo correcto); `elements()` agrega un `MapElementData` Tree por cada árbol, con llave `tree-N` y el punto convertido con `toLatLng`.
- Modify: `app/Modules/Facilities/Actions/ImportCampusMap.php`: crea los Tree del archivo solo si el campus nunca tuvo árboles (`MapElement::withTrashed()->where('kind', 'tree')->doesntExist()`), y cuenta los creados.
- Modify: `resources/js/ubicatec/data.js` (`M.tr` → `D.TREES = [{p: [x, z], eid?}]`; sin `M.tr`, es decir `v < 2`, `D.TREES = null`)
- Modify: `docs/dominio/reglas-de-negocio.md` (MP-15, y la excepción en MP-12) y `docs/dominio/modelo-de-datos.md`
- Test: `tests/Feature/Facilities/MapElementRulesTest.php`, `ImportCampusMapTest.php`, `CampusMapPayloadTest.php`, `MapPublicationTest.php`, `LegacyCampusMapTest.php`

**Interfaces:**
- Produces: `MapElementKind::Tree`, `MapElementRules::MAX_TREES`, `MapElementQuery::treesInsideBuildings(string $campusId): list<string>`, la lista `tr` del JSON v2 y `D.TREES`.

- [ ] **Step 1: Pruebas que fallan.**
  - `it('MP-15: un árbol va dentro del terreno, sin el margen de 100 m')`.
  - `it('MP-15: el campus tiene a lo sumo 1,500 árboles')`: con 1,500 creados, el siguiente `CreateMapElement` falla en `points`. Usa `insert()` masivo para no tardar.
  - `it('MP-15: un árbol dentro de un edificio activo no impide publicar y se queda fuera')`: `PublishCampusMap` no lanza, la publicación no trae el árbol y `treesInsideBuildings()` trae su id.
  - `ImportCampusMapTest`:
    - L25 sigue fijando el JSON idéntico, ahora con árboles;
    - los 964 pasan a `964 + N`, con N = `count(json_decode(file_get_contents(public_path('ubicatec/geo/arboles.json')), true)['trees'])`, también en `skipped` (L57);
    - `it('la carga inicial no vuelve a crear árboles si el campus ya tuvo, aunque estén eliminados')`.
  - `CampusMapPayloadTest` L21: `v` = 2, con la llave `tr`.
- [ ] **Step 2:** Corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa.
- [ ] **Step 4:** Corre `tests/Feature/Facilities` y `tests/Unit/Facilities`. Esperado: PASA. Commit: `feat(facilities): add trees to the map data, its publication and the initial load (MP-15)`.

### Task 13: Árboles como datos en el Inicio

**Modelo:** fable.

**Files:**
- Modify: `resources/js/ubicatec/app.js`:
  - con `D.TREES` distinto de null, dibuja cada árbol en su punto con el `InstancedMesh` de hoy;
  - escala `0.7 + 0.7 * h(x, z)`, con `h` un hash fijo de las coordenadas en [0, 1); por ejemplo, la parte fraccionaria de `sin(x * 12.9898 + z * 78.233) * 43758.5453`;
  - y = 0 sobre el suelo, o 0.4 si cae en una jardinera de `D.PLANTERS`;
  - con `D.TREES === null` usa `seededTrees()`;
  - una lista vacía no dibuja árboles.
- Modify: `tests/Browser/Scheduling/CampusMapTest.php`, o un archivo de árboles

**Interfaces:**
- Consumes: `D.TREES` y `D.PLANTERS`, y `seededTrees()` de la Task 11.
- Produces: la sonda `window.UbicaTec.trees()`, que devuelve `{count: number, onPlanters: number, source: 'data' | 'seeded'}`.

- [ ] **Step 1: Pruebas que fallan:**
  - `it('el Inicio dibuja los árboles publicados en su lugar')`: 3 árboles publicados → `count` 3 y `source` `'data'`.
  - `it('un árbol sobre una jardinera se dibuja sobre ella')`: `onPlanters` es 1.
  - `it('sin árboles publicados no se sortean')`: lista vacía → `count` 0.
  - `it('una publicación de la versión 1, sin árboles, usa el sorteo')`: `source` `'seeded'`.
- [ ] **Step 2:** Build y corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa.
- [ ] **Step 4:** Build y corre `tests/Browser/Scheduling` y `CampusMapTreesFileTest.php`. Esperado: PASA. Mide el JSON publicado de la carga inicial (bytes con gzip) contra el de antes de la Task 9, y el tamaño de `main-*.js`. Los dos entran en el presupuesto.
- [ ] **Step 5:** Commit: `feat(facilities): draw the published trees on the campus map`.

### Task 14: Pestaña Árboles

**Modelo:** sonnet (Livewire), fable (lo del visor).

**Files:**
- Modify: `app/Modules/Facilities/Enums/MapEditorTab.php`:
  - `case Trees = 'trees'`;
  - `label()` «Árboles»;
  - `kinds()` [Tree];
  - `inTabBar()` true;
  - `newLabel()` null, porque el alta es por toque;
  - va en el lugar de Espacios en el orden de la barra.
- Create: `app/Modules/Facilities/Livewire/Concerns/PlacesMapTrees.php` (página): `addTree(float $x, float $z): void`, `moveTree(string $id, float $x, float $z): void`, `removeTree(string $id): void`
- Modify: `app/Modules/Facilities/Livewire/pages/map-editor/map-editor.php` y su blade:
  - con la pestaña Árboles no hay lista; se ven el conteo («N árboles»), la ayuda y, si los hay, «M árboles dentro de un edificio no se publican»;
  - el árbol elegido muestra «Quitar árbol».
- Modify: `resources/js/ubicatec/edit.js`:
  - pestaña `trees`: `elementAt` elige el árbol a 1.5 m o menos;
  - tocar suelo libre emite `map-tree-placed` con `{x, z}`;
  - arrastrar un árbol emite `map-tree-moved` con `{id, x, z}`;
  - Supr con un árbol elegido emite `map-tree-removed` con `{id}`;
  - los ids de `marked` (de `enableEdit`) se dibujan en rojo (`--color-error`).
- Modify: el `sync()` del blade de la página manda `marked` (`treesInsideBuildings`) en `enableEdit` cuando la pestaña es Árboles.
- Modify: `DESIGN.md`, sección «Editor del mapa» (L870–902): Árboles, jardineras, dibujo, Eliminar.
- Create: `tests/Browser/Facilities/MapEditorTreesTest.php`
- Modify: `tests/Feature/Facilities/MapEditorPageTest.php` y `tests/.pest/shards.json`

**Interfaces:**
- Consumes: `CreateMapElement`, `UpdateMapElement`, `DeleteMapElement`, `MapElementQuery::treesInsideBuildings`, `MapProjection::toLatLng` y `MapCoordinate::format`.
- Produces: los eventos de ventana `map-tree-placed`, `map-tree-moved` y `map-tree-removed`.

- [ ] **Step 1: Pruebas que fallan** (Livewire):
  - `it('Árboles: addTree crea un árbol en ese punto')`.
  - `it('Árboles: addTree dentro de un edificio o fuera del terreno no crea nada y avisa por qué')`: un toast con el mensaje de la regla, sin excepción.
  - `it('Árboles: moveTree y removeTree')`: `removeTree` elimina el árbol (trashed).
  - `it('Árboles: los árboles dentro de un edificio se cuentan y se mandan marcados')`.
  - Prueba negativa de alcance: sin el permiso, `addTree` → 403.
- [ ] **Step 2:** Navegador:
  - `it('tocar suelo libre en Árboles agrega un árbol y Supr lo quita')`;
  - `it('arrastrar un árbol lo mueve')`.
- [ ] **Step 3:** Corre. Esperado: FALLA.
- [ ] **Step 4:** Implementa.
- [ ] **Step 5:** Build y corre `tests/Feature/Facilities` y `tests/Browser/Facilities`. Esperado: PASA. Commit: `feat(facilities): place, move and remove trees in the map editor`.

### Task 15: Cierre

**Modelo:** sonnet.

**Files:**
- Modify: `docs/plan/fase-1-catalogos-importacion.md` L154: la fila 1.105 suma las subtareas de esta ronda, con el plan y el número del PR nuevo.
- Modify: `tests/.pest/shards.json`: los tiempos estimados de los archivos nuevos se reemplazan por los medidos en el CI, cuando haya artefactos.

- [ ] **Step 1:** Suite en paralelo (`--parallel`) de unit, feature y arch, la suite de navegador completa y Pint `--test` sobre toda la copia. Esperado: todo verde.
- [ ] **Step 2:** Actualiza el plan de la fase. Trae `develop` a la rama (`git merge --no-ff origin/develop`), corre la suite, sube y abre el PR a `develop`. El cuerpo lleva:
  - qué cambia;
  - los bytes del JSON y de `main-*.js` antes y después;
  - las decisiones del §11 del spec, para que el dueño las vea;
  - cómo probarlo con GPU: dibujar un andador pegado, una fila de cajones, una jardinera con un árbol encima, y eliminar un estacionamiento con filas.
- [ ] **Step 3:** Commit de los documentos: `docs(plan): mark the map editor's second round`.
