<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Demo tools
    |--------------------------------------------------------------------------
    |
    | Generating and purging demo attendance history (#115): the `portal:demo-history` console
    | command and the Admin-only Settings → Demo data page. Off by default — when false the
    | command refuses to run and the page's routes answer 404, so a production portal never
    | offers to fabricate history.
    |
    */

    'demo_tools' => (bool) env('DEMO_TOOLS', false),

    /*
    |--------------------------------------------------------------------------
    | Version
    |--------------------------------------------------------------------------
    |
    | The release this copy of the portal runs, such as `0.9.1`. The release build bakes it into the Docker image
    | (`PORTAL_VERSION`), and `/version` reports it so a release can check the live site took it. Null outside an
    | image built from a release.
    |
    */

    'version' => env('PORTAL_VERSION') ?: null,

    /*
    |--------------------------------------------------------------------------
    | Sign-in needs a role
    |--------------------------------------------------------------------------
    |
    | The portal is for leadership (13DEC26): a serving trooper gets a session only with a role in it (an Admin, a
    | leader by billet or acting lead, Regimental or battalion HQ staff, S6 HQ, a staff grant or oversight, or HQ staff
    | who send a staff report; `Authorization\PortalRole`). On by default. False lets every serving trooper sign in,
    | as before.
    |
    */

    'sign_in_requires_role' => (bool) env('SIGN_IN_REQUIRES_ROLE', true),

    // Billets that count as leadership for sign-in by their Cav title alone (13DEC26), on top of every command team
    // billet and the S6 HQ titles below. Compared without case; a title also matches when the billet starts with it.
    'sign_in_billet_titles' => ['DEVCOM Lead', 'Lead Support Coordinator', 'RDC Commander'],

    // Random per Playwright run. Even if an e2e route table reaches a public server, the
    // browser-test sign-in cannot be used without the local test browser's scoped cookie.
    'e2e_login_token' => env('E2E_LOGIN_TOKEN', ''),

    /*
    |--------------------------------------------------------------------------
    | Docs
    |--------------------------------------------------------------------------
    |
    | The in-portal guides at `/docs` (#407). Off by default: when false every docs route answers
    | 404 and the shell shows no Docs entry, so half-written guides never reach the regiment while
    | testing runs. Switched on for testers first, then for everyone at rollout (#419).
    |
    */

    // Where the hands-on tutorial keeps each person's practice copy (one SQLite file per user) and the migrated template
    // they are copied from (App\Tutorial\TutorialSandbox). Not an env key: it is part of the app's own storage.
    'tutorial_path' => storage_path('app/tutorial'),

    'docs' => (bool) env('DOCS_ENABLED', false),

    // ICS forum PMs (Epic 11): the ICS page's Send PM, Join the PM and Always add me. Off by default. On, it works only
    // once the PM key is set too (`services.sevencav.pm_api_key`); without it the button stays greyed out. Turning it off
    // hides every option at once without a deploy; what was sent stays sent.
    'forum_pm' => (bool) env('FORUM_PM_ENABLED', false),

    // Where "Was this helpful? No" sends a reader: a forum thread or a mailto: link. Empty hides the link and the
    // page only thanks them; nothing is stored either way (#410).
    'docs_feedback_url' => env('DOCS_FEEDBACK_URL', ''),

    // The folder the guides are read from. Empty means resources/docs; the browser tests point it at a fixed set of
    // guides so they do not change whenever a real guide is edited.
    'docs_path' => env('DOCS_PATH', ''),

    // What the wiki shows from the portal (#888): `/guidons/{unit}.png` and a unit's order of battle at
    // `/orbat/{unit}.json` and `.wiki`. Off by default: every one of those addresses answers 404 until S6 has the wiki
    // ready to show them. The unit patch (`/patches/{unit}.png`) is not behind this switch.
    'wiki_feed' => (bool) env('WIKI_FEED_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated IPs/CIDRs of the load balancer or reverse proxy in front of the app, so the
    | sign-in throttle sees each client's own IP and HSTS sees HTTPS. Empty trusts nothing. Never
    | `*` on an internet-facing host. Read per request by App\Http\Middleware\TrustProxies.
    |
    */

    'trusted_proxies' => env('TRUSTED_PROXIES', ''),

    /*
    |--------------------------------------------------------------------------
    | Week floor
    |--------------------------------------------------------------------------
    |
    | How many Cav weeks back from the current one a rollcall or weekly report may still be
    | written. An older week is refused (the screens answer 404 or 422), so no practice or report
    | row is created for a week long before the portal. The default, 20, matches the roster's
    | attendance matrix, the longest history any screen shows.
    |
    */

    'week_floor_weeks' => (int) env('PORTAL_WEEK_FLOOR_WEEKS', 20),

    /*
    |--------------------------------------------------------------------------
    | First week the portal was in use
    |--------------------------------------------------------------------------
    |
    | A date (Y-m-d) in the first Cav week the portal was used. Nothing before that week is due:
    | no weekly report, staff report or roll call is overdue, owed or counted as missed for it.
    | Left empty, it is the week of the first roster sync that succeeded.
    |
    */

    'first_week' => env('PORTAL_FIRST_WEEK'),

    /*
    |--------------------------------------------------------------------------
    | First week of staff reports
    |--------------------------------------------------------------------------
    |
    | The start (a Saturday, Y-m-d) of the first Cav week a staff report could be filed for. The
    | roster shows an HQ staff member's earlier weeks as "No staff reports yet", never as not sent,
    | and leaves them out of the reports summary.
    |
    */

    'staff_reports_start' => env('PORTAL_STAFF_REPORTS_START', '2026-10-31'),

    /*
    |--------------------------------------------------------------------------
    | The first roster sync starts the placement history
    |--------------------------------------------------------------------------
    |
    | On a new install the placement history is empty when the first roster sync places everyone.
    | On, those first placements start before the history began (`placed_from` null), as the
    | placements migration backfilled them on an install that already had troopers, so nobody is
    | excused as a transfer, listed as new for the ICS or missing from earlier weeks. Off only for
    | the test suite, whose empty database would otherwise read every first placement that way.
    |
    */

    'placement_history_bootstrap' => (bool) env('PORTAL_PLACEMENT_HISTORY_BOOTSTRAP', true),

    /*
    |--------------------------------------------------------------------------
    | Roll call opens on the week whose report is still due
    |--------------------------------------------------------------------------
    |
    | On the Saturday after a week ends, until its report is due at 2359Z, a bare roll call URL
    | opens that closing week for a section that has not sent its report. Off only for the browser
    | tests (APP_ENV=e2e): their server and browser run on the real clock, which cannot be set, so
    | on a Saturday every spec that opens a roll call would land on last week. Pest covers the
    | redirect itself at a fixed time.
    |
    */

    'rollcall_opens_reporting_week' => env('APP_ENV') !== 'e2e',

    /*
    |--------------------------------------------------------------------------
    | Roll call flow cutover
    |--------------------------------------------------------------------------
    |
    | The first Cav week whose roll call follows the explicit cycle (#703): create it with its training date and topic,
    | post it, sign and mark, then close it, which sends the weekly report. Weeks before it keep the three steps. By
    | default (null) it is the one the release recorded: the first Saturday after its migration ran, so the week
    | running at release finishes as it started. A Saturday (`Y-m-d`) here overrides it. False keeps every week on the
    | three steps: so for the browser tests, whose specs walk the three steps on the real clock. A week's flow is fixed
    | when its practice row is made (its first mark, post or create), so a week with a row keeps its flow whatever this
    | says later (`Repositories\RollcallFlow`).
    |
    */

    'rollcall_flow_v2_from' => env('APP_ENV') === 'e2e' ? false : null,

    /*
    |--------------------------------------------------------------------------
    | A new install starts on the new roll call flow
    |--------------------------------------------------------------------------
    |
    | With the recorded cutover (the setting above null), an install where no section has a practice row from before
    | the recorded Saturday has no week to finish on the three steps, so every week takes the new flow, the week
    | running at install included. Off only for the test suite, whose empty database would otherwise read that way.
    |
    */

    'rollcall_flow_new_install' => (bool) env('PORTAL_ROLLCALL_FLOW_NEW_INSTALL', true),

    /*
    |--------------------------------------------------------------------------
    | Admin billet groups
    |--------------------------------------------------------------------------
    |
    | The Cav position groups whose billets may make their holder an Admin. The org import lists every billet in these groups on Settings → Staff grants as
    | pending, and an existing Admin approves each one. A billet moved out of these groups stops
    | making anyone an Admin. Exact Cav group titles; a change here is a change to who may be an
    | Admin, so it ships through review like any other code.
    |
    */

    'admin_billet_groups' => ['Regimental HQ'],

    /*
    | Single billets that may make their holder an Admin although the rest of their Cav group may not, by exact
    | trimmed title. The S6 leadership sits in Cav's "Support Attachment" group with S1, S2 and others. A billet
    | renamed in Cav to a title not listed here stops making anyone an Admin, like a group move.
    */

    'admin_billet_titles' => ['S6 1IC', 'S6 2IC'],

    /*
    |--------------------------------------------------------------------------
    | Practice presence minimum
    |--------------------------------------------------------------------------
    |
    | How many minutes a trooper must be on a practice's server inside its one-hour window to count as
    | attending it (#558): present at their own section's practice, or a make-up at another section's.
    | A late joiner can still count, so it is under the hour. Battalion HQ staff can set their own
    | battalion's minimum on its roster page; a battalion without one uses this.
    |
    */

    'presence_minimum_minutes' => 40,

    /*
    |--------------------------------------------------------------------------
    | Joint Service Achievement Medal candidates
    |--------------------------------------------------------------------------
    |
    | The roster's "Guests at our practices" panel marks a guest as a JSAM candidate when, over the
    | last `window_weeks` Cav weeks (the current one included), they attended at least `min_visits`
    | practices of the viewed unit's sections while not assigned to them, and their own SP % over the
    | same window (the one KPI definition, AD-21, so LOA weeks leave it as everywhere else) is at
    | least `min_own_sp_percent`. S1 may change them. The
    | portal never awards: the commander of the benefited unit recommends.
    |
    */

    'jsam' => [
        'min_visits' => (int) env('JSAM_MIN_VISITS', 3),
        'min_own_sp_percent' => (int) env('JSAM_MIN_OWN_SP_PERCENT', 75),
        'window_weeks' => (int) env('JSAM_WINDOW_WEEKS', 12),
    ],

    /*
    |--------------------------------------------------------------------------
    | Changelog
    |--------------------------------------------------------------------------
    |
    | The usernames that may write the changelog at /changelog, compared without case. Only they add, edit, delete and
    | import entries and dismiss the "Changelog outdated" bar, and only while signed in as themselves.
    |
    | `changelog_deploy_id` overrides the deploy id the outdated bar compares (the asset build version Inertia uses):
    | null uses that version, a string is used as the id, and false means there is none, so the bar never shows.
    |
    | `changelog_deploy_marker` is the file whose modified time is shown to Admins as "Last deployed": the Vite manifest,
    | written by every front-end build a deploy runs.
    |
    */

    'changelog_editors' => ['Grayson.J', 'Laui.M'],

    'changelog_deploy_id' => null,

    /*
    |--------------------------------------------------------------------------
    | Roadmap
    |--------------------------------------------------------------------------
    |
    | `roadmap_editors`: the forum user ids (not usernames, which can be changed) that keep the roadmap at /roadmap.
    | They add, plan, edit and remove topics and write the epics, only while signed in as themselves.
    |
    | `roadmap_contributor_billets`: S6 HQ, by exact Cav billet title (compared without case). A serving trooper on one
    | of them may add a topic, which lands in Topics for an editor to plan.
    |
    | `roadmap_open_to_admins`: whether Admins may also read the board (never write it). Off: only the editors and S6 HQ
    | see it. Nobody else ever does.
    |
    */

    'roadmap_editors' => [
        8873, // Grayson.J
        6366, // Laui.M
    ],

    'roadmap_contributor_billets' => ['S6 1IC', 'S6 2IC'],

    'roadmap_open_to_admins' => true,

    'changelog_deploy_marker' => public_path('build/manifest.json'),

    /*
    |--------------------------------------------------------------------------
    | Who may add units
    |--------------------------------------------------------------------------
    |
    | 'admin' (the default for now): only Admins add units on Org structure. 'leaders': the scoped rule as well, so
    | leaders and overseers two echelons above the new unit and Regimental HQ staff may add too, and the leader who
    | added a unit may undo it within the hour (ScopeResolver::mayAddUnit, mayUndoAddUnit). Moving stays Admin only.
    |
    */

    'unit_add_scope' => 'admin',

    /*
    |--------------------------------------------------------------------------
    | Feed failure alerts
    |--------------------------------------------------------------------------
    |
    | When an attendance feed (a CRCON, BattleMetrics or Nightwatch source of a game) fails this many reads in a row, the
    | holders of `billets` (S6 1IC, S6 2IC, by exact Cav billet title, compared without case) are told in the bell, once
    | for that run of failures, and again when it answers. Every read counts: a capture after a practice and an Admin's
    | Test connection. 0 turns the alert off.
    |
    */

    'feed_alerts' => [
        'after_failures' => (int) env('FEED_ALERT_AFTER_FAILURES', 3),
        'billets' => ['S6 1IC', 'S6 2IC'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sync failure alerts
    |--------------------------------------------------------------------------
    |
    | When one of the syncs below fails, or finishes with problems (a partial run), this many runs in a row, the holders
    | of `billets` (S6 1IC, S6 2IC) are told in the bell, once for that streak, and again when a run is clean. A daily
    | sync (`daily`) is told after its first bad run, as three would take three days. `portal:check-syncs` looks every
    | 10 minutes. 0 turns the alert off. Each sync has the name the message gives it and the page its link opens.
    |
    */

    'sync_alerts' => [
        'after_failures' => (int) env('SYNC_ALERT_AFTER_FAILURES', 3),
        'billets' => ['S6 1IC', 'S6 2IC'],
        'sources' => [
            'roster' => ['label' => 'The roster sync', 'route' => 'settings.roster-sync', 'params' => []],
            'loa' => ['label' => 'The LOA sync', 'route' => 'settings.roster-sync', 'params' => ['tab' => 'loa']],
            'calendar' => ['label' => 'The calendar sync', 'route' => 'settings.roster-sync', 'params' => []],
            'rollcall-replies' => ['label' => 'The read of roll call replies', 'route' => 'settings.roster-sync', 'params' => []],
            'qualifications' => ['label' => 'The skill badge sync', 'route' => 'settings.roster-sync', 'params' => [], 'daily' => true],
            'discord-links' => ['label' => 'The Discord link check', 'route' => 'settings.roster-sync', 'params' => [], 'daily' => true],
            'game-identities' => ['label' => 'The game ID auto-link', 'route' => 'game-identities.index', 'params' => [], 'daily' => true],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sensitive bug reports
    |--------------------------------------------------------------------------
    |
    | `/security/report` (the link in public/.well-known/security.txt) opens a 7cav.us direct message to these.
    | `contacts`: forum usernames it always goes to. `contact_billets`: Cav billet titles (compared trimmed, without
    | case) whose serving holders are added when the link is opened, so it follows the S6 leadership. A name already in
    | the list is not repeated.
    |
    */

    'security' => [
        'contacts' => ['Grayson.J', 'Laui.M'],
        'contact_billets' => ['S6 1IC', 'S6 2IC'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Server statistics
    |--------------------------------------------------------------------------
    |
    | `portal:collect-server-stats` reads every selected game server, public and training, once an hour and keeps who
    | was on it for the Server stats page. `enabled` false stops the hourly read (the page keeps what it has).
    | `catch_up_hours`: how many past hours a run fills in when a read failed or the scheduler was down (Nightwatch
    | keeps 48 hours, so more than 47 cannot be read there). `retention_days`: hours older than this are deleted daily.
    |
    */

    'server_stats' => [
        'enabled' => (bool) env('SERVER_STATS_ENABLED', true),
        'catch_up_hours' => (int) env('SERVER_STATS_CATCH_UP_HOURS', 6),
        'retention_days' => (int) env('SERVER_STATS_RETENTION_DAYS', 365),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention of departed troopers' data (#1089)
    |--------------------------------------------------------------------------
    |
    | How many days after a trooper left every serving roster (`troopers.departed_at`) the daily `portal:purge-departed`
    | removes each kind of their data. Every period is unset until S1 agrees it, and unset means never: with nothing set
    | the command removes nothing. A value that is not a whole number of days (or below the minimum) is refused: that
    | kind is never removed, and the command says so and exits with an error (PurgeDepartedDataHandler::periods()).
    |
    | `game_identities_days`: game IDs linked to the trooper, and the IDs a leader rejected for them. Deleted.
    | `loa_details_days`: the forum text an LOA was read from (excerpt, username, dates as written). The LOA's dates stay:
    |     past weeks' KPIs read them.
    | `identity_days`: the trooper's name, forum account, rank, billet and MOS. The row and its milpac id stay, with the
    |     attendance, placements and staff reports the past weeks' totals count, under `#<milpac id>`.
    | `loa_details_days` and `identity_days` are at least 366: the daily full LOA sync re-reads a year of leave threads,
    |     and would write the forum text of a newer thread back, or lose its link to a trooper whose name was cleared.
    | `unadmitted_users_days`: portal accounts with no Cav profile linked and no Admin flag, whose last sign-in (or
    |     refusal) is older than this. Deleted.
    |
    */

    'retention' => [
        'game_identities_days' => env('RETENTION_GAME_IDENTITIES_DAYS'),
        'loa_details_days' => env('RETENTION_LOA_DETAILS_DAYS'),
        'identity_days' => env('RETENTION_IDENTITY_DAYS'),
        'unadmitted_users_days' => env('RETENTION_UNADMITTED_USERS_DAYS'),
    ],

];
