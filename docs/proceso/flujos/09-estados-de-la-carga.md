# Estados de la carga académica

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

La **carga académica** es una por departamento, periodo y modalidad, con los grupos de todos sus campus (M1). Nace en
**borrador** al abrir el periodo en la modalidad y avanza por ocho estados hasta **publicada**, con un ciclo de
**re-análisis** que sale de publicada y vuelve a ella. Este archivo describe cada cambio de estado que existe en el
código: quién lo hace, qué revisa, qué deja en el historial (`load_transitions`) y a quién avisa. El proceso alrededor
de cada transición está en los flujos vecinos, enlazados en cada renglón.

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Jefe de departamento | `jefe_departamento`: `academic_load.proposal_review.decide`, `academic_load.load.start_staffing`, `.close`, `.publish`, `.start_reanalysis`; `staffing.change_request.decide` | Saca la carga de borrador al aceptar su primera parte, la pasa a asignación, la regresa de ajustes, la cierra, la publica si la modalidad no exige visto bueno, e inicia o cancela el re-análisis. Al aprobar una solicitud de cambio la pasa a ajustes. |
| Subdirección Académica | `subdireccion`: `academic_load.load.close`, `.reopen`, `.approve`, `.publish`, `.publish_approved` | Cierra cualquier carga, la reabre o la devuelve con motivo, da el visto bueno y publica. |
| Coordinador de carrera | `coordinador`: `staffing.change_request.apply_schedule` | Al marcar aplicada la última solicitud de cambio aprobada, la carga regresa sola de ajustes a asignación. |
| Administrador | `admin` (concesión implícita de todo permiso) | Todo lo anterior. Publica la orden de selección (`staffing.selection.manage`, que ningún otro puesto tiene de fábrica) y corre en el servidor el comando que abre una carga sin orden de selección. |
| Quien abre el periodo | `core.term.open` | Al abrir el periodo en una modalidad nacen las cargas ([flujo 03](03-periodo-y-calendario.md)). |
| Nexus (automático) | Listeners y jobs | Revisa el diagrama, junta las guardas y los vetos de otros módulos, confirma grupos al cerrar, avisa. |

El jefe de proyecto docente y el directivo ven la carga (`academic_load.load.view`), pero no la cambian de estado. El
coordinador no tiene permisos sobre la carga (`academic_load.load.*`); solo la mueve de forma indirecta en el paso 6a.

**Qué ve cada quien en el menú.** Las pantallas de la carga del jefe y del JPD dependen del estado de las cargas de su
departamento en el periodo (MN-06, columna «Qué significa» de la tabla de estados): si el departamento tiene cargas en
varias modalidades, ve la unión de sus etapas. Fuera de su etapa, la pantalla no se abre (ni desde un enlace) y sus
avisos no salen en la campana. Además, con el parámetro `core.department_heads_focused` encendido (su valor por
omisión, MN-09), el menú del jefe de departamento académico solo muestra Mi espacio, «Validar catálogos» y «Validar la
carga»: «Asignación docente», «Cierre de la carga» y «Re-análisis de la carga» no salen en su menú, aunque sí abren si
llega a ellas por un aviso o un enlace y su etapa lo permite. El JPD, Subdirección y el admin no tienen ese recorte.

## Diagrama

Cómo se hace un cambio de estado. Todas las transiciones pasan por `TransitionLoad`, salvo la que abre la carga a la
orden de selección (`OpenLoadForSelection`).

```mermaid
flowchart TB
    subgraph QUI["Quien cambia el estado"]
        Q1(["Pide el cambio desde su pantalla"])
        Q2["Ve los motivos en la pantalla y corrige"]
    end
    subgraph ADM["Administrador"]
        A1(["Publica la orden de selección<br/>o abre las cargas sin ella"])
    end
    subgraph SIS["Nexus (automático)"]
        N1[["Bloquea la modalidad y relee la carga"]]
        N2{"¿El diagrama permite pasar<br/>de este estado al pedido?"}
        N3{"¿Sale de Publicada con la<br/>modalidad inactiva?"}
        N4[["Junta los motivos de la guarda<br/>y los vetos de otros módulos"]]
        N5{"¿Hay algún motivo?"}
        N6[["Cambia el estado, guarda la transición<br/>y deja bitácora"]]
        N7[["Avisa a quien toque, después de guardar"]]
        N8(["La carga queda en el estado nuevo"])
        N9(["No se escribe nada"])
        X1{"¿Todas las cargas incluidas pueden<br/>abrirse a asignación?"}
        X2[["Pasa a asignación cada una, sin guardas<br/>ni vetos, con su transición y bitácora"]]
    end
    Q1 --> N1
    N1 --> N2
    N2 -->|"no"| N9
    N2 -->|"sí"| N3
    N3 -->|"sí"| N9
    N3 -->|"no"| N4
    N4 --> N5
    N5 -->|"sí"| N9
    N5 -->|"no"| N6
    N6 --> N7
    N7 --> N8
    N9 --> Q2
    A1 --> X1
    X1 -->|"sí"| X2
    X1 -->|"no"| N9
    X2 --> N7
```

