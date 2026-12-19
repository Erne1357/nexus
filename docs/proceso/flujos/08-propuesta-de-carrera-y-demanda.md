# Propuesta de carrera, proyección de demanda y bandeja del departamento

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

Al abrir el periodo en una modalidad, Nexus calcula la **proyección de demanda**: cuántos alumnos espera en cada materia
de cada carrera y campus, y cuántos grupos sugiere. Con ella, cada **coordinador de carrera** arma su **propuesta**
(una por carrera y modalidad, con una columna por campus): corrige los alumnos esperados y los grupos, revisa lo que
sugiere Nexus, arma los **paquetes de primer semestre** y la envía. Cada **departamento** recibe en su **bandeja** la
**parte** que le toca (las materias suyas con grupos) y la acepta o la regresa con comentario. Aceptar crea los
**grupos** de esa parte y, con la primera parte aceptada, la carga del departamento sale de borrador
([Estados de la carga](09-estados-de-la-carga.md)). Los grupos siguen en [Horarios y motor](10-horarios-y-motor.md).

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Coordinador de carrera | `coordinador`: `academic_load.proposal.create`, `.update`, `.submit`, `.view`; `academic_load.demand.view_career` | Arma (al entrar), corrige, revisa la proyección, arma paquetes y envía la propuesta de su carrera. Con campus en el nombramiento solo corrige las filas, las cuentas de paquetes y el nuevo ingreso de su campus (M7). |
| Jefe de departamento | `jefe_departamento`: `academic_load.proposal_review.view`, `.decide`; `academic_load.demand.view_department` | Ve la bandeja de su departamento y acepta o regresa su parte de cada propuesta. |
| Jefe de proyecto docente | `jefe_proyecto_docente`: `academic_load.proposal_review.view`, `academic_load.demand.view_department` | Ve la bandeja y la demanda de su departamento; no decide. |
| Subdirección Académica | `subdireccion`: `academic_load.proposal.view`, `.proposal_review.view`, `.demand.view_department`, `.forecast_evaluation.view`, `.forecast_evaluation.run`; `demand.setting.update` | Ve propuestas y bandejas (solo lectura), cambia los parámetros de demanda y evalúa la precisión de la proyección. |
| Directivo | `directivo`: los mismos de lectura, más `academic_load.demand.view_career` y `.forecast_evaluation.view` | Solo consulta. |
| Administrador | `admin` (concesión implícita de todo permiso) | Puede todo lo anterior. |
| Nexus (automático) | Jobs y listeners | Calcula y recalcula la proyección, pone al día las propuestas editables, avisa y crea los grupos al aceptar. |

**Qué ve cada quien en el menú.** El coordinador ve «Propuesta de carrera» y «Demanda por materia» mientras el periodo
tenga carga en curso (alguna carga sin publicar, MN-04). Al jefe y al JPD, la bandeja (con su pestaña «Paralelos») y
«Demanda por materia» solo se les abren mientras alguna carga de su departamento en el periodo está en borrador o en
propuesta (MN-06): fuera de esa etapa la ruta responde «La carga académica no está disponible por ahora» y el aviso
«(carrera) envió su propuesta» no sale en su campana. Además, con el parámetro `core.department_heads_focused`
encendido (su valor por omisión, MN-09), el menú del jefe de departamento académico solo muestra Mi espacio, «Validar
catálogos» y «Validar la carga»: llega a la bandeja por el aviso de la campana o por el enlace que «Validar catálogos»
le ofrece mientras su carga sigue en esa etapa (CV18). Subdirección, el directivo y el admin no tienen esos recortes.

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    subgraph SIS["Nexus (automático)"]
        S1(["Se abre el periodo en la modalidad"])
        S2[["Calcula la proyección de demanda"]]
        S3[["Arma la propuesta en borrador,<br/>precargada con la proyección"]]
        S4[["Avisa a cada jefe con parte pendiente"]]
        S5{"¿Catálogos abiertos del periodo validados?"}
        S6[["Marca la parte aceptada y, si la carga<br/>sigue en borrador, la pasa a propuesta"]]
        S7[["Crea los grupos de la parte"]]
        S8(["Grupos listos para el editor de horarios"])
    end
    subgraph COO["Coordinador de carrera"]
        C1["Abre «Propuesta de carrera»"]
        C2["Corrige esperados y grupos,<br/>revisa la proyección y arma paquetes"]
        C3["Envía la propuesta"]
        C4["Corrige lo que regresó el departamento"]
    end
    subgraph JEF["Jefe de departamento"]
        J1["Revisa su parte en la bandeja"]
        J2{"¿Acepta su parte?"}
        J3["Regresa la parte con comentario"]
        J4["Valida sus catálogos o espera<br/>los de Servicios Escolares"]
    end
    S1 --> S2
    S2 --> C1
    C1 --> S3
    S3 --> C2
    C2 --> C3
    C3 --> S4
    S4 -.->|"avisa"| J1
    J1 --> J2
    J2 -->|"sí"| S5
    J2 -->|"no"| J3
    J3 -.->|"avisa"| C4
    C4 --> C3
    S5 -->|"no"| J4
    J4 --> J1
    S5 -->|"sí"| S6
    S6 --> S7
    S7 --> S8
