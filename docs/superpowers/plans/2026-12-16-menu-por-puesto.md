# Menú por puesto y «Mi puesto» — plan de implementación

> **Para agentes:** SUB-SKILL REQUERIDO: superpowers:subagent-driven-development o superpowers:executing-plans, tarea por tarea. Los pasos usan casillas (`- [ ]`).

**Meta:** que los puestos que no son admin tengan un menú armado por su trabajo, con una columna plegada por etapa, perfiles separados y «Mi puesto» como llegada. El admin no cambia.

**Arquitectura:**
- Core suma lo siguiente:
  - `WorkSection` y la `section` de cada `NavigationItem`;
  - `PositionMenu`, que acomoda por secciones lo que `Navigation::visibleByArea()` ya filtra;
  - un componente de menú nuevo para los que no son admin;
  - la página «Mi puesto», con un registro de paneles (`PositionPanels`) que llenan los módulos desde su provider.
- El dato de en qué etapa va la carga llega por una interfaz de Core (`CurrentLoadMoment`) que implementa AcademicLoad.
- Los permisos, los grants y MN-02, MN-05, MN-06, MN-08 y MN-09 no cambian.

**Stack:** Laravel 13, Octane, Livewire 4 MFC, MaryUI/daisyUI, Tailwind 4, Alpine, Pest 5, PostgreSQL 18.

**Spec:** `docs/superpowers/specs/2026-12-16-menu-por-puesto-design.md`.

## Restricciones globales

- **Worktree y pruebas:**
  - el worktree es `.worktrees/menu-puesto`, en la rama `riel/menu-puesto`;
  - cada fila es una rama `feature/menu-puesto-1.2xx` que sale de `riel/menu-puesto` y vuelve en un solo PR con squash;
  - comando de pruebas: `docker compose exec -T -e DB_DATABASE=nexus_test_menu -w /app/.worktrees/menu-puesto app php artisan test --compact <rutas>`;
  - Pint: `docker compose exec -T -w /app/.worktrees/menu-puesto app ./vendor/bin/pint`.
  - En local solo se corren las pruebas de lo tocado más `tests/Arch`; la suite completa la corre el CI.
- **Desde un worktree** solo se corre `view:clear`. Nunca `cache:clear`, `config:cache` ni `optimize:clear`: Valkey se comparte.
- **Idioma:** código, rutas y commits en inglés; interfaz, documentación y descripciones de pruebas en español.
- **Commits:** convencionales, con el módulo como alcance, por ejemplo `feat(core): …`.
- **Lo que no se toca:**
  - el menú del admin (`core::components.navigation`, `MenuGrid`, `visibleByArea`);
  - `Actor::allowsAny`;
  - las Livewire y las Queries de Scheduling, Staffing y AcademicLoad: son de `riel/pestanas-carga`.
  - De esos módulos sí se tocan los métodos `navigation()` de sus providers y `LoadStatus`, con aviso a nexus-2.
- **Textos exactos de la interfaz:**
  - «Mi puesto», «Mapa del campus», «Busca una pantalla…», «Sin resultados», «Otras etapas», «Ahora:», «Cierra el», «Cambiar a», «Nada pendiente por hoy», «Lo que te toca hoy», «Tu equipo y avisos», «Avance de»;
  - las secciones: «Validación», «Carga del semestre», «Mi departamento», «Mi carrera», «Institución», «Comunicación y Difusión», «Configuración».
- **Topes:** máximo 5 pendientes y 4 medidores. Ancho de la columna: 288 px (ya es `--menu-w` en `layouts/app.blade.php`). Tableta y celular son los cortes `max-desktop` y `max-md` del layout.
- **Al cerrar cada fila:** marcarla en `docs/plan/fase-1-catalogos-importacion.md` con su PR.
- **Reglas de negocio:** MN-10, MN-11 y MN-12 nuevas y MN-01 actualizada, en `docs/dominio/reglas-de-negocio.md`, dentro del PR que las implementa. Lo de §2 del spec va «confirmado el 16 de diciembre de 2026»; las decisiones de este documento, «supuesto por confirmar».

## Foco de revisión

