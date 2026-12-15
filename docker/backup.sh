#!/usr/bin/env bash
# Nightly off-host backup of the portal: the database dump and data/storage, each encrypted to an age public
# key, pushed to a restic repository, then pruned to the retention below. See docker/README.md#backups.
#
# Reads from the environment (on the server: /etc/portal-backup.env, loaded by portal-backup.service):
#   BACKUP_AGE_RECIPIENT   age public key (age1...) the backups are encrypted to. Its private key stays off this host.
#   RESTIC_REPOSITORY      off-host restic repository, e.g. sftp:backup@host:/srv/restic/portal or s3:...
#   RESTIC_PASSWORD_FILE   (or RESTIC_PASSWORD) the restic repository password, plus any backend credentials
# Optional:
#   STACK_DIR              the compose stack directory holding data/storage (default: this script's directory)
#   BACKUP_DB_CONTAINER    the MySQL container (default: portal-db)
#   BACKUP_STAGING_DIR     where the encrypted files are written before upload (default: /var/lib/portal-backup)
#   BACKUP_KEEP_DAILY / BACKUP_KEEP_WEEKLY / BACKUP_KEEP_MONTHLY   retention (default: 7 / 4 / 6)
#   BACKUP_HEALTHCHECK_URL URL pinged after a successful run (a dead-man switch such as healthchecks.io)
set -euo pipefail
umask 077

log() { printf '%s %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*" >&2; }
die() { log "ERROR: $*"; exit 1; }

STACK_DIR="${STACK_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)}"
DB_CONTAINER="${BACKUP_DB_CONTAINER:-portal-db}"
STAGING_DIR="${BACKUP_STAGING_DIR:-/var/lib/portal-backup}/staging"
KEEP_DAILY="${BACKUP_KEEP_DAILY:-7}"
KEEP_WEEKLY="${BACKUP_KEEP_WEEKLY:-4}"
KEEP_MONTHLY="${BACKUP_KEEP_MONTHLY:-6}"

[[ -n "${BACKUP_AGE_RECIPIENT:-}" ]] || die "BACKUP_AGE_RECIPIENT is not set"
[[ -n "${RESTIC_REPOSITORY:-}" ]] || die "RESTIC_REPOSITORY is not set"
[[ -n "${RESTIC_PASSWORD:-}${RESTIC_PASSWORD_FILE:-}" ]] || die "RESTIC_PASSWORD_FILE (or RESTIC_PASSWORD) is not set"
for bin in docker age restic tar; do
    command -v "$bin" >/dev/null || die "$bin is not installed"
done
[[ -d "$STACK_DIR/data/storage" ]] || die "$STACK_DIR/data/storage does not exist (set STACK_DIR)"

# A fixed staging path keeps the snapshot paths stable from night to night. Only ciphertext is kept here, plus
# the last line of the dump (a "Dump completed" comment) to check it finished.
mkdir -p "$STAGING_DIR"
rm -f "$STAGING_DIR"/*
trap 'rm -f "$STAGING_DIR"/*' EXIT

db_file="$STAGING_DIR/portal-db.sql.age"
dump_tail="$STAGING_DIR/dump.tail"
storage_file="$STAGING_DIR/portal-storage.tar.gz.age"

log "Dumping the database from $DB_CONTAINER"
# The password stays inside the container: MYSQL_PWD keeps it off the mysqldump command line.
# shellcheck disable=SC2016 # expanded by the container's shell, not this one
docker exec "$DB_CONTAINER" sh -c \
    'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -u root --single-transaction --routines --triggers --events --no-tablespaces "$MYSQL_DATABASE"' \
    | awk -v tail="$dump_tail" '{ print } END { print > tail }' \
    | age -r "$BACKUP_AGE_RECIPIENT" -o "$db_file"
# mysqldump ends a full dump with this comment; its absence means the dump stopped short.
grep -q '^-- Dump completed' "$dump_tail" || die "the database dump is incomplete"

log "Archiving $STACK_DIR/data/storage"
# tutorial/ is left out, as in the manual backup this replaces.
tar -czf - --exclude=storage/tutorial -C "$STACK_DIR/data" storage \
    | age -r "$BACKUP_AGE_RECIPIENT" -o "$storage_file"

log "Pushing to $RESTIC_REPOSITORY"
rm -f "$dump_tail"
# The absolute path is what a restore finds under its --target (see docker/README.md#restoring).
restic backup --tag portal "$STAGING_DIR"

log "Applying retention: $KEEP_DAILY daily, $KEEP_WEEKLY weekly, $KEEP_MONTHLY monthly"
restic forget --tag portal --group-by host,tags \
    --keep-daily "$KEEP_DAILY" --keep-weekly "$KEEP_WEEKLY" --keep-monthly "$KEEP_MONTHLY" --prune

log "Backup complete"
if [[ -n "${BACKUP_HEALTHCHECK_URL:-}" ]]; then
    curl -fsS -m 15 --retry 3 -o /dev/null "$BACKUP_HEALTHCHECK_URL" || log "WARNING: the healthcheck ping failed"
fi
