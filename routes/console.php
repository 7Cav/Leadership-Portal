<?php

use App\Authorization\ScopeResolver;
use App\Commands\Attendance\ReadRollcallRepliesHandler;
use App\Commands\Capture\BackfillPracticeCaptures;
use App\Commands\Capture\CaptureEventHandler;
use App\Commands\Capture\CaptureEventsDue;
use App\Commands\Capture\CapturePracticesDue;
use App\Commands\Capture\CaptureSectionPracticeHandler;
use App\Commands\Courses\CourseCensus;
use App\Commands\Demo\GenerateDemoHistory;
use App\Commands\Demo\GenerateDemoHistoryHandler;
use App\Commands\Demo\PurgeDemoHistory;
use App\Commands\Demo\PurgeDemoHistoryHandler;
use App\Commands\GameIdentities\AutoLink\LinkMissingIdentitiesHandler;
use App\Commands\Guests\ApplyGuestMakeupsDue;
use App\Commands\MasterReportSheet\SendToMasterReportSheet;
use App\Commands\MasterReportSheet\SendToMasterReportSheetHandler;
use App\Commands\PortalRoleGrants\ExpireEndedStaffGrants;
use App\Commands\Practices\SendClockChangeMessages;
use App\Commands\Reminders\SendDiscordReminders;
use App\Commands\Reminders\SendReminders;
use App\Commands\Retention\PurgeDepartedData;
use App\Commands\Retention\PurgeDepartedDataHandler;
use App\Commands\ServerStats\CollectServerStats;
use App\Commands\Syncs\SyncFailureAlerts;
use App\Commands\Units\ImportWikiPatchesHandler;
use App\Commands\Users\SetAdminFlag;
use App\Jobs\CaptureEventJob;
use App\Jobs\CaptureSectionPracticeJob;
use App\Jobs\LinkMissingIdentitiesJob;
use App\Jobs\ReadRollcallRepliesJob;
use App\Jobs\SendToMasterReportSheetJob;
use App\Jobs\SyncCalendarJob;
use App\Jobs\SyncDiscordLinksJob;
use App\Jobs\SyncLoasJob;
use App\Jobs\SyncQualificationsJob;
use App\Jobs\SyncRosterJob;
use App\Models\ChangelogEntry;
use App\Models\PageVisit;
use App\Models\Trooper;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\ChangelogRepository;
use App\Repositories\NotificationRepository;
use App\Repositories\PageVisitRepository;
use App\Repositories\ServerStatsRepository;
use App\Repositories\StaffReportRepository;
use App\Repositories\TrooperRepository;
use App\Repositories\UnitRepository;
use App\Repositories\UserRepository;
use App\Repositories\WeeklyReportRepository;
use App\Support\Time\WeekLabel;
use App\Support\Time\WeekOf;
use App\Sync\SyncDiscordLinksHandler;
use App\Tutorial\TutorialSandbox;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

// The syncs (Stories 2.4, 4.2), as commands so the scheduler and an operator start them the same way. Each queues
// its job stamped as triggered by `system` (the manual-trigger controllers dispatch the same jobs with a user id);
// `--now` runs it in the foreground instead, for a first sync or a check without a queue worker.
// `--accept-departures` lets one run through that departs more troopers than the partial-answer guard allows (#1020):
// only for a real mass departure, after checking Cav's rosters by hand.
Artisan::command('portal:sync-roster {--now : Run the sync in the foreground instead of queueing it}
    {--accept-departures : Let this one run depart more troopers than the partial-answer guard allows}', function () {
    $job = new SyncRosterJob(acceptDepartures: (bool) $this->option('accept-departures'));
    $this->option('now') ? dispatch_sync($job) : dispatch($job);

    $this->info($this->option('now') ? 'Roster sync finished.' : 'Roster sync queued.');

    return 0;
})->purpose('Sync the roster from the Cav API (queued unless --now)');

// Refuses on an install with neither the roster API key (LOA) nor a forum key and ELOA section (ELOA), instead of
// recording a failed run.
Artisan::command('portal:sync-loas {--full : Read the whole year of leave and remove what the forum no longer has, not just the last two weeks and new ELOA threads}
    {--now : Run the sync in the foreground instead of queueing it}
    {--accept-deletes : With --full, let this one run delete more stored LOAs than the short-list guard allows}', function () {
    if (! SyncLoasJob::isConfigured()) {
        $this->error('The LOA sync is not configured. Set CAV_API_KEY in .env (a key with the read:loas scope), or a forum key and an ELOA section for ELOA alone.');

        return 1;
    }

    $full = (bool) $this->option('full');
    // Only a full run deletes anything, so the flag means nothing without --full (#1027).
    $acceptDeletes = $full && (bool) $this->option('accept-deletes');
    $this->option('now')
        ? SyncLoasJob::dispatchSync('system', $full, acceptDeletes: $acceptDeletes)
        : SyncLoasJob::dispatch('system', $full, acceptDeletes: $acceptDeletes);

    $this->info(($full ? 'Full LOA sync' : 'LOA sync').($this->option('now') ? ' finished.' : ' queued.'));

    return 0;
})->purpose('Sync leave (LOA/ELOA) threads from the forum (queued unless --now)');

