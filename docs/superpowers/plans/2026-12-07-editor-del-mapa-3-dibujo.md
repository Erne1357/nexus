# Editor del mapa, ronda 2 (dibujo, jardineras, árboles) — plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Dibujar sobre el mapa, en vista de arriba, andadores, filas de cajones, áreas verdes, estacionamientos, jardineras y árboles. Además, editar los espacios dentro de su edificio, eliminar elementos y sumar los tipos jardinera y árbol.

**Architecture:**
- El dibujo vive en `resources/js/ubicatec/draw.js`, un archivo del modo edición que carga `edit.js` y que el Inicio nunca descarga.
- **Mientras se dibuja, el visor es dueño de los puntos.** Manda la lista completa en metros al formulario Livewire (`drawn()`). El formulario la convierte a latitud y longitud, la guarda en sus campos y la valida y guarda por las Actions de siempre.
- Las vistas previas que contestan a un `drawn()` traen `echo` y el visor no toma sus puntos. Solo toma los de una vista previa sin `echo`: al abrir el formulario o al teclear una coordenada.
- Jardineras y árboles son tipos nuevos de `map_elements`, cada uno con su lista en el JSON publicado (v2), y el Inicio los dibuja desde ahí.

**Tech Stack:** Laravel 13, Livewire 4 MFC, MaryUI, Pest 5 (feature y browser), three.js (el que ya usa el visor), PostgreSQL 18.

**Spec:** `docs/superpowers/specs/2026-12-07-editor-del-mapa-dibujo-design.md`. Lo leen ejecutores y revisores junto con este plan.

## Global Constraints

- **Copia de trabajo:** `/home/deigol/repos/nexus/.worktrees/editor-mapa`, rama `riel/editor-mapa`. Nunca se toca `/home/deigol/repos/nexus`, que es de otra sesión. Los commits van a la rama; el PR nuevo va a `develop`.
- **Comandos:** cada comando `docker` va solo, sin `&&` (el sandbox lo bloquea).
  - Pruebas: `docker compose --project-directory /home/deigol/repos/nexus exec -T -w /app/.worktrees/editor-mapa -e DB_DATABASE=nexus_test_mapa app php artisan test --compact <rutas>`
  - Build: `docker compose --project-directory /home/deigol/repos/nexus exec -T -w /app/.worktrees/editor-mapa vite npx vite build`. Va antes de cualquier prueba de navegador si se tocó JS, CSS o Blade.
  - Pint: `docker compose --project-directory /home/deigol/repos/nexus exec -T -w /app/.worktrees/editor-mapa app ./vendor/bin/pint`
- **Convenciones de la ronda 1:**
  - Escrituras solo por Actions: transacción, candado del campus (`Campus::withTrashed()->lock('for no key update')`), bitácora (`activity()->performedOn()->event(ActivityEvent::…)->log(…)`) y un evento `ShouldDispatchAfterCommit`.
  - Lecturas por Queries; sin consultas en Blade.
  - `x-modal`, nunca `confirm()` (ADR-0023).
  - Permiso `facilities.map.edit` (MP-06).
  - `MapGeometry` se usa como instancia inyectada, no con métodos estáticos.
- **Idioma:** UI, documentación y descripciones de pruebas en español; código y commits en inglés (`feat(facilities): …`), con el pie de atribución de la sesión.
- **Valores del spec, tal cual:**
  - Fondo propuesto de un cajón: 6 m (normal y discapacitados) y 4 m (motos). Fondo permitido: de 1 a 6 m.
  - Ancho usual de un cajón para proponer cuántos caben: 2.5 m normal, 3.8 m discapacitados, 1.2 m motos.
  - Ancho permitido de un cajón (MP-10): de 0.8 a 4 m.
  - Ancho inicial de un andador: 3 m.
  - Pegado a 2 m.
  - Altura de una jardinera: 0.4 m.
  - Tope de 1,500 árboles por campus.
- **Qué se elimina:** no se eliminan desde el editor el terreno, los edificios ni los espacios (todo elemento con `building_id` que no sea entrada). Eliminar un estacionamiento elimina sus filas.
- **Precisión de las coordenadas:** `MapCoordinate::format` guarda 6 decimales, unos ±5 cm.
  - Las pruebas que leen coordenadas del formulario usan ±0.06 m y las áreas ±1 m².
  - Lo exacto (pegado, cajones propuestos) se prueba con los metros crudos o con la sonda `drawState()`.
- **Presupuesto del Inicio:**
  - El JSON publicado crece a lo sumo unos 5 KB comprimido con los árboles de hoy.
  - `main-*.js` crece a lo sumo unos 2 KB comprimido.
  - El PR reporta los bytes antes y después.
- **Pruebas de navegador:**
  - Archivos de 150 s como máximo en CI.
  - Lo común va en `tests/Support/Facilities/MapEditorSupport.php`.
  - Los tiempos nuevos van en `tests/.pest/shards.json` con `.github/scripts/merge-shard-timings.py`.
  - Los toques se hacen con los ayudantes que ya existen (`$this->listen`, `__tap`, `mapEditorOnce`, `mapEditorCameraStill`).
- **Prohibido:** dependencias nuevas, y correr `migrate`, la carga inicial o la sincronización contra la base `nexus` del usuario.
- **Reglas y modelo:**
  - Cada regla MP nueva o cambiada lleva una prueba que nombra su id y queda escrita en `docs/dominio/reglas-de-negocio.md`.
  - Un cambio al modelo actualiza `docs/dominio/modelo-de-datos.md` (fila `map_elements`, L111).

## Review Focus

1. **Arrastrar una manija mientras el servidor contesta.** Una vista previa con `echo` no mueve los puntos del visor. Una vista previa sin `echo` que llega a medio arrastre se aplica al soltar, salvo el punto arrastrado. Prueba en la Task 6.
2. **Eliminar algo con cambios sin publicar.** Cuenta como cambio sin publicar, y la publicación siguiente ya no lo trae. Prueba en la Task 2.
3. **Cerrar el formulario a medio dibujo.** Las manijas, la vista previa y las etiquetas desaparecen, y un toque ya no agrega puntos. Prueba en la Task 6.
4. **Volver a correr la carga inicial.** Si el campus tuvo árboles alguna vez, aunque estén eliminados, la carga no los recrea. Si solo crea árboles y hay publicación viva, no publica el borrador del admin. Pruebas en la Task 12.
5. **Un toque en Árboles sobre un edificio o fuera del terreno.** No crea nada, avisa por qué y no da error de servidor. Prueba en la Task 14.

---

## Etapa 1 — Eliminar, espacios por edificio y fondos de cajón

### Task 1: Fondos propuestos de 6 m y 4 m (MP-10)

**Modelo:** haiku.

**Files:**
- Modify: `app/Modules/Facilities/Livewire/Concerns/EditsMapStallRows.php`:
  - L19–20 (el docblock);
  - L70, `'depth' => 5`;
  - L89, `fn ($stall) => $stall === 'motorcycle' ? 2.2 : 5`.
- Modify: `docs/dominio/reglas-de-negocio.md` L796, MP-10, donde dice «nace de 5 m (2.2 m en una de motos)».
- Modify: `DESIGN.md` L899, donde dice «fondo 5; Motos 2.2».
- Test: `tests/Feature/Facilities/MapElementFormTest.php` y `tests/Browser/Facilities/MapEditorStallsTest.php`.

