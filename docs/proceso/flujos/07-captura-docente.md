# Captura docente: la ficha del docente

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026; «Orden de selección» de la ficha, SEL-27, el 8 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

La ficha del docente junta lo que Nexus necesita de cada docente para asignarle carga: sus datos, sus plazas (con
categoría y horas base), sus asignaciones a departamentos, su disponibilidad del periodo, su experiencia académica
(las materias que puede dar) y sus horas fuera del ITCJ. La capturan su jefe de departamento o de proyecto docente, la
Subdirección y el admin; el docente no captura nada, solo lo ve en su Resumen. Casi todo llega primero de la
[importación del SII](05-importacion-de-catalogos.md) y se completa a mano antes y durante la
[validación de catálogos](06-validacion-de-catalogos.md). Cada cambio vuelve a calcular en la cola el ranking, la
carga por docente y los choques, que usa la [asignación docente](12-asignacion-docente.md).

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Jefe de departamento | `jefe_departamento`, sobre los docentes con una asignación a su departamento: `faculty.teacher.view`, `.create`, `.update`, `.manage_positions`, `.manage_availability`, `.manage_external_loads`, `faculty.teacher_qualification.manage`, `faculty.teacher_department.remove`, `.remove_last`, `.set_primary`, `faculty.teacher.disable`, `faculty.teacher_user.invite` | Da de alta en su departamento, edita, captura plazas, disponibilidad, experiencia académica (solo materias de departamentos que cubre) y horas fuera del ITCJ; desasigna |
| Jefe de proyecto docente | `jefe_proyecto_docente`: lo mismo por departamento, sin `.remove_last`, `.disable` ni `.invite` | Lo mismo, pero no desasigna a un docente de su último departamento |
| Subdirección | `subdireccion`: `faculty.teacher.view_all` y lo de por departamento, más `.remove_last`, `faculty.teacher.adscribe`, `.deactivate`, `.disable` | Administra a todos los docentes; da de baja y reactiva; asigna a un docente que ya existe |
| Admin | Puesto `admin`, con todo; solo él tiene `faculty.teacher_user.provision` y `faculty.teacher_user.update_staff_email` | Lo de la Subdirección, más «Dar de alta usuarios» y el correo institucional de quien ocupa otro puesto; desde la ficha, restablecer la contraseña, invitar y nombrar o terminar jefaturas |
| Directivo | `directivo`: `faculty.teacher.view_all`, `faculty.teacher.view` | Solo ve |
| Docente | Ningún permiso de Faculty | Ve su experiencia académica y su disponibilidad, de solo lectura, en su Resumen (IN-01) |
| Operador del servidor | Consola de Artisan | Corre `faculty:derive-qualifications` |
| Nexus (automático) | Listeners y jobs | Crea el usuario del docente, recalcula ranking, carga por docente y choques, mueve la revisión de docentes |

**Cómo llega cada quien.** «Docentes» está en el área Recursos humanos del menú. La ven el admin, la Subdirección, el
directivo y el jefe de proyecto docente. El jefe de departamento, con su perfil de jefe activo, no la ve (MN-08), y
si es jefe solo de departamentos académicos con el enfoque encendido (MN-09, por omisión) su menú solo trae Mi espacio
y las validaciones. Llega a la ficha y al editor de disponibilidad desde la revisión de docentes de «Validar
catálogos»: en cada fila, «Acciones» → «Ficha» o «Disponibilidad», o con el enlace a la ficha del panel del docente
cuando ahí ya no se corrige; esas pantallas regresan a la validación. A la lista «Docentes» llega desde «Agregar
docente» («dalo de alta en Docentes»). Cuando «Validar catálogos» sale del menú (MN-03: ninguna revisión del periodo
pendiente ni en revisión), le quedan la dirección de la página o un aviso anterior de la campana. Nada de esto bloquea:
las pantallas abren con su permiso. El docente ve lo suyo en «Resumen», en Mi espacio.

