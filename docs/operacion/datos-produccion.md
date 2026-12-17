# Datos de producción: paquetes de datos

Cómo se dan de alta o se corrigen datos reales de producción sin restaurar la base ([ADR-0042](../decisiones/0042-paquetes-de-datos.md)). Hasta el 7 de diciembre de 2026, para deshacer una prueba hecha en producción solo había una salida: volver al respaldo de la noche anterior. Eso borraba también lo real que pasó después, como validaciones, contraseñas y nombramientos. Un **paquete de datos** cambia solo lo que dice, pasa por las mismas reglas que las pantallas y deja huella de quién, cuándo y qué.

**Los datos nunca entran al repositorio.** El repositorio es público y los paquetes llevan datos personales: RFC, nombres y cargas. El archivo vive en el servidor (y, para ensayarlo, en tu máquina) y se borra al aplicarlo. En la bitácora solo queda su huella sha256. Los ejemplos de esta guía, de las pruebas y de los PR usan claves ficticias: RFC `XAXX010101000`, materias de factory y salones `101`.

## 1. ¿Paquete, importador o pantalla?

| Si… | Usa |
|---|---|
| Lo hace una pantalla y son pocos registros | **La pantalla.** Deja su bitácora y aplica las reglas a la vista de quien decide |
| Es una corrección puntual (deshacer una prueba, mover unos grupos, quitar unas marcas) o una feature necesita llenar datos que ya cubre un tipo de operación | **Un paquete de datos** (`data:apply`) |
| Es una carga masiva desde un archivo del SII o de una relación de materias (cientos o miles de renglones con su propio formato) | **El importador del módulo** (`academic-load:import-projection`, `staffing:import-prior-choices`, `core:provision-staff`…), que sigue en la tabla «Comandos de una sola vez» de [despliegue.md](despliegue.md) |
| Ningún tipo cubre el caso | **Un tipo de operación nuevo** en el módulo (sección 6), con su PR y su release. No se escribe un comando completo por caso |

Una feature que necesita datos en producción entrega su tipo de operación o su importador, nunca los datos (CLAUDE.md §5).

## 2. El archivo

Un YAML con un motivo y una lista de operaciones, en orden:

```yaml
motivo: Revertir una prueba de la orden de selección       # obligatorio: por qué
usuario: admin                                              # opcional: a nombre de quién; --user manda
operaciones:
  - tipo: staffing.selection_draft                          # la orden de selección vuelve a borrador
    periodo: "20271"
    modalidad: PRES
    departamento: "990000"
  - tipo: staffing.group_teacher                            # que el grupo no tenga docente
    periodo: "20271"
    grupo: {materia: XYZ-1001, codigo: C}
    docente: null
    motivo: Reversión de la prueba
  - tipo: staffing.prior_choice                             # que el docente tenga su elección previa con este grupo
    periodo: "20271"
    modalidad: PRES
    docente: XAXX010101000
    estado: presente
    grupos:
      - {materia: XYZ-1002, codigo: D}
  - tipo: scheduling.group_room                             # que el grupo esté en el salón 101
    periodo: "20271"
    grupo: {materia: XYZ-1003, codigo: F, campus: C1}
    salon: "101"
  - tipo: staffing.selection_fixed_order                    # que la selección en borrador tenga el orden fijo del departamento
    periodo: "20271"
    modalidad: PRES
    departamento: "990000"
    minutos: "40"
    dias:
      - {fecha: "2030-01-09", inicio: "08:00", docentes: [XAXX010101000, XAXX010101001]}
  - tipo: faculty.external_load                             # que el docente tenga 10 h de otro departamento en el periodo
    docente: XAXX010101000
    periodo: "20271"
    origen: Ciencias Básicas
    horas: "10"
  - tipo: staffing.recompute_term                           # al final: carga por docente, ranking y choques al día
    periodo: "20271"
```

