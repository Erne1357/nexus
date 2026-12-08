# Solicitudes de cambio de horario o de salón

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

Con la carga del departamento en Asignación o Ajustes, el docente asignado a un grupo (desde «Mi carga») o la
coordinación de la carrera dueña del grupo (desde «Solicitudes de cambio») pide un cambio de horario o de salón. Nexus
guarda la solicitud pendiente y calcula su impacto. El jefe del departamento la rechaza o la aprueba: tal como se pidió
si no deja choques duros, o con una alternativa que calcula el motor en la cola. Aprobar pasa la carga de Asignación a
Ajustes. Después, quien aplica (la coordinación si es de horario, el jefe si es de salón) escribe el cambio o lo marca
aplicado, y al aplicar la última aprobada la carga vuelve sola a Asignación, lista para cerrarse
([Validación, cierre y aprobación](15-validacion-cierre-y-aprobacion.md)).

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Docente | `staffing.change_request.request_own` (personal: el docente asignado hoy al grupo) | Pide un cambio en un grupo suyo desde «Mi carga» y ve sus solicitudes ahí. |
| Coordinador de carrera | `staffing.change_request.request` y `staffing.change_request.apply_schedule` (modalidad, campus y carrera dueña del grupo) | Pide un cambio en un grupo de su carrera; aplica las solicitudes de horario aprobadas; ve las de horario de su carrera. |
| Jefe de departamento | `staffing.change_request.view`, `staffing.change_request.decide` y `staffing.change_request.apply_room` (modalidad y departamento; el de aplicar, además, el campus del grupo) | Recibe la solicitud, recalcula su impacto, pide alternativas al motor, aprueba o rechaza; aplica las de salón. |
| Jefe de proyecto docente, Subdirección y directivo | `staffing.change_request.view` | Solo ven las solicitudes del departamento. |
| Coordinación de otra carrera | `staffing.change_request.apply_schedule` sobre su carrera | Recibe un aviso cuando la alternativa elegida mueve un grupo de su carrera. |
| Admin | Todos los permisos (concesión implícita) | Puede hacer todo lo anterior. |
| Nexus (automático) | — | Calcula el impacto, corre el motor en la cola, mueve la carga entre Asignación y Ajustes y manda los avisos. |

### Cómo llega cada quien a la pantalla

«Solicitudes de cambio» (`/staffing/change-requests`) está en el menú en Carga académica › Asignación para quien puede
ver, decidir o aplicar alguna; solo mientras el periodo tenga una carga en curso (MN-04) y, para coordinadores,
Subdirección y directivos, mientras la carga académica esté visible (MN-05). El docente pide desde Mi espacio › «Mi carga»
y no tiene la entrada en el menú.

- **Jefe de departamento enfocado** (MN-09): con su perfil de jefe de un departamento académico y el parámetro «Jefes
  de departamento enfocados en validar» (`core.department_heads_focused`) encendido, que es lo de fábrica, su menú solo
  trae Inicio, Mi espacio, «Validar catálogos» y «Validar la carga»: no tiene «Solicitudes de cambio». La pantalla le
  abre por enlace: desde la campana («Solicitud de cambio de horario/salón» al pedirse una; «Hay un cambio aprobado por
  aplicar» en las de salón), desde «Cierre de la carga» con «Ir a …» en «Solicitudes de cambio pendientes», o con la
  dirección. Con el parámetro apagado la ve en el menú según su etapa.
- **Jefe y JPD, por etapa** (MN-06): ven y abren la pantalla (menú, campana y enlaces) solo si la carga de su
  departamento está en una etapa de la pantalla: asignación, cierre, publicación o re-análisis. Con la carga en
  Asignación o Ajustes siempre se cumple. Con la carga académica oculta la siguen viendo si «Mostrar a jefes y JPD las
  pantallas de su etapa» está encendido.
- **Coordinación**: la tiene en el menú (con el permiso de aplicar las de horario). El aviso «Hay un cambio aprobado por
  aplicar» de una de horario la lleva al editor de horarios con el grupo; desde la franja «Por colocar» del editor
  vuelve a la solicitud. Con la carga académica oculta no la abre.
