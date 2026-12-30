#!/usr/bin/env bash
# Smoke del stack de producción con despliegues sin caídas (ADR-0033, tarea 1.31). Levanta el stack completo con
# el deployer real, en un proyecto aparte, y recorre los escenarios del runbook con tráfico continuo por Caddy:
#
#   1 primer arranque desde una base vacía      5 paquete alterado (se rechaza)
#   2 despliegue sin caídas (cambio de color)   6 vuelta atrás sin caídas
#   3 versión rota (producción no cambia)       7 contracción: rollback negado y con --restore
#   4 .env sin una variable nueva (se rechaza)  8 reinicio del daemon de Docker (solo con --restart-daemon)
#   9 el agente despliega lo que llega a la carpeta de entrada (y solo el paquete más nuevo)
#  10 el agente con GitHub (contra una API falsa): toma el Deployment, publica el resultado y respeta la pausa
#
# Uso: prod-smoke.sh --bundle <nexus-<sha>.tar> [--project <nombre>] [--home <carpeta>] [--restart-daemon] [--keep]
#                    [--deployer-src <docker/deployer>]   (solo en local: monta ese código sobre la imagen del deployer)
# El paquete sale de nexus-bundle (docker/deployer/bin) con las imágenes ya construidas. En local, usa otro nombre
# de proyecto y deja libres los puertos 18080 y 18443; nunca toca el proyecto `nexus` de desarrollo.
set -Eeuo pipefail

bundle="" project=nexus-smoke home="" restart_daemon=0 keep=0 deployer_src=""
while [ $# -gt 0 ]; do
    case "$1" in
        --bundle) bundle=$(readlink -f "$2"); shift 2 ;;
        --project) project=$2; shift 2 ;;
        --home) home=$2; shift 2 ;;
        --restart-daemon) restart_daemon=1; shift ;;
        --keep) keep=1; shift ;;
        --deployer-src) deployer_src=$(readlink -f "$2"); shift 2 ;;
        *) echo "opción desconocida: $1" >&2; exit 2 ;;
    esac
done
[ -f "$bundle" ] || { echo "uso: prod-smoke.sh --bundle <paquete.tar>" >&2; exit 2; }
[ "$project" != nexus ] || { echo "el smoke nunca usa el proyecto «nexus»" >&2; exit 2; }

repo=$(cd "$(dirname "$0")/../.." && pwd)
smoke_dir="$repo/.github/scripts/smoke"
home=${home:-${RUNNER_TEMP:-/tmp}/$project}
home=$(mkdir -p "$home" && cd "$home" && pwd)
domain=nexus-smoke.test
https_port=18443
results=()
failures=0
started=$SECONDS

say() { printf '\n\033[1m== %s\033[0m\n' "$*"; }
pass() { results+=("ok    $1"); printf '   ok: %s\n' "$1"; }
fail() { results+=("FALLA $1"); printf '   FALLA: %s\n' "$1"; failures=$((failures + 1)); }

cleanup() {
    stop_traffic 2>/dev/null || true
    if [ "$keep" = 0 ]; then
        docker ps -aq --filter "label=com.docker.compose.project=$project" | xargs -r docker rm -f >/dev/null
        docker ps -aq --filter "name=^$project-deployer" | xargs -r docker rm -f >/dev/null
        docker volume ls -q --filter "label=com.docker.compose.project=$project" | xargs -r docker volume rm >/dev/null
        docker network ls -q --filter "label=com.docker.compose.project=$project" | xargs -r docker network rm >/dev/null
        rm_as_root "$home" 2>/dev/null || rm -rf -- "$home" 2>/dev/null || true
    fi
    printf '\nEscenarios del smoke (%ss):\n' "$((SECONDS - started))"
    printf '  %s\n' "${results[@]}"
}
trap cleanup EXIT

# El deployer solo ve $home (lo monta en la misma ruta): el paquete de entrada se copia ahí.
mkdir -p "$home/bundles"
cp "$bundle" "$bundle.sha256" "$home/bundles/"
bundle="$home/bundles/$(basename "$bundle")"

manifest() { tar --occurrence=1 -xOf "$bundle" manifest.json | jq -r "$1"; }

