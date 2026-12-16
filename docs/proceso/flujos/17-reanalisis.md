# Re-análisis de la carga con las calificaciones del semestre

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

Con la carga de un departamento ya publicada, llegan las calificaciones del semestre que termina y la demanda real
cambia. Cuando el kárdex importado y la proyección recalculada lo permiten, Nexus avisa al jefe, que inicia el
re-análisis: la carga vuelve a editarse mientras la versión publicada sigue pública. El jefe revisa el diff de demanda
por materia y campus y aplica sugerencias (ampliar cupo, cambiar salón, abrir o cerrar un grupo) o ajusta a mano.
Termina cancelándolo sin cambios, o cerrándolo y publicando la versión siguiente, que avisa a cada afectado lo que le
cambió.

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Jefe de departamento | Rol `jefe_departamento`: `academic_load.load.start_reanalysis`, `academic_load.load.view`, `academic_load.load.close`, `academic_load.load.publish`; los de `scheduling.*` sobre los grupos de su departamento | Recibe el aviso, inicia y cancela el re-análisis, aplica sugerencias, ajusta la carga, la cierra y la publica (si la modalidad no exige visto bueno). |
| Coordinador de carrera | Rol `coordinador`: `academic_load.proposal.view` (sin `academic_load.load.view`) | En «Re-análisis de la carga» ve el diff de las cargas que imparten materias de su carrera, filtrado a su carrera y sin acciones (RA-07). Con la carga en re-análisis sigue acomodando sesiones y cambiando de campus los grupos de su carrera desde «Editor de horarios», con sus permisos de siempre (`scheduling.group.manage`, `scheduling.session.edit`). |
| Jefe de proyecto docente | Rol `jefe_proyecto_docente`: `academic_load.load.view`; `scheduling.session.edit`, `scheduling.room.assign`, `scheduling.quota.manage` | Ve el re-análisis completo y las sugerencias, de solo consulta (no tiene `academic_load.load.start_reanalysis`). Con la carga en re-análisis sigue acomodando sesiones, salones, cupos y capacidad desde «Editor de horarios» y «Carga actual»; no cambia grupos de campus. |
| Subdirección | Rol `subdireccion`: `academic_load.load.view`, `academic_load.load.close`, `academic_load.load.reopen`, `academic_load.load.approve`, `academic_load.load.publish` | Ve el re-análisis y las sugerencias de solo consulta; cierra, da el visto bueno si la modalidad lo exige, publica y devuelve la carga cerrada (RA-08). |
| Directivo | Rol `directivo`: `academic_load.load.view`, `academic_load.proposal.view` | Ve el re-análisis completo y las sugerencias, de solo consulta. |
| Admin | Concesión implícita | Puede todo lo anterior, pero no recibe los avisos (no es titular de un puesto). |
| Quien importa catálogos | El asistente de importación ([flujo 05](05-importacion-de-catalogos.md)) | Aplica el lote de kárdex con las calificaciones que habilita el re-análisis. |

En re-análisis, la pantalla «Re-análisis de la carga» y sus sugerencias exigen el permiso de iniciar el re-análisis
(`academic_load.load.start_reanalysis`), que de fábrica solo tiene el jefe de departamento. Las demás pantallas que editan
la carga («Editor de horarios», «Carga actual», «Asignación docente») no lo piden: cada una sigue los permisos de siempre.

**Lo que ve cada actor en el menú, con los parámetros por omisión.**

- **Coordinador, Subdirección y directivo:** «Re-análisis de la carga» (grupo «Cierre y publicación») mientras el
  periodo tenga alguna carga publicada alguna vez (MN-04), si ven la carga o la propuesta de una carrera. Si el admin oculta
  la carga académica (`core.academic_load_visible`), no la ven ni la abren (MN-05).
- **Jefe de departamento y jefe de proyecto docente, con su perfil activo:** solo las pantallas de la etapa en que está
  la carga de su departamento (MN-06). Con la carga publicada: «Re-análisis de la carga», «Cierre de la carga», «Carga
  actual», «Solicitudes de cambio» y lo publicado. En re-análisis: además «Editor de horarios», «Choques y avance», «Acuerdos»,
  «Asignación docente» y «Carga por docente».
  Con la carga cerrada o aprobada después del re-análisis, «Re-análisis de la carga» ya no les abre (403) y siguen en
  «Cierre de la carga». «Corridas del motor» no les abre en ninguna etapa.
