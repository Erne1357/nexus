# Entornos locales con datos de producción

Desde que producción tiene datos reales, **producción es la fuente de verdad**: lo que se prueba en local sale de un respaldo suyo y nunca al revés. Antes, el paquete de producción se armaba desde la demo y había que quitar a mano las pruebas hechas en ella; ya no hace falta (decisión del usuario, 1 de diciembre de 2026, tarea 1.90).

Hay dos entornos. Cada uno se restaura desde un respaldo de producción con un solo comando:

| Entorno | Dirección | Código | Base | Para qué |
|---|---|---|---|---|
| **pruebas** | http://localhost:8095 (y su túnel) | `develop` | `nexus_sii_demo` | Lo nuevo. Los agentes despliegan ahí al cerrar cada riel, así que es un ensayo del siguiente release sobre datos reales: migraciones y comandos de una sola vez |
| **espejo** | http://localhost:8090 | la versión de producción (`main`) | `nexus_espejo` | Solo del usuario. Sirve para reproducir algo que pasó en producción o probar sobre sus datos sin pisar a los agentes |

Los dos funcionan igual que la demo de siempre. Cada uno tiene un contenedor con la imagen de `app` que sirve su worktree con `php artisan serve`, más un worker y un scheduler. Su base vive en el Postgres de desarrollo, y tienen su propia cookie y sus propios prefijos de Valkey. No es el stack de producción (Octane, Caddy, azul/verde): eso lo prueba `prod-smoke` en el CI.

## 1. Traer un respaldo de producción

El servidor saca uno cada día a las 03:00 (ver [despliegue.md](despliegue.md), «Respaldos»). Para tener uno al momento, primero corre `nexus compose exec backup sh /opt/backup/backup.sh run`. Después cópialo a tu máquina:

```bash
ssh servidor 'ls -1 /var/backups/nexus/daily | tail -3'
mkdir -p ~/nexus-backups/prod && chmod 700 ~/nexus-backups/prod
scp servidor:/var/backups/nexus/daily/nexus-20261201-030000.dump ~/nexus-backups/prod/
```

El respaldo trae datos personales de alumnos y docentes. Se queda en tu máquina y nunca va al repositorio ni a un chat.

## 2. Comandos

El script se corre desde cualquier checkout del repo (la carpeta principal o un worktree):

```bash
S=.github/scripts/entorno-local.sh

$S estado                                   # los dos: versión, base, última restauración, procesos y /health
$S crear espejo                             # una sola vez: worktree en origin/main, dependencias, assets y base vacía
$S restaurar espejo ~/nexus-backups/prod/nexus-20261201-030000.dump
$S actualizar espejo                        # lleva el espejo a origin/main (o: $S actualizar espejo <sha>)
$S detener espejo                           # libera memoria; no vuelve solo hasta:
$S iniciar espejo
```

- `crear` deja el entorno sin datos; el siguiente paso es `restaurar`. Para `pruebas` no hace falta, porque ya existe en `.worktrees/demo`.
- `actualizar` hace checkout de la versión, instala dependencias y compila assets. Si hay migraciones pendientes, respalda la base antes de migrar. Al final reinicia los procesos y espera `/health`. Es lo mismo que se hacía a mano en cada despliegue a 8095.
  - Si las migraciones fallan, el entorno queda detenido. El mensaje da los dos pasos para volver: primero `actualizar` a la versión anterior y después `restaurar` con el respaldo que se sacó antes de migrar.
- `restaurar pruebas` exige `--confirmar`, porque 8095 lo comparten los agentes. Avísales antes: lo que tengan montado ahí se pierde.
- Para que el espejo corra la misma versión que producción, usa el sha que muestra `nexus status` en el servidor: `$S actualizar espejo <sha>`.

## 3. Qué hace `restaurar`

Es todo o nada:

1. Lee el archivo con `pg_restore --list`. Si no es un respaldo de `pg_dump` en formato custom, termina sin tocar nada.
2. Restaura en una base temporal, `<base>_restaurando`. Si la restauración falla, por ejemplo con un archivo truncado, borra la temporal y **el entorno queda como estaba**.
3. Neutraliza la copia ([`entorno-local/neutralizar.sql`](../../.github/scripts/entorno-local/neutralizar.sql)).
4. Respalda la base actual del entorno en `~/nexus-backups/entornos/<entorno>/`, con permisos 600, y conserva los últimos 3. Si Postgres no responde, se detiene: nunca reemplaza una base sin respaldarla.
5. Detiene el entorno y pone la copia en su lugar. La base de antes queda aparte, como `<base>_anterior`.
6. Aplica las migraciones del código que corre el entorno, borra en Valkey solo las llaves de sus prefijos, arranca y espera `/health`.
7. Solo entonces borra `<base>_anterior` y anota en el estado qué archivo restauró, cuándo y cuál fue el respaldo previo.

