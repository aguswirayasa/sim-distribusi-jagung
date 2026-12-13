#!/usr/bin/env bash
#
# T7.2 Daily backup of SIM Distribusi Jagung: the MySQL database and the
# payment-proof files. Usage, by hand or from cron (see docs/DEPLOY.md,
# "Cadangan dan pemulihan"):
#
#   bash /srv/sim-distribusi-jagung/scripts/backup.sh
#
# Each run writes two files into BACKUP_DIR:
#   sim-distribusi-jagung_db_YYYY-MM-DD_HHMMSS.sql.gz      mysqldump, gzipped
#   sim-distribusi-jagung_bukti_YYYY-MM-DD_HHMMSS.tar.gz   storage/app/private/payment-proofs
# and then deletes backups older than KEEP_DAYS days. Old backups are only
# pruned after a successful run, so a failing dump never eats the good ones.
#
# Settings (environment variables, all optional):
#   APP_DIR      the app folder (default: the folder above this script)
#   BACKUP_DIR   where backups go (default: $HOME/backups/sim-distribusi-jagung);
#                keep it outside the web root
#   KEEP_DAYS    how many days of backups to keep (default: 14)
#   LOG_FILE     log file (default: $BACKUP_DIR/backup.log)
#
# Credentials: the database name, host, port and user come from APP_DIR/.env.
# The password comes from ~/.my.cnf (mode 600) when that file exists, else
# from DB_PASSWORD in .env, written to a temporary mode-600 option file. The
# password is never put on a command line (where `ps` shows it) or in this script.

set -euo pipefail
umask 077

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="${APP_DIR:-$(dirname "$SCRIPT_DIR")}"
BACKUP_DIR="${BACKUP_DIR:-$HOME/backups/sim-distribusi-jagung}"
KEEP_DAYS="${KEEP_DAYS:-14}"
LOG_FILE="${LOG_FILE:-$BACKUP_DIR/backup.log}"
PREFIX="sim-distribusi-jagung"

mkdir -p "$BACKUP_DIR"

log() {
    printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*" | tee -a "$LOG_FILE" >&2
}

FAILED_LOGGED=0
die() {
    log "GAGAL: $*"
    FAILED_LOGGED=1
    exit 1
}

TMP_FILES=()
cleanup() {
    local status=$?
    if [ "${#TMP_FILES[@]}" -gt 0 ]; then
        rm -f "${TMP_FILES[@]}"
    fi
    if [ "$status" -ne 0 ] && [ "$FAILED_LOGGED" -eq 0 ]; then
        log "GAGAL: cadangan tidak selesai (kode keluar $status). File yang belum lengkap sudah dihapus."
    fi
}
trap cleanup EXIT

[[ "$KEEP_DAYS" =~ ^[1-9][0-9]*$ ]] || die "KEEP_DAYS harus bilangan bulat positif, bukan '$KEEP_DAYS'."
[ -f "$APP_DIR/.env" ] || die "File $APP_DIR/.env tidak ditemukan. Atur APP_DIR ke folder aplikasi."
command -v mysqldump >/dev/null || die "mysqldump tidak ditemukan."

# One run at a time (a slow dump must not overlap the next cron run).
if command -v flock >/dev/null; then
    exec 9>"$BACKUP_DIR/.backup.lock"
    flock -n 9 || die "Cadangan lain masih berjalan."
fi