- **Claves de negocio, nunca UUID:** código del periodo, clave de la modalidad, código del departamento, RFC, clave de la materia con el código del grupo, código del salón. Un grupo se busca por `{materia, codigo}` en el periodo; `campus` es opcional y solo confirma.
- **Cada operación es un estado deseado**, no una orden: «que el grupo tenga a este docente». Si ya está así, dice «sin cambios». Por eso repetir el paquete completo es seguro.
- **Las claves van entre comillas.** Un número sin comillas en una operación hace fallar el paquete con «pon la clave entre comillas»: YAML ya lo convirtió y la clave podría cambiar en silencio (`salon: 1_01` se lee como 101, `0x1F` como 31). Las fechas también van entre comillas.
- Un campo que el tipo no tiene hace fallar el paquete y lo nombra, también dentro de un grupo. Por ejemplo, `vaciar_colas` en lugar de `vaciar_cola`, o `grupo: {materia: …, codgo: C}`. Así una errata no se ignora en silencio.

## 3. Tipos de operación

La lista viva sale de `php artisan data:operations`. El juego inicial nació para revertir la prueba de la orden de selección del 5 de diciembre de 2026:

| Tipo | Qué hace | Campos | Action |
|---|---|---|---|
| `staffing.selection_draft` | Regresa a borrador la orden de selección de un departamento: sin fechas, con la ventana por omisión y la duración del turno que ya tenía; los renglones del CSV se quedan sin turno ni cierre y los agregados se borran (`vaciar_cola: true` borra todos, también si ya era un borrador). Quita las horas que la selección autorizó desde que se publicó, salvo a los docentes que también están en la cola de otra selección del periodo: esas se conservan y la línea las cuenta. Quita las campanas que mandó (las que llevan su id; las de antes del id, solo a quien no está en otra selección). No mueve cargas ni suelta grupos: la línea dice cuántos grupos siguen con el docente que los tomó en su turno | `periodo`, `modalidad`, `departamento`, `vaciar_cola` | `ResetSelectionToDraft` (con `RevokeHourAllowance` de Faculty) |
| `staffing.selection_fixed_order` | Carga en la orden de selección **en borrador** el orden fijo que armó el departamento (SEL-22): por día, la fecha, la hora de inicio y los RFC en orden; cada uno tiene un turno de `minutos`, uno tras otro, sin huecos. Reemplaza la cola: solo eligen los que vienen; los del departamento con elección previa entran sin turno y quien la tiene no puede venir en el orden. `ventana` (`inicio`, `fin`) y `dias_semana` son los de la ronda extra; por omisión, del primer inicio al último fin del orden y de lunes a viernes. Dice «sin cambios» si ya tiene ese orden, ese turno y esa ventana. Para volver al orden por criterios: `staffing.selection_draft` con `vaciar_cola: true` | `periodo`, `modalidad`, `departamento`, `minutos`, `dias` (`fecha`, `inicio`, `docentes`), `ventana`, `dias_semana` | `SetFixedSelectionOrder` |
| `staffing.prior_choice` | `presente` registra la elección previa (SEL-16) y le asigna sus `grupos`; `ausente` la quita sin soltar grupos. Exige las selecciones del periodo en borrador | `periodo`, `modalidad`, `docente`, `estado`, `grupos` | `RecordPriorChoice`, `RemovePriorChoice` |
| `staffing.group_teacher` | El docente se busca otra vez al aplicar, así que puede ser uno que da de alta una operación anterior del mismo paquete (`faculty.teacher`). Asigna el docente de un grupo por su RFC, o lo quita con `null`. Exige la carga en asignación, ajustes o re-análisis y pasa HC-01 y HC-09; el motivo queda en el historial. No avisa al docente (VC-06: los paquetes no mandan avisos uno por uno) | `periodo`, `grupo`, `docente`, `motivo` | `AssignTeacher`, `UnassignTeacher` |
| `scheduling.group_room` | Pone un salón del campus del grupo a todas sus sesiones presenciales, o ninguno con `null`. Pasa HC-02 y las guardas de préstamos | `periodo`, `grupo`, `salon` | `AssignSessionRoom::handleMany` |
| `scheduling.group_teaching_department` | Cambia el departamento que imparte un grupo (GD-01) por su código; volver al de la materia guarda la omisión. El grupo debe estar sin docente y sin salón: si los tiene, el mismo paquete los quita antes (`staffing.group_teacher` y `scheduling.group_room` con `null`) y los vuelve a poner después. Quitar el salón cancela los préstamos propuestos del grupo, y un salón del departamento que imparte ya no pide préstamo | `periodo`, `grupo`, `departamento` | `SetGroupTeachingDepartment` |
| `staffing.recompute_term` | Recalcula en el momento la carga por docente, el ranking docente y los choques del periodo, como `staffing:teacher-loads`, `staffing:rank` y `scheduling:recompute-conflicts`. Va al final. Dice «sin cambios» si ya estaba al día | `periodo` | `RefreshTeacherTermLoads`, `RankTermGroups`, `SyncScheduleConflicts` |
| `faculty.external_load` | Pone las horas de un docente en otra modalidad u otro departamento en un periodo, con su origen (S16; desde SEL-31 se restan de lo que le pide la orden de selección). Si el origen ya tiene esas horas no cambia nada; con otras, las cambia; un origen quitado lo restaura. El origen se compara sin distinguir mayúsculas. Quitar horas sigue en la ficha del docente | `docente` (RFC), `periodo`, `origen`, `horas` (`"1"` a `"40"`), `notas` (opcional) | `AddExternalLoad`, `UpdateExternalLoad` |
| `core.access_invitation` | Deja sin efecto la invitación de acceso de un usuario (`CancelAccessInvitation`): su enlace deja de servir y nadie queda con contraseña. A quien ya activó su cuenta no lo toca y la línea lo dice («ya tiene contraseña»); sin invitación vigente, «sin cambios». El acceso se da después uno por uno. Con `estado: sin_acceso` deja sin acceso aunque ya la haya activado: quita contraseña, invitación y credenciales temporales (`RevokeUserAccess`), sin baja; en la OS vuelve a salir con «Enviar invitación» | `usuario` (nombre de usuario; el RFC de un docente), `estado`: `sin_efecto` o `sin_acceso` | `CancelAccessInvitation`; con `sin_acceso`, `RevokeUserAccess` |
| `faculty.teacher` | Da de alta un docente sin plazas, con su adscripción principal y usuario sin acceso. Si el RFC ya existe, aunque esté borrado, no cambia nada | `rfc`, `nombre`, `departamento` | `CreateTeacher` |
| `facilities.room_block` | Bloquea un salón un día de la semana en un rango de horas, para un periodo o para todos (`periodo: null`); la OS ya no lo ofrece ahí (SEL-01). Uno igual no se repite; quitarlo va en la pantalla de salones | `campus`, `salon`, `periodo`, `dia` (`"1"` lunes a `"6"` sábado), `inicio`, `fin` (`"HH:MM"`), `motivo` | `AddRoomBlock` |
| `facilities.map_element` | Deja un elemento del mapa como dice el archivo, para cargar un mapa dibujado fuera del editor (GeoJSON): lo busca por su `clave` (un edificio sin clave, por la clave del catálogo), le pone puntos, nombre, piso y atributos (`sport`, `estimated`) y lo muestra; si falta lo da de alta (un edificio, con su registro del catálogo); con `borrar: true` lo elimina u oculta (MP-07). Un salón o laboratorio nuevo va por el editor. Los puntos son pares `"latitud, longitud"` | `campus`, `clave`, `clase`, `nombre`, `edificio`, `piso`, `puntos`, `atributos`, `borrar` | `SaveMapBuilding`, `CreateMapElement`, `UpdateMapElement`, `DeleteMapElement` |
| `staffing.selection_access_hold` | SEL-32: a los docentes de la cola con turno en los `dias` dados les quita el acceso (sin baja) y les manda la corrección «tu acceso llega N minutos antes de tu turno»; el correo sale solo con el envío `staffing.selection_access_held` encendido en Correos y colas (CE-03); apagado, el acceso se quita igual y la corrección llega solo a la campana (el reporte lo dice). No repite el correo | `periodo`, `modalidad`, `departamento`, `dias` (`"YYYY-MM-DD"`), `minutos_antes` | `HoldSelectionAccess` |