1. Una persona con un solo puesto, con una sola sección visible. Se espera una lista plana sin encabezado y sin columna vacía. (Pruebas en las Tareas 4 y 5.)
2. Jefe o JPD sin cargas en su periodo de carga, o sin periodo de carga. Se espera: sin «Ahora», sin plegado y sin errores. (Tarea 4.)
3. La pantalla actual dentro de «Otras etapas»: se ve abierta y marcada. (Tarea 5.)
4. La JPD con el perfil de docente abre `/mi-puesto`. Se espera su tablero de docente y no el de JPD. (Tarea 8.)
5. Un usuario sin puesto activo (no hay asignaciones) entra. Se espera que no truene: el menú y la llegada caen al comportamiento de hoy. (Tareas 5 y 7.)

---

## Fila 1.200 — Contrato de «Mi puesto»

### Tarea 1: `PendingWork`, `ProgressMetric` y `PositionPanels`

**Archivos:**
- Preparar el worktree: `cp .env .worktrees/menu-puesto/.env`, `composer install` con `-w`, y `createdb -U nexus nexus_test_menu`.
- Crear `app/Modules/Core/Position/PendingWork.php`, `app/Modules/Core/Position/ProgressMetric.php` y `app/Modules/Core/Position/PositionPanels.php`.
- Modificar `app/Modules/Core/ModuleServiceProvider.php` (agregar `positionPanels()`) y `app/Modules/Core/CoreServiceProvider.php` (el singleton, junto al de `Navigation`).
- Pruebas: `tests/Unit/Core/PositionPanelsTest.php`.

**Interfaces:**
- **Produce:**
  - `final readonly class PendingWork(string $label, int $count, string $route, array $params = [], string $tone = 'info', bool $primary = false)`. `$tone` es `'warning'` o `'info'`; otro valor lanza `InvalidArgumentException`.
  - `final readonly class ProgressMetric(string $label, int $value, int $total)`.
  - `ModuleServiceProvider::positionPanels(): array{pending: list<Closure(Actor): iterable<PendingWork>>, progress: list<Closure(Actor): iterable<ProgressMetric>>}`. Por omisión trae las dos listas vacías.
  - `final readonly class PositionPanels`:
    - `static fromModules(iterable<ModuleServiceProvider>): self`;
    - `pendingFor(Actor): list<PendingWork>`;
    - `progressFor(Actor): list<ProgressMetric>`;
    - constantes `MAX_PENDING = 5` y `MAX_PROGRESS = 4`.

- [ ] **Paso 1. Pruebas que fallan:**
  - `junta los pendientes de todos los módulos y los ordena primero el principal, luego advertencias, luego informativos`: tres closures que devuelven info, warning y primary; espera el orden primary, warning, info.
  - `no muestra más de cinco pendientes ni más de cuatro medidores`.
  - `descarta pendientes con cifra cero`: `count` 0 no sale.
  - `rechaza un tono desconocido`: `new PendingWork(..., tone: 'error')` lanza `InvalidArgumentException`.
  - `con módulos sin paneles devuelve listas vacías`.
- [ ] **Paso 2.** Correr `tests/Unit/Core/PositionPanelsTest.php`. Esperado: FALLA (la clase no existe).
- [ ] **Paso 3.** Implementar. `PositionPanels` es inmutable, como `Navigation`: guarda las closures y no guarda resultados entre peticiones (Octane). Ordena de forma estable con la llave (`!primary`, `tone === 'warning' ? 0 : 1`, orden de registro).
- [ ] **Paso 4.** Correr la prueba y `tests/Arch`. Esperado: PASA.
- [ ] **Paso 5.** Pint y commit: `feat(core): position panel contract for «Mi puesto» (1.200)`. Agregar la fila 1.200 a `docs/plan/fase-1-catalogos-importacion.md`. Abrir el PR hacia `riel/menu-puesto` y avisar a nexus-2 los nombres finales.

## Fila 1.201 — Menú por puesto (opción D)

### Tarea 2: `WorkSection` y la sección de cada entrada

