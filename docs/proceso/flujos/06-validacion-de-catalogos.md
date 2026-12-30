# Validación de catálogos

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

Antes de capturar la carga, cada jefe revisa los catálogos que le tocan en el periodo, registro por registro, y los
valida. El admin la inicia: abre la validación del periodo y elige qué catálogos se validan. Docentes y salones los
valida el jefe de cada departamento académico (una revisión por departamento para todo el Tec); materias, planes de
estudio y carreras, el jefe de Servicios Escolares (una sola revisión del Tec por catálogo). Termina con las revisiones
«Validadas» y una foto de los registros activos. Mientras un catálogo abierto no esté validado, la carga del
departamento no sale de borrador (HC-14): no se acepta la propuesta de carrera en la
[Bandeja del departamento](08-propuesta-de-carrera-y-demanda.md).

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Admin | Puesto `admin`. Solo él tiene `catalog_validation.review.open`. Ve todo, recuerda y resuelve observaciones. No tiene `review.correct`, `review.validate`, `review.reopen` ni `review.flag` (`adminDenies()`) | Abre la validación por catálogo; da seguimiento |
| Jefe de departamento académico | `jefe_departamento`, sobre su departamento: `catalog_validation.review.view`, `.correct`, `.validate`, `.reopen`, `.flag`, `.resolve_flag`. Para las altas y bajas de docentes, además los de Faculty (`faculty.teacher.create`, `faculty.teacher_user.invite`; desde CV25 ya no desasigna, inhabilita ni agrega plazas) | Revisa, corrige y valida los docentes y los salones de su departamento |
| Jefe de Servicios Escolares | `jefe_departamento` con el nombramiento exactamente sobre la unidad de Servicios Escolares; los mismos permisos de revisión | Revisa, corrige y valida materias, planes de estudio y carreras de todo el Tec |
| Subdirección | `subdireccion`: `catalog_validation.progress.view`, `.progress.remind`, `.review.view`, `.review.resolve_flag`; no sobre las revisiones de Servicios Escolares | Ve el tablero y las revisiones en lectura, recuerda, resuelve observaciones |
| Directivo | `directivo`: `catalog_validation.progress.view`, `.review.view` | Solo ve |
| Nexus (automático) | Jobs y listeners | Crea revisiones, avisa, pasa revisiones a «En revisión», invita docentes si su envío está encendido (CE-03) |

**Cómo llega cada quien.** El jefe de departamento tiene «Validar catálogos» en el menú, área Académico. Si es jefe solo
de departamentos académicos y el enfoque está encendido (MN-09, `core.department_heads_focused`, encendido por
omisión), su menú solo trae Mi espacio y, cuando le tocan, «Validar catálogos» y «Validar la carga»: la Bandeja del
departamento no está en él, y la pantalla de validación la enlaza cuando ya validó algo y la carga sigue en la etapa de la propuesta (CV18).
El jefe de Servicios Escolares no tiene ese enfoque; como todo jefe de departamento, no ve Recursos humanos ni Servicios
escolares (MN-08). «Validar catálogos» sale del menú de todos cuando ya ninguna revisión del periodo, de ningún
departamento, está pendiente o en revisión, y vuelve si alguien reabre una (MN-03). Mientras al jefe le falta algo,
también llega por la tarjeta de Inicio, por «Ir a validar» del aviso de apertura o del recordatorio y por «Validar
catálogos» de la Bandeja. Para reabrir una revisión ya validada vuelve a la misma pantalla: por el menú mientras quede
alguna revisión abierta en el periodo; si ya no queda ninguna, solo con la dirección de la página o con un aviso
anterior de la campana. La Subdirección y el directivo ven «Validación de catálogos» (lectura) y «Avance de
validación» con la misma condición de MN-03. El admin las ve siempre: cuando no hay nada abierto aparecen marcadas «No
hay validación abierta en <periodo>» (permiso `core.navigation.view_unavailable`, que de fábrica solo tiene el admin),
y desde «Avance de validación» abre la validación.

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    subgraph ADM["Admin"]
        A0(["Inicio: el periodo está abierto"])
        A1["Abre la validación y elige los catálogos"]
    end
    subgraph SIS["Nexus (automático)"]
        S1[["Crea las revisiones pendientes"]]
        S2[["Avisa a cada jefe lo que le toca"]]
        S3[["La revisión pasa a en revisión"]]
        S4[["Guarda la foto y la deja validada"]]
        Q3{"¿Es de docentes con invitar encendido?"}
        S5[["Encola las invitaciones de acceso"]]
        S6[["Rechaza: la revisión sigue validada"]]
    end
    subgraph JEF["Jefe de departamento o de Servicios Escolares"]
        J1["Abre «Validar catálogos»"]
        J2["Revisa cada registro: marca, corrige, observa, altas y bajas"]
        Q1{"¿Todos los activos están revisados?"}
        J3["Oprime «Validar» y confirma"]
        Q2{"¿Necesita cambiar algo ya validado?"}
        J4["Oprime «Reabrir»"]
        Q4{"¿Alguna carga ya salió de borrador?"}
        J5(["Fin: sigue en la Bandeja del departamento"])
    end
    subgraph SEG["Subdirección o admin"]
        B1["Revisa el tablero de avance"]
        B2["Recuerda a los jefes pendientes"]
        B3["Resuelve una observación con nota"]
    end
    A0 --> A1 --> S1 --> S2
    S2 -.->|"avisa"| J1
    J1 --> J2 --> S3 --> Q1
    Q1 -->|"no"| J2
    Q1 -->|"sí"| J3 --> S4 --> Q3
    Q3 -->|"sí"| S5
    S4 --> Q2
    Q2 -->|"no"| J5
    Q2 -->|"sí"| J4 --> Q4
    Q4 -->|"sí"| S6 --> J5
    Q4 -->|"no"| S3
    B1 --> B2
    B2 -.->|"avisa"| J1
    B1 --> B3
    B3 -.->|"avisa"| J2