Pueden abrirse las cargas en borrador, propuesta, ajustes o ya en asignación (esta no cambia). Si alguna está cerrada,
aprobada, publicada o en re-análisis, no se abre ninguna.

## Estados

### El camino principal

El recorrido normal de una carga, de borrador a publicada: entra a asignación por el botón del jefe o por la orden de
selección, y pasa por el visto bueno solo si la modalidad lo exige.

```mermaid
stateDiagram-v2
    [*] --> draft : Se abre el periodo en la modalidad
    draft --> proposed : El departamento acepta su primera parte
    proposed --> staffing : El jefe la pasa a asignación
    draft --> staffing : Se publica la orden de selección o se abre sin ella
    staffing --> closed : El jefe o Subdirección la cierra sin faltantes
    closed --> published : Se publica, si la modalidad no exige visto bueno
    closed --> approved : Subdirección da el visto bueno, si la modalidad lo exige
    approved --> published : Subdirección la publica
```

### Todas las transiciones

```mermaid
stateDiagram-v2
    [*] --> draft : Se abre el periodo en la modalidad
    draft --> proposed : El departamento acepta su primera parte, con los catálogos del periodo validados
    draft --> staffing : Se publica la orden de selección o se abre sin ella
    proposed --> staffing : El jefe la pasa a asignación, o la orden de selección la abre
    staffing --> adjusting : El jefe aprueba una solicitud de cambio
    adjusting --> staffing : Se aplica la última solicitud aprobada, el jefe la regresa, o la orden de selección la abre
    staffing --> closed : El jefe o Subdirección la cierra sin faltantes
    reanalysis --> closed : El jefe o Subdirección la cierra con las mismas condiciones
    closed --> approved : Subdirección da el visto bueno, solo si la modalidad lo exige
    closed --> published : Se publica la versión siguiente, solo si la modalidad no exige visto bueno
    approved --> published : Subdirección publica la versión siguiente
    closed --> adjusting : Subdirección la reabre o la regresa con motivo
    approved --> adjusting : Subdirección la reabre con motivo
    published --> adjusting : Subdirección la reabre con motivo
    closed --> reanalysis : Subdirección la devuelve con motivo si su último cierre salió de re-análisis
    approved --> reanalysis : Subdirección la devuelve con motivo si su último cierre salió de re-análisis
    published --> reanalysis : El jefe inicia el re-análisis con calificaciones nuevas y la proyección recalculada
    reanalysis --> published : El jefe lo cancela sin cambios, sin versión nueva
```

No hay estado final: una carga publicada se queda publicada (o vuelve a re-análisis o a ajustes); ningún código la
cierra al terminar el periodo.

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `draft` | Borrador | Nació al abrir el periodo. Se editan horario, salón y cupos de los grupos que ya existan, pero «Asignación docente» no asigna. Un departamento sin partes aceptadas se queda aquí («Sin grupos» en los tableros), salvo que la orden de selección lo abra. El jefe y el JPD ven las pantallas de Propuesta, Horarios y Asignación. |
| `proposed` | Propuesta | El departamento ya aceptó al menos una parte de una propuesta de carrera y tiene grupos. Se crean y editan grupos; todavía no se asignan docentes. El jefe y el JPD ven Propuesta, Horarios, Salones y Asignación. |
| `staffing` | Asignación | Se asignan docentes; toda la oferta del departamento es visible para sus docentes (HC-17); se piden y deciden solicitudes de cambio. El jefe y el JPD ven Horarios, Salones, Asignación y Cierre (ya no la bandeja). |
| `adjusting` | Ajustes | Hay una solicitud de cambio aprobada en curso, o Subdirección la reabrió. Se edita como en asignación, pero no se cierra: primero vuelve a asignación. |
| `closed` | Cerrada | Sus grupos activos quedaron confirmados. Ya no se edita. Espera publicarse o, si la modalidad lo exige, el visto bueno. El jefe y el JPD ven Cierre y Publicación. |
| `approved` | Aprobada | Solo existe en una modalidad que exige el visto bueno de Subdirección. Espera publicarse. |
| `published` | Publicada | Tiene una versión publicada (la foto `load_snapshots`), que es lo que ve el público. El jefe y el JPD ven Publicación y Re-análisis. |
| `reanalysis` | Re-análisis | Se ajusta con las calificaciones nuevas (se edita como en ajustes, también docentes); la última versión publicada sigue siendo la pública. Se cierra y se publica como la versión siguiente, o se cancela si no cambió nada. |