- [ ] **Step 1:** Encuentra las pruebas que fijan el fondo propuesto: `grep -rn "2\.2\|'depth' => 5\|depth.*5" tests/Feature/Facilities tests/Browser/Facilities`.
  - Cambia los valores esperados a 6 (alta, normal o discapacitados) y 4 (motos).
  - Si no hay una prueba que lea el fondo al cambiar de tipo, agrega `it('MP-10: elegir el tipo propone su fondo: 6 m autos y discapacitados, 4 m motos')`:
    - en alta, `form.depth` es 6;
    - `set('form.stall', 'motorcycle')` lo deja en 4;
    - `set('form.stall', 'accessible')` lo deja en 6.
- [ ] **Step 2:** Corre `tests/Feature/Facilities/MapElementFormTest.php`. Esperado: FALLA con 5 o 2.2.
- [ ] **Step 3:** Pon 6 en L70 y `$stall === 'motorcycle' ? 4 : 6` en L89. Actualiza el docblock, MP-10 («nace de 6 m (4 m en una de motos)») y DESIGN.md.
- [ ] **Step 4:** Corre `tests/Feature/Facilities`, haz el build y corre `MapEditorStallsTest.php`. Esperado: PASA.
- [ ] **Step 5:** Commit: `fix(facilities): propose 6 m stalls for cars and 4 m for motorcycles (MP-10)`.

### Task 2: Eliminar un elemento (MP-07)

**Modelo:** sonnet.

**Files:**
- Create: `app/Modules/Facilities/Actions/DeleteMapElement.php`.
- Create: `app/Modules/Facilities/Events/MapElementDeleted.php`, igual que `MapElementUpdated` con `__construct(public MapElement $element)`.
- Modify: `app/Modules/Facilities/Enums/MapElementKind.php`, nuevo `deletable(?string $buildingId): bool`.
- Modify: `app/Modules/Facilities/Policies/MapElementPolicy.php`, nuevo `delete(User $user, MapElement $element): bool`, igual que `update`.
- Modify: `app/Modules/Facilities/Queries/MapElementQuery.php`, `unpublishedCount()` (L328).
- Modify: `docs/dominio/reglas-de-negocio.md` L793, MP-07, con el texto de la tabla 6.2 del spec.
- Test: `tests/Feature/Facilities/MapElementActionsTest.php`, `MapElementPolicyTest.php` y `MapPublicationTest.php`.

**Interfaces:**
- Produces:
  - `DeleteMapElement::handle(MapElement $element): int`, que devuelve cuántos eliminó;
  - `MapElementKind::deletable(?string $buildingId): bool`;
  - `MapElementPolicy::delete(User, MapElement): bool`;
  - el evento `MapElementDeleted`.

- [ ] **Step 1: Pruebas que fallan**, en `MapElementActionsTest.php`:
  - `it('MP-07: eliminar un andador lo saca del borrador y deja «Eliminó del mapa» en la bitácora')`:
    - el andador sale de `walkway()` y luego `handle()`;
    - `MapElement::withTrashed()->find($id)->trashed()` es true;
    - hay una actividad con event `deleted` y una description que empieza «Eliminó del mapa:»;
    - `app(MapElementQuery::class)->draft($campusId)` ya no lo trae.
  - `it('MP-07: eliminar un estacionamiento elimina sus filas de cajones')`: `parking()` con dos `stallRow($parking)` da `handle()` = 3, y las tres quedan trashed.
  - `it('MP-07: una entrada se elimina')`: `entrance($building)` queda trashed.
  - `it('MP-07: el terreno, un edificio y un espacio no se eliminan')`:
    - con `terrain()`, `building()` y `space($building, 1)`, `handle()` lanza `ValidationException` en `element`;
    - nada queda trashed.
  - `it('MP-07: eliminar cuenta como cambio sin publicar')`:
    - publica con `PublishCampusMap`: `unpublishedCount()` = 0;
    - elimina un andador: `unpublishedCount()` = 1;
    - publica: la publicación nueva no lo trae.
- [ ] **Step 2:** En `MapElementPolicyTest.php`: `it('solo quien tiene facilities.map.edit elimina un elemento del mapa')`, con el patrón de las pruebas de `update`, incluido el caso negativo.
- [ ] **Step 3:** Corre las tres pruebas. Esperado: FALLA.
- [ ] **Step 4:** Implementa `deletable`. Devuelve false para Terrain y Building, true para Entrance y, para los demás, `$buildingId === null`.
- [ ] **Step 5:** Implementa `DeleteMapElement::handle` con la forma de `UpdateMapElement`:
  - Abre transacción y toma el candado del campus.
  - Si el elemento no es eliminable, lanza `ValidationException::withMessages(['element' => 'Este elemento no se elimina desde el editor; se oculta.'])`.
  - Si es un estacionamiento, también elimina sus `children()` de tipo StallRow.
  - Elimina cada elemento con `delete()` (soft delete).
  - Registra una actividad `ActivityEvent::Deleted` por elemento: «Eliminó del mapa: {label}».
  - Dispara `MapElementDeleted::dispatch($element)` del elemento principal.
- [ ] **Step 6:** `unpublishedCount()` suma, con `withTrashed()`, los elementos con `deleted_at > $since`. Si no hay publicación viva, los eliminados no cuentan.
- [ ] **Step 7:** Corre `tests/Feature/Facilities`. Esperado: PASA. Actualiza MP-07.
- [ ] **Step 8:** Commit: `feat(facilities): delete map elements, cascading a parking to its stall rows (MP-07)`.

### Task 3: Botón «Eliminar» en el formulario

**Modelo:** sonnet.

**Files:**
- Modify: `app/Modules/Facilities/Livewire/components/map-element-form/map-element-form.php`, con `deleteElement(): void`, `#[Locked] public bool $deletable` y `#[Locked] public int $rowCount`.
- Modify: `map-element-form.blade.php`, junto a «Ocultar del mapa» (L26).
- Test: `tests/Feature/Facilities/MapElementFormTest.php` y `MapEditorPageTest.php`.

**Interfaces:**
- Consumes: `DeleteMapElement::handle`, `MapElementKind::deletable` y `MapElementPolicy::delete`.
- Produces: `deleteElement()`, que termina con `finish()`. `finish()` ya despacha `map-element-saved` y `map-editor-reload`.

- [ ] **Step 1: Pruebas que fallan:**
  - `it('el formulario de un andador ofrece Eliminar; el de un edificio, no')`: `data-testid="map-element-delete"` presente y ausente.
  - `it('Eliminar un andador desde el formulario lo elimina y cierra el formulario')`: `call('deleteElement')` → `assertDispatched('map-element-saved')`, y el andador queda trashed.
  - `it('Eliminar un estacionamiento avisa cuántas filas se van con él')`: `assertSee('Se eliminan también sus 2 filas de cajones.')`.
  - En `MapEditorPageTest.php`, la prueba negativa de alcance: sin el permiso, `deleteElement` da 403, con el patrón de L33 y L40.
- [ ] **Step 2:** Corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa:
  - `deletable` y `rowCount` se calculan al cargar, solo en una edición.
  - El botón «Eliminar» (`icon="o-trash"`, `class="btn-ghost text-error"`) abre un `x-modal` con:
    - el texto «¿Eliminar {label}? Se quita del mapa. El Inicio no cambia hasta publicar.»;
    - si `rowCount > 0`, además «Se eliminan también sus {rowCount} filas de cajones.»;
    - los botones «Cancelar» y «Eliminar».
  - `deleteElement()` autoriza con `delete` y llama a la Action; una `ValidationException` se maneja con `failWith()`.