## Diagrama

```mermaid
flowchart TB
    subgraph JEF["Jefe de departamento o de proyecto docente"]
        J0(["Inicio: docente importado del SII o nuevo"])
        J1["Da de alta al docente en su departamento"]
        J2["Abre la ficha del docente"]
        J3["Edita sus datos y correo institucional"]
        J4["Agrega o cambia plazas con su categoría"]
        J5["Pinta su disponibilidad del periodo"]
        J6["Declara materias apto o preferente"]
        J7["Captura sus horas fuera del ITCJ"]
        J8["Lo desasigna de su departamento"]
        Q2{"¿Le queda otra asignación?"}
    end
    subgraph ADM["Admin o Subdirección"]
        A1["Asigna a un docente que ya existe"]
        A2["Da de baja o reactiva al docente"]
    end
    subgraph OPE["Operador del servidor"]
        O1["Corre la derivación desde el historial"]
    end
    subgraph SIS["Nexus (automático)"]
        S1[["Crea su usuario sin acceso"]]
        S2[["Registra el cambio en bitácora y avisa"]]
        S3[["Recalcula ranking, carga por docente o choques"]]
        Q1{"¿Lo capturó el jefe con la revisión pendiente?"}
        S4[["Pasa la revisión de docentes a en revisión"]]
        S5[["Sale solo de ese departamento"]]
        S6[["Docente de baja; cuenta inhabilitada si no tiene otro puesto"]]
        S7[["Sincroniza su usuario y sus jefaturas"]]
        S8[["Marca «Apto» lo impartido en 6 semestres"]]
        F1(["Fin: datos listos para ranking y asignación"])
    end
    J0 --> J1 --> S1 --> J2
    J0 --> J2
    J2 --> J3 --> S2
    J2 --> J4 --> S2
    J2 --> J5 --> S2
    J2 --> J6 --> S2
    J2 --> J7 --> S2
    J2 --> J8 --> Q2
    Q2 -->|"sí"| S5 --> S2
    Q2 -->|"no"| S6 --> S2
    A1 --> S2
    A2 --> S7 --> S2
    S2 --> S3 --> F1
    S2 --> Q1
    Q1 -->|"sí"| S4
    O1 --> S8 --> F1
```

La derivación desde el historial escribe en bloque sin avisar: no recalcula el ranking por sí sola (ver «Lo que hace
solo el sistema»). «Inhabilitar» y «Fallecido» solo existen dentro de la revisión de docentes (sigue en
[Validación de catálogos](06-validacion-de-catalogos.md)).