**Lo que decide el perfil de la modalidad** (`modalities.settings`, `ModalityProfile`):

- `requires_subdireccion_approval`: si está encendido, de cerrada solo se pasa a aprobada (y de ahí a publicada), al
  cerrar se avisa a Subdirección y publicar exige `academic_load.load.publish_approved`; si está apagado, de cerrada se
  publica directo y basta `academic_load.load.publish`. Por omisión está apagado (`ModalityProfile::DEFAULTS`).
- `uses_time_blocks`: si está encendido, pasar a asignación también exige que todo grupo activo tenga sesiones, y cerrar
  exige grupos con horario.
- `uses_rooms`: si está encendido, sacar la carga de borrador exige la revisión de salones validada (HC-14), y cerrar y
  publicar exigen salón en las sesiones presenciales (HC-15).

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Quien abre el periodo (`core.term.open`) | «Periodo», `/terms/{term}`, al abrir en una modalidad ([flujo 03](03-periodo-y-calendario.md)) | `OpenTerm` → evento `TermOpened` → `CreateLoadsOnTermOpened` → `CreateTermLoads` | Una carga por departamento activo y sin borrar que no la tenga en ese periodo y modalidad (M4). Idempotente: volver a abrir solo crea las que falten. | Inserta `academic_loads` en `draft` (valor por omisión de la columna). **No** deja fila en `load_transitions` ni bitácora por carga; el reporte («N cargas académicas nuevas») va a la bitácora del periodo. | Nadie |
| 2 | Jefe de departamento, al aceptar su primera parte (`academic_load.proposal_review.decide`) | «Bandeja del departamento», `/academic-load/inbox` ([flujo 08](08-propuesta-de-carrera-y-demanda.md)) | `AcceptProposalReview` → `ProposeLoad` → `TransitionLoad` (`draft` → `proposed`) | Solo si la carga está en borrador. Guarda: HC-14 (`CatalogsValidated`) y HC-20 (`ProposalPartAccepted`: alguna parte aceptada del departamento en el periodo y la modalidad). Si la bloquea, tampoco se acepta la parte. | Estado; fila en `load_transitions` con el comentario «Aceptó su parte de la propuesta de (carrera).»; bitácora `transitioned`. | Nadie |
| 3 | Administrador (`staffing.selection.manage`) al publicar la orden de selección; o el administrador en el servidor | «Orden de selección», `/staffing/orden-de-seleccion` ([flujo 13](13-orden-de-seleccion.md)); comando `academic-load:open-without-selection` | `PublishSelection` o `OpenLoadWithoutSelection` → `OpenLoadForSelection` (`draft`, `proposed` o `adjusting` → `staffing`) | SEL-11 y SEL-20. Abre todas las cargas incluidas en la orden (en el comando, la del departamento y las de otros departamentos con grupos de sus carreras). Cada una desde borrador, propuesta o ajustes; la que ya está en asignación no cambia; si alguna está cerrada, aprobada, publicada o en re-análisis, no se publica la orden ni se abre ninguna. **No** pasa por `TransitionLoad`: no consulta el diagrama de estados, no exige HC-14 ni HC-20, no corre los vetos de choques duros ni de solicitudes aprobadas sin aplicar, y no bloquea la modalidad. | Estado; fila en `load_transitions` con «Orden de selección» o «Carga definitiva, sin orden de selección»; bitácora `transitioned`; evento `LoadTransitioned`. | Por el cambio de estado, nadie; la selección avisa a cada docente su turno ([flujo 13](13-orden-de-seleccion.md)) |
| 4 | Jefe de departamento (`academic_load.load.start_staffing`) | «Asignación docente», `/staffing/assign`, botón para pasar la carga a asignación (solo con la carga en propuesta) | `StartStaffing` → `TransitionLoad` (`proposed` → `staffing`) | Veto de Scheduling (`BlockStaffingWithHardConflicts`): ningún grupo de la carga con choque duro, calculado con el validador en ese momento (no cuenta el empalme del alumno tipo, HC-03, ni las horas semanales del grupo, HC-12, mientras `scheduling.closing_waives_planned_conflicts` esté encendido), y, si la modalidad usa bloques de tiempo, ningún grupo activo sin sesiones. La pantalla deshabilita el botón con esos motivos si ya los conoce. | Estado; fila sin comentario; bitácora. Desde aquí se asignan docentes y la oferta se ve (HC-17). | Nadie |
| 5 | Jefe de departamento (`staffing.change_request.decide`), al aprobar una solicitud de cambio | «Solicitudes de cambio», `/staffing/change-requests` ([flujo 14](14-solicitudes-de-cambio.md)) | `ApproveChangeRequest` → `StartAdjusting` → `TransitionLoad` (`staffing` → `adjusting`) | Solo si la carga está en asignación; si ya está en ajustes, la aprobación no la mueve. La guarda exige la carga en asignación. | Estado; fila con «Solicitud de cambio aprobada»; bitácora. | Por el cambio de estado, nadie (la solicitud avisa por su lado) |
| 6a | Quien marca aplicada la última solicitud aprobada: coordinador (`staffing.change_request.apply_schedule`) o jefe (`staffing.change_request.apply_room`) | «Solicitudes de cambio», `/staffing/change-requests` | `MarkChangeRequestApplied` → `ReturnToStaffing` → `TransitionLoad` (`adjusting` → `staffing`) | Después de guardar la solicitud aplicada, si la carga está en ajustes y no queda otra aprobada sin aplicar. Vetos: choques duros, sin HC-03 ni HC-12 mientras `scheduling.closing_waives_planned_conflicts` esté encendido, o grupos sin horario (`BlockStaffingWithHardConflicts`) y solicitudes aprobadas sin aplicar (`BlockReturnWithApprovedChangeRequests`). Si la vetan, la solicitud queda aplicada y la carga sigue en ajustes; los motivos vuelven a la pantalla de quien aplicó. | Estado; fila con «Se aplicaron los cambios aprobados»; bitácora. | Nadie |
| 6b | Jefe de departamento (`academic_load.load.start_staffing`) | «Cierre de la carga», `/staffing/closing`, «Volver a asignación» (también en el detalle de «Avance del cierre») | `ReturnToStaffing` → `TransitionLoad` (`adjusting` → `staffing`) | Los mismos vetos de 6a. | Estado; fila sin comentario; bitácora. | Nadie |
| 7 | Jefe de departamento o Subdirección (`academic_load.load.close`) | «Cierre de la carga», `/staffing/closing`; detalle de «Avance del cierre», `/staffing/closing-board` ([flujo 15](15-validacion-cierre-y-aprobacion.md)) | `CloseLoad` → `TransitionLoad` (`staffing` o `reanalysis` → `closed`) | Comentario opcional, hasta 500. Guarda: ningún grupo compartido que propuso el departamento sin respuesta ni acuerdo que espere su respuesta (`AgreementsAnswered`). Vetos: lo que falta a los grupos según HC-15 (`BlockClosingWithPendingGroups`: choques duros, sin horario, sin docente activo o sin salón, salvo justificación) y solicitudes de cambio pendientes o aprobadas sin aplicar (`BlockClosingWithPendingChangeRequests`). | Estado; fila con el comentario; `closed_by`, `closed_at`; en la misma transacción `LoadClosing` pasa los grupos `planned` del departamento a `confirmed` (bitácora `groups_confirmed`). | Si la modalidad exige visto bueno: «La carga de (departamento) espera tu visto bueno» a los titulares de `academic_load.load.approve`. Campana, en cola. |
| 8 | Subdirección (`academic_load.load.approve`) | «Cierre de la carga», «Dar visto bueno» (solo si la modalidad lo exige) | `ApproveLoad` → `TransitionLoad` (`closed` → `approved`) | El diagrama solo lo permite con `requires_subdireccion_approval`. Sin guardas propias. Comentario opcional, hasta 500. | Estado; fila con el comentario; `approved_by`, `approved_at`. | «Subdirección dio el visto bueno a la carga de (departamento)» a los titulares de `academic_load.load.start_staffing` (el jefe). Campana, en cola. |
| 9 | Sin visto bueno: jefe o Subdirección (`academic_load.load.publish`). Con visto bueno: Subdirección (`academic_load.load.publish_approved`) | Bloque de publicación de «Cierre de la carga» y del detalle de «Avance del cierre» ([flujo 16](16-publicacion-y-versiones.md)) | `PublishLoad` → `TransitionLoad` (`closed` o `approved` → `published`) | Guarda: no desde re-análisis (esa flecha es solo de cancelar, paso 13). Veto: `BlockClosingWithPendingGroups` vuelve a revisar HC-15. Comentario opcional, hasta 500. | Estado; fila con el comentario; versión `current_version + 1` en `load_snapshots` con su diff y su motivo (`published`, `reanalysis` o `correction`); `published_by`, `published_at`; historial docente al día. | Versión 1: nadie. Versión 2 o posterior: docentes, coordinadores y otros jefes afectados (RA-05 y RA-06, [flujo 16](16-publicacion-y-versiones.md)). |
| 10 | Subdirección (`academic_load.load.reopen`) | «Cierre de la carga» o detalle de «Avance del cierre»: «Reabrir carga», o «Regresar con comentarios» en una cerrada con visto bueno | `ReopenLoad` → `TransitionLoad` (`closed`, `approved` o `published` → `adjusting`) | Motivo obligatorio, hasta 500. La carga sigue en el estado que veía quien la reabre. Destino ajustes, salvo una cerrada o aprobada cuyo último cierre salió de re-análisis (paso 11). Desde publicada, la modalidad debe estar activa (MS36). | Estado; fila con el motivo; bitácora. La versión publicada sigue siendo la pública. | «Subdirección reabrió la carga de (departamento)», con el motivo, a los titulares de `academic_load.load.start_staffing`. Campana, en cola. |
| 11 | Subdirección (`academic_load.load.reopen`) | Lo mismo que 10 | `ReopenLoad` → `TransitionLoad` (`closed` o `approved` → `reanalysis`) | La transición a `closed` más reciente en `load_transitions` salió de `reanalysis` (RA-08). Motivo obligatorio. | Estado; fila con el motivo; bitácora. | El mismo aviso de 10 |
| 12 | Jefe de departamento (`academic_load.load.start_reanalysis`) | «Re-análisis de la carga», `/scheduling/reanalysis` ([flujo 17](17-reanalisis.md)) | `StartReanalysis` (vuelve a autorizar dentro) → `TransitionLoad` (`published` → `reanalysis`) | RA-02 (`ReanalysisAvailabilityQuery`, con la carga bloqueada): publicada; un lote de kárdex aplicado después de su publicación; calificaciones nuevas del semestre ordinario anterior en la modalidad; la proyección recalculada después de ese lote. La modalidad activa (MS36). No mira el calendario. | Estado; fila sin comentario; bitácora. No toca la versión publicada. | Nadie |
| 13 | Jefe de departamento (`academic_load.load.start_reanalysis`) | «Re-análisis de la carga», «Cancelar re-análisis» | `CancelReanalysis` (vuelve a autorizar dentro) → `TransitionLoad` (`reanalysis` → `published`) | RA-10: en re-análisis y sin ningún grupo distinto de la última versión publicada (sesiones, docente, cupos, justificación, grupos nuevos o cancelados). | Estado; fila con «Re-análisis cancelado sin cambios»; bitácora. Sin versión nueva ni cambio de `current_version`, `published_by` o `published_at`. | Nadie |

