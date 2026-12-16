<?php

use App\Integration\Cav\CavApi;
use App\Loa\LoaCoverage;
use App\Loa\LoaCoverageState;
use App\Loa\LoaSyncProblems;
use App\Models\Loa;
use App\Models\LoaParseStatus;
use App\Models\LoaType;
use App\Models\SyncRun;
use App\Models\SyncRunStatus;
use App\Models\Trooper;
use App\Models\UnitKind;
use App\Models\UnitType;
use App\Repositories\LoaRepository;
use App\Repositories\UnitRepository;
use App\Sync\SyncLoasHandler;
use Carbon\CarbonImmutable;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;

/**
 * #690: the LOA half of the leave sync, end to end against a faked roster API. The forum half is not configured in
 * these tests (no forum key), so it is skipped; SyncLoasHandlerTest covers it.
 */
const ROSTER_LOAS_URL = 'api.7cav.us/api/v1/loas*';

function rosterApiLoa(array $overrides = []): array
{
    return [
        'threadId' => '101150',
        'forumUrl' => 'https://7cav.us/threads/101150/',
        'postDate' => CarbonImmutable::parse('2026-11-01 09:00', 'UTC')->getTimestamp(),
        'forum' => 'LOA_FORUM_1_7',
        'subject' => ['userId' => '4453', 'username' => 'Colt.DL', 'milpacId' => '2246'],
        'startDate' => '2026-11-02',
        'endDate' => '2026-11-09',
        'state' => 'LOA_STATE_OPEN',
        'reviewReason' => 'LOA_REVIEW_REASON_UNSPECIFIED',
        'reason' => 'Work trip.',
        ...$overrides,
    ];
}

/** Fake the roster API's list. `$queries` collects what each call asked for. */
function rosterApiReturns(array|MockResponse $loas, ?array &$queries = null): MockClient
{
    MockClient::destroyGlobal();
    $queries = [];
    $sink = &$queries;

    return MockClient::global([ROSTER_LOAS_URL => function (PendingRequest $request) use ($loas, &$sink) {
        $sink[] = $request->query()->all();

        return $loas instanceof MockResponse ? $loas : MockResponse::make(['loas' => $loas]);
    }]);
}

/** Some other trooper's LOA, so a list is not empty: the sync refuses to delete on a list with nothing in it. */
function otherApiLoa(): array
{
    return rosterApiLoa(['threadId' => '109999', 'subject' => ['userId' => '7', 'username' => 'Hart.A', 'milpacId' => '70']]);
}

function rosterSyncRun(bool $full = false, bool $acceptDeletes = false): void
{
    config(['services.cav.api_key' => 'cav7_test-key']);
    app()->instance(CavApi::class, new CavApi(['base_url' => 'https://api.7cav.us', 'api_key' => 'cav7_test-key']));

    app(SyncLoasHandler::class)->handle('system', $full, $acceptDeletes);
}

function latestRosterLoaRun(): SyncRun
{
    return SyncRun::where('source', 'loa')->orderByDesc('id')->firstOrFail();
}

function colt(array $attributes = []): Trooper
{
    return Trooper::factory()->create(['username' => 'Colt.DL', 'forum_user_id' => 4453, 'cav_id' => 2246, ...$attributes]);
}

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00', 'UTC')));