- **Docente**: los avisos de su solicitud (aprobada, rechazada, aplicada) lo llevan a «Solicitudes de cambio» con ella
  abierta; el aviso de que cambió el horario de sus grupos lo lleva a «Mi carga».

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    subgraph PIDE["Quien pide: docente del grupo o coordinación de la carrera"]
        P1(["Pide un cambio de horario o de salón"])
        P2(["Recibe en la campana la decisión y la aplicación"])
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Carga en Asignación o Ajustes y grupo activo?"}
        S0(["No se guarda: la pantalla dice por qué"])
        S2[["Guarda la solicitud pendiente y calcula su impacto"]]
        S3[["Aprueba y pasa la carga a Ajustes si estaba en Asignación"]]
        S4{"¿Queda otra aprobada sin aplicar en la carga?"}
        S5{"¿Hay choques duros o grupos sin horario?"}
        S6[["Regresa la carga a Asignación"]]
        E2(["Aplicada; la carga sigue en Ajustes"])
        E3(["Aplicada; la carga vuelve a Asignación"])
    end
    subgraph JEFE["Jefe de departamento"]
        J1["Abre la solicitud y revisa su impacto"]
        J2{"¿La aprueba?"}
        J3["Rechaza con comentario"]
        E1(["Rechazada"])
        J4{"¿Lo pedido deja choques duros?"}
        J5["Aprueba lo pedido"]
        J6["Busca alternativas del motor y elige una"]
    end
    subgraph APLICA["Quien aplica: coordinación si es de horario, jefe si es de salón"]
        A1["Aplica el cambio o lo marca aplicado"]
    end
    P1 --> S1
    S1 -->|"no"| S0
    S1 -->|"sí"| S2
    S2 -.->|"avisa"| J1
    J1 --> J2
    J2 -->|"no"| J3
    J3 --> E1
    J3 -.->|"avisa"| P2
    J2 -->|"sí"| J4
    J4 -->|"no"| J5
    J4 -->|"sí"| J6
    J5 --> S3
    J6 --> S3
    S3 -.->|"avisa"| A1
    S3 -.->|"avisa"| P2
    A1 --> S4
    A1 -.->|"avisa"| P2
    S4 -->|"sí"| E2
    S4 -->|"no"| S5
    S5 -->|"sí"| E2
    S5 -->|"no"| S6
    S6 --> E3
```

### Etapa: alternativas del motor

Solo para una solicitud pendiente cuya propuesta deja choques duros. El cálculo corre en la cola; mientras tanto la
pantalla pregunta cada 2 segundos.

```mermaid
flowchart TB
    subgraph JEFE["Jefe de departamento"]
        J1(["Pulsa «Buscar alternativas»"])
        J2["Revisa las pestañas y aprueba con una"]
        J3["Rechaza, o libera lugar y busca otra vez"]
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Pendiente, con horario o salón concreto, choques duros y sin otro cálculo?"}
        S0(["No se piden: la pantalla dice por qué"])
        S2[["Deja el cálculo en la cola: «En cola»"]]
        S3{"¿Empezó antes de 30 minutos?"}
        S4[["El motor busca la cadena y el grupo solo: «Calculando…»"]]
        S5{"¿Terminó a tiempo, sin error y sigue pendiente?"}
        F1(["Fallido: se pueden volver a pedir"])
        S6{"¿Quedó alguna sin choques duros nuevos?"}
        N1[["Sin alternativa"]]
        R1[["Listas: hasta tres alternativas"]]
        S7{"¿Sus grupos y lo que los rodea siguen igual?"}
        X1(["«Esto cambió…»: hay que volver a pedirlas"])
        S8[["Aprueba con la alternativa elegida"]]
    end
    subgraph COORD["Coordinación de otra carrera"]
        C1(["Recibe aviso si la cadena mueve un grupo suyo"])
    end
    J1 --> S1
    S1 -->|"no"| S0
    S1 -->|"sí"| S2
    S2 --> S3
    S3 -->|"no"| F1
    S3 -->|"sí"| S4
    S4 --> S5
    S5 -->|"no"| F1
    S5 -->|"sí"| S6
    S6 -->|"no"| N1
    S6 -->|"sí"| R1
    N1 --> J3
    R1 --> J2
    J2 --> S7
    S7 -->|"no"| X1
    S7 -->|"sí"| S8
    S8 -.->|"avisa"| C1