// Capture each section practice after it ends (#393): sections with a practice slot, a game and a training server it
// can read, whose one-hour window ended this Cav week and was not captured or tried yet. Each capture is queued as
// triggered by `system` and recorded in sync_runs; `--dry-run` lists what would be queued and why the others are not.
Artisan::command('portal:capture-practices {--dry-run : List what would be queued and why sections are skipped, and queue nothing}', function (CapturePracticesDue $due) {
    $dryRun = (bool) $this->option('dry-run');
    $answer = $due->at(CarbonImmutable::now(), $dryRun);

    foreach ($answer['due'] as $row) {
        $capture = $row['capture'];
        $span = $capture->windowStart->format('D d M Hi').'Z to '.$capture->windowEnd->format('Hi').'Z';

        if (! $dryRun) {
            CaptureSectionPracticeJob::dispatch($capture);
            $due->markQueued($capture->sectionPracticeId);
        }

        $this->line(($dryRun ? 'Would queue ' : 'Queued ')."{$row['section']}: {$span}");
    }

    foreach ($answer['skipped'] as $row) {
        $this->line("Skipped {$row['section']}: {$row['reason']}");
    }

    $this->info(sprintf('%d %s, %d skipped.', count($answer['due']), $dryRun ? 'would be queued' : 'queued', count($answer['skipped'])));

    return 0;
})->purpose('Queue a capture of each section practice that has ended and was not captured yet');

// The overlap lock expires with the interval (#1031): left at the 24-hour default, a run killed by a deploy would skip
// every capture until the next day.
Schedule::command('portal:capture-practices')->everyTenMinutes()->withoutOverlapping(10);

// The makeups of guests added by hand before their host practice was over (#634): written once its hour has ended.
Artisan::command('portal:guest-makeups', function (ApplyGuestMakeupsDue $due) {
    $this->info(sprintf('%d guest make-ups recorded.', $due->at(CarbonImmutable::now())));

    return 0;
})->purpose('Record the make-ups of guests added before their host practice was over');

Schedule::command('portal:guest-makeups')->everyTenMinutes()->withoutOverlapping(10);

// Operations, FTXs and S7 classes read from the game servers (#891): each calendar event that ended in the last eight
// days and was not read cleanly yet, once for each game that files it as one of those, over the event's own length on
// the calendar. Queued as triggered by `system`; `--now` reads in the foreground, `--dry-run` lists what would be read
// and why the others are skipped.
Artisan::command('portal:capture-events {--dry-run : List what would be read and why events are skipped, and read nothing}
    {--now : Read in the foreground instead of queueing}', function (CaptureEventsDue $due, CaptureEventHandler $handler) {
    $dryRun = (bool) $this->option('dry-run');
    $answer = $due->at(CarbonImmutable::now());

    foreach ($answer['due'] as $row) {
        if ($dryRun) {
            $this->line("Would read {$row['event']}");

            continue;
        }

        if ($this->option('now')) {
            $result = $handler->handle($row['capture']);
            $this->line(sprintf('Read %s: %s', $row['event'], $result->captured
                ? "{$result->seen} seen, {$result->madeUp} make-ups"
                : 'not read, '.implode('; ', $result->reasons)));

            continue;
        }

        CaptureEventJob::dispatch($row['capture']);
        $due->markQueued($row['capture']);
        $this->line("Queued {$row['event']}");
    }

    foreach ($answer['skipped'] as $row) {
        $this->line("Skipped {$row['event']}: {$row['reason']}");
    }

    $this->info(sprintf('%d %s, %d skipped.', count($answer['due']), $dryRun ? 'would be read' : ($this->option('now') ? 'read' : 'queued'), count($answer['skipped'])));

    return 0;
})->purpose('Read ended operations, FTXs and S7 classes from the game servers as make-up data');

Schedule::command('portal:capture-events')->hourlyAt(20)->withoutOverlapping(30);

