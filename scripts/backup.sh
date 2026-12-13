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
ENV_FILE="$APP_DIR/.env"

# The value part of a .env line (everything after "="), read the way the app's
# dotenv parser (vlucas/phpdotenv) reads it, without executing the file:
#   "double quoted"  up to the closing unescaped quote; \" and \\ are escapes;
#                    anything after the closing quote (a # comment) is dropped
#   'single quoted'  up to the next single quote, no escapes
#   unquoted         up to the first # (with or without a space before it),
#                    surrounding spaces trimmed
# Returns 1 on an unterminated quote (phpdotenv refuses such a file too).
parse_env_value() {
    local raw="$1" quote out="" ch next i
    raw="${raw#"${raw%%[![:space:]]*}"}"
    quote="${raw:0:1}"
    if [ "$quote" = '"' ] || [ "$quote" = "'" ]; then
        for ((i = 1; i < ${#raw}; i++)); do
            ch="${raw:i:1}"
            next="${raw:i+1:1}"
            if [ "$quote" = '"' ] && [ "$ch" = "\\" ] && { [ "$next" = '"' ] || [ "$next" = "\\" ]; }; then
                out+="$next"
                i=$((i + 1))
            elif [ "$ch" = "$quote" ]; then
                printf '%s' "$out"
                return 0
            else
                out+="$ch"
            fi
        done
        return 1
    fi
    raw="${raw%%#*}"
    raw="${raw%"${raw##*[![:space:]]}"}"
    printf '%s' "$raw"
}

# KEY's value from ENV_FILE; the last line for a key wins, as in phpdotenv.
env_value() {
    local line
    line="$(grep -E "^[[:space:]]*(export[[:space:]]+)?$1[[:space:]]*=" "$ENV_FILE" | tail -n 1 || true)"
    [ -n "$line" ] || return 0
    parse_env_value "${line#*=}"
}

# `backup.sh --self-test` checks the parser against values phpdotenv returns
# for the same lines (CI runs it). It touches no database and no files.
if [ "${1:-}" = "--self-test" ]; then
    failures=0
    check() { # raw expected [status]
        local got status=0
        got="$(parse_env_value "$1")" || status=$?
        if [ "$got" != "$2" ] || [ "$status" != "${3:-0}" ]; then
            printf 'FAIL  %-26s expected [%s] (status %s), got [%s] (status %s)\n' "$1" "$2" "${3:-0}" "$got" "$status"
            failures=$((failures + 1))
        else
            printf 'ok    %-26s -> [%s]\n' "$1" "$got"
        fi
    }
    check '"p a#ss" # c' 'p a#ss'
    check "'x' # c" 'x'
    check 'plain#notcomment' 'plain'
    check 'plain # comment' 'plain'
    check '"with \" quote"' 'with " quote'
    check '"back\\slash"' 'back\slash'
    check '"a#b"#c' 'a#b'
    check "'a\\b' # single quotes keep backslashes" 'a\b'
    check '"app-pass" # comment' 'app-pass'
    check '  spaced  ' 'spaced'
    check '' ''
    check '""' ''
    check '"unterminated' '' 1

    ENV_FILE="$(mktemp "${TMPDIR:-/tmp}/backup-selftest.XXXXXX")"
    printf 'DB_PASSWORD=first\nDB_PASSWORD="second" # wins\nexport DB_HOST=127.0.0.1\nDB_EMPTY=\n' >"$ENV_FILE"
    for pair in 'DB_PASSWORD=second' 'DB_HOST=127.0.0.1' 'DB_EMPTY=' 'DB_MISSING='; do
        got="$(env_value "${pair%%=*}")"
        if [ "$got" = "${pair#*=}" ]; then
            printf 'ok    env_value %-16s -> [%s]\n' "${pair%%=*}" "$got"
        else
            printf 'FAIL  env_value %-16s expected [%s], got [%s]\n' "${pair%%=*}" "${pair#*=}" "$got"
            failures=$((failures + 1))
        fi
    done
    rm -f "$ENV_FILE"

    [ "$failures" -eq 0 ] && echo "self-test passed" && exit 0
    echo "self-test FAILED ($failures)"
    exit 1
fi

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
command -v mysqldump >/dev/null || die "mysqldump tidak ditemukan."

# One run at a time (a slow dump must not overlap the next cron run).
if command -v flock >/dev/null; then
    exec 9>"$BACKUP_DIR/.backup.lock"
    flock -n 9 || die "Cadangan lain masih berjalan."
fi

[ -f "$ENV_FILE" ] || die "File $ENV_FILE tidak ditemukan. Atur APP_DIR ke folder aplikasi."
read_env() { # VAR KEY: assign, or stop loudly on an unterminated quote
    local value
    value="$(env_value "$2")" || die "Nilai $2 di $ENV_FILE tidak bisa dibaca: tanda kutip tidak ditutup."
    printf -v "$1" '%s' "$value"
}
read_env DB_CONNECTION DB_CONNECTION
read_env DB_DATABASE DB_DATABASE
read_env DB_USERNAME DB_USERNAME
read_env DB_PASSWORD DB_PASSWORD
read_env DB_HOST DB_HOST
read_env DB_PORT DB_PORT
[ "${DB_CONNECTION:-mysql}" = "mysql" ] || [ "$DB_CONNECTION" = "mariadb" ] \
    || die "DB_CONNECTION=$DB_CONNECTION; skrip ini hanya untuk MySQL/MariaDB."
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
        grep -qE '^[[:space:]]*user[[:space:]]*=' "$MYCNF" || option_line user "$DB_USERNAME"
        grep -qE '^[[:space:]]*host[[:space:]]*=' "$MYCNF" || option_line host "$DB_HOST"
        grep -qE '^[[:space:]]*port[[:space:]]*=' "$MYCNF" || option_line port "$DB_PORT"
        CRED_SOURCE="$MYCNF"
    else
        option_line user "$DB_USERNAME"
        option_line password "$DB_PASSWORD"
        option_line host "$DB_HOST"
        option_line port "$DB_PORT"
        CRED_SOURCE="$ENV_FILE"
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