## Paso a paso

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Jefe, jefe de proyecto docente, Subdirección o admin | «Docentes» (`/faculty/teachers`, `faculty.teachers`), «Nuevo docente» | `CreateTeacher` → `AddAdscription` (principal) → `SyncTeacherAccess` | `create` con el departamento: el jefe da de alta en el suyo, sin elegirlo; el admin y la Subdirección lo eligen. RFC en mayúsculas, sin espacios y único también entre los borrados; nombre; grado válido o vacío. Si el RFC ya existe, no da de alta: ofrece asignar (paso 2) | Docente activo con su asignación principal; usuario con username = RFC, sin acceso y con el puesto `docente`. Si ya hay un usuario con ese RFC que no se puede ligar, queda sin usuario («Docente creado sin usuario») | — |
| 2 | Admin o Subdirección | Mismo modal, con un RFC que ya existe: «Asignar» | `AddAdscription` | `faculty.teacher.adscribe`. Docente activo y no borrado. A un jefe solo se le dice que ya está registrado. En la revisión de docentes el jefe sí agrega a uno que ya existe (sigue en 06) | Nueva asignación a ese departamento; si no tenía principal, esta lo es | — |
| 3 | Quien lo administra | «Docentes», «Editar»; o ficha (`/faculty/teachers/{teacher}`, `faculty.teachers.show`), pestaña «Datos», «Editar datos» | `UpdateTeacher` | `update`. El correo institucional solo con `updateInstitutionalEmail`: el jefe de un departamento del docente o el admin; de quien ocupa otro puesto, solo el admin. Dominio institucional, único entre docentes (AC-06). No cambia RFC ni estado | Nombre, correo personal, correo institucional, grado, fecha de ingreso y, solo con `managePositions` (si no, el campo sale deshabilitado: «Solo quien administra sus plazas lo cambia.»), «Orden de selección» (`loaded_by_head`: «Según su plaza», «Lo carga el jefe» o «Elige en su turno», SEL-27); bitácora con antes y después | Si cambió el correo institucional y tenía invitación pendiente, la vuelve a mandar al correo nuevo o la deja sin efecto (sigue en [Acceso y cuenta](01-acceso-y-cuenta.md)) |
| 4 | Quien lo administra | Ficha, pestaña «Plazas»: «Agregar plaza», «Editar», «Quitar» | `AddPosition`, `UpdatePosition`, `RemovePosition` | `managePositions`. Tipo de `PositionKind`; horas que admite el tipo (tiempo completo 40, tres cuartos 30, medio tiempo 20, honorarios 0, asignatura y apoyo de 1 a 40); categoría del catálogo de su tipo o vacía (honorarios y apoyo no llevan; la que ya traía una plaza importada se conserva mientras el tipo no cambie); «hasta» no antes de «desde» | `teacher_positions`; quitar es borrado lógico y sus horas dejan de contar; bitácora | — |
| 5 | Quien lo administra | Ficha, pestaña «Datos», «Hacer principal» | `SetPrimaryAdscription` | `update` y `setPrimaryAdscription` sobre esa asignación | Una sola asignación principal | — |
| 6 | Jefe, jefe de proyecto docente, Subdirección o admin | «Docentes» o ficha: «Desasignar de <departamento>» | `DischargeTeacherFromDepartment` → `RemoveAdscription` y, si no le queda ninguna, `SetTeacherActive` | `removeAdscription`: no a sí mismo; a quien ocupa un puesto vigente o por empezar, solo el admin o la Subdirección; la última asignación, solo con `.remove_last` (el jefe de proyecto docente no) | Borrado lógico de la asignación; la principal pasa a la más antigua; sin ninguna, docente dado de baja y, si tiene usuario, su cuenta se inhabilita salvo que conserve otro puesto vigente o sea admin (como en el paso 7) | — |
| 7 | Admin o Subdirección | «Docentes»: «Desactivar» o «Activar»; ficha: «Acciones» | `SetTeacherActive` → `SyncTeacherAccess` | `deactivate`; no sobre sí mismo | Baja: usuario desactivado salvo que tenga otro puesto vigente o sea admin, jefaturas académicas terminadas. Reactivar: usuario de vuelta, salvo que el admin lo haya dado de baja en el panel | — |
| 8 | Quien lo administra | Ficha, pestaña «Disponibilidad» (lectura) → editor (`/faculty/teachers/{teacher}/availability`, `faculty.teachers.availability`), «Guardar disponibilidad» | `SetTeacherAvailability` | `manageAvailability`. El periodo es el activo de la credencial al abrir la página y queda fijo. Cada celda cae en un día y un bloque de la cuadrícula; sin repetidos | Bloques `unavailable` («No disponible») y `preferred` («Preferido»); lo no marcado es disponible. Solo cambia los bloques distintos de lo guardado; bitácora con antes y después del periodo | — |
| 9 | Quien lo administra | Editor de disponibilidad: «Copiar de <periodo>» | `copyPrevious()` (lectura) | Hay un semestre anterior con disponibilidad en esta cuadrícula | Pinta la del semestre anterior como pendiente; no guarda hasta el paso 8 | — |
| 10 | Quien lo administra | Ficha, pestaña «Experiencia académica»: «Agregar materia», «Editar», «Quitar» | `SetQualification`, `RemoveQualification` | `manageQualification`: cubre al docente y la materia es de un departamento que cubre. Materia activa y no borrada (el nivel de una ya declarada sí se cambia) | Nivel `apto` o `preferente`, con notas y quién calificó; queda `source = manual`, también si era una derivada del historial; quitar es borrado lógico; bitácora | — |
| 11 | Operador | `php artisan faculty:derive-qualifications [--term=<periodo>]` | `DeriveQualificationsFromHistory` | Sin `--term`: el periodo que contiene hoy o, si no hay, el último que terminó | «Apto» con `source = history` y nota «Del historial del SII» para cada materia activa que impartió en los 6 semestres (1 y 3) hasta ese periodo; quita las derivadas que salieron de la ventana; no toca las manuales. Una entrada de bitácora con los conteos | — |
| 12 | Quien lo administra | Ficha, pestaña «Experiencia académica», sección «Carga académica en otra modalidad»: «Agregar horas», «Editar», «Quitar» | `AddExternalLoad`, `UpdateExternalLoad`, `RemoveExternalLoad` | `manageExternalLoads`. Periodo activo de la credencial (sin él, no deja capturar). Origen de hasta 255 caracteres; de 1 a 40 horas; un origen por docente y periodo sin distinguir mayúsculas; uno quitado se restaura | `teacher_external_loads` del periodo; bitácora. La pantalla dice «Se restan de lo que se le puede asignar» | — |
| 13 | Admin | «Docentes», «Más acciones» → «Dar de alta usuarios», con confirmación | Encola `ProvisionTeacherUsersJob` → `ProvisionTeacherUsers` | `provisionUsers` (solo el admin) | Usuario de cada docente según su estado, sin acceso; conflictos en la bitácora | — |
| 14 | Admin | Ficha, «Acciones» → «Restablecer y enviar por correo» | `SendUserPasswordReset` | `core.user.reset_password` (solo el admin, CF-08); el usuario ya tiene contraseña y hay cuenta de envío conectada (si no, la entrada sale deshabilitada) | Manda al correo de su usuario el enlace para restablecerla | El docente, por correo (sigue en [Acceso y cuenta](01-acceso-y-cuenta.md)) |
| 14 bis | Admin | Ficha, «Acciones» → «Restablecer sin correo» | `ResetUserPasswordToDefault` | `core.user.reset_password`; cuenta activa, con o sin contraseña previa (CF-10) | Contraseña por defecto con cambio obligatorio; no se manda correo ni aviso | Nadie (sigue en [Acceso y cuenta](01-acceso-y-cuenta.md)) |
| 15 | Admin, o el jefe de un departamento del docente | Ficha, «Acciones» → «Enviar invitación» o «Reenviar invitación»; «Reenviar al correo personal» | `InviteTeacherAccess` (`byAdmin`, `resend`, `resendToPersonal`) | Admin: `core.user.invite`, aunque el docente tenga otro puesto. Jefe: `inviteAccess` y, para enviar o reenviar, el envío `catalog_validation.teacher_invitation` encendido (CE-03); la primera invitación, solo si un departamento suyo ya validó su catálogo de docentes. «Reenviar al correo personal»: docente sin correo institucional en la cola de una orden de selección (SEL-13) | Nueva invitación de acceso; el enlace anterior deja de servir | El docente, por correo (sigue en [Acceso y cuenta](01-acceso-y-cuenta.md)) |
| 16 | Admin | Ficha, pestaña «Datos»: «Nombrar jefatura», «Terminar» | `AppointRole` (si no tiene usuario, antes `SyncTeacherAccess`); `EndRoleAssignment` | `core.assignment.appoint` y `core.assignment.end` (solo el admin, CF-03). Jefe de departamento o jefe de proyecto docente (este, de una modalidad y, si se elige, de un campus); un docente inactivo no se nombra | El nombramiento, o su fin con el último día | — (sigue en [Personas, puestos y permisos](02-personas-puestos-y-permisos.md)) |
| 17 | Quien lo ve | Ficha, pestañas «Historial» y «Carga» | Lectura (`TeacherRecordQuery`, `TeacherWeeklyLoad`) | — | Grupos impartidos por periodo y evaluaciones, de solo lectura; llegan de la importación (plantillas «Historial docente» y «Evaluación docente») y, al publicar una carga, de `SyncPublishedTeaching` | — |