- **Jefe de un departamento académico, además:** está «enfocado en validar» (MN-09, `core.department_heads_focused`,
  encendido por omisión): su menú solo muestra Inicio, Mi espacio, «Validar catálogos» y la validación de la carga de su
  departamento. «Re-análisis de la carga» y «Cierre de la carga» no salen en su menú; llega al re-análisis por el aviso
  «Ya puedes re-analizar la carga» y al cierre por «Cerrar re-análisis» o por el aviso de una devolución.

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    INI(["Carga publicada en la versión n"])
    subgraph IMP["Quien importa catálogos"]
        I1["Importa el kárdex con las calificaciones del semestre"]
    end
    subgraph SIS["Nexus (automático)"]
        S1[["Recalcula el avance de los alumnos y la proyección"]]
        C1{"¿Kárdex, calificaciones nuevas y proyección posteriores a la versión n?"}
        N1[["Aviso «Ya puedes re-analizar la carga»"]]
        S2[["La carga pasa a re-análisis y la versión n sigue pública"]]
        C2{"¿Cambió algo desde la versión n?"}
        S3[["Vuelve a publicada sin versión nueva"]]
        S5[["Vuelve a re-análisis con el motivo"]]
        S4[["Avisa a cada afectado lo que le cambió"]]
    end
    subgraph JEFE["Jefe de departamento"]
        J1["Inicia el re-análisis"]
        J2["Revisa el diff y aplica sugerencias"]
        J3["Ajusta en Horarios y Asignación docente"]
        J4["Cancela el re-análisis"]
        J5["Cierra la carga en «Cierre de la carga»"]
        J6["Publica la versión n más 1"]
    end
    subgraph COORD["Coordinador de carrera"]
        K1["Ve el diff de su carrera, sin acciones"]
    end
    subgraph SUB["Subdirección"]
        U1["Devuelve la carga cerrada con motivo"]
    end
    W(["«Iniciar re-análisis» sigue deshabilitado con el motivo"])
    NO(["Se rechaza: hay que cerrarla y publicar"])
    FIN(["Versión n más 1 publicada"])
    INI --> I1 --> S1 --> C1
    C1 -->|"no"| W
    C1 -->|"sí"| N1
    N1 -.->|"avisa"| J1
    J1 --> S2
    S2 --> J2
    S2 --> J3
    S2 --> K1
    J2 --> J4
    J3 --> J4
    J4 --> C2
    C2 -->|"no"| S3
    C2 -->|"sí"| NO
    J2 --> J5
    J3 --> J5
    J5 --> U1 --> S5
    S5 -.->|"avisa"| J2
    J5 --> J6 --> S4 --> FIN
```

### Etapa: las sugerencias de una materia en un campus

```mermaid
flowchart TB
    INI(["El jefe abre «Sugerencias» de una materia en un campus"])
    subgraph SIS["Nexus (automático)"]
        S1[["Compara lo esperado por carrera con los lugares de ahora"]]
        C1{"¿La carrera es faltante?"}
        C5{"¿La carrera es sobrante?"}
        S2[["Sugiere ampliar cupo, luego cambiar salón, luego abrir un grupo"]]
        S3[["Sugiere cerrar un grupo y reubicar sus lugares"]]
        S4[["No sugiere nada"]]
        S5[["El motor busca horario y salón del grupo nuevo"]]
        C2{"¿Carga en re-análisis, permisos y grupos como se leyeron?"}
        S6[["Aplica todo de una vez con las reglas del editor de horarios"]]
        C3{"¿Dos elegidas chocan o falta un permiso?"}
        S7[["Aplica una por una y dice cuáles no"]]
        S8[["Recalcula choques, clave y ranking"]]
    end
    subgraph JEFE["Jefe de departamento"]
        J1["Busca horario y salón del grupo nuevo"]
        J2["Aplica una, con lugares o salón editados si quiere"]
        J3["Marca varias y aplica las elegidas"]
        J4["Descarta una sugerencia"]
    end
    NO(["No se aplica y dice por qué"])
    OC(["Se esconde hasta recargar la pantalla"])
    INI --> S1 --> C1
    C1 -->|"sí"| S2
    C1 -->|"no"| C5
    C5 -->|"sí"| S3
    C5 -->|"no"| S4
    S2 --> J1 --> S5 --> J2
    S2 --> J2
    S3 --> J2
    J2 --> C2
    C2 -->|"no"| NO
    C2 -->|"sí"| S6 --> S8
    S2 --> J3
    S3 --> J3
    J3 --> C3
    C3 -->|"sí"| NO
    C3 -->|"no"| S7 --> S8
    S2 --> J4
    S3 --> J4
    J4 --> OC