describe('storing what the roster API lists', function () {
    it('stores an LOA for the trooper the API names, keyed by its thread', function () {
        $trooper = colt();
        rosterApiReturns([rosterApiLoa()]);

        rosterSyncRun();

        $row = Loa::sole();
        expect($row->forum_thread_id)->toBe(101150)
            ->and($row->trooper_id)->toBe($trooper->id)
            ->and($row->type)->toBe(LoaType::Loa)
            ->and($row->parse_status)->toBe(LoaParseStatus::Ok)
            ->and($row->starts_at->toDateString())->toBe('2026-11-02')
            ->and($row->ends_at->toDateString())->toBe('2026-11-09')
            ->and($row->forum)->toBe('1-7')
            ->and($row->forum_node_id)->toBeNull()
            ->and($row->source_thread)->toBe('https://7cav.us/threads/101150/')
            ->and($row->posted_at->toDateTimeString())->toBe('2026-11-01 09:00:00')
            ->and($row->raw_username)->toBe('Colt.DL')
            ->and($row->raw_excerpt)->toBe('Work trip.')
            ->and(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Success)
            ->and(latestRosterLoaRun()->inserted)->toBe(1)
            ->and(app(LoaCoverage::class)->forTrooper($trooper->id, CarbonImmutable::parse('2026-11-07', 'UTC'))->state)->toBe(LoaCoverageState::Covered);
    });

    it('stores an upcoming and an ended LOA as clean leave too', function (string $state) {
        colt();
        rosterApiReturns([rosterApiLoa(['state' => $state])]);

        rosterSyncRun();

        expect(Loa::sole()->parse_status)->toBe(LoaParseStatus::Ok);
    })->with(['LOA_STATE_UPCOMING', 'LOA_STATE_ENDED']);

    it('matches on the milpac id when no trooper carries the forum user id', function () {
        $trooper = colt(['forum_user_id' => null]);
        rosterApiReturns([rosterApiLoa()]);

        rosterSyncRun();

        expect(Loa::sole()->trooper_id)->toBe($trooper->id)->and(Loa::sole()->parse_status)->toBe(LoaParseStatus::Ok);
    });

    it('prefers the forum user id over the milpac id', function () {
        $byForum = colt(['cav_id' => 1]);
        Trooper::factory()->create(['username' => 'Other.A', 'forum_user_id' => 9, 'cav_id' => 2246]);
        rosterApiReturns([rosterApiLoa()]);

        rosterSyncRun();

        expect(Loa::sole()->trooper_id)->toBe($byForum->id);
    });

    it('sends a thread the API flagged to review, with its reason, no leave asserted, and the dates apart', function () {
        $trooper = colt();
        rosterApiReturns([rosterApiLoa(['state' => 'LOA_STATE_NEEDS_REVIEW', 'reviewReason' => 'LOA_REVIEW_REASON_TOO_LONG', 'endDate' => '2026-12-30'])]);

        rosterSyncRun();

        $row = Loa::sole();
        expect($row->parse_status)->toBe(LoaParseStatus::NeedsReview)
            ->and($row->review_reason)->toBe('The leave is longer than 14 days.')
            ->and($row->trooper_id)->toBe($trooper->id)
            ->and($row->starts_at)->toBeNull()
            ->and($row->ends_at)->toBeNull()
            ->and($row->review_starts_at->toDateString())->toBe('2026-11-02')
            ->and($row->review_ends_at->toDateString())->toBe('2026-12-30')
            ->and(latestRosterLoaRun()->needs_review)->toBe(1)
            ->and(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Success);
    });

    it('sends a thread whose member the API did not find to review, with nobody excused', function () {
        rosterApiReturns([rosterApiLoa([
            'subject' => ['userId' => '0', 'username' => 'Nobody.X', 'milpacId' => '0'],
            'startDate' => '', 'endDate' => '', 'state' => 'LOA_STATE_NEEDS_REVIEW', 'reviewReason' => 'LOA_REVIEW_REASON_UNKNOWN_SUBJECT',
        ])]);

        rosterSyncRun();

        $row = Loa::sole();
        expect($row->trooper_id)->toBeNull()
            ->and($row->parse_status)->toBe(LoaParseStatus::NeedsReview)
            ->and($row->raw_username)->toBe('Nobody.X')
            ->and($row->review_starts_at)->toBeNull();
    });

    it('sends a clean LOA for a member the portal does not know to review, rather than guessing', function () {
        rosterApiReturns([rosterApiLoa()]);

        rosterSyncRun();

        expect(Loa::sole()->trooper_id)->toBeNull()
            ->and(Loa::sole()->parse_status)->toBe(LoaParseStatus::NeedsReview)
            ->and(Loa::sole()->review_reason)->toBe('No trooper on the portal matches this member.');
    });

    it('does not guess between two troopers that carry the same id', function () {
        Trooper::factory()->count(2)->create(['forum_user_id' => 4453]);
        rosterApiReturns([rosterApiLoa(['subject' => ['userId' => '4453', 'username' => 'Colt.DL', 'milpacId' => '0']])]);

        rosterSyncRun();

        expect(Loa::sole()->trooper_id)->toBeNull()->and(Loa::sole()->parse_status)->toBe(LoaParseStatus::NeedsReview);
    });

    it('updates the row an earlier forum read stored for the same thread, instead of adding a second', function () {
        $trooper = colt();
        $old = Loa::factory()->create(['trooper_id' => $trooper->id, 'forum_thread_id' => 101150, 'forum_node_id' => 180, 'starts_at' => '2026-11-02', 'ends_at' => '2026-11-04']);
        rosterApiReturns([rosterApiLoa(['endDate' => '2026-11-09'])]);

        rosterSyncRun();

        expect(Loa::count())->toBe(1)
            ->and($old->fresh()->ends_at->toDateString())->toBe('2026-11-09')
            ->and($old->fresh()->forum_node_id)->toBeNull()
            ->and(latestRosterLoaRun()->updated)->toBe(1);
    });

    it('does nothing to the rows when nothing changed', function () {
        colt();
        rosterApiReturns([rosterApiLoa()]);
        rosterSyncRun();

        rosterSyncRun();

        expect(Loa::count())->toBe(1)->and(latestRosterLoaRun()->inserted)->toBe(0)->and(latestRosterLoaRun()->updated)->toBe(0);
    });

    it('builds the thread address when the API gave none', function () {
        colt();
        rosterApiReturns([rosterApiLoa(['forumUrl' => ''])]);

        rosterSyncRun();

        expect(Loa::sole()->source_thread)->toBe('https://7cav.us/threads/101150/');
    });
});

