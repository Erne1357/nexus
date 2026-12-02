#!/usr/bin/env bash
# Entornos locales restaurables desde un respaldo de producción (1.90). Guía: docs/operacion/entornos-locales.md.
#
# Dos entornos fijos, cada uno con su worktree, su base en el Postgres de desarrollo y su contenedor (misma imagen,
# red y volumen que `app`, como worktree-preview.sh):
#
#   pruebas  http://localhost:8095  .worktrees/demo    base nexus_sii_demo  develop: ahí despliegan los agentes
#   espejo   http://localhost:8090  .worktrees/espejo  base nexus_espejo    la versión de producción (main)
#
# Uso (desde cualquier checkout del repo):
#   entorno-local.sh estado     [entorno]                     versión, base, última restauración, procesos y salud
#   entorno-local.sh crear      <entorno> [versión]           worktree, dependencias, assets y base vacía
#   entorno-local.sh actualizar <entorno> [versión]           lleva el código a la versión y migra (respalda antes)
#   entorno-local.sh restaurar  <entorno> <archivo.dump> [--confirmar]
#                                                             reemplaza la base con un respaldo de producción
#   entorno-local.sh iniciar    <entorno>
#   entorno-local.sh detener    <entorno>
#
# La versión por defecto es origin/develop para pruebas y origin/main para espejo. `restaurar pruebas` exige
# --confirmar: 8095 lo comparten los agentes.
#
# Nada sale de la máquina: el contenedor fuerza el correo a Mailpit y la restauración quita la conexión de
# Microsoft 365, los avisos retenidos y el trabajo pendiente de producción (entorno-local/neutralizar.sql).
set -euo pipefail
shopt -s inherit_errexit
# Los respaldos llevan datos personales: todo lo que escribe el script es solo de quien lo corre.
umask 077

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BACKUPS_TO_KEEP=3
HEALTH_TIMEOUT="${ENTORNO_LOCAL_HEALTH_TIMEOUT:-120}"

usage() {
    sed -n '9,21p' "${SCRIPT_DIR}/entorno-local.sh" | sed 's/^# \{0,1\}//' >&2
    exit 1
}

fail() {
    echo "entorno-local: $*" >&2
    exit 1
}

say() {
    echo "==> $*"
}

# Fija PORT, WORKTREE, WORKDIR, DATABASE, CONTAINER y DEFAULT_REF del entorno, o termina con error.
env_load() {
    ENVIRONMENT="${1:-}"
    case "$ENVIRONMENT" in
        pruebas)
            PORT=8095 WORKTREE=.worktrees/demo DATABASE=nexus_sii_demo DEFAULT_REF=origin/develop
            ;;
        espejo)
            PORT=8090 WORKTREE=.worktrees/espejo DATABASE=nexus_espejo DEFAULT_REF=origin/main
            ;;
        *)
            fail "entorno desconocido «${ENVIRONMENT}»: usa pruebas o espejo"
            ;;
    esac
    WORKDIR="/app/${WORKTREE}"
    CONTAINER="nexus-preview-${PORT}"
    BACKUP_DIR="${NEXUS_ENTORNOS_BACKUP_DIR:-${HOME}/nexus-backups/entornos}/${ENVIRONMENT}"
}

# La base donde se restaura antes de reemplazar la del entorno.
temp_database() {
    echo "${DATABASE}_restaurando"
}

# Donde queda la base que se reemplaza mientras se comprueba la nueva (migraciones y /health).
previous_database() {
    echo "${DATABASE}_anterior"
}

# Deja en la carpeta solo los últimos BACKUPS_TO_KEEP respaldos (el nombre lleva la fecha).
prune_backups() {
    local dir="$1"
    find "$dir" -maxdepth 1 -name '*.dump' -print0 | sort -z | head -z -n "-${BACKUPS_TO_KEEP}" | xargs -0 -r rm -f --
}