```

## Estados

El re-análisis es un ciclo de la máquina de estados de la carga; la máquina completa, con quién hace cada transición y
sus guardas, está en [Estados de la carga](09-estados-de-la-carga.md). Estas son las flechas del ciclo:

```mermaid
stateDiagram-v2
    published --> reanalysis : El jefe inicia el re-análisis con calificaciones y proyección al día
    reanalysis --> published : El jefe lo cancela sin cambios, sin versión nueva
    reanalysis --> closed : Se cierra con las mismas guardas del cierre en asignación
    closed --> approved : Subdirección da el visto bueno, solo si la modalidad lo exige
    closed --> published : Se publica la versión n más 1 si la modalidad no exige visto bueno
    approved --> published : Se publica la versión n más 1
    closed --> reanalysis : Subdirección la devuelve con motivo
    approved --> reanalysis : Subdirección la devuelve con motivo
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `published` | Publicada · vN | La versión vigente es la pública. Si se cumple RA-02, el jefe puede iniciar el re-análisis. |
| `reanalysis` | Re-análisis | La carga se edita como en ajustes (sesiones, salones, cupos, docentes); docentes y alumnos siguen viendo la versión publicada. Solo sale por cerrar o por cancelar sin cambios. |
| `closed` | Cerrada | Cerrada desde el re-análisis (su último cierre salió de `reanalysis`); la pantalla del re-análisis lo muestra como «El re-análisis está en el cierre». Reabrirla la devuelve a `reanalysis`, no a ajustes. |
| `approved` | Aprobada | Solo en una modalidad cuyo perfil exige el visto bueno de Subdirección (RA-03, `requires_subdireccion_approval`); el valor por omisión del perfil es no exigirlo. |

