# Editor del mapa · Plan 2 de 2: el editor (etapas 3 a 7)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Que un admin agregue, modifique y oculte desde una pantalla de Nexus los edificios, espacios, entradas, andadores, áreas y cajones del mapa del campus, tecleando coordenadas, y publique los cambios.

**Architecture:** Una página Livewire con pestañas por grupo de elementos, una lista y un formulario a la izquierda y el visor del mapa a la derecha leyendo el borrador. Guardar llama a las Actions del plan 1; dos Actions nuevas guardan a la vez el catálogo (edificio o salón) y su elemento del mapa. El visor gana un modo de edición que dibuja lo tecleado, avisa qué elemento se tocó y lee la coordenada de un punto.

**Tech Stack:** Laravel 13 + Octane, Livewire 4 MFC, MaryUI, PostgreSQL 18, Pest 5 (feature y navegador), three.js 0.184 por Vite, GD para las fotos.

**Spec:** `docs/superpowers/specs/2026-12-03-editor-del-mapa-design.md`. **Requiere el plan 1** (`2026-12-04-editor-del-mapa-1-base.md`) mezclado en el riel: usa sus clases con las firmas de sus bloques «Interfaces».

## Global Constraints

Las del plan 1, más:

- La pantalla sigue DESIGN.md y usa componentes MaryUI. Sin CSS a mano.
- Ningún diálogo del navegador (`confirm`, `alert`, `wire:confirm`): `x-modal` para confirmar, `x-drawer` para lo largo.
- Ningún método ni propiedad pública de un componente Livewire se llama como un alias de `$wire` (`upload`, `refresh`, `set`, `get`, `call`, `commit`, `dispatch`, `watch`, `entangle`, `errors`…): lo revisa `tests/Arch/LivewireActionNamesTest.php`.
- El componente valida la forma de los datos y llama Actions; las reglas viven en `MapElementRules` y en las Actions. Los errores de una Action caen en su campo del formulario.
- Captura tecleada: no hay dibujo con clics ni arrastre de esquinas.
- Una coordenada se teclea como «latitud, longitud» y se muestra con 6 decimales.
- Foto: jpg, png o webp de hasta 10 MB; sale un JPEG de 1280 px de ancho como máximo; una por elemento.
- Cajones: tipos `normal`, `accessible` (discapacitados) y `motorcycle` (motos); lado `left`, `right` o `both`; fondo por omisión 5 m, 2.2 m para motos; perpendiculares a su fila.
- Todos los cajones del campus se dibujan en dos mallas como máximo.

## Review Focus

1. **Coordenadas pegadas en otro formato:** par invertido («-106.42, 31.72»), coma decimal («31,7206, -106,4234»), grados y minutos. Se rechazan con un mensaje en su renglón; nunca un error 500. Tarea 1.
2. **Falla la mitad de un guardado:** la clave del edificio es válida pero el contorno no. No queda un edificio del catálogo sin su elemento. Tareas 2 y 8.
3. **Un archivo que no es imagen, o una imagen enorme.** Error en el campo de la foto y nada guardado en disco. Tarea 3.
4. **El editor se abre antes de la carga inicial** (sin elementos en la base). Muestra un aviso con el comando a correr, no una vista previa rota. Tarea 4.
5. **Dos admins editan el mismo elemento.** El segundo guardado no pisa en silencio al primero: avisa y pide volver a abrir. Tarea 5.

## Ajustes tras la etapa 2

La etapa 2 (plan 1, tareas 7 a 13) ya está construida y su revisión final dejó estos ajustes para este plan. Mandan sobre el texto de las tareas donde difieran.

**Lo que ya existe y cómo se llama** (leer el código antes de usarlo):

- `MapElementRules`: `check()`, `ensure()`, `freeKey()` y `normalizePoints(mixed $points): array`. Una llave nunca lleva `|`; la de un edificio es única entre los edificios del campus.
- `CreateMapElement` y `UpdateMapElement` también producen errores en `building_id`, `room_id`, `parent_id`, `kind` e `is_active`, además de `points`, `floor` y `attributes.<llave>`. El formulario los pasa a su campo.
- El terreno del campus no se oculta: `UpdateMapElement` lo rechaza en `is_active`. En la tarea 10, la prueba del terreno espera ese error de validación, no un 403.
- `MapElementQuery`: `terrain()`, `buildingElement()`, `containerOf()`, `publishable($campusId)`, `draftOf($publishable, $withIds)`, `violationsOf($publishable)`, `draft()`, `violations()`, `unpublishedCount()`.
- `PublishCampusMap` devuelve la publicación viva sin crear otra cuando el borrador no cambió. `ActivateMapPublication` lanza `ModelNotFoundException` si la publicación ya se depuró.
- La publicación ya emite `st` con las llaves `a`, `b`, `n`, `t`, `side`, `depth`.
- En las pruebas de navegador, `->script()` devuelve el valor y no se puede encadenar: se evalúa con `assertScript()`.

**Tarea nueva, antes de la 1 — Normalizar atributos** (modelo `sonnet`):

Las reglas solo revisan `floors`, `height`, `width` y `count`. Antes de que exista el primer formulario, `MapElementRules` gana `normalizeAttributes(MapElementKind $kind, array $attributes): array`, que las dos Actions llaman junto a `normalizePoints()`:

- convierte a número lo numérico (`floors`, `height`, `width`, `count`, `depth`) y a entero el piso;
- quita las llaves con `''` o `null`;
- exige lista de textos en `departments`, y valores de su catálogo en `category`, `sport`, `stall` y `side`;
- exige booleano en `estimated` y texto en `description`, `phone`, `synonyms` y `photo`;
- una llave que no es de ese tipo de elemento se descarta.

Cada falta es una `ValidationException` en `attributes.<llave>`. Sin esto, un `departments` que no sea lista tumba el visor de todos los usuarios al publicar.

**Por tarea:**

| Tarea | Ajuste |
|---|---|
| 2 y 8 | La `key` se calcula dentro del candado del campus. El registro del catálogo se crea sin `map_key`, luego el elemento, y al final se escribe `map_key` con la `key` que quedó. |
| 2, 5 y 8 | El formulario mapea también `building_id`, `room_id`, `parent_id`, `kind` e `is_active` a sus campos. |
| 4 | La ruta del borrador y la página autorizan sobre el campus del mapa, no con `viewAny` a secas, y aquí va la prueba negativa de otro campus (con una concesión hecha a mano, porque el admin cubre todos). |
| 4 | El marco del visor (`scheduling::map.stage`) lo incluye una página de Facilities: se mueve la vista a Facilities, o la página del editor vive en Scheduling. Facilities no depende de Scheduling. Y «el campus del mapa» tiene una sola definición, no `mapCampus()` más `CampusMapQuery::mapCampusId()`. |
| 5 | Para no pisar el cambio de otra persona, `UpdateMapElement` gana un argumento opcional con el `updated_at` esperado y lo compara bajo su candado. No se compara en el componente. |
| 5 | El formulario manda `points` solo cuando el texto de alguna coordenada cambió. Las coordenadas importadas tienen más de 6 decimales: reenviarlas redondeadas movería cada elemento unos centímetros al primer guardado. |
| 6 y 8 | El visor une los salones con el catálogo por la `key` del espacio (`s.k`), no por su nombre crudo. Así renombrar una oficina no le quita su departamento. Tres salones del dataset con `#2` empiezan a mostrar su horario: se avisa al usuario. |
| 7 | «Fuera de regla: N» cuenta elementos distintos, revisa primero que haya terreno y no se calcula en cada render. |
| 7 | «Publicar» queda habilitado aunque N sea 0: publicar sin cambios no crea nada y pone el contador al día. |
| 7 | Activar una publicación ya depurada se avisa con un mensaje, no con un error. |
| 7 | La expresión «etiqueta nombre» existe tres veces (`PublishCampusMap`, `CreateMapElement`, `UpdateMapElement`): se extrae al necesitarla en la lista. |
| 8 | `SaveMapSpace` revisa que el salón sea del edificio del espacio y que un `room_id` solo vaya en salón o laboratorio. |
| Etapa 4 | `map_elements` no tiene llave compuesta con el campus como `rooms`: se valora agregarla con su migración. |

## Ajustes tras la etapa 3

La etapa 3 (tareas 0 a 7) ya está construida y su revisión final dejó estos ajustes para las etapas 4 a 6. Mandan sobre el texto de las tareas donde difieran.

**Lo que ya existe y cómo se llama** (leer el código antes de usarlo):

- El trabajo vive en una copia aparte del repo (`.worktrees/editor-mapa`); los comandos llevan `-w /app/.worktrees/editor-mapa` y las pruebas, además, `-e DB_DATABASE=nexus_test_mapa`. Los assets se compilan a mano (`vite build`) después de cambiar Blade, JS o CSS.
- `MapElementRules`: `normalizeAttributes()` y los catálogos `CATEGORIES`, `SPORTS`, `STALLS` y `SIDES` (valor => etiqueta). Los formularios los listan; no se escriben otra vez.
- `UpdateMapElement::handle($element, $data, ?CarbonInterface $expected = null)` y `SaveMapBuilding::handle($campus, $element, $data, ?CarbonInterface $expected = null)`: un guardado sobre un cambio más nuevo se rechaza en `updated_at`. En una edición, `points`, `code` y `name` son opcionales: el formulario manda solo lo que el admin cambió, y las esquinas sin tocar viajan con su valor guardado.
- El formulario (`facilities::components.map-element-form`): guarda primero el elemento y después la foto; autoriza en `mount()` y en cada acción; también autoriza la Policy del catálogo cuando escribe el catálogo; avisa a la página con `map-element-saved` (cerró) y `map-element-changed` (cambió algo y sigue abierto), y al visor con `map-editor-preview` y `map-editor-reload`.
- La página: con un formulario abierto, un clic en el mapa solo lee la coordenada; `pickElement` no abre otro elemento. La lista usa `MapElementQuery::forList(…, ?bool $inBuilding)`. El conteo «Fuera de regla» se calcula al montar, al guardar y al rechazarse una publicación, no en cada render.
- El visor: `edit.js` es un chunk aparte que solo carga el marco `ut-editor`; recibe de `app.js` un objeto con lo que necesita; guarda la cámara entre recargas; `elementAt(hit, punto, pestaña)` es privado. El visor une los salones con el catálogo por la llave del espacio.
- El marco del visor es `facilities::map.stage`. «El campus del mapa» sale de `MapElementQuery::mapCampus()` y `mapCampusId()`.
- Las pruebas de navegador del editor hacen clic y teclean con `window.__click` y `window.__type`; con la máquina sin carga conviene probar clics reales.

**Por tarea:**