# Read KEY from .env without executing the file: strips surrounding quotes
# and a trailing comment on unquoted values.
env_value() {
    local line value
    line="$(grep -E "^[[:space:]]*$1[[:space:]]*=" "$APP_DIR/.env" | tail -n 1 || true)"
    value="${line#*=}"
    value="${value#"${value%%[![:space:]]*}"}"
    value="${value%"${value##*[![:space:]]}"}"
    if [[ "$value" == \"*\" ]]; then
        value="${value:1:${#value}-2}"
        value="${value//\\\"/\"}"
    elif [[ "$value" == \'*\' ]]; then
        value="${value:1:${#value}-2}"
    else
        value="${value%%[[:space:]]#*}"
    fi
    printf '%s' "$value"
}

DB_CONNECTION="$(env_value DB_CONNECTION)"
[ "${DB_CONNECTION:-mysql}" = "mysql" ] || [ "$DB_CONNECTION" = "mariadb" ] \
    || die "DB_CONNECTION=$DB_CONNECTION; skrip ini hanya untuk MySQL/MariaDB."
DB_DATABASE="$(env_value DB_DATABASE)"
[ -n "$DB_DATABASE" ] || die "DB_DATABASE kosong di $APP_DIR/.env."

# Option file for mysqldump. With ~/.my.cnf, mysqldump reads it by itself; we
# only add the database host/port/user from .env when .my.cnf lacks them.
MYCNF="$HOME/.my.cnf"
OPTS_FILE="$(mktemp "${TMPDIR:-/tmp}/backup-my.XXXXXX")"
TMP_FILES+=("$OPTS_FILE")

option_line() { # name value → name="value" with \ and " escaped; empty → skipped
    [ -n "$2" ] || return 0
    local v="${2//\\/\\\\}"
    v="${v//\"/\\\"}"
    printf '%s="%s"\n' "$1" "$v"
}

{
    echo "[client]"
    if [ -f "$MYCNF" ]; then
        perms="$(stat -c '%a' "$MYCNF" 2>/dev/null || stat -f '%Lp' "$MYCNF")"
        [ "$perms" = "600" ] || [ "$perms" = "400" ] \
            || die "$MYCNF harus bermode 600 (sekarang $perms). Jalankan: chmod 600 $MYCNF"
        grep -qE '^[[:space:]]*user[[:space:]]*=' "$MYCNF" || option_line user "$(env_value DB_USERNAME)"
        grep -qE '^[[:space:]]*host[[:space:]]*=' "$MYCNF" || option_line host "$(env_value DB_HOST)"
        grep -qE '^[[:space:]]*port[[:space:]]*=' "$MYCNF" || option_line port "$(env_value DB_PORT)"
        CRED_SOURCE="$MYCNF"
    else
        option_line user "$(env_value DB_USERNAME)"
        option_line password "$(env_value DB_PASSWORD)"
        option_line host "$(env_value DB_HOST)"
        option_line port "$(env_value DB_PORT)"
        CRED_SOURCE="$APP_DIR/.env"
    fi
} >"$OPTS_FILE"

STAMP="$(date '+%Y-%m-%d_%H%M%S')"
DUMP="$BACKUP_DIR/${PREFIX}_db_${STAMP}.sql.gz"
PROOFS="$BACKUP_DIR/${PREFIX}_bukti_${STAMP}.tar.gz"

log "Mulai cadangan database '$DB_DATABASE' (kredensial dari $CRED_SOURCE)."

# 1. Database. --defaults-extra-file must be the first option. With ~/.my.cnf
# present mysqldump reads it after this file, so .my.cnf values win.
TMP_FILES+=("$DUMP.part")
mysqldump --defaults-extra-file="$OPTS_FILE" \
    --single-transaction --routines --triggers --no-tablespaces \
    --default-character-set=utf8mb4 --hex-blob \
    "$DB_DATABASE" | gzip -9 >"$DUMP.part"

# Fail loudly on an empty or truncated dump, even if mysqldump exited 0.
gzip -t "$DUMP.part" || die "Arsip $DUMP rusak."
gzip -dc "$DUMP.part" | grep -q 'CREATE TABLE' || die "Hasil dump kosong: tidak ada CREATE TABLE."
gzip -dc "$DUMP.part" | tail -n 1 | grep -q 'Dump completed' || die "Hasil dump terpotong: penanda 'Dump completed' tidak ada."
mv "$DUMP.part" "$DUMP"
log "OK database: $DUMP ($(du -h "$DUMP" | cut -f1))."

# 2. Payment proofs (private disk). Without them a restore loses every proof.
PROOF_PARENT="$APP_DIR/storage/app/private"
if [ -d "$PROOF_PARENT/payment-proofs" ]; then
    TMP_FILES+=("$PROOFS.part")
    tar -czf "$PROOFS.part" -C "$PROOF_PARENT" payment-proofs
    tar -tzf "$PROOFS.part" >/dev/null || die "Arsip bukti $PROOFS rusak."
    mv "$PROOFS.part" "$PROOFS"
    log "OK bukti transfer: $PROOFS ($(tar -tzf "$PROOFS" | grep -vc '/$') file)."
else
    log "Lewati bukti transfer: folder $PROOF_PARENT/payment-proofs belum ada (belum ada bukti diunggah)."
fi

# 3. Keep KEEP_DAYS days. Only our own files, only in BACKUP_DIR itself.
deleted="$(find "$BACKUP_DIR" -maxdepth 1 -type f \
    \( -name "${PREFIX}_db_*.sql.gz" -o -name "${PREFIX}_bukti_*.tar.gz" \) \
    -mtime +"$((KEEP_DAYS - 1))" -print -delete | wc -l)"
log "Selesai. $deleted cadangan lebih tua dari $KEEP_DAYS hari dihapus."