En toda transición que pasa por `TransitionLoad` (todas menos la 1 y la 3): una sola transacción que toma la modalidad
con bloqueo compartido y relee la carga con bloqueo; revisa que el diagrama (`LoadStatus::transitions`, según el
perfil) permita el paso; rechaza salir de publicada si la modalidad está inactiva o borrada (MS36); junta los motivos
de la guarda y de los vetos del evento `LoadTransitioning`; si hay alguno, lanza un error con todos y no escribe nada.
Si no, cambia el estado, agrega la fila de `load_transitions` (de qué estado, a cuál, quién y el comentario recortado,
o nulo), deja bitácora `transitioned` en la carga y, después del commit, dispara `LoadTransitioned`. Las pantallas de
cierre muestran los motivos sin el id de la regla.

## Reglas que aplican

- `M1` — la carga es del departamento en una modalidad, con los grupos de todos sus campus; se cierra y se publica una
  vez. `M4` — nace al abrir el periodo en la modalidad.
- `HC-14` — no sale de borrador mientras falte validar alguno de los catálogos que el admin abrió en el periodo:
  docentes y salones del departamento (salones solo si la modalidad los usa) y materias, planes y carreras de
  Servicios Escolares (`CatalogsValidated`; con ningún catálogo abierto no falta nada, CV9). `CV5` — una vez fuera de borrador, ya no se reabre una revisión de catálogo del departamento.
