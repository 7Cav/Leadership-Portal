<?php

use App\Jobs\SyncRosterJob;
use App\Models\AuditLogEntry;
use App\Models\Loa;
use App\Models\PlacementSource;
use App\Models\SyncRun;
use App\Models\SyncRunStatus;
use App\Models\Trooper;
use App\Models\TrooperStatus;
use App\Models\UnitType;
use App\Models\User;
use App\Repositories\TrooperPlacementRepository;
use App\Repositories\UnitRepository;
use Carbon\CarbonImmutable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

it('lets an Admin dispatch a manual roster sync, stamping their user id as triggeredBy', function () {
    Queue::fake();

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post('/settings/roster-sync')->assertRedirect();

    Queue::assertPushed(SyncRosterJob::class, fn (SyncRosterJob $job) => $job->triggeredBy === $admin->id);
});

it('queues one sync however often an Admin clicks while it is still pending', function () {
    Queue::fake();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    // The fake never runs the first job, so it stays pending and keeps holding the unique lock,
    // exactly as a sync waiting on a busy worker would.
    $this->post('/settings/roster-sync')->assertRedirect();
    // The page is told the click was not queued, instead of being shown a sync that never started.
    $this->post('/settings/roster-sync')->assertStatus(409);
    $this->post('/settings/roster-sync')->assertStatus(409);

    Queue::assertPushed(SyncRosterJob::class, 1);
});

it('dedupes a scheduled dispatch against a pending manual one: one roster, one uniqueId', function () {
    Queue::fake();

    SyncRosterJob::dispatch(1);
    SyncRosterJob::dispatch('system');

    Queue::assertPushed(SyncRosterJob::class, 1);
    expect((new SyncRosterJob(1))->uniqueId())->toBe((new SyncRosterJob)->uniqueId());
});

it('queues the next sync once the pending one has run and released its lock', function () {
    Queue::fake();

    SyncRosterJob::dispatch(1);
    // What the worker does when a unique job finishes: drop its lock.
    Cache::lock(UniqueLock::getKey(new SyncRosterJob(1)))->forceRelease();
    SyncRosterJob::dispatch(1);

    Queue::assertPushed(SyncRosterJob::class, 2);
});

it('throttles the manual trigger: the 6th request from one Admin in a minute gets 429', function () {
    Queue::fake();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    // Counted whatever the outcome: a 409 for an already-queued sync still spends the Admin's allowance.
    $this->post('/settings/roster-sync')->assertRedirect();
    for ($i = 2; $i <= 5; $i++) {
        $this->post('/settings/roster-sync')->assertStatus(409);
    }

    $this->post('/settings/roster-sync')->assertStatus(429);
});

it('refuses a non-Admin manual trigger with 403 (AC #4, AD-6)', function () {
    Queue::fake();

    $user = User::factory()->serving()->create();

    $this->actingAs($user)->post('/settings/roster-sync')->assertForbidden();

    Queue::assertNothingPushed();
});

it('requires authentication to trigger a manual sync', function () {
    Queue::fake();

    $this->post('/settings/roster-sync')->assertRedirect(route('login'));

    Queue::assertNothingPushed();
});

// Story 10.8: Administration › Roster sync, the recorded runs.

it('refuses the Roster sync page to a non-Admin with 403 (AD-6)', function () {
    $this->actingAs(User::factory()->serving()->create())->get('/settings/roster-sync')->assertForbidden();
});