Reabrir una carga ya publicada (también una versión que salió de un re-análisis) la lleva a ajustes, no a re-análisis:
eso es una corrección y sigue en [Estados de la carga](09-estados-de-la-carga.md).

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Quien importa catálogos | Asistente de importación ([flujo 05](05-importacion-de-catalogos.md)), plantilla `kardex` | Aplicar el lote | — | Filas de kárdex (las calificaciones pasan de `cursando` a `aprobada` o `reprobada`). En cola: avance de los alumnos y luego la proyección de demanda (`DemandForecastsComputed`). | — |
| 2 | Nexus (automático) | Cola, listener `NotifyReanalysisAvailableOnForecastsComputed` al recalcularse la proyección de un periodo y modalidad | `NotifyReanalysisAvailable` | Cada carga publicada del periodo y modalidad cuya guarda RA-02 se cumple (`ReanalysisAvailabilityQuery`). A quien ya recibió el aviso de esa carga después del último lote de kárdex no se lo repite. | Nada. | Campana «Ya puedes re-analizar la carga de <depto>» a los titulares de `academic_load.load.start_reanalysis` en la modalidad y el departamento de la carga (el jefe; el admin no). Lleva a «Re-análisis de la carga». No va por correo. |
| 3 | Quien ve la carga (jefe, jefe de proyecto docente, Subdirección, directivo) | «Re-análisis de la carga» (`/reanalisis`, `?modalidad=`, `?departamento=`), menú «Cierre y publicación», disponible si el periodo tiene alguna carga publicada alguna vez | Lectura: `ReanalysisLoadsQuery`, `ReanalysisStateQuery` | `academic_load.load.view` o `academic_load.proposal.view`. El select «Carga» lista las cargas publicadas alguna vez que el usuario ve. | Nada. Con la carga publicada: la línea del ciclo (Publicada vN → Calificaciones → Re-análisis → Cierre → Publicar vN+1), las condiciones de RA-02 una por una y el avance de las calificaciones (N de M, %); si solo falta la proyección, la página se vuelve a leer cada 30 segundos. | — |
| 4 | Jefe | Misma pantalla, «Iniciar re-análisis» (con confirmación; deshabilitado con el motivo si falta algo) | `StartReanalysis` → `TransitionLoad` | `AcademicLoadPolicy::startReanalysis` (`academic_load.load.start_reanalysis`), también dentro de la Action. Con la carga bloqueada: está `published` y tiene fecha de publicación; hay un lote de kárdex aplicado después de esa fecha; hay al menos una calificación aprobada o reprobada del semestre ordinario anterior al de la carga, cambiada después de esa fecha, entre los alumnos activos de la modalidad; toda la proyección del periodo y la modalidad se calculó después de ese lote. «Esa fecha» es `published_at`, la de la última publicación de la carga, cualquiera que haya sido su motivo (también una corrección); reimportar el mismo kárdex crea un lote nuevo pero no cambia las calificaciones, así que no cumple la segunda condición. La modalidad está activa (MS36). Los vetos de otros módulos. | `published` → `reanalysis`; fila en `load_transitions`; bitácora. La foto publicada no se toca. | Nadie. La pantalla dice «los coordinadores ya ven el diff de su carrera», pero no se les manda aviso. |
| 5 | Coordinador | Misma pantalla | Lectura filtrada (`ReanalysisLoadsQuery::careerScopeOf`) | `academic_load.proposal.view` sin `academic_load.load.view` de esa carga; solo cargas que imparten materias de sus carreras. | Nada. Ve los bloques de sus carreras, sin acciones y con la nota de que los ajustes los hace la jefatura; sin el avance de calificaciones ni los motivos de toda la carga (RA-07). | — |
| 6 | Quien ve la carga completa | Misma pantalla, en re-análisis: bloques por materia y campus con filtros de clase, carrera, campus y búsqueda; drawer «Lo que ya cambiaste» | Lectura: `ReanalysisDiffQuery`, `ReanalysisBoardQuery` | Carga en `reanalysis`. | Nada. Cada carrera sale sobrante, faltante o ajustada con el umbral `demand.highlight_threshold` (RA-04); las de primer semestre no se clasifican (RA-09). | — |
| 7 | Jefe (ver: también jefe de proyecto docente y Subdirección) | «Sugerencias» de un bloque (drawer `scheduling::components.reanalysis-suggestions`) | Lectura: `ReanalysisSuggestionsQuery` y `ReanalysisAdvisor` | Ver: `academic_load.load.view` de la carga completa (el coordinador no). Actuar: además `academic_load.load.start_reanalysis` y la carga en `reanalysis`; quien no, ve los botones deshabilitados con el motivo. | Nada. Contra los lugares de ahora: faltante → ampliar cupo, si no alcanza cambiar salón, si no alcanza abrir un grupo; sobrante → cerrar un grupo, solo si al cerrarlo ninguna carrera queda faltante (sus lugares que hacen falta pasan a otros grupos donde la carrera ya tiene cupo; se prefiere uno sin docente y luego el de menos lugares; uno con docente se muestra bloqueado hasta quitárselo), uno por materia y campus a la vez. Al abrir el bloque vienen marcadas las que se pueden aplicar. | — |
| 8 | Jefe | Tarjeta «Abrir un grupo», buscar horario y salón | `NewGroupPlacementQuery::place` → evento `NewGroupPlacementRequested` → `ProvideNewGroupPlacement` (Solver) | Las mismas que aplicarla (paso 10). El motor (heurística, 5 s) coloca solo el grupo nuevo con lo demás fijo, en salones sin dueño o del departamento. | Nada se escribe; el lugar se guarda en la pantalla. | — |
| 9 | Jefe | Tarjeta, «Aplicar» (cerrar un grupo pide confirmación; «Editar» cambia los lugares, de 1 al máximo) | `ApplyReanalysisSuggestion` | `startReanalysis` y, por grupo, `GroupPolicy`: `manageQuotas` (y `manage` si sube la capacidad), `assignRoom` para cambiar salón, `cancel` para cerrar. Carga en `reanalysis`; grupos vivos de la carga con la capacidad y los cupos que vio la sugerencia; cerrar exige un grupo sin docente. | En una transacción: ampliar cupo con `SetGroupCapacity` y `SetGroupQuotas`; cambiar salón con `AssignSessionRoom` (pide préstamo si el salón es de otro departamento) y luego amplía; cerrar reparte lugares con `SetGroupQuotas` y cancela con `CancelGroup`. Cada Action deja su bitácora. | Lo que avisen esas Actions (préstamo pedido o cancelado, [flujo 11](11-cupos-acuerdos-y-salones.md)); a docentes y carreras, solo al republicar. |
| 10 | Jefe | Tarjeta «Abrir un grupo», «Aplicar» | `OpenReanalysisGroup` | `startReanalysis` y, sobre el grupo que va a nacer, `manage`, `editSessions`, `assignRoom` y `manageQuotas`. Carga en `reanalysis`; los grupos de la materia en el campus siguen como se leyeron; cada salón sigue libre a cada hora (HC-02, HC-10, HC-11). | Grupo `planned` suelto y sin docente, con la carrera como dueña, la capacidad con la que nacería de una propuesta y como cupo lo que le falta a la carrera; sus sesiones con `ReplaceGroupSessions`; toma la clave de su hora. | Nadie. `GroupsCreated`. |
| 11 | Jefe | «Aplicar las N elegidas» (con confirmación) | `ApplyReanalysisSuggestions` | Antes de escribir: `startReanalysis`, carga en `reanalysis`, ningún par de elegidas choca (`SuggestionBatch`) y los permisos de cada grupo; si algo de eso falla no aplica ninguna. «Abrir un grupo» solo con su lugar ya buscado y va primero. | Cada una con su Action y su transacción; las que ya no se pueden se dicen con su motivo y las demás se aplican. | Nadie. |
| 12 | Jefe | Tarjeta, «Descartar» | Ninguna (solo la pantalla) | — | La sugerencia se esconde mientras la pantalla siga abierta; vuelve al recargar. | — |
| 13 | Cada quien con sus permisos de siempre | «Editor de horarios» (coordinador: sesiones y campus de los grupos de su carrera; jefe: todo; jefe de proyecto docente: sesiones, salón y cupos), «Carga actual» (jefe y jefe de proyecto docente), «Asignación docente» y «Corridas del motor» (no abre para el jefe; ver [flujo 10](10-horarios-y-motor.md)) | Las Actions de los flujos [10](10-horarios-y-motor.md), [11](11-cupos-acuerdos-y-salones.md) y [12](12-asignacion-docente.md) | En `reanalysis` la carga se edita como en ajustes; estas pantallas no piden el permiso de iniciar el re-análisis, solo los de `GroupPolicy` y Staffing. Las solicitudes de cambio no se piden ni se deciden en re-análisis (`RequestChange` y `ApproveChangeRequest` exigen la carga en asignación o ajustes). | Lo que haga cada Action. | — |
| 14 | Jefe (o admin) | «Re-análisis de la carga», «Cancelar re-análisis» (con confirmación; deshabilitado con el motivo si ya hay cambios) | `CancelReanalysis` → `TransitionLoad` | `AcademicLoadPolicy::cancelReanalysis` (`academic_load.load.start_reanalysis`). Con la carga bloqueada: sigue en `reanalysis` y `ReanalysisChangesQuery` no encuentra ningún grupo distinto de la última versión (sesiones con día, horas, salón y tipo; docente; cupo total y por carrera; justificación; estado; grupos nuevos o cancelados). Si hay, «Ya cambiaste N grupos desde la versión V: ciérralo y publica la versión V+1.» | `reanalysis` → `published` con el comentario «Re-análisis cancelado sin cambios»; sin versión nueva ni cambio de `current_version`, `published_by` o `published_at`. | Nadie. |
| 15 | Jefe o Subdirección | «Cerrar re-análisis» lleva a «Cierre de la carga» (`/cierre-de-la-carga`, [flujo 15](15-validacion-cierre-y-aprobacion.md)) | `CloseLoad` | `academic_load.load.close`; las guardas del cierre: HC-15 sin contar HC-03 ni HC-12, solicitudes de cambio, acuerdos. | `reanalysis` → `closed`; los grupos planeados pasan a confirmados. | Si la modalidad exige visto bueno, a Subdirección ([flujo 15](15-validacion-cierre-y-aprobacion.md)). |
| 16 | Subdirección (o admin) | «Cierre de la carga» o «Avance del cierre», «Reabrir» con motivo (el diálogo dice que vuelve a re-análisis) | `ReopenLoad` | `academic_load.load.reopen`; motivo obligatorio; carga `closed` o `approved` cuyo último cierre salió de `reanalysis` (`ReanalysisCycleQuery::closedFromReanalysis`). | → `reanalysis` (RA-08), con el motivo en su historial; la versión publicada sigue vigente. | Campana «Subdirección reabrió la carga de <depto>», con el motivo, a los titulares de `academic_load.load.start_staffing` del departamento y la modalidad (el jefe). |
| 17 | Jefe o Subdirección | Publicar ([flujo 16](16-publicacion-y-versiones.md)) | `PublishLoad` | Carga `closed` o `approved`; desde `reanalysis` no se publica. | Versión n + 1 con su diff y el motivo «re-análisis». | Paso 18. |
| 18 | Nexus (automático) | Cola, listener `NotifyAffectedOnRepublication` de `LoadTransitioned` a `published` desde un estado que no es `reanalysis`, con versión 2 o mayor | `NotifyRepublication` | El diff guardado de esa versión no está vacío. | Nada. | `LoadRepublished` (campana y correo), solo con las líneas de cada quien: cada docente afectado (con ficha activa; con usuario, campana y correo institucional; sin usuario, solo correo a su institucional); los coordinadores (titulares de `academic_load.proposal.submit`) de cada carrera afectada en la modalidad, al buzón de su puesto; los jefes (titulares de `academic_load.agreement.decide`) de otros departamentos por préstamos de salón o grupos compartidos tocados. No avisa a Subdirección, a Servicios Escolares ni al jefe de la carga (salvo como docente). |