| Tarea | Ajuste |
|---|---|
| 8 | `SaveMapSpace::handle($campus, $element, $data, ?CarbonInterface $expected = null)`: rechaza un guardado viejo en `updated_at`; en una edición `points` y los datos del salón (clave, nombre, tipo, capacidad, departamento) son opcionales y solo se escriben los que cambiaron; toca el elemento cuando solo cambió el salón. |
| 8 | El salón se crea sin `map_key`; luego el elemento; al final se escribe `map_key` = `<llave del edificio>\|<llave del elemento>`, que es justo lo que el visor cruza. |
| 8 | Quien guarda también pasa por la Policy del catálogo de Salones cuando crea, liga o cambia un salón (como el edificio en la etapa 3). Pendiente de que el usuario confirme la regla. |
| 8 | Una edición cuyo salón o edificio ligado ya no existe (o está borrado) da un error en su campo, con un mensaje que lo diga. |
| 9 | **Paso 0, antes de los campos:** el formulario conoce un solo tipo por pestaña (`TABS[tab]['kind']`); `kind()`, `shape()`, `load()`, `attributeValues()` y el armado de datos son solo de edificios. Se separa lo que cada pestaña sabe (tipos, forma, campos, Action, mapa de errores) antes de agregar otra. El bloque de la foto sale de `fields/building.blade.php` a su propio parcial. |
| 9 | La página deja de preguntar `@if ($tab === 'buildings')`: cada pestaña editable muestra su botón de alta y su formulario, y la llave del formulario lleva también los filtros. `parentId` es un `building_id` del catálogo para espacios y entradas, y el id de un elemento para las filas de cajones. |
| 9 | La búsqueda de la lista mira también lo que la lista muestra: el nombre y la clave del edificio del catálogo y la clave del salón. Hoy solo mira el nombre y la llave del elemento, así que un edificio renombrado en Edificios se encuentra solo por su nombre viejo. |
| 9 | Las opciones de edificio del filtro salen de un método de `MapElementQuery`; las búsquedas por id que hoy arma cada componente para `KeyLookup` pasan también a la Query. |
| 9 | `enableEdit({tab, selected})` gana el piso, y `openInterior` entra al objeto que `app.js` le pasa a `edit.js`: con la pestaña Espacios, tocar un edificio abre su interior en el piso del filtro. |
| 9 | Los errores `room.code`, `room.type` y `room.capacity` se agregan al mapa de errores del formulario. |
| 9, 10 y 12 | Cada pestaña nueva lleva su prueba del filtro de la lista (`spaces` con y sin edificio; `entrances`; `walkways`; `parkings`), incluida la separación `inBuilding`. |
| 9 | `map-editor.php` ronda las 300 líneas: si los filtros lo pasan de lo razonable, lo de publicar sale a un trait. |
| 10 | La etiqueta de la lista por tipo: un andador es «Andador» y su número; hoy saldría «Andador walk-12». El formulario de Áreas nunca manda edificio (un área con edificio no sale en ninguna pestaña). |
| 10 | El error de ocultar el terreno llega al formulario en `form.points`: se muestra donde el admin lo vea. |
| 11 | `elementAt` ya existe en `edit.js` como función privada `(hit, punto, pestaña)`: la pública del plan (`window.UbicaTec.elementAt({x, z}, tab)`) y esa no pueden llamarse igual. Lo que se elige depende de la pestaña activa: hoy un edificio tocado se avisa en cualquier pestaña y la página salta a Edificios. |
| 12 | La pestaña `parkings` hoy lista solo filas (`StallRow`): el plan pide primero los estacionamientos y, al elegir uno, sus filas. `st` ya se publica: su prueba no tendrá rojo. |
| 13 | `D.STALLS` trae `id`, no `eid`. `stalls.js` se importa solo cuando hay filas y se reporta cuánto pesa en el Inicio. Las tablas `KEY2SID` y `SID2KEY` de `app.js` ya son identidad: se quitan al tocar ese archivo. |

## Ajustes tras la etapa 4

Lo que la etapa 4 dejó distinto de lo que este plan suponía. Manda sobre el texto de las tareas 10 a 13.

- **El formulario sirve a varias pestañas.** Cada pestaña tiene un trait en `app/Modules/Facilities/Livewire/Concerns/EditsMap<Pestaña>.php` con un método `<pestaña>Tab()` que devuelve su definición: `kinds`, `view`, `new`, `fields`, `attributes`, `load`, `updated` (opcional), `rules`, `options`, `data`, `authorize`, `save` y `errors`. El componente (`map-element-form.php`) guarda `TABS` (pestaña => método) y `tab()`, cuyo docblock es el contrato. Lo común se queda en el componente: coordenadas, foto, ocultar y mostrar, el guardado viejo (`loadedAt`), `guard()`, `failWith`, los eventos y `changed($llaves)` (los campos cuyo texto ya no es el que se abrió).
- **Agregar una pestaña son cuatro pasos:** el trait con su `<pestaña>Tab()`; `use` y una fila en `TABS` del componente; su parcial `Views/map-editor/fields/<view>.blade.php`; y en la página (`map-editor.php`) su etiqueta de alta en `TABS`.
- **Errores:** `failWith` manda cada error al campo de la pestaña que lo muestra (primero el mapa `errors` de la pestaña, luego sus `fields` y `attributes`); el que no tiene campo cae en `form.points`. `mount` responde 404 si el elemento no es de un tipo de la pestaña.
- **`SaveMapSpace`:** el alta y el tomar un salón del catálogo lo pasan al edificio del espacio; una edición nunca mueve el salón (un guardado escribe solo lo que el admin cambió). Un lugar del mapa ocupado por otro salón, aunque esté borrado, es un error en `room.code`. El formulario pide la Policy de Salones solo cuando el guardado crea, toma o cambia un salón.
- **La página:** filtros `#[Url] buildingFilter` y `floorFilter` (solo de Espacios; cambiar de pestaña los limpia), `interiorId` (el elemento del edificio del filtro, lo que el visor abre) y `normalizeFilters()`. Publicar y versiones viven en el trait `PublishesMap`. Las búsquedas por id pasan por `MapElementQuery::find()` y `findPublication()`; las opciones de edificio, por `buildingOptions()`. La búsqueda de la lista mira también el nombre y la clave del edificio del catálogo y la clave del salón.
- **El visor:** `enableEdit({tab, selected, building, floor})`. `app.js` le pasa además `openInterior`, `closeInterior` y `FH`. Con un interior abierto, el punto leído y el contorno van a la altura del piso abierto (`seenY()` en `edit.js`); sin interior, al suelo. `main-*.js` pesa 83,772 bytes y `edit-*.js` 3,834.
- **Pruebas de navegador:** los casos nuevos usan clics reales (`click`, `select`, `fill`); los toques sobre la escena 3D siguen por `window.__tap`. `MapEditorTest.php` tarda unos 6 minutos.
- **Livewire:** un `''` que llega a una propiedad `?int` se guarda como `null` (lo convierte `IntSynth`); no hace falta tratarlo aparte.

**Por tarea:**

| Tarea | Ajuste |
|---|---|
| 10 | El bloque de la foto y «Ocultar del mapa» salen hoy en toda pestaña: cada pestaña dice si tiene foto y si se oculta (entradas, andadores y filas no llevan foto; el terreno no se oculta). |
| 10 | `parentId` está cableado a `$buildingFilter`: las entradas necesitan su edificio (un `building_id` del catálogo) y las filas de cajones el id del estacionamiento. Cada pestaña dice de dónde sale su padre. |
| 10 | La página y el componente dicen cada uno qué pestañas se editan (`TABS` en los dos, con la etiqueta de alta): queda en un solo lugar. |
| 10 | El 404 de `mount` mira solo el tipo: el formulario de Espacios todavía abre por id una cancha o un estacionamiento exterior. Mira también si el elemento tiene edificio, como la lista (`inBuilding`). |
| 10 | La etiqueta de la lista por tipo, también para salones: un aula muestra la clave de su salón del catálogo (hoy el nombre del elemento, que no sigue un cambio hecho en Salones). |
| 10 | En Espacios, buscar el nombre de un edificio lista todos sus espacios: la coincidencia por edificio aplica solo a las filas de tipo edificio. |
| 10 | Una cancha dentro de un edificio sale en Espacios y no tiene dónde elegir su deporte: el campo `sport` aparece para toda cancha, en la pestaña que sea. |
| 10 | `fields/points.blade.php` muestra solo el primero de los errores que caen en `form.points`. |
| 11 | Con un formulario abierto, un toque solo lee el punto (a la altura de `seenY()`): elegir elementos aplica cuando no hay formulario. |
| 12 | El padre de una fila es el id del elemento estacionamiento, no un edificio del catálogo. |

## Ajustes tras la etapa 5

Lo que la etapa 5 dejó distinto de lo que este plan suponía. Manda sobre el texto de las tareas 12 y 13.

- **Las pestañas viven en `App\Modules\Facilities\Enums\MapEditorTab`:** etiqueta, tipos, si van dentro de un edificio, el botón de alta y `holds($elemento)` (tipo y lugar), que usan el `mount` del formulario y `pickElement` de la página. La página y el componente ya no tienen su propia lista.
- **Cada pestaña dice si lleva foto y si se oculta** (`photo`, `hideable` en su definición). Entradas, Andadores y Áreas no llevan foto; el terreno no se oculta.
- **Etiquetas:** `MapElement::listLabel` es la del renglón y la del encabezado del formulario («Andador 12», «Acceso estimado · Edificio W», la clave del salón); `label` conserva la llave completa para la bitácora y los mensajes de publicar.
- **Una entrada** se confirma al guardarla desde el editor (`estimated` en false) y su nombre no se toca; la lista marca las estimadas.
- **El visor (`edit.js`):** `window.UbicaTec.elementAt({x, z}, pestaña)` decide qué hay en un punto y es lo mismo que usa el toque; en Entradas dibuja un punto por entrada; un elemento elegido con un toque abre sin mover la cámara; un toque nunca cambia de pestaña. `main-*.js` pesa 83,772 bytes y `edit-*.js` 5,206.
- **Publicar** avisa cuando el mapa se quedaría sin punto de partida (ningún estacionamiento exterior activo se llama «principal»).
- **Pruebas de navegador del editor:** el complemento repite todo `script()` y `assertScript()` que tarde más de un segundo, y la página corre cada copia. Un script con efecto (un toque, un clic, un evento, un `push`) va por `mapEditorOnce()`. En la pantalla del editor no se usan `click`, `select`, `fill` ni `press` de Playwright (se pasan de tiempo sin GPU): van `window.__click`, `__type`, `__select` y `__tap`. Se espera una condición con `assertScript`, no un `wait(n)` más largo.
- **La suite completa** se corre con 12 procesos: con 8, un proceso llega al límite de 1 GB de PHP.

**Por tarea:**

| Tarea | Ajuste |
|---|---|
| 12 | `MapEditorTab` gana lo único que le falta: el contenedor de la pestaña (edificio en Espacios, estacionamiento en Estacionamientos). De ahí salen el filtro de la página, «el alta pide primero el contenedor», el contenedor tocado que acota la lista y el `parentId` que recibe el formulario; hoy cada uno pregunta `tab === 'spaces'`. Los dos filtros guardan ids distintos: un `building_id` del catálogo y el id de un elemento. |
| 12 | `photo` y `hideable` se repiten en cinco definiciones: con la sexta pasan a tener valor por omisión. `loaded` cubre `fields` y `attributes`, para no listar un atributo dos veces solo para compararlo. |
| 12 | `edit()` de la página pregunta `holds()`, como `pickElement`. En Estacionamientos el visor ya avisa el estacionamiento tocado y la página todavía no hace nada con él. |
| 12 | Un estacionamiento dentro de un edificio no lleva filas de cajones: la pestaña lista solo los exteriores. |
| 13 | En la pestaña `parkings`, `elementAt` devuelve primero la fila cuya línea de frente queda a 1.5 m o menos y después el estacionamiento. `stalls.js` no entra al Inicio si no hay filas. |

