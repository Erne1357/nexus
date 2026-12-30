# Horarios y motor: de los grupos al horario sin choques

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

Cuando el jefe acepta la parte de su departamento en una propuesta de carrera, Nexus crea los grupos solos, con su
capacidad, el cupo de la carrera dueña y una clave provisional. Después, el coordinador, el jefe o el jefe de proyecto
docente acomodan sus sesiones en el editor de horarios, mientras el validador de choques revisa cada cambio y un job en
cola deja al día el tablero «Choques y avance». El jefe puede además pedirle al motor un horario completo de su carga y
aceptarlo. El proceso deja grupos con sesiones y choques calculados, listos para la asignación docente y el cierre.

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Coordinador de carrera | Rol `coordinador`: `scheduling.schedule.view`, `scheduling.group.manage`, `scheduling.session.edit` (sobre los grupos de su carrera dueña); `solver.career_run.view`, `solver.career_run.launch` | Acomoda las sesiones de los grupos de su carrera y los cambia de campus, desde «Editor de horarios»; lanza corridas de su carrera solo para explorar. `GroupPolicy` también le deja corregir la capacidad, pero las dos pantallas que la guardan piden permisos que no tiene (paso 6). |
| Jefe de departamento | Rol `jefe_departamento`: `scheduling.schedule.view`, `scheduling.group.manage`, `scheduling.session.edit`, `scheduling.room.assign`, `scheduling.quota.manage`, `scheduling.parallels.arrange`; `academic_load.load.close`; `solver.department_run.view`, `solver.department_run.launch`, `solver.department_run.apply` | Todo lo anterior en los grupos de su departamento, y además corrige su capacidad; cancela grupos (desde «Paralelos» y el re-análisis) y justifica grupos al cerrar. Tiene los permisos de lanzar y aceptar corridas de la carga de su departamento, pero con su perfil de jefe no abre «Corridas del motor» (ver abajo). |
| Jefe de proyecto docente | Rol `jefe_proyecto_docente`: `scheduling.schedule.view`, `scheduling.session.edit`, `scheduling.room.assign`, `scheduling.quota.manage` | Acomoda sesiones y corrige la capacidad; no crea, cambia de campus ni cancela grupos, y no tiene permisos del motor. |
| Subdirección | `scheduling.schedule.view`; `academic_load.load.close`; `solver.department_run.view`, `solver.career_run.view`, `solver.setting.update` | Ve horarios, tablero y corridas; justifica grupos al cerrar; cambia los parámetros del motor (pesos, motor por modalidad, tiempos). |
| Directivo | `scheduling.schedule.view`; `solver.department_run.view`, `solver.career_run.view` | Solo consulta. |
| Admin | Concesión implícita de todos los permisos; comandos de consola | Carga proyecciones de carga, pone nombres propios a grupos, recalcula choques y limpia archivos del motor por consola. |

El alcance lo decide `GroupPolicy`: se ve toda la modalidad aunque el puesto tenga un campus (MS6), pero se escribe solo
en el campus del puesto. El coordinador actúa sobre los grupos cuya carrera dueña es la suya; el jefe, sobre los que su
departamento imparte (GD-01: por omisión los de las materias de su departamento; la coordinación puede pasar un grupo a otro
departamento).

**Lo que ve cada actor en el menú, con los parámetros por omisión.**

- **Coordinador, Subdirección y directivo:** «Editor de horarios» y «Choques y avance» mientras el periodo tenga alguna carga sin
  publicar (una en re-análisis cuenta; MN-04), y «Corridas del motor» si ven corridas. Si el admin oculta la carga
  académica («Mostrar la carga académica», `core.academic_load_visible`), no las ven ni las abren (MN-05).
- **Jefe de departamento y jefe de proyecto docente, con su perfil activo:** solo las pantallas de la etapa en que está
  la carga de su departamento (MN-06, `AcademicLoadVisibility::ROUTE_STAGES` y `LoadStatus::stages()`). «Editor de horarios» y
  «Choques y avance» les abren con la carga en borrador, propuesta, asignación, ajustes o re-análisis; con la carga
  cerrada, aprobada o publicada responden 403. «Corridas del motor» no es de ninguna etapa: no la ven ni la abren nunca
  (403) y los avisos de corridas no les salen en la campana. Así, con los permisos de fábrica, las corridas de la carga de
  un departamento solo las lanza y acepta en pantalla el admin; el coordinador lanza las de su carrera.
- **Jefe de un departamento académico, además:** está «enfocado en validar» (MN-09, `core.department_heads_focused`,
  encendido por omisión). Su menú solo muestra Inicio, Mi espacio, «Validar catálogos» y la validación de la carga de su
  departamento: «Editor de horarios» y «Choques y avance» no salen en su menú, aunque le abren por un enlace o un aviso si su etapa
  lo permite. El jefe de proyecto docente no se enfoca.

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    INI(["El jefe acepta la parte de su departamento"])
    subgraph SIS["Nexus (automático)"]
        S1[["Crea los grupos planeados con clave provisional"]]
        S2[["Recalcula la clave por la hora de inicio"]]
        S3[["Recalcula los choques de la modalidad"]]
        S4[["Corre el motor en cola"]]
        S5[["Escribe el horario aceptado en cola"]]
    end
    subgraph EDIT["Coordinador, jefe o jefe de proyecto docente"]
        E1["Acomoda sesiones en el editor de horarios"]
        E2["Revisa pendientes en «Choques y avance»"]
    end
    subgraph JEFE["Quien lanza y acepta corridas de la carga"]
        J1["Lanza una corrida del motor de la carga"]
        J2["Compara la corrida lista y la acepta"]
    end
    FIN(["Sigue en asignación docente y cierre"])
    INI --> S1
    S1 --> S3
    S1 --> E1
    E1 --> S2
    E1 --> S3
    S1 --> J1 --> S4
    S4 -.->|"avisa"| J2
    J2 --> S5
    S5 --> S2
    S5 --> S3
    S3 --> E2
    E2 --> E1
    E2 --> FIN