- [ ] **Step 4:** Corre `tests/Feature/Facilities`. Esperado: PASA.
- [ ] **Step 5:** Commit: `feat(facilities): offer Eliminar in the map element form`.

### Task 4: Espacios dentro de su edificio

**Modelo:** sonnet.

La pestaña Espacios sale de la barra, pero su definición se queda como la vista de espacios de un edificio. Así se reusan `EditsMapSpaces`, sus filtros y el interior del visor.

**Files:**
- Modify: `app/Modules/Facilities/Enums/MapEditorTab.php`, nuevo `inTabBar(): bool`, que es false solo para Spaces.
- Modify: `app/Modules/Facilities/Livewire/pages/map-editor/map-editor.php`:
  - `mount` y `updated`: la regla nueva de Spaces va **después** de `normalizeFilters()` (L93–94, L137–139);
  - métodos nuevos `openBuildingSpaces(string $elementId)` y `backToBuilding()`.
- Modify: `map-editor.blade.php`, la barra de pestañas y los filtros de Espacios (L100–103).
- Modify: `map-element-form.blade.php`, las secciones del edificio.
- Modify: `DESIGN.md` L886–891.
- Test, pruebas que se reescriben para el flujo nuevo:
  - `tests/Feature/Facilities/MapEditorPageTest.php`: L279, L290 y el bloque `describe('pestaña Espacios')` de L301–396;
  - `tests/Feature/Facilities/MapEditorPublishTest.php` L47;
  - `tests/Browser/Facilities/MapEditorPointsTest.php` L98–113;
  - `tests/Browser/Facilities/MapEditorSpacesTest.php`.

**Interfaces:**
- Produces:
  - `MapEditorTab::inTabBar(): bool`.
  - `openBuildingSpaces(string $elementId)`. Recibe el id del **elemento** edificio y lo valida con `editable()`. Pone `tab=spaces`, `buildingFilter` = su `building_id` (el del catálogo, como hoy) y `floorFilter` = 1, y cierra el formulario.
  - `backToBuilding()`. Lee `interiorId` (el elemento edificio) antes de reiniciar los filtros, pone `tab=buildings` y llama a `edit(interiorId)`.

- [ ] **Step 1: Pruebas que fallan**, en `MapEditorPageTest.php`:
  - `it('la barra de pestañas ya no muestra Espacios')`.
  - `it('el formulario de un edificio con catálogo tiene las secciones Datos y Espacios')`: `data-testid="map-building-sections"`; un edificio sin catálogo no muestra «Espacios».
  - `it('Espacios de un edificio lista solo sus espacios del piso elegido y ofrece Nuevo espacio')`:
    - después de `call('openBuildingSpaces', $buildingElement->id)`, se ve `tab=spaces`, `buildingFilter` = su `building_id` y `floorFilter` = 1;
    - aparecen solo sus espacios del piso 1 y el botón de alta.
  - `it('Piso 1 | Piso 2 solo muestra los pisos que tiene el edificio')`.
  - `it('«← Volver» regresa al formulario del edificio')`: `editingId` = el elemento edificio y `tab=buildings`.
  - `it('tab=spaces sin un edificio válido abre Edificios')`: tanto sin `buildingFilter` como con un id que no existe.
  - Reescribe al flujo nuevo las pruebas que hoy abren `tab=spaces` sin edificio o usan `map-filter-building` (ver Files).
- [ ] **Step 2:** Corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa:
  - La barra filtra `MapEditorTab::cases()` con `inTabBar()`.
  - Con `tab=spaces` y un edificio, se marca activa Edificios.
  - La cabecera dice «← {nombre del edificio}» y lleva a `backToBuilding`.
  - El selector de edificio se cambia por botones «Piso 1 | Piso 2» (`floorFilter`), hasta `attributes.floors` del edificio.
  - En edición, el formulario de un edificio con catálogo muestra dos botones arriba:
    - «Datos», con el formulario de siempre;
    - «Espacios», que despacha `open-building-spaces` con `elementId`. La página lo escucha con `#[On('open-building-spaces')]`.
- [ ] **Step 4:** Corre `tests/Feature/Facilities`. Esperado: PASA.
- [ ] **Step 5:** Haz el build y corre todos los archivos `tests/Browser/Facilities/MapEditor*Test.php`. `MapEditorSpacesTest` entra por Edificios (abrir el edificio, «Espacios», piso) y sigue el flujo de hoy: alta, interior abierto y punto leído en el piso 2. Esperado: PASA.
- [ ] **Step 6:** Actualiza DESIGN.md.
- [ ] **Step 7:** Commit: `feat(facilities): edit spaces inside their building in the map editor`.

## Etapa 2 — Motor de dibujo

### Task 5: El formulario: puntos dibujados, vista previa completa y medidas

**Modelo:** sonnet.

**Files:**
- Modify: `app/Modules/Facilities/Enums/MapElementKind.php`, nuevo `isDrawn(): bool`, true para Walkway, StallRow, Green y Parking. Planter se suma en la Task 9.
- Modify: `app/Modules/Facilities/Rules/MapElementRules.php`:
  - nuevas constantes `public const array STALL_WIDTHS = ['normal' => 2.5, 'accessible' => 3.8, 'motorcycle' => 1.2];`, `public const float MIN_STALL_WIDTH = 0.8;` y `public const float MAX_STALL_WIDTH = 4.0;`;
  - la regla de ancho de MP-10 (L398–401) usa esas dos constantes.
- Modify: `app/Modules/Facilities/Livewire/components/map-element-form/map-element-form.php`:
  - `drawn()` (nuevo);
  - `previewPoints()` (L557) y su llamada en `mount`;
  - `updatedForm` (L161);
  - `measures` en `with()`.
- Modify: `app/Modules/Facilities/Livewire/Concerns/EditsMapStallRows.php`: `form.side` y `form.depth` pasan a `wire:model.live`, y el número de cajones se propone solo.
- Modify: `app/Modules/Facilities/Views/map-editor/fields/points.blade.php` y `fields/stall-row.blade.php`.
- Test: `tests/Feature/Facilities/MapElementFormTest.php`.

**Interfaces:**
- **`drawn(array $points, bool $closed = false, int $seq = 0): void`**, donde `$points` es `list<array{0: float, 1: float}>` en metros.
  - Rechaza, con `failWith` en `form.points`, lo que no sea una lista de pares numéricos o pase de `shape()->maxPoints()`.
  - Por cada punto, si el renglón del mismo índice ya existe y su punto está a 0.06 m o menos, **conserva su texto**. Si no, escribe `MapCoordinate::format(MapProjection::toLatLng(x, z))`.
  - Deja exactamente esos renglones en `form.points`.
  - En una fila de cajones, si `countTouched` es false, propone el número con los metros **crudos** recibidos: `max(1, floor(largo / STALL_WIDTHS[tipo]))`.
  - Termina con `previewPoints(echo: $seq)`.