## Reglas que aplican

- `RA-01` — el jefe inicia el re-análisis de su carga: `StartReanalysis` autoriza `academic_load.load.start_reanalysis`; Subdirección no lo inicia.
- `RA-02` — lo habilitan las calificaciones del semestre actual: `ReanalysisAvailabilityQuery` se evalúa en el momento (lote de kárdex, calificaciones nuevas, proyección al día), todo contra la fecha de la última publicación de la carga, y el aviso sale al recalcularse la proyección.
- `RA-03` — republicar pide el visto bueno si la modalidad lo exige: lo decide el perfil de la modalidad al cerrar.
- `RA-04` — sobrante, faltante o ajustada con `demand.highlight_threshold`.
- `RA-05` y `RA-06` — al republicar avisa a docentes, coordinadores y jefes de otros departamentos afectados, por campana y correo; no a Servicios Escolares.
- `RA-07` — en «Re-análisis de la carga» el coordinador solo ve el diff de su carrera y las sugerencias las aplica quien tiene `academic_load.load.start_reanalysis` (el jefe); las demás pantallas de edición no cambian sus permisos en re-análisis.
- `RA-08` — la devolución de una carga re-analizada vuelve a `reanalysis`.
- `RA-09` — las materias de primer semestre no se clasifican ni dan sugerencias.
- `RA-10` — cancelar solo sin cambios, comparando de forma estricta con la última versión.
- `HC-05` y `HC-07` — ampliar un cupo no sube la capacidad más que el salón más chico ni la baja de lo repartido y apartado.
- `HC-02`, `HC-06`, `HC-10`, `HC-11` — cambiar de salón o abrir un grupo solo usa salones libres, del tipo de la sesión, sin bloqueo y sin préstamo vivo de otro grupo.
- `HC-15` — la carga re-analizada se cierra con las mismas guardas que en asignación.