# El deployer corre como root: lo que deja en $home (paquetes archivados, respaldos) se borra con un contenedor.
rm_as_root() {
    docker run --rm -v "$home:$home" --entrypoint rm "$deployer_ref" -rf -- "$@"
}
sha_a=$(manifest .sha)
app_a=$(manifest .images.app.ref)
solver_ref=$(manifest .images.solver.ref)
deployer_ref=$(manifest .images.deployer.ref)

# --- Entorno: el .env sale de la plantilla de producción con secretos aleatorios -------------------------
mkdir -p "$home/inbox" "$home/backups" "$home/fotos"
secret() { head -c "${1:-24}" /dev/urandom | od -An -tx1 | tr -d ' \n'; }
cp "$repo/.env.production.example" "$home/.env"
set_env() {
    if grep -q "^$1=" "$home/.env"; then
        sed -i "s|^$1=.*|$1=$2|" "$home/.env"
    else
        printf '%s=%s\n' "$1" "$2" >>"$home/.env"
    fi
}
set_env APP_DOMAIN "$domain"
set_env ACME_EMAIL smoke@example.edu.mx
set_env APP_KEY "base64:$(head -c 32 /dev/urandom | base64)"
set_env DB_PASSWORD "$(secret)"
set_env REDIS_PASSWORD "$(secret)"
set_env SOLVER_TOKEN "$(secret 32)"
set_env ADMIN_INITIAL_PASSWORD "$(secret 12)"
set_env HEALTH_TOKEN "$(secret 24)"
set_env MAIL_MAILER log
set_env NEXUS_HOME "$home"
set_env DEPLOY_INBOX "$home/inbox"
set_env DEPLOY_POLL_SECONDS 3
set_env DEPLOY_HEALTH_TIMEOUT 90
set_env BACKUP_DIR "$home/backups"
set_env BACKUP_UID "$(id -u)"
set_env BACKUP_GID "$(id -g)"
set_env NEXUS_STUDENT_PHOTOS_DIR "$home/fotos"
set_env HTTP_PORT 18080
set_env HTTPS_PORT "$https_port"
set_env CADDY_GLOBAL_OPTIONS local_certs
chmod 600 "$home/.env"
health_token=$(sed -n 's/^HEALTH_TOKEN=//p' "$home/.env")

deployer_mounts=()
if [ -n "$deployer_src" ]; then
    deployer_mounts=(-v "$deployer_src/lib:/usr/local/lib/nexus-deploy:ro" -v "$deployer_src/bin/nexus-deploy:/usr/local/bin/nexus-deploy:ro")
fi
touch "$home/deployer.env"
chmod 600 "$home/deployer.env"
deployer() {
    docker run --rm --name "$project-deployer-run-$RANDOM" "${deployer_mounts[@]}" \
        -v /var/run/docker.sock:/var/run/docker.sock -v "$home:$home" \
        --env-file "$home/.env" --env-file "$home/deployer.env" -e NEXUS_HOME="$home" -e COMPOSE_PROJECT_NAME="$project" \
        "$deployer_ref" "$@"
}

# expect_code <código esperado> <descripción> -- <comando del deployer…>
expect_code() {
    local want=$1 what=$2 code=0
    shift 3
    deployer "$@" || code=$?
    if [ "$code" = "$want" ]; then pass "$what (código $code)"; else fail "$what: esperaba código $want, salió $code"; fi
}

public_health() {
    curl -sk --max-time 5 --resolve "$domain:$https_port:127.0.0.1" -H "X-Health-Token: $health_token" \
        "https://$domain:$https_port/health"
}

expect_release() {
    local want=$1 what=$2 body
    body=$(public_health || true)
    if [ "$(jq -r .release <<<"$body" 2>/dev/null)" = "$want" ] &&
        [[ "$(jq -r .status <<<"$body" 2>/dev/null)" =~ ^(ok|degraded)$ ]]; then
        pass "$what: atiende $want ($(jq -r .status <<<"$body"))"
    else
        fail "$what: esperaba $want, /health dijo: $(head -c 400 <<<"$body")"
    fi
}