- **`previewPoints(?int $echo = null)`** despacha `map-editor-preview` con:

  ```
  {
    shape: string,
    points: list<[x, z]>,
    draw: bool,
    snap: bool,
    adding: bool,
    stay: true,
    echo?: int,
    row?: {n: int, t: string, side: string, depth: float}
  }
  ```

  - `draw` = `kind()->isDrawn()` y el elemento no tiene edificio, porque un estacionamiento interior no se dibuja.
  - Con `draw`, `points` trae **todos** los puntos legibles, aunque no alcancen el mínimo de la forma. Sin `draw`, se queda como hoy: vacío bajo el mínimo.
  - `snap`: el tipo es Walkway.
  - `adding`: es un alta (`elementId === null`).
  - `row`: solo en filas de cajones.
- **Cuándo se despacha:** en `mount`, y en `updatedForm` cuando cambian `points*`, `kind`, `count`, `stall`, `side` o `depth`. Cambiar el tipo de cajón vuelve a proponer el número si `countTouched` es false.
- **`#[Locked] public bool $countTouched`** se pone en true en `updatedForm` con la llave `count`.
- **`measures` en la vista**, todo en metros con 1 decimal:

  ```
  {length?: float, area?: float, cellWidth?: float, cellWarning?: bool}
  ```

  - Se calcula con los puntos del formulario.
  - `cellWarning` se prende fuera de `[MIN_STALL_WIDTH, MAX_STALL_WIDTH]`.
- **Botones** «Terminar», «Deshacer punto» y «Redibujar» (`data-testid`: `map-draw-finish`, `map-draw-undo`, `map-draw-restart`):
  - solo se ven cuando `draw` es true;
  - **solo despachan** el evento de ventana `map-draw-command` con `{name: 'finish' | 'undo' | 'restart'}`;
  - el visor cambia sus puntos y responde con `drawn()`.

- [ ] **Step 1: Pruebas que fallan:**
  - `it('drawn() convierte los metros dibujados en las coordenadas del formulario')`:
    - formulario de andador en alta, `call('drawn', [[10, 20], [30, 20]], false, 7)`;
    - `form.points` tiene 2 renglones que vuelven a ±0.06 m de esos metros;
    - se despacha `map-editor-preview` con `echo === 7`, `draw === true`, `snap === true` y `count($p['points']) === 2`.
  - `it('drawn() conserva el texto de un renglón que no se movió')`: un renglón tecleado con 8 decimales no cambia si su punto llega a menos de 0.06 m.
  - `it('drawn() rechaza lo que no son pares de números y más de 60 puntos')`.
  - `it('al abrir un área verde el formulario manda su vista previa con draw y adding falso')`: `assertDispatched` en `mount` con `stay === true`.
  - `it('un edificio y un estacionamiento interior no se dibujan: draw falso')`.
  - `it('con draw, la vista previa trae un solo punto aunque falten para la forma')`.
  - `it('las medidas: largo de un andador, área de un polígono y ancho de cajón con advertencia')`:
    - un andador de 0 a 30 m mide 30 ±0.1;
    - un cuadrado de 10 m mide 100 ±1 m²;
    - una fila de 25 m con 10 cajones da un ancho de 2.5 ±0.1;
    - con 40 cajones, `cellWarning` es true.
  - `it('al dibujar una fila de cajones se propone cuántos caben con el ancho usual')`:
    - con metros crudos: normal de 25 m → 10, discapacitados de 19 m → 5, motos de 12 m → 10;
    - si el admin ya tecleó un número, no se cambia.
  - `it('cambiar el lado o el tipo de una fila manda la vista previa con row')`: `row.side` y `row.t` cambian.
- [ ] **Step 2:** Corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa. Las medidas van bajo los puntos (`data-testid="map-draw-measures"`), en `text-warning` cuando hay advertencia.
- [ ] **Step 4:** Corre `tests/Feature/Facilities`. Esperado: PASA. El visor de hoy ignora los campos nuevos de la vista previa, así que las pruebas de navegador no cambian.
- [ ] **Step 5:** Commit: `feat(facilities): let the map element form take drawn points and show measures`.

### Task 6: Motor de dibujo en el visor

**Modelo:** fable.

**Files:**
- Create: `resources/js/ubicatec/draw.js`.
- Modify: `resources/js/ubicatec/edit.js`:
  - importa `./draw.js` la primera vez que una vista previa trae `draw: true`;
  - le pasa `{THREE, D, S, camera, controls, ray, setView, screenOf, rootEl, selected}`;
  - reenvía puntero, teclado, vistas previas y `map-draw-command`;
  - `preview()` (L37–53) respeta `stay` y no mueve la cámara;
  - el `preview(OUT.get(id))` interno al abrir un elemento no apaga el motor: solo una vista previa del formulario con `draw === false` lo apaga.
- Modify: `resources/js/ubicatec/app.js`:
  - L347–349: `pointerdown`, `pointermove` y `pointerup` pasan primero por `ED`; si `ED` devuelve true, no hay toque;
  - L381: con el modo edición encendido y **sin el foco en un campo** (la condición `ed` de esa línea), Supr y Ctrl+Z van al motor.
- Modify: `app/Modules/Facilities/Livewire/components/map-element-form/map-element-form.blade.php`, con Alpine `x-on:map-points-drawn.window="$wire.drawn($event.detail.points, $event.detail.closed, $event.detail.seq)"`.
- Modify: `resources/css/ubicatec.css` (dentro de `.ut-editor`): el aviso de 3D y las etiquetas de medida, con los tokens de DESIGN.md.
- Modify: `tests/Support/Facilities/MapEditorSupport.php`, con:
  - `__drag(fromX, fromZ, toX, toZ)`: pointerdown, 5 pointermove y pointerup en `UbicaTec.screenOf`;
  - `__key(key, ctrl = false)`.
- Create: `tests/Browser/Facilities/MapEditorDrawTest.php`, y si pasa de 150 s, `MapEditorDrawEditTest.php`.
- Modify: `tests/.pest/shards.json`.

**Interfaces:**
- Consumes: la vista previa y `drawn()` de la Task 5.
- Produces:
  - `export default function draw(ctx)` en `draw.js`. Devuelve:

    ```
    {preview(detail), pointerDown(e): bool, pointerMove(e): bool, pointerUp(e): bool,
     tap(point, e): bool, key(e): bool, command(name), reset()}
    ```

    Un `true` quiere decir que el motor consumió el evento.
  - El evento de ventana `map-points-drawn` con `{points: list<[x, z]>, closed: bool, seq: int}`:
    - los puntos van en metros con 2 decimales;
    - `seq` sube en cada emisión.
  - La sonda `window.UbicaTec.drawState()`:

    ```
    {active, adding, points, handles, selected, view: '2d' | '3d', seq}
    ```

Comportamiento (spec §6.3):

- **Encendido.** Una vista previa con `draw: true` enciende el motor, que hace `setView('2d')` y toma `points` y `adding` de esa vista previa.
- **Puntos de una vista previa.**
  - Con `echo`, el motor no toma sus `points`: solo toma `row` y las banderas.
  - Sin `echo`, que es tecleo o apertura, los reemplaza. Si llega a medio arrastre, se aplica al soltar, salvo el punto arrastrado.
- **3D.** En 3D se esconden manijas y etiquetas, un toque no agrega puntos y el visor muestra «Cambia a la vista de arriba para dibujar» (`data-testid="map-draw-3d"`).
- **Agregar puntos.** Con `adding`, un toque agrega un punto al final. Un toque a menos de 1 m del último punto nunca agrega un duplicado.
- **Cerrar:**
  - un polígono se cierra tocando a 1.5 m o menos de su primer punto, o con «Terminar»;
  - una línea se cierra con «Terminar» o con un doble toque: dos toques a menos de 400 ms y menos de 1 m;
  - un segmento se cierra solo en el segundo punto.
  
  Cerrar emite con `closed: true` y apaga `adding`.
