#!/bin/bash
# ============================================================
# AROMALUZ — Restauración / recuperación ante desastres
# Archivo: sql/07_restore.sh
# Uso:     ./07_restore.sh <archivo.sql.gz>     (ruta o nombre dentro de backups/)
#          RESTORE_USER=otro_admin ./07_restore.sh <archivo>   (por defecto: root)
#
# IMPORTANTE: restaurar NO se hace con backup_user (solo tiene SELECT).
# Se necesita una cuenta administradora; el script pide su contraseña y
# la guarda solo en un archivo temporal (permisos 600) que borra al terminar.
#
# Qué hace:
#   1. Valida el archivo y pide confirmación escrita.
#   2. Hace un respaldo de seguridad del estado actual (si la base existe).
#   3. Crea la base si no existe y carga el respaldo.
#   4. Si los usuarios de MySQL ya no existen (servidor nuevo), ejecuta 03_users_roles.sql.
#   5. Verifica tablas, vistas, triggers y procedimientos.
# ============================================================

set -uo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_DIR="$(dirname "$SCRIPT_DIR")"
BACKUP_DIR="$PROJECT_DIR/backups"
LOG_DIR="$BACKUP_DIR/logs"
LOG_FILE="$LOG_DIR/restore.log"
CNF_BACKUP="$PROJECT_DIR/config/mysql-backup.cnf"
DB_NAME="aromaluz"
ADMIN_USER="${RESTORE_USER:-root}"

# Objetos que debe tener la base completa
ESPERADAS_TABLAS=17; ESPERADAS_VISTAS=2; ESPERADOS_TRIGGERS=9; ESPERADOS_PROCS=9

mkdir -p "$LOG_DIR"
log() { echo "[$(date '+%Y-%m-%d %H:%M:%S')] [$1] ${*:2}" | tee -a "$LOG_FILE"; }