describe('an LOA posted in the wrong forum (11DEC26)', function () {
    // Regiment ─┬─ 1-7 ─ A/1-7 ─ 1/A/1-7 ─ 1/1/A/1-7
    //           └─ S6 (a staff group)
    beforeEach(function () {
        $units = app(UnitRepository::class);
        $regiment = $units->create(UnitType::Regiment, '7th Cavalry', '7CAV', null);
        $battalion = $units->create(UnitType::Battalion, '1st Battalion', '1-7', $regiment->id);
        $company = $units->create(UnitType::Company, 'Alpha Company', 'A/1-7', $battalion->id);
        $platoon = $units->create(UnitType::Platoon, '1st Platoon', '1/A/1-7', $company->id);
        $this->section = $units->create(UnitType::Section, '1st Section', '1/1/A/1-7', $platoon->id);
        $this->staff = $units->create(UnitType::Group, 'S6', 'S6', $regiment->id, UnitKind::Staff);
    });

    it('sends a line trooper\'s LOA in the Regimental forum for review, naming the forum it belongs in, and does not excuse them', function () {
        $trooper = colt(['primary_section_id' => $this->section->id]);
        rosterApiReturns([rosterApiLoa(['forum' => 'LOA_FORUM_REGIMENTAL'])]);

        rosterSyncRun();

        $row = Loa::sole();
        $cover = app(LoaCoverage::class)->forTrooper($trooper->id, CarbonImmutable::parse('2026-11-07', 'UTC'));
        expect($row->parse_status)->toBe(LoaParseStatus::NeedsReview)
            ->and($row->forum)->toBe('regimental')
            ->and($row->expected_forum)->toBe('1-7')
            ->and($row->review_reason)->toBe('Posted in Regimental LOA, but it belongs in 1-7 LOA.')
            ->and($row->starts_at)->toBeNull()
            ->and($row->review_starts_at->toDateString())->toBe('2026-11-02')
            ->and($row->review_ends_at->toDateString())->toBe('2026-11-09')
            ->and(latestRosterLoaRun()->needs_review)->toBe(1)
            ->and($cover->state)->toBe(LoaCoverageState::NeedsReview)
            ->and($cover->suppressesAtRisk())->toBeFalse()
            ->and($cover->hasLeave())->toBeTrue()
            ->and($cover->toArray()['wrongForum'])->toBe(['posted' => 'Regimental LOA', 'expected' => '1-7 LOA']);
    });

    it('flags a staff trooper\'s LOA in a battalion forum', function () {
        colt(['primary_section_id' => $this->staff->id]);
        rosterApiReturns([rosterApiLoa(['forum' => 'LOA_FORUM_2_7'])]);

        rosterSyncRun();

        expect(Loa::sole()->expected_forum)->toBe('regimental')->and(Loa::sole()->parse_status)->toBe(LoaParseStatus::NeedsReview);
    });

    it('takes an LOA in the trooper\'s own forum as leave, with no flag', function (string $forum, string $placedIn) {
        $trooper = colt(['primary_section_id' => $this->{$placedIn}->id]);
        rosterApiReturns([rosterApiLoa(['forum' => $forum])]);

        rosterSyncRun();

        expect(Loa::sole()->expected_forum)->toBeNull()
            ->and(Loa::sole()->parse_status)->toBe(LoaParseStatus::Ok)
            ->and(app(LoaCoverage::class)->forTrooper($trooper->id, CarbonImmutable::parse('2026-11-07', 'UTC'))->toArray()['wrongForum'])->toBeNull();
    })->with([['LOA_FORUM_1_7', 'section'], ['LOA_FORUM_REGIMENTAL', 'staff']]);

    it('flags nothing for a trooper the portal has not placed', function () {
        colt();
        rosterApiReturns([rosterApiLoa(['forum' => 'LOA_FORUM_REGIMENTAL'])]);

        rosterSyncRun();

        expect(Loa::sole()->expected_forum)->toBeNull()->and(Loa::sole()->parse_status)->toBe(LoaParseStatus::Ok);
    });

    it('keeps the API\'s own review reason on a post it already sent for review, and still names the right forum', function () {
        colt(['primary_section_id' => $this->section->id]);
        rosterApiReturns([rosterApiLoa(['forum' => 'LOA_FORUM_3_7', 'state' => 'LOA_STATE_NEEDS_REVIEW', 'reviewReason' => 'LOA_REVIEW_REASON_TOO_LONG'])]);

        rosterSyncRun();

        expect(Loa::sole()->review_reason)->toBe('The leave is longer than 14 days.')->and(Loa::sole()->expected_forum)->toBe('1-7');
    });

    it('clears the flag once the trooper is placed where the forum fits', function () {
        $trooper = colt(['primary_section_id' => $this->section->id]);
        rosterApiReturns([rosterApiLoa(['forum' => 'LOA_FORUM_REGIMENTAL'])]);
        rosterSyncRun();
        $trooper->forceFill(['primary_section_id' => $this->staff->id])->save();

        rosterSyncRun();

        expect(Loa::sole()->expected_forum)->toBeNull()->and(Loa::sole()->parse_status)->toBe(LoaParseStatus::Ok);
    });
});