// Capture past practices again over their slot's hour (#558), so a section that set its slot after practising gets
// the present marks and make-ups a live run would have given. Every unlocked week from the week floor, run here in the
// foreground through the live capture (one `sync_runs` row each). `--dry-run` reads the servers and lists who would be
// marked present and who would get a make-up, and writes nothing.
Artisan::command('portal:backfill-practice-captures {--dry-run : Read the servers and list what would be marked, and write nothing}', function (BackfillPracticeCaptures $backfill, CaptureSectionPracticeHandler $handler, TrooperRepository $troopers) {
    $dryRun = (bool) $this->option('dry-run');
    $plan = $backfill->at(CarbonImmutable::now(), $dryRun);

    foreach ($plan['due'] as $row) {
        $capture = $row['capture'];
        $span = $capture->windowStart->format('D d M Hi').'Z to '.$capture->windowEnd->format('Hi').'Z';

        if ($dryRun) {
            $preview = $handler->preview($capture, $row['practice']);
            $names = fn (array $ids) => $ids === [] ? 'none' : implode(', ', $troopers->byIds($ids)->map(fn (Trooper $t) => $t->display_name)->all());
            $this->line($preview === null
                ? "Would capture {$row['section']} {$span}: a server could not be read"
                : sprintf('Would capture %s %s: present %s; make-up %s', $row['section'], $span, $names($preview['present']), $names($preview['makeups'])));

            continue;
        }

        $result = $handler->handle($capture);
        $this->line(sprintf('Captured %s %s: %s', $row['section'], $span, $result->captured ? 'done' : ($result->weekLocked ? 'week locked' : 'not captured, '.implode('; ', $result->unavailableReasons))));
    }

    foreach ($plan['skipped'] as $row) {
        $this->line("Skipped {$row['section']} week of {$row['week']}: {$row['reason']}");
    }

    $this->info(sprintf('%d %s, %d skipped.', count($plan['due']), $dryRun ? 'would be captured' : 'captured', count($plan['skipped'])));

    return 0;
})->purpose('Capture past practices again over their slot hour, giving the marks and make-ups a live run would');

// Hourly roster sync, and the leave sync offset to a quarter past so the two do not start together. The leave
// sync only runs once the roster API key is configured (it reads dated leave from there; ELOA also needs the forum
// key and sections, and is skipped without them), so an install without it does not log a refused run every hour.
Schedule::command('portal:sync-roster')->hourly();
Schedule::command('portal:sync-loas')->hourlyAt(15)->when(fn () => SyncLoasJob::isConfigured());

// A daily full run: an hourly run asks the roster API for the last two weeks of leave and reads only the ELOA threads posted since
// the last run, so a post edited after that (an ELOA extended, say) is caught here, and this is the run that reads the whole year
// and deletes the leave whose thread is gone.
Schedule::command('portal:sync-loas --full')->dailyAt('03:30')->when(fn () => SyncLoasJob::isConfigured());

// The signatures in the roll call threads' replies: each posted week whose report is not sent yet has its thread read
// and every trooper's latest reply set as their signature, never over one a leader set by hand. Hourly at a quarter to,
// away from the roster and leave syncs, and only with a forum API key. `--now` runs it in the foreground.
Artisan::command('portal:read-rollcall-replies {--now : Run the read in the foreground instead of queueing it}', function (ReadRollcallRepliesHandler $handler) {
    if (! ReadRollcallRepliesHandler::isConfigured()) {
        $this->error('The roll call replies cannot be read: set SEVENCAV_FORUM_API_KEY in .env.');

        return 1;
    }

    if ($this->option('now')) {
        $this->info($handler->handle()->summary());

        return 0;
    }

    ReadRollcallRepliesJob::dispatch();
    $this->info('Roll call reply read queued.');

    return 0;
})->purpose('Read the signatures from the roll call thread replies (queued unless --now)');

Schedule::command('portal:read-rollcall-replies')->hourlyAt(45)->when(fn () => ReadRollcallRepliesHandler::isConfigured());

// Which troopers have a Discord account linked in CavBot (Epic 9): asked daily so a ping button can say "no Discord
// account" before anyone presses it. Only with a CavBot key. `--now` runs it in the foreground.
Artisan::command('portal:sync-discord-links {--now : Run the check in the foreground instead of queueing it}', function (SyncDiscordLinksHandler $handler) {
    if (! SyncDiscordLinksHandler::isConfigured()) {
        $this->error('The Discord link check is not configured: set CAVBOT_BASE_URL and CAVBOT_API_KEY in .env.');

        return 1;
    }

    if ($this->option('now')) {
        $handler->handle();
        $this->info('Discord links checked.');

        return 0;
    }

    SyncDiscordLinksJob::dispatch();
    $this->info('Discord link check queued.');

    return 0;
})->purpose('Ask CavBot which serving troopers have a Discord account linked (queued unless --now)');

Schedule::command('portal:sync-discord-links')->dailyAt('04:20')->when(fn () => SyncDiscordLinksHandler::isConfigured());

// The 7Cav calendar (#751): read from the forum's public export and cached, so the roll call lists the week's events
// without waiting on the forum. Hourly, at ten to the hour, away from the roster and leave syncs; `--now` runs it in the
// foreground, for a first read or a check without a queue worker.
Artisan::command('portal:sync-calendar {--now : Run the sync in the foreground instead of queueing it}', function () {
    $this->option('now') ? SyncCalendarJob::dispatchSync() : SyncCalendarJob::dispatch();

    $this->info($this->option('now') ? 'Calendar sync finished.' : 'Calendar sync queued.');

    return 0;
})->purpose('Read the 7Cav calendar from the forum into the portal (queued unless --now)');

