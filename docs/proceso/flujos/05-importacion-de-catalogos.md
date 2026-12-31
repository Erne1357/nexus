# Importación de catálogos del SII

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

Así entran a Nexus los datos que vienen del SII: organigrama, carreras, planes, materias, seriación, docentes, plazas,
salones, alumnos, kárdex, historial y evaluación docente. El admin usa el asistente «Importaciones»: sube un archivo,
confirma qué columna va a cada campo, la cola valida fila por fila y, si el admin aplica, escribe las filas sin error
por su clave natural, sin borrar nada. Termina con el lote «Aplicado» y deja en la cola los recálculos (avance de los
alumnos, proyección de demanda, usuarios de los docentes). La carga completa del SII se hace por consola con el mismo
motor (`imports:migrate-sii`), que al final compara el resultado con el SII original. Las correcciones puntuales de
producción entran por otra vía, los paquetes de datos (`data:apply`). Lo importado queda listo para la
[validación de catálogos](06-validacion-de-catalogos.md).

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Admin | Puesto `admin`. Permisos `imports.batch.view`, `imports.batch.create` e `imports.batch.apply`; ningún otro puesto los recibe | Sube archivos, guarda mapeos de columnas, aplica lotes, descarga errores, vuelve a encolar o reanuda lotes atorados |
| Operador del servidor | Consola de Artisan. `imports:migrate-sii` exige `--user` con `imports.batch.apply`; `data:apply` exige un usuario que exista, dado con `--user` o con `usuario:` en el archivo (manda `--user`) | Corre la migración completa del SII, los comandos de una sola vez y los paquetes de datos |
| Nexus (automático) | Jobs de la cola y listeners | Valida y aplica lotes, arma el archivo de errores, recalcula lo que depende de lo importado |

**Cómo llega cada quien.** El admin entra por el menú, área Administración, grupo Datos, «Importaciones»; esa entrada no
depende del periodo y los enfoques del menú de los jefes (MN-08, MN-09) no lo tocan. Un lote que dejó a medias lo
retoma desde «Lotes recientes» o con la dirección del lote (`?lote=`). El operador no usa pantallas: corre los comandos
en la consola del servidor.

## Diagrama

### Diagrama general: el asistente

```mermaid
flowchart TB
    subgraph ADM["Admin"]
        A0(["Inicio: abre «Importaciones»"])
        A1["Elige plantilla, archivo y campus si aplica"]
        A2["Revisa o ajusta qué columna va a cada campo"]
        A3["Oprime «Validar el archivo»"]
        A4["Revisa cuentas, errores y advertencias"]
        D1{"¿Corrige el archivo antes de aplicar?"}
        A5["Descarga los errores y corrige el archivo"]
        D2{"¿Desactiva los salones que no vienen?"}
        A6["Revisa la lista y la cifra de faltantes"]
        A7["Confirma «Aplicar N filas»"]
        A8["Ve altas, cambios y filas saltadas"]
        A9(["Fin: catálogo actualizado"])
    end
    subgraph SIS["Nexus (automático)"]
        S1[["Guarda el archivo y crea el lote"]]
        S2[["La cola lee y valida cada fila"]]
        Q1{"¿Se pudo leer con su columna clave?"}
        S3[["Lote fallido con su motivo"]]
        S4[["Lote validado y archivo de errores"]]
        S5[["La cola escribe las filas sin error"]]
        Q2{"¿Se escribieron todas las filas?"}
        S6[["Lote aplicado; encola sus recálculos si los tiene"]]
    end
    A0 --> A1 --> A2 --> A3 --> S1 --> S2 --> Q1
    Q1 -->|"no"| S3
    S3 --> A1
    Q1 -->|"sí"| S4 --> A4 --> D1
    D1 -->|"sí"| A5 --> A1
    D1 -->|"no"| D2
    D2 -->|"sí"| A6 --> A7
    D2 -->|"no"| A7
    A7 --> S5 --> Q2
    Q2 -->|"no"| S3
    Q2 -->|"sí"| S6 --> A8 --> A9
```

«Desactivar los que no vienen» solo lo ofrece hoy la plantilla de Salones (ver «Reglas que aplican»).

### Cuando un lote falla, se interrumpe o se atora