# expect_asset <archivo de /build/assets> <descripción>: Caddy lo sirve (200).
expect_asset() {
    local code
    code=$(curl -sk -o /dev/null -w '%{http_code}' --resolve "$domain:$https_port:127.0.0.1" "https://$domain:$https_port/build/assets/$1")
    if [ "$code" = 200 ]; then pass "$2: /build/assets/$1 responde 200"; else fail "$2: /build/assets/$1 respondió $code"; fi
}

# expect_logged <ruta> <mensaje> <condición jq> <descripción>: la petición deja en los registros de la app una línea JSON
# entera con ese mensaje y el X-Request-Id de su respuesta. Octane lee el stderr de los workers: si interpreta las líneas
# o las parte, aquí no aparece ninguna aunque la página responda bien (ADR-0041).
expect_logged() {
    local path=$1 message=$2 condition=$3 what=$4 id color line="" tries
    id=$(curl -sk -D - -o /dev/null --max-time 10 --resolve "$domain:$https_port:127.0.0.1" "https://$domain:$https_port$path" |
        tr -d '\r' | sed -n 's/^x-request-id: *//Ip') || true
    if [ -z "$id" ]; then fail "$what: $path respondió sin X-Request-Id"; return 0; fi
    for tries in $(seq 1 10); do
        line=$(for color in blue green; do
            docker ps -q --filter "label=com.docker.compose.project=$project" --filter "label=com.docker.compose.service=app-$color" |
                xargs -r -n 1 docker logs 2>&1
        done | { grep -F "$id" || true; } | jq -Rc --arg id "$id" --arg message "$message" \
            "fromjson? | select(.message == \$message and .extra.request_id == \$id) | select($condition)" | sed -n 1p)
        [ -n "$line" ] && break
        sleep 1
    done
    if [ -n "$line" ]; then
        pass "$what: $path dejó «$message» con su X-Request-Id (${#line} bytes)"
    else
        fail "$what: $path no dejó «$message» con el id $id en $tries intentos"
    fi
}

# --- Tráfico continuo: /login, un asset de /build y /health cada ~100 ms --------------------------------
traffic_log="$home/traffic.log"
traffic_pid=""
start_traffic() {
    local asset
    # sed -n 1p lee toda la entrada: con `head`, pipefail cortaría el script por SIGPIPE.
    asset=$(curl -sk --resolve "$domain:$https_port:127.0.0.1" "https://$domain:$https_port/login" |
        { grep -o '/build/assets/[^"]*\.js' || true; } | sed -n 1p)
    : >"$traffic_log"
    (
        while true; do
            for path in /login "$asset" /health; do
                printf '%s %s\n' "$(curl -sk -o /dev/null --max-time 10 -w '%{http_code}' \
                    --resolve "$domain:$https_port:127.0.0.1" "https://$domain:$https_port$path")" "$path" >>"$traffic_log"
            done
            sleep 0.1
        done
    ) &
    traffic_pid=$!
}
stop_traffic() {
    [ -n "$traffic_pid" ] || return 0
    kill "$traffic_pid" 2>/dev/null || true
    wait "$traffic_pid" 2>/dev/null || true
    traffic_pid=""
}
# Toda respuesta 5xx o sin conexión (000) durante el escenario es una caída.
expect_no_downtime() {
    local what=$1 total bad
    stop_traffic
    total=$(wc -l <"$traffic_log")
    bad=$(grep -cvE '^(2|3)[0-9][0-9] ' "$traffic_log" || true)
    if [ "$total" -gt 20 ] && [ "$bad" = 0 ]; then
        pass "$what: $total peticiones sin ninguna falla"
    else
        fail "$what: $bad de $total peticiones fallaron ($(grep -vE '^(2|3)[0-9][0-9] ' "$traffic_log" | sort | uniq -c | sed -n 1,5p | tr '\n' ';'))"
    fi
}

