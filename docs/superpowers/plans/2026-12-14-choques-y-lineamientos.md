# Choques configurables y lineamientos del TecNM: plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Que el admin vea, encienda, apague y ajuste cada choque del motor (Bloquea, Avisa o Apagado, con excepción por departamento y candados) y lea, por departamento, los lineamientos vigentes del TecNM que explican por qué Nexus funciona así.

**Architecture:**
- **Catálogo y lectura.** Un catálogo de choques en código y la tabla `rule_settings` (estado y excepción) viven en Core. Los parámetros siguen en `settings`.
- **Configuración inmutable.** Un `RuleConfig` scoped e inmutable lo consumen el validador, el editor, las escrituras, Staffing y los dos motores, estos con el contrato v2.
- **Lineamientos.** Son un catálogo en código (`Core/Guidelines`), ligado a los ids de las reglas.
- **Pantalla.** «Reglas de la carga» (`scheduling.rules`), con dos pestañas en maestro-detalle.

**Tech Stack:** Laravel 13, Octane, Livewire 4 MFC, MaryUI, Pest 5, PostgreSQL 18, servicio Python con OR-Tools CP-SAT.

**Spec:** `docs/superpowers/specs/2026-12-14-choques-y-lineamientos-design.md`. Lo leen siempre los que ejecutan.

## Global Constraints

- Las decisiones del usuario son C1–C13, L1–L5, A1–A7 y M1 (spec §2 y §6.5). Ninguna tarea las reabre.
- Solo el admin edita (`core.rule.update`) y lee los lineamientos (`core.guideline.view`), de fábrica.
- Estados: `blocks`, `warns` y `off`. Cuando hay varios departamentos involucrados, manda el más estricto, con el estado efectivo de cada departamento. En las reglas de salón se suma el departamento dueño (S8).
- **Candados:**
  - HC-01 y HC-02 son físicos.
  - HC-08 tiene candado por el art. 147.
  - HC-24 tiene candado por los arts. 155 y 156.
  - Un candado de lineamiento solo puede salir de un documento oficial y no sustituido.
- **Estados de fábrica:**
  - HC-03 y HC-12 en `warns`, que reemplaza el parámetro `scheduling.closing_waives_planned_conflicts`.
  - HC-08, HC-23 y HC-24 en `warns`.
  - El resto de las HC, en `blocks`.
  - SC, por su peso: 0 = Apagado.
- **Cargas publicadas:** conservan su foto de configuración. Una carga reabierta o en re-análisis toma la viva. Una publicada antes de esta función usa la configuración de fábrica.
- **HC-04 en Avisa o Apagado:** límite exterior de 7:00 a 22:00, de lunes a viernes (art. 157). Una ventana propia que trae sábado se conserva completa.
- **HC-24:**
  - Aplica solo a asignatura y carrera.
  - Cuenta por clave TecNM (`subjects.code`), sin las materias que no suman horas (PL-02).
  - Tope de 3.
- **Migraciones** con expand/contract (ADR-0033). No llevan datos literales. Las tablas nuevas van en `public`.
- **Contrato del motor v2:** Python acepta v1 y v2 y se despliega antes que PHP.
- **Pruebas:** TDD con Pest 5. Cada regla HC, SC o RC se nombra en su prueba. Cada pantalla lleva su prueba negativa de alcance. En local solo pruebas filtradas más `tests/Arch`, una corrida a la vez y como máximo 4 procesos. La suite completa la corre el CI.
- **PR:** uno por sub-tarea, squash a `riel/choques-lineamientos`, con CI verde y revisión cruzada. La rama es `feature/<issue>-<slug>` y su worktree, `.worktrees/feature-<issue>-<slug>`.
- **Idiomas:** código y commits en inglés; interfaz, documentación y descripciones de prueba en español, con tuteo. Nunca diálogos del navegador (ADR-0023).

## Review Focus

1. **Excepción de departamento con grupos de dos departamentos.** Un departamento relaja HC-03 y la cohorte tiene un grupo de otro departamento que bloquea: el choque debe bloquear. Prueba en 1d (`RuleConfig`) y en 2c (`RuleGate` con dos grupos).
2. **Regla apagada con choques ya abiertos.** Al recalcular, sus `schedule_conflicts` se resuelven en las cargas vivas y no en las publicadas. Prueba en 2d.
3. **Carga publicada y luego reabierta.** Debe pasar de la foto a la configuración viva y recalcular. Prueba en 2b y 2d.
4. **Intento de apagar una regla con candado por cualquier vía** (Action, Livewire o parámetro de sobrecupo en HC-08). Debe rechazarse con su explicación. Prueba en 1c y 8c.
5. **Motor con una regla en Avisa.** Un grupo que solo cabe cometiéndola se acomoda con el aviso en vez de quedar sin horario. Si cabe sin cometerla, no la comete. Prueba en 6c, 6d y 7e.

## Resoluciones del integrador

Pendientes que dejó la revisión de coherencia y cómo se resuelven. Son decisiones técnicas o supuestos marcados, no reglas de negocio nuevas.

| # | Tema | Resolución |
|---|---|---|
| R1 | Familias | Son 4 (Docentes, Salones, Grupos y alumno tipo, Estructura), como en la maqueta B elegida. Las SC se reparten entre ellas. El spec §5.1 se ajusta en 1e. |
| R2 | Ventana de HC-04 editable en la pantalla | **Task 8e** (nueva, fila 1.184): en el detalle de HC-04, una tabla por modalidad con `day_start`, `day_end`, `days` y `block_minutes`, que se edita con `UpdateModality` y su permiso `core.modality.update_profile`. |
| R3 | A1, registro del oficio de conformidad | Fuera de este riel: se abre un issue de seguimiento y se pregunta al usuario qué es el oficio (archivo, fecha, quién firma) antes de diseñarlo. |
| R4 | HC-08 en el motor | Siempre limita al motor con `remaining_hours` (decisión del 26 nov 2026), en cualquier estado. 7b lo deja en `hard_rules` por ser regla con candado del motor. 6e lo reporta como entrada. |
| R5 | HC-08 en Bloquea y SEL-05 | Si el admin pone HC-08 en Bloquea, la casilla de SEL-05 ya no deja pasar la banda. Es la consecuencia de Bloquea y se documenta en RC-01. |
| R6 | HC-10 apagado y la selección | Apagar HC-10 no cambia la elegibilidad de salones de SEL-01, que es regla de la selección. Solo deja de pedir préstamo. |
| R7 | Motivo | Mínimo 10 caracteres en Actions y pantalla (supuesto por confirmar, RC-06). |
| R8 | Orden lexicográfico | Igual en los dos motores: grupos programados > avisos > nivel del patrón > SC > hora actual. La heurística PHP (7e, 7f) se alinea. |
| R9 | Supuestos de las partes 02 y 03 | Entran a `reglas-de-negocio.md` como «(supuesto por confirmar)» y se listan en el cuerpo del PR que los introduce. |
| R10 | HC-24 en el motor | Sale como aviso de entrada de `BuildSolverInput`, sin ampliar el contrato con materias por docente. |
| R11 | Permiso de los parámetros | Los parámetros nuevos de choques llevan `permissionOnly` con `core.rule.update`. «Ventana propia si trae sábado» es la ventana completa del perfil. |
| R12 | Honorarios (A2) y fechas (A6) | Se habla de honorarios solo con quien no tiene plaza de carrera (asignatura) y pasa su nombramiento + `staffing.hours_over_appointment_before_honorarios` (2 de fábrica). A6 cambia solo `TermRules`. Sin comando de datos: las fechas de periodos que ya existen se corrigen en la pantalla de periodos. |
| R13 | Orden de los lineamientos | 11a a 11c se mezclan antes que 10b. |
| R14 | Filtro de vigencia | «Vigentes» = confirmada + probable, con la insignia «vigencia probable». «Por confirmar» = dudosa + toda copia no oficial. «Sustituidos» = sustituido. |

## Issues

| Fila | Issue | Tareas |
|---|---|---|
| 1.177 | #1164 | 1a, 1b, 1c, 1c2, 1d, 1e |
| 1.178 | #1165 | 2a a 2e |
| 1.179 | #1166 | 3a a 3g |
| 1.180 | #1167 | 4 a 4d |
| 1.181 | #1168 | 5 a 5c |
| 1.182 | #1169 | 6a a 6f |
| 1.183 | #1170 | 7a a 7g |
| 1.184 | #1171 | 8a a 8e |
| 1.185 | #1172 | 10 |
| 1.186 | #1173 | 10b |
| 1.187 a 1.189 | #1174 a #1176 | 10c1 a 10c3 |
| 1.190 | #1177 | 11a |
| 1.191 | #1178 | 11b |
| 1.192 | #1179 | 11c |
| 1.193 | #1180 | 11d |
| 1.194 | #1181 | 9a y 9b |

Seguimiento, fuera del riel:
- #1182: drop del trigger de HC-07.
- #1183: borrar la fila de `closing_waives_planned_conflicts`.
- #1184: oficio de conformidad (A1).
- #1185: tope de HC-24.

Cada PR lleva `Refs #<issue>`. El último PR de cada fila lleva `Closes #<issue>`, y en `develop` el issue se cierra a mano. Las filas 1.177 a 1.194 las da de alta 1e como ⬜, y el PR de cierre del riel las marca ✅ con sus PR. Las demás tareas no tocan `docs/plan/`.

## Orden de ejecución (carriles)

1. **Core:** 1e (docs, spec y plan), luego 1a, luego 1b, y después 1c, 1c2 y 1d.
2. **Validador:** 2a a 2e, luego 3a a 3g. La 3g va al final de su carril.
3. **Parámetros y HC-24:** 4 a 4d, luego 5 a 5c. Arranca después de 2c y 3b.
4. **Motor Python:** 6a a 6f, independiente; se puede adelantar.
5. **Motor PHP:** 7a a 7g, después de 6a y de 2c.
6. **Lineamientos:** 10, luego 11a a 11d, luego 10b, luego 10c1 a 10c3.
7. **Pantalla:** 8a a 8e después de 1d, y 9a y 9b después de 10.

Al final, el PR de `riel/choques-lineamientos` a `develop` (merge commit), avisando a las otras sesiones. El drop del trigger de HC-07 y el borrado de la fila de `closing_waives_planned_conflicts` quedan como issues de seguimiento para un release posterior.

---


# Contrato común del plan (lo leen todos los redactores)

Spec: /home/pc/pages/nexus/.worktrees/riel-choques-lineamientos/docs/superpowers/specs/2026-12-14-choques-y-lineamientos-design.md (léelo completo).
Worktree (al día con develop): /home/pc/pages/nexus/.worktrees/riel-choques-lineamientos. Solo lectura para ti: no edites el repo, no git stash, no corras pruebas ni artisan.
Cada tarea del plan = un PR squash a `riel/choques-lineamientos`, desde una rama `feature/<issue>-<slug>` en su worktree `.worktrees/<rama>`; comandos con `docker compose exec -w /app/.worktrees/<rama> app ...`; pruebas: solo las filtradas de lo tocado + `tests/Arch`, `--processes` ≤ 4; Pint sin `--dirty`; todo artisan con `--no-interaction`.
Pest 5 (descripciones de prueba en español), código/commits en inglés, interfaz y docs en español. Cada regla HC/SC/RC citada por su id en docblock y en el nombre de su prueba.

## Nombres fijos (úsalos tal cual; no inventes otros)

Core (a la izquierda de todos: lo consumen AcademicLoad, Scheduling, Solver, Staffing):
- `App\Modules\Core\Enums\RuleState: string` — `Blocks = 'blocks'`, `Warns = 'warns'`, `Off = 'off'`; `rank(): int` (Blocks 2, Warns 1, Off 0); `label(): string` («Bloquea», «Avisa», «Apagado»); `static strictest(RuleState ...$states): RuleState`.
- `App\Modules\Core\Enums\ConflictRuleFamily: string` — `Teachers`, `Rooms`, `Groups`, `Structure` (valores `teachers|rooms|groups|structure`), `label()`: Docentes, Salones, Grupos y alumno tipo, Estructura de la carga.
- `App\Modules\Core\Enums\ConflictRuleKind: string` — `Hard`, `Soft`.
- `App\Modules\Core\Rules\Conflicts\ConflictRuleLock` (readonly): `kind: 'physical'|'guideline'`, `guidelineArticle: ?string` (id de artículo del catálogo de lineamientos, p. ej. `reglamento-docente-tecnm#art-147`).
- `App\Modules\Core\Rules\Conflicts\ConflictRuleDefinition` (readonly): `id`, `kind: ConflictRuleKind`, `family: ConflictRuleFamily`, `label`, `summary`, `allowedStates: list<RuleState>`, `defaultState: RuleState`, `lock: ?ConflictRuleLock`, `parameters: list<string>` (llaves de SettingDefinition), `origin: string`, `appliesTo: list<string>`.
- `App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog` — `static all(): array<string, ConflictRuleDefinition>` (ordenado), `static get(string $id): ConflictRuleDefinition`, `static has(string $id): bool`, `static processRules(): list<array{id:string,label:string,summary:string}>` (HC-14..HC-21 y umbrales en código, solo lectura).
- `App\Modules\Core\Models\RuleSetting` — tabla `rule_settings` (en `public`): `id` uuidv7, `rule` varchar(8), `department_id` uuid null (FK al departamento académico; nulo = base global), `state` (cast RuleState), `reason` text, `updated_by` uuid, timestamps tz; único `(rule, department_id) NULLS NOT DISTINCT`.
- `App\Modules\Core\Actions\SetRuleState::handle(User $actor, string $rule, ?string $departmentId, RuleState $state, string $reason): RuleSetting`
- `App\Modules\Core\Actions\ResetRuleState::handle(User $actor, string $rule, ?string $departmentId, string $reason): void`
- `App\Modules\Core\Events\RuleSettingsChanged` — `public function __construct(public string $rule, public ?string $departmentId)`.
- `App\Modules\Core\Support\RuleConfig` (readonly, inmutable): `stateFor(string $rule, array $departmentIds = []): RuleState` (C5 + S8: el más estricto entre el estado efectivo de cada departamento listado, donde el efectivo es su excepción o, si no tiene, la base; sin departamentos, la base); `isOn(string $rule, array $departmentIds = []): bool` (≠ Off); `blocks(string $rule, array $departmentIds = []): bool`; `param(string $key): mixed`; `snapshot(): array`; `static fromSnapshot(array $snapshot): self`; `static factory(): self` (todo en estado de fábrica).
- `App\Modules\Core\Queries\RuleConfigQuery::current(): RuleConfig` — registrado `scoped` en CoreServiceProvider (`$this->app->scoped(RuleConfig::class, fn () => app(RuleConfigQuery::class)->current())`).
- Permisos en `CorePermission`: `RuleView = 'core.rule.view'`, `RuleUpdate = 'core.rule.update'`, `GuidelineView = 'core.guideline.view'`; de fábrica solo admin (que tiene todo lo declarado). Policy `RuleSettingPolicy` con `AuthorizesActor`.
- Lineamientos: `App\Modules\Core\Guidelines\GuidelineCatalog::documents(): list<GuidelineDocument>`, `::article(string $id): ?GuidelineArticle`; readonly `GuidelineDocument`, `GuidelineArticle`, `GuidelineApplication`; enums `GuidelineValidity` (`Confirmed`, `Probable`, `Doubtful`, `Superseded`), `GuidelineVerdict` (`Complies`, `ApprovedException`, `NotCovered`, `ToReview`).

Scheduling:
- `ScheduleState::ruleConfigFor(?string $loadId): RuleConfig` (mapa carga → config; publicada = snapshot congelado; viva = `RuleConfig` scoped).
- Página `scheduling::pages.rules`, ruta `scheduling.rules` (`/reglas-de-la-carga`), pestañas `?tab=choques|lineamientos`.

Solver contrato v2: `rule_states`, `department_rule_states`, `warn_weights`, parámetros nuevos, `outer_window`; `hard_rules` derivado (Bloquea en la base).

Reglas nuevas en reglas-de-negocio.md: familia **RC-xx** (configuración de choques: RC-01 estados, RC-02 excepción por departamento y el más estricto, RC-03 candados, RC-04 solo admin, RC-05 cargas publicadas congeladas/reabiertas toman la viva, RC-06 motivo obligatorio y bitácora) y **HC-24**. Filas del plan desde **1.177** en `docs/plan/fase-1-catalogos-importacion.md`. ADR nueva **0043** «Configuración de los choques del motor».

## Formato de cada tarea (writing-plans)

### Task N: <nombre>
**Fila del plan:** 1.1xx · **Rama:** `feature/<issue>-<slug>`
**Files:** Create/Modify/Test con rutas exactas (verifica que existan las que modificas).
**Interfaces:** Consumes / Produces con firmas exactas.
Pasos con `- [ ]`: prueba que falla (nombre `it('…')` en español + aserciones clave con los valores del spec), correr filtrada (comando exacto, esperado FAIL), implementar (firma + archivo + valores; cuerpo solo si es un algoritmo no obvio), correr (PASS), Pint, commit (mensaje convencional en inglés con alcance del módulo).
Sin «TBD», sin «manejar casos borde». Una tarea = un PR revisable (de preferencia < 400 líneas netas; si no cabe, divídela en N y Nb).

## Filas del plan asignadas (revisión de coherencia)

Una fila por tarea numerada, un PR por sub-tarea: Task 1 = 1.177 · Task 2 = 1.178 · Task 3 = 1.179 · Tasks 4 y 4b-4d = 1.180 · Tasks 5, 5b y 5c = 1.181 · Task 6 (6a-6f) = 1.182 · Task 7 (7a-7g) = 1.183 · Task 8 (8a-8c) = 1.184 · Task 10 = 1.185 · 10b = 1.186 · 10c1-10c3 = 1.187 a 1.189 · 11a = 1.190 · 11b = 1.191 · 11c = 1.192 · 11d = 1.193 · Task 9 (9a-9b) = 1.194.

Llaves de parámetros nuevas (únicas, reservadas por el catálogo de la Task 1a): `scheduling.room_capacity_overbooking_pct`, `scheduling.quota_overbooking_pct`, `scheduling.lab_space_types`, `scheduling.distinct_rooms_allowed`, `scheduling.typical_student_unique_only`, `scheduling.typical_student_first_semester_packages`, `scheduling.warn_weights` (declaradas en la Task 4, parte 03), `staffing.hours_over_appointment_before_honorarios` (Task 11a). Campos de `rule_params` del contrato del motor: `capacity_overage_percent`, `practice_space_types`.

---


# Parte 1 — Fundamento en Core (Task 1)

Base verificada en el worktree (develop 1075ddc6). Referencias reales que se copian:

- Forma de Action con transacción, `lockForUpdate`, bitácora y evento tras commit: `app/Modules/Core/Actions/ResetSetting.php:15-52` (bitácora con `activity()->performedOn()->event(ActivityEvent::Deleted)->withChanges([...])->log(...)`), `UpdateSetting.php:28-60`, `ToggleMailDispatch.php:23-56` (evento propio `mail_dispatch_toggled`).
- Evento tras commit: `app/Modules/Core/Events/SettingsUpdated.php:13` (`final readonly class ... implements ShouldDispatchAfterCommit`, `use Dispatchable`).
- Modelo: `app/Modules/Core/Models/MailDispatchState.php` (`#[Fillable]`, `HasUuids`, `casts()`); factory: `app/Modules/Core/Database/Factories/MailLogFactory.php` (`#[UseModel]`) y `Models/OrgUnit.php:15-19` (`#[UseFactory]`, `HasFactory`).
- Migración: `app/Modules/Core/Database/Migrations/2026_12_12_000101_create_mail_dispatches_table.php` (`uuid('id')->primary()->default(DB::raw('uuidv7()'))`, `timestampsTz()`). Una tabla nueva pasa `tests/Arch/MigrationSafetyTest.php` sin `#[Contract]`.
- Permisos: `app/Modules/Core/Enums/CorePermission.php` (casos, `label()`, `dimensions()`); candados `adminOnly()` en `CoreServiceProvider.php:511-523` se deciden por el segmento 2 de la clave (`['user','authz',...]`): `rule` y `guideline` NO están en esa lista, así que no son candado y se pueden dar a otros puestos en CF-01 (spec §5.6). El admin tiene todo lo declarado (`PermissionRegistry`, docblock líneas 11-16). `permissions()` ya devuelve `[CorePermission::class]` (`CoreServiceProvider.php:447`).
- Policy: `app/Modules/Core/Policies/SettingPolicy.php` (trait `AuthorizesActor`, `allowsAny()`); convención de descubrimiento Modelo→`Policies/<Modelo>Policy`, `ModuleServiceProvider.php:55-79`. Prueba modelo: `tests/Feature/Core/SettingPolicyTest.php`.
- `scoped` en `CoreServiceProvider.php:149-209` (patrón `$this->app->scoped(X::class, fn (Application $app) => ...)`); Octane reinicia lo scoped por petición/job.
- `org_units.id == departments.id` para departamento académico (`docs/dominio/modelo-de-datos.md`, fila `departments`, FK `departments_id_org_unit_foreign`). Core no puede apuntar a `departments` (Academic está a la derecha; `2026_10_27_000005_create_role_scopes_table.php:12` lo hizo sin FK). **`rule_settings.department_id` lleva FK a `org_units`** (tabla de Core, mismo id).
- Los consumidores de §5.4 (Scheduling, Solver, Staffing, AcademicLoad) NO se tocan en esta parte; solo se les deja la API.

Convenciones de ids de parámetros: el catálogo cita llaves de `SettingDefinition`. Las existentes (verificadas): `staffing.extra_hours_tolerance`, `staffing.honorarios_max_hours`, `staffing.administrative_max_hours`, `staffing.max_hours_with_honorarios`, `staffing.min_campus_travel_minutes` (`StaffingServiceProvider.php:306-318`), `scheduling.weekly_hours_tolerance` (`SchedulingServiceProvider.php:240`), `solver.soft_weights` (`SolverSettings.php:41`; campos `sc_01`…`sc_09`, valores de fábrica 10,6,5,4,3,2,3,2,2 en `SolverSettings::DEFAULT_SOFT_WEIGHTS`). Las llaves **nuevas** que el catálogo reserva (las declaran tareas posteriores en su módulo; en esta parte solo son cadenas del catálogo): `scheduling.typical_student_unique_only`, `scheduling.typical_student_first_semester_packages`, `scheduling.room_capacity_overbooking_pct`, `scheduling.lab_space_types`, `scheduling.quota_overbooking_pct`, `scheduling.distinct_rooms_allowed`, `scheduling.warn_weights` (S3, peso por regla en Avisa, 0-100, de fábrica 50). Ver «Discrepancias».

---

### Task 1a: Enums y catálogo de choques (código, sin base)
**Fila del plan:** 1.177 · **Rama:** `feature/<issue>-rule-catalog`

**Files:**
- Create: `app/Modules/Core/Enums/RuleState.php`
- Create: `app/Modules/Core/Enums/ConflictRuleFamily.php`
- Create: `app/Modules/Core/Enums/ConflictRuleKind.php`
- Create: `app/Modules/Core/Rules/Conflicts/ConflictRuleLock.php`
- Create: `app/Modules/Core/Rules/Conflicts/ConflictRuleDefinition.php`
- Create: `app/Modules/Core/Rules/Conflicts/ConflictRuleCatalog.php`
- Test: `tests/Unit/Core/RuleStateTest.php`, `tests/Unit/Core/ConflictRuleCatalogTest.php`
- Test (arch): `tests/Arch/ConflictRulesTest.php` (nuevo; el candado de «sin listas literales HC-» llega en la tarea de consumidores, aquí solo lo de Core)

**Interfaces:**
- Produces (nombres fijos del contrato):
  - `enum RuleState: string { case Blocks='blocks'; case Warns='warns'; case Off='off'; public function rank(): int; public function label(): string; public static function strictest(RuleState ...$states): RuleState }` — `strictest()` sin argumentos lanza `InvalidArgumentException`; con uno devuelve ese.
  - `enum ConflictRuleFamily: string { Teachers='teachers'; Rooms='rooms'; Groups='groups'; Structure='structure'; label() }`. El spec §5.1 menciona una quinta familia «Preferencias del motor» para las SC; el contrato fija solo cuatro (ver Discrepancias): las SC van en `Groups` (SC-01, SC-02, SC-07), `Rooms` (SC-03), `Teachers` (SC-04, 05, 06, 08, 09).
  - `enum ConflictRuleKind: string { Hard='hard'; Soft='soft' }`.
  - `final readonly class ConflictRuleLock { public function __construct(public string $kind, public ?string $guidelineArticle = null); public static function physical(): self; public static function guideline(string $article): self; public function isPhysical(): bool }` con `kind` en `physical|guideline` (cualquier otro valor lanza `InvalidArgumentException`; `guideline` exige artículo, `physical` no lo lleva).
  - `final readonly class ConflictRuleDefinition` con los campos del contrato en ese orden: `id, kind, family, label, summary, allowedStates (list<RuleState>), defaultState, lock (?ConflictRuleLock), parameters (list<string>), origin (string), appliesTo (list<string>)`. El constructor valida: `defaultState ∈ allowedStates`; con `lock` no `null`, `Off ∉ allowedStates`; con candado físico `allowedStates === [Blocks]`; `kind Soft` ⇒ `allowedStates === [Warns, Off]`. Método `allows(RuleState $state): bool` y `isLocked(): bool`.
  - `final class ConflictRuleCatalog { public static function all(): array<string, ConflictRuleDefinition>; public static function get(string $id): ConflictRuleDefinition; public static function has(string $id): bool; public static function processRules(): list<array{id:string,label:string,summary:string}> }`. `all()` es estático e inmutable: memoiza en una variable local de un método privado `build()`; **sin propiedad estática mutable** (Octane). `get()` de un id ausente lanza `OutOfBoundsException("La regla «X» no está en el catálogo de choques.")`.

**Contenido del catálogo (tabla §5.1; `origin` en el formato `Lineamiento: <id de artículo>` / `Decisión del ITCJ (<fecha>)` / `Supuesto`; `appliesTo` ⊂ `editor, tablero, asignacion, seleccion, motor`):**

| Id | Familia | Estados permitidos | De fábrica | Candado | Parámetros (llaves) | Origen |
|---|---|---|---|---|---|---|
| HC-01 | Teachers | [Blocks] | Blocks | physical | — | Supuesto (la base lo impone con gist; físico) |
| HC-02 | Rooms | [Blocks] | Blocks | physical | — | ídem |
| HC-03 | Groups | [Blocks, Warns, Off] | **Warns** | — | `scheduling.typical_student_unique_only`, `scheduling.typical_student_first_semester_packages` | Decisión del ITCJ (2026-12-14, C7) |
| HC-04 | Groups | B/A/O | Blocks | — | `[]` (los números viven en el perfil de modalidad; aquí vacío y `summary` lo dice) | Supuesto |
| HC-05 | Rooms | B/A/O | Blocks | — | `scheduling.room_capacity_overbooking_pct` | Supuesto |
| HC-06 | Rooms | B/A/O | Blocks | — | `scheduling.lab_space_types` | Supuesto |
| HC-07 | Groups | B/A/O | Blocks | — | `scheduling.quota_overbooking_pct` | Supuesto |
| HC-08 | Teachers | [Blocks, Warns] | **Warns** | guideline `reglamento-docente-tecnm#art-147` | `staffing.extra_hours_tolerance`, `staffing.honorarios_max_hours`, `staffing.hours_over_appointment_before_honorarios` (la declara la Task 11a de la parte 06) | Lineamiento: reglamento-docente-tecnm#art-147 (aviso por decisión del 2026-11-26) |
| HC-09 | Teachers | B/A/O | Blocks | — | — | Supuesto |
| HC-10 | Rooms | B/A/O | Blocks | — | — | Supuesto |
| HC-11 | Rooms | B/A/O | Blocks | — | — | Supuesto |
| HC-12 | Groups | B/A/O | **Warns** | — | `scheduling.weekly_hours_tolerance` | Decisión del ITCJ (2026-12-14, C7) |
| HC-13 | Structure | B/A/O | Blocks | — | — | Supuesto |
| HC-22 | Teachers | B/A/O | Blocks | — | `staffing.administrative_max_hours`, `staffing.max_hours_with_honorarios` | Decisión del ITCJ (2026-11-27) |
| HC-23 | Rooms | [Warns, Off] | Warns | — | `scheduling.distinct_rooms_allowed` | Decisión del ITCJ (2026-12-08) |
| HC-24 | Teachers | [Blocks, Warns] | **Warns** | guideline `reglamento-docente-tecnm#art-156` (el art-155 se cita en `summary`; ver Discrepancias) | — | Lineamiento: reglamento-docente-tecnm#art-156 (C6) |
| SC-01 … SC-08 | Groups/Rooms/Teachers (arriba) | [Warns, Off] | Warns | — | `solver.soft_weights` | Decisión del ITCJ (2026-11-17) |
| SC-09 | Teachers | [Warns, Off] | Warns | — | `solver.soft_weights`, `staffing.min_campus_travel_minutes` | Decisión del ITCJ (2026-11-07) |

`appliesTo` (valores de `editor, tablero, asignacion, seleccion, motor`): `motor` va en HC-01 a HC-13 y SC-01 a SC-09 y **no** en HC-22, HC-23 ni HC-24 (el contrato del motor no trae lo que necesitan; la Task 7d filtra con este dato); el resto de valores lo decide el redactor según §5.4 del spec y se prueba que ninguna lista esté vacía.

`label` y `summary` en español, textos de «Parámetros» unificados (SC-01 «Materias del semestre en horas consecutivas»; HC-01 «Docente en dos lugares a la vez»; HC-02 «Salón doble»; etc.; el redactor toma el resumen de las filas de `docs/dominio/reglas-de-negocio.md:7-64`). `kind` = `Hard` para HC-xx, `Soft` para SC-xx (HC-23 y HC-24 son `Hard` aunque nazcan en Avisa).

`processRules()` devuelve HC-14 a HC-21 en orden (id, `label`, `summary`; texto de `reglas-de-negocio.md:18-29`) más tres filas informativas de umbrales en código con `id` `SEL-03`, `SV-01` y `HC-21` (el HC-21 con «3 caracteres y 10 resultados»; HC-21 ya está en la lista: su `summary` incluye los umbrales, no se repite la fila) — es decir, 8 de proceso + `SEL-03` («+10 lugares», vive en el código) + `SV-01` («20 min», vive en el código) = 10 filas. Verifica los textos de SEL-03 y SV-01 en `reglas-de-negocio.md` antes de redactarlos (secciones «Orden de selección» y «Corridas del motor»).

- [ ] **Step 1: pruebas que fallan** (`tests/Unit/Core/RuleStateTest.php`)
  - `it('ordena Bloquea por encima de Avisa y Apagado (RC-01)')`: `RuleState::Blocks->rank()` 2, `Warns` 1, `Off` 0.
  - `it('strictest devuelve el más estricto de varios (RC-02, C5)')`: `strictest(Off, Warns, Blocks)` es `Blocks`; `strictest(Off, Warns)` es `Warns`; `strictest(Off)` es `Off`; sin argumentos lanza `InvalidArgumentException`.
  - `it('etiqueta los tres estados')`: «Bloquea», «Avisa», «Apagado».
- [ ] **Step 2: pruebas del catálogo** (`tests/Unit/Core/ConflictRuleCatalogTest.php`)
  - `it('RC-01: lista todos los choques de la tabla 5.1 en orden')`: `array_keys(ConflictRuleCatalog::all())` es exactamente `['HC-01','HC-02','HC-03',…,'HC-13','HC-22','HC-23','HC-24','SC-01',…,'SC-09']` (HC-01..HC-13 consecutivos).
  - `it('cada id del catálogo de choques figura en reglas-de-negocio.md')`: recorre `ConflictRuleCatalog::all()` y comprueba `| {id} |` en `docs/dominio/reglas-de-negocio.md` (en `tests/Feature/Core/RuleConfigDocsTest.php`; 1e no puede escribirla porque el catálogo llega con esta tarea).
  - `it('RC-03: HC-01 y HC-02 son físicos y solo admiten Bloquea')`: `lock->kind` `physical`, `allowedStates` `[Blocks]`.
  - `it('RC-03: HC-08 y HC-24 llevan candado de lineamiento y no admiten Apagado')`: `lock->kind` `guideline`, `guidelineArticle` `reglamento-docente-tecnm#art-147` / `#art-156`, `allows(Off)` falso, `allows(Warns)` verdadero.
  - `it('C7: HC-03 y HC-12 arrancan en Avisa; HC-08, HC-23 y HC-24 también; el resto, Bloquea')`: recorre y compara `defaultState` con la tabla.
  - `it('C6: HC-24 de fábrica es Avisa y permite Bloquea')`.
  - `it('las reglas blandas admiten solo Avisa y Apagado')` para SC-01..SC-09 (`kind` Soft).
  - `it('cada parámetro citado por una regla existente es una llave válida')`: toda llave coincide con `/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/` (misma regla que `SettingDefinition`).
  - `it('get de un id desconocido lanza OutOfBoundsException')` y `has('HC-99')` falso.
  - `it('el constructor rechaza un estado de fábrica no permitido o un candado físico con otros estados')` (2 casos con `ConflictRuleDefinition` directo).
  - `it('processRules lista HC-14 a HC-21 y los umbrales que viven en el código')`: 10 filas, `array_column(..., 'id')` empieza con `HC-14` y termina con `SV-01`; cada una con `label` y `summary` no vacíos.
- [ ] **Step 3: arch** `tests/Arch/ConflictRulesTest.php`: `arch('el catálogo de choques no usa Eloquent ni la base')->expect('App\Modules\Core\Rules\Conflicts')->not->toUse(['Illuminate\Database', 'App\Modules\Core\Models'])`; `arch('RuleState y las familias son enums de string')` con `->toBeStringBackedEnums()` sobre los tres enums.
- [ ] **Step 4:** `docker compose exec -w /app/.worktrees/feature-<issue>-rule-catalog app php artisan test --no-interaction --filter='RuleStateTest|ConflictRuleCatalogTest|ConflictRulesTest'` → FAIL (clases inexistentes).
- [ ] **Step 5: implementar** los archivos de «Files» con las firmas de arriba. Algoritmo no obvio, `strictest`: `rank` más alto gana; array vacío lanza. `ConflictRuleCatalog::all()`: `build()` arma la lista en el orden de la tabla y la indexa por id; devolver siempre el mismo arreglo (objetos `readonly`, sin riesgo de mutación).
- [ ] **Step 6:** misma orden de pruebas → PASS; luego `... php artisan test --no-interaction --filter=ModulesTest` (Core no importa módulos a su derecha) → PASS.
- [ ] **Step 7:** `docker compose exec -w /app/.worktrees/feature-<issue>-rule-catalog app ./vendor/bin/pint` y commit `feat(core): add conflict rule catalog and rule states`.

**Tamaño estimado:** ~380 líneas netas (catálogo ~220, enums y valores ~90, pruebas aparte ~230). Si pasa de 400 sin pruebas, mover `processRules()` y su prueba a una 1a-bis.

---

### Task 1b: Tabla `rule_settings`, modelo, factory, permisos y policy
**Fila del plan:** 1.177 · **Rama:** `feature/<issue>-rule-settings-table`

**Files:**
- Create: `app/Modules/Core/Database/Migrations/2026_12_15_000101_create_rule_settings_table.php`
- Create: `app/Modules/Core/Models/RuleSetting.php`
- Create: `app/Modules/Core/Database/Factories/RuleSettingFactory.php`
- Create: `app/Modules/Core/Policies/RuleSettingPolicy.php`
- Modify: `app/Modules/Core/Enums/CorePermission.php` (3 casos, 3 etiquetas; `dimensions()` y `appliesTo()` caen en `default`)
- Test: `tests/Feature/Core/RuleSettingTableTest.php`, `tests/Feature/Core/RuleSettingPolicyTest.php`, ajustar `tests/Feature/Core/AuthorizationMatrixTest.php` solo si enumera todos los permisos del admin (verificar con `grep -n "core\." tests/Feature/Core/AuthorizationMatrixTest.php`; si es una lista cerrada, agregar las tres claves).

**Interfaces:**
- Produces:
  - `RuleSetting extends Model` — `#[Fillable(['rule','department_id','state','reason','updated_by'])]`, `#[UseFactory(RuleSettingFactory::class)]`, `HasFactory, HasUuids`, `$table = 'rule_settings'`, `casts(): ['state' => RuleState::class]`, relaciones `department(): BelongsTo` (a `OrgUnit`, `department_id`) y `updater(): BelongsTo` (a `User`, `updated_by`). Sin `SoftDeletes` (no es catálogo; el reset borra la fila y la bitácora guarda el valor anterior, como `settings`).
  - `RuleSettingFactory::definition()`: `rule` `'HC-03'`, `department_id` null, `state` `RuleState::Blocks`, `reason` fake, `updated_by` `User::factory()`; estados `forDepartment(OrgUnit|string $department)`, `state(RuleState)`.
  - `CorePermission::RuleView = 'core.rule.view'` («Ver la configuración de los choques»), `RuleUpdate = 'core.rule.update'` («Cambiar el estado y los parámetros de los choques»), `GuidelineView = 'core.guideline.view'` («Ver los lineamientos del TecNM y su auditoría»).
  - `RuleSettingPolicy`: `viewAny(User): bool` → `allowsAny(CorePermission::RuleView)`; `update(User $user, ?string $departmentId = null): bool` → `allowsAny(CorePermission::RuleUpdate)`; `viewGuidelines(User): bool` → `allowsAny(CorePermission::GuidelineView)`. Usa `AuthorizesActor` (`app/Modules/Core/Policies/Concerns/AuthorizesActor.php`).
- Migración (tabla en `public`; no hay esquemas por módulo todavía, spec §4): columnas del spec §5.2: `uuid('id')->primary()->default(DB::raw('uuidv7()'))`, `string('rule', 8)`, `foreignUuid('department_id')->nullable()->constrained('org_units')`, `string('state')`, `text('reason')`, `foreignUuid('updated_by')->constrained('users')`, `timestampsTz()`. Después `DB::statement('create unique index rule_settings_rule_department_unique on rule_settings (rule, department_id) nulls not distinct')` y un CHECK `rule_settings_state_check` (`state in ('blocks','warns','off')`). **Sin datos literales** (regla del 24 de noviembre). `down()` hace `Schema::dropIfExists`.

- [ ] **Step 1: pruebas que fallan**
  - `RuleSettingTableTest`:
    - `it('RC-02: la base global y la de un departamento conviven y no se repiten')`: crear `('HC-03', null)` y `('HC-03', $dept)` OK; un segundo `('HC-03', null)` lanza `QueryException` (índice `NULLS NOT DISTINCT`); un segundo `('HC-03', $dept)` también.
    - `it('rechaza un estado fuera de blocks, warns y off')`: `DB::table('rule_settings')->insert([... 'state' => 'bad'])` lanza `QueryException`.
    - `it('castea state a RuleState y exige motivo')`: `RuleSetting::factory()->create(['state' => 'warns'])->state` es `RuleState::Warns`; `reason` null lanza `QueryException` (columna `not null`).
    - `it('department_id apunta a una unidad del organigrama')`: id inexistente lanza `QueryException`.
  - `RuleSettingPolicyTest` (copiar la forma de `SettingPolicyTest.php`, incluido el helper de concesión extra):
    - `it('RC-04: solo el admin ve y cambia los choques de fábrica')`: `User::factory()->admin()` → `can('viewAny', RuleSetting::class)` y `can('update', RuleSetting::class)` verdaderos; `Role::JefeDepartamento`, `Subdireccion`, `Directivo`, `Coordinador`, `Docente` → falsos.
    - `it('L2: solo el admin lee los lineamientos de fábrica')`: `can('viewGuidelines', RuleSetting::class)` admin sí, el resto no.
    - `it('RC-04: los tres permisos no son candado y se pueden dar a otro puesto')`: con la concesión extra de `CorePermission::RuleView` al jefe de departamento, `can('viewAny', RuleSetting::class)` pasa a verdadero.
    - Negativa de alcance: un usuario sin nombramiento no ve ni edita.
- [ ] **Step 2:** `... php artisan test --no-interaction --filter='RuleSettingTableTest|RuleSettingPolicyTest'` → FAIL.
- [ ] **Step 3: implementar** migración, modelo, factory, tres casos de `CorePermission` (con `label()`; los tres caen en `default` de `dimensions()` y `appliesTo()`), policy. No se toca `adminOnly()` ni `grants()`: el admin tiene todo lo declarado y nadie más recibe nada de fábrica.
- [ ] **Step 4:** correr lo mismo → PASS. Correr también `--filter='PermissionRegistry|AuthorizationMatrix|PermissionsPage|MigrationSafety|ModulesTest'` (Arch + registro de permisos validan clave `modulo.recurso.accion`) → PASS.
- [ ] **Step 5:** `docker compose exec -w /app/.worktrees/feature-<issue>-rule-settings-table app ./vendor/bin/pint`; commit `feat(core): add rule_settings table, permissions and policy`.

**Tamaño estimado:** ~230 líneas netas (migración 35, modelo 40, factory 35, policy 35, permisos 12, pruebas ~110 sin contar).

---

### Task 1c: Actions `SetRuleState` y `ResetRuleState` y evento `RuleSettingsChanged`
**Fila del plan:** 1.177 · **Rama:** `feature/<issue>-rule-state-actions`

**Files:**
- Create: `app/Modules/Core/Events/RuleSettingsChanged.php`
- Create: `app/Modules/Core/Actions/SetRuleState.php`
- Create: `app/Modules/Core/Actions/ResetRuleState.php`
- Create: `app/Modules/Core/Rules/Conflicts/RuleStateRules.php` (validación común: regla existe, no es blanda, estado permitido, departamento es una unidad `departamento_academico` activa, motivo ≥ 5 caracteres; lo comparten las dos Actions, como `CampusRules`)
- Test: `tests/Feature/Core/SetRuleStateTest.php`, `tests/Feature/Core/ResetRuleStateTest.php`
- Modify (bitácora legible): si `ActivityAttributes` pide etiquetas para columnas nuevas, registrar `rule`, `state`, `department_id` donde Core declara las suyas (`grep -n "mail_dispatch\|'key'" app/Modules/Core/CoreServiceProvider.php` para ubicar `activityAttributes()`); ver `tests/Feature/Core/ActivityAttributesTest.php`.

**Interfaces:**
- Consumes: `ConflictRuleCatalog::get()/has()`, `RuleState`, `RuleSetting` (1a, 1b).
- Produces:
  - `final readonly class RuleSettingsChanged implements ShouldDispatchAfterCommit { use Dispatchable; public function __construct(public string $rule, public ?string $departmentId) }` (mismo patrón que `SettingsUpdated.php`).
  - `final class SetRuleState { public function handle(User $actor, string $rule, ?string $departmentId, RuleState $state, string $reason): RuleSetting }`
  - `final class ResetRuleState { public function handle(User $actor, string $rule, ?string $departmentId, string $reason): void }`

**Comportamiento (algoritmos no obvios):**
- `SetRuleState`: `RuleStateRules::assert($rule, $departmentId, $state, $reason)` antes de abrir la transacción (lanza `ValidationException` con llave `state`, `rule`, `department_id` o `reason`). Dentro de `DB::transaction`: `RuleSetting::query()->where('rule',…)->where('department_id', $departmentId) /* whereNull si es null */->lockForUpdate()->first()`. Si hay fila con el mismo estado: no escribe, no registra, no despacha y devuelve la fila. Si hay fila: actualiza `state`, `reason`, `updated_by = $actor->id`. Si no hay: crea (a diferencia de `ToggleMailDispatch`, dos primeras escrituras a la vez dejan una sola por el índice único: capturar `UniqueConstraintViolationException`, releer con `lockForUpdate` y seguir como actualización). Bitácora: `activity()->performedOn($row)->causedBy($actor)->event(created|updated)->withChanges(['attributes'=>['rule','department_id','state','reason'], 'old'=>[... estado anterior; el «anterior» sin fila es el de fábrica o, en una excepción, el de la base vigente]])->withProperties(['rule' => $rule, 'department_id' => $departmentId, 'reason' => $reason])->log("Puso «{$label}» ({$rule}) en {$state->label()}" . ($dept ? " para {$deptName}" : ''))` (las propiedades `rule`, `department_id` y `reason` son la forma que lee el historial de la pantalla, Task 8a). Tras el commit, las dos Actions hacen `app()->forgetInstance(RuleConfig::class)` para que la instancia `scoped` no quede vencida dentro de la misma petición o trabajo (prueba: `it('olvida la RuleConfig scoped tras cambiar un estado')`). `RuleSettingsChanged::dispatch($rule, $departmentId)` tras la transacción (implementa `ShouldDispatchAfterCommit`).
- `ResetRuleState`: bloquea la fila; si no existe, no hace nada ni despacha; si existe, la borra, deja bitácora `Deleted` con el estado anterior y el de fábrica (`defaultState` de la regla para la base; la base vigente para una excepción) y despacha `RuleSettingsChanged`, con las mismas `withProperties(['rule','department_id','reason'])` que `SetRuleState`. El motivo es obligatorio también aquí (RC-06).
- `RuleStateRules`:
  - Regla blanda (`kind Soft`) → `ValidationException` «Los pesos de las preferencias se cambian en Parámetros, no aquí (S11).»
  - Estado fuera de `allowedStates` → mensaje distinto según candado: físico «Ese choque es físico y no se puede cambiar (RC-03).»; de lineamiento «Lo respalda el artículo X y no se puede apagar (RC-03).»; sin candado «Esa regla no admite el estado Y.»
  - Una excepción (`departmentId` no nulo) debe apuntar a `OrgUnit` con `kind = departamento_academico`, `is_active`, sin borrar.
  - Excepción por departamento que deja a la regla en el mismo estado que la base: se acepta (la pantalla la mostrará como «sin cambio»), no es error.
  - `reason`: `trim` y mínimo 5 caracteres (RC-06; supuesto S2 «por confirmar»).
  - La autorización no es de la Action (como `ToggleMailDispatch`): la hace el componente con `RuleSettingPolicy::update`; la prueba lo declara en el docblock.

- [ ] **Step 1: pruebas que fallan** (`SetRuleStateTest`; fakear el evento con `Event::fake([RuleSettingsChanged::class])`)
  - `it('RC-01: guarda el estado de una regla en la base global y deja bitácora con motivo (RC-06)')`: `SetRuleState->handle($admin, 'HC-05', null, RuleState::Warns, 'Lo acepta el departamento')` devuelve `RuleSetting` con `state` `Warns`, `department_id` null; `Activity` `description` «Puso «Capacidad del salón» (HC-05) en Avisa»; `attribute_changes['old']['state']` `blocks`, `['attributes']['state']` `warns`, `reason` presente; `Event::assertDispatched(RuleSettingsChanged::class, fn ($e) => $e->rule === 'HC-05' && $e->departmentId === null)`.
  - `it('RC-02: guarda una excepción por departamento sin tocar la base')`: con `$dept` OrgUnit `departamento_academico`; dos filas `HC-05` (`null` y `$dept`) tras poner ambas; el evento lleva el id del departamento.
  - `it('RC-03: rechaza apagar HC-01 y HC-02 (candado físico)')`: `ValidationException` con mensaje «Ese choque es físico y no se puede cambiar (RC-03).»; cero filas, cero bitácora, evento no despachado.
  - `it('RC-03: rechaza apagar HC-08 y HC-24 (candado del reglamento) pero acepta Avisa y Bloquea')`: `Off` lanza con «art-147» / «art-156» en el mensaje; `Blocks` y `Warns` no.
  - `it('RC-03: rechaza Bloquea y Apagado en HC-23 sin candado pero que solo admite Avisa y Apagado')`: `Blocks` lanza «Esa regla no admite el estado Bloquea.»; `Off` pasa.
  - `it('RC-01: rechaza una regla desconocida y una regla blanda (S11)')`: `HC-99` y `SC-01` lanzan `ValidationException`.
  - `it('RC-06: exige un motivo de al menos 5 caracteres')`: `'  a '` lanza con llave `reason`; no escribe.
  - `it('rechaza una excepción hacia una unidad que no es departamento académico, o inactiva')`.
  - `it('es idempotente: repetir el mismo estado no escribe, no registra ni despacha')`: segunda llamada `Activity::count()` sin cambio, `Event::assertDispatchedTimes(..., 1)`.
  - `it('actualiza la fila existente con lockForUpdate y conserva una sola por regla y departamento')`: cambiar de `warns` a `off` en `HC-09` deja 1 fila; `updated_by` es el actor.
  - `it('despacha el evento después del commit, no si la transacción se revierte')`: forzar excepción tras `handle` dentro de `DB::transaction` externa y `Event::assertNotDispatched`.
  `ResetRuleStateTest`:
  - `it('RC-06: borra la fila, deja bitácora con el estado anterior y el de fábrica y despacha el evento')`.
  - `it('sin fila no hace nada ni despacha')`.
  - `it('RC-06: exige motivo')`.
  - `it('volver a lo de fábrica de una excepción deja vigente la base')`.
- [ ] **Step 2:** `... php artisan test --no-interaction --filter='SetRuleStateTest|ResetRuleStateTest'` → FAIL.
- [ ] **Step 3: implementar** las 4 clases con las firmas de arriba (la validación en `RuleStateRules` como método estático `assert(string $rule, ?string $departmentId, ?RuleState $state, string $reason): void`).
- [ ] **Step 4:** mismo comando → PASS; más `--filter='ActivityAttributes|Arch'` (la prueba arch «las escrituras pasan por Actions» y la de etiquetas de bitácora) → PASS.
- [ ] **Step 5:** Pint (`docker compose exec -w /app/.worktrees/feature-<issue>-rule-state-actions app ./vendor/bin/pint`) y commit `feat(core): add SetRuleState and ResetRuleState actions`.

**Tamaño estimado:** ~340 líneas netas.

---

### Task 1c2: Action `SetRuleParameters` (spec §5.2)
**Fila del plan:** 1.177 · **Rama:** `feature/<issue>-rule-parameters-action`
(Añadida en la revisión de coherencia: el spec §5.2 la pide y ninguna parte la tenía; la consume la Task 8c.)

**Files:**
- Create: `app/Modules/Core/Actions/SetRuleParameters.php`
- Modify: `app/Modules/Core/Rules/Conflicts/RuleStateRules.php` (agregar `assertReason(string $reason): void`, que ya usa `assert()`)
- Test: `tests/Feature/Core/SetRuleParametersTest.php`

**Interfaces:**
- Consumes: `ConflictRuleCatalog::get()`, `SettingRegistry::find()`, `UpdateSettings::handle(array $definitions, array $values): list<string>` (`app/Modules/Core/Actions/UpdateSettings.php:24`), `RuleSettingsChanged`.
- Produces: `final class SetRuleParameters { public function handle(User $actor, string $rule, array $values, string $reason): list<string> }` — `$values` = llave real de `SettingDefinition` => valor; devuelve las llaves que cambiaron (lo que devuelve `UpdateSettings`).

**Comportamiento:** valida motivo (`RuleStateRules::assertReason`, ≥ 5 caracteres, RC-06); la regla debe existir (`ConflictRuleCatalog::has`) y cada llave de `$values` debe estar en `ConflictRuleCatalog::get($rule)->parameters` y declarada en el `SettingRegistry` (si no, `ValidationException` con la llave `parameters`); resuelve las `SettingDefinition`, delega en `UpdateSettings` (que valida cada valor y deja su propia bitácora por llave) dentro de una transacción y, si cambió algo, agrega una entrada `activity()->causedBy($actor)->event(ActivityEvent::Updated)->withProperties(['rule' => $rule, 'keys' => $changed, 'reason' => $reason])->log("Cambió los parámetros de «{$label}» ({$rule})")`, despacha `RuleSettingsChanged($rule, null)` tras el commit y hace `app()->forgetInstance(RuleConfig::class)`. Sin cambios: no registra ni despacha. La autorización la hace el componente (`RuleSettingPolicy::update`).

- [ ] **Step 1: pruebas que fallan** (`SetRuleParametersTest`; `Event::fake([RuleSettingsChanged::class])`; usa `staffing.extra_hours_tolerance` de HC-08, que ya está declarada)
  - `it('RC-06: guarda el parámetro de una regla con motivo, deja bitácora y despacha el evento')`: valor 3 → `Setting` guardado, `Activity` con `properties.rule` `HC-08`, `properties.reason`, `properties.keys` `['staffing.extra_hours_tolerance']`; `Event::assertDispatched(RuleSettingsChanged::class, fn ($e) => $e->rule === 'HC-08' && $e->departmentId === null)`.
  - `it('RC-06: exige un motivo de al menos 5 caracteres')`.
  - `it('rechaza una llave que no pertenece a la regla o una regla desconocida')`: `scheduling.weekly_hours_tolerance` en `HC-08` lanza con llave `parameters`; `HC-99` lanza.
  - `it('rechaza un valor inválido sin escribir nada')`: `-1` lanza `ValidationException` y no hay bitácora.
  - `it('sin cambios no registra ni despacha')`.
- [ ] **Step 2:** `... php artisan test --no-interaction --filter=SetRuleParametersTest` → FAIL.
- [ ] **Step 3: implementar** `SetRuleParameters` y `assertReason`.
- [ ] **Step 4:** mismo comando + `--filter='SetRuleStateTest|SettingsPageTest'` → PASS.
- [ ] **Step 5:** Pint y commit `feat(core): add SetRuleParameters action`.

**Tamaño estimado:** ~120 líneas netas.

---

### Task 1d: `RuleConfig` y `RuleConfigQuery` (lectura scoped)
**Fila del plan:** 1.177 · **Rama:** `feature/<issue>-rule-config`

**Files:**
- Create: `app/Modules/Core/Support/RuleConfig.php`
- Create: `app/Modules/Core/Queries/RuleConfigQuery.php`
- Modify: `app/Modules/Core/CoreServiceProvider.php` (junto a las líneas 197-209: `$this->app->scoped(RuleConfig::class, fn (Application $app): RuleConfig => $app->make(RuleConfigQuery::class)->current());`; `use` de ambas clases)
- Test: `tests/Unit/Core/RuleConfigTest.php`, `tests/Feature/Core/RuleConfigQueryTest.php`
- Test (arch): ampliar `tests/Arch/ConflictRulesTest.php`

**Interfaces:**
- Consumes: `ConflictRuleCatalog`, `RuleState`, `RuleSetting` (1a, 1b), `SettingRegistry` (`app/Modules/Core/Settings/SettingRegistry.php:61-77`, `find()`) y `Setting` (global).
- Produces:
  - `final readonly class RuleConfig`:
    - `__construct(array $base, array $byDepartment, array $params, array $softWeights)` con `base: array<string, RuleState>` (id → estado, ya con la de fábrica rellenada para cada regla del catálogo), `byDepartment: array<string, array<string, RuleState>>` (departamento → id → estado), `params: array<string, mixed>`, `softWeights: array<string, int>` (`SC-01` → peso).
    - `stateFor(string $rule, array $departmentIds = []): RuleState` — algoritmo C5 + S8: lista vacía → `base[$rule]`; con departamentos → `RuleState::strictest(...)` del **estado efectivo de cada departamento listado**, `byDepartment[$id][$rule] ?? base[$rule]` (la excepción de un departamento reemplaza a la base para sus propios grupos, C1; lo estricto se toma entre los departamentos involucrados, C5; si no, una excepción que relaja nunca tendría efecto). Para una `SC-xx`: `Off` si su peso es 0, `Warns` en otro caso (S11: sin excepciones por departamento: `departmentIds` se ignora). Regla ausente del catálogo → `OutOfBoundsException`.
    - `isOn(string $rule, array $departmentIds = []): bool` (≠ `Off`), `blocks(...)` (= `Blocks`), `activeRules(): list<string>` (spec §5.3: ids de la base que no están en `Off`, en orden de catálogo), `param(string $key): mixed` (valor guardado si pasa `SettingDefinition::accepts()`, si no el `default`; llave desconocida → `OutOfBoundsException`), `snapshot(): array`, `static fromSnapshot(array $snapshot): self`, `static factory(): self`.
    - `snapshot()` devuelve `['version' => 1, 'base' => [id => 'blocks'|…], 'departments' => [deptId => [id => estado]], 'params' => [...], 'soft_weights' => [...]]`, solo con escalares y arreglos (cabe en jsonb y en el contrato del motor). `fromSnapshot()` ignora reglas que ya no están en el catálogo y rellena con el estado de fábrica las que faltan; `version` distinta de 1 lanza `InvalidArgumentException`.
    - `factory()` = todo en estado de fábrica, sin excepciones, `params` con los `default` de las llaves del catálogo que estén registradas.
  - `final class RuleConfigQuery { public function __construct(private readonly SettingRegistry $settings); public function current(): RuleConfig }`: una sola lectura de `rule_settings` (`select rule, department_id, state`) y una de `settings` (llaves = unión de `parameters` del catálogo + `solver.soft_weights`), sin N+1. Las llaves del catálogo que ningún módulo ha declarado todavía (las nuevas) se omiten de `params` y `param()` de ellas lanza hasta que su tarea las registre. Filas de `rule_settings` cuyo estado el catálogo ya no permite (p. ej. catálogo cambió) se ignoran: gana lo de fábrica (defensivo; no lanza).
  - `scoped` (no singleton): `RuleConfig` es inmutable pero depende de la base y debe reflejar cambios entre trabajos del worker; Octane lo reinicia por petición y la cola por trabajo.
  - Los consumidores (Scheduling, Solver, Staffing) reciben el `RuleConfig` inyectado o `app(RuleConfig::class)`; para una carga publicada usarán `RuleConfig::fromSnapshot()` (otras partes del plan). En esta tarea NO se toca ninguno.

- [ ] **Step 1: pruebas que fallan**
  - `RuleConfigTest` (unit, sin base):
    - `it('RC-01: la base manda cuando no hay departamentos (C5)')`: `new RuleConfig(['HC-05'=>Warns, ...], [], [], [])->stateFor('HC-05')` es `Warns`.
    - `it('RC-02: la excepción reemplaza a la base para su departamento y entre departamentos manda el más estricto (C1, C5)')`: base `HC-05` Blocks, dept A `Off` → `stateFor('HC-05', ['A'])` Off y `stateFor('HC-05')` Blocks; A `Off` y B sin excepción (efectivo: base Blocks) → `['A','B']` Blocks; base `Off`, A `Warns`, B `Blocks` → `['A','B']` Blocks y `['A']` Warns.
    - `it('S8: el departamento dueño del salón entra en el más estricto')`: `stateFor('HC-10', [$imparte, $dueño])` con `$imparte` `Off` y `$dueño` `Blocks` es `Blocks`.
    - `it('una excepción hacia un departamento sin fila usa la base')`.
    - `it('S11: las reglas SC salen del peso: 0 es Apagado, >0 es Avisa, y no tienen excepción por departamento')`: pesos `['SC-01'=>10,'SC-02'=>0]` → `stateFor('SC-01')` Warns, `stateFor('SC-02')` Off, `stateFor('SC-01', ['A'])` Warns.
    - `it('isOn y blocks derivan de stateFor')`.
    - `it('snapshot y fromSnapshot son un viaje de ida y vuelta')`: `fromSnapshot($c->snapshot())->snapshot() === $c->snapshot()`; el snapshot es `json_encode`-able y `base['HC-03']` es `'warns'`.
    - `it('fromSnapshot rellena con los valores de fábrica las reglas que faltan y descarta las que ya no existen')`.
    - `it('S9: factory() reproduce lo de fábrica: HC-03, HC-08, HC-12, HC-23 y HC-24 en Avisa; el resto de las HC en Bloquea')`.
    - `it('una regla desconocida lanza')`.
  - `RuleConfigQueryTest` (feature):
    - `it('sin filas devuelve la configuración de fábrica')`: `app(RuleConfigQuery::class)->current()->stateFor('HC-03')` es `Warns`; `->snapshot()` igual a `RuleConfig::factory()->snapshot()` (en `params` solo llaves registradas).
    - `it('RC-01: una fila global cambia la base')`: `RuleSetting::factory()->create(['rule'=>'HC-05','state'=>RuleState::Off])` → `stateFor('HC-05')` Off.
    - `it('RC-02: una excepción de departamento vale solo con ese departamento listado')`: con fila `HC-05`/`$dept` en `Warns` y base Blocks: `stateFor('HC-05')` Blocks y `stateFor('HC-05', [$dept->id])` Warns (la excepción reemplaza a la base); con un segundo departamento sin fila, `stateFor('HC-05', [$dept->id, $otro])` Blocks (el más estricto).
    - `it('lee los parámetros guardados y cae al valor por omisión')`: tras `UpdateSetting` de `staffing.extra_hours_tolerance` a 4, `param('staffing.extra_hours_tolerance')` es 4; sin fila es 0.
    - `it('hace dos consultas como máximo')`: `DB::enableQueryLog()`, `current()`, `count(DB::getQueryLog()) <= 2`.
    - `it('queda scoped: dos resoluciones en la misma petición son la misma instancia, y tras forgetScopedInstances se relee')`: `app(RuleConfig::class) === app(RuleConfig::class)`; crear fila; `app()->forgetScopedInstances()`; nuevo valor.
    - `it('ignora una fila cuyo estado el catálogo no permite')`: insertar con `DB::table` `HC-01` en `off`; `stateFor('HC-01')` sigue Blocks.
  - Arch (`ConflictRulesTest`): `arch('RuleConfig es inmutable')->expect(RuleConfig::class)->toBeFinal()->toBeReadonly()`; `arch('RuleConfig se registra scoped, no singleton')`: leer `CoreServiceProvider.php` con `file_get_contents` y afirmar `scoped(RuleConfig::class` y no `singleton(RuleConfig::class`.
- [ ] **Step 2:** `... php artisan test --no-interaction --filter='RuleConfigTest|RuleConfigQueryTest|ConflictRulesTest'` → FAIL.
- [ ] **Step 3: implementar** `RuleConfig`, `RuleConfigQuery` y la línea `scoped` en `CoreServiceProvider::register()`.
- [ ] **Step 4:** mismo comando → PASS; más `--filter='ModulesTest|CoreServiceProvider'` → PASS.
- [ ] **Step 5:** Pint y commit `feat(core): add scoped RuleConfig and RuleConfigQuery`.

**Tamaño estimado:** ~330 líneas netas.

---

### Task 1e: Documentación (ADR-0043, modelo de datos, reglas RC-01..RC-06 y HC-24, glosario, plan)
**Fila del plan:** 1.177 · **Rama:** `feature/<issue>-rule-config-docs`
(La misma rama puede abrirse primero: el PR de docs no depende del código y CLAUDE.md §8 pide el modelo de datos «en el mismo PR» que la tabla; por eso se **entrega junto con 1b** si el revisor lo prefiere. Se deja separada para no pasar de 400 líneas; la tabla de `modelo-de-datos.md` se mueve a 1b si se quiere el «mismo PR».)

**Files:**
- Create: `docs/decisiones/0043-configuracion-de-los-choques-del-motor.md`
- Modify: `docs/decisiones/README.md` (fila tras la 0042, línea 43; mismo formato: título, resumen de decisión, estado «Aceptada (decisión del usuario, 14 de diciembre de 2026)», fecha `2026-12-14`)
- Modify: `docs/dominio/modelo-de-datos.md` (fila `rule_settings` junto a `settings`, línea 60: columnas, índice `rule_settings_rule_department_unique` NULLS NOT DISTINCT, CHECK de estado, FK de `department_id` a `org_units` por la identidad con `departments`, «una fila solo si alguien cambió algo; volver a fábrica la borra», migración `2026_12_15_000101`, sin soft deletes, bitácora)
- Modify: `docs/dominio/reglas-de-negocio.md`:
  - agregar sección nueva `## Configuración de los choques (tarea 1.177)` con la tabla **RC-01..RC-06** (ver abajo) antes de `## Configuración (tarea 1.22)` (línea 599);
  - agregar la fila **HC-24** a la tabla de Restricciones duras tras HC-23 (línea 31), con ámbito `Scheduling, Staffing` y desde `R1`;
  - en HC-03 y HC-12 anotar «arrancan en Avisa (C7, 14 de diciembre de 2026) cuando llegue la tarea de consumidores», pero **no** cambiar su texto vigente: esta parte no cambia comportamiento; lo hace la tarea de HC-03/HC-12 (marcar con «(vigente tras 1.178)»).
- Modify: `docs/dominio/glosario.md` (términos: **Estado de un choque** (`RuleState`: Bloquea, Avisa, Apagado), **Candado de un choque** (`ConflictRuleLock`), **Excepción por departamento** (`rule_settings.department_id`), **Configuración de choques** (`RuleConfig`), **Foto de la configuración** (`RuleConfig::snapshot()`); en el formato de tabla de las líneas 16-39)
- Modify: `docs/plan/fase-1-catalogos-importacion.md` (fila nueva `| 1.177 ⬜ | Fundamento de la configuración de los choques … | Core | RC-01 a RC-06 | pruebas … |` tras 1.176, mismo formato de columnas que las líneas 213-221; marca del PR al cerrar). **El número de PR lo pone el revisor al cerrar cada sub-tarea.**
- Modify: `PLAN.md` solo si cambia la fase activa (no cambia): no tocar.

**Texto de RC-01..RC-06** (para `reglas-de-negocio.md`; confirmado = decisión del usuario del 14 de diciembre de 2026 en el spec; los supuestos van marcados «(supuesto por confirmar)»):

| Id | Regla |
|---|---|
| RC-01 | Cada choque del catálogo tiene un estado: **Bloquea** (duro: el motor nunca lo comete e impide cerrar y publicar), **Avisa** (se muestra, no impide nada y el motor lo evita como preferencia) o **Apagado** (ni se calcula ni se muestra). Cada regla declara qué estados admite y cuál es el de fábrica (tabla §5.1 del spec 2026-12-14). Las preferencias SC solo son Avisa o Apagado y su estado lo da el peso (0 = Apagado), no una fila de `rule_settings` (supuesto por confirmar, S3/S11). Confirmado (C3). |
| RC-02 | La configuración es global y admite **una excepción por departamento**, solo de estado, no de parámetros (S1, supuesto por confirmar). Si un choque involucra grupos de dos departamentos con configuración distinta, manda el **más estricto** (Bloquea > Avisa > Apagado); en las reglas de salón (HC-10, HC-11) cuenta también el departamento dueño del salón (S8, supuesto por confirmar). Confirmado (C1, C5). |
| RC-03 | **Candados.** HC-01 y HC-02 (físicos) solo admiten Bloquea. Una regla que respalda un lineamiento oficial no admite Apagado (HC-08, art. 147; HC-24, arts. 155 y 156). Un candado lo pone un documento oficial no sustituido de vigencia confirmada o probable (S10, supuesto por confirmar); una copia no oficial nunca lo pone. Las Actions lo hacen cumplir y la base no puede saltarlo. Confirmado (C4, L1). |
| RC-04 | De momento solo el admin ve y cambia la configuración de los choques (`core.rule.view`, `core.rule.update`) y lee los lineamientos (`core.guideline.view`). Los tres permisos no son candado: se pueden dar a otro puesto en «Puestos y permisos» (CF-01). Confirmado (C2, L2). |
| RC-05 | Un cambio de configuración aplica solo a las cargas **no publicadas**. Una carga publicada conserva la foto con que se publicó; una carga reabierta o en re-análisis toma la configuración vigente y al publicarse otra vez congela la nueva. Una carga publicada antes de esta función usa la configuración de fábrica (S9, supuesto por confirmar). Confirmado (C9, C12). |
| RC-06 | Todo cambio de estado, y todo regreso a lo de fábrica, exige un **motivo escrito** (mínimo 5 caracteres; supuesto por confirmar, S2) y deja una entrada inmutable en la bitácora con el estado anterior y el nuevo. Un cambio de estado despacha `RuleSettingsChanged` después de confirmar la transacción para que se recalculen los choques de las cargas vivas. |

**HC-24** (texto de la fila): «Un docente de asignatura o de carrera no puede tener más de **3 materias distintas** en su carga (Reglamento docente, arts. 155 y 156). Se cuentan por **clave TecNM**: varios grupos de la misma materia, o la misma clave en dos planes, cuentan una vez; las materias con `counts_teacher_hours = false` (PL-02) no cuentan. No aplica a honorarios, a plazas administrativas ni a quien no tiene plaza docente. De fábrica es un **aviso** (Avisa; C6, 14 de diciembre de 2026), con candado de lineamiento (no se apaga, sí puede pasar a Bloquea). El motor no asigna docentes, así que solo la reporta. Pregunta abierta para la auditoría: la jefa del usuario cree que el tope puede ser 4 o 5 (S7).»

**ADR-0043** (`docs/decisiones/0043-configuracion-de-los-choques-del-motor.md`, formato de la 0042): Contexto (el usuario no recuerda cuáles choques existen y algunos departamentos aceptan choques que Nexus marca; listas literales repartidas en ~30 sitios, spec §5.4; la sesión del 14 de diciembre); Decisión (catálogo en código en Core `ConflictRuleCatalog`; estado y excepciones por departamento en `rule_settings`; parámetros siguen en `settings`; tres estados y candados; el más estricto; `RuleConfig` scoped e inmutable con `snapshot()` para el motor y las cargas publicadas; Actions con motivo y bitácora; solo admin; los PDF de los lineamientos fuera del repo); Consecuencias (todos los consumidores migran a `RuleConfig`; prueba arch contra listas `HC-` literales; el trigger de HC-07 se retira por expand/contract; el contrato del motor pasa a v2 con Python primero; sin dependencias nuevas); Alternativas descartadas (guardar todo en `settings` y un solo JSON: sin excepción por departamento ni unicidad; configurar por carga: contradice C1; estado en las clases `Constraint`: no lo ve la pantalla); Estado «Aceptada (decisión del usuario, 14 de diciembre de 2026)».

- [ ] **Step 1: prueba que falla** (documentación verificable): `tests/Feature/Docs/RuleDocsTest.php` — `it('RC-01 a RC-06 y HC-24 están documentados con su id')` leyendo `docs/dominio/reglas-de-negocio.md` (`str_contains` de `| RC-01 |` … `| RC-06 |` y `| HC-24 |`) y `it('cada id del catálogo de choques figura en reglas-de-negocio.md')`: para cada `ConflictRuleCatalog::all()` id (`HC-xx`/`SC-xx`), `str_contains($doc, "| {$id} |")`. (Verificar antes con `ls tests/Feature | grep -i doc` si ya existe una carpeta de pruebas de documentación; si no, ubicarla en `tests/Feature/Core/RuleCatalogDocsTest.php`.)
- [ ] **Step 2:** correrla → FAIL (falta RC-xx y HC-24).
- [ ] **Step 3:** escribir los seis archivos de docs descritos arriba.
- [ ] **Step 4:** correrla → PASS.
- [ ] **Step 5:** commit `docs(core): add ADR-0043 and rule configuration rules RC-01 to RC-06` (sin Pint: no hay PHP salvo la prueba, correr Pint igual).

**Tamaño estimado:** ~200 líneas netas de docs + 30 de prueba.

---

## Resumen de tareas escritas

| Tarea | Contenido | Líneas netas estimadas | Depende de |
|---|---|---|---|
| 1a | Enums, `ConflictRuleLock/Definition/Catalog`, `processRules()` | ~380 (más ~230 de pruebas) | — |
| 1b | Migración `rule_settings`, `RuleSetting`, factory, 3 permisos, `RuleSettingPolicy` | ~230 | 1a (enum `RuleState` en el cast) |
| 1c | `SetRuleState`, `ResetRuleState`, `RuleStateRules`, `RuleSettingsChanged` | ~340 | 1a, 1b |
| 1c2 | `SetRuleParameters` (parámetros con motivo y bitácora) | ~120 | 1a, 1b, 1c |
| 1d | `RuleConfig`, `RuleConfigQuery`, registro `scoped` | ~330 | 1a, 1b |
| 1e | ADR-0043, modelo de datos, RC-01..RC-06, HC-24, glosario, fila 1.177 | ~230 (docs) | 1a–1d (puede ir primero) |

Orden recomendado: 1a → 1b → (1c, 1c2 y 1d en paralelo) → 1e. 1c y 1d son independientes entre sí.

---

## Discrepancias

1. **Familias.** El spec §5.1 nombra cinco familias («Docentes, Salones, Grupos y alumno tipo, Estructura de la carga, **Preferencias del motor**»); el contrato fija el enum `ConflictRuleFamily` con solo cuatro (`Teachers`, `Rooms`, `Groups`, `Structure`). Este plan sigue el contrato y reparte las SC entre las cuatro (SC-01/02/07 `Groups`, SC-03 `Rooms`, SC-04/05/06/08/09 `Teachers`). Si se quiere una quinta (`Preferences`, etiqueta «Preferencias del motor»), hay que añadirla al contrato y a la pantalla (lista agrupada por familia, §5.6): decidir antes de 1a.
2. **Cantidad de artículos en el candado de HC-24.** El spec dice arts. 155 y 156; `ConflictRuleLock::guidelineArticle` del contrato es un solo `?string`. Se usa `reglamento-docente-tecnm#art-156` como artículo del candado y se cita el 155 en `summary`. Si la pantalla debe enlazar ambos, el contrato necesita `list<string>`.
3. **Llaves de parámetros nuevos.** El contrato no fija los nombres de los parámetros nuevos (sobrecupo %, tipos de espacio, salones distintos, alumno tipo, pesos en Avisa). Esta parte los reserva como cadenas del catálogo con los nombres listados arriba (`scheduling.room_capacity_overbooking_pct`, `scheduling.quota_overbooking_pct`, `scheduling.lab_space_types`, `scheduling.distinct_rooms_allowed`, `scheduling.typical_student_unique_only`, `scheduling.typical_student_first_semester_packages`, `scheduling.warn_weights`). Las otras partes del plan deben declarar las `SettingDefinition` con **exactamente** esas llaves, o avisar para cambiarlas en el catálogo. Hasta entonces `RuleConfig::param()` de una llave no declarada lanza `OutOfBoundsException` (decisión de esta parte, no del spec).
4. **Quién escribe el peso de SC y `warn_weights`.** El spec (§5.1, S3) dice que «Apagado» en una SC es peso 0 y que el estado no se guarda aparte; el contrato dice que `SetRuleState` rechaza estados que no admite la regla pero no dice nada de SC. Este plan hace que `SetRuleState` **rechace cualquier SC** (llevan su peso en `solver.soft_weights`) y que `RuleConfig::stateFor()` derive el estado del peso. Si otra parte espera poder escribir SC por `rule_settings`, contradice el spec.
5. **FK de `department_id`.** El contrato dice «FK al departamento académico». `departments` es de Academic (a la derecha de Core) y Core no puede depender de él (`2026_10_27_000005_create_role_scopes_table.php:12` evitó la FK por lo mismo). Se usa FK a `org_units` (mismo id, `docs/dominio/modelo-de-datos.md` fila `departments`), que es de Core. Efecto: la base no impide apuntar a un `org_unit` que no sea académico; lo valida `RuleStateRules` (kind `departamento_academico`).
6. **Fila del plan.** El contrato asigna «1.177» a toda la Task 1. Se mantiene 1.177 para las cinco sub-tareas (1a–1e), con el número de PR distinto por sub-tarea en la misma fila; si el plan prefiere una fila por PR, usar 1.177 a 1.181 y mover las demás partes a partir de 1.182 (el contrato dice «desde 1.177»).
7. **HC-23 y HC-24 en el catálogo.** El spec lista HC-23 como «Avisa / A/O» (sin Bloquea) y HC-24 como «B/A»; ya vigente el texto de HC-23 en `reglas-de-negocio.md:31` («aviso, no un pendiente»). Se respeta, pero HC-08 también permite solo B/A (con candado) y su estado de fábrica en el código hoy es «aviso + tope del motor» (spec §5.4); `defaultState` Avisa reproduce eso.
8. **Permisos y `adminOnly()`.** `CoreServiceProvider::adminOnly()` decide los candados por el segmento 2 de la clave; `rule` y `guideline` no están en `['user','authz',...]`, así que los tres permisos nuevos **no** son candado (coincide con spec §5.6 «se pueden dar después»). Pero entonces `GrantTable` y la pantalla «Puestos y permisos» los mostrarán como concedibles a cualquier puesto, incluso `core.guideline.view` (que el spec dice «solo admin de momento»): es de fábrica, no un candado. Sin discrepancia con el spec, solo se deja asentado.
9. **`closing_waives_planned_conflicts`.** Sigue vigente: `ClosingWaivedRules` (`app/Modules/Scheduling/Rules/ClosingWaivedRules.php:21`) y su `SettingDefinition` no se tocan en esta parte; el catálogo ya declara HC-03 y HC-12 en Avisa (C7) pero ningún consumidor lo lee todavía. Hasta que la tarea de consumidores lo migre, existen dos fuentes de verdad; es esperado y debe quedar claro en el PR de 1d.
10. **Prueba arch «sin listas literales de ids HC-»** (spec §5.4): no entra en esta parte porque hoy habría ~30 violaciones; entra en la tarea de consumidores, cuando se migren. Aquí solo se agrega el arch de Core.

---


# Parte 2: el validador obedece (Tasks 2 y 3)

Convenciones de esta parte (verificadas en el worktree `riel-choques-lineamientos`, develop 1075ddc6):

- Depende de la Task 1 (`RuleState`, `ConflictRuleCatalog`, `RuleSetting` + `RuleSettingFactory`, `RuleConfig`, `RuleConfigQuery`, `RuleSettingsChanged`). Snapshot de `RuleConfig` según 01-core.md: `['version'=>1,'base'=>[id=>estado],'departments'=>[deptId=>[id=>estado]],'params'=>[...],'soft_weights'=>[...]]`. Familias del catálogo según 01-core.md: Teachers = HC-01, 08, 09, 22, 24 (+ SC-04/05/06/08/09); Rooms = HC-02, 05, 06, 10, 11, 23 (+ SC-03); Groups = HC-03, 04, 07, 12 (+ SC-01/02/07); Structure = HC-13. Candado físico = HC-01 y HC-02.
- Las pruebas fijan el estado vivo con `RuleSetting::factory()->create(['rule' => 'HC-03', 'department_id' => null, 'state' => RuleState::Blocks])` y después `app()->forgetInstance(RuleConfig::class)` (la instancia `scoped` de `RuleConfig` no se refresca sola dentro de la misma petición; ver Discrepancia 9). `ScheduleStateQuery` lee la configuración viva **fresca** con `app(RuleConfigQuery::class)->current()` en cada `forModality()` (no usa la instancia `scoped`), así que el validador siempre ve lo último después de `forget()`.
- Comandos de prueba: `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction --processes=4 --filter='…'` más `--filter=Arch` donde se diga; Pint: `docker compose exec -w /app/.worktrees/<rama> app ./vendor/bin/pint`.
- Orden de tareas: 2a → 2b → 2c → (2d, 2e en paralelo) → 3a … 3f en cualquier orden después de 2c → 3g al final (necesita además que la parte del motor ya haya quitado sus listas, ver Discrepancia 10). Las tareas 4, 4b, 4c, 4d y 5 de la parte 03 y la 7d de la parte 04 consumen `ruleStateOf`/`configFor`/`liveConfig` de 2b y `OuterWindow` de 2c: van después de ellas. 3d va antes de la 5b (parte 03) y de la 7c (parte 04); 3b va antes de la 4b. Fila del plan: la Task 1 usó 1.177; aquí 2a–2e = **1.178** y 3a–3g = **1.179** (misma fila, un PR por sub-tarea; ver Discrepancia 11).

Diseño común (lo que hace que ~30 sitios dejen de tener listas):

1. **Un solo punto de decisión en el validador**: `Scheduling\Validation\RuleGate` (nuevo). Cada `Constraint` sigue emitiendo con su severidad nativa; `ScheduleValidator::validate()` pasa cada violación por el `RuleGate`, que resuelve el estado con `RuleConfig::stateFor($rule, $departmentIds)` por cada carga involucrada y toma el más estricto (`RuleState::strictest`): `Off` descarta, `Warns` → `Violation::soft`, `Blocks` → `Violation::hard`. Así todo consumidor que ya filtra por `ConflictSeverity::Hard` obedece sin tocar su lógica.
2. **Alcance de departamentos de una violación** (S8, C5): el departamento que imparte cada grupo involucrado (`StateGroup::departmentId`, = `Group::TEACHING_DEPARTMENT`; grupos = `Violation::groupId` + `related.other_group_id`) y, si `related.owner_department_id` existe, el dueño del salón. `RoomLoan` (HC-10) ya trae ese dato (`RoomLoan.php:65`); `RoomBlocked` (HC-11) lo agrega en 2c. Sin ninguna lista de ids.
3. **Excepción para lo que el lineamiento no deja relajar** (C13): una violación con `related.locked === true` el gate no la toca (queda dura). La usa `ModalityWindow` para el límite exterior 7:00 a 22:00 de lunes a viernes.
4. **Marcadores en vez de listas** (para la prueba Arch): interfaces vacías en `Scheduling\Rules\Constraints` que implementan las clases que ya existen: `GroupTotalRule` (`WeeklyHours`: se lee como total del grupo, una celda sola no lo cumple ni lo rompe) e `IndependentOfPlacement` (`QuotasWithinCapacity`, `TeacherHours`, `OfferableGroup`: no dependen de dónde quedan las sesiones). `ScheduleValidator` expone `static ruleIdsImplementing(string $marker): list<string>`, `static inputRules(): list<string>` y `static totalRules(): list<string>`. Los candados físicos salen de `ConflictRuleCatalog` (`lock?->kind === 'physical'`).

---

### Task 2a: Congelar la configuración al publicar (`load_snapshots.rule_config`)
**Fila del plan:** 1.178 · **Rama:** `feature/<issue>-freeze-rule-config`

**Files:**
- Create: `app/Modules/AcademicLoad/Database/Migrations/2026_12_15_000201_add_rule_config_to_load_snapshots.php` (patrón de `2026_11_17_194410_add_diff_and_reason_to_load_snapshots.php:17-22`: `Schema::table('load_snapshots', fn (Blueprint $table) => $table->jsonb('rule_config')->nullable())`; el trigger de inmutabilidad `2026_11_12_000001_create_load_snapshots_table.php:35-48` solo rechaza UPDATE/DELETE/TRUNCATE, el INSERT con la columna nueva pasa; es expand puro, pasa `MigrationSafetyTest`)
- Modify: `app/Modules/AcademicLoad/Models/LoadSnapshot.php` (`#[Fillable([... 'rule_config' ...])]` línea 21; cast `'rule_config' => 'array'` en `casts()` línea 38)
- Modify: `app/Modules/AcademicLoad/Actions/Transitions/PublishLoad.php` (en `$load->snapshots()->make([...])`, línea 77-83: agregar `'rule_config' => app(RuleConfig::class)->snapshot()`; AcademicLoad está a la derecha de Core, puede leerlo directo)
- Modify: `docs/dominio/modelo-de-datos.md` (fila `load_snapshots`, línea 200: columna `rule_config?`, «foto de la configuración de choques con que se publicó (RC-05); nula en las versiones de antes: valen la configuración de fábrica (S9)»)
- Test: `tests/Feature/AcademicLoad/PublishLoadTest.php` (agregar), `tests/Feature/AcademicLoad/RepublishLoadTest.php` (agregar)

**Interfaces:**
- Consumes: `RuleConfig::snapshot(): array` (Task 1d), `app(RuleConfig::class)` scoped.
- Produces: columna `load_snapshots.rule_config jsonb null`; atributo `LoadSnapshot::$rule_config: ?array`.

- [ ] **Step 1: pruebas que fallan**
  - `it('RC-05: publicar congela la configuración de choques vigente en la foto')`: con `RuleSetting` `HC-03` global en `Blocks` y `forgetInstance`, `PublishLoad` → `$snapshot->rule_config['base']['HC-03']` es `'blocks'` y `['base']['HC-12']` es `'warns'`.
  - `it('RC-05: republicar congela la configuración nueva, la versión anterior conserva la suya')`: publicar v1 con HC-03 `Blocks`; cambiar a `Off`, reabrir, cerrar y republicar → versión 2 `rule_config['base']['HC-03'] === 'off'`; versión 1 sigue `'blocks'`.
  - `it('la columna es nula en versiones sin foto de configuración')`: `LoadSnapshot::factory()->create()->rule_config` es `null`.
- [ ] **Step 2:** `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction --filter='PublishLoadTest|RepublishLoadTest'` → FAIL.
- [ ] **Step 3: implementar** (migración, modelo, `PublishLoad`, doc). `SnapshotPayload` NO cambia (ver Discrepancia 1).
- [ ] **Step 4:** misma orden → PASS; más `--filter='MigrationSafetyTest|PublishedScheduleQueryTest|LoadVersionsQueryTest'` → PASS.
- [ ] **Step 5:** Pint; commit `feat(academic-load): freeze the conflict rule configuration on publish`.

**Tamaño estimado:** ~70 líneas netas (migración 20, modelo 4, `PublishLoad` 3, doc 2, pruebas ~45).

---

### Task 2b: `ScheduleState::ruleConfigFor()` y el mapa carga → configuración
**Fila del plan:** 1.178 · **Rama:** `feature/<issue>-schedule-state-rule-config`

**Files:**
- Modify: `app/Modules/Scheduling/Validation/ScheduleState.php` (constructor líneas 55-70: tres parámetros nuevos al final, `private readonly array $loadIds = []`, `private readonly array $loadConfigs = []`, `private readonly ?RuleConfig $liveConfig = null`; métodos nuevos junto a `setting()` línea 267)
- Modify: `app/Modules/Scheduling/Validation/ScheduleStateBuilder.php` (métodos `load(string $modalityId, string $departmentId, string $loadId, ?RuleConfig $frozen = null)` y `liveConfig(RuleConfig $config)`; pasan al `new ScheduleState` de `build()`)
- Modify: `app/Modules/Scheduling/Queries/ScheduleStateQuery.php` (al final de `forModality()`, antes de `return $builder->build()` línea 142)
- Test: `tests/Unit/Scheduling/ScheduleStateTest.php` (agregar), `tests/Feature/Scheduling/ScheduleStateQueryTest.php` (agregar)

**Interfaces:**
- Consumes: `RuleConfig::factory()`, `RuleConfig::fromSnapshot()`, `RuleConfigQuery::current()`, `AcademicLoad` y `LoadStatus::Published` (AcademicLoad está a la izquierda de Scheduling), columna `load_snapshots.rule_config` (2a).
- Produces:
  - `ScheduleState::ruleConfigFor(?string $loadId): RuleConfig` — carga publicada con foto: el snapshot congelado; publicada **sin** foto (publicada antes de la función): `RuleConfig::factory()` (S9); cualquier otra carga (no publicada, reabierta o en re-análisis, C12) o `null`: la configuración viva (`liveConfig`, o `RuleConfig::factory()` si la foto se armó sin ella, como en las pruebas unitarias).
  - `ScheduleState::loadIdOf(string $groupId): ?string` — la carga del grupo = la del departamento que lo imparte en su modalidad (`StateGroup::departmentId`, `modalityId`; M1); `null` si no hay carga.
  - `ScheduleState::isFrozen(string $groupId): bool` — el grupo es de una carga publicada (usa foto congelada). Lo usa `SyncScheduleConflicts` (2d).
  - `ScheduleStateBuilder::load(string $modalityId, string $departmentId, string $loadId, ?RuleConfig $frozen = null): self`; `::liveConfig(RuleConfig): self`; `::ruleConfig(RuleConfig $config): self` (alias de `liveConfig`, nombre que usan las partes 03 y 04 en sus pruebas y en `ContractState`).
  - `ScheduleState::configFor(string $groupId): RuleConfig` = `ruleConfigFor(loadIdOf($groupId))` (lo usan las Actions y Queries de la parte 03).
  - `ScheduleState::ruleStateForGroups(string $rule, array $groupIds, array $extraDepartmentIds = []): RuleState` — algoritmo de C5 + S8 de `RuleGate::stateOf` sin necesitar una `Violation`: departamentos de los grupos (más `$extraDepartmentIds`, p. ej. el dueño del salón), una carga por grupo (`loadIdOf`), `RuleState::strictest` de `ruleConfigFor($load)->stateFor($rule, $departamentos)`. `ScheduleState::ruleStateOf(string $rule, StateGroup ...$groups): RuleState` es su atajo por grupos (lo consume la parte 03). `RuleGate::stateOf()` (2c) delega en `ruleStateForGroups`. Pruebas de 2b: `it('C5: ruleStateOf toma el más estricto entre las cargas y departamentos de los grupos')` y `it('S8: ruleStateForGroups cuenta el departamento extra')`.

- [ ] **Step 1: pruebas que fallan**
  - Unit (`ScheduleStateTest`, `States::builder()` de `tests/Support/Scheduling/States.php`):
    - `it('RC-05: una carga publicada usa su foto congelada y la reabierta usa la viva')`: `liveConfig` con HC-03 `Blocks`; `load('PRES','D1','L-pub', frozenConHC03Off)` y `load('PRES','D2','L-viva')`; `ruleConfigFor('L-pub')->stateFor('HC-03')` es `Off`; `ruleConfigFor('L-viva')->stateFor('HC-03')` es `Blocks`; `ruleConfigFor(null)` es la viva.
    - `it('S9: una carga publicada antes de la función usa la configuración de fábrica')`: `load(..., 'L-vieja', RuleConfig::factory())`, viva con HC-03 `Blocks` → `ruleConfigFor('L-vieja')->stateFor('HC-03')` es `Warns`.
    - `it('loadIdOf y isFrozen salen del departamento que imparte y la modalidad del grupo')`: grupo con `departmentId 'D1'`, modalidad `PRES` → `'L-pub'`; `isFrozen` verdadero; grupo de `D2` → `L-viva`, `isFrozen` falso; grupo de un departamento sin carga → `null`, `isFrozen` falso.
  - Feature (`ScheduleStateQueryTest`):
    - `it('RC-05: la foto trae la configuración congelada de las cargas publicadas y la viva de las demás')`: dos cargas del periodo (publicada con `LoadSnapshot` `rule_config` = `RuleConfig::factory()->snapshot()` modificado a `base.HC-03 = 'off'`; y otra en `staffing`), `RuleSetting` viva HC-03 `Blocks` → `state->ruleConfigFor($publicada)->stateFor('HC-03')` `Off`; `ruleConfigFor($enAsignacion)->stateFor('HC-03')` `Blocks`.
    - `it('C12: una carga publicada que se reabre toma la configuración viva')`: la misma carga publicada pasa a `LoadStatus::Adjusting` → `Blocks`.
    - `it('S9: publicada con rule_config nulo usa la de fábrica')`.
    - `it('lee la configuración con una sola lectura extra de rule_settings y settings')`: `DB::getQueryLog()` crece en a lo más 4 consultas (rule_settings, settings, academic_loads, load_snapshots).
- [ ] **Step 2:** `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction --filter='ScheduleStateTest|ScheduleStateQueryTest'` → FAIL.
- [ ] **Step 3: implementar.** Algoritmo no obvio, en `ScheduleStateQuery::forModality()`: (a) `$live = app(RuleConfigQuery::class)->current()`; (b) las cargas del periodo de las modalidades y departamentos de `$groups`: `AcademicLoad::query()->where('term_id', $term->id)->whereIn('modality_id', …)->whereIn('department_id', …)->get(['id','modality_id','department_id','status','current_version'])`; (c) para las `Published`, un solo `LoadSnapshot::query()` con `whereIn('academic_load_id', …)` y `whereColumn`-equivalente en PHP por `version === current_version`, solo `['academic_load_id','version','rule_config']`; (d) por cada carga `$builder->load($load->modality_id, $load->department_id, $load->id, $load->status === LoadStatus::Published ? ($rule_config === null ? RuleConfig::factory() : RuleConfig::fromSnapshot($rule_config)) : null)`; (e) `$builder->liveConfig($live)`. Pasar `$groups` ya traídos; sin N+1.
- [ ] **Step 4:** misma orden → PASS; `--filter='ScheduleValidatorTest|SchedulingConstraintsTest'` → PASS (la foto nueva no cambia lo existente).
- [ ] **Step 5:** Pint; commit `feat(scheduling): give the validator state a rule config per load`.

**Tamaño estimado:** ~190 líneas netas (estado 45, builder 20, query 45, pruebas ~80).

---

### Task 2c: Severidad de cada Constraint por estado (`RuleGate`)
**Fila del plan:** 1.178 · **Rama:** `feature/<issue>-rule-gate`

**Files:**
- Create: `app/Modules/Scheduling/Validation/RuleGate.php`
- Create: `app/Modules/Scheduling/Rules/OuterWindow.php` (API en Interfaces; las pruebas `OuterWindowTest` de la parte 03, Task 4d, se escriben aquí)
- Create: `app/Modules/Scheduling/Rules/Constraints/GroupTotalRule.php`, `app/Modules/Scheduling/Rules/Constraints/IndependentOfPlacement.php` (interfaces vacías)
- Modify: `app/Modules/Scheduling/Validation/Violation.php` (método `withSeverity(ConflictSeverity $severity): self`)
- Modify: `app/Modules/Scheduling/Validation/ScheduleValidator.php` (`validate()` líneas 98-108; `TEACHER_RULES` línea 74 → método estático; `ruleIdsImplementing`, `inputRules`, `totalRules`)
- Modify: `app/Modules/Scheduling/Rules/Constraints/ModalityWindow.php` (`related.locked`), `RoomBlocked.php` (`owner_department_id` en `related`, línea ~52), `WeeklyHours.php` (implements `GroupTotalRule`), `QuotasWithinCapacity.php`, `TeacherHours.php`, `OfferableGroup.php` (implements `IndependentOfPlacement`)
- Test: `tests/Unit/Scheduling/RuleGateTest.php`, `tests/Unit/Scheduling/ModalityWindowTest.php` (agregar), `tests/Unit/Scheduling/ScheduleValidatorRuleStatesTest.php`

**Interfaces:**
- Consumes: `ScheduleState::ruleConfigFor()`, `loadIdOf()` (2b), `RuleConfig::stateFor()`, `RuleState::strictest()`, `ConflictRuleCatalog::has()/get()`.
- Produces:
  - `final class RuleGate { public static function stateOf(ScheduleState $state, Violation $violation): RuleState; public static function apply(ScheduleState $state, iterable $violations): iterable /* Violation */ }`. Algoritmo de `stateOf`: (1) grupos = `[$violation->groupId, $violation->related['other_group_id'] ?? null]` sin nulos; (2) departamentos = `StateGroup::departmentId` de cada uno presente en la foto, más `related['owner_department_id']` si viene; (3) cargas = `array_unique(array_map(fn ($g) => $state->loadIdOf($g), $grupos))` (un grupo sin carga aporta la viva: `ruleConfigFor(null)`); (4) por cada carga `ruleConfigFor($load)->stateFor($rule, $departamentos)`; (5) `RuleState::strictest(...)`. Regla que no está en el catálogo: se devuelve la severidad nativa (no se toca). `apply`: `related['locked'] === true` pasa tal cual; `Off` no se emite; `Warns` → `withSeverity(Soft)`; `Blocks` → `withSeverity(Hard)`.
  - `ScheduleValidator::validate()` salta una `Constraint` cuando su regla está `Off` en la configuración viva **y** en todas las congeladas de la foto (`ScheduleState::anyOn(string $rule): bool`, nuevo, recorre `loadConfigs` + viva; evita correr reglas apagadas), y pasa lo que emite por `RuleGate::apply`.
  - `ScheduleValidator::teacherRules(): list<string>` = ids del catálogo con familia `Teachers` y que tengan clase `Constraint` (reemplaza `TEACHER_RULES`; incluye HC-24 cuando exista su clase); `ruleIdsImplementing(string $marker)`, `inputRules()` (marcador `IndependentOfPlacement`), `totalRules()` (marcador `GroupTotalRule`), todos estáticos y sin instanciar la base (`array_map(fn ($c) => (new $c)->rule(), array_filter(self::CONSTRAINTS, fn ($c) => is_subclass_of($c, $marker)))`).
  - `final readonly class OuterWindow` (art. 157 del Reglamento docente, C13; **única definición**, la usan las partes 03 y 04): `days: list<int>`, `start: int`, `end: int` (minutos desde medianoche); `public const int START = 420; public const int END = 1320; public const array WEEKDAYS = [1,2,3,4,5]; static of(ModalityProfile $profile): self` (si `$profile->days` contiene 6, la ventana propia del perfil completa: `days`, `dayStart`, `dayEnd`; si no, lunes a viernes de 7:00 a 22:00); `contains(int $day, int $start, int $end): bool`; `toArray(): array` (`day_start`, `day_end`, `days`, para `outer_window` del contrato v2). Fuente única: el contrato del motor lee estas constantes.

- [ ] **Step 1: pruebas que fallan**
  - `RuleGateTest` (foto de `States::builder()` con `liveConfig` armada con `RuleConfig::fromSnapshot`):
    - `it('RC-01: Apagado descarta la violación, Avisa la vuelve aviso y Bloquea la deja dura')`: una violación dura de HC-12 con base `off`/`warns`/`blocks` → `[]`, `Soft`, `Hard`.
    - `it('C5, RC-02: el choque entre grupos de dos departamentos toma el estado más estricto')`: HC-01 no (físico); con HC-03 y `departments['D1']['HC-03'] = 'off'`, base `warns`: violación de HC-03 entre un grupo de `D1` y otro de `D2` → `Soft` (la base de D2 es `warns`, gana la más estricta); entre dos grupos de `D1` → se descarta.
    - `it('S8: HC-10 y HC-11 cuentan también al departamento dueño del salón')`: violación de HC-10 de un grupo de `D1` (HC-10 `off` para `D1`) con `related.owner_department_id = 'D2'` (base `blocks`) → `Hard`; sin `owner_department_id` → se descarta.
    - `it('RC-05: el choque entre una carga viva y otra publicada toma el más estricto de las dos configuraciones')`: HC-03 `off` en la viva y `warns` congelada → `Soft`.
    - `it('una violación con related.locked queda dura aunque la regla esté apagada (C13)')`.
    - `it('una regla fuera del catálogo conserva su severidad')`.
  - `ScheduleValidatorRuleStatesTest`:
    - `it('RC-01: con HC-03 en Apagado el validador ni la calcula ni la reporta')` y `it('con HC-03 en Avisa la reporta como aviso y con Bloquea como dura')` sobre un escenario HC-03 de `HardRuleEvaluatorTest.php` (dataset de líneas 38-60, copiar el de HC-03).
    - `it('C7: de fábrica HC-03 y HC-12 son avisos')`: `RuleConfig::factory()` → `validate()` da `Soft` en ambos.
    - `it('inputRules, totalRules y teacherRules salen de las clases y del catálogo')`: `inputRules()` es `['HC-07','HC-08','HC-13']`, `totalRules()` es `['HC-12']`, `teacherRules()` contiene `HC-01, HC-08, HC-09, HC-22` y no contiene `HC-02`.
  - `ModalityWindowTest` (agregar):
    - `it('C13: con HC-04 en Avisa, una sesión fuera de la ventana pero dentro de 7:00-22:00 lunes a viernes es aviso')`: ventana 07:00–14:00, sesión 15:00–17:00 lunes → tras el gate `Soft`.
    - `it('C13: con HC-04 apagado, salir de 7:00-22:00 sigue siendo choque duro con related.locked')`: sesión 06:00–08:00 lunes y otra sábado 08:00–10:00 en modalidad sin sábado → `Hard`, `related['locked'] === true`.
    - `it('C13: una modalidad cuya ventana trae sábado lo conserva')`: perfil EAD con días 1-6, sesión sábado 09:00–11:00, HC-04 apagado → sin violación.
- [ ] **Step 2:** `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction --filter='RuleGateTest|ScheduleValidatorRuleStatesTest|ModalityWindowTest'` → FAIL.
- [ ] **Step 3: implementar.** `ModalityWindow`: si el estado de HC-04 del grupo (`RuleGate::stateOf` con una violación candidata) no es `Blocks`, además de la violación nativa agrega `related['locked'] = true` **solo** cuando la sesión queda fuera de `OuterWindow::of($profile)->contains(…)`; con `Blocks` no marca nada (la ventana propia ya es dura). Mantener las demás reglas intactas.
- [ ] **Step 4:** misma orden → PASS; luego `--filter='ScheduleValidatorTest|SchedulingConstraintsTest|HardRuleEvaluatorTest|SyncScheduleConflictsTest|ScheduleValidatorPerformanceTest'` y `--filter=Arch` → PASS (los dos primeros cambian: HC-03 y HC-12 ahora nacen en Avisa; actualizar sus aserciones de severidad con el valor del spec C7 y citar C7 en el nombre).
- [ ] **Step 5:** Pint; commit `feat(scheduling): resolve each constraint severity from the rule config`.

**Tamaño estimado:** ~380 líneas netas (gate 90, outer window 35, validator 40, constraints 50, pruebas ~170). Si pasa de 400, mover `OuterWindow` + `ModalityWindow` + sus pruebas a 2c-bis.

---

### Task 2d: Recálculo por cambio de configuración y solo cargas vivas
**Fila del plan:** 1.178 · **Rama:** `feature/<issue>-recompute-on-rule-change`

**Files:**
- Modify: `app/Modules/Scheduling/Actions/SyncScheduleConflicts.php` (`handle()` líneas 38-107)
- Modify: `app/Modules/Scheduling/Listeners/QueueConflictRecompute.php` (`match` líneas 40-57)
- Modify: `app/Modules/Scheduling/Queries/ConflictRecomputeTargetsQuery.php` (método `forOpenLoads()`)
- Modify: `app/Modules/Scheduling/SchedulingServiceProvider.php` (`RECOMPUTE_ON`, líneas ~110-130: agregar `RuleSettingsChanged::class`, `SettingsUpdated::class`, `LoadTransitioned::class`)
- Test: `tests/Feature/Scheduling/SyncScheduleConflictsTest.php`, `tests/Feature/Scheduling/QueueConflictRecomputeTest.php` (agregar)

**Interfaces:**
- Consumes: `ScheduleState::isFrozen()`, `RuleSettingsChanged` (Task 1c), `SettingsUpdated::$keys` (`Core/Events/SettingsUpdated.php:14`), `LoadTransitioned` (`AcademicLoad/Events/LoadTransitioned.php`), `ConflictRuleCatalog::all()[*]->parameters`.
- Produces:
  - `SyncScheduleConflicts::handle()`: descarta las violaciones de grupos con `$state->isFrozen($groupId)` y **no toca** (ni mantiene, ni resuelve, ni actualiza) las filas abiertas cuyo `group_id` es de una carga congelada. Para eso lee el estado una sola vez: `$state = $this->validator->stateFor($term->id, $modality->id)` y valida con `validate($state, ValidationScope::load(...))` en vez de `validateLoad()`.
  - `ConflictRecomputeTargetsQuery::forOpenLoads(): list<array{string,string}>` — periodo y modalidad de los grupos no cancelados en periodos que no han terminado (reusa `pairs()` y `openTerms()`).
  - `QueueConflictRecompute`: `RuleSettingsChanged` → `forOpenLoads()`; `SettingsUpdated` → `forOpenLoads()` solo si alguna llave de `$event->keys` está en la unión de `parameters` del catálogo (`array_merge(...array_map(fn ($d) => $d->parameters, ConflictRuleCatalog::all()))`); `LoadTransitioned` con `$event->from === LoadStatus::Published` → `[[$event->load->term_id, $event->load->modality_id]]` (C12: la carga reabierta pasa a la configuración viva y hay que recalcularla).

- [ ] **Step 1: pruebas que fallan**
  - `SyncScheduleConflictsTest`:
    - `it('RC-01: al apagar una regla resuelve sus filas abiertas en las cargas vivas')`: choque HC-12 abierto (fila con `severity hard`, de antes de C7); sin `RuleSetting` (de fábrica `Warns`) → tras `handle()` la fila sigue abierta con `severity` `soft`; con `RuleSetting` HC-12 `Off` → `resolved_at` no nulo.
    - `it('C7: HC-03 y HC-12 de fábrica se guardan como avisos')`: filas nuevas con `severity` `soft`.
    - `it('RC-05: no toca las filas de una carga publicada')`: carga publicada con foto `HC-12 off`, fila HC-12 abierta de uno de sus grupos → tras `handle()` sigue abierta, mismo `severity` y `related`; las filas de otra carga viva de la misma modalidad sí se recalculan.
    - `it('RC-05: una carga publicada reabierta vuelve a recalcularse con la configuración viva')`.
  - `QueueConflictRecomputeTest`:
    - `it('RC-01: RuleSettingsChanged encola el recálculo de cada periodo abierto y modalidad con grupos')` (`Bus::fake`; dos pares → dos `RecomputeScheduleConflicts`).
    - `it('SettingsUpdated de una llave de regla encola; de otra llave no')` (`['staffing.extra_hours_tolerance']` encola, `['demand.min_group_size']` no).
    - `it('C12: LoadTransitioned desde Publicada encola el recálculo de esa carga')`.
- [ ] **Step 2:** `... --filter='SyncScheduleConflictsTest|QueueConflictRecomputeTest'` → FAIL.
- [ ] **Step 3: implementar.** Registrar en `RECOMPUTE_ON` y en el `match`. En `SyncScheduleConflicts`: `$open = ScheduleConflict::query()->open()->…->lockForUpdate()->get()->reject(fn ($c) => $state->isFrozen($c->group_id))`.
- [ ] **Step 4:** misma orden → PASS; más `--filter='ConflictBoardQueryTest|ScheduleConflictsSynced'`.
- [ ] **Step 5:** Pint; commit `feat(scheduling): recompute conflicts on rule changes and spare published loads`.

**Tamaño estimado:** ~170 líneas netas (sync 25, listener 20, targets 15, pruebas ~110).

---

### Task 2e: Eliminar `ClosingWaivedRules` y su parámetro (C7)
**Fila del plan:** 1.178 · **Rama:** `feature/<issue>-drop-closing-waived`

**Files:**
- Delete: `app/Modules/Scheduling/Rules/ClosingWaivedRules.php`
- Modify: `app/Modules/Scheduling/SchedulingServiceProvider.php` (`settings()` líneas ~236-245: quitar `ClosingWaivedRules::definition()` y su `use`; ajustar el docblock «y si HC-03 y HC-12 dejan cerrar»)
- Modify: `app/Modules/Scheduling/Listeners/BlockStaffingWithHardConflicts.php` (líneas 8-9, 39, 43-47 y docblock líneas 24-26: sin `$waived`; el veto cuenta `severity === Hard`)
- Modify: `app/Modules/Staffing/Queries/StaffingBlockersQuery.php` (líneas 11, 36-38, 41-45 y docblock)
- Modify: `app/Modules/Scheduling/Queries/ClosingBlockersQuery.php` (líneas 7, 60-62 y docblock)
- Modify: `app/Modules/Scheduling/Queries/GroupClosingFlagsQuery.php` (línea 11, 63 `stored_hard_conflict`: quitar `and not (c.rule = any (?::text[]))` y su binding; docblock líneas 14-17)
- Modify: `tests/Unit/Core/SettingDefinitionTest.php:140` (quitar `'scheduling.closing_waives_planned_conflicts'` de la lista)
- Modify: `app/Modules/Scheduling/Database/Seeders/SchedulingDemoSeeder.php`, `app/Modules/Staffing/Database/Seeders/StaffingDemoSeeder.php`, `app/Modules/Staffing/Database/Seeders/LoadClosingDemoSeeder.php` (grep `ClosingWaivedRules|closing_waives`: quitar los usos)
- Modify: `docs/dominio/reglas-de-negocio.md` (HC-15: el veto cuenta los choques en Bloquea; HC-03 y HC-12 de fábrica Avisa, C7), `docs/dominio/modelo-de-datos.md` si cita el parámetro
- Test: `tests/Feature/Scheduling/GroupClosingFlagsQueryTest.php`, `BlockClosingWithPendingGroupsTest.php`, `BlockStaffingWithHardConflictsTest.php`, `tests/Feature/Staffing/StaffingBlockersQueryTest.php`, `ClosingBoardQueryTest.php` (los cuatro que hoy fijan el parámetro: reemplazar por `RuleSetting`)

**Interfaces:**
- Consumes: severidad por estado (2c). Un choque en Avisa es `soft` y por construcción no veta; uno en Bloquea es `hard` y veta.
- Produces: ningún símbolo nuevo; se quita `ClosingWaivedRules::{SETTING, DEFAULT, RULES, rules(), definition()}`.

- [ ] **Step 1: ajustar las pruebas (rojo)** — cada una de las cuatro pruebas que fijaba el parámetro:
  - `it('C7: con HC-03 y HC-12 de fábrica en Avisa, un empalme de alumno tipo no impide pasar a asignación')`.
  - `it('RC-01: con HC-03 en Bloquea, un empalme de alumno tipo impide pasar a asignación (HC-15)')`: `RuleSetting` HC-03 `Blocks` → el veto cuenta 1 grupo.
  - Mismo par para `ClosingBlockersQuery` / `BlockClosingWithPendingGroups` (HC-12) y `GroupClosingFlagsQuery` (`storedHardConflict`: fila `soft` no cuenta; fila `hard` sí).
  - `it('el parámetro scheduling.closing_waives_planned_conflicts ya no existe')`: `SettingRegistry::find('scheduling.closing_waives_planned_conflicts')` es `null`.
- [ ] **Step 2:** `... --filter='GroupClosingFlagsQueryTest|BlockClosingWithPendingGroupsTest|BlockStaffingWithHardConflictsTest|StaffingBlockersQueryTest|ClosingBoardQueryTest|SettingDefinitionTest'` → FAIL.
- [ ] **Step 3: implementar** los retiros de la lista de «Files»; `rg "ClosingWaivedRules|closing_waives" app tests docs` debe quedar vacío.
- [ ] **Step 4:** misma orden → PASS; `--filter=Arch` → PASS.
- [ ] **Step 5:** Pint; commit `refactor(scheduling): replace the closing waiver with HC-03 and HC-12 in warn state`.
- [ ] **Seguimiento (contract, release siguiente):** la fila huérfana `scheduling.closing_waives_planned_conflicts` de `settings` se borra con un comando de datos (regla del 24 de noviembre: nada de datos literales en migraciones), con respaldo y `--dry-run`; abrir el issue de seguimiento al mezclar esta tarea (spec §10).
- [ ] **Paso de despliegue (no es código):** las filas de `schedule_conflicts` de HC-03/HC-12 guardadas como `hard` se actualizan a `soft` con el siguiente recálculo; correr `php artisan scheduling:recompute-conflicts <periodo> --modality=…` para los periodos abiertos tras el release (`RecomputeConflicts`, `Console/RecomputeConflicts.php:19`). Anotarlo en el PR; no va en una migración (regla de «sin datos en migraciones»).

**Tamaño estimado:** ~150 líneas netas (la mayoría son retiros; pruebas ~90).

---

### Task 3a: Editor (SessionRules, ScheduleEditorQuery, GroupFitQuery, ramas Blade)
**Fila del plan:** 1.179 · **Rama:** `feature/<issue>-editor-rule-states`

**Files:**
- Modify: `app/Modules/Scheduling/Rules/SessionRules.php` (`ensureNoOverlaps()` línea 159: `array $rules = ['HC-01','HC-02']` → `?array $rules = null`; `null` = candados físicos del catálogo)
- Modify: `app/Modules/Scheduling/Actions/Sessions/UpdateGroupSession.php` (líneas 68 y 70: `['HC-01']`/`['HC-02']` → `'HC-01'`, `'HC-02'` por separado, firma `overlapsOf(…, string ...$rules)`), `AssignSessionRoom.php:160` (igual)
- Modify: `app/Modules/Scheduling/Queries/ScheduleEditorQuery.php` (`UNSAVEABLE` línea 49 y `TOTALS` línea 52 se eliminan; usos en líneas 241, 747, 877-879, 905)
- Modify: `app/Modules/Scheduling/Queries/GroupFitQuery.php` (`TOTAL_RULES` línea 31)
- Modify: ramas Blade: `app/Modules/Scheduling/Views/editor/conflicts.blade.php:37`, `Views/session-room/row.blade.php:46,70`, `Livewire/components/session-room/session-room.blade.php:37`, `Livewire/components/session-drawer/session-drawer.blade.php:66`, `Views/agreements/list.blade.php:15`; y `Queries/RoomSuggestionQuery.php` solo para exponer `hard` por choque (la lógica de filtros va en 3e)
- Test: `tests/Feature/Scheduling/ScheduleEditorPageTest.php`, `GroupFitQueryTest.php`, `SessionRoomComponentTest.php`, `tests/Unit/Scheduling/ScheduleValidatorRuleStatesTest.php` (agregar)

**Interfaces:**
- Consumes: `ScheduleValidator::totalRules()`, severidad por estado (2c), `ConflictRuleCatalog::all()` (`lock->kind === 'physical'`).
- Produces: `SessionRules::physicalRules(): list<string>` (los ids con candado físico del catálogo; lo usan `ensureNoOverlaps()` y `ScheduleEditorQuery` para las celdas sin guardar); `ScheduleEditorQuery::isHard()` y `conflicts()` leen solo `severity === Hard` (ya no hay excepción de totales); `GroupFitQuery` ignora `ScheduleValidator::totalRules()`.

- [ ] **Step 1: pruebas que fallan**
  - `it('RC-01: HC-12 de fábrica sale como aviso en el editor y con Bloquea sale como choque duro')` (`ScheduleEditorPageTest`): grupo con 2 h de 3 → `conflicts` con `hard === false` de fábrica; con `RuleSetting` HC-12 `Blocks` → `hard === true` y `hardCount` sube.
  - `it('HC-12 en Bloquea sigue sin marcar celdas del «dónde cabe»: una celda sola no cumple los totales')` (`GroupFitQueryTest`): con `Blocks`, `fits === true` en una celda libre.
  - `it('RC-01: con HC-05 apagado una celda ya no se marca por salón chico')` (`GroupFitQueryTest`): celda candidata sin salón, no aplica; verificar la celda con HC-09 apagado (docente no disponible) → `fits === true`; con `Blocks` → `fits === false` y `rules` contiene `HC-09`.
  - `it('las celdas que rompen HC-01 o HC-02 nunca se guardan, aunque otra regla esté apagada')`: `UNSAVEABLE` derivado: los ids de `SessionRules::physicalRules()` son exactamente `['HC-01','HC-02']`.
  - `it('SessionRules::ensureNoOverlaps lanza con HC-01 y con HC-02 y no con HC-03 en Bloquea')`.
  - `it('el cajón de salón pinta el aviso de HC-10 en tono de aviso y el de otra regla dura en error según su severidad')` (`SessionRoomComponentTest`): con HC-10 `Blocks` el badge es `error`; con `Warns`, `warning`.
- [ ] **Step 2:** `... --filter='ScheduleEditorPageTest|GroupFitQueryTest|SessionRoomComponentTest|ScheduleValidatorRuleStatesTest'` → FAIL.
- [ ] **Step 3: implementar.** Blade: las ramas `$conflict['rule'] === 'HC-10'` que hoy deciden tono (`row.blade.php:46,70`, `session-room.blade.php:37`) pasan a `$conflict['hard']` (nuevo, `bool`, lo llena `RoomSuggestionQuery::row()` desde `RuleConfig`); el icono de préstamo sigue dependiendo de `needsLoan`, no del id. Las etiquetas «· faltan horas» (`HC-12`) y `HC-11` (`agreements/list.blade.php:15`) son texto de contenido, no de estado: se dejan como `=== 'HC-12'` (cadena suelta, no lista; no cae en la prueba Arch).
- [ ] **Step 4:** misma orden → PASS; `--filter='SchedulingConstraintsTest|PlaceGroupSessionTest|ReplaceGroupSessionsTest|UpdateGroupSessionTest|RemoveGroupSessionTest'` → PASS.
- [ ] **Step 5:** Pint; commit `refactor(scheduling): editor reads rule states instead of fixed rule lists`.

**Tamaño estimado:** ~230 líneas netas.

---

### Task 3b: Escrituras que rechazan (capacidad, cupos, campus, salón, préstamos, propuestas)
**Fila del plan:** 1.179 · **Rama:** `feature/<issue>-writes-rule-states`

**Files:**
- Modify: `app/Modules/Scheduling/Actions/SetGroupCapacity.php` (`ensureFitsQuotas()` línea 91, `ensureFitsRooms()` línea 108; `handle()` línea 40)
- Modify: `app/Modules/Scheduling/Rules/QuotaRules.php` (`ensureWithinCapacity()` línea 36, `ensureProposalFits()` línea 59, `ensureAgreementFits()` línea 125, `ensureOffered()` línea 98; método nuevo `limitSeats(Group $group): ?int`)
- Modify: `app/Modules/Scheduling/Actions/MoveGroupToCampus.php` (`ensureOffers()` línea 104-124)
- Modify: `app/Modules/Scheduling/Actions/Sessions/AssignSessionRoom.php` (`ensureNotLoanedToOthers()` línea 190)
- Modify: `app/Modules/Scheduling/Rules/RoomLoanFree.php` (`busy()` línea 33, `clashFor()` línea 112), `app/Modules/Scheduling/Actions/Agreements/AcceptRoomLoan.php` (`ensureFree()` línea 59), `app/Modules/Scheduling/Queries/AgreementsInboxQuery.php:118`
- Modify: `app/Modules/AcademicLoad/Rules/AgreementRules.php` (`ensureRoomNeedsLoan()` línea 74, `ensureCareerNeedsAgreement()` línea 145)
- Modify: `app/Modules/AcademicLoad/Rules/ProposalAvailability.php` (`ensure()` línea 32, `ensureRequestedColumns()` línea 53)
- Test: `tests/Feature/Scheduling/SetGroupCapacityTest.php`, `SetGroupQuotasTest.php`, `MoveGroupToCampusTest.php`, `AssignSessionRoomTest.php`, `AcceptRoomLoanTest.php`, `tests/Feature/AcademicLoad/CareerProposalConstraintsTest.php`, `InterdepartmentalAgreementConstraintsTest.php`, `AcceptAgreementTest.php`

**Interfaces:**
- Consumes: `app(RuleConfig::class)` leído **dentro** de cada método (no en el constructor) con el departamento que imparte el grupo (`$group->teachingDepartmentId()`); las escrituras solo ocurren en cargas editables, que son siempre vivas (`LoadEditability`), así que no necesitan el mapa por carga. Parámetros: `param('scheduling.room_capacity_overbooking_pct')` (HC-05) y `param('scheduling.quota_overbooking_pct')` (HC-07), 0 de fábrica (llaves reservadas por 1a; declaración de la `SettingDefinition` en la Task 3c).
- Produces: `QuotaRules::capacityLimit(Group $group): int` = `intdiv($group->capacity * (100 + pct), 100)` con `pct = param(quota_overbooking_pct)` (para HC-07) y `RoomCapacityRules`-equivalente interno en `SetGroupCapacity` para HC-05.

Reglas por estado de las escrituras (decisión de esta parte, coherente con spec §5.4: «las escrituras que hoy rechazan»): rechaza **solo** con `Blocks`; con `Warns` o `Off` escribe y el validador deja el aviso (Warns) o nada (Off). Las exclusiones físicas y la propia estructura (campus inactivo, carrera borrada) siguen rechazando siempre: no son choques.

- [ ] **Step 1: pruebas que fallan**
  - `SetGroupCapacityTest`:
    - `it('HC-05, RC-01: con Bloquea no sube la capacidad más que el salón más chico (hoy)')`; `it('HC-05 en Avisa o Apagado deja subir la capacidad por encima del salón')` (salón 30, capacidad 30 → 40 con `Warns` y con `Off` escribe; con `Blocks` lanza el mensaje `HC-05: el salón … tiene 30 lugares`).
    - `it('HC-05: el sobrecupo permitido del parámetro sube el límite')`: `scheduling.room_capacity_overbooking_pct = 10`, salón 30 → hasta 33.
    - `it('HC-07 en Avisa o Apagado deja bajar la capacidad por debajo de lo repartido')`; con `Blocks` lanza `HC-07: el grupo … tiene 35 lugares repartidos`.
  - `SetGroupQuotasTest`: `it('HC-07, RC-01: con Apagado repartir más lugares que la capacidad se guarda; con Bloquea se rechaza')` y `it('HC-07: sobrecupo permitido 10 % deja repartir 38 lugares en un grupo de 35 con Bloquea')`.
  - `MoveGroupToCampusTest`: `it('HC-13 en Apagado deja cambiar el grupo a un campus donde no se ofrece la carrera; en Bloquea no')` (el campus inactivo se sigue rechazando siempre).
  - `AssignSessionRoomTest`: `it('HC-10, RC-01: con Apagado el préstamo vivo de otro grupo ya no impide asignar el salón; con Bloquea sí')`; `it('HC-02 sigue impidiendo asignar un salón ocupado aunque HC-10 esté apagado')`.
  - `AcceptRoomLoanTest`: `it('HC-11 en Apagado o Avisa no impide aceptar un préstamo sobre un bloqueo; HC-02 sí')`.
  - `CareerProposalConstraintsTest`: `it('HC-13 en Apagado deja enviar la propuesta con un campus que ya no ofrece la carrera; el campus inactivo se sigue rechazando')`.
  - `InterdepartmentalAgreementConstraintsTest`: `it('HC-10 en Apagado: pedir préstamo de un salón de tu departamento sigue rechazado (no hay nada que prestar)')` — **regla estructural**, no cambia; y `it('HC-07 en Apagado: proponer más lugares que la capacidad se acepta')`.
- [ ] **Step 2:** `... --filter='SetGroupCapacityTest|SetGroupQuotasTest|MoveGroupToCampusTest|AssignSessionRoomTest|AcceptRoomLoanTest|CareerProposalConstraintsTest|InterdepartmentalAgreementConstraintsTest|AcceptAgreementTest'` → FAIL.
- [ ] **Step 3: implementar.**
  - Departamento de cada sitio: `Group::teachingDepartmentId()` (`Models/Group.php:72`); en propuestas (`ProposalAvailability`) el departamento de la carrera (`$career->department_id`) (la propuesta aún no tiene grupo; supuesto por confirmar, ver Discrepancia 6).
  - `AssignSessionRoom::ensureNotLoanedToOthers()` sale temprano si `! $config->blocks('HC-10', [$group->teachingDepartmentId(), $room->department_id])` (S8). `HC-02` se mantiene: `ensureNoOverlaps(..., 'HC-02')`.
  - `RoomLoanFree::busy()` recibe `bool $withBlocks = true`; `AcceptRoomLoan::ensureFree()` y `AgreementsInboxQuery:118` pasan `withBlocks: $config->blocks('HC-11', [$agreement->to_department_id, $agreement->from_department_id])`.
  - `AgreementRules::ensureRoomNeedsLoan()` y `ensureCareerNeedsAgreement()` **no cambian**: son estructurales (el salón ya es tuyo / la carrera ya es tuya), no choques; se documenta con un comentario. Solo `QuotaRules::ensureProposalFits()` y `ensureAgreementFits()` obedecen HC-07.
  - `ProposalAvailability::ensure()` y `ensureRequestedColumns()`: la ausencia de oferta (`career_campus`) solo rechaza con `Blocks` de HC-13; modalidad inactiva, periodo no abierto y campus inactivo rechazan siempre.
  - `CareerProposalPolicy` no se toca (Discrepancia 7).
- [ ] **Step 4:** misma orden → PASS; `--filter='ProposeGroupQuotaTest|AcceptSharedGroupTest|ArmParallelGroupsTest|ReanalysisSuggestions'` → PASS.
- [ ] **Step 5:** Pint; commit `feat(scheduling): let writes obey the capacity, quota and offering rule states`.

**Tamaño estimado:** ~330 líneas netas (sitios ~150, pruebas ~180). Si pasa de 400, partir en 3b (capacidad, cupos, campus, propuestas) y 3b-bis (salón y préstamos).

---

### Task 3c: Expand del trigger de HC-07 (migración condicional)
**Fila del plan:** 1.179 · **Rama:** `feature/<issue>-hc07-trigger-expand`

**Files:**
- Create: `app/Modules/Scheduling/Database/Migrations/2026_12_15_000301_make_group_quotas_check_conditional.php`
- Modify: `app/Modules/Scheduling/Rules/QuotaRules.php` (método `relaxDatabaseCheck(Group $group): void`)
- Modify: `app/Modules/Scheduling/Actions/SetGroupCapacity.php`, `Quotas/SetGroupQuotas.php`, `Quotas/AcceptSharedGroup.php`, `Parallels/ArmParallelGroups.php`, `OpenReanalysisGroup.php`, `CreateGroupsFromProposal.php` (llamar `relaxDatabaseCheck()` dentro de su transacción, después de bloquear el grupo)
- Modify: `app/Modules/Scheduling/SchedulingServiceProvider.php` (`settings()`: las dos `SettingDefinition` de sobrecupo, `scheduling.quota_overbooking_pct` y `scheduling.room_capacity_overbooking_pct`: entero 0–100, `unit: '%'`, 0 de fábrica, permiso `core.rule.update`)
- Modify: `docs/dominio/modelo-de-datos.md` (`group_quotas`: el trigger solo actúa si la transacción no pidió relajarlo), `docs/decisiones/0043-…md` (nota del contract pendiente)
- Test: `tests/Feature/Scheduling/GroupQuotaTriggerTest.php` (nuevo; hoy el trigger se cubre en `SetGroupQuotasTest`/`GroupQuotasConstraintsTest`; verificar con `rg "group_quotas_within_capacity" tests`), `tests/Arch/MigrationSafetyTest.php` (sin cambios; debe pasar)

**Interfaces:**
- Consumes: `RuleConfig::blocks('HC-07', [$teachingDepartment])`, `param('scheduling.quota_overbooking_pct')`.
- Produces:
  - Migración (expand, sin `DROP`): `create or replace function group_quotas_check_group(target uuid)` igual a la de `2026_11_10_000003_create_group_quotas_table.php:41-66` pero con la guarda `if coalesce(current_setting('nexus.hc07_enforce', true), 'on') = 'off' then skip la suma contra capacidad`. La rama del dueño (`group_quotas_owner_career`) **no** se relaja. Es una variable de transacción (`set_config(..., true)`): el código del release anterior nunca la pone, así que sigue protegido por el trigger completo mientras conviven las dos versiones; sin cambios de columnas ni de tablas.
  - `QuotaRules::relaxDatabaseCheck(Group $group)`: ejecuta `select set_config('nexus.hc07_enforce','off', true)` **solo** si HC-07 no es `Blocks` para el departamento que imparte, o si el sobrecupo permitido es > 0 (PHP ya validó el tope con `capacityLimit()`); con `Blocks` y 0 % deja el trigger activo como red de seguridad contra carreras.
  - El retiro del trigger (`#[Contract]`, release N+1) **no** entra: queda como issue de seguimiento (ver «Issue de seguimiento» abajo).

- [ ] **Step 1: pruebas que fallan** (`GroupQuotaTriggerTest`, con `DB::transaction`):
  - `it('HC-07: sin la variable de transacción el trigger sigue rechazando la suma de cupos sobre la capacidad (release anterior)')`: insertar cupos 36 en un grupo de 35 → `QueryException` con `HC-07: los cupos del grupo suman 36 y su capacidad es 35`.
  - `it('HC-07: con nexus.hc07_enforce = off la misma inserción se guarda')`: `DB::select("select set_config('nexus.hc07_enforce','off', true)")` dentro de la transacción → no lanza; fuera de ella, el valor vuelve a `on` (segunda inserción en otra transacción lanza).
  - `it('HC-07: el cupo dueño debe ser de la carrera dueña aunque el trigger esté relajado')`.
  - `it('RC-01: SetGroupQuotas relaja el trigger con HC-07 en Apagado y lo deja activo con Bloquea')`: con `Off` se guarda 38 en un grupo de 35; con `Blocks` y `pct = 10` también 38 (límite 38) pero 39 lanza el mensaje de la Action.
  - `it('SetGroupCapacity baja la capacidad bajo lo repartido con HC-07 en Avisa sin tropezar con el trigger')` (el trigger `groups_check_quotas` de `…000003…:73-81` llama la misma función).
- [ ] **Step 2:** `... --filter='GroupQuotaTriggerTest'` → FAIL.
- [ ] **Step 3: implementar.** Migración `up()` solo con `DB::unprepared('create or replace function … ')` (pasa el escáner de `tests/Support/MigrationSafetyScanner.php`: sin `DROP`, `RENAME`, `ALTER … TYPE`, `SET NOT NULL`). `down()` restaura la función anterior (copia de `…000003…`). Sin `#[Contract]`.
- [ ] **Step 4:** `... --filter='GroupQuotaTriggerTest|SetGroupQuotasTest|SetGroupCapacityTest|AcceptSharedGroupTest|MigrationSafetyTest'` → PASS.
- [ ] **Step 5:** Pint; commit `feat(scheduling): make the HC-07 quota trigger conditional (expand)`.

**Issue de seguimiento (no es tarea del riel):** «Retirar el trigger de HC-07 (contract)»: release N+1, migración con `#[Contract('2026-12-…')]` que hace `drop trigger group_quotas_check on group_quotas; drop trigger groups_check_quotas on groups; drop function group_quotas_check(); drop function groups_check_quotas(); drop function group_quotas_check_group(uuid);` y se conserva la verificación del cupo dueño en un `check`/trigger propio; se abre cuando el release N lleve una semana en producción. `QuotaRules::fromDatabase()` (`QuotaRules.php:164`) se retira con ella.

**Tamaño estimado:** ~190 líneas netas (migración 45, `QuotaRules` 20, llamadas 20, settings 25, pruebas ~80).

---

### Task 3d: Staffing (asignación, selección, solicitudes de cambio)
**Fila del plan:** 1.179 · **Rama:** `feature/<issue>-staffing-rule-states`

**Files:**
- Modify: `app/Modules/Staffing/Actions/Selection/PickSelectionGroup.php` (`HARD_RULES` línea 46 y `ensureTeacherRules()` líneas 119-133)
- Modify: `app/Modules/Staffing/Actions/ChangeRequests/ProposeChangeAlternatives.php` (línea 433 y 448), `ChooseChangeAlternative.php` (línea 165)
- Modify: `app/Modules/Staffing/Actions/AssignTeacher.php` (sin cambio de lógica: obedece por el validador; ajustar el docblock y agregar la prueba)
- Modify: `app/Modules/Solver/Rules/ApplyPlan.php` (solo `INPUT_RULES` línea 47 → método `inputRules()`; el resto de `ApplyPlan` es de la Task 7c, parte 04, que no vuelve a tocar `INPUT_RULES`)
- Modify: `app/Modules/Staffing/Queries/StaffingBlockersQuery.php` ya cubierto en 2e
- Test: `tests/Feature/Staffing/AssignTeacherTest.php`, `tests/Feature/Staffing/Selection/PickSelectionGroupRuleStatesTest.php` (archivo nuevo; no existe una prueba propia de `PickSelectionGroup`), `tests/Arch/ChangeAlternativesTest.php`, `tests/Unit/Solver/ApplyPlanTest.php`

**Interfaces:**
- Consumes: severidad por estado (2c), `ScheduleValidator::inputRules()` (2c).
- Produces: `ApplyPlan::inputRules(): list<string>` que delega en `ScheduleValidator::inputRules()` (sustituye a `INPUT_RULES`; las tres lecturas de `ApplyPlan::INPUT_RULES` pasan a la llamada); `PickSelectionGroup` veta con **toda** violación `Hard` de `checkTeacher()`.

- [ ] **Step 1: pruebas que fallan**
  - `AssignTeacherTest`: `it('RC-01: HC-09 en Avisa deja asignar a un docente no disponible y lo reporta como aviso')`; `it('HC-09 en Bloquea (de fábrica) impide asignarlo')`; `it('HC-01 nunca se relaja: una configuración con HC-01 en Avisa es rechazada por SetRuleState y la asignación sigue vetando el empalme (RC-03)')`.
  - Selección: `it('RC-01: HC-22 en Avisa deja elegir un grupo que pasa el tope de la plaza administrativa')`; `it('HC-08 en Bloquea (configurado por el admin) veta la elección que pasa su banda de horas; en Avisa (de fábrica) no (SEL-05)')` (supuesto por confirmar, Discrepancia 4).
  - `ChangeAlternativesTest` / `ApplyPlanTest`: `it('las reglas de entrada de ApplyPlan salen de las clases independientes del acomodo: HC-07, HC-08 y HC-13')`: `ApplyPlan::inputRules()` es `['HC-07','HC-08','HC-13']`.
  - `it('RC-01: una alternativa con HC-04 en Apagado y la sesión fuera de la ventana de la modalidad (dentro de 7:00-22:00) ya no se descarta')` (`ProposeChangeAlternatives` vía `AssessChangeImpact::simulateSessions`).
- [ ] **Step 2:** `... --filter='AssignTeacherTest|ChangeAlternativesTest|ApplyPlanTest|PickSelectionGroup'` → FAIL.
- [ ] **Step 3: implementar.** `ensureTeacherRules()`: `$blocking = array_filter(validator->checkTeacher(...)->violations(), fn ($v) => $v->severity === ConflictSeverity::Hard)`; quitar `HARD_RULES` y la lista. `checkTeachers()` usa `ScheduleValidator::teacherRules()` (2c) en lugar de `TEACHER_RULES`; confirmar que `CandidateMarks::FINAL_TIER/BAND_TIER/NOTICES` (`Staffing/Rules/CandidateMarks.php:20-29`) son mapas id → etiqueta (llaves, no listas de valores) y no se tocan.
- [ ] **Step 4:** misma orden → PASS; `--filter='TeacherAssignmentNoticeTest|AssignPageTest|SelectionTimetable|RankingTest|ProposeChange'` → PASS.
- [ ] **Step 5:** Pint; commit `refactor(staffing): assignment and selection obey the rule states`.

**Tamaño estimado:** ~150 líneas netas.

---

### Task 3e: Caminos paralelos (RoomSuggestionQuery, RoomLoanFree, SelectionRoomOptionsQuery)
**Fila del plan:** 1.179 · **Rama:** `feature/<issue>-parallel-paths-rule-states`

**Files:**
- Modify: `app/Modules/Scheduling/Queries/RoomSuggestionQuery.php` (`row()` líneas 151-264; agrega `'hard' => bool` y `'state'` a cada choque)
- Modify: `app/Modules/Staffing/Queries/SelectionRoomOptionsQuery.php` (`forGroup()` línea 96 y `blockedBySlot()`), `app/Modules/Staffing/Rules/RoomEligibility.php` (`evaluate()` línea 33)
- Modify: `app/Modules/Staffing/Queries/SelectionTimetableQuery.php` (`roomWarnings()` línea 210)
- Modify: vistas que muestran la opción: `app/Modules/Staffing/Views/offer/selection/rooms.blade.php`, `assign.blade.php` (solo si leen `rejected`; ver abajo)
- Test: `tests/Feature/Scheduling/RoomSuggestionQueryTest.php`, `tests/Feature/Staffing/Selection/SelectionRoomOptionsQueryTest.php` (verificar nombre con `rg -l SelectionRoomOptionsQuery tests`), `tests/Unit/Staffing/Selection/RoomEligibilityTest.php` (idem)

**Interfaces:**
- Consumes: `app(RuleConfig::class)` con `[$group->teachingDepartmentId(), $room->department_id]` para HC-10/HC-11 (S8) y `[$group->teachingDepartmentId()]` para HC-05/HC-06.
- Produces:
  - `RoomSuggestionQuery::row()`: cada entrada de `conflicts` lleva `hard: bool` (`Blocks`); con `Off` no se agrega la entrada **ni** se resta penalización; con `Warns` se agrega con `hard: false`. `selectable` sigue siendo `busy === null` (HC-02 físico).
  - `RoomEligibility::evaluate(?RequiredSpace $need, int $capacity, array $rooms, array $saleReserveBySlot, array $softened = []): array` — `$softened`: `array<string, RuleState>` por clave `'HC-05'` y `'HC-11'` (estado ya resuelto por quien llama); con `Off`, la capacidad y el bloqueo dejan de rechazar; con `Warns`, el salón entra a `eligible` **después** de los del rango y los sobrantes, y la salida agrega `notices: array<string, string>` (`'No le cabe el grupo (aviso)'`, `'Bloqueado (aviso)'`). Retorno: `['eligible' => …, 'rejected' => …, 'notices' => …]`.
  - `SelectionRoomOptionsQuery::forGroup()` pasa `$softened` y devuelve `notices` por salón elegible.

- [ ] **Step 1: pruebas que fallan**
  - `RoomSuggestionQueryTest`: `it('RC-01: con HC-05 apagado un salón chico no lleva el choque «No cabe» ni la penalización')`; `it('con HC-05 en Avisa lo lleva con hard=false; con Bloquea, hard=true')`; `it('HC-10 en Apagado: un salón de otro departamento no pide préstamo')` (sin entrada `HC-10`, `state.needsLoan` queda informativo); `it('S8: HC-11 usa también al departamento dueño del salón')`.
  - `RoomEligibilityTest`: `it('SEL-03, RC-01: con HC-05 apagado, un salón al que no le cabe el grupo se ofrece')`; `it('con HC-05 en Avisa se ofrece al final y con aviso')`; `it('HC-11 apagado deja de rechazar «Bloqueado»; con Bloquea rechaza como hoy')`; `it('HC-02 (ocupado) sigue rechazando siempre')`.
  - `SelectionRoomOptionsQueryTest`: `it('PickSelectionGroup acepta un salón bloqueado cuando HC-11 está en Avisa y lo rechaza cuando Bloquea')` (la Action pregunta aquí mismo, `PickSelectionGroup.php:139-158`).
- [ ] **Step 2:** `... --filter='RoomSuggestionQueryTest|RoomEligibilityTest|SelectionRoomOptionsQueryTest'` → FAIL.
- [ ] **Step 3: implementar.** `SelectionRoomOptionsQuery` **no cambia** el filtro por dueño (SEL-01: `where('department_id', $owner)` líneas 109-112): es una decisión del 8 de diciembre sobre salones propios, no la regla HC-10 (Discrepancia 5). El filtro de tipo (SEL-02 / HC-06) tampoco: `typeReason()` es la regla de elegibilidad del docente, no el choque de laboratorio (Discrepancia 5). `SelectionTimetableQuery::roomWarnings()` pasa de la lista literal a las violaciones de `validateGroup()` cuya regla es del catálogo con familia `Rooms`, sin candado físico y no `HC-10` (cadena suelta)… **sin lista:** `fn ($v) => ConflictRuleCatalog::has($v->rule) && ConflictRuleCatalog::get($v->rule)->family === ConflictRuleFamily::Rooms && ConflictRuleCatalog::get($v->rule)->lock?->kind !== 'physical'`. Efecto: incluye HC-10 y HC-23 si existieran; en selección los salones son siempre del departamento, así que HC-10 no ocurre (verificar en la prueba).
- [ ] **Step 4:** misma orden → PASS; `--filter='SelectionTimetable|AssignSessionRoomTest|PickSelectionGroup|SessionRoomComponentTest'` → PASS.
- [ ] **Step 5:** Pint; commit `feat(scheduling): room suggestions and selection options obey the rule states`.

**Tamaño estimado:** ~260 líneas netas.

---

### Task 3f: Evaluadores (HardRuleEvaluator, ReanalysisAdvisor)
**Fila del plan:** 1.179 · **Rama:** `feature/<issue>-evaluators-rule-states`

**Files:**
- Modify: `app/Modules/Scheduling/Rules/Evaluator/HardRuleEvaluator.php` (`evaluate()` línea 53; método nuevo `warnings()`)
- Modify: `app/Modules/Scheduling/Rules/ReanalysisAdvisor.php` (`advise()` línea ~70 y `expand()` líneas 156-203), `app/Modules/Scheduling/Rules/Reanalysis/AdvisorGroup.php` (`roomLimit()` línea 46; constructor: `?string $departmentId = null` al final), `app/Modules/Scheduling/Queries/ReanalysisSuggestionsQuery.php:92,113`
- Test: `tests/Unit/Scheduling/HardRuleEvaluatorTest.php`, `tests/Unit/Scheduling/ReanalysisAdvisorTest.php`

**Interfaces:**
- Consumes: `RuleGate::stateOf()` (2c), `RuleConfig`.
- Produces:
  - `HardRuleEvaluator::evaluate()`: devuelve solo violaciones nativas duras cuyo `RuleGate::stateOf()` es `Blocks` (con `Off` o `Warns` no entran); `HardRuleEvaluator::warnings(ScheduleState, ValidationScope, ?array $rules): ValidationResult` devuelve las que están en `Warns` con `Violation::soft` (lo que el motor penaliza y `score.py`/`verify.py` reportan). La lista `$rules` sigue filtrando por id.
  - `ContractState` **no** se toca aquí: depende de `SolverInput` v2, que se mezcla al final (Python primero), así que lo hace la Task 7d (parte 04) con `RuleSettings::toRuleConfig()`, que sube a al menos `Blocks` todo id presente en `hard_rules` (HC-08 sigue siendo tope del motor, spec §5.4) y pasa la configuración con `ScheduleStateBuilder::liveConfig()`.
  - `ReanalysisAdvisor::advise(array $rows, array $groups, array $careerCodes, DemandSettings $settings, ?NewGroupBase $opening = null, ?RuleConfig $rules = null)`; `null` = `RuleConfig::factory()`. Con HC-05 distinto de `Blocks` para el departamento del grupo, `AdvisorGroup::roomLimit()` se trata como `null` (la capacidad puede subir sin límite de salón); con HC-07 distinto de `Blocks`, la ampliación de cupo no se limita a lo libre (`free()`): suma hasta `$gap` y no sube la capacidad (supuesto por confirmar, Discrepancia 8). Los textos «(HC-05)» de la evidencia solo aparecen si la regla está en `Blocks`.

- [ ] **Step 1: pruebas que fallan**
  - `HardRuleEvaluatorTest`: `it('RC-01: una regla en Avisa no es un choque duro del evaluador pero sí un aviso')` (escenario HC-03 con `liveConfig` HC-03 `warns`: `evaluate()` vacío, `warnings()` con una violación `Soft`); `it('con Apagado ni lo uno ni lo otro')`; `it('C5: por instancia, el estado sale del departamento que imparte cada grupo')` (HC-03 `off` solo para `D1`: el empalme entre un grupo de D1 y uno de D2 sigue duro por la base `blocks`).
  - (Las pruebas de `ContractEvaluator` van en la Task 7d, parte 04.)
  - `ReanalysisAdvisorTest`: `it('RC-01: con HC-05 apagado la ampliación de cupo no se limita al salón más chico')` (grupo 40, salón 50, brecha 20: con `Blocks` sube hasta 50, con `Off` suma 20); `it('con HC-07 apagado amplía el cupo sin subir la capacidad')`; `it('de fábrica (null) conserva el comportamiento de hoy')`.
- [ ] **Step 2:** `... --filter='HardRuleEvaluatorTest|ReanalysisAdvisorTest'` → FAIL.
- [ ] **Step 3: implementar.** `HardRuleEvaluator` sigue sin leer la base ni el contenedor: la configuración viaja en el `ScheduleState` (`liveConfig`). `ReanalysisSuggestionsQuery` pasa `app(RuleConfig::class)` y el departamento que imparte cada grupo a `AdvisorGroup`.
- [ ] **Step 4:** misma orden → PASS; `--filter='ContractEvaluatorPerformanceTest|ReanalysisSuggestions|SuggestionBatchTest|PhpHeuristicEngineTest'` → PASS (la heurística PHP la cambia la parte del motor; aquí solo no debe romperse).
- [ ] **Step 5:** Pint; commit `refactor(solver): evaluators and advisor read rule states`.

**Tamaño estimado:** ~270 líneas netas.

---

### Task 3g: Prueba Arch contra listas literales de ids de reglas (y limpieza de demos)
**Fila del plan:** 1.179 · **Rama:** `feature/<issue>-arch-no-rule-lists`

**Files:**
- Create: `tests/Arch/NoRuleIdListsTest.php`
- Modify: `app/Modules/Scheduling/SchedulingServiceProvider.php:390` y `app/Modules/Staffing/StaffingServiceProvider.php:480` (demo checks)
- Modify: lo que aún quede según la prueba (ver Discrepancia 10)

**Interfaces:**
- Consumes: `nikic/php-parser` (ya lo usa `tests/Support/MigrationSafetyScanner.php`, sin dependencia nueva).
- Produces: `tests/Arch/NoRuleIdListsTest.php`: recorre `app/**/*.php` con `ParserFactory` y `NodeFinder`; falla por cada `Node\Expr\Array_` con al menos un elemento **sin llave** (`ArrayItem::$key === null`) cuyo valor sea `Scalar\String_` con `^(HC|SC)-\d+$`. Los mapas con id como llave (`CandidateMarks::FINAL_TIER = ['HC-01' => 'choque']`) y los accesos `$x['SC-05']` no cuentan. Rutas exentas (en el propio archivo de la prueba, con motivo): `app/Modules/Core/Rules/Conflicts/` (catálogo), `app/Modules/Scheduling/Rules/Constraints/` (las clases `Constraint`), `*/Database/Seeders/` (datos de demostración).

- [ ] **Step 1: la prueba (rojo hoy)**
  - `it('ninguna lista literal de ids HC- o SC- vive fuera del catálogo, las Constraint y los seeders')`: `expect($violations)->toBe([])` con el listado «archivo:línea → lista».
  - `it('el detector encuentra una lista literal')`: auto-prueba sobre un fuente de ejemplo `"<?php return ['HC-01', 'HC-02'];"` y no marca `['HC-01' => 'x']` ni `$a['HC-01']`.
- [ ] **Step 2:** `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction --filter=NoRuleIdListsTest` → FAIL con la lista restante (esperado: `BuildSolverInput::HARD_RULES`, `SoftWeights::RULES`, `FinalValidation::SESSIONLESS_RULES` si la parte del motor aún no las migró).
- [ ] **Step 3: implementar.** Demo checks: `SchedulingServiceProvider:390` → `->where('severity','hard')->whereIn('rule', roomRuleIds())` con ids de la familia `Rooms` del catálogo (un helper privado del provider; no una lista); `StaffingServiceProvider:480` → `where('severity','hard')->whereIn('rule', teacherRuleIds())` (familia `Teachers`) y `HC-08` como cadena suelta.
- [ ] **Step 4:** `... --filter='NoRuleIdListsTest|Arch'` → PASS (solo cuando las partes del motor y la 3a–3f estén mezcladas).
- [ ] **Step 5:** Pint; commit `test(arch): forbid literal rule id lists outside the catalog and constraints`.

**Tamaño estimado:** ~110 líneas netas (prueba 60, demos 20, auto-prueba 30).

---

## Resumen de tamaños (líneas netas, sin contar pruebas donde se indica)

| Tarea | Estimado |
|---|---|
| 2a Congelar al publicar | ~70 |
| 2b `ruleConfigFor` y mapa por carga | ~190 |
| 2c `RuleGate` y severidad por estado | ~380 (partible en 2c / 2c-bis) |
| 2d Recálculo y solo cargas vivas | ~170 |
| 2e Eliminar `ClosingWaivedRules` | ~150 |
| 3a Editor | ~230 |
| 3b Escrituras | ~330 (partible) |
| 3c Expand del trigger HC-07 | ~190 |
| 3d Staffing | ~150 |
| 3e Caminos paralelos | ~260 |
| 3f Evaluadores | ~270 |
| 3g Arch + demos | ~110 |

## Discrepancias

1. **Foto de configuración al publicar: columna, no `SnapshotPayload`.** El contrato pide congelar `snapshot()` «por el camino de `LoadSnapshotRequested`/`ProvideLoadSnapshot`/`SnapshotPayload`». Ese camino existe porque AcademicLoad no ve grupos (a su derecha), pero `RuleConfig` es de Core, a su izquierda: `PublishLoad` puede leerlo directo y `ProvideLoadSnapshot` (`Scheduling/Listeners/ProvideLoadSnapshot.php`) no hace falta. Además `SnapshotPayload::errors()` rechaza llaves de más (`SnapshotPayload.php` `check()`), cambiar su forma obligaría a subir `SCHEMA_VERSION` (`SnapshotPayload.php:30`), a tocar `PublishedSchedule::SCHEMA_VERSIONS` (`Queries/PublishedSchedule.php:60`), los exportes y `SnapshotDiff`. Se siguió el precedente de `diff` y `reason` (columnas jsonb/string nulas agregadas por `2026_11_17_194410`). Si se prefiere dentro del payload, 2a cambia y suma ~150 líneas.
2. **Cómo se llega a la carga de un grupo.** `ScheduleState` no conoce cargas; la carga es (periodo, modalidad, departamento que imparte) (M1, `AcademicLoad::ofDepartment`). Se agrega a la foto el mapa «modalidad|departamento → carga» y `loadIdOf()`; el contrato solo nombra `ruleConfigFor(loadId)`. Dos métodos nuevos (`loadIdOf`, `isFrozen`) y `anyOn()` no están en el contrato.
3. **`ContractState` pasó a la Task 7d (revisión de coherencia).** Depende de `SolverInput` v2, que se mezcla al final. Además, spec §5.4 dice que HC-08 es «aviso para personas y `remaining_hours` tope del motor» y §5.5 que `hard_rules` se deriva de lo que está en Bloquea: con HC-08 en Avisa de fábrica, `hard_rules` perdería HC-08 y el motor dejaría de respetar el tope de horas. Se resuelve en 7b (siempre en `hard_rules` toda regla con candado que aplica al motor, HC-08) y en 7d (`ContractState` sube a `Blocks` todo id de `hard_rules`).
4. **HC-08 en Bloquea y la selección.** `PickSelectionGroup` hoy veta solo HC-01, HC-09 y HC-22 y deja pasar HC-08 por SEL-05 (la banda ±2 con la casilla). Al quitar `HARD_RULES`, si el admin pone HC-08 en Bloquea, la selección también vetará la banda. Es lo coherente con «Bloquea impide asignar», pero contradice SEL-05; **supuesto por confirmar**.
5. **SEL-01 y SEL-02 no son HC-10 ni HC-06.** El spec §5.4 lista `SelectionRoomOptionsQuery` «SEL-01 a SEL-03 sobre HC-02, HC-10 y HC-11». En el código, SEL-01 filtra por dueño del salón por decisión del 8 de diciembre (salones propios confirmados en la revisión de salones, `SelectionRoomOptionsQuery.php:109-112`), SEL-02 es el tipo que pide la materia (`RoomEligibility::typeReason`) y solo SEL-03 (capacidad = HC-05) y el bloqueo (HC-11) corresponden a choques. Esta parte hace que obedezcan solo HC-05 y HC-11; HC-10 y HC-06 en selección quedan fuera. Decidir si Apagado de HC-10 debe abrir salones de otros departamentos (hoy no).
6. **Propuestas de carrera y HC-13.** `ProposalAvailability` no tiene grupo: usa el departamento de la carrera (`$career->department_id`) para resolver el estado; **supuesto por confirmar**. `CareerProposalPolicy` (spec §5.4 la lista) no evalúa HC-13 de oferta: solo `zeroInactiveCampus()` (campus inactivo, `CareerProposalPolicy.php:61-67`), que es un hecho de catálogo y no un choque. Se deja sin cambios.
7. **`AssignSessionRoom` y HC-11/HC-05/HC-06.** El spec lo lista como escritura que rechaza HC-02, HC-10 y HC-11, pero el código solo rechaza HC-02 (físico) y el préstamo vivo de otro grupo (HC-10); HC-05/06/11 «se guardan y quedan marcados» (`AssignSessionRoom.php:30-31`). Se respeta el código: HC-11 no rechaza aquí en ningún estado; solo cambia lo que el validador pinta. Si se quiere que HC-11 en Bloquea rechace al asignar, es comportamiento nuevo.
8. **Asesor de re-análisis con HC-05/HC-07 apagados.** Qué hace la sugerencia «ampliar cupo» cuando HC-05 o HC-07 no bloquean no está en el spec (§5.4 solo lista `ReanalysisAdvisor`). Se propone: sin límite de salón (HC-05) y sin límite de lo libre ni subida de capacidad (HC-07). **Supuesto por confirmar** con el usuario; sin confirmar, dejar el asesor sin cambios y solo marcar el texto.
9. **`RuleConfig` scoped y refresco.** `RuleConfig` es `scoped` (Task 1d): dentro de una misma petición o prueba, después de `SetRuleState`, la instancia no se actualiza sola. Por eso `ScheduleStateQuery` lee con `RuleConfigQuery::current()` y las escrituras (3b, 3e) resuelven `app(RuleConfig::class)` en cada llamada. Se recomienda que la Task 1c olvide la instancia (`app()->forgetInstance(RuleConfig::class)`) en el listener de `RuleSettingsChanged`; sin eso las pruebas lo hacen a mano.
10. **Prueba Arch y la parte del motor.** `tests/Arch/NoRuleIdListsTest` (3g) también atrapará `BuildSolverInput::HARD_RULES` (`BuildSolverInput.php:69`), `SoftWeights::RULES` (`Solver/Contract/SoftWeights.php:11`), `FinalValidation::SESSIONLESS_RULES` (`FinalValidation.php:29`) y `ApplyPlan::INPUT_RULES` (migrado en 3d). Las tres primeras son de la parte del motor; 3g debe correr al final. Los `isset($this->checks['HC-01'])` del `Builder` son accesos, no listas, y no se marcan.
11. **Filas del plan.** (Resuelta: Task 2 = 1.178 y Task 3 = 1.179; ver `00-contract.md`.)
12. **Familias y `TEACHER_RULES`.** `ScheduleValidator::teacherRules()` se deriva de la familia `Teachers` del catálogo: hoy sería HC-01, 08, 09, 22 y SC-09 (igual que la lista literal) más HC-24 cuando exista su clase `Constraint` (no existe todavía; la crea otra parte). HC-12 no está en `Structure` sino en `Groups` (01-core.md), por eso «totales del grupo» se marca con la interfaz `GroupTotalRule` y no por familia.
13. **`related.owner_department_id` de HC-11.** Para aplicar S8 sin listas, `RoomBlocked` agrega esa llave al `related` (se guarda en `schedule_conflicts.related`); no cambia `Violation::key()`.
14. **Editor y ventana exterior (C13).** Con HC-04 en Avisa/Apagado el editor debería ofrecer celdas fuera de la ventana propia (hasta `OuterWindow`). `WeekGrid` está en `Core/Support/WeekGrid.php` y dibuja solo la ventana del perfil; ampliarlo no está incluido en 3a (falta verificar su API) y queda como paso de la parte de pantalla (Task 5) o como 3a-bis.

---


# Parte 3 — Parámetros de los choques existentes (C8) y HC-24

Rutas relativas al worktree `/home/pc/pages/nexus/.worktrees/riel-choques-lineamientos`. Todas las citas `archivo:línea` se verificaron en `develop` 1075ddc6.

**Orden de esta parte (revisión de coherencia).** Después de la Task 1 (1a-1d) y de las Tasks 2b y 2c (parte 02: `ruleStateOf`, `configFor`, `OuterWindow`, `RuleGate`). 4 → 4b (después de 3b y, para las pruebas con sobrecupo de escritura, de 3c) → 4c → 4d → 5 → 5b y 5c (después de 3d de la parte 02; 5c además coordina con 7b de la parte 04, que también toca `BuildSolverInput`). Los parámetros se declaran aquí con las llaves reservadas por el catálogo de la Task 1a (`scheduling.room_capacity_overbooking_pct`, `scheduling.quota_overbooking_pct`, `scheduling.lab_space_types`, `scheduling.distinct_rooms_allowed`, `scheduling.typical_student_unique_only`, `scheduling.typical_student_first_semester_packages`, `scheduling.warn_weights`); la parte 04 lee `scheduling.warn_weights`.

## Hallazgos del código que fijan el diseño

- **Dónde viven los parámetros hoy.** `SettingDefinition` (`app/Modules/Core/Settings/SettingDefinition.php`) admite `Integer`, `Boolean`, `IntegerTable`, `BooleanTable`… y un `permission` (`SettingDefinition.php:47-66`). Cada módulo las declara en `settings()` de su provider: Scheduling lo hace en `SchedulingServiceProvider.php:237-245` (`scheduling.weekly_hours_tolerance`, `ClosingWaivedRules::definition()`). El precedente de pesos por regla es `solver.soft_weights` como `IntegerTable` con campos `sc_01…` (`Solver/Rules/SolverSettings.php:75-79`, `definitions()` en `:173+`): los campos solo admiten minúsculas, dígitos y `_`, y se leen como `SC-01` con `softWeightsByRule()`. Se copia esa forma para `hc_03…`.
- **Prueba que vigila las llaves.** `tests/Feature/Core/SettingsDeclaredTest.php:20-33` busca constantes `*SETTING = 'modulo.llave'` y llamadas `->setting('modulo.llave')` y exige que estén declaradas. Las constantes nuevas deben llamarse `*_SETTING`.
- **Cómo llega la regla a su parámetro.** `ScheduleState::setting(key, default)` (`Validation/ScheduleState.php:~269`) lee solo `staffing.*` y `scheduling.*` (`ScheduleStateQuery::SETTING_PREFIXES`, `:47`). Con `RuleConfig::param()` (contrato) ese camino se sustituye; los tres parámetros viejos `scheduling.weekly_hours_tolerance`, `staffing.*` se quedan como están.
- **La clave TecNM de una materia (HC-24).** En Nexus **`subjects.code` ES la clave TecNM**: la migración del SII une las claves del SII en la clave oficial del TecNM (`Imports/Sii/Steps/SubjectsStep.php:14-17` y `:36-39`: «la materia se une por su clave oficial del TecNM»; si no hay clave TecNM queda la del SII tal cual). Las claves del SII que se unieron quedan en `subject_aliases` (`docs/dominio/modelo-de-datos.md`, fila `subject_aliases`). `StateSubject::$code` ya llega al validador (`ScheduleStateQuery.php:118-122`, `Validation/State/StateSubject.php:17`). Por tanto «materias distintas por clave TecNM» = `count(distinct upper(trim(StateSubject::$code)))` de los grupos activos del docente; la misma clave en dos planes ya es una sola `Subject`, y varios grupos de la misma materia comparten `code`. No se necesita tabla nueva.
- **Quién es «de asignatura o de carrera» (C10).** `PositionKind` (`Faculty/Enums/PositionKind.php`): carrera = `TiempoCompleto|TresCuartos|MedioTiempo`; asignatura = `Asignatura`. Quedan fuera `Honorarios` y `Apoyo` (plaza administrativa, PL-03), y quien no tiene plaza. `ScheduleStateQuery::teachers()` ya lee `TeacherPosition::currentOn($term->starts_on)` con `kind` (`ScheduleStateQuery.php:176-179`), pero `StateTeacher` solo guarda `isHonorarios` y `administrativeHours`: hay que agregar una bandera.
- **HC-23 no es una `Constraint`.** Se calcula en dos consultas aparte: `Scheduling/Queries/ConflictBoardQuery.php:60` (`count(distinct s.room_id) … > 1 as multi_room`, `mixedRooms:` en `:82`) y `Staffing/Queries/CurrentLoadQuery.php:94` (`->unique()->count() > 1`). Hay que parametrizar los dos con el mismo número.
- **Listas cableadas de «espacio de práctica» (HC-06).** `RoomType::isPracticeSpace()` (`Facilities/Enums/RoomType.php:35-41`) la usan `LabRoom.php:26`, `RoomSuggestionQuery.php:174,176`, `NewGroupPlacementQuery.php:136`, `ReanalysisSuggestionsQuery.php:186`, `RoomSupply.php:106,170` y (Python/PHP) el motor. Todas deben leer el parámetro.
- **Capacidad (HC-05).** Comparaciones literales: `RoomCapacity.php:36`, `RoomSuggestionQuery.php:181` (`$tooSmall`), `RoomSupply.php:170`, `ReanalysisAdvisor.php:296-300`, `SetGroupCapacity.php:102-117`, `Solver/Engines/PhpHeuristic/Builder.php:976`, `Staffing/Rules/RoomEligibility.php` (SEL-03 «basta capacidad ≥ cupo»).
- **Cupos (HC-07).** `QuotasWithinCapacity.php:27-31` (`$seats <= $group->capacity`), `Rules/QuotaRules.php:37-41,63-69,127-160`, `Actions/SetGroupCapacity.php` (baja de capacidad contra `used + held`), `AcademicLoad/Rules/AgreementRules.php`, y el trigger de `group_quotas` (`2026_11_10_000003_create_group_quotas_table.php:28-50`), que rechaza con el texto «HC-07: los cupos del grupo suman N y su capacidad es M» (`QuotaRules.php:169`).
- **HC-04 hoy.** `ModalityWindow.php:25-47` (ventana del perfil + alineación a `block_minutes`) y `Rules/SessionRules.php:86-101` (el editor). Los días son ISO (1 = lunes … 6 = sábado, `ModalityProfile.php:50-53`).
- **El motor corre todas las `HC-` de `ScheduleValidator::CONSTRAINTS`.** `HardRuleEvaluator.php:30-37` filtra por prefijo `HC-`, así que una `Constraint` nueva HC-24 en esa lista corre también sobre `ContractState` (`Solver/Evaluation/ContractState.php:181`), donde `StateTeacher` se arma sin plaza (bandera falsa por omisión) y por tanto no da nada. Eso es lo deseado (ver tarea 5c).

## Convenciones de esta parte

Cada llave y valor de fábrica reproduce el comportamiento de hoy. Todas se declaran en una sola clase de Scheduling para que `SchedulingServiceProvider::settings()` quede corto:

- Clase nueva `App\Modules\Scheduling\Rules\ConflictParameters` (final, estática), con las constantes `*_SETTING`, `definitions(): list<SettingDefinition>` y los lectores tipados que reciben un `RuleConfig`.
- Permiso: `permission: CorePermission::RuleUpdate` (`App\Modules\Core\Enums\CorePermission`), sin `permissionOnly`, de modo que el admin (que tiene `core.setting.update` y `core.rule.update`) los edita tanto en «Parámetros» como en «Reglas de la carga», y un puesto que reciba solo `core.rule.update` también los edita (CF-01). Ver Discrepancia D2.
- Módulo `'scheduling'`, etiqueta `'Horarios'`.
- Las pruebas de regla usan `Tests\Support\Scheduling\States` y `ScheduleStateBuilder` (`tests/Support/Scheduling/States.php`, `Validation/ScheduleStateBuilder.php:173`).

### Interfaces que esta parte consume de otras partes (nombres supuestos; ver Discrepancias D1)

De la tarea del estado por carga (Scheduling) y del validador por estados:
- `ScheduleState::configFor(string $groupId): RuleConfig` — atajo de `ruleConfigFor($loadIdOfGroup)` (contrato: `ScheduleState::ruleConfigFor(?string $loadId): RuleConfig`).
- `ScheduleState::ruleStateOf(string $rule, StateGroup ...$groups): RuleState` — aplica C5 y S8 con los departamentos de esos grupos (y el dueño del salón donde toque) contra la configuración de la carga de cada grupo; el más estricto.
- `ScheduleStateBuilder::ruleConfig(RuleConfig $config): self` — para pruebas unitarias (sin base): todos los grupos usan esa configuración.
- Cada `Constraint` produce `Violation::hard` si el estado es `Blocks`, `Violation::soft` si es `Warns`, y no produce nada si es `Off`. Si la tarea del validador por estados deja un ayudante único (por ejemplo `Violation::forState(RuleState, …)`), úsese ese en vez del `if` que se escribe aquí.

De Core: `RuleConfig::param(string $key): mixed` (devuelve el valor guardado o el de fábrica de la `SettingDefinition`), `RuleConfig::stateFor(string $rule, array $departmentIds = []): RuleState`, `RuleState::{Blocks,Warns,Off}`, `CorePermission::RuleUpdate`.

---

### Task 4: Declarar los parámetros de los choques y sus lectores

**Fila del plan:** 1.180 · **Rama:** `feature/<issue>-rule-parameters`

**Files:**
- Create: `app/Modules/Scheduling/Rules/ConflictParameters.php`
- Modify: `app/Modules/Scheduling/SchedulingServiceProvider.php:237-245` (agregar `...ConflictParameters::definitions()` a `settings()`)
- Test: `tests/Unit/Scheduling/ConflictParametersTest.php` (nuevo)
- Test: `tests/Feature/Core/SettingsDeclaredTest.php` (ya existente: debe seguir verde, no se edita)

**Interfaces:**
- Consumes: `SettingDefinition`, `SettingType`, `CorePermission::RuleUpdate`, `RuleConfig::param()`, `RuleConfig::factory()`, `Facilities\Enums\RoomType`.
- Produces (todo en `ConflictParameters`):
  - Constantes de llave: `TYPICAL_STUDENT_UNIQUE_ONLY_SETTING = 'scheduling.typical_student_unique_only'` (bool, `true`), `TYPICAL_STUDENT_PACKAGES_SETTING = 'scheduling.typical_student_first_semester_packages'` (bool, `true`), `ROOM_OVERBOOKING_SETTING = 'scheduling.room_capacity_overbooking_pct'` (int, `0`, `min:0|max:100`, unidad `%`), `PRACTICE_ROOM_TYPES_SETTING = 'scheduling.lab_space_types'` (`BooleanTable`, campos `laboratorio`, `taller`, `sala_computo`, `aula`, `auditorio` con etiquetas de `RoomType::label()`; de fábrica `laboratorio`, `taller` y `sala_computo` en `true`, los otros en `false`), `QUOTA_OVERBOOKING_SETTING = 'scheduling.quota_overbooking_pct'` (int, `0`, `min:0|max:100`, `%`), `MAX_DISTINCT_ROOMS_SETTING = 'scheduling.distinct_rooms_allowed'` (int, `1`, `min:1|max:10`), `WARN_WEIGHTS_SETTING = 'scheduling.warn_weights'` (`IntegerTable`, `min:0|max:100`, campos `hc_03`, `hc_04`, `hc_05`, `hc_06`, `hc_09`, `hc_10`, `hc_11`, `hc_12`; de fábrica `50` cada uno; S3).
  - `public const array DEFAULT_WARN_WEIGHTS` (`['hc_03' => 50, …]`, mismos campos).
  - `public static function definitions(): list<SettingDefinition>`.
  - `public static function roomLimit(RuleConfig $config, int $roomCapacity): int` → `intdiv($roomCapacity * (100 + pct), 100)` (capacidad máxima de grupo que admite el salón con sobrecupo).
  - `public static function quotaLimit(RuleConfig $config, int $groupCapacity): int` → `intdiv($groupCapacity * (100 + pct), 100)` (suma máxima de cupos).
  - `public static function practiceTypes(RuleConfig $config): list<RoomType>` y `public static function isPracticeSpace(RuleConfig $config, RoomType $type): bool`.
  - `public static function maxDistinctRooms(RuleConfig $config): int`.
  - `public static function warnWeightsByRule(RuleConfig $config): array<string, int>` → `['HC-03' => 50, …]` (misma conversión que `SolverSettings::softWeightsByRule()`, `SolverSettings.php:107-116`); la usa el contrato v2 (`warn_weights`).
  - `public static function warnWeight(RuleConfig $config, string $rule): int` (50 si la regla no tiene campo).

- [ ] **Step 1: pruebas que fallan** en `tests/Unit/Scheduling/ConflictParametersTest.php`:
  - `it('RC-01: los parámetros nuevos de los choques valen lo de hoy de fábrica', …)`: con `RuleConfig::factory()` → `room_capacity_overbooking_pct` 0, `quota_overbooking_pct` 0, `distinct_rooms_allowed` 1, `typical_student_unique_only` `true`, `typical_student_first_semester_packages` `true`, `practiceTypes()` = `[Laboratorio, Taller, SalaComputo]`, `isPracticeSpace(Aula)` falso, `warnWeightsByRule()` = las 8 reglas HC-03, 04, 05, 06, 09, 10, 11 y 12 con 50.
  - `it('HC-05: el sobrecupo de 10 % sobre un salón de 30 deja grupos de hasta 33 y uno de 34 no cabe', …)`: `roomLimit($config10, 30) === 33`; con 0 %, 30.
  - `it('HC-07: el sobrecupo de 20 % sobre un grupo de 35 admite 42 lugares de cupos', …)`: `quotaLimit($config20, 35) === 42`.
  - `it('CF-S7: cada definición nueva acepta su propio valor de fábrica y exige core.rule.update', …)`: para cada `SettingDefinition` de `definitions()`: `->accepts($def->default)` y `->permission === CorePermission::RuleUpdate`; `SettingRegistry::fromDefinitions(ConflictParameters::definitions())` no lanza.
  - `it('rechaza sobrecupo fuera de 0 a 100, cero salones distintos y pesos fuera de 0 a 100', …)`: `->accepts(101)`, `->accepts(-1)`, `distinct_rooms_allowed` `accepts(0)` falso, `warn_weights` con `hc_03 => 101` falso.
  Config para las pruebas: `RuleConfig::fromSnapshot(['params' => [...]])` (la forma exacta de `snapshot()` la fija la tarea de Core; si cambia, usar el ayudante de esa tarea).
- [ ] **Step 2: correr y ver el fallo:** `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction tests/Unit/Scheduling/ConflictParametersTest.php` → FAIL (clase inexistente).
- [ ] **Step 3: implementar** `ConflictParameters` con el docblock que cita RC-01 (parámetros), HC-03, HC-05, HC-06, HC-07, HC-23 y S3; las `help` de cada definición en español llano, p. ej. HC-05 «Cuántos por ciento puede pasar un grupo de la capacidad de su salón antes de contar como choque. 0 es lo de siempre: no puede pasar»; HC-06 «Qué tipos de salón sirven para las prácticas de una materia con laboratorio»; pesos «Cuánto pesa en el motor cada choque que está en Avisa, de 0 a 100. Aplica desde la siguiente corrida» con `savedNotice`. Registrar en `settings()`.
- [ ] **Step 4: correr** `… test --no-interaction tests/Unit/Scheduling/ConflictParametersTest.php tests/Feature/Core/SettingsDeclaredTest.php tests/Feature/Core/SettingsPageTest.php` → PASS.
- [ ] **Step 5:** `docker compose exec -w /app/.worktrees/<rama> app ./vendor/bin/pint`
- [ ] **Step 6: commit** `feat(scheduling): declare the editable parameters of the existing conflict rules` (con el pie de atribución del repositorio).

Tamaño estimado: ~170 líneas netas (130 de código, 40 de prueba extra a la lista).

---

### Task 4b: HC-03, HC-05 y HC-07 leen sus parámetros

**Fila del plan:** 1.180 · **Rama:** `feature/<issue>-hc03-hc05-hc07-parameters`

**Files:**
- Modify: `app/Modules/Scheduling/Rules/Constraints/TypicalStudentSchedule.php:33-60` y `:79-131` (`check`, `packageOverlaps`)
- Modify: `app/Modules/Scheduling/Rules/Constraints/RoomCapacity.php:36` (`if ($room->capacity >= $group->capacity)`)
- Modify: `app/Modules/Scheduling/Rules/Constraints/QuotasWithinCapacity.php:27-31`
- Modify: `app/Modules/Scheduling/Actions/SetGroupCapacity.php:102-117` (`ensureFitsRooms`) y la rama HC-07 que baja la capacidad (`:95-99`)
- Modify: `app/Modules/Scheduling/Rules/QuotaRules.php:37-41` (`ensureWithinCapacity`), `:63-69` (`ensureProposalFits`), `:127-160` (`ensureAgreementFits`, `overCapacity`) para comparar contra `quotaLimit()`
- Modify: `app/Modules/AcademicLoad/Rules/AgreementRules.php` (solo si compara cupos contra la capacidad: `grep -n capacity` no encontró comparación, ver Discrepancia D5; no se toca)
- Modify: `app/Modules/Scheduling/Queries/RoomSuggestionQuery.php:181` (`$tooSmall`) y `:221` (mensaje HC-05)
- Modify: `app/Modules/Scheduling/Support/RoomSupply.php:170`, `app/Modules/Scheduling/Rules/ReanalysisAdvisor.php:296-300`
- Modify: `app/Modules/Staffing/Rules/RoomEligibility.php` (comparación `capacity < capacity` de SEL-03)
- Test: `tests/Unit/Scheduling/TypicalStudentScheduleTest.php`, `RoomCapacityTest.php`, `QuotasWithinCapacityTest.php` (existen); `tests/Feature/Scheduling/SetGroupCapacityTest.php`, `SetGroupQuotasTest.php`, `RoomSuggestionQueryTest.php` (existen)

**Interfaces:**
- Consumes: `ConflictParameters::{roomLimit, quotaLimit}` y las constantes `TYPICAL_STUDENT_*` (Task 4); `ScheduleState::configFor()`, `ScheduleState::ruleStateOf()` (supuestos); para las Actions, `RuleConfig` resuelta del contenedor (`app(RuleConfig::class)`, `scoped`; contrato) y `RuleConfig::stateFor('HC-05', [$group->teachingDepartmentId()])`.
- Produces: nada nuevo; cambia el comportamiento de las reglas según parámetro.

Comportamiento exacto:
- **HC-03 «solo grupos únicos de su materia» (sí).** Con `true` se conserva el algoritmo actual (`TypicalStudentCombination::exists` y luego `singleGroupOverlaps`). Con `false` se omite el atajo de la combinación y se reporta **todo par de grupos de materias distintas del mismo semestre, plan y campus que se empalma**, aunque exista otro grupo de esa materia (mismo mensaje y mismos `related`, con el texto «…aunque su materia tiene otros grupos»). Las llaves del par van a `$reported` para que `packageOverlaps` no lo repita.
- **HC-03 «incluye paquetes de primer semestre» (sí).** Con `false`, `check()` no llama a `packageOverlaps()` (`:60`).
- **HC-05 sobrecupo.** La violación sale solo si `$group->capacity > ConflictParameters::roomLimit($config, $room->capacity)`; el mensaje y `related` conservan `room_capacity`/`group_capacity` y agregan `overbooking_percent`. `SetGroupCapacity::ensureFitsRooms` rechaza solo si el estado de HC-05 es `Blocks` y `$capacity > roomLimit(config, $room->capacity)`. `RoomSuggestionQuery::$tooSmall`, `RoomSupply::serves`, `ReanalysisAdvisor` (tope de crecimiento) y `RoomEligibility` usan `roomLimit()` en lugar de la capacidad cruda. Los caminos que dejan de filtrar o filtran con aviso según el estado son de la tarea de caminos paralelos (parte 2); aquí solo cambia el número.
- **HC-07 sobrecupo.** `QuotasWithinCapacity` compara `$seats <= quotaLimit($config, $group->capacity)`. `QuotaRules::ensureWithinCapacity/ensureProposalFits/ensureAgreementFits/overCapacity` y la rama de baja de capacidad de `SetGroupCapacity` usan el mismo límite (la capacidad nunca baja de `used + held` menos el sobrecupo permitido: `ceil((used+held)*100/(100+pct))`, y se documenta en el docblock). **El trigger de `group_quotas` sigue rechazando por encima de la capacidad mientras no se retire (expand/contract, otra tarea del riel); con sobrecupo > 0 la escritura chocará con él.** Esta tarea no puede cerrarse con la prueba de escritura con sobrecupo hasta que esa tarea se mezcle: la prueba de Action con sobrecupo 10 % va después de ella, en `4b-bis` si el orden de los PR lo exige (ver Discrepancia D4).

- [ ] **Step 1: pruebas que fallan.**
  - `tests/Unit/Scheduling/TypicalStudentScheduleTest.php`:
    - `it('HC-03: con «solo grupos únicos» en no, un empalme se reporta aunque la materia tenga otro grupo sin empalme', …)`: dos materias del semestre 1, la A con grupos `A1` (lun 7-9) y `A2` (mar 7-9), la B con `B1` (lun 8-10); con el parámetro en `true` no hay violación (`A2` + `B1` es combinación válida); con `false` hay violación en `A1` y en `B1` con `other_group_id` cruzado.
    - `it('HC-03: con «incluye paquetes de primer semestre» en no, los grupos de un mismo paquete que se empalman no dan choque', …)`: dos grupos con `package: 'PK1', packageNumber: 1` empalmados: 2 violaciones con `true`, 0 con `false`.
  - `tests/Unit/Scheduling/RoomCapacityTest.php`: `it('HC-05: con 10 % de sobrecupo, un grupo de 33 cabe en un salón de 30 y uno de 34 no', …)` (0 violaciones y 1, mensaje «El salón A-1 tiene 30 lugares y … tiene 34 …»).
  - `tests/Unit/Scheduling/QuotasWithinCapacityTest.php`: `it('HC-07: con 20 % de sobrecupo, cupos que suman 42 en un grupo de 35 no dan choque y 43 sí', …)`.
  - `tests/Feature/Scheduling/SetGroupCapacityTest.php`: `it('HC-05: la capacidad de un grupo sube hasta el sobrecupo permitido del salón más chico', …)` (salón de 30, 10 % → admite 33, rechaza 34 con «HC-05: el salón … tiene 30 lugares»); `it('HC-05: con la regla en Avisa o Apagado, la capacidad sube sin tope de salón', …)`.
  - `tests/Feature/Scheduling/RoomSuggestionQueryTest.php`: `it('HC-05: con sobrecupo de 10 %, un salón de 30 deja de marcarse «No cabe» para un grupo de 33', …)`.
- [ ] **Step 2: correr y ver el fallo:** `… test --no-interaction --filter='HC-03|HC-05|HC-07' tests/Unit/Scheduling tests/Feature/Scheduling/SetGroupCapacityTest.php tests/Feature/Scheduling/RoomSuggestionQueryTest.php` → FAIL.
- [ ] **Step 3: implementar** según el comportamiento de arriba. Algoritmo no obvio, HC-03 con `false`:

  ```php
  // por cada [modalidad, campus, plan, semestre] del alcance, todos los grupos del semestre:
  // pares (a, b) con a.subjectId !== b.subjectId y firstOverlap(a, b) !== null  ->  dos Violation
  ```
- [ ] **Step 4: correr** lo mismo + `tests/Unit/Scheduling/ModalityWindowTest.php tests/Feature/Scheduling/ScheduleValidatorTest.php` (regresión) → PASS.
- [ ] **Step 5:** Pint.
- [ ] **Step 6: commit** `feat(scheduling): read HC-03, HC-05 and HC-07 parameters from the rule config`.

Tamaño estimado: ~260 líneas netas (código 140, pruebas 120). Si pasa de 400 con RoomEligibility y ReanalysisAdvisor, partir en `4b` (HC-03) y `4c` (HC-05/HC-07).

---

### Task 4c: HC-06 «tipos de espacio que cuentan» en todos los caminos

**Fila del plan:** 1.180 · **Rama:** `feature/<issue>-hc06-space-types`

**Files:**
- Modify: `app/Modules/Scheduling/Rules/Constraints/LabRoom.php:26`
- Modify: `app/Modules/Scheduling/Queries/RoomSuggestionQuery.php:174,176`
- Modify: `app/Modules/Scheduling/Queries/NewGroupPlacementQuery.php:136`
- Modify: `app/Modules/Scheduling/Queries/ReanalysisSuggestionsQuery.php:186`
- Modify: `app/Modules/Scheduling/Support/RoomSupply.php:106,170`
- Modify: `app/Modules/Scheduling/Support/CleanSchedulePlanner.php` (consulta `RoomSupply`; sin cambio propio salvo el constructor si recibe la lista)
- Modify: `app/Modules/Staffing/Rules/RoomEligibility.php` (`typeReason`, solo si usa `isPracticeSpace`; verificar con `grep -n isPracticeSpace`)
- Test: `tests/Unit/Scheduling/LabRoomTest.php`, `tests/Unit/Scheduling/RoomSupplyTest.php`, `tests/Feature/Scheduling/RoomSuggestionQueryTest.php` (existen)

**Interfaces:**
- Consumes: `ConflictParameters::isPracticeSpace(RuleConfig, RoomType)`, `ConflictParameters::practiceTypes()`.
- Produces: `RoomSupply::__construct` recibe además `list<RoomType> $practiceTypes` (o el `RuleConfig`), para que quien lo arma (`CleanSchedulePlanner`, `NewGroupPlacementQuery`, `ReanalysisSuggestionsQuery`) pase la lista una sola vez. Firma exacta se fija al abrir `RoomSupply.php:1-60`; los llamadores existentes pasan `ConflictParameters::practiceTypes(app(RuleConfig::class))`.
- `RoomType::isPracticeSpace()` no se borra (el motor Python y los datos demo lo siguen usando en el contrato v1); queda documentado como «valor de fábrica de HC-06».

- [ ] **Step 1: pruebas que fallan.**
  - `LabRoomTest`: `it('HC-06: con «aula» como tipo que cuenta, la práctica de una materia con laboratorio en un aula ya no da choque', …)`; `it('HC-06: con solo «laboratorio», un taller da choque y el mensaje dice el tipo del salón', …)`; las pruebas actuales (laboratorio, taller y sala de cómputo cuentan) siguen verdes con la configuración de fábrica.
  - `RoomSupplyTest`: `it('HC-06: RoomSupply ofrece para una práctica con laboratorio solo los tipos que cuentan', …)`.
  - `RoomSuggestionQueryTest`: `it('HC-06: «No sirve para práctica» no sale para un tipo que el parámetro hace contar', …)`.
- [ ] **Step 2:** `… test --no-interaction --filter='HC-06' tests/Unit/Scheduling tests/Feature/Scheduling/RoomSuggestionQueryTest.php` → FAIL.
- [ ] **Step 3: implementar.** En `LabRoom` el mensaje conserva «necesita laboratorio, taller o sala de cómputo» pero lista los tipos configurados: `implode(', ', array_map(fn ($t) => mb_strtolower($t->label()), $types))`. Un parámetro con todos los tipos en `false` es inválido: `ConflictParameters::definitions()` agrega la regla `array` + validación en `SetRuleParameters` (la tarea de Core) o, en esta tarea, un `rule` personalizado «al menos un tipo» (si `SettingDefinition::rules` no lo admite para tablas, anotar en el PR y dejar que `practiceTypes()` caiga a los de fábrica si la lista queda vacía).
- [ ] **Step 4:** correr lo mismo y `tests/Unit/Scheduling/CleanSchedulePlannerTest.php tests/Feature/Scheduling/ReanalysisSuggestionsQueryTest.php` → PASS.
- [ ] **Step 5:** Pint.
- [ ] **Step 6: commit** `feat(scheduling): make the practice room types of HC-06 configurable`.

Tamaño estimado: ~190 líneas netas.

---

### Task 4d: HC-23 «salones distintos permitidos» y HC-04 con límite exterior (C13)

**Fila del plan:** 1.180 · **Rama:** `feature/<issue>-hc23-hc04-outer-window`

**Files:**
- (`OuterWindow` y el marcado `related.locked` de `ModalityWindow` los crea la Task 2c, parte 02, con la API `OuterWindow::of($profile)` / `contains()` descrita abajo; esta tarea no los vuelve a crear. Sus pruebas `OuterWindowTest` y las de `ModalityWindowTest` se escriben en 2c; aquí quedan solo como verificación de regresión.)
- Modify: `app/Modules/Scheduling/Rules/SessionRules.php:80-105`
- Modify: `app/Modules/Scheduling/Queries/ConflictBoardQuery.php:60,82`
- Modify: `app/Modules/Staffing/Queries/CurrentLoadQuery.php:94`
- Modify: `app/Modules/Scheduling/Queries/GroupFitQuery.php:55-60` y `Scheduling/Queries/ScheduleEditorQuery.php` (rejilla `WeekGrid`): solo si la rejilla debe abrirse a la ventana exterior con HC-04 en Avisa/Apagado (ver pasos)
- Test: `tests/Unit/Scheduling/OuterWindowTest.php` (nuevo), `tests/Unit/Scheduling/ModalityWindowTest.php` (existe), `tests/Feature/Scheduling/ConflictBoardQueryTest.php` (existe), `tests/Feature/Staffing/CurrentLoadQueryTest.php` (existe)

**Interfaces:**
- Consumes: `ConflictParameters::maxDistinctRooms()`, `ModalityProfile` (`days`, `dayStart`, `dayEnd`, `blockMinutes`; `Core/Models/ModalityProfile.php`), `Validation\Minutes`, `RuleConfig::stateFor('HC-04', …)`, `RuleConfig::stateFor('HC-23', [$departmentId])`.
- Consumes (de 2c): `final readonly class OuterWindow` (`days: list<int>`, `start: int`, `end: int`; minutos desde medianoche) con `public const int START = 420` (7:00), `public const int END = 1320` (22:00), `public const array WEEKDAYS = [1,2,3,4,5]`, `public static function of(ModalityProfile $profile): self` y `public function contains(int $day, int $start, int $end): bool`. Regla de `of()` (definida en 2c): si `$profile->days` contiene 6 → la ventana propia del perfil (`days`, `dayStart`, `dayEnd`); si no → lunes a viernes de 7:00 a 22:00 (art. 157 del Reglamento docente). Lo usan también el editor y el motor (`outer_window` del contrato v2, `OuterWindow::of($profile)->toArray()`).

Comportamiento de HC-04 por estado de la regla para ese grupo (`ruleStateOf('HC-04', $group)`):
- `Blocks`: como hoy (ventana del perfil + alineación a `block_minutes`; violación dura).
- `Warns`: lo de hoy, pero blando si la sesión cae dentro de `OuterWindow`; **dura** si cae fuera de `OuterWindow` (límite del art. 157, C13), con mensaje «cae fuera del horario permitido por el Reglamento docente (7:00 a 22:00, lunes a viernes)» y `related.outer = true`.
- `Off`: no revisa ventana ni alineación del perfil, pero sigue revisando solo `OuterWindow` (violación dura igual que en `Warns`).
- HC-04 sigue siendo `allowedStates = [Blocks, Warns, Off]` sin candado (contrato/spec §5.1); el límite exterior es parte de la regla, no un candado de estado. Ver Discrepancia D3.

HC-23:
- `ConflictBoardQuery:60` pasa de `> 1` a `> :max` con `max = maxDistinctRooms($config)`; el valor llega por binding (`selectRaw('… > ? as multi_room', [$max])`). El estado por departamento de HC-23 se decide por grupo: se agrega `groups.teaching_department_id`-expresión `Group::TEACHING_DEPARTMENT` (ya seleccionada como `department_id`) y se filtra `mixedRooms` en PHP con `$config->stateFor('HC-23', [$row->department_id]) !== Off` (HC-23 admite `Warns` y `Off`; `Blocks` no existe para ella). `GroupBoardStatus::$mixedRooms` no cambia de forma.
- `CurrentLoadQuery:94` aplica el mismo límite y el mismo filtro de estado.
- Texto de la pantalla: `Scheduling/Views/conflicts/detail.blade.php:66` sigue diciendo «Salones distintos» pero agrega «más de N» cuando N > 1 (dato `$detail['maxRooms']`).

- [ ] **Step 1: pruebas que fallan.**
  - `OuterWindowTest`: `it('HC-04: la ventana exterior de una modalidad sin sábado es de lunes a viernes de 7:00 a 22:00', …)` (`contains(1, 420, 1320)` verdadero, `contains(6, 420, 480)` falso, `contains(1, 360, 420)` falso, `contains(1, 1260, 1380)` falso); `it('HC-04: una modalidad cuya ventana trae sábado conserva la suya', …)` (perfil EAD: `days [1..6]`, `07:00` a `21:00` → `contains(6, 420, 480)` verdadero, `contains(1, 1260, 1320)` falso).
  - `ModalityWindowTest`: `it('HC-04: en Avisa, una sesión fuera de la ventana pero dentro de 7:00 a 22:00 da un aviso', …)` (sesión lun 21:00-22:00 en una modalidad de 7:00 a 21:00 → `Violation` blanda); `it('HC-04: en Avisa o Apagado, una sesión antes de las 7:00 o después de las 22:00 sigue siendo choque duro', …)` (lun 6:00-7:00 y lun 22:00-23:00, estado `Off` → 1 violación dura cada una); `it('HC-04: en Apagado no revisa la alineación a bloques', …)`.
  - `ConflictBoardQueryTest`: `it('HC-23: con «salones distintos permitidos» en 2, un grupo con dos salones deja de avisar y uno con tres sigue avisando', …)`; `it('HC-23: Apagada para el departamento del grupo, no avisa', …)`.
  - `CurrentLoadQueryTest`: `it('HC-23: «Carga actual» usa el mismo límite de salones distintos que el tablero', …)`.
- [ ] **Step 2:** `… test --no-interaction --filter='HC-04|HC-23' tests/Unit/Scheduling tests/Feature/Scheduling/ConflictBoardQueryTest.php tests/Feature/Staffing/CurrentLoadQueryTest.php` → FAIL.
- [ ] **Step 3: implementar.** `SessionRules` (el editor) aplica la misma lógica por estado con `app(RuleConfig::class)`: con `Blocks` rechaza (como hoy); con `Warns`/`Off` solo rechaza lo que cae fuera de `OuterWindow` con «HC-04: la sesión debe quedar entre las 7:00 y las 22:00, de lunes a viernes (art. 157)». La rejilla del editor (`WeekGrid::of($profile)`) se abre a `OuterWindow` cuando HC-04 no bloquea **solo si** la tarea del editor (parte 2) ya la lee por estado; aquí se deja el gancho `OuterWindow::of()` y se anota en el PR.
- [ ] **Step 4:** correr lo mismo + `tests/Feature/Scheduling/ScheduleEditorPageTest.php tests/Feature/Scheduling/ConflictsPageTest.php` → PASS.
- [ ] **Step 5:** Pint. **Step 6: commit** `feat(scheduling): configurable distinct rooms for HC-23 and the outer window of HC-04`.

Tamaño estimado: ~280 líneas netas.

---

### Task 5: HC-24 «materias distintas del docente» (regla, validador, bandera del docente)

**Fila del plan:** 1.181 · **Rama:** `feature/<issue>-hc24-distinct-subjects`

**Files:**
- Create: `app/Modules/Scheduling/Rules/Constraints/DistinctSubjects.php`
- Modify: `app/Modules/Scheduling/Validation/State/StateTeacher.php` (campo `bool $limitsDistinctSubjects = false` al final del constructor)
- Modify: `app/Modules/Scheduling/Queries/ScheduleStateQuery.php:174-225` (`teachers()`: calcular la bandera desde `$positions`)
- Modify: `app/Modules/Scheduling/Validation/ScheduleValidator.php:49-65` (`CONSTRAINTS`: agregar `DistinctSubjects::class` después de `TeacherHours::class`). `TEACHER_RULES` ya no existe tras 2c: `teacherRules()` incluye HC-24 sola por su familia `Teachers` en el catálogo. `DistinctSubjects` implementa la interfaz marcadora `IndependentOfPlacement` (2c): HC-24 no depende de dónde queden las sesiones, así entra sola en `ScheduleValidator::inputRules()` y en `ApplyPlan::inputRules()` (3d)
- Modify: `tests/Support/Scheduling/States.php:50-62` (`subject()` recibe `?string $code = null`; `teacher()` recibe `bool $limitsSubjects = false`)
- Test: `tests/Unit/Scheduling/DistinctSubjectsTest.php` (nuevo); `tests/Feature/Scheduling/ScheduleStateQueryTest.php` (existe; prueba de la bandera)

**Interfaces:**
- Consumes: `StateSubject::$code` (clave TecNM, ver Hallazgos), `StateSubject::$countsTeacherHours`, `ScheduleState::ruleStateOf('HC-24', …$groups)`, `PositionKind`.
- Produces:
  - `final class DistinctSubjects implements Constraint` con `public const int MAX_SUBJECTS = 3` (arts. 155 y 156 del Reglamento docente; S7: no editable) y `rule(): 'HC-24'`; `check(ScheduleState $state, ValidationScope $scope): iterable<Violation>`.
  - `StateTeacher::$limitsDistinctSubjects: bool` (verdadero con plaza de carrera o de asignatura vigente al inicio del periodo; falso con honorarios solos, apoyo solo o sin plaza: C10).
  - Una `Violation` por cada grupo activo del docente que toca el alcance (como HC-08): `subjectType 'teacher'`, `subjectId` = docente, `groupId` = el grupo, `related` = `['distinct_subjects' => N, 'max' => 3, 'subject_codes' => list<string> (ordenadas), 'group_ids' => list<string>]`, mensaje «{Nombre} imparte {N} materias distintas y el Reglamento docente fija un máximo de 3 (arts. 155 y 156): {CLAVE-1}, {CLAVE-2}, …».

Algoritmo (no obvio):
```
para cada docente del alcance con $teacher->limitsDistinctSubjects:
    claves = { upper(trim(subject.code)) de cada grupo ACTIVO del docente
               cuya materia tiene countsTeacherHours = true }   // C11, PL-02; todos los campus y modalidades (como HC-08)
    si count(claves) <= MAX_SUBJECTS: seguir
    estado = $state->ruleStateOf('HC-24', ...todos los grupos activos del docente que cuentan)  // C5: el más estricto de sus departamentos
    Off -> seguir; Blocks -> hard; Warns -> soft
    emitir una violación por cada grupo activo del docente que toca el alcance (incluye los de materias que no suman horas)
```
Nota: las materias que no suman horas no cuentan ni como materia ni se excluyen del reporte, pero un grupo de una materia que no suma no es el que provoca el exceso, así que solo se reporta en los grupos de materias que sí cuentan (decisión de esta parte; ver D7).

- [ ] **Step 1: pruebas que fallan** en `DistinctSubjectsTest.php` (constructor de la prueba: `States::teacher('T1', 'Ana Pérez', limitsSubjects: true)` y `States::subject('S-A', 'Cálculo', code: 'ACF-0901')`):
  - `it('HC-24: cuatro materias distintas de un docente de carrera dan un aviso en cada uno de sus grupos', …)`: 4 grupos con claves distintas; con `Warns` (config de fábrica) → 4 `Violation::soft`, `related.distinct_subjects === 4`, `max === 3`, mensaje que contiene «4 materias distintas» y «arts. 155 y 156».
  - `it('HC-24: tres materias distintas o menos no dan nada', …)`.
  - `it('HC-24: varios grupos de la misma materia cuentan una vez', …)`: 5 grupos, 3 claves → 0.
  - `it('HC-24: la misma clave TecNM en dos materias (dos planes) cuenta una vez', …)`: dos `StateSubject` con ids distintos y `code: 'ACF-0901'` → 1 clave.
  - `it('HC-24: las materias que no suman horas (PL-02) no cuentan', …)`: 3 materias + una tutoría con `countsTeacherHours: false` → 0.
  - `it('HC-24: cuenta los grupos de todos los campus y modalidades del docente', …)`: grupos en `C1`/`C2` y modalidad `EAD`/`PRES` → 4 claves → aviso.
  - `it('HC-24: no aplica a honorarios, plaza administrativa ni a quien no tiene plaza docente', …)`: `limitsSubjects: false` con 6 claves → 0.
  - `it('HC-24: con la regla en Bloquea es choque duro y apagada no reporta nada', …)`: `ruleConfig(RuleConfig con HC-24 = blocks)` → `Violation::hard`; con `off` → vacío.
  - `it('HC-24: de fábrica es Avisa con candado del art. 156 y no se puede apagar', …)` (del catálogo: `ConflictRuleCatalog::get('HC-24')->defaultState === Warns`, `allowedStates === [Blocks, Warns]`, `lock->guidelineArticle` empieza por `reglamento-docente-tecnm#art-155` o `#art-156`; esta aserción pertenece a la tarea del catálogo y aquí solo se verifica que existe).
  - `ScheduleStateQueryTest`: `it('HC-24: la foto marca a quien tiene plaza de carrera o de asignatura y no a honorarios ni apoyo', …)`.
- [ ] **Step 2:** `… test --no-interaction tests/Unit/Scheduling/DistinctSubjectsTest.php --filter='HC-24'` → FAIL.
- [ ] **Step 3: implementar.** Bandera en `ScheduleStateQuery::teachers()`: junto a `$honorarios` (`:184`), `$limits = $positions->filter(fn ($plazas) => $plazas->contains(fn (TeacherPosition $p) => in_array($p->kind, [PositionKind::TiempoCompleto, PositionKind::TresCuartos, PositionKind::MedioTiempo, PositionKind::Asignatura], true)))` y pasar `$limits->has($teacher->id)` como último argumento de `new StateTeacher(…)`. `ScheduleValidator::teacherRules()` (2c) incluye `HC-24` por su familia para que `checkTeachers()` (asignación, ranking, selección) la calcule; `withTeacher()` ya cambia el docente del grupo, así que la regla ve el grupo candidato.
- [ ] **Step 4:** correr lo mismo + `tests/Unit/Scheduling/HardRuleEvaluatorTest.php tests/Feature/Scheduling/ScheduleValidatorTest.php tests/Feature/Scheduling/ScheduleValidatorPerformanceTest.php` → PASS (el evaluador corre las `HC-`, así que `HardRuleEvaluator::rules()` ahora incluye HC-24; actualizar la aserción de `HardRuleEvaluatorTest` que lista las reglas).
- [ ] **Step 5:** Pint. **Step 6: commit** `feat(scheduling): add HC-24 distinct subjects per teacher (arts. 155 and 156)`.

Tamaño estimado: ~230 líneas netas (regla 80, bandera 25, pruebas 125).

---

### Task 5b: HC-24 en la asignación, la selección y el tablero

**Fila del plan:** 1.181 · **Rama:** `feature/<issue>-hc24-staffing-board`

**Files:**
- Modify: `app/Modules/Staffing/Rules/CandidateMarks.php:23-30,36-60`
- Modify: `app/Modules/Staffing/Queries/RankingRow.php:22` (`NOTICES`: etiqueta de la marca) y su docblock de `$flags` (`:25`)
- Modify: `app/Modules/Staffing/Rules/RankedCandidate.php` y `app/Modules/Staffing/Actions/RankGroups.php:119-135` solo si propagan marcas por nombre (como `traslado_justo`, `RankedCandidate.php:30`, `RankGroups.php:132`); verificar y agregar `'materias_distintas' => $candidate->tooManySubjects` si el patrón se repite
- Modify: `app/Modules/Staffing/Actions/AssignTeacher.php:105` (la lectura de `checkTeacher()` muestra el aviso HC-24 como los demás avisos blandos; no bloquea)
- (`PickSelectionGroup` no se toca: la Task 3d, parte 02, quita `HARD_RULES` y la selección veta con toda violación dura, así que HC-24 en Bloquea veta sola y en Avisa solo marca. Esta tarea va después de 3d.)
- Modify: vista de la marca en el desglose del ranking (buscar `traslado justo` en `app/Modules/Staffing/Views`; `grep -rn "traslado justo" app/Modules/Staffing/Views`)
- Modify: `docs/dominio/reglas-de-negocio.md` (fila nueva HC-24 en la tabla de reglas duras, después de HC-23, `:31`)
- Test: `tests/Unit/Staffing/CandidateMarksTest.php`, `tests/Unit/Staffing/RankingRowTest.php` (existen); `tests/Feature/Staffing/RankGroupsTest.php`, `tests/Feature/Scheduling/ScheduleValidatorTest.php` (existen)

**Interfaces:**
- Consumes: `DistinctSubjects` y la violación HC-24 de la Task 5; `ConflictSeverity` (`Scheduling/Enums/ConflictSeverity.php`).
- Produces: la marca `materias_distintas` en `CandidateMarks::of()`:
  - violación HC-24 **blanda** → marca de aviso (como `traslado_justo`: solo marca, no mueve al candidato de lugar); se agrega a `CandidateMarks::NOTICES` como `'HC-24' => 'materias_distintas'` (el bucle ya exige `Soft`, `CandidateMarks.php:51-53`) y a `RankingRow::NOTICES` con la etiqueta «más de 3 materias»;
  - violación HC-24 **dura** (la regla en Bloquea) → bloque final como `HC-01`/`HC-09`: se agrega a `FINAL_TIER` solo si el bucle distingue severidad; como `FINAL_TIER` hoy se evalúa antes que `NOTICES` sin mirar severidad (`:45-52`), la implementación es una rama explícita: `if ($violation->rule === 'HC-24') { $found['materias_distintas'] = true; if hard → también 'sin_cupo'? }` **no**: se usa una marca propia `tope_materias` para el caso duro, para no confundir `sin_cupo` de HC-22. Orden final de salida: `[...FINAL_TIER, 'tope_materias', ...BAND_TIER, BAND_ACCEPTED, ...NOTICES]`.

- [ ] **Step 1: pruebas que fallan.**
  - `CandidateMarksTest`: `it('HC-24: el aviso de más de 3 materias distintas solo marca al candidato, sin moverlo de bloque', …)` (`CandidateMarks::of(new ValidationResult([candidateViolation('HC-24', hard: false)]))` = `['materias_distintas']`; y `FINAL_TIER` no contiene `materias_distintas`); `it('HC-24: con la regla en Bloquea baja al candidato al bloque final con la marca tope_materias', …)` (`hard: true` → `['tope_materias']`).
  - `RankingRowTest`: `it('HC-24: la fila del ranking muestra «más de 3 materias» como aviso', …)`.
  - `RankGroupsTest`: `it('HC-24: un docente que con este grupo llegaría a 4 materias distintas se marca y se puede asignar', …)` (marca presente, `eligible` sin cambio).
  - `tests/Feature/Staffing/AssignTeacherTest.php` (verificar el nombre real con `ls tests/Feature/Staffing | grep -i assign`): `it('HC-24: asignar un cuarto grupo de otra materia avisa y no impide asignar', …)`.
  - Escalado a selección: `tests/Feature/Staffing/Selection/` (carpeta existente `tests/Unit/Staffing/Selection`; la de Feature se verifica al abrir): `it('HC-24: elegir un cuarto grupo de materia distinta en la selección avisa y no la impide', …)`; si con `Blocks` configurado el docente no puede elegirlo, `it('HC-24: con la regla en Bloquea la selección no deja elegir el grupo de la cuarta materia', …)`.
- [ ] **Step 2:** `… test --no-interaction --filter='HC-24' tests/Unit/Staffing tests/Feature/Staffing` → FAIL.
- [ ] **Step 3: implementar** la rama de `CandidateMarks` y la etiqueta. En `PickSelectionGroup` (la selección corre `checkTeacher` en `:127`) el veto lee `ConflictSeverity::Hard` sobre `HARD_RULES`; HC-24 en Bloquea veta por severidad dura (3d), sin ningún literal nuevo. Agregar la fila HC-24 a `docs/dominio/reglas-de-negocio.md` con los textos de C6, C10, C11 y S7.
- [ ] **Step 4:** correr lo mismo + `tests/Feature/Staffing/AssignPageVolumeTest.php` → PASS.
- [ ] **Step 5:** Pint. **Step 6: commit** `feat(staffing): mark HC-24 in the teacher ranking, assignment and selection`.

Tamaño estimado: ~210 líneas netas.

---

### Task 5c: HC-24 en el tablero de choques, el cierre y como aviso de entrada del motor

**Fila del plan:** 1.181 · **Rama:** `feature/<issue>-hc24-board-solver-input`

**Files:**
- Modify: `app/Modules/Scheduling/Actions/SyncScheduleConflicts.php` (confirmar con `grep -n "CONSTRAINTS\|validateLoad"` que HC-24 entra solo por `CONSTRAINTS`; no se espera cambio) y la lista de reglas que muestra el tablero (`Scheduling/Queries/ConflictBoardQuery.php` por `schedule_conflicts.rule`: sin lista literal, no cambia)
- (`ApplyPlan::inputRules()` ya incluye HC-24 por la interfaz marcadora `IndependentOfPlacement` de `DistinctSubjects`, Task 5 + 3d; aquí solo se prueba. Esta tarea va después de 3d.)
- Modify: `app/Modules/Solver/Queries/BuildSolverInput.php:~225-252` (agregar a `SolverInputBuild::$warnings` un aviso por docente con HC-24 en los grupos de la corrida; nunca cambia la entrada)
- Modify: `app/Modules/Solver/Evaluation/ContractState.php:181` (sin cambio: `StateTeacher` toma `limitsDistinctSubjects = false`; se agrega un comentario que dice por qué)
- Modify: `app/Modules/Scheduling/Queries/ClosingBlockersQuery.php`, `GroupClosingFlagsQuery.php`, `Staffing/Queries/StaffingBlockersQuery.php`, `Scheduling/Listeners/BlockStaffingWithHardConflicts.php`: solo si usan una lista de reglas; con HC-24 en Avisa no bloquea (C3) y con Bloquea la bloquea por severidad dura, así que no se espera cambio (verificar con `grep -n "HC-" ` en cada uno)
- Modify: `docs/dominio/modelo-de-datos.md` (la nota de `schedule_conflicts.rule` agrega HC-24)
- Test: `tests/Feature/Scheduling/ScheduleValidatorTest.php`, `tests/Feature/Scheduling/ConflictBoardQueryTest.php`, `tests/Feature/Scheduling/QueueConflictRecomputeTest.php` (existen); `tests/Feature/Solver/` (buscar el test de `BuildSolverInput` con `ls tests/Feature/Solver | grep -i build`)

**Interfaces:**
- Consumes: `ValidationResult`, `ScheduleValidator::validateLoad()`, `DistinctSubjects`.
- Produces: en `SolverInputBuild::$warnings` una cadena por docente: «HC-24: {Nombre} tiene {N} materias distintas en el periodo y el Reglamento docente fija 3 (arts. 155 y 156). El motor no cambia docentes: corrígelo en la asignación.» (solo si el estado de HC-24 de ese docente no es `Off`). `ApplyPlan::inputRules()` = `['HC-07', 'HC-08', 'HC-13', 'HC-24']` (derivado del marcador, sin lista literal).

- [ ] **Step 1: pruebas que fallan.**
  - `ScheduleValidatorTest`: `it('HC-24: validateLoad reporta el aviso HC-24 de un docente con cuatro materias distintas y SyncScheduleConflicts lo guarda como aviso', …)`.
  - `ConflictBoardQueryTest`: `it('HC-24: el aviso no cuenta como pendiente para cerrar (hard = false)', …)` y `it('HC-24: con la regla en Bloquea el grupo cuenta con choque duro', …)`.
  - Prueba de `BuildSolverInput`: `it('HC-24: la entrada del motor avisa del docente con más de 3 materias y no cambia los grupos ni los docentes de la entrada', …)` (`warnings` contiene «HC-24:»; `input->groups`/`teachers` idénticos a una corrida sin el exceso).
  - `ApplyPlanTest` (verificar nombre real con `ls tests/*/Solver | grep -i applyplan`): `it('HC-24: una violación HC-24 del motor sale como problema de entrada y no retiene al grupo', …)`.
- [ ] **Step 2:** `… test --no-interaction --filter='HC-24' tests/Feature/Scheduling tests/Feature/Solver tests/Unit/Solver` → FAIL.
- [ ] **Step 3: implementar.** `BuildSolverInput` ya tiene el `ScheduleState` real (`:225-252`): correr `ScheduleValidator::validate($state, ValidationScope::groups(...$includedIds), ['HC-24'])` y convertir cada docente distinto en un aviso (un aviso por docente, no por grupo).
- [ ] **Step 4:** correr lo mismo + `tests/Arch` → PASS.
- [ ] **Step 5:** Pint. **Step 6: commit** `feat(solver): report HC-24 as an input warning and never hold a group for it`.

Tamaño estimado: ~140 líneas netas.

---

## Discrepancias

- **D1. (Resuelta en la revisión de coherencia: la Task 2b de la parte 02 produce ahora `configFor`, `ruleStateOf` y `ScheduleStateBuilder::ruleConfig`.)** Original: el contrato solo fija `ScheduleState::ruleConfigFor(?string $loadId)`. Estas tareas usan además `ScheduleState::configFor(string $groupId)`, `ScheduleState::ruleStateOf(string $rule, StateGroup ...$groups)` y `ScheduleStateBuilder::ruleConfig(RuleConfig)`. `StateGroup` hoy no lleva `loadId` (`Validation/State/StateGroup.php:15-30`), así que quien implemente el mapa carga → configuración debe agregar el vínculo grupo → carga. Si esa parte nombra distinto, solo cambian estas llamadas. Tampoco está fijada la forma de `RuleConfig::snapshot()`/`fromSnapshot()` que usan las pruebas de la Task 4.
- **D2. «Permiso core.rule.update» en las `SettingDefinition`.** `SettingDefinition::permission` es un permiso que **se suma** a `core.setting.update` (`SettingDefinition.php:35-36`), a menos que `permissionOnly: true`. Se eligió sin `permissionOnly` para que quien tenga `core.setting.update` los siga viendo en «Parámetros». Si el usuario quiere que solo `core.rule.update` los edite (C2), basta `permissionOnly: true`. Hoy el admin tiene ambos y el resultado es el mismo.
- **D3. HC-04 «sin candado» pero con piso duro.** (El spec C13 lo dice expresamente: aun en Avisa o Apagado nunca se sale de 7:00 a 22:00 de lunes a viernes; queda como está y solo se anota la tensión con «Apagado: ni se calcula ni se muestra».) El spec (§5.1, C13) permite HC-04 en Bloquea/Avisa/Apagado y a la vez dice que «nunca de 7:00 a 22:00 lun-vie». Se implementó el piso como choque duro **independiente del estado** (Avisa y Apagado siguen reportando fuera de `OuterWindow`). Eso contradice «Apagado: ni se calcula ni se muestra» (C3). El spec no dice cómo se resuelve; si se prefiere que Apagado calle del todo, el piso del art. 157 quedaría sin respaldo. Pregunta para el usuario.
- **D3b. «Ventana propia si trae sábado» es ambiguo.** Se leyó como «si `days` del perfil contiene 6, la ventana exterior es la del perfil completo (días y horas)»; otra lectura sería «lunes a viernes de 7:00 a 22:00 más el sábado del perfil». Supuesto por confirmar.
- **D4. El sobrecupo de HC-07 choca con el trigger de `group_quotas`** (`2026_11_10_000003_create_group_quotas_table.php:28-50`), que rechaza por encima de la capacidad sin leer ningún parámetro. Las pruebas de escritura con sobrecupo > 0 dependen de la tarea que lo retira (spec §5.4, «el detalle exacto queda al plan»). La parte de la regla pura (`QuotasWithinCapacity`) no depende de ella.
- **D5. `AgreementRules` no compara capacidad.** El spec §5.4 lo lista bajo HC-07/HC-10, pero `AcademicLoad/Rules/AgreementRules.php` solo menciona HC-07 en docblock (`:16,144`): la comparación real está en `QuotaRules::ensureAgreementFits/ensureProposalFits`, que sí se cambian en la Task 4b. `AgreementRules:144` (la carrera es de otro departamento) es HC-10/permiso, no la capacidad; no se toca aquí.
- **D6. HC-24 como «problema de entrada del motor».** El spec pide reportarla así. Los `inputProblems` salen de `hard_violations` que calcula el motor (Python o `HardRuleEvaluator` sobre `ContractState`), y el contrato **no trae las materias ni la plaza de los docentes** ni los grupos de otras modalidades que HC-24 cuenta (`TeacherInput` solo tiene `id`, `remaining_hours`, `honorarios`, horarios). Para no inflar el contrato v2 se resolvió así: `ContractState` deja la bandera en falso (el evaluador no reporta HC-24 en la propuesta), `INPUT_RULES` incluye HC-24 por si algún motor la emite, y el aviso real sale de `BuildSolverInput` en `SolverInputBuild::$warnings`, con el `ScheduleState` de la base. Si se quiere que aparezca en «Problemas de la entrada» (`RunComparison::inputProblems`), hay que agregar `teachers[].limits_distinct_subjects` y `groups[].subject_code` (ya existe en el contrato como `subject_code`) y calcularla en Python. Decisión pendiente.
- **D7. Qué grupos reciben la violación de HC-24.** No hay regla escrita: se reporta una violación por cada grupo activo del docente cuya materia suma horas (patrón de HC-08, `TeacherHours.php:49-63`). El spec solo dice «reportada». Supuesto por confirmar.
- **D8. HC-23 «Apagado» por departamento.** HC-23 no admite `Blocks` (spec §5.1: A/O). Se decide el estado por el departamento que imparte el grupo (`Group::TEACHING_DEPARTMENT`, GD-01), sin S8 (que es solo para HC-10/HC-11). Supuesto.
- **D9. Parámetros por carga publicada (C9).** Los parámetros nuevos viajan dentro de la foto congelada (`RuleConfig::snapshot()`, contrato). Las funciones de Actions (`SetGroupCapacity`, `QuotaRules`) leen la configuración viva porque solo escriben en cargas editables; un grupo de una carga publicada ya no se edita, así que no hace falta leer la foto congelada ahí.
- **D10. `scheduling.closing_waives_planned_conflicts`.** No es de esta parte (C7), pero HC-03 con `typical_student_*` y HC-12 comparten `ClosingWaivedRules` en `ClosingBlockersQuery`/`GroupClosingFlagsQuery`/`BlockStaffingWithHardConflicts`/`StaffingBlockersQuery`; esas cuatro piezas se simplifican en la parte de Core/validador, no aquí.
- **D11. Pesos de aviso (S3).** Se declaran en Scheduling (`scheduling.warn_weights`, 8 campos) y no en Solver (`solver.*`) para que Core, Scheduling y el motor lean la misma llave sin que Scheduling dependa de Solver. HC-07, HC-08, HC-13, HC-22 y HC-24 no llevan peso: el motor solo las reporta (spec §5.5). El contrato v2 los lee de `ConflictParameters::warnWeightsByRule()`.
- **D12. `RoomType::isPracticeSpace()` se conserva** para el motor y el contrato v1; el contrato v2 debe mandar `practice_space_types` (de `ConflictParameters::practiceTypes()`) y Python/`PhpHeuristic\Builder.php:711,976` leerlo. Esas dos piezas son de la parte del motor, no de esta.

---


# Parte 4 — Motor: contrato v2, Python (Task 6) y PHP (Task 7)

Orden de despliegue (spec §4 y §5.5): **todas las tareas 6x entran y se despliegan antes que la 7a**. Mientras Python no anuncie `contract_versions: [1, 2]` (`services/solver/app/__init__.py:6`), `CpSatClient` (`app/Modules/Solver/Engines/CpSat/CpSatClient.php:148`) rechaza un servicio que no entienda `SolverInput::VERSION`; por eso PHP pasa a v2 solo en 7a.

Decisiones de diseño que fijan las tareas (las que el spec deja al constructor, §10; todas «supuesto por confirmar» salvo que se diga otra cosa):

- **Resolución por instancia (C5, S8).** `department_rule_states[dept][rule]` trae el **estado efectivo del departamento** (su excepción, o la base si no tiene). El estado de una instancia es el más estricto (`Blocks > Warns > Off`) entre los departamentos involucrados; sin departamentos, la base `rule_states[rule]`. Instancia por regla: HC-04/05/06/09/12 = el grupo; HC-10/HC-11 = el grupo y el dueño del salón (`rooms[].owner_department_id`, S8); HC-03 = **la clave de cohorte** (más estricto entre todos los grupos, movibles y fijos, que la comparten); HC-07/08/13 = el grupo movible al que se le reporta. HC-01 y HC-02 son físicos: solo `blocks` u `off` (este último solo por compatibilidad con v1); `warns` en el contrato es un error de validación.
- **Orden lexicográfico (PS-10 ampliado).** programados > **avisos** (suma de `warn_weight × unidades`) > nivel del patrón > SC (con peso) > hora actual (PS-07). Los avisos van debajo de los programados (C3: mejor un grupo con aviso que sin horario) y encima del nivel y de las SC. Es la elección que el spec deja al constructor (§10); si el usuario prefiere el nivel antes que los avisos, cambia solo `Scales` en 6c.
- **Unidad del costo de aviso**: `warn_weights[rule]` (0 a 100, de fábrica 50, S3) por cada ventana/sesión que viola (HC-04, 05, 09, 10, 11), por grupo (HC-06, HC-12) y por empalme de clique de cohorte, contado como exceso sobre uno (HC-03).
- **v1 equivale a v2 sin avisos**: sin `rule_states`, el estado de HC-nn es `blocks` si está en `hard_rules` y `off` si no; sin `warn_weights`/`rule_params`/`outer_window`, valen los de fábrica (50; 0 %; `laboratorio`, `taller`, `sala_computo`; sin límite exterior). Con v1 el modelo CP-SAT debe ser **idéntico** al de hoy (misma cuenta de variables y restricciones); es la prueba de no regresión del §10 del spec.
- **`rule_params`** (parámetros nuevos ya resueltos): `capacity_overage_percent` (HC-05; 0 a 100) y `practice_space_types` (HC-06; lista de `RoomType`). HC-07 y HC-23/HC-24 no son del motor (HC-07 solo se reporta con los cupos que el contrato no trae; HC-22/23/24 los evalúa PHP con datos que el contrato no lleva y no entran a `rule_states` de las corridas).
- **`outer_window`** `{day_start, day_end, days}` (C13, art. 157; de fábrica 07:00, 22:00, lunes a viernes). Para cada campus la ventana exterior es la unión de esta con la propia del campus (así un campus con sábado lo conserva). Solo se usa con HC-04 en Avisa o Apagado; fuera de ella la sesión es siempre una violación **dura** de HC-04.

Comandos comunes (Python; ver `.github/workflows/ci.yml:41-58` y `services/solver/Dockerfile:30`), desde el worktree de la tarea:

```
docker build --target dev -t nexus-solver-dev services/solver
docker run --rm -e SOLVER_TOKEN=ci -v "$PWD/tests/Fixtures/solver:/fixtures:ro" -v "$PWD/services/solver:/srv/solver" nexus-solver-dev pytest -q <archivo o -k filtro>
docker run --rm -v "$PWD/services/solver:/srv/solver" nexus-solver-dev sh -c "ruff check . && ruff format ."   # el CI usa `ruff format --check`
```

(El montaje `-v .../services/solver:/srv/solver` es el de `docs/arquitectura/solver.md:635`. Pint no aplica a Python; sí a las tareas 7x. No se corre la suite completa de PHP en local, solo las pruebas filtradas.) Las pruebas de pytest nuevas usan los helpers de `services/solver/tests/instances.py` (`instance`, `group`, `teacher`, `room`, `slot`, `session`, `model_data`); la prueba de cada regla lleva el id en el nombre.

---

## Task 6a: Contrato v1/v2 en Python (entrada, salida, resolución de estados)

**Fila del plan:** 1.182 · **Rama:** `feature/<issue>-solver-contract-v2`

**Files:**
- Modify: `services/solver/app/__init__.py:6` (`CONTRACT_VERSIONS = [1, 2]`)
- Modify: `services/solver/app/contract/fields.py` (tipos `RuleStateField`, `WarnWeight`, `RuleKey`)
- Modify: `services/solver/app/contract/input.py:38-65` (versiones), `:239-262` (campos de `SolverInput`)
- Modify: `services/solver/app/contract/output.py:20,111-125` (versión, `warnings`)
- Modify: `services/solver/app/contract/__init__.py:8-51` (exporta `SUPPORTED_VERSIONS`, `RuleState`)
- Create: `services/solver/app/contract/rules.py` (modelos nuevos y resolución)
- Modify: `services/solver/app/engine/trivial.py:57`, `services/solver/app/model/solve.py:478` (ya copian `data.version`; solo verificar)
- Test: `services/solver/tests/test_contract_validation.py:32` (la prueba «versión distinta de 1»), `services/solver/tests/test_contract_fixtures.py`, nuevo `services/solver/tests/test_contract_v2.py`
- Create (fixtures compartidos con PHP): `tests/Fixtures/solver/v2/tiny/input.json` y `tests/Fixtures/solver/v2/tiny/output.json` (copia de `v1/tiny` con `version: 2` y los campos nuevos; no datos reales)
- Modify: `services/solver/tests/conftest.py:44-49` (`fixture_files(name, version="v1")`; la `RuntimeError` de `fixtures_dir` solo exige `v1`)

**Interfaces:**
- Produces (`app/contract/input.py`): `VERSION = 2`, `SUPPORTED_VERSIONS = (1, 2)`; `_version` acepta cualquiera de `SUPPORTED_VERSIONS` con el mensaje `versión no soportada: N (se soporta 1 o 2)`.
- Produces (`app/contract/rules.py`):
  - `class RuleState(StrEnum)`: `BLOCKS = "blocks"`, `WARNS = "warns"`, `OFF = "off"`; `rank` (2/1/0); `@staticmethod strictest(*states) -> RuleState`.
  - `class OuterWindow(ContractModel)`: `day_start: Time = "07:00"`, `day_end: Time = "22:00"`, `days: list[Weekday] = [1,2,3,4,5]` (valida orden como `CampusGrid`).
  - `class RuleParams(ContractModel)`: `capacity_overage_percent: bounded_int(0, 100) = 0`, `practice_space_types: list[NonEmptyStr] = ["laboratorio","taller","sala_computo"]`.
  - `class WarnWeights(StrictContractModel)`-estilo dict: `warn_weights: dict[HardRule, bounded_int(0, 100)]`; faltante = 50 (`DEFAULT_WARN_WEIGHT = 50`).
- Produces en `SolverInput` (todos opcionales con default, para v1): `rule_states: dict[HardRule, RuleStateField] = {}`, `department_rule_states: dict[NonEmptyStr, dict[HardRule, RuleStateField]] = {}`, `warn_weights: dict[HardRule, ...] = {}`, `rule_params: RuleParams = RuleParams()`, `outer_window: OuterWindow | None = None`.
- Produces métodos de `SolverInput`: `base_state(rule: str) -> RuleState` (`rule_states[rule]` si está; si no, `BLOCKS if rule in hard_rules else OFF`), `state_of(rule: str, departments: Iterable[str] = ()) -> RuleState` (más estricto de `department_rule_states[d].get(rule, base_state(rule))`; sin departamentos, `base_state`), `warn_weight(rule: str) -> int`.
- `SolverInput.assert_consistent` agrega: HC-01/HC-02 con `warns` (base o de departamento) → `ContractError([("rule_states.HC-01", "es un choque físico: solo admite blocks")])`; un `department_id` de `department_rule_states` que no aparece en `groups[].department_id` ni en `rooms[].owner_department_id` se ignora (no es error: PHP manda solo los que importan).
- Produces en `SolverOutput`: `warnings: list[RuleWarning] = []`, con `RuleWarning(ContractModel)` con los mismos campos que `HardViolation` (`rule`, `group_ids`, `teacher_id?`, `room_id?`, `message`), sin la regla «vacía cuando optimal/feasible» (los avisos sí pueden acompañar un `optimal`). `to_dict` ya omite nulos; añadir `if data.get("warnings") == []: del data["warnings"]` para que las salidas v1 vuelvan a su JSON exacto.
- Consumes: nada de otras tareas.

- [ ] **Paso 1: pruebas que fallan** en `test_contract_v2.py` (descripciones en el nombre, en español):
  - `test_acepta_la_version_1_y_la_2`: `parse_input({**tiny_input, "version": 1})` y `version: 2` no lanzan; `version: 3` lanza `ContractError` con «se soporta 1 o 2» en `version`.
  - `test_una_entrada_v1_deriva_los_estados_de_hard_rules`: `data.base_state("HC-05") is RuleState.BLOCKS`; con `hard_rules` sin HC-05, `OFF`.
  - `test_rc01_los_estados_de_v2_mandan_sobre_hard_rules`: `rule_states={"HC-05": "warns"}` y `hard_rules` con HC-05 → `warns`.
  - `test_rc02_el_departamento_mas_estricto_manda`: base `warns` en HC-09; `department_rule_states={"d1": {"HC-09": "off"}, "d2": {"HC-09": "blocks"}}` → `state_of("HC-09", ["d1"]) is OFF`, `state_of("HC-09", ["d1","d2"]) is BLOCKS`, `state_of("HC-09") is WARNS`.
  - `test_rc03_hc01_y_hc02_no_admiten_avisa`: `rule_states={"HC-01": "warns"}` → `ContractError` en `rule_states.HC-01`; ídem `HC-02` en un departamento.
  - `test_peso_de_aviso_de_fabrica_50_y_tope_100`: sin `warn_weights` `warn_weight("HC-09") == 50`; `{"HC-09": 101}` rechaza con «entre 0 y 100».
  - `test_ventana_exterior_de_fabrica`: sin `outer_window` es `None`; `{}` → 07:00, 22:00, `[1,2,3,4,5]`.
  - `test_la_salida_acepta_avisos_y_los_omite_si_vienen_vacios`: `to_dict(parse_output({... "warnings": []}))` no trae la llave; con un aviso sí, y un `status: "optimal"` con `warnings` no vacío es válido pero con `hard_violations` no vacío sigue fallando.
  - `test_los_fixtures_v1_siguen_leyendose_y_el_v2_tiny_vuelve_a_su_json_exacto`: ambos recorridos con `to_dict(parse_input(data)) == data`.
  - Ajustar `test_contract_validation.py:32` (la fila `"versión distinta de 1": (_set(["version"], 2) …`) a `version` 3 con el texto «se soporta 1 o 2».
- [ ] **Paso 2: correr y ver FAIL**: `… pytest -q tests/test_contract_v2.py tests/test_contract_validation.py tests/test_contract_fixtures.py` → FAIL (campos y clases no existen).
- [ ] **Paso 3: implementar** lo de Interfaces. `RuleStateField = enum_of(RuleState)` (mismo patrón que `ScopeKindField`). Las llaves `HardRule` ya validan `^HC-\d{2}$` (`fields.py:15`). `_version` pasa a `if number not in SUPPORTED_VERSIONS`. `output.py` sigue importando `Version`. `Resolución` vive en `SolverInput` (no en `app/model`), porque la usan `verify.py` y `score.py`, que **no importan `app/model`** (`verify.py:12-14`).
- [ ] **Paso 4: correr → PASS** (los mismos tres archivos) y `tests/test_api.py` (espera `contract_versions == CONTRACT_VERSIONS`, ahora `[1, 2]`).
- [ ] **Paso 5: ruff** (comando de arriba) y **commit**: `feat(solver): accept contract versions 1 and 2 with rule states` (alcance `solver`).

Tamaño estimado: **~260 líneas netas** (≈110 código, ≈150 pruebas y fixtures).

---

## Task 6b: Estados por instancia en `ModelData` (`active()` pasa a «Bloquea»)

**Fila del plan:** 1.182 · **Rama:** `feature/<issue>-solver-instance-states`

**Files:**
- Modify: `services/solver/app/model/data.py:23` (`HARD_RULES`), `:50-93` (`ModelData` y `of`), `:119-120` (`active`), `:122-170` (`room_reason`)
- Modify: `services/solver/app/model/pattern.py:35-60` (`Grid.of` acepta ventana exterior) — solo la parte de «rejilla ancha»; el uso va en 6d
- Modify (solo cambios mecánicos de llamada, sin cambiar comportamiento): `app/model/objective.py:198,208,424`, `app/model/constraints.py:180-182,196`, `app/model/solution.py:90`, `app/model/hint.py:243`, `app/model/room_model.py:271,345-346,368`, `app/model/variables.py:348,367,393,398,493,496,524,526,528`
- Test: nuevo `services/solver/tests/test_model_states.py`; existentes `test_model_variables.py:184,261,272`, `test_model_constraints.py:21,185,189`, `test_model_objective.py:254` deben pasar **sin cambios** (prueba de compatibilidad v1)

**Interfaces:**
- Produces en `ModelData` (reemplaza `rules: frozenset[str]` y `active`):
  - `state(rule: str, departments: Iterable[str] = ()) -> RuleState` → `self.source.state_of(rule, departments)`.
  - `active(rule: str, departments: Iterable[str] = ()) -> bool` → `state(...) is BLOCKS`. **Cambio de significado** (spec §4): antes «está en `hard_rules`», ahora «Bloquea». Con v1 las dos coinciden.
  - `enabled(rule, departments=()) -> bool` → `state(...) is not OFF` (la regla se evalúa: Bloquea o Avisa).
  - `warns(rule, departments=()) -> bool`.
  - `warn_weight(rule) -> int`.
  - `group_departments(group: GroupInput) -> tuple[str, ...]` → `(group.department_id,)`.
  - `room_departments(group, room_id) -> tuple[str, ...]` → `(group.department_id, owner)` si el salón tiene dueño (S8).
  - `cohort_departments: dict[str, frozenset[str]]` (cohorte → departamentos de **todos** sus grupos, movibles y fijos) y `cohort_state(key) -> RuleState` (HC-03 de esa clave).
  - `practice_types: frozenset[str]` (de `rule_params.practice_space_types`) en lugar de la constante `PRACTICE_SPACES` (`data.py:26`; el de `verify.py:25` se cambia en 6f); `is_practice_space(room_id)` lo usa.
  - `fits_capacity(room_id, group) -> bool` → `room.capacity * (100 + pct) >= group.capacity * 100` con `pct = rule_params.capacity_overage_percent`.
  - `room_check(room_id, group, day, start, end) -> RoomCheck` donde `RoomCheck` es `@dataclass(frozen=True) (blocked_by: str | None, warns: tuple[str, ...])`: recorre HC-11, HC-02, HC-10 con el estado de la instancia (`room_departments`); un estado Bloquea pone `blocked_by` (primero HC-11, luego HC-02, luego HC-10, el orden de `room_reason`, `data.py:158-166`); Avisa suma la regla a `warns`; Apagado no hace nada. HC-02 se evalúa solo con `active("HC-02")`. `room_reason` queda como `room_check(...).blocked_by` (compatibilidad con 20 llamadas de prueba).
- Produces `cohort_fixed` por departamento: `cohort_fixed_dept: dict[str, dict[int, list[tuple[int, int, str]]]]` (inicio, fin, `department_id` del grupo fijo) además del `cohort_fixed` actual (que no cambia), para que 6d/6e decidan el estado de un cruce con un fijo.
- Consumes: 6a (`SolverInput.state_of`, `warn_weight`, `rule_params`).

**Tabla de sitios (cada uno queda así; los que dependen de `Avisa` se completan en 6c–6e, aquí solo el nombre nuevo):**

| Sitio | Hoy | Queda |
|---|---|---|
| `objective.py:198` `_gap("SC-05", …, self.data.active("HC-01"))` | `hard_rules` | `data.active("HC-01")` (físico: Bloquea) |
| `objective.py:208` `_gap("SC-01", …, self.data.active("HC-03"))` | `hard_rules` | `self.data.active("HC-03", self.data.cohort_departments[key])` (Bloquea para toda la cohorte) |
| `objective.py:424` `exclusive = self.data.active("HC-01")` | `hard_rules` | igual, `active("HC-01")` |
| `constraints.py:180-182` | `data.active(rule)` | `data.enabled(rule)` para HC-03 y HC-06 (se agregan con avisos, 6e); `data.active(rule)` para HC-01/02 |
| `constraints.py:196` `if not data.active("HC-08")` | | por grupo (6e) |
| `solution.py:90`, `room_model.py:271,368` `data.active("HC-02")` | | igual (físico) |
| `room_model.py:345-346` HC-05/HC-06 | | `data.enabled(...)` (la fase B no introduce avisos nuevos; ver 6d) |
| `hint.py:243` HC-06 | | `data.active("HC-06", data.group_departments(group))` |
| `variables.py:348` `_pool_of` HC-10 | | `data.active("HC-10")` → se rehace en 6d |
| `variables.py:367,393,398,493,496,524,526,528` | | se rehacen en 6d/6e; aquí solo `active` → `enabled` donde la regla ya se evaluaba, sin cambiar v1 |

- [ ] **Paso 1: pruebas que fallan** (`test_model_states.py`):
  - `test_active_significa_bloquea`: instancia con `rule_states={"HC-09": "warns"}` → `model_data(d).active("HC-09") is False`, `enabled("HC-09") is True`, `warns("HC-09") is True`.
  - `test_hc03_el_estado_de_la_cohorte_es_el_mas_estricto_de_sus_grupos`: dos grupos en la cohorte `plan:p001:1:C1` de departamentos `d1` (`warns`) y `d2` (`blocks`, vía `department_rule_states`) → `cohort_state("plan:p001:1:C1") is BLOCKS`; solo grupos de `d1` → `WARNS`.
  - `test_hc10_incluye_al_dueno_del_salon` (S8): grupo de `d1` con HC-10 `off` para `d1`, salón de dueño `d2` con HC-10 `blocks` para `d2` → `room_check(...)` sin préstamo da `blocked_by == "HC-10"`; con ambos `off`, `blocked_by is None` y `warns == ()`.
  - `test_hc05_sobrecupo_porcentual`: salón de 30 y grupo de 33 con `capacity_overage_percent = 10` → `fits_capacity` verdadero; con 9 falso (30·109 = 3270 < 3300).
  - `test_tipos_de_practica_vienen_del_contrato`: `rule_params.practice_space_types = ["laboratorio"]` → `is_practice_space` de una `sala_computo` es falso.
  - `test_v1_no_cambia_el_modelo`: para `tiny`, `small` y `medium` (fixtures v1), `len(model.proto.variables)` y `len(model.proto.constraints)` tras `build_variables` + `add_hard_constraints` + `add_objective` son los de la rama base (valores fijados en la prueba, medidos antes del cambio).
- [ ] **Paso 2: correr y ver FAIL**: `pytest -q tests/test_model_states.py` → FAIL.
- [ ] **Paso 3: implementar** (`ModelData.rules` se elimina; todo lee `state_of`). Algoritmo no obvio: `cohort_departments` se arma recorriendo `data.groups` (movibles y fijos) una vez en `ModelData.of`.
- [ ] **Paso 4: correr** `pytest -q tests/test_model_states.py tests/test_model_variables.py tests/test_model_constraints.py tests/test_model_objective.py tests/test_model_rooms.py tests/test_model_room_model.py tests/test_model_hint.py` → PASS sin tocar las pruebas existentes (es el criterio de «v1 no cambia»).
- [ ] **Paso 5: ruff y commit**: `refactor(solver): resolve rule states per instance and read active() as Blocks`.

Tamaño estimado: **~300 líneas netas** (≈170 código, ≈130 pruebas).

---

## Task 6c: Avisos en el objetivo lexicográfico (infraestructura `WarnLedger`)

**Fila del plan:** 1.182 · **Rama:** `feature/<issue>-solver-warn-level`

**Files:**
- Modify: `services/solver/app/model/variables.py:60-300` (clase `Variables`, `Option`, `Window`: campos de costo)
- Create: `services/solver/app/model/warns.py` (`WarnLedger`, `Scales`)
- Modify: `services/solver/app/model/search.py:262-273` (`lns`), `:476-515` (`_improve_step` ya en `:610-673`), `services/solver/app/model/solve.py:313-335` (`_together`), `:354-387` (`_alone`)
- Test: nuevo `services/solver/tests/test_model_warns.py`; `test_model_search.py` y `test_engine_cpsat.py` siguen verdes sin cambios

**Interfaces:**
- Produces en `app/model/warns.py`:
  - `@dataclass class WarnTerm`: `rule: str`, `weight: int`, `coefficient: int`, `expression: cp_model.LinearExprT`, `ub: int` (cota superior de la expresión).
  - `@dataclass class WarnLedger`: `terms: list[WarnTerm]`; `add(rule, weight, expression, ub, coefficient=1)` (ignora `weight == 0` o `ub == 0`); `expression() -> cp_model.LinearExpr` (suma `weight*coefficient*expression`); `bound() -> int` (suma de `weight*coefficient*ub`); `by_rule(solver) -> dict[str, int]` (unidades violadas por regla, sin el peso).
  - `@dataclass(frozen=True) class Scales`: construye con `tiers_bound: int` y `warn_bound: int`; `per_warn = tiers_bound + 1`, `per_group = warn_bound * per_warn + tiers_bound + 1`. `Scales.of(variables) -> Scales` toma `tiers_bound = Σ max(option.tier)` como hoy (`search.py:268-270`) y `warn_bound = variables.warns.bound()`.
- Produces: `Variables.warns: WarnLedger` (vacío por omisión, `default_factory`), `Option.warn_cost: int = 0`, `Window.room_cost: dict[str, int] = {}` (usados por 6d).
- Cambios de objetivo (los cuatro sitios, mismo patrón):
  - `lns` (`search.py:273`): `model.maximize(scales.per_group * placed - (scales.per_warn * warn + tiers))` con `warn = variables.warns.expression()`. `per_group` de `on_solution` (`:280`) es `scales.per_group`; el techo `objetivo / per_group` sigue valiendo porque el sustraendo es menor que `per_group`.
  - `_together` (`solve.py:319-335`): igual en la primera resolución; en la segunda agrega `model.add(warn <= round(first.value(warn)))` junto a `placed >=` y `tiers <=`.
  - `_alone` (`solve.py:377-387`): la primera resolución minimiza `per_warn*warn + tiers` (en lugar de `tiers`); la segunda agrega `model.add(warn <= …)` además de `tiers <= …`.
  - `_improve_step` (`search.py:643-673`): igual; la primera resolución solo corre si algún grupo puede bajar de nivel **o** hay términos de aviso (`variables.warns.terms`); cota `warn <=` antes de `model.minimize(objective.expression())`.
  - **Sin avisos** (`warns.terms == []`) las fórmulas se reducen a las actuales (`per_warn*0 + tiers`, `per_group = tiers_bound + 1`): ninguna variable ni restricción nueva.
- Consumes: 6b.

- [ ] **Paso 1: pruebas que fallan** (`test_model_warns.py`):
  - `test_ps10_sin_avisos_las_escalas_son_las_de_hoy`: `Scales(tiers_bound=7, warn_bound=0).per_group == 8` y `per_warn == 8`.
  - `test_ps10_los_avisos_valen_menos_que_un_grupo_y_mas_que_el_nivel`: `Scales(tiers_bound=7, warn_bound=100)`: `per_group == 100*8 + 7 + 1 == 808`; una solución con 1 aviso (`per_warn` 8) cuesta menos que un grupo sin programar (808) y más que 7 niveles (7).
  - `test_un_grupo_con_aviso_se_prefiere_a_uno_sin_horario`: instancia con un único docente `t1` no disponible en toda la jornada (HC-09 `warns`, peso 50) y un grupo `g1` → `lns` lo programa (1 grupo) y `variables.warns` suma 1 ventana violada; con HC-09 `blocks` queda sin programar (comportamiento de hoy).
  - `test_el_motor_evita_el_aviso_si_hay_otra_salida`: dos horas posibles, una con el docente no disponible → elige la otra (0 avisos).
  - `test_el_peso_cero_apaga_el_costo`: `warn_weights={"HC-09": 0}` → ningún término en el ledger.
  - `test_los_avisos_van_encima_del_nivel_del_patron`: un grupo que, en su nivel 0 (patrón), viola un aviso y en el nivel 1 no → elige el nivel 1 (decisión del §10 del spec; si se cambia el orden esta prueba se invierte).
  - `test_los_avisos_van_encima_de_las_sc`: dos soluciones con el mismo nivel, una con un aviso y SC-01 mejor → gana la que no tiene aviso.
- [ ] **Paso 2: FAIL** (`pytest -q tests/test_model_warns.py`; las pruebas que usan HC-09 en Avisa se completan al terminar 6d, por eso 6c deja esas tres marcadas con el helper `add_manual_warn(variables, ...)` que agrega términos a mano y 6d las cambia a entradas reales; **no** se usa `skip`).
- [ ] **Paso 3: implementar** `warns.py` y los cuatro sitios. Algoritmo no obvio: `Scales` evita desborde: con pesos ≤ 100, ≤ 6 días y miles de ventanas, `warn_bound*per_warn` queda muy por debajo de 2^62; la prueba `test_las_escalas_caben_en_64_bits` usa `department-multicampus` con todo en Avisa y comprueba `scales.per_group < 2**62`.
- [ ] **Paso 4: PASS** (`pytest -q tests/test_model_warns.py tests/test_model_search.py tests/test_engine_cpsat.py tests/test_model_hint.py`).
- [ ] **Paso 5: ruff y commit**: `feat(solver): add warn level between placed groups and pattern tier (PS-10)`.

Tamaño estimado: **~280 líneas netas** (≈140 código, ≈140 pruebas).

---

## Task 6d: Dominios en Avisa (HC-04, 05, 09, 10, 11, 12) y límite exterior

**Fila del plan:** 1.182 · **Rama:** `feature/<issue>-solver-domain-warns`

**Files:**
- Modify: `services/solver/app/model/variables.py:300-310` (`_pools`/`_pool_of`), `:341-352` (`_pool_of`), `:355-375` (`unit_counts`), `:378-440` (`_domain`), `:455-500` (`_option_reason`, `_static_rooms`), `:503-590` (`_check_window`), `:593-605` (`_add_option`)
- Modify: `services/solver/app/model/pattern.py` (`Grid.of(campus, outer=None)`, `Grid.widened(outer_window) -> Grid`)
- Modify: `services/solver/app/model/data.py` (`windows: dict[str, Grid]` y `wide` por campus; `grids[campus]` pasa a ser la rejilla ancha solo si algún grupo movible del campus tiene HC-04 en Avisa u Apagado; si no, igual que hoy)
- Modify: `services/solver/app/model/room_model.py:335-350` (`_fitting`: la fase B nunca introduce un aviso nuevo)
- Test: nuevo `services/solver/tests/test_model_domain_warns.py`

**Interfaces:**
- Produces: `Grid.widened(outer: OuterWindow) -> Grid`: misma `block_minutes`, `start = campus.start - ceil((campus.start - outer.start)/block)*block` (nunca antes de `outer.start`; si el campus empieza antes, queda el del campus), `end = campus.start + floor((max(campus.end, outer.end) - campus.start)/block)*block`, `days = sorted(set(campus.days) | set(outer.days))` (el sábado de un campus se conserva). Los bloques siguen alineados al `day_start` del campus (el verificador independiente comprueba `(start - day_start) % block_minutes`).
- Produces `ModelData.windows[campus]` (la rejilla estrecha, la de hoy) y `ModelData.in_window(group, day, start, end) -> bool`.
- Reglas por regla (cada una con su estado de instancia de 6b):
  - **HC-04** — Bloquea: se rechazan las opciones fuera de `windows[campus]` con la razón `"HC-04"` (mismos textos de hoy en `rejected_options`); los días de `tiers(...)` son los de la ventana estrecha. Avisa: opciones dentro de la rejilla ancha, `Option.warn_cost += warn_weight("HC-04") × (ventanas fuera de la estrecha)`; los días de `tiers` son los de la rejilla ancha. Apagado: igual que Avisa con costo 0. Fuera de la rejilla ancha nunca (C13: dura).
  - **HC-05** — usa `data.fits_capacity`. Bloquea: filtra salones (`_static_rooms`, hoy `variables.py:493`). Avisa: no filtra; `Window.room_cost[room] += w` si no cabe. `threshold` de `GroupDomain` (hoy `variables.py:398`) = `group.capacity` solo con Bloquea; con Avisa/Apagado `0`.
  - **HC-09** — Bloquea: ventana fuera (hoy `:524`). Avisa: `_WindowCheck(None, warn_cost=w)`; el costo de la opción es la suma de sus ventanas.
  - **HC-10 / HC-11** — por `data.room_check` (6b) con la instancia grupo + dueño: Bloquea → sale; Avisa → el salón entra con `room_cost[room] += w` por regla violada. `_static_rooms` ya no descarta por HC-10 con Avisa.
  - **HC-12** — `unit_counts` (`:355-375`): con Bloquea, igual que hoy; con Avisa, las dos cantidades enteras más cercanas aunque excedan la tolerancia, con `Option.warn_cost += w` si `|count*unit - required| > tolerance`; Apagado, igual con costo 0. En rejillas exactas (60 min) una sola cantidad, sin aviso posible (se documenta en la prueba).
  - Un grupo con alguna de HC-05/06/10/11 en Avisa **no usa el conjunto de salones** (`_pool_of` devuelve `None`, `variables.py:348`), porque el conjunto abstrae por umbral de capacidad y no por salón; con HC-04 en Avisa u Apagado tampoco (los bloques del conjunto se indexan sobre la rejilla del campus).
- Términos de objetivo: al construir cada opción, `variables.warns.add("HC-xx", 1, option.literal, ub=1, coefficient=option.warn_cost_of(rule))` por regla; por salón `variables.warns.add(rule, w, window.rooms[room], ub=1)`; el reporte por regla sale de `WarnLedger.by_rule`.
- Fase B (`room_model.py:_fitting`, `:335-350`): para cada ventana, los candidatos son los salones que no violan ninguna regla con estado Bloquea **ni Avisa**, más el salón actual de la ventana (aunque tenga aviso). Resultado: la fase B no suma avisos (el costo de la fase A ya los midió). Con v1 queda idéntica.
- Consumes: 6b, 6c.

- [ ] **Paso 1: pruebas que fallan** (`test_model_domain_warns.py`; todas con `rule_states` en `warns` y su peso 50, comparando contra el mismo caso en `blocks`):
  - `test_hc09_en_avisa_permite_la_ventana_no_disponible_con_costo`: único docente no disponible el día 1 y 2 de 07:00 a 10:00 → con `blocks`, `variables.unplaceable()` contiene al grupo; con `warns`, el grupo tiene opciones y `lns` lo programa con 1 ventana violada (`by_rule == {"HC-09": 1}`).
  - `test_hc05_en_avisa_acepta_un_salon_chico_solo_si_no_hay_otro`: salones de 20 y de 40 para un grupo de 30 → elige el de 40 (0 avisos); solo el de 20 → lo elige con `room_cost` 50.
  - `test_hc05_sobrecupo_respeta_el_porcentaje`: `capacity_overage_percent = 10`, salón 30, grupo 33 → ni aviso ni bloqueo.
  - `test_hc10_en_avisa_usa_el_salon_de_otro_departamento_sin_prestamo`: único salón de dueño `d2`, sin `agreements` → con `blocks` el grupo queda sin opciones; con `warns` se programa con aviso HC-10.
  - `test_hc10_s8_manda_el_estado_mas_estricto_entre_grupo_y_dueno`: grupo de `d1` con HC-10 `warns`, dueño `d2` con `blocks` → el salón no entra.
  - `test_hc11_en_avisa_permite_un_salon_bloqueado_con_costo`.
  - `test_hc12_en_avisa_amplia_las_cantidades_de_unidades`: bloques de 50 min, 1 h semanal, tolerancia 0 → `unit_counts` con `blocks` es `[]` (hoy, `test_model_variables.py:261-272`), con `warns` es `[1, 2]` y la de 2 bloques lleva `warn_cost == 50`.
  - `test_hc04_en_avisa_sale_de_la_ventana_dentro_del_limite_exterior`: campus 07:00–10:00 (3 bloques) y `outer_window` 06:00–11:00, docente solo libre de 10:00 a 11:00 → `warns` programa a las 10:00 con `warn_cost` 50; con `blocks`, sin opciones.
  - `test_c13_nunca_fuera_del_limite_exterior`: mismo caso con docente libre solo de 22:00 a 23:00 → sin opciones aunque HC-04 esté `off`.
  - `test_c13_un_campus_con_sabado_conserva_su_ventana`: campus con `days=[1..6]` y `outer.days=[1..5]` → `Grid.widened(...).days` incluye 6.
  - `test_hc04_bloquea_conserva_las_razones_de_hoy`: las `rejected_options` de v1 no cambian (mismos conteos que `test_model_variables.py`).
  - `test_fase_b_no_introduce_avisos_nuevos`: un salón con aviso HC-05 que mejoraría SC-03 no se ofrece en `_fitting` salvo que sea el actual.
  - `test_v1_no_cambia_el_modelo` de 6b sigue verde.
- [ ] **Paso 2: FAIL** (`pytest -q tests/test_model_domain_warns.py`). Convertir en este PR las tres pruebas de 6c a entradas reales.
- [ ] **Paso 3: implementar** (las firmas de arriba; `_check_window` y `_static_rooms` devuelven el costo además de la razón; `_WindowCheck` gana `warn_cost: int = 0` y `room_costs: dict[str, int]`).
- [ ] **Paso 4: PASS** (`pytest -q tests/test_model_domain_warns.py tests/test_model_variables.py tests/test_model_room_model.py tests/test_model_rooms.py tests/test_model_warns.py tests/test_fixtures_cpsat.py`).
- [ ] **Paso 5: ruff y commit**: `feat(solver): widen domains for HC-04/05/09/10/11/12 in Warns within the outer window (C13)`.

Tamaño estimado: **~380 líneas netas** (≈220 código, ≈160 pruebas). Si pasa de 400, dividir en 6d (HC-09/10/11/12 y fase B) y 6d2 (HC-04 y rejilla ancha).

---

## Task 6e: Restricciones HC-03/HC-06 con variable de violación y reglas de entrada (HC-07/08/13)

**Fila del plan:** 1.182 · **Rama:** `feature/<issue>-solver-constraint-warns`

**Files:**
- Modify: `services/solver/app/model/constraints.py:55-60` (`RuleModel`), `:130-190` (`add_hc03`, `add_hc06`, `add_hard_constraints`), `:193-225` (`input_problems`)
- Modify: `services/solver/app/model/variables.py:455-470` (`_option_reason` ya no rechaza HC-06 en Avisa)
- Modify: `services/solver/app/contract/output.py` (usa `RuleWarning`, de 6a)
- Modify: `services/solver/app/model/solve.py:448-480` (`_output`: lee `input_problems` ya dividido), `services/solver/app/model/search.py` / `solve.py` donde se llame `input_problems` (grep `input_problems`)
- Test: nuevo `services/solver/tests/test_model_constraint_warns.py`; `test_model_constraints.py:185,189` sin cambios

**Interfaces:**
- Produces: `input_problems(data) -> InputProblems` con `@dataclass InputProblems: hard: list[HardViolation]; warnings: list[RuleWarning]`. El estado de HC-08 sale del `department_id` de **cada grupo movible** del docente (`data.state("HC-08", (group.department_id,))`): Bloquea → `hard`; Avisa → `warnings`; Apagado → nada. HC-07 y HC-13: sin datos en el contrato, no producen nada (igual que hoy, `constraints.py:196-206`); se documenta que sus estados viajan en el contrato solo para que PHP los aplique.
- `add_hc03(model, variables, data)` (`constraints.py:130`): por cada clique de cohorte `(key, day, start, literals)` de `variables.cohorts.cliques()`:
  - estado = `data.cohort_state(key)`.
  - Bloquea: `model.add_at_most_one(literals)` (como hoy).
  - Avisa: `excess = model.new_int_var(0, len(literals) - 1, "")`; `model.add(sum(literals) <= 1 + excess)`; `variables.warns.add("HC-03", w, excess, ub=len(literals)-1)`.
  - Apagado: nada.
  - Los cruces de un grupo movible con la ocupación **fija** de una cohorte (índice `cohort_fixed_dept` de 6b) ya los resuelve `_check_window` (`variables.py:528`): Bloquea → ventana fuera; Avisa → `_WindowCheck.warn_cost += w`; Apagado → nada. El estado de ese cruce es el más estricto entre el departamento del grupo y el del grupo fijo que ocupa.
- `add_hc06(model, variables, data)` (`constraints.py:165-185`): por grupo con `lab_practice`, estado = `data.state("HC-06", group_departments)`:
  - Bloquea: igual que hoy (`lab_units >= practice`).
  - Avisa: `short = model.new_bool_var("")`; `model.add(lab_units + max_practice * short >= practice)` con `max_practice = max(option.practice for option in domain.options)`; `variables.warns.add("HC-06", w, short, ub=1)`.
  - `lab_practice` en `_domain` (`variables.py:393`) pasa a `data.enabled("HC-06", …)`; con Avisa, `_option_reason` (`:455-470`) no rechaza por `"HC-06"` (el rechazo lo cubre la variable).
- `add_hard_constraints(model, variables, data, relaxed)`: llama `add_hc03`/`add_hc06` si `data.enabled(rule)` en algún departamento (si todos Apagado, no agrega nada); `add_hc01`/`add_hc02` solo si `data.active(rule)`.
- Consumes: 6b (estado por cohorte), 6c (`WarnLedger`), 6d (`_WindowCheck.warn_cost`).

- [ ] **Paso 1: pruebas que fallan** (`test_model_constraint_warns.py`):
  - `test_hc03_en_avisa_permite_el_empalme_de_la_cohorte_con_costo`: dos grupos de la misma cohorte `plan:p001:1:C1`, un solo bloque posible → con `blocks`, solo uno se programa (`lns`); con `warns`, los dos con `warns.by_rule == {"HC-03": 1}`.
  - `test_hc03_el_departamento_mas_estricto_gana_en_la_cohorte`: un grupo de `d1` (`warns`) y otro de `d2` (`blocks`) en la misma cohorte → nunca se empalman.
  - `test_hc03_en_avisa_el_hueco_de_sc01_deja_de_ser_exclusivo`: cohorte con HC-03 `warns` → `Objective._gap` se arma con `exclusive=False` (no revienta ni da puntajes distintos al de `score.py`; compara `by_rule` del objetivo contra `SoftScorer`).
  - `test_hc06_en_avisa_acepta_la_practica_en_un_aula_con_costo`: único salón aula, grupo `needs_lab` con 2 h de práctica → con `blocks` sin opciones; con `warns` se programa con `by_rule == {"HC-06": 1}`.
  - `test_hc08_bloquea_reporta_dura_y_avisa_reporta_aviso`: docente con `remaining_hours=1` y un grupo de 2 h → `input_problems(...).hard` con `HC-08` si Bloquea; `warnings` si Avisa; vacío si Apagado (valor `message` de hoy: «El docente suma 2 h y su límite es 1 h: se pasa por 1 h.»).
  - `test_hc08_cada_grupo_usa_su_departamento`: dos grupos del docente, `d1` Bloquea y `d2` Avisa → una violación dura y un aviso.
  - `test_hc07_y_hc13_solo_viajan_en_el_contrato`: `input_problems` no produce nada con ellas en `blocks`.
- [ ] **Paso 2: FAIL**.
- [ ] **Paso 3: implementar**.
- [ ] **Paso 4: PASS** (`pytest -q tests/test_model_constraint_warns.py tests/test_model_constraints.py tests/test_model_objective.py tests/test_model_search.py`).
- [ ] **Paso 5: ruff y commit**: `feat(solver): HC-03 and HC-06 as violation variables; HC-08 as warning`.

Tamaño estimado: **~300 líneas netas** (≈150 código, ≈150 pruebas).

---

## Task 6f: Verificador, puntaje y salida reportan los avisos cometidos

**Fila del plan:** 1.182 · **Rama:** `feature/<issue>-solver-report-warnings`

**Files:**
- Modify: `services/solver/app/model/verify.py:25,41-110,115-185` (estados por regla, `RuleViolations`)
- Modify: `services/solver/app/model/score.py` (solo documentación: el puntaje SC no cambia; `Score` no incluye los avisos)
- Modify: `services/solver/app/model/solve.py:448-495` (`_output`: `warnings` y línea de log), `services/solver/app/engine/trivial.py` (sin cambios de lógica)
- Modify: `services/solver/scripts/objective.py:` (imprime los avisos si los hay) y `scripts/benchmark.py` (columna «Avisos»)
- Test: `services/solver/tests/test_model_verify.py`, nuevo `services/solver/tests/test_model_report_warnings.py`, `tests/test_model_fixtures.py` (el `SolverOutput` de la línea 41 no cambia)
- Modify: `docs/arquitectura/solver.md` («Entrada», «Salida», «Modelo CP-SAT»), `docs/dominio/reglas-de-negocio.md` (PS-10 ampliado, nueva PS-12 si la tabla lo requiere) — documentación de la fase

**Interfaces:**
- Produces en `verify.py`: `@dataclass(frozen=True) RuleViolations(hard: list[HardViolation], warnings: list[RuleWarning])`; `rule_violations(data, sessions) -> RuleViolations`; `hard_violations(data, sessions)` queda como `rule_violations(...).hard` (compatibilidad con `solve.py:451` y las pruebas).
  - Cada regla usa `data.state_of(rule, instancia)` en lugar de `rules = set(data.hard_rules)` (`verify.py:44`): HC-01/02 solo `BLOCKS`; HC-03 con el estado más estricto entre los departamentos de los grupos del cruce (los dos grupos del par; **por par**, a diferencia del modelo, que resuelve por cohorte: el verificador es la autoridad y es el más fiel a PHP); HC-04, 05, 06, 09, 12 con el departamento del grupo; HC-10, 11 con el grupo y el dueño del salón.
  - HC-04: dentro de la ventana del campus, nada; entre la ventana del campus y `outer_window` (unión con el campus): `warns` → aviso, `blocks` → dura, `off` → nada; **fuera de la ventana exterior, siempre dura** (C13), también con `off`. Solo si el contrato trae `outer_window`; si no, como hoy.
  - HC-05 usa `rule_params.capacity_overage_percent`; HC-06 usa `rule_params.practice_space_types` (reemplaza `_PRACTICE_SPACES`, `verify.py:25`).
  - `Apagado` no reporta nada; `Avisa` va a `warnings` con el mismo texto que la dura.
- `_output` (`solve.py:448`): `warnings=violations.warnings`; `status` se calcula con `bool(violations.hard)` (los avisos nunca vuelven parcial una corrida, C3); un renglón de log «N avisos cometidos: HC-09 ×2, HC-05 ×1…» si los hay.
- **No** cambia `SoftScore`/`RuleScores` (solo SC-01..09); el costo de aviso del objetivo no se reporta como puntaje.
- Consumes: 6a–6e.

- [ ] **Paso 1: pruebas que fallan**:
  - `test_verify_hc09_en_avisa_va_a_warnings_y_no_a_duras`: sesión en horario no disponible, `rule_states={"HC-09": "warns"}` → `rule_violations(...).hard == []` y un `RuleWarning(rule="HC-09")`; en `blocks` al revés; en `off` vacío.
  - `test_verify_hc01_y_hc02_siguen_duras` (candado físico).
  - `test_verify_c13_fuera_de_la_ventana_exterior_es_dura_aun_apagada`: HC-04 `off`, sesión a las 22:00–23:00 → una dura HC-04; a las 10:00–11:00 con campus a 10:00 y exterior a 22:00 → nada.
  - `test_verify_hc05_respeta_el_sobrecupo`: salón 30, grupo 33, 10 % → sin violación; 9 % → una.
  - `test_verify_hc03_resuelve_por_par_de_departamentos`: pares `d1`-`d1` (`warns`) y `d1`-`d2` (`blocks` en `d2`) → el primero aviso, el segundo duro.
  - `test_salida_con_avisos_es_feasible`: una corrida completa de `lns` con HC-09 en Avisa y un aviso inevitable → `status` `feasible`, `hard_violations == []`, `warnings` con 1 elemento, log con «1 avisos cometidos» (texto exacto fijado en la prueba).
  - `test_la_salida_v1_no_trae_warnings`: `to_dict(output)` de una corrida v1 no tiene la llave.
  - `test_fixtures_v1_cpsat_cero_duras_y_cero_avisos` sobre `tiny`, `small`, `medium` (extiende `test_fixtures_cpsat.py`).
- [ ] **Paso 2: FAIL**.
- [ ] **Paso 3: implementar**.
- [ ] **Paso 4: PASS** (`pytest -q` completo del servicio; solo aquí se corre todo, sin `realsize`: es el pytest del CI, unos 40–60 s). Medir además `pytest -m realsize` una vez a mano y anotar el tiempo/puntaje en el PR (la carga real no debe cambiar con v1).
- [ ] **Paso 5: ruff y commit**: `feat(solver): report committed warnings from the verifier and the run output`.

Tamaño estimado: **~260 líneas netas** (≈120 código, ≈100 pruebas, ≈40 docs).

---

## Task 7a: Contrato v2 en PHP (`SolverInput`, `SolverOutput`, DTOs)

**Fila del plan:** 1.183 · **Rama:** `feature/<issue>-solver-php-contract-v2` (**se mezcla solo cuando 6a–6f ya estén desplegadas**)

**Files:**
- Modify: `app/Modules/Solver/Contract/SolverInput.php:11,16-45,57-96,201-236` (versión, constructor, `fromArray`, `toArray`)
- Modify: `app/Modules/Solver/Contract/SolverOutput.php:12-82` (campo `warnings`, versión)
- Create: `app/Modules/Solver/Contract/RuleSettings.php` (estados, departamentos, pesos, parámetros, ventana exterior)
- Create: `app/Modules/Solver/Contract/OuterWindow.php`, `app/Modules/Solver/Contract/RuleWarning.php`
- Modify: los cuatro sitios que copian el `SolverInput` por posición y hoy **perderían** los campos nuevos: `app/Modules/Solver/Queries/NewGroupSlotQuery.php:251-255` y `:272-276`, `app/Modules/Solver/Engines/CpSat/CpSatEngine.php:204-207`, y `app/Modules/Solver/Actions/ProposePlacements.php:438-441` (construye un `SolverOutput`)
- Modify: `app/Modules/Solver/Engines/FixedEngine.php:43,98`, `app/Modules/Solver/Engines/PhpHeuristic/PhpHeuristicEngine.php:85,100,256`, `app/Modules/Solver/Engines/CpSat/CpSatEngine.php:91` (`supportedVersions`)
- Test: `tests/Unit/Solver/ContractValidationTest.php`, `tests/Unit/Solver/ContractRoundTripTest.php`, `tests/Unit/Solver/PhpHeuristicEngineTest.php:482` (hoy usa `new SolverInput(2, …)` como «versión que la heurística no entiende»: pasa a `3`), nuevo `tests/Unit/Solver/ContractV2Test.php`, `tests/Feature/Solver/SolverFixturesTest.php:22-30` (recorre también `Fixtures/solver/v2/*`)
- Create: `tests/Fixtures/solver/v2/tiny/{input,output}.json` (los mismos de la 6a: **se crean una sola vez**; si 6a ya los subió, solo se usan)
- Modify: `docs/arquitectura/solver.md` («Contrato JSON»)

**Interfaces:**
- Produces `SolverInput::VERSION = 2`, `SolverInput::SUPPORTED_VERSIONS = [1, 2]`; `fromArray` acepta ambas (para leer corridas guardadas, `input_json`) con el mensaje `versión no soportada: N (se soporta 1 o 2)`; `toArray()` escribe siempre `version = $this->version`. Los motores en PHP anuncian `supportedVersions() = [SolverInput::VERSION]` (v2), la heurística rechaza lo que no entiende (`PhpHeuristicEngine.php:99-100`).
- Produces `final readonly class RuleSettings`: `ruleStates: array<string, RuleState>` (base, `HC-nn` ⇒ `RuleState`), `departmentRuleStates: array<string, array<string, RuleState>>`, `warnWeights: array<string, int>` (0 a 100), `capacityOveragePercent: int`, `practiceSpaceTypes: list<string>`; `static fromArray(array $data, string $path): self`, `toArray(): array` (las llaves del contrato: `rule_states`, `department_rule_states`, `warn_weights`, `rule_params{capacity_overage_percent, practice_space_types}`); `stateOf(string $rule, array $departmentIds = []): RuleState` (mismo orden que `RuleConfig::stateFor`); `static derivedFromHardRules(list<string> $hardRules): self` (para v1); `toRuleConfig(): RuleConfig` (7d).
- `SolverInput` gana al final del constructor `public ?RuleSettings $ruleSettings = null` y `public ?OuterWindow $outerWindow = null` (después de `hintSessions`, así ninguna llamada posicional existente se rompe) y `public function rules(): RuleSettings` (devuelve `ruleSettings ?? RuleSettings::derivedFromHardRules($this->hardRules)`). `toArray()` escribe `rule_states`, `department_rule_states`, `warn_weights`, `rule_params` y `outer_window` solo si `version >= 2`.
- Produces `RuleWarning` con los mismos campos que `HardViolation` (`rule`, `groupIds`, `message`, `teacherId`, `roomId`); `SolverOutput` gana `public array $warnings = []` **al final** del constructor (los `new SolverOutput(1, …)` de `tests/Feature/Solver/ProposePlacementsTest.php:265` y `ChangeAlternativesTest.php:321` no se rompen) y `fromArray`/`toArray` lo leen y lo omiten si está vacío. La versión de la salida es la de la entrada (`SolverOutput::fromArray` acepta 1 y 2; los motores escriben `version: $input->version`, no la constante, en `FixedEngine.php:98`, `PhpHeuristicEngine.php:256`, `ProposePlacements.php:439`).
- Consumes: `App\Modules\Core\Enums\RuleState`, `App\Modules\Core\Support\RuleConfig` (contrato común). `RuleSettings::toRuleConfig()` se escribe en 7d.

- [ ] **Paso 1: pruebas que fallan** (Pest 5, `tests/Unit/Solver/ContractV2Test.php`):
  - `it('contrato v2: lee las versiones 1 y 2 y rechaza la 3')`: `SolverInput::fromArray(['version' => 3, …])` lanza `ContractException` con «se soporta 1 o 2».
  - `it('contrato v2: una entrada v1 deriva los estados de hard_rules')`: `->rules()->stateOf('HC-05')` es `RuleState::Blocks`; sin HC-05 en `hard_rules`, `Off`.
  - `it('RC-02: el departamento más estricto manda')`: igual que la 6a con `RuleSettings::stateOf('HC-09', ['d1','d2'])`.
  - `it('contrato v2: HC-01 y HC-02 no admiten avisa')` (lanza `ContractException` en `rule_states.HC-01`).
  - `it('contrato v2: el peso de aviso va de 0 a 100 y vale 50 de fábrica')`.
  - `it('contrato v2: viaja y vuelve igual (round trip)')` con el fixture `v2/tiny`.
  - `it('contrato v2: la salida acepta warnings y los omite vacíos')`.
  - `it('contrato v2: una copia del input no pierde los estados')`: para cada uno de los cuatro sitios de copia (`CpSatEngine::copy` por reflexión o vía `CpSatEngineTest`, `NewGroupSlotQuery` vía `NewGroupSlotQueryTest` si existe en `tests/Feature/Solver/ProposePlacementsTest.php`), la copia conserva `ruleSettings` y `outerWindow`.
- [ ] **Paso 2: correr** `docker compose exec -w /app/.worktrees/<rama> app php artisan test --compact --filter='ContractV2|ContractValidation|ContractRoundTrip|PhpHeuristicEngine'` → FAIL.
- [ ] **Paso 3: implementar** (los cuatro constructores posicionales pasan `$input->ruleSettings, null, $input->outerWindow`… cuidado con el parámetro `hintSessions` que va antes: pasar `[]`/`$hints` y luego los dos nuevos; `CpSatEngine::copy` ya pasa `$hints` como último).
- [ ] **Paso 4: correr los mismos filtros + `tests/Feature/Solver/SolverFixturesTest.php` + `--filter=Arch`** → PASS.
- [ ] **Paso 5: Pint** `docker compose exec -w /app/.worktrees/<rama> app ./vendor/bin/pint` y **commit**: `feat(solver): add contract v2 rule states, warn weights and outer window`.

Tamaño estimado: **~380 líneas netas** (≈210 código, ≈170 pruebas y fixtures).

---

## Task 7b: `BuildSolverInput` lee `RuleConfig`; huella SV-02

**Fila del plan:** 1.183 · **Rama:** `feature/<issue>-solver-build-rule-config`

**Files:**
- Modify: `app/Modules/Solver/Queries/BuildSolverInput.php:67-69` (`HARD_RULES` se elimina), `:60-70` (constructor), `:226-253` (`build`)
- Modify: `app/Modules/Solver/Rules/SolverSettings.php` (los pesos de aviso no viven aquí; ver Interfaces)
- Modify: `app/Modules/Solver/Rules/InputFingerprint.php:33-35` (`IGNORED`) y su docblock
- Modify: `app/Modules/Solver/Actions/ProposePlacements.php:119` (la guarda de HC-03)
- Test: `tests/Feature/Solver/BuildSolverInputTest.php`, `tests/Unit/Solver/InputFingerprintTest.php`, `tests/Feature/Solver/ProposePlacementsTest.php`

**Interfaces:**
- `BuildSolverInput::__construct(private readonly ScheduleStateQuery $states, private readonly RuleConfig $rules)`; el contenedor lo inyecta (`RuleConfig` es `scoped`, contrato común). Una corrida de departamento corre sobre cargas **no publicadas**, así que usa la configuración **viva** (C9); no se lee `ScheduleState::ruleConfigFor()`.
- En `build()` (`:226-253`): `hard_rules` = los ids del `ConflictRuleCatalog::all()` de familia dura (HC-xx) que el motor entiende (`appliesTo` contiene `motor`) y que o bien están en `RuleState::Blocks` en la base, o bien llevan candado (`lock !== null`), en orden. Lo segundo conserva HC-08 en `hard_rules` aunque de fábrica esté en Avisa: es aviso para las personas y `remaining_hours` sigue siendo el tope del motor (spec §5.4); el estado real viaja en `rule_states['HC-08']` y `ContractState` (7d) lo sube a Bloquea al leer `hard_rules` (supuesto por confirmar: qué hace Python con HC-08 en Avisa, ver 6e). No hay lista literal de ids; `RuleSettings` con:
  - `ruleStates` = `$this->rules->stateFor($rule)` para HC-01 a HC-13;
  - `departmentRuleStates` = para cada `department_id` de los grupos incluidos y de los `owner_department_id` de los salones incluidos, y cada regla de HC-01 a HC-13, `$this->rules->stateFor($rule, [$departmentId])` **solo si difiere de la base** (el estado efectivo del departamento);
  - `warnWeights` = `$this->rules->param('scheduling.warn_weights')` (propuesto: tabla de enteros 0–100 con llaves `hc_03`…, como `solver.soft_weights`; ver Discrepancias), `capacityOveragePercent` = `param('scheduling.room_capacity_overbooking_pct')`, `practiceSpaceTypes` = `param('scheduling.lab_space_types')`;
  - `outerWindow` = `OuterWindow` de fábrica (constantes de `Scheduling\Rules\OuterWindow`, 2c: 07:00, 22:00, lunes a viernes) solo si algún grupo o campus de la corrida tiene HC-04 distinto de Bloquea en su departamento; si no, `null`.
  - la constante pública `BuildSolverInput::HARD_RULES` **desaparece** (Anti-meta del spec: ninguna lista cableada). Sus usos: `grep -rn "HARD_RULES" app tests` (el único en `app/` es este; en pruebas, `tests/Feature/Solver/BuildSolverInputTest.php`, que pasa a comparar contra el catálogo).
- `InputFingerprint::IGNORED` (`InputFingerprint.php:33`) agrega `'warn_weights'` (es puntaje, como `soft_weights`); **no** ignora `rule_states`, `department_rule_states`, `rule_params`, `outer_window` ni `hard_rules`: un cambio de estado o de parámetro vence las corridas previas (SV-02, spec §5.5). Actualiza el docblock (lista de lo que entra y lo que no).
- `ProposePlacements::propose` (`:119`): la guarda «HC-03 tiene que estar activa» pasa a `$base->rules()->stateOf('HC-03', $departmentIdsOfTheRun) === RuleState::Blocks` (con Avisa las horas ya propuestas no se apartan; el mensaje dice «Para pedir varias alternativas, HC-03 tiene que estar en Bloquea»).
- Consumes: 7a, Core (`RuleConfig`, `ConflictRuleCatalog`).

- [ ] **Paso 1: pruebas que fallan**:
  - En `BuildSolverInputTest.php`: `it('RC-01: hard_rules sale de lo que Bloquea en la base más las reglas con candado')` (fábrica: HC-03 y HC-12 en Avisa por C7 → `hard_rules` no los trae y `rule_states['HC-03'] === 'warns'`; HC-08, en Avisa de fábrica pero con candado, sí está en `hard_rules`); `it('RC-02: manda al motor la excepción de cada departamento de la corrida')` (excepción `HC-09 off` para `d1`: `department_rule_states['d1']['HC-09'] === 'off'`; un departamento sin excepción no aparece); `it('S8: incluye al dueño de cada salón de la corrida')`; `it('C13: manda la ventana exterior solo si HC-04 deja de bloquear')`; `it('manda los parámetros nuevos ya resueltos')`.
  - En `InputFingerprintTest.php` (la tabla `->with([...])` de `:68`): casos «cambiar el estado de HC-09 en la base», «cambiar la excepción de un departamento», «cambiar `capacity_overage_percent`»; y en el `it('SV-02: no cambia con…')` de `:35`, «cambiar `warn_weights`».
  - En `ProposePlacementsTest.php`: `it('HC-03 en Avisa rechaza pedir varias alternativas')` (`InvalidArgumentException` con «Bloquea»).
  - `it('Arch: BuildSolverInput ya no tiene una lista literal de reglas')` en `tests/Arch` si la prueba de arquitectura de la tarea de catálogo ya existe; si no, la cubre esa tarea y aquí solo se borra la constante.
- [ ] **Paso 2: FAIL**: `docker compose exec -w /app/.worktrees/<rama> app php artisan test --compact --filter='BuildSolverInput|InputFingerprint|ProposePlacements'`.
- [ ] **Paso 3: implementar**.
- [ ] **Paso 4: PASS**, más `--filter=Arch`.
- [ ] **Paso 5: Pint y commit**: `feat(solver): build the contract from RuleConfig and fingerprint the rule states (SV-02)`.

Tamaño estimado: **~250 líneas netas** (≈110 código, ≈140 pruebas).

---

## Task 7c: `ApplyPlan` y la corrida respetan Avisa (los avisos no retienen)

**Fila del plan:** 1.183 · **Rama:** `feature/<issue>-solver-apply-warns`

**Files:**
- Modify: `app/Modules/Solver/Rules/ApplyPlan.php:58-95` (`of`), `:130-280` (`withoutClashes`)
- Modify: `app/Modules/Solver/Actions/ProposePlacements.php:184` (`tolerated`) 
- Modify: `app/Modules/Solver/Support/RunPayloads.php`, `app/Modules/Solver/Jobs/RunSolver.php`, `app/Modules/Solver/Queries/RunComparison.php` (solo si leen `hard_violations` y deben ver también `warnings`; verificar con `grep -rn "hardViolations" app/Modules/Solver`)
- Test: `tests/Unit/Solver/ApplyPlanTest.php`, `tests/Feature/Solver/ApplySolverRunTest.php`

**Interfaces:**
- `ApplyPlan::INPUT_RULES` ya lo migró la Task 3d (parte 02): `ApplyPlan::inputRules()` delega en `ScheduleValidator::inputRules()` (interfaz marcadora `IndependentOfPlacement`). **Esta tarea no toca `INPUT_RULES` ni agrega `dependsOnPlacement` al catálogo** (revisión de coherencia). Va después de 3d y de 7b.
- `ApplyPlan::of` no cambia de forma: solo mira `hard_violations`, que con v2 son solo las que Bloquean. Los `warnings` **no** retienen al grupo ni van a `inputProblems`; se exponen en `ApplyPlan::$warnings` (nuevo, `list<array{rule, group_ids, message}>`) para el resumen de «Aceptar».
- `withoutClashes` (`:130-280`) compara sesiones nuevas contra lo que se queda para **HC-01, HC-02 y HC-03**: HC-01/02 siguen siempre; HC-03 solo retiene si el estado de la cohorte del par es Bloquea (`$input->rules()->stateOf('HC-03', [depA, depB]) === Blocks`); con Avisa, el empalme se escribe y se reporta como aviso del plan.
- Consumes: 7a, 7b.

- [ ] **Paso 1: pruebas que fallan** (`ApplyPlanTest.php`):
  - `it('RC-01: un aviso del motor no retiene al grupo al aceptar')`: salida con un `warnings` de HC-09 sobre `g1` → `status('g1') === ApplyPlan::WRITE`, `warnings` contiene la regla.
  - `it('HC-03 en Avisa: el empalme con una cohorte que se queda se escribe')` y `it('HC-03 en Bloquea: el empalme sigue reteniendo al grupo (18 de noviembre)')`.
  - `ApplySolverRunTest`: `it('aceptar una corrida con avisos escribe los horarios y guarda los avisos en la bitácora')` (usa `FixedEngine` con una salida v2 con `warnings`).
- [ ] **Paso 2: FAIL**: `--filter='ApplyPlan|ApplySolverRun'`.
- [ ] **Paso 3: implementar**.
- [ ] **Paso 4: PASS** (más `RunPayloads|RunComparison|SolverRunsPage`, las pruebas que leen la salida).
- [ ] **Paso 5: Pint y commit**: `feat(solver): keep warned groups when applying a run (RC-01)`.

Tamaño estimado: **~200 líneas netas**.

---

## Task 7d: `ContractState` y `ContractEvaluator` con estados (Bloquea/Avisa/Apagado)

**Fila del plan:** 1.183 · **Rama:** `feature/<issue>-solver-evaluator-states`

**Dueña de `ContractState` y `ContractEvaluator`** (la Task 3f de la parte 02 ya no los toca). **Depende de la parte de Scheduling del plan** (2b: `ScheduleStateBuilder::ruleConfig()` alias de `liveConfig()`; 2c: `RuleGate`; 3f: `HardRuleEvaluator::warnings()`): las clases `Constraint` y `HardRuleEvaluator` (`app/Modules/Scheduling/Rules/Evaluator/HardRuleEvaluator.php:47-62`) deben consultar `RuleConfig` y emitir `Violation::soft` con Avisa y nada con Apagado, y `ScheduleStateBuilder` debe dejar fijar la configuración (nombre usado aquí: `ScheduleStateBuilder::ruleConfig(RuleConfig $config): self`, que `ScheduleState::ruleConfigFor(?string $loadId)` devuelve para toda carga). Si el nombre real difiere, solo cambia la línea del paso 3.

**Files:**
- Modify: `app/Modules/Solver/Evaluation/ContractState.php:70-90` (constructor), `:101-110` (`from`), `:119-142` (`withState`)
- Modify: `app/Modules/Solver/Evaluation/ContractEvaluator.php:50-100` (`hardViolations`, `toContract`, nuevo `warnings`)
- Modify: `app/Modules/Solver/Evaluation/ContractEvaluation.php:14-45`
- Modify: `app/Modules/Solver/Contract/RuleSettings.php` (`toRuleConfig`)
- Test: `tests/Unit/Solver/ContractEvaluatorTest.php`, `tests/Feature/Solver/ContractEvaluatorEquivalenceTest.php`, `tests/Unit/Solver/ContractEvaluatorPerformanceTest.php`

**Interfaces:**
- `ContractState::$hardRules` (`list<string>`) se reemplaza por `public RuleConfig $config`; `from(SolverInput $input, array $sessions)` arma `$input->rules()->toRuleConfig()` y lo entrega al `ScheduleStateBuilder` (`->ruleConfig($config)`) antes de `build()`. `withState` conserva `$config`.
- `RuleSettings::toRuleConfig(): RuleConfig` construye el `RuleConfig` desde `ruleStates`, `departmentRuleStates` y los parámetros (`RuleConfig::fromSnapshot(['version'=>1,'base'=>…,'departments'=>…,'params'=>…,'soft_weights'=>[]])`, formato definido en la Task 1d; lo que el contrato no trae va de fábrica). Además sube a al menos `Blocks` todo id presente en `hard_rules` (HC-08 sigue siendo tope del motor, spec §5.4) y, en v1 (sin `rule_states`), deja `Off` los HC que no están en `hard_rules`.
- `ContractEvaluator::hardViolations(ContractState $state, ?ValidationScope $scope = null): list<HardViolation>` ya no pasa `$state->hardRules` a `HardRuleEvaluator::evaluate`; pasa `null` y el evaluador consulta `$state->state->ruleConfigFor(...)`. Solo evalúa HC-01 a HC-13 (el contrato no trae lo que necesitan HC-22/23/24; se filtra con `array_filter` por el rango del contrato: `ContractEvaluator::RULES_OF_THE_CONTRACT` **sale del catálogo** filtrando `ConflictRuleDefinition` con `appliesTo` que contenga `motor`).
- Nuevo `ContractEvaluator::warnings(ContractState $state, ?ValidationScope $scope = null): list<RuleWarning>`: los `Violation` con `severity === ConflictSeverity::Soft` de las reglas HC- del contrato, con la misma deduplicación de `toContract` (`:67-100`) y la misma forma. `ContractEvaluation` gana `public array $warnings = []` (al final del constructor) y `evaluateState` lo llena.
- Consumes: 7a, 7b; Scheduling (estados).

- [ ] **Paso 1: pruebas que fallan** (`ContractEvaluatorTest.php`; reutiliza el helper de armado de entradas que ya trae):
  - `it('RC-01: una regla en Avisa sale en warnings y no en hardViolations')`: grupo con docente en dos lugares no, sino HC-09 (docente no disponible) con `rule_states HC-09 warns` → `hardViolations === []`, `warnings` con `HC-09`.
  - `it('RC-01: una regla Apagada no se evalúa')`.
  - `it('HC-01 y HC-02 siguen duras aunque el contrato diga otra cosa')` (candado: si el input trae `off`, `ContractState` lo ignora y evalúa como Bloquea — o lanza; fijar el comportamiento que decida Core para el candado y citarlo).
  - `it('RC-02: el departamento más estricto manda en HC-10')` con dueño de salón de otro departamento (S8).
  - En `ContractEvaluatorEquivalenceTest.php`: el escenario de cada regla corre también con la regla en Avisa y en Apagado y el veredicto de `ContractEvaluator` coincide con el del validador de la base (mismo `rulesByGroup`), y `it('C7: con la fábrica, HC-03 y HC-12 salen como avisos')`.
  - `ContractEvaluatorPerformanceTest`: el tiempo no sube más de un 10 % con la config de fábrica (aserción existente; solo se confirma que sigue verde).
- [ ] **Paso 2: FAIL**: `--filter='ContractEvaluator'`.
- [ ] **Paso 3: implementar**.
- [ ] **Paso 4: PASS** (más `--filter='FinalValidation|PhpHeuristicEngine|LocalSearch'`, que usan el evaluador).
- [ ] **Paso 5: Pint y commit**: `feat(solver): evaluate contract states with rule states and report warnings`.

Tamaño estimado: **~280 líneas netas**.

---

## Task 7e: Heurística PHP: `Builder` con estado por instancia y costo de aviso

**Fila del plan:** 1.183 · **Rama:** `feature/<issue>-solver-heuristic-states`

**Files:**
- Modify: `app/Modules/Solver/Engines/PhpHeuristic/Builder.php:62,135-139` (`$checks`), `:510-535` (`blockers`), `:678-776` (`prepareMovable`), `:926-1000` (`teacherClash`, `rank`), `:1060-1180` (`candidate`, `cell`), `:1259-1330` (`chooseRooms`), `:1480-1500` (`roomFree`), `:1703-1730` (`reasons`)
- Create: `app/Modules/Solver/Engines/PhpHeuristic/InstanceRules.php`
- Modify: `app/Modules/Solver/Engines/PhpHeuristic/PhpHeuristicEngine.php:90-260` (reporta `warnings`)
- Test: `tests/Unit/Solver/PhpHeuristicEngineTest.php`, `tests/Unit/Solver/LocalSearchTest.php`

**Interfaces:**
- Produces `final class InstanceRules`: `__construct(RuleSettings $settings)`; `state(string $rule, array $departmentIds = []): RuleState`; `blocks(rule, deps)`; `warns(rule, deps)`; `weight(rule): int`; `forGroup(GroupInput $group): array<string, RuleState>` (HC-04/05/06/09/12 por el departamento del grupo); `forRoom(GroupInput $group, ?string $ownerDepartmentId): array<string, RuleState>` (HC-10/11 con el dueño, S8); `forCohort(string $key): RuleState` (HC-03, el más estricto de los grupos de la clave). Es la contraparte de `ModelData` de la 6b y **debe dar los mismos estados**: la prueba `it('Builder y ModelData resuelven igual')` compara contra una tabla de casos fija que se copia, tal cual, en `services/solver/tests/test_model_states.py` de la 6b.
- En `Builder`: `$this->checks` (`array_fill_keys($input->hardRules, true)`) se reemplaza por `$this->rules = new InstanceRules($input->rules())`. Cada `isset($this->checks['HC-xx'])` pasa a la consulta por instancia:
  - `blockers` (`:517,521`), `teacherClash` (`:933-934`, HC-09/HC-01), `cell` (`:1120`, HC-03 por clave de cohorte), `roomFree` (`:1482-1485`, HC-02/HC-11/HC-10 con grupo y dueño), `rank` (`:976,980`, HC-05/HC-10), `prepareMovable` (`:693` HC-08, `:711` HC-06), `chooseRooms` (`:1300`).
  - **Bloquea**: como hoy (`fail`).
  - **Avisa**: el candidato sigue y suma `warn` al arreglo del candidato (`cell` devuelve `['soft' => …, 'warn' => int, 'warns' => list<string>]`; `candidate` suma `warn`; `placement()` lo guarda).
  - **Apagado**: no se consulta.
- Ordenamiento: en `search()` (`:1036`) el mejor candidato se compara con `[$candidate['warn'], $candidate['score'], -$candidate['match']]` (primero los avisos; es el orden lexicográfico de la 6c: avisos antes que SC; el nivel del patrón ya es el bucle externo `foreach ($group['tiers'] …)`, **por lo tanto aquí el nivel va antes que el aviso**, a diferencia de CP-SAT: ver Discrepancias). `alternatives()` (`:410-420`) y `placementAt()` devuelven el `warn` para que `LocalSearch` lo use.
- `rank()` (salones): con Avisa un salón que no cumple HC-05 o HC-10 entra al orden después de los que sí cumplen (clave de orden con `warn` = 1 antes de la capacidad ajustada) y suma `warn` al elegirlo.
- `prepareMovable()` `staticFailure` (`:780-806`): un grupo sin salón/laboratorio/ventana por una regla en Avisa ya no es una falla estática.
- `HC-04`: la ventana del grupo se amplía a la exterior (`outerWindow`, solo con HC-04 distinto de Bloquea); fuera de la ventana de la modalidad suma `warn`; fuera de la exterior, nunca. `Grid::of` (`Grid.php`) acepta una ventana exterior opcional como en 6d.
- `PhpHeuristicEngine::output` (`:255-275`): llena `warnings:` con `ContractEvaluator::warnings` de la evaluación final (el evaluador es la autoridad, FinalValidation).
- Consumes: 7a–7d.

- [ ] **Paso 1: pruebas que fallan** (`PhpHeuristicEngineTest.php`, mismas instancias mínimas que ya usa):
  - `it('RC-01: con HC-09 en Avisa la heurística coloca al grupo con aviso en vez de dejarlo sin horario')`.
  - `it('RC-01: la heurística evita el aviso si hay otra hora')`.
  - `it('RC-02: dos departamentos, el más estricto manda en HC-03')`.
  - `it('S8: HC-10 con dueño estricto no usa su salón sin préstamo')`.
  - `it('HC-05 en Avisa: elige el salón que cabe antes que el chico')`.
  - `it('C13: nunca fuera del límite exterior aunque HC-04 esté apagada')`.
  - `it('sin avisos el resultado es idéntico al de v1')`: `tiny` y `small` dan las mismas sesiones (comparación de `toArray()`).
  - `it('Builder y ModelData resuelven igual')` (tabla compartida).
  - En `LocalSearchTest.php`: `it('un movimiento no acepta crear un aviso nuevo')`.
- [ ] **Paso 2: FAIL**: `--filter='PhpHeuristicEngine|LocalSearch'`.
- [ ] **Paso 3: implementar**.
- [ ] **Paso 4: PASS** (más `SolverFixturesTest`, `HeuristicRunApplyDemoTest`).
- [ ] **Paso 5: Pint y commit**: `feat(solver): per-instance rule states and warn cost in the PHP heuristic`.

Tamaño estimado: **~390 líneas netas** (≈230 código, ≈160 pruebas). Si pasa de 400, partir en 7e (Builder y estados) y 7e2 (ordenamiento, `rank`, HC-04 y la ventana exterior).

---

## Task 7f: `LocalScore` con costo de aviso y búsqueda local

**Fila del plan:** 1.183 · **Rama:** `feature/<issue>-solver-localscore-warns`

**Files:**
- Modify: `app/Modules/Solver/Engines/PhpHeuristic/LocalScore.php:42,94-190` (constructor), `:191-270` (`total`, `delta`, `apply`), `:410-445` (`group`)
- Modify: `app/Modules/Solver/Engines/PhpHeuristic/LocalSearch.php:137-215` (`improve`)
- Test: `tests/Unit/Solver/LocalSearchTest.php`, `tests/Unit/Solver/CpSatScoreTest.php`

**Interfaces:**
- `LocalScore` agrega, al término por grupo (`group()`, `:410`), el **costo de aviso** del grupo: la suma de `weight(rule)` por cada violación que el grupo comete con su estado en Avisa (las que el `Builder` ya sabe calcular: HC-04, 05, 06, 09, 10, 11, 12 por sesión/grupo; HC-03 por par con su cohorte). El costo va en un contador aparte `warnCost`; `LocalScore::total()` y `delta()` siguen devolviendo el puntaje **blando** (SC) para que coincida con el evaluador (`CpSatScoreTest`); se agregan `LocalScore::warnTotal(): int` y `LocalScore::warnDelta(array $changes): int`.
- `LocalSearch::improve` (`:145-180`): un movimiento se acepta si baja `[warnDelta, delta]` en orden lexicográfico (primero menos avisos, luego menos puntaje), nunca si sube `warnDelta`. Con v1 `warnDelta` es siempre 0 y la búsqueda es idéntica a la de hoy.
- Consumes: 7e (`candidate['warn']`).

- [ ] **Paso 1: pruebas que fallan** (`LocalSearchTest.php`):
  - `it('RC-01: la búsqueda local no acepta un movimiento que sube los avisos aunque baje SC')`.
  - `it('RC-01: la búsqueda local acepta quitar un aviso aunque suba SC-05 un poco')`.
  - `it('LocalScore::total() sigue igual al puntaje blando del evaluador')` (con una entrada con avisos: `LocalScore::total() === ContractEvaluator::softScore()->total`).
  - `it('sin avisos la búsqueda local es idéntica a la de v1')` (misma salida con `tiny`/`small`).
- [ ] **Paso 2: FAIL**.
- [ ] **Paso 3: implementar**.
- [ ] **Paso 4: PASS**: `--filter='LocalSearch|CpSatScore|PhpHeuristicEngine'`.
- [ ] **Paso 5: Pint y commit**: `feat(solver): count warn cost in the local search`.

Tamaño estimado: **~190 líneas netas**.

---

## Task 7g: Prueba de extremo a extremo del contrato y de la compatibilidad de despliegue

**Fila del plan:** 1.183 · **Rama:** `feature/<issue>-solver-v2-e2e`

**Files:**
- Test: `tests/Feature/Solver/CpSatEngineTest.php` (ya usa `Http::fake`), nuevo `tests/Feature/Solver/ContractV2CompatibilityTest.php`, `tests/Feature/Solver/SolverFixturesTest.php`
- Modify: `docs/operacion/motor.md` (orden de despliegue: Python primero)
- Modify: `app/Modules/Solver/Engines/CpSat/CpSatClient.php:148` (mensaje claro si el servicio no anuncia v2)

**Interfaces:** sin código nuevo salvo el mensaje: si `contract_versions` no contiene `SolverInput::VERSION`, `CpSatClient::available()` es falso y la corrida falla con «El servicio del motor no entiende la versión 2 del contrato: despliega primero el servicio» (clave nueva en el catálogo de mensajes de `SolverServiceUnavailable`, `CpSatEngine`/`CpSatClient.php:148` y `SolverServiceUnavailable.php`).

- [ ] **Paso 1: pruebas que fallan**:
  - `it('SV-08: si el servicio no anuncia la versión 2, la corrida falla avisando que se despliegue primero')` (`Http::fake(['*/health' => ['contract_versions' => [1]]])`).
  - `it('contrato v2: lo que PHP manda lo acepta el modelo de pydantic')` — **prueba cruzada**: un test de PHP exporta `tests/Fixtures/solver/v2/small/input.json` con `ExportSolverFixture` (`app/Modules/Solver/Console/ExportSolverFixture.php`), y el pytest de la 6a (`test_contract_fixtures.py`) ya lo lee; aquí solo se verifica que el comando incluye los campos v2 (`rule_states`, `department_rule_states`, `warn_weights`, `rule_params`, `outer_window`) y que `ExportSolverFixtureTest` los espera.
  - `SolverFixturesTest`: todo motor corre cada instancia de `v1/*` **y** de `v2/*` (sin avisos y con `v2/warns` en Avisa: dos grupos, un docente no disponible, esperado `feasible` con `warnings` no vacío, mismas aserciones de `expected.json`).
- [ ] **Paso 2: FAIL**; **Paso 3: implementar**; **Paso 4: PASS** (`--filter='CpSatEngine|ExportSolverFixture|SolverFixtures|ContractV2Compat'`, `--exclude-group=solver-slow`).
- [ ] **Paso 5: Pint y commit**: `test(solver): cover contract v2 end to end and the deploy order`.

Tamaño estimado: **~170 líneas netas**.

---

## Resumen de tareas y tamaños

| Tarea | Qué | Líneas netas | Depende de |
|---|---|---|---|
| 6a | Contrato v1/v2 en Python | ~260 | — |
| 6b | Estados por instancia en `ModelData` | ~300 | 6a |
| 6c | Nivel de avisos en el objetivo (PS-10 ampliado) | ~280 | 6b |
| 6d | Dominios HC-04/05/09/10/11/12 y límite exterior | ~380 (partible en 6d/6d2) | 6c |
| 6e | HC-03/HC-06 con variable de violación; HC-07/08/13 | ~300 | 6c, 6d |
| 6f | Verificador, salida y docs | ~260 | 6a–6e |
| 7a | Contrato v2 en PHP | ~380 | **6a–6f desplegadas** |
| 7b | `BuildSolverInput` + huella SV-02 | ~250 | 7a, Core |
| 7c | `ApplyPlan` y aceptar con avisos | ~200 | 7a, 7b |
| 7d | `ContractState`/`ContractEvaluator` con estados | ~280 | 7a, 7b, Scheduling |
| 7e | `Builder` con estado por instancia | ~390 (partible) | 7a–7d |
| 7f | `LocalScore` con costo de aviso | ~190 | 7e |
| 7g | Extremo a extremo y orden de despliegue | ~170 | 7a–7f |

---

## Discrepancias

1. **Semántica de `RuleConfig::stateFor` (resuelta en la revisión de coherencia).** La Task 1d y el contrato ya dicen lo mismo que este plan: la excepción de un departamento reemplaza a la base para sus grupos y lo estricto se toma entre los departamentos involucrados.
2. **Formato de `RuleConfig::snapshot()/fromSnapshot()` y llaves de parámetros (alineado).** El formato lo fija la Task 1d (`version`, `base`, `departments`, `params`, `soft_weights`). 7b usa las llaves de parámetro `scheduling.warn_weights` (S3: peso por regla, 0 a 100, 50 de fábrica), `scheduling.room_capacity_overbooking_pct` (HC-05) y `scheduling.lab_space_types` (HC-06), que el spec nombra solo en lenguaje («sobrecupo permitido (%)», «tipos de espacio que cuentan») y no como llaves. Alineadas con las llaves reservadas por el catálogo de la parte 01 (revisión de coherencia); `scheduling.warn_weights` la declara la parte 03 (Task 4).
3. **`ApplyPlan::INPUT_RULES` (resuelta en la revisión de coherencia).** Lo migra la Task 3d de la parte 02 con la interfaz marcadora `IndependentOfPlacement` (no hace falta `dependsOnPlacement` en el catálogo). Aquí solo cambia en `ApplyPlan` otra cosa: los avisos no retienen, y HC-03 solo retiene si bloquea.
4. **Orden lexicográfico distinto entre motores.** El spec dice «arriba de las SC y debajo de grupos programados» y deja el nivel exacto al constructor (§10). En CP-SAT este plan pone **programados > avisos > nivel del patrón > SC > hora actual**. La heurística en PHP busca por niveles en un bucle externo (`Builder::search`, `:1020-1050`): ahí el nivel va **antes** que el aviso (un nivel mejor con aviso gana a un nivel peor sin aviso). Para que los dos motores coincidan habría que reordenar la búsqueda de la heurística o poner el nivel antes que el aviso también en CP-SAT (cambiar `Scales` en 6c). Decisión pendiente del usuario/coordinador; no afecta al contrato.
5. **HC-03 se resuelve por cohorte en CP-SAT y por par en PHP.** El validador (y el verificador de 6f) toman el departamento de los dos grupos del par; el modelo toma el más estricto entre todos los grupos de la clave de cohorte, porque la exclusividad de SC-01 (`objective.py:208`) exige que el estado sea el mismo para toda la cohorte. El motor puede quedar más estricto que PHP, nunca más laxo. Se documenta en `docs/arquitectura/solver.md`.
6. **HC-04 en Avisa y las rejillas.** La rejilla del campus (`Grid`, `pattern.py:35`) es de la modalidad; con HC-04 en Avisa/Apagado hay que ensanchar la rejilla de todo el campus (cada grupo de ese campus usa la ancha, y los de Bloquea se filtran por la ventana estrecha) y esos grupos no usan el conjunto de salones. Cambia la cuenta de variables del campus solo cuando algún grupo lo necesita. El contrato lleva **una** `outer_window` para toda la corrida, no una por campus; los campus con sábado la amplían solos (unión con la propia).
7. **Huella SV-02 y `warn_weights`.** El spec dice que «un cambio de estado o de parámetro» cambia el `input_hash`. Este plan deja `warn_weights` fuera de la huella (puntaje, como `soft_weights`, `InputFingerprint.php:33`) y mete `rule_states`, `department_rule_states`, `rule_params`, `outer_window` y `hard_rules`. Si se quiere que también los pesos de aviso venzan las corridas, basta quitar `'warn_weights'` de `IGNORED` (7b).
8. **`SolverInput::VERSION` también se usa para la versión de la salida y de la salud del servicio** (`SolverOutput.php:36`, `CpSatClient.php:148`, `FixedEngine.php:98`, `PhpHeuristicEngine.php:256`, `ProposePlacements.php:439`). Con dos versiones vivas hay que distinguir «versión máxima que PHP escribe» de «versiones que acepta» y que la salida eco la de la entrada; está en 7a. Además `tests/Unit/Solver/PhpHeuristicEngineTest.php:482` usa la versión 2 como ejemplo de «versión que no se entiende» y debe pasar a 3.
9. **HC-22, HC-23 y HC-24 no entran al contrato del motor.** HC-22 y HC-24 dependen de plazas y de claves TecNM que el contrato no lleva, y HC-23 (salones distintos) no es una regla de acomodo del motor (PS-05 ya fija un salón por día). `ContractEvaluator` evalúa solo las reglas con `appliesTo` del motor (HC-01 a HC-13). El spec dice del motor que «HC-24 solo se reporta» (§5.4): aquí se reporta en el validador de PHP, no en la salida del motor.
10. **Contrato `rule_params` y HC-03.** Los parámetros de HC-03 («solo grupos únicos de su materia», «incluye paquetes de primer semestre») actúan al **armar las cohortes** en PHP (`Cohorts::of`, `BuildSolverInput.php:213-217`), no dentro del motor; por eso no viajan en `rule_params`. Se asume que la tarea de Scheduling los lee de `RuleConfig` en `Cohorts`.
11. **`ProposePlacements` con varias alternativas** (`:119`) exige HC-03 activa para apartar horas con cohortes; con HC-03 en Avisa esa guarda no se puede cumplir y la función lanza. Es una restricción nueva que el spec no menciona; la alternativa sería apartar las horas con HC-01 en lugar de HC-03.
12. **Prueba de no regresión del §10.** El plan la fija como «el modelo de v1 tiene el mismo número de variables y restricciones que hoy» (6b) y «sin avisos la heurística da las mismas sesiones» (7e/7f). No incluye un benchmark de la carga real con avisos (`pytest -m realsize`): se mide una vez a mano en 6f y se anota en el PR.

---


# Parte 05 — Pantalla «Reglas de la carga» (Tasks 8 y 9)

Dependencias que esta parte consume de otras partes (nombres del contrato): `ConflictRuleCatalog`, `ConflictRuleDefinition`, `ConflictRuleLock`, `RuleState`, `ConflictRuleFamily`, `ConflictRuleKind`, `RuleSetting`, `SetRuleState`, `ResetRuleState`, `RuleConfig`, `RuleConfigQuery`, `CorePermission::{RuleView,RuleUpdate,GuidelineView}`, `RuleSettingPolicy`, `GuidelineCatalog`, `GuidelineDocument`, `GuidelineArticle`, `GuidelineApplication`, `GuidelineValidity`, `GuidelineVerdict`. Ninguna de ellas existe todavía en el repo (verificado: no hay `app/Modules/Core/Guidelines`, ni `RuleSetting`, ni `Rules/Conflicts`), así que esta parte va **después** de las tareas de Core (catálogo, tabla, Actions, permisos) y de la 10 (GuidelineCatalog) para la pestaña Lineamientos. Orden: Task 8 (8a, 8b, 8c) y luego Task 9 (9a, 9b).

Hechos del código leídos para esta parte (archivo:línea):
- Rutas de Scheduling: `app/Modules/Scheduling/Routes/web.php:25-31` (grupo `auth` + `prefix('scheduling')->name('scheduling.')`, con `Route::livewire('/conflicts', 'scheduling::pages.conflicts')->name('conflicts')`). La ruta nueva va en ese grupo.
- Navegación: `SchedulingServiceProvider::navigation()` en `app/Modules/Scheduling/SchedulingServiceProvider.php:189-206`; las entradas del grupo Horarios usan `new NavigationItem(label, route, icon, NavigationArea::CargaAcademica, group: NavigationGroup::Horarios, whyUnavailable:, visible: static fn (Actor $context): bool => $context->allowsAny(...))`. Se acepta un solo permiso por `allowsAny(...)`; para «o» se encadena con `||` como en la línea 204.
- Página de referencia con pestañas y drawer: `app/Modules/Scheduling/Livewire/pages/conflicts/conflicts.php` (clase anónima `new #[Title(...)] class extends Component`, `#[Url(as: 'vista', except: ...)]`, `mount(Actor $context)` y `with(...)` que autorizan de nuevo, `x-drawer wire:model.live="showDrawer" right close-on-escape` en `conflicts.blade.php:253`). Pestañas: `role="tablist"` + `tabs tabs-border` + botones `tab` con `aria-selected` en `app/Modules/Core/Livewire/pages/mail-and-queues/mail-and-queues.blade.php:15-19`.
- Insignias: `<x-core::status-badge tone="…" label="…" />` (`app/Modules/Core/Views/components/status-badge.blade.php`; tonos en `app/Modules/Core/Enums/StatusTone.php`: Success, SuccessSolid, Neutral, Draft, Info, Warning, Error, Primary).
- Parámetros: `UpdateSettings::handle(list<SettingDefinition> $definitions, array $values): list<string>` (`app/Modules/Core/Actions/UpdateSettings.php:24`) valida todo y escribe con bitácora, pero **no recibe motivo**; ver Discrepancias 1.
- Pruebas de referencia: feature `tests/Feature/Scheduling/ConflictsPageTest.php` (`Livewire::withQueryParams(...)->actingAs($user)->test('scheduling::pages.conflicts')`, `User::factory()->admin()`, `User::factory()->withRole(Role::X, [...])`); browser `tests/Browser/Core/ConfigurationScreensTest.php:17-25` (`visit('/login')->fill('username','admin')->fill('password','password')->press('Entrar')->assertPathIs('/')`) y `tests/Browser/Scheduling/AgreementsTest.php`.
- Arch que tocan una página nueva: `tests/Arch/LivewireActionNamesTest.php` (ningún método ni propiedad pública con nombre de alias de `$wire`: evitar `upload`, `errors`, `state`, `set`, `get`, `call`, `refresh`, `toggle`, `watch`, `entangle`, `on`, `dispatch`, `intercept` y similares; por eso los métodos de esta página se llaman `pickRule`, `pickState`, `saveRuleChanges`, `discardRuleChanges`, etc.), `tests/Arch/NoBrowserDialogsTest.php`, `tests/Arch/NavigationTest.php`, `tests/Arch/BladeCommentsTest.php`, `tests/Arch/ModulesTest.php`.

Convención de la página (para las dos tareas): `app/Modules/Scheduling/Livewire/pages/rules/rules.php` + `rules.blade.php`. Las piezas de Blade que crezcan van en `app/Modules/Scheduling/Views/rules/` (namespace `scheduling::rules.*`, igual que `app/Modules/Scheduling/Views/conflicts`).

---

### Task 8a: `ConflictRulesQuery` (lista y detalle de los choques)
**Fila del plan:** 1.184 · **Rama:** `feature/<issue>-conflict-rules-query`
**Files:**
- Create: `app/Modules/Scheduling/Queries/ConflictRulesQuery.php`
- Create: `app/Modules/Scheduling/Queries/ConflictRuleRow.php` (readonly, fila de la lista)
- Create: `app/Modules/Scheduling/Queries/ConflictRuleDetail.php` (readonly, detalle)
- Test: `tests/Unit/Scheduling/ConflictRulesQueryTest.php` (Unit o Feature según use base de datos; usa BD, así que va en `tests/Feature/Scheduling/ConflictRulesQueryTest.php`)

**Interfaces:**
Consumes: `ConflictRuleCatalog::all(): array<string, ConflictRuleDefinition>`, `ConflictRuleCatalog::processRules()`, `RuleSetting` (filas `rule`, `department_id`, `state`, `reason`, `updated_by`, `updated_at`), `RuleConfig::stateFor($rule)` / `param($key)` (vía `RuleConfigQuery::current()`), `SettingRegistry`/`SettingDefinition` (para etiquetas, tipo, unidad y valor actual de los parámetros), `App\Modules\Academic\Models\Department` (nombre; no tiene scope `active`, filtrar con `is_active`), `Spatie\Activitylog\Models\Activity` (historial; ver Discrepancias 2).
Produces:
```php
final class ConflictRulesQuery
{
    /** @return array{groups: list<array{family: ConflictRuleFamily, rules: list<ConflictRuleRow>}>, counts: array{all:int, blocks:int, warns:int, off:int}, process: list<array{id:string,label:string,summary:string}>} */
    public function list(string $search = '', ?RuleState $state = null, bool $onlyWithExceptions = false): array;
    public function detail(string $ruleId): ?ConflictRuleDetail;          // null si el id no está en el catálogo
    /** @return list<array{id:string,name:string}> departamentos académicos activos sin excepción en la regla */
    public function departmentsFor(string $ruleId): array;
    /** @return list<array{when:CarbonImmutable,who:string,what:string,reason:?string}> más reciente primero, de esa regla (estado, excepciones y parámetros) */
    public function history(string $ruleId, int $limit = 20): array;
    /** @return list<array{rule:string,when:CarbonImmutable,who:string,what:string,reason:?string}> bitácora de todas las reglas (drawer «Historial de cambios») */
    public function historyAll(int $limit = 50): array;
}
final readonly class ConflictRuleRow { public function __construct(public string $id, public string $label, public ConflictRuleKind $kind, public ConflictRuleFamily $family, public RuleState $state, public ?ConflictRuleLock $lock, public int $exceptions, public string $parameterSummary, public bool $isNew) {} }
final readonly class ConflictRuleDetail { /* definición + estado global + efecto en una línea + parámetros editables {key,label,type,unit,value,default,help,readOnly} + excepciones list{departmentId,departmentName,state,reason,updatedAt,updatedBy} + origen + chips de artículo {articleId,label} + allowedStates */ }
```
Regla del conteo: `counts` se calcula sobre toda la lista **sin** el filtro de estado, pero con búsqueda y «solo con excepciones» (la maqueta, `page-b.js` `countByStatus`, cuenta sobre todas; se prefiere sobre todas, sin búsqueda, para que las cifras no bailen al teclear; decisión: sobre todas). `isNew` es verdadero para HC-24 (la insignia «Nuevo» de la maqueta). El agrupado sigue el orden de `ConflictRuleFamily` y, dentro, el orden del catálogo. La búsqueda ignora acentos y mayúsculas sobre `id`, `label` y `summary` (`Str::ascii` + `mb_strtolower`).
El «efecto en una línea» sale de un mapa fijo en la Query (Bloquea: «El motor nunca la comete y la carga no se puede cerrar con ella.»; Avisa: «Se muestra y el motor la evita como blanda, pero no impide cerrar.»; Apagado: «No se calcula ni se muestra.»; para SC en Avisa: «El motor la pesa al ordenar el horario.»), tomado de `ST_MOTOR` en la maqueta (`.impeccable/mocks/reglas/b/_src/core.js`/`data.js`).

- [ ] Paso 1: prueba que falla en `tests/Feature/Scheduling/ConflictRulesQueryTest.php`
  - `it('RC-01: lista los choques agrupados por familia con su estado de fábrica', …)`: `app(ConflictRulesQuery::class)->list()` devuelve cuatro grupos en el orden Docentes, Salones, Grupos y alumno tipo, Estructura de la carga; HC-03 y HC-12 con `RuleState::Warns`, HC-01 con `RuleState::Blocks` y `lock->kind === 'physical'`; HC-24 con `isNew === true` y `lock->guidelineArticle` no nulo.
  - `it('RC-01: las cifras del segmentado cuentan todas las reglas por estado', …)`: `counts['all'] === count(ConflictRuleCatalog::all())` y `blocks + warns + off === all`.
  - `it('filtra por búsqueda sin acentos ni mayúsculas, por estado y por solo con excepciones', …)`: `list('ventana')` incluye HC-04; `list('', RuleState::Warns)` solo reglas en Avisa; con una fila `RuleSetting` `['rule'=>'HC-03','department_id'=>departmentKey(10),'state'=>'blocks']`, `list('', null, true)` devuelve únicamente HC-03 con `exceptions === 1`.
  - `it('RC-02: el detalle trae las excepciones por departamento con su estado y motivo', …)` y `it('departmentsFor no ofrece los departamentos que ya tienen excepción ni los inactivos', …)`.
  - `it('RC-06: el historial trae motivo, quién y cuándo, más reciente primero', …)`: crea dos actividades con `activity()->performedOn(...)->withProperties(['rule'=>'HC-03','reason'=>'Cierra por semestre'])` (la forma exacta la define la Action de Core, ver Discrepancias 2) y espera orden descendente y `reason`.
  - `it('detail devuelve null para un id que no está en el catálogo', …)`.
- [ ] Paso 2: `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction tests/Feature/Scheduling/ConflictRulesQueryTest.php` → FAIL (clase inexistente).
- [ ] Paso 3: implementar `ConflictRulesQuery`, `ConflictRuleRow`, `ConflictRuleDetail` con las firmas de arriba. Nada de consultas en Blade (CLAUDE.md §4.4): todo lo que la vista pinta sale de aquí. Una sola consulta para todas las filas de `rule_settings` y una por lista de departamentos (sin N+1: probar con `DB::enableQueryLog()` y `expect(count)->toBeLessThan(8)` en la prueba de `list()`).
- [ ] Paso 4: correr la prueba → PASS. Pint: `docker compose exec -w /app/.worktrees/<rama> app ./vendor/bin/pint`. Correr también `tests/Arch`.
- [ ] Paso 5: commit `feat(scheduling): add ConflictRulesQuery for the load rules screen`.

---

### Task 8b: página `scheduling::pages.rules`, ruta, menú, permisos y pestaña Choques (lista + detalle de solo lectura)
**Fila del plan:** 1.184 · **Rama:** `feature/<issue>-load-rules-page`
**Files:**
- Create: `app/Modules/Scheduling/Livewire/pages/rules/rules.php`
- Create: `app/Modules/Scheduling/Livewire/pages/rules/rules.blade.php`
- Create: `app/Modules/Scheduling/Views/rules/choques-list.blade.php`, `choques-detail.blade.php`, `process-rules.blade.php` (parciales; el MFC los incluye con `@include('scheduling::rules.…')`)
- Modify: `app/Modules/Scheduling/Routes/web.php` (agregar `Route::livewire('/rules', 'scheduling::pages.rules')->name('rules');` dentro del grupo de `scheduling.`, después de `reanalysis`; actualizar el comentario de cabecera)
- Modify: `app/Modules/Scheduling/SchedulingServiceProvider.php` (`navigation()`, línea ~200, agregar la entrada; importar `CorePermission`)
- Test: `tests/Feature/Scheduling/LoadRulesPageTest.php`

**Interfaces:**
Consumes: `ConflictRulesQuery` (8a), `Actor`, `CorePermission::RuleView|GuidelineView|RuleUpdate`, `Gate`/Policy `RuleSettingPolicy` (`viewAny`, `update`; las preguntas se hacen con `$this->authorize('viewAny', RuleSetting::class)` y `$this->authorize('update', RuleSetting::class)` como `SettingPolicy` en `settings.php:49`).
Produces:
- Ruta `scheduling.rules` → `/reglas-de-la-carga`.
- `NavigationItem('Reglas de la carga', 'scheduling.rules', 'o-adjustments-horizontal', NavigationArea::CargaAcademica, group: NavigationGroup::Horarios, visible: static fn (Actor $context): bool => $context->allowsAny(CorePermission::RuleView) || $context->allowsAny(CorePermission::GuidelineView))`. Sin `whyUnavailable` (no depende de una etapa; es de configuración, como se pide). Confirmar que el icono `o-adjustments-horizontal` existe en Heroicons de MaryUI (sí: `heroicon-o-adjustments-horizontal`).
- Estado público del componente (todo bajo `#[Url]` salvo lo marcado): `#[Url(as: 'tab', except: 'choques')] public string $tab = 'choques';` `#[Url(as: 'regla', except: '')] public string $rule = '';` `#[Url(as: 'q', except: '')] public string $search = '';` `#[Url(as: 'estado', except: '')] public string $stateFilter = '';` (`blocks|warns|off|''`) `#[Url(as: 'excepciones', except: false)] public bool $onlyExceptions = false;` `public bool $showDrawer = false;`
- Métodos: `mount(Actor $context)` (autoriza: `abort_unless($context->allowsAny(CorePermission::RuleView) || $context->allowsAny(CorePermission::GuidelineView), 403)`; normaliza `tab` a `choques` o `lineamientos`; si `tab === 'choques'` sin `RuleView`, pasa a `lineamientos` si lo tiene y si no, 403; si `$rule` no existe en el catálogo la limpia), `with(ConflictRulesQuery $rules, Actor $context): array` (vuelve a autorizar), `showTab(string $tab)`, `pickRule(string $id)` (abre el drawer si `$showDrawer` aplica en <1024 px: el cliente manda `wire:click="pickRule('HC-03')"` y un `x-on:click` de Alpine pone `$wire.showDrawer = window.innerWidth < 1024`; no hay `if` de ancho en PHP), `clearFilters()`.
- Cada método público vuelve a autorizar (patrón de `conflicts.php`): `$this->authorize('viewAny', RuleSetting::class)`.
- Estructura Blade (DESIGN.md: tabs `tabs tabs-border` con `role="tablist"`, tipografía de tabla 14 px, etiquetas 11.5 px mayúsculas, claves en Mono, insignias con `x-core::status-badge`): encabezado `x-header title="Reglas de la carga"` con el subtítulo de la maqueta y, a la derecha, «Historial de cambios» (`btn-outline`, abre el drawer de 8c); pestañas «Choques N» y «Lineamientos N» (cifra en Mono); cada pestaña oculta si falta su permiso (si solo tiene uno, solo se ve ese y no se muestra la fila de pestañas). Rejilla `lg:grid lg:grid-cols-[minmax(320px,2fr)_3fr]`: lista (`<div class="mlist">`) y detalle (`<aside>` visible solo desde `lg`, `hidden lg:block`). Bajo 1024 px el detalle va en `x-drawer wire:model.live="showDrawer" right close-on-escape class="w-full max-w-xl p-0!" role="dialog" aria-modal="true" aria-labelledby="rule-drawer-title"` (mismo patrón que `conflicts.blade.php:253`; id único lo da `Core\View\Components\Drawer`, DESIGN.md «Velo de un drawer»). El mismo parcial `choques-detail` se usa en el aside y en el drawer, con `data-testid` distintos solo si se renderizan los dos; para no duplicar `data-testid` ni ids de campos, el drawer solo se renderiza (`@if ($showDrawer)`) y el aside lleva `hidden lg:block`; los campos usan el sufijo `-pane` y `-drawer` en su `id`.
- Lista (izquierda): `x-input wire:model.live.debounce.300ms="search" icon="o-magnifying-glass" clearable aria-label="Buscar una regla" placeholder="Clave o nombre de la regla"`; segmentado «Todas N · Bloquea N · Avisa N · Apagado N» (`role="group" aria-label="Estado"`, botones con `aria-pressed`, cifras en Mono, `wire:click="$set('stateFilter', 'blocks')"`); casilla `x-checkbox wire:model.live="onlyExceptions" label="Solo con excepciones"`; secciones por familia con `<h3>` etiqueta, icono de la familia y cuenta; cada renglón es un `<button type="button" data-testid="rule-row-HC-03" aria-current="true">` con clave Mono, nombre, meta (resumen de parámetros y «N excepciones»), insignia de estado y candado (`o-lock-closed`, con texto `sr-only` «Candado físico» o «Candado de lineamiento»). Sin coincidencias: bloque vacío «Ninguna regla coincide. Cambia la búsqueda o el estado.» (`data-testid="rules-empty"`).
- Al final de la lista, `<details data-testid="other-rules">` «Otras reglas (no configurables)» con la cuenta; dentro, `ConflictRuleCatalog::processRules()` (id, nombre, resumen) y los umbrales que viven en código con la insignia «En el código» (SEL-03 +10 lugares, SV-01 20 min, HC-21 con 3 caracteres y 10 resultados; estos tres salen de un arreglo fijo en `ConflictRulesQuery::list()['process']`, citando los ids, no en Blade).
- Detalle de solo lectura en esta tarea: encabezado (clave, insignia «Regla dura»/«Regla blanda», «Nuevo», candado), descripción (`summary`), «Estado global» como segmentado deshabilitado + efecto en una línea (`data-testid="rule-effect"`), parámetros en solo lectura, excepciones en tabla, origen, historial. La edición llega en 8c; aquí los controles de estado ya existen pero sin `wire:click`. (Para que el PR sea revisable; la tabla de excepciones y el historial sí se pintan completos.)

- [ ] Paso 1: pruebas que fallan en `tests/Feature/Scheduling/LoadRulesPageTest.php`
  - `it('RC-04: el admin abre /reglas-de-la-carga y ve las reglas agrupadas por familia', …)`: `$this->actingAs(User::factory()->admin()->create())->get(route('scheduling.rules'))->assertOk()->assertSee('Reglas de la carga')->assertSee('HC-01')->assertSee('Estructura de la carga')`.
  - `it('RC-04: sin core.rule.view ni core.guideline.view no ve la página ni el menú', …)` con `with([Role::JefeDepartamento, Role::Subdireccion, Role::CoordinadorCarrera, Role::Docente])` (los puestos de `Role`; cada uno con su `$scope` como en `ConflictsPageTest`): `->get(route('scheduling.rules'))->assertForbidden()` y `Livewire::actingAs($user)->test('scheduling::pages.rules')->assertForbidden()`; además el menú: `app(Navigation::class)->visibleTo(app(Actor::class))` no contiene la ruta `scheduling.rules` (ver `tests/Feature/Core/NavigationTest.php:64-119` para el helper de etiquetas por área).
  - `it('quien solo tiene core.guideline.view entra directo a Lineamientos', …)`: otorga el permiso con el helper de pruebas que ya existe para dar un permiso a un puesto (buscar en `tests/Pest.php` el helper que usan `DemandSettingsPermissionTest`/`PermissionLimitTest`) y espera que `tab` se normalice a `lineamientos` y que Choques no se vea.
  - `it('la entrada «Reglas de la carga» aparece en Carga académica › Horarios para el admin', …)`.
  - `it('filtra por estado y por búsqueda y conserva la regla elegida en la URL', …)`: `Livewire::withQueryParams(['regla'=>'HC-03'])->actingAs($admin)->test('scheduling::pages.rules')->assertSet('rule','HC-03')->set('search','salón')->assertSee('HC-02')->assertDontSee('HC-09')`; `set('stateFilter','warns')->assertSee('HC-03')->assertDontSee('HC-01')`; `set('onlyExceptions', true)` sin excepciones muestra `rules-empty`.
  - `it('una regla que no existe en el catálogo se limpia de la URL', …)`: `withQueryParams(['regla'=>'HC-99'])->…->assertSet('rule','')`.
  - `it('muestra «Otras reglas (no configurables)» plegada con HC-14 a HC-21', …)`: `assertSeeHtml('data-testid="other-rules"')`, `assertSee('HC-14')`, `assertSee('HC-21')`, `assertDontSeeHtml('<details data-testid="other-rules" open')`.
  - `it('el candado se ve en HC-01 y en HC-08 con su artículo', …)`: `assertSee('Candado físico')`, `assertSee('art. 147')`.
  - `it('Octane: la página no deja estado entre peticiones', …)` se omite (cubierto por RuleConfig scoped en su parte).
- [ ] Paso 2: `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction tests/Feature/Scheduling/LoadRulesPageTest.php` → FAIL (ruta inexistente).
- [ ] Paso 3: implementar ruta, `navigation()`, componente y Blade. Comentario de cabecera del MFC con RC-01..RC-04 citadas en el docblock (Pest nombra `RC-04` en las pruebas; el id de regla va en el docblock de la clase). Textos de la interfaz en español; nombres en inglés.
- [ ] Paso 4: correr la prueba → PASS; `tests/Arch` (en particular `LivewireActionNamesTest`, `NavigationTest`, `NoBrowserDialogsTest`, `BladeCommentsTest`); `tests/Feature/Core/NavigationTest.php`; Pint.
- [ ] Paso 5: commit `feat(scheduling): add the load rules page with the conflicts list`.

---

### Task 8c: edición de la regla (estado, parámetros, excepciones), pie con motivo, candados en `x-modal` e historial; prueba browser
**Fila del plan:** 1.184 · **Rama:** `feature/<issue>-load-rules-editing`
**Files:**
- Modify: `app/Modules/Scheduling/Livewire/pages/rules/rules.php`, `rules.blade.php`
- Modify: `app/Modules/Scheduling/Views/rules/choques-detail.blade.php`; Create: `choques-footer.blade.php`, `lock-modal.blade.php`, `history-drawer.blade.php`, `exception-form.blade.php`
- Test: `tests/Feature/Scheduling/LoadRulesEditingTest.php`, `tests/Browser/Scheduling/LoadRulesTest.php`

**Interfaces:**
Consumes: `SetRuleState::handle(User $actor, string $rule, ?string $departmentId, RuleState $state, string $reason): RuleSetting`, `ResetRuleState::handle(User $actor, string $rule, ?string $departmentId, string $reason): void`, `SetRuleParameters::handle(User $actor, string $rule, array $values, string $reason): list<string>` (la crea la Task 1c2 de la parte 01; envuelve `UpdateSettings::handle` y añade el motivo a la bitácora; ver Discrepancias 1), `ConflictRulesQuery::{detail,departmentsFor,history,historyAll}`.
Produces (estado y métodos nuevos del componente):
```php
/** @var array<string, array{state?: string, params?: array<string, mixed>, add?: list<array{department: string, state: string}>, remove?: list<string>}> cambios sin guardar por regla */
public array $pending = [];
public string $reason = '';                       // motivo del pie
public bool $showLockModal = false;               // x-modal del candado
#[Locked] public string $lockRule = ''; #[Locked] public string $lockState = '';
public bool $showHistory = false;                 // drawer «Historial de cambios»
public bool $addingException = false; public string $exceptionDepartment = ''; public string $exceptionState = '';
public function pickState(string $state): void;           // cambia el estado global pendiente; si está bloqueado por candado abre el modal y no cambia
public function openLockModal(string $rule, string $state): void;
public function setParameter(string $key, mixed $value): void; // vía wire:model en el campo `pending.<regla>.params.<llave con __>`; la llave real sale del catálogo
public function startException(): void; public function cancelException(): void;
public function queueException(): void;                    // valida y agrega a pending.add; estados permitidos = allowedStates de la regla menos los bloqueados por candado
public function removeException(string $departmentId): void;
public function discardRuleChanges(): void;
public function saveRuleChanges(SetRuleState $setState, ResetRuleState $reset, SetRuleParameters $setParams): void;
```
Comportamiento de `saveRuleChanges` (algoritmo no trivial, en este orden y todo en una `DB::transaction` de la propia página; las Actions ya llevan su transacción anidada):
1. `$this->authorize('update', RuleSetting::class)`; `$this->validate(['reason' => ['required','string','min:10','max:1000']])` con mensajes «Escribe el motivo del cambio (mínimo 10 letras).» (RC-06; la maqueta pide 10).
2. Tomar la regla de `$this->rule` con `ConflictRuleCatalog::get()`; rechazar con `ValidationException` cualquier estado fuera de `allowedStates` o bloqueado por candado (RC-03: físico solo Bloquea; de lineamiento, nunca Apagado; el servidor revalida aunque el cliente lo haya salteado, la regla vive también en la Action de Core).
3. Estado global: si cambia, `SetRuleState` con `departmentId = null`; si el estado elegido es el de fábrica, `ResetRuleState` (no deja fila). Cada excepción agregada: `SetRuleState` con su `departmentId`; cada excepción quitada: `ResetRuleState`. Parámetros que cambiaron: un solo `SetRuleParameters` con el arreglo llave real => valor (los errores de validación vuelven con la llave `pending.<regla>.params.<llave con __>`).
4. Limpiar `pending[$rule]`, `reason`, `addingException`; `$this->success('Cambios guardados', 'Aplican a las cargas no publicadas y a la siguiente corrida del motor.')` (Toast de MaryUI).
5. Las reglas SC (kind Soft) no tienen excepción por departamento (S11): el botón «Agregar excepción» no se pinta y `queueException` lanza 403 si la regla es blanda. Su peso (0–100) se edita como parámetro (`solver.soft_weights`) con un campo numérico; «Apagado» = peso 0 (spec §5.1): el segmentado de una SC escribe peso 0 en `pending.params` y **no** llama a `SetRuleState`.

Blade del pie (`choques-footer`): si `pending[$rule]` está vacío, nota «Los cambios aplican solo a cargas no publicadas y a la siguiente corrida del motor.»; si no, «N cambios sin guardar» con la lista («Estado global: Avisa → Bloquea», «Excepción: Ciencias Básicas → Apagado», «Excepción quitada: …», «<Parámetro>: 0 → 10»), `x-textarea label="Motivo del cambio" wire:model="reason" rows="2"` con la insignia «Obligatorio», botones «Descartar» (`btn-ghost`) y «Guardar» (`btn-primary`, `aria-disabled` hasta que el motivo tenga 10 letras; el aviso «Escribe el motivo del cambio…» en `text-neutral`). El pie es `sticky bottom-0 z-10` dentro del panel (DESIGN.md: máximo `z-20`).
Candados (`lock-modal`, `x-modal wire:model="showLockModal"` con título «No se puede apagar HC-01» / «No se puede bajar HC-01 a avisa», cuerpo según `lock->kind`; para `guideline` el botón «Ver el art. 147 en Lineamientos» navega a `route('scheduling.rules', ['tab' => 'lineamientos', 'doc' => …, 'art' => …])` y es un `<a wire:navigate>`; botón «Entendido»). Los botones bloqueados del segmentado llevan `aria-disabled="true"` y `wire:click="openLockModal('HC-01','off')"`, no `disabled`, para que el clic llegue al modal (DESIGN.md «Nada oculto por permiso»: deshabilitado con su motivo). Sin ningún `confirm()`/`wire:confirm` (ADR-0023).
Quien solo tiene `core.rule.view` (sin `update`): todo el detalle en solo lectura, sin pie, y «Agregar excepción»/«Quitar» deshabilitados con el motivo «Solo la administración cambia las reglas.» (tooltip). Las acciones públicas responden 403 aunque se llamen a mano.
Drawer «Historial de cambios» (`x-drawer wire:model.live="showHistory" right`): `ConflictRulesQuery::historyAll()`, cada ítem con clave (enlace que elige la regla), quién, cuándo, qué y el motivo.

- [ ] Paso 1: pruebas que fallan en `tests/Feature/Scheduling/LoadRulesEditingTest.php`
  - `it('RC-01: el admin baja HC-04 a Avisa con motivo y queda en rule_settings', …)`: `Livewire::actingAs($admin)->test('scheduling::pages.rules')->set('rule','HC-04')->call('pickState','warns')->set('reason','Cierra por semestre, lo pidió el departamento.')->call('saveRuleChanges')->assertHasNoErrors()`; `RuleSetting::where('rule','HC-04')->whereNull('department_id')->first()->state === RuleState::Warns` y `->reason` igual al motivo.
  - `it('RC-06: sin motivo o con menos de 10 letras no guarda', …)`: `->set('reason','corto')->call('saveRuleChanges')->assertHasErrors(['reason'])`; no hay fila.
  - `it('RC-03: HC-01 no se puede apagar ni bajar: abre el modal y el servidor lo rechaza', …)`: `->set('rule','HC-01')->call('pickState','off')->assertSet('showLockModal',true)->assertSet('lockRule','HC-01')`; forzar `->set('pending', ['HC-01'=>['state'=>'off']])->set('reason', …)->call('saveRuleChanges')->assertHasErrors(['pending'])` y `RuleSetting::count() === 0`.
  - `it('RC-03: HC-08 (candado de lineamiento) pasa entre Bloquea y Avisa pero no a Apagado', …)`.
  - `it('RC-02: agrega y quita una excepción por departamento', …)`: `startException`, `set('exceptionDepartment', departmentKey(10))`, `set('exceptionState','off')`, `queueException`, `saveRuleChanges` → fila con `department_id`; luego `removeException(departmentKey(10))` y guardar → la fila ya no existe (`ResetRuleState`).
  - `it('RC-02: no ofrece un departamento que ya tiene excepción', …)`.
  - `it('S11: una regla SC no admite excepciones y su estado es el peso', …)`: `->set('rule','SC-01')->call('startException')->assertForbidden()`.
  - `it('editar un parámetro lo guarda con SetRuleParameters y deja el motivo en la bitácora', …)`: HC-05 sobrecupo `5`; `Activity` con `properties.reason`; valor inválido (`-1`) → `assertHasErrors(['pending.HC-05.params.scheduling__room_capacity_overbooking_pct'])` (llave real fijada por el catálogo de la Task 1a; usar `ConflictRuleCatalog::get('HC-05')->parameters[0]`).
  - Negativa de alcance: `it('RC-04: un puesto sin core.rule.update no puede guardar ni llamar las acciones', …)` con un usuario que solo tiene `core.rule.view`: ve el detalle pero `call('saveRuleChanges')`, `call('pickState','warns')`, `call('queueException')`, `call('removeException', …)` → `assertForbidden()`; y `RuleSetting::count() === 0`. Con `Role::JefeDepartamento`/`Subdireccion` sin ningún permiso: `Livewire::test(...)` → `assertForbidden()`.
  - `it('al guardar se dispara RuleSettingsChanged una vez por regla', …)` con `Event::fake([RuleSettingsChanged::class])`.
- [ ] Paso 2: `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction tests/Feature/Scheduling/LoadRulesEditingTest.php` → FAIL.
- [ ] Paso 3: implementar el estado, los métodos y los parciales. Los métodos públicos, ninguno con nombre de alias de `$wire` (ver arriba).
- [ ] Paso 4: prueba browser `tests/Browser/Scheduling/LoadRulesTest.php`:
  `it('RC-01: el admin baja HC-03 a Bloquea con motivo, ve el candado de HC-01 y abre el detalle como drawer en pantalla angosta', …)`: `User::factory()->admin()->create(['username'=>'admin','name'=>'Ana Admin'])`; sesión como `ConfigurationScreensTest` (`visit('/login')…press('Entrar')->assertPathIs('/')`); `->navigate('/reglas-de-la-carga?regla=HC-03')->assertSee('Reglas de la carga')->assertSee('Alumno tipo')->click('@state-blocks')->assertSee('1 cambio sin guardar')->fill('@rule-reason','Cierra por semestre y no quiere empalmes.')->click('@rule-save')->assertSee('Cambios guardados')->assertNoJavaScriptErrors()`; luego `->click('@rule-row-HC-01')->click('@state-off')->assertSee('No se puede apagar HC-01')->click('@lock-ok')`; luego `->resize(800, 900)->click('@rule-row-HC-02')->assertVisible('@rule-drawer')` (`resize` o el equivalente de Pest Browser; verificar el nombre del método en `tests/Browser` con `grep -rn "resize\|viewport" tests/Browser | head`). Aserción de datos: `RuleSetting::where('rule','HC-03')->first()->state === RuleState::Blocks`.
- [ ] Paso 5: PASS de los dos archivos + `tests/Arch` + Pint. Commit `feat(scheduling): edit conflict rule states, parameters and department exceptions`.
- [ ] Paso 6 (dentro del mismo PR, DESIGN.md es la norma): agregar a `DESIGN.md` una fila en la tabla de patrones (la de «Tablero de estado», línea ~291 de `DESIGN.md`) o una sección breve «Reglas de la carga (maestro-detalle)» con: opción B decidida el 14 de diciembre de 2026 (M1), lista a la izquierda con segmentado de estado y cifras, detalle fijo desde 1024 px y drawer debajo, pie sticky con motivo obligatorio, candado en `x-modal`. Es documentación, sin prueba.

> Tamaño estimado Task 8: 8a ~230 líneas netas; 8b ~380; 8c ~390 más pruebas (cada una cerca del tope de 400; si 8c pasa de 400, se parte en 8c (estado y parámetros) y 8d (excepciones, historial y browser)).

---

### Task 9a: pestaña «Lineamientos» (lista de documentos y detalle con artículos plegables)
**Fila del plan:** 1.194 · **Rama:** `feature/<issue>-guidelines-tab`
**Files:**
- Create: `app/Modules/Scheduling/Queries/GuidelinesTabQuery.php` (arma la lista y el detalle a partir de `GuidelineCatalog`; las vistas no tocan el catálogo)
- Modify: `app/Modules/Scheduling/Livewire/pages/rules/rules.php`, `rules.blade.php`
- Create: `app/Modules/Scheduling/Views/rules/lineamientos-list.blade.php`, `lineamientos-detail.blade.php`, `article-row.blade.php`
- Test: `tests/Feature/Scheduling/GuidelinesTabTest.php`

**Interfaces:**
Consumes: `GuidelineCatalog::documents(): list<GuidelineDocument>`, `GuidelineCatalog::article(string $id): ?GuidelineArticle` (Task 10), `GuidelineValidity` (`Confirmed`, `Probable`, `Doubtful`, `Superseded`), `GuidelineVerdict` (`Complies`, `ApprovedException`, `NotCovered`, `ToReview`), `ConflictRuleCatalog::has()/get()` para los chips.
Produces:
```php
final class GuidelinesTabQuery
{
    /** @return array{groups: list<array{department: string, documents: list<array>}>, counts: array{all:int, current:int, toConfirm:int, superseded:int}} */
    public function list(string $search = '', string $validity = ''): array;   // validity: ''|'current'|'to_confirm'|'superseded'
    public function detail(string $documentId, ?string $openArticle = null): ?array; // documento + artículos + conteo por veredicto
}
```
Mapeo de vigencia a filtro: «Vigentes» = `Confirmed` + `Probable`; «Por confirmar» = `Probable` + `Doubtful` y toda copia no oficial (L1: «copia no oficial, vigencia por confirmar»); «Sustituidos» = `Superseded`. Un documento puede caer en dos filtros (Probable); las cifras cuentan documentos por filtro, no suman al total. (Esto es una decisión de esta parte; ver Discrepancias 3.)
Estado nuevo del componente: `#[Url(as: 'doc', except: '')] public string $document = '';` `#[Url(as: 'art', except: '')] public string $article = '';` `#[Url(as: 'vigencia', except: '')] public string $validityFilter = '';` y `search` se comparte con Choques (la búsqueda se limpia al cambiar de pestaña con `showTab`, que ya existe de 8b; las URL `?tab=lineamientos&q=` son independientes porque cada pestaña tiene su propio `searchGuidelines`: se usa `#[Url(as: 'qd', except: '')] public string $guidelineSearch`). Métodos: `pickDocument(string $id)`, `toggleArticle(string $ref)` (un artículo abierto a la vez; `article` en la URL), `showTab` ya existente.
Autorización: `Lineamientos` pide `core.guideline.view` (L2) en `mount`, `with` y cada método; `Choques` pide `core.rule.view`. Quien tiene solo uno ve solo su pestaña.
Blade (maqueta `.impeccable/mocks/reglas/b/lineamientos.html`, `lineamientos-articulo.html`): izquierda, búsqueda («Documento, artículo o tema»), segmentado «Todos N · Vigentes N · Por confirmar N · Sustituidos N», documentos agrupados por departamento del ITCJ con la insignia «Oficial» (`StatusTone::Info`, `o-shield-check`) o «Copia no oficial · vigencia por confirmar» (`StatusTone::Draft`, `o-document-duplicate`) y la de vigencia (Confirmed → Success «Vigente», Probable → Success «Vigencia probable», Doubtful → Warning «Por confirmar», Superseded → Neutral «Sustituido»). Derecha: encabezado (departamento, título `h2`, `<dl>` Emisor / Fecha o versión / Fuente con enlace externo `target="_blank" rel="noopener noreferrer"` a la URL oficial o de la copia; vigencia con su evidencia y fecha de verificación), aviso «Ojo con esta copia» en los no oficiales, y lista de artículos plegables: cada `<li>` con un `<button aria-expanded wire:click="toggleArticle('…')">` con referencia en Mono, cita corta y la insignia de veredicto (Complies → Success «Cumple»; ApprovedException → Info «Excepción aprobada»; NotCovered → Draft «No cubierto aún»; ToReview → Warning «Por revisar»); el artículo abierto muestra resumen en lenguaje llano y el bloque «¿Por qué Nexus…?» (pregunta, «Así lo aplica Nexus», veredicto con su frase). Documento sustituido: «Sustituido por …» con enlace al documento vigente y sin artículos aplicables (`Documento sustituido: sus artículos ya no se aplican.`). Bajo 1024 px el documento abre en `x-drawer` como en 8b (mismo patrón y `aria-labelledby`).
- [ ] Paso 1: pruebas que fallan en `tests/Feature/Scheduling/GuidelinesTabTest.php` (usan un `GuidelineCatalog` falso en el contenedor si Task 10 expone interfaz o `GuidelineCatalog::fake([...])`; si es una clase final con datos estáticos, las pruebas usan el catálogo real: ver Discrepancias 4)
  - `it('L2: el admin ve la pestaña Lineamientos con los documentos agrupados por departamento', …)`: `Livewire::withQueryParams(['tab'=>'lineamientos'])->actingAs($admin)->test('scheduling::pages.rules')->assertSee('Recursos Humanos')->assertSee('Reglamento Interior de Trabajo del Personal Docente')`.
  - `it('L2: sin core.guideline.view no ve la pestaña ni puede cambiar a ella', …)`: usuario con solo `core.rule.view`: `->assertDontSee('Lineamientos')`, `->call('showTab','lineamientos')->assertForbidden()`; sin ningún permiso: 403.
  - `it('L1: una copia no oficial lleva «Copia no oficial · vigencia por confirmar»', …)`.
  - `it('L5: filtra por vigencia: sustituidos solo muestra documentos Superseded con «Sustituido por»', …)`.
  - `it('busca por artículo, tema o documento sin acentos', …)`: `set('guidelineSearch','honorarios')` deja el documento cuyo artículo lo menciona.
  - `it('abre un artículo y muestra «¿Por qué Nexus…?» con sus chips de reglas', …)`: `->set('document','reglamento-docente-tecnm')->call('toggleArticle','Art. 147')->assertSee('Así lo aplica Nexus')->assertSee('HC-08')`; un segundo `toggleArticle` con otro artículo cierra el primero (`assertSet('article', …)`).
  - `it('un id de documento o de artículo inexistente se limpia', …)`.
- [ ] Paso 2: correr filtrada → FAIL. Paso 3: implementar. Paso 4: PASS + `tests/Arch` + Pint. Paso 5: commit `feat(scheduling): add the guidelines tab to the load rules page`.

---

### Task 9b: enlaces entre pestañas (candado → artículo, chip de regla → Choques) y prueba browser
**Fila del plan:** 1.194 · **Rama:** `feature/<issue>-guidelines-links`
**Files:**
- Modify: `app/Modules/Scheduling/Livewire/pages/rules/rules.php`, `rules.blade.php`, `Views/rules/choques-detail.blade.php` («Por qué existe»), `Views/rules/article-row.blade.php` (chips)
- Test: `tests/Feature/Scheduling/LoadRulesLinksTest.php`, `tests/Browser/Scheduling/LoadRulesGuidelinesTest.php`

**Interfaces:**
Consumes: `ConflictRuleLock::guidelineArticle` (id `reglamento-docente-tecnm#art-147`), `GuidelineCatalog::article($id)` (devuelve el artículo) y `GuidelineCatalog::documentOf($id)` (su documento; ambos de la Task 10), `GuidelineApplication` (ids de reglas por artículo).
Produces:
- `public function goToArticle(string $articleId): void`: valida con `GuidelineCatalog::article()`, exige `core.guideline.view` y si no lo tiene deja el enlace deshabilitado con motivo «Solo la administración ve los lineamientos.» (patrón DESIGN.md «Nada oculto por permiso»); cambia `tab = 'lineamientos'`, `document`, `article`.
- `public function goToRule(string $ruleId): void`: valida con `ConflictRuleCatalog::has()`, exige `core.rule.view`, cambia `tab = 'choques'`, `rule` y limpia filtros que la esconderían (`search`, `stateFilter`, `onlyExceptions`).
- En el detalle de la regla, «Por qué existe»: insignia de origen (`Lineamiento` → `StatusTone::Info` con `o-scale`; `Decisión del ITCJ` → neutral con `o-building-library`; `Supuesto` → `Draft` con `o-question-mark-circle`) y el chip de artículo (`data-testid="rule-source-chip"`) con `wire:click="goToArticle('…')"`. Un `x-modal` de candado de lineamiento (8c) usa el mismo método.
- En el artículo abierto, cada chip de regla (`data-testid="article-rule-chip-HC-08"`) llama `goToRule('HC-08')`; los ids que no existan en el catálogo no se pintan como enlace (texto sin acción), y nunca fallan.
- Las URL compartibles: `/reglas-de-la-carga?tab=choques&regla=HC-08` y `/reglas-de-la-carga?tab=lineamientos&doc=<slug>&art=<ref>` (`#[Url]` ya los resuelven).

- [ ] Paso 1: pruebas que fallan en `tests/Feature/Scheduling/LoadRulesLinksTest.php`
  - `it('el candado de HC-08 enlaza al art. 147 del Reglamento docente en Lineamientos', …)`: `Livewire::actingAs($admin)->test('scheduling::pages.rules')->set('rule','HC-08')->call('goToArticle', ConflictRuleCatalog::get('HC-08')->lock->guidelineArticle)->assertSet('tab','lineamientos')->assertSet('document','reglamento-docente-tecnm')->assertSet('article', …)`.
  - `it('un chip de regla en un artículo lleva a Choques con la regla elegida y sin filtros que la oculten', …)`: parte de `stateFilter='off'`, llama `goToRule('HC-08')` y espera `tab='choques'`, `rule='HC-08'`, `stateFilter=''`.
  - `it('quien solo ve Choques no puede ir al artículo: goToArticle responde 403', …)`; y `it('quien solo ve Lineamientos no puede ir a la regla', …)` (negativa de alcance).
  - `it('todo chip de regla de los lineamientos existe en el catálogo de choques o en reglas-de-negocio.md', …)` **no va aquí**: la ata la prueba de catálogo de Task 10; aquí solo se prueba que un id desconocido no rompe la página (`assertOk`).
  - `it('HC-24 aparece como «Nuevo» con candado del art. 155/156 y enlaza a ellos', …)`.
- [ ] Paso 2: FAIL. Paso 3: implementar. Paso 4: PASS.
- [ ] Paso 5: prueba browser `tests/Browser/Scheduling/LoadRulesGuidelinesTest.php`: `it('RC-03: del candado de HC-08 al art. 147 en Lineamientos y de vuelta a la regla por el chip, sin errores de JavaScript', …)`: admin como en 8c; `->navigate('/reglas-de-la-carga?regla=HC-08')->click('@rule-source-chip')->assertSee('Reglamento Interior de Trabajo del Personal Docente')->assertSee('¿Por qué Nexus')->assertSee('Así lo aplica Nexus')->click('@article-rule-chip-HC-08')->assertPathIs('/reglas-de-la-carga')->assertSee('Bloquea')->assertNoJavaScriptErrors()`. Un segundo caso del mismo archivo: `it('L1: un documento sustituido se ve «Sustituido» y no deja filtrar como vigente', …)` con `->click('@validity-superseded')->assertSee('Sustituido')->assertDontSee('Vigente')`.
- [ ] Paso 6: `tests/Arch` + Pint. Commit `feat(scheduling): link rule locks and guideline articles both ways`.
- [ ] Paso 7: actualizar `docs/plan/fase-1-catalogos-importacion.md` con el número de PR de cada tarea y, en `docs/dominio/reglas-de-negocio.md`, nada (RC-xx lo escribe otra parte).

> Tamaño estimado Task 9: 9a ~360 líneas netas (la Query y las tres vistas pesan casi la mitad); 9b ~200.

---

## Discrepancias

1. **(Resuelta en la revisión de coherencia: la Task 1c2 de la parte 01 crea `SetRuleParameters` con esa firma; 8c ya no la agrega ni se parte por ella.)** Original: `SetRuleParameters` no existía y no estaba en el contrato. El encargo lo nombra («parámetros editables vía UpdateSettings/SetRuleParameters»), pero el contrato solo fija `SetRuleState` y `ResetRuleState`, y en el repo solo hay `UpdateSettings::handle(array $definitions, array $values)` (`app/Modules/Core/Actions/UpdateSettings.php:24`), que valida y escribe con bitácora pero **no recibe motivo**, y la spec exige motivo obligatorio con bitácora también para parámetros (S2, RC-06). Supuesto de esta parte: otra parte entrega `App\Modules\Core\Actions\SetRuleParameters::handle(User $actor, string $rule, array $values, string $reason): list<string>`, que envuelve a `UpdateSettings` y agrega el motivo a la bitácora y despacha `RuleSettingsChanged`. Si no se entrega, 8c debe agregarla (~60 líneas) en Core, y eso la saca del límite de 400 líneas: habría que dividir 8c.
2. **(Resuelta: `SetRuleState`, `ResetRuleState` y `SetRuleParameters` registran `withProperties(['rule', 'department_id' | 'keys', 'reason'])`, ver Tasks 1c y 1c2.)** Original: historial de bitácora sin forma definida. El contrato no dice cómo `SetRuleState`/`ResetRuleState`/`SetRuleParameters` marcan sus entradas de bitácora. `ConflictRulesQuery::history()` supone `Activity` con `properties->rule = '<HC-xx>'` y `properties->reason`, y evento/descripción legibles en español. La parte de Core debe fijar esa forma (o decir otra) antes de 8a.
3. **Filtro de vigencia con un documento en dos filtros.** La spec §6.3 dice «todos, vigentes, por confirmar, sustituidos» y `GuidelineValidity` tiene cuatro casos (`Confirmed`, `Probable`, `Doubtful`, `Superseded`), pero no dice dónde cae `Probable` ni una copia no oficial. Supuesto de esta parte (Task 9a): Vigentes = Confirmed + Probable; Por confirmar = Probable + Doubtful + toda copia no oficial. Es decisión de interfaz, no de negocio; documentarla con «(supuesto por confirmar)».
4. **Datos para las pruebas de Lineamientos.** `GuidelineCatalog` es contenido en código (L3) y no se sabe si Task 10 permite sustituirlo en pruebas (interfaz o `fake`). Las pruebas de 9a/9b usan ids reales (`reglamento-docente-tecnm`, `Art. 147`, `HC-08`) tomados del contrato; si Task 10 usa otros slugs o referencias, ajustar las aserciones. Los ids concretos de documentos no están en el contrato (solo `reglamento-docente-tecnm#art-147` como ejemplo).
5. **Las filas del plan.** El contrato dice «desde 1.177» pero no reparte filas por tarea; (resuelta en la revisión de coherencia) Task 8 = 1.184 y Task 9 = 1.194; ver la tabla de filas al final de `00-contract.md`.
6. **Agrupación de familias.** La spec §5.1 lista cinco familias («…o Preferencias del motor») pero el contrato y `ConflictRuleFamily` solo tienen cuatro (`Teachers`, `Rooms`, `Groups`, `Structure`). Las SC (reglas blandas) no tienen familia de «Preferencias del motor». Esta parte agrupa las SC dentro de las cuatro familias que les asigne el catálogo; si el catálogo necesita una quinta (`Preferences`), hay que agregarla al enum del contrato y a la vista (icono y etiqueta).
7. **Pestaña única por permiso.** El contrato dice que la página se ve con `core.rule.view` o `core.guideline.view`; la spec no dice qué pasa con quien tiene solo uno. Esta parte muestra solo la pestaña a la que tiene permiso y oculta la fila de pestañas si es una sola (supuesto de esta parte).
8. **Maqueta: botón «Historial de cambios».** La maqueta lo pone en el encabezado de la página (drawer global de todos los cambios). La spec §5.6 solo dice «historial» por regla. Se incluye el global (8c) porque está en la maqueta elegida (M1); si no se quiere, quitar `historyAll` y `showHistory`.
9. **`SchedulingServiceProvider` importa permisos de Core.** `navigation()` ya importa permisos de `AcademicLoad` (línea 200) y Scheduling depende de Core, así que `CorePermission` es válido por el mapa de módulos; sin contradicción, solo se anota porque Core no declara ruta ni página propia para esta pantalla (la página vive en Scheduling por S4).

---


# Parte 06: contenido de lineamientos (Task 10) y resoluciones de la auditoría que tocan código (Task 11)

Dependencias entre tareas de esta parte: 10 → 10b → 10c1..10c3 (las pruebas de invariantes de 10c necesitan el `ConflictRuleCatalog` de la tarea que lo crea, parte 01) · 11a, 11b, 11c y 11d son independientes entre sí y de la 10 salvo que 10b enlaza sus veredictos a ellas (el veredicto «cumple» de A2, A3 y A6 se escribe en 10b, así que 10b se mezcla después de 11a–11c, o con esos tres veredictos en «por revisar» hasta entonces; ver nota en 10b).

Hechos del código y de la investigación en que se apoyan las tareas (verificados en el worktree):
- No existe nada bajo `app/Modules/Core/Guidelines/` ni `ConflictRuleCatalog` todavía (`ls app/Modules/Core` solo trae Actions, Authorization, Console, Credentials, DataOperations, DataPackages, Database, Demo, Enums, Events, Exceptions, Health, Http, Jobs, Links, Listeners, Livewire, Mail, Models, Navigation, Notifications, Policies, Providers, Queries, Routes, Rules, Settings, Support, View, Views).
- `/tmp/claude-1000/s/428574580377/scratchpad/normativa-result.json`: `results[58]`, cada uno con `doc` (slug, title, url, official, issuer, doc_date, vigencia ∈ {vigente_confirmada, probablemente_vigente, dudosa, sustituido}, vigencia_evidence, department_itcj, topics, version, superseded_by en los sustituidos), `digest.articles[]` (ref, topic, excerpt, rule_for_nexus, nexus_area, department; 1,024 artículos; excerpt máximo 575 caracteres), `audit.items[]` (ref, verdict ∈ {cumple, parcial, no_cubierto, no_aplica, contradice}, nexus_refs libres, evidence, explanation_for_users) y `verify.verdicts[]` (ref, original_verdict, final_verdict, confirmed). `lineamientos-2010-circular` no trae `audit`.
- `triage-result.json`: 9 áreas, 72 hallazgos: 38 `hueco`, 17 `cumple_suficiente`, 11 `descartar`, 6 `contradiccion` (ids CD-1, CD-2, PRI-1, HOR-1, PER-1, PLR-1 = A1, A3, A7, A4, A6, A5). Cada hallazgo trae `sources` como texto libre («reglamento-docente-tecnm art. 147»), no como ids.
- `nexus_refs` de la auditoría mezclan ids de regla (`HC-08`, `PL-01`, `AZ-S1`) con rutas de archivo, `CLAUDE.md §4`, `ADR-0018` y comodines (`AC-xx`, `(sin regla ni código equivalente)`): hay que filtrarlos (ver 10c).
- `reglas-de-negocio.md` no usa un formato único de id: filas de tabla (`| HC-08 |`) y viñetas (`- **PL-04.**`, `- **MS7.**`). El test usa `preg_match_all('/(?:^\|\s*|\*\*)([A-Z]{1,3}-S?\d{1,3})\b/m', …)`.
- Fechas de calendario ya verificadas en el texto (`/home/pc/nexus-normativa/calendario-academico-2026-2027/texto.txt:73-98`): Ago-Dic 2026 del 24 de agosto al 11 de diciembre; Ene-Jun 2027 del 25 de enero al 28 de mayo. El verano 2027 trae rangos que se traslapan (marcados «por confirmar» en el digest): no se usa.

---

### Task 10: Catálogo de lineamientos en código (L3)

Se divide en 10 (clases y cargador), 10b (documentos que Nexus aplica de frente, con las resoluciones A1–A7 y C6), y 10c1..10c3 (el resto de los documentos, generados una sola vez con un script y revisados). El contenido es dato, así que 10b y 10c superan las 400 líneas netas por necesidad: se revisan por muestreo más las pruebas de invariantes.

#### Task 10: clases, enums y cargador del catálogo
**Fila del plan:** 1.185 · **Rama:** `feature/<issue>-guideline-catalog`
**Files:**
- Create: `app/Modules/Core/Guidelines/GuidelineValidity.php`, `GuidelineVerdict.php`, `GuidelineDocument.php`, `GuidelineArticle.php`, `GuidelineApplication.php`, `GuidelineCatalog.php`, `GuidelineAreas.php`
- Create: `app/Modules/Core/Guidelines/content/.gitkeep` (la carpeta se llena en 10b y 10c)
- Test: `tests/Unit/Core/GuidelineCatalogLoaderTest.php`, `tests/Fixtures/guidelines/ok/demo-doc.php`, `tests/Fixtures/guidelines/bad-verdict/demo-doc.php`
- Modify: `tests/Arch/ModulesTest.php` (comprobar que `Core\Guidelines` no depende de otros módulos; ver cómo está escrito el resto del archivo antes de editar)

**Interfaces:**
Produces (todo en `App\Modules\Core\Guidelines`, namespace por carpeta, sin dependencias fuera de Core ni de Laravel):
```php
enum GuidelineValidity: string { case Confirmed='confirmed'; case Probable='probable'; case Doubtful='doubtful'; case Superseded='superseded';
    public function label(): string;            // «Vigente», «Vigencia probable», «Vigencia dudosa», «Sustituido»
    public function isCitable(): bool;          // Confirmed o Probable (S10): solo estos pueden poner un candado
    public static function fromResearch(string $v): self; } // vigente_confirmada|probablemente_vigente|dudosa|sustituido
enum GuidelineVerdict: string { case Complies='complies'; case ApprovedException='approved_exception'; case NotCovered='not_covered'; case ToReview='to_review';
    public function label(): string; }          // «Cumple», «Excepción aprobada», «No cubierto aún», «Por revisar»
final readonly class GuidelineApplication {
    /** @param list<string> $rules ids de reglas (HC-08, PL-04, TP-01…) */
    public function __construct(public array $rules, public string $explanation, public GuidelineVerdict $verdict,
        public ?string $decidedOn = null,   // Y-m-d, obligatorio si ApprovedException
        public ?string $decision = null,    // texto de la decisión, obligatorio si ApprovedException
        public ?int $issue = null) {}       // número de issue, obligatorio si ToReview
}
final readonly class GuidelineArticle {
    /** @param list<GuidelineApplication> $applications */
    public function __construct(public string $id,            // «<slug>#<anchor>», p. ej. reglamento-docente-tecnm#art-147
        public string $documentSlug, public string $ref,      // «art. 147»
        public string $title, public string $quote,           // cita breve, máx. 500 caracteres
        public string $summary, public array $applications) {}
    public static function anchor(string $ref): string;       // «art. 147» → «art-147»; «numeral 5.4.2.2» → «numeral-5-4-2-2»; minúsculas, sin acentos, no alfanumérico → «-»
    public function verdict(): GuidelineVerdict;              // el más grave de sus aplicaciones: ToReview > ApprovedException > NotCovered > Complies
}
final readonly class GuidelineDocument {
    /** @param list<string> $departments  de GuidelineAreas::ALL; @param list<GuidelineArticle> $articles */
    public function __construct(public string $slug, public string $title, public string $issuer, public string $url,
        public bool $official, public string $date, public ?string $version, public GuidelineValidity $validity,
        public string $evidence, public string $verifiedOn,   // '2026-12-14'
        public ?string $supersededBy, public array $departments, public array $topics, public array $articles) {}
    public function isUnofficialCopy(): bool;                 // !official: «Copia no oficial · vigencia por confirmar»
}
final class GuidelineAreas { public const array ALL = [...]; public static function normalize(string $free): list<string>; }
final class GuidelineCatalog {
    /** @return list<GuidelineDocument> ordenados por departamento y título */ public static function documents(): array;
    public static function document(string $slug): ?GuidelineDocument;
    public static function article(string $id): ?GuidelineArticle;
    public static function documentOf(string $articleId): ?GuidelineDocument;   // AÑADIDO al contrato: el candado necesita oficial/vigencia del documento del artículo
    /** @return list<GuidelineArticle> los que citan una regla */ public static function articlesForRule(string $ruleId): array;
    public static function load(string $dir): array;          // para pruebas con fixtures; documents() = load(__DIR__.'/content') memoizado
    public static function flush(): void;                     // vacía la memoria (pruebas)
}
```
- `GuidelineAreas::ALL` (vocabulario de departamentos del ITCJ, del organigrama de marzo 2026): `Dirección`, `Subdirección Académica`, `Subdirección de Planeación y Vinculación`, `Subdirección de Servicios Administrativos`, `División de Estudios Profesionales`, `Departamentos Académicos`, `Desarrollo Académico`, `Servicios Escolares`, `Recursos Humanos`, `Vinculación`, `Gestión Tecnológica y Vinculación`, `Planeación`, `Actividades Extraescolares`, `Transparencia`, `Sistemas y Computación`, `Coordinaciones de carrera`. `normalize('Servicios Escolares / Vinculación')` parte por « / », recorta, y exige que cada parte esté en `ALL` (si no, `InvalidArgumentException`); `'todos'` se omite (el documento queda en «Dirección»).
- Cada `content/<slug>.php` devuelve un array con las llaves del constructor de `GuidelineDocument` (`slug,title,issuer,url,official,date,version,validity` como string del enum, `evidence,verified_on,superseded_by,departments,topics,articles`); cada artículo `ref,anchor?,title,quote,summary,applications[]` y cada aplicación `rules,explanation,verdict,decided_on?,decision?,issue?`. `anchor` es opcional: sin él se usa `GuidelineArticle::anchor($ref)`. `load()` lanza `InvalidArgumentException` con el slug y el ref si falta una llave, si `quote` pasa de 500 caracteres (`mb_strlen`), si un artículo de un documento sustituido no tiene `superseded_by`, si `ApprovedException` no trae `decided_on` y `decision`, si `ToReview` no trae `issue`, si hay dos artículos con el mismo id, o si un departamento no está en `GuidelineAreas::ALL`.
- Octane: la memoria de `documents()` es de datos inmutables (arrays de `readonly`), no de estado por petición; aun así `flush()` existe para las pruebas.

- [ ] **Paso 1: pruebas que fallan** en `tests/Unit/Core/GuidelineCatalogLoaderTest.php`:
  - `it('carga un documento con sus artículos y aplicaciones desde un archivo de contenido')`: con `tests/Fixtures/guidelines/ok/demo-doc.php` (un documento oficial `probable`, un artículo `art. 147`, una aplicación `['HC-08']` `approved_exception` con `decided_on` `2026-11-26`), `GuidelineCatalog::load(base_path('tests/Fixtures/guidelines/ok'))[0]->articles[0]->id` es `'demo-doc#art-147'` y `->verdict()` es `GuidelineVerdict::ApprovedException`.
  - `it('construye el ancla de un artículo a partir de su referencia')` con dataset: `'art. 147' → 'art-147'`, `'numeral 5.4.2.2' → 'numeral-5-4-2-2'`, `'Sección 2, Finalidades (identificación con fotografía)' → 'seccion-2-finalidades-identificacion-con-fotografia'`.
  - `it('rechaza una cita de más de 500 caracteres')`, `it('rechaza una excepción aprobada sin fecha ni decisión')`, `it('rechaza un «por revisar» sin issue')`, `it('rechaza un departamento fuera del vocabulario del ITCJ')`, `it('rechaza un artículo repetido')` (cada uno con su fixture `bad-*` o un array en la prueba pasado por `load()`; `expect(fn () => ...)->toThrow(InvalidArgumentException::class, 'demo-doc')`).
  - `it('mapea la vigencia de la investigación a GuidelineValidity y solo la confirmada o probable es citable')`: `fromResearch('probablemente_vigente')` es `Probable`, `isCitable()` verdadero; `sustituido` es `Superseded`, `isCitable()` falso; `dudosa` es `Doubtful`, falso.
  - `it('articlesForRule devuelve los artículos que citan la regla')` sobre el fixture.
  - `it('GuidelineCatalog::article devuelve null para un id que no existe')`.
- [ ] **Paso 2:** `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction --filter=GuidelineCatalogLoaderTest` → FAIL (clases no existen).
- [ ] **Paso 3:** implementar. Algoritmo no obvio, `anchor()`: `Str::slug($ref, '-')` convierte punto y paréntesis en guion y quita acentos; colapsar guiones repetidos; recortar. `documents()` ordena con `usort` por (primer departamento según el orden de `GuidelineAreas::ALL`, título).
- [ ] **Paso 4:** misma prueba → PASS; `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction tests/Arch` → PASS; `docker compose exec -w /app/.worktrees/<rama> app ./vendor/bin/pint`.
- [ ] **Paso 5:** commit `feat(core): add guideline catalog classes and content loader`.

Tamaño estimado: ~330 líneas netas (130 de clases, 60 de vocabulario y cargador, 140 de pruebas y fixtures).

#### Task 10b: documentos que Nexus aplica de frente y las resoluciones A1–A7 y C6
**Fila del plan:** 1.186 · **Rama:** `feature/<issue>-guideline-content-core`
**Files:**
- Create: `app/Modules/Core/Guidelines/content/reglamento-docente-tecnm.php`, `manual-lineamientos-tecnm-2015.php`, `calendario-academico-2026-2027.php`, `circular-045-2024-regularizacion-modalidades.php`, `aviso-privacidad-tecnm-2026.php`, `lgpdppso-2025.php`, `lineamiento-edd-2026.php`, `criterios-compactacion-plazas-tecnm.php`, `reglamento-estudiantes-tecnm.php`
- Test: `tests/Unit/Core/GuidelineResolutionsTest.php`
- Crear antes un issue de seguimiento «Tope de materias distintas por docente: ¿3, 4 o 5?» (`gh issue create`, etiquetas `type:task, release:r1, module:core, priority:p2`); su número va en `issue:` de la aplicación de C6.

**Interfaces:** Consumes: Task 10. Produces: los ids de artículo que usan el `ConflictRuleCatalog` y la pantalla: `reglamento-docente-tecnm#art-147` (candado de HC-08), `reglamento-docente-tecnm#art-155` y `#art-156` (candado de HC-24: `ConflictRuleLock.guidelineArticle` guarda un solo id, así que el candado de HC-24 apunta a `#art-156` y `#art-155` lleva la misma aplicación; ver Discrepancias).

Qué lleva cada documento (campos de `doc` copiados de `normativa-result.json`; `verified_on` = `2026-12-14`; `evidence` = `doc.vigencia_evidence` acortada a un párrafo):
- `reglamento-docente-tecnm`: oficial, `validity` `probable`, `date` «14 febrero 2008 (PDF modificado en 2019)», departamentos `['Recursos Humanos','Subdirección Académica']`. Artículos curados a mano a partir de `digest.articles` y `texto.txt` (los combinados del digest se dividen para que cada artículo tenga su ancla): `art. 13`, `art. 14`, `art. 17`, `art. 140`, `art. 143`, `art. 144`, `art. 145 y 146` (ancla `art-145-y-146`), `art. 147`, `art. 148`, `art. 149`, `art. 154`, `art. 155`, `art. 156`, `art. 157`, `art. 10 fr. X y art. 11 fr. XIII` y los demás del digest como «no cubierto» o «cumple» según su `audit` confirmado por `verify`.
- `manual-lineamientos-tecnm-2015`: oficial, `probable`, departamentos `['Servicios Escolares','Subdirección Académica']`; los 53 artículos del digest con el criterio de 10c (esta es la fuente de todo lo sustituido).
- `calendario-academico-2026-2027`: oficial, `confirmed`.
- `circular-045-2024-regularizacion-modalidades`: oficial, `probable`.
- `aviso-privacidad-tecnm-2026` y `lgpdppso-2025`: oficiales, `confirmed`.
- `lineamiento-edd-2026`, `criterios-compactacion-plazas-tecnm`, `reglamento-estudiantes-tecnm`: según su `doc`.

Resoluciones (cada una con su veredicto y reglas; `decided_on` `2026-12-14` salvo A1):
| Id | Artículo (id) | Aplicación (`rules`, veredicto) | Texto de `decision` / explicación llana |
|---|---|---|---|
| A1 | `reglamento-docente-tecnm#art-147` | `['HC-08','PL-01','SEL-05']`, `ApprovedException`, `decided_on` `2026-11-26` | «Excepción aprobada por el ITCJ: Nexus avisa y deja pasar la banda de ±2 h con oficio de conformidad del docente. El registro del oficio en Nexus es tarea pendiente.» |
| A2 | `reglamento-docente-tecnm#art-147` | `['PL-04','SEL-05']`, `Complies` (tras 11a; antes, `ToReview` con issue de 11a) | «Solo la plaza de asignatura pasa a honorarios, tras N horas sobre su nombramiento (parámetro, de fábrica 2); a un docente de carrera que se pasa de su banda Nexus le pide oficio de conformidad.» |
| A3 | `reglamento-docente-tecnm#art-13` y `#art-155` | `['PL-05']`, `Complies` (tras 11b) | «Una plaza de asignatura de más de 19 h se acepta pero se avisa en la ficha y al importar.» |
| A4 | `reglamento-docente-tecnm#art-157` | `['PS-01','PS-03','MS2','HC-04']`, `ApprovedException` | «Excepción por convenio institucional: Nexus usa el sábado en EAD y en los campus que lo traen en sus días.» |
| A5 | `circular-045-2024-regularizacion-modalidades#circular-m00-045-2024-tabla-de-criterios` | `['MS7']`, `ApprovedException` | «Se confirma MS7: «mixta» del SII se trata como EAD. Excepción documentada, a revisar en la fase 10.» |
| A6 | `calendario-academico-2026-2027#agosto-diciembre-2026-inicio-y-fin-de-clases` y `#enero-junio-2027-inicio-de-clases` y `#enero-junio-2027-fin-de-clases` | `['TP-01','TP-03']`, `Complies` (tras 11c) | «Los periodos del ciclo 2026-2027 usan las fechas oficiales; las fechas fijas por sufijo son respaldo de los años sin calendario.» |
| A7 | `aviso-privacidad-tecnm-2026#seccion-2-finalidades-identificacion-con-fotografia` | `['AC-22','CO-03','CO-06','CO-10']`, `ApprovedException` | «La foto se queda en la ficha y en el organigrama: es parte de la finalidad de identificación (decisión confirmada).» |
| C6 | `reglamento-docente-tecnm#art-155` y `#art-156` | `['HC-24']`, `ToReview`, `issue` = el creado arriba | «HC-24 avisa con tope de 3 materias distintas en lo que se llega a una conclusión; la jefa del usuario habló de 4 o 5.» |
Nota de orden: si 10b se mezcla antes que 11a–11c, A2, A3 y A6 entran como `ToReview` con el issue de la tarea 11 correspondiente y 11a, 11b y 11c cambian su veredicto a `Complies` en su propio PR (una línea de contenido cada una). Si 11a–11c ya están mezcladas, entran como `Complies`.

- [ ] **Paso 1: pruebas que fallan** en `tests/Unit/Core/GuidelineResolutionsTest.php` (el nombre de cada `it` cita la resolución):
  - `it('A1: el art. 147 registra la excepción aprobada por el ITCJ del 26 de noviembre para HC-08')`: `article('reglamento-docente-tecnm#art-147')` tiene una aplicación con `rules` que contiene `'HC-08'`, `verdict` `ApprovedException`, `decidedOn` `'2026-11-26'`.
  - `it('A2: el art. 147 liga PL-04 y SEL-05 al honorario solo de asignatura')`: aplicación con `PL-04` y `SEL-05`, y su `explanation` contiene `'asignatura'` y no contiene `'carrera ... honorarios'` (assert `not->toContain('honorarios por autorizar')`).
  - `it('A3: los arts. 13 y 155 ligan PL-05 y avisan sin bloquear')`: ambos artículos contienen `PL-05`.
  - `it('A4: el art. 157 registra la excepción por convenio para el sábado')`: `rules` contiene `PS-01` y `MS2`, `ApprovedException`.
  - `it('A5: la circular M00/045/2024 registra MS7 como excepción documentada a revisar en la fase 10')`: `MS7`, `ApprovedException`, `decision` contiene `'fase 10'`.
  - `it('A6: el calendario 2026-2027 liga TP-01 y TP-03 y cita 24 de agosto, 25 de enero y 28 de mayo')`: las tres citas (`quote`) contienen `'24 de agosto'`, `'25 de enero'` y `'28 de mayo'`.
  - `it('A7: el aviso de privacidad registra la foto como finalidad de identificación')`: `AC-22` y `CO-03` en `rules`, `ApprovedException`.
  - `it('C6: los arts. 155 y 156 quedan por revisar con su issue para HC-24')`: `verdict` `ToReview` y `issue` entero positivo en ambos.
  - `it('el reglamento docente es oficial, de vigencia probable y verificado el 14 de diciembre de 2026')`: `official` true, `validity` `Probable`, `verifiedOn` `'2026-12-14'`.
  - `it('el art. 147 es citable como candado: documento oficial y no sustituido')`: `GuidelineCatalog::documentOf('reglamento-docente-tecnm#art-147')->validity->isCitable()` verdadero.
- [ ] **Paso 2:** `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction --filter=GuidelineResolutionsTest` → FAIL.
- [ ] **Paso 3:** escribir los nueve archivos de contenido (formato de 10). `quote`: se toma de `digest.articles[].excerpt` y, si pasa de 500 caracteres, se recorta en el último punto o espacio anterior y se añade «…»; el resumen llano sale de `audit.items[].explanation_for_users`. Verificar cada cita contra `/home/pc/nexus-normativa/<slug>/texto.txt`.
- [ ] **Paso 4:** misma prueba → PASS; `tests/Unit/Core/GuidelineCatalogLoaderTest.php` sigue en PASS; Pint.
- [ ] **Paso 5:** commit `feat(core): add guideline content for the teaching, calendar and privacy documents`.

Tamaño estimado: ~700 líneas netas (630 de contenido y 70 de pruebas); contenido, no lógica.

#### Task 10c1, 10c2, 10c3: el resto de los documentos, generado con script y revisado
**Fila del plan:** 1.187, 1.188, 1.189 · **Ramas:** `feature/<issue>-guideline-content-faculty`, `…-students`, `…-rest`
**Reparto de los 49 documentos restantes:**
- 10c1 (personal y carga): `promocion-docente-2026`, `reglamento-no-docente-tecnm`, `codigo-conducta-tecnm`, `tecnm-ac-po-005-actualizacion-docente`, `lineamiento-academias-2010`, `lineamiento-comite-academico-2010`, `lineamiento-tutorias-2010`, `lineamiento-actividades-complementarias-2010`, `manual-organizacion-tecnm`, `manual-procedimientos-tecnm`, `itcj-organigrama-2026-03`, `normativo-academico-administrativo-2007` (sustituido).
- 10c2 (alumnos, planes y calendario): `tecnm-ac-po-001-inscripcion`, `tecnm-ac-po-002-reinscripcion`, `tecnm-ac-po-003-gestion-del-curso`, `tecnm-ac-po-008-certificado-estudios`, `especialidades-tecnm-ac-po-007`, `circulares-actualizaciones-curriculares`, `lineamiento-educacion-distancia-cap16` (copia no oficial: `official` false), `modelo-educativo-tecnm-2024`, `procedimiento-equivalencia-estudios-m00-pr-058`, `procedimiento-revalidacion-estudios-m00-pr-038`, `plan-isic-2010-registro-profesiones`, los sustituidos `lineamiento-traslado-estudiantil-2010`, `lineamiento-convalidacion-estudios-2010`, `lineamiento-movilidad-estudiantil-2010`, `lineamiento-equivalencia-estudios-2010`, `lineamiento-evaluacion-acreditacion-2010`, `lineamiento-cursos-verano-2010`, `lineamientos-2010-circular`.
- 10c3 (servicio social, residencia, titulación y marco legal): `tecnm-ac-po-004-residencia-profesional`, `tecnm-ac-po-006-acto-protocolario-titulacion`, `tecnm-vi-po-001-visitas-empresas`, `tecnm-vi-po-002-servicio-social`, `tecnm-vi-po-003-cultural-deportiva`, `requisitos-titulacion-tecnm`, `titulo-cedula-tecnm` (vigencia dudosa), `lineamiento-residencia-profesional-2010`, `lineamiento-titulacion-integral-2010`, `lineamiento-salida-lateral-2010`, `servicio-social-lineamiento-2009-2010` (sustituido), `reglamento-servicio-social-1981`, `ley-general-educacion-superior`, `ley-reglamentaria-art5-profesiones`, `decreto-creacion-tecnm-2014`, `acuerdo-17-11-17-sep-rvoe`, `acuerdo-279-sep-2000` (sustituido por `acuerdo-17-11-17-sep-rvoe`), `acuerdo-20-10-22-opciones-educativas-superior`, `acuerdo-04-03-24-modifica-20-10-22`.

**Files:**
- Create: `app/Modules/Core/Guidelines/content/<slug>.php` de cada documento de su grupo
- Create (fuera del repo, en el scratchpad, no se versiona): `/tmp/claude-1000/s/428574580377/scratchpad/gen-guidelines.py`
- Test: `tests/Unit/Core/GuidelineCatalogInvariantsTest.php` (se crea en 10c1 y se amplía en 10c2 y 10c3 solo si hace falta; las pruebas recorren todo el catálogo, así que valen para cada PR)

**Algoritmo del script** (se ejecuta con `python3 -I`, una vez por grupo, y escribe los `.php`; el implementador revisa a mano el resultado):
1. Para cada `results[i]` del grupo arma el documento con las llaves de `doc`: `validity` = `GuidelineValidity::fromResearch(doc.vigencia)`, `departments` = `GuidelineAreas::normalize(doc.department_itcj)` (si `department_itcj` es lista, la une), `superseded_by` = `doc.superseded_by` quitando el sufijo « (cap. 11)», `verified_on` `2026-12-14`.
2. Veredicto final de cada artículo del `audit`: el de `verify.verdicts[]` si su `ref` aparece con `confirmed: true` (campo `final_verdict`), si aparece con `confirmed: false` el `final_verdict` también (la verificación lo corrigió), y si no aparece el del `audit`. Mapa a `GuidelineVerdict`: `cumple → Complies`; `no_cubierto`, `no_aplica → NotCovered`; `parcial` o `contradice` que sigan así tras `verify` → se resuelven con el triage (paso 3).
3. Triage: cada hallazgo de `triage-result.json` se liga a artículos a mano en una tabla `triage-map.json` (id del hallazgo → lista de `slug` + `ref`, leída de su campo `sources`; el implementador la escribe porque `sources` es texto libre). Con ella: `hueco → NotCovered`, `cumple_suficiente → Complies`, `descartar →` el artículo no entra al catálogo, `contradiccion →` la resolución A1–A7 de 10b (no se vuelve a generar aquí). Un `parcial` confirmado que no aparece en ningún hallazgo del triage no debe existir: el script falla y lista los huérfanos.
4. Entran al catálogo, por documento vigente: los artículos con veredicto final `Complies` (139 en total), los ligados a un hallazgo `hueco` o `cumple_suficiente` (55) y los ya curados en 10b; el resto (`no_aplica` y `no_cubierto` sin hallazgo, unos 800) se omite para no inflar el catálogo, y la cifra omitida va en el mensaje del commit. Los documentos sustituidos entran solo con su encabezado y `articles => []`, salvo los que un hallazgo del triage cita (entran con ese artículo marcado «sustituido por»).
5. `rules` de cada aplicación = los ids que aparezcan en `audit.items[].nexus_refs` con `preg_match_all('/\b([A-Z]{1,3}-S?\d{1,3})\b/')`, deduplicados, que existan en `reglas-de-negocio.md` o en `ConflictRuleCatalog`; lo demás (rutas, `CLAUDE.md`, `ADR-…`, `AC-xx`) se descarta y queda dicho en `explanation` (`audit.items[].explanation_for_users`, y `evidence` solo si falta). Una aplicación `Complies` sin ninguna regla válida se conserva con `rules => []` y el texto; una de `NotCovered` también (es normal: son temas de R3).
6. `quote` = `digest.articles[].excerpt` recortado a ≤ 500 caracteres (paso de 10b). `title` = `topic`. `summary` = `rule_for_nexus`.
7. Escritura: `<?php return [...];` con `var_export`-style de arrays cortos, indentado a 4 espacios.

**Pruebas de invariantes** (`tests/Unit/Core/GuidelineCatalogInvariantsTest.php`; los nombres citan la invariante):
- [ ] `it('todo id de regla citado existe en reglas-de-negocio.md o en el ConflictRuleCatalog')`: extrae los ids del archivo con la expresión de arriba, une `array_keys(ConflictRuleCatalog::all())`, y para cada `GuidelineApplication` verifica `array_diff($app->rules, $known) === []`; en el mensaje de fallo lista slug, ref y el id que falta.
- [ ] `it('todo candado por lineamiento apunta a un artículo de un documento oficial y no sustituido')`: recorre `ConflictRuleCatalog::all()` con `lock?->kind === 'guideline'`; `GuidelineCatalog::article($lock->guidelineArticle)` no es null, `GuidelineCatalog::documentOf(...)->official` es true y `->validity->isCitable()` es true. Con los datos de hoy: HC-08 → `reglamento-docente-tecnm#art-147`, HC-24 → `reglamento-docente-tecnm#art-156`.
- [ ] `it('ningún artículo por revisar queda sin issue')`: todo `GuidelineApplication` con `ToReview` tiene `issue` entero positivo (el cargador ya lo exige; la prueba lo fija sobre el catálogo real y comprueba que hay al menos uno: C6).
- [ ] `it('una copia no oficial nunca pone un candado y se marca como copia')`: ningún `guidelineArticle` de candado cae en un documento con `official === false`; `lineamiento-educacion-distancia-cap16` es `official === false`.
- [ ] `it('los documentos sustituidos dicen por quién y ese documento existe y es vigente')`: `supersededBy` no es null y `GuidelineCatalog::document($slug)` existe con `validity` distinta de `Superseded` (`acuerdo-279-sep-2000` → `acuerdo-17-11-17-sep-rvoe`; los 2007-2011 → `manual-lineamientos-tecnm-2015`).
- [ ] `it('toda excepción aprobada trae fecha y decisión, y ninguna cita es de más de 500 caracteres')`.
- [ ] `it('cada documento trae vigencia verificada el 14 de diciembre de 2026 y al menos un departamento del ITCJ')`.
- [ ] `it('los slugs del catálogo son los 58 documentos descargados')`: `count(GuidelineCatalog::documents())` es 58 al cerrar 10c3 (en 10c1 y 10c2 se compara contra el subconjunto ya escrito: `->toBeGreaterThanOrEqual(...)` con el número del grupo acumulado, y 10c3 lo cambia a `toBe(58)`).
- [ ] Correr `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction --filter='Guideline'` y `tests/Arch` → PASS; Pint; commit `feat(core): add guideline content for <grupo>`.

Tamaño estimado (mayormente dato): 10c1 ~900 líneas, 10c2 ~1,300, 10c3 ~1,300; las pruebas de invariantes ~120 líneas en 10c1.

---

### Task 11: resoluciones de la auditoría que cambian código o documentos

#### Task 11a: A2, honorarios solo para plaza de asignatura, con parámetro
**Fila del plan:** 1.190 · **Rama:** `feature/<issue>-honorarios-asignatura`
**Qué cambia, con rutas (todas verificadas):**
- `app/Modules/Faculty/Enums/PositionKind.php`: añadir `public function isCareer(): bool` (`TiempoCompleto`, `TresCuartos`, `MedioTiempo`). El docente es «elegible a honorarios» si **no** tiene ninguna plaza vigente de carrera (supuesto por confirmar: lo que dijo A2 es «docentes de plaza de asignatura»; quien no tiene plaza docente sigue como PL-04 ya lo dice, todas sus horas son de honorarios).
- `app/Modules/Scheduling/Validation/State/StateTeacher.php`: nuevo argumento al final `public bool $honorariosEligible = true`. `app/Modules/Scheduling/Queries/ScheduleStateQuery.php:210`: se calcula con `$positions` (la colección que ya arma `$honorarios` en la línea 185): `! $plazas->contains(fn ($p) => $p->kind->isCareer())`. `app/Modules/Solver/Evaluation/ContractState.php:181` (foto del motor) pasa `true`: el motor no cambia.
- `app/Modules/Scheduling/Rules/TeacherHourLimit.php::of()`: el margen de honorarios sustituye al de la banda **solo** si es elegible. `$over = (int) $state->setting('staffing.hours_over_appointment_before_honorarios', 2)` (parámetro nuevo); `bandTo` sigue siendo `teaching + MARGIN` para decidir `over_band` (aviso de banda para todos); `extra` pasa a `max(0, total − (teaching + $over + $tolerance))` si `honorariosEligible` y a **0** si no lo es. Nuevo campo del arreglo devuelto: `honorarios_eligible: bool`. `honorarios_excess` (HC-22 extendida, tope de 44 h) vale 0 si no es elegible. `notice()`: si `! honorarios_eligible`, «Pasa su banda de horas frente a grupo (22 h, de 20 a 24): lleva 26 h. Pasa su banda, requiere oficio de conformidad.» (sin la palabra honorarios); `extraLabel()` gana el estado `'oficio'` → «N h extra · pasa su banda, requiere oficio de conformidad». El docstring de la clase se enmienda.
- `app/Modules/Staffing/Enums/ExtraHoursState.php`: caso nuevo `Oficio = 'oficio'` (tono `draft`, `isDecidable()` falso, como `Jefatura`). `app/Modules/Staffing/Queries/ExtraHoursStatusQuery.php`: lee `teacher_term_loads.honorarios_eligible` junto con `extra_hours` y, si es falso y hay horas extra, `new ExtraHoursStatus($hours, ExtraHoursState::Oficio)` antes de mirar la decisión; `Jefatura` conserva su prioridad.
- Migración expand en `app/Modules/Staffing/Database/Migrations/2026_12_15_000401_add_honorarios_eligible_to_teacher_term_loads.php`: `honorarios_eligible boolean not null default true` en `teacher_term_loads` (aditiva; no se borra nada). `app/Modules/Staffing/Actions/RefreshTeacherTermLoads.php:52-87`: guarda `$hours['honorarios_eligible']` y lo añade a la lista de columnas del upsert (línea 87). `app/Modules/Staffing/Models/TeacherTermLoad.php`: cast `boolean`.
- Parámetro: `app/Modules/Staffing/StaffingServiceProvider.php` junto a `staffing.extra_hours_tolerance` (línea 306): `new SettingDefinition('staffing.hours_over_appointment_before_honorarios', ...$module, label: 'Horas sobre el nombramiento antes de honorarios', help: 'Solo para docentes de plaza de asignatura: pasadas estas horas sobre su nombramiento, el exceso va a honorarios por aprobar. Un docente de carrera que se pasa de su banda no pasa a honorarios: requiere oficio de conformidad.', type: SettingType::Integer, default: 2, rules: ['min:0','max:10'], unit: 'horas')`. Enmienda la ayuda de `staffing.extra_hours_tolerance` para decir que aplica a la banda de carrera. La Task 1a (parte 01) ya trae esta llave en `parameters` de HC-08 en el `ConflictRuleCatalog`.
- Mensajes de pantalla que dicen «honorarios» a todos (a condicionar con `honorarios_eligible`; para quien no lo es dicen el texto de «oficio»):
  - `app/Modules/Staffing/Queries/TeacherSummaryQuery.php:292` («Te pasas de tus horas de nombramiento: … honorarios por autorizar») y `MyLoadQuery.php:300-340` (devuelve `extra_label`, `no_plaza`; añadir `honorarios_eligible`).
  - `app/Modules/Staffing/Views/offer/selection/finish.blade.php:56` («…quedan a consideración de tu jefe de departamento como honorarios») y `meter.blade.php:19` («Pasas tu margen por N h: honorarios por autorizar»): para un docente no elegible dicen «Pasas tu banda por N h: requiere oficio de conformidad».
  - `app/Modules/Staffing/Views/assign/notices.blade.php:12` (aviso del ranking) y la fuente de `$candidate->notices()` (en `Actions/RankGroups.php`; leer su `bandAccepted()` y el texto antes de editar).
  - `app/Modules/Staffing/Views/teacher-loads/drawer.blade.php:68-75` («Horas extra · honorarios», botón «Autorizar honorarios»): oculto si el estado es `Oficio`; `app/Modules/Staffing/Queries/TeacherLoadRow.php:147` y `TeacherLoadsBoardQuery.php:101-108` propagan el campo.
- Selección (SEL-05): `app/Modules/Staffing/Selection/` (buscar con `grep -rn "LoadBand" app/Modules/Staffing`) mantiene la banda de ±2 para todos y cambia solo el texto del aviso.
- Docs: PL-04, SEL-05 y HC-08/HC-22 se enmiendan en 11d.

**Interfaces:** Produces: `PositionKind::isCareer(): bool`; `StateTeacher::$honorariosEligible`; `TeacherHourLimit::of()` con la llave `honorarios_eligible`; `ExtraHoursState::Oficio`; parámetro `staffing.hours_over_appointment_before_honorarios` (entero 0–10, de fábrica 2). Consumes: `SettingDefinition`/`SettingType` (Core).

- [ ] **Paso 1: pruebas que fallan.**
  - En `tests/Unit/Scheduling/TeacherHourLimitTest.php`: `it('A2, PL-04: un docente de plaza de asignatura de 10 h con 13 h de clase tiene 1 h extra de honorarios y con 15 h tiene 3')` (parámetro por omisión 2: con 10 h de nombramiento el umbral es `teaching + 2 = 12`, así que 13 h dan `extra_hours` 1 y 15 h dan 3; `honorarios_eligible` true); `it('A2, PL-04: el parámetro de horas sobre el nombramiento mueve el umbral de honorarios de asignatura')` (con valor 4, 13 h → `extra_hours` 0 y `over_band` true); `it('A2, HC-08: un docente de carrera que pasa su banda no tiene horas de honorarios y su aviso pide oficio de conformidad')` (plaza TC, 22 h frente a grupo, 26 h asignadas → `honorarios_eligible` false, `extra_hours` 0, `over_band` true, `notice()` contiene `'requiere oficio de conformidad'` y no contiene `'honorarios'`); `it('A2, HC-22: el tope de 44 h con honorarios solo aplica a quien puede tener honorarios')` (TC con 40 h de plaza y 50 h de clase → `honorarios_excess` 0).
  - En `tests/Feature/Staffing/ExtraHoursDecisionTest.php`: `it('A2: un docente de carrera con horas de más queda en «oficio» y el jefe no puede autorizar honorarios')` (estado `ExtraHoursState::Oficio`, `isDecidable()` false; `DecideExtraHours` lo rechaza con la misma excepción que ya usa `Jefatura`; leer el archivo para el mensaje).
  - En `tests/Feature/Staffing/Selection/FinishMyLoadTest.php`: `it('A2, SEL-05: al terminar fuera de la banda un docente de carrera lee «requiere oficio de conformidad», no «honorarios»')`; y en `tests/Feature/Staffing/MyLoadPageTest.php` el equivalente para el docente de asignatura (conserva «honorarios por autorizar»).
  - En `tests/Feature/Staffing/` una prueba del parámetro: `it('A2: el parámetro nace en 2 horas y se edita de 0 a 10')`.
- [ ] **Paso 2:** `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction --filter='TeacherHourLimitTest|ExtraHoursDecisionTest|FinishMyLoadTest|MyLoadPageTest|HonorariosCapTest|TeacherLoadsPageTest|AdministrativePlazaTest'` → FAIL en las nuevas, las demás deben seguir en PASS.
- [ ] **Paso 3:** implementar según la lista de arriba. Algoritmo no obvio de `of()`: `$eligible = $teacher->honorariosEligible`; `$extra = $engineLimit !== null ? 0 : ($noPlaza ? $total : ($eligible ? max(0, $total - ($teaching + $over + $tolerance)) : 0))`; la banda (`band_to`, `over_band`, `limit`) no cambia para nadie. Ojo: `noPlaza` sigue teniendo todas sus horas como extra (PL-04, 1.83) y es elegible por definición.
- [ ] **Paso 4:** pruebas filtradas de arriba más `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction --processes=4 tests/Arch --filter=Staffing` → PASS; Pint; `scheduling:recompute-conflicts` no hace falta (los valores de fábrica no cambian el resultado para quien ya estaba en asignatura).
- [ ] **Paso 5:** commit `feat(staffing): limit honorarios to subject-contract teachers with a configurable threshold`. Tras mezclar, poner el veredicto de A2 en `Complies` (10b).

Tamaño estimado: ~380 líneas netas (150 de código, 60 de migración y parámetro, 170 de pruebas). Si se pasa de 400, dividir en 11a (cálculo, parámetro y migración) y 11a2 (textos y vistas).

#### Task 11b: A3, aviso en la ficha y al importar si una plaza de asignatura pasa de 19 h
**Fila del plan:** 1.191 · **Rama:** `feature/<issue>-asignatura-19-horas`
**Qué cambia:**
- `app/Modules/Faculty/Enums/PositionKind.php`: `public const int ASSIGNMENT_NOTICE_HOURS = 19;` (art. 13 y art. 155; `MAX_HOURS = 40` no cambia: sigue aceptando).
- `app/Modules/Faculty/Rules/PositionRules.php`: método público estático `exceedsAssignmentLimit(PositionKind $kind, int $hours): bool` y `assignmentLimitNotice(int $hours): string` → «Una plaza de asignatura es de 1 a 19 horas (Reglamento docente, arts. 13 y 155); esta trae {N} h. Se guarda, pero conviene confirmarla con Recursos Humanos.» No lanza `ValidationException`: `normalize()` no cambia.
- Ficha: `app/Modules/Faculty/Livewire/pages/teacher/teacher.blade.php:174-190` (renglón de cada plaza) muestra una insignia de advertencia con el aviso cuando `PositionRules::exceedsAssignmentLimit($position->kind, $position->base_hours)`; y en el modal de plaza (líneas 552-586) un texto de advertencia en vivo bajo «Horas base» cuando `$kind === 'asignatura'` y las horas pasan de 19 (la clase de la página está en `app/Modules/Faculty/Livewire/pages/teacher/teacher.php`; el cálculo va en un método de la clase, no en el Blade, CLAUDE.md §4.5).
- Importación: `app/Modules/Imports/Templates/PositionsTemplate.php::check()` (línea 101-124): tras la validación de horas, `if (PositionRules::exceedsAssignmentLimit($kind, $row['base_hours'])) { $issues = $issues->withWarning('base_hours', PositionRules::assignmentLimitNotice($row['base_hours'])); }` (`RowIssues::withWarning` existe, `app/Modules/Imports/Templates/RowIssues.php:28`). Migración del SII: `app/Modules/Imports/Sii/Steps/PositionsStep.php::hoursByKind()` (línea 134): después del bucle que suma por tipo, `if (($hours['asignatura'] ?? 0) > PositionKind::ASSIGNMENT_NOTICE_HOURS) { $incidents[] = $this->warning($ref, 'La plaza de asignatura de esta línea suma N h, más de las 19 del reglamento (arts. 13 y 155): se migra y conviene confirmarla.'); }` (el paso suma por tipo, así que el aviso es sobre la suma del renglón; sin bloqueo).
- Docs: PL-05 nueva en `reglas-de-negocio.md` (en 11d).

**Interfaces:** Produces: `PositionKind::ASSIGNMENT_NOTICE_HOURS` (19), `PositionRules::exceedsAssignmentLimit(PositionKind $kind, int $hours): bool`, `PositionRules::assignmentLimitNotice(int $hours): string`. Consumes: `RowIssues::withWarning`.

- [ ] **Paso 1: pruebas que fallan.**
  - `tests/Unit/Faculty/PositionRulesTest.php` (existe; confirmar con `ls tests/Unit/Faculty`; si no, crearlo): `it('PL-05: una plaza de asignatura de 19 h no avisa y una de 20 h sí, pero ambas se aceptan')` (`exceedsAssignmentLimit(Asignatura, 19)` false, `(Asignatura, 20)` true, `(TiempoCompleto, 40)` false; `normalize(['kind'=>'asignatura','base_hours'=>30,…])` no lanza); `it('PL-05: el aviso dice las horas y cita los arts. 13 y 155')`.
  - `tests/Feature/Faculty/` (la página de la ficha, mismo archivo que ya prueba las plazas: `grep -ln "add-position" tests/Feature/Faculty`): `it('PL-05: la ficha del docente avisa de una plaza de asignatura de más de 19 h y deja guardarla')` (aserción sobre `data-testid="position-over-19"` visible y plaza guardada).
  - `tests/Feature/Imports/` de plantilla de plazas: `it('PL-05: importar una plaza de asignatura de 30 h da un aviso en base_hours y no un error')` (`hasWarnings()` true, `hasErrors()` false).
  - `tests/Feature/Imports/Sii/PositionsStepTest.php` (existe, usa `positionsStepRun`): `it('PL-05: una línea de docentes2 con asignatura de 30 h migra la plaza con un aviso')` (`$incidents` contiene `level 'warning'` con «19»; la fila sigue en `rows`).
- [ ] **Paso 2:** `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction --filter='PositionRulesTest|PositionsStepTest|PositionsTemplate|TeacherPage'` → FAIL en las nuevas.
- [ ] **Paso 3:** implementar. Paso 4: PASS, Pint. Paso 5: commit `feat(faculty): warn when a subject-contract position exceeds 19 hours`.

Tamaño estimado: ~220 líneas netas.

#### Task 11c: A6, fechas oficiales del calendario 2026-2027
**Fila del plan:** 1.192 · **Rama:** `feature/<issue>-official-term-dates`
**Qué cambia:**
- `app/Modules/Core/Rules/TermRules.php`: constante nueva `private const OFFICIAL_DATES = ['20263' => ['2026-08-24', '2026-12-11'], '20271' => ['2027-01-25', '2027-05-28']]` con su docblock (Calendario Académico TecNM 2026-2027, `calendario-academico-2026-2027#…`; el verano 2027, 20272, no entra porque el calendario trae rangos que se traslapan y quedan «por confirmar»). `defaultDates()` (línea 76) busca primero el código completo en `OFFICIAL_DATES` y, si no está, usa las fechas por sufijo (`DATES`, que quedan como respaldo de los años sin calendario; se actualiza su docblock). `public function hasOfficialDates(string $code): bool` para que `SyncTermsFromData` y la pantalla puedan decirlo. Los dos llamadores (`app/Modules/Core/Database/Seeders/TermHistorySeeder.php:40`, `app/Modules/Core/Console/SyncTermsFromData.php:36`) no cambian.
- Periodos que ya existen con las fechas viejas (en producción y en la demo `20263` empieza el 17 de agosto): `TermRules` no los corrige. Comando opcional de una sola vez, `core:apply-official-term-dates {--dry-run}` en `app/Modules/Core/Console/ApplyOfficialTermDates.php`, que recorre `OFFICIAL_DATES`, y por cada periodo existente con fechas distintas llama a `UpdateTerm` (bitácora) y lo informa; sin `--dry-run` escribe. Es por la regla del usuario de no meter datos literales en migraciones. Se incluye aquí porque sin él TP-03 sigue calculando el periodo en curso con fechas viejas en producción (ver Discrepancias); si el usuario prefiere no correrlo, la clase queda sin usar y no estorba.
- Docs: TP-01 (en 11d).

**Interfaces:** Produces: `TermRules::defaultDates(string $code): ?array` con el valor oficial para `20263` y `20271`; `TermRules::hasOfficialDates(string $code): bool`; comando `core:apply-official-term-dates`.

- [ ] **Paso 1: pruebas que fallan** en `tests/Feature/Core/TermRulesTest.php` (usa `new TermRules`): `it('TP-01: Ago-Dic 2026 va del 24 de agosto al 11 de diciembre según el calendario oficial')` (`defaultDates('20263')` es `['2026-08-24','2026-12-11']`); `it('TP-01: Ene-Jun 2027 va del 25 de enero al 28 de mayo según el calendario oficial')` (`['2027-01-25','2027-05-28']`); `it('TP-01: sin calendario oficial queda el respaldo por sufijo')` (`defaultDates('20281')` `['2028-01-22','2028-06-05']`, `defaultDates('20272')` `['2027-06-22','2027-08-07']`, `defaultDates('20253')` `['2025-08-17','2025-12-11']`); `it('TP-01: hasOfficialDates es verdadero solo para 20263 y 20271')`. En `tests/Feature/Core/SyncTermsFromDataTest.php` (existe): `it('TP-01: un periodo nuevo 20271 se da de alta con las fechas oficiales')`. Nueva `tests/Feature/Core/ApplyOfficialTermDatesTest.php`: `it('TP-01: --dry-run informa y no escribe')` y `it('TP-01: corrige 20263 a 24 ago–11 dic con bitácora y no toca otros periodos')`.
- [ ] **Paso 2:** `docker compose exec -w /app/.worktrees/<rama> app php artisan test --no-interaction --filter='TermRulesTest|SyncTermsFromDataTest|ApplyOfficialTermDatesTest|TermHistorySeederTest|TermInProgressTest'` → FAIL en las nuevas.
- [ ] **Paso 3:** implementar. Paso 4: PASS, Pint. Paso 5: commit `feat(core): use the official 2026-2027 calendar dates for term defaults`.

Tamaño estimado: ~150 líneas netas (50 de código, 100 de pruebas).

#### Task 11d: documentación de reglas (A1–A7)
**Fila del plan:** 1.193 · **Rama:** `feature/<issue>-docs-audit-resolutions`
**Files:** Modify `docs/dominio/reglas-de-negocio.md` (todas las líneas son del archivo verificado en este worktree), `docs/dominio/lineamientos-carga-docente.md`. Sin pruebas de código: la verificación es `grep` de cada id enmendado y la prueba `GuidelineResolutionsTest` de 10b.
Enmiendas exactas (texto que se añade al final de la regla, salvo que se diga otra cosa; la marca «(confirmado el 14 de diciembre de 2026)» solo en lo que el usuario respondió, que son A1–A7 y C6):
- **HC-08** (tabla, línea 16): añadir antes de la columna de módulos: «**Excepción aprobada por el ITCJ frente al art. 147 del Reglamento docente** (decisión del 26 de noviembre de 2026, ratificada el 14 de diciembre de 2026): Nexus avisa y deja pasar la banda de ±2 h con oficio de conformidad del docente. El registro del oficio en Nexus es tarea futura (A1). **Honorarios solo de asignatura (A2, confirmado el 14 de diciembre de 2026):** el exceso se llama honorarios únicamente para el docente de plaza de asignatura, pasadas `staffing.hours_over_appointment_before_honorarios` horas (de fábrica 2, supuesto por confirmar) sobre su nombramiento; un docente de carrera que pasa su banda ve «pasa su banda, requiere oficio de conformidad», sin la palabra honorarios.»
- **PL-04** (línea 1042): al inicio del cuerpo, antes de «Textual»: «**Enmendada por A2 (confirmado el 14 de diciembre de 2026):** las horas extra y el flujo de honorarios (por autorizar, autorizadas, no autorizadas) aplican a quien no tiene plaza de carrera (plaza de asignatura, de honorarios o sin plaza docente); a un docente con plaza de carrera que pasa su banda de ±2 h solo se le pide oficio de conformidad (estado `oficio`), no hay horas de honorarios que autorizar y el tope de 44 h de HC-22 no le aplica. El umbral de asignatura es el parámetro `staffing.hours_over_appointment_before_honorarios` (de fábrica 2; supuesto por confirmar). Que quien tiene plaza de carrera y de asignatura a la vez se trate como de carrera es supuesto por confirmar.»
- **SEL-05** (línea 944): sustituir la nota inicial por «*(Tarea 1.81, enmendada por A2: al pasarse, el docente de asignatura ve «Te pasas de tus horas de nombramiento: N h extra quedan a consideración de tu jefe de departamento como honorarios»; el de carrera ve «Pasas tu banda por N h: requiere oficio de conformidad». El tope de 44 h de PL-04 se veta solo al de asignatura.)*».
- **HC-22** (línea 30): al final de «Extendida por la tarea 1.81»: «Desde A2 el tope con honorarios aplica solo a quien puede tener honorarios (sin plaza de carrera).»
- **PL-05** (regla nueva, justo después de PL-04): «**PL-05. Aviso de plaza de asignatura de más de 19 h (A3, confirmado el 14 de diciembre de 2026).** El Reglamento docente fija el nombramiento de asignatura de 1 a 19 h (arts. 13 y 155). Nexus sigue aceptando de 1 a 40 h por plaza (`PositionKind::MAX_HOURS`), porque el SII trae plazas con más; pero avisa, sin bloquear, en la ficha del docente (insignia en la plaza y texto en el formulario), al importar plazas (aviso en `base_hours`) y en la migración del SII (incidencia de aviso). Las sumas de varias plazas no se avisan. Pruebas: `tests/Unit/Faculty/PositionRulesTest.php`, `tests/Feature/Imports/Sii/PositionsStepTest.php`.»
- **TP-01** (línea 370): sustituir «Nombre sugerido del código; fechas fijas por sufijo, porque el SII no las exporta: …(supuesto por confirmar; …)» por «Nombre sugerido del código; fechas: las del **calendario oficial del TecNM 2026-2027** para `20263` (24 de agosto a 11 de diciembre de 2026) y `20271` (25 de enero a 28 de mayo de 2027) (A6, confirmado el 14 de diciembre de 2026), y para los demás códigos fechas fijas por sufijo, como respaldo, porque el SII no las exporta: 1 Ene-Jun del 22 de enero al 5 de junio, 2 Verano del 22 de junio al 7 de agosto, 3 Ago-Dic del 17 de agosto al 11 de diciembre (supuesto por confirmar; `TermRules::defaultDates`, que también usa `TermHistorySeeder`). `core:apply-official-term-dates` corrige los periodos que ya existían.»
- **PS-01** (línea 128) y **MS2** (línea 896): añadir «**Excepción por convenio institucional (A4, confirmado el 14 de diciembre de 2026):** el Reglamento docente (art. 157) fija las clases de lunes a viernes de 7:00 a 22:00 «salvo que autoridades y personal docente convengan otra cosa»; el sábado de EAD y de los campus que lo traen en sus días se documenta como ese convenio.»
- **MS7** (línea 901): cambiar «(supuesto por confirmar)» por «(confirmado el 14 de diciembre de 2026, A5; excepción documentada frente a la Circular M00/045/2024 del TecNM, que separa «mixta» de la modalidad no escolarizada; a revisar en la fase 10)».
- **AC-22** (línea 855), **CO-03** (línea 983), **CO-06** (línea 986) y **CO-10** (línea 990): una frase final común: «La foto se queda en la ficha y en el organigrama: es parte de la finalidad de identificación del aviso de privacidad del TecNM (A7, decisión confirmada el 14 de diciembre de 2026).»
- **HC-24** y la familia **RC-xx** las escribe la parte de documentación del riel, no esta tarea; esta solo cita sus ids.
- `docs/dominio/lineamientos-carga-docente.md`: añadir al pie «Resoluciones de la auditoría del 14 de diciembre de 2026» con una línea por A1–A7 y C6 y el id del artículo (`reglamento-docente-tecnm#art-147`, etc.).
- [ ] Verificación: `grep -n "A2\|A3\|A4\|A5\|A6\|A7" docs/dominio/reglas-de-negocio.md` muestra las enmiendas; commit `docs(core): record the guideline audit resolutions A1-A7`. Tamaño: ~120 líneas netas de documentación.

---

## Discrepancias

1. **Un solo id de artículo por candado, y el digest trae «art. 155 y 156» combinado.** El contrato fija `ConflictRuleLock.guidelineArticle: ?string` (un id) y el spec (C6) dice «arts. 155 y 156». Resolución propuesta en 10b: separar los artículos en el catálogo (`#art-155`, `#art-156`), el candado de HC-24 apunta a `#art-156` y ambos llevan la aplicación de HC-24. Lo mismo para «art. 154 y 157», «art. 145 y 146» (el digest los combina; el catálogo curado separa los que lleva un candado o una resolución). Falta que la parte 01 use `reglamento-docente-tecnm#art-156` en el candado de HC-24.
2. **Contrato incompleto para la prueba del candado:** `GuidelineCatalog::article()` devuelve solo el artículo y el candado necesita saber si su documento es oficial y vigente. Añadí `GuidelineCatalog::documentOf(string $articleId): ?GuidelineDocument` y `articlesForRule(string $ruleId)` (la pestaña Choques vuelve al artículo desde su regla). Las partes de pantalla deben usarlos y no recorrer `documents()`. También añadí `GuidelineAreas` (vocabulario de departamentos) y los campos de `GuidelineApplication` (`rules`, `explanation`, `verdict`, `decidedOn`, `decision`, `issue`), que el contrato no define.
3. **Los `nexus_refs` de la auditoría no son ids de regla.** Mezclan rutas, `CLAUDE.md §4`, `ADR-…` y comodines (`AC-xx`); no se pueden volcar tal cual a `rules` sin que falle la invariante del spec (§6.2). El script los filtra con regex y deja el resto en `explanation`. Además, `triage-result.json` liga sus hallazgos a documentos solo por texto libre (`sources`), así que hay que escribir una tabla `triage-map.json` a mano (paso 3 de 10c). Es la parte más manual de la tarea.
4. **El triage solo cubre 72 hallazgos; la auditoría confirmó 109 parciales.** 63 parciales pasaron a `no_aplica` y 62 a `no_cubierto` tras `verify` (`parcial → …`), así que el script debe usar `final_verdict` de `verify` y no el del `audit`. Los 109 que siguen `parcial` están cubiertos por los 72 hallazgos del triage (38 huecos, 17 «cumple suficiente», 11 descartes, 6 contradicciones); si algún `parcial` confirmado queda sin hallazgo el script falla a propósito. Cifras del spec (§8: «1 contradice y 109 parcial») coinciden con `verify`.
5. **A2 deja una ambigüedad de dominio que el spec no resuelve:** ¿qué pasa con quien tiene plaza de carrera y de asignatura a la vez, y con quien no tiene plaza docente (PL-04 ya dice que todas sus horas son de honorarios, tarea 1.83)? Implementé «elegible a honorarios = sin plaza de carrera vigente» (supuesto por confirmar, anotado en PL-04). Además, hoy `staffing.extra_hours_tolerance` (HC-08) suma a la banda de todos; con A2 sigue valiendo para todos pero el umbral de honorarios de asignatura es el parámetro nuevo. (Ya resuelto: la Task 1a lista `staffing.hours_over_appointment_before_honorarios` en `parameters` de HC-08.) Su prueba de «todo parámetro existe como `SettingDefinition`» lo exigirá.
6. **A6 no cubre los periodos ya creados.** El spec dice «usar el calendario oficial para el ciclo 2026-2027» en `TermRules`, pero `defaultDates()` solo se usa al crear periodos (`TermHistorySeeder`, `SyncTermsFromData`); los de producción y de la demo (p. ej. `20263`, hoy en curso) conservan 17 ago–11 dic y TP-03 sigue calculándose con ellos. Añadí en 11c el comando `core:apply-official-term-dates` (sin datos en migraciones, con `--dry-run` y bitácora); si no se quiere, quitarlo de la tarea.
7. **A1 pide una «tarea nueva: registrar en Nexus el oficio de conformidad»** que no está en ninguna parte del plan que me tocó. Aquí solo se documenta como pendiente (texto de HC-08 y de la aplicación en el catálogo). Falta que el coordinador cree su fila y su issue (A1 también cita «oficio pendiente» en `TeacherHourLimit::notice()`, que se queda igual).
8. **Orden entre 10b y 11a–11c:** 10b escribe veredictos «cumple» para A2, A3 y A6 que solo son verdad cuando 11a–11c están mezcladas; la nota de 10b prevé las dos órdenes. Recomiendo mezclar 11a–11c antes que 10b.
9. **Cifras del catálogo:** con el criterio de 10c entran ~200 artículos (139 «cumple» + 55 de huecos y cumple suficiente + los curados) de los 1,024 del digest; no entran los `no_aplica` ni los `no_cubierto` sin hallazgo. El spec §6.5 dice «los demás hallazgos entran como no cubierto o cumple», lo que se cumple; pero la pestaña no mostrará ~800 artículos del digest. Si el usuario los quiere todos, el script lo permite quitando el filtro del paso 4 (el catálogo pasaría de ~5,000 a ~15,000 líneas).
10. **`reglas-de-negocio.md` ya dice «supuesto por confirmar» en MS7** y su ficha de diseño usa «(confirmado el …)» solo para respuestas del usuario; las enmiendas de 11d lo respetan (solo A1–A7 y C6 llevan «confirmado el 14 de diciembre de 2026»; lo demás, «supuesto por confirmar»).

11. **Numeración de filas del plan:** (resuelta; ver `00-contract.md`: 1.185 a 1.193 se quedan como están y la Task 9 usa 1.194.)

---

