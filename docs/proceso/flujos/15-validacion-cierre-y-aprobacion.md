# Validar, cerrar y aprobar la carga

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

Son tres trámites sobre la carga de un departamento en una modalidad (con los grupos de todos sus campus). **Validar**:
la coordinación revisa la carga de su carrera y deja observaciones; el jefe y el JPD revisan grupo por grupo, corrigen,
atienden observaciones y validan. Validar es una constancia: no cambia el estado de la carga ni detiene nada.
**Cerrar**: el jefe (o Subdirección) resuelve lo que falta según HC-15, justifica los grupos sin docente o sin salón y
cierra; los grupos activos quedan confirmados y la carga ya no se edita. **Aprobar**: solo si la modalidad exige el visto
bueno, Subdirección lo da o regresa la carga con comentarios. Subdirección también reabre, con motivo, una carga
cerrada, aprobada o publicada. Lo que sigue es la [publicación](16-publicacion-y-versiones.md).

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Coordinador de carrera | `staffing.load_validation.career` (modalidad, carrera; los campus de su perfil) | En «Validar la carga» de su carrera: observa, edita o retira observaciones pendientes y valida. |
| Jefe de departamento | `staffing.load_validation.department`, `academic_load.load.close`, `academic_load.load.start_staffing` | Valida su departamento (marca revisados, corrige, atiende observaciones) y marca revisada la carga de cada docente en «Carga por docente» (VC-07); en «Cierre de la carga» justifica, cierra y vuelve a asignación. |
| Jefe de proyecto docente (JPD) | `staffing.load_validation.department` | Lo mismo que el jefe en la validación del departamento y en la revisión por docente. No entra a «Cierre de la carga» ni cierra. |
| Subdirección | `academic_load.load.close`, `academic_load.load.reopen`, `academic_load.load.approve` | Cierra y justifica cualquier carga; ve «Avance del cierre»; da el visto bueno o regresa con comentarios; reabre. No vuelve a asignación. |
| Admin | Todos los permisos (concesión implícita) | Puede hacer todo lo anterior. |
| Nexus (automático) | — | Revisa lo que falta con el validador, veta el cierre, confirma los grupos y manda los avisos. |

### Cómo llega cada quien a las pantallas

| Pantalla | En el menú | Otros caminos |
|---|---|---|
| «Validar la carga» de la carrera (`/validacion/carga/carrera`) | Académico › Validación, para quien tiene `staffing.load_validation.career` y no el del departamento. No depende de la carga oculta (MN-05) ni de la etapa (MN-06). | El aviso «Atendieron tu observación». |
| «Validar la carga» del departamento (`/validacion/carga/departamento`) | Académico › Validación, para el jefe y el JPD. El jefe enfocado (MN-09) la conserva en su menú. No depende de la carga oculta ni de la etapa. | El aviso «La coordinación de … validó la carga». |
| «Cierre de la carga» (`/staffing/closing`) | Carga académica › Cierre y publicación, para quien tiene `academic_load.load.close`, mientras el periodo tenga una carga en curso (MN-04). Al jefe, solo en las etapas de cierre y publicación de su carga (MN-06): carga en Asignación, Ajustes, Cerrada, Aprobada, Publicada o Re-análisis. Al jefe enfocado (MN-09), nunca. Subdirección, mientras la carga académica esté visible (MN-05). | Los avisos de la campana «Subdirección reabrió la carga de …», «Subdirección dio el visto bueno a la carga de …» y, a Subdirección, «La carga de … espera tu visto bueno»; «Cerrar re-análisis» en la pantalla de re-análisis ([flujo 17](17-reanalisis.md)); «Abrir en Cierre de la carga» en el cajón de «Avance del cierre»; la franja de «Validar la carga» del departamento; la dirección. |
| «Avance del cierre» (`/staffing/closing-board`) | Carga académica › Cierre y publicación, para quien tiene `academic_load.load.reopen` (Subdirección y el admin), mientras haya carga en curso y la carga académica esté visible. | — |