Schedule::command('portal:sync-calendar')->hourlyAt(50);

// The skill badges on the milpacs (`{{qualification}}` on the roll call): read from the full roster, which is far larger
// than the hourly roster sync's, so once a day, early, away from the other daily jobs. `--now` runs it in the
// foreground, for a first read or a check without a queue worker.
Artisan::command('portal:sync-qualifications {--now : Run the sync in the foreground instead of queueing it}', function () {
    $this->option('now') ? SyncQualificationsJob::dispatchSync() : SyncQualificationsJob::dispatch();

    $this->info($this->option('now') ? 'Qualification sync finished.' : 'Qualification sync queued.');

    return 0;
})->purpose('Read the skill badges on the milpacs from the Cav API (queued unless --now)');

Schedule::command('portal:sync-qualifications')->dailyAt('03:50');

// The sync failure alert: tells the S6 1IC and 2IC in the bell when a sync above keeps failing or finishing with
// problems, and when it works again (`portal.sync_alerts`). It reads only `sync_runs`, so it runs in the scheduler itself
// and needs no queue worker.
Artisan::command('portal:check-syncs', function (SyncFailureAlerts $alerts) {
    $sent = $alerts->handle();
    $this->info($sent === 0 ? 'Syncs checked, nothing to tell.' : "Syncs checked, {$sent} bell message(s) sent.");

    return 0;
})->purpose('Tell S6 in the bell when a sync keeps failing, and when it works again');

Schedule::command('portal:check-syncs')->everyTenMinutes()->withoutOverlapping(10);

// Link each trooper with no game identity to the ID their recent sessions on the training servers name beyond doubt
// (#1002): the captured practices first, then the servers read live. Nightly at 04:45, after the other daily jobs.
// `--now` runs it in the foreground; `--dry-run` reads the same, lists what it would link and why the others were left,
// and writes nothing.
Artisan::command('portal:link-game-identities {--now : Run it in the foreground instead of queueing it}
    {--dry-run : List what would be linked and why the others were left, and write nothing}', function (LinkMissingIdentitiesHandler $handler) {
    if (! $this->option('now') && ! $this->option('dry-run')) {
        LinkMissingIdentitiesJob::dispatch();
        $this->info('Game identity link queued.');

        return 0;
    }

    $result = $handler->handle(dryRun: (bool) $this->option('dry-run'));

    foreach ($result->linked as $row) {
        $this->line(($result->dryRun ? 'Would link ' : 'Linked ')."{$row['trooper']} on {$row['game']}: {$row['platformId']} ({$row['sessions']} sessions)");
    }

    foreach ($result->doubtful as $row) {
        $this->line("Left {$row['trooper']} on {$row['game']}: {$row['reason']}");
    }

    $this->info($result->summary());

    return 0;
})->purpose('Link troopers to the game IDs their training server sessions name beyond doubt (queued unless --now or --dry-run)');

Schedule::command('portal:link-game-identities')->dailyAt('04:45');

// Send the reports to S6 HQ's Master report sheet (#185) that never went there: those sent before the endpoint was set
// up, or whose every retry failed. Each is queued as at a send. `--weeks` is how many Cav weeks back, this one
// included; `--all` queues every sent report in them, and only those changed since they went are sent again.
// `--dry-run` lists the counts and queues nothing. Run by hand, never scheduled.
Artisan::command('portal:send-to-master-sheet {--weeks=4 : How many Cav weeks back, this one included}
    {--all : Queue every sent report in those weeks, not only those that never went; unchanged ones are not sent again}
    {--dry-run : Count what would be queued and queue nothing}', function (SendToMasterReportSheetHandler $handler, StaffReportRepository $staffReports, WeeklyReportRepository $weeklyReports, UnitRepository $units) {
    if (! $handler->isConfigured()) {
        $this->error('The Master report sheet is not configured: set MASTER_REPORT_SHEET_URL (https) and MASTER_REPORT_SHEET_API_KEY.');

        return 1;
    }

    $weeks = max(1, (int) $this->option('weeks'));
    $last = WeekOf::start(CarbonImmutable::now());
    $first = $last->subWeeks($weeks - 1);
    $neverSent = ! $this->option('all');
    $sections = $units->tree()->filter(fn ($unit) => $unit->type === UnitType::Section)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

    $staff = $staffReports->idsBetween($first, $last, $neverSent);
    $weekly = $weeklyReports->sentWithin($sections, $first, $last)
        ->filter(fn ($report) => ! $report->is_demo && (! $neverSent || $report->master_sheet_digest === null))
        ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

    $what = count($staff).' staff '.(count($staff) === 1 ? 'report' : 'reports').' and '.count($weekly).' section '.(count($weekly) === 1 ? 'report' : 'reports')
        .' from '.WeekLabel::date($first).' to '.WeekLabel::date($last->addDays(6));

    if ($this->option('dry-run')) {
        $this->info("Would queue {$what}.");

        return 0;
    }

    foreach ($staff as $id) {
        SendToMasterReportSheetJob::dispatch(new SendToMasterReportSheet(SendToMasterReportSheet::STAFF_REPORT, $id));
    }

    foreach ($weekly as $id) {
        SendToMasterReportSheetJob::dispatch(new SendToMasterReportSheet(SendToMasterReportSheet::WEEKLY_REPORT, $id));
    }

    $this->info("Queued {$what}.");

    return 0;
})->purpose('Send the reports that never went to the Master report sheet (--all: every sent report; --dry-run: count only)');

