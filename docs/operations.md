# Operations

## In short

The portal is a Laravel app plus a queue worker and the scheduler. The full Docker setup, first install, updates and
backups are in [docker/README.md](../docker/README.md). This page covers the rest: deploying without Docker, the production
settings, the queue and the schedule, the first install, the env keys and the optional integrations.

## Deploy

With Docker Compose (see [docker/README.md](../docker/README.md)):

Publish a GitHub release with a bare semver tag ([versioning.md](versioning.md) says which number). The workflow builds the image, pushes it to Docker Hub and deploys
it. The `portal-app` container runs the migrations and re-caches the config on start, and `queue` and `scheduler` restart on
the new image. After changing only `.env`, run `docker compose up -d`. With a separate migration account the migrations run
as a one-off before the containers start instead: see
[docker/README.md](../docker/README.md#database-accounts).

Without Docker:

```bash
composer install --no-dev --optimize-autoloader
npm ci                       # the build tools are dev dependencies, so keep NODE_ENV unset here
npm run build
php artisan migrate --force
php artisan config:cache     # re-run after every .env change
php artisan queue:restart    # so running workers pick up the new code
php artisan portal:tutorial-template
```

Without Docker, keep `storage/app` writable by the app.

## Production settings

Start from `.env.example` (or `.env.production.example` with Docker); every key is documented there.

- `APP_ENV=production` and `APP_DEBUG=false`. `APP_URL` is the public `https://` address; the 7Cav SSO callback is
  built from it (`SEVENCAV_OAUTH_REDIRECT_URI`).
- `APP_KEY` is empty in the example. Set it once on a new install with `php artisan key:generate` and keep it: a new
  key signs everyone out.
- Serve over HTTPS. Leave `SESSION_SECURE_COOKIE` unset: it defaults to true when `APP_ENV=production`
  (`config/session.php`), so the session cookie is only sent over HTTPS. `Strict-Transport-Security` is sent only in
  production and only on a request the app sees as HTTPS (`SetSecurityHeaders`). It carries `includeSubDomains`, so
  a browser that has seen it refuses plain HTTP to every name below the portal host for a year: give any such
  subdomain TLS before it goes live.
- Behind a load balancer or TLS-terminating proxy, set `TRUSTED_PROXIES` to the proxy's IPs or CIDRs
  (comma-separated, never `*`). Without it the app sees every request as coming from the proxy (one sign-in throttle
  bucket for everyone) and, when the proxy terminates TLS, as plain HTTP (no HSTS). It is read from config
  (`portal.trusted_proxies`) on each request, so setting it in `.env` works; run `config:cache` again after changing
  it.
- `DEMO_TOOLS=false` (the default). It switches on `portal:demo-history` and Settings > Demo data, which write demo
  rows into the real database.
- `QUEUE_CONNECTION=database` (the default) needs no extra service. Keep `DB_QUEUE_RETRY_AFTER` above 900; see below.

## Queue worker

Every sync, the practice capture, the roll call reply read and the Google Drive and Sheets copies run as queued jobs,
so nothing syncs without a worker. That includes the manual syncs: an Admin's *Sync now* and a leader's *Sync this
unit* on the Roster page. Keep one running and restart it if it exits:

```bash
php artisan queue:work
```

Each job sets its own timeout and retry limit, which take precedence over the worker's `--timeout` and `--tries`:

| Job | Timeout | Retries |
| --- | --- | --- |
| `SyncRosterJob` | 120 s | until 30 minutes have passed, giving up after 3 exceptions |
| `SyncLoasJob` | 900 s (the first full run reads a year of leave) | until 60 minutes have passed, giving up after 3 exceptions |
| `CaptureSectionPracticeJob` | 120 s | 5 tries |
| `ReadRollcallRepliesJob` | 300 s | 3 tries |
| `SyncCalendarJob` | 120 s | 3 tries, a minute apart |
| `SyncQualificationsJob` | 330 s (it reads the full rosters, awards included) | 3 tries, a minute apart |
| `LinkMissingIdentitiesJob` | 900 s (it reads every training server day by day) | 1 try; waits up to 45 minutes while another run holds the lock |
| `PushStaffReportToSheetJob` | 60 s | 5 tries, with growing pauses |
| `SendToMasterReportSheetJob` | 60 s | 5 tries, with growing pauses |
| `SendIcsViaBotJob` (an ICS PM sent from a leader's account, only with `FORUM_PM_ENABLED`) | 60 s | 1 try; a send that never reached the forum is queued again after 1, 5 and 15 minutes, up to 4 tries |
| `SendRollcallReplyDirectMessage` (a leader's Discord message about new roll call replies, only with CavBot set up) | 30 s | 1 try; a failure is logged, the bell still has it |

The queue's `retry_after` (`DB_QUEUE_RETRY_AFTER` for the database queue, 960 by default) must be longer than the
longest job timeout, so more than 900. If it is shorter, the queue hands a still-running LOA sync to another worker as
if it had died.

## Scheduler

Add one cron entry that runs the Laravel scheduler every minute (the Docker `scheduler` container runs
`schedule:work` instead):

```cron
* * * * * cd /path/to/portal && php artisan schedule:run >> /dev/null 2>&1
```

It runs these commands from `routes/console.php`; `php artisan schedule:list` shows them. To change when one runs,
change its schedule there. All times are UTC.

| Command | When | What it does | Runs only if |
| --- | --- | --- | --- |
| `portal:sync-roster` | hourly, on the hour | queues `SyncRosterJob` | always |
| `portal:sync-loas` | hourly, at :15 | queues `SyncLoasJob` (the last two weeks of leave, new ELOA threads) | `CAV_API_KEY` is set, or the forum key and `SEVENCAV_FORUM_LOA_NODES` for ELOA alone |
| `portal:sync-loas --full` | daily, at 03:30 | queues `SyncLoasJob` (the whole year, and removes leave the forum no longer has) | the same |
| `portal:sync-discord-links` | daily, at 04:20 | queues `SyncDiscordLinksJob` (asks CavBot which serving troopers have Discord linked) | `CAVBOT_BASE_URL` and `CAVBOT_API_KEY` are set |
| `portal:read-rollcall-replies` | hourly, at :45 | queues `ReadRollcallRepliesJob` | `SEVENCAV_FORUM_API_KEY` is set |
| `portal:sync-calendar` | hourly, at :50 | queues `SyncCalendarJob` | always |
| `portal:sync-qualifications` | daily, at 03:50 | queues `SyncQualificationsJob` (the skill badges on the milpacs, for `{{qualification}}`) | always |
| `portal:link-game-identities` | daily, at 04:45 | queues `LinkMissingIdentitiesJob` (links troopers to the game IDs their training server sessions name beyond doubt) | always |
| `portal:check-syncs` | every 10 minutes | tells the S6 1IC and 2IC in the bell when the roster, LOA, calendar or roll call replies sync has failed or finished with problems `SYNC_ALERT_AFTER_FAILURES` (3) runs in a row, or a daily sync (skill badges, Discord links, game ID auto-link) once, and again when a run is clean | `SYNC_ALERT_AFTER_FAILURES` is not 0 |
| `portal:capture-practices` | every 10 minutes | queues a capture of each practice that has ended | always |
| `portal:guest-makeups` | every 10 minutes | records the make-ups of guests added before their host practice ended | always |
| `portal:capture-events` | hourly, at :20 | queues a read of each operation, FTX and S7 class (and each platoon FTX scheduled on a training plan) that ended in the last 8 days and was not read cleanly yet (`--dry-run` lists what would be read and why the others are skipped, `--now` reads in the foreground) | always |
| `portal:expire-staff-grants` | every 5 minutes | revokes staff grants past their end date | always |
| `portal:collect-server-stats` | hourly, at :05 | reads who was on each selected game server (public and training) in the past hours, for Server stats | `SERVER_STATS_ENABLED` is not false |
| `portal:send-reminders` | hourly, at :05 | puts a reminder in the bell: reports still owed, from 12 hours before the 2359Z Saturday deadline, and a roll call not marked posted, from 24 hours before the section's practice. Once a week per person and thing. With CavBot set up, also sends the Discord reminders to those who turned them on (see CavBot below) | always |
| `portal:clock-change-messages` | hourly, at :25 | messages a platoon leader on Discord when a clock change asks them to keep or move their sections' practice slots, in the week before the change and the week of it (see CavBot below) | `CAVBOT_BASE_URL` and `CAVBOT_API_KEY` are set; does nothing in a week with no clock change near it |
| `portal:purge-changelog` | hourly, at :40 | removes changelog entries deleted more than 72 hours ago | always |
| `portal:tutorial-prune` | daily, at 04:10 | removes tutorial practice copies unused for two days | always |
| `portal:prune-page-visits` | daily, at 04:15 | deletes activity log page visits older than 30 days | always |
| `portal:prune-server-stats` | daily, at 04:20 | deletes server stats older than `SERVER_STATS_RETENTION_DAYS` (365) | always |
| `portal:prune-notifications` | daily, at 04:30 | deletes notifications read more than 14 days ago | always |
| `queue:prune-failed --hours=168` | daily, at 04:35 | deletes failed queue jobs older than 7 days | always |

The capture, make-up and grant expiry commands skip a tick while their last run is still going. A run killed mid-way
(a deploy, a crash) holds that lock for at most 10 minutes (5 for grant expiry), so they resume on their own.

The sync commands queue their job, so a queue worker picks it up; add `--now` to run one in the foreground instead,
e.g. `php artisan portal:sync-roster --now` for the first sync. Locally, `php artisan schedule:work` runs the
scheduler in the foreground; `composer dev` starts a queue listener but not the scheduler.

## After deploy

`scripts/release.ps1` waits for the deploy and checks the live site's `/version` for you (see
[versioning.md](versioning.md#cutting-a-release)). By hand:

1. Check the containers are up: `docker compose ps`, and that `/version` on the live site answers the new release.
2. Check the schedule is loaded: `php artisan schedule:list` should list the commands in the table above.
3. If this deploy changes the org import or billet rules (as the HQ staff placement, staff portfolios and acting leads
   change did), run the import step below.

## Backups

The nightly backup (database and storage files, encrypted and kept off the host) and the restore steps are in
[docker/README.md](../docker/README.md#backups). Before a risky deploy or an import, take a
[one-off backup](../docker/README.md#one-off-backup) as well.

## Import from Cav roster

Needed on a first install and after any release that changes how billets map to units. The HQ staff placement,
portfolio and acting lead release is one: it adds the staff departments, ELOA, Reservists and New Recruits groups, the
portfolio nodes, and the billet mappings that place HQ staff on their HQ node and give portfolio officers their scope.
Until the import runs, none of those exist and those billets give no scope.

1. Sign in as an Admin and open Settings, Org structure.
2. Click "Import from Cav roster". It reads the Cav position groups and, in one transaction:
   - creates missing line units (never renames, moves or deletes existing ones),
   - creates the staff and holding groups and portfolios under their default parents (an Admin's later move of a
     department stands; the import never moves it back),
   - adds billet to unit placements (an existing placement that now disagrees with Cav is counted, not changed),
   - rewrites the billet to command mapping to match Cav exactly (this is what gives leaders their scope).
   The result lists what was created and the billet titles it skipped. Re-running it is safe.
3. Run a roster sync so troopers are placed by the new mappings: "Sync now" on the Roster page, or
   `php artisan portal:sync-roster --now`.
4. On the Org structure page, check the "Troopers the sync could not place" panel and place anyone left there.
5. Assign acting leads where the roster names no lead (for example a `DEVCOM Lead` running DEVCOM starter platoons),
   set the game each unit plays, and set nicknames on units that need one.

## First install, Admin and seed

1. Sign in once through 7Cav SSO, so your portal user exists.
2. Make yourself Admin. The exact username shows the matched account and asks to confirm; `--forum-id` skips the
   prompt (for scripts). An account with no Cav profile linked needs `--force`; `--revoke` removes the flag. It
   refuses a user who has never signed in.

   ```bash
   php artisan portal:admin <your forum username>
   php artisan portal:admin --forum-id=<your forum user id>
   ```

3. Seed the course catalog. It needs an Admin to record the audited writes against, so it fails until step 2 is done.
   Re-running it is safe; existing course codes are skipped.

   ```bash
   php artisan db:seed --class=CourseCatalogSeeder --force
   ```

4. Run the import from the Cav roster (above), then let the roster sync run, or start it with *Sync now* on the Roster
   page.

Only `CourseCatalogSeeder` belongs in production. Never run a bare `db:seed` or `migrate --seed`: every other seeder
creates test users, units, grants or records for the browser tests, and refuses to run unless `APP_ENV` is `local`,
`testing` or `e2e`.

## Useful commands

The scheduled commands in the Scheduler table can all be run by hand as well. These are the ones an operator runs:

| Command | What it does |
| --- | --- |
| `php artisan portal:sync-roster [--now] [--accept-departures]` | Queue (or run now) a whole-roster sync. A run that would depart more than 10 troopers or 5% of those serving, whichever is more, is refused as a partial answer from Cav; `--accept-departures` lets one such run through when the departures are real |
| `php artisan portal:sync-discord-links [--now]` | Queue (or run now) the Discord link check; refuses until CavBot is configured |
| `php artisan portal:sync-loas [--full] [--now] [--accept-deletes]` | Queue (or run now) the LOA sync; refuses until `CAV_API_KEY` (or the forum key and LOA nodes) is set. A full run that would delete more stored LOAs than a few deletes none; `--full --accept-deletes` lets one run delete them when the threads really are gone |
| `php artisan portal:read-rollcall-replies [--now]` | Queue (or run now) the read of the roll call thread replies; refuses without `SEVENCAV_FORUM_API_KEY` |
| `php artisan portal:sync-calendar [--now]` | Queue (or run now) the 7Cav calendar read |
| `php artisan portal:link-game-identities [--now] [--dry-run]` | Queue (or run now) the game identity link; `--dry-run` lists what would be linked and why the others were left, and writes nothing |
| `php artisan portal:capture-practices --dry-run` | List which practice captures would be queued and why the other sections are skipped; queues nothing |
| `php artisan portal:backfill-practice-captures [--dry-run]` | Capture past practices again over their slot's hour, for sections that set their slot after practising. Writes marks unless `--dry-run` |
| `php artisan portal:send-to-master-sheet [--weeks=4] [--all] [--dry-run]` | Queue the sent reports of the last weeks that never went to the Master report sheet (see below); `--all` queues every sent report and sends again only those changed since |
| `php artisan portal:admin <username> [--revoke] [--force]` | Grant or remove the Admin flag (audited) |
| `php artisan portal:tutorial-template` | Build the empty, migrated database every tutorial practice copy starts from. Run after a deploy with new migrations, or the first person to start the tutorial waits for it |
| `php artisan portal:demo-history <unit> [--weeks=N] [--purge] [--as=<admin>]` | Demo history, only with `DEMO_TOOLS=true` (see Demo data) |

## Env keys that matter

Names only. Every key is documented in `.env.example` and `.env.production.example`. Run `php artisan config:cache`
(or `docker compose up -d`) after a change.

| Area | Keys |
| --- | --- |
| App | `APP_ENV`, `APP_DEBUG`, `APP_KEY`, `APP_URL`, `TRUSTED_PROXIES`, `IMAGE_TAG` (Docker only) |
| Security headers | `CSP_REPORT_ONLY` (false: the content security policy is enforced; see below) |
| Database | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `DB_MIGRATE_USERNAME`, `DB_MIGRATE_PASSWORD`, `AUTORUN_LARAVEL_MIGRATION` (Docker only) |
| Queue and sessions | `QUEUE_CONNECTION`, `DB_QUEUE_RETRY_AFTER` (must be above 900), `SESSION_LIFETIME`, `SESSION_SECURE_COOKIE` (leave unset) |
| Sign-in (7cav.us OAuth) | `SEVENCAV_OAUTH_CLIENT_ID`, `SEVENCAV_OAUTH_CLIENT_SECRET`, `SEVENCAV_OAUTH_REDIRECT_URI`, `SEVENCAV_FORUM_BASE_URL`, `SEVENCAV_FORUM_INTERNAL_URL` (optional: where the portal's own forum calls go; links keep the base URL), `SEVENCAV_OAUTH_AUTHORIZE_URL`, `SEVENCAV_OAUTH_SCOPES` |
| Cav roster API | `CAV_API_KEY` (also reads LOA: it needs the `read:loas` scope), `CAV_API_BASE_URL`, `CAV_API_SWEEP_BUDGET_SECONDS` |
| Leave (LOA) sync, ELOA half | `SEVENCAV_FORUM_API_KEY`, `SEVENCAV_FORUM_LOA_NODES` (`341:eloa`), `SEVENCAV_FORUM_PAF_NODE`, `LOA_SYNC_REQUEST_DELAY_MS`. Optional: without them ELOA is skipped, LOA is not affected |
| Practice capture | `CRCON_SERVERS`, `CRCON_BASE_URL`, `CRCON_API_KEY`, `BATTLEMETRICS_BASE_URL`, `BATTLEMETRICS_API_KEY`, `BATTLEMETRICS_SERVER_ID`, `NIGHTWATCH_BASE_URL`, `NIGHTWATCH_API_KEY`, `NIGHTWATCH_SERVER_IDS`, `DRAGNET_BASE_URL`, `DRAGNET_API_KEY`, `DRAGNET_MIN_SECONDS` |
| Server stats | `SERVER_STATS_ENABLED` (default true), `SERVER_STATS_CATCH_UP_HOURS` (6, at most 47), `SERVER_STATS_RETENTION_DAYS` (365). Reads the servers selected on Games and servers with the practice capture keys above |
| Steam ID check on save | `STEAM_WEB_API_KEY` (optional; empty saves Steam IDs unchecked) |
| CavBot (Discord messages) | `CAVBOT_BASE_URL`, `CAVBOT_API_KEY` (optional; with either unset every Discord option is hidden; see below) |
| Weekly staff reports to Google Sheets | `GOOGLE_SHEETS_REPORTS_SPREADSHEET_ID`, `GOOGLE_SHEETS_STAFF_TAB`, `GOOGLE_SHEETS_BATTALION_TAB` (see below), plus the service account's `GOOGLE_DRIVE_SERVICE_ACCOUNT_EMAIL` and `GOOGLE_DRIVE_PRIVATE_KEY` |
| Reports to the Master report sheet (S6 HQ endpoint) | `MASTER_REPORT_SHEET_URL` (https), `MASTER_REPORT_SHEET_API_KEY` (see below) |
| Portal rules | `PORTAL_WEEK_FLOOR_WEEKS` (default 20), `PORTAL_FIRST_WEEK` (empty: the week of the first roster sync), `JSAM_MIN_VISITS` (3), `JSAM_MIN_OWN_SP_PERCENT` (75), `JSAM_WINDOW_WEEKS` (12) |
| In-portal guides | `DOCS_ENABLED` (off: every /docs route answers 404), `DOCS_FEEDBACK_URL` |
| Wiki feed | `WIKI_FEED_ENABLED` (off: the guidon and order of battle addresses answer 404; see below) |
| Demo | `DEMO_TOOLS` (keep false in production) |

Which of these a game uses is set per game on Administration > Games and servers. A game whose interface has no keys set (or is set to
none) shows "not configured" on the roll call instead of failing.

## Roll call setup error codes

A section's roll call says when setup it needs is missing and tells the leader to contact S6 with a code. The codes come
from `App\Commands\Practices\RollcallSetupGaps` and are stable: a code is never renumbered or reused, and a new gap
takes the next free number. Only line sections with someone serving in them are checked. Admins see the same "Fixed in"
line on the roll call.

| Code | What it means | Where to fix it |
| --- | --- | --- |
| RC-101 | No game is set on the section or any unit above it. | Administration > Org structure: set the game on the section, or on its platoon or company. |
| RC-102 | The game the section plays is retired, so troopers can't link new IDs for it. | Administration > Org structure: set the game it plays now (or reinstate the game under Games and servers). |
| RC-103 | The game's telemetry interface is `none`: reading attendance is not set up. | Administration > Games and servers, Games tab: pick the interface. |
| RC-104 | The game reads a server, but no training server is selected and the legacy env server is not its own. | Administration > Games and servers, Servers tab: select a training server for the game. |
| RC-105 | The game has a server to read, but its interface's env keys are not set. | The practice capture keys in the env (see "Env keys that matter"), then `php artisan config:cache`. |
| RC-106 | The section has no weekly practice slot. Its SL or ASL can set it. | The section's roll call: **Set the practice slot**. |
| RC-107 | No roll call template applies, not even the regiment default. | Administration > Templates: give the regiment default (or the company) an active template. |
| RC-108 | The section sits under no company, so no roll call template can apply. | Administration > Org structure: move the section (or its platoon) under a company. |

A game whose interface is `impossible` is not a gap: its attendance is marked by hand by design.

## Weekly staff reports and Google Sheets

Each sent staff report can be appended as one row to the regiment's reports spreadsheet ("2026 Cav Report Master"),
the sheet the Weekly Staff Report and Weekly Battalion Report forms fed. It signs in as a Google Cloud service account.
Once S6 HQ's Master report sheet endpoint is set up (next section), it takes the staff reports and this copy sends
nothing, so no report lands in the sheet twice.

1. In Google Cloud, create a service account (no roles needed) and a JSON key for it, and enable the Google Sheets API
   in its project. Set `GOOGLE_DRIVE_SERVICE_ACCOUNT_EMAIL` to the key's `client_email` and
   `GOOGLE_DRIVE_PRIVATE_KEY` to its `private_key` on one line (line breaks written as `\n`, as in the JSON).
   `GOOGLE_DRIVE_FOLDER_ID` is not needed.
2. Open the spreadsheet, choose Share, and add the service account's email (the key's `client_email`) as an Editor.
3. Set `GOOGLE_SHEETS_REPORTS_SPREADSHEET_ID` to the long id in the sheet's URL, between `/d/` and `/edit`. The tab
   names default to `Weekly Staff Report 2O26` and `Weekly Battalion Report 2O26` (with the letter O, as the tabs are
   named); set `GOOGLE_SHEETS_STAFF_TAB` or `GOOGLE_SHEETS_BATTALION_TAB` only if a tab is renamed, say for a new year.
   Then `docker compose up -d` (or `php artisan config:cache`).

Platoon and company reports go to the staff tab, battalion reports (ACD included) to the battalion tab, each in that
tab's column order (`app/Commands/StaffReports/StaffReportSheetRow.php` lists it). Email Address and Score stay empty.
If a tab gets a column added or moved, update `StaffReportSheetRow` first, or later rows shift. The battalion tab has
no column for an FTX, an operation, a class or an event, so it leads the other events cell: "Operation: name (date)".
On both tabs "Did you spend one hour" is the presence answer: "Yes, public server", "Yes, office hour (date): note"
or "No". A report sent before presence was asked keeps the accountability Yes or No there, and an office hour sent
then as accountability still leads the other events.

The row is appended on the queue (`PushStaffReportToSheetJob`), up to 5 tries, so a slow or failing Google never delays
or fails the send. With no spreadsheet id nothing is pushed and nothing errors. A report that still shows "Not sent to
the sheet yet" after the last try is named in the queue worker's log with why, never the key. The portal only appends
rows: it cannot read, change or delete anything in the sheet.

## Reports to the Master report sheet (S6 HQ endpoint)

S6 HQ keeps the Master report sheet that command reads from, behind a web endpoint of its own. Each sent staff report
(battalion, platoon and company HQ) and each sent section report is posted to it as one record.

1. Get the endpoint's URL and an API key from S6 HQ.
2. Set `MASTER_REPORT_SHEET_URL` to the URL (it must start with `https://`) and `MASTER_REPORT_SHEET_API_KEY` to the
   key. Then `docker compose up -d` (or `php artisan config:cache`).
3. To send the reports from before it was set up: `php artisan portal:send-to-master-sheet --dry-run` counts them,
   then the same without `--dry-run` queues them (`--weeks=N` to reach further back than 4 weeks).

With either key empty nothing is sent and nothing errors. When both are set, staff reports go here and the Google
Sheets copy above sends nothing. Each record goes on the queue (`SendToMasterReportSheetJob`), up to 5 tries, so a
slow or failing endpoint never delays or fails a send. A staff report's page reads "Sent to the sheet" once its record
went. A report sent again unchanged, or a retry after a success, is not posted twice: the portal keeps a digest of the
record that went. An edited report is posted again as its new version, as a new record. A record that failed every
try is named in the queue worker's log with why, never the key; `portal:send-to-master-sheet` sends it again. Only a
section's report is sent: a platoon's, company's or battalion's report rolls up its sections and has no record there.

### Endpoint contract, for S6 HQ

One `POST` per report to `MASTER_REPORT_SHEET_URL`, JSON:

```json
{ "apiKey": "...", "type": "battalion | staff | section", "data": { } }
```

`data` holds the record's fields in the sheet's column order, every value a string:

- `battalion`, a battalion HQ staff report (ACD's go in the `acd` fields): `lastname`, `organization`, `weekEnding`,
  `battalionBillet`, `battalionPublicServerHour`, `battalionSectionPractice`, `battalionEvents`, `battalionNotes`,
  `acdBillet`, `acdPublicServerHour`, `acdSectionPractice`, `acdEvents`, `acdNotes`, `email`, `score`.
- `staff`, a platoon or company HQ staff report: `lastname`, `battalion`, `modernPhonicsCompany`,
  `pastPhonicsCompany`, `weekEnding`, `publicServerHour`, `sectionPracticeTypes`, `alphaPractice`, `bravoPractice`,
  `charliePractice`, `deltaPractice`, `echoPractice`, `ftxName`, `ftxDate`, `reportType`, `platoonBillet`,
  `platoonAssignment`, `platoonNotes`, `companyBillet`, `companyNotes`.
- `section`, a section's weekly report: `lastname` (who sent it), `weekEnding`, `battalion`, `modernPhonicsCompany`,
  `pastPhonicsCompany`, `platoon`, `section`, `unaccountedTroopers` ("Okafor.B (Sick); ..." or "None"),
  `trainingSubject`, `sectionNotes`.

Dates are `2026-10-16`; the week ending is the Friday the Cav week ends on. The values are those of the Google Sheets
copy (`app/Commands/StaffReports/StaffReportSheetRow.php`), so both read the same. Two differ from the old forms: a
staff report's other events end its notes ("Other events: ..."), as the record has no field for them, and `email` and
`score` stay empty, as the portal has neither. A staff report's practices are comma-joined in `alphaPractice`.

The endpoint takes the record with any 2xx answer, unless the answer says it failed: JSON with `ok` or `success` false,
a `status` of `error`, or an `error` field, and an HTML page (what Google shows when a script fails or asks to sign in)
also count as failed and are retried. A 301, 302 or 303 (how a Google Apps Script web app answers a POST) is followed
without the body; a 307 or 308, which would send the body and its key on, is refused. The key is sent only in the body,
never logged.

## Wiki feed: guidons and order of battle

The wiki can show a unit's patch, its guidon and a company's order of battle straight from the portal, so a change
shows on both at once. The patch address (`/patches/{unit}.png`) is always on. The rest is off until
`WIKI_FEED_ENABLED=true`:

| Address | What it is |
| --- | --- |
| `/guidons/{unit}.png` | The unit's guidon, or the nearest one above it, 300 by 216 pixels. 404 when none is saved. |
| `/orbat/{unit}.json` | A company's, platoon's or section's order of battle: each unit under it in reading order, its lead or a vacancy, and its serving troopers by billet, rank and username. |
| `/orbat/{unit}.wiki` | The same rows as a wikitext table, to paste into a page. |

`{unit}` is the unit's number, the one in its patch address. Each is public and read-only, carries only what the
milpacs already show, sets no cookie and is rate limited per address (300 a minute). The order of battle is cached for
5 minutes in the portal, and every answer may be cached for 15 minutes by the wiki and browsers.

The guidon is drawn on the server by `App\Commands\Units\GuidonDrawing`, a copy of `resources/js/lib/guidon.js`. A
Pest test holds it to SVGs the JS draws (`tests/Fixtures/guidon-svgs.json`) and a Vitest spec fails when the JS no
longer draws them: after changing guidon.js, run `node scripts/guidon-fixtures.mjs` and bring the PHP in line.

What S6 does on the wiki, once: allow images from the portal (`$wgAllowExternalImagesFrom`, the portal's address
with a trailing slash), and create the templates in [wiki-templates.md](wiki-templates.md). The order of battle template
needs the External Data extension, allowed to read the portal's address. Without it, paste the `.wiki` table instead.

## CavBot and Discord messages

CavBot (cavbot2, the regiment's Discord bot) can send troopers Discord direct messages for the portal: on the roll
call's signatures step a leader can message everyone still unsigned, or everyone who owes a make-up. It is optional.
Set `CAVBOT_BASE_URL` (the bot's address, no trailing path) and `CAVBOT_API_KEY` (a key the bot's maintainers issue),
then `docker compose up -d` (or `php artisan config:cache`). With either unset, the portal shows no Discord option and
the route answers 404. The portal never holds a Discord token, and never sends a Discord user id: the bot finds each
trooper's Discord account from their forum account. (The roster sync does keep the Discord id Cav's roster reports, in
`troopers.discord_id`, only for the Discord link beside a trooper's name; the departed-data purge clears it.)

If the bot is down or answers an error, the leader reads "CavBot could not be reached. Nothing was sent." and nothing
else waits on it (5 s to connect, 10 s for the answer). Each send the bot took is audited on the week's practice as
`rollcall.discord.unsigned` or `rollcall.discord.makeup`, with the outcome. The same message for the same section and
week is refused for an hour after it went out.

### Endpoint contract, for the cavbot2 maintainers

The portal makes one call per send:

```
POST {CAVBOT_BASE_URL}/portal/direct-messages
Authorization: Bearer {CAVBOT_API_KEY}
Accept: application/json
Content-Type: application/json

{
  "recipients": [{ "forum_user_id": 1234, "username": "Doe.J" }, { "forum_user_id": null, "username": "New.T" }],
  "message": "Please sign your section's roll call for the week ending 18DEC26.",
  "url": "https://7cav.us/threads/...",
  "reason": "rollcall-unsigned"
}
```

- `recipients`: each trooper by forum account. `forum_user_id` is null for a trooper whose forum id the portal has not
  synced yet; match on `username` then. Never empty: the portal does not call with nobody to message.
- `message`: plain text, one or two sentences. `url`: the link to put with it, the roll call thread on the forum, or
  the portal's roll call page when the week has no thread yet.
- `reason`: a short word for the bot's own log: `rollcall-unsigned`, `rollcall-makeup`, `rollcall-sign` (one
  trooper pinged to sign) or `rollcall-post` (a section leader pinged to post).

Answer `200` with:

```
{ "sent": [1234], "unknown": ["New.T"] }
```

each recipient named by `forum_user_id` when the portal sent one, else by `username`. `sent` lists those messaged,
`unknown` those with no Discord account linked to their forum account. The leader reads how many were in `sent` and
the name of each in `unknown`; a recipient in neither list is not mentioned. Any non-2xx status (a wrong key included),
a redirect or a body without a `sent` list reads as "could not be reached". The portal does not retry.

Pings (Epic 9.1) use the same call with one recipient. A leader can ping one unsigned trooper to sign (roll call
posted, running week) and a platoon leader and up can ping a section leader to post (Home, Section progress). The same
ping within the hour asks to confirm, and nobody gets more than 3 pings in 24 hours. Each is audited as
`discord.ping.sign` or `discord.ping.post` and logged in `discord_messages`.

### Messages the portal sends on its own (Epic 9.2 to 9.4)

The same call carries three more kinds of message, each with one recipient, sent once per person and subject
(`discord_messages` is checked first), at most 3 a day per person for each `reason`, and never to someone the portal
knows has no Discord linked. Each is audited as `discord.message.<reason>` with nobody behind it. When the bot cannot be
reached nothing is logged, and the next hourly run (or the queued job's next try, up to 5) sends what is still due.

- **Reminders** (`reminder-sign`, `reminder-report-due`, `reminder-report-overdue`, `reminder-post`), only to those who
  ticked "Reminders" under the bell. Sign the roll call from 24 hours before signatures close (not to anyone on leave
  that week), the weekly or staff report from 24 hours before the deadline and once in the day after it, and the roll
  call not posted from 24 hours before practice.
- **Notifications** (`notification`), only to those who ticked "My notifications" under the bell: a copy of each new
  notification, on the queue, with its text and a full link. Not while an Admin acts as someone, not roll call reply
  alerts (they reach Discord already), and not the bell's reminders for someone who gets Discord reminders.
- **Clock changes** (`clock-change`), to every platoon leader with sections still to confirm, no opt-in. The message
  is several lines (one per section, each with its roll call link), so keep its line breaks.

Opting in is kept per forum account in `discord_subscriptions` (`via` `portal`), so the bot could later opt in
troopers who cannot sign in to the portal; that needs a new endpoint on both sides and is not built.

So the button can say "no Discord account" before anyone presses it, the portal asks daily which forum accounts have
Discord linked:

```
POST {CAVBOT_BASE_URL}/portal/discord-links
Authorization: Bearer {CAVBOT_API_KEY}

{ "forum_user_ids": [1234, 5678] }
```

at most 200 ids a call. Answer `200` with `{ "linked": [1234], "unlinked": [5678] }`. An id in neither list is left as
it was. A send whose answer put the trooper in `unknown` counts as unlinked too, until a later check says otherwise.

## DCS Dragnet

DCS attendance is read from DCS Dragnet (#155), set as the "DCS Dragnet" interface on the DCS game. There is no env
server: an Admin fetches the servers on the Servers page and selects the training one. Until `DRAGNET_BASE_URL` and
`DRAGNET_API_KEY` are set, the game shows as not set up and nothing is called.

### Endpoint contract, for the Dragnet maintainers

Both calls are GET with `Authorization: Bearer <key>`. The portal never writes.

- `GET /servers` answers `{"servers": [{"id": "...", "name": "..."}]}`. The id is what `/presence` takes.
- `GET /presence?server=<id>&start=<ISO 8601 Z>&end=<ISO 8601 Z>` answers
  `{"server": "<id>", "ingested_until": "<ISO 8601 Z>", "players": [{"ucid": "...", "name": "...", "seconds": 3600,
  "forum_name": "...", "milpac_id": 123}]}`. `seconds` is the time on the server inside the window. `forum_name` and
  `milpac_id` are optional and only shown to the leader as a hint; nothing is linked by them.
- `ingested_until` says how far Dragnet has read its logs. When it is before the window's end the capture is recorded
  as failed with `dragnet: behind`, and the leader presses Try again later, so an unread practice is never stored as
  empty. How soon Dragnet catches up after a practice is still an open question.

## Content security policy

Every response carries a `Content-Security-Policy` that lists what a page may load (`SetSecurityHeaders`, sources
in `config/csp.php`). With the default config it reads, on one line:

```
default-src 'self'; script-src 'self' 'nonce-<per request>'; style-src 'self' 'unsafe-inline';
img-src 'self' data: https://7cav.us https://*.7cav.us; font-src 'self'; connect-src 'self'; object-src 'none';
base-uri 'self'; form-action 'self'; frame-ancestors 'none'
```

- Scripts come only from the portal: the built bundles, and the inline theme script and Vite's tags by a nonce that
  changes on every request. Inline styles are allowed, since `<style>` elements are added at runtime (Inertia's
  progress bar) and the framework's plain error pages carry their own; a style cannot run code.
- Images: the portal, `data:` (the guidon) and 7cav.us with its subdomains (rank insignia, BBCode preview images).
- Sign-in is a link to `/auth/redirect`, which redirects to 7cav.us, and sign-out posts to the portal, so
  `form-action 'self'` is enough.
- While `npm run dev` runs on a local machine (`APP_ENV=local` and `public/hot` present), the Vite dev server's
  origin and websocket are allowed as well. Nowhere else.
- A debug error page (`APP_DEBUG=true` and a 5xx) only gets `frame-ancestors 'none'`, so the framework's error page
  still works on a dev box.

To allow another host, add it to the directive that needs it in `config/csp.php` and run `php artisan config:cache`
(or restart the containers). If a page looks broken after a change, the browser console names the blocked source
("Refused to load ...").

Rolling out: the policy ships enforced, and the browser suite fails on any violation. To watch it for a release
first, set `CSP_REPORT_ONLY=true`: browsers then log what they would block in the console and block nothing, while
`frame-ancestors 'none'` stays enforced. There is no report endpoint, so check the console on the main pages, then
set it back to false.

The same middleware sends `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy`,
`Cross-Origin-Opener-Policy` and `Cross-Origin-Resource-Policy` (plus HSTS in production over HTTPS). It runs first,
so the maintenance page, a 413 for an upload over the size limit and CORS preflights carry them too. Two known gaps:

- A page pre-rendered with `php artisan down --render` is served before the app starts, without these headers.
- The `/up` health page shows unstyled: the framework's page loads its styles from a CDN, which the policy blocks. The
  status code is unchanged, so the container health check still passes. Leave the CDN out of the policy.

## Tutorial practice copies

The hands-on tutorial keeps one SQLite file per person in `storage/app/tutorial/` (`user-{id}.sqlite`), plus the
migrated template they are copied from (`template-{hash}.sqlite`). The folder must be writable by the app and kept in
the stack's `data/storage` folder with Docker; losing it only ends open tutorials. The image needs `pdo_sqlite`, which it has. Nothing in it is
real data. The session and the database cache use a second connection to the portal database (`portal_state`, a copy
of the default one), so a tutorial request can save the session while its own access to the real database is
blocked.

## Demo data

To show the portal with history on the real roster, generate a few past weeks of plausible roll call signatures,
Section Practice marks and sent weekly reports. Generated rows are tagged `is_demo`, never touch troopers, units or
users, and skip any week that already holds real records. Leave this off in production.

```bash
# 1. Switch the demo tools on
echo "DEMO_TOOLS=true" >> .env && php artisan config:clear

# 2. Be an Admin and have the org structure imported and the roster synced (see First install)

# 3. Generate 8 completed weeks for a unit's whole subtree (designation or unit id; 1 to 12 weeks)
php artisan portal:demo-history A/1-7 --weeks=8

# Remove it again (only demo rows are deleted)
php artisan portal:demo-history A/1-7 --purge
```

Each week is one audited transaction. Section reports are sent for every generated week; platoon and company reports
for all but the most recent one, so that week's roll-up can be sent live during the demo. The current week is never
touched. Re-running replaces the earlier demo rows with the same deterministic pattern. The audit actor and report
sender is the earliest Admin, or pass `--as=<username>`.

A generated section report does not lock its week's roll call. A real sent report does: once a section's weekly report
for a week is sent, that week's roll call is read-only, unless the report is reopened with *Edit report* before its
deadline (`ReportEditWindow`). Marking over a demo week is how a leader makes it real.

The same tools are on Administration > Demo data (Admin only, shown only while `DEMO_TOOLS=true`, which the page's
header says): pick a unit, choose 1 to 12 weeks back, then Generate, or *Purge this unit's demo data*. Both ask first.
*In the portal now* totals the demo weeks, roll calls, SP marks and reports across every unit, and the last run shows
as a notice under the header, with any weeks it skipped.

## Technical appendix

- Jobs: the timeouts and retries are in the queue worker table above. The roster, LOA, calendar and roll call reply
  jobs are unique jobs, so repeated clicks do not stack runs; a capture never runs twice at once for the same practice.
- Each sync run is recorded in `sync_runs`; the pages read the last good run for their "synced at" notes.
- The import is `app/Commands/Units/ImportOrgStructure.php` and takes a cache lock, so a second import at the same time
  is refused.