- `HC-20` — no sale de borrador sin al menos una parte aceptada del departamento (`ProposalPartAccepted`).
- `SEL-11` y `SEL-20` — la orden de selección, o la apertura sin ella, pasa la carga a asignación desde borrador,
  propuesta o ajustes sin HC-14 (`OpenLoadForSelection`).
- `HC-15` — cerrar y publicar exigen cero choques duros, grupos con horario, docente activo y salón, o su
  justificación; tampoco se cierra con solicitudes pendientes ni acuerdos sin respuesta. Al pasar a asignación
  (o volver a ella), cerrar y publicar no cuentan el empalme del alumno tipo (HC-03) ni las horas semanales del grupo
  (HC-12) mientras el parámetro `scheduling.closing_waives_planned_conflicts` esté encendido (su valor por omisión;
  `ClosingWaivedRules`). El veto de choques duros al pasar a asignación cita el mismo id.
- `HC-17` — desde asignación la oferta del departamento es visible para sus docentes.
- `HC-18` — `load_transitions` solo se inserta: un trigger de PostgreSQL rechaza UPDATE, DELETE y TRUNCATE.
- `MS36` — una carga publicada de una modalidad inactiva o borrada no sale de publicada; `M11` — desactivar una
  modalidad cuenta sus cargas sin publicar (por eso `TransitionLoad` toma la modalidad primero).