// The activity log keeps 30 days (#382). Deleted in chunks so the prune never holds a long lock on a table every page
// view writes to. Daily, at a quiet hour away from the 03:30 leave sync.
Artisan::command('portal:prune-page-visits', function (PageVisitRepository $visits) {
    $deleted = $visits->pruneBefore(now()->subDays(PageVisit::RETENTION_DAYS));

    $this->info("Deleted {$deleted} page ".($deleted === 1 ? 'visit' : 'visits').' older than '.PageVisit::RETENTION_DAYS.' days.');

    return 0;
})->purpose('Delete activity-log page visits older than '.PageVisit::RETENTION_DAYS.' days');

Schedule::command('portal:prune-page-visits')->dailyAt('04:15');

// Bell reminders before something is late (SendReminders): reports due on the deadline day, a roll call not posted the
// day before practice. Each person gets each one once a week, so running hourly only picks up what newly fell due.
// The same run sends the Discord reminders (SendDiscordReminders, Epic 9.3) to those who asked for them, when CavBot is
// set up: sign the roll call, report due or overdue, roll call not posted.
Artisan::command('portal:send-reminders', function (SendReminders $reminders, SendDiscordReminders $discord) {
    $sent = $reminders->handle(CarbonImmutable::now());
    $onDiscord = $discord->handle(CarbonImmutable::now());

    $this->info("Sent {$sent} ".($sent === 1 ? 'reminder' : 'reminders').", {$onDiscord} on Discord.");

    return 0;
})->purpose('Send the bell and Discord reminders for reports due and roll calls not posted or signed');

Schedule::command('portal:send-reminders')->hourlyAt(5)->withoutOverlapping(10);

// Clock changes on Discord (SendClockChangeMessages, Epic 9.2): a platoon leader whose sections' practice slots still
// wait for a keep-or-move answer gets a CavBot direct message in the week before the change and the week of it, only
// for the sections not confirmed yet. Does nothing without CavBot, or in a week with no clock change near it.
Artisan::command('portal:clock-change-messages', function (SendClockChangeMessages $messages) {
    $sent = $messages->handle(CarbonImmutable::now());

    $this->info("Messaged {$sent} platoon ".($sent === 1 ? 'leader' : 'leaders').' about a clock change.');

    return 0;
})->purpose('Message platoon leaders on Discord about practice slots to confirm for a clock change');

Schedule::command('portal:clock-change-messages')->hourlyAt(25)->withoutOverlapping(10);

// A notification in the bell is deleted 14 days after it was read; unread ones stay. Daily, after the page-visit prune.
Artisan::command('portal:prune-notifications', function (NotificationRepository $notifications) {
    $deleted = $notifications->pruneReadBefore(now()->subDays(14));

    $this->info("Deleted {$deleted} ".($deleted === 1 ? 'notification' : 'notifications').' read more than 14 days ago.');

    return 0;
})->purpose('Delete notifications read more than 14 days ago');

Schedule::command('portal:prune-notifications')->dailyAt('04:30');

// Departed troopers' data past its retention period, and portal accounts never admitted (#1089): see
// `config('portal.retention')` for what each period removes or anonymises. Every period is unset until S1 agrees it,
// and an unset one removes nothing, so until then a run does nothing. `--dry-run` counts what would go and writes
// nothing. Daily, after the notification prune and before the failed-job prune.
Artisan::command('portal:purge-departed {--dry-run : Count what would be removed, and write nothing}', function (PurgeDepartedDataHandler $handler) {
    $result = $handler->handle(new PurgeDepartedData(CarbonImmutable::now(), (bool) $this->option('dry-run')));

    // A period set to something it cannot read is never applied, and fails the run so the scheduler's log shows it.
    $refused = $result->invalid === [] ? null
        : 'Refused retention periods, never applied: '.implode(', ', $result->invalid).'. Each must be a whole number of days, at least '
            .implode(', ', array_map(fn ($key) => "{$key} ".PurgeDepartedDataHandler::MINIMUM_DAYS[$key], $result->invalid)).'.';

    if ($result->isOff()) {
        $refused === null
            ? $this->info('No retention period is set (portal.retention), so nothing was removed.')
            : $this->error($refused);

        return $refused === null ? 0 : 1;
    }

    foreach ($result->lines() as $line) {
        $this->line($line);
    }

    $this->info($result->dryRun ? 'Dry run: nothing was written.' : 'Done.');

    if ($refused !== null) {
        $this->error($refused);

        return 1;
    }

    return 0;
})->purpose('Remove or anonymise departed troopers\' data past its retention period, and accounts never admitted');