```

La proyección se calcula en la cola: si el coordinador entra antes de que termine, la propuesta nace con la precarga de
R1 (alumnos posibles y grupos por tamaño objetivo) y sus filas sin tocar se ponen al día cuando la proyección llega.
Validar los catálogos es el [flujo 06](06-validacion-de-catalogos.md).

### La proyección y lo que mueve en la propuesta

```mermaid
flowchart TB
    subgraph SUB["Subdirección"]
        U1["Cambia un parámetro de demanda"]
        U2["Pide evaluar un periodo ya cursado"]
        U3(["Ve la precisión por carrera"])
    end
    subgraph SIS["Nexus (automático)"]
        P0(["Se abre el periodo o se aplica una<br/>importación de alumnos, kárdex o materias"])
        P1[["Encola el cálculo de la proyección"]]
        P2[["Reemplaza la proyección del periodo<br/>y la modalidad"]]
        P3{"¿La propuesta está en borrador<br/>o regresada?"}
        P4[["No toca la propuesta"]]
        P5{"¿La fila es de un departamento<br/>que ya aceptó su parte?"}
        P6[["No toca la fila"]]
        P7{"¿El coordinador corrigió la fila?"}
        P8[["La fila sigue sola a la proyección nueva"]]
        P9[["Conserva lo capturado y la marca<br/>«La proyección cambió»"]]
        P10[["Avisa a los jefes cuya carga publicada<br/>ya puede re-analizarse"]]
        E1[["Calcula «como si» y compara<br/>con el kárdex del periodo"]]
    end
    subgraph COO["Coordinador de carrera"]
        C1{"¿Usa lo que sugiere ahora?"}
        C2["«Usar N»"]
        C3["«Mantener»"]
    end
    P0 --> P1
    U1 --> P1
    P1 --> P2
    P2 --> P3
    P2 --> P10
    P3 -->|"no"| P4
    P3 -->|"sí"| P5
    P5 -->|"sí"| P6
    P5 -->|"no"| P7
    P7 -->|"no"| P8
    P7 -->|"sí"| P9
    P9 --> C1
    C1 -->|"sí"| C2
    C1 -->|"no"| C3
    U2 --> E1
    E1 -.->|"avisa"| U3
```

El aviso de re-análisis es del [flujo 17](17-reanalisis.md).

## Estados

### Propuesta de carrera (`ProposalStatus`, `career_proposals.status`)

```mermaid
stateDiagram-v2
    [*] --> draft : El coordinador entra y Nexus la arma
    draft --> submitted : Un coordinador la envía
    submitted --> returned : Un departamento regresa su parte
    submitted --> accepted : El último departamento pendiente acepta su parte
    returned --> submitted : Un coordinador la reenvía
    returned --> accepted : Se reenvía y todas las partes que quedan ya estaban aceptadas
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `draft` | Borrador | Recién armada. Los coordinadores la corrigen; la proyección la pone al día. |
| `submitted` | Enviada | De solo lectura para el coordinador. Los departamentos deciden sus partes. La proyección ya no la toca. |
| `returned` | Regresada | Al menos un departamento regresó su parte. Los coordinadores corrigen todo menos las materias de los departamentos que ya aceptaron, y la reenvían. Los departamentos con parte pendiente pueden seguir decidiendo. Si otro departamento regresa la suya, sigue regresada. |
| `accepted` | Aceptada | Todas las partes aceptadas. Ya no cambia. |