## Ajustes tras la etapa 6

Con la etapa 6 el editor tiene sus seis pestañas. Lo que sigue manda sobre el texto de la tarea 14 (limpieza), que no se corre hasta que la carga inicial haya corrido en producción.

- **Cajones:** la pestaña Estacionamientos acota sus filas por estacionamiento exterior (`parkingFilter`); un estacionamiento dentro de un edificio no lleva filas (lo rechaza también `CreateMapElement`). El fondo de un cajón va de 1 a 15 m. Estas dos reglas las puso quien ejecutó el plan y están en MP-10: falta que el dueño las confirme.
- **El dibujo:** `resources/js/ubicatec/stalls.js` es un archivo aparte que el Inicio pide solo cuando el mapa trae filas (`D.STALLS`); dibuja todo en dos mallas como máximo. `app.js` tiene el enganche y la sonda `window.UbicaTec.stalls()`. Las tablas `KEY2SID` y `SID2KEY` ya no existen.
- **Pruebas de navegador del editor:** están partidas por tema en `tests/Browser/Facilities/MapEditor*Test.php`, con su mundo y sus atajos en `tests/Support/Facilities/MapEditorSupport.php`. Un archivo de navegador que pase de unos 2 minutos en el CI se parte y sus tiempos se anotan en `tests/.pest/shards.json` (testing.md, «Shards»).

**Por tarea:**

| Tarea | Ajuste |
|---|---|
| 14 | `tests/Browser/Scheduling/CampusMapStallsTest.php` prueba «sin filas no se descarga nada» sobre el mapa que sale de los archivos (25 edificios). Al borrar esos archivos, ese caso publica su propio mapa sin filas. |
| 14 | Los tiempos de `MapEditorStallsTest` y `CampusMapStallsTest` en `tests/.pest/shards.json` son estimados: se reemplazan con los de una corrida del CI (`merge-shard-timings.py`). |
| 14 | Queda por decidir con el dueño el texto «(declarado en el repo)» que las rutas del Inicio muestran para cada entrada confirmada (`app.js`). |

## Modelos por tarea

`fable` es el más capaz, `sonnet` el intermedio y `haiku` el económico. La revisión final de cada etapa la hace `fable`.

| Tarea | Modelo |
|---|---|
| 1 Coordenadas tecleadas | haiku |
| 2 Guardar un edificio con su catálogo | sonnet |
| 3 Fotos | sonnet |
| 4 Pantalla del editor y borrador | sonnet |
| 5 Formulario de edificios | sonnet |
| 6 Modo de edición del visor | fable |
| 7 Publicar y versiones | sonnet |
| 8 Guardar un espacio con su salón | sonnet |
| 9 Pestaña Espacios | sonnet |
| 10 Entradas, andadores y áreas | sonnet |
| 11 Elegir andadores, áreas y entradas en el visor | fable |
| 12 Filas de cajones | sonnet |
| 13 Dibujo de los cajones | fable |
| 14 Limpieza | haiku |

## Estructura de archivos

| Archivo | Responsabilidad |
|---|---|
| `app/Modules/Facilities/Support/MapCoordinate.php` | Leer y escribir «latitud, longitud» |
| `app/Modules/Facilities/Actions/SaveMapBuilding.php` | Edificio del catálogo + su elemento, juntos |
| `app/Modules/Facilities/Actions/SaveMapSpace.php` | Espacio + su salón del catálogo, juntos |
| `app/Modules/Facilities/Support/MapPhotos.php` | Guardar y servir la foto de un elemento |
| `app/Modules/Facilities/Http/Controllers/MapPhoto.php`, `CampusMapDraft.php` | Foto y borrador |
| `app/Modules/Facilities/Livewire/pages/map-editor/` | Pestañas, lista, publicar y versiones |
| `app/Modules/Facilities/Livewire/components/map-element-form/` | El formulario de un elemento |
| `app/Modules/Facilities/Views/map-editor/fields/*.blade.php` | Los campos propios de cada grupo |
| `resources/js/ubicatec/edit.js` | Modo de edición del visor |
| `resources/js/ubicatec/stalls.js` | Geometría de los cajones |

---

## Etapa 3 — El editor, con edificios (1.105.4 y 1.105.5)

### Task 1: Coordenadas tecleadas

**Modelo:** haiku

**Files:**
- Create: `app/Modules/Facilities/Support/MapCoordinate.php`
- Test: `tests/Unit/Facilities/MapCoordinateTest.php`

**Interfaces:**
- Produces:

```php
final class MapCoordinate
{
    /** @return array{0: float, 1: float}|null [lat, lng], o null si el texto no se puede leer */
    public static function parse(string $text): ?array;

    public static function format(float $lat, float $lng): string;   // '31.720694, -106.423461'
}
```

`parse` acepta dos números decimales con punto, separados por coma, con espacios o paréntesis alrededor. Devuelve null si falta un número, si sobra texto, si la latitud no está entre −90 y 90 o si la longitud no está entre −180 y 180.

- [ ] **Step 1: Escribir la prueba que falla**

```php
it('lee lo que se copia de Google Maps', function (string $text) {
    expect(MapCoordinate::parse($text))->toBe([31.720694, -106.423461]);
})->with(['31.720694, -106.423461', ' 31.720694,-106.423461 ', '(31.720694, -106.423461)']);

it('rechaza lo que no es un par latitud, longitud', function (string $text) {
    expect(MapCoordinate::parse($text))->toBeNull();
})->with([
    'vacío' => '', 'un solo número' => '31.720694', 'par invertido' => '-106.423461, 31.720694',
    'coma decimal' => '31,720694, -106,423461', 'grados y minutos' => '31°43\'14.5"N 106°25\'24.5"W',
    'texto de más' => '31.720694, -106.423461 norte', 'tres números' => '31.7, -106.4, 12',
]);

it('escribe una coordenada con 6 decimales', function () {
    expect(MapCoordinate::format(31.7206941234, -106.4234609))->toBe('31.720694, -106.423461');
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Unit/Facilities/MapCoordinateTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar `MapCoordinate`.**
- [ ] **Step 4: Correr y ver que pasa.** Expected: PASS (11 casos).
- [ ] **Step 5: Commit** — `feat(facilities): parse typed latitude, longitude pairs`

### Task 2: Guardar un edificio con su catálogo

**Modelo:** sonnet

**Files:**
- Create: `app/Modules/Facilities/Actions/SaveMapBuilding.php`
- Test: `tests/Feature/Facilities/SaveMapBuildingTest.php`

**Interfaces:**
- Consumes: `CreateBuilding`, `UpdateBuilding`, `RestoreBuilding`, `CreateMapElement`, `UpdateMapElement`, `MapElementRules::freeKey`, `MapElementQuery::buildingElement`.
- Produces:

```php
final class SaveMapBuilding
{
    /**
     * @param  ?MapElement  $element  null es un alta
     * @param  array{code: string, name: string, points: list<array{0: float, 1: float}>, attributes: array<string, mixed>}  $data
     *
     * @throws ValidationException sobre `code`, `name`, `points` o `attributes.<llave>`
     */
    public function handle(Campus $campus, ?MapElement $element, array $data): MapElement;
}
```

Todo en una transacción:

- **Alta.** Busca el edificio del campus por clave, también entre los borrados.
  - Existe y ya tiene elemento: `ValidationException` en `code`, «El edificio :code ya está en el mapa.»
  - Existe y no tiene elemento: lo restaura si estaba borrado, le pone el nombre y lo liga. Si no tenía `map_key`, recibe la `key` del elemento.
  - No existe: `CreateBuilding` con `map_key` = la `key` del elemento.
  - La `key` nace de `name` (`freeKey`); el elemento se crea con `CreateMapElement` y `building_id`.
- **Edición.** `UpdateBuilding` con `code` y `name` sobre el edificio ligado, y `UpdateMapElement` con puntos y atributos. Ni `key` ni `map_key` cambian.

- [ ] **Step 1: Escribir la prueba que falla**

```php
beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    MapElement::factory()->for($this->campus)->terrain()->create();
    $this->actingAs(User::factory()->admin()->create());
    $this->data = fn (array $overrides = []): array => ['code' => 'Z', 'name' => 'Edificio Z', 'points' => mapLatLng([[200, 0], [240, 0], [240, 20], [200, 20]]),
        'attributes' => ['category' => 'Salones', 'floors' => 1], ...$overrides];
    $this->save = fn (?MapElement $element = null, array $overrides = []): MapElement => app(SaveMapBuilding::class)->handle($this->campus, $element, ($this->data)($overrides));
});

it('MP-09: da de alta el edificio en el catálogo y en el mapa a la vez', function () {
    $element = ($this->save)();

    expect($element->kind)->toBe(MapElementKind::Building)->and($element->key)->toBe('Edificio Z')
        ->and($element->building)->code->toBe('Z')->name->toBe('Edificio Z')->map_key->toBe('Edificio Z')->is_active->toBeTrue();
});

it('liga un edificio del catálogo que no estaba en el mapa, y rechaza uno que ya está', function () {
    $existing = Building::factory()->for($this->campus)->create(['code' => 'Z', 'name' => 'Viejo']);
    $element = ($this->save)();

    expect($element->building_id)->toBe($existing->id)->and($existing->fresh()->name)->toBe('Edificio Z')
        ->and(Building::query()->where('campus_id', $this->campus->id)->count())->toBe(1)
        ->and(fn () => ($this->save)())->toThrow(ValidationException::class, 'El edificio Z ya está en el mapa.');
});

it('si el contorno no pasa, no queda un edificio del catálogo a medias', function () {
    expect(fn () => ($this->save)(null, ['points' => mapLatLng([[900, 0], [940, 0], [940, 20], [900, 20]])]))->toThrow(ValidationException::class, 'a más de 100 m del terreno')
        ->and(Building::count())->toBe(0)->and(MapElement::query()->where('kind', MapElementKind::Building)->count())->toBe(0);
});