```

### Altas y bajas de docentes dentro de la revisión

```mermaid
flowchart TB
    subgraph JEF["Jefe de departamento"]
        J1["Agrega un docente que ya existe"]
        Q1{"¿Estaba dado de baja?"}
        J2["RH, Subdirección o admin: lo desasignan (CV25)"]
        Q2{"¿Le queda otra asignación?"}
        J3["RH, Subdirección o admin: lo inhabilitan o registran que falleció (CV25)"]
        J4["Captura su correo institucional"]
        Q3{"¿La revisión ya está validada?"}
    end
    subgraph SIS["Nexus (automático)"]
        S1[["Lo reactiva; si tenía usuario, le quita la contraseña"]]
        S2[["Lo asigna al departamento y lo marca revisado"]]
        S3[["Sale del departamento y pierde la marca"]]
        S4[["Queda de baja; cuenta inhabilitada si no tiene otro puesto"]]
        S5[["Inactivo en el Tec; cuenta inhabilitada si no tiene otro puesto"]]
        S6[["Guarda el correo y lo marca revisado"]]
        S7[["Guarda solo el correo"]]
        Q4{"¿Invitar al validar está encendido?"}
        S8[["Encola su invitación si aún no tiene acceso"]]
        S9[["La revisión pasa a en revisión"]]
    end
    J1 --> Q1
    Q1 -->|"sí"| S1 --> S2
    Q1 -->|"no"| S2
    S2 --> S9
    J2 --> S3 --> Q2
    Q2 -->|"no"| S4 --> S9
    Q2 -->|"sí"| S9
    J3 --> S5 --> S9
    J4 --> Q3
    Q3 -->|"no"| S6 --> S9
    Q3 -->|"sí"| S7 --> Q4
    Q4 -->|"sí"| S8
```

### Carreras, planes y retícula en la revisión de Servicios Escolares

```mermaid
flowchart TB
    subgraph JEF["Jefe de Servicios Escolares"]
        J1["Desactiva o activa una carrera o un plan"]
        J2["Abre un plan: «Revisar retícula»"]
        J3["Corrige una materia o mueve la retícula"]
        Q1{"¿La revisión de Planes está validada?"}
        J4["Coloca un pendiente en un semestre"]
        J5["Lo descarta: «No es de este plan»"]
        Q2{"¿Quedan materias por colocar?"}
        J6["Marca el plan revisado"]
    end
    subgraph SIS["Nexus (automático)"]
        S1[["Modal con los alumnos activos; si es el plan vigente, avisa que la carrera se queda sin plan para nuevos"]]
        S2[["Guarda el cambio, lo deja en la bitácora y pasa la revisión a en revisión"]]
        S3[["Rechaza: reabre la revisión para corregir (RE6)"]]
        S4[["Resuelve el pendiente con lugar o sin lugar (queda suelta en Materias)"]]
        S5[["Marca el plan; cuenta en el avance de obligatorios"]]
        S6[["No deja marcar: dice cuántas materias faltan (RE5)"]]
    end
    J1 --> Q1
    J3 --> Q1
    Q1 -->|"sí"| S3
    Q1 -->|"no, J1"| S1 --> S2
    Q1 -->|"no, J3"| S2
    J2 --> J3
    J2 --> J4 --> S4
    J2 --> J5 --> S4
    J2 --> J6 --> Q2
    Q2 -->|"sí"| S6
    Q2 -->|"no"| S5
