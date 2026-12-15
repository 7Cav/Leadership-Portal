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
pushes the image, then connects to the server over SSH with the tag. The server writes `IMAGE_TAG` to `.env`,
pulls, and recreates the containers. A prerelease is built and pushed but not deployed. The image carries its tag as
`PORTAL_VERSION`, and `/version` on the site answers it, so you can see which release is live.

To redeploy or roll back, run the workflow by hand with a tag Docker Hub already holds. A rollback does not undo
migrations the newer release ran, so back up the database before a release that has migrations.

The deploy job needs, in this repository:

- secrets `DOCKER_USERNAME` and `DOCKER_PASSWORD`, for the push
- a `production` environment
- secrets `DEPLOY_HOST`, `DEPLOY_KNOWN_HOSTS` and `DEPLOY_SSH_KEY`, and the variable `DEPLOY_USER`
- on the server, a deploy key whose forced command accepts the tag for this stack and starts `portal-app`, `queue`
  and `scheduler`

Without the workflow, set `IMAGE_TAG` in `.env` and run `docker compose pull && docker compose up -d --wait`.
With `AUTORUN_LARAVEL_MIGRATION=false`, run `docker compose run --rm migrate` between the two. After editing only
`.env`, run `docker compose up -d`.

## Database accounts

By default the app uses one MySQL account, `DB_USERNAME`, which the mysql image created with every privilege on the
portal database. `portal-app` also runs the migrations with it on every start. A bug that reaches that connection could
then drop or alter tables, or rewrite the audit log.

Splitting it in two limits the app to `SELECT`, `INSERT`, `UPDATE` and `DELETE`. The existing account becomes the
migration account, used only by the one-off `migrate` service. The app needs nothing more: it never creates a table,
locks one with `LOCK TABLES` or makes a temporary one at run time, and the tutorial's practice copies are SQLite files.

1. Make every deploy migrate before it starts the new containers. Change the server's deploy command to:

   ```bash
   docker compose pull
   docker compose run --rm migrate
   docker compose up -d --wait
   ```

   Do this first. It is safe on its own: while `DB_MIGRATE_USERNAME` is unset, `migrate` uses `DB_USERNAME`, the
   full-rights account, and the start-up migrate that follows finds nothing to do. The other way round, a release
   published after step 4 but before this change starts new code on the old schema, and its health check can still
   pass.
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