### Quién captura cada cosa y cuándo

| Dato | Quién lo captura | De dónde llega primero | Periodo |
|---|---|---|---|
| Datos y correo institucional | Quien lo administra; el correo, el jefe o el admin | Importación de docentes y de correos institucionales | Sin periodo |
| Plazas, categoría y horas base | Quien lo administra; el jefe también desde la revisión de docentes («Corregir docente») | Paso `plazas` de la migración del SII; la categoría de las plazas ya importadas la llena `imports:fill-position-categories` | Vigencia de cada plaza; cuenta la vigente el primer día del periodo |
| Asignaciones a departamentos | Alta: quien da de alta; asignar a uno que ya existe: admin o Subdirección (y el jefe en la revisión) | Importación de docentes | Sin periodo |
| Disponibilidad | Quien lo administra | No se importa | Periodo activo de la credencial |
| Experiencia académica | Quien administra al docente y cubre el departamento de la materia; «Apto» del historial, el comando | Comando `faculty:derive-qualifications` | Sin periodo |
| Horas fuera del ITCJ | Quien lo administra | No se importa | Periodo activo de la credencial |
| Historial y evaluaciones | Nadie a mano | Importación; publicar una carga agrega el historial de Nexus | Por periodo |

Ninguna captura de la ficha depende de la etapa del periodo: se puede hacer antes, durante y después de la validación
de catálogos. El docente no captura nada.