# --- Variantes del release A, para tener versiones distintas sin reconstruir la app ---------------------
# variant <sha> <Dockerfile de smoke/> [carpeta del repo]: imagen FROM la app de A y su paquete en $home/bundles.
# Cada paquete pesa cientos de MB (trae todas las imágenes): se borra en cuanto se usa (drop).
variant() {
    local sha=$1 dockerfile=$2 repo_dir=${3:-$repo}
    docker build -q -t "${app_a%:*}:sha-$sha" --build-arg "BASE=$app_a" --build-arg "RELEASE=$sha" \
        -f "$smoke_dir/$dockerfile" "$smoke_dir" >/dev/null
    "$repo/docker/deployer/bin/nexus-bundle" --sha "$sha" --app "${app_a%:*}:sha-$sha" --solver "$solver_ref" \
        --deployer "$deployer_ref" --repo "$repo_dir" --out "$home/bundles" 2>/dev/null
    printf '%s\n' "$home/bundles/nexus-$sha.tar"
}
drop() {
    local file
    for file in "$@"; do rm -f -- "$file" "$file.sha256"; done
}

# =========================================================================================================
say "1. Primer arranque de $sha_a desde una base vacía"
expect_code 0 "bootstrap" -- deploy --bundle "$bundle"
docker exec "$(docker ps -q --filter "label=com.docker.compose.project=$project" --filter label=com.docker.compose.service=app-blue)" \
    php artisan db:seed --force --no-interaction >/dev/null && pass "db:seed" || fail "db:seed"
expect_release "$sha_a" "bootstrap"
expect_logged /login request.done '.context.status == 200 and .context.route == "login"' "registros de la app web"

say "2. Despliegue sin caídas de B"
bundle_b=$(variant smokeb000001 release.Dockerfile)
start_traffic
expect_code 0 "deploy B" -- deploy --bundle "$bundle_b"
expect_no_downtime "deploy B"
expect_release smokeb000001 "deploy B"
expect_asset smoke-smokeb000001.js "assets de B"
expect_logged /smoke/error request.done '.context.status == 500' "petición que falla"
expect_logged /smoke/error smoke-error '(.context.exception.trace | length) > 60' "excepción con traza larga"

say "3. Una versión que no arranca no toca producción"
bundle_broken=$(variant smokex000003 broken.Dockerfile)
start_traffic
expect_code 6 "versión rota" -- deploy --bundle "$bundle_broken"
drop "$bundle_broken"
expect_no_downtime "versión rota"
expect_release smokeb000001 "tras la versión rota"

say "4. Un release que pide una variable nueva no se despliega con el .env viejo"
env_repo="$home/repo-env"
mkdir -p "$env_repo" && tar -C "$repo" -cf - compose.yaml compose.prod.yaml docker .env.production.example | tar -C "$env_repo" -xf -
printf '\n# Variable nueva (smoke)\nNUEVA_VARIABLE=\n' >>"$env_repo/.env.production.example"
bundle_env=$(variant smokee000004 release.Dockerfile "$env_repo")
expect_code 5 ".env incompleto" -- deploy --bundle "$bundle_env"
drop "$bundle_env"
rm -rf -- "$env_repo"
expect_release smokeb000001 "tras el .env incompleto"

say "5. Un paquete alterado se rechaza"
cp "$bundle_b" "$home/bundles/nexus-smokeb000001-alterado.tar"
sed "s/nexus-smokeb000001.tar/nexus-smokeb000001-alterado.tar/" "$bundle_b.sha256" >"$home/bundles/nexus-smokeb000001-alterado.tar.sha256"
printf 'X' | dd of="$home/bundles/nexus-smokeb000001-alterado.tar" bs=1 seek=4096 conv=notrunc status=none
expect_code 4 "paquete alterado" -- deploy --bundle "$home/bundles/nexus-smokeb000001-alterado.tar"
drop "$home/bundles/nexus-smokeb000001-alterado.tar" "$bundle_b"

say "6. Vuelta atrás sin caídas"
start_traffic
expect_code 0 "rollback a A" -- rollback previous
expect_no_downtime "rollback a A"
expect_release "$sha_a" "rollback a A"
expect_asset smoke-smokeb000001.js "los assets de B siguen tras volver a A"

