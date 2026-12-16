# Choques configurables y lineamientos del TecNM — diseño

Fecha: 14 de diciembre de 2026 · Riel padre: `riel/choques-lineamientos` (sale de `develop` 1075ddc6 y entra a `develop` al terminar) · Sesión nexus-4.

## 1. Intención

El usuario quiere controlar desde una sola pantalla las reglas con que Nexus y el motor arman la carga. Hoy no recuerda bien cuáles existen, y algunos departamentos aceptan ciertos choques que Nexus les marca. Además, quiere que el sistema nunca contradiga los lineamientos del TecNM. Para eso, una segunda pestaña explica, por departamento, qué lineamiento respalda cada comportamiento de Nexus, y una auditoría encuentra lo que hoy los contradice.

Entregables:

1. Pestaña **«Choques»**: el catálogo completo de choques, con su estado (Bloquea, Avisa o Apagado), sus parámetros, las excepciones por departamento y su origen (lineamiento, decisión del ITCJ o supuesto).
2. Pestaña **«Lineamientos»**: los documentos normativos vigentes por departamento del ITCJ, con sus artículos y la explicación de cómo los aplica Nexus, ligados a los ids de las reglas.
3. **Auditoría**: la lista de funciones de Nexus que contradicen o cumplen solo en parte un lineamiento. El usuario resuelve cada caso (L4).

## 2. Decisiones del usuario (14 de diciembre de 2026, todas confirmadas)