Con `vaciar_cola: true`, una operación `staffing.prior_choice` posterior recalcula la cola de la selección en borrador y la vuelve a llenar con agregados. Si se repite el paquete, `staffing.selection_draft` los vuelve a borrar y dice «cambia»: es lo esperado con esa combinación.

## 4. Cómo corre

`php artisan data:apply <archivo> --user=<username> [--dry-run]`:

1. Lee el archivo y calcula su sha256. Un YAML mal formado dice la línea; un tipo desconocido, cuál.
2. Valida los campos de cada operación y resuelve sus claves **antes de tocar nada** (ya con el simulacro o el diferido de efectos del paso 4 o 5). Si una clave no existe, el paquete falla y nombra la operación: «operación 4 (staffing.group_teacher): no existe el docente XAXX010101000».
3. Aplica todas las operaciones en **una sola transacción**, con las Actions del módulo y a nombre de `--user`, que queda en la bitácora de cada cambio. Si una regla del dominio bloquea una operación, el paquete completo se revierte y el error trae el mensaje de la regla. No queda nada de las operaciones anteriores.
4. **Simulacro** (`--dry-run`): aplica de verdad dentro de la transacción y al final la revierte. Mientras corre, nada sale del proceso: la cola, los trabajos, los avisos y el correo son receptores que solo cuentan, y la caché es una en memoria. No llega nada a Valkey, a la campana, a `mail_log` ni al buzón de nadie. Cada línea dice qué cambiaría.
5. **Corrida real:** la corrida se registra dentro de la transacción, justo antes del commit, y queda junto con los datos. Los avisos y los trabajos que encolen las Actions salen después del commit del paquete completo; si el paquete se revierte, se descartan. Si algo que sale después del commit falla (por ejemplo, la cola no responde), los datos y la corrida ya quedaron: se reporta, la corrida cuenta como aplicada y el comando lo avisa con una línea de advertencia.
6. El simulacro y la corrida fallida se registran al terminar, fuera de la transacción. Todo queda en `data_package_runs` (inmutable) y en la bitácora (`data_package_applied` o `data_package_simulated`): archivo, huella, motivo, usuario, el resultado de cada operación y, si falló, el error y en qué operación.
7. Imprime una línea por operación (`[cambia]` o `[sin cambios]`) y al final «Aplicado» o «Simulacro: no se guardó nada». Sale con 0 (también con la advertencia de después del commit) o 1.