say "7. Contracción: volver atrás exige restaurar el respaldo"
bundle_c=$(variant smokec000007 expand.Dockerfile)
expect_code 0 "deploy C (crea una tabla)" -- deploy --bundle "$bundle_c"
drop "$bundle_c"
bundle_dx=$(variant smokedx00007 contract-broken.Dockerfile)
expect_code 6 "deploy de una contracción que no arranca" -- deploy --bundle "$bundle_dx"
drop "$bundle_dx"
expect_release smokec000007 "tras la contracción que no arrancó"
expect_code 7 "rollback a A tras una contracción aplicada por un despliegue fallido" -- rollback "$sha_a"
bundle_d=$(variant smoked000007 contract.Dockerfile)
expect_code 0 "deploy D (contracción)" -- deploy --bundle "$bundle_d"
drop "$bundle_d"
expect_code 7 "rollback a C sin --restore" -- rollback smokec000007
expect_release smoked000007 "tras el rollback negado"
expect_code 0 "rollback a C con --restore --yes" -- rollback smokec000007 --restore --yes
expect_release smokec000007 "rollback con restauración"

# wait_release <sha> <segundos>: espera a que Caddy atienda ese release.
wait_release() {
    local want=$1 deadline=$((SECONDS + $2))
    while [ "$SECONDS" -lt "$deadline" ]; do
        [ "$(public_health | jq -r .release 2>/dev/null)" = "$want" ] && return 0
        sleep 2
    done
    return 1
}

# eventually <segundos> <comando…>: reintenta el comando cada 2 s hasta que salga 0. El agente archiva el paquete y
# publica el resultado al terminar de limpiar, unos segundos después de que Caddy ya atiende el release nuevo.
eventually() {
    local deadline=$((SECONDS + $1))
    shift
    while [ "$SECONDS" -lt "$deadline" ]; do
        "$@" && return 0
        sleep 2
    done
    return 1
}

say "9. El agente despliega lo que llega a la carpeta de entrada"
bundle_i=$(variant smokei000009 release.Dockerfile)
mv "$bundle_i" "$home/inbox/nexus-smokei000009.tar.part"
mv "$home/inbox/nexus-smokei000009.tar.part" "$home/inbox/nexus-smokei000009.tar"
mv "$bundle_i.sha256" "$home/inbox/"
if wait_release smokei000009 300 && eventually 60 test -f "$home/inbox/hechos/nexus-smokei000009.tar"; then
    pass "carpeta de entrada: atiende smokei000009 y el paquete quedó en hechos/"
else
    fail "carpeta de entrada: no se desplegó smokei000009 ($(ls "$home/inbox" "$home/inbox/fallidos" 2>/dev/null | tr '\n' ' '))"
fi
bundle_j=$(variant smokej000009 release.Dockerfile)
sleep 1
bundle_k=$(variant smokek000009 release.Dockerfile)
rm_as_root "$home"/inbox/hechos/nexus-smokei000009.tar
mv "$bundle_j" "$bundle_j.sha256" "$bundle_k" "$bundle_k.sha256" "$home/inbox/"
if wait_release smokek000009 300 && eventually 60 test -f "$home/inbox/omitidos/nexus-smokej000009.tar"; then
    pass "dos paquetes a la vez: solo el más nuevo (smokek000009); el otro quedó en omitidos/"
else
    fail "dos paquetes a la vez: $(public_health | jq -r .release 2>/dev/null); omitidos: $(ls "$home/inbox/omitidos" 2>/dev/null | tr '\n' ' ')"
fi

rm_as_root "$home"/inbox/hechos/nexus-smokek000009.tar "$home"/inbox/omitidos/nexus-smokej000009.tar

say "10. El agente con GitHub (API falsa)"
# Tarball de la infraestructura como el de codeload (una carpeta de primer nivel) y la API falsa en la red del stack.
mkdir -p "$home/fixtures/nexus-smokef000010"
tar -C "$repo" -cf - compose.yaml compose.prod.yaml docker .env.production.example | tar -C "$home/fixtures/nexus-smokef000010" -xf -
tar -C "$home/fixtures" -czf "$home/fixtures/smokef000010.tar.gz" nexus-smokef000010
cp "$home/fixtures/smokef000010.tar.gz" "$home/fixtures/smokeg000010.tar.gz"
fake="$project-fake-github"
docker run -d --rm --name "$fake" --network "${project}_backend" -v "$smoke_dir/fake-github.php:/srv/fake-github.php:ro" \
    -v "$home/fixtures:/fixtures:ro" --entrypoint php "$app_a" -S 0.0.0.0:8080 /srv/fake-github.php >/dev/null