**Archivos:**
- Crear `app/Modules/Core/Enums/WorkSection.php`.
- Modificar `app/Modules/Core/Navigation/NavigationItem.php`.
- Pruebas: `tests/Unit/Core/WorkSectionTest.php`.

**Interfaces:**
- **Produce:**
  - `enum WorkSection: string` con los casos `Validacion`, `CargaSemestre`, `Unidad`, `Comunicacion`, `Configuracion` y `Personal`, en ese orden.
  - `WorkSection::forPlacement(NavigationArea $area, ?NavigationGroup $group): self`, que aplica la tabla de §5.1 del spec.
  - `WorkSection::label(?ScopeKind $scope = null): string`. `Unidad` da «Mi departamento», «Mi carrera» o «Institución» según `ScopeKind`; `Personal` da `''`, porque va sin encabezado.
  - `enum ScopeKind: string { Unit, Career, Institution }` en `app/Modules/Core/Enums/ScopeKind.php`.
  - `NavigationItem` recibe un parámetro nuevo al final, `?WorkSection $section = null`, y el método `section(): WorkSection`, que devuelve `$this->section ?? WorkSection::forPlacement($this->area, $this->group)`.
- **Decisión de implementación** (de este plan, se anota en el spec): la sección se deriva del área y del grupo, y una entrada la declara solo si es una excepción. Cumple «cada pantalla declara su sección» sin tocar ochenta entradas, y evita choques con `riel/pestanas-carga`. Hoy no hay excepciones conocidas.

- [ ] **Paso 1. Pruebas que fallan:**
  - un dataset con las ocho filas de la tabla del spec. Por ejemplo, `(Academico, Validacion) → Validacion`, `(CargaAcademica, Horarios) → CargaSemestre`, `(Administracion, Configuracion) → Configuracion` y `(MiEspacio, null) → Personal`;
  - `la sección declarada gana a la derivada`;
  - `Unidad se nombra por el alcance`: Unit da «Mi departamento», Career «Mi carrera» e Institution «Institución».
- [ ] **Paso 2.** Correr. Esperado: FALLA.
- [ ] **Paso 3.** Implementar.
- [ ] **Paso 4.** Correr `tests/Unit/Core/WorkSectionTest.php`, `tests/Feature/Core/NavigationTest.php` y `tests/Arch`. Esperado: PASA (el menú del admin no cambia).
- [ ] **Paso 5.** Commit: `feat(core): work sections for menu entries (1.201)`.

### Tarea 3: en qué etapa va la carga (`CurrentLoadMoment`)

**Archivos:**
- Crear `app/Modules/Core/Authorization/CurrentLoadMoment.php` (la interfaz) y `app/Modules/Core/Authorization/LoadMoment.php` (el objeto).
- Crear `app/Modules/AcademicLoad/Queries/CurrentLoadMomentQuery.php`.
- Modificar `app/Modules/AcademicLoad/Enums/LoadStatus.php`: agregar `menuGroup(): NavigationGroup` y `calendarStage(): Stage`. Avisar a nexus-2.
- Modificar `app/Modules/AcademicLoad/AcademicLoadServiceProvider.php` para el binding, igual que el de `LoadStages`.
- Pruebas: `tests/Feature/AcademicLoad/CurrentLoadMomentTest.php`.

**Interfaces:**
- **Produce:**
  - `interface CurrentLoadMoment { public function of(Actor $context): ?LoadMoment; }`.
  - `final readonly class LoadMoment(list<string> $statusLabels, list<NavigationGroup> $topGroups, ?CarbonImmutable $closesAt)`.
  - `of()` devuelve null si el puesto activo no está en `AcademicLoadVisibility::HEADS`, si no tiene periodo de carga o si no tiene cargas en su alcance. Mismo alcance que `LoadStages::of()`.
  - Mapeo de `LoadStatus::menuGroup()`: Draft y Proposed → Propuesta; Staffing y Adjusting → Asignacion; Closed, Approved y Published → CierrePublicacion; Reanalysis → Horarios.
  - Mapeo de `LoadStatus::calendarStage()`: Draft y Proposed → Proposal; Staffing → Staffing; Adjusting → Rooms; Closed y Approved → Closing; Published → Publication; Reanalysis → Reanalysis.
  - `statusLabels` va sin repetir, del estado menos avanzado al más avanzado (el orden de los casos de `LoadStatus`).
  - `topGroups` es la unión de los grupos, en el orden de `NavigationGroup`.
  - `closesAt` es el fin más próximo entre las ventanas de `term_stages` del periodo de carga para las `calendarStage()` de esos estados. Es null si no hay ventana.