```

## Estados

```mermaid
stateDiagram-v2
    [*] --> pending : El admin abre el catálogo, o se suma un departamento
    pending --> in_review : Primera marca, corrección, observación, alta o baja del jefe
    pending --> validated : El jefe valida una revisión sin registros activos
    in_review --> validated : El jefe valida con todos los activos revisados
    validated --> in_review : El jefe reabre sin cargas fuera de borrador
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `pending` | «Pendiente» (advertencia) | Creada al abrir la validación; nadie la ha tocado. También la pasa a «En revisión» la primera captura del jefe sobre un docente suyo en Faculty (CV-S4) |
| `in_review` | «En revisión» (info) | El jefe ya empezó. Al reabrir vuelve aquí, sin quién ni cuándo validó y con las marcas que tenía |
| `validated` | «Validado» (éxito) | Todos los activos revisados; guarda quién, cuándo y la foto de los registros activos. Solo se reabre |

Una revisión no se borra. Un catálogo abierto no se quita del periodo.

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Admin | «Avance de validación» (`/validacion/catalogos/avance`, `catalog-validation.progress`), drawer «Abrir validación» | `OpenCatalogValidation` → `CreateTermReviews` | `catalog_validation.review.open`. Periodo activo de la credencial abierto en alguna modalidad que usa salones; si no, la pantalla dice «… no está abierto en ningún campus» y no ofrece abrir. Al menos un catálogo marcado. Salones solo si alguna modalidad abierta en el periodo usa salones. Materias, planes y carreras solo si Servicios Escolares tiene jefe vigente. Abrir uno ya abierto no hace nada | Revisiones `pending`: docentes y salones, una por departamento activo; materias, planes y carreras, una de Servicios Escolares. Bitácora `validation_opened` en el periodo. El drawer advierte cuántos salones activos no tienen departamento dueño (CV12) | Encola `NotifyPendingReviewsJob`: cada jefe recibe `CatalogReviewsPending` con lo suyo recién abierto (campana y correo) |
| 2 | Jefe | «Validar catálogos» (`/validacion/catalogos`, `catalog-validation.review`), tablero | Lee `CatalogReviewQuery` y `CatalogContentsQuery` | Periodo activo de la credencial; `?department=` elige el departamento (o Servicios Escolares) entre los que cubre | Ve una tarjeta por revisión con «N de M revisados», altas y bajas contra la foto de la validación anterior (CV3), observaciones abiertas y, en docentes, cuántos activos no tienen correo institucional, disponibilidad o experiencia académica, cada cifra con su lista filtrada (CV6; `?falta=correo`, `disponibilidad` o `perfil`) | — |
| 3 | Jefe | Lista de un catálogo (`?catalogo=`), casilla «Revisado» de la fila o «Marcar N como revisados» | `MarkRecordsReviewed`; quitar la marca, `UnmarkRecordReviewed` | `mark` (permiso de validar). Revisión no validada; todos los registros son de la revisión; ningún docente inactivo (CV14); hasta 500 a la vez | Marca con quién y cuándo; bitácora `reviewed` o `unreviewed`. La primera marca pasa la revisión a `in_review` | — |
| 4 | Jefe | Panel del registro, «Guardar» | `CorrectRecord` con la Action del módulo dueño (`UpdateSubject`, `UpdateCareer`, `UpdateStudyPlan`, `UpdateRoom`, `UpdateTeacher`, y `AddPosition` o `UpdatePosition` para plazas) | `correct`. Revisión no validada. No cambia clave, departamento, carrera de un plan ni campus de un salón (sigue a su edificio). De un docente no cambia el RFC; el correo institucional solo con `updateInstitutionalEmail` y las plazas solo con `managePositions`. No guarda con una observación a medio escribir (CV13) | El registro, con la bitácora y el evento de su módulo. Queda revisado aunque no cambie nada. La revisión pasa a `in_review` | — |
| 5 | Jefe | Fila de materias o salones: «Activar» o «Desactivar» | `CorrectRecord` con `is_active` | `correct`. Solo materias y salones; carreras y planes se activan y desactivan con su aviso (paso 19, CV20). Una materia que los alumnos necesitan no se desactiva | El registro y su marca de revisado | — |
| 6 | Jefe | Panel del registro, «Agregar observación» | `FlagRecord` | `flag`. Revisión no validada. «Capacidad incorrecta» solo en salones. «Otra» lleva comentario. No en docentes inactivos | `catalog_review_flags` con quién la puso; bitácora. La revisión pasa a `in_review`. No impide validar (CV4) | Nadie |
| 7 | Jefe, Subdirección o admin | Panel del registro, o «Observaciones abiertas» del tablero de avance: «Marcar como resuelta» | `ResolveFlag` | `resolve_flag` sobre esa revisión. Nota opcional de hasta 1000 caracteres. Vale también con la revisión validada. Una ya resuelta no cambia | Resuelta con quién, cuándo y la nota; bitácora | `CatalogReviewFlagResolvedNotice` en la campana al jefe que la puso, salvo si él mismo la resolvió o ya no es jefe de ese departamento |
| 8 | Jefe | Docentes: recuadro del correo institucional en la fila | `SetReviewTeacherEmail` | `correct` y `updateInstitutionalEmail`. Dominio institucional y único (AC-06) | Con la revisión abierta: corrige con `CorrectRecord` y queda revisado. Con la revisión validada: solo cambia el correo, sin marca nueva | Con invitar al validar encendido y la revisión validada, la invitación del docente (sigue en [Acceso y cuenta](01-acceso-y-cuenta.md)) |
| 9 | Jefe | Docentes: «Agregar docente», búsqueda por RFC o nombre | `AddReviewTeacher` | `correct` y `adscribeToDepartment`. Revisión de docentes no validada. A uno dado de baja que ocupa un puesto solo lo reactivan el admin o la Subdirección | Si estaba de baja: lo reactiva (`SetTeacherActive`) y, si ya tenía usuario, le quita la contraseña (`RevokeUserAccess`). Lo asigna al departamento (`AddAdscription`; principal si no tenía) y lo marca revisado | `TeacherChangeNotice` al administrador con quién, qué y cuándo (CV27) |
| 10 | Jefe | Docentes: «Acciones» → «Desasignar de <departamento>», con motivo opcional | `DischargeReviewTeacher` → `DischargeTeacherFromDepartment` | `correct` y `removeAdscription`: no a sí mismo; no a quien ocupa un puesto vigente o por empezar (CV-S8). Revisión no validada; docente activo. «Otro» exige texto. Desde CV25 solo con `faculty.teacher_department.remove` (Recursos Humanos, Subdirección, admin): a la jefatura no se le muestra | Quita la asignación (si era la principal, pasa a la más antigua). Si era la última: docente de baja y, si tiene usuario, su cuenta se inhabilita salvo que conserve otro puesto vigente o sea admin. Quita su marca. Bitácora `discharged` con el motivo. La revisión pasa a `in_review` | — |
| 11 | Jefe | Docentes: «Acciones» → «Inhabilitar» o «Fallecido»; o varios con «Inhabilitar N» | `DisableReviewTeacher` (uno) o `DisableReviewTeachers` (varios, cada uno en su transacción) → `DisableTeacher` | `correct` y `disable` (`faculty.teacher.disable`): docente activo, no él mismo, no quien ocupa un puesto. Revisión no validada. Desde CV25 solo con `faculty.teacher.disable`: a la jefatura no se le muestra; también se hace desde la ficha del docente | Docente inactivo en todo el Tec con `deactivation_reason` (`unknown` o `deceased`) y asignaciones conservadas; si tiene usuario, su cuenta se inhabilita salvo que conserve otro puesto vigente o sea admin. Quita su marca. Bitácora `disabled`. La revisión pasa a `in_review`. Solo el admin o la Subdirección lo reactivan | — |
| 11a | Jefe | Docentes: «Acciones» → «Solicitar baja», barra «Solicitar baja de N» o «Solicitar plaza» en el panel (CV26) | `RequestTeacherChange` | `flag` sobre la revisión. Revisión no validada; docente activo; sin otra igual abierta. Motivo obligatorio en la baja; comentario en la plaza y en «Otro» | Observación con `request`; queda revisado; bitácora. La revisión pasa a `in_review` | `TeacherChangeNotice` al administrador (campana; correo con `catalog_validation.teacher_change_notice` encendido) |
| 12 | Jefe | Salones: «Reclamar salones sin dueño (N)», drawer con búsqueda y filtros de campus y edificio | `ClaimRooms` → `ClaimRoomForDepartment` | `claimRooms` (permiso de corregir). Revisión de salones de un departamento, no validada. Salón activo y sin dueño; el primero que lo reclama se lo queda | `rooms.department_id` del departamento; reclamo en `catalog_review_room_claims`; bitácora `claimed`. El salón entra por revisar | — |
| 13 | Jefe | Salones: «Soltar», con confirmación | `ReleaseRoomClaim` → `ReleaseRoomFromDepartment` | Solo los que reclamó esta revisión y siguen siendo del departamento; revisión no validada | Salón sin dueño; pierde su marca; bitácora `released` | — |
| 14 | Jefe | «Validar», en la tarjeta o la lista, con confirmación | `ValidateReview` | `validate`. No validada. Todos los activos revisados (CV7: si no, el botón dice «Faltan N registros por revisar.»). Las observaciones abiertas no lo impiden | `validated` con quién, cuándo y la foto de los activos; bitácora `validated`. El aviso de la pantalla sugiere ir a la Bandeja si la carga sigue en propuesta (CV18) | `CatalogReviewValidated`: en docentes, con invitar encendido, encola las invitaciones |
| 15 | Jefe | Tablero: «N catálogos sin registros» → «Validarlos», con confirmación | `ValidateEmptyReviews` | `validate` en cada una. Todas siguen sin registros activos; si una ya tiene, no valida ninguna | Cada una validada como en el paso 14 | Como en el paso 14 |
| 16 | Jefe | «Reabrir», con confirmación | `ReopenReview` | `reopen`. Revisión validada. Nadie la veta por `CatalogReviewReopening`: ninguna carga del departamento en el periodo fuera de borrador; en una de Servicios Escolares, ninguna carga del periodo de ningún departamento | `in_review` sin quién ni cuándo; la foto y las marcas se quedan; bitácora `reopened` | — |
| 17 | Subdirección o admin | «Avance de validación»: «Recordar» en una fila, o «Recordar a todos los pendientes» | `RemindPendingReviews` (en la fila) o `RemindPendingReviewsJob` (todos los visibles) | `remind`. Dueño con catálogos pendientes y jefe vigente | Bitácora `reminded` en el departamento o en la unidad de Servicios Escolares | `CatalogReviewsPending` como recordatorio, con cuánto lleva revisado de cada catálogo (campana y correo) |
| 18 | Subdirección, admin o directivo | «Avance de validación» | Lee `ValidationProgressQuery` | `progress.view`. El renglón de Servicios Escolares solo lo ve el admin (la Subdirección y el directivo no) | Ve una fila por departamento activo y una de Servicios Escolares, la ventana de la etapa con su fecha límite, las observaciones abiertas y, por fila, «Abrir revisión» | — |
| 19 | Jefe de Servicios Escolares | Carreras o Planes: «Acciones» → «Desactivar» o «Activar», con modal | `SetRecordActive` → `UpdateCareer` o `UpdateStudyPlan` | CV20 (RE4, RE7, RE9, RE13). Revisión no validada. El modal dice cuántos alumnos activos tiene; desactivar un plan vigente avisa que la carrera se queda sin plan para alumnos nuevos y el plan sigue vigente. Los planes de una carrera no se tocan | `is_active` del registro; bitácora sobre la revisión; la revisión pasa a «en revisión». No marca el registro | Nadie |
| 20 | Jefe de Servicios Escolares | Planes: lista por carrera con Obligatorios (entrada), Opcionales y Todos; «Marcar revisado» | `MarkRecordsReviewed` | CV21 (RE2, RE12). Solo se exigen los planes con al menos un alumno activo (`ActiveStudyPlans`), activos o no; el avance, «Validar» y la tarjeta del tablero cuentan los mismos. Un plan con materias por colocar no se marca (RE5) | Marca del plan | Nadie |
| 21 | Jefe de Servicios Escolares | Planes: «Revisar retícula» → página del plan (`/validacion/catalogos/planes/{plan}`, `catalog-validation.review.plan`); drawer de una materia, «Guardar» | `CorrectPlanSubject` → `EditPlanFromReview` | CV22 (RE1, RE10, RE11). Los mismos campos y vetos que `CorrectRecord` para materias; el cambio vale en todos sus planes y el drawer avisa «También en N planes». «Marcar plan revisado» (`MarkRecordsReviewed`) en cualquier momento salvo con materias por colocar (RE5) | La materia; la marca del plan; la revisión pasa a «en revisión» | Nadie |
| 22 | Jefe de Servicios Escolares | Página del plan: arrastrar una materia, «Agregar materia», «Quitar de la retícula…», seriación y especialidades | `EditPlanFromReview` envolviendo `MovePlacement`, `PlaceSubject`, `UpdatePlacement`, `RemovePlacement`, `AddPrerequisite`, `UpdatePrerequisite`, `RemovePrerequisite` y `UpdateSpecialty` | CV23 (RE3, RE6, RE8, RE11). Solo con la revisión de Planes no validada (RE6); valen «Retícula del plan», «Seriación del plan» y «Especialidades» (D21 para el renglón) | Retícula del plan; bitácora del plan; la revisión pasa a «en revisión»; el plan conserva su marca | Nadie |
| 23 | Jefe de Servicios Escolares | Página del plan, bandeja «Por colocar»: elegir un pendiente y «Agregar a la retícula» | `ResolvePendingPlacement` (dentro de `EditPlanFromReview`) | CV24 (RE5, D19). El semestre va de 1 a los que se ofrecen | La materia entra a la retícula; el pendiente queda resuelto | Nadie |
| 24 | Jefe de Servicios Escolares | Página del plan, bandeja «Por colocar»: «No es de este plan» | `DiscardPendingPlacement` (dentro de `EditPlanFromReview`) | CV24 (RE5). El pendiente no estaba resuelto; la revisión no está validada | El pendiente se resuelve sin lugar (`discarded_at`); bitácora con quién y cuándo. La materia sigue en el catálogo y, sin otro lugar ni pendiente, queda suelta en Materias (exigida, CV21) | Nadie |
| 25 | Jefe de Servicios Escolares | Materias: pestañas Por revisar, Por colocar, Sueltas y Todas | Lee `CatalogRecordsQuery` y `CatalogContentsQuery` | CV21 (RE1). Se exige una materia activa que esté suelta o tenga un pendiente sin resolver en un plan obligatorio; las colocadas se revisan con su plan (CV22). Cada materia lleva su clave del SII y «Colocar →» lleva a la página del plan | Nada (lectura) | Nadie |