# Termina con error si la base no es de un entorno local: nunca la de desarrollo, la de pruebas ni las del sistema.
guard_database() {
    case "${1:-}" in
        nexus | nexus_test | postgres | template0 | template1 | "")
            fail "la base «${1:-}» no es de un entorno local"
            ;;
    esac
}

# Las variables del contenedor, una por línea. El correo va siempre a Mailpit, diga lo que diga el .env.
container_env() {
    local port="$1" database="$2"
    printf '%s\n' \
        "DB_DATABASE=${database}" \
        "APP_URL=http://localhost:${port}" \
        "APP_DEBUG=false" \
        "SESSION_COOKIE=nexus_preview_${port}_session" \
        "REDIS_PREFIX=nexus-preview-${port}-database-" \
        "CACHE_PREFIX=nexus-preview-${port}-cache-" \
        "QUEUE_CONNECTION=database" \
        "SOLVER_URL=http://solver:8000" \
        "PHP_CLI_SERVER_WORKERS=4" \
        "MAIL_MAILER=smtp" \
        "MAIL_HOST=mailpit" \
        "MAIL_PORT=1025" \
        "MAIL_SCHEME=null" \
        "MAIL_URL=" \
        "DB_URL=" \
        "REDIS_URL=" \
        "REDIS_DB=0" \
        "REDIS_CACHE_DB=1"
}

# El comando del contenedor: worker y scheduler en ciclos que se reponen solos; el servidor en primer plano, así que
# si se cae, el contenedor termina y Docker lo reinicia (unless-stopped) con los tres procesos.
supervisor_command() {
    local port="$1"
    cat <<EOF
mkdir -p storage/logs
(while true; do php -d memory_limit=1G artisan queue:work database --queue=default,bulk --tries=3 --backoff=10 --timeout=1830 --max-time=3600 >> storage/logs/worker-${port}.log 2>&1; sleep 2; done) &
(while true; do php artisan schedule:work >> storage/logs/scheduler-${port}.log 2>&1; sleep 5; done) &
exec php artisan serve --host=0.0.0.0 --port=8000
EOF
}

# La carpeta principal del repo (la que monta el contenedor en /app), desde cualquier checkout.
require_root() {
    local common
    common="$(git -C "$SCRIPT_DIR" rev-parse --path-format=absolute --git-common-dir)" || fail "no es un checkout del repo"
    ROOT="$(dirname "$common")"
    cd "$ROOT"
}

compose() {
    COMPOSE_IGNORE_ORPHANS=1 docker compose "$@"
}

psql_admin() {
    compose exec -T postgres psql -U nexus -d postgres -v ON_ERROR_STOP=1 -tAc "$1"
}

# 0 si la base existe, 1 si no. Si Postgres no responde termina: «no sé» nunca cuenta como «no existe».
database_exists() {
    local found
    found="$(psql_admin "select 1 from pg_database where datname = '$1'")" || fail "no se pudo consultar Postgres; no se cambió nada"
    [[ "$found" == "1" ]]
}

container_exists() {
    docker container inspect "$CONTAINER" >/dev/null 2>&1
}

container_running() {
    [[ "$(docker container inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" == "true" ]]
}

require_worktree() {
    [[ -d "$WORKTREE" ]] || fail "el entorno ${ENVIRONMENT} no existe (${WORKTREE}); créalo con: entorno-local.sh crear ${ENVIRONMENT}"
    # Con la configuración en caché, Laravel no lee las variables del contenedor (base y correo forzados).
    [[ ! -f "${WORKTREE}/bootstrap/cache/config.php" ]] ||
        fail "${WORKTREE} tiene la configuración en caché; quítala con: docker compose exec -w /app/${WORKTREE} app php artisan config:clear"
}

state_file() {
    echo "${WORKTREE}/storage/app/entorno-local.state"
}

# Guarda clave=valor en el archivo de estado del entorno.
state_set() {
    local file
    file="$(state_file)"
    mkdir -p "$(dirname "$file")"
    touch "$file"
    grep -v "^$1=" "$file" > "${file}.tmp" || true
    echo "$1=$2" >> "${file}.tmp"
    mv "${file}.tmp" "$file"
}