```mermaid
flowchart TB
    subgraph SIS["Nexus (automático)"]
        S1[["La cola valida o aplica el lote"]]
        Q1{"¿Falló con un error que la acción atrapó?"}
        S2[["Lote fallido con su motivo"]]
        Q2{"¿La cola registró el corte del proceso?"}
        S3[["Lote fallido por interrupción"]]
        S4[["El lote sigue igual y no avanza"]]
        Q3{"¿Lleva 40 minutos sin avanzar?"}
        S5[["La pantalla lo marca «Atorado»"]]
        S6[["Vuelve a subido y se valida de nuevo"]]
        S7[["Vuelve a validado y reanuda lo que falta"]]
    end
    subgraph ADM["Admin"]
        Q4{"¿Se atoró validando?"}
        A1["Oprime «Validar de nuevo»"]
        Q5{"¿Eligió desactivar faltantes?"}
        A2["Oprime «Reanudar la aplicación»"]
        A3["Oprime «Marcar como fallido»"]
        A4["Vuelve a subir el archivo"]
    end
    S1 --> Q1
    Q1 -->|"sí"| S2 --> A4
    Q1 -->|"no"| Q2
    Q2 -->|"sí"| S3 --> A4
    Q2 -->|"no"| S4 --> Q3
    Q3 -->|"no"| S4
    Q3 -->|"sí"| S5 --> Q4
    Q4 -->|"sí"| A1 --> S6
    Q4 -->|"no"| Q5
    Q5 -->|"no"| A2 --> S7
    Q5 -->|"sí"| A3 --> S2
```

Volver a subir el archivo es seguro: la aplicación escribe por clave natural, así que lo ya escrito no se duplica.

### Migración completa del SII por consola

```mermaid
flowchart TB
    subgraph OPE["Operador del servidor"]
        O1(["Inicio: exportación del SII en el servidor"])
        O2["Corre la migración en seco"]
        O3["Revisa la tabla por lote y las incidencias"]
        O4["Corre la migración real"]
    end
    subgraph SIS["Nexus (automático)"]
        Q1{"¿La exportación cumple el contrato de encabezados?"}
        S1[["Se detiene sin escribir nada"]]
        S2[["Corre los pasos y revierte todo"]]
        S3[["Guarda el original y aplica paso por paso"]]
        Q2{"¿Algún paso se detuvo?"}
        S4[["Se detiene; lo aplicado antes se queda"]]
        S5[["Encola cuentas de alumnos, avance y usuarios"]]
        S6[["Compara el kárdex y el avance con el SII"]]
        Q3{"¿Todo cuadra?"}
        F1(["Fin: migración terminada"])
        F2(["Fin: terminada con diferencias"])
    end
    O1 --> O2 --> Q1
    Q1 -->|"no"| S1
    Q1 -->|"sí"| S2 --> O3 --> O4 --> S3 --> Q2
    Q2 -->|"sí"| S4
    Q2 -->|"no"| S5 --> S6 --> Q3
    Q3 -->|"sí"| F1
    Q3 -->|"no"| F2
```

La corrida real revisa el mismo contrato antes de escribir; el diagrama lo muestra una vez. En seco no hay
verificación contra el SII.

## Estados

### Estado de un lote (`BatchStatus`)