## Lo que hace solo el sistema

- **Aviso de re-análisis disponible:** `DemandForecastsComputed` → `NotifyReanalysisAvailableOnForecastsComputed` (en
  cola) → `NotifyReanalysisAvailable`, por la campana, al jefe.
- **Aviso de devolución:** `LoadTransitioned` → `NotifyOnLoadClosingTransition` (en cola) → `NotifyLoadClosing` manda
  `LoadReopened` al jefe cuando la carga vuelve a `reanalysis` desde `closed` o `approved`.
- **Avisos de la republicación:** `LoadTransitioned` → `NotifyAffectedOnRepublication` (en cola) → `NotifyRepublication`
  → `LoadRepublished`. Cancelar el re-análisis no avisa.
- **Lugar del grupo nuevo:** `NewGroupPlacementRequested` → `ProvideNewGroupPlacement` (Solver), en la petición, sin
  corrida guardada; si el motor falla, la tarjeta dice que no hay lugar y el error queda registrado.
- **Después de aplicar:** las Actions de horarios avisan `GroupsCreated`, `GroupScheduleChanged` y `GroupCancelled`, que
  recalculan choques, clave y ranking ([flujo 10](10-horarios-y-motor.md)); la pantalla se vuelve a pintar con
  `reanalysis-adjusted`.