### Qué bloquea mientras no se valida

| Dónde | Qué exige | Qué pasa |
|---|---|---|
| Aceptar una parte de la propuesta de carrera en la Bandeja del departamento (`AcceptProposalReview`) | `CatalogsValidated` (HC-14): validadas las revisiones abiertas de docentes del departamento, de materias, planes y carreras de Servicios Escolares y, si la modalidad usa salones, la de salones del departamento | No acepta: «HC-14: faltan por validar los catálogos de …» (sigue en [Propuesta de carrera y demanda](08-propuesta-de-carrera-y-demanda.md)) |
| Pasar la carga de borrador a propuesta (`ProposeLoad`) | Lo mismo | La carga se queda en borrador (sigue en [Estados de la carga](09-estados-de-la-carga.md)) |
| Reabrir una revisión validada (`ReopenReview`) | Ninguna carga fuera de borrador (paso 16) | No se reabre: «La carga académica de … ya salió de borrador …» |
| Publicar la orden de selección (`PublishSelection`, SEL-11) o abrir la carga sin orden por consola (`OpenLoadWithoutSelection`, SEL-20); los dos con `OpenLoadForSelection` | No exige HC-14 | La carga pasa a asignación aunque falten catálogos por validar; desde ahí ya no se reabre (sigue en [Orden de selección](13-orden-de-seleccion.md)) |