```mermaid
stateDiagram-v2
    [*] --> uploaded : El admin sube el archivo
    uploaded --> validating : La cola toma el lote
    validating --> validated : Termina de leer y validar
    validating --> failed : Archivo ilegible, sin columna clave, error o corte
    validating --> uploaded : El admin valida de nuevo un lote atorado
    validated --> applying : El admin aplica y la cola lo toma
    applying --> applied : Se escriben todos los bloques
    applying --> failed : Una fila no se escribe, faltantes de más o corte
    applying --> validated : El admin reanuda una aplicación atorada
    failed --> [*]
    applied --> [*]
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `uploaded` | «Subido», con reloj; «En la cola» y botón «Validar de nuevo» | El archivo está guardado y espera a la cola |
| `validating` | «Validando… N filas leídas» | La cola lee el archivo de 500 en 500 filas |
| `validated` | «Validado», con las cuentas y las filas con error o advertencia | Listo para aplicar; nada se escribió en el catálogo |
| `applying` | «Aplicando… N de M filas» | La cola escribe por bloques; cada bloque es una transacción |
| `applied` | «Aplicado», con altas, cambios, sin cambios y con error sin aplicar | Terminó; lo escrito quedó en el catálogo |
| `failed` | «Falló», con el motivo | No se pudo leer o la aplicación se cortó. No hay salida desde aquí: se vuelve a subir el archivo |
| (calculado) | «Atorado», en el lote y en «Lotes recientes» | Sigue `validating` o `applying` sin avanzar más de 40 minutos (tiempo máximo del job, 30, más 10); deja de refrescarse |

### Estado de una fila (`RowStatus`)

```mermaid
stateDiagram-v2
    [*] --> valid : Pasa la validación
    [*] --> warning : Pasa con advertencia
    [*] --> error : No pasa la validación
    valid --> error : Al aplicar ya no pasa
    warning --> error : Al aplicar ya no pasa
    valid --> applied : Se escribe
    warning --> applied : Se escribe
    error --> [*]
    applied --> [*]
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `valid` | Cuenta en «Válidas» | Se escribirá al aplicar |
| `warning` | «Con advertencia» (también cuenta en «Válidas») | Se escribirá; la advertencia queda a la vista |
| `error` | «Con error»; va al archivo de errores | No se escribe. Al aplicar, una fila que ya no pasa (el catálogo cambió) también pasa a error y se salta |
| `applied` | «Altas», «Cambios» o «Sin cambios» | Se escribió; la fila guarda qué registro tocó |

### Resultado de la verificación de la migración (`VerificationState`)

| Estado (valor en el código) | Dónde se ve | Qué significa |
|---|---|---|
| `verificada` | `sii_verificacion._corrida.estado`; la consola dice «Migración terminada» | Se comparó el kárdex y el avance con el SII original y todo cuadra |
| `con diferencias` | Igual; la consola dice «Migración terminada con diferencias» y la salida sigue en 0 | Hay renglones o alumnos que no cuadran: errores del paso `verificacion` en `_incidencias.csv` |
| `no verificada` | Igual, con la razón en `_corrida.razon` | Faltó el original o el kárdex de esta corrida; `materias` y `alumnos` quedan vacías |

## Paso a paso