describe('how far back it asks', function () {
    it('asks for the whole year on the first run, a day short of the API limit, whatever the kind of run', function () {
        rosterApiReturns([], $queries);

        rosterSyncRun();

        expect($queries)->toBe([['endedSince' => '2025-11-11']]);
    });

    it('asks for the last two weeks on an hourly run once it has synced before', function () {
        rosterApiReturns([], $queries);
        rosterSyncRun();

        rosterSyncRun();

        expect($queries[1])->toBe(['endedSince' => '2026-10-27']);
    });

    it('asks for the whole year on a full run', function () {
        rosterApiReturns([], $queries);
        rosterSyncRun();

        rosterSyncRun(full: true);

        expect($queries[1])->toBe(['endedSince' => '2025-11-11']);
    });
});

describe('a thread that was deleted', function () {
    /** A trooper's LOA, stored by a first run; then the thread is deleted from the forum. */
    function loaStoredThenDeleted(): Trooper
    {
        $trooper = colt();
        rosterApiReturns([rosterApiLoa()]);
        rosterSyncRun();
        test()->travelTo(CarbonImmutable::parse('2026-11-10 18:00:00', 'UTC'));

        return $trooper;
    }

    it('is deleted from the portal by the next full run, and the trooper is no longer covered', function () {
        $trooper = loaStoredThenDeleted();
        expect(app(LoaCoverage::class)->forTrooper($trooper->id, CarbonImmutable::parse('2026-11-07', 'UTC'))->state)->toBe(LoaCoverageState::Covered);

        rosterApiReturns([otherApiLoa()]);
        rosterSyncRun(full: true);

        expect(Loa::query()->where('forum_thread_id', 101150)->exists())->toBeFalse()
            ->and(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Success)
            ->and(latestRosterLoaRun()->inactivated)->toBe(1)
            ->and(app(LoaCoverage::class)->forTrooper($trooper->id, CarbonImmutable::parse('2026-11-07', 'UTC'))->state)->toBe(LoaCoverageState::None);
    });

    it('is deleted when only its own thread is gone, and the others stay', function () {
        colt();
        Trooper::factory()->create(['username' => 'Hart.A', 'forum_user_id' => 7, 'cav_id' => 70]);
        $keep = rosterApiLoa(['threadId' => '101200', 'subject' => ['userId' => '7', 'username' => 'Hart.A', 'milpacId' => '70']]);
        rosterApiReturns([rosterApiLoa(), $keep]);
        rosterSyncRun();

        rosterApiReturns([$keep]);
        rosterSyncRun(full: true);

        expect(Loa::sole()->forum_thread_id)->toBe(101200);
    });

    it('is not deleted by an hourly run, which reads only two weeks', function () {
        loaStoredThenDeleted();

        rosterApiReturns([]);
        rosterSyncRun();

        expect(Loa::count())->toBe(1)->and(latestRosterLoaRun()->inactivated)->toBe(0);
    });

    it('is not deleted when the full run could not use a record, since that record may be the thread', function () {
        loaStoredThenDeleted();

        rosterApiReturns([rosterApiLoa(['threadId' => '', 'forumUrl' => ''])]);
        rosterSyncRun(full: true);

        expect(Loa::count())->toBe(1)
            ->and(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Partial)
            ->and(latestRosterLoaRun()->errored)->toBe(1)
            ->and(latestRosterLoaRun()->inactivated)->toBe(0);
    });

    it('is not deleted when the call fails, and the run is recorded as failed', function (int $status) {
        loaStoredThenDeleted();

        rosterApiReturns(MockResponse::make(['errors' => []], $status));

        expect(fn () => rosterSyncRun(full: true))->toThrow(Exception::class);
        expect(Loa::count())->toBe(1)
            ->and(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Failure)
            ->and(latestRosterLoaRun()->error)->toContain("HTTP {$status}");
    })->with([401, 403, 500]);

    it('is never deleted from the list a thread-less answer implies for rows the API would not have listed', function () {
        $trooper = colt();
        // Ended before the window the full run asks for: absent from the list whether or not its thread exists.
        $ended = Loa::factory()->create(['trooper_id' => $trooper->id, 'forum_thread_id' => 3001, 'starts_at' => '2025-09-01', 'ends_at' => '2025-09-08', 'posted_at' => '2025-08-30 08:00:00']);
        // Posted before the window.
        $early = Loa::factory()->create(['trooper_id' => $trooper->id, 'forum_thread_id' => 3002, 'starts_at' => '2025-11-12', 'ends_at' => '2025-11-14', 'posted_at' => '2025-11-01 08:00:00']);
        // No posted_at, so it cannot be placed in the window.
        $undated = Loa::factory()->create(['trooper_id' => $trooper->id, 'forum_thread_id' => 3003, 'starts_at' => '2026-11-02', 'ends_at' => '2026-11-04', 'posted_at' => null]);
        // An ELOA is not in the roster API's list at all.
        $eloa = Loa::factory()->create(['trooper_id' => $trooper->id, 'forum_thread_id' => 3004, 'type' => LoaType::Eloa, 'forum_node_id' => 341, 'starts_at' => '2026-11-01', 'ends_at' => null, 'posted_at' => '2026-11-01 08:00:00']);
        $gone = Loa::factory()->create(['trooper_id' => $trooper->id, 'forum_thread_id' => 3005, 'starts_at' => '2026-11-02', 'ends_at' => '2026-11-04', 'posted_at' => '2026-11-01 08:00:00']);
        rosterApiReturns([otherApiLoa()]);

        rosterSyncRun(full: true);

        expect(Loa::query()->whereKey([$ended->id, $early->id, $undated->id, $eloa->id])->count())->toBe(4)
            ->and(Loa::query()->whereKey($gone->id)->exists())->toBeFalse();
    });

    it('deletes a needs-review row as well as a clean one, when its thread is gone', function () {
        Loa::factory()->needsReview()->create(['trooper_id' => null, 'forum_thread_id' => 3001, 'posted_at' => '2026-11-01 08:00:00']);
        rosterApiReturns([otherApiLoa()]);

        rosterSyncRun(full: true);

        expect(Loa::query()->where('forum_thread_id', 3001)->exists())->toBeFalse();
    });

    it('keeps a needs-review row the portal sent to review itself, whose leave ended before the window, though the API no longer lists it', function () {
        // The API listed this thread as clean leave; the portal sent it to review only because nobody matched. Once
        // its end passes the window the API stops listing it, which says nothing about whether the thread exists.
        Loa::factory()->needsReview()->create(['trooper_id' => null, 'forum_thread_id' => 3001, 'posted_at' => '2025-11-14 08:00:00', 'review_starts_at' => '2025-11-06', 'review_ends_at' => '2025-11-10']);
        rosterApiReturns([otherApiLoa()]);

        rosterSyncRun(full: true);

        expect(Loa::query()->where('forum_thread_id', 3001)->exists())->toBeTrue();
    });

    it('deletes nothing, and says so, when the list is empty but stored leave would be deleted', function () {
        $trooper = colt();
        Loa::factory()->create(['trooper_id' => $trooper->id, 'forum_thread_id' => 3001, 'starts_at' => '2026-11-02', 'ends_at' => '2026-11-04', 'posted_at' => '2026-11-01 08:00:00']);
        rosterApiReturns([]);

        rosterSyncRun(full: true);

        expect(Loa::count())->toBe(1)
            ->and(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Partial)
            ->and(latestRosterLoaRun()->error)->toContain('nothing was deleted')->toContain('read:loas')
            ->and(latestRosterLoaRun()->inactivated)->toBe(0);
    });

    it('accepts an empty list when there is nothing it would delete', function () {
        rosterApiReturns([]);

        rosterSyncRun(full: true);

        expect(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Success);
    });

    it('is deleted too when the very first run is the one that finds it gone', function () {
        colt();
        Loa::factory()->create(['forum_thread_id' => 3001, 'starts_at' => '2026-11-02', 'ends_at' => '2026-11-04', 'posted_at' => '2026-11-01 08:00:00']);
        rosterApiReturns([otherApiLoa()]);

        rosterSyncRun();

        expect(Loa::query()->where('forum_thread_id', 3001)->exists())->toBeFalse()->and(latestRosterLoaRun()->inactivated)->toBe(1);
    });

    it('comes back as a new row if the thread is restored', function () {
        loaStoredThenDeleted();
        rosterApiReturns([otherApiLoa()]);
        rosterSyncRun(full: true);
        expect(Loa::query()->where('forum_thread_id', 101150)->exists())->toBeFalse();

        rosterApiReturns([rosterApiLoa(), otherApiLoa()]);
        rosterSyncRun();

        expect(Loa::query()->where('forum_thread_id', 101150)->exists())->toBeTrue();
    });
});