**Si fallan las migraciones o `/health`** después del reemplazo, regresa sola la base de antes. El entorno queda como estaba, detenido; se levanta con `$S iniciar <entorno>`.

En una copia de producción de 3.4 GB tarda alrededor de un minuto, y restaurar desde un respaldo del propio script, un poco más.

### Qué se neutraliza

Nada de lo que pase en un entorno local llega a una persona real:

- El contenedor fuerza el correo a Mailpit (`MAIL_MAILER=smtp`, `MAIL_HOST=mailpit`), diga lo que diga el `.env`. Lo que «se mande» se ve en Mailpit.
- Se quita la conexión de Microsoft 365 (`mail_connections`). Sin sus tokens no hay forma de mandar por Graph.
- Se quitan los avisos retenidos para buzones de puesto (`held_position_mails`). Van cifrados con la llave de producción y no deben entregarse.
- Se vacían las colas, los lotes y los trabajos fallidos de producción, las sesiones y la caché de la base. Si el respaldo todavía no tiene alguna de esas tablas, se salta.
- El contenedor también fija la base, Valkey y el correo sin URL (`DB_URL`, `MAIL_URL` y `REDIS_URL` vacías). El script no corre un entorno que tenga la configuración en caché (`bootstrap/cache/config.php`), porque con ella Laravel no leería esas variables.

Las contraseñas no se tocan: se entra con las mismas cuentas de producción. El único otro servicio externo de la app es el motor de horarios, que en local es el contenedor `solver`.

## 4. Después de restaurar `pruebas`

`pruebas` corre `develop`, que va delante de producción. Al restaurarlo:

- Las migraciones nuevas se aplican solas.
- Los **comandos de una sola vez** de los releases que producción todavía no tiene se corren a mano, en el orden de la tabla de [despliegue.md](despliegue.md), «Comandos de una sola vez después de un release». Son los de las filas más nuevas que el release del respaldo. Dentro del contenedor van así: `docker exec nexus-preview-8095 php artisan <comando> --no-interaction`.

Así es como se ensaya un release antes de mezclarlo a `main`: lo que falle aquí habría fallado en producción.

## 5. Ensayar un paquete de datos en el espejo

Todo paquete de datos se ensaya en el espejo antes de producción, sobre un respaldo fresco ([datos-produccion.md](datos-produccion.md), sección 5): `$S restaurar espejo <respaldo de producción>`, copiar el paquete con `docker exec -i nexus-preview-8090 sh -c 'mkdir -p storage/app/imports/paquetes && cat > storage/app/imports/paquetes/<paquete>.yaml' < <paquete>.yaml` y correr `docker exec nexus-preview-8090 php artisan data:apply storage/app/imports/paquetes/<paquete>.yaml --user=<usuario> --dry-run --no-interaction`. Después, sin `--dry-run`, y otra vez para ver que todo dice «sin cambios». Al terminar, borra el paquete del contenedor. El espejo corre la versión de producción, así que el tipo que usa el paquete tiene que estar ya en `main`.

## 6. Problemas comunes

- **`/health` no responde:** revisa `docker logs nexus-preview-<puerto>` y los logs del worker y del scheduler en `<worktree>/storage/logs/{worker,scheduler}-<puerto>.log`.
- **Se reinició la máquina o Docker:** los contenedores tienen reinicio automático (`unless-stopped`) y vuelven con sus tres procesos. Uno detenido con `detener` no vuelve solo; lo levantan `iniciar`, `actualizar` o `restaurar`.
- **8095 de antes de este script:** el contenedor que ya existía no tiene reinicio automático. El primer `actualizar pruebas` lo vuelve a crear con el servidor, el worker y el scheduler supervisados.
- **`worktree-preview.sh` en los puertos 8090 u 8095:** no lo uses ahí. Comparte el nombre del contenedor y los prefijos de Valkey con estos entornos y los reemplazaría.
- **El túnel de 8095** publica, con usuario y contraseña, lo que haya en `pruebas`. Con una copia de producción son datos personales reales, igual que hoy con los datos del SII.