### En el asistente

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Admin | «Importaciones», paso «Archivo» (`/importaciones`, `imports.wizard`) | `continue()` lee el encabezado con `SpreadsheetReader` | Plantilla registrada; archivo `.xlsx`, `.csv` o `.txt` legible. La plantilla de Salones pide el campus entre los del usuario; con uno solo, usa ese | Nada se guarda todavía | — |
| 2 | Admin | Paso «Columnas» | Propone columna por campo con `ColumnMatcher`, por nombre o con un mapeo guardado; si el admin cambia la propuesta, guarda un mapeo nuevo con `CreateImportMapping` | Toda columna de la clave natural asignada; una columna va a un solo campo; el mapeo nuevo lleva nombre único en la plantilla | `import_mappings` si guarda uno nuevo, con bitácora | — |
| 3 | Admin | «Validar el archivo» | `StoreImportBatch` y encola `ValidateQueuedBatch` | El archivo es el mismo que se revisó en el paso 1; el mapeo está activo y es de la plantilla | Lote `uploaded`; archivo en el disco `imports` (fuera de git); se borra la copia temporal; bitácora «Subió…» | — |
| 4 | Nexus | Cola | `ValidateImportBatch` | El lote sigue `uploaded`; si no, el job termina sin tocarlo | Pasa a `validating`, guarda cada fila en `import_rows` con su estado, marca claves repetidas, filas que no coinciden con la primera de su registro y valores dados a dos dueños; queda `validated` con sus cuentas, o `failed` con el motivo | — |
| 5 | Nexus | Cola | `ExportBatchErrors` | Lote validado | CSV con las filas con error tal como vinieron, su número y la columna «Errores en Nexus» | — |
| 6 | Admin | Paso «Validación» | Lee el lote con `ImportBatchQuery` | La página se refresca sola mientras la cola trabaja | — | — |
| 7 | Admin | «Descargar errores» (`/importaciones/lotes/{batch}/errores`, `imports.batch-errors`) | `DownloadBatchErrors` | Archivo listo; si no, 404. La pantalla deja de esperarlo a los 10 minutos | — | — |
| 8 | Admin | Paso «Validación», interruptor «Desactivar los que no vienen en el archivo» | `ImportBatchQuery::missingSummary()` | Solo si la plantilla lo ofrece; muestra cuántos activos del catálogo (del campus del lote) no vienen y cuáles | — | — |
| 9 | Admin | «Aplicar N filas» con confirmación | `apply()` encola `ApplyQueuedBatch` | Lote `validated` con al menos una fila válida; si desactiva, la cifra que vio no es menor que los faltantes de ese momento | — | — |
| 10 | Nexus | Cola | `ApplyImportBatch` | El lote sigue `validated` | Pasa a `applying` con quien aplica; de 500 en 500 vuelve a validar cada fila, la escribe con la plantilla (alta o cambio por clave natural) y la marca `applied`; la que ya no pasa queda `error`. Si se eligió, desactiva los faltantes (si ahora son más que los confirmados, no desactiva ninguno y el lote falla). Corre lo que la plantilla hace al terminar. Queda `applied`. Una sola entrada de bitácora por lote | Nadie |
| 11 | Nexus | Cola | `ExportBatchErrors` otra vez | Al terminar o al fallar la aplicación | El archivo de errores incluye las filas que pasaron a error al aplicar | — |
| 12 | Admin | Paso «Aplicación» | Lee `appliedCounts()` | — | Ve altas, cambios, sin cambios, con error sin aplicar y, si aplica, los desactivados | — |
| 13 | Admin | «Lotes recientes», «Ver» | `open()` | Los 10 lotes más recientes | Retoma el lote en su paso | — |
| 14 | Admin | «Validar de nuevo» con el lote subido | `requeue()` | Lote `uploaded` (la cola no respondió o tarda) | Vuelve a encolar la validación; un job de más no toca el lote | — |
| 15 | Admin | «Validar de nuevo» en un lote atorado, con confirmación | `RetryStalledBatch` y encola `ValidateQueuedBatch` | Atorado validando | Vuelve a `uploaded`; la validación empieza desde cero con el mismo archivo; bitácora `retried` | — |
| 16 | Admin | «Reanudar la aplicación», con confirmación | `RetryStalledBatch` y encola `ApplyQueuedBatch` | Atorado aplicando, sin desactivar faltantes | Vuelve a `validated` y se aplica solo lo que falta; el lote sigue siendo de quien empezó; bitácora `retried` | — |
| 17 | Admin | «Marcar como fallido», con confirmación | `RetryStalledBatch` → `FailImportBatch`; encola `ExportQueuedBatchErrors` | Atorado aplicando con desactivar faltantes | `failed`; lo escrito se queda | — |
| 18 | Admin | «Importar otro archivo» | `startOver()` | — | Vuelve al paso 1 | — |

### Migración completa del SII (consola)

| # | Quién | Dónde | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Operador | `php artisan imports:migrate-sii <carpeta> --user=<admin> --dry-run` | `RunSiiMigration` | La carpeta existe; `--user` con `imports.batch.apply`; la exportación cumple el contrato de encabezados (`SiiContractBroken` si no) | Corre todo dentro de una transacción que revierte, sin cola. Deja `_incidencias.csv` y los CSV intermedios en `_nexus/` | — |
| 2 | Operador | La misma línea sin `--dry-run` (con `--force` en producción); `--only=<paso>` para correr algunos | `RunSiiMigration` | Igual que en seco | Cada paso arma sus lotes y los pasa por `StoreImportBatch`, `ValidateImportBatch` y `ApplyImportBatch` (mismas reglas y bitácora que el asistente). Si un lote no pasa la validación o un paso falla, se detiene; lo aplicado antes se queda | — |
| 3 | Nexus | Pasos, en este orden | `archivo`, `organigrama`, `carreras`, `materias`, `seriacion`, `aulas`, `mapa`, `docentes`, `plazas`, `personal`, `historial_docente`, `alumnos`, `kardex`, `cuentas_alumnos`, `nombramientos`, `verificacion` | `archivo` guarda la exportación original en el esquema `sii_archivo` (`ArchiveSiiExport`); `mapa`, `personal`, `cuentas_alumnos` y `nombramientos` escriben con sus propias Actions | Catálogos, alumnos, kárdex, cuentas, nombramientos de titulares | — |
| 4 | Nexus | Paso `cuentas_alumnos` | Encola un lote de `SyncStudentAccountsJob` en la cola `bulk` | Si más del 5 % viene sin NIP, no encola nada | Usuarios de los alumnos con su NIP (sigue en [Acceso y cuenta](01-acceso-y-cuenta.md)) | — |
| 5 | Nexus | Paso `verificacion` | `VerifySiiMigration` | Solo en corrida real, con el archivo y el kárdex de esta corrida | Recalcula el avance de todos los alumnos en ese momento y reemplaza el esquema `sii_verificacion` (`materias`, `alumnos`, `_corrida`) | — |
| 6 | Operador | Consola | — | — | Lee la tabla por lote y la última línea: «Migración terminada», «… con diferencias» o «Ensayo terminado, sin cambios» | — |