describe('when the roster API is not set up', function () {
    it('does not send anything to it, and says so in the run, when nothing else is set up either', function () {
        $client = rosterApiReturns([rosterApiLoa()]);
        config(['services.cav.api_key' => null]);
        app()->instance(CavApi::class, new CavApi(['base_url' => 'https://api.7cav.us', 'api_key' => null]));

        app(SyncLoasHandler::class)->handle('system', true);

        expect(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Partial)->and(Loa::count())->toBe(0);
        $client->assertNothingSent();
    });
});

describe('the exact edge of what a full run may delete', function () {
    /** One stored LOA that the API no longer lists, with its post and end on the given days, and whether that run deleted it. */
    function deletedAt(string $postedAt, ?string $endsAt, bool $needsReview = false, ?string $reviewEndsAt = null): bool
    {
        $row = Loa::factory()->create([
            'forum_thread_id' => 3001, 'posted_at' => $postedAt, 'starts_at' => $needsReview ? null : '2025-11-01', 'ends_at' => $needsReview ? null : $endsAt,
            'parse_status' => $needsReview ? LoaParseStatus::NeedsReview : LoaParseStatus::Ok, 'review_ends_at' => $reviewEndsAt,
        ]);
        rosterApiReturns([otherApiLoa()]);

        // Today is 2026-11-10, so the whole-year window opens on 2025-11-11 (00:00 UTC).
        rosterSyncRun(full: true);

        return ! Loa::query()->whereKey($row->id)->exists();
    }

    it('deletes a clean row that ends on the first day of the window and keeps one that ended the day before', function () {
        expect(deletedAt('2026-01-01 08:00:00', '2025-11-11'))->toBeTrue();
    });

    it('keeps a clean row that ended the day before the window', function () {
        expect(deletedAt('2026-01-01 08:00:00', '2025-11-10'))->toBeFalse();
    });

    it('deletes a row posted at the very start of the window and keeps one posted a second earlier', function () {
        expect(deletedAt('2025-11-11 00:00:00', '2025-11-12'))->toBeTrue();
    });

    it('keeps a row posted a second before the window', function () {
        expect(deletedAt('2025-11-10 23:59:59', '2025-11-12'))->toBeFalse();
    });

    it('deletes a needs-review row posted in the window that kept no dates, and one whose kept end is not before it', function (?string $reviewEndsAt) {
        expect(deletedAt('2025-11-11 00:00:00', null, needsReview: true, reviewEndsAt: $reviewEndsAt))->toBeTrue();
    })->with([null, '2025-11-11', '2026-01-01']);

    it('keeps a needs-review row posted in the window whose kept end is before it', function () {
        expect(deletedAt('2025-11-12 08:00:00', null, needsReview: true, reviewEndsAt: '2025-11-10'))->toBeFalse();
    });

    it('keeps a row the list does list, whatever its dates', function () {
        $row = Loa::factory()->create(['forum_thread_id' => 109999, 'posted_at' => '2026-01-01 08:00:00', 'starts_at' => '2025-11-01', 'ends_at' => '2025-11-02']);
        rosterApiReturns([otherApiLoa()]);

        rosterSyncRun(full: true);

        expect(Loa::query()->where('forum_thread_id', 109999)->exists())->toBeTrue();
    });

    it('deletes every stored row that is gone, past one chunk of 500', function () {
        // Straight to the repository: the sync itself refuses to delete this many at once (#1027).
        storedRosterLoas(range(500001, 500620));

        $deleted = app(LoaRepository::class)->deleteUnlisted([109999], CarbonImmutable::parse('2025-11-11', 'UTC'));

        expect($deleted)->toBe(620)->and(Loa::query()->where('forum_thread_id', '>=', 500000)->count())->toBe(0);
    });
});