### Parte de un departamento (`ProposalReviewStatus`, `proposal_reviews.status`)

```mermaid
stateDiagram-v2
    [*] --> pending : Se envía la propuesta con materias del departamento
    pending --> accepted : El jefe la acepta, con los catálogos del periodo validados
    pending --> returned : El jefe la regresa con comentario
    returned --> pending : Un coordinador reenvía la propuesta
    pending --> [*] : Al reenviar ya no se le piden grupos y se borra
    returned --> [*] : Al reenviar ya no se le piden grupos y se borra
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `pending` | Pendiente | El departamento puede aceptarla o regresarla, con la propuesta enviada o regresada por otro departamento. |
| `accepted` | Aceptada | Sus materias quedan bloqueadas para los coordinadores en todos los campus, también si la propuesta está regresada. Ya nacieron los grupos de sus filas con campus. |
| `returned` | Regresada | Con comentario obligatorio. Vuelve a pendiente, sin comentario, cuando la propuesta se reenvía. |

En la bandeja, una carrera sin parte para el departamento (sin propuesta, en borrador o sin materias suyas con grupos)
se ve **Sin enviar** (`InboxStatus::NotSubmitted`, se calcula, no se guarda).

### Una fila frente a la proyección (`SuggestionState`, se calcula al leer)

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `none` | Sin marca | No hay proyección de esa materia en ese campus. |
| `suggested` | Sugerido | El coordinador no ha tocado la fila (`captured_at` nulo): sigue sola a la proyección. |
| `captured` | Corregido | El coordinador cambió esperados o grupos y la proyección vigente es la que la fila guardó como sugerida. |
| `changed` | Cambió | La corrigió y después la proyección cambió: «ahora sugiere N». Le toca decidir «Usar N» o «Mantener». |

Además, una fila corregida que se aparta del sugerido el porcentaje de `demand.highlight_threshold` o más se resalta
(DM-08), sin bloquear el envío.

### Evaluación de la precisión (`ForecastEvaluationStatus`, `forecast_evaluations.status`)

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `queued` | En cola | Pedida; espera al job. |
| `running` | Calculando | El job la tomó; la pantalla muestra las carreras conforme terminan. |
| `done` | Lista | Terminó; avisa a quien la pidió. |
| `failed` | Falló | El job lanzó un error, o una nueva petición la dio por perdida tras una hora sin moverse. |

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Nexus | Cola, al abrir el periodo (`TermOpened`), al recalcular el avance de los alumnos tras una importación (`StudentProgressRefreshed`) o al guardar un parámetro `demand.*` (`SettingsUpdated`) | `ComputeDemandForecasts` → `RefreshDemandForecasts` | Al abrir: el periodo y la modalidad abiertos. En los otros dos casos: cada periodo abierto en una modalidad activa, del actual en adelante (`ForecastTargetsQuery`). Un job único por periodo, modalidad y campus, sin encimarse. | Reemplaza las filas de `demand_forecasts` del periodo y la modalidad: por carrera ofrecida, campus y materia de la propuesta, elegibles, tasas, repetidores, nuevo ingreso (solo primer semestre del plan vigente), esperados, grupos sugeridos y método (fórmula `v2`). Sin bitácora (tabla derivada). | Evento `DemandForecastsComputed` (pasos 2 y la disponibilidad del re-análisis, [flujo 17](17-reanalisis.md)) |
| 2 | Nexus | Cola, después del paso 1 | `SyncProposalIntakes`, luego `SyncProposalSuggestions` | Solo propuestas en borrador o regresadas. No toca las filas de un departamento que ya aceptó su parte ni mueve solo un paquete con materias de ese departamento. | Nuevo ingreso sugerido de cada columna; el no corregido lo sigue, y con él los paquetes sugeridos sin tocar. Filas sin tocar con proyección: esperados, grupos (paquetes más sueltos si la fila tiene paquetes, con tope de 30), `suggested_*` y método; si lo sugerido cambió, se borra su marca de revisada. Filas corregidas: no se tocan. Una entrada de bitácora por propuesta, sin causante. | Nadie |
| 3 | Coordinador | «Propuesta de carrera», `/academic-load/proposal` (al entrar) | `StartCareerProposal` | Si no existe y quien entra tiene `academic_load.proposal.create` en la carrera y la modalidad. Modalidad activa, periodo abierto en ella, carrera ofrecida en algún campus activo. Idempotente: si ya existe, la devuelve. | Crea `career_proposals` en `draft`; una fila (`proposal_items`) por materia activa de la retícula de los planes en uso (activos o con alumnos activos, CV20) y por columna (campus donde se ofrece, o una sin campus en modalidad sin salones), sin residencia, servicio social, complementarias ni materias sin horas de clase. Cada fila: alumnos posibles del momento, esperados y grupos de la proyección (o posibles y grupos por tamaño objetivo si no hay), y lo sugerido aparte. Un `proposal_intakes` por columna. Alumnos posibles congelados. Bitácora. | Nadie |
| 4 | Coordinador | «Propuesta de carrera», panel de la retícula o celda de la tabla (`?vista=reticula\|tabla`) | `UpdateProposalItem::handle` | `academic_load.proposal.update` sobre el campus de la fila (M7). Propuesta en borrador o regresada; parte del departamento de la materia sin aceptar; esperados 0 a 1000, grupos 0 a 30, notas hasta 500; grupos no menos que los que salen de paquetes. | Esperados, grupos y notas. Si cambian esperados o grupos, la fila queda corregida (`captured_at`, `captured_by`) y pierde su marca de revisada. Bitácora con valor anterior y nuevo. | Nadie |
| 5 | Coordinador | «Propuesta de carrera», pestaña «Revisar proyección (N)» (`?vista=revisar`, `?motivo=`) | `ResolveForecastChange` («Usar N» o «Mantener»), `UpdateProposalItem::useSuggested` («Usar sugerido»), `MarkProposalItemReviewed` («Está bien» o «Dejar») | Las guardas del paso 4. «Usar N» y «Mantener» solo en una fila `changed`; «Usar sugerido» en una corregida cuya proyección no cambió; «Está bien» en una fila con motivo pendiente (cambió, se aparta, especialidad, sin tomas, sin historia) y sin revisar. | «Usar N»: esperados y grupos pasan a lo nuevo. «Mantener»: conserva lo capturado. En los dos, `suggested_*` queda con lo nuevo. «Usar sugerido»: esperados y grupos de la proyección vigente (con paquetes, paquetes más sueltos). Las tres dejan la fila revisada (`reviewed_at`, `reviewed_by`) y bitácora. | Nadie |
| 6 | Coordinador | «Propuesta de carrera», bloque «Paquetes de primer semestre» y panel del paquete | `CreateProposalPackage`, `UpdateProposalPackage`, `DeleteProposalPackage` (composición); `SetPackageCount` y `UpdateProposalIntake` (por columna) | Composición: `academic_load.proposal.submit` (cualquier coordinador de la carrera en la modalidad). Cuentas y nuevo ingreso: `academic_load.proposal.update` sobre el campus (M7). Propuesta en borrador o regresada; ninguna materia de un departamento que ya aceptó. Cuenta 0 a 30; nuevo ingreso 0 a 1000. | Paquetes con código `P1`, `P2`…, materias y cuenta por campus (la tocada queda corregida). Recalcula `package_groups` y los grupos de las filas afectadas; corregir el nuevo ingreso mueve los paquetes sin tocar y los esperados de las filas sin tocar de primer semestre. Borrar un paquete es físico (la bitácora lo conserva). | Nadie |
| 7 | Coordinador | «Propuesta de carrera», columna de un campus inactivo, «Dejar en 0» | `UpdateProposalItem::zeroRequestedGroups` | `academic_load.proposal.submit`; el campus de la fila inactivo o borrado (M14); las guardas del paso 4 (propuesta editable, parte sin aceptar). | Grupos pedidos y de paquetes de la fila en 0; la fila queda corregida. | Nadie |
| 8 | Coordinador | «Propuesta de carrera», «Enviar» con confirmación | `SubmitCareerProposal` | `academic_load.proposal.submit`. Propuesta en borrador o regresada; otra vez modalidad activa, periodo abierto y carrera ofrecida; al menos una materia con grupos; cada campus donde se piden grupos activo y ofreciendo la carrera (HC-13). Catálogos sin validar de un departamento: solo aviso. No revisa el estado de la carga de los departamentos involucrados: se envía o reenvía aunque su carga ya esté en asignación o después. | Una parte `pending` por departamento con materias con grupos; la aceptada se queda; la regresada vuelve a pendiente sin comentario; la de un departamento sin grupos se borra. Estado `submitted`, o `accepted` si todas las que quedan ya estaban aceptadas. `submitted_by`, `submitted_at`. Bitácora. | En cola: al jefe de cada departamento con parte pendiente (titulares de `academic_load.proposal_review.decide`), «(carrera) envió su propuesta» (o «reenvió») con cuántas materias y grupos le pide, que lleva a la bandeja; a los demás coordinadores de la carrera, «(nombre) envió la propuesta de (carrera)». Campana. |
| 9 | Jefe de departamento | «Bandeja del departamento», `/academic-load/inbox` (`?depto=`, `?carrera=`, `?campus=` como filtro), «Aceptar» con confirmación | `AcceptProposalReview` | `academic_load.proposal_review.decide`. Parte pendiente con la propuesta enviada o regresada; HC-14 (los catálogos que el admin abrió en el periodo, validados: docentes y salones del departamento, y materias, planes y carreras de Servicios Escolares); la carga del departamento en el periodo y la modalidad existe, en cualquier estado (solo si está en borrador la pasa a propuesta); cada campus donde la parte pide grupos sigue activo (HC-13). La parte se acepta completa, con todos sus campus. | Parte `accepted` con quién y cuándo. Propuesta `accepted` si estaba enviada y no queda parte sin aceptar. Si la carga sigue en `draft`, en la misma transacción pasa a `proposed` (`ProposeLoad`, HC-14 y HC-20); si no puede, no se acepta nada. Bitácora (con `self_approval` si acepta quien la envió, AZ-01). | A nadie; el evento `ProposalReviewAccepted` dispara el paso 10 |
| 10 | Nexus | Después del commit del paso 9, en la misma petición | `CreateGroupsFromProposal` (listener `CreateGroupsOnPartAccepted`) | Filas de la propuesta con grupos, con campus, de materias del departamento. La fila sin campus (columna única de una modalidad sin salones) todavía no crea grupos. Idempotente: solo crea los que faltan. | Por fila: un grupo por cada paquete y número que abre el campus, más los sueltos; cada uno `planned`, con clave provisional, la carrera de la propuesta como dueña, el campus de la fila, capacidad del salón por defecto de la materia (o el tamaño objetivo) y el cupo de la carrera dueña igual a la capacidad. Bitácora por grupo. | Evento `GroupsCreated`: Staffing recalcula el ranking |
| 11 | Jefe de departamento | «Bandeja del departamento», «Regresar» con comentario | `ReturnProposalReview` | `academic_load.proposal_review.decide`. Parte pendiente con la propuesta enviada o regresada; comentario de 1 a 1000 caracteres. No exige catálogos ni toca la carga. | Parte `returned` con comentario, quién y cuándo; propuesta `returned`. Bitácora. | En cola: a todos los coordinadores de la carrera en la modalidad, «(departamento) regresó tu propuesta» con el comentario, que lleva a la propuesta. Campana. |
| 12 | Coordinador | «Propuesta de carrera» | Pasos 4 a 8 otra vez (reenviar) | Lo de cada paso | Lo de cada paso | Al reenviar, «(carrera) reenvió su propuesta» a los departamentos con parte pendiente (no a los que ya aceptaron) |
| 13 | Jefe, JPD, Subdirección, coordinador | «Demanda por materia», `/academic-load/demand` | Solo lectura (`DemandBoardQuery`) | `academic_load.demand.view_department` (lente del departamento) o `.view_career` (lente de la carrera) | Nada | Nadie |
| 14 | Subdirección | «Precisión de la proyección», `/academic-load/forecast-accuracy`, «Evaluar un periodo» | `RequestForecastEvaluation` → `RunForecastEvaluation` → `EvaluateForecast` | `academic_load.forecast_evaluation.run`. DM-28: periodo ordinario (no verano), campus solo en modalidad con salones, kárdex del periodo. DM-29: si ya hay una igual en curso, la devuelve. | Una evaluación `queued` → `running` → `done` o `failed`, con filas por carrera, campus y materia (proyectado «como si», elegibles, real) y métricas. No cambia la proyección ni las propuestas. | Al terminar o fallar, a quien la pidió: «La evaluación de (periodo) está lista» o «… no terminó». Campana. |

## Reglas que aplican

- `HC-13` — la propuesta solo tiene columnas en campus donde se ofrece la carrera; no se envían ni se aceptan grupos
  pedidos en un campus inactivo o que ya no ofrece la carrera (`ProposalAvailability`, `AcceptProposalReview`).
- `HC-14` — aceptar la parte exige validados los catálogos que el admin abrió en el periodo: docentes y salones del
  departamento (salones solo si la modalidad los usa) y materias, planes y carreras de Servicios Escolares
  (`CatalogsValidated`; con ninguno abierto no falta nada, CV9). Enviar con catálogos pendientes solo da aviso. También
  lo exige la carga al salir de borrador.
- `HC-20` — la carga sale de borrador con la primera parte aceptada del departamento (`ProposalPartAccepted`).
- `HC-18` — la bitácora no se edita; las partes reiniciadas o borradas al reenviar quedan en la bitácora del envío.
- `DM-01` a `DM-07` — la fórmula de la proyección (`DemandForecaster`, versión `v2`): elegibles por tramo, tasas del
  mismo tipo de periodo, repetidores, nuevo ingreso solo en primer semestre y dos tamaños de grupo.
- `DM-08` — la diferencia grande entre lo sugerido y lo capturado se resalta, sin bloquear.
- `DM-09` — paquetes de primer semestre: cada paquete abre un grupo de cada una de sus materias por cada uno que abre
  el campus.
- `DM-20` a `DM-29` — la evaluación de la precisión: «como si», error ponderado, alcance y cuándo se puede pedir.
- `M6` y `M7` — una propuesta por carrera y modalidad; cada coordinador con campus solo cambia lo de su campus.
- `M14` — en un campus inactivo solo se deja en cero.
- `MS18` — los avisos de enviar y regresar van a todos los coordinadores de la carrera en la modalidad.
- `AZ-01` — quien envió puede aceptar su parte; la bitácora lo marca.
- `MN-06` — el jefe y el JPD solo ven y abren la bandeja (y su aviso en la campana) mientras alguna de las cargas de
  su departamento en el periodo, de cualquier modalidad, está en borrador o en propuesta (la etapa «Propuesta por
  carrera»). Si todas ya pasaron a asignación o más adelante, una parte que quede pendiente después (la propuesta se
  envía o se reenvía más tarde) no la puede decidir el jefe; el JPD tampoco abre la bandeja, y Subdirección y el
  directivo la ven sin el permiso de decidir: solo la decide el administrador. Ninguna guarda del cierre de la carga
  revisa partes pendientes. Si otra carga del departamento sigue en esa etapa, la bandeja se abre y deja aceptar
  también la parte de la modalidad cuya carga ya avanzó.
- `MN-09` — por omisión, el menú del jefe de departamento académico solo muestra Mi espacio, «Validar catálogos» y
  «Validar la carga» (`DepartmentHeadFocus`).

## Lo que hace solo el sistema

- **Cálculo de la proyección** (`ComputeDemandForecasts`, cola): lo encolan `QueueForecastsOnTermOpened` (después del
  commit de la apertura), `QueueForecastsOnProgressRefreshed` y `RecalculateForecastsOnSettingsUpdated`. Al terminar,
  `DemandForecastsComputed` (después del commit) despierta, en cola, a `SyncProposalsOnForecastsComputed` (paso 2) y a
  `NotifyReanalysisAvailableOnForecastsComputed` ([flujo 17](17-reanalisis.md)).
- **Avisos de la propuesta**: `CareerProposalSubmitted` → `NotifyDepartmentsOnProposalSubmitted` (cola,
  `NotifyProposalSubmitted`); `CareerProposalReturned` → `NotifyCoordinatorsOnProposalReturned` (cola,
  `NotifyProposalReturned`). Todos a la campana ([flujo 04](04-correo-y-notificaciones.md)).
- **Grupos al aceptar**: `ProposalReviewAccepted` (después del commit) → `CreateGroupsOnPartAccepted` (en la misma
  petición, no en cola) → `CreateGroupsFromProposal`.
- **Evaluación de la precisión**: `RunForecastEvaluation` (cola, un intento, única por periodo, modalidad y campus),
  avisa con `ForecastEvaluationFinished`. El comando `academic-load:evaluate-forecast` la corre sin usuario y sin aviso.
- Se disparan sin que hoy los escuche ningún módulo: `CareerProposalStarted`, `ProposalItemUpdated`, `ProposalItemReviewed`,
  `ProposalPackagesChanged` y `ProposalSuggestionsSynced`.

Lo que sigue: horarios de los grupos en [Horarios y motor](10-horarios-y-motor.md); juntar peticiones de varias
carreras en la pestaña «Paralelos» de la bandeja en [Cupos, acuerdos y salones](11-cupos-acuerdos-y-salones.md); el
estado de la carga en [Estados de la carga](09-estados-de-la-carga.md).

## Dónde está en el código

- Proyección: `app/Modules/Demand/Actions/RefreshDemandForecasts.php`, `app/Modules/Demand/Jobs/ComputeDemandForecasts.php`,
  `app/Modules/Demand/Rules/DemandForecaster.php`, `app/Modules/Demand/Listeners/`, `app/Modules/Demand/Events/DemandForecastsComputed.php`.
- Propuesta: `app/Modules/AcademicLoad/Actions/Proposals/` (`StartCareerProposal`, `UpdateProposalItem`,
  `ResolveForecastChange`, `MarkProposalItemReviewed`, `SubmitCareerProposal`, paquetes, `SyncProposalSuggestions`,
  `SyncProposalIntakes`), `app/Modules/AcademicLoad/Rules/ProposalSuggestionState.php`, `ProposalAvailability.php`.
- Bandeja: `app/Modules/AcademicLoad/Actions/Proposals/AcceptProposalReview.php`, `ReturnProposalReview.php`,
  `NotifyProposalSubmitted.php`, `NotifyProposalReturned.php`, `app/Modules/AcademicLoad/Rules/ProposalReviewRules.php`.
- Grupos: `app/Modules/Scheduling/Actions/CreateGroupsFromProposal.php`, `app/Modules/Scheduling/Listeners/CreateGroupsOnPartAccepted.php`.
- Evaluación: `app/Modules/AcademicLoad/Actions/RequestForecastEvaluation.php`, `EvaluateForecast.php`,
  `app/Modules/AcademicLoad/Jobs/RunForecastEvaluation.php`.
- Enums: `app/Modules/AcademicLoad/Enums/` (`ProposalStatus`, `ProposalReviewStatus`, `InboxStatus`,
  `SuggestionState`, `ForecastReason`, `ForecastEvaluationStatus`, `DemandProposalState`, `ProposalTileState`).
- Pantallas: `app/Modules/AcademicLoad/Livewire/pages/proposal`, `inbox`, `demand`, `forecast-accuracy`.
- Policies: `CareerProposalPolicy`, `ProposalReviewPolicy`, `DemandBoardPolicy`, `ForecastEvaluationPolicy`
  (`app/Modules/AcademicLoad/Policies/`); permisos y menú en `AcademicLoadServiceProvider`.
- Pruebas: `tests/Feature/AcademicLoad/` (`StartCareerProposalTest`, `UpdateProposalItemTest`,
  `SubmitCareerProposalTest`, `AcceptProposalReviewTest`, `ReturnProposalReviewTest`, `SyncProposalSuggestionsTest`,
  `ProposalPackagesTest`, `ResolveForecastChangeTest`, `ReviewProposalForecastTest`, `RunForecastEvaluationTest`),
  `tests/Unit/AcademicLoad/ProposalSuggestionStateTest.php`.
