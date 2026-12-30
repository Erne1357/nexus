# Preparar el periodo: alta, calendario y apertura por modalidad

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

El admin o la Subdirección da de alta el periodo (código del SII, nombre y fechas), le arma un calendario de 8 etapas
(fechas generales y, si hace falta, fechas propias de una modalidad, o copiadas de otro periodo), lo abre en cada
modalidad que va a trabajar su carga y, como acción aparte, lo marca como el periodo actual. Abrir en una modalidad crea
en borrador una carga académica por departamento activo y encola la proyección de demanda; con esas cargas, las
pantallas de la carga aparecen en el menú de quien trabaja ese periodo (MN-04). Abrir no crea las revisiones de
catálogos (las abre el admin después, [Validación de catálogos](06-validacion-de-catalogos.md)) ni avisa a nadie. El
calendario solo informa: nada se rechaza por fecha y no decide qué pantallas salen en el menú.

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Administrador | `admin` (tiene todos los permisos de `core.*`) | Todo lo de este flujo. Además, solo él da de alta campus y modalidades y cambia su clave, nombre o estado (`core.campus.update`, `core.modality.update`, candados) |
| Subdirección | `subdireccion`; de fábrica `core.term.view`, `core.term.create`, `core.term.update`, `core.term.make_current`, `core.term.manage_calendar`, `core.term.open`, `core.modality.view`, `core.modality.update_profile`, `core.campus.view`, `core.setting.view` | Da de alta y edita periodos, arma el calendario, abre el periodo en una modalidad, lo marca como actual y cambia el perfil de flujo de las modalidades de su alcance |
| Directivo | `directivo`; de fábrica `core.term.view`, `core.modality.view`, `core.campus.view` y, de otros procesos, `core.assignment.view`, `core.org_unit.view` y `core.activity.view` (lecturas que son candados, AZ-03) | Ve la lista de periodos, la ficha, los campus y las modalidades, sin cambiar nada |
| Operador del servidor | Comando de Artisan `core:sync-terms-from-data` | Da de alta de una vez los periodos que aparecen en los datos y no existen (TP-01) |
| Nexus (automático) | Listeners de `TermOpened`, `TermCalendarChanged`, `ModalityUpdated`; job `ComputeDemandForecasts` | Crea las cargas en borrador, encola la proyección de demanda, borra la caché del calendario |

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    subgraph OPE["Operador del servidor"]
        O1["Corre la sincronización de periodos desde los datos"]
    end
    subgraph ADM["Admin o Subdirección"]
        A0(["Hay que preparar un periodo"])
        A1["Da de alta el periodo: código, nombre y fechas"]
        A2["Abre la ficha del periodo"]
        A3["Arma el calendario de etapas"]
        A5["Pide abrir el periodo en una modalidad"]
        A6["Revisa en el panel lo que se crea y confirma"]
        A7["Marca el periodo como actual"]
    end
    subgraph SIS["Nexus (automático)"]
        S0[["Da de alta los periodos que faltan, con fechas fijas"]]
        S1{"¿La modalidad está activa y sin borrar?"}
        S2[["No abre y dice el motivo"]]
        S3[["Registra la apertura: quién y cuándo"]]
        S4[["Crea en borrador una carga por departamento activo que falte"]]
        S5[["Deja la apertura y lo creado en la bitácora"]]
        S6[["Encola la proyección de demanda"]]
        S7[["Quita la marca al periodo actual anterior"]]
        F1(["Cargas en borrador: sigue la propuesta por carrera"])
        F2(["Es el periodo de carga por omisión"])
    end
    A0 --> A1
    O1 --> S0
    A1 --> A2
    S0 --> A2
    A2 --> A3
    A2 --> A5
    A2 --> A7
    A5 --> A6
    A6 --> S1
    S1 -->|"no"| S2
    S1 -->|"sí"| S3
    S3 --> S4
    S4 --> S5
    S5 --> S6
    S6 --> F1
    A7 --> S7
    S7 --> F2
