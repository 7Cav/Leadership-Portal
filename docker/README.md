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