Un catálogo que el admin no abrió no se exige. Si no abrió ninguno, la carga sale de borrador sin validación.

**Departamento sin jefe vigente.** Abrir la validación no revisa que cada departamento tenga jefe: su revisión de
docentes y la de salones se crean igual y el aviso de apertura no le llega a nadie. Con las concesiones de fábrica,
solo el puesto `jefe_departamento` tiene `catalog_validation.review.validate` (el admin lo tiene negado y la
Subdirección no lo recibe), así que esas revisiones no se validan hasta que el departamento tenga jefe (sigue en
[Personas, puestos y permisos](02-personas-puestos-y-permisos.md)), y HC-14 no deja que su carga pase a propuesta. El
tablero de avance muestra «Sin jefe vigente» y no ofrece recordar («No tiene jefe vigente.»). Lo único que se
condiciona a un jefe al abrir es lo de Servicios Escolares: sin su jefe, materias, planes y carreras no se abren.

## Reglas que aplican

- `HC-14` — la carga de un departamento en una modalidad no sale de borrador mientras falte validar una revisión abierta
  que le toca (`CatalogsValidated`); las de Servicios Escolares cuentan para todos los departamentos.
- `CV1`, `CV2`, `CV17`, `CV-S3` — el jefe corrige con la Action del módulo dueño y sus vetos; no cambia lo que ata el
  registro al SII o a su departamento (`CorrectRecord::lockedFields()`).