El jefe enfocado (MN-09) es el jefe de un departamento académico con el parámetro «Jefes de departamento enfocados en
validar» (`core.department_heads_focused`) encendido, que es lo de fábrica: su menú, el buscador, la banda y los atajos
de Inicio solo traen Inicio, Mi espacio, «Validar catálogos» y «Validar la carga» del departamento. Las demás pantallas
le abren por enlace o por la campana, con su permiso y su etapa. Para llegar a «Cierre de la carga» y a
«Carga por docente» sin el menú, «Validar la carga» del departamento trae una franja (`staffing::components.closing-strip`,
`ClosingStripQuery`; carga en diferido porque su cuenta corre el validador). Con la carga en Asignación o en Re-análisis,
a quien la puede cerrar le dice «Faltan N grupos y N trámites para cerrar» o «Lista para cerrar», con la misma cuenta de
«Cierre de la carga». Lleva a «Cierre de la carga» (`academic_load.load.close`), a «Carga por docente»
(`staffing.teacher_load.view`), a «Revisar por docente» («Carga por docente» filtrada «Por revisar», solo a quien puede
marcar la revisión de los docentes del departamento de la carga: `LoadTeacherReviewPolicy::review`, VC-07; las dos abren
el departamento y la modalidad de la carga), a «Orden de selección» (con la condición de esa entrada del menú: una selección a la
vista de su departamento) y, con la carga publicada o en re-análisis, a «Re-análisis de la carga». Con la carga publicada
dice las dos salidas: que Subdirección la reabra o iniciar un re-análisis. Cada enlace sale solo con el permiso de su
pantalla, y uno a una pantalla de la carga que el menú le cierra (su etapa, MN-06, o la carga oculta, MN-05) no sale:
con la carga cerrada, aprobada o publicada, el jefe y el JPD no ven «Carga por docente» ni «Revisar por docente», que
les abren en la etapa de asignación (Asignación, Ajustes o Re-análisis). Con el parámetro apagado, el jefe ve «Cierre de la carga» en el menú según su etapa.

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    subgraph COORD["Coordinación de carrera (validación: no detiene el cierre)"]
        C1(["Revisa la carga de su carrera"])
        C2["Observa lo que falta o sobra y valida"]
    end
    subgraph DEPTO["Jefe de departamento o JPD (validación: no detiene el cierre)"]
        D1["Revisa grupos, corrige y atiende observaciones"]
        D2(["Valida la carga del departamento"])
    end
    subgraph JEFE["Jefe de departamento (Subdirección también cierra)"]
        J1(["Abre «Cierre de la carga»"])
        J2["Corrige lo que falta o justifica grupos"]
        J3["Pulsa «Cerrar carga»"]
        J4["Corrige y pulsa «Volver a asignación»"]
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Falta algo para cerrar?"}
        S2[["Cierra la carga y confirma sus grupos"]]
        S3{"¿La modalidad exige visto bueno?"}
        S5[["Queda cerrada esperando el visto bueno"]]
        S4[["Aprueba la carga"]]
        S6[["Vuelve a Ajustes o a Re-análisis"]]
        E1(["Sigue en la publicación"])
    end
    subgraph SUB["Subdirección"]
        B1{"¿Da el visto bueno?"}
        B2["Regresa con comentarios"]
    end
    C1 --> C2
    C2 -.->|"avisa"| D1
    D1 --> D2
    J1 --> J2
    J2 --> J3
    J3 --> S1
    S1 -->|"sí"| J2
    S1 -->|"no"| S2
    S2 --> S3
    S3 -->|"no"| E1
    S3 -->|"sí"| S5
    S5 -.->|"avisa"| B1
    B1 -->|"sí"| S4
    S4 --> E1
    B1 -->|"no"| B2
    B2 --> S6
    S6 --> J4
    J4 --> J1
```

### Etapa: validación de la carga

Las dos pantallas se llaman «Validar la carga» (menú Académico › Validación; quien tiene los dos permisos ve solo la del
departamento). Se abren en cualquier estado de la carga y también con la carga académica oculta.

```mermaid
flowchart TB
    subgraph COORD["Coordinación de carrera"]
        C1(["Abre «Validar la carga» de su carrera (elige carrera si valida varias)"])
        C2{"¿Falta o sobra algo?"}
        C3["Levanta una observación en el cajón"]
        C7["Pone qué departamento imparte un grupo"]
        C4["Edita o retira la observación pendiente"]
        C5["Pulsa «Validar la carga» y confirma"]
        C6(["Recibe «Atendieron tu observación»"])
    end
    subgraph SIS["Nexus (automático)"]
        S1[["Guarda la validación de la carrera con su foto"]]
        S3[["Deja el grupo marcado como revisado"]]
        S2[["Guarda la validación del departamento con su foto"]]
        S4[["Pasa el grupo a la carga del departamento que lo imparte y avisa a sus jefes"]]
        S5[["Guarda la marca del docente con sus grupos"]]
    end
    subgraph DEPTO["Jefe de departamento o JPD"]
        D1(["Abre «Validar la carga» del departamento"])
        D2["Corrige el grupo en su cajón"]
        D3["Marca grupos como revisados"]
        D4["Marca atendida la observación"]
        D7["Pulsa «Validar la carga»"]
        D5{"¿Quedan grupos sin revisar?"}
        D6["Confirma validar con grupos sin revisar"]
        D8["«Revisar por docente»: marca revisada<br/>la carga de cada docente"]
    end
    C1 --> C2
    C1 --> C7
    C7 --> S4
    S4 -.->|"avisa"| D1
    C2 -->|"sí"| C3
    C2 -->|"no"| C5
    C3 --> C4
    C3 --> C5
    C3 --> D4
    C5 --> S1
    S1 -.->|"avisa"| D1
    D4 -.->|"avisa"| C6
    D1 --> D2
    D2 --> S3
    D1 --> D3
    D3 --> S3
    D1 --> D7
    D7 --> D5
    D5 -->|"sí"| D6
    D6 --> S2
    D5 -->|"no"| S2
    D1 --> D8
    D8 --> S5