# Crea el contenedor del entorno (lo reemplaza si ya existía) y lo deja con reinicio automático.
container_up() {
    local args=() ini="${WORKTREE}/storage/app/preview-${PORT}.ini" line
    while IFS= read -r line; do
        args+=(-e "$line")
    done < <(container_env "$PORT" "$DATABASE")
    [[ -f "$ini" ]] && args+=(-v "${ROOT}/${ini}:/usr/local/etc/php/conf.d/zz-preview.ini:ro")

    docker rm -f "$CONTAINER" >/dev/null 2>&1 || true
    compose run -d --no-deps --name "$CONTAINER" -p "127.0.0.1:${PORT}:8000" -w "$WORKDIR" "${args[@]}" \
        app sh -c "$(supervisor_command "$PORT")" >/dev/null
    docker update --restart unless-stopped "$CONTAINER" >/dev/null
}

container_down() {
    docker stop "$CONTAINER" >/dev/null 2>&1 || true
}

# Espera a que /health responda 200, hasta HEALTH_TIMEOUT segundos.
health_wait() {
    local waited=0
    until curl -fs -o /dev/null "http://127.0.0.1:${PORT}/health"; do
        ((waited += 3))
        ((waited < HEALTH_TIMEOUT)) || fail "${ENVIRONMENT} no respondió sano en ${HEALTH_TIMEOUT} s; revisa: docker logs ${CONTAINER}"
        sleep 3
    done
    say "${ENVIRONMENT} sano: http://localhost:${PORT}"
}

# Cuántos procesos del contenedor llevan `$1` en su línea de comando (el contenedor no tiene ps).
process_count() {
    docker exec "$CONTAINER" sh -c "for p in /proc/[0-9]*; do tr '\0' ' ' < \$p/cmdline 2>/dev/null; echo; done" 2>/dev/null |
        grep -c -- "^php .*$1" || true
}

# Corre Artisan con la configuración del entorno: dentro de su contenedor si está corriendo; si no, en uno de paso.
env_artisan() {
    if container_running; then
        docker exec "$CONTAINER" php artisan "$@" --no-interaction
        return
    fi
    local args=() line
    while IFS= read -r line; do
        args+=(-e "$line")
    done < <(container_env "$PORT" "$DATABASE")
    compose run --rm --no-deps -T -w "$WORKDIR" "${args[@]}" app php artisan "$@" --no-interaction
}

# Respalda la base del entorno en BACKUP_DIR (si existe) e imprime la ruta del respaldo.
backup_database() {
    database_exists "$DATABASE" || return 0
    mkdir -p "$BACKUP_DIR"
    local file="${BACKUP_DIR}/${DATABASE}-$(date +%Y%m%d-%H%M%S).dump" remote="/tmp/entorno-local-respaldo-${ENVIRONMENT}.dump"
    # Se escribe a un archivo dentro del contenedor (no a la salida estándar) para que lleve los desplazamientos de
    # datos que necesita `pg_restore -j` al restaurarlo.
    compose exec -T postgres pg_dump -U nexus --format=custom --compress=6 --file="$remote" -d "$DATABASE" >&2 &&
        compose exec -T postgres pg_restore --list "$remote" >/dev/null &&
        compose cp "postgres:${remote}" "${file}.parcial" >&2 ||
        { compose exec -T postgres rm -f "$remote" >/dev/null 2>&1; rm -f "${file}.parcial"; fail "no se pudo respaldar ${DATABASE}; no se cambió nada"; }
    compose exec -T postgres rm -f "$remote" >/dev/null 2>&1 || true
    mv "${file}.parcial" "$file"
    chmod 600 "$file" # docker cp conserva los permisos del contenedor, no el umask
    prune_backups "$BACKUP_DIR"
    echo "$file"
}