| Id | Decisión |
|---|---|
| C1 | La configuración es global y admite una **excepción por departamento**. |
| C2 | De momento **solo el admin** edita. |
| C3 | Cada choque tiene tres estados: **Bloquea** (duro: el motor nunca lo comete e impide cerrar), **Avisa** (se muestra, no bloquea, y el motor lo evita como blando) y **Apagado** (ni se calcula ni se muestra). Además, sus números se pueden editar. |
| C4 | **Candados**: los choques físicos (HC-01 docente en dos lugares, HC-02 salón doble) y los que respalda un lineamiento oficial nunca se apagan. Se muestran con candado y con su artículo. |
| C5 | Si un choque involucra grupos de dos departamentos con configuración distinta, **manda la más estricta**. La excepción de un departamento solo vale cuando el choque queda entre grupos suyos. |
| C6 | Se agrega el choque nuevo **«docente con más de 3 materias distintas»** (Reglamento docente, art. 156), con candado por lineamiento y **en Avisa** «en lo que se llega a una conclusión». Su jefa le dijo que quizá el tope es de 4 o 5: queda como pregunta abierta para la auditoría. |
| C7 | HC-03 (alumno tipo) y HC-12 (horas semanales) **arrancan en Avisa**. Esto reemplaza el parámetro `scheduling.closing_waives_planned_conflicts`. |
| C8 | HC-04 (ventana de la modalidad) y HC-13 (grupo ofertable) **llevan interruptor** como las demás. Los choques que ya existen deben quedar **parametrizados**, para poder cambiar sus números «por si acaso». |
| C9 | Un cambio aplica **solo a las cargas no publicadas**. Una carga publicada se queda con la configuración con que se publicó. |
| C10 | HC-24 aplica a los docentes de **asignatura y de carrera** (arts. 155 y 156; los dos fijan el tope de 3). No aplica a honorarios, plazas administrativas ni a quien no tiene plaza docente. |
| C11 | HC-24 cuenta las materias diferentes **por clave TecNM**: varios grupos de la misma materia, o la misma clave en dos planes, cuentan una vez. Las materias que no suman a la carga horaria (`counts_teacher_hours = false`, PL-02) no cuentan. |
| C12 | Una carga publicada que se **reabre o entra a re-análisis toma la configuración vigente**. Al publicarse otra vez se congela la nueva. |
| C13 | Con HC-04 en Avisa o Apagado, el motor y el editor pueden salirse de la ventana de la modalidad, pero **nunca de 7:00 a 22:00 de lunes a viernes** (Reglamento docente, art. 157). Una modalidad cuya propia ventana trae sábado (EAD) lo conserva. |
| M1 | Maquetas: en las dos pestañas se eligió **B, maestro-detalle** (galería https://claude.ai/artifact/L1Gy1PibF6DthSaWkjhaLD; HTML en `.impeccable/mocks/reglas/b/`). |
| L1 | Fuentes: las oficiales, más copias publicadas por otro tecnológico marcadas «copia no oficial, vigencia por confirmar». Una copia nunca pone un candado. |
| L2 | De momento **solo el admin** lee la pestaña de lineamientos. |
| L3 | El contenido lo mantenemos nosotros **en el código**, ligado a los ids de las reglas. No hay editor para el admin. |
| L4 | Las contradicciones de la auditoría se resuelven **caso por caso** con el usuario: ajustar Nexus, registrar una excepción aprobada o descartarla. |
| L5 | Los lineamientos deben estar **actualizados a su versión vigente**, porque «van a regir todo el sistema». |

## 3. Metas, no-metas y anti-metas

**Metas**
- Una sola fuente de verdad de los choques: un catálogo en código con su estado y sus parámetros guardados en base. La leen el validador, el tablero, el editor, la asignación, la selección, la heurística PHP y CP-SAT.
- Cambiar un choque se refleja sin despliegue: en el tablero (recálculo) y en la siguiente corrida del motor.
- Cada comportamiento con respaldo normativo cita su artículo, y la pestaña de lineamientos lo explica en lenguaje llano.

**No-metas**
- Crear choques de lógica nueva desde la pantalla. Un choque nuevo se programa: entra al catálogo por código, como HC-24.
- Que los departamentos editen sus excepciones. Las pone el admin (C2).
- Parámetros distintos por departamento. Las excepciones son solo de estado (supuesto por confirmar, ver §9).
- Un editor de lineamientos en la interfaz (L3).

**Anti-metas** (fracasaría aunque funcione)
- Que la pantalla diga «Apagado» y alguna ruta lo siga aplicando, o al revés. Esto aplica a las listas cableadas de §5.4, a `RoomSuggestionQuery`, a la selección y al motor Python.
- Que una regla con candado se pueda saltar por otra vía.
- Citar como vigente un lineamiento sustituido, o citar una copia no oficial como oficial.
- Cambiar los choques de una carga ya publicada (C9).

## 4. Restricciones

- Arquitectura (CLAUDE.md §4):
  - Las escrituras van por Actions con bitácora.
  - La lectura sale de Queries.
  - Octane: el estado de la configuración es un objeto inmutable por petición o job (`scoped`), nunca un singleton.
  - Nada de `if ($modality->code === ...)`.
  - Mapa de dependencias: Core ← Academic ← … ← Scheduling ← Solver ← Staffing.
- La base de datos impone por su cuenta varios choques:
  - HC-01 y HC-02 como exclusiones gist en `group_sessions`. Por eso el candado de C4 coincide con lo que la base ya impone.
  - HC-07 con un trigger en `group_quotas` (`Scheduling/Database/Migrations/2026_11_10_000003_create_group_quotas_table.php:28-50`). Para que HC-07 pueda estar en Avisa o Apagado, o tener sobrecupo, ese trigger se retira con expand/contract (§5.4).
- Contrato del motor:
  - `SolverInput` hereda de `ContractModel` con `extra="ignore"` (`services/solver/app/contract/input.py:243`). Solo `SoftWeights` es estricto.
  - La versión de contrato debe coincidir exacta en los dos lados (`input.py:43-48`, `Solver/Contract/SolverInput.php:49`). Por eso Python debe aceptar la v1 y la v2 **antes** de que PHP mande la v2: primero se despliega Python y luego PHP.
  - `objective.py:198,208,424` usa `data.active()`, que hoy significa «está en `hard_rules`». Con estados, la exclusividad y los términos que dependen de HC-01 y HC-03 deben leer «está en Bloquea».
- No hay esquemas por módulo todavía: `search_path` es `public` (`config/database.php:98`). El traslado de ADR-0022 está pendiente (tarea 11.2.60). Las tablas nuevas van en `public`.
- No hay datos literales en migraciones. Los valores de fábrica viven en el catálogo de código y la base solo guarda lo que el admin cambió.
- Los PDF de los lineamientos no entran al repositorio. Viven en `~/nexus-normativa/<slug>/`, con `FUENTE.txt` y `SHA256SUMS`, y la pantalla enlaza la URL oficial.
- Pruebas: TDD con Pest 5. Cada regla tiene una prueba que la nombra. Toda pantalla lleva su prueba negativa de alcance. Las pruebas filtradas se corren en local y la suite completa en el CI del PR.

## 5. Diseño: «Choques»

### 5.1 Catálogo en código

El catálogo, el modelo y la lectura viven en **Core**, porque los consumen AcademicLoad (a la izquierda de Scheduling), Scheduling, Solver y Staffing. Las clases `Constraint` siguen en Scheduling. `App\Modules\Core\Rules\Conflicts\ConflictRuleCatalog` enlista cada choque como un `ConflictRuleDefinition` inmutable. Cada definición lleva:

- `id`: HC-xx o SC-xx.
- `label` y `summary`: textos de la interfaz, unificados con los de «Parámetros». Por ejemplo, SC-01 hoy se llama «Materias del semestre en horas consecutivas».
- `family`: Docentes, Salones, Grupos y alumno tipo, o Estructura de la carga (cuatro familias, como en la maqueta B elegida; las SC se reparten entre ellas, R1 del plan).
- `appliesTo`: editor, tablero, asignación, selección o motor. Es informativo, para la pantalla.
- `allowedStates` y `defaultState`.
- `lock`: `null`, `Physical`, o `Guideline(<id del artículo>)`.
- `parameters`: las llaves de `SettingDefinition` que la gobiernan.
- `origin`: Lineamiento (id), Decisión del ITCJ (fecha) o Supuesto.

Estado inicial (los valores de fábrica reproducen el comportamiento de hoy, salvo C7):

| Regla | Estados permitidos | De fábrica | Candado | Parámetros (los nuevos van en cursiva) |
|---|---|---|---|---|
| HC-01 Empalme de docente | Bloquea | Bloquea | Físico | — |
| HC-02 Empalme de salón | Bloquea | Bloquea | Físico | — |
| HC-03 Alumno tipo | B/A/O | **Avisa** (C7) | — | *solo grupos únicos de su materia* (sí), *incluye paquetes de primer semestre* (sí) |
| HC-04 Ventana de la modalidad | B/A/O | Bloquea | — | `day_start`, `day_end`, `days`, `block_minutes` del perfil de cada modalidad (se editan aquí con `UpdateModality`). En Avisa u Off, el límite exterior es 7:00–22:00 lun–vie (art. 157, C13), o la ventana propia si trae sábado |
| HC-05 Capacidad del salón | B/A/O | Bloquea | — | *sobrecupo permitido (%)* = 0 |
| HC-06 Laboratorio | B/A/O | Bloquea | — | *tipos de espacio que cuentan* = laboratorio, taller y sala de cómputo |
| HC-07 Cupos contra capacidad | B/A/O | Bloquea | — | *sobrecupo permitido (%)* = 0 |
| HC-08 Horas del docente | B/A | Avisa (decisión del 26 nov) | Lineamiento (art. 147) | la banda ±2 se lee del lineamiento y no se edita; `staffing.extra_hours_tolerance`, `staffing.honorarios_max_hours` |
| HC-09 Disponibilidad del docente | B/A/O | Bloquea | — | — |
| HC-10 Salón de otro departamento | B/A/O | Bloquea | — | — |
| HC-11 Salón bloqueado | B/A/O | Bloquea | — | — |
| HC-12 Horas semanales del grupo | B/A/O | **Avisa** (C7) | — | `scheduling.weekly_hours_tolerance` y la tolerancia por modalidad |
| HC-13 Grupo ofertable | B/A/O | Bloquea | — | — |
| HC-22 Tope de horas con plaza administrativa u honorarios | B/A/O | Bloquea | — | `staffing.administrative_max_hours` (42), `staffing.max_hours_with_honorarios` (44) |
| HC-23 Salones distintos | A/O | Avisa | — | *salones distintos permitidos por grupo* = 1 |
| **HC-24** Materias distintas del docente (nueva) | B/A | **Avisa** (C6) | Lineamiento (arts. 155 y 156) | el tope de 3 se lee del lineamiento (pregunta abierta: 4 o 5). Solo asignatura y carrera (C10), por clave TecNM y sin las materias que no suman horas (C11). El motor no asigna docentes, así que solo la reporta |
| SC-01 a SC-08 | A/O | Avisa con su peso | — | peso (`solver.soft_weights`, de 0 a 100) |
| SC-09 Traslado entre campus | A/O | Avisa | — | peso, `staffing.min_campus_travel_minutes` |

Las reglas de proceso (HC-14 a HC-21) no son choques. Se ven en una sección plegada, «Otras reglas (no configurables)», de solo lectura, con su descripción, para cumplir el «no me acuerdo cuáles son». Los umbrales que siguen en código (SEL-03 +10 lugares, SV-01 20 min y HC-21 con 3 caracteres y 10 resultados) se ven ahí mismo como «vive en el código».

Para las reglas SC, «Apagado» equivale a peso 0. La pantalla escribe el peso y no guarda un estado aparte, así que `solver.soft_weights` sigue siendo la fuente.

### 5.2 Persistencia

La tabla nueva `rule_settings` va en `public`, porque aún no hay esquemas por módulo (§4). Su modelo es `Core\Models\RuleSetting`. Columnas:

| Columna | Tipo |
|---|---|
| `id` | uuid v7 |
| `rule` | varchar(8) |
| `department_id` | uuid null, FK al departamento académico; nulo = base global |
| `state` | varchar: `blocks`, `warns` u `off`; enum `RuleState` |
| `reason` | text, obligatorio; va a la bitácora |
| `updated_by` | uuid |
| marcas de tiempo | `timestamptz` |

Reglas de la tabla:
- Índice único `(rule, department_id) NULLS NOT DISTINCT`.
- Una fila existe solo si alguien cambió algo. «Volver a lo de fábrica» la borra con bitácora, como `ResetSetting`.

Parámetros:
- Siguen en `settings` (`SettingRegistry`).
- Los nuevos se declaran como `SettingDefinition` con el permiso `core.rule.update`. Así no hay dos sistemas de parámetros.

Actions en Core, con transacción, `lockForUpdate`, bitácora y el evento `RuleSettingsChanged` después del commit:
- `SetRuleState(rule, ?department, state, reason)`: rechaza un estado que la regla no admite o que rompe su candado.
- `ResetRuleState`.
- `SetRuleParameters`: delega en `UpdateSettings` y pide motivo.

### 5.3 Resolución (lectura)

`Core\Queries\RuleConfigQuery` arma un `RuleConfig` inmutable a partir de tres fuentes: el catálogo, las filas de `rule_settings` y los parámetros. Su API:

- `stateFor(rule, departmentIds[])`. Aplica C5 con el orden Bloquea > Avisa > Apagado. La lista de departamentos es:
  - los que imparten los grupos involucrados (GD-01, `Group::TEACHING_DEPARTMENT`);
  - en las reglas de salón (HC-10, HC-11), también el **departamento dueño del salón** (S8).
  - Sin departamentos, usa la base.
- `param(key)` y `activeRules()`.
- `snapshot()`: un arreglo serializable que viaja en el contrato y se congela al publicar.

El objeto va registrado como `scoped`. Las lecturas sueltas de `ClosingWaivedRules::rules()` y `SolverSettings::fromSettings()` pasan por él.

**Configuración por carga (C9, C12).** El validador y `SyncScheduleConflicts` trabajan por periodo y modalidad, con las cargas de todos los departamentos juntas. Por eso la foto del validador (`ScheduleState`) lleva un **mapa carga → `RuleConfig`**:

- Una carga **no publicada**, o publicada y luego reabierta o en re-análisis (C12), usa la configuración viva.
- Una carga **publicada** usa la foto congelada al publicarse. `PublishLoad` vive en AcademicLoad y pide los grupos con el evento `LoadSnapshotRequested`, así que la foto de la configuración se guarda junto con el snapshot de la carga, por el mismo camino.
- Una carga publicada **antes de esta función** no tiene foto. Usa la configuración de fábrica, que reproduce el comportamiento con que se publicó, salvo HC-03 y HC-12 en Avisa, que equivale a la exención de cierre que ya tenía (S9).
- Un choque que cruza cargas con configuraciones distintas toma **la más estricta** de las involucradas, igual que C5.

El recálculo por cambio de configuración (`RuleSettingsChanged` y `SettingsUpdated` en llaves de reglas) se encola por periodo y modalidad, como hoy. `SyncScheduleConflicts` solo reabre o cierra filas de cargas que usan la configuración viva. Las publicadas conservan sus filas.

### 5.4 Quién la obedece

Efectos de cada estado:
- **Apagado**: la regla no se evalúa. Al recalcular, `SyncScheduleConflicts` resuelve los `schedule_conflicts` abiertos de esa regla en las cargas vivas.
- **Avisa**: `Violation::soft`. No impide nada: ni guardar, ni asignar, ni cerrar, ni publicar (C3).
- **Bloquea**: `Violation::hard`.

El caso doble de HC-08 se queda así: aviso para las personas y `remaining_hours` como tope del motor. HC-24 solo se reporta.

Todos estos sitios pasan a consultar `RuleConfig`:

| Grupo | Sitios |
|---|---|
| Validador y evaluadores | `ScheduleValidator` (incluida `TEACHER_RULES`), `HardRuleEvaluator`, `Solver/Evaluation/ContractState`, `ReanalysisAdvisor` |
| Editor | `SessionRules::ensureNoOverlaps`, `ScheduleEditorQuery::UNSAVEABLE` y `TOTALS`, `GroupFitQuery::TOTAL_RULES`, las ramas de Blade por regla (session-drawer, session-room, editor/conflicts, agreements/list) |
| Escrituras que hoy rechazan | `SetGroupCapacity` (HC-05, HC-07); `QuotaRules` (HC-07, HC-13); `MoveGroupToCampus` (HC-13); `AssignSessionRoom` (HC-02, HC-10, HC-11); `AcceptRoomLoan` (HC-11); `AcademicLoad/Rules/AgreementRules` (HC-07, HC-10); `ProposalAvailability` y `CareerProposalPolicy` (HC-13) |
| Staffing | `AssignTeacher`, `PickSelectionGroup::HARD_RULES`, `ProposeChangeAlternatives`, `ChooseChangeAlternative`, `StaffingBlockersQuery`, `BlockStaffingWithHardConflicts` |
| Cierre | `ClosingBlockersQuery`, `GroupClosingFlagsQuery`; `ClosingWaivedRules` se elimina porque lo cubre «Avisa» (C7) |
| Motor | `BuildSolverInput::HARD_RULES`, `ApplyPlan::INPUT_RULES` |
| Caminos paralelos | `RoomSuggestionQuery` (HC-05, HC-06, HC-11), `RoomLoanFree`, `SelectionRoomOptionsQuery` (SEL-01 a SEL-03 sobre HC-02, HC-10 y HC-11). En Apagado dejan de filtrar; en Avisa ofrecen la opción con aviso en vez de excluirla |

Una prueba de arquitectura prohíbe nuevas listas literales de ids `HC-` fuera del catálogo y de las clases `Constraint`.

**Trigger de HC-07.** Hoy rechaza en la base la suma de cupos por encima de la capacidad. Se retira con expand/contract:

1. **Release N.** El código valida HC-07 por `RuleConfig`. Una migración reemplaza el trigger por uno que solo actúa si una columna de control lo pide. Con esa forma o con otra equivalente que pase `MigrationSafetyTest`, el código viejo sigue protegido mientras conviven las dos versiones.
2. **Release N+1.** Se borra el trigger, con `#[Contract]`.

El detalle exacto queda al plan.

### 5.5 Motor (contrato v2)

`SolverInput` pasa a la versión 2 y agrega:
- `rule_states`: la base, `{HC-xx: blocks|warns|off}`.
- `department_rule_states`: `{department_id: {HC-xx: estado}}`.
- `warn_weights`: un peso por regla en Avisa.
- los parámetros nuevos ya resueltos;
- la ventana exterior de C13.

`hard_rules` se sigue mandando, derivado de lo que está en Bloquea en la base.

Despliegue: Python acepta las versiones 1 y 2 en un release previo, o en el mismo despliegue, siempre antes que PHP (§4).

Ambos motores resuelven el estado de cada instancia de restricción con C5, sobre los departamentos que imparten los grupos involucrados (más el dueño del salón en HC-10 y HC-11):
- **Bloquea**: restricción dura, igual que hoy.
- **Avisa**: penalización en un nivel lexicográfico **arriba** de las SC y **debajo** de «grupos programados». El motor prefiere acomodar un grupo con aviso antes que dejarlo sin horario, y solo comete el choque si no hay otra salida (C3, C7).
- **Apagado**: se omite.

Por motor:
- **Heurística PHP** (`Builder`, `LocalScore`): `checks` por instancia, más el costo de aviso.
- **CP-SAT**:
  - Las restricciones (HC-03, HC-06) se vuelven variables booleanas de violación con penalización.
  - Los dominios (HC-04, 05, 09, 10, 11, 12) agregan las opciones prohibidas solo cuando la regla está en Avisa para ese grupo, con su penalización. En HC-04, solo dentro del límite exterior de C13.
  - Las reglas de entrada (HC-07, 08, 13) solo se reportan.
  - `active()` pasa a significar «Bloquea» donde el objetivo dependía de que HC-01 o HC-03 estuvieran activas.
- `score.py` y `verify.py` reportan los avisos cometidos.

Un cambio de estado o de parámetro cambia el `input_hash`, así que las corridas previas quedan vencidas (SV-02). Eso es lo deseado.

### 5.6 Pantalla (opción B, maestro-detalle; M1)

La página nueva **«Reglas de la carga»** tiene la ruta `scheduling.rules` (`/reglas-de-la-carga`) y sus pestañas se eligen con `?tab=choques|lineamientos`. Va en el área Carga académica, grupo Horarios, y solo se ve con `core.rule.view` o `core.guideline.view`.

Permisos:
- Nuevos: `core.rule.view`, `core.rule.update` y `core.guideline.view`.
- De fábrica solo los tiene el admin (C2, L2).
- Se pueden dar después a otros puestos en «Puestos y permisos» (CF-01), sin cambiar código.

Pestaña Choques: sigue la maqueta `.impeccable/mocks/reglas/b/choques*.html`.
- **A la izquierda**:
  - búsqueda;
  - filtro segmentado por estado, con cifras;
  - «Solo con excepciones»;
  - la lista agrupada por familia, con la insignia de estado y el candado.
- **A la derecha**, el detalle siempre visible en escritorio:
  - estado global (segmentado) y su efecto en una línea;
  - parámetros;
  - excepciones por departamento en tabla, con «Agregar excepción» y la nota de que manda el más estricto;
  - origen, con el enlace al artículo;
  - historial.
- **Con cambios sin guardar**, el pie del panel lista los cambios y pide el motivo obligatorio.
- **Debajo de 1024 px**, el detalle se abre como drawer.
- **Al tocar una opción con candado**, un `x-modal` lo explica.
- **Hasta el final**, la sección plegada «Otras reglas (no configurables)».

Pruebas negativas de alcance: otros puestos no ven la página ni pueden llamar las Actions.

## 6. Diseño: «Lineamientos»

### 6.1 Fuentes y vigencia (L1, L5)

Una investigación encuentra y descarga los documentos vigentes del TecNM y del ITCJ a `~/nexus-normativa/<slug>/`. Para cada uno:

- Verifica la vigencia y descarta versiones más nuevas.
- Extrae el texto. Los PDF escaneados se leen con visión.
- Resume los artículos que tocan a Nexus.

Ver §8 para el estado.

### 6.2 Contenido en código (L3)

`app/Modules/Core/Guidelines/` contiene un catálogo de documentos (`GuidelineDocument`). Cada documento lleva:

- slug, título y emisor;
- URL oficial o de la copia;
- oficial o copia no oficial;
- fecha y versión;
- estado de vigencia con su evidencia y fecha de verificación;
- departamentos del ITCJ.

Cada documento tiene sus artículos (`GuidelineArticle`), con su referencia, una cita breve y un resumen en lenguaje llano.

Cada artículo tiene sus aplicaciones (`GuidelineApplication`), con los ids de las reglas o funciones de Nexus, la explicación «por qué Nexus funciona así» y un veredicto:
- cumple;
- excepción aprobada (fecha y decisión);
- no cubierto aún;
- por revisar.

Pruebas que amarran el catálogo:
- Todo id de regla citado existe en `reglas-de-negocio.md` o en el `ConflictRuleCatalog`.
- Todo candado `Guideline(x)` del `ConflictRuleCatalog` apunta a un artículo de un documento **oficial** y **no sustituido**: vigencia confirmada o probable (L1, S10). La vigencia probable se muestra como tal en la pantalla.
- Ningún artículo queda «por revisar» sin su issue.

### 6.3 Pantalla

Es la pestaña «Lineamientos» de la misma página, opción B (maestro-detalle, M1). Sigue `.impeccable/mocks/reglas/b/lineamientos*.html`.

- **A la izquierda**:
  - búsqueda;
  - filtro segmentado por vigencia (todos, vigentes, por confirmar, sustituidos);
  - los documentos agrupados por departamento del ITCJ, con las insignias «Oficial» o «Copia no oficial · vigencia por confirmar» y su vigencia.
- **A la derecha**:
  - el documento, con emisor, fecha y versión, fuente y vigencia;
  - sus artículos plegables, con su veredicto;
  - cada artículo abierto responde «¿Por qué Nexus…?», con «Así lo aplica Nexus» y los chips de reglas que llevan a la pestaña Choques.
- **Enlace de regreso**: la pestaña Choques vuelve a cada artículo desde su candado y su origen.
- **Documentos sustituidos**: se muestran con «Sustituido por…», para dejar a la vista de dónde viene una regla vieja.

### 6.4 Auditoría (L4)

Los hallazgos `contradice` y `parcial` ya verificados se llevan al usuario caso por caso, con AskUserQuestion. Cada respuesta se convierte en una de tres cosas:

- una tarea del riel (ajustar Nexus);
- un veredicto «excepción aprobada» con fecha en el catálogo;
- un descarte.

Lo «no cubierto» (temas que Nexus aún no maneja, como la inscripción de R3) queda en el catálogo como no cubierto y no es contradicción.

### 6.5 Resoluciones de la auditoría (14 de diciembre de 2026, confirmadas)

| Id | Caso | Resolución |
|---|---|---|
| A1 | Art. 147: la diferencia de horas frente a grupo no excede de 2. Nexus avisa y deja pasar con oficio de conformidad (HC-08). | **Excepción aprobada por el ITCJ** (decisión del 26 de noviembre de 2026). Tarea nueva: registrar en Nexus el oficio de conformidad. |
| A2 | Las horas de más se presentan a todos como honorarios (PL-04, SEL-05). | Se habla de **honorarios solo con docentes de plaza de asignatura, y con un parámetro**: pasadas x horas sobre su nombramiento, el exceso va a honorarios por aprobar. Un docente de carrera que se pasa de la banda ve «pasa su banda, requiere oficio de conformidad», sin la palabra honorarios. Valor de fábrica de x = 2 (supuesto por confirmar). |
| A3 | Arts. 13 y 155: nombramiento de asignatura de 1 a 19 h. Nexus acepta hasta 40 h por plaza. | **Avisar** en la ficha y al importar cuando una plaza de asignatura pasa de 19 h, sin bloquear. |
| A4 | Art. 157: clases de lunes a viernes, salvo convenio. Nexus usa sábado en EAD y en campus con sábado. | **Excepción por convenio institucional**, documentada. |
| A5 | Circular M00/045/2024: «mixta» es una modalidad distinta de la no escolarizada. Nexus pone la mixta del SII en EAD (MS7). | **Se confirma MS7** como excepción documentada, a revisar en la fase 10. |
| A6 | Calendario TecNM 2026-2027. Las fechas fijas por sufijo para los periodos históricos difieren. | **Usar el calendario oficial** para el ciclo 2026-2027. Las fechas fijas quedan como respaldo de los años sin calendario. |
| A7 | El aviso de privacidad menciona la foto para la credencial. Nexus la muestra en la ficha y en el organigrama. | **Se queda y se documenta** como decisión confirmada: es parte de la finalidad de identificación. |
| C6 | Arts. 155 y 156: máximo 3 materias diferentes. La jefa del usuario habló de 4 o 5. | HC-24 en **Avisa** con tope de 3 «en lo que se llega a una conclusión». Queda **por revisar** en la pestaña. |

Los demás hallazgos (38 huecos, 17 «cumple lo suficiente» y 11 descartados) entran al catálogo como «no cubierto aún» o «cumple», con su explicación. Detalle en el triage (`triage-result.json`, en el scratchpad de la sesión).

## 7. Enfoques considerados

1. **Solo `SettingDefinition`** por regla en «Parámetros»: un booleano o una opción por regla. Es lo más barato, pero no tiene excepción por departamento, ni candados, ni catálogo visible, y no resuelve las listas cableadas. Se descarta porque no cumple C1, C4 ni la anti-meta de §3.
2. **Catálogo en código + `rule_settings` para el estado + `settings` para los parámetros + `RuleConfig` scoped que todos consumen** (elegido). Reutiliza el sistema de parámetros, su bitácora y su pantalla. Añade solo lo que falta: estado, excepción y candado. Un único punto de lectura sirve al validador y a los dos motores.
3. **Motor de reglas genérico** (reglas declarativas editables desde la pantalla). Daría «choques nuevos sin programar», pero no es meta, duplicaría las clases `Constraint` y el modelo CP-SAT, y elevaría mucho el riesgo. Se descarta.

Para los lineamientos, el contenido en base con editor se descartó por L3. Markdown suelto sin estructura se descartó porque no se puede amarrar con pruebas a los ids de las reglas.

## 8. Estado de la investigación normativa

Hecha el 14 de diciembre de 2026 por el workflow `normativa-tecnm-nexus`, con 179 agentes y una ronda extra pedida por el revisor de cobertura.

**Lo descargado.** Son 58 documentos en `~/nexus-normativa/<slug>/`, cada uno con su PDF, `texto.txt`, `FUENTE.txt` y `SHA256SUMS`. Los escaneados se transcribieron con visión.

**Vigencia** (L5):
- **Reglamento Interior de Trabajo del Personal Docente (2008)**: vigencia probable. Es el que publica tecnm.mx, y lo citan el EDD 2026 y la convocatoria. No se halló reforma ni sustituto.
- **Manual de Lineamientos Académico-Administrativos (octubre 2015)**:
  - Es **oficial**: lo publica la normateca de Docencia de tecnm.mx. Corrige lo que creíamos.
  - Es la única edición. Se anuncia una actualización en el PTA 2026, pero no está publicada.
  - Sustituye a los lineamientos de 2009-2010, que quedan como «sustituido».
- **Reglamento de Estudiantes del TecNM (febrero 2023)**: vigente.
- **EDD 2026 (junio 2026)**: vigente. No hay EDD 2027.
- **Calendario 2026-2027**: vigente. No hay corrección ni calendario 2027-2028.
- **Procedimientos del SGC**: AC-PO-001 a 008 y VI-PO-001 a 003.
- **Marco federal**:
  - Ley General de Educación Superior;
  - LGPDPPSO 2025 (el INAI ya no existe);
  - Acuerdos SEP 279, 17/11/17, 20/10/22 y 04/03/24;
  - Decreto de creación del TecNM (2014);
  - Manual de Organización (2018);
  - Reglamento del servicio social (1981).
- **Criterios de compactación de plazas (2023)**.
- **Organigrama del ITCJ (marzo 2026)**.

**Lo que no existe como documento propio del TecNM**:
- un lineamiento de asignación de carga o de horario docente;
- uno de evaluación docente;
- uno de inscripción, reinscripción o carga de créditos, porque están dentro del Manual 2015;
- normatividad propia publicada del ITCJ.

**Auditoría.**
- Se revisaron unos 1,000 artículos.
- Quedaron confirmados 1 «contradice» y 109 «parcial»; un triage los separa en contradicciones reales y huecos de alcance (§6.4).
- Las preguntas al usuario salen de ese triage.

## 9. Supuestos propios (supuesto por confirmar)

- S1: las excepciones por departamento son solo de estado, no de parámetros.
- S2: guardar un cambio exige un motivo escrito, que va a la bitácora.
- S3: en Avisa, el peso de cada choque duro es un parámetro por regla con valor de fábrica 50, en una escala de 0 a 100 aparte de las SC.
- S4: la página vive en Carga académica › Horarios y se llama «Reglas de la carga».
- S5: HC-01 y HC-02 conservan además la exclusión gist de la base.
- S6: los PDF quedan fuera del repositorio y la pantalla enlaza la URL de origen.
- S7: el tope de HC-24 no se edita mientras los arts. 155 y 156 digan 3. El «4 o 5» que mencionó la jefa del usuario va como caso de la auditoría.
- S8: en las reglas de salón (HC-10, HC-11), el departamento dueño del salón entra en el «más estricto» de C5. Así, un departamento que relaja HC-10 no ocupa salones de otro sin préstamo.
- S9: una carga publicada antes de esta función usa la configuración de fábrica como su foto congelada.
- S10: para poner un candado basta con que la vigencia sea probable y el documento oficial y no sustituido. La pantalla muestra «vigencia probable».
- S11: las reglas SC no tienen excepción por departamento; su peso es global (amplía S1).

## 10. Lo que queda al constructor

- El nivel exacto del aviso en el orden lexicográfico de CP-SAT y su prueba de no regresión.
- La forma de la foto congelada al publicar: columna en la versión publicada o en `load_snapshots`, por el camino de `LoadSnapshotRequested`.
- La forma exacta de retirar el trigger de HC-07 con expand/contract.
- La migración expand/contract de `closing_waives_planned_conflicts`: dejar de leerlo y borrar después su fila de `settings`.
- La ADR nueva (0043, «Configuración de los choques del motor») y las filas del plan (1.177 en adelante).
- Las actualizaciones de `reglas-de-negocio.md` (familia nueva RC-xx para la configuración y HC-24) y de `modelo-de-datos.md`.