- `RA-01` y `RA-02` — el jefe inicia el re-análisis cuando hay calificaciones nuevas y la proyección ya las refleja.
  `RA-03` — la carga re-analizada pasa otra vez por el visto bueno si la modalidad lo exige. `RA-08` — Subdirección
  la devuelve a re-análisis, no a ajustes. `RA-10` — se cancela solo sin cambios.
- `MN-06` — el jefe y el JPD ven y abren las pantallas de las etapas en que están las cargas de su departamento en
  el periodo, unidas entre modalidades (`LoadStatus::stages`, `LoadStagesQuery`). `MN-09` — por omisión, el menú del
  jefe de departamento académico solo muestra Mi espacio y las dos validaciones (`DepartmentHeadFocus`).

## Lo que hace solo el sistema

- **Al abrir el periodo** (`TermOpened`, dentro de la transacción de `OpenTerm`): `CreateLoadsOnTermOpened`. Antes,
  `PreviewLoadsOnTermOpening` dice cuántas cargas crearía.
- **Vetos al transitar** (`LoadTransitioning`, dentro de la transacción): Scheduling, `BlockStaffingWithHardConflicts`
  (`proposed` o `adjusting` → `staffing`) y `BlockClosingWithPendingGroups` (`staffing` o `reanalysis` → `closed`;
  `closed` o `approved` → `published`); Staffing, `BlockClosingWithPendingChangeRequests` (→ `closed`) y
  `BlockReturnWithApprovedChangeRequests` (`adjusting` → `staffing`).
- **Al cerrar** (`LoadClosing`, dentro de la transacción): Scheduling `ConfirmGroupsOnLoadClosing`.
- **Al publicar** (`LoadSnapshotRequested`, dentro de la transacción): Scheduling `ProvideLoadSnapshot` da los grupos
  de la foto.
- **Después de cada transición** (`LoadTransitioned`, después del commit): `NotifyOnLoadClosingTransition` (en cola,
  `NotifyLoadClosing`: los avisos de los pasos 7, 8, 10 y 11); `RecordGroupHistoryOnPublication` (a publicada, salvo
  desde re-análisis: lleva los grupos al historial por materia); `NotifyAffectedOnRepublication` (en cola; versión 2 o
  posterior, salvo desde re-análisis); `ForgetLoadStagesOnTransition` (el menú del jefe cambia de etapa).