```

### Etapa: aplicar y regresar la carga

```mermaid
flowchart TB
    subgraph APLICA["Quien aplica: coordinación si es de horario, jefe si es de salón"]
        A1(["Abre la solicitud aprobada"])
        A2{"¿Se aprobó con una alternativa del motor?"}
        A3["Pulsa «Aplicar la alternativa»"]
        A4["Acomoda el cambio a mano en el editor"]
        A5["Pulsa «Marcar como aplicada»"]
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿La alternativa sigue vigente?"}
        S2[["Escribe las sesiones de todos sus grupos"]]
        S3[["Deja la solicitud aplicada"]]
        S4{"¿Queda otra aprobada sin aplicar en la carga?"}
        S5{"¿Hay choques duros o grupos sin horario?"}
        S6[["Regresa la carga a Asignación"]]
        E1(["La carga sigue en Ajustes"])
        E2(["La carga vuelve a Asignación"])
    end
    subgraph DOC["Docentes y quien pidió"]
        D1(["Docentes cuyos grupos cambiaron de horario"])
        D2(["Quien pidió: «Tu cambio ya se aplicó»"])
    end
    A1 --> A2
    A2 -->|"sí"| A3
    A2 -->|"no"| A4
    A3 --> S1
    S1 -->|"no"| A4
    S1 -->|"sí"| S2
    S2 --> S3
    A4 --> A5
    A5 --> S3
    S2 -.->|"avisa"| D1
    S3 -.->|"avisa"| D2
    S3 --> S4
    S4 -->|"sí"| E1
    S4 -->|"no"| S5
    S5 -->|"sí"| E1
    S5 -->|"no"| S6
    S6 --> E2
```

## Estados

### La solicitud (`ChangeRequestStatus`)

```mermaid
stateDiagram-v2
    [*] --> pending : El docente o la coordinación la pide
    pending --> rejected : El jefe la rechaza con comentario
    pending --> approved : El jefe aprueba lo pedido o una alternativa del motor
    approved --> applied : Quien aplica la escribe o la marca aplicada
    rejected --> [*]
    applied --> [*]
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `pending` | «Pendiente» (reloj, advertencia) | Espera la decisión del jefe. Cuenta como abierta. |
| `approved` | «Aprobada» (palomita, info) | El jefe la aprobó; falta aplicarla en el horario o en el salón. Cuenta como abierta. |
| `rejected` | «Rechazada» (error) | El jefe la rechazó con un comentario. Final. |
| `applied` | «Aplicada» (éxito) | Quien aplica escribió el cambio o lo marcó aplicado. Final. |

No hay otra salida: una solicitud aprobada no se puede rechazar ni volver a pendiente; solo pasa a aplicada. Las filas
nunca se borran.

### El cálculo de alternativas (`ChangeAlternativesStatus`, en `change_requests.alternatives.status`)