it('al editar renombra el mismo edificio y conserva su llave', function () {
    $element = ($this->save)();
    ($this->save)($element, ['code' => 'ZZ', 'name' => 'Edificio Zeta', 'attributes' => ['description' => 'Nuevo']]);

    expect($element->fresh()->key)->toBe('Edificio Z')->and($element->fresh()->attributes['description'])->toBe('Nuevo')
        ->and($element->building->fresh())->code->toBe('ZZ')->name->toBe('Edificio Zeta')->map_key->toBe('Edificio Z')
        ->and(Building::count())->toBe(1);
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Feature/Facilities/SaveMapBuildingTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar `SaveMapBuilding`.**
- [ ] **Step 4: Correr y ver que pasa.** Expected: PASS (4 pruebas).
- [ ] **Step 5: Commit** — `feat(facilities): save a building with its catalog record from the map editor (MP-09)`

### Task 3: Fotos

**Modelo:** sonnet

**Files:**
- Modify: `app/Modules/Core/Support/PhotoNormalizer.php` (método `landscape`)
- Create: `app/Modules/Facilities/Support/MapPhotos.php`
- Create: `app/Modules/Facilities/Http/Controllers/MapPhoto.php`
- Modify: `config/filesystems.php` (disco `map_photos`), `app/Modules/Facilities/Routes/web.php`
- Test: `tests/Unit/Core/PhotoNormalizerTest.php` (agregar), `tests/Feature/Facilities/MapPhotosTest.php`

**Interfaces:**
- Produces:

```php
// PhotoNormalizer: la misma lectura y los mismos topes que normalize(), sin recorte.
/** @return string los bytes de un JPEG de calidad 82, de $maxWidth de ancho como máximo, con su proporción
 *  @throws InvalidPhoto */
public function landscape(string $sourcePath, int $maxWidth = 1280): string;

final class MapPhotos
{
    /** Guarda la foto en el disco `map_photos` como `<id del elemento>/<AAAAMMDDHHMMSS>.jpg` y devuelve su ruta web, `/mapa/foto/<id>/<AAAAMMDDHHMMSS>`.
     *  @throws InvalidPhoto|PhotoNotSaved */
    public function store(MapElement $element, string $sourcePath): string;

    public function response(MapElement $element, string $version): ?StreamedResponse;   // null si no existe
}
```

- Disco `map_photos`: `local`, raíz `storage_path('app/mapa')`, `throw` y `report` en false. No es público.
- Ruta `GET /mapa/foto/{element}/{version}`, nombre `facilities.map.photo`, middleware `auth`, `{version}` de 14 dígitos. Responde la imagen con `Cache-Control: private, max-age=31536000, immutable`; si no existe, 404.
- `MapPhotos` no cambia el elemento: quien llama guarda la ruta en `attributes.photo`. Una foto nueva no borra la anterior.

- [ ] **Step 1: Escribir las pruebas que fallan**

```php
// tests/Feature/Facilities/MapPhotosTest.php
beforeEach(function () {
    Storage::fake('map_photos');
    $this->element = MapElement::factory()->for(Campus::factory()->create(['code' => 'C1']))->building()->create();
    $this->image = fn (int $w, int $h): string => UploadedFile::fake()->image('foto.png', $w, $h)->getPathname();
});

it('guarda la foto achicada a 1280 px de ancho y da su ruta', function () {
    $path = app(MapPhotos::class)->store($this->element, ($this->image)(3000, 2000));
    $file = Storage::disk('map_photos')->files($this->element->id)[0];
    [$width, $height] = getimagesizefromstring(Storage::disk('map_photos')->get($file));

    expect($path)->toMatch("#^/mapa/foto/{$this->element->id}/\d{14}$#")
        ->and([$width, $height])->toBe([1280, 853])
        ->and($file)->toEndWith('.jpg');
});

it('no agranda una foto chica', function () {
    app(MapPhotos::class)->store($this->element, ($this->image)(800, 600));

    expect(getimagesizefromstring(Storage::disk('map_photos')->get(Storage::disk('map_photos')->files($this->element->id)[0]))[0])->toBe(800);
});

it('rechaza lo que no es imagen y no guarda nada', function () {
    $text = UploadedFile::fake()->create('notas.jpg', 10, 'text/plain')->getPathname();

    expect(fn () => app(MapPhotos::class)->store($this->element, $text))->toThrow(InvalidPhoto::class)
        ->and(Storage::disk('map_photos')->allFiles())->toBe([]);
});

it('sirve la foto solo con sesión y con caché para siempre', function () {
    $path = app(MapPhotos::class)->store($this->element, ($this->image)(900, 600));

    $this->get($path)->assertRedirect(route('login'));
    $response = $this->actingAs(User::factory()->admin()->create())->get($path)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect($response->headers->get('Cache-Control'))->toContain('immutable');
    $this->get("/mapa/foto/{$this->element->id}/20000101000000")->assertNotFound();
});
```

En `PhotoNormalizerTest.php`: `landscape` conserva la proporción (3000 × 2000 → 1280 × 853), no agranda, y lanza `InvalidPhoto` con un archivo de más de 10 MB.

- [ ] **Step 2: Correr y ver que fallan.** Run: `dx php artisan test --compact tests/Feature/Facilities/MapPhotosTest.php tests/Unit/Core/PhotoNormalizerTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar** `landscape`, `MapPhotos`, el disco, el controlador y la ruta.
- [ ] **Step 4: Correr y ver que pasan.** Expected: PASS.
- [ ] **Step 5: Commit** — `feat(facilities): store and serve the photo of a map element`

### Task 4: Pantalla del editor y borrador

**Modelo:** sonnet

**Files:**
- Create: `app/Modules/Facilities/Livewire/pages/map-editor/map-editor.php`, `map-editor.blade.php`
- Create: `app/Modules/Facilities/Http/Controllers/CampusMapDraft.php`
- Modify: `app/Modules/Facilities/Routes/web.php`, `FacilitiesServiceProvider.php` (`navigation()`)
- Modify: `app/Modules/Facilities/Queries/MapElementQuery.php`
- Test: `tests/Feature/Facilities/MapEditorPageTest.php`

**Interfaces:**
- Consumes: `MapElementPolicy`, `MapElementQuery::draft`, `CampusMapPayload::build(…, withIds: true)`.
- Produces:

```php
// MapElementQuery, agregados
/** El campus que tiene mapa en la base (hoy uno solo), o null. */
public function mapCampus(): ?Campus;

/** La lista de una pestaña: sus tipos, con búsqueda por nombre o llave, y los ocultos si se piden.
 *  @param  list<MapElementKind>  $kinds
 *  @return LengthAwarePaginator<int, MapElement> */
public function forList(string $campusId, array $kinds, string $search = '', bool $withHidden = true, ?string $buildingId = null, ?int $floor = null, ?string $parentId = null): LengthAwarePaginator;
```

- Rutas, dentro del grupo `facilities`:
  - `Route::livewire('/map', 'facilities::pages.map-editor')->name('map')` → `/editor-del-mapa`.
  - `GET /editor-del-mapa/borrador.json`, nombre `facilities.map.draft`: autoriza `viewAny` de `MapElement`; responde el borrador con ids y `Cache-Control: no-store`.
- Menú: `new NavigationItem('Editor del mapa', 'facilities.map', 'o-map', NavigationArea::Administracion, group: NavigationGroup::Catalogos, ability: 'viewAny', arguments: [MapElement::class])`.
- Componente de la página. Propiedades públicas: `#[Url] string $tab = 'buildings'` (uno de `buildings`, `spaces`, `entrances`, `walkways`, `areas`, `parkings`), `#[Session] string $search = ''`, `#[Session] bool $withHidden = true`, `#[Locked] ?string $editingId = null`, `bool $creating = false`, `?string $pointRead = null`. Métodos: `startCreating()`, `edit(string $id)`, `closeForm()`, `pickElement(string $id)`, `readPoint(float $x, float $z)`. `mount()` autoriza `viewAny`.
- Tipos por pestaña: `buildings` → Building; `spaces` → todos los interiores, más Parking y Court con edificio; `entrances` → Entrance; `walkways` → Walkway; `areas` → Terrain, Parking, Court y Green sin edificio; `parkings` → StallRow.
- Vista: encabezado «Editor del mapa», pestañas, y dos columnas. Izquierda: la lista (`data-testid="map-element-row"` por renglón; un elemento oculto lleva la etiqueta «Oculto») o el formulario (Task 5). Derecha: el marco del mapa (`scheduling::map.stage`) con `mapUrl` = la ruta del borrador, la clase `ut-editor` y `testid` `map-editor-stage`. Con `CAMPUS_MAP_3D` apagado, un aviso en su lugar.
- `readPoint` convierte los metros con `MapProjection::toLatLng` y deja en `$pointRead` el texto de `MapCoordinate::format`. `pickElement` cambia a la pestaña del elemento y lo abre.
- Sin `mapCampus()`: en lugar de las columnas, el aviso «El mapa todavía no está en la base. Corre `php artisan facilities:import-campus-map` para cargarlo.»

- [ ] **Step 1: Escribir la prueba que falla**

```php
beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->admin = User::factory()->admin()->create();
    $this->terrain = MapElement::factory()->for($this->campus)->terrain()->create();
    $this->building = MapElement::factory()->for($this->campus)->building()->create(['name' => 'Edificio Y']);
});

it('MP-06: solo quien edita el mapa entra a la pantalla y al borrador', function (Role $role) {
    $user = User::factory()->withRole($role, ['campus_id' => $this->campus->id])->create();

    actingAsRole($user, $role)->get(route('facilities.map'))->assertForbidden();
    actingAsRole($user, $role)->get(route('facilities.map.draft'))->assertForbidden();
})->with([Role::Subdireccion, Role::Docente]);

it('el borrador trae los elementos activos con su id y no se guarda en el navegador', function () {
    $hidden = MapElement::factory()->for($this->campus)->hidden()->create();
    $response = $this->actingAs($this->admin)->get(route('facilities.map.draft'))->assertOk();

    expect($response->json('b.0.id'))->toBe($this->building->id)
        ->and($response->json('tid'))->toBe($this->terrain->id)
        ->and(collect($response->json('gr'))->pluck('id'))->not->toContain($hidden->id)
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('lista los elementos de la pestaña, marca los ocultos y busca por nombre', function () {
    MapElement::factory()->for($this->campus)->building()->hidden()->create(['name' => 'Bodega vieja']);

    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
        ->assertSee('Edificio Y')->assertSee('Bodega vieja')->assertSee('Oculto')
        ->set('search', 'bodega')->assertDontSee('Edificio Y')
        ->set('search', '')->set('withHidden', false)->assertDontSee('Bodega vieja')
        ->set('tab', 'areas')->assertSee('Terreno del campus')->assertDontSee('Edificio Y');
});

it('al tocar un elemento en el visor abre su formulario en su pestaña, y lee la coordenada de un punto', function () {
    Livewire::actingAs($this->admin)->test('facilities::pages.map-editor')
        ->set('tab', 'areas')
        ->call('pickElement', $this->building->id)->assertSet('tab', 'buildings')->assertSet('editingId', $this->building->id)
        ->call('readPoint', 0.0, -110.54)->assertSet('pointRead', '31.720543, -106.421424');
});

it('sin mapa en la base dice qué comando correr', function () {
    MapElement::query()->forceDelete();

    $this->actingAs($this->admin)->get(route('facilities.map'))->assertOk()
        ->assertSee('facilities:import-campus-map')->assertDontSee('data-testid="map-editor-stage"', false);
});

it('la entrada del menú solo le sale a quien edita el mapa', function () {
    $this->actingAs($this->admin)->get(route('core.summary'))->assertSee(route('facilities.map'));
    $teacher = User::factory()->withRole(Role::Docente, ['campus_id' => $this->campus->id])->create();
    actingAsRole($teacher, Role::Docente)->get(route('core.summary'))->assertDontSee(route('facilities.map'));
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Feature/Facilities/MapEditorPageTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar** la página, el controlador del borrador, las rutas, el menú y los agregados de la Query.
- [ ] **Step 4: Correr y ver que pasa**, más `tests/Arch`. Expected: PASS.
- [ ] **Step 5: Commit** — `feat(facilities): add the map editor page and its draft payload (MP-06)`

### Task 5: Formulario de edificios

**Modelo:** sonnet

**Files:**
- Create: `app/Modules/Facilities/Livewire/components/map-element-form/map-element-form.php`, `map-element-form.blade.php`
- Create: `app/Modules/Facilities/Views/map-editor/fields/building.blade.php`, `points.blade.php`
- Modify: `app/Modules/Facilities/Livewire/pages/map-editor/map-editor.blade.php`
- Test: `tests/Feature/Facilities/MapElementFormTest.php`

**Interfaces:**
- Consumes: `SaveMapBuilding`, `UpdateMapElement`, `MapPhotos`, `MapCoordinate`, `MapProjection`.
- Produces: componente `facilities::components.map-element-form`.
  - Props de montaje: `string $tab`, `?string $elementId` (null es un alta), `?string $parentId = null`.
  - Estado: `array $form` (abajo), `$photo` (archivo temporal de `WithFileUploads`), `#[Locked] ?string $loadedAt` (el `updated_at` del elemento al abrirlo).
  - Métodos: `saveElement()`, `hideElement()`, `showElement()`, `addPoint()`, `removePoint(int $index)`, `removePhoto()`.
  - Eventos de Livewire hacia la página: `map-element-saved` (la página cierra el formulario y refresca la lista).
  - Eventos del navegador hacia el visor: `map-editor-preview` con `{shape, points}` (`shape` es `polygon`, `line`, `point` o `segment`; `points`, en metros; lista vacía para borrar) cada vez que cambia una coordenada legible; `map-editor-reload` después de guardar.

Llaves de `$form` (las que no aplican a la pestaña se ignoran): `name`, `code`, `category`, `floors`, `height`, `description`, `phone`, `synonyms`, `departments` (lista de claves), `points` (lista de textos «lat, lng»), `kind`, `building_id`, `floor`, `room_code`, `room_type`, `capacity`, `department_id`, `width`, `sport`, `count`, `stall`, `side`, `depth`.

Reglas del formulario:

- Un alta abre con 4 renglones de coordenadas vacíos si la forma es polígono, 2 si es línea o segmento y 1 si es punto. `addPoint` agrega un renglón hasta el máximo de la forma; `removePoint` quita hasta su mínimo.
- Una coordenada ilegible es un error en `form.points.<i>`: «Escribe la coordenada como latitud, longitud; por ejemplo 31.720694, -106.423461.»
- Los errores de las Actions y de `MapElementRules` llegan con sus campos (`points`, `floor`, `code`, `attributes.floors`…): el componente los pasa a `form.points`, `form.floor`, `form.code`, `form.floors`…
- Si el `updated_at` del elemento ya no es `$loadedAt`, no guarda: error en `form.points`, «Alguien más cambió este elemento. Ciérralo y vuelve a abrirlo.»
- La foto se valida (`image`, `mimes:jpg,jpeg,png,webp`, `max:10240`), se guarda con `MapPhotos` y su ruta va a `attributes.photo`. `removePhoto` deja `attributes.photo` en null. `InvalidPhoto` es un error en `photo`.
- Los botones «Ocultar del mapa» y «Mostrar en el mapa» llaman `UpdateMapElement` con `is_active`.
- Pestaña `buildings`: campos clave, nombre, categoría (las siete del diseño), pisos (1 o 2), altura, descripción, teléfono, palabras de búsqueda, departamentos (selección múltiple de los activos), foto y esquinas. Guarda con `SaveMapBuilding`.

- [ ] **Step 1: Escribir la prueba que falla**

```php
beforeEach(function () {
    Storage::fake('map_photos');
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    MapElement::factory()->for($this->campus)->terrain()->create();
    $this->admin = User::factory()->admin()->create();
    $this->corners = ['31.719543, -106.419312', '31.719543, -106.418890', '31.719362, -106.418890', '31.719362, -106.419312'];   // 40 × 20 m a 200 m del origen
    $this->form = fn (?string $id = null): Testable => Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'buildings', 'elementId' => $id]);
});

it('un alta de edificio abre con 4 esquinas y deja agregar y quitar', function () {
    ($this->form)()->assertCount('form.points', 4)
        ->call('addPoint')->assertCount('form.points', 5)
        ->call('removePoint', 4)->call('removePoint', 3)->call('removePoint', 2)->assertCount('form.points', 3);
});

it('MP-09: guarda un edificio nuevo con su catálogo y avisa al visor', function () {
    ($this->form)()
        ->set('form.code', 'Z')->set('form.name', 'Edificio Z')->set('form.category', 'Salones')->set('form.floors', 1)
        ->set('form.description', 'Aulas nuevas')->set('form.points', $this->corners)
        ->assertDispatched('map-editor-preview', fn (string $name, array $detail): bool => $detail['shape'] === 'polygon' && count($detail['points']) === 4)
        ->call('saveElement')->assertHasNoErrors()
        ->assertDispatched('map-element-saved')->assertDispatched('map-editor-reload');

    $element = MapElement::query()->where('kind', MapElementKind::Building)->sole();
    expect($element->building->code)->toBe('Z')->and($element->attributes)->toMatchArray(['category' => 'Salones', 'floors' => 1, 'description' => 'Aulas nuevas']);
});

it('marca el renglón de una coordenada que no se puede leer y no guarda', function () {
    ($this->form)()->set('form.code', 'Z')->set('form.name', 'Edificio Z')->set('form.category', 'Salones')->set('form.floors', 1)
        ->set('form.points', [$this->corners[0], '-106.418890, 31.719543', $this->corners[2], $this->corners[3]])
        ->call('saveElement')->assertHasErrors('form.points.1');

    expect(Building::count())->toBe(0);
});

it('MP-11: una esquina fuera del campus es un error en las coordenadas', function () {
    ($this->form)()->set('form.code', 'Z')->set('form.name', 'Edificio Z')->set('form.category', 'Salones')->set('form.floors', 1)
        ->set('form.points', ['31.719543, -106.411000', '31.719543, -106.410500', '31.719362, -106.410500', '31.719362, -106.411000'])
        ->call('saveElement')->assertHasErrors('form.points');
});

it('edita, cambia la foto, la quita, oculta y vuelve a mostrar', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create();

    ($this->form)($element->id)->assertSet('form.code', $element->building->code)
        ->set('photo', UploadedFile::fake()->image('frente.jpg', 2000, 1500))->call('saveElement')->assertHasNoErrors();
    expect($element->fresh()->attributes['photo'])->toStartWith("/mapa/foto/{$element->id}/");

    ($this->form)($element->id)->call('removePhoto')->call('hideElement');
    expect($element->fresh())->is_active->toBeFalse()->and($element->fresh()->attributes)->not->toHaveKey('photo');

    ($this->form)($element->id)->call('showElement');
    expect($element->fresh()->is_active)->toBeTrue();
});

it('no pisa el cambio de otra persona', function () {
    $element = MapElement::factory()->for($this->campus)->building()->create();
    $form = ($this->form)($element->id);
    $this->travel(1)->minutes();
    app(UpdateMapElement::class)->handle($element, ['attributes' => ['description' => 'De otra sesión']]);

    $form->set('form.description', 'La mía')->call('saveElement')->assertHasErrors('form.points');
    expect($element->fresh()->attributes['description'])->toBe('De otra sesión');
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Feature/Facilities/MapElementFormTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar** el componente, las dos vistas de campos y su uso en la página.
- [ ] **Step 4: Correr y ver que pasa**, más `tests/Arch`. Expected: PASS.
- [ ] **Step 5: Commit** — `feat(facilities): edit buildings in the map editor with typed coordinates`

### Task 6: Modo de edición del visor

**Modelo:** fable

**Files:**
- Create: `resources/js/ubicatec/edit.js`
- Modify: `resources/js/ubicatec/app.js`, `resources/js/ubicatec/data.js`, `resources/js/ubicatec/main.js`, `resources/css/ubicatec.css`
- Modify: `app/Modules/Facilities/Livewire/pages/map-editor/map-editor.blade.php`
- Test: `tests/Browser/Facilities/MapEditorTest.php`

**Interfaces:**
- Consumes: el borrador con ids (Task 4); los eventos `map-editor-preview` y `map-editor-reload` (Task 5).
- Produces, en `window.UbicaTec`:
  - `enableEdit({tab})` y `disableEdit()`;
  - `preview({shape, points})`: dibuja encima el contorno en edición, en el color de acento, y lleva la cámara a él. Con `points` vacío lo borra;
  - eventos de ventana `map-element-picked` con `{id}` y `map-point-picked` con `{x, z}` (metros, 2 decimales).

Comportamiento:

- `data.js` conserva el `id` de cada elemento del borrador como `eid` en edificios, espacios, áreas, andadores, entradas y áreas verdes, y `D.TERRAIN_ID`.
- En modo de edición un clic sin arrastre hace las dos cosas: emite `map-point-picked` con el punto del suelo (y = 0) y, si tocó un edificio (o un espacio con el interior abierto), emite `map-element-picked` con su `eid`. No abre fichas ni rutas.
- `ut-editor` en el marco: oculta el panel, el cajón de horario y los controles de ocupación y noche; el visor abre en 2D.
- `main.js`: `map-editor-reload` libera el visor y lo arranca otra vez con la dirección del borrador más `?t=<marca de tiempo>`. `map-editor-preview` llama `preview`.
- La página llama `enableEdit({tab})` al montarse y cada vez que cambia de pestaña (con el patrón de `ubicatec:ready` de `map-picker`), y pasa los eventos de ventana a `$wire.pickElement` y `$wire.readPoint`. Junto a `$pointRead` hay un botón «Copiar» (`navigator.clipboard.writeText`).
- La lógica nueva vive en `edit.js`, que recibe lo que necesita de `app.js` (escena, cámara, `THREE`, `hit`, los índices); `app.js` solo lo conecta.

- [ ] **Step 1: Escribir la prueba que falla**

```php
// tests/Browser/Facilities/MapEditorTest.php
beforeEach(function () {
    config(['nexus.campus_map_3d' => true]);
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    User::factory()->admin()->create(['username' => 'admin.mapa']);
    MapElement::factory()->for($this->campus)->terrain()->create();
    $this->building = MapElement::factory()->for($this->campus)->building()->create(['name' => 'Edificio Y']);
    $this->editor = fn () => visit('/login')->fill('username', 'admin.mapa')->fill('password', 'password')->press('Entrar')->navigate('/editor-del-mapa')->wait(3);
});

it('el visor del editor dibuja el borrador y la vista previa de lo tecleado', function () {
    ($this->editor)()
        ->assertScript('window.UbicaTec.data.BUILDINGS.length', 1)
        ->assertScript('window.UbicaTec.data.BUILDINGS[0].eid', $this->building->id)
        ->assertScript('typeof window.UbicaTec.preview', 'function')
        ->assertScript('(window.UbicaTec.preview({shape: "polygon", points: [[200, 0], [240, 0], [240, 20], [200, 20]]}), window.UbicaTec.state.preview.points.length)', 4)
        ->assertNoJavaScriptErrors();
});

it('tocar un edificio en el visor abre su formulario', function () {
    ($this->editor)()
        ->script('window.dispatchEvent(new CustomEvent("map-element-picked", {detail: {id: "'.$this->building->id.'"}}))')
        ->wait(1)->assertValue('[data-testid="map-form-name"]', 'Edificio Y')
        ->script('window.dispatchEvent(new CustomEvent("map-point-picked", {detail: {x: 0, z: -110.54}}))')
        ->wait(1)->assertSee('31.720543, -106.421424')
        ->assertNoJavaScriptErrors();
});
```

Confirma con `search-docs` de Boost los nombres exactos para evaluar script, navegar y leer el valor de un campo en las pruebas de navegador de Pest 5.

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Browser/Facilities/MapEditorTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar** `edit.js` y sus conexiones.
- [ ] **Step 4: Compilar y correr.** Run: `docker compose exec vite npx vite build` y la prueba, más `tests/Browser/Scheduling/CampusMapTest.php` y `tests/Feature/Scheduling/MapPickerTest.php`. Expected: PASS.
- [ ] **Step 5: Revisión a la vista** (una persona con GPU): teclear las 4 esquinas de un edificio nuevo y ver el contorno aparecer; tocar un edificio y ver su formulario; tocar el suelo y copiar la coordenada. El Inicio y el selector de salón no cambian.
- [ ] **Step 6: Commit** — `feat(scheduling): add an edit mode to the campus map viewer`

### Task 7: Publicar y versiones

**Modelo:** sonnet

**Files:**
- Modify: `app/Modules/Facilities/Livewire/pages/map-editor/map-editor.php`, `map-editor.blade.php`
- Modify: `app/Modules/Facilities/Queries/MapElementQuery.php`
- Modify: `DESIGN.md` (la pantalla «Editor del mapa»: pestañas, lista y formulario a la izquierda, visor a la derecha, publicar y versiones)
- Test: `tests/Feature/Facilities/MapEditorPublishTest.php`, `tests/Browser/Facilities/MapEditorTest.php`

**Interfaces:**
- Consumes: `PublishCampusMap`, `ActivateMapPublication`, `MapElementQuery::unpublishedCount`, `MapElementQuery::violations`.
- Produces:
  - `MapElementQuery::publications(string $campusId): Collection<int, MapPublication>` — las del campus, de la más nueva a la más vieja, con quien publicó.
  - En la página: `publishMap()`, `activatePublication(string $id)`, `bool $showPublish`, `bool $showVersions`, `array $publishErrors`.

- El encabezado muestra «Cambios sin publicar: N» y el botón «Publicar», deshabilitado con N = 0. Si el borrador tiene faltas, muestra además «Fuera de regla: N»; así, al mover el contorno de un edificio, el admin ve cuántos elementos quedaron fuera.
- «Publicar» abre un `x-modal` con el número de cambios. Al confirmar llama `PublishCampusMap`. Si hay faltas, el modal se queda abierto y las lista (`$publishErrors`); los elementos con falta llevan en la lista la etiqueta «Fuera de regla».
- «Versiones» abre un `x-drawer` con cada publicación: fecha y hora, quién, y «En uso» o el botón «Volver a esta versión» (`ActivateMapPublication`).
- Las dos acciones autorizan `publish` de `MapElementPolicy`.

- [ ] **Step 1: Escribir las pruebas que fallan**

```php
// tests/Feature/Facilities/MapEditorPublishTest.php
beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    $this->admin = User::factory()->admin()->create();
    MapElement::factory()->for($this->campus)->terrain()->create();
    $this->building = MapElement::factory()->for($this->campus)->building()->create();
    $this->page = fn (): Testable => Livewire::actingAs($this->admin)->test('facilities::pages.map-editor');
});

