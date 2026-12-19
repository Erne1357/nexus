# shellcheck shell=bash
# Paquetes de datos en el servidor (ADR-0042; guía en docs/operacion/datos-produccion.md): «nexus datos aplicar» respalda,
# ensaya, pregunta y aplica un paquete YAML con `php artisan data:apply` en el color activo, y lo borra al terminar;
# «nexus datos historial» lista las últimas corridas de `data_package_runs`.

DATA_DIR=${NEXUS_DATA_DIR:-$NEXUS_HOME/datos}
DATA_CONFIRM_SECONDS=${NEXUS_DATA_CONFIRM_SECONDS:-300}
readonly DATA_TARGET_DIR=storage/app/imports/paquetes
DATA_COPY=()

# datos aplicar <archivo> [--usuario <username>]
# El archivo se copia antes con scp a $DATA_DIR (por omisión /opt/nexus/datos). Toma el candado del deployer para que un
# despliegue no cambie de color a la mitad, lo suelta mientras espera la confirmación (hasta $DATA_CONFIRM_SECONDS) y lo
# vuelve a tomar para aplicar; si en ese rato cambió el release o el color, se detiene sin aplicar.
data_apply() {
    local name="" user="" sha color file target answer status
    while [ $# -gt 0 ]; do
        case "$1" in
            --usuario) user=${2:?falta el usuario}; shift 2 ;;
            -*) usage; exit "$E_USAGE" ;;
            *) [ -z "$name" ] || { usage; exit "$E_USAGE"; }; name=$1; shift ;;
        esac
    done
    [ -n "$name" ] || { usage; exit "$E_USAGE"; }
    name=$(basename -- "$name")
    case "$name" in
        *.yaml | *.yml) ;;
        *) die "$E_USAGE" "el paquete debe ser un archivo .yaml o .yml" ;;
    esac
    file="$DATA_DIR/$name"
    [ -f "$file" ] || die "$E_USAGE" "no está $file: cópialo antes al servidor (scp <paquete> <servidor>:$DATA_DIR/)"

    state_init
    take_lock
    sha=$(state_get ACTIVE_SHA)
    color=$(state_get ACTIVE_COLOR)
    [ -n "$sha" ] && [ -n "$color" ] || die "$E_USAGE" "no hay ningún release activo"
    target="$DATA_TARGET_DIR/$name"

    log "1/5 respaldo manual antes del paquete (backup.sh run)"
    compose "$sha" exec -T backup sh /opt/backup/backup.sh run || die "$E_DATA" "el respaldo falló; no se aplicó nada"

    # El paquete lleva datos personales: la copia del contenedor se borra pase lo que pase, también si la copia se corta.
    DATA_COPY=("$sha" "$color" "$target")
    trap data_forget_copy EXIT

    log "2/5 copiando $name a app-$color:$target"
    compose "$sha" exec -T "app-$color" sh -c 'mkdir -p "$(dirname "$1")" && cat > "$1"' sh "$target" <"$file" ||
        die "$E_DATA" "no pude copiar el paquete al contenedor"

    local -a apply=(php artisan data:apply "$target" --no-interaction)
    [ -z "$user" ] || apply+=("--user=$user")

    log "3/5 simulacro"
    if ! compose "$sha" exec -T "app-$color" "${apply[@]}" --dry-run; then
        log "el simulacro falló: no se aplicó nada; el paquete sigue en $file para corregirlo"
        exit 1
    fi

    # Mientras la persona lee el simulacro, un despliegue puede seguir: se suelta el candado y se revisa al volver.
    flock -u 9
    printf '¿Aplicar el paquete %s de verdad? [s/N] ' "$name" >&2
    answer=""
    read -r -t "$DATA_CONFIRM_SECONDS" answer || true
    case "$answer" in
        s | S) ;;
        *)
            log "no se aplicó nada; el paquete sigue en $file (bórralo si ya no lo necesitas)"
            exit 0
            ;;
    esac
    take_lock
    if [ "$(state_get ACTIVE_SHA)" != "$sha" ] || [ "$(state_get ACTIVE_COLOR)" != "$color" ]; then
        die "$E_DATA" "el release activo cambió mientras esperabas la confirmación; no se aplicó nada: vuelve a correr «nexus datos aplicar $name»"
    fi

    log "4/5 aplicando"
    status=0
    compose "$sha" exec -T "app-$color" "${apply[@]}" || status=$?

    if [ "$status" = 0 ]; then
        log "5/5 borrando el paquete del servidor; su huella queda en la bitácora (nexus datos historial)"
        rm -f -- "$file"
    else
        log "data:apply salió con $status: revisa «nexus datos historial» para saber si la corrida quedó aplicada o fallida; el paquete sigue en $file"
    fi
    exit "$status"
}

# La copia del paquete en el contenedor (DATA_COPY: sha, color y ruta), al salir de «datos aplicar».
data_forget_copy() {
    [ "${#DATA_COPY[@]}" = 3 ] || return 0
    compose "${DATA_COPY[0]}" exec -T "app-${DATA_COPY[1]}" rm -f -- "${DATA_COPY[2]}" >/dev/null 2>&1 ||
        log "aviso: no pude borrar ${DATA_COPY[2]} de app-${DATA_COPY[1]}; bórralo a mano"
}

# datos historial: las últimas 20 corridas (fecha, archivo, modo, estado, usuario), desde el servicio de respaldos.
data_history() {
    local sha
    state_init
    sha=$(state_get ACTIVE_SHA)
    [ -n "$sha" ] || die "$E_USAGE" "no hay ningún release activo"
    compose "$sha" exec -T backup psql -X -P pager=off -v ON_ERROR_STOP=1 -c "
        select to_char(r.started_at at time zone 'America/Ciudad_Juarez', 'YYYY-MM-DD HH24:MI') as fecha,
               r.file_name as archivo,
               case when r.dry_run then 'simulacro' else 'real' end as modo,
               r.status as estado,
               u.username as usuario,
               r.failed_index as falla_en
          from data_package_runs r
          left join users u on u.id = r.user_id
         order by r.started_at desc
         limit 20"
}

cmd_data() {
    local sub=${1:-}
    [ $# -gt 0 ] && shift
    case "$sub" in
        aplicar) data_apply "$@" ;;
        historial) data_history ;;
        *) usage; exit "$E_USAGE" ;;
    esac
}