Schedule::command('portal:purge-departed')->dailyAt('04:32')->withoutOverlapping(60);

// Failed queue jobs are kept a week to look into, then pruned, so the table does not grow for ever.
Schedule::command('queue:prune-failed', ['--hours' => 168])->dailyAt('04:35');

// Changelog entries a delete all removed can be restored for 72 hours. After that the page already treats them as gone;
// this removes the rows. Hourly, so none stay much past the window.
Artisan::command('portal:purge-changelog', function (ChangelogRepository $changelog) {
    $purged = $changelog->purgeDeleted(now());

    $this->info("Removed {$purged} deleted changelog ".($purged === 1 ? 'entry' : 'entries').' past the '.ChangelogEntry::RESTORE_HOURS.' hour restore window.');

    return 0;
})->purpose('Remove changelog entries deleted more than '.ChangelogEntry::RESTORE_HOURS.' hours ago');

Schedule::command('portal:purge-changelog')->hourlyAt(40);

// Staff grants set to end are revoked for good once their end date passes, each with an audited entry. They already
// gave no scope from that moment (the scope leaves them out); this removes the row on the record. Grants that renew are
// kept, lapsed, until someone renews them.
Artisan::command('portal:expire-staff-grants', function (ExpireEndedStaffGrants $expire) {
    $revoked = $expire->handle(now());

    $this->info("Revoked {$revoked} staff ".($revoked === 1 ? 'grant' : 'grants').' past their end date.');

    return 0;
})->purpose('Revoke staff grants whose end date has passed');

Schedule::command('portal:expire-staff-grants')->everyFiveMinutes()->withoutOverlapping(5);

// Server statistics: who was on every selected game server, public and training, each hour. Five past the hour, after
// the hour has ended; a failed or missed hour is caught up by a later run (`portal.server_stats.catch_up_hours`).
// SERVER_STATS_ENABLED=false stops the read; the page keeps what was stored.
Artisan::command('portal:collect-server-stats', function (CollectServerStats $collect) {
    $result = $collect->at(CarbonImmutable::now());

    foreach ($result['skipped'] as $skipped) {
        $this->line("Skipped {$skipped}");
    }

    $this->info(sprintf('%d server %s read, %d failed.', $result['read'], $result['read'] === 1 ? 'hour' : 'hours', $result['failed']));

    return 0;
})->purpose('Read who was on each selected game server in the past hours, for the server stats');

Schedule::command('portal:collect-server-stats')->hourlyAt(5)->withoutOverlapping(60)->when(fn () => (bool) config('portal.server_stats.enabled'));

// Server statistics are kept `portal.server_stats.retention_days` (365 by default), then deleted. Daily, at a quiet hour.
Artisan::command('portal:prune-server-stats', function (ServerStatsRepository $stats) {
    $days = max(1, (int) config('portal.server_stats.retention_days', 365));
    $deleted = $stats->pruneBefore(CarbonImmutable::now('UTC')->subDays($days));

    $this->info("Deleted {$deleted} server player ".($deleted === 1 ? 'hour' : 'hours')." older than {$days} days.");

    return 0;
})->purpose('Delete server statistics older than the retention');

Schedule::command('portal:prune-server-stats')->dailyAt('04:20');

