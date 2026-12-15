# Running the portal with Docker

`docker-compose.yml` at the repo root is the production stack. It sits behind a reverse proxy that terminates
HTTPS and shares a Docker network named `edge` with it. The stack publishes no host port.

| Service | Container | What it runs |
| --- | --- | --- |
| `portal-app` | `portal-app` | nginx + PHP-FPM on port 8080. Runs `migrate --force` (unless `AUTORUN_LARAVEL_MIGRATION=false`) and `optimize` on every start |
| `queue` | `portal-queue` | `queue:work`: every queued job (syncs, practice capture, Google Drive and Sheets copies) |
| `scheduler` | `portal-scheduler` | `schedule:work`: runs the schedule in [docs/operations.md](../docs/operations.md#scheduler) |
| `mysql` | `portal-db` | MySQL 8.4, data in the `portal_mysql` volume |
| `migrate` | (one-off) | `migrate --force` with the migration account. Only with `docker compose run --rm migrate`; see [Database accounts](#database-accounts) |

`portal-app`, `queue` and `scheduler` run the same image, `7cav/leadership-portal` on Docker Hub.
`.github/workflows/build_and_push.yml` builds it from the `Dockerfile` when a release is published.

## First install

The server needs Docker Engine with the compose plugin, the `edge` network, and a published release.
It runs from two files of this repo, in a directory of their own:

```bash
umask 077
mkdir -p /path/to/stack
cp docker-compose.yml /path/to/stack/
cp .env.production.example /path/to/stack/.env
cd /path/to/stack
mkdir -p data/storage && sudo chown 33:33 data/storage
```

`data/storage` holds the uploads (unit patches) and the tutorial copies. The containers run as
`www-data`, uid 33. Skip the `chown` and the stack still starts healthy, but every upload fails.

Fill in `.env`:

- `IMAGE_TAG`: the release to run, for example `1.0.0`.
- `TRUSTED_PROXIES`: the subnet of the `edge` network, from
  `docker network inspect edge -f '{{(index .IPAM.Config 0).Subnet}}'`.
- `APP_URL` (`https://` + the domain) and `SEVENCAV_OAUTH_REDIRECT_URI` (`APP_URL` + `/auth/callback`). Register
  that callback with the 7cav.us OAuth client. The app answers only for the `APP_URL` host.
- `APP_KEY`: generate one with `docker run --rm php:8.4-cli php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"`.
  Keep it. A new key signs everyone out.
- `DB_PASSWORD` and `DB_ROOT_PASSWORD`: long random strings (`openssl rand -hex 24`). To run the app with a DML-only
  account from the start, see [Database accounts](#database-accounts).
- The SSO, forum, roster API and game-server keys, as for any install.
- Hell Let Loose presence: `CRCON_SERVERS` lists the base URL of each CRCON (one per game server), comma
  separated, and `CRCON_API_KEY` is the key they share. An instance with its own key takes it after a `|`
  (`https://t1-hll.example.org/|other-key`). With `CRCON_SERVERS` empty, `CRCON_BASE_URL` is the only instance.

Point the reverse proxy's host for the domain at `http://portal-app:8080`. It must pass the original `Host`,
`X-Forwarded-For` and `X-Forwarded-Proto`.

Then start it and finish the first-run steps from [docs/operations.md](../docs/operations.md#first-install-admin-and-seed):

```bash
docker compose up -d --wait
docker compose exec portal-app php artisan portal:tutorial-template
docker compose exec portal-app php artisan portal:admin "Your Forum Username"   # after signing in once
docker compose exec portal-app php artisan db:seed --class=CourseCatalogSeeder --force
```

Open the login page through the public address and read its source. The asset links must start with `https://`.
If they start with `http://`, `TRUSTED_PROXIES` does not cover the proxy.

## Updating

Publish a GitHub release whose tag is a bare semver version (`1.4.0`, no leading `v`). The workflow builds and
pushes the image, then connects to the server over SSH with the tag. On the server, `docker/deploy/deploy.sh` dumps
the database, writes `IMAGE_TAG` to `.env`, pulls, runs the migrations and recreates the containers. A prerelease is built and pushed
but not deployed. The image carries its tag as `PORTAL_VERSION`, and `/version` on the site answers it, so you can
see which release is live.

Before it touches anything, the script writes `../portal-backups/pre-deploy-<tag>-<timestamp>.sql` (next to the
stack directory, mode 600) and logs its name in the workflow run. If the dump fails, the deploy stops there and the
running release stays up. It keeps the newest 10 pre-deploy dumps (`KEEP_DUMPS`, counted across all tags) and deletes older ones. The image
is pulled before `.env` changes, so a failed pull leaves `.env` on the running release.

To redeploy, run the workflow by hand with a tag Docker Hub already holds. To roll back, do the same with the last
good tag. A rollback does not undo migrations the newer release ran: if the newer release changed the schema,
restore the dump taken before its first deploy first. That is the **oldest** `pre-deploy-<newer tag>-*.sql`: a
retry or redeploy of the same tag dumps again, after its migrations have run. From the stack directory:

```bash
f=../portal-backups/pre-deploy-<newer tag>-<timestamp>.sql
tail -n 1 "$f" | grep -q '^-- Dump completed' || echo "not a complete dump, stop here"
docker compose stop portal-app queue scheduler
docker compose exec -T mysql sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" -e "DROP DATABASE $MYSQL_DATABASE; CREATE DATABASE $MYSQL_DATABASE"'
docker compose exec -T mysql sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' < "$f"
```

The drop clears the tables the newer release added, which the dump does not know about. Then run the workflow with
the last good tag. Anything written between that dump and the restore is lost.

The deploy job needs, in this repository:

- secrets `DOCKER_USERNAME` and `DOCKER_PASSWORD`, for the push
- a `production` environment
- secrets `DEPLOY_HOST`, `DEPLOY_KNOWN_HOSTS` and `DEPLOY_SSH_KEY`, and the variable `DEPLOY_USER`
- on the server, `docker/deploy/deploy.sh` copied into the stack directory, and a deploy key whose forced command
  is that script. In the deploy user's `~/.ssh/authorized_keys`:

  ```
  command="/path/to/stack/deploy.sh",restrict ssh-ed25519 AAAA... portal-deploy
  ```

  The deploy user needs to run `docker` and write the stack directory and `../portal-backups`. The script runs
  `docker compose` with the stack directory's `docker-compose.yml` and `.env`.

Without the workflow, run `./deploy.sh 1.4.0` in the stack directory. It takes the same dump first and runs
the `migrate` service before `up`. After editing only `.env`, run `docker compose up -d`.

## Database accounts

By default the app uses one MySQL account, `DB_USERNAME`, which the mysql image created with every privilege on the
portal database. `portal-app` also runs the migrations with it on every start. A bug that reaches that connection could
then drop or alter tables, or rewrite the audit log.

Splitting it in two limits the app to `SELECT`, `INSERT`, `UPDATE` and `DELETE`. The existing account becomes the
migration account, used only by the one-off `migrate` service. The app needs nothing more: it never creates a table,
locks one with `LOCK TABLES` or makes a temporary one at run time, and the tutorial's practice copies are SQLite files.

1. Make sure the server runs the current `docker/deploy/deploy.sh` as the deploy key's forced command (see
   [Updating](#updating)). It runs `docker compose run --rm migrate` after the pull and before `up`, so every deploy
   migrates before it starts the new containers. While `DB_MIGRATE_USERNAME` is unset, `migrate` uses `DB_USERNAME`,
   the full-rights account, and the start-up migrate that follows finds nothing to do. Do this first: a release
   published after step 4 on a server that does not migrate before `up` starts new code on the old schema, and its
   health check can still pass.
2. Back up the database (see [Backups](#backups)).
3. Create the DML-only account, with a new password (`openssl rand -hex 24`). Pick a name the database does not have
   yet, `portal_app` below. Copy `docker/mysql/create-app-user.sql` from this repo into the stack directory first, then
   run this from the stack directory:

   ```bash
   docker compose exec -T mysql sh -c 'mysql -u root -p"$MYSQL_ROOT_PASSWORD" --init-command="SET @app_user=\"portal_app\", @app_password=\"NEW_PASSWORD\"" "$MYSQL_DATABASE"' < create-app-user.sql
   ```

   It stops without changes when the account exists already, so it cannot be pointed at the full-rights account by
   mistake.
4. In `.env`, move the current `DB_USERNAME` and `DB_PASSWORD` to `DB_MIGRATE_USERNAME` and `DB_MIGRATE_PASSWORD`. Set
   `DB_USERNAME` and `DB_PASSWORD` to the new account, and add `AUTORUN_LARAVEL_MIGRATION=false`. Then apply it with
   `docker compose up -d --wait`. `portal-app`, `queue` and `scheduler` now run with the DML-only account. Compose
   clears `DB_MIGRATE_USERNAME` and `DB_MIGRATE_PASSWORD` in their environment, so they never see the migration
   account.

Set the three keys of step 4 together. With `AUTORUN_LARAVEL_MIGRATION` still on, `portal-app` tries to migrate with
the DML-only account and fails to start on any release that has a migration. With the migration account set but not
created, `migrate` cannot connect.

On a fresh install, set all five keys before the first `up`: the mysql image then creates `DB_MIGRATE_USERNAME` as the
full-rights account. Run `docker compose run --rm migrate`, then step 3 above with `@app_user` and `@app_password`
set to the `DB_USERNAME` and `DB_PASSWORD` already in `.env`, then `docker compose up -d --wait`.

`DB_USERNAME` and `DB_PASSWORD` stay the app's account in both setups, and nothing changes until
`DB_MIGRATE_USERNAME` is set. To go back, put the migration account in `DB_USERNAME` and `DB_PASSWORD` again and remove
the three keys.

## Day to day

```bash
docker compose ps                                   # all four should be up and (healthy)
docker compose logs -f portal-app queue             # Laravel logs go to stderr
docker compose exec portal-app php artisan schedule:list
```

## Logs and alerts

Laravel logs to stderr, and Docker keeps each container's output in json-file logs on the host. Every container
in the stack rotates its log at 10 MB and keeps 5 files, so it holds at most 50 MB and the four hold at most
200 MB. `docker inspect portal-app -f '{{json .HostConfig.LogConfig}}'` shows the limits.

**Retention:** by size, not by time. A container keeps its most recent 50 MB of output, which is days to weeks
depending on traffic. Recreating a container (`up -d` after an update or an `.env` edit, `down`) deletes its logs.
The logs hold portal and forum user ids and the web server's request lines, so treat them as personal data
([docs/sensitive-information.md](../docs/sensitive-information.md)) and copy out only what an investigation needs.

**Alerts:** set `LOG_SLACK_WEBHOOK_URL` in `.env` to a Slack incoming webhook (or a Discord webhook URL with
`/slack` appended), then `docker compose up -d`. Every warning and error, among them rejected OAuth callbacks, failed
syncs and jobs that ran out of retries, is then also posted there. Only the message is posted: its context (user ids,
exception details) stays in the container logs, so look there for the rest. Without a webhook the stack logs to
stderr only.

`LOG_SLACK_LEVEL` raises the bar, for example to `error`. Do that if the channel gets noisy: a roster sync that meets
many unreadable entries posts one warning each, and Slack drops posts beyond about one a second.

Each post is sent while the request or job waits. A webhook that refuses or errors never fails the request, but one
that does not answer at all holds it until curl gives up, which can take minutes. If the webhook host goes down
that way, empty `LOG_SLACK_WEBHOOK_URL` and run `docker compose up -d`.

## Resource limits

The app containers run with no Linux capabilities and `no-new-privileges`; MySQL runs with `no-new-privileges`.
Each app container also has a memory, CPU and process limit, and MySQL a memory and process limit, so a runaway job
or request can't starve the host:

| Setting | Applies to | Default |
| --- | --- | --- |
| `APP_MEM_LIMIT` | `portal-app`, `queue`, `scheduler`, each | `1g` |
| `APP_CPUS` | `portal-app`, `queue`, `scheduler`, each | `1` |
| `APP_PIDS_LIMIT` | `portal-app`, `queue`, `scheduler`, each | `512` |
| `MYSQL_MEM_LIMIT` | `mysql` | `1g` |
| `MYSQL_PIDS_LIMIT` | `mysql` | `512` |

The defaults are a starting point, not a measurement. Watch real usage over a busy period (a roll call, a sync run):

```bash
docker stats --no-stream portal-app portal-queue portal-scheduler portal-db
```

Set each limit in `.env` to about twice the peak `MEM USAGE` and `PIDS`. The `APP_` limits cover three containers, so
size them from the largest of the three, usually `portal-app`. Then run `docker compose up -d`. `APP_CPUS`
can't be more than the host's CPU count (`nproc`), or the containers fail to start. A container that hits its memory
limit has a process killed: the kernel log (`sudo dmesg | grep -i oom`) names it. Raise that limit.

## Backups

A backup is the database dump plus `data/storage`.

[`backup.sh`](backup.sh) takes both every night. It dumps the database with `mysqldump --single-transaction`,
archives `data/storage` (without `tutorial/`), and encrypts each one with [age](https://age-encryption.org) to a
public key. It then pushes the two files to an off-host [restic](https://restic.net) repository and prunes old
snapshots. Plaintext never touches the disk. The age private key is not kept on the server, so a copy of the
server or the repository cannot read the backups.

### Retention

The script enforces this on every run with `restic forget --prune`:

| Kept | How many |
| --- | --- |
| Daily | the last 7 |
| Weekly | the last 4 |
| Monthly | the last 6 |

That is about six months of history. `BACKUP_KEEP_DAILY`, `BACKUP_KEEP_WEEKLY` and `BACKUP_KEEP_MONTHLY` change it.

### Installing the nightly backup

On the server, as root. The script needs `docker`, `age`, `restic` and `curl` (for the failure alert), for
example `apt install age restic curl`.

1. Make a key pair on a trusted machine, not the server: `age-keygen -o portal-backup.key`. It prints the public
   key (`age1...`). Store `portal-backup.key` in the password manager, with a second copy offline. Without it no
   backup can be restored.
2. Copy `docker/backup.sh` into the stack directory, owned by root, mode `700`.
3. Copy [`backup/portal-backup.env.example`](backup/portal-backup.env.example) to `/etc/portal-backup.env`, mode
   `600`. Fill in the public key, the restic repository, the alert webhook and the healthcheck URL. Write a long random restic password
   to the file `RESTIC_PASSWORD_FILE` names, also mode `600`, and keep a copy of it next to the age key.
4. Create the repository: `set -a; . /etc/portal-backup.env; set +a; restic init`.
5. Copy the three units in [`backup/`](backup/) to `/etc/systemd/system/`, replace `/path/to/stack` in
   `portal-backup.service`, then:

   ```bash
   systemctl daemon-reload
   systemctl enable --now portal-backup.timer
   systemctl start portal-backup.service      # first run now; check it with journalctl -u portal-backup.service
   systemctl list-timers portal-backup.timer
   ```

The timer runs at 04:30 UTC, give or take 15 minutes, and catches up after downtime. A failed run starts
`portal-backup-alert.service`, which posts to `BACKUP_ALERT_WEBHOOK`. To test the alert, run
`systemctl start portal-backup-alert.service`. A run that never starts raises no failure, so point
`BACKUP_HEALTHCHECK_URL` at a dead-man switch that alerts when a day passes without a ping.

### Restoring

On a scratch host with Docker, `age` and `restic`, and a copy of the env file whose `RESTIC_PASSWORD_FILE` points
at the copy of the restic password. Restore onto a scratch database first, even when the goal is to replace
production.

```bash
umask 077
set -a; . ./portal-backup.env; set +a
restic snapshots --tag portal                       # pick a snapshot, or use latest
restic restore latest --tag portal --target ./restore
b=./restore/var/lib/portal-backup/staging           # the server's BACKUP_STAGING_DIR + /staging

# Database: into a throwaway MySQL 8.4
docker run -d --name restore-db -e MYSQL_ROOT_PASSWORD=scratch -e MYSQL_DATABASE=portal mysql:8.4
# wait until `docker exec restore-db mysqladmin -uroot -pscratch ping` answers
age -d -i /path/to/portal-backup.key "$b/portal-db.sql.age" | docker exec -i restore-db mysql -uroot -pscratch portal
docker exec restore-db mysql -uroot -pscratch -e 'SELECT COUNT(*) FROM portal.users'

# Files: lands in ./restore-files/storage
mkdir -p ./restore-files
age -d -i /path/to/portal-backup.key "$b/portal-storage.tar.gz.age" | tar -xzf - -C ./restore-files
```

The `users` count should match production's at the time of the snapshot. To put a backup back into production,
stop `portal-app`, `queue` and `scheduler`, drop and recreate the database (tables a later migration added would
otherwise stay), load the dump into the `portal-db` container the same way (the database name and root password
come from `.env`), replace `data/storage` with the restored folder
(`chown -R 33:33`), and start the stack again.

Run a restore onto a scratch host at least once a quarter, and record it here.

| Date | Snapshot | `users` rows | By |
| --- | --- | --- | --- |
| _not yet run on production backups_ | | | |

### One-off backup

Before a risky change, a plain copy on the server is quicker:

```bash
mkdir -p ../portal-backups && chmod 700 ../portal-backups
umask 077
docker compose exec -T mysql sh -c 'mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" --single-transaction "$MYSQL_DATABASE"' > "../portal-backups/portal-$(date -u +%Y%m%dT%H%M%SZ).sql"
sudo tar -czf "../portal-backups/portal-storage-$(date -u +%Y%m%dT%H%M%SZ).tgz" --exclude=tutorial -C data storage
```

Keep backups outside the stack directory, encrypt them before off-host storage, and limit access to the backup
directory. Nothing in the database or the files is encrypted at rest.

`docker compose down` keeps the data. `down -v` deletes the database. The uploads in `data/storage` stay until
you delete the folder.