Producción puede cambiar entre el respaldo y la corrida: cada operación valida el estado de ese momento, no el del respaldo.

## 5. Ensayo en espejo (obligatorio)

Antes de producción, el paquete se ensaya sobre una copia fresca de producción en el entorno espejo (8090; ver [entornos-locales.md](entornos-locales.md)). El espejo corre la versión de producción, así que el tipo de operación que usa el paquete tiene que estar ya en `main`.

```bash
S=.github/scripts/entorno-local.sh
nexus compose exec backup sh /opt/backup/backup.sh run          # en el servidor: un respaldo de este momento
scp servidor:/var/backups/nexus/daily/<respaldo>.dump ~/nexus-backups/prod/
$S restaurar espejo ~/nexus-backups/prod/<respaldo>.dump

docker exec -i nexus-preview-8090 sh -c 'mkdir -p storage/app/imports/paquetes && cat > storage/app/imports/paquetes/<paquete>.yaml' < <paquete>.yaml
docker exec nexus-preview-8090 php artisan data:apply storage/app/imports/paquetes/<paquete>.yaml --user=<usuario> --dry-run --no-interaction
docker exec nexus-preview-8090 php artisan data:apply storage/app/imports/paquetes/<paquete>.yaml --user=<usuario> --no-interaction
docker exec nexus-preview-8090 rm storage/app/imports/paquetes/<paquete>.yaml
```

Revisa en http://localhost:8090 que las pantallas queden como esperas. Corre el paquete otra vez: todas las líneas deben decir «sin cambios». Si algo no cuadra, corrige el archivo y vuelve a restaurar el espejo.

## 6. En el servidor

```bash
ssh servidor 'mkdir -p /opt/nexus/datos && chmod 700 /opt/nexus/datos'   # una sola vez
scp <paquete>.yaml servidor:/opt/nexus/datos/
nexus datos aplicar <paquete>.yaml --usuario <username del admin>
nexus datos historial
```