```

### Etapa 1: los grupos

```mermaid
flowchart TB
    INI(["El jefe acepta la parte de su departamento"])
    subgraph SIS["Nexus (automático)"]
        S1[["Crea un grupo planeado por cada grupo pedido"]]
        S2[["Capacidad del salón por defecto o el tamaño objetivo de grupo"]]
        S3[["Cupo de la carrera dueña igual a la capacidad"]]
        S4[["Clave provisional 1, 2, 3 mientras no tenga sesiones"]]
        S8[["Crea grupos planeados con sesiones de una hora"]]
        S5[["Cambia el campus y recalcula choques"]]
        S6[["Guarda la capacidad y recalcula choques"]]
        S7[["Borra sus sesiones, cancela sus acuerdos vivos y lo cancela"]]
    end
    subgraph GEST["Coordinador o jefe de departamento"]
        G1["Cambia el grupo de campus en su cajón"]
        C1{"¿Carga editable, sin salones, sin compartido vivo y el campus ofrece sus carreras?"}
    end
    subgraph CAP["Jefe o jefe de proyecto docente"]
        K1["Corrige la capacidad en «Carga actual» o en la validación"]
        C2{"¿No baja de lo repartido ni sube del salón más chico?"}
    end
    subgraph JEFE["Jefe de departamento"]
        J1["Cancela un grupo en «Paralelos» o en el re-análisis"]
        C3{"¿Carga editable, sin docente y sin solicitud de cambio viva?"}
    end
    subgraph ADM["Admin por consola"]
        A1["Importa la proyección o la relación de materias"]
        A2["Le pone un nombre propio al grupo"]
    end
    NO(["Se rechaza con el motivo"])
    INI --> S1 --> S2 --> S3 --> S4
    A1 --> S8
    S4 --> G1 --> C1
    C1 -->|"sí"| S5
    C1 -->|"no"| NO
    S4 --> K1 --> C2
    C2 -->|"sí"| S6
    C2 -->|"no"| NO
    S4 --> J1 --> C3
    C3 -->|"sí"| S7
    C3 -->|"no"| NO
    S4 --> A2
```

### Etapa 2: el editor de horarios

```mermaid
flowchart TB
    INI(["Abre «Editor de horarios»"])
    subgraph QUIEN["Coordinador, jefe o jefe de proyecto docente"]
        P1["Elige carrera, retícula y semestre en un campus, o una materia de su departamento en «Por materia»"]
        P2["Elige un grupo de la bandeja"]
        P3["Marca los días en la barra y toca una hora de la semana"]
        P6["Toca un bloque o abre el grupo: cambia sus horarios y el salón para todas sus sesiones y guarda"]
        P4["En «Cambiar un día» abre la sesión de un día y cambia día, horas o tipo"]
        P5["Quita la sesión"]
    end
    subgraph SIS["Nexus (automático)"]
        S1[["Pinta cada celda (cabe, aviso, choca o no se puede) y marca los días del patrón del grupo"]]
        C1{"Por cada día marcado: ¿grupo y carga editables, dentro del horario y sin encimarse en el grupo?"}
        C2{"¿El docente ya da clase a esa hora ese día?"}
        S2[["Guarda la sesión sin salón de ese día y la une a la pegada"]]
        S3[["Avisa si quedó con un choque duro nuevo"]]
        C4{"¿Editable, dentro del horario, sin encimarse ni empalmar al docente?"}
        C3{"¿Su salón está ocupado a la nueva hora?"}
        S4[["La mueve sin salón y lo dice"]]
        S5[["La mueve con su salón y ajusta préstamos"]]
        C5{"¿Grupo y carga editables?"}
        S6[["Borra la sesión y ajusta préstamos"]]
        S8[["Sugiere salones libres en todos los días del horario sin guardar"]]
        C6{"¿Algún día empalma al docente o al salón?"}
        S9[["Escribe todo el horario con el salón y pide los préstamos de cada día"]]
        S7[["Recalcula clave, choques y ranking"]]
    end
    NO(["Ese día no se guarda: se salta y el aviso dice el motivo"])
    INI --> P1 --> P2 --> S1 --> P3 --> C1
    C1 -->|"no"| NO
    C1 -->|"sí"| C2
    C2 -->|"sí"| NO
    C2 -->|"no"| S2 --> S3 --> S7
    P1 --> P4 --> C4
    C4 -->|"no"| NO
    C4 -->|"sí"| C3
    C3 -->|"sí"| S4 --> S7
    C3 -->|"no"| S5 --> S7
    P4 --> P5 --> C5
    C5 -->|"no"| NO
    C5 -->|"sí"| S6 --> S7
    P1 --> P6 --> S8 --> C6
    C6 -->|"sí"| NOG(["No se guarda ningún día; el mensaje nombra el día"])
    C6 -->|"no"| S9 --> S7
    P6 --> P4
```

### Etapa 3: el validador de choques

```mermaid
flowchart TB
    subgraph QUIEN["Quien guarda un cambio"]
        P1["Guarda una sesión, un salón, un docente o un grupo"]
        P2["Cambia un salón, un bloqueo, la disponibilidad, las horas o el perfil"]
    end
    subgraph VER["Quien ve los horarios"]
        V1["Abre «Choques y avance»"]
        V2["Pulsa «Recalcular»"]
        V3["Abre el pendiente en el editor o en asignación docente"]
    end
    subgraph ADM["Admin por consola"]
        A1["Recalcula los choques de un periodo"]
    end
    subgraph SIS["Nexus (automático)"]
        S5[["El editor valida en vivo al pintar y al guardar"]]
        S1[["Encola un recálculo por periodo y modalidad"]]
        S2[["Valida la carga completa con todas las reglas"]]
        S3[["Agrega los nuevos, conserva los que siguen y resuelve los demás"]]
        S4[["Cuenta por grupo lo que le falta para cerrar"]]
        S6[["Marca como aviso a los grupos con salones distintos entre días"]]
    end
    FIN(["Choques guardados con la hora del recálculo"])
    P1 --> S5
    P1 --> S1
    P2 --> S1
    V2 --> S1
    S1 --> S2 --> S3 --> FIN
    A1 --> S2
    V1 --> S4 --> V3
    V1 --> S6
