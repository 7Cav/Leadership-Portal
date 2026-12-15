#!/usr/bin/env bash
# Deploy a release tag to the production stack. The deploy key's forced command on the host, so the
# release workflow (.github/workflows/build_and_push.yml) can deploy and nothing else.
#
# The ssh command string is the bare tag, which sshd hands over in SSH_ORIGINAL_COMMAND. Run by hand,
# the tag is the first argument: ./deploy.sh 1.4.0
#
# Steps, each one fatal on failure:
#   1. check the tag is bare semver
#   2. dump the database to $BACKUP_DIR/pre-deploy-<tag>-<timestamp>.sql
#   3. prune old pre-deploy dumps, keeping the newest $KEEP_DUMPS
#   4. pull the new image and write IMAGE_TAG to .env
#   5. run the migrations with the one-off `migrate` service
#   6. recreate with `up -d --wait`
#
# A rollback redeploys an older image but cannot undo a migration. The dump from step 2 is the way back.
#
# Install: docker/README.md, "Updating".

set -euo pipefail
umask 077

# The stack directory holds docker-compose.yml and .env. By default it is the directory this script sits in.
STACK_DIR="${STACK_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)}"
BACKUP_DIR="${BACKUP_DIR:-$STACK_DIR/../portal-backups}"
# Counted across all tags, and every attempt dumps again. Ten retries of one release prune the last dump
# from before its migrations, so raise this before retrying a release over and over.
KEEP_DUMPS="${KEEP_DUMPS:-10}"

log() { printf 'deploy: %s\n' "$*"; }
fail() { printf 'deploy: %s\n' "$*" >&2; exit 1; }

tag="${SSH_ORIGINAL_COMMAND:-${1:-}}"
[[ "$tag" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || fail "refusing '$tag': not a bare semver tag"
[[ "$KEEP_DUMPS" =~ ^[1-9][0-9]*$ ]] || fail "KEEP_DUMPS must be a positive number"

cd "$STACK_DIR"
[[ -f .env ]] || fail "no .env in $STACK_DIR"
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

# --- Dump the database ------------------------------------------------------------------------------------
# Written under a .partial name and renamed only once mysqldump succeeds, so a failed dump never passes
# for a good one and never counts toward the dumps kept.
dump="$BACKUP_DIR/pre-deploy-$tag-$(date -u +%Y%m%dT%H%M%SZ).sql"
log "dumping the database to $(basename "$dump")"
# Also covers an ssh session killed mid-dump, which would otherwise leave the partial file behind.
trap 'rm -f "$dump.partial"' EXIT
if ! docker compose exec -T mysql sh -c \
    'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -u root --single-transaction "$MYSQL_DATABASE"' \
    > "$dump.partial"; then
    fail "database dump failed (is portal-db running?), deploy aborted"
fi
# mysqldump ends a complete dump with this line. Without it the dump stopped early.
if ! tail -n 1 "$dump.partial" | grep -q '^-- Dump completed'; then
    fail "database dump is incomplete, deploy aborted"
fi
mv "$dump.partial" "$dump"
trap - EXIT
log "dump written: $(basename "$dump") ($(wc -c < "$dump" | tr -d ' ') bytes)"

# --- Prune old dumps --------------------------------------------------------------------------------------
# Newest first by modification time. The names hold only the semver tag and a timestamp, so ls is safe.
# shellcheck disable=SC2012
ls -1t "$BACKUP_DIR"/pre-deploy-*.sql | tail -n +"$((KEEP_DUMPS + 1))" | while read -r old; do
    rm -f -- "$old"
    log "pruned $(basename "$old")"
done

# --- Pull and switch the tag ---------------------------------------------------------------------------------------
# Pulled before .env changes, so a tag the registry lacks leaves .env naming the release that is running.
# The shell's IMAGE_TAG overrides the one in .env for this one command.
IMAGE_TAG="$tag" docker compose pull

# Rewritten in place, so the other lines and their order stay as the operator left them.
awk -v tag="$tag" '
    /^IMAGE_TAG=/ { print "IMAGE_TAG=" tag; found = 1; next }
    { print }
    END { if (!found) print "IMAGE_TAG=" tag }
' .env > .env.next
mv .env.next .env
log "IMAGE_TAG=$tag"

# --- Migrations -------------------------------------------------------------------------------------------
# The one-off `migrate` service runs the new image's migrations before the new containers start. It uses
# DB_MIGRATE_USERNAME, or DB_USERNAME while that is unset (docker/README.md, "Database accounts"). Where
# portal-app still migrates on start as well, that second run finds nothing to do.
docker compose run --rm migrate
log "migrations done"

# --- Recreate ---------------------------------------------------------------------------------------------
# --wait makes the exit code say whether the new containers came up healthy.
docker compose up -d --wait
log "deployed $tag"