- `CV20` a `CV24` — Servicios Escolares activa o desactiva carreras y planes con aviso (CV20, RE4, RE7, RE9, RE13), exige
  solo los planes con alumnos activos (CV21, RE2, RE12), revisa las materias colocadas con su plan (CV22, RE1, RE10), edita
  la retícula con la revisión de Planes abierta (CV23, RE3, RE6, RE8, RE11) y coloca o descarta los pendientes (CV24, RE5).
- `CV3` — al validar se guarda la foto de los activos; altas y bajas se cuentan contra la última validación anterior
  del mismo dueño y catálogo; en el primer periodo no se cuentan.
- `CV4` — las observaciones abiertas no impiden validar.
- `CV5`, `CV-S6` — se reabre mientras ninguna carga haya salido de borrador; la reabierta deja de contar como
  validación anterior.
- `CV6` — sin disponibilidad o sin experiencia académica no bloquea; la pantalla solo avisa y filtra.
- `CV7`, `CV-S7` — se valida solo con todos los activos marcados; corregir marca; los inactivos no hace falta; una
  revisión sin activos se valida, también con «Validarlos».
- `CV8`, `CV-S8`, `CV19` — desasignar, inhabilitar y fallecido, con sus límites (paso 10 y 11).
- `CV9`, `CV-S12` — solo el admin abre, por catálogo; un departamento nuevo o reactivado recibe las de docentes y
  salones ya abiertas.