## Reglas que aplican

- Reglas de datos: importar nunca borra ni reactiva; se escribe por clave natural, así que repetir una importación no
  duplica. Las filas con error se saltan y las que traen advertencia se escriben.
- Reglas de datos: dentro de un archivo, una fila que repite la clave natural de otra anterior sin error es error («La
  clave se repite: ya viene en la fila N»); se aplica la primera.
- Reglas de datos, «desactivar faltantes»: solo bajo elección explícita del admin, en catálogos cuyo modelo tiene
  `is_active` y cuya plantilla no lo apaga. Hoy solo Salones lo ofrece, por campus. Nunca desactiva más de los que el
  admin confirmó; se registran en `import_deactivations` y se reactivan a mano en el catálogo.
- Reglas de datos: un registro existente inactivo se actualiza pero sigue inactivo, con advertencia; uno borrado con
  la misma clave no se restaura: la fila es error. Lo revisa por omisión cada fila (`ImportTemplate::check()`).
- Reglas de datos: una entrada de bitácora por lote aplicado; el detalle por registro queda en `import_rows`. La
  plantilla de correos institucionales es la excepción: cada docente que cambia deja además la suya, porque escribe con
  `UpdateTeacher`.
- `AC-06`: la plantilla de correos institucionales aplica las reglas del correo institucional de la ficha del docente.
- `AC-09`: con el envío «Invitación al validar el catálogo de docentes» encendido (CE-03), guardar un correo institucional por
  importación puede liberar la invitación del docente (sigue en [Acceso y cuenta](01-acceso-y-cuenta.md)).
- `D-02`: la experiencia académica «Apto» derivada del historial no se calcula al importar el historial; la deriva el
  comando `faculty:derive-qualifications` (ver [Captura docente](07-captura-docente.md)).
- `D23` (decisión pendiente, `docs/arquitectura/migracion-sii.md`): en una segunda corrida de la migración gana el SII
  o el curado en los campos de cada tabla, también sobre lo corregido en Nexus.
- `E-03`: un lote validando o aplicando que no avanza en el tiempo máximo de su job más 10 minutos se da por atorado.

## Lo que hace solo el sistema

- **Jobs del lote.** `ValidateQueuedBatch` y `ApplyQueuedBatch` hacen un solo intento, con 30 minutos de tiempo
  máximo. Cada uno guarda su corrida (`run_id`) en el lote: un job duplicado o tardío no toca un lote que tomó otra
  corrida. Si el job muere y la cola corre su `failed()`, `InterruptImportBatch` deja el lote `failed`; si muere sin
  eso, el lote se queda igual hasta que la pantalla lo ve atorado.
- **Archivo de errores.** Se arma en la cola al terminar de validar y de aplicar (`ExportBatchErrors`) y, si la
  aplicación quedó fallida sin que su job lo rehiciera, con `ExportQueuedBatchErrors`.
- **Nadie recibe aviso.** Los eventos `BatchUploaded`, `BatchValidated` y `BatchApplied` no tienen quién los escuche;
  el admin ve el avance en la pantalla, que se refresca sola mientras la cola trabaja.