`nexus datos aplicar` (deployer, `docker/deployer/lib/data.sh`):

1. Toma el candado del deployer, para que ningún despliegue cambie de color a la mitad.
2. Hace un respaldo manual (`backup.sh run`; queda en `daily/`, no toca `predeploy/`).
3. Copia el paquete al contenedor del color activo, en `storage/app/imports/paquetes/`. La copia del contenedor se borra al terminar, pase lo que pase.
4. Corre el simulacro y muestra el resumen. Si falla, se detiene sin preguntar; el archivo se queda en `/opt/nexus/datos/` para corregirlo.
5. Suelta el candado y pregunta `¿Aplicar…? [s/N]`. Espera 5 minutos; cualquier otra respuesta no aplica nada. Mientras lees el simulacro, un despliegue puede seguir su curso.
6. Vuelve a tomar el candado. Si en ese rato cambió el release activo o su color, se detiene sin aplicar y hay que volver a correrlo.
7. Corre de verdad. Solo si `data:apply` sale con 0 borra el paquete de `/opt/nexus/datos/`; la huella queda en la bitácora.

Sale con el código de `data:apply`. Con 1 (falló el simulacro o la corrida) el paquete se queda en el servidor: revisa `nexus datos historial`, que dice si la corrida quedó aplicada o fallida. Con 11 falló el respaldo o la copia, o cambió el release mientras esperaba la confirmación. `nexus datos historial` muestra las últimas 20 corridas: fecha, archivo, modo, estado, usuario y la operación que falló.

Los avisos de las Actions salen como en cualquier otra escritura. Un paquete no avisa a nadie por su cuenta: si la corrección necesita un aviso aparte, quien arma el paquete lo decide.

## 7. Agregar un tipo de operación

Un caso nuevo cuesta un tipo, no un comando:

1. Una clase final en `app/Modules/<Modulo>/DataOperations/` que implementa `App\Modules\Core\DataPackages\DataOperation`:
   - `type()`: `modulo.recurso`, con el alias del módulo (`staffing.group_teacher`).
   - `summary()`: qué hace, en español; lo muestra `data:operations`.
   - `rules()`: las reglas de validación de Laravel de sus campos, en español como el YAML.
   - `prepare($fields)`: resuelve las claves de negocio sin escribir; si una no existe o es ambigua, lanza `InvalidDataPackage` con «no existe…». `Scheduling\DataOperations\Concerns\ResolvesBusinessKeys` ya resuelve periodo, modalidad, departamento, docente, grupo y salón.
   - Las claves del YAML son texto; un mapa anidado declara sus llaves con `array:llave,llave` (`groupRules()` lo hace para un grupo), así una errata adentro también falla.
   - Devuelve una `PreparedOperation` cuyo `apply($actor)` vuelve a leer el estado actual: otra operación del mismo paquete pudo cambiarlo. Si ya está como se pide, responde `OperationOutcome::unchanged(...)`. Si no, llama a la Action del módulo, nunca escribe directo, y responde `OperationOutcome::changed(...)` con una línea legible.
2. Se registra en `dataOperations()` del provider de su módulo. Core no conoce a los módulos de la derecha del mapa (`tests/Arch/DataOperationsTest.php` y `ModulesTest`).
3. Pruebas: el cambio, «sin cambios» al repetir, la clave que no existe y la regla del dominio que bloquea, que se propaga (por ejemplo HC-01).
4. Cuidado con lo que sale del proceso:
   - Las Actions de Nexus avisan con eventos `ShouldDispatchAfterCommit`, y el paquete ya difiere los avisos y los trabajos en cola. Con eso basta.
   - Una Action que escribe archivos, llama a un servicio por HTTP o manda algo sin pasar por la cola, los avisos o el correo de Laravel **no** queda aislada en el simulacro. Ese tipo tiene que manejar el simulacro por su cuenta o no se agrega.
5. Una fila en la tabla de la sección 3 y en el PR, con la casilla «¿Necesita datos en producción?» de la plantilla.