# El sh que borra, en la base `$2` de Valkey, solo las llaves con el prefijo del puerto `$1`. La lista va a un archivo
# para no callar un error del --scan, y se pasa a unlink separada por NUL (una llave puede llevar espacios).
valkey_clear_script() {
    local port="$1" db="$2" keys="/tmp/entorno-local-llaves-${1}-${2}"
    cat <<EOF
export REDISCLI_AUTH="\$REDIS_PASSWORD"
valkey-cli -n ${db} --scan --pattern 'nexus-preview-${port}-*' > ${keys} || exit 1
tr '\n' '\0' < ${keys} | xargs -0 -r -n 500 valkey-cli -n ${db} unlink > /dev/null || exit 1
rm -f ${keys}
EOF
}

# Borra en Valkey solo las llaves del entorno (sesiones y caché en las bases 0 y 1); las de los demás no se tocan.
valkey_clear() {
    local db
    for db in 0 1; do
        compose exec -T valkey sh -c "$(valkey_clear_script "$PORT" "$db")" || fail "no se pudo limpiar Valkey (base ${db}) de ${ENVIRONMENT}"
    done
}

# Reinicia el contenedor. Si no lo creó este script (sin reinicio automático), lo vuelve a crear.
container_restart() {
    if container_exists && [[ "$(docker container inspect -f '{{.HostConfig.RestartPolicy.Name}}' "$CONTAINER")" == "unless-stopped" ]]; then
        docker restart "$CONTAINER" >/dev/null
    else
        container_up
    fi
}

install_dependencies() {
    say "dependencias de PHP"
    compose exec -T -w "$WORKDIR" app composer install --no-interaction --no-progress
    say "assets"
    compose exec -T -w "$WORKDIR" vite npm ci --no-audit --no-fund
    compose exec -T -w "$WORKDIR" vite npx vite build
}

# Cómo volver si una actualización falló a la mitad: primero el código anterior y luego la base de antes de migrar.
recovery_hint() {
    local backup="$1" previous_ref="$2" confirm=""
    [[ "$ENVIRONMENT" == "pruebas" ]] && confirm=" --confirmar"
    echo "para volver a como estaba:"
    echo "  1. entorno-local.sh actualizar ${ENVIRONMENT} ${previous_ref}"
    echo "  2. entorno-local.sh restaurar ${ENVIRONMENT} ${backup}${confirm}"
}

cmd_crear() {
    local ref="${1:-$DEFAULT_REF}"
    [[ ! -e "$WORKTREE" ]] || fail "${ENVIRONMENT} ya existe (${WORKTREE}); para cambiar su versión usa: entorno-local.sh actualizar ${ENVIRONMENT}"
    guard_database "$DATABASE"
    git fetch -q origin
    git worktree add -q --detach "$WORKTREE" "$ref"
    cp .env "${WORKTREE}/.env"
    printf 'memory_limit=256M\n' > "${WORKTREE}/storage/app/preview-${PORT}.ini"
    install_dependencies
    database_exists "$DATABASE" || compose exec -T postgres createdb -U nexus "$DATABASE"
    state_set version "$(git -C "$WORKTREE" log -1 --format=%h)"
    say "${ENVIRONMENT} creado en $(git -C "$WORKTREE" log -1 --format='%h %s')"
    say "ahora: entorno-local.sh restaurar ${ENVIRONMENT} <respaldo de producción .dump>"
}

cmd_actualizar() {
    local ref="${1:-$DEFAULT_REF}" previous="" previous_ref
    require_worktree
    guard_database "$DATABASE"
    previous_ref="$(git -C "$WORKTREE" rev-parse --short HEAD)"
    git fetch -q origin
    git -C "$WORKTREE" checkout -q --detach "$ref"
    install_dependencies
    local pending
    pending="$(env_artisan migrate:status --pending 2>&1)" || fail "no se pudo leer el estado de las migraciones de ${DATABASE}: ${pending}"
    if grep -q Pending <<< "$pending"; then
        say "hay migraciones pendientes: respaldo previo"
        previous="$(backup_database)"
        if ! env_artisan migrate --force; then
            container_down
            echo "entorno-local: las migraciones fallaron y ${ENVIRONMENT} quedó detenido" >&2
            recovery_hint "$previous" "$previous_ref" >&2
            exit 1
        fi
    fi
    env_artisan view:clear
    container_restart
    health_wait
    state_set version "$(git -C "$WORKTREE" log -1 --format=%h)"
    say "${ENVIRONMENT} en $(git -C "$WORKTREE" log -1 --format='%h %s')"
}