- [ ] **Paso 1. Pruebas que fallan:**
  - `la JPD con su carga en asignación ve Asignación arriba y el cierre de la ventana de asignación`;
  - `dos cargas en estados distintos juntan los grupos y nombran primero el estado menos avanzado`: propuesta y asignación dan `topGroups [Propuesta, Asignacion]` y las etiquetas en ese orden;
  - `sin ventana en el calendario no hay fecha de cierre`;
  - `el coordinador no tiene momento de carga`: null;
  - `sin periodo de carga no hay momento`: null;
  - `no ve cargas de otro departamento`: alcance negativo.
- [ ] **Paso 2.** Correr. Esperado: FALLA.
- [ ] **Paso 3.** Implementar `CurrentLoadMomentQuery` reutilizando la consulta de alcance de `LoadStagesQuery`, sin repetir el SQL; si hace falta, se extrae un método privado compartido.
- [ ] **Paso 4.** Correr la prueba, `tests/Feature/Core/MenuAvailabilityTest.php` y `tests/Arch`. Esperado: PASA.
- [ ] **Paso 5.** Commit: `feat(academic-load): current load moment for the position menu (1.201)`.

### Tarea 4: `PositionMenu`, el acomodo por secciones

**Archivos:**
- Crear `app/Modules/Core/Navigation/PositionMenu.php`.
- Pruebas: `tests/Feature/Core/PositionMenuTest.php`.

**Interfaces:**
- **Consume:** `Navigation::visibleByArea(Actor)`, `NavigationItem::section()` y `CurrentLoadMoment::of(Actor)`.
- **Produce:**
  - `final readonly class PositionMenu`, scoped, con `for(Actor $context, ?string $route): list<array{section: WorkSection, label: string, entries: list<MenuEntry>, fold: ?array{now: list<string>, closesAt: ?CarbonImmutable, rest: list<array{group: NavigationGroup, entries: list<MenuEntry>}>, open: bool}}>`.
  - También `scopeKind(Actor): ScopeKind`:
    - si alguno de los nombramientos del puesto activo (`heldScopes($active)`) tiene `career_id`, da Career;
    - si no, si tiene `org_unit_id`, da Unit;
    - si no, Institution.
- **Reglas** (spec §5.3):
  - Las secciones van en el orden de `WorkSection` y solo las que tienen entradas.
  - Las entradas de `Personal` salen solo si el puesto activo es Docente o Alumno. Si el puesto activo es Docente o Alumno, solo sale `Personal`.
  - `CargaSemestre` se pliega si `of()` no es null y las entradas fuera de `topGroups` son una o más:
    - `entries` son las de `topGroups` más las que no tienen grupo;
    - `rest` va agrupado por grupo, en el orden de `NavigationGroup`;
    - `open` vale true si `$route` es de alguna entrada de `rest`.
  - Sin plegado, `entries` son todas, en su orden.

- [ ] **Paso 1. Pruebas que fallan**, con `actingAsRole()` y los factories de cargas y periodos que ya existen:
  - `la JPD con la carga en asignación ve Validación, Carga del semestre y Mi departamento, en ese orden`;
  - `la JPD con la carga en asignación ve arriba Asignación y pliega lo demás que MN-06 le deja ver`: `rest` tiene Horarios y Cierre y publicación, y nunca Propuesta;
  - `sin nada fuera de la etapa no hay plegado`: `fold` null;
  - `la JPD no ve Mi carga ni Oferta con su perfil de JPD`;
  - `la JPD con su perfil de docente solo ve lo personal`;
  - `el coordinador ve Mi carrera y su carga sin plegar`;
  - `la Subdirección ve Institución`;
  - `el jefe enfocado solo ve Validación` (con `departmentHeadFocus(true)`);
  - `el jefe sin enfoque no ve Docentes` (MN-08);
  - `con una sola sección, sigue siendo una sección`: el componente decide no poner encabezado;
  - `la pantalla actual dentro de lo plegado deja el plegado abierto`;
  - `sin periodo de carga no hay plegado ni error` (foco 2).