## Dónde está en el código

- Transiciones y avisos: `app/Modules/AcademicLoad/Actions/Transitions/StartReanalysis.php`, `CancelReanalysis.php`, `ReopenLoad.php`, `NotifyReanalysisAvailable.php`, `NotifyRepublication.php`, `NotifyLoadClosing.php`; `Listeners/NotifyReanalysisAvailableOnForecastsComputed.php`, `NotifyAffectedOnRepublication.php`; `Notifications/ReanalysisAvailable.php`, `LoadRepublished.php`, `LoadReopened.php`.
- Consultas de AcademicLoad: `app/Modules/AcademicLoad/Queries/ReanalysisAvailabilityQuery.php`, `ReanalysisChangesQuery.php`, `ReanalysisCycleQuery.php`, `ReanalysisDiffQuery.php`; estados en `Enums/LoadStatus.php`; permisos en `Policies/AcademicLoadPolicy.php` y `AcademicLoadServiceProvider.php`.
- Sugerencias: `app/Modules/Scheduling/Actions/ApplyReanalysisSuggestion.php`, `ApplyReanalysisSuggestions.php`, `OpenReanalysisGroup.php`, `SetGroupCapacity.php`, `CancelGroup.php`; `Rules/ReanalysisAdvisor.php`, `Rules/Reanalysis/*`; `Queries/ReanalysisSuggestionsQuery.php`, `NewGroupPlacementQuery.php`; `Enums/ReanalysisSuggestionKind.php`; `app/Modules/Solver/Listeners/ProvideNewGroupPlacement.php`, `Queries/NewGroupSlotQuery.php`.
- Pantallas: `app/Modules/Scheduling/Livewire/pages/reanalysis/` y `Livewire/components/reanalysis-suggestions/`, parciales en `Views/reanalysis/`; consultas `Queries/ReanalysisLoadsQuery.php`, `ReanalysisStateQuery.php`, `ReanalysisBoardQuery.php`.
- Documentación: `docs/dominio/reglas-de-negocio.md` («Re-análisis de la carga»), `docs/plan/fase-8-reanalisis.md`.
- Pruebas: `tests/Feature/Scheduling/ReanalysisPageTest.php`, `ReanalysisSuggestionsDrawerTest.php`, `ReanalysisSuggestionsBatchTest.php`, `ReanalysisSuggestionsQueryTest.php`, `ApplyReanalysisSuggestionTest.php`, `ApplyReanalysisSuggestionsTest.php`, `OpenReanalysisGroupTest.php`, `ReanalysisNewGroupPlacementTest.php`, `ReanalysisOpenGroupDrawerTest.php`; `tests/Unit/Scheduling/ReanalysisAdvisorTest.php`, `SuggestionBatchTest.php`.