localizar() {
    local nombre="$1" c
    if command -v "$nombre" >/dev/null 2>&1; then command -v "$nombre"; return 0; fi
    for c in /c/laragon/bin/mysql/*/bin/"$nombre".exe /c/xampp/mysql/bin/"$nombre".exe /opt/lampp/bin/"$nombre"; do
        if [ -x "$c" ]; then echo "$c"; return 0; fi
    done
    return 1
}
MYSQL="$(localizar mysql)"         || { echo "ERROR: mysql no encontrado (agrégalo al PATH)." >&2; exit 1; }
MYSQLDUMP="$(localizar mysqldump)" || { echo "ERROR: mysqldump no encontrado." >&2; exit 1; }

# --- 1. Validaciones ---
if [ $# -ne 1 ]; then
    echo "Uso: $0 <archivo.sql.gz>"
    echo; echo "Respaldos disponibles:"
    ls -lh "$BACKUP_DIR"/*.sql.gz 2>/dev/null || echo "  (ninguno)"
    exit 1
fi

ARCHIVO="$1"
[ -f "$ARCHIVO" ] || ARCHIVO="$BACKUP_DIR/$1"
[ -f "$ARCHIVO" ] || { echo "ERROR: archivo no encontrado: $1" >&2; exit 1; }
gzip -t "$ARCHIVO" 2>/dev/null || { echo "ERROR: el archivo está corrupto (gzip -t falló)." >&2; exit 1; }

echo
echo "════════════════════════════════════════════════════════"
echo " ⚠  RESTAURACIÓN DE LA BASE DE DATOS"
echo "════════════════════════════════════════════════════════"
echo " Archivo : $ARCHIVO"
echo " Base    : $DB_NAME (localhost)"
echo " Esto REEMPLAZA los datos actuales por los del respaldo."
echo "════════════════════════════════════════════════════════"
read -r -p "Escribe RESTAURAR para continuar: " CONF
[ "$CONF" = "RESTAURAR" ] || { echo "Operación cancelada."; exit 0; }

# --- Credenciales de administrador en archivo temporal ---
read -r -s -p "Contraseña de '$ADMIN_USER' (Enter si no tiene): " ADMIN_PASS; echo
TMP_CNF="$(mktemp)"
chmod 600 "$TMP_CNF"
trap 'rm -f "$TMP_CNF"' EXIT
PW=${ADMIN_PASS//\\/\\\\}; PW=${PW//\"/\\\"}
printf '[client]\nuser=%s\npassword="%s"\nhost=localhost\n' "$ADMIN_USER" "$PW" > "$TMP_CNF"
unset ADMIN_PASS PW

sql() { "$MYSQL" --defaults-extra-file="$TMP_CNF" --default-character-set=utf8mb4 "$@"; }

sql -e "SELECT 1" >/dev/null 2>&1 || { log ERROR "No se pudo conectar como $ADMIN_USER (¿contraseña incorrecta?)."; exit 1; }

# --- 2. Respaldo de seguridad del estado actual ---
EXISTE=$(sql -N -e "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='$DB_NAME'")
if [ "$EXISTE" = "1" ] && [ -f "$CNF_BACKUP" ]; then
    PRE="$BACKUP_DIR/${DB_NAME}_prerestore_$(date '+%Y-%m-%d_%H-%M-%S').sql.gz"
    log INFO "Respaldo de seguridad previo: $(basename "$PRE")"
    if ! "$MYSQLDUMP" --defaults-extra-file="$CNF_BACKUP" --single-transaction --quick --no-tablespaces \
            --set-gtid-purged=OFF --routines --triggers --events "$DB_NAME" | gzip > "$PRE" \
       || [ ! -s "$PRE" ]; then
        log ERROR "No se pudo crear el respaldo de seguridad. Restauración cancelada."
        rm -f "$PRE"; exit 1
    fi
else
    PRE="(no había base previa)"
    log INFO "La base $DB_NAME no existe: se creará desde cero."
fi

# --- 3. Crear base (si falta) y cargar ---
sql -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci" \
    || { log ERROR "No se pudo crear la base."; exit 1; }

log INFO "Restaurando desde $(basename "$ARCHIVO")..."
INICIO=$(date +%s)
gzip -dc "$ARCHIVO" | sql "$DB_NAME"
if [ "${PIPESTATUS[1]}" -ne 0 ]; then
    log ERROR "Falló la carga. Respaldo previo conservado: $PRE"
    exit 1
fi
log INFO "Carga terminada en $(( $(date +%s) - INICIO ))s."

# --- 4. Usuarios de MySQL (viven fuera de la base: se pierden si el servidor es nuevo) ---
HAY_USERS=$(sql -N -e "SELECT COUNT(*) FROM mysql.user WHERE user IN ('trigger_runner','app_login','backup_user') AND host='localhost'")
if [ "${HAY_USERS:-0}" -lt 3 ]; then
    log WARN "Faltan usuarios de MySQL: se ejecuta 03_users_roles.sql"
    sql < "$SCRIPT_DIR/03_users_roles.sql" >/dev/null || log ERROR "03_users_roles.sql falló; ejecútalo a mano."
fi

# --- 5. Verificación ---
cuenta() { sql -N -e "$1"; }
T=$(cuenta "SELECT COUNT(*) FROM information_schema.TABLES   WHERE TABLE_SCHEMA='$DB_NAME' AND TABLE_TYPE='BASE TABLE'")
V=$(cuenta "SELECT COUNT(*) FROM information_schema.VIEWS    WHERE TABLE_SCHEMA='$DB_NAME'")
G=$(cuenta "SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='$DB_NAME'")
P=$(cuenta "SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='$DB_NAME'")

ok=1
chequeo() { # nombre, obtenido, esperado
    if [ "$2" -ge "$3" ]; then log INFO "  ✓ $1: $2 (esperado $3)"; else log WARN "  ✗ $1: $2 (esperado $3)"; ok=0; fi
}
chequeo "Tablas" "$T" $ESPERADAS_TABLAS
chequeo "Vistas" "$V" $ESPERADAS_VISTAS
chequeo "Triggers" "$G" $ESPERADOS_TRIGGERS
chequeo "Procedimientos" "$P" $ESPERADOS_PROCS

log INFO "Filas: ventas=$(cuenta "SELECT COUNT(*) FROM $DB_NAME.ventas") productos=$(cuenta "SELECT COUNT(*) FROM $DB_NAME.productos") usuarios=$(cuenta "SELECT COUNT(*) FROM $DB_NAME.usuarios")"

echo
if [ "$ok" -eq 1 ]; then echo "✓ Restauración completada y verificada"; else echo "⚠ Restauración terminada con advertencias (revisa $LOG_FILE)"; fi
echo "  Respaldo previo: $PRE"
[ "$ok" -eq 1 ]