- [ ] **Paso 2.** Correr. Esperado: FALLA.
- [ ] **Paso 3.** Implementar. No vuelve a evaluar permisos: parte de `visibleByArea()`, que ya aplica MN-02, MN-05, MN-06, MN-08 y MN-09. Se registra `scoped` en `CoreServiceProvider`.
- [ ] **Paso 4.** Correr. Esperado: PASA.
- [ ] **Paso 5.** Commit: `feat(core): position menu grouped by work section (1.201)`.

### Tarea 5: el componente del menú por puesto y el cambio en el layout

**Archivos:**
- Crear `app/Modules/Core/Livewire/components/position-navigation/position-navigation.php` y `.blade.php`.
- Modificar `resources/views/layouts/app.blade.php`: `<livewire:core::components.navigation />` queda para el admin activo, y para los demás va `<livewire:core::components.position-navigation />`. La condición sale de `app(Actor::class)->activeRole()`: admin o null usan el de hoy (foco 5).
- Pruebas: `tests/Feature/Core/PositionNavigationTest.php`.

**Interfaces:**
- **Consume:** `PositionMenu::for()`, `PositionMenu::scopeKind()`, `Actor::heldRoles()` y `RoleSummaryQuery`, este para el nombre del puesto y su unidad en la ficha.
- **Marcado:**
  - **Escritorio** (≥ `desktop`): la columna, en este orden:
    1. el buscador «Busca una pantalla…», filtrado con Alpine sobre `data-e`, que oculta las secciones sin resultados, muestra «Sin resultados» y abre el `<details>` mientras hay texto;
    2. la ficha: el puesto, la unidad y, con más de un puesto, el enlace «Cambiar a <puesto>»; ese enlace entra en la Tarea 6;
    3. «Mi puesto» (`route('core.my-position')`, que entra en la Tarea 7; hasta entonces, `core.summary`) y «Mapa del campus» (`route('home')`);
    4. las secciones, con encabezado `<h2>` salvo cuando hay una sola o la sección es `Personal`;
    5. con plegado: la línea «Ahora: <estados unidos con " · "»> y, debajo, «Cierra el <día de la semana> <d> de <mes>» con `translatedFormat`; luego las entradas y `<details>` con «Otras etapas» más la cifra, abierto si `open`.
  - **Tableta** (`max-desktop`): la franja de 64 px, con los iconos de las secciones (los de las maquetas: check-badge, table-cells, building-office-2, megaphone, cog-6-tooth, user-circle) y su nombre visible debajo, en 11 px. La liebre abre la columna encima.
  - **Celular** (`max-md`): la liebre abre una hoja con la misma columna.
  - La entrada actual lleva `aria-current="page"`. Se siguen los tokens de DESIGN.md y las maquetas D.

- [ ] **Paso 1. Pruebas que fallan** (Livewire `Livewire::test` o `get()` sobre una página):
  - `la JPD ve la columna por puesto y no la franja por áreas`;
  - `el admin sigue viendo el menú por áreas`: prueba de no regresión que conserva las aserciones de `NavigationTest`;
  - `pinta Ahora, el cierre y Otras etapas con su cifra`;
  - `la pantalla actual plegada abre Otras etapas y lleva aria-current` (foco 3);
  - `con una sola sección no hay encabezado` (foco 1);
  - `un usuario sin puesto activo ve el menú de siempre` (foco 5).
- [ ] **Paso 2.** Correr. Esperado: FALLA.
- [ ] **Paso 3.** Implementar.
- [ ] **Paso 4.** Correr la prueba, `tests/Feature/Core/NavigationTest.php`, `MenuAvailabilityTest.php`, `MenuHiddenMarkTest.php` y `tests/Arch`. Esperado: PASA. Revisar a ojo con la cuenta de la JPD en un preview del worktree, en 1440, 1024 y 390 px.
- [ ] **Paso 5.** Commit: `feat(core): position navigation column with stage fold (1.201)`.
- [ ] **Paso 6. Documentación:**
  - MN-10 en reglas de negocio, y MN-01 dice que el menú por áreas es el del admin;
  - DESIGN.md, en «Navigation», con un párrafo del menú por puesto;
  - la fila 1.201 en el plan de fase.
  - Abrir el PR de la fila 1.201 (Tareas 2 a 5).