drop "$(variant smokef000010 release.Dockerfile)" "$(variant smokeg000010 release.Dockerfile)"
set_env DEPLOY_SOURCE github
# El token va en deployer.env, que solo lee el deployer. Las imágenes de las variantes son locales (por tag).
printf 'DEPLOY_GITHUB_TOKEN=smoke\nDEPLOY_GITHUB_API=http://%s:8080\nDEPLOY_GITHUB_CODELOAD=http://%s:8080\nDEPLOY_ALLOW_TAG_REFS=true\n' \
    "$fake" "$fake" >"$home/deployer.env"
deployer compose up -d --no-deps deployer >/dev/null 2>&1
fake_api() { docker exec "$fake" curl -fsS "$@"; }
payload() {
    jq -cn --arg sha "$1" --arg app "${app_a%:*}:sha-$1" --arg solver "$solver_ref" --arg deployer "$deployer_ref" \
        '{payload: {action: "deploy", sha: $sha, images: {app: $app, solver: $solver, deployer: $deployer}}}'
}
id_f=$(fake_api -X POST -d "$(payload smokef000010)" http://127.0.0.1:8080/_deployments | jq -r .id)
f_states() { fake_api "http://127.0.0.1:8080/repos/Erne1357/nexus/deployments/$id_f/statuses" | jq -r '[.[].state] | reverse | join(",")'; }
f_succeeded() { [ "$(f_states)" = "queued,in_progress,success" ]; }
if wait_release smokef000010 300; then
    if eventually 60 f_succeeded; then pass "GitHub: desplegó smokef000010 y publicó $(f_states)"; else fail "GitHub: estados $(f_states)"; fi
else
    fail "GitHub: no se desplegó smokef000010 ($(docker logs --tail 5 "$project-deployer-1" 2>&1 | tr '\n' ' '))"
fi
deployer pause "smoke" >/dev/null 2>&1
id_g=$(fake_api -X POST -d "$(payload smokeg000010)" http://127.0.0.1:8080/_deployments | jq -r .id)
sleep 12
state_g=$(fake_api "http://127.0.0.1:8080/repos/Erne1357/nexus/deployments/$id_g/statuses" | jq -r '.[0].state')
if [ "$state_g" = queued ]; then pass "GitHub con pausa: el Deployment sigue en cola"; else fail "GitHub con pausa: quedó en $state_g"; fi
deployer resume >/dev/null 2>&1
if wait_release smokeg000010 300; then pass "GitHub tras resume: atiende smokeg000010"; else fail "GitHub tras resume: no se desplegó smokeg000010"; fi
docker rm -f "$fake" >/dev/null 2>&1 || true
last_release=smokeg000010
# El agente termina (apaga el color viejo, registra el release) unos segundos después de que Caddy ya atiende el nuevo.
active_is() { [ "$(deployer status --json 2>/dev/null | jq -r .active_sha)" = "$1" ]; }
eventually 120 active_is "$last_release" || fail "el agente no registró $last_release como activo"

if [ "$restart_daemon" = 1 ]; then
    say "8. Reinicio del daemon de Docker"
    sudo systemctl restart docker
    sleep 20
    for _ in $(seq 1 30); do
        [[ "$(public_health | jq -r .status 2>/dev/null)" =~ ^(ok|degraded)$ ]] && break
        sleep 3
    done
    expect_release "$last_release" "tras reiniciar Docker"
    active=$(deployer status --json | jq -r .active_color)
    other=$([ "$active" = blue ] && echo green || echo blue)
    if [ -z "$(docker ps -q --filter "label=com.docker.compose.project=$project" --filter "label=com.docker.compose.service=app-$other")" ]; then
        pass "el color detenido (app-$other) sigue detenido"
    else
        fail "app-$other volvió a arrancar tras el reinicio"
    fi
fi

[ "$failures" = 0 ]