- **Arrastrar una manija:**
  - `pointerdown` sobre una manija (rayo contra sus mallas) pone `controls.enabled = false` y toma el puntero con `setPointerCapture` dentro de un `try/catch`, porque los eventos sintéticos de las pruebas no tienen puntero activo;
  - `pointermove` mueve el punto sobre el suelo, o a la altura del piso abierto si hay un interior;
  - `pointerup` emite y vuelve a prender los controles.
- **Insertar y borrar puntos:**
  - en el centro de cada lado hay una manija chica, y arrastrarla inserta un punto ahí;
  - una manija tocada queda elegida;
  - Supr la borra si quedan al menos `minPoints`;
  - Ctrl+Z quita el último punto.
- **Comandos.** `map-draw-command`: `finish` cierra, `undo` quita el último y `restart` vacía y pone `adding = true`. Los tres emiten.
- **Etiquetas.** El largo de cada tramo va en etiquetas del DOM sobre el visor, en el centro de cada lado, colocadas con `screenOf`. Se mueven con la cámara.
- **Apagado.** Una vista previa del formulario con `draw: false`, o `disableEdit()`, llama a `reset()`, que quita manijas, etiquetas, aviso y vista previa.
- **Mientras dibuja,** el visor no emite `map-point-picked`.

- [ ] **Step 1: Pruebas que fallan**, con `beforeEach(mapEditorWorld())`:
  - `it('dibujar un área verde tocando cuatro puntos llena sus coordenadas')`:
    - en Áreas, «Nueva área», tipo área verde, cuatro `__tap` dentro del terreno y «Terminar»;
    - el formulario queda con 4 renglones;
    - `drawState()` da `{active: true, adding: false, points: 4}`;
    - «Guardar» deja un `green` con 4 puntos.
  - `it('tocar el primer punto cierra el polígono y el toque siguiente no agrega')`.
  - `it('un doble toque termina un andador')`: en Andadores, tres toques en puntos distintos y luego un toque a 0.5 m del tercero en menos de 400 ms → `{adding: false, points: 3}`.
  - `it('arrastrar una manija cambia solo esa coordenada del formulario')`:
    - abre un área ya guardada, arrastra el punto 1 a 5 m al este;
    - el renglón 1 cambia ±0.06 m y los demás no cambian de texto.
  - `it('arrastrar la manija del centro de un lado inserta un punto')`: de 4 a 5.
  - `it('Supr borra la manija elegida y Ctrl+Z quita el último punto')`.
  - `it('en 3D no se dibuja y el visor lo dice')`.
  - `it('volver a la lista a medio dibujo quita las manijas')`:
    - tras 2 toques, «Volver a la lista»;
    - `drawState().active` es false y un toque ya no cambia nada.
  - `it('una vista previa con echo no regresa la manija que se arrastra')`:
    - a medio `__drag` se despacha a mano un `map-editor-preview` con `echo` y los puntos viejos;
    - al soltar, el punto es el del arrastre.
  - `it('Supr en un campo de coordenadas no borra una manija')`.
- [ ] **Step 2:** Haz el build y corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa.
- [ ] **Step 4:** Haz el build y corre los archivos nuevos y todos los `tests/Browser/Facilities/MapEditor*Test.php`. Esperado: PASA, incluido `MapEditorTabsTest` L114, que pide que la cámara no se mueva con un toque.
- [ ] **Step 5:** Corre `tests/Browser/Scheduling/CampusMapTest.php`. Anota el tamaño de `main-*.js` antes y después: crece unos bytes por el reenvío de eventos, dentro del presupuesto. El motor vive en `draw-*.js`.
- [ ] **Step 6:** Actualiza `tests/.pest/shards.json`.
- [ ] **Step 7:** Commit: `feat(facilities): draw map elements on the viewer in the top view`.

### Task 7: Pegado de andadores

**Modelo:** fable.

**Files:**
- Modify: `resources/js/ubicatec/draw.js`.
- Test: `tests/Browser/Facilities/MapEditorDrawTest.php`, o un archivo propio si se pasa de 150 s.

**Interfaces:**
- Consumes:
  - `snap: true` de la vista previa;
  - `D.WALKS` (`{w, p, eid}`) y `D.DOORS` (`{c, eid}`) del borrador del editor;
  - `selected`, el id del elemento abierto.
- Produces:
  - `snapPoint([x, z], {walks, doors, exceptId, off}): {p: [x, z], kind: 'vertex' | 'segment' | 'entrance' | null}` en `draw.js`;
  - la sonda `drawState()` suma `snapped` (el último `kind`) y `lastPoint: [x, z]`, el último punto en metros sin redondear.

Comportamiento:
- Un punto tocado o soltado a 2 m o menos se pega, con este orden:
  1. un vértice de otro andador;
  2. si no hay vértice, un tramo de otro andador;
  3. si no hay tramo, una entrada.
- El andador abierto no cuenta.
- Con `e.altKey` (`off`) no se pega.
- Mientras se arrastra, una marca muestra el punto de pegado.

- [ ] **Step 1: Pruebas que fallan**, con un andador de factory de [0, 0] a [20, 0]:
  - `it('un punto a 1.5 m del vértice de otro andador se pega a ese vértice')`: un toque en [21.2, 0.8] → `lastPoint` [20, 0] ±0.001 y `snapped` `'vertex'`.
  - `it('a 1.5 m de la mitad de un tramo se pega al tramo')`: [10, 1.5] → [10, 0], `'segment'`.
  - `it('a 1.5 m de una entrada se pega a la entrada')`.
  - `it('con Alt no se pega')`.
  - `it('a más de 2 m no se pega')`: [10, 2.5] se queda.
  - `it('un andador pegado se guarda con el punto del otro andador')`: el renglón 1 del formulario queda a ±0.06 m de [20, 0], y «Guardar» crea el andador.
- [ ] **Step 2:** Haz el build y corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa.
- [ ] **Step 4:** Haz el build y corre. Esperado: PASA.
- [ ] **Step 5:** Commit: `feat(facilities): snap drawn walkway points to walkways and entrances`.

### Task 8: Vista previa de cajones en el editor

**Modelo:** sonnet.

**Files:**
- Modify: `resources/js/ubicatec/app.js` L562: el objeto que recibe `edit.js` suma `mergeGeoms` y el material de líneas que usa `stalls.js`.
- Modify: `resources/js/ubicatec/edit.js` y `draw.js`: con `row` en la vista previa, importan `./stalls.js` y dibujan esa fila con `draw({THREE, rows: [row con a/b], parent, mergeGeoms, line, y})`. La malla se reemplaza en cada vista previa y se quita en `reset()`.
- Test: `tests/Browser/Facilities/MapEditorStallsTest.php`.

**Interfaces:**
- Consumes:
  - `row` de la vista previa (Task 5);
  - `stallStrips` y `draw` de `stalls.js`.
- Produces: `drawState()` suma `rowStalls` (cajones dibujados) y `rowSide`.

- [ ] **Step 1: Pruebas que fallan:**
  - `it('al dibujar una fila se ven sus cajones al instante')`:
    - en Estacionamientos, elige el estacionamiento, «Nueva fila», y dos toques a 26 m;
    - `rowStalls` es igual a `form.count` (10).
  - `it('cambiar el lado redibuja los cajones del otro lado')`: `rowSide` cambia.