## Fila 1.202 — Perfiles separados

### Tarea 6: lo personal solo en su perfil y «Cambiar a»

**Archivos:**
- Modificar `position-navigation`: la ficha lleva el enlace.
- Modificar `app/Modules/Core/Navigation/PositionMenu.php` solo si hace falta (el filtro ya entró en la Tarea 4).
- Revisar que el buscador Ctrl K, la banda y las páginas recientes no ofrezcan lo personal a la JPD con su perfil de JPD. Si salen de `Navigation::visibleTo()`, se agrega `PositionMenu::visibleItems(Actor): list<NavigationItem>` y se usa ahí solo para quien no es admin.
- Pruebas: `tests/Feature/Core/SeparateProfilesTest.php`.

**Interfaces:**
- **Consume:** `SwitchRole::handle(Role $role)`, que ya existe, y el selector de `context-switcher`.
- **Comportamiento:**
  - con dos puestos, «Cambiar a <el otro>» llama a una acción Livewire `switchTo(string $role)` que usa `SwitchRole` y redirige a `route('core.my-position')`;
  - con tres o más, «Cambiar de puesto» abre el selector de la credencial con el evento que ya usa la banda.

- [ ] **Paso 1. Pruebas que fallan:**
  - `con dos puestos la ficha ofrece Cambiar a Docente y el cambio deja el perfil de docente activo`;
  - `con un solo puesto no hay enlace de cambio`;
  - `la JPD con su perfil de JPD no encuentra Mi carga en el buscador ni en las páginas recientes`;
  - `la pantalla Mi carga sigue abriendo por enlace con el perfil de JPD`: 200, porque `allowsAny` no cambió.
- [ ] **Paso 2.** Correr. Esperado: FALLA.
- [ ] **Paso 3.** Implementar.
- [ ] **Paso 4.** Correr. Esperado: PASA.
- [ ] **Paso 5.** Commit, MN-11 y la fila 1.202. Abrir el PR de la fila 1.202.

## Fila 1.203 — «Mi puesto»

### Tarea 7: ruta, llegada y redirecciones

**Archivos:**
- Modificar `app/Modules/Core/Routes/web.php`: agregar `Route::livewire('/mi-puesto', 'core::pages.my-position')->name('core.my-position')`.
- Crear `app/Modules/Core/Livewire/pages/my-position/my-position.php` y `.blade.php`.
- Modificar `app/Modules/Core/Livewire/pages/home/home.php`: en `mount`, con un puesto activo que no es admin, `redirect()->route('core.my-position')` con 302.
- Modificar `app/Modules/Core/Http/Responses/LoginResponse.php`: si el destino es `home`, sin pendientes (contraseña o aviso), y `HomeDestination::urlFor()` da null, y el puesto activo no es admin ni null, entonces `route('core.my-position')`. SEL-23 sigue primero.
- Pruebas: `tests/Feature/Core/MyPositionRoutesTest.php`.

**Interfaces:**
- **Produce:** la ruta `core.my-position`.
  - En `mount`, con el admin activo, redirige a `core.summary`.
  - Con Docente o Alumno activo, pinta el componente de `HomePanels::for($role)` si existe.
  - Con los demás, pinta el tablero (Tarea 8).

- [ ] **Paso 1. Pruebas que fallan:**
  - `después de entrar, la JPD llega a Mi puesto`;
  - `después de entrar, el admin llega a donde llegaba`;
  - `el docente en su orden de selección sigue llegando a la Oferta` (SEL-23);
  - `/resumen redirige a Mi puesto con otro puesto y no con el admin`;
  - `/mi-puesto redirige al Resumen con el admin`;
  - `la JPD con su perfil de docente ve su tablero de docente en Mi puesto` (foco 4);
  - `un usuario sin puesto activo llega a donde llegaba` (foco 5).