```

Las tres acciones de la ficha (calendario, abrir, marcar como actual) son independientes: el sistema no exige ningún
orden entre ellas. Se puede abrir un periodo sin calendario y marcar como actual uno que no se ha abierto.

### Calendario de una etapa y copia de otro periodo

```mermaid
flowchart TB
    subgraph ADM["Admin o Subdirección"]
        C0(["En la ficha, sección Calendario"])
        C1["Toca una etapa y se abre su panel"]
        C2["Escribe las fechas generales o las quita"]
        C3{"¿Una modalidad necesita otras fechas?"}
        C4["Agrega o quita la ventana propia de la modalidad"]
        C5["Guarda la etapa"]
        K1["Pulsa «Copiar de otro periodo» y elige el periodo"]
        K3["Confirma copiar o reemplazar el calendario"]
    end
    subgraph SIS["Nexus (automático)"]
        C6{"¿Fechas válidas, en orden y modalidad activa?"}
        C7[["Marca los errores y no guarda nada"]]
        C8[["Guarda juntas todas las ventanas de la etapa"]]
        K2[["Muestra las fechas corridas por semanas completas"]]
        K4[["Quita las ventanas del periodo y escribe las copiadas"]]
        C9[["Deja bitácora y borra la caché del calendario"]]
        C10(["La línea de tiempo muestra el estado de cada etapa"])
    end
    C0 --> C1
    C1 --> C2
    C2 --> C3
    C3 -->|"sí"| C4
    C3 -->|"no"| C5
    C4 --> C5
    C5 --> C6
    C6 -->|"no"| C7
    C7 --> C2
    C6 -->|"sí"| C8
    C8 --> C9
    C0 --> K1
    K1 --> K2
    K2 --> K3
    K3 --> K4
    K4 --> C9
    C9 --> C10
```

### Qué pantallas salen en el menú (MN-02)

```mermaid
flowchart TB
    subgraph USR["Cualquier persona con sesión"]
        U0(["Abre el menú"])
        U1["Ve la entrada"]
        U2["Ve la entrada marcada como oculta, con el motivo"]
    end
    subgraph SIS["Nexus (automático)"]
        N1{"¿Su permiso y su puesto le dejan ver la entrada?"}
        N2{"¿La entrada depende del periodo de carga?"}
        N3{"¿Hay periodo de carga en su credencial?"}
        N4{"¿Se cumple la condición del módulo en ese periodo?"}
        N5{"¿Puede ver las pantallas no disponibles?"}
        N6[["No la muestra"]]
    end
    U0 --> N1
    N1 -->|"no"| N6
    N1 -->|"sí"| N2
    N2 -->|"no"| U1
    N2 -->|"sí"| N3
    N3 -->|"no"| N5
    N3 -->|"sí"| N4
    N4 -->|"sí"| U1
    N4 -->|"no"| N5
    N5 -->|"sí"| U2
    N5 -->|"no"| N6