- **Al recalcular la proyección** (`DemandForecastsComputed`): `NotifyReanalysisAvailable` avisa, una vez por kárdex,
  «Ya puedes re-analizar la carga de (departamento)» a los titulares de `academic_load.load.start_reanalysis`
  ([flujo 17](17-reanalisis.md)).
- **Vetos y reportes hacia otros módulos**: `BlockReviewReopeningAfterDraft` (CV5), `BlockDepartmentDeletionWithLoads`
  (no se borra un departamento con cargas), `ReportUnpublishedLoadsOnModalityDeactivating` (M11) y
  `ReportLoadStatuses` (estado de cada carga para el tablero de avance de la validación).
- Todos los avisos van a la campana ([flujo 04](04-correo-y-notificaciones.md)).

## Dónde está en el código

- Estados y diagrama: `app/Modules/AcademicLoad/Enums/LoadStatus.php` (`transitions()`, `stages()`,
  `acceptsTeacherAssignment()`, `opensForSelection()`).
- Base de las transiciones: `app/Modules/AcademicLoad/Actions/Transitions/TransitionLoad.php`.
- Transiciones: `app/Modules/AcademicLoad/Actions/Transitions/` (`ProposeLoad`, `OpenLoadForSelection`,
  `StartStaffing`, `StartAdjusting`, `ReturnToStaffing`, `CloseLoad`, `ApproveLoad`, `PublishLoad`, `ReopenLoad`,
  `StartReanalysis`, `CancelReanalysis`); avisos: `NotifyLoadClosing`, `NotifyReanalysisAvailable`, `NotifyRepublication`.
- Nacimiento: `app/Modules/AcademicLoad/Actions/CreateTermLoads.php`, `app/Modules/AcademicLoad/Listeners/CreateLoadsOnTermOpened.php`.
- Guardas: `app/Modules/AcademicLoad/Rules/Constraints/` (`CatalogsValidated`, `ProposalPartAccepted`,
  `AgreementsAnswered`), `app/Modules/AcademicLoad/Queries/ReanalysisAvailabilityQuery.php`, `ReanalysisCycleQuery.php`.
- Vetos de otros módulos: `app/Modules/Scheduling/Listeners/BlockStaffingWithHardConflicts.php`,
  `BlockClosingWithPendingGroups.php`, `ConfirmGroupsOnLoadClosing.php`;
  `app/Modules/Staffing/Listeners/BlockClosingWithPendingChangeRequests.php`, `BlockReturnWithApprovedChangeRequests.php`.
- Quién llama: `app/Modules/Staffing/Livewire/Concerns/ClosesLoads.php` (cerrar, reabrir, volver a asignación, visto
  bueno), `app/Modules/Staffing/Livewire/pages/assign/assign.php` (pasar a asignación),
  `app/Modules/AcademicLoad/Livewire/components/publish-load` (publicar), `app/Modules/Scheduling/Livewire/pages/reanalysis`
  (iniciar y cancelar el re-análisis), `app/Modules/Staffing/Actions/ChangeRequests/` (ajustes),
  `app/Modules/Staffing/Actions/Selection/PublishSelection.php` y `app/Modules/Staffing/Console/OpenLoadWithoutSelection.php`.
- Permisos: `app/Modules/AcademicLoad/Enums/AcademicLoadPermission.php`, `app/Modules/AcademicLoad/Policies/AcademicLoadPolicy.php`,
  `grants()` de `AcademicLoadServiceProvider`.
- Tablas: `academic_loads` y `load_transitions` (`app/Modules/AcademicLoad/Database/Migrations/`).
- Pruebas: `tests/Unit/AcademicLoad/LoadStatusTransitionsTest.php`, `tests/Feature/AcademicLoad/` (`TransitionLoadTest`,
  `ProposeLoadTest`, `OpenLoadForSelectionTest`, `StartStaffingTest`, `CloseLoadTest`, `ApproveLoadTest`,
  `PublishLoadTest`, `ReopenLoadTest`, `CancelReanalysisTest`, `ReanalysisFlowTest`, `NotifyLoadClosingTest`,
  `LoadTransitionImmutabilityTest`, `CreateTermLoadsTest`).