### Para qué se usa después cada dato

| Dato | Dónde se usa | Para qué |
|---|---|---|
| Plazas | Horas base (`BaseHours`), horas frente a grupo (`TeachingHours`, PL-01), ranking, carga por docente | Primer criterio del ranking (horas base vigentes); banda de HC-08 (horas frente a grupo ± 2); tope de HC-22 para quien tiene plaza administrativa |
| Asignaciones | Alcance de los jefes, ranking, revisión de docentes | Quién lo administra; en el ranking de un grupo entran los docentes activos del departamento que imparte la materia |
| Disponibilidad | Validador de horarios (`TeacherAvailability`, HC-09), ranking, motor (`BuildSolverInput`), reglas blandas SC-04 y SC-08 | Un docente no se asigna en bloques «No disponible»; en el ranking baja al final con «no disponible»; los «Preferido» suman en el motor |
| Experiencia académica | Ranking (`RankingInputsQuery`, `RankingScorer`), orden de selección, Resumen del docente | Suma 3 si es preferente o 1 si es apto (pesos por omisión del parámetro `staffing.weights`); un docente de otro departamento con «preferente» entra al ranking de esa materia. Cuenta también por las **materias equivalentes** de la del grupo (EXP-01 a EXP-05): la misma materia de Nexus, las de igual nombre normalizado (`subjects.name_key`), las declaradas equivalentes por el admin y sin las vetadas; el mejor nivel entre ellas, sin peso aparte. Detalle del ranking en [Asignación docente](12-asignacion-docente.md) |
| Horas fuera del ITCJ | HC-08, HC-22, carga por docente | Se suman a sus horas asignadas al medir su banda y su tope |
| Historial y evaluaciones | Ranking | Grupos impartidos en los últimos 6 semestres y promedio de evaluaciones de los últimos 2 (por omisión; parámetros `staffing.history_terms` y `staffing.evaluation_terms`) |
| Correo institucional | Invitación de acceso | Adónde llega su invitación (sigue en [Acceso y cuenta](01-acceso-y-cuenta.md)) |
| «Orden de selección» (con sus plazas) | Orden de selección, invitación al validar (AC-09) | Si lo carga el jefe (SEL-27): con «Lo carga el jefe» siempre; con «Según su plaza», cuando todas sus plazas vigentes al inicio del periodo son de honorarios y está encendido «Los de honorarios los carga el jefe» (`faculty.head_loads_by_position`, «Parámetros › Docentes», apagado por omisión: apagado, «Según su plaza» elige en su turno). Ese docente sigue en la cola sin lugar ni turno y no recibe avisos ni la invitación automática (sigue en [Orden de selección](13-orden-de-seleccion.md)) |