### Lo que se recalcula después de aplicar

| Qué lo dispara | Qué corre | Qué recalcula |
|---|---|---|
| Aplicar un lote de alumnos, kárdex, materias por plan o seriación (también si falló después de escribir algo) | `RecomputeStudentProgress` en la cola (uno solo esperando aunque lleguen varios) → `RefreshStudentProgress` | El avance de todos los alumnos (`student_progress`) y el periodo en curso de cada campus; al terminar avisa con `StudentProgressRefreshed` |
| Cambiar una materia (créditos o tipo), un plan (créditos totales o carrera), su retícula o su seriación, por las pantallas de Academic o al corregir en la validación de catálogos (`CorrectRecord`) | `CurriculumChanged` → `RecomputeProgressOnCurriculumChange` → `RecomputeStudentProgress` (uno por plan esperando) | El avance de los alumnos de ese plan o, si cambió una materia, de todos; al terminar avisa igual con `StudentProgressRefreshed` |
| `StudentProgressRefreshed` | `QueueForecastsOnProgressRefreshed` → `ComputeDemandForecasts` por periodo abierto que se planea y modalidad → `RefreshDemandForecasts` | La proyección de demanda; al terminar avisa con `DemandForecastsComputed`, que AcademicLoad usa para la propuesta y el re-análisis (sigue en [Propuesta de carrera y demanda](08-propuesta-de-carrera-y-demanda.md) y [Re-análisis](17-reanalisis.md)) |
| Aplicar un lote de docentes | `ProvisionTeacherUsersJob` → `ProvisionTeacherUsers` | Usuario de cada docente, sin acceso (sigue en [Acceso y cuenta](01-acceso-y-cuenta.md)) |
| Aplicar un lote de correos institucionales | `UpdateTeacher` por fila | El correo y, si el parámetro de invitar está encendido, la invitación |
| Paso `verificacion` de la migración | `RefreshStudentProgress` directo, sin cola | El avance, antes de comparar con el SII |
| Comando `students:sync-sii-specialties` (a mano, lee `sii_archivo`) | `SyncSiiSpecialties`; al terminar de verdad encola `RecomputeStudentProgress` | La especialidad que el SII asignó a cada alumno |
| Comando `academic-load:import-sii-groups` (a mano, lee `sii_archivo`) | `ImportSiiGroupHistory` | El historial de grupos del SII (`historical_groups`) que usa la propuesta |
| Comando `faculty:derive-qualifications` (a mano) | `DeriveQualificationsFromHistory` | La experiencia académica «Apto» de los últimos 6 semestres (D-02) |
| Comando `imports:fill-employment-records` (a mano, lee `sii_archivo`) | `FillEmploymentRecords` | Plazas, nombramiento, tarjeta, fechas de ingreso y estudios de los docentes (HT-01) |
| Comando `imports:fill-position-categories` (a mano, lee `sii_archivo`) | `FillPositionCategories` | La categoría de las plazas ya importadas que no la tienen (PL-01) |
| Comando `imports:backfill-kardex-groups` (a mano, lee `sii_archivo`) | `BackfillKardexGroups` | El grupo del SII de los renglones del kárdex ya migrados que no lo tienen (MP-04) |
| Comando `imports:fill-staff-units [--dry-run]` (a mano, lee `sii_archivo.docentes.clave_area` y el organigrama curado) | `FillStaffUnitMemberships` | Las adscripciones del personal a unidades del organigrama (`staff_unit_memberships`, origen `sii`) que faltan; no reactiva ni toca las existentes (CO-13) |
| Comando `academic:subject-name-keys [--dry-run]` (a mano) | `RefreshSubjectNameKeys` | La llave de nombre normalizado (`subjects.name_key`) de las materias que ya existían, para la experiencia académica por equivalencia (EXP-02) |

Los comandos de la tabla no corren solos: no están programados ni los dispara una importación. Se anotan en
«Comandos de una sola vez» de `docs/operacion/despliegue.md`.

## Paquetes de datos (`data:apply`): la otra vía de entrada

Para corregir o dar de alta datos puntuales en producción sin restaurar un respaldo (ADR-0042). No es para cargas
masivas: esas siguen con el asistente, la migración o los importadores de cada módulo.