it('MP-05: muestra los cambios sin publicar y publica', function () {
    ($this->page)()->assertSee('Cambios sin publicar: 2')->call('publishMap')->assertHasNoErrors()->assertSee('Cambios sin publicar: 0');

    expect(MapPublication::query()->where('is_live', true)->count())->toBe(1);
});

it('MP-12: si el borrador rompe una regla no publica, lista las faltas y marca el elemento', function () {
    MapElement::factory()->for($this->campus)->space($this->building)->create(['name' => 'Cubículo 9', 'kind' => MapElementKind::Office]);
    app(UpdateMapElement::class)->handle($this->building, ['points' => mapLatLng([[100, 100], [140, 100], [140, 120], [100, 120]])]);

    ($this->page)()->call('publishMap')->assertSet('showPublish', true)
        ->assertSee('Fuera de regla: 1')
        ->assertSee('Oficina Cubículo 9: La esquina 1 queda fuera del contorno del edificio.')
        ->set('tab', 'spaces')->assertSee('Fuera de regla');
    expect(MapPublication::count())->toBe(0);
});

it('lista las versiones y vuelve a una anterior', function () {
    $first = app(PublishCampusMap::class)->handle($this->campus);
    MapElement::factory()->for($this->campus)->create();
    app(PublishCampusMap::class)->handle($this->campus);

    ($this->page)()->set('showVersions', true)->assertSee('En uso')->call('activatePublication', $first->id);
    expect($first->fresh()->is_live)->toBeTrue();
});
```

En `tests/Browser/Facilities/MapEditorTest.php`, el flujo crítico del admin: abre el edificio, cambia la descripción a «Laboratorios renovados», guarda, publica, va al Inicio y `assertScript('window.UbicaTec.data.BUILDINGS[0].desc', 'Laboratorios renovados')`.

- [ ] **Step 2: Correr y ver que fallan.** Run: `dx php artisan test --compact tests/Feature/Facilities/MapEditorPublishTest.php tests/Browser/Facilities/MapEditorTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar** publicar, versiones y las etiquetas.
- [ ] **Step 4: Correr y ver que pasan**, más `tests/Arch/NoBrowserDialogsTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** — `feat(facilities): publish the map and switch versions from the editor (MP-05, MP-12)`

---

## Etapa 4 — Espacios interiores (1.105.6)

### Task 8: Guardar un espacio con su salón

**Modelo:** sonnet

**Files:**
- Create: `app/Modules/Facilities/Actions/SaveMapSpace.php`
- Test: `tests/Feature/Facilities/SaveMapSpaceTest.php`

**Interfaces:**
- Consumes: `CreateRoom`, `UpdateRoom`, `AssignRoomOwner`, `CreateMapElement`, `UpdateMapElement`, `MapElementQuery::buildingElement`.
- Produces:

```php
final class SaveMapSpace
{
    /**
     * @param  ?MapElement  $element  null es un alta
     * @param  array{kind: MapElementKind, building_id?: string, floor: int, name?: ?string, points: list<array{0: float, 1: float}>,
     *     attributes?: array<string, mixed>, room?: array{code: string, name?: ?string, type: string, capacity: int, department_id?: ?string}}  $data
     *
     * @throws ValidationException sobre `name`, `kind`, `floor`, `points`, `room.code`, `room.type` o `room.capacity`
     */
    public function handle(Campus $campus, ?MapElement $element, array $data): MapElement;
}
```

Todo en una transacción:

- **Tipo con catálogo** (`hasCatalogRoom()`): `room` es obligatorio.
  - Alta: busca el salón del campus por clave. Existe y ya tiene elemento → error en `room.code`, «El salón :code ya está en el mapa.» Existe sin elemento → lo liga: lo pasa al edificio del espacio y le pone `map_key` = `<key del edificio>|<key del espacio>`, nombre, tipo y capacidad. No existe → `CreateRoom` con esos datos. La `key` del espacio nace de la clave del salón; `name` del elemento es la clave.
  - Edición: `UpdateRoom` con clave, nombre, tipo y capacidad sobre el salón ligado. Su `map_key` no cambia.
  - El departamento dueño se asigna con `AssignRoomOwner` cuando cambia.
- **Tipo sin catálogo:** `name` es obligatorio («El nombre no puede quedar vacío.»). No toca salones.
- **Cambio de tipo:** de un tipo sin catálogo a uno con catálogo aplica el alta del salón y lo liga. Lo demás lo decide `UpdateMapElement` (plan 1, Task 9).

- [ ] **Step 1: Escribir la prueba que falla**

```php
beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'C1']);
    MapElement::factory()->for($this->campus)->terrain()->create();
    $this->building = MapElement::factory()->for($this->campus)->building()->create(['key' => 'Edificio Y']);
    $this->actingAs(User::factory()->admin()->create());
    $this->points = mapLatLng([[2, 2], [8, 2], [8, 10], [2, 10]]);
    $this->classroom = fn (array $room = [], ?MapElement $element = null): MapElement => app(SaveMapSpace::class)->handle($this->campus, $element, [
        'kind' => MapElementKind::Classroom, 'building_id' => $this->building->building_id, 'floor' => 1, 'points' => $this->points,
        'room' => ['code' => '910', 'type' => 'aula', 'capacity' => 35, ...$room],
    ]);
});