# Pone la base restaurada en lugar de la del entorno; la de antes queda como <base>_anterior hasta que la nueva sirve.
swap_in_database() {
    local temp="$1" previous="$2"
    psql_admin "drop database if exists ${previous} with (force)" >/dev/null
    if database_exists "$DATABASE"; then
        psql_admin "alter database ${DATABASE} rename to ${previous}" >/dev/null
    fi
    psql_admin "alter database ${temp} rename to ${DATABASE}" >/dev/null
}

# Vuelve a poner la base de antes si la nueva no sirvió (migraciones o /health).
swap_back_database() {
    local previous="$1"
    database_exists "$previous" || return 0
    psql_admin "drop database if exists ${DATABASE} with (force)" >/dev/null
    psql_admin "alter database ${previous} rename to ${DATABASE}" >/dev/null
}

drop_previous_database() {
    psql_admin "drop database if exists $1 with (force)" >/dev/null
}

# Al salir antes de tiempo: borra el archivo copiado y la base temporal, y si ya se había intercambiado y la nueva no
# sirvió, regresa la de antes.
restore_cleanup() {
    local status=$?
    compose exec -T postgres rm -f "$RESTORE_REMOTE" >/dev/null 2>&1 || true
    if [[ -z "${RESTORE_SWAPPED:-}" ]]; then
        psql_admin "drop database if exists $(temp_database) with (force)" >/dev/null 2>&1 || true
    elif [[ -z "${RESTORE_DONE:-}" ]]; then
        container_down
        if swap_back_database "$(previous_database)"; then
            echo "entorno-local: se regresó la base de antes; ${ENVIRONMENT} quedó como estaba (detenido: entorno-local.sh iniciar ${ENVIRONMENT})" >&2
        else
            echo "entorno-local: no se pudo regresar la base de antes; el respaldo previo está en ${RESTORE_BACKUP:-ninguno}" >&2
        fi
    fi
    return "$status"
}

cmd_restaurar() {
    local file="$1" temp previous
    temp="$(temp_database)"
    previous="$(previous_database)"
    require_worktree
    guard_database "$DATABASE"
    guard_database "$temp"
    guard_database "$previous"

    RESTORE_REMOTE="/tmp/entorno-local-${ENVIRONMENT}.dump"
    RESTORE_SWAPPED=""
    RESTORE_DONE=""
    RESTORE_BACKUP=""
    trap restore_cleanup EXIT

    say "copiando $(basename "$file") al contenedor de Postgres"
    compose cp -L "$file" "postgres:${RESTORE_REMOTE}" >/dev/null
    compose exec -T postgres pg_restore --list "$RESTORE_REMOTE" >/dev/null ||
        fail "${file} no es un respaldo de pg_dump (formato custom); el entorno quedó como estaba"

    say "restaurando en ${temp} (tarda unos minutos)"
    psql_admin "drop database if exists ${temp} with (force)" >/dev/null
    compose exec -T postgres createdb -U nexus "$temp"
    compose exec -T postgres pg_restore -U nexus --no-owner --no-acl --exit-on-error -j 4 -d "$temp" "$RESTORE_REMOTE" ||
        fail "la restauración falló; ${ENVIRONMENT} quedó como estaba"

    say "neutralizando la copia (correo, avisos retenidos, colas y sesiones)"
    compose exec -T postgres psql -U nexus -d "$temp" --single-transaction -v ON_ERROR_STOP=1 -q \
        < "${SCRIPT_DIR}/entorno-local/neutralizar.sql" ||
        fail "no se pudo neutralizar la copia; ${ENVIRONMENT} quedó como estaba"

    say "respaldando la base actual de ${ENVIRONMENT}"
    RESTORE_BACKUP="$(backup_database)"

    say "poniendo la copia en lugar de ${DATABASE}"
    container_down
    RESTORE_SWAPPED=1
    swap_in_database "$temp" "$previous"

    say "migraciones del código de ${ENVIRONMENT}"
    env_artisan migrate --force || fail "las migraciones fallaron con el código de ${ENVIRONMENT}"
    valkey_clear
    container_restart
    health_wait
    RESTORE_DONE=1
    drop_previous_database "$previous"

    state_set restaurado_desde "$file"
    state_set restaurado_en "$(date '+%Y-%m-%d %H:%M %Z')"
    state_set respaldo_previo "${RESTORE_BACKUP:-ninguno}"
}