it('lists the roster and unit sync runs newest first, names who started each, and opens one only when picked', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 12:00:00'));
    $admin = User::factory()->admin()->create(['username' => 'Pike.S']);
    SyncRun::factory()->create(['started_at' => '2026-12-07 13:02:00', 'finished_at' => '2026-12-07 13:02:41', 'inserted' => 1]);
    $manual = SyncRun::factory()->create(['started_at' => '2026-12-07 17:02:00', 'finished_at' => '2026-12-07 17:02:41', 'triggered_by' => (string) $admin->id, 'status' => SyncRunStatus::Failure, 'error' => 'The Cav roster did not answer.']);
    SyncRun::factory()->create(['source' => SyncRun::SOURCE_LOA, 'started_at' => '2026-12-07 18:00:00']);

    $this->actingAs($admin)->get('/settings/roster-sync')->assertInertia(fn ($page) => $page
        ->component('Settings/RosterSync')
        ->where('tab', 'roster')
        ->where('runs.total', 2)
        ->where('runs.data.0.id', $manual->id)
        ->where('runs.data.0.trigger', 'admin')
        ->where('runs.data.0.by', 'Pike.S')
        ->where('runs.data.0.seconds', 41)
        ->where('runs.data.1.trigger', 'schedule')
        ->where('selected', null));

    $this->actingAs($admin)->get("/settings/roster-sync?run={$manual->id}")->assertInertia(fn ($page) => $page
        ->where('selected.id', $manual->id)
        ->where('selected.error', 'The Cav roster did not answer.')
        ->where('selected.changes', []));
});

it('shows a run that died on an exception as an internal error, never its message (Story 10.8 review findings)', function () {
    $admin = User::factory()->admin()->create();
    $run = SyncRun::factory()->create(['status' => SyncRunStatus::Failure, 'error' => 'Illuminate\\Database\\QueryException: SQLSTATE[HY000] select * from troopers']);

    $this->actingAs($admin)->get("/settings/roster-sync?period=all&run={$run->id}")->assertInertia(fn ($page) => $page
        ->where('selected.error', 'The sync stopped on an error inside the portal. The details are in the server log.')
        ->where('selected.internal', true));
});

it('narrows the roster runs to the last 7 days by default, and by period and status when asked (Story 10.8)', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 12:00:00'));
    $admin = User::factory()->admin()->create();
    SyncRun::factory()->create(['started_at' => '2026-11-20 13:00:00', 'updated' => 1]);
    SyncRun::factory()->create(['started_at' => '2026-12-07 13:00:00', 'updated' => 1]);
    $failed = SyncRun::factory()->create(['started_at' => '2026-12-07 14:00:00', 'status' => SyncRunStatus::Failure]);

    $this->actingAs($admin)->get('/settings/roster-sync')->assertInertia(fn ($page) => $page
        ->where('filters', ['period' => '7', 'status' => null, 'quiet' => null])
        ->where('runs.total', 2));
    $this->actingAs($admin)->get('/settings/roster-sync?period=30')->assertInertia(fn ($page) => $page->where('runs.total', 3));
    $this->actingAs($admin)->get('/settings/roster-sync?period=all&status=failure')->assertInertia(fn ($page) => $page
        ->where('runs.total', 1)
        ->where('runs.data.0.id', $failed->id));
    $this->actingAs($admin)->get('/settings/roster-sync?period=9')->assertSessionHasErrors('period');
});

it('hides the quiet runs (succeeded, changed nothing) unless asked, and counts them for the page', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 12:00:00'));
    $admin = User::factory()->admin()->create();
    SyncRun::factory()->create(['started_at' => '2026-12-07 10:00:00']);
    SyncRun::factory()->create(['started_at' => '2026-12-07 11:00:00']);
    $changed = SyncRun::factory()->create(['started_at' => '2026-12-07 12:00:00', 'inactivated' => 1]);
    $skipped = SyncRun::factory()->create(['started_at' => '2026-12-07 13:00:00', 'status' => SyncRunStatus::Partial, 'errored' => 1]);
    $failed = SyncRun::factory()->create(['started_at' => '2026-12-07 14:00:00', 'status' => SyncRunStatus::Failure]);

    $this->actingAs($admin)->get('/settings/roster-sync')->assertInertia(fn ($page) => $page
        ->where('quietCount', 2)
        ->where('runs.total', 3)
        ->where('runs.data.0.id', $failed->id)
        ->where('runs.data.1.id', $skipped->id)
        ->where('runs.data.2.id', $changed->id));
    $this->actingAs($admin)->get('/settings/roster-sync?quiet=shown')->assertInertia(fn ($page) => $page
        ->where('filters.quiet', 'shown')
        ->where('quietCount', 2)
        ->where('runs.total', 5));
    $this->actingAs($admin)->get('/settings/roster-sync?quiet=all')->assertSessionHasErrors('quiet');
});