El ranking y la asignación siguen en [Asignación docente](12-asignacion-docente.md); las horas extra autorizadas
(PL-04) también se ven ahí.

## Reglas que aplican

- `AC-06` — el correo institucional es del dominio institucional, en minúsculas y único entre todos los docentes,
  también los borrados.
- `AC-02` — el usuario de un docente nace sin acceso.
- `AZ-S19` — la baja de un docente solo quita lo docente: si le queda otro puesto, su cuenta sigue activa.
- `CV8`, `CV-S8` — desasignar la última asignación da de baja; a quien ocupa un puesto solo lo quitan el admin o la
  Subdirección; nadie se quita a sí mismo.
- `CV-S4` — la primera captura del jefe sobre un docente suyo pasa la revisión de docentes pendiente a «En revisión».
- `CV6` — la revisión de docentes avisa cuántos no tienen disponibilidad capturada (al menos un bloque guardado en el
  periodo) o experiencia académica en materias del departamento; no bloquea.
- `D-02` — «Apto» desde el historial de 6 semestres; «Preferente» sigue siendo manual; editar o quitar una derivada la
  vuelve manual.
- `PL-01` — horas frente a grupo por categoría y jornada de cada plaza; sin categoría, titular.
- `HC-08` — horas asignadas más horas fuera del ITCJ contra la banda de horas frente a grupo; avisa, no bloquea.
- `HC-09` — no se asigna en bloques «No disponible».
- `HC-22` — tope de la plaza administrativa.
- `SEL-27` — «Orden de selección» de «Editar datos»: «Según su plaza» (nulo), «Lo carga el jefe» o «Elige en su turno»; lo cambia quien administra sus plazas. «Según su plaza» solo deja la carga al jefe con «Los de honorarios los carga el jefe» encendido (apagado por omisión).
- `EXP-01` a `EXP-05` — la experiencia académica vale también en las materias equivalentes (misma materia, mismo nombre normalizado, equivalencia declarada, el veto gana); declarar, vetar o revocar recalcula el ranking de las dos materias. Lo que el docente ya declaró no cambia: lo que cambia es dónde cuenta.
- `IN-01` — el docente ve su disponibilidad y su experiencia académica de solo lectura, porque las capturan los jefes.
- `MN-08`, `MN-09` — el jefe de departamento no tiene «Docentes» en su menú; con el enfoque, solo Mi espacio y las
  validaciones (`DepartmentHeadFocus`). Solo se oculta: la ficha abre por enlace con su permiso.
- Reglas de datos — varias plazas vigentes a la vez; horas base = suma de las vigentes el primer día del periodo;
  una asignación por docente y departamento, con a lo más una principal; horas fuera del ITCJ de 1 a 40, un origen
  por docente y periodo.

## Lo que hace solo el sistema

- **Usuario del docente.** `CreateTeacher`, `SetTeacherActive` y «Dar de alta usuarios» llaman a `SyncTeacherAccess`,
  que crea o liga su usuario sin acceso con el puesto `docente`, lo desactiva en la baja y lo devuelve al reactivar.
  Al aplicar un lote de docentes, la plantilla encola `ProvisionTeacherUsersJob`.