it('MP-09: un salón nuevo del mapa nace también en el catálogo de Salones', function () {
    $space = ($this->classroom)();

    expect($space)->key->toBe('910')->name->toBe('910')
        ->and($space->room)->code->toBe('910')->capacity->toBe(35)->map_key->toBe('Edificio Y|910')->building_id->toBe($this->building->building_id)
        ->and($space->room->type)->toBe(RoomType::Aula);
});

it('MP-09: liga un salón del catálogo que no estaba en el mapa y rechaza uno que ya está', function () {
    $room = Room::factory()->for($this->campus)->create(['code' => '910', 'map_key' => null]);
    $space = ($this->classroom)();

    expect($space->room_id)->toBe($room->id)->and($room->fresh())->map_key->toBe('Edificio Y|910')->building_id->toBe($this->building->building_id)
        ->and(fn () => ($this->classroom)())->toThrow(ValidationException::class, 'El salón 910 ya está en el mapa.');
});

it('al editar cambia la clave y la capacidad del mismo salón sin tocar su map_key', function () {
    $space = ($this->classroom)();
    ($this->classroom)(['code' => '911', 'capacity' => 40, 'name' => 'Aula magna'], $space);

    expect($space->room->fresh())->code->toBe('911')->capacity->toBe(40)->name->toBe('Aula magna')->map_key->toBe('Edificio Y|910')
        ->and(Room::count())->toBe(1);
});

it('un baño vive solo en el mapa y pide nombre', function () {
    $save = fn (?string $name): MapElement => app(SaveMapSpace::class)->handle($this->campus, null, ['kind' => MapElementKind::Restroom, 'building_id' => $this->building->building_id, 'floor' => 1, 'name' => $name, 'points' => $this->points]);

    expect($save('Baños'))->room_id->toBeNull()
        ->and(Room::count())->toBe(0)
        ->and(fn () => $save(''))->toThrow(ValidationException::class, 'El nombre no puede quedar vacío.');
});

it('MP-08: si el espacio se sale del edificio no queda un salón a medias', function () {
    $outside = mapLatLng([[50, 2], [56, 2], [56, 10], [50, 10]]);

    expect(fn () => app(SaveMapSpace::class)->handle($this->campus, null, ['kind' => MapElementKind::Classroom, 'building_id' => $this->building->building_id, 'floor' => 1, 'points' => $outside, 'room' => ['code' => '910', 'type' => 'aula', 'capacity' => 35]]))
        ->toThrow(ValidationException::class, 'queda fuera del contorno del edificio')
        ->and(Room::count())->toBe(0);
});