| # | Quién | Dónde | Qué hace (Action) | Condiciones | Qué cambia |
|---|---|---|---|---|---|
| 1 | Operador | `php artisan data:apply <archivo.yaml> --user=<usuario> --dry-run` (en el servidor, `nexus datos aplicar`) | `ApplyDataPackage` | YAML con `motivo` y `operaciones` de tipos registrados (`php artisan data:operations`); claves entre comillas; ningún campo que el tipo no declare; un usuario que exista, de `--user` o de `usuario:` en el archivo (manda `--user`) | Simulacro: aplica dentro de una transacción que revierte, sin dejar salir avisos, correos ni trabajos. Registra la corrida en `data_package_runs` |
| 2 | Operador | La misma línea sin `--dry-run` | `ApplyDataPackage` | Igual; un paquete a la vez (candado) | Todo o nada en una transacción; cada operación escribe con la Action de su módulo y su bitácora a nombre de `--user`; los avisos y trabajos salen después del commit. Corrida en `data_package_runs` (inmutable) |

Tipos registrados hoy: `staffing.selection_draft`, `staffing.prior_choice`, `staffing.group_teacher`,
`staffing.recompute_term` y `scheduling.group_room`. Guía completa: `docs/operacion/datos-produccion.md`.

## Dónde está en el código

- Pantalla: `app/Modules/Imports/Livewire/pages/import-wizard/` y `app/Modules/Imports/Views/import-wizard/records.blade.php`.
- Rutas y permisos: `app/Modules/Imports/Routes/web.php`, `app/Modules/Imports/Enums/ImportsPermission.php`,
  `app/Modules/Imports/Policies/ImportBatchPolicy.php`, `app/Modules/Imports/ImportsServiceProvider.php` (plantillas y pasos de la migración).
- Actions: `app/Modules/Imports/Actions/` (`StoreImportBatch`, `CreateImportMapping`, `ValidateImportBatch`,
  `ApplyImportBatch`, `FailImportBatch`, `InterruptImportBatch`, `RetryStalledBatch`, `ExportBatchErrors`,
  `VerifySiiMigration`, `ArchiveSiiExport`).
- Jobs: `app/Modules/Imports/Jobs/` (`ValidateQueuedBatch`, `ApplyQueuedBatch`, `ExportQueuedBatchErrors`).
- Estados: `app/Modules/Imports/Enums/BatchStatus.php`, `RowStatus.php`, `VerificationState.php`, `VerificationDiagnosis.php`.
- Lecturas: `app/Modules/Imports/Queries/ImportBatchQuery.php` (incluye `stalled()`).
- Plantillas: `app/Modules/Imports/Templates/` (una por catálogo; `afterApply()` en `StudentsTemplate`, `KardexTemplate`,
  `SubjectsTemplate`, `PrerequisitesTemplate` y `TeachersTemplate`).
- Migración del SII: `app/Modules/Imports/Console/MigrateSii.php`, `app/Modules/Imports/Sii/RunSiiMigration.php`,
  `app/Modules/Imports/Sii/Steps/`; guía en `docs/arquitectura/migracion-sii.md`.
- Recálculos: `app/Modules/Students/Jobs/RecomputeStudentProgress.php`, `app/Modules/Students/Actions/RefreshStudentProgress.php`,
  `app/Modules/Demand/Listeners/QueueForecastsOnProgressRefreshed.php`, `app/Modules/Demand/Jobs/ComputeDemandForecasts.php`,
  `app/Modules/Faculty/Jobs/ProvisionTeacherUsersJob.php`.
- Paquetes de datos: `app/Modules/Core/Actions/DataPackages/ApplyDataPackage.php`, `app/Modules/Core/Console/ApplyDataPackageCommand.php`,
  `app/Modules/Core/DataPackages/`; ADR `docs/decisiones/0042-paquetes-de-datos.md`.
- Pruebas: `tests/Feature/Imports/` (`ImportWizardPageTest`, `ImportJobsTest`, `RetryStalledBatchTest`,
  `ApplyImportBatchTest`, `DeactivateMissingTest`, `ValidateImportBatchTest`), `tests/Feature/Imports/Sii/`.