```

## Estados

El periodo no tiene un enum de estado: lo que cambia es si está abierto en cada modalidad (`term_openings`) y si es el
actual (`terms.is_current`). Cada etapa del calendario sí muestra un estado (`StageStatus`), pero no lo cambia ninguna
Action: se calcula en cada lectura comparando hoy (zona `America/Ciudad_Juarez`) con las fechas de la ventana, así que
no hay transiciones que dibujar.

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `unscheduled` | «Sin fecha», barra punteada | La etapa no tiene ventana general ni propia de la modalidad |
| `upcoming` | «Próxima», con los días que faltan para empezar | Hoy es antes del inicio de la ventana |
| `in_progress` | «En curso», con los días que faltan para terminar | Hoy cae dentro de la ventana (el último día cuenta) |
| `finished` | «Terminada», barra atenuada | Hoy es después del fin de la ventana |

Las 8 etapas (`Stage`), en orden: validación de catálogos (`catalog_validation`), propuesta por carrera (`proposal`),
horarios y cupos (`scheduling`), asignación docente (`staffing`), salones y acuerdos (`rooms`), cierre y aprobación
(`closing`), publicación (`publication`) y re-análisis (`reanalysis`). No hay etapa para preparar el periodo, importar
catálogos ni la inscripción.

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Admin | Campus `/campus` (`core.campuses`) y Modalidades `/modalidades` (`core.modalities`) | `CreateCampus`, `UpdateCampus`, `CreateModality`, `UpdateModality` (clave, nombre, estado) | Solo el admin. La clave de una modalidad no cambia una vez creada (MS22). Desactivar una modalidad se rechaza si es la única activa o si tiene un periodo abierto con cargas sin publicar (M11) | Catálogos de campus y modalidades, con bitácora. Una modalidad nace activa | Nadie |
| 2 | Admin o Subdirección | Modalidades, panel de la modalidad | `UpdateModality` (solo `settings`) | `core.modality.update_profile` sobre la modalidad; el perfil tiene que ser válido para `ModalityProfile` (si el guardado ya era inválido, el panel trae los valores por omisión) | `modalities.settings`, con bitácora del valor anterior y el nuevo. Si ahora usa salones, se crean las revisiones de salones que falten en los periodos abiertos en ella donde ese catálogo ya se abrió | Nadie |
| 3 | Admin o Subdirección | Periodos `/periodos` (`core.terms`), «Nuevo periodo» (modal) | `CreateTerm` | `core.term.create`. Código `AAAAP` (año y 1 Ene-Jun, 2 Verano, 3 Ago-Dic), único. Fin no anterior al inicio. El modal propone el código que sigue al más reciente y su nombre («Ene-Jun 2027»); las fechas van vacías | Periodo nuevo con `is_current` en falso; bitácora «Dio de alta el periodo …» | Nadie |
| 4 | Operador del servidor | Servidor: `php artisan core:sync-terms-from-data` (con `--dry-run` solo cuenta) | `CreateTerm`, una vez por código | TP-01: códigos válidos que aparecen en kárdex, grupos históricos, historial docente, evaluaciones y `sii_archivo`; descarta lo que no es `AAAAP` o tiene año anterior a 1973; no toca los existentes | Periodos con el nombre sugerido y fechas fijas por sufijo (`TermRules::defaultDates`); nunca actuales | Nadie |
| 5 | Admin o Subdirección | Periodos («Editar» en la fila) o ficha `/periodos/{term}` (`core.terms.show`), «Editar» | `UpdateTerm` | `core.term.update`; mismas reglas que el alta. El código ya no cambia si el periodo se abrió en alguna modalidad: el formulario dice en cuáles | Solo los campos que cambiaron, con bitácora del anterior y el nuevo; sin cambios no escribe | Nadie |
| 6 | Admin o Subdirección | Ficha, sección «Calendario»: tocar una etapa (o «Poner fechas» si no hay calendario) abre su panel lateral | `SaveStageWindows` (por dentro `SetTermStage` y `RemoveTermStage`) | `core.term.manage_calendar`. Cada ventana con fechas válidas y fin no anterior al inicio; la ventana propia solo de una modalidad activa; las fechas no se comparan con las del periodo | En una sola transacción: crea o cambia la ventana general y las propias; la general en blanco («Quitar fechas») y las propias quitadas («Quitar ventana propia») se borran. Bitácora del periodo por ventana («Fijó», «Cambió», «Quitó la etapa …») | Nadie |
| 7 | Admin o Subdirección | Ficha, «Copiar de otro periodo» (modal) | `CopyTermCalendar` | `core.term.manage_calendar`. El origen es otro periodo con alguna ventana general o de una modalidad activa. Si el periodo ya tiene ventanas, el botón es «Reemplazar calendario» y pide confirmar, diciendo cuántas se reemplazan y cuántas son de modalidades inactivas | Borra todas las ventanas del periodo (también las de modalidades inactivas) y escribe las del origen corridas las semanas completas (redondeadas) que hay entre los inicios de los dos periodos; no copia las de modalidades inactivas o borradas. Bitácora con origen, corrimiento y conteos | Nadie |
| 8 | Admin o Subdirección | Ficha, «Abrir en Presencial» (un botón por modalidad activa sin abrir, o el menú «Abrir en…» si faltan más de dos) | Solo lectura: `TermQuery::openingPreview` (evento `TermOpeningPreviewing`) | `core.term.open` en esa modalidad; modalidad activa | No escribe. El panel «Abrir el periodo» dice cuántas cargas en borrador se crean y de qué departamentos, el perfil de flujo en una línea, los campus donde se dan sus grupos y si la modalidad tiene ventanas propias | — |
| 9 | Admin o Subdirección | Panel «Abrir el periodo», «Abrir en Presencial» (el nombre de la modalidad) | `OpenTerm` | `core.term.open` sobre la modalidad (TermPolicy). Modalidad activa y sin borrar; si no, toast «No se abrió el periodo» con el motivo. Hay sesión (guarda quién abre) | `term_openings` con quién y cuándo. Dentro de la misma transacción, `TermOpened`: una carga en borrador por departamento activo que no la tenga en esa modalidad. Bitácora «Abrió el periodo … en …» con lo creado. Al confirmar, encola la proyección de demanda. Toast con lo creado. No cambia el periodo actual ni cierra el anterior | Nadie |
| 10 | Admin o Subdirección | Ficha, sección «Modalidades», menú de la modalidad abierta, «Completar apertura» | `OpenTerm` otra vez | Las mismas | No cambia quién ni cuándo abrió. Crea solo las cargas que falten (por ejemplo, de un departamento activo nuevo) y vuelve a encolar la proyección. Bitácora «Completó la apertura …». Toast «No faltaba nada» si no creó nada | Nadie |
| 11 | Admin o Subdirección | Periodos (menú de la fila) o ficha, «Marcar como actual» (confirmación: «Será el periodo de omisión de la credencial.») | `MakeTermCurrent` | `core.term.make_current`. Cualquier periodo, abierto o no, también uno anterior. Si ya era el actual no hace nada | Quita `is_current` al anterior y se lo pone a este en la misma transacción; bitácora con el anterior. Es el periodo «Carga» por omisión de la credencial de todo el personal que no eligió otro (TP-04) | Nadie |
| 12 | Admin (o quien tenga el permiso del parámetro) | Parámetros `/configuracion/parametros` (`core.settings`) | `UpdateSettings`, `UpdateSetting`, `ResetSetting` | El permiso que declara cada parámetro; un valor inválido no se guarda | Los que tocan este flujo: «Mostrar la carga académica» y los de jefes por etapa y enfocados (MN-05, MN-06, MN-09) cambian el menú; un parámetro de demanda (`demand.*`) vuelve a encolar la proyección de cada periodo abierto que se planea | Nadie |

La validación de catálogos del periodo no se abre aquí: la abre el admin por catálogo en «Avance de validación»
(CV9). Abrir el periodo en una modalidad que usa salones es lo que permite abrir la revisión de salones. Sigue en
[Validación de catálogos](06-validacion-de-catalogos.md).

## Reglas que aplican

- `M4` — el periodo se abre y se calendariza por modalidad; Presencial se abre una sola vez para C1 y C2. `OpenTerm`
  guarda una apertura por periodo y modalidad y el calendario tiene una ventana general por etapa más una propia
  opcional por modalidad, que reemplaza a la general en ella.
- `M1` y `MS15` (supuesto por confirmar) — al abrir, una carga en borrador por departamento activo y modalidad, con los
  grupos de todos los campus (`CreateTermLoads`, un solo insert que ignora las que ya existen).
- El calendario solo informa (`reglas-de-negocio.md`, «Periodo y calendario», confirmado el 1 de noviembre de 2026; el
  código lo cita como «D4», un número de decisión que en otros módulos significa otra cosa): ninguna Action rechaza
  nada por fecha y abrir no exige calendario.
- `TP-01` — el comando de sincronización da de alta los periodos de los datos con fechas fijas por sufijo y nunca marca
  uno como actual.
- `TP-02` — el selector de la credencial ofrece los periodos desde 2020 y el actual aunque sea anterior.
- `TP-03` y `TP-04` — la credencial lleva dos periodos: «Periodo» (de consulta, por omisión el en curso por fechas) y
  «Carga» (por omisión el actual, `is_current`). Marcar como actual cambia el segundo para quien no eligió otro.
- `M11` — no se desactiva la única modalidad activa ni una con un periodo abierto y cargas sin publicar (lo pregunta
  `ModalityDeactivating` a AcademicLoad).
- `MS22` — la clave de una modalidad no cambia una vez creada. El código de un periodo tampoco, una vez abierto en
  alguna modalidad (supuesto por confirmar, en `TermRules`).
- `CV9` — las revisiones de catálogo ya no nacen con la apertura; las abre el admin por catálogo.
- `CV11` — la fecha límite que dicen los avisos de la validación es el fin de la ventana **general** de la etapa
  «Validación de catálogos» (`ValidationWindowQuery`). Es la única lectura del calendario con efecto fuera de Core.
- `IN-01` — el bloque «Calendario» de Resumen (`/resumen`) muestra las etapas en curso y las dos que siguen del periodo
  de carga al personal, salvo al docente; con una sola modalidad en su alcance usa las ventanas de esa modalidad.
- `MN-02` — una entrada del menú puede depender del periodo de carga de la credencial; si no está disponible, solo la
  ve quien tiene `core.navigation.view_unavailable` (de fábrica, el admin), marcada con el motivo. La pantalla se sigue
  abriendo por enlace.
- `MN-03` — Validar catálogos, Validación de catálogos y Avance de validación están disponibles mientras el periodo
  tenga al menos una revisión pendiente o en revisión.
- `MN-04` — las pantallas de la carga están disponibles mientras el periodo tenga cargas y al menos una no esté
  publicada; «Re-análisis de la carga», mientras alguna carga se haya publicado alguna vez.
- `MN-05`, `MN-06`, `MN-08` y `MN-09` — el interruptor de la carga, las pantallas del jefe y del JPD por la etapa de su
  carga (sale del estado de la carga, no del calendario) y el enfoque del jefe se revisan antes que MN-02.

### El perfil de flujo de la modalidad (`modalities.settings`)

El proceso no pregunta por la clave de la modalidad: lee su perfil (`ModalityProfile`). Una clave que falta toma su
valor por omisión; un valor inválido hace que el perfil no sea válido, y lo que se deriva de él trata a la modalidad
como sin salones (`Modality::valid_profile`). Lo que cambia cada clave hoy:

| Clave | Qué cambia en el proceso | Dónde se lee |
|---|---|---|
| `uses_rooms` | Con salones, los grupos se dan en los campus activos, la propuesta lleva una columna por campus donde se ofrece la carrera, se valida el catálogo de salones, el cierre revisa sesiones sin salón y un coordinador puede nombrarse con campus. Sin salones: los grupos van sin campus, la propuesta tiene una sola columna y no hay revisión de salones | `CampusQuery::of`, `ProposalAvailability::columns`, `Catalog::requiredFor`, `CatalogReviewQuery::roomsApply`, `LoadClosing`, `RoleAssignmentRules` |
| `uses_time_blocks` | Con bloques, las sesiones se acomodan en la rejilla, se revisan HC-04 y HC-12 y el cierre cuenta los «Grupos sin horario». Sin bloques, nada de eso aplica | `SessionRules`, `ModalityWindow`, `WeeklyHours`, `LoadClosing`, `StaffingBlockersQuery` |
| `block_minutes`, `day_start`, `day_end`, `days` | La rejilla del editor de horarios, la ventana de HC-04, la disponibilidad del docente y la rejilla del motor | `ModalityWindow`, `AvailabilityGridQuery`, `BuildSolverInput` |
| `requires_subdireccion_approval` | De `closed` la carga pasa a `approved` (visto bueno de Subdirección) o directo a `published`; también decide a quién avisa el cierre. Se lee en el momento de la transición | `LoadStatus`, `NotifyLoadClosing`, `publish-load` |
| `weekly_hours_tolerance` | Tolerancia de HC-12 de la modalidad, en minutos; sin ella, el parámetro global `scheduling.weekly_hours_tolerance` | `WeeklyHours`, `BuildSolverInput` |
| `staffing_mode`, `allow_external_teachers` | Se guardan y salen en el resumen del perfil («asignación central», «docentes externos»); hoy ningún proceso los lee | `ModalityProfile::summary` |

El detalle de cada proceso está en [Estados de la carga](09-estados-de-la-carga.md) y
[Horarios y motor](10-horarios-y-motor.md).

## Lo que hace solo el sistema

### Qué se crea y qué se dispara al abrir

`OpenTerm` despacha `TermOpened` dentro de su transacción: si un listener falla, no queda ni la apertura ni lo que se
creó. Hoy lo escuchan dos módulos:

- **AcademicLoad** (`CreateLoadsOnTermOpened` → `CreateTermLoads`): crea en `draft` una carga por cada departamento
  activo y sin borrar que no la tenga en ese periodo y modalidad, y lo reporta («12 cargas académicas nuevas»). No toca
  las que ya existen, en el estado que estén, ni deja bitácora por carga. Sigue en
  [Propuesta de carrera y demanda](08-propuesta-de-carrera-y-demanda.md) y [Estados de la carga](09-estados-de-la-carga.md).
- **Demand** (`QueueForecastsOnTermOpened`): encola `ComputeDemandForecasts` para el periodo y la modalidad, solo
  después del commit. El job es único por periodo, modalidad y campus mientras espera, no se encima con una corrida en
  curso (reintenta cada 30 segundos durante una hora) y tiene un tope de 30 minutos.

Lo que **no** pasa al abrir: no se crean revisiones de catálogo (CV9), no se manda ningún aviso ni correo, no cambia el
periodo actual y no se cierra nada de otro periodo. La vista previa del panel solo la contesta AcademicLoad
(`PreviewLoadsOnTermOpening`); la proyección no aparece en ella.

Que existan cargas sin publicar es lo que vuelve disponibles en el menú las pantallas de la carga para ese periodo
(MN-04). Que el periodo esté abierto en la modalidad es además requisito para armar la propuesta de una carrera
(`ProposalAvailability::ensure`) y lo usan la modalidad por omisión de las pantallas (`WithModalityScope`) y la lista
de periodos que se vuelven a proyectar (`ForecastTargetsQuery`).

### Otros eventos

- `TermCalendarChanged` (de `SetTermStage` y `RemoveTermStage`, después del commit) → `ForgetTermCalendar` borra la
  entrada `core.term-calendar.v2.{periodo}` de la caché. `TermCalendarQuery` la guarda un día y calcula el estado de
  cada etapa en cada lectura.
- `ModalityUpdated` (después del commit) → `CreateRoomsReviewsOnModalityUpdated`: si cambió `settings` y ahora usa
  salones, crea las revisiones de salones que falten en cada periodo abierto en esa modalidad donde ya se abrió ese
  catálogo.
- `ModalityDeactivating` (dentro de `UpdateModality`) → AcademicLoad reporta los periodos con cargas sin publicar y la
  desactivación se rechaza (M11).
- `SettingsUpdated` → con una llave `demand.*`, `RecalculateForecastsOnSettingsUpdated` encola la proyección de cada
  periodo abierto que se planea; Core olvida lo que leyó de visibilidad de la carga y del enfoque del jefe.
- `TermCreated`, `TermUpdated` y `CurrentTermChanged` se despachan después del commit, pero hoy nadie los escucha.
- No hay tareas programadas del periodo ni del calendario.

### Cómo decide el menú (MN-02)

Cada entrada del menú la declara su módulo y puede traer una condición de periodo (`whyUnavailable`). El menú la
evalúa una vez por entrada con el periodo «Carga» de la credencial (`Actor::loadTerm()`: el elegido en la sesión, o el
actual si no eligió ninguno o si su puesto no trabaja la carga). Sin periodo, el motivo es «No hay un periodo elegido».
Las condiciones vienen del estado de los datos, no del calendario:

| Entradas | Condición | Motivo cuando no está disponible |
|---|---|---|
| Validar catálogos, Validación de catálogos, Avance de validación | Alguna revisión del periodo pendiente o en revisión (`OpenValidationQuery`, MN-03) | «No hay validación abierta en Ene-Jun 2027» (el nombre del periodo) |
| Propuesta de carrera, Bandeja del departamento, Demanda por materia, Horarios, Choques y avance, Acuerdos, Corridas del motor, Carga actual, Asignación docente, Carga por docente, Solicitudes de cambio, Cierre de la carga, Avance del cierre | El periodo tiene cargas y alguna no está publicada (`LoadProgressQuery`, MN-04) | «No hay carga en curso en Ene-Jun 2027» |
| Re-análisis de la carga | Alguna carga del periodo se publicó alguna vez (`ReanalysisLoadsQuery`) | «No hay cargas publicadas en Ene-Jun 2027» |
| Orden de selección (Mi espacio) | Hay en el periodo una orden de selección en pantalla que el usuario puede ver (`SelectionTimetableQuery::onScreen`) | «No hay una orden de selección de tu departamento» |

La etapa en curso del calendario no interviene. Para el jefe y el JPD, la «etapa» que recorta sus pantallas (MN-06) es
la que sale del estado de las cargas de su departamento (`LoadStatus::stages()`), no de las fechas. Los atajos del
bloque de Resumen siguen la misma regla: solo salen si la entrada está disponible.

### Qué ve cada actor en el menú por omisión

Con los parámetros de fábrica («Mostrar la carga académica», «Mostrar a jefes y JPD las pantallas de su etapa» y
«Jefes de departamento enfocados en validar», los tres encendidos):

| Actor | Lo que ve de este flujo | Cómo le cambia el menú la apertura del periodo |
|---|---|---|
| Admin | Campus, Modalidades, Periodos y Parámetros en Administración | Ve siempre las pantallas de la carga y de la validación; sin carga en curso o sin validación abierta, marcadas «oculta para los demás» con el motivo (MN-02) |
| Subdirección | Campus, Modalidades, Periodos y Parámetros (de fábrica, solo puede verlos: no tiene `core.setting.update`) | Las pantallas de la carga que su permiso le deja ver aparecen cuando el periodo de su credencial tiene carga en curso (MN-04), es decir, después de abrir |
| Directivo | Campus, Modalidades y Periodos, de solo lectura | Igual que la Subdirección, en lectura |
| Coordinador | Nada de este flujo | Ve las pantallas de la carga que su permiso le deja ver (Propuesta de carrera, Horarios…) cuando hay carga en curso (MN-04) |
| Jefe de departamento académico | Nada de este flujo | Enfocado (MN-09): solo Mi espacio, Validar catálogos y la validación de la carga de su departamento. No ve en el menú la Bandeja ni las demás pantallas de la carga aunque su carga ya exista; las abre por enlace o desde la campana |
| Jefe de un departamento que no es académico | Nada de este flujo | Sin Recursos humanos ni Servicios escolares (MN-08); las pantallas de la carga, solo las de la etapa de su carga (MN-06) |
| Jefe de proyecto docente | Nada de este flujo | Las pantallas de la carga de la etapa en que está la carga de su departamento (MN-06): con la carga recién abierta, en borrador, las de propuesta, horarios y asignación que su permiso le deja ver |

Si el admin apaga «Mostrar la carga académica» (MN-05), las pantallas de la carga salen del menú de todos menos del
admin y, si el segundo parámetro sigue encendido, de los jefes y JPD en las de su etapa.

## Dónde está en el código

- Actions: `app/Modules/Core/Actions/CreateTerm.php`, `UpdateTerm.php`, `OpenTerm.php`, `MakeTermCurrent.php`,
  `SetTermStage.php`, `RemoveTermStage.php`, `SaveStageWindows.php`, `CopyTermCalendar.php`, `CreateModality.php`,
  `UpdateModality.php`, `CreateCampus.php`, `UpdateCampus.php`, `UpdateSetting.php`, `UpdateSettings.php`,
  `ResetSetting.php`.
- Reglas y modelos: `app/Modules/Core/Rules/TermRules.php`, `app/Modules/Core/Models/Term.php`, `TermOpening.php`,
  `TermStage.php`, `Modality.php`, `ModalityProfile.php`.
- Enums: `app/Modules/Core/Enums/Stage.php`, `StageStatus.php`, `StageSource.php`, `CorePermission.php`.
- Consultas: `app/Modules/Core/Queries/TermQuery.php`, `TermCalendarQuery.php`, `StageWindow.php`, `CampusQuery.php`;
  `app/Modules/Core/Support/StageTimeline.php`.
- Eventos y listeners: `app/Modules/Core/Events/TermOpened.php`, `TermOpeningPreviewing.php`, `TermCalendarChanged.php`,
  `CurrentTermChanged.php`; `app/Modules/Core/Listeners/ForgetTermCalendar.php`;
  `app/Modules/AcademicLoad/Listeners/CreateLoadsOnTermOpened.php`, `PreviewLoadsOnTermOpening.php`;
  `app/Modules/AcademicLoad/Actions/CreateTermLoads.php`; `app/Modules/Demand/Listeners/QueueForecastsOnTermOpened.php`;
  `app/Modules/Demand/Jobs/ComputeDemandForecasts.php`;
  `app/Modules/CatalogValidation/Listeners/CreateRoomsReviewsOnModalityUpdated.php`.
- Menú: `app/Modules/Core/Navigation/Navigation.php`, `NavigationItem.php`, `TermAvailability.php`;
  `app/Modules/AcademicLoad/Queries/LoadProgressQuery.php`, `app/Modules/CatalogValidation/Queries/OpenValidationQuery.php`,
  `app/Modules/Scheduling/Queries/ReanalysisLoadsQuery.php`.
- Pantallas: `app/Modules/Core/Livewire/pages/terms/`, `term/` (con `app/Modules/Core/Views/terms/open-panel.blade.php`,
  `stage-panel.blade.php`, `timeline.blade.php`, `copy-button.blade.php`), `modalities/`, `campuses/`, `settings/`,
  `home/`; formulario `app/Modules/Core/Livewire/Forms/TermForm.php`.
- Policies: `app/Modules/Core/Policies/TermPolicy.php`, `ModalityPolicy.php`, `CampusPolicy.php`; permisos de fábrica
  en `grants()` de `app/Modules/Core/CoreServiceProvider.php`.
- Comando: `app/Modules/Core/Console/SyncTermsFromData.php`.
- Pruebas: `tests/Feature/Core/OpenTermTest.php`, `TermPageTest.php`, `TermsPageTest.php`, `CreateTermTest.php`,
  `UpdateTermTest.php`, `MakeTermCurrentTest.php`, `SetTermStageTest.php`, `RemoveTermStageTest.php`,
  `SaveStageWindowsTest.php`, `CopyTermCalendarTest.php`, `TermCalendarQueryTest.php`, `TermPolicyTest.php`,
  `MenuAvailabilityTest.php`, `SyncTermsFromDataTest.php`; `tests/Feature/AcademicLoad/CreateLoadsOnTermOpenedTest.php`,
  `CreateTermLoadsTest.php`, `PreviewLoadsOnTermOpenTest.php`; `tests/Feature/Demand/ComputeDemandForecastsJobTest.php`.