```

### Etapa: cierre

```mermaid
flowchart TB
    subgraph JEFE["Jefe de departamento (Subdirección también cierra)"]
        J1(["Abre «Cierre de la carga»"])
        J2{"¿La carga está en Ajustes?"}
        J3["Pulsa «Volver a asignación» (solo el jefe)"]
        J4["Revisa «Para cerrar» y va a corregir"]
        J5["Justifica grupos sin docente o sin salón"]
        J6["Pulsa «Cerrar carga» y confirma"]
    end
    subgraph SIS["Nexus (automático)"]
        R1{"¿Choques duros, grupos sin horario o solicitudes aprobadas sin aplicar?"}
        V2(["Sigue en Ajustes: la pantalla da los motivos"])
        R2[["Pasa la carga a Asignación"]]
        S1{"¿Falta algo: grupos, solicitudes o acuerdos?"}
        V1(["No se cierra: la pantalla da los motivos"])
        S2[["Cierra y confirma los grupos activos"]]
        S3{"¿La modalidad exige visto bueno?"}
        S4[["Queda cerrada, esperando el visto bueno"]]
        E1(["Cerrada: sigue la publicación"])
    end
    subgraph SUB["Subdirección"]
        B1(["Recibe «La carga espera tu visto bueno»"])
    end
    J1 --> J2
    J2 -->|"sí"| J3
    J3 --> R1
    R1 -->|"sí"| V2
    R1 -->|"no"| R2
    R2 --> J4
    J2 -->|"no"| J4
    J4 --> J5
    J5 --> J6
    J6 --> S1
    S1 -->|"sí"| V1
    S1 -->|"no"| S2
    S2 --> S3
    S3 -->|"no"| E1
    S3 -->|"sí"| S4
    S4 -.->|"avisa"| B1
```

### Etapa: visto bueno, regreso y reapertura

«Dar visto bueno» y «Regresar con comentarios» solo aparecen si el perfil de la modalidad de la carga tiene
`requires_subdireccion_approval`; de fábrica ninguna modalidad lo tiene (se enciende en el perfil de la modalidad, en
«Modalidades»). «Reabrir carga» existe en cualquier modalidad.

```mermaid
flowchart TB
    subgraph SUB["Subdirección"]
        B0(["Abre la carga cerrada que espera visto bueno"])
        B1{"¿Da el visto bueno?"}
        B2["Pulsa «Dar visto bueno», comentario opcional"]
        B3["Pulsa «Regresar con comentarios» y los escribe"]
        B4(["Reabre con motivo una carga cerrada, aprobada o publicada"])
    end
    subgraph SIS["Nexus (automático)"]
        S1[["Pasa la carga a Aprobada"]]
        E1(["Lista para publicar"])
        S2{"¿Cerrada o aprobada tras un re-análisis?"}
        S3[["La carga vuelve a Re-análisis"]]
        S4[["La carga vuelve a Ajustes"]]
    end
    subgraph JEFE["Jefe de departamento"]
        J1(["Recibe «Subdirección reabrió la carga» con el motivo"])
        J2(["Recibe «Subdirección dio el visto bueno»"])
        J3["Corrige, vuelve a asignación y cierra otra vez"]
    end
    B0 --> B1
    B1 -->|"sí"| B2
    B2 --> S1
    S1 --> E1
    S1 -.->|"avisa"| J2
    B1 -->|"no"| B3
    B3 --> S2
    B4 --> S2
    S2 -->|"sí"| S3
    S2 -->|"no"| S4
    S3 -.->|"avisa"| J1
    S4 -.->|"avisa"| J1
    S4 --> J3
```

## Estados

### La carga, en lo que toca a este proceso

Solo las transiciones de este proceso; la tabla completa, con quién y con qué guardas, está en
[Estados de la carga](09-estados-de-la-carga.md).

```mermaid
stateDiagram-v2
    staffing --> adjusting : Se aprueba una solicitud de cambio (flujo 14)
    adjusting --> staffing : El jefe vuelve a asignación, se aplica la última solicitud o se abre a la selección
    staffing --> closed : El jefe o Subdirección la cierra cuando no le falta nada
    reanalysis --> closed : Se cierra el re-análisis con las mismas guardas
    closed --> approved : Subdirección da el visto bueno si la modalidad lo exige
    closed --> adjusting : Subdirección la reabre o la regresa con comentarios
    approved --> adjusting : Subdirección la reabre con motivo
    published --> adjusting : Subdirección la reabre con motivo
    closed --> reanalysis : Subdirección devuelve una carga re-analizada
    approved --> reanalysis : Subdirección devuelve una carga re-analizada
    closed --> published : Se publica sin visto bueno (flujo 16)
    approved --> published : Se publica (flujo 16)
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `staffing` | «Asignación»; en «Cierre de la carga», «Faltan N grupos y M trámites para cerrar» o «Lista para cerrar» | La única desde la que se cierra (además de `reanalysis`). |
| `adjusting` | «Ajustes»; «Reabierta el …» si viene de cerrada, aprobada o publicada, o «En Ajustes» | Se edita, pero no se cierra ni se publica: su única salida es Asignación, por las tres vías de «Cómo sale la carga de Ajustes». |
| `closed` | «Cerrada el …», con «espera el visto bueno de Subdirección» o «falta publicarla» | Grupos confirmados; ya no se editan horarios, salones, cupos ni docentes. |
| `approved` | «Con visto bueno el …», «falta publicarla» | Solo existe en una modalidad que exige el visto bueno. |
| `published` | «Publicada» | Ya pasó el cierre; no se le cuentan faltantes. |
| `reanalysis` | «En re-análisis» | Se cierra con las mismas guardas ([Re-análisis](17-reanalisis.md)). |