it('gives the roster tab its figures: the next hourly sync, the troopers in the cache and those not placed (Story 10.8)', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 12:20:00'));
    Trooper::factory()->count(2)->create(['primary_section_id' => null]);

    $this->actingAs(User::factory()->admin()->create())->get('/settings/roster-sync')->assertInertia(fn ($page) => $page
        ->where('figures.nextSyncAt', '2026-12-08T13:00:00Z')
        ->where('figures.troopers', Trooper::query()->whereIn('status', TrooperStatus::servingValues())->count())
        ->where('figures.unplaced', Trooper::query()->whereNull('primary_section_id')->whereIn('status', TrooperStatus::servingValues())->count()));
});

it('lists the placements a run wrote while it ran, and none from before or after it', function () {
    $admin = User::factory()->admin()->create();
    $units = app(UnitRepository::class);
    $regiment = $units->create(UnitType::Regiment, '7th Cavalry Regiment', '7CAV', null);
    $one = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $regiment->id);
    $two = $units->create(UnitType::Section, '2nd Section', '2/1/A/1-7', $regiment->id);
    $mover = Trooper::factory()->create(['username' => 'Brandt.L', 'rank_short' => 'PFC']);
    $other = Trooper::factory()->create(['username' => 'Other.A']);
    $placements = app(TrooperPlacementRepository::class);
    $placements->record([$mover->id => [$one->id, $two->id]], PlacementSource::Sync, CarbonImmutable::parse('2026-12-07 17:02:20'));
    $placements->record([$other->id => [null, $one->id]], PlacementSource::Sync, CarbonImmutable::parse('2026-12-07 18:00:00'));
    $run = SyncRun::factory()->create(['started_at' => '2026-12-07 17:02:00', 'finished_at' => '2026-12-07 17:02:41']);

    $this->actingAs($admin)->get("/settings/roster-sync?run={$run->id}")->assertInertia(fn ($page) => $page
        ->where('selected.id', $run->id)
        ->where('selected.changes', [['kind' => 'moved', 'trooperId' => $mover->id, 'trooper' => 'PFC Brandt.L', 'from' => '1/1/A/1-7', 'to' => '2/1/A/1-7']]));
});

it('will not open a run of another source by its id', function () {
    $loaRun = SyncRun::factory()->create(['source' => SyncRun::SOURCE_LOA]);

    $this->actingAs(User::factory()->admin()->create())->get("/settings/roster-sync?run={$loaRun->id}")
        ->assertInertia(fn ($page) => $page->where('selected', null));
});

it('shows the LOA runs with what each could not read, and the leave posts kept for review', function () {
    $run = SyncRun::factory()->create(['source' => SyncRun::SOURCE_LOA, 'status' => SyncRunStatus::Partial, 'errored' => 1, 'needs_review' => 1, 'error' => 'Thread 812: The forum answered 503.']);
    $review = Loa::factory()->needsReview()->create(['review_reason' => 'The end date could not be read.', 'forum_thread_id' => 913]);
    Loa::factory()->create();

    $this->actingAs(User::factory()->admin()->create())->get('/settings/roster-sync?tab=loa')->assertInertia(fn ($page) => $page
        ->where('tab', 'loa')
        ->where('selected.id', $run->id)
        ->where('selected.loa.problems', [['threadId' => 812, 'text' => 'Thread 812: The forum answered 503.']])
        ->where('review.total', 1)
        ->where('review.rows.0.id', $review->id)
        ->where('review.rows.0.why', 'The end date could not be read.')
        ->where('review.rows.0.threadId', 913));
});

it('names the last org import from the audit log', function () {
    $admin = User::factory()->admin()->create(['username' => 'Pike.S']);
    AuditLogEntry::factory()->create(['action' => 'org_structure.imported', 'actor_id' => $admin->id, 'created_at' => '2026-12-06 10:00:00']);

    $this->actingAs($admin)->get('/settings/roster-sync')->assertInertia(fn ($page) => $page
        ->where('lastImport.at', '2026-12-06T10:00:00Z')
        ->where('lastImport.by', 'Pike.S'));
});
