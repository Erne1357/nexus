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

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BACKUPS_TO_KEEP=3
HEALTH_TIMEOUT=120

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
        "MAIL_SCHEME=null"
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
    docker compose "$@"
}

psql_admin() {
    compose exec -T postgres psql -U nexus -d postgres -v ON_ERROR_STOP=1 -tAc "$1"
}

database_exists() {
    [[ "$(psql_admin "select 1 from pg_database where datname = '$1'")" == "1" ]]
}

container_exists() {
    docker container inspect "$CONTAINER" >/dev/null 2>&1
}

container_running() {
    [[ "$(docker container inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" == "true" ]]
}

require_worktree() {
    [[ -d "$WORKTREE" ]] || fail "el entorno ${ENVIRONMENT} no existe (${WORKTREE}); créalo con: entorno-local.sh crear ${ENVIRONMENT}"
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
    until curl -fsS -o /dev/null "http://127.0.0.1:${PORT}/health"; do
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
            require_root
            cmd_restaurar "$file"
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