it('una oficina que pasa a ser salón recibe su salón del catálogo', function () {
    $office = app(SaveMapSpace::class)->handle($this->campus, null, ['kind' => MapElementKind::Office, 'building_id' => $this->building->building_id, 'floor' => 1, 'name' => 'Cubículo 1', 'points' => $this->points]);
    $classroom = ($this->classroom)([], $office);

    expect($classroom->fresh())->kind->toBe(MapElementKind::Classroom)->key->toBe('Cubículo 1')
        ->and($classroom->room->map_key)->toBe('Edificio Y|Cubículo 1');
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Feature/Facilities/SaveMapSpaceTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar `SaveMapSpace`.**
- [ ] **Step 4: Correr y ver que pasa.** Expected: PASS (6 pruebas).
- [ ] **Step 5: Commit** — `feat(facilities): save a map space with its catalog room (MP-08, MP-09)`

### Task 9: Pestaña Espacios

**Modelo:** sonnet

**Files:**
- Create: `app/Modules/Facilities/Views/map-editor/fields/space.blade.php`
- Modify: `map-element-form.php`, `map-element-form.blade.php`, `map-editor.php`, `map-editor.blade.php`
- Modify: `resources/js/ubicatec/edit.js`
- Test: `tests/Feature/Facilities/MapElementFormTest.php` (agregar), `tests/Feature/Facilities/MapEditorPageTest.php` (agregar)

**Interfaces:**
- Consumes: `SaveMapSpace` (Task 8), `MapElementQuery::forList` con `$buildingId` y `$floor`.
- Produces: en la página, `#[Url] ?string $buildingFilter = null` y `#[Url] ?int $floorFilter = null`.

- La lista de Espacios se filtra por edificio (obligatorio para dar de alta) y por piso. «Nuevo espacio» abre el formulario con ese edificio y ese piso ya puestos.
- Campos: edificio (solo lectura al editar), piso, tipo, nombre, esquinas, descripción, palabras de búsqueda y foto. Con tipo salón o laboratorio, en lugar del nombre: clave, nombre (opcional), tipo de salón (`RoomType`; por omisión Aula para salón y Laboratorio para laboratorio), capacidad y departamento dueño.
- Los errores `room.code`, `room.type` y `room.capacity` caen en `form.room_code`, `form.room_type` y `form.capacity`.
- La cancha y el estacionamiento interiores se editan aquí, sin campos de catálogo.
- `edit.js`: con la pestaña `spaces`, al tocar un edificio se abre su interior en el piso del filtro; `map-element-picked` sale al tocar un espacio.

- [ ] **Step 1: Escribir las pruebas que fallan**

```php
// MapElementFormTest.php (agregar)
it('MP-09: el formulario de un salón pide los datos del catálogo y lo da de alta en los dos lados', function () {
    $building = MapElement::factory()->for($this->campus)->building()->create(['key' => 'Edificio Y']);
    $inside = collect([[2, 2], [8, 2], [8, 10], [2, 10]])->map(fn (array $m): string => MapCoordinate::format(...app(MapProjection::class)->toLatLng(...$m)))->all();

    Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'spaces', 'elementId' => null, 'parentId' => $building->building_id])
        ->assertSet('form.building_id', $building->building_id)
        ->set('form.kind', 'classroom')->assertSet('form.room_type', 'aula')
        ->set('form.floor', 1)->set('form.room_code', '910')->set('form.capacity', 35)->set('form.points', $inside)
        ->call('saveElement')->assertHasNoErrors();

    expect(Room::query()->sole())->code->toBe('910')->map_key->toBe('Edificio Y|910');
});

it('MP-08: un espacio fuera de su edificio es un error en las coordenadas', function () {
    $building = MapElement::factory()->for($this->campus)->building()->create();
    $form = fn (): Testable => Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'spaces', 'elementId' => null, 'parentId' => $building->building_id])
        ->set('form.kind', 'office')->set('form.floor', 1)->set('form.name', 'Cubículo 1');

    $form()->set('form.points', $this->corners)->call('saveElement')->assertHasErrors('form.points');
});
```

En `MapEditorPageTest.php`: la pestaña `spaces` con `buildingFilter` y `floorFilter` lista solo los espacios de ese edificio y ese piso.

- [ ] **Step 2: Correr y ver que fallan.** Run: `dx php artisan test --compact tests/Feature/Facilities/MapElementFormTest.php tests/Feature/Facilities/MapEditorPageTest.php`. Expected: FAIL en las nuevas.
- [ ] **Step 3: Implementar** los campos, los filtros y el cambio de `edit.js`.
- [ ] **Step 4: Compilar y correr**, más `tests/Browser/Facilities/MapEditorTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** — `feat(facilities): edit interior spaces and their catalog rooms in the map editor`

---

## Etapa 5 — Entradas, andadores y áreas (1.105.7)

### Task 10: Entradas, andadores y áreas

**Modelo:** sonnet

**Files:**
- Create: `app/Modules/Facilities/Views/map-editor/fields/entrance.blade.php`, `walkway.blade.php`, `area.blade.php`
- Modify: `map-element-form.php`, `map-element-form.blade.php`
- Test: `tests/Feature/Facilities/MapElementFormTest.php` (agregar)

**Interfaces:**
- Consumes: `CreateMapElement`, `UpdateMapElement`.

- **Entradas:** edificio (lista de los edificios del mapa; solo lectura al editar), nombre (por omisión «Entrada») y una coordenada. Nace con `estimated` en false. Guardar una entrada desde el formulario manda `estimated` en false aunque sus coordenadas no cambien: el admin ya la confirmó.
- **Andadores:** ancho en metros (por omisión 3) y puntos. Sin nombre: en la lista aparecen como «Andador» y su número de `key`.
- **Áreas:** tipo (estacionamiento, cancha o área verde; solo lectura al editar), nombre (no para área verde), esquinas y, si es cancha, deporte (Fútbol, Fútbol americano, Béisbol, Basquetbol).
- **Terreno del campus:** sale en la lista de Áreas, primero. Su formulario solo tiene esquinas; no tiene «Ocultar» y no se puede dar de alta otro.

- [ ] **Step 1: Escribir las pruebas que fallan**

```php
it('da de alta una entrada, un andador y una cancha desde su pestaña', function () {
    $building = MapElement::factory()->for($this->campus)->building()->create();
    $at = fn (array $meters): array => collect($meters)->map(fn (array $m): string => MapCoordinate::format(...app(MapProjection::class)->toLatLng(...$m)))->all();
    $form = fn (string $tab, ?string $parent = null): Testable => Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => $tab, 'elementId' => null, 'parentId' => $parent]);

    $form('entrances', $building->building_id)->assertSet('form.name', 'Entrada')->assertCount('form.points', 1)->set('form.points', $at([[20, 21]]))->call('saveElement')->assertHasNoErrors();
    $form('walkways')->assertSet('form.width', 3)->assertCount('form.points', 2)->set('form.points', $at([[0, 30], [50, 30]]))->call('saveElement')->assertHasNoErrors();
    $form('areas')->set('form.kind', 'court')->set('form.name', 'Cancha nueva')->set('form.sport', 'basketball')->set('form.points', $at([[200, 100], [230, 100], [230, 115], [200, 115]]))->call('saveElement')->assertHasNoErrors();

    expect(MapElement::query()->where('kind', MapElementKind::Entrance)->sole()->attributes['estimated'])->toBeFalse()
        ->and(MapElement::query()->where('kind', MapElementKind::Walkway)->sole()->attributes['width'])->toEqual(3)
        ->and(MapElement::query()->where('kind', MapElementKind::Court)->sole()->attributes['sport'])->toBe('basketball');
});

it('una entrada lejos de su edificio y un andador demasiado angosto son errores en su campo', function () {
    $building = MapElement::factory()->for($this->campus)->building()->create();
    $at = fn (array $meters): array => collect($meters)->map(fn (array $m): string => MapCoordinate::format(...app(MapProjection::class)->toLatLng(...$m)))->all();
    $form = fn (string $tab, ?string $parent = null): Testable => Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => $tab, 'elementId' => null, 'parentId' => $parent]);

    $form('entrances', $building->building_id)->set('form.points', $at([[20, 35]]))->call('saveElement')->assertHasErrors('form.points');
    $form('walkways')->set('form.width', 0.3)->set('form.points', $at([[0, 30], [50, 30]]))->call('saveElement')->assertHasErrors('form.width');
});

it('el terreno del campus se edita pero no se oculta ni se da de alta otro', function () {
    $terrain = MapElement::query()->where('kind', MapElementKind::Terrain)->sole();

    Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'areas', 'elementId' => $terrain->id])
        ->assertDontSee('Ocultar del mapa')->call('hideElement')->assertForbidden();
    Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'areas', 'elementId' => null])
        ->assertDontSee('Terreno del campus');
});
```

- [ ] **Step 2: Correr y ver que fallan.** Run: `dx php artisan test --compact tests/Feature/Facilities/MapElementFormTest.php`. Expected: FAIL en las nuevas.
- [ ] **Step 3: Implementar** las tres vistas de campos y sus ramas en el componente.
- [ ] **Step 4: Correr y ver que pasan.** Expected: PASS.
- [ ] **Step 5: Commit** — `feat(facilities): edit entrances, walkways, areas and the campus terrain`

### Task 11: Elegir andadores, áreas y entradas en el visor

**Modelo:** fable

**Files:**
- Modify: `resources/js/ubicatec/edit.js`
- Test: `tests/Browser/Facilities/MapEditorTest.php` (agregar)

**Interfaces:**
- Produces: `window.UbicaTec.elementAt({x, z}, tab)` → el `eid` del elemento de esa pestaña en ese punto, o null. El clic en modo de edición lo usa para emitir `map-element-picked`.

Qué se elige según la pestaña activa, con el punto del suelo que se tocó:

- `walkways`: el tramo más cercano, si queda a no más de la mitad de su ancho más 1.5 m.
- `entrances`: la entrada más cercana, a 3 m o menos.
- `areas`: el área (estacionamiento, cancha o área verde) que contiene el punto; si ninguna, y el punto cae dentro del terreno, el terreno.
- `parkings`: el estacionamiento que contiene el punto.
- `buildings` y `spaces` siguen con el rayo sobre las mallas (Tasks 6 y 9).

- [ ] **Step 1: Escribir la prueba que falla**

```php
it('elige el andador, el área o la entrada que corresponde a la pestaña', function () {
    $walk = MapElement::factory()->for($this->campus)->walkway()->create(['points' => mapLatLng([[0, 30], [50, 30]]), 'attributes' => ['width' => 3]]);
    $green = MapElement::factory()->for($this->campus)->create(['points' => mapLatLng([[200, 200], [220, 200], [220, 220], [200, 220]])]);
    $door = MapElement::factory()->for($this->campus)->entrance($this->building)->create(['points' => mapLatLng([[20, 21]])]);
    $terrain = MapElement::query()->where('kind', MapElementKind::Terrain)->sole();

    ($this->editor)()
        ->assertScript('window.UbicaTec.elementAt({x: 25, z: 31.5}, "walkways")', $walk->id)
        ->assertScript('window.UbicaTec.elementAt({x: 25, z: 36}, "walkways")', null)
        ->assertScript('window.UbicaTec.elementAt({x: 210, z: 210}, "areas")', $green->id)
        ->assertScript('window.UbicaTec.elementAt({x: -250, z: -250}, "areas")', $terrain->id)
        ->assertScript('window.UbicaTec.elementAt({x: 21, z: 22}, "entrances")', $door->id)
        ->assertNoJavaScriptErrors();
});
```

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Browser/Facilities/MapEditorTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar `elementAt`** y usarlo en el clic del modo de edición.
- [ ] **Step 4: Compilar y correr.** Expected: PASS.
- [ ] **Step 5: Commit** — `feat(scheduling): pick walkways, areas and entrances in the map edit mode`

---

## Etapa 6 — Cajones (1.105.8)

### Task 12: Filas de cajones

**Modelo:** sonnet

**Files:**
- Create: `app/Modules/Facilities/Views/map-editor/fields/stall-row.blade.php`
- Modify: `map-element-form.php`, `map-element-form.blade.php`, `map-editor.php`, `map-editor.blade.php`
- Modify: `app/Modules/Facilities/Support/CampusMapPayload.php` (si `st` aún no sale)
- Test: `tests/Feature/Facilities/MapElementFormTest.php` (agregar), `tests/Feature/Facilities/CampusMapPayloadTest.php` (agregar)

**Interfaces:**
- Consumes: `CreateMapElement` con `parent_id`; `MapElementQuery::forList` con `$parentId`.
- Produces: en la página, `#[Url] ?string $parkingFilter = null`. En la publicación, `st`: `{a, b, n, t, side, depth}` por fila activa de un estacionamiento activo.

