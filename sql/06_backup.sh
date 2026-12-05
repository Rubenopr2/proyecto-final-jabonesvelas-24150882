#!/bin/bash
# ============================================================
# AROMALUZ — Respaldo automatizado
# Archivo: sql/06_backup.sh
# Uso:     ./06_backup.sh [full|schema|data]      (por defecto: full)
#          RETENCION_DIAS=60 ./06_backup.sh       (por defecto: 30)
# Salida:  backups/aromaluz_<tipo>_<fecha>.sql.gz  +  backups/logs/backup.log
# Última línea (para quien lo invoque): OK|archivo|KB|segundos
# Requiere: mysqldump, gzip y config/mysql-backup.cnf (backup_user).
# En Windows/Laragon ejecútalo con Git Bash o la terminal de Laragon.
# ============================================================

# pipefail: si mysqldump falla dentro de "mysqldump | gzip", el script lo detecta
set -uo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"
BACKUP_DIR="$PROJECT_DIR/backups"
CNF_FILE="$PROJECT_DIR/config/mysql-backup.cnf"
LOG_DIR="$BACKUP_DIR/logs"
LOG_FILE="$LOG_DIR/backup.log"

DB_NAME="aromaluz"
RETENCION_DIAS="${RETENCION_DIAS:-30}"
TIPO="${1:-full}"

mkdir -p "$BACKUP_DIR" "$LOG_DIR"

log() {
    local nivel="$1"; shift
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] [$nivel] $*" | tee -a "$LOG_FILE"
}

# Localiza un binario en el PATH o en rutas típicas de Laragon / XAMPP
localizar() {
    local nombre="$1" c
    if command -v "$nombre" >/dev/null 2>&1; then command -v "$nombre"; return 0; fi
    for c in /c/laragon/bin/mysql/*/bin/"$nombre".exe /c/xampp/mysql/bin/"$nombre".exe /opt/lampp/bin/"$nombre"; do
        if [ -x "$c" ]; then echo "$c"; return 0; fi
    done
    return 1
}

MYSQLDUMP="$(localizar mysqldump)" || { log ERROR "mysqldump no encontrado (agrégalo al PATH)."; exit 1; }
MYSQL="$(localizar mysql)"         || { log ERROR "mysql no encontrado (agrégalo al PATH)."; exit 1; }

case "$TIPO" in
    full)   OPCIONES=(--routines --triggers --events) ;;
    schema) OPCIONES=(--no-data --routines --triggers --events) ;;
    data)   OPCIONES=(--no-create-info) ;;
    *)      echo "ERROR: tipo '$TIPO' inválido. Usa: full | schema | data" >&2; exit 1 ;;
esac

ARCHIVO=""; TMP=""
# Si algo falla, no dejar archivos a medias
trap 'log ERROR "Falló en la línea $LINENO. Respaldo abortado."; [ -n "$TMP" ] && rm -f "$TMP"; exit 1' ERR

# --- Verificaciones previas ---
[ -f "$CNF_FILE" ] || { log ERROR "No se encontró $CNF_FILE"; exit 1; }

if ! "$MYSQL" --defaults-extra-file="$CNF_FILE" -e "USE $DB_NAME" 2>/dev/null; then
    log ERROR "No se puede conectar con backup_user o la base $DB_NAME no existe."
    exit 1
fi

ESPACIO_KB=$(df -k "$BACKUP_DIR" | awk 'NR==2 {print $4}')
if [ "${ESPACIO_KB:-0}" -lt 512000 ]; then
    log WARN "Poco espacio libre: $(( ESPACIO_KB / 1024 )) MB"
fi

# --- Respaldo ---
TIMESTAMP=$(date '+%Y-%m-%d_%H-%M-%S')
ARCHIVO="$BACKUP_DIR/${DB_NAME}_${TIPO}_${TIMESTAMP}.sql.gz"
TMP="$ARCHIVO.tmp"

log INFO "=== Respaldo tipo '$TIPO' ==="
INICIO=$(date +%s)

# --single-transaction : copia consistente de InnoDB sin bloquear las ventas
# --quick              : no carga tablas enteras en memoria
# --no-tablespaces     : backup_user no tiene el privilegio global PROCESS
# --set-gtid-purged=OFF: el dump no incluye datos de replicación
"$MYSQLDUMP" \
    --defaults-extra-file="$CNF_FILE" \
    --single-transaction --quick --hex-blob \
    --no-tablespaces --set-gtid-purged=OFF \
    --default-character-set=utf8mb4 \
    "${OPCIONES[@]}" \
    "$DB_NAME" | gzip > "$TMP"

# --- Verificación del archivo ---
TAMANO_BYTES=$(wc -c < "$TMP" | tr -d ' ')
if [ "$TAMANO_BYTES" -lt 1024 ]; then
    log ERROR "El respaldo pesa solo $TAMANO_BYTES bytes: algo salió mal."
    rm -f "$TMP"; exit 1
fi
gzip -t "$TMP" || { log ERROR "El .gz está corrupto."; rm -f "$TMP"; exit 1; }

# El dump completo debe traer triggers y procedimientos (si no, se perdería la lógica del negocio)
if [ "$TIPO" != "data" ]; then
    CONTENIDO=$(gzip -dc "$TMP")
    for objeto in "CREATE TABLE \`ventas\`" "tr_detalle_ventas_descontar" "sp_registrar_venta"; do
        if ! grep -q "$objeto" <<< "$CONTENIDO"; then
            log ERROR "El respaldo no contiene '$objeto'. Revisa los privilegios de backup_user."
            rm -f "$TMP"; exit 1
        fi
    done
fi

mv "$TMP" "$ARCHIVO"; TMP=""
DURACION=$(( $(date +%s) - INICIO ))
TAMANO_KB=$(( TAMANO_BYTES / 1024 ))
log INFO "Respaldo verificado: $(basename "$ARCHIVO") (${TAMANO_KB} KB, ${DURACION}s)"

# --- Retención: borrar respaldos antiguos ---
VIEJOS=$(find "$BACKUP_DIR" -maxdepth 1 -name "${DB_NAME}_*.sql.gz" -type f -mtime +"$RETENCION_DIAS" | wc -l | tr -d ' ')
find "$BACKUP_DIR" -maxdepth 1 -name "${DB_NAME}_*.sql.gz" -type f -mtime +"$RETENCION_DIAS" -delete
log INFO "Retención ${RETENCION_DIAS} días: $VIEJOS respaldos antiguos eliminados."
log INFO "Respaldos disponibles: $(find "$BACKUP_DIR" -maxdepth 1 -name "${DB_NAME}_*.sql.gz" -type f | wc -l | tr -d ' ')"

echo "OK|$ARCHIVO|$TAMANO_KB|$DURACION"
exit 0