/**
 * Stored LOAs, one per thread, posted and running inside the whole-year window, in the given forum: what earlier runs
 * left in the portal.
 *
 * @param  list<int>  $threadIds
 */
function storedRosterLoas(array $threadIds, string $forum = '1-7'): void
{
    $now = CarbonImmutable::parse('2026-11-01 08:00', 'UTC');
    Loa::query()->insert(array_map(fn (int $threadId) => [
        'forum_thread_id' => $threadId, 'forum' => $forum, 'type' => 'loa', 'starts_at' => '2026-11-02', 'ends_at' => '2026-11-04', 'parse_status' => 'ok',
        'source_thread' => "https://7cav.us/threads/{$threadId}/", 'posted_at' => $now, 'created_at' => $now, 'updated_at' => $now,
    ], $threadIds));
}

/**
 * The roster API's answer listing these threads, in the given forum.
 *
 * @param  list<int>  $threadIds
 */
function rosterApiListing(array $threadIds, string $forum = 'LOA_FORUM_1_7'): array
{
    return array_map(fn (int $threadId) => rosterApiLoa(['threadId' => (string) $threadId, 'forumUrl' => "https://7cav.us/threads/{$threadId}/", 'forum' => $forum]), $threadIds);
}

/**
 * #1027: the API reads several LOA forums live, and can answer 200 with one forum's leave missing when its read of that
 * forum failed. A full run that would delete an unusual number of stored LOAs is refused and reported, as an empty
 * answer is; a few withdrawn LOAs are still deleted.
 */