// Bootstrap or remove an Admin without SQL (story 2.9). The user must already exist — i.e. have
// signed in once via 7Cav SSO. Audited through `SetAdminFlag` (AD-16); see its docblock for why
// the target is recorded as the actor. Every account that finishes the forum sign-in has a row, refused
// non-members included, so the command shows which account it matched (forum id, Cav profile, roster
// status) before changing anything. A username must match exactly (the column's collation ignores case
// and accents) and the change must be confirmed; `--forum-id` names the account outright and needs no
// prompt, for scripts. Granting Admin to an account with no Cav profile linked needs `--force`.
Artisan::command('portal:admin {username? : The exact forum username; the match is shown and must be confirmed}
    {--forum-id= : The forum user id instead of a username; no confirmation prompt}
    {--revoke : Clear the Admin flag instead of setting it}
    {--force : Grant even though the account has no Cav profile linked}', function (UserRepository $users, TrooperRepository $troopers, SetAdminFlag $setAdminFlag) {
    $username = $this->argument('username');
    $forumId = $this->option('forum-id');

    if (($username === null) === ($forumId === null)) {
        $this->error('Name the user by forum username or by --forum-id (one of the two).');

        return 1;
    }

    if ($forumId !== null) {
        $user = ctype_digit((string) $forumId) ? $users->withForumUserId((int) $forumId) : null;

        if ($user === null) {
            $this->error("No portal user has forum id '{$forumId}'. They must sign in once before they can be made Admin.");

            return 1;
        }
    } else {
        $username = (string) $username;
        $matches = $users->withUsername($username);
        $exact = $matches->filter(fn (User $match) => $match->username === $username)->values();

        if ($exact->isEmpty()) {
            $near = $matches->map(fn (User $match) => "{$match->username} (forum id {$match->forum_user_id})")->implode(', ');
            $this->error("No portal user is named '{$username}'. They must sign in once before they can be made Admin."
                .($near === '' ? '' : " Not an exact match: {$near}."));

            return 1;
        }

        if ($exact->count() > 1) {
            $this->error("{$exact->count()} portal users are named '{$username}'; refusing to guess which one. Use --forum-id.");

            return 1;
        }

        $user = $exact->first();
    }

    $status = $user->cav_id === null ? null : $troopers->statusOf((int) $user->cav_id);
    $this->line("Matched {$user->username}, forum id {$user->forum_user_id}: ".match (true) {
        $user->cav_id === null => 'no Cav profile linked.',
        $status === null => 'Cav profile '.Trooper::milpacUrlFor((int) $user->cav_id).', not on the synced roster.',
        default => 'Cav profile '.Trooper::milpacUrlFor((int) $user->cav_id).", roster status {$status->value} (".($status->isServing() ? 'serving' : 'not serving').').',
    });

    $grant = ! $this->option('revoke');

    if ($grant === (bool) $user->is_admin) {
        $this->info("{$user->username} is already ".($grant ? 'an Admin' : 'not an Admin').'; nothing changed.');

        return 0;
    }

    if ($grant && $user->cav_id === null && ! $this->option('force')) {
        $this->error("{$user->username} has no Cav profile linked, so the portal cannot tell they are a 7Cav member. Nothing changed. Re-run with --force if this is the right account.");

        return 1;
    }

    if ($forumId === null && ! $this->confirm($grant ? "Make {$user->username} an Admin?" : "Remove Admin from {$user->username}?")) {
        $this->warn('Nothing changed. Without a terminal, name the user with --forum-id instead.');

        return 1;
    }

    $setAdminFlag->handle($user, $user, $grant, 'Set from the console: php artisan portal:admin'.($grant ? '' : ' --revoke'));

    $this->info($grant ? "{$user->username} is now an Admin." : "{$user->username} is no longer an Admin.");

    return 0;
})->purpose('Grant (or with --revoke, remove) the portal Admin flag for an existing user');

// Demo attendance history for the real roster (#115). Off unless DEMO_TOOLS=true. The console has
// no portal identity, so the audited actor (and the reports' sender) is the `--as` user or, by
// default, the earliest Admin — bootstrap one with `portal:admin` first. `{unit}` is a 7Cav
// designation (`A/1-7`) or a unit id; the whole subtree is generated or purged.
Artisan::command('portal:demo-history {unit : A unit designation (A/1-7) or id}
    {--weeks='.GenerateDemoHistory::DEFAULT_WEEKS.' : Completed Cav weeks to generate (1-'.GenerateDemoHistory::MAX_WEEKS.')}
    {--purge : Delete the subtree\'s demo history instead of generating it}
    {--as= : Username of the Admin to record as the actor (default: the earliest Admin)}', function (
    UnitRepository $units,
    UserRepository $users,
    GenerateDemoHistoryHandler $generator,
    PurgeDemoHistoryHandler $purger,
    ScopeResolver $scope,
) {
    if (! config('portal.demo_tools')) {
        $this->error('Demo tools are disabled. Set DEMO_TOOLS=true in .env to use them.');

        return 1;
    }

    $designation = trim((string) $this->argument('unit'));
    $matches = ctype_digit($designation)
        ? collect([$units->find((int) $designation)])->filter()
        : $units->withCallsign($designation);

    if ($matches->count() !== 1) {
        $this->error($matches->isEmpty()
            ? "No unit is designated '{$designation}'. Import the org structure first (Settings → Org structure)."
            : "{$matches->count()} units are designated '{$designation}'; pass the unit id instead.");

        return 1;
    }

    $as = $this->option('as');
    $actors = $as === null ? collect([$users->firstAdmin()])->filter() : $users->withUsername((string) $as);
    $actor = $actors->count() === 1 ? $actors->first() : null;

    if ($actor === null || ! $scope->isAdmin($actor)) {
        $this->error($as === null
            ? 'There is no Admin to record as the actor. Run php artisan portal:admin <username> first.'
            : "'{$as}' is not exactly one Admin user.");

        return 1;
    }

    $this->line("Recording as {$actor->username}".($as === null ? ' (the earliest Admin; pass --as to choose).' : '.'));

    if ($this->option('purge')) {
        $this->info($purger->handle($actor, new PurgeDemoHistory($matches->first()->id))->summary());

        return 0;
    }

    $weeks = filter_var($this->option('weeks'), FILTER_VALIDATE_INT);

    if ($weeks === false || $weeks < 1 || $weeks > GenerateDemoHistory::MAX_WEEKS) {
        $this->error('--weeks must be a whole number from 1 to '.GenerateDemoHistory::MAX_WEEKS.'.');

        return 1;
    }

    $result = $generator->handle($actor, new GenerateDemoHistory($matches->first()->id, $weeks));
    $result->hasNoTroopers() || $result->generatedWeeks === [] ? $this->warn($result->summary()) : $this->info($result->summary());

    return 0;
})->purpose('Generate (or with --purge, remove) demo attendance history for a unit\'s real troopers');