- [ ] **Step 2:** Haz el build y corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa.
- [ ] **Step 4:** Haz el build y corre `MapEditorStallsTest.php` y `MapEditorDrawTest.php`. Esperado: PASA.
- [ ] **Step 5:** Commit: `feat(facilities): preview a stall row's stalls while drawing it`.

## Etapa 3 — Jardineras

### Task 9: Tipo jardinera y MP-14

**Modelo:** sonnet.

**Files:**
- Modify: `app/Modules/Facilities/Enums/MapElementKind.php`: `case Planter = 'planter'`, con `label()` «Jardinera», `legacyCode()` null, forma Polygon e `isDrawn()` true.
- Modify: `app/Modules/Facilities/Enums/MapEditorTab.php`: Areas, en `kinds()`, suma Planter.
- Modify: `app/Modules/Facilities/Livewire/Concerns/EditsMapAreas.php`: `NEW_AREA_KINDS` suma Planter, y `areaHasName()` (L58) es false para Planter, igual que para el área verde.
- Modify: `app/Modules/Facilities/Database/Factories/MapElementFactory.php`, nuevo estado `planter()`.
- Modify: `app/Modules/Facilities/Support/MapGeometry.php`, nuevos métodos de instancia:
  - `segmentsCross(array $a1, array $a2, array $b1, array $b2): bool`;
  - `polygonsOverlap(array $p, array $q): bool`, true si una esquina de uno cae dentro del otro o si dos lados se cruzan.
- Modify: `app/Modules/Facilities/Rules/MapElementRules.php`:
  - `check()` suma un parámetro opcional al final: `array $buildingOutlines = []`, con los contornos en metros de los edificios activos del campus;
  - nuevo brazo Planter → `checkPlanter()`: cada esquina dentro del contorno del terreno, con 0.5 m de tolerancia (**en lugar** del margen de 100 m de MP-11), y sin encimarse con ningún contorno de `$buildingOutlines`.
- Modify: quienes llaman a `check()`/`ensure()`:
  - `CreateMapElement` y `UpdateMapElement`: con una jardinera, consultan los contornos de los edificios activos;
  - `MapElementQuery::violationsOf()`: los saca del mismo arreglo `publishable`.
- Modify: `app/Modules/Facilities/Support/CampusMapPayload.php`: lista `pl`, con la llave en la carga inicial (L28) y en el `match` (L35). `entry()` devuelve `['p' => $points]`, o `['id' => …, 'p' => …]` con ids.
- Modify: `resources/js/ubicatec/data.js`: `load()` → `D.PLANTERS = (M.pl || []).map(…)` como `{poly, eid}`.
- Modify: `docs/dominio/reglas-de-negocio.md` (MP-14, después de L799) y `docs/dominio/modelo-de-datos.md` L111.
- Test:
  - `tests/Unit/Facilities/MapGeometryTest.php` y `MapElementKindTest.php`;
  - `tests/Feature/Facilities/MapElementRulesTest.php`, `CampusMapPayloadTest.php` (L21 y el hash fijo de L61) y `MapElementFormTest.php`.

**Interfaces:**
- Produces:
  - `MapElementKind::Planter`;
  - `MapGeometry::segmentsCross` y `MapGeometry::polygonsOverlap`;
  - el parámetro `$buildingOutlines` de `check()`;
  - la lista `pl` y `D.PLANTERS`.

- [ ] **Step 1: Pruebas que fallan:**
  - Unit `polygonsOverlap`, cuatro casos: separados → false; una esquina adentro → true; en cruz sin esquinas adentro → true; uno dentro del otro → true.
  - Las tres de MP-14:
    - `it('MP-14: una jardinera va dentro del terreno, sin el margen de 100 m')`: a 2 m fuera da un error en `points`;
    - `it('MP-14: una jardinera no se encima con un edificio activo')`;
    - `it('MP-14: un edificio oculto no estorba a una jardinera')`.
  - `it('la publicación trae las jardineras en pl')`.
  - `it('Áreas da de alta una jardinera sin nombre y su vista previa trae draw')`.
- [ ] **Step 2:** Corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa. El mensaje de MP-14 es «Una jardinera va dentro del terreno y sin encimarse con un edificio.»
- [ ] **Step 4:** Corre `tests/Unit/Facilities` y `tests/Feature/Facilities`.
  - `CampusMapPayloadTest` L21 suma `pl` = [].
  - El hash fijo de L61 cambia porque la llave `pl` es nueva: pon el que salga y anótalo en el commit.
  - La prueba del JSON idéntico (`ImportCampusMapTest` L25) sigue pasando, porque los dos lados traen `pl` vacía.
  
  Esperado: PASA.
- [ ] **Step 5:** Commit: `feat(facilities): add planters to the map (MP-14)`.

### Task 10: Jardineras en el Inicio y en las rutas

**Modelo:** fable.

**Files:**
- Modify: `resources/js/ubicatec/app.js`:
  - **Dibujo.** Después de las áreas verdes (L73), cada `D.PLANTERS` se extruye a 0.4 m y se dibuja con dos mallas combinadas: la tapa en `MT.pasto` y el borde en `MT.guarnicion`. `mergeGeoms` no conserva grupos de material, por eso van dos.
  - **Rutas.** En la cuadrícula (L126–139), las celdas dentro de una jardinera quedan con `grid[k] = -2`.
  - **`los()`** (L156) trata `grid[k] > 0 || grid[k] === -2` como bloqueado.
- Modify: `resources/js/ubicatec/edit.js`:
  - `elementAt` en Áreas también elige jardineras; por área, la más chica gana;
  - las jardineras entran al mapa `OUT` (L66–68) para que su contorno se vea al abrirlas.
- Create: `tests/Browser/Scheduling/CampusMapPlantersTest.php`.
- Modify: `tests/.pest/shards.json`.

**Interfaces:**
- Consumes: `D.PLANTERS`.
- Produces: la sonda `window.UbicaTec.planters()` → `{count, blockedCells}`.

- [ ] **Step 1: Pruebas que fallan:**
  - `it('el Inicio dibuja una jardinera publicada y sus celdas no se caminan')`: una jardinera de 6×3 m → `count` 1 y `blockedCells` > 0.
  - `it('sin jardineras el Inicio no crea su malla')`.
  - `it('en Áreas, tocar una jardinera la elige')`: `UbicaTec.elementAt({x, z}, 'areas')` devuelve su id.
- [ ] **Step 2:** Haz el build y corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa.
- [ ] **Step 4:** Haz el build y corre `tests/Browser/Scheduling/CampusMap*Test.php` y `tests/Browser/Facilities/MapEditor*Test.php`. Esperado: PASA. Anota el tamaño de `main-*.js`.
- [ ] **Step 5:** Commit: `feat(facilities): draw planters on the campus map and route around them`.

## Etapa 4 — Árboles

### Task 11: Capturar los árboles de hoy en `arboles.json`

**Modelo:** fable.

**Files:**
- Modify: `resources/js/ubicatec/app.js`, el bloque de árboles (L160–167), partido en dos:
  - una función pura `seededTrees(): list<[x, z]>` con el sorteo de hoy, en metros con 2 decimales, sin dibujar;
  - el dibujo, que usa esa función.
  
  Se publica la sonda `window.UbicaTec.seededTrees()`. **El orden de las llamadas a `rr()` no cambia**, incluidas las que hace la escala. La escala se sigue sorteando en el mismo punto aunque `seededTrees()` no la devuelva.