### Cómo sale la carga de Ajustes

Desde Ajustes la única transición del diagrama es a Asignación (`LoadStatus::transitions()`); para cerrar hay que
volver primero a Asignación. El código tiene tres vías:

| Vía | Quién y dónde | Vetos |
|---|---|---|
| «Volver a asignación» (`ReturnToStaffing`) | El jefe del departamento en «Cierre de la carga» (`academic_load.load.start_staffing`). | Cualquier choque duro en los grupos de la carga, sin HC-03 (empalme del alumno tipo) ni HC-12 (horas semanales del grupo) mientras `scheduling.closing_waives_planned_conflicts` esté encendido; con bloques de tiempo, grupos sin horario (`BlockStaffingWithHardConflicts`); solicitudes de cambio aprobadas sin aplicar (`BlockReturnWithApprovedChangeRequests`). |
| Al aplicar la última solicitud de cambio aprobada (`MarkChangeRequestApplied` → `ReturnToStaffing`; [flujo 14](14-solicitudes-de-cambio.md)) | Nexus, después de que quien aplica la escribe o la marca aplicada. | Los mismos. Si la vetan, la solicitud queda aplicada y la carga sigue en Ajustes. |
| Abrir la carga a la selección (`OpenLoadForSelection`) | Al publicar una orden de selección que incluye la carga (`PublishSelection`, con `staffing.selection.manage`; de fábrica, el admin), o con el comando de servidor `academic-load:open-without-selection` (SEL-20). | Ninguno: no pasa por los vetos de Scheduling ni de Staffing. Deja la fila de `load_transitions` y la bitácora. |

A Ajustes se llega con choques HC-03 o HC-12 cuando ya estaban con la carga en Asignación (aparecieron después de
entrar, o la carga entró por la selección, que no revisa choques) y se aprueba una solicitud de cambio, que solo bloquea
los choques que el cambio agrega; o cuando Subdirección reabre una carga cerrada, aprobada o publicada que los tenía.
Esos choques no vetan el regreso a Asignación mientras `scheduling.closing_waives_planned_conflicts` esté encendido.

### Las marcas de la validación (sin enum)