cmd_estado() {
    local environments=("$@") environment
    ((${#environments[@]})) || environments=(pruebas espejo)
    for environment in "${environments[@]}"; do
        env_load "$environment"
        echo "${ENVIRONMENT} (http://localhost:${PORT}, base ${DATABASE})"
        if [[ ! -d "$WORKTREE" ]]; then
            echo "  no existe; créalo con: entorno-local.sh crear ${ENVIRONMENT}"
            continue
        fi
        echo "  versión:    $(git -C "$WORKTREE" log -1 --format='%h %s')"
        if database_exists "$DATABASE"; then
            echo "  base:       $(psql_admin "select pg_size_pretty(pg_database_size('${DATABASE}'))")"
        else
            echo "  base:       no existe"
        fi
        [[ -f "$(state_file)" ]] && sed 's/^/  /' "$(state_file)"
        if container_running; then
            echo "  contenedor: corriendo (reinicio: $(docker container inspect -f '{{.HostConfig.RestartPolicy.Name}}' "$CONTAINER"))," \
                "worker $(process_count 'queue:work'), scheduler $(process_count 'schedule:work')"
            echo "  /health:    $(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:${PORT}/health" || true)"
        else
            echo "  contenedor: detenido"
        fi
    done
}

cmd_iniciar() {
    require_worktree
    if container_exists; then
        docker start "$CONTAINER" >/dev/null
    else
        container_up
    fi
    health_wait
}

cmd_detener() {
    container_down
    say "${ENVIRONMENT} detenido (no se reinicia solo hasta: entorno-local.sh iniciar ${ENVIRONMENT})"
}

main() {
    local command="${1:-}"
    (($# > 0)) && shift

    case "$command" in
        estado)
            require_root
            cmd_estado "$@"
            ;;
        restaurar)
            (($# >= 2 && $# <= 3)) || usage
            env_load "$1"
            local file="$2" confirmed=""
            [[ "${3:-}" == "--confirmar" ]] && confirmed=1
            [[ $# -eq 3 && -z "$confirmed" ]] && usage
            [[ "$ENVIRONMENT" != "pruebas" || -n "$confirmed" ]] ||
                fail "sin --confirmar no se restaura pruebas: 8095 lo comparten los agentes; avísales y repite con --confirmar"
            [[ -f "$file" && -r "$file" ]] || fail "no se puede leer ${file}"
            file="$(cd "$(dirname "$file")" && pwd)/$(basename "$file")"
            require_root
            cmd_restaurar "$file"
            ;;
        crear | actualizar)
            (($# >= 1 && $# <= 2)) || usage
            env_load "$1"
            require_root
            "cmd_${command}" "${2:-}"
            ;;
        iniciar | detener)
            (($# == 1)) || usage
            env_load "$1"
            require_root
            "cmd_${command}"
            ;;
        *)
            usage
            ;;
    esac
}

[[ -n "${ENTORNO_LOCAL_LIB:-}" ]] && return 0
main "$@"