- Create: `public/ubicatec/geo/arboles.json`, con `{"trees": [[x, z], …]}` en metros, como `accesos.json`.
- Create: `tests/Browser/Scheduling/CampusMapTreesFileTest.php`.

**Interfaces:**
- Produces: `arboles.json` y `UbicaTec.seededTrees()`.

- [ ] **Step 1: Prueba que falla:** `it('arboles.json trae exactamente los árboles que hoy sortea el visor')`.
  - El Inicio se arma desde archivos: sin elementos en la base.
  - `UbicaTec.seededTrees()` se compara con el archivo elemento por elemento, a ±0.01.
- [ ] **Step 2:** Haz el build y corre. Esperado: FALLA, porque no hay archivo.
- [ ] **Step 3:** Parte el bloque. Genera el archivo una sola vez con un `file_put_contents` temporal en la prueba, que **no** se commitea, con lo que devuelve `JSON.stringify({trees: UbicaTec.seededTrees()})`.
- [ ] **Step 4:** Haz el build y corre la prueba y `tests/Browser/Scheduling/CampusMapTest.php`. Esperado: PASA, con el mismo número de árboles dibujados que antes.
- [ ] **Step 5:** Commit: `feat(facilities): capture today's seeded campus trees in arboles.json`.

### Task 12: Tipo árbol, MP-15, JSON y carga inicial

**Modelo:** sonnet.

**Files:**
- Modify: `app/Modules/Facilities/Enums/MapElementKind.php`: `case Tree = 'tree'`, con `label()` «Árbol», `legacyCode()` null, `shape()` → `MapShape::Point` e `isDrawn()` false.
- Modify: `app/Modules/Facilities/Database/Factories/MapElementFactory.php`, nuevo estado `tree()`.
- Modify: `app/Modules/Facilities/Rules/MapElementRules.php`:
  - nueva constante `public const int MAX_TREES = 1500;`;
  - nuevo brazo Tree: dentro del contorno del terreno, con 0.5 m de tolerancia y sin margen;
  - **sin** error por caer dentro de un edificio, porque eso lo cuidan las Actions al agregar o mover, y la publicación.
- Modify: `app/Modules/Facilities/Actions/CreateMapElement.php` y `UpdateMapElement.php` (esta última solo cuando cambian los puntos). Dentro del candado, para un Tree:
  - si cae dentro de un edificio activo, error en `points`: «Un árbol no va dentro de un edificio.»;
  - en un alta, si el campus ya tiene `MAX_TREES` (sin contar eliminados), error en `points`: «El campus ya tiene 1,500 árboles.»
- Modify: `app/Modules/Facilities/Queries/MapElementQuery.php`:
  - nuevo `forPublication(array $publishable): array`, que quita los árboles dentro de un edificio activo del mismo arreglo;
  - lo usan `PublishCampusMap` y `startsAtOrigin`;
  - `publishable()` y el borrador del editor **no** cambian, así que el editor sigue recibiendo esos árboles;
  - nuevo `treesInsideBuildings(string $campusId): list<string>`, con sus ids.
- Modify: `app/Modules/Facilities/Actions/PublishCampusMap.php`, para publicar `forPublication(...)`.
- Modify: `app/Modules/Facilities/Support/CampusMapPayload.php`: `VERSION = 2`, con la lista `tr` como `[x, z]`, o `['id' => …, 'p' => [x, z]]` con ids.
- Modify: `app/Modules/Facilities/Support/LegacyCampusMap.php`:
  - `GEO_FILES` suma `arboles.json`, lo que cambia `signature()`, y eso es lo correcto;
  - `elements()` agrega un `MapElementData` Tree por árbol, con llave `tree-N` (N desde 1, en el orden del archivo) y su punto con `toLatLng`.
- Modify: `app/Modules/Facilities/Actions/ImportCampusMap.php`:
  - crea los Tree del archivo solo si **ese campus** nunca tuvo árboles: `MapElement::withTrashed()->where('campus_id', …)->where('kind', 'tree')->doesntExist()`;
  - si lo único creado fueron árboles y el campus tiene publicación viva, **no** publica.
- Modify: `resources/js/ubicatec/data.js`: `D.TREES` vale `M.tr`, mapeado a `{p, eid}`, o `null` si `M.tr` no existe (JSON v1).
- Modify: `docs/dominio/reglas-de-negocio.md`, para MP-15 (con lo de agregar y mover dentro de un edificio) y la excepción en MP-12.
- Modify: `docs/dominio/modelo-de-datos.md`.
- Test:
  - `tests/Feature/Facilities/MapElementRulesTest.php`, `MapElementActionsTest.php` y `MapPublicationTest.php`;
  - `tests/Feature/Facilities/ImportCampusMapTest.php`: el 964 de L34, L63, L123 y L150, y la copia de los archivos de L132–152, que ahora debe incluir `arboles.json`;
  - `tests/Feature/Facilities/CampusMapPayloadTest.php` (L21 y el hash de L61) y `LegacyCampusMapTest.php`.

**Interfaces:**
- Produces:
  - `MapElementKind::Tree` y `MapElementRules::MAX_TREES`;
  - `MapElementQuery::forPublication(array): array` y `MapElementQuery::treesInsideBuildings(string): list<string>`;
  - la lista `tr` del JSON v2 y `D.TREES`.

- [ ] **Step 1: Pruebas que fallan:**
  - `it('MP-15: un árbol va dentro del terreno, sin el margen de 100 m')`.
  - `it('MP-15: un árbol no se agrega ni se mueve dentro de un edificio')`.
  - `it('MP-15: el campus tiene a lo sumo 1,500 árboles')`: llega a 1,500 con un `insert()` masivo, y el siguiente alta falla.
  - `it('MP-15: un árbol que quedó dentro de un edificio no impide publicar, no se publica y el borrador del editor sí lo trae')`: el edificio se mueve encima con `UpdateMapElement`, y luego se revisan `PublishCampusMap`, `draft($campusId, true)` y `treesInsideBuildings()`.
  - En `ImportCampusMapTest`:
    - el JSON sigue idéntico, ahora con árboles;
    - el total pasa de 964 a `964 + N`, con N tomado de `count(json_decode(file_get_contents(public_path('ubicatec/geo/arboles.json')), true)['trees'])`;
    - `it('la carga no recrea árboles si el campus ya tuvo, aunque estén eliminados')`;
    - `it('si la carga solo crea árboles y hay publicación viva, no publica')`.
  - En `CampusMapPayloadTest`: `v` = 2 y aparece la llave `tr`.
- [ ] **Step 2:** Corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa.
- [ ] **Step 4:** Corre `tests/Feature/Facilities` y `tests/Unit/Facilities`. Esperado: PASA.
- [ ] **Step 5:** Commit: `feat(facilities): add trees to the map data, its publication and the initial load (MP-15)`.

### Task 13: Árboles como datos en el Inicio

**Modelo:** fable.

**Files:**
- Modify: `resources/js/ubicatec/app.js`:
  - Si `D.TREES !== null`, se dibuja cada árbol en su punto con el `InstancedMesh` de hoy.
  - La escala es `0.7 + 0.7 * h(x, z)`, con `h(x, z)` = la parte fraccionaria de `Math.sin(x * 12.9898 + z * 78.233) * 43758.5453`.
  - La altura es y = 0, o 0.4 si el árbol cae en una jardinera de `D.PLANTERS`.
  - Si `D.TREES === null`, se usa el sorteo (`seededTrees()` más su escala).
  - Una lista vacía no dibuja nada.