- [ ] **Paso 2.** Correr. Esperado: FALLA.
- [ ] **Paso 3.** Implementar. En `position-navigation`, «Mi puesto» apunta a `core.my-position`.
- [ ] **Paso 4.** Correr la prueba, `tests/Feature/Core/HomePageTest.php` y `HomeCardsTest.php`, y las pruebas de llegada que existan (`grep -rl LoginResponse tests`). Esperado: PASA. Si una prueba vieja de `/resumen` falla para un puesto que no es admin, se ajusta a la redirección: el cambio de comportamiento es intencional y va citado a MN-12.
- [ ] **Paso 5.** Commit: `feat(core): «Mi puesto» route and arrival (1.203)`.

### Tarea 8: el tablero de «Mi puesto»

**Archivos:**
- Crear `app/Modules/Core/Queries/PositionBoardQuery.php`.
- Modificar `my-position.blade.php`.
- Modificar `app/Modules/CatalogValidation/CatalogValidationServiceProvider.php`: sus `positionPanels()` del jefe. Pendiente: «registros de catálogos por validar» → `catalog-validation.review`. Medidor: «Catálogos validados».
- Pruebas: `tests/Feature/Core/MyPositionBoardTest.php` y `tests/Feature/CatalogValidation/PositionPanelsTest.php`.

**Interfaces:**
- **Consume:** `PositionPanels::pendingFor()` y `progressFor()`, `CurrentLoadMoment::of()`, `PositionMenu::scopeKind()`, `NotificationQuery::recent(User, 3)` y `RoleSummaryQuery`.
- **Produce:** `PositionBoardQuery::for(Actor): array{title: string, subtitle: string, progressTitle: ?string, progress: list<ProgressMetric>, pending: list<PendingWork>, team: list<array{userId: string, name: string, role: string}>, notices: Collection}`.
  - `subtitle` es «<puesto> · <unidad> · <periodo de carga>, en <estado>», o sin «, en …» si `of()` es null.
  - `progressTitle` es «Avance de <unidad>» o «Avance de la institución».
  - `team` son los demás usuarios con un nombramiento vigente de jefe, JPD o coordinador en la misma unidad del puesto activo; para el coordinador, la unidad de su carrera. Con alcance de institución va vacío.
- **Marcado:**
  - las cajas con filete del Resumen del docente;
  - una caja sin datos no se pinta;
  - sin pendientes, «Nada pendiente por hoy»;
  - el botón del pendiente principal va relleno y los demás con contorno;
  - las advertencias llevan `o-exclamation-triangle`.

- [ ] **Paso 1. Pruebas que fallan:**
  - `pinta los pendientes que dan los módulos, en su orden, con su botón a la pantalla`, con un módulo de prueba en `tests/Fixtures/Modules` que registra paneles;
  - `sin pendientes dice Nada pendiente por hoy`;
  - `el equipo de la JPD son la jefa y los coordinadores de su departamento y no los de otro`: alcance negativo;
  - `la Subdirección no tiene caja de equipo`;
  - `el encabezado dice el periodo de carga y el estado de la carga`;
  - CatalogValidation: `el jefe ve sus registros por validar como pendiente principal` y `otro puesto no ve ese pendiente`.
- [ ] **Paso 2.** Correr. Esperado: FALLA.
- [ ] **Paso 3.** Implementar.
- [ ] **Paso 4.** Correr. Esperado: PASA. Revisar a ojo con la JPD, el coordinador y la jefa en 1440 y 390 px.
- [ ] **Paso 5.** Commit, MN-12 y la fila 1.203. Abrir el PR de la fila 1.203 (Tareas 7 y 8). Avisar a nexus-2 que ya puede escribir sus closures.

## Fila 1.204 — Página de «no disponible» y descripciones

### Tarea 9: página de «no disponible» dentro del shell