```mermaid
stateDiagram-v2
    [*] --> computing : El jefe pide alternativas
    computing --> ready : El motor dio al menos una
    computing --> none : El motor no encontró ninguna
    computing --> failed : Falló, se venció o la solicitud ya se decidió
    ready --> computing : El jefe las pide otra vez
    none --> computing : El jefe las pide otra vez
    failed --> computing : El jefe las pide otra vez
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| sin `alternatives` | Botón «Buscar alternativas» (o deshabilitado: «Lo pedido no deja choques duros») | Nunca se pidieron. |
| `computing` sin `started_at` | «En cola · Espera su turno» y «Las alternativas esperan en la cola…» | El job todavía no empieza. La cola `default` la comparten las corridas del motor. |
| `computing` con `started_at` | «Calculando… · El motor está buscando» | El job está corriendo. |
| `ready` | Una pestaña por alternativa (A, B, C) junto a «Lo pedido», con su veredicto y puntaje | Hay de 1 a 3 alternativas sin choques duros nuevos. |
| `none` | «Sin alternativa · Ninguna sin choques duros» | El motor no encontró acomodo; el motivo viene del motor. |
| `failed` | «El motor no pudo buscar alternativas.» con el motivo y «Buscar otra vez» | Falló el motor, la solicitud ya no se podía decidir, la propuesta ya no dejaba choques, o se decidió mientras se calculaba. |
| `computing` vencido | Igual que `failed`: «El cálculo de las alternativas no terminó a tiempo: vuelve a pedirlas.» | Esperó más de 1 800 s en la cola sin empezar, o empezó hace más de 240 s sin terminar. No se escribe: lo calcula `ChangeAlternativesStatus::of()` al leer. |

«Esto cambió…» no es un estado guardado: es lo que dice la pantalla cuando, al elegir o al aplicar una alternativa, la
revisión encuentra que sus grupos o lo que los rodea ya no son los mismos. Las pestañas se marcan «Vencida» y se ofrece
«Buscar otra vez».

### Qué bloquea una solicitud abierta

| Mientras la solicitud está… | Bloquea | No bloquea |
|---|---|---|
| Pendiente o aprobada | Cerrar la carga del departamento (un motivo por tipo: «N solicitudes de cambio pendientes…», «N aprobadas sin aplicar…»). Cancelar el grupo («Resuelve primero la solicitud de cambio de …»). Que el mismo docente abra otra en ese grupo. | Editar el horario del grupo en el editor, asignar o quitar docente, pedir otras solicitudes (de la coordinación, o del docente en otros grupos). |
| Aprobada sin aplicar | Además, que la carga regrese de Ajustes a Asignación por «Volver a asignación» o sola al aplicar otra (las dos la vetan). | La apertura de la carga por una orden de selección o por el comando del administrador, que no revisa solicitudes. |

### Cómo sale la carga de Ajustes

Desde Ajustes la única transición del diagrama es a Asignación (`LoadStatus::transitions()`); desde Ajustes no se
cierra ni se publica. El código tiene tres vías para ese regreso:

| Vía | Quién y dónde | Vetos |
|---|---|---|
| Al aplicar la última solicitud aprobada (`MarkChangeRequestApplied` → `ReturnToStaffing`) | Nexus, después de que quien aplica escribe o marca aplicada la última aprobada de la carga. | Cualquier choque duro en los grupos de la carga (sin HC-03 ni HC-12 mientras `scheduling.closing_waives_planned_conflicts` esté encendido) y, con bloques de tiempo, grupos sin horario (`BlockStaffingWithHardConflicts`); solicitudes aprobadas sin aplicar (`BlockReturnWithApprovedChangeRequests`). Si la vetan, la carga se queda en Ajustes. |
| «Volver a asignación» (`ReturnToStaffing`) | El jefe del departamento en «Cierre de la carga» (`academic_load.load.start_staffing`). | Los mismos. |
| Abrir la carga a la selección (`OpenLoadForSelection`) | Al publicar una orden de selección que incluye la carga (`PublishSelection`, con `staffing.selection.manage`; de fábrica, el admin), o con el comando de servidor `academic-load:open-without-selection` (SEL-20). | Ninguno: no pasa por los vetos de Scheduling ni de Staffing. Deja la fila de `load_transitions` y la bitácora. |

A Ajustes se llega con choques HC-03 (empalme del alumno tipo) o HC-12 (horas semanales del grupo) cuando ya estaban
en Asignación (aparecieron después de entrar, o la carga entró por la selección, que no revisa choques) y se aprueba una
solicitud, porque aprobar solo bloquea los choques que el cambio agrega; o cuando Subdirección reabre una carga cerrada,
aprobada o publicada que los tenía, porque el cierre no los cuenta.

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Docente | «Mi carga», `/mi-espacio/mi-carga` (`staffing.my-load`): «Solicitar cambio» abre un modal con el grupo, «Qué quieres cambiar» (Horario o Salón), «Qué propones», «Horario propuesto» (precargado con las sesiones de hoy del grupo) o «Salón propuesto (opcional)», y «Motivo». | `RequestChange` | Ser el docente asignado hoy al grupo (`ChangeRequestPolicy::create`, `staffing.change_request.request_own`). Carga académica visible (MN-05; si no, la pantalla queda de solo lectura y la Action da 403). Grupo no cancelado. Carga del departamento del grupo en la modalidad en Asignación o Ajustes. Sin otra solicitud abierta suya en ese grupo (también lo garantiza un índice único). Propuesta y motivo con texto, hasta 500 caracteres. Sesiones propuestas: día 1 a 7, inicio antes que fin, en los días y bloques de la modalidad si usa bloques, sin empalmarse entre sí. Salón propuesto: uno activo del campus del grupo, por clave. | Crea la solicitud en `pending` con `teacher_id`, la foto de las sesiones de hoy (`current`) y lo propuesto (`proposed`: `description` y, si se dieron, `sessions` o `room` y `room_id`). Bitácora `requested`. | Jefes del departamento (`ChangeRequested`, campana). |
| 2 | Coordinador | «Solicitudes de cambio», `/staffing/change-requests` (`staffing.change-requests`; menú Carga académica › Asignación): «Nueva solicitud», mismo modal con la lista de grupos. | `RequestChange` | `staffing.change_request.request` sobre la modalidad, el campus y la carrera dueña del grupo. El modal ofrece los grupos no cancelados de su carrera en el periodo, la modalidad y el campus del filtro, de cualquier departamento con la carga en Asignación o Ajustes (`ChangeRequestsQuery::requestableGroups`); sin ninguno, el botón se deshabilita con «No hay grupos de tu carrera con la carga en Asignación o Ajustes.». Las mismas reglas del paso 1, salvo la de una abierta por docente: su solicitud no lleva docente. | Igual que el paso 1, sin `teacher_id`. La pantalla abre la solicitud nueva. | Jefes del departamento del grupo (`ChangeRequested`). |
| 3 | Nexus | Al guardar, después del commit. | `AssessChangeImpact::handle` | Si el cálculo falla, la solicitud queda guardada sin impacto. Solo se simula si trae sesiones o salón (`assessable`). | `impact`: choques duros y blandos por regla, grupos con los que choca (materia y docente), docentes afectados y `assessed_at`. Solo cuenta lo que el cambio agrega. Bitácora `impact_assessed`. | — |
| 4 | Jefe | «Solicitudes de cambio»: elige el departamento y la solicitud en la lista (pendientes, luego aprobadas, luego el resto). El detalle muestra las sesiones de hoy contra lo propuesto, «Impacto y alternativas», el motivo y el historial. | `AssessChangeImpact::handle` (al elegirla en la lista, o con «Recalcular impacto») | Pendiente y `staffing.change_request.decide` sobre la modalidad y el departamento. Los demás ven el impacto guardado, sin recalcular. | `impact` actualizado y su bitácora. | — |
| 5 | Jefe | Pie del detalle: comentario y «Rechazar». | `RejectChangeRequest` | `decide`. Comentario obligatorio, hasta 500 caracteres. Solicitud pendiente. Carga en Asignación o Ajustes. | `rejected`, `decided_by`, `decided_at`, `decision_comment`. La carga no cambia. Bitácora `rejected`. | Quien la pidió (`ChangeRequestRejected`, campana). |
| 6 | Jefe | Pie del detalle con la pestaña «Lo pedido»: «Aprobar» (o «Aprobar lo pedido» si hay alternativas), comentario opcional. | `ApproveChangeRequest` | `decide`. Pendiente. Carga en Asignación o Ajustes. Lo pedido se simula en ese momento y no puede dejar choques duros nuevos (CR-01); si los deja, el botón se deshabilita y la Action responde «No se puede aprobar: el cambio deja N choques duros. Recházala o busca alternativas del motor.». Una solicitud solo con texto se aprueba sin simular. | `approved`, `decided_by`, `decided_at`, `decision_comment`. Si la carga estaba en Asignación, `StartAdjusting` la pasa a Ajustes en la misma transacción (comentario «Solicitud de cambio aprobada»); en Ajustes no la toca. Bitácora `approved`. | Quien la pidió (`ChangeRequestApproved`) y quien la aplica (`ChangeRequestPendingApplication`): la coordinación de la carrera dueña en el campus del grupo si es de horario (el aviso lleva al editor con el grupo), los jefes del departamento si es de salón. Campana. |
| 7 | Jefe | «Impacto y alternativas»: «Buscar alternativas» (o «Buscar otra vez»). | `ProposeChangeAlternatives::handle` | `decide`. Pendiente. Carga en Asignación o Ajustes. Propuesta con sesiones o salón («La solicitud solo trae texto…» si no). Si hay impacto guardado, que tenga choques duros («El cambio no deja choques duros: se puede aprobar como se pidió.» si no); sin impacto guardado (porque falló al crearla) se acepta y lo revisa el cálculo en la cola. Ningún cálculo en curso que no haya vencido. | `alternatives` = `computing` con `calculation_id`, `requested_at` y `requested_by`; reemplaza las anteriores. Despacha `ComputeChangeAlternatives` después del commit. | — |
| 8 | Nexus (cola) | — | `ComputeChangeAlternatives` → `ProposeChangeAlternatives::compute` | Que ese cálculo siga siendo el vigente y no haya vencido. Vuelve a exigir lo del paso 7 con el impacto del momento. | Marca `started_at`. Pide al motor (heurística en PHP, 5 s por llamada) hasta 3 acomodos: la **cadena** (lo pedido fijo y se mueven los grupos con los que choca del mismo departamento, modalidad y campus; no se pide si lo pedido no suma las horas semanales del grupo) y el **grupo solo** (se mueve solo el grupo pedido). Descarta las que dejan el grupo como está o dejan un choque duro nuevo (salvo HC-07, HC-08 y HC-13, que se guardan aparte). Guarda `ready` (con las alternativas, sus huellas y el puntaje), `none` o `failed` con su motivo; si la solicitud ya no está pendiente, `failed` («La solicitud se decidió mientras se calculaban las alternativas.»). Bitácora `alternatives_proposed`. | — (la pantalla, que pregunta cada 2 s, avisa al jefe con un toast). |
| 9 | Jefe | Pestaña de una alternativa y «Aprobar con la alternativa A/B/C», comentario opcional. | `ChooseChangeAlternative` | `decide`. Pendiente. La alternativa es del cálculo vigente en `ready` (si no: «Esa alternativa ya no está…»). Sigue vigente: no mueve grupos de otro campus, sus sesiones no dejan choques duros nuevos (sin contar HC-07, HC-08 y HC-13), la huella de la entrada del motor es la guardada (SV-02) y, con los candados, la huella de las sesiones de todos sus grupos también. Si no: «Esto cambió desde que se calcularon las alternativas…». Luego, lo de aprobar del paso 6 sin el bloqueo de choques de lo pedido. | `alternatives.chosen` (id, quién, cuándo) y lo del paso 6. Bitácora `alternative_chosen` y `approved`. No escribe sesiones. | Quien la pidió («Tu solicitud de cambio se aprobó con otro acomodo») y quien la aplica («Hay un cambio aprobado por aplicar, con otro acomodo»), en la campana. Si la cadena mueve un grupo de otra carrera, a quienes aplican cambios de horario de esa carrera en su campus (`ChangeAlternativeMovesCareerGroup`, campana y correo al buzón de su puesto, o solo campana si otra copia ya lleva ese correo; con la carga académica oculta el correo no sale; lleva al editor con ese grupo). |
| 10 | Coordinación (horario) o jefe (salón) | Detalle de la aprobada con alternativa: «Aplicar la alternativa A/B/C». | `ApplyChosenAlternative` | `ChangeRequestPolicy::apply`: `staffing.change_request.apply_schedule` sobre la modalidad, el campus de hoy del grupo y su carrera dueña, o `staffing.change_request.apply_room` sobre la modalidad, el campus y el departamento. Aprobada con una alternativa. Sigue vigente (las mismas revisiones del paso 9). La carga del grupo editable y las reglas del editor (`ReplaceGroupSessions`). Si cambió algo: «Esto cambió desde que se aprobó la alternativa…» y no escribe nada. | Escribe las sesiones de todos los grupos de la alternativa, también los de otras carreras (`ReplaceGroupSessions`, con bitácora por grupo que nombra la solicitud). Guarda `alternatives.applied` (quién, cuándo y las sesiones de antes). Luego lo del paso 11. | Quien la pidió (`ChangeRequestApplied`). Cada docente activo cuyos grupos cambiaron de horario (`ChangeRequestMovedTeacherGroups`, campana y correo institucional; solo el correo si no tiene usuario). |
| 11 | Coordinación (horario) o jefe (salón) | «Abrir en el editor» (`/scheduling/editor?grupo=…`; con alternativa elegida agrega `&solicitud=…`, que pone la franja informativa «Por colocar») y, de vuelta, «Marcar como aplicada». | `MarkChangeRequestApplied` | `apply` (como en el paso 10). Solicitud aprobada. No revisa que el horario o el salón hayan cambiado. | `applied`, `applied_by`, `applied_at`. Bitácora `applied`. | Quien la pidió (`ChangeRequestApplied`, campana). |
| 12 | Nexus | Después de los pasos 10 y 11, fuera de su transacción. | `MarkChangeRequestApplied` → `ReturnToStaffing` | La carga del departamento en la modalidad está en Ajustes y no queda ninguna solicitud aprobada sin aplicar de ella; si la carga está en otro estado, solo se marca aplicada. Scheduling veta si la carga tiene grupos con cualquier choque duro (sin HC-03, empalme del alumno tipo, ni HC-12, horas semanales del grupo, mientras `scheduling.closing_waives_planned_conflicts` esté encendido) o, con bloques de tiempo, grupos sin horario. | La carga pasa a Asignación (comentario «Se aplicaron los cambios aprobados»). Si la vetan, la solicitud queda aplicada, la carga sigue en Ajustes y la pantalla muestra «La carga sigue en Ajustes: …» con los motivos. «Volver a asignación» del jefe, en [«Cierre de la carga»](15-validacion-cierre-y-aprobacion.md), pasa por el mismo veto: solo funciona cuando esos choques o grupos sin horario ya están corregidos. Las tres vías de salida de Ajustes están en «Cómo sale la carga de Ajustes». | — |

Quién ve qué en «Solicitudes de cambio»: la lista es de un departamento en el periodo de la credencial y la modalidad de
la pantalla, con el campus de hoy del grupo como filtro. El jefe, el JPD, Subdirección y el directivo ven todas las del
departamento; la coordinación, las de horario de los grupos de su carrera (y de su campus si su nombramiento lo tiene) y
las que pidió; el docente, las suyas. Quien no decide ve en el pie «La revisa el jefe del departamento.»; quien no aplica,
quién la aplica. La pantalla muestra arriba el estado de la carga del departamento y cuántas aprobadas faltan por
aplicar en todo el departamento.

## Reglas que aplican

- `HC-15` — no se cierra la carga con solicitudes pendientes; este código también la detiene con aprobadas sin aplicar
  (`BlockClosingWithPendingChangeRequests`).
- `P5` — decidir (aprobar, rechazar, pedir alternativas) exige la carga del departamento en Asignación o Ajustes
  (`ChangeRequestRules::acceptsRequests`).
- `CR-01` — el impacto se simula con el validador sin escribir sesiones; solo cuenta lo que el cambio agrega; aprobar lo
  pedido se bloquea si deja choques duros, simulando en el momento.
- `CR-02` — el motor propone hasta tres acomodos en la cola: una cadena (mismo departamento, modalidad y campus) y el
  grupo solo; nunca mueve grupos de otros departamentos ni de otro campus.
- `CR-03` — elegir una alternativa aprueba la solicitud por el mismo flujo de aprobar, si la alternativa sigue vigente.
- `CR-04` — «Aplicar la alternativa» escribe las sesiones de todos sus grupos de una vez y avisa a sus docentes.
- `SV-02` — la huella de la entrada del motor decide si una alternativa sigue vigente.
- `HC-07`, `HC-08`, `HC-13` — no dependen del acomodo: no descartan una alternativa y se guardan como problemas de la
  entrada (`ApplyPlan::INPUT_RULES`).
- `HC-12` — la cadena no se pide si lo pedido no suma las horas semanales del grupo (`ProposePlacements::pinnedProblem`).
- `MN-05` — con la carga académica oculta no se piden cambios (403) y «Mi carga» queda en solo lectura.
- `M8` — la solicitud no copia el campus: se lista, se filtra y se aplica con el campus de hoy de su grupo.
- `AZ-S17`, `MS6` — la coordinación con campus en su nombramiento pide, ve y aplica solo en grupos de su campus.

## Lo que hace solo el sistema

- **Impacto al crear** (`RequestChange` → `AssessChangeImpact`): síncrono, después del commit de la solicitud.
- **Cálculo de alternativas** (`ComputeChangeAlternatives`, cola `default`): un intento, hasta 120 s. Si se cae o se
  vence, `failed()` lo deja fallido. Un cálculo que no empezó en 1 800 s o no terminó 240 s después de empezar se da por
  fallido al leerlo, y lo que termine su job ya no se guarda. Mientras está en curso, la pantalla pregunta cada 2 s
  (`wire:poll`) y, al terminar, avisa al jefe con un toast.
- **La carga a Ajustes**: al aprobar con la carga en Asignación, `StartAdjusting` la cambia en la misma transacción.
- **La carga de regreso a Asignación**: al aplicar, si ya no queda una aprobada sin aplicar y la carga está en Ajustes
  (`ReturnToStaffing`), con el veto de Scheduling (`BlockStaffingWithHardConflicts`) y de Staffing
  (`BlockReturnWithApprovedChangeRequests`).
- **Guardas de otros procesos**: `BlockClosingWithPendingChangeRequests` (cerrar la carga) y
  `BlockCancellingWithOpenChangeRequests` (cancelar el grupo).
- **Avisos**: los de la solicitud (`ChangeRequested`, `ChangeRequestApproved`, `ChangeRequestRejected`,
  `ChangeRequestApplied`, `ChangeRequestPendingApplication`) van solo a la campana y llevan a «Solicitudes de cambio»
  con `?solicitud=`, salvo el de aplicar una de horario, que lleva al editor de horarios con el grupo. Los de una alternativa (`ChangeAlternativeMovesCareerGroup`, `ChangeRequestMovedTeacherGroups`)
  van a la campana y por correo, en cola después del commit: el de la coordinación, al buzón de su puesto (solo campana
  si otra copia del mismo puesto ya lleva ese correo; con la carga académica oculta el correo no sale); el del docente,
  a su correo institucional (solo el correo si no tiene usuario).
- **Al escribir sesiones** (`ReplaceGroupSessions`): `GroupScheduleChanged` por grupo, que recalcula los choques, la
  clave del grupo y el ranking.

## Dónde está en el código

- Actions: `app/Modules/Staffing/Actions/ChangeRequests/` (`RequestChange`, `AssessChangeImpact`,
  `ProposeChangeAlternatives`, `ChooseChangeAlternative`, `ApproveChangeRequest`, `RejectChangeRequest`,
  `ApplyChosenAlternative`, `MarkChangeRequestApplied`, `AppliedChangeRequest`, `NotifyChangeRequest`,
  `LocksChangeRequestScope`).
- Transiciones de la carga: `app/Modules/AcademicLoad/Actions/Transitions/StartAdjusting.php`, `ReturnToStaffing.php` y
  `OpenLoadForSelection.php`
  (la tabla completa en [Estados de la carga](09-estados-de-la-carga.md)).
- Enums: `app/Modules/Staffing/Enums/ChangeRequestKind.php`, `ChangeRequestStatus.php`, `ChangeAlternativesStatus.php`,
  `StaffingPermission.php`.
- Modelo y reglas: `app/Modules/Staffing/Models/ChangeRequest.php`, `app/Modules/Staffing/Rules/ChangeRequestRules.php`,
  `app/Modules/Staffing/Support/ChangeAlternatives.php`.
- Pantallas: `app/Modules/Staffing/Livewire/pages/change-requests/`, `app/Modules/Staffing/Livewire/pages/my-load/`,
  `app/Modules/Staffing/Livewire/Concerns/ProposesStructuredChange.php`, parciales en
  `app/Modules/Staffing/Views/change-requests/`.
- Lecturas: `app/Modules/Staffing/Queries/ChangeRequestsQuery.php`, `MyChangeRequestsQuery.php`,
  `ChangeAlternativesQuery.php`.
- Policy: `app/Modules/Staffing/Policies/ChangeRequestPolicy.php`; permisos y menú en
  `app/Modules/Staffing/StaffingServiceProvider.php`; lo que ve el jefe en el menú en
  `app/Modules/Core/Authorization/AcademicLoadVisibility.php` (MN-05, MN-06) y `DepartmentHeadFocus.php` (MN-09).
- Job: `app/Modules/Staffing/Jobs/ComputeChangeAlternatives.php`. Motor: `app/Modules/Solver/Actions/ProposePlacements.php`.
- Guardas: `app/Modules/Staffing/Listeners/BlockClosingWithPendingChangeRequests.php`,
  `BlockReturnWithApprovedChangeRequests.php`, `BlockCancellingWithOpenChangeRequests.php`.
- Avisos: `app/Modules/Staffing/Notifications/` (`ChangeRequest*`, `ChangeAlternative*`).
- Pruebas: `tests/Feature/Staffing/ChangeRequests/` (en especial `ChangeRequestPolicyTest.php`,
  `ApplyChangeRequestTest.php`, `ChangeAlternativesTest.php`, `ApplyChosenAlternativeTest.php`,
  `ChangeAlternativesPageTest.php`, `BlockClosingWithPendingChangeRequestsTest.php`,
  `BlockReturnWithApprovedChangeRequestsTest.php`).