// The hands-on tutorial (App\Tutorial). The template every practice copy starts from is built on the first start after a
// deploy with new migrations, which takes a while: building it at deploy keeps that wait off the first person.
Artisan::command('portal:tutorial-template', function (TutorialSandbox $sandbox) {
    $this->info('Tutorial template ready: '.basename($sandbox->template()));

    return 0;
})->purpose('Build the empty, migrated database every tutorial practice copy starts from');

// A practice copy is removed on Exit. One left behind when a session ran out is removed after two days unused.
Artisan::command('portal:tutorial-prune {--days=2 : Remove copies unused for this many days}', function (TutorialSandbox $sandbox) {
    $this->info('Removed '.$sandbox->prune(max(1, (int) $this->option('days'))).' unused tutorial practice copies.');

    return 0;
})->purpose('Remove tutorial practice copies nobody used for a while');
Schedule::command('portal:tutorial-prune')->dailyAt('04:10');

// The one-time import of the unit patches the wiki already shows (#757). Run by an Admin, named by their portal username,
// who is the actor of each `unit.patch_imported` entry. Reads each company's wiki page and its images from
// wiki.7cav.us only, and saves each image through the same checks as an upload. `--dry-run` lists what would be
// imported and saves nothing; a unit that already has a patch keeps it unless `--replace`.
Artisan::command('portal:import-wiki-patches {admin : The portal username of the Admin running it} {--dry-run : List what would be imported, and save nothing} {--replace : Replace patches units already have}', function (ImportWikiPatchesHandler $import) {
    $admin = User::query()->where('username', $this->argument('admin'))->first();
    if ($admin === null) {
        $this->error('No portal user has that username.');

        return 1;
    }

    $result = $import->handle($admin, (bool) $this->option('replace'), (bool) $this->option('dry-run'));

    $this->info(sprintf('%s %d, kept %d, unmatched %d, failed %d.', $this->option('dry-run') ? 'Would import' : 'Imported', count($result->imported), count($result->kept), count($result->unmatched), count($result->failed)));
    foreach ($result->unmatched as $designation) {
        $this->line("  No row found for {$designation}");
    }
    foreach ($result->failed as $designation => $why) {
        $this->line("  {$designation}: {$why}");
    }

    return 0;
})->purpose('Import the unit patches the wiki order of battle shows (Admins, once)');

// The course census (#136): every graduation line in the milpac history, grouped for a person to review into the course
// catalogue. Run by hand; writes two CSVs to the private disk (course-census/), never to the repository.
Artisan::command('portal:course-census', function (CourseCensus $census) {
    $result = $census->run();
    $csv = function (array $rows): string {
        $handle = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($handle, $row, escape: '');
        }
        rewind($handle);

        return (string) stream_get_contents($handle);
    };

    $courses = [['key', 'name', 'graduates', 'first', 'last', 'spellings']];
    foreach ($result['courses'] as $course) {
        $courses[] = [$course['key'], $course['name'], $course['graduates'], $course['first'], $course['last'],
            implode(' | ', array_map(fn ($spelling, $count) => "{$spelling} ({$count})", array_keys($course['spellings']), $course['spellings']))];
    }

    $repeats = [['milpac_id', 'username', 'course', 'dates']];
    foreach ($result['repeats'] as $repeat) {
        $repeats[] = [$repeat['cavId'], $repeat['username'], $repeat['course'], implode(' ', array_map(fn ($d) => $d ?? '?', $repeat['dates']))];
    }

    Storage::disk('local')->put('course-census/courses.csv', $csv($courses));
    Storage::disk('local')->put('course-census/repeats.csv', $csv($repeats));

    $this->info(count($result['courses']).' courses, '.count($result['repeats']).' repeated graduations. Written to storage/app/private/course-census/.');
})->purpose('List every course in the milpac history for review (#136)');