- Modify: `tests/Browser/Scheduling/CampusMapTreesFileTest.php`, o un archivo de árboles.

**Interfaces:**
- Consumes: `D.TREES`, `D.PLANTERS` y `seededTrees()`.
- Produces: la sonda `window.UbicaTec.trees()` → `{count, onPlanters, source: 'data' | 'seeded'}`.

- [ ] **Step 1: Pruebas que fallan:**
  - `it('el Inicio dibuja los árboles publicados en su lugar')`: 3 árboles → `count` 3 y `source` `'data'`.
  - `it('un árbol sobre una jardinera se dibuja sobre ella')`: `onPlanters` 1.
  - `it('sin árboles publicados no se sortean')`: lista vacía → `count` 0.
  - `it('una publicación de la versión 1 usa el sorteo')`: una publicación viva con un JSON v1 sin `tr` → `source` `'seeded'`.
- [ ] **Step 2:** Haz el build y corre. Esperado: FALLA.
- [ ] **Step 3:** Implementa.
- [ ] **Step 4:** Haz el build y corre `tests/Browser/Scheduling`.
  - Mide el JSON publicado por la carga inicial (bytes con gzip) contra el de antes de la Task 9.
  - Mide `main-*.js`.
  - Los dos tienen que caber en el presupuesto.
  
  Esperado: PASA.
- [ ] **Step 5:** Commit: `feat(facilities): draw the published trees on the campus map`.

### Task 14: Pestaña Árboles

**Modelo:** sonnet para Livewire, fable para el visor.

**Files:**
- Modify: `app/Modules/Facilities/Enums/MapEditorTab.php`:
  - nuevo `case Trees = 'trees'`, con `label()` «Árboles», `kinds()` [Tree] e `inTabBar()` true;
  - va último en la barra: Edificios, Entradas, Andadores, Áreas, Estacionamientos, Árboles;
  - `newLabel()` pasa a devolver `?string`, y para Trees devuelve null.
- Create: `app/Modules/Facilities/Livewire/Concerns/PlacesMapTrees.php` (de la página), con:
  - `public ?string $selectedTreeId` (`#[Locked]`);
  - `addTree(float $x, float $z)`, `moveTree(string $id, float $x, float $z)` y `removeTree(string $id)`;
  - `moveTree` y `removeTree` solo aceptan un Tree del campus abierto y que siga vivo; con otra cosa, 404.
- Modify: `app/Modules/Facilities/Livewire/pages/map-editor/map-editor.php`:
  - en Árboles, `pickElement` y `openIfHeld` **no abren el formulario**: un árbol tocado se guarda en `selectedTreeId`;
  - el formulario nunca se monta con `tab=trees`.
- Modify: `map-editor.blade.php`, en Árboles:
  - sin lista;
  - el conteo («N árboles»), la ayuda y, si hay, «M árboles dentro de un edificio no se publican»;
  - con un árbol elegido, «Quitar árbol»;
  - `sync()` manda en `enableEdit` `marked` (`treesInsideBuildings`) y `selected` (`selectedTreeId`).
- Modify: `resources/js/ubicatec/edit.js`, pestaña `trees`:
  - `elementAt` elige el árbol a 1.5 m o menos;
  - tocar suelo libre emite `map-tree-placed` con `{x, z}`;
  - arrastrar un árbol emite `map-tree-moved` con `{id, x, z}`, usando el arrastre del motor;
  - Supr con un árbol elegido y sin foco en un campo emite `map-tree-removed` con `{id}`;
  - los `marked` se dibujan en rojo (`--color-error`).
- **Sin recargar el visor por cada árbol.** Las tres acciones despachan `map-trees-changed` con `{added?: {id, p}, moved?: {id, p}, removed?: id, refused?: {id?, message}}`. El visor actualiza solo la malla de árboles y revierte un movimiento rechazado. No se despacha `map-editor-reload`.
- Modify: `DESIGN.md`, sección «Editor del mapa» (L870–902), con árboles, jardineras, dibujo y Eliminar.
- Create: `tests/Browser/Facilities/MapEditorTreesTest.php`.
- Modify: `tests/Feature/Facilities/MapEditorPageTest.php` y `tests/.pest/shards.json`.

**Interfaces:**
- Consumes:
  - las Actions `CreateMapElement`, `UpdateMapElement` y `DeleteMapElement`;
  - `MapElementQuery::treesInsideBuildings`;
  - `MapProjection::toLatLng` y `MapCoordinate::format`.
- Produces: los eventos `map-tree-placed`, `map-tree-moved`, `map-tree-removed` y `map-trees-changed`.

- [ ] **Step 1: Pruebas Livewire que fallan:**
  - `it('Árboles: addTree crea un árbol en ese punto y avisa al visor')`: se despacha `map-trees-changed` con `added`.
  - `it('Árboles: dentro de un edificio o fuera del terreno no crea nada y avisa por qué')`: un toast con el mensaje y `refused`, sin excepción.
  - `it('Árboles: moveTree y removeTree; removeTree con el id de un andador da 404 y no lo toca')`.
  - `it('Árboles: tocar un árbol lo elige y no abre el formulario')`.
  - `it('Árboles: los árboles dentro de un edificio se cuentan y se mandan marcados')`.
  - Las pruebas negativas de alcance: sin el permiso, `addTree`, `moveTree` y `removeTree` dan 403.
- [ ] **Step 2:** Pruebas de navegador que fallan:
  - `it('tocar suelo libre en Árboles agrega un árbol y Supr lo quita')`;
  - `it('arrastrar un árbol lo mueve')`;
  - `it('un árbol que quedó dentro de un edificio sale en rojo')`: con la sonda `trees()` en el editor, los marcados son 1.
- [ ] **Step 3:** Corre. Esperado: FALLA.
- [ ] **Step 4:** Implementa.
- [ ] **Step 5:** Haz el build y corre `tests/Feature/Facilities` y `tests/Browser/Facilities`. Esperado: PASA.
- [ ] **Step 6:** Commit: `feat(facilities): place, move and remove trees in the map editor`.

### Task 15: Cierre

**Modelo:** sonnet.

**Files:**
- Modify: `docs/plan/fase-1-catalogos-importacion.md` L154: la fila 1.105 suma las subtareas de esta ronda, con el plan y el PR.
- Modify: `tests/.pest/shards.json`: cuando haya artefactos del CI, los tiempos medidos reemplazan a los estimados.

- [ ] **Step 1:** Corre todo: la suite en paralelo (`--parallel`) de unit, feature y arch, la suite de navegador completa y `pint --test` sobre toda la copia. Esperado: verde.
- [ ] **Step 2:** Prepara y abre el PR:
  - actualiza el plan de la fase;
  - trae `develop` con `git merge --no-ff origin/develop` y vuelve a correr la suite;
  - sube la rama y abre el PR a `develop`.
  
  El cuerpo del PR lleva:
  - qué cambia;
  - los bytes del JSON y de `main-*.js`, antes y después;
  - las decisiones del §11 del spec;
  - cómo probarlo con GPU: dibujar un andador pegado, una fila de cajones y una jardinera con un árbol encima, y eliminar un estacionamiento con filas.
- [ ] **Step 3:** Commit: `docs(plan): mark the map editor's second round`.