```

### Etapa 4: el motor de horarios

```mermaid
flowchart TB
    subgraph JEFE["Quien lanza y acepta corridas de la carga"]
        J1["Lanza la corrida de la carga con motor y tiempo"]
        J2["Compara la corrida con el horario de hoy"]
        J3["Acepta la corrida"]
        J4["Descarta la corrida"]
        J5["Cancela la corrida en curso"]
    end
    subgraph COORD["Coordinador de carrera"]
        K1["Lanza una corrida de su carrera para explorar"]
    end
    subgraph SIS["Nexus (automático)"]
        C1{"¿Ya hay una corrida del departamento en curso?"}
        S1[["Arma la entrada, guarda su huella y la deja en cola"]]
        S2[["Corre el motor y guarda el avance cada segundo"]]
        C2{"¿El motor entregó una salida válida?"}
        S3[["Queda lista"]]
        S4[["Queda fallida"]]
        S8[["Queda cancelada"]]
        S9[["Queda descartada"]]
        C3{"¿Carga editable y la huella sigue igual?"}
        S5[["Pasa a aplicando y encola la escritura"]]
        C4{"¿Sigue igual y se escribe sin empalmes de docente ni salón?"}
        S6[["Queda aplicada y recalcula choques"]]
        S7[["Vuelve a lista con el error"]]
    end
    NO(["Se rechaza: ya hay una en curso"])
    VR(["Ofrece volver a correr"])
    J1 --> C1
    C1 -->|"sí"| NO
    C1 -->|"no"| S1
    K1 --> S1
    S1 --> S2 --> C2
    C2 -->|"sí"| S3
    C2 -->|"no"| S4
    S3 -.->|"avisa"| J2
    S4 -.->|"avisa"| J2
    J5 --> S8
    J2 --> J4 --> S9
    J2 --> J3 --> C3
    C3 -->|"no"| VR
    C3 -->|"sí"| S5 --> C4
    C4 -->|"sí"| S6
    C4 -->|"no"| S7
    S6 -.->|"avisa"| J3
    S7 -.->|"avisa"| J3
```

El carril «Quien lanza y acepta corridas de la carga» es quien tiene `solver.department_run.launch` y
`solver.department_run.apply` sobre esa carga y abre la pantalla. De fábrica esos permisos son del jefe de departamento,
pero con su perfil de jefe la pantalla no abre en ninguna etapa (MN-06); en pantalla, lo hace el admin.

## Estados

### Estado de un grupo (`GroupStatus`)

```mermaid
stateDiagram-v2
    [*] --> planned : Nace de la propuesta, de Paralelos, de abrir un grupo en el re-análisis o de la importación
    planned --> confirmed : Se cierra la carga del departamento
    planned --> cancelled : Se cancela en Paralelos o al cerrar el grupo en el re-análisis
    confirmed --> cancelled : Se cancela en Paralelos o al cerrar el grupo en el re-análisis
    cancelled --> [*]
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `planned` | Planeado | El grupo se va a ofrecer; se le acomodan sesiones, salón, cupos y docente. |
| `confirmed` | Confirmado | Se confirmó al cerrar la carga (`ConfirmGroupsOnLoadClosing`). Se sigue editando si la carga se reabre. |
| `cancelled` | Cancelado | No se borra: pierde sus sesiones y sus acuerdos vivos, conserva sus cupos de historia, deja de contar para el validador y ya no se edita. No hay forma de volverlo a planeado. |

### Estado de una corrida del motor (`SolverRunStatus`)