- `CV10`, `CV11`, `CV-S13`, `CV-S15` — avisos de apertura, recordatorio, observación resuelta y tarjeta de Inicio.
- `CV12` — el drawer de apertura advierte los salones activos sin dueño.
- `CV13` — «Guardar» no pierde una observación a medio escribir.
- `CV14` — los docentes inactivos no se marcan, no se corrigen, no se observan ni se desasignan
  (`CatalogReviewRules::ensureNoInactiveTeachers()`).
- `CV15`, `CV-S1` — quién valida qué; el admin y la Subdirección no corrigen, no marcan, no validan, no reabren ni
  observan.
- `CV16` — reclamar y soltar salones sin dueño.
- `CV18` — al validar, la pantalla lleva a la Bandeja del departamento si la carga sigue en propuesta.
- `CV-S2` — con la revisión validada solo se captura el correo institucional de un docente; observar y corregir piden
  reabrir.
- `CV-S4` — la revisión pasa a «En revisión» con la primera acción del jefe, también con su primera captura en Faculty.
- `CV-S9` — «Agregar docente» reactiva y asigna a uno que ya existe.
- `AC-09` — validar la revisión de docentes invita a sus docentes solo con el envío
  `catalog_validation.teacher_invitation` encendido en «Correos y colas › Envíos» (CE-03); viene apagado.
- `MN-03` — «Validar catálogos», «Validación de catálogos» y «Avance de validación» solo están en el menú mientras el
  periodo tiene alguna revisión pendiente o en revisión, de cualquier departamento (`OpenValidationQuery`); el admin
  las ve marcadas con el motivo.
- `MN-08`, `MN-09` — el jefe de departamento no ve Recursos humanos ni Servicios escolares; con el enfoque, solo Mi
  espacio y las validaciones (`DepartmentHeadFocus`). Las pantallas siguen abriendo por enlace.

## Lo que hace solo el sistema

- **Aviso de apertura.** `NotifyPendingReviewsJob`, encolado después de abrir: un aviso por jefe y dueño con los
  catálogos recién abiertos que le faltan y la fecha límite (fin de la ventana general de la etapa «Validación de
  catálogos»). Campana al momento; correo desde la cola al correo institucional del jefe o al buzón del puesto
  (sigue en [Correo y notificaciones](04-correo-y-notificaciones.md)). La fecha límite solo informa: nada se rechaza
  por fecha.
- **Revisiones que se suman solas.** `CreateReviewsForDepartment`: un departamento que se da de alta o se reactiva
  recibe las de docentes y salones ya abiertas en los periodos abiertos que no han terminado.
  `CreateRoomsReviewsOnModalityUpdated`: si una modalidad empieza a usar salones, se crean las de salones que falten
  donde ese catálogo ya estaba abierto.
- **En revisión por captura en Faculty.** `StartTeachersReviewOnFacultyCapture`: la primera captura del jefe de
  departamento sobre un docente suyo (disponibilidad, experiencia académica, horas fuera del ITCJ, ficha, asignación o
  plaza) pasa su revisión de docentes pendiente a «En revisión». La del admin, la Subdirección o el jefe de proyecto
  docente no.