| Estado (columna en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| Observación pendiente (`withdrawn_at` y `resolved_at` vacíos) | Insignia de advertencia con el tipo y la cantidad; «Editar» y «Retirar» para la coordinación, «Marcar atendida» para el departamento | Espera que el departamento la atienda. |
| Observación atendida (`resolved_at`, `resolved_by`, `resolution_note`) | «Atendida por … · fecha · nota» | El departamento la dio por atendida. Final. |
| Observación retirada (`withdrawn_at`, `withdrawn_by`) | Deja de verse para todos | La coordinación la retiró. Final. El renglón queda. |
| Grupo revisado (renglón en `load_group_reviews`) | «Revisado» o «Por revisar»; «N de M revisados» con barra | Quitar la marca borra el renglón. |
| Carga de un docente revisada (renglón en `load_teacher_reviews`; estado calculado `TeacherLoadReviewState`, VC-07) | En «Carga por docente»: «Por revisar», «Revisada» o «Cambió desde la revisión»; cifra y filtro «Por revisar» | Revisada mientras sus grupos de hoy sean los guardados en la marca. Quitar la marca borra el renglón. Estados en [Asignación docente](12-asignacion-docente.md). |
| Validación (último renglón de `load_validations` por periodo, modalidad y carrera o departamento) | «Validada · nombre · fecha» o «Sin validar»; botón «Validar de nuevo» | Cada validación deja otro renglón con su foto; la vigente es la última. |

## Paso a paso

### Validación

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Coordinador | «Validar la carga», `/validacion/carga/carrera` (`staffing.validation.career`) | Lee `CareerLoadQuery::board` | `staffing.load_validation.career` sobre la carrera (con los campus de su perfil). Cualquier estado de la carga. Ve las materias con grupos de su carrera (de todos los departamentos), con grupos, horario corto, lugares y espacio; filtros por semestre, «Todas / Con observación» y búsqueda. Si valida más de una carrera en la modalidad, un selector «Carrera» (`?carrera=`) elige la que ve; con una sola no sale. Una materia que imparte otro departamento lleva «Imparte: <departamento>» (GD-01). | — | — |
| 1 bis | Coordinador, o admin | «Imparte» en la fila de la materia → cajón con sus grupos | `SetGroupTeachingDepartment` | `GroupPolicy::setTeachingDepartment` (la coordinación de la carrera dueña del grupo, o el admin). Grupo sin cancelar y sin docente; carga editable; departamento nuevo con carga en el periodo y la modalidad; sin sesiones con salón ni acuerdo de grupo compartido vivo (detalle en [Horarios y motor](10-horarios-y-motor.md), paso 6 bis) | `groups.teaching_department_id`. El grupo pasa a la carga y a la validación del departamento nuevo; las observaciones pendientes sobre él pasan con él (`FollowGroupTeachingDepartment`) y se quita su marca de «revisado» (supuesto por confirmar). Las observaciones sin grupo van al departamento que imparte todos los grupos de la materia en la carga de la carrera; si no es uno solo, al de la materia. «Validar la carga» del departamento muestra cada materia una vez por departamento que la imparte | Jefes del departamento de la materia, del que lo impartía y del que lo imparte (campana; no a quien lo cambió) |
| 2 | Coordinador | «Observar» en una materia o grupo, o «Falta una materia que no está en la carga»; cajón «Nueva observación» | `RecordLoadObservation` | Tipo: «Falta un grupo», «Sobra un grupo», «Cambiar lugares», «Falta la materia» u «Otra». Todos menos «Otra» piden una cantidad de 1 a `QuotaRules::MAX_SEATS`: en «Falta un grupo» y «Sobra un grupo», los grupos que propuso; en «Falta la materia», los grupos que pide; en «Cambiar lugares», los lugares por grupo. «Otra» no lleva cantidad y pide nota. Nota hasta 500 caracteres. «Falta la materia» solo para una materia de un plan en uso de la carrera (activo o con alumnos activos, CV20) sin grupo, y sin grupo. La pantalla solo manda grupo en «Cambiar lugares» (uno, o todos los de la materia); el grupo tiene que ser de esa materia y carrera y no estar cancelado. | Crea `load_observations` dirigida al departamento de la materia. Bitácora. | Nadie: el departamento la ve en su pantalla. |
| 3 | Coordinador | «Tus observaciones» › «Editar» o «Retirar» | `UpdateLoadObservation` o `WithdrawLoadObservation` | Observación pendiente. `LoadObservationPolicy::update`: el permiso de validar esa carrera. | Editar cambia tipo, cantidad y nota (el grupo se conserva solo en «Cambiar lugares»). Retirar llena `withdrawn_at` y `withdrawn_by`. Bitácora. | — |
| 4 | Coordinador | «Validar la carga» y, en el modal, «Validar» | `ValidateCareerLoad` | El permiso de la carrera. No exige que no haya observaciones. | Renglón en `load_validations` (`scope = career`) con la foto: materias, grupos, lugares y observaciones pendientes. Bitácora. No cambia el estado de la carga. | Jefes y JPD de cada departamento con grupos u observaciones de la carrera (`CareerLoadValidated`: «La coordinación de … validó la carga», con sus observaciones pendientes; campana). |
| 5 | Jefe o JPD | «Validar la carga», `/validacion/carga/departamento` (`staffing.validation.department`) | Lee `DepartmentLoadReviewQuery::board` | `staffing.load_validation.department` sobre el departamento, en todos sus campus. Cualquier estado de la carga. Ve el estado de la carga, la validación de cada carrera, las observaciones, el avance «N de M revisados» y la tabla de grupos con segmentos («Por revisar», «Revisados», «Con observación», «Todos») y filtros rápidos (sin docente, sin salón, con choque, espacio sin marcar). | — | — |
| 6 | Jefe o JPD | Columna «Revisión»: «Marcar revisado», selección de varios (hasta 500), teclado, «Quitar la marca» | `MarkGroupsReviewed` o `UnmarkGroupReviewed` | Solo grupos no cancelados del departamento en el periodo y la modalidad. Marcar es idempotente. | Crea o borra el renglón de `load_group_reviews`. Bitácora. | — |
| 7 | Jefe o JPD | «Editar» abre el cajón de «Carga actual» (sesiones, salones, docente); cupo y tipo de espacio en la fila | Las Actions de siempre (por ejemplo `SetGroupCapacity`, `SetSubjectRequiredSpace`) con sus policies | Las de cada Action (por ejemplo, la carga editable para el horario). | Lo corregido; guardar en el cajón deja el grupo revisado (VC-S3). | — |
| 8 | Jefe o JPD | «Marcar atendida» en una observación pendiente; modal con nota opcional | `ResolveLoadObservation` | Observación pendiente de su departamento. `LoadObservationPolicy::resolve`. Nota hasta 500 caracteres. | `resolved_at`, `resolved_by`, `resolution_note`. Bitácora. | Al autor, si todavía coordina esa carrera (`LoadObservationResolved`: «Atendieron tu observación»; campana). |
| 9 | Jefe o JPD | «Validar la carga» | `ValidateDepartmentLoad` | El permiso del departamento. Con grupos sin revisar, un modal pide confirmar. | Renglón en `load_validations` (`scope = department`) con grupos, revisados y observaciones pendientes. Bitácora. | Nadie. |
| 9 bis | Jefe o JPD | «Revisar por docente» en la franja, que abre «Carga por docente» en «Por revisar» con el departamento y la modalidad de la carga (`/carga-por-docente?depto=…&modalidad=…&estado=por-revisar`); en el cajón del docente, «Marcar revisada» o «Quitar revisión» | `MarkTeacherLoadReviewed` o `UnmarkTeacherLoadReviewed` | `LoadTeacherReviewPolicy::review`: el permiso del departamento sobre el de la pantalla, en su modalidad (VC-07). Al jefe y al JPD, «Carga por docente» solo les abre en la etapa de asignación de su carga (MN-06: Borrador, Propuesta, Asignación, Ajustes o Re-análisis); con la carga cerrada, aprobada o publicada la franja no lleva ahí. | Crea, renueva o borra el renglón de `load_teacher_reviews` (quién, cuándo, grupos). Bitácora. No cambia la carga ni detiene el cierre. | Nadie. |

### Cierre, visto bueno y reapertura

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 10 | Jefe (o Subdirección) | «Cierre de la carga», `/staffing/closing` (`staffing.closing`; menú Carga académica › Cierre y publicación) | Lee `LoadClosingQuery::of` y `ClosingBlockersQuery` | `academic_load.load.close` sobre la modalidad y el departamento. El jefe ve su departamento; quien ve varios (Subdirección) los elige con el selector «Departamento» (`?departamento=`). La modalidad se elige con el selector «Modalidad» (si hay más de una); el filtro de campus deja en «Para cerrar» y en las justificaciones solo los grupos de ese campus. Muestra la línea de estados, la publicación ([flujo 16](16-publicacion-y-versiones.md)), «Para cerrar» con cada cifra y su reparto por campus, los avisos de HC-08, las justificaciones y el historial. «Revisar de nuevo» vuelve a correr el validador. | — | — |
| 11 | Jefe o Subdirección | «Para cerrar» › «Ir a …» | `ClosesLoads::goTo` | — | Deja la credencial en el periodo de la carga y abre la pantalla donde se arregla: tablero de choques, editor de horarios, asignación docente, solicitudes de cambio ([flujo 14](14-solicitudes-de-cambio.md)) o acuerdos, en la modalidad de la carga y el campus del filtro. | — |
| 12 | Jefe o Subdirección | «Justificaciones»: el cajón de un grupo (escribir, cambiar o quitar) o «Justificar N» en lote | `JustifyGroup` o `JustifyGroups` | `GroupPolicy::justify` (`academic_load.load.close` sobre el grupo). La carga se edita (Propuesta, Asignación, Ajustes o Re-análisis). Solo un grupo sin docente o con una sesión presencial sin salón. Lote: hasta 200 grupos; lo que no aplica se dice por grupo y no detiene a los demás. Texto vacío quita la justificación. | `close_justification`, `close_justified_by`, `close_justified_at`. Bitácora `justified` por grupo. La pantalla vuelve a revisar lo que falta. | — |
| 13 | Jefe | «Volver a asignación» (con la carga en Ajustes) | `ReturnToStaffing` | `academic_load.load.start_staffing` (solo el jefe; a Subdirección se le muestra deshabilitado). Vetos: grupos con cualquier choque duro, sin HC-03 ni HC-12 con el parámetro encendido, o, con bloques de tiempo, sin horario (`BlockStaffingWithHardConflicts`); solicitudes de cambio aprobadas sin aplicar (`BlockReturnWithApprovedChangeRequests`). La pantalla deshabilita el botón con la cuenta de choques del cierre, que descuenta las mismas reglas que el veto. | `adjusting` → `staffing`, fila en `load_transitions`. Si la vetan, la carga sigue en Ajustes y la pantalla muestra los motivos. | — |
| 14 | Jefe o Subdirección | «Cerrar carga» (deshabilitado con su motivo si falta algo) → modal «Cerrar la carga de …» con comentario opcional → «Cerrar carga» | `CloseLoad` | `academic_load.load.close`. La carga en Asignación o Re-análisis. Las condiciones de HC-15 (abajo, en «Reglas que aplican»); todos los motivos salen juntos. | `closed`, `closed_by`, `closed_at`, fila en `load_transitions` con el comentario, bitácora. En la misma transacción, los grupos `planned` pasan a `confirmed`. La pantalla dice «Carga cerrada · N grupos confirmados». | Si la modalidad exige visto bueno: Subdirección (`LoadAwaitingApproval`, campana). Si no, nadie. |
| 15 | Subdirección (o admin) | «Avance del cierre», `/staffing/closing-board` (`staffing.closing-board`) | Lee `ClosingBoardQuery` | `academic_load.load.reopen`. Periodo de la credencial y modalidad de la página. Cuatro cifras de todo el Tec (con faltantes, listas para cerrar, cerradas, publicadas) que filtran la tabla; un renglón por departamento con su jefe, la insignia de su carga y las columnas de faltantes. Los choques son los guardados en `schedule_conflicts`, con la hora de su último recálculo. | — | — |
| 16 | Subdirección | Renglón del tablero: cajón de la carga con la línea de estados, la publicación, «Para cerrar» (aquí con el validador), justificaciones de solo lectura, historial, sus acciones y «Abrir en Cierre de la carga» | Las de `ClosesLoads` (`CloseLoad`, `ReopenLoad`, `ApproveLoad`) | El cajón solo abre cargas que el usuario puede reabrir. | Las del paso 14, 17 o 18. | Las mismas. |
| 17 | Subdirección (o admin) | «Dar visto bueno» → modal con comentario opcional | `ApproveLoad` | `academic_load.load.approve`. La carga cerrada y la modalidad con `requires_subdireccion_approval` (sin eso el diagrama no deja pasar a Aprobada y el botón no aparece). | `approved`, `approved_by`, `approved_at`, fila en `load_transitions`. | Jefe del departamento (`LoadApproved`, campana). |
| 18 | Subdirección (o admin) | «Regresar con comentarios» (cerrada, en modalidad con visto bueno) o «Reabrir carga» (cerrada, aprobada o publicada); el modal dice a dónde vuelve | `ReopenLoad` | `academic_load.load.reopen`. Motivo obligatorio (hasta 500 caracteres en la pantalla). La carga sigue en el estado que se veía. Una carga publicada de una modalidad inactiva no se reabre (MS36). | A Ajustes; a Re-análisis si es cerrada o aprobada y su último cierre salió de un re-análisis (RA-08). El motivo queda en el historial. | Jefe del departamento (`LoadReopened`: «Subdirección reabrió la carga de …», con el motivo; campana). |

Lo que ve cada actor en «Cierre de la carga»: el jefe ve y hace todo en su departamento salvo reabrir, regresar y dar el
visto bueno (botones deshabilitados con «Solo Subdirección reabre la carga.», «Solo Subdirección regresa la carga con
comentarios.» y «Da el visto bueno Subdirección.»). Subdirección ve cualquier departamento y no vuelve a
asignación («Vuelve a asignación la jefatura del departamento.»). El JPD y la coordinación no entran.

## Reglas que aplican

- `HC-15` — para cerrar, Nexus revisa todo a la vez y da un motivo por cada cosa:
  - grupos con choque duro, calculados con el validador en ese momento (los de la carga, con la foto de toda la
    modalidad); un préstamo de salón pendiente ya es choque duro (`HC-10`);
  - grupos sin horario, si la modalidad usa bloques de tiempo;
  - grupos sin docente, o con una sesión presencial sin salón si la modalidad usa salones, que no tienen justificación;
  - grupos con un docente dado de baja, que no se justifican (`P10`);
  - solicitudes de cambio pendientes y aprobadas sin aplicar del departamento (`P5`, `BlockClosingWithPendingChangeRequests`);
  - grupos compartidos que el departamento propuso y siguen sin respuesta (`P6`), y acuerdos, préstamos o compartidos,
    que esperan la respuesta del propio departamento (`AgreementsAnswered`).
- `HC-03` y `HC-12` — con el parámetro `scheduling.closing_waives_planned_conflicts` encendido (de fábrica), no cuentan
  como choque duro para pasar a asignación, cerrar ni publicar (`ClosingWaivedRules`). Tampoco en el regreso de Ajustes
  a Asignación («Volver a asignación» y el regreso automático al aplicar la última solicitud;
  `BlockStaffingWithHardConflicts`), con la misma cuenta que la pantalla. Con el parámetro apagado, los cuenta el veto
  y la carga solo vuelve cuando se corrigen en el editor de horarios (ver «Cómo sale la carga de Ajustes»).
- `HC-08` — el docente que pasa su banda de horas se muestra como aviso en «Para cerrar» y en el tablero; no impide cerrar.
- `P1` — al cerrar, los grupos activos pasan de `planned` a `confirmed`.
- `P2` — la justificación la escribe quien cierra, por grupo o en lote, mientras la carga se edita.
- `P3` y `RA-08` — reabrir exige motivo y vuelve a Ajustes, o a Re-análisis si el último cierre salió de uno.
- `MS36` — una carga publicada de una modalidad inactiva no sale de Publicada.
- `M1` — la carga es una por departamento y modalidad, con los grupos de todos sus campus; el campus es solo un filtro.
- `VC-01` a `VC-05` — validación de la coordinación y del departamento, observaciones y correcciones del JPD; `VC-04`:
  ninguna validación es obligatoria ni detiene la selección, el cierre ni otra transición.
- `VC-S3` — guardar en el cajón deja el grupo revisado.
- `VC-07` — la revisión por docente: el jefe o el JPD marcan revisada la carga del periodo de un docente de su
  departamento; sigue revisada mientras sus grupos no cambien. No detiene el cierre ni avisa.
- `GD-01` — el departamento que imparte el grupo lo fija la coordinación en «Validar la carga»; el grupo entra a la carga, la validación, las observaciones y el cierre de ese departamento, y sus salones son los propios (HC-10).
- `LV-01`, `LV-02`, `LV-03` — la validación y el cierre pintan «asignado» (lila), los enlaces a docente, salón y materia solo si quien mira puede abrirlos, y los faltantes («Sin docente», «Sin salón», «Sin horario») como la ficha punteada `warning`.

## Lo que hace solo el sistema

- **El veto del cierre** (evento `LoadTransitioning`, dentro de la transacción de `TransitionLoad`):
  `BlockClosingWithPendingGroups` (Scheduling, HC-15 con `ClosingBlockersQuery`),
  `BlockClosingWithPendingChangeRequests` (Staffing) y la guarda de `CloseLoad` (`AgreementsAnswered`). Al volver a
  asignación: `BlockStaffingWithHardConflicts` y `BlockReturnWithApprovedChangeRequests`.
- **Confirmar los grupos** (`ConfirmGroupsOnLoadClosing`, al despachar `LoadClosing`): en la misma transacción del
  cierre, con una sola línea de bitácora en la carga.
- **Avisos del cierre** (`NotifyOnLoadClosingTransition`, en cola después del commit → `NotifyLoadClosing`): a ajustes
  desde cerrada, aprobada o publicada, o a re-análisis desde cerrada o aprobada, al jefe con el motivo; a cerrada en una
  modalidad con visto bueno, a Subdirección; a aprobada, al jefe. Van a la campana y llevan a «Cierre de la carga» del
  departamento en la modalidad de la carga. Ninguna otra transición avisa.
- **Avisos de la validación**: `CareerLoadValidated` al validar una carrera y `LoadObservationResolved` al atender una
  observación, solo a la campana. Registrar, editar o retirar una observación, marcar revisados, marcar revisada la
  carga de un docente y validar el departamento no avisan.
- **Lo que falta, calculado**: «Cierre de la carga» corre el validador al elegir la carga, después de cada acción y con
  «Revisar de nuevo»; «Avance del cierre» usa los choques guardados y dice cuándo se recalcularon.

## Dónde está en el código

- Transiciones: `app/Modules/AcademicLoad/Actions/Transitions/CloseLoad.php`, `ApproveLoad.php`, `ReopenLoad.php`,
  `ReturnToStaffing.php`, `OpenLoadForSelection.php`, `TransitionLoad.php`, `NotifyLoadClosing.php`; diagrama en
  `app/Modules/AcademicLoad/Enums/LoadStatus.php`; guarda de acuerdos en
  `app/Modules/AcademicLoad/Rules/Constraints/AgreementsAnswered.php`.
- Veto y faltantes: `app/Modules/Scheduling/Listeners/BlockClosingWithPendingGroups.php`,
  `BlockStaffingWithHardConflicts.php`, `ConfirmGroupsOnLoadClosing.php`;
  `app/Modules/Scheduling/Queries/ClosingBlockersQuery.php`, `ClosingBlockers.php`, `GroupClosingFlags.php`;
  `app/Modules/Scheduling/Rules/ClosingWaivedRules.php`; `app/Modules/Staffing/Listeners/BlockClosingWithPendingChangeRequests.php`,
  `BlockReturnWithApprovedChangeRequests.php`.
- Justificaciones: `app/Modules/Scheduling/Actions/JustifyGroup.php`, `JustifyGroups.php`;
  `app/Modules/Staffing/Livewire/components/closing-justifications/`, `closing-justify-drawer/`.
- Pantallas del cierre: `app/Modules/Staffing/Livewire/pages/closing/`, `closing-board/`,
  `app/Modules/Staffing/Livewire/Concerns/ClosesLoads.php`, parciales en `app/Modules/Staffing/Views/closing/`.
- Lecturas del cierre: `app/Modules/Staffing/Queries/LoadClosingQuery.php`, `LoadClosing.php`, `ClosingBoardQuery.php`,
  `LoadProgress.php`.
- Validación: `app/Modules/Staffing/Actions/Validation/` (`MarkGroupsReviewed`, `UnmarkGroupReviewed`,
  `MarkTeacherLoadReviewed`, `UnmarkTeacherLoadReviewed`,
  `RecordLoadObservation`, `UpdateLoadObservation`, `ResolveLoadObservation`, `WithdrawLoadObservation`,
  `ValidateCareerLoad`, `ValidateDepartmentLoad`, `ValidatesObservation`, `FollowGroupTeachingDepartment`); `app/Modules/Scheduling/Actions/TeachingDepartment/SetGroupTeachingDepartment.php`; pantallas
  `app/Modules/Staffing/Livewire/pages/validation-career/` y `validation-department/`; lecturas
  `app/Modules/Staffing/Queries/CareerLoadQuery.php` y `DepartmentLoadReviewQuery.php`; enums `LoadObservationKind.php`
  y `LoadValidationScope.php`; policy `app/Modules/Staffing/Policies/LoadObservationPolicy.php`. Revisión por docente
  (VC-07): `TeacherLoadsBoardQuery`, `Enums/TeacherLoadReviewState.php`, `Policies/LoadTeacherReviewPolicy.php` y la
  pantalla `app/Modules/Staffing/Livewire/pages/teacher-loads/`.
- Permisos y menú: `app/Modules/AcademicLoad/Policies/AcademicLoadPolicy.php` y `AcademicLoadServiceProvider.php`;
  `app/Modules/Staffing/StaffingServiceProvider.php`; `app/Modules/Core/Authorization/AcademicLoadVisibility.php` (MN-05,
  MN-06) y `DepartmentHeadFocus.php` (MN-09).
- Avisos: `app/Modules/AcademicLoad/Notifications/LoadAwaitingApproval.php`, `LoadApproved.php`, `LoadReopened.php`;
  `app/Modules/Staffing/Notifications/CareerLoadValidated.php`, `LoadObservationResolved.php`.
- Pruebas: `tests/Feature/Staffing/ClosingPageTest.php`, `ClosingBoardPageTest.php`, `ClosingJustificationsTest.php`,
  `ClosingScopeTest.php`, `LoadClosingQueryTest.php`, `ClosingBoardQueryTest.php`, `TeacherLoadReviewTest.php`, `tests/Feature/Staffing/Validation/`,
  `tests/Feature/Staffing/ChangeRequests/BlockClosingWithPendingChangeRequestsTest.php`.