- **Recálculos en la cola.** Cada Action avisa al terminar (`TeacherUpdated`, `AdscriptionChanged`, `PositionChanged`,
  `AvailabilityChanged`, `QualificationChanged`, `ExternalLoadChanged`):
  - `RerankOnFacultyChange` encola el ranking del docente (disponibilidad y horas fuera, solo en su periodo; lo demás,
    en los periodos con carga abierta);
  - `QueueTeacherLoadRefresh` encola la carga por docente con plazas, horas fuera, datos y asignaciones;
  - `QueueConflictRecompute` encola los choques con disponibilidad, horas fuera y plazas.
- **Revisión de docentes.** `StartTeachersReviewOnFacultyCapture` (de CatalogValidation) escucha las mismas capturas.
- **Invitación.** `InviteTeacherAfterValidation` (de CatalogValidation) escucha el cambio de correo institucional y las
  asignaciones; solo invita con el envío `catalog_validation.teacher_invitation` encendido (CE-03).
- **Sin recálculo.** `faculty:derive-qualifications` no corre sola ni avisa: la experiencia derivada entra al ranking
  cuando este se vuelve a calcular (`docs/operacion/despliegue.md` pide correr `staffing:rank` después).

## Dónde está en el código

- Pantallas: `app/Modules/Faculty/Livewire/pages/teachers/` (lista), `app/Modules/Faculty/Livewire/pages/teacher/`
  (ficha), `app/Modules/Faculty/Livewire/pages/teacher-availability/` (editor de disponibilidad), con parciales en
  `app/Modules/Faculty/Views/`.
- Rutas, menú y permisos: `app/Modules/Faculty/Routes/web.php`, `app/Modules/Faculty/FacultyServiceProvider.php`,
  `app/Modules/Faculty/Enums/FacultyPermission.php`, `app/Modules/Faculty/Policies/TeacherPolicy.php`.
- Actions: `app/Modules/Faculty/Actions/` (`CreateTeacher`, `UpdateTeacher`, `SetTeacherActive`, `DisableTeacher`,
  `AddAdscription`, `RemoveAdscription`, `SetPrimaryAdscription`, `DischargeTeacherFromDepartment`, `AddPosition`,
  `UpdatePosition`, `RemovePosition`, `SetTeacherAvailability`, `SetQualification`, `RemoveQualification`,
  `AddExternalLoad`, `UpdateExternalLoad`, `RemoveExternalLoad`, `DeriveQualificationsFromHistory`, `SyncTeacherAccess`,
  `ProvisionTeacherUsers`).
- Enums: `app/Modules/Faculty/Enums/` (`PositionKind`, `AvailabilityKind`, `QualificationLevel`, `QualificationSource`,
  `EvaluationKind`, `TeacherDeactivationReason`).
- Reglas: `app/Modules/Faculty/Rules/` (`PositionRules`, `PositionCategories`, `BaseHours`, `TeachingHours`,
  `ExternalLoadRules`, `AvailabilityRanges`, `TeacherRules`).
- Comando: `app/Modules/Faculty/Console/DeriveQualificationsCommand.php`. Las equivalencias las mantiene Academic (ver [Asignación docente](12-asignacion-docente.md)): `app/Modules/Academic/Queries/EquivalentSubjectsQuery.php`.
- Quien lo usa después: `app/Modules/Staffing/Listeners/RerankOnFacultyChange.php`, `app/Modules/Staffing/Listeners/QueueTeacherLoadRefresh.php`,
  `app/Modules/Scheduling/Listeners/QueueConflictRecompute.php`, `app/Modules/Scheduling/Rules/Constraints/TeacherAvailability.php`.
- Pruebas: `tests/Feature/Faculty/` (`TeachersPageTest`, `TeacherPageTest`, `TeacherAvailabilityPageTest`,
  `PositionActionsTest`, `AdscriptionActionsTest`, `QualificationActionsTest`, `ExternalLoadActionsTest`,
  `DeriveQualificationsFromHistoryTest`, `TeacherPolicyTest`).