- La pestaña Estacionamientos lista los estacionamientos; al elegir uno, lista sus filas y deja dar de alta otra.
- Campos de una fila: inicio y fin (dos coordenadas), número de cajones, tipo (Normal, Discapacitados, Motos), lado (Izquierda, Derecha, Ambos; «visto del inicio al fin») y fondo en metros. Al cambiar el tipo a Motos el fondo pasa a 2.2; a los otros, 5. Debajo del número de cajones se lee el ancho que resulta: «Cada cajón: 2.5 m».
- En la lista una fila se nombra «Fila» y su número, con su tipo y sus cajones.

- [ ] **Step 1: Escribir las pruebas que fallan**

```php
// MapElementFormTest.php (agregar)
it('MP-10: da de alta una fila de cajones dentro de su estacionamiento', function () {
    $parking = MapElement::factory()->for($this->campus)->parking()->create();
    $at = fn (array $m): string => MapCoordinate::format(...app(MapProjection::class)->toLatLng(...$m));
    $form = fn (): Testable => Livewire::actingAs($this->admin)->test('facilities::components.map-element-form', ['tab' => 'parkings', 'elementId' => null, 'parentId' => $parking->id]);

    $form()->assertSet('form.depth', 5)->assertSet('form.side', 'left')
        ->set('form.stall', 'motorcycle')->assertSet('form.depth', 2.2)
        ->set('form.stall', 'accessible')->assertSet('form.depth', 5)
        ->set('form.points', [$at([105, 5]), $at([130, 5])])->set('form.count', 10)->assertSee('Cada cajón: 2.5 m')
        ->call('saveElement')->assertHasNoErrors();
    $form()->set('form.points', [$at([95, 5]), $at([130, 5])])->set('form.count', 10)->call('saveElement')->assertHasErrors('form.points');
    $form()->set('form.points', [$at([105, 5]), $at([130, 5])])->set('form.count', 50)->call('saveElement')->assertHasErrors('form.count');

    expect(MapElement::query()->where('kind', MapElementKind::StallRow)->sole())->parent_id->toBe($parking->id)
        ->and(MapElement::query()->where('kind', MapElementKind::StallRow)->sole()->attributes)->toMatchArray(['count' => 10, 'stall' => 'accessible', 'side' => 'left', 'depth' => 5]);
});
```

```php
// CampusMapPayloadTest.php (agregar)
it('publica las filas de cajones de los estacionamientos activos', function () {
    $campus = Campus::factory()->create(['code' => 'C1']);
    MapElement::factory()->for($campus)->terrain()->create();
    $parking = MapElement::factory()->for($campus)->parking()->create();
    MapElement::factory()->for($campus)->stallRow($parking)->create(['attributes' => ['count' => 10, 'stall' => 'accessible', 'side' => 'both', 'depth' => 5]]);
    $hiddenParking = MapElement::factory()->for($campus)->parking()->hidden()->create(['points' => mapLatLng([[100, 100], [160, 100], [160, 130], [100, 130]])]);
    MapElement::factory()->for($campus)->stallRow($hiddenParking)->create();

    $payload = app(CampusMapPayload::class)->build(app(MapElementQuery::class)->draft($campus->id));

    expect($payload['st'])->toBe([['a' => [105.0, 5.0], 'b' => [130.0, 5.0], 'n' => 10, 't' => 'accessible', 'side' => 'both', 'depth' => 5]]);
});
```

- [ ] **Step 2: Correr y ver que fallan.** Run: `dx php artisan test --compact tests/Feature/Facilities/MapElementFormTest.php tests/Feature/Facilities/CampusMapPayloadTest.php`. Expected: FAIL en las nuevas.
- [ ] **Step 3: Implementar** la pestaña, los campos y `st`.
- [ ] **Step 4: Correr y ver que pasan.** Expected: PASS.
- [ ] **Step 5: Commit** — `feat(facilities): capture parking stall rows in the map editor (MP-10)`

### Task 13: Dibujo de los cajones

**Modelo:** fable

**Files:**
- Create: `resources/js/ubicatec/stalls.js`
- Modify: `resources/js/ubicatec/app.js`, `resources/js/ubicatec/edit.js`
- Test: `tests/Browser/Facilities/MapEditorTest.php` (agregar)

**Interfaces:**
- Consumes: `D.STALLS` (`{a, b, n, t, side, depth}`, más `eid` en el borrador).
- Produces:
  - `stalls.js` exporta `stallStrips(row)` → `{lines: [[p1, p2], …], fills: [[p1, p2, p3, p4], …]}`, en metros, sin three.js;
  - `window.UbicaTec.stalls()` → `{rows, lines, fills, meshes}`;
  - en la pestaña `parkings`, `elementAt` devuelve la fila cuya línea de frente queda a 1.5 m o menos, antes que el estacionamiento.

Geometría de una fila de `a` a `b`, con `u` = dirección unitaria de `a` a `b` y ancho `w = |b − a| / n`:

- La normal izquierda es `(u.z, −u.x)`: con el norte arriba y caminando de `a` a `b`, es la mano izquierda. La derecha es la opuesta.
- Divisiones: `n + 1` rayas que salen de `a + u · (i · w)`, con largo `depth`, hacia el lado elegido. Con `both`, hacia los dos.
- Línea de frente: una raya de `a` a `b`.
- Tipo `accessible`: además, un relleno azul (`#2F6DB5`) por cajón, del ancho y fondo del cajón.
- Rayas de 0.12 m de ancho, del material `MT.linea`, a 3 cm sobre la losa del estacionamiento.

Todas las rayas del campus van en una sola malla (`cajones_lineas`) y todos los rellenos en otra (`cajones_accesibles`), unidas con `mergeGeoms`, que ya existe. Sin filas, no se crea ninguna.

- [ ] **Step 1: Escribir la prueba que falla**

```php
it('dibuja todos los cajones en dos mallas', function () {
    $parking = MapElement::factory()->for($this->campus)->parking()->create();
    MapElement::factory()->for($this->campus)->stallRow($parking)->create(['attributes' => ['count' => 10, 'stall' => 'normal', 'side' => 'left', 'depth' => 5]]);
    $blue = MapElement::factory()->for($this->campus)->stallRow($parking)->create(['points' => mapLatLng([[105, 20], [113, 20]]), 'attributes' => ['count' => 2, 'stall' => 'accessible', 'side' => 'both', 'depth' => 5]]);

    ($this->editor)()
        ->assertScript('window.UbicaTec.stalls().rows', 2)
        ->assertScript('window.UbicaTec.stalls().lines', 16)
        ->assertScript('window.UbicaTec.stalls().fills', 4)
        ->assertScript('window.UbicaTec.stalls().meshes', 2)
        ->assertScript('window.UbicaTec.elementAt({x: 109, z: 20.5}, "parkings")', $blue->id)
        ->assertNoJavaScriptErrors();
});
```

Cuenta de rayas: la fila de 10 cajones a un lado tiene 11 divisiones y 1 línea de frente (12). La de 2 cajones a ambos lados tiene 3 divisiones, cada una cruzando la línea de frente como una sola raya, y 1 línea de frente (4). Son 16. Rellenos: 2 cajones por lado en la fila azul, 4.

- [ ] **Step 2: Correr y ver que falla.** Run: `dx php artisan test --compact tests/Browser/Facilities/MapEditorTest.php`. Expected: FAIL.
- [ ] **Step 3: Implementar** `stalls.js`, el dibujo en `app.js` y la elección de filas en `edit.js`.
- [ ] **Step 4: Compilar y correr**, más `tests/Browser/Scheduling/CampusMapTest.php`. Expected: PASS.
- [ ] **Step 5: Revisión a la vista** (una persona con GPU): una fila normal, una de discapacitados a ambos lados y una de motos en el estacionamiento principal; se ven sobre la losa, sin parpadeo, y el mapa no se siente más lento en un celular.
- [ ] **Step 6: Commit** — `feat(scheduling): draw parking stalls as two merged meshes`

---

## Etapa 7 — Limpieza (release posterior)

### Task 14: Quitar los archivos y el lector actuales

**Modelo:** haiku

**Condición para empezar:** `facilities:import-campus-map` ya corrió en producción (está anotado en «Comandos de una sola vez») y ya salió a producción un release con el plan 1. Antes de borrar, confirmar con el usuario de dónde saca su mapa una instalación nueva: sin los archivos, solo de un respaldo.

**Files:**
- Delete: `public/ubicatec/geo/piso0.json`, `piso1.json`, `piso2.json`, `accesos.json` y `arboles.json` (este último lo agrega la ronda 2: `docs/superpowers/specs/2026-12-07-editor-del-mapa-dibujo-design.md` §6.6; el usuario aceptó guardarlo en el repositorio porque se borra aquí)
- Delete: `app/Modules/Facilities/Support/LegacyCampusMap.php`, `app/Modules/Facilities/Database/Seeders/data/campus-map-c1-info.php`
- Delete: `app/Modules/Facilities/Actions/ImportCampusMap.php`, `app/Modules/Facilities/Console/ImportCampusMapCommand.php` y sus pruebas
- Modify: `app/Modules/Facilities/Queries/CampusMapPublicationQuery.php`, `FacilitiesServiceProvider.php`
- Modify: las pruebas que usan `LegacyCampusMap` como fuente (`CampusMapPayloadTest`, `CampusMapPublicationRouteTest`, `CampusMapPageTest`, `CampusMapTest`): pasan a armar su mapa con factories y `PublishCampusMap`
- Modify: `docs/decisiones/0030-three-js-para-el-mapa-del-campus.md`, `docs/operacion/despliegue.md`

- `CampusMapPublicationQuery::current()` devuelve la publicación viva o null; `find()` solo busca en `map_publications`.
- Las fotos de `public/ubicatec/img/` se quedan: los elementos importados las usan.

- [ ] **Step 1: Cambiar las pruebas** para que no dependan de los archivos, y agregar a `CampusMapPublicationRouteTest.php`:

```php
it('sin publicación viva no hay mapa que servir', function () {
    expect(app(CampusMapPublicationQuery::class)->current(Campus::factory()->create()->id))->toBeNull();
});
```

- [ ] **Step 2: Correr y ver que falla** la prueba nueva. Run: `dx php artisan test --compact tests/Feature/Facilities`.
- [ ] **Step 3: Borrar** los archivos y el código, y simplificar la Query.
- [ ] **Step 4: Suite completa.** Run: `dx php artisan test --compact` y `dx ./vendor/bin/pint`. Expected: PASS.
- [ ] **Step 5: Commit** — `chore(facilities): remove the legacy campus map files and reader`