- **Invitaciones.** `InviteTeachersOnReviewValidated` e `InviteTeacherAfterValidation` siempre encolan
  `InviteReviewTeachersJob`; con el envío `catalog_validation.teacher_invitation` apagado (CE-03) no invita ni marca a
  nadie (sigue en [Acceso y cuenta](01-acceso-y-cuenta.md)).
- **Observación resuelta.** `NotifyFlaggerOnFlagResolved`, en la cola, avisa al jefe que la puso.
- **Tarjeta de Inicio.** `ReportValidationHomeCard`: al jefe, «Tienes N catálogos por validar» con la fecha límite; a
  la Subdirección y al admin, «X de Y departamentos validados».
- **Sin aviso.** Poner una observación, empezar, validar o reabrir una revisión no avisa a nadie: los eventos
  `CatalogReviewFlagged`, `CatalogReviewStarted` y `CatalogReviewReopened` no tienen quién los escuche.

## Dónde está en el código

- Pantallas: `app/Modules/CatalogValidation/Livewire/pages/review/` (revisión) y `app/Modules/CatalogValidation/Livewire/pages/progress/`
  (avance), con sus parciales en `app/Modules/CatalogValidation/Views/`.
- Rutas, menú y permisos: `app/Modules/CatalogValidation/Routes/web.php`, `app/Modules/CatalogValidation/CatalogValidationServiceProvider.php`,
  `app/Modules/CatalogValidation/Enums/CatalogValidationPermission.php`, `app/Modules/CatalogValidation/Policies/CatalogReviewPolicy.php`.
- Actions: `app/Modules/CatalogValidation/Actions/` (`OpenCatalogValidation`, `CreateTermReviews`, `StartReview`,
  `MarkRecordsReviewed`, `UnmarkRecordReviewed`, `CorrectRecord`, `FlagRecord`, `ResolveFlag`, `SetReviewTeacherEmail`,
  `AddReviewTeacher`, `DischargeReviewTeacher`, `DisableReviewTeacher`, `DisableReviewTeachers`, `ClaimRooms`,
  `ReleaseRoomClaim`, `ValidateReview`, `ValidateEmptyReviews`, `ReopenReview`, `NotifyPendingReviews`,
  `RemindPendingReviews`, `InviteReviewTeachers`, `NotifyFlagResolved`, `SetRecordActive`, `EditPlanFromReview`,
  `CorrectPlanSubject`). La página del plan está en `app/Modules/CatalogValidation/Livewire/pages/review-plan/` y la bandeja «Por colocar» en
  `Livewire/components/review-plan-tray/`; los datos de planes, carreras y materias sueltas salen de `PlanReviewRowsQuery`,
  `CareerReviewRowsQuery` y `CatalogRecordsQuery`.
- En otros módulos: `app/Modules/Facilities/Actions/ClaimRoomForDepartment.php`, `ReleaseRoomFromDepartment.php`;
  `app/Modules/Faculty/Actions/DisableTeacher.php`, `DischargeTeacherFromDepartment.php`, `SetTeacherActive.php`;
  `app/Modules/AcademicLoad/Rules/Constraints/CatalogsValidated.php` (HC-14),
  `app/Modules/AcademicLoad/Listeners/BlockReviewReopeningAfterDraft.php` (veto de reabrir).
- Estados y catálogos: `app/Modules/CatalogValidation/Enums/ReviewStatus.php`, `Catalog.php`, `CatalogOwner.php`,
  `ReviewFlag.php`, `DischargeReason.php`.
- Reglas compartidas: `app/Modules/CatalogValidation/Rules/CatalogReviewRules.php`, `TeacherAccessSettings.php`.
- Jobs, listeners y avisos: `app/Modules/CatalogValidation/Jobs/`, `Listeners/`, `Notifications/`.
- Pruebas: `tests/Feature/CatalogValidation/` (`ReviewStateActionsTest`, `ReviewMarksTest`, `ReviewTeachersTest`,
  `ClaimRoomsTest`, `OpenCatalogValidationTest`, `ReopeningVetoesTest`, `SchoolServicesValidationTest`, `ReviewPageTest`,
  `ProgressPageTest`, `SetRecordActiveTest`, `ReviewCareersTest`, `ReviewPlansTest`, `ReviewPlanPageTest`, `ReviewPlanGridEditTest`,
  `ReviewPlanTrayTest`, `ReviewSubjectsTest`) y el flujo de navegador `tests/Browser/CatalogValidation/SchoolServicesReviewTest.php`.
