# ADR-0042 — Paquetes de datos para producción

**Estado:** Aceptada (decisión del usuario, 7 de diciembre de 2026: «Paquetes + bitácora») · **Fecha:** 2026-12-07 · Guía: [datos-produccion.md](../operacion/datos-produccion.md)

## Contexto
Para corregir datos de producción solo había una salida: restaurar la base completa. El 7 de diciembre de 2026 hubo que deshacer una prueba de la orden de selección hecha en producción el fin de semana, y lo único disponible era el respaldo del viernes. Al restaurarlo se perdía también lo real que pasó después: una validación de carga, cambios de contraseña, nombramientos y una validación del catálogo. El usuario no quiere seguir así: «no se me hace lo mejor andar restableciendo toda la base de datos».

La regla «Datos fuera de las migraciones» (24 de noviembre de 2026, CLAUDE.md §5) ya pedía comandos de Artisan con datos de un archivo del servidor. Pero cada corrección necesitaba su propio comando, su PR y su release, y no quedaba registro de qué se corrió, con qué archivo ni a nombre de quién.

## Decisión
- **Un solo comando** aplica un archivo YAML del servidor: `php artisan data:apply <archivo> --user=<username> [--dry-run]`. El archivo trae un motivo y una lista de operaciones tipificadas. Nunca entra al repositorio, que es público.
- **Tipos de operación por módulo.** Core define el contrato (`DataOperation`: tipo `modulo.recurso`, resumen, reglas de sus campos, `prepare()` que resuelve claves de negocio y `apply()` que devuelve «cambia» o «sin cambios»). Cada módulo registra los suyos en `dataOperations()` de su provider, como `navigation()` o `settings()`, así Core no conoce a los módulos de la derecha del mapa. `php artisan data:operations` los lista. Un caso nuevo cuesta un tipo, no un comando.
- **Estado deseado:** cada operación dice cómo deben quedar los datos y responde «sin cambios» si ya están así. Repetir el paquete completo es seguro.
- **Por las Actions:** cada operación escribe con la Action del módulo, que aplica las reglas y deja su bitácora a nombre de `--user`. Si una regla bloquea, el paquete falla con su mensaje. No hay SQL libre.
- **Todo o nada:** las claves se resuelven antes de abrir la transacción, y el paquete corre en una sola transacción. Las claves van entre comillas: un número sin comillas se rechaza, porque YAML ya lo convirtió (`1_01` es 101). Un campo que el tipo no declara, también dentro de un grupo (`array:llave,llave`), hace fallar el paquete.
- **Simulacro sin efectos:** `--dry-run` aplica de verdad y revierte. Mientras corre, la cola, los trabajos, los avisos y el correo son los receptores de Laravel que solo cuentan (`Queue::fake()`, `Bus::fake()`, `Notification::fake()`, `Mail::fake()`), y la caché por omisión es un almacén en memoria. Los listeners síncronos sí corren, para que el simulacro sea fiel. Solo pasa en el CLI: Octane no comparte ese estado con ninguna petición.
- **Corrida real con efectos después del commit:** `queue.after_commit` es falso en todas las conexiones, así que mientras corre el paquete las colas encolan después del commit y los avisos salen por un despachador que los difiere al commit. Si el paquete se revierte, no sale nada. La corrida aplicada se registra dentro de la transacción, justo antes del commit. Si un efecto falla ya con los datos guardados, se reporta y la corrida cuenta como aplicada, con una advertencia. El simulacro y el diferido empiezan antes de resolver las claves.
- **Bitácora de corridas:** `data_package_runs`, inmutable como `activity_log` (trigger que rechaza `UPDATE`, `DELETE` y `TRUNCATE`). Guarda archivo, huella sha256, motivo, usuario, modo, estado, inicio, fin, resultado por operación y error. Se registra también el simulacro y la corrida fallida.
- **En el servidor:** `nexus datos aplicar <archivo> [--usuario <u>]` en el deployer hace el respaldo manual, la copia al color activo, el simulacro, la confirmación (con el candado suelto y revisando al volver que el release no cambió), la corrida y, solo si `data:apply` salió con 0, el borrado del archivo. `nexus datos historial` muestra las últimas 20 corridas. El ensayo sobre una copia de producción en el espejo (8090) es obligatorio antes de producción.
- **Dependencia:** `symfony/yaml` pasa de `require-dev` a `require` (ya estaba en `require-dev` y en `composer.lock`). Queda en `^8.1`, con la v8.1.13, porque la v8.1.9 que tenía el lock trae avisos de seguridad.
- **Juego inicial de tipos**, el de la reversión de la prueba de la orden de selección: `staffing.selection_draft` (Action nueva `ResetSelectionToDraft`, con `RevokeHourAllowance` de Faculty), `staffing.prior_choice`, `staffing.group_teacher`, `scheduling.group_room` y `staffing.recompute_term`.
  - `ResetSelectionToDraft` no toca lo de otra selección. Conserva las horas autorizadas de los docentes que también están en la cola de otra selección no cancelada del periodo.
  - Borra solo las campanas que llevan su id: los avisos de la orden ahora lo guardan en `data.selection_id`.
  - Las campanas de antes del id las borra por periodo y modalidad, solo a los docentes que no están en otra selección.
  - `PublishSelection` toma la hora de la publicación antes de autorizar las horas de la elección previa, así esas autorizaciones caen dentro de la publicación.

## Consecuencias
- Las correcciones puntuales ya no restauran la base ni pierden lo que pasó después. Las cargas masivas siguen con su importador (`academic-load:import-projection`, `staffing:import-prior-choices`, `core:provision-staff`…).
- Un tipo nuevo llega a producción con su release. `nexus datos` llega con la imagen nueva del deployer, que se actualiza sola con el release.
- Un tipo cuya Action escribe archivos o llama por HTTP fuera de la cola, los avisos o el correo no queda aislado en el simulacro: ese tipo tiene que manejarlo o no se agrega (guía, sección 7).
- La tabla `data_package_runs` crece una fila por corrida; no se borra.

## Alternativas descartadas
- **Un comando por caso, con bitácora:** lo más simple y lo que había, pero cada corrección necesita su propio comando, su PR y su release.
- **Pantallas primero:** lo más seguro para el día a día, pero lo más lento de construir, y no sirve para cargas ni para correcciones únicas. Queda para lo que se repita.
- **Restaurar el respaldo y rehacer a mano lo perdido:** es lo que se quería dejar de hacer.
- **JSON o CSV en lugar de YAML:** el CSV no expresa operaciones de distinto tipo con campos anidados (grupos, listas), y el JSON es incómodo de escribir a mano y no admite comentarios.