describe('a list that leaves out more than a few withdrawn LOAs', function () {
    /** `$stored` LOAs stored, the API lists all but the last `$gone`, a full run; how many of them are left. */
    function afterFullRunMissing(int $stored, int $gone, bool $acceptDeletes = false): int
    {
        $threads = range(500001, 500000 + $stored);
        storedRosterLoas($threads);
        rosterApiReturns(rosterApiListing(array_slice($threads, 0, $stored - $gone)));

        rosterSyncRun(full: true, acceptDeletes: $acceptDeletes);

        return Loa::query()->whereIn('forum_thread_id', $threads)->count();
    }

    it('deletes nothing, and says so, when the answer is missing one forum\'s LOAs', function () {
        storedRosterLoas(range(500001, 500020), '1-7');
        storedRosterLoas(range(600001, 600020), '2-7');
        rosterApiReturns(rosterApiListing(range(600001, 600020), 'LOA_FORUM_2_7'));

        rosterSyncRun(full: true);

        expect(Loa::count())->toBe(40)
            ->and(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Partial)
            ->and(latestRosterLoaRun()->error)->toContain('20 stored LOA(s)')->toContain('nothing was deleted')
            ->and(latestRosterLoaRun()->inactivated)->toBe(0);
    });

    it('still stores what the short answer does list', function () {
        storedRosterLoas(range(500001, 500020));
        rosterApiReturns([...rosterApiListing(range(500001, 500005)), otherApiLoa()]);

        rosterSyncRun(full: true);

        expect(Loa::query()->where('forum_thread_id', 109999)->exists())->toBeTrue()
            ->and(Loa::query()->whereBetween('forum_thread_id', [500001, 500020])->count())->toBe(20);
    });

    it('still deletes a few withdrawn LOAs, and the run succeeds', function () {
        expect(afterFullRunMissing(stored: 40, gone: 3))->toBe(37)
            ->and(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Success)
            ->and(latestRosterLoaRun()->inactivated)->toBe(3);
    });

    it('deletes up to three whatever the share', function () {
        expect(afterFullRunMissing(stored: 4, gone: 3))->toBe(1);
    });

    it('says how to let the deletes through when the threads really are gone', function () {
        afterFullRunMissing(stored: 5, gone: 4);

        expect(latestRosterLoaRun()->error)->toContain('portal:sync-loas --full --now --accept-deletes');

        // The sync page splits a run's problems on "; ": this one reads as one problem, the command whole.
        $problems = (new LoaSyncProblems)->of(latestRosterLoaRun())['problems'];
        expect($problems)->toHaveCount(1)
            ->and($problems[0]['text'])->toStartWith('The roster API\'s list')->toEndWith('--accept-deletes once.');
    });

    it('deletes them all when the run is told the threads really are gone', function () {
        expect(afterFullRunMissing(stored: 400, gone: 26, acceptDeletes: true))->toBe(374)
            ->and(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Success)
            ->and(latestRosterLoaRun()->inactivated)->toBe(26);
    });

    it('still refuses an empty list when the run is told to accept deletes', function () {
        storedRosterLoas(range(500001, 500005));
        rosterApiReturns([]);

        rosterSyncRun(full: true, acceptDeletes: true);

        expect(Loa::query()->whereBetween('forum_thread_id', [500001, 500005])->count())->toBe(5)
            ->and(latestRosterLoaRun()->error)->toContain('listed no leave');
    });

    it('refuses four out of five', function () {
        expect(afterFullRunMissing(stored: 5, gone: 4))->toBe(5)
            ->and(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Partial)
            ->and(latestRosterLoaRun()->error)->toContain('more than the 3 a run deletes');
    });

    it('deletes a tenth of the year\'s LOAs', function () {
        expect(afterFullRunMissing(stored: 60, gone: 6))->toBe(54)
            ->and(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Success)
            ->and(latestRosterLoaRun()->inactivated)->toBe(6);
    });

    it('refuses more than a tenth of them', function () {
        expect(afterFullRunMissing(stored: 60, gone: 7))->toBe(60)
            ->and(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Partial)
            ->and(latestRosterLoaRun()->error)->toContain('more than the 6 a run deletes');
    });

    it('deletes 25 at most, however many LOAs the year holds', function () {
        expect(afterFullRunMissing(stored: 400, gone: 25))->toBe(375);
    });

    it('refuses 26, though they are well under a tenth', function () {
        expect(afterFullRunMissing(stored: 400, gone: 26))->toBe(400)
            ->and(latestRosterLoaRun()->status)->toBe(SyncRunStatus::Partial)
            ->and(latestRosterLoaRun()->error)->toContain('more than the 25 a run deletes');
    });
});