**Archivos:**
- Modificar `app/Modules/Core/Navigation/NavigationItem.php`: agregar al final el parámetro `?Closure $unavailableMessage = null` (`Closure(Actor): ?string`).
- Crear `app/Modules/Core/Queries/UnavailablePageQuery.php` y `resources/views/errors/403.blade.php`.
- Modificar `app/Modules/Scheduling/SchedulingServiceProvider.php`: solo `navigation()`, con el texto de Horarios.
- Pruebas: `tests/Feature/Core/UnavailablePageTest.php`.

**Interfaces:**
- **Produce:** `UnavailablePageQuery::for(?string $route, Actor): ?array{title: string, reason: string, hint: ?string}`.
  - `title` es el `label` de `Navigation::forRoute()`.
  - `reason` es el de `whyUnavailable`, o el mensaje de MN-06 si `AcademicLoadVisibility::closesFor()` es true.
  - `hint` es el de `unavailableMessage`.
  - Devuelve null si la ruta no es de una entrada del menú, o si no está cerrada por el periodo ni por la etapa.
- **La vista `errors/403`:**
  - con sesión y `for()` no null: el layout `app` (banda y menú), el título, el motivo y el texto de ayuda;
  - en cualquier otro caso: la página 403 de siempre de Laravel, con `@include` de `errors::403` o la que haya. Se conserva el estado 403.
- **Textos de Horarios** (de nexus-2, verbatim; los datos vienen de `CurrentLoadMoment`, `term_stages` y la modalidad):
  - antes de su etapa: «Horarios abre en la etapa {etapa}, el {fecha de inicio}. Mientras, revisa la carga de tu {carrera|departamento} en «Validar la carga».»;
  - con la carga cerrada o publicada: «La carga de {departamento} ya está {cerrada|publicada}; los horarios se consultan en «Horarios publicados».»;
  - si en esa modalidad la carga no lleva horario: «En {modalidad} la carga no lleva horario por bloques; no hay nada que acomodar aquí.»

- [ ] **Paso 1. Pruebas que fallan:**
  - `una pantalla cerrada por la etapa muestra su nombre, su motivo y la ayuda dentro del shell, con 403`;
  - `una pantalla cerrada por el periodo muestra el motivo de whyUnavailable`;
  - `un 403 de permiso sin motivo de periodo ni etapa conserva la página de siempre`;
  - `Horarios antes de su etapa dice cuándo abre`.
- [ ] **Paso 2.** Correr. Esperado: FALLA.
- [ ] **Paso 3.** Implementar.
- [ ] **Paso 4.** Correr la prueba y `tests/Feature/Core/AcademicLoadVisibility*`. Esperado: PASA.
- [ ] **Paso 5.** Commit: `feat(core): unavailable page inside the shell (1.204)`.

### Tarea 10: descripciones de los puestos

**Archivos:**
- Modificar `app/Modules/Core/Enums/Role.php`, en `description()`.
- Pruebas: las que ya revisan las descripciones (`grep -rl "description()" tests`).

- [ ] **Paso 1.** Reescribir las descripciones que prometen pantallas que dependen de la etapa. La regla: lo que hace el puesto en el proceso, en segunda persona, sin verbos de pantallas.
  - Coordinador: «Analizas el avance de los alumnos de tu carrera en tu modalidad, propones qué materias y cuántos grupos abrir y revisas que los horarios y la carga cubran a tus alumnos; si tu nombramiento es de un campus, ves toda la propuesta y cambias lo de tu campus.»
  - Las demás se revisan con el mismo criterio y se cambian solo si prometen algo así.
- [ ] **Paso 2.** Correr las pruebas que las citan; actualizar los textos esperados.
- [ ] **Paso 3.** Commit: `fix(core): role descriptions without stage-bound promises (1.204)`. Marcar la fila 1.204. Abrir el PR de la fila 1.204 (Tareas 9 y 10).

## Cierre del riel

- Cuando entren las cinco filas, una revisión final de toda la rama con el modelo más capaz.
- Después, avisar a nexus-2 que `riel/menu-puesto` está listo para entrar a `riel/puesto-y-carga`.
- `riel/puesto-y-carga` entra a develop en un solo PR, con merge commit, cuando también esté `riel/pestanas-carga`, y avisando a los demás rieles. A main solo cuando el usuario lo pida.
