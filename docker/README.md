# Running the portal with Docker

`docker-compose.yml` at the repo root is the production stack. It sits behind a reverse proxy that terminates
HTTPS and shares a Docker network named `edge` with it. The stack publishes no host port.

| Service | Container | What it runs |
| --- | --- | --- |
| `portal-app` | `portal-app` | nginx + PHP-FPM on port 8080. Runs `migrate --force` and `optimize` on every start |
| `queue` | `portal-queue` | `queue:work`: every queued job (syncs, practice capture, Google Drive and Sheets copies) |
| `scheduler` | `portal-scheduler` | `schedule:work`: runs the schedule in [docs/operations.md](../docs/operations.md#scheduler) |
| `mysql` | `portal-db` | MySQL 8.4, data in the `portal_mysql` volume |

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

`data/storage` holds the uploads (counseling PDFs, unit patches) and the tutorial copies. The containers run as
`www-data`, uid 33. Skip the `chown` and the stack still starts healthy, but every upload fails.

Fill in `.env`:

- `IMAGE_TAG`: the release to run, for example `1.0.0`.
- `TRUSTED_PROXIES`: the subnet of the `edge` network, from
  `docker network inspect edge -f '{{(index .IPAM.Config 0).Subnet}}'`.
- `APP_URL` (`https://` + the domain) and `SEVENCAV_OAUTH_REDIRECT_URI` (`APP_URL` + `/auth/callback`). Register
  that callback with the 7cav.us OAuth client. The app answers only for the `APP_URL` host.
- `APP_KEY`: generate one with `docker run --rm php:8.4-cli php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"`.
  Keep it. A new key signs everyone out.
- `DB_PASSWORD` and `DB_ROOT_PASSWORD`: long random strings (`openssl rand -hex 24`).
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
pushes the image, then connects to the server over SSH with the tag. The server writes `IMAGE_TAG` to `.env`,
pulls, and recreates the containers. A prerelease is built and pushed but not deployed.

To redeploy or roll back, run the workflow by hand with a tag Docker Hub already holds. A rollback does not undo
migrations the newer release ran, so back up the database before a release that has migrations.

The deploy job needs, in this repository:

- secrets `DOCKER_USERNAME` and `DOCKER_PASSWORD`, for the push
- a `production` environment
- secrets `DEPLOY_HOST`, `DEPLOY_KNOWN_HOSTS` and `DEPLOY_SSH_KEY`, and the variable `DEPLOY_USER`
- on the server, a deploy key whose forced command accepts the tag for this stack and starts `portal-app`, `queue`
  and `scheduler`

Without the workflow, set `IMAGE_TAG` in `.env` and run `docker compose pull && docker compose up -d --wait`.
After editing only `.env`, run `docker compose up -d`.

## Day to day

```bash
docker compose ps                                   # all four should be up and (healthy)
docker compose logs -f portal-app queue             # Laravel logs go to stderr
docker compose exec portal-app php artisan schedule:list
```

## Backups

A backup is the database dump plus `data/storage`. A counseling record without its file downloads as not found.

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