```mermaid
stateDiagram-v2
    [*] --> queued : El jefe o el coordinador lanza la corrida
    queued --> running : El job la toma
    queued --> cancelled : Se cancela antes de correr
    queued --> failed : No se pudo encolar o se dio por perdida
    running --> done : El motor entrega una salida válida, aunque sea parcial o se haya pedido cancelar y no lo notara
    running --> failed : El motor da error, se agota el tiempo o se dio por perdida
    running --> cancelled : Se pidió cancelar y el motor se detuvo
    done --> applying : El jefe la acepta
    done --> discarded : Quien la lanzó o quien lanza ese alcance la descarta
    applying --> applied : El job escribió el horario
    applying --> done : La entrada venció, no se pudo escribir o se quedó atorada
    applied --> [*]
    discarded --> [*]
    cancelled --> [*]
    failed --> [*]
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `queued` | En cola | Lanzada; espera al job `RunSolver`. Ocupa el lugar de la corrida única del departamento (SV-01). |
| `running` | Corriendo | El motor trabaja; la pantalla lee su avance y su mejor puntaje cada 2 segundos. Ocupa el lugar (SV-01). |
| `done` | Lista | Terminó con una salida válida (también `partial` o `infeasible`), incluso si se pidió cancelar y el motor terminó antes de notarlo. Se compara, se acepta o se descarta. |
| `failed` | Fallida | El motor falló, no se pudo encolar, se agotó el tiempo o se dio por perdida al lanzar otra. Terminal. |
| `applying` | Aplicando | El jefe la aceptó y un job escribe el horario. Ocupa el lugar (SV-01). |
| `applied` | Aplicada | Su horario quedó escrito en las sesiones, con quién y cuándo. Terminal. |
| `discarded` | Descartada | Se descartó sin aplicarla; no tocó ninguna sesión. Terminal. |
| `cancelled` | Cancelada | Se canceló antes de terminar; no guarda salida. Terminal. |

La carga en sí tiene su propio estado; qué estados dejan editar cada cosa está en «Paso a paso» y la máquina completa,
en [Estados de la carga](09-estados-de-la-carga.md).

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Nexus (automático) | Al aceptar el jefe la parte de su departamento en la bandeja ([flujo 08](08-propuesta-de-carrera-y-demanda.md)); listener `CreateGroupsOnPartAccepted` de `ProposalReviewAccepted` | `CreateGroupsFromProposal` | Cada fila de la propuesta con grupos pedidos, con campus y con materia del departamento. Lo que ya nació de una fila, en cualquier estado, no se repite. Primero los grupos de paquete y luego los sueltos. | Grupos `planned` con la carrera de la propuesta como dueña, el plan, semestre y campus de la fila; capacidad del salón por defecto de la materia en el campus (el de menor prioridad) o, sin él, el tamaño objetivo de grupo (`demand.target_group_size`: 35 por omisión, 25 si la materia lleva laboratorio); cupo de la carrera dueña igual a la capacidad; clave provisional consecutiva por materia y periodo; bitácora por grupo. | Nadie. `GroupsCreated` recalcula choques y ranking. |
| 2 | Admin | Consola `academic-load:import-projection {file} --term --campus --modality --user [--dry-run]` | `ImportLoadProjection` | La carga del departamento de la materia existe y está en borrador, propuesta, asignación, ajustes o re-análisis; plan y materia conocidos (nunca crea materias); créditos con regla de días; sin duplicar un grupo con la misma llave. | Grupos `planned` con su cupo dueño y sesiones de una hora sin salón ni docente (sin sesiones si la relación trae «GL» o no trae hora); salón de la relación si está libre; recálculo de choques al final. Con `--dry-run` solo reporta. | Nadie. |
| 3 | Nexus (automático) | Cada vez que cambian días u horas de las sesiones de un grupo (listener `AssignCodeOnScheduleChange`) | `AssignGroupCode` | No toca un grupo cancelado, uno con nombre propio (`code_is_manual`) ni uno cuya carga está `published`. Un cambio solo de salón o de capacidad no la llama. | La clave toma la letra de la hora de inicio más temprana (A = 7:00 … O = 21:00) con un número si otro grupo de la materia y periodo ya la tiene (D2, D3…); sin sesiones, provisional. Bitácora con la clave anterior y la nueva. | Nadie. |
| 4 | Admin | Consola `scheduling:set-group-code --term --campus --modality --subject --plan --code --to --user [--dry-run]` | `SetGroupCode` (GN-01) | De 1 a 6 mayúsculas o dígitos; no repetida entre grupos no cancelados de la materia y periodo; grupo no cancelado; carga del departamento no publicada; el comando exige que coincida exactamente un grupo. | `code` y `code_is_manual = true`: la clave ya no sigue a la hora. Bitácora. | Nadie. |
| 5 | Coordinador o jefe | «Editor de horarios» (`/editor-de-horarios`), cajón del grupo, «Campus» | `MoveGroupToCampus` | `GroupPolicy::moveToCampus`: `scheduling.group.manage` en el campus de ahora y en el nuevo (si el de ahora está inactivo, solo el jefe del departamento, M16). Carga en propuesta, asignación, ajustes o re-análisis; grupo sin cancelar; ninguna sesión con salón; sin acuerdo de grupo compartido propuesto o aceptado (MS25); campus nuevo activo que ofrece la carrera dueña (HC-13) y cada carrera con cupo (M15). | `campus_id` del grupo; sus sesiones lo siguen. Bitácora con el campus anterior y el nuevo. | Nadie. `GroupMovedToCampus` actualiza las copias de otros módulos; `GroupScheduleChanged` recalcula choques y ranking. |
| 6 | Jefe o jefe de proyecto docente | «Carga actual» (`/carga-actual`, pide `academic_load.load.view`) y «Validación de la carga del departamento» (`/validacion/carga/departamento`, pide `staffing.load_validation.department`); también la sugerencia «Ampliar cupo» del [re-análisis](17-reanalisis.md), solo el jefe | `SetGroupCapacity` | `GroupPolicy::setCapacity` (`scheduling.group.manage` o `scheduling.quota.manage`). El coordinador tiene `scheduling.group.manage`, pero no los permisos de esas dos pantallas: no corrige la capacidad desde ninguna. De 1 a 999. Carga en borrador, propuesta, asignación, ajustes o re-análisis. No baja de lo repartido entre carreras más lo que apartan sus propuestas de grupo compartido (HC-07); no sube más que el salón más chico de sus sesiones con salón (HC-05). | `capacity`. Bitácora `capacity_updated`. | Nadie. `GroupScheduleChanged` sin cambio de horas recalcula choques. |
| 6 bis | Coordinación de la carrera dueña del grupo, o admin | «Validar la carga» de la carrera (`/validacion/carga/carrera`), «Imparte» junto a la materia (cajón con sus grupos; hoy solo ahí, ponerlo al abrir el grupo queda pendiente) | `SetGroupTeachingDepartment` (GD-01) | `GroupPolicy::setTeachingDepartment`. Grupo sin cancelar y sin docente; carga de hoy editable; el departamento nuevo, activo y con carga en el periodo y la modalidad del grupo, también editable; ninguna sesión con salón ni acuerdo de grupo compartido vivo (supuestos por confirmar). Pasar al departamento de la materia guarda nulo (la omisión) | `groups.teaching_department_id` del que imparte (nulo = el de la materia); bitácora con el anterior y el nuevo. El grupo pasa a la carga del departamento nuevo: estado, cierre, publicación, choques, salones propios (HC-10), ranking, validación y orden de selección lo siguen. Las observaciones pendientes sobre el grupo pasan al departamento nuevo y se quita su marca de «revisado» (VC-03, supuesto por confirmar) | Los jefes del departamento de la materia, del que lo impartía y del que lo imparte (campana; no a quien lo cambió). `GroupTeachingDepartmentChanged`: recalcula choques y ranking de los dos departamentos |
| 7 | Jefe de departamento | «Paralelos» (`/paralelos`, [flujo 11](11-cupos-acuerdos-y-salones.md)) o «Cerrar grupo» en las sugerencias del [re-análisis](17-reanalisis.md) | `CancelGroup` | `GroupPolicy::cancel` (`scheduling.group.manage`; campus inactivo, M16). Carga en propuesta, asignación, ajustes o re-análisis; grupo sin cancelar y sin docente (se le quita antes en Asignación docente); Staffing lo veta si tiene una solicitud de cambio pendiente o aprobada (`GroupsCancelling`). El editor de horarios (cajón del grupo y cajón de la sesión) no tiene botón para cancelar un grupo. | `status = cancelled`; sus sesiones se borran (quedan en la bitácora `cancelled`); sus préstamos de salón y grupos compartidos vivos se cancelan; sus cupos se quedan. | Al dueño del salón de un préstamo cancelado, el aviso de siempre ([flujo 11](11-cupos-acuerdos-y-salones.md)). `GroupCancelled` y `GroupScheduleChanged` recalculan choques y ranking. |
| 8 | Jefe o Subdirección | «Cierre de la carga» (`/cierre-de-la-carga`, [flujo 15](15-validacion-cierre-y-aprobacion.md)) | `JustifyGroup` y `JustifyGroups` (lote de hasta 200) | `GroupPolicy::justify` (`academic_load.load.close`). Carga en propuesta, asignación, ajustes o re-análisis; solo un grupo sin docente o, si la modalidad usa salones, con una sesión presencial sin salón. Un texto vacío la quita. | `close_justification`, quién y cuándo. Bitácora `justified`. | Nadie. |
| 9 | Quien ve los horarios | «Editor de horarios» (`/editor-de-horarios`, `?carrera=`, `?reticula=`, `?semestre=`, `?grupo=`, `?vista=semestre\|materia\|docente\|salon`, `?materia=`, `?modalidad=`, `?campus=`) | Lectura: `ScheduleEditorQuery`, `SemesterBoardQuery`, `GroupFitQuery`, `DepartmentSubjectsQuery` | `scheduling.schedule.view`. Las carreras son solo las del puesto (D1); los grupos de carreras ajenas que imparte su departamento, por «Por materia» (D2). Una modalidad que usa salones y un campus a la vez; quien tiene un puesto con campus ve los otros campus de solo lectura (MS6). | Nada. Al elegir un grupo, cada celda dice si cabe, si avisa (solo agrega reglas en Avisa, D7), si choca (rompe una regla dura que se guarda marcada) o si no se puede (HC-01 o HC-02), y quien lo acomoda ve en la barra los chips de días de su patrón (D3; prenderlos y apagarlos no escribe). Los choques del semestre salen del validador en vivo. | — |
| 10 | Coordinador, jefe o jefe de proyecto docente | «Editor de horarios»: elegir un grupo, marcar sus días en la barra (vienen marcados los de su patrón, PS-01 y PS-03) y tocar una hora (D3, «Colocar por patrón») | `PlaceGroupPattern`, que coloca cada día con `PlaceGroupSession` | `GroupPolicy::editSessions` (`scheduling.session.edit`). Por día: grupo sin cancelar; carga en borrador, propuesta, asignación, ajustes o re-análisis; HC-04 (día del perfil, ventana y bloques); sin encimarse con otra sesión del grupo; HC-01 y HC-02 lo rechazan. El día rechazado se salta y los demás se guardan; las demás reglas duras se guardan marcadas. | Una sesión de un bloque, sin salón, en cada día marcado a esa hora: teoría hasta cubrir las horas de teoría de la materia y luego práctica (PS-05). Si queda pegada a otra del grupo del mismo tipo y sin salón, se unen. Bitácora `session_placed` por sesión. Si ningún día se guarda, no queda nada. | Aviso «Colocado lunes a jueves a las 10:00»; con un día saltado, cuál y por qué, y su chip queda marcado; «Con choque» si el grupo rompe una regla dura que antes no rompía. `GroupScheduleChanged` una sola vez al final, si colocó algo (recalcula choques, clave y ranking una vez, no una por día). |
| 10 bis | Coordinador, jefe o jefe de proyecto docente (el salón, solo el jefe o el jefe de proyecto docente) | «Editor de horarios», cajón del grupo (tocar un bloque de la semana lo abre con su día en «Cambiar un día»; también «Editar cupos y sesiones»), «Guardar» o «Guardar y pedir préstamo» (D4) | `ReplaceGroupSchedule`, que escribe con `ReplaceGroupSessions` | `GroupPolicy::editSessions`; cambiar el salón pide además `assignRoom`, y un renglón solo trae un salón que el grupo ya tenía. Grupo sin cancelar y carga editable (`LoadEditability`), días del perfil y horas en sus bloques (HC-04), al menos un día. Antes de escribir, el validador revisa el horario completo: si un día empalma al docente o al salón (HC-01, HC-02) no se guarda nada y el mensaje nombra el día (supuesto por confirmar). | Todo el horario del grupo de una vez: conserva las sesiones iguales, borra las que ya no van y crea las nuevas, unidas con sus pegadas; todas en el salón elegido (o cada renglón con el suyo). Los préstamos de salón (HC-10) de cada salón y día tocados se ajustan: uno de otro departamento se pide por día. Una bitácora `sessions_replaced` con el horario de antes y de después. Las sugerencias del salón (`RoomSuggestionQuery::forSlots`) se leen con el horario sin guardar: libre en todos sus días. | Al dueño del salón, el aviso de cada préstamo pedido ([flujo 11](11-cupos-acuerdos-y-salones.md)). `GroupScheduleChanged` una vez. |
| 11 | Coordinador, jefe o jefe de proyecto docente | «Editor de horarios», cajón de la sesión, «Guardar horario» | `UpdateGroupSession` | Las mismas que el paso 10. HC-01 la rechaza; si su salón está ocupado a la nueva hora (HC-02), se mueve sin salón. Guardar sin cambios no escribe. | Día, horas y tipo; se une a las vecinas del mismo tipo y salón. Los préstamos de salón (HC-10) del día de antes y del nuevo se ajustan al tamaño de las sesiones. Bitácora `session_updated`. | Mensaje «Sesión guardada sin salón» si lo perdió. `GroupScheduleChanged`. |
| 12 | Coordinador, jefe o jefe de proyecto docente | «Editor de horarios», cajón de la sesión, «Quitar sesión» | `RemoveGroupSession` | Grupo sin cancelar y carga en borrador, propuesta, asignación, ajustes o re-análisis. | Borra la sesión completa; ajusta sus préstamos de salón. Bitácora `session_removed`. | `GroupScheduleChanged`. |
| 13 | Nexus (automático) | Al aceptar una corrida, al abrir un grupo en el re-análisis y al aplicar una solicitud de cambio ([flujo 14](14-solicitudes-de-cambio.md)) | `ReplaceGroupSessions` | Cada grupo sin cancelar con carga en borrador, propuesta, asignación, ajustes o re-análisis; HC-04; salones del campus del grupo y activos. Si al final un docente o un salón quedaría con dos sesiones a la vez, o un grupo con dos encimadas, no escribe nada. | Por grupo, deja las sesiones iguales, borra las que ya no van y crea las nuevas (uniendo las pegadas); ajusta préstamos. Bitácora `sessions_replaced` por grupo. | `GroupScheduleChanged` por grupo. |
| 14 | Nexus (automático) | Cola, job `RecomputeScheduleConflicts` (lo encola `QueueConflictRecompute`) | `SyncScheduleConflicts` | Uno por periodo y modalidad en espera; si llega otro mientras corre, espera sin encimarse. Valida la carga de la modalidad con los grupos de todos sus campus. | `schedule_conflicts`: agrega los nuevos, conserva los que siguen (con su detalle y el campus actual del grupo) y marca `resolved_at` en los que ya no aparecen; guarda la hora del recálculo. Sin bitácora (tabla derivada). | Nadie. `ScheduleConflictsSynced`. |
| 15 | Quien ve los horarios | «Choques y avance» (`/choques`, `?modalidad=`, `?campus=`, `?vista=reticula\|departamentos`, `?carrera=`, `?celda=`) | Lectura: `ConflictBoardQuery`. «Recalcular» despacha `RecomputeScheduleConflicts` | `scheduling.schedule.view`, con el alcance del puesto. | Nada. Por grupo activo cuenta lo que le falta: un choque duro guardado vigente (de cualquier regla, también HC-03 y HC-12), no tener sesiones (modalidad con bloques), no tener docente o tenerlo dado de baja, o una sesión presencial sin salón (modalidad con salones). No descuenta las justificaciones ni la exención de HC-03 y HC-12; eso lo hacen «Cierre de la carga» y «Avance del cierre», que cuentan con otra consulta (`GroupClosingFlagsQuery`, [flujo 15](15-validacion-cierre-y-aprobacion.md)). Cada pendiente enlaza al editor o a Asignación docente con `?grupo=`. Dice cuándo se recalculó. Aparte, y sin contar como pendiente (ni en «Faltan», ni vetar el cierre o la publicación), marca «Salones distintos» al grupo cuyas sesiones activas usan más de un salón (HC-23, supuestos por confirmar): en el detalle, con los salones por día («Lun 704 · Mar 705») y el enlace «Abrir en el editor»; no cuenta las sesiones sin salón ni las virtuales y solo aplica si la modalidad usa salones. «Carga actual» lo muestra como etiqueta en la ficha del grupo ([flujo 12](12-asignacion-docente.md)). | — |
| 16 | Admin | Consola `scheduling:recompute-conflicts {term} [--modality=]` | `SyncScheduleConflicts` | Todas las modalidades con grupos del periodo, o las indicadas. | Igual que el paso 14, en el momento. | — |
| 17 | Quien tiene el permiso y abre la pantalla: de fábrica, el coordinador (su carrera) y el admin; el jefe tiene el permiso de su carga, pero con su perfil de jefe la pantalla responde 403 | «Corridas del motor» (`/corridas-del-motor`, `?corrida=`), «Lanzar corrida» | `LaunchSolverRun` | `SolverRunPolicy::launchForDepartment` (`solver.department_run.launch`) o `launchForCareer` (`solver.career_run.launch`); motor registrado (SV-04); límite de 10 a 600 segundos; SV-01: una sola corrida del departamento en cola, corriendo o aplicando. No revisa el estado de la carga. | Corrida `queued` con su entrada, la huella de la entrada (`input_hash`, SV-02), motor, límite y autor; bitácora `launched`. Antes da por perdidas las del departamento o la carrera que no se mueven hace 20 minutos. | A quien lanzó una corrida que se da por perdida, `SolverRunFinished`. |
| 18 | Nexus (automático) | Cola, job `RunSolver` | Motor elegido (`CpSatEngine`, `PhpHeuristicEngine` o `FixedEngine`) | Solo una corrida que sigue en cola; un intento; tiempo del job = límite + 60 s. | `running`; guarda avance y mejor puntaje cada segundo; al terminar, `done` con la salida y un resumen (sesiones, cambiadas, sin acomodar, violaciones, puntaje), o `failed` con el error; `cancelled` si se pidió cancelar. | `SolverRunFinished` (campana) a quien la lanzó, lista o fallida; no si se canceló. |
| 19 | Quien la lanzó o quien puede lanzar ese alcance | «Corridas del motor», «Cancelar» (con confirmación) | `CancelSolverRun` (SV-03) | `SolverRunPolicy::cancel`. Solo en cola o corriendo. | En cola pasa a `cancelled`; corriendo guarda `cancel_requested_at` y el motor se detiene en su siguiente aviso de avance; si no se mueve hace 20 minutos pasa directo a `cancelled`. Bitácora. | Nadie. |
| 20 | Quien la lanzó o quien puede lanzar ese alcance | «Corridas del motor», «Descartar» (con confirmación) | `DiscardSolverRun` (SV-07) | `SolverRunPolicy::discard`. Solo una `done`. | `discarded`; ninguna sesión cambia. Bitácora. | Nadie. |
| 21 | Quien tiene `solver.department_run.apply` y abre la pantalla (de fábrica, el permiso es del jefe, que no la abre; en pantalla, el admin) | «Corridas del motor», «Aceptar» (modal con el resumen y lo que se queda como está) | `RequestApplySolverRun` (SV-05) | Corrida de departamento `done`; `SolverRunPolicy::apply` (`solver.department_run.apply`); carga en propuesta, asignación, ajustes o re-análisis (publicada: «inicia el re-análisis»); huella igual a la de hoy (si no, «La entrada ya cambió» y «Volver a correr»). | `applying` con una ficha nueva (`apply_token`); despacha `ApplySolverRunJob`. | Nadie todavía. |
| 22 | Nexus (automático) | Cola, `ApplySolverRunJob` | `ApplySolverRun` | La misma ficha; vuelve a exigir la carga editable y la huella igual con los candados puestos. Escribe solo los grupos que `ApplyPlan` deja pasar (SV-06). | `applied` con quién y cuándo; sesiones escritas con `ReplaceGroupSessions`; recalcula los choques de la modalidad. Si algo falla, vuelve a `done` con `apply_error`. Bitácora `applied`. | `SolverRunApplied` (campana) a quien aceptó, con el resumen o con el error. |
| 23 | Nexus (automático) | Al abrir «Corridas del motor» o al lanzar otra corrida del departamento | `ReleaseStaleApplyingRun` y `ApplySolverRunJob::release` | Corrida `applying` que no se mueve hace 20 minutos. | Vuelve a `done` con «No terminó de aplicarse…». | Nadie. |
| 24 | Admin | Consola `solver:prune-files [--days=30]` | `PruneSolverRunFiles` | Corridas fallidas, canceladas o descartadas que terminaron hace más de esos días; carpetas sin corrida de más de un día. Nunca las aplicadas, listas ni en curso. | Borra sus archivos de entrada y salida y quita la ruta de la fila. | — |

Además, «Carga actual» (`/carga-actual`) pone, mueve y quita sesiones con las mismas Actions de los pasos 10 a
12. Esa pantalla la abre quien ve la carga del departamento (`academic_load.load.view`: jefe, jefe de proyecto docente,
Subdirección y directivo) y edita quien además tiene `scheduling.session.edit`; el coordinador acomoda sesiones solo desde
«Editor de horarios». «Agrupar: Por materia / Por profesor» (`?vista=materia|profesor`) reacomoda la misma lista por docente, de
solo lectura (el cupo es texto y el tipo de espacio no se cambia ahí; «Editar grupo» abre el mismo cajón), una sección
plegable por docente y «Sin docente» al final. El editor muestra arriba la franja «Por colocar» con `?solicitud=`, que es de las
[solicitudes de cambio](14-solicitudes-de-cambio.md). El salón de cada sesión, los cupos por carrera, los grupos
compartidos y los préstamos se reconstruyen en [Cupos, acuerdos y salones](11-cupos-acuerdos-y-salones.md).

## Reglas que aplican

- `HC-01` — un docente no da dos sesiones a la vez en ningún campus: la base lo rechaza, el editor no guarda la sesión y el motor no escribe nada si queda.
- `HC-02` — un salón no tiene dos sesiones a la vez: la base lo rechaza; al mover una sesión a una hora donde su salón está ocupado, la sesión pierde el salón.
- `HC-03` — el alumno tipo (plan, semestre y campus) y cada paquete de primer semestre necesitan una combinación sin empalmes: choque duro que se guarda marcado. De fábrica está en Avisa (C7): no veta el cierre ni la publicación, ni pasar la carga a asignación; en Bloquea sí.
- `HC-04` — día del perfil de la modalidad, dentro de su ventana y alineado a sus bloques: se revisa antes de validar y rechaza la sesión.
- `HC-05` — la capacidad no pasa la del salón: se guarda marcado; `SetGroupCapacity` no sube la capacidad más que el salón más chico.
- `HC-06`, `HC-10`, `HC-11` — tipo de salón, préstamo aceptado y bloqueos: se guardan marcados. «Otro departamento» en HC-10 es cualquiera distinto del que imparte el grupo (GD-01).
- `HC-23` — aviso «Salones distintos»: un grupo con más de un salón entre sus sesiones activas; no es pendiente ni veta nada.
- `GD-01` — el departamento que imparte el grupo lo pone la coordinación de la carrera dueña (o el admin) mientras el grupo no tiene docente; el grupo es de ese departamento en todo.
- `HC-07` — los cupos más lo apartado no pasan la capacidad: `SetGroupCapacity` no baja de ahí y el validador lo marca.
- `HC-08` — horas del docente contra su banda: aviso, no choque, para lo que deciden las personas; duro solo en la entrada del motor.
- `HC-09` — disponibilidad del docente: choque duro marcado; la celda del editor «choca».
- `HC-12` — horas semanales de las sesiones igual a las de la materia, con tolerancia: no revisa grupos sin sesiones, no marca celdas y, mientras esté en Avisa (de fábrica, C7), no veta el cierre ni el paso o el regreso a Asignación.
- `HC-13` — materia activa, plan en uso (activo o con alumnos activos, CV20) y carrera ofrecida en el campus: choque duro; `MoveGroupToCampus` lo exige.
- `HC-15` — para cerrar y publicar: cero choques en Bloquea (HC-03 y HC-12 de fábrica están en Avisa y no cuentan) y grupos con horario, docente y salón (o justificados). «Choques y avance» cuenta los pendientes por grupo con ese mismo criterio y sin las justificaciones.
- `HC-22` — tope de la plaza administrativa y con honorarios: choque duro.
- `SC-09` — traslado justo entre campus: aviso en los dos grupos. Las demás `SC` solo las puntúa el motor (pesos en `solver.soft_weights`).
- `GN-01` — nombre propio de un grupo, solo por consola; la clave ya no sigue a la hora.
- `SV-01` a `SV-08` — corridas: una de departamento a la vez, vigencia por huella, cancelar, qué se elige al lanzar, aceptar en cola, qué se queda como está, descartar y falla del servicio CP-SAT.
- `SV-20` y `SV-21` — la pantalla de corridas avisa qué cargas que comparten cohorte no tienen horario y sugiere un orden; no impone nada.
- `PS-01` a `PS-10` — cómo reparte el motor las horas de un grupo (detalle en `docs/arquitectura/solver.md`).

## Lo que hace solo el sistema

- **Grupos al aceptar una parte:** `ProposalReviewAccepted` → `CreateGroupsOnPartAccepted` → `CreateGroupsFromProposal`.
- **Clave del grupo:** `GroupScheduleChanged` con cambio de horas → `AssignCodeOnScheduleChange` → `AssignGroupCode`.
- **Recálculo de choques:** `QueueConflictRecompute` encola `RecomputeScheduleConflicts` por periodo y modalidad ante
  `GroupsCreated`, `GroupScheduleChanged`, `GroupTeacherChanged`, `GroupCancelled`, `RoomUpdated`, `RoomBlockAdded`,
  `RoomBlockRemoved`, `AvailabilityChanged`, `ExternalLoadChanged`, `HourAllowanceChanged`, `PositionChanged`,
  `TeachingHoursChanged`, `ModalityUpdated` (si cambió el perfil) y `SubjectUpdated` (si cambió si sus horas cuentan en
  la carga del docente). Los cambios de cupos (`GroupQuotasChanged`) no lo encolan. `ApplySolverRun` recalcula en el
  momento al terminar de escribir.
- **Ranking:** Staffing escucha `GroupsCreated`, `GroupScheduleChanged`, `GroupCancelled` y `GroupTeacherChanged`
  ([flujo 12](12-asignacion-docente.md)).
- **Vetos de la carga:** `BlockStaffingWithHardConflicts` valida en el momento y veta pasar a asignación (desde
  propuesta o ajustes) con choques duros (sin HC-03 ni HC-12 mientras estén en Avisa, de fábrica, C7; el veto cuenta solo los choques en Bloquea, RC-01) y, en una modalidad con bloques de tiempo, con grupos sin
  sesiones; `BlockClosingWithPendingGroups` y `ClosingBlockersQuery` vetan el cierre (desde asignación o re-análisis) y
  la publicación (desde cerrada o aprobada), sin contar HC-03 ni HC-12 mientras estén en Avisa (de fábrica, C7; el veto cuenta solo los choques en Bloquea, RC-01); `ConfirmGroupsOnLoadClosing` confirma los grupos al cerrar ([flujo 09](09-estados-de-la-carga.md) y
  [flujo 15](15-validacion-cierre-y-aprobacion.md)).
- **Motor:** `RunSolver` y `ApplySolverRunJob` en cola, con avisos `SolverRunFinished` y `SolverRunApplied` (campana)
  a quien lanzó o aceptó; al jefe y al jefe de proyecto docente, con su perfil activo, la campana no les muestra avisos
  que llevan a «Corridas del motor» (MN-06). Una corrida atorada se libera solo al lanzar otra del departamento o carrera, al cancelarla o,
  si estaba aplicando, al abrir su pantalla. `solver:prune-files` no está programado.
- **Abrir un grupo del re-análisis:** `NewGroupPlacementRequested` → `ProvideNewGroupPlacement` (Solver) coloca el grupo
  con la heurística sin crear una corrida ([flujo 17](17-reanalisis.md)).

## Dónde está en el código

- Actions de grupos: `app/Modules/Scheduling/Actions/TeachingDepartment/SetGroupTeachingDepartment.php` (GD-01; regla de salón propio en `Rules/RoomOwnership.php`), `app/Modules/Scheduling/Actions/CreateGroupsFromProposal.php`, `AssignGroupCode.php`, `SetGroupCode.php`, `SetGroupCapacity.php`, `MoveGroupToCampus.php`, `CancelGroup.php`, `JustifyGroup.php`, `JustifyGroups.php`, `ImportLoadProjection.php`.
- Actions de sesiones: `app/Modules/Scheduling/Actions/Sessions/PlaceGroupSession.php`, `UpdateGroupSession.php`, `RemoveGroupSession.php`, `ReplaceGroupSessions.php`, `ReplaceGroupSchedule.php` (el cajón del grupo, D4); reglas comunes en `app/Modules/Scheduling/Rules/SessionRules.php` y `Rules/LoadEditability.php`.
- Validador: `app/Modules/Scheduling/Validation/ScheduleValidator.php`, `Rules/Constraints/*`, `Actions/SyncScheduleConflicts.php`, `Jobs/RecomputeScheduleConflicts.php`, `Listeners/QueueConflictRecompute.php`.
- Pantallas: `app/Modules/Scheduling/Livewire/pages/schedule-editor/`, `Livewire/components/session-drawer/`, `Livewire/components/group-drawer/`, `Livewire/pages/conflicts/`; consultas `Queries/ScheduleEditorQuery.php`, `GroupFitQuery.php`, `RoomSuggestionQuery.php`, `ConflictBoardQuery.php`.
- Enums y policy: `app/Modules/Scheduling/Enums/GroupStatus.php`, `SessionKind.php`, `ConflictSeverity.php`, `SchedulingPermission.php`; `Policies/GroupPolicy.php`; permisos y menú en `SchedulingServiceProvider.php`.
- Consola: `app/Modules/Scheduling/Console/ImportLoadProjectionCommand.php`, `SetGroupCodeCommand.php`, `RecomputeConflicts.php`; `app/Modules/Solver/Console/PruneSolverRunFilesCommand.php`.
- Motor: `app/Modules/Solver/Actions/LaunchSolverRun.php`, `CancelSolverRun.php`, `DiscardSolverRun.php`, `RequestApplySolverRun.php`, `ApplySolverRun.php`, `ReleaseStaleApplyingRun.php`, `PruneSolverRunFiles.php`; `Jobs/RunSolver.php`, `Jobs/ApplySolverRunJob.php`; `Enums/SolverRunStatus.php`, `SolverPermission.php`, `RunScope.php`; `Policies/SolverRunPolicy.php`; `Rules/ApplyPlan.php`, `Rules/InputFingerprint.php`; pantalla `Livewire/pages/runs/`.
- Documentación: `docs/arquitectura/solver.md`, `docs/operacion/motor.md`, ADR-0007, ADR-0027, ADR-0028 y ADR-0029.
- Pruebas: `tests/Feature/Scheduling/CreateGroupsFromProposalTest.php`, `AssignGroupCodeTest.php`, `SetGroupCapacityTest.php`, `MoveGroupToCampusTest.php`, `CancelGroupTest.php`, `PlaceGroupSessionTest.php`, `UpdateGroupSessionTest.php`, `RemoveGroupSessionTest.php`, `ReplaceGroupSessionsTest.php`, `ReplaceGroupScheduleTest.php`, `ScheduleEditorQueryRowsTest.php`, `RoomSuggestionQueryTest.php`, `SyncScheduleConflictsTest.php`, `QueueConflictRecomputeTest.php`, `ScheduleEditorPageTest.php`, `ConflictsPageTest.php`; `tests/Unit/Scheduling/*` (una por restricción); `tests/Feature/Solver/LaunchSolverRunTest.php`, `RunSolverTest.php`, `CancelSolverRunTest.php`, `DiscardSolverRunTest.php`, `ApplySolverRunTest.php`, `SolverRunsPageTest.php`.
