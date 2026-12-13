<?php

use App\Commands\Capture\CaptureServer;
use App\Commands\Capture\CaptureSource;
use App\Commands\Capture\CaptureSources;
use App\Commands\Capture\CaptureSourceUnavailable;
use App\Commands\GameIdentities\AutoLink\LinkMissingIdentitiesHandler;
use App\Commands\GameIdentities\GameIdentityForbiddenException;
use App\Commands\GameIdentities\SetTrooperGameIdentity;
use App\Commands\GameIdentities\SetTrooperGameIdentityHandler;
use App\Commands\GameIdentities\UnmatchedPlayerResolutionException;
use App\Integration\Crcon\Data\CrconPlayer;
use App\Integration\Crcon\Data\CrconPresence;
use App\Models\Attendance;
use App\Models\AttendanceSource;
use App\Models\AuditLogEntry;
use App\Models\Game;
use App\Models\GameIdentityRejection;
use App\Models\IdentitySource;
use App\Models\PracticeCapturePlayer;
use App\Models\SectionPractice;
use App\Models\SyncRun;
use App\Models\Trooper;
use App\Models\TrooperGameIdentity;
use App\Models\TrooperStatus;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Notifications\IdentitiesAutoLinked;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

// #1002: the nightly link of troopers to their game IDs from the training servers, AD-19 as amended.

const ORTEGA_ID = '76561190000000001';

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-08 16:20:00', 'UTC'));
    game('hll')->forceFill(['interface' => 'crcon'])->save();
    $this->section = Unit::factory()->create(['type' => UnitType::Section, 'path' => '930/', 'callsign' => '1/1/A/1-7']);
    $this->leader = User::factory()->commanding($this->section)->create(['username' => 'Vasquez.R']);
    $this->ortega = autoLinkTrooper($this->section, 'Ortega.M');
    $this->thisWeek = autoLinkPractice($this->section, '2026-10-03', '2026-10-07 21:00:00');
    $this->lastWeek = autoLinkPractice($this->section, '2026-09-26', '2026-09-30 21:00:00');
    // No server is read unless a test says so.
    autoLinkServers(fn () => throw new LogicException('no server is read in this test'));
});

function autoLinkTrooper(Unit $section, string $username): Trooper
{
    $trooper = Trooper::factory()->create(['username' => $username, 'rank_short' => 'PFC']);
    $trooper->forceFill(['primary_section_id' => $section->id])->save();

    return $trooper;
}

function autoLinkPractice(Unit $section, string $week, string $capturedAt): SectionPractice
{
    $practice = SectionPractice::factory()->create(['section_id' => $section->id, 'week_start' => "{$week} 00:00:00"]);
    $practice->forceFill(['captured_at' => $capturedAt, 'capture_source' => 'crcon'])->save();

    return $practice;
}

function autoLinkSeen(SectionPractice $practice, string $name, string $id, ?string $idSource = null): void
{
    PracticeCapturePlayer::query()->create([
        'section_practice_id' => $practice->id, 'game_id' => game('hll')->id, 'player_name' => $name, 'platform_id' => $id, 'trooper_id' => null, 'id_source' => $idSource,
    ]);
}

/** One HLL training server whose every read answers with `$read($start, $end)`; no other game has a server. */
function autoLinkServers(Closure $read): void
{
    $hll = game('hll')->id;
    app()->instance(CaptureSources::class, new CaptureSources([], fn (Game $game) => $game->id === $hll
        ? [new CaptureServer(1, 'HLL Training', [new CaptureSource('crcon', 'crcon:1', $read)])]
        : []));
}

function autoLinkRun(?User $by = null, bool $dryRun = false)
{
    return app(LinkMissingIdentitiesHandler::class)->handle($by, $dryRun);
}

it('links a trooper seen under their name with one ID in two captured practices, as System, and pre-marks the open week', function () {
    Notification::fake();
    autoLinkSeen($this->thisWeek, '[7Cav] PFC Ortega.M', ORTEGA_ID);
    autoLinkSeen($this->lastWeek, 'Ortega.M [7Cav]', ORTEGA_ID);

    $result = autoLinkRun();

    $identity = TrooperGameIdentity::query()->where('trooper_id', $this->ortega->id)->sole();
    expect($identity->platform_id)->toBe(ORTEGA_ID)
        ->and($identity->source)->toBe(IdentitySource::Auto)
        ->and($identity->game_id)->toBe(game('hll')->id)
        ->and($result->linked)->toHaveCount(1)
        ->and($result->linked[0]['sessions'])->toBe(2);

    $entry = AuditLogEntry::query()->where('action', 'game_identity.linked')->sole();
    expect($entry->actor_id)->toBeNull();

    // Both captured weeks are open: the trooper is marked present at each, automatically.
    expect(Attendance::query()->where('trooper_id', $this->ortega->id)->where('source', AttendanceSource::Auto)->count())->toBe(2);

    $run = SyncRun::query()->where('source', SyncRun::SOURCE_GAME_IDENTITIES)->sole();
    expect($run->inserted)->toBe(1)->and($run->triggered_by)->toBe('system');

    Notification::assertSentTo($this->leader, IdentitiesAutoLinked::class, fn (IdentitiesAutoLinked $n) => $n->section === '1/1/A/1-7'
        && str_contains($n->lines[0], 'Ortega.M') && str_contains($n->lines[0], ORTEGA_ID));
});

it('links nobody on one session, and says why', function () {
    autoLinkSeen($this->thisWeek, 'Ortega.M', ORTEGA_ID);
    // The servers do not see them either.
    autoLinkServers(fn (DateTimeImmutable $start, DateTimeImmutable $end) => new CrconPresence([], $start, $end, $end));

    $result = autoLinkRun();

    expect(TrooperGameIdentity::query()->count())->toBe(0)
        ->and($result->doubtful)->toHaveCount(1)
        ->and($result->doubtful[0]['reason'])->toContain('1 of');
});

it('leaves a name seen with two IDs for a leader, without reading the servers for it', function () {
    autoLinkSeen($this->thisWeek, 'Ortega.M', ORTEGA_ID);
    autoLinkSeen($this->lastWeek, 'Ortega.M', ORTEGA_ID);
    autoLinkSeen($this->lastWeek, 'Ortega.M', '76561190000000099');

    // The server read throws: reaching it would fail the test.
    $result = autoLinkRun();

    expect(TrooperGameIdentity::query()->count())->toBe(0)
        ->and($result->doubtful[0]['reason'])->toContain('2 IDs');
});

it('never touches a trooper who already has an identity on the game', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000555']);
    autoLinkSeen($this->thisWeek, 'Ortega.M', ORTEGA_ID);
    autoLinkSeen($this->lastWeek, 'Ortega.M', ORTEGA_ID);

    $result = autoLinkRun();

    expect(TrooperGameIdentity::query()->where('trooper_id', $this->ortega->id)->sole()->platform_id)->toBe('76561190000000555')
        ->and($result->linked)->toBe([])->and($result->doubtful)->toBe([]);
});

it('does not link a pair a leader undid before', function () {
    GameIdentityRejection::query()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => ORTEGA_ID, 'rejected_by' => $this->leader->id]);
    autoLinkSeen($this->thisWeek, 'Ortega.M', ORTEGA_ID);
    autoLinkSeen($this->lastWeek, 'Ortega.M', ORTEGA_ID);

    $result = autoLinkRun();

    expect(TrooperGameIdentity::query()->count())->toBe(0)->and($result->doubtful[0]['reason'])->toContain('undid');
});

it('reads the training servers live for a trooper the captures never named, one session a day', function () {
    $reads = 0;
    autoLinkServers(function (DateTimeImmutable $start, DateTimeImmutable $end) use (&$reads) {
        $reads++;

        return new CrconPresence([new CrconPlayer('[7Cav] Ortega.M', ORTEGA_ID)], $start, $end, $end);
    });

    $result = autoLinkRun();

    expect($reads)->toBe(LinkMissingIdentitiesHandler::LIVE_DAYS)
        ->and(TrooperGameIdentity::query()->where('trooper_id', $this->ortega->id)->sole()->platform_id)->toBe(ORTEGA_ID)
        ->and($result->linked[0]['sessions'])->toBe(5);
    // Nothing was captured, so no practice is marked.
    expect(Attendance::query()->count())->toBe(0);
});

it('reads six weeks back, so a trooper who missed the last weeks of practice is still linked', function () {
    // Seen 20 and 40 days ago only: a weekly practice missed for a fortnight and more (#1004).
    $now = CarbonImmutable::now();
    autoLinkServers(fn (DateTimeImmutable $start, DateTimeImmutable $end) => new CrconPresence(
        in_array((int) round(($now->getTimestamp() - $end->getTimestamp()) / 86400), [20, 40], true) ? [new CrconPlayer('Ortega.M', ORTEGA_ID)] : [],
        $start, $end, $end,
    ));

    $result = autoLinkRun();

    expect(LinkMissingIdentitiesHandler::LIVE_DAYS)->toBe(45)
        ->and(TrooperGameIdentity::query()->where('trooper_id', $this->ortega->id)->sole()->platform_id)->toBe(ORTEGA_ID)
        ->and($result->linked[0]['sessions'])->toBe(2);
});

it('names a server it could not read and links nobody on it, and still records the run', function () {
    autoLinkServers(fn () => throw new CaptureSourceUnavailable('crcon: unreachable'));

    $result = autoLinkRun();

    expect(TrooperGameIdentity::query()->count())->toBe(0)
        ->and($result->failures)->toBe(['Hell Let Loose (WW2) server HLL Training: 45 of 45 days unread (crcon: unreachable; stopped after 3 in a row)']);
    $run = SyncRun::query()->where('source', SyncRun::SOURCE_GAME_IDENTITIES)->sole();
    expect($run->errored)->toBe(1)->and($run->error)->toContain('HLL Training');
});

it('stops reading a server after three lost days in a row, and reads on after a single lost day', function () {
    $reads = 0;
    autoLinkServers(function (DateTimeImmutable $start, DateTimeImmutable $end) use (&$reads) {
        $reads++;

        // Day 0 answers, day 1 is lost, days 2 and 3 answer, then the server goes down for good.
        return match (true) {
            $reads === 2, $reads >= 5 => throw new CaptureSourceUnavailable('crcon: unreachable'),
            default => new CrconPresence([new CrconPlayer('Ortega.M', ORTEGA_ID)], $start, $end, $end),
        };
    });

    $result = autoLinkRun();

    expect($reads)->toBe(4 + LinkMissingIdentitiesHandler::MAX_LOST_IN_A_ROW)
        ->and($result->failures)->toBe(['Hell Let Loose (WW2) server HLL Training: 42 of 45 days unread (crcon: unreachable; stopped after 3 in a row)'])
        // What was read still links.
        ->and(TrooperGameIdentity::query()->where('trooper_id', $this->ortega->id)->sole()->platform_id)->toBe(ORTEGA_ID);
});

it('stops the live reads when its time is up, and still links what was read', function () {
    $reads = 0;
    autoLinkServers(function (DateTimeImmutable $start, DateTimeImmutable $end) use (&$reads) {
        $reads++;
        // Each read takes four minutes.
        Carbon::setTestNow(CarbonImmutable::now()->addMinutes(4));

        return new CrconPresence([new CrconPlayer('Ortega.M', ORTEGA_ID)], $start, $end, $end);
    });

    $result = autoLinkRun();

    expect($reads)->toBe(3)
        ->and($result->failures)->toBe(['Hell Let Loose (WW2) server HLL Training: 42 of 45 days unread (out of time)'])
        ->and(TrooperGameIdentity::query()->where('trooper_id', $this->ortega->id)->sole()->platform_id)->toBe(ORTEGA_ID);
});

it('never links a BattleMetrics player number', function () {
    autoLinkSeen($this->thisWeek, 'Ortega.M', '1234567', 'battlemetrics');
    autoLinkSeen($this->lastWeek, 'Ortega.M', '1234567', 'battlemetrics');
    // The servers still give only the number.
    autoLinkServers(fn (DateTimeImmutable $start, DateTimeImmutable $end) => new CrconPresence(
        [new CrconPlayer('Ortega.M', '1234567', CrconPlayer::BATTLEMETRICS_PLAYER)], $start, $end, $end,
    ));

    $result = autoLinkRun();

    expect(TrooperGameIdentity::query()->count())->toBe(0)->and($result->doubtful[0]['reason'])->toContain('not a game ID');
});

it('reads the servers for a trooper the captures saw only under a BattleMetrics player number, and links the game ID they give', function () {
    // Captured before BattleMetrics' player lookup: the practices kept the service number.
    autoLinkSeen($this->thisWeek, 'Ortega.M', '1234567', 'battlemetrics');
    autoLinkSeen($this->lastWeek, 'Ortega.M', '1234567', 'battlemetrics');
    autoLinkServers(fn (DateTimeImmutable $start, DateTimeImmutable $end) => new CrconPresence([new CrconPlayer('Ortega.M', ORTEGA_ID)], $start, $end, $end));

    $result = autoLinkRun();

    expect(TrooperGameIdentity::query()->where('trooper_id', $this->ortega->id)->sole()->platform_id)->toBe(ORTEGA_ID)
        ->and($result->doubtful)->toBe([]);
});

it('reads the servers for a trooper seen in one captured practice, and links when the servers saw the ID on two days', function () {
    autoLinkSeen($this->thisWeek, 'Ortega.M', ORTEGA_ID);
    $now = CarbonImmutable::now();
    autoLinkServers(fn (DateTimeImmutable $start, DateTimeImmutable $end) => new CrconPresence(
        in_array((int) round(($now->getTimestamp() - $end->getTimestamp()) / 86400), [1, 6], true) ? [new CrconPlayer('Ortega.M', ORTEGA_ID)] : [],
        $start, $end, $end,
    ));

    $result = autoLinkRun();

    expect(TrooperGameIdentity::query()->where('trooper_id', $this->ortega->id)->sole()->platform_id)->toBe(ORTEGA_ID)
        ->and($result->linked[0]['sessions'])->toBe(2);
});

it('lets a leader run it for their own scope only, recorded as theirs', function () {
    Notification::fake();
    $elsewhere = Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']);
    $other = autoLinkTrooper($elsewhere, 'Lopez.T');
    $otherPractice = autoLinkPractice($elsewhere, '2026-10-03', '2026-10-07 21:00:00');
    autoLinkSeen($otherPractice, 'Lopez.T', '76561190000000002');
    autoLinkSeen($this->lastWeek, 'Lopez.T', '76561190000000002');
    autoLinkSeen($this->thisWeek, 'Ortega.M', ORTEGA_ID);
    autoLinkSeen($this->lastWeek, 'Ortega.M', ORTEGA_ID);

    $result = autoLinkRun($this->leader);

    expect(collect($result->linked)->pluck('trooperId')->all())->toBe([$this->ortega->id])
        ->and(TrooperGameIdentity::query()->where('trooper_id', $other->id)->exists())->toBeFalse()
        ->and(AuditLogEntry::query()->where('action', 'game_identity.linked')->sole()->actor_id)->toBe($this->leader->id);
    // The leader started it and sees the result: no bell for them.
    Notification::assertNothingSentTo($this->leader);
});

it('writes nothing on a dry run', function () {
    Notification::fake();
    autoLinkSeen($this->thisWeek, 'Ortega.M', ORTEGA_ID);
    autoLinkSeen($this->lastWeek, 'Ortega.M', ORTEGA_ID);

    $result = autoLinkRun(dryRun: true);

    expect($result->linked)->toHaveCount(1)
        ->and(TrooperGameIdentity::query()->count())->toBe(0)
        ->and(Attendance::query()->count())->toBe(0)
        ->and(SyncRun::query()->count())->toBe(0)
        ->and($result->summary())->toStartWith('Would link 1 trooper');
    Notification::assertNothingSent();
});

it('marks no practice of another section, and none where the trooper was on the server under the presence minimum', function () {
    $elsewhere = Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']);
    $cadre = autoLinkPractice($elsewhere, '2026-10-03', '2026-10-07 21:00:00');
    autoLinkSeen($cadre, 'Ortega.M', ORTEGA_ID);
    autoLinkSeen($this->thisWeek, 'Ortega.M', ORTEGA_ID);
    PracticeCapturePlayer::query()->where('section_practice_id', $this->thisWeek->id)->update(['minutes' => 3]);

    autoLinkRun();

    expect(TrooperGameIdentity::query()->where('trooper_id', $this->ortega->id)->exists())->toBeTrue()
        ->and(Attendance::query()->where('trooper_id', $this->ortega->id)->count())->toBe(0);
});

it('never links a departed trooper, a practice roster trooper, or on a retired game', function (string $case) {
    match ($case) {
        'departed' => $this->ortega->forceFill(['status' => TrooperStatus::Inactive])->save(),
        'practice' => $this->ortega->forceFill(['cav_id' => Trooper::PRACTICE_CAV_IDS[0] + 5])->save(),
        'retired' => game('hll')->forceFill(['retired_at' => now()])->save(),
    };
    autoLinkSeen($this->thisWeek, 'Ortega.M', ORTEGA_ID);
    autoLinkSeen($this->lastWeek, 'Ortega.M', ORTEGA_ID);

    $result = autoLinkRun();

    expect(TrooperGameIdentity::query()->count())->toBe(0)->and($result->linked)->toBe([]);
})->with(['departed', 'practice', 'retired']);

it('leaves a leader\'s trooper whose name fits a trooper outside their scope', function () {
    $elsewhere = Unit::factory()->create(['type' => UnitType::Section, 'path' => '931/']);
    autoLinkTrooper($elsewhere, 'Ortega.M');
    autoLinkSeen($this->thisWeek, 'Ortega.M', ORTEGA_ID);
    autoLinkSeen($this->lastWeek, 'Ortega.M', ORTEGA_ID);

    $result = autoLinkRun($this->leader);

    expect(TrooperGameIdentity::query()->count())->toBe(0)
        ->and($result->doubtful[0]['reason'])->toContain('another trooper');
});

it('leaves a trooper whose link the writer refused meanwhile, and marks and tells nobody', function () {
    Notification::fake();
    $writer = Mockery::mock(SetTrooperGameIdentityHandler::class);
    $writer->shouldReceive('handleAsSystem')->andThrow(UnmatchedPlayerResolutionException::alreadyHasIdentity('765', 'Hell Let Loose (WW2)'));
    app()->instance(SetTrooperGameIdentityHandler::class, $writer);
    autoLinkSeen($this->thisWeek, 'Ortega.M', ORTEGA_ID);
    autoLinkSeen($this->lastWeek, 'Ortega.M', ORTEGA_ID);

    $result = autoLinkRun();

    expect($result->linked)->toBe([])
        ->and($result->doubtful[0]['reason'])->toContain('meanwhile')
        ->and(Attendance::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('never lets the System write replace an identity the trooper holds, nor write for a trooper not serving', function () {
    TrooperGameIdentity::factory()->create(['trooper_id' => $this->ortega->id, 'game_id' => game('hll')->id, 'platform_id' => '76561190000000555']);
    $writer = app(SetTrooperGameIdentityHandler::class);

    expect(fn () => $writer->handleAsSystem(new SetTrooperGameIdentity($this->ortega->id, game('hll'), ORTEGA_ID, replacing: ORTEGA_ID, reportedByServer: true)))
        ->toThrow(UnmatchedPlayerResolutionException::class);
    expect(TrooperGameIdentity::query()->where('trooper_id', $this->ortega->id)->sole()->platform_id)->toBe('76561190000000555');

    $gone = autoLinkTrooper($this->section, 'Gone.A');
    $gone->forceFill(['status' => TrooperStatus::Inactive])->save();
    expect(fn () => $writer->handleAsSystem(new SetTrooperGameIdentity($gone->id, game('hll'), ORTEGA_ID, replacing: ORTEGA_ID, reportedByServer: true)))
        ->toThrow(GameIdentityForbiddenException::class);
    expect(AuditLogEntry::query()->where('action', 'game_identity.linked')->count())->toBe(0);
});

it('links from the server that answered when another could not be read, and from a fallback source', function () {
    $hll = game('hll')->id;
    $answer = fn (DateTimeImmutable $start, DateTimeImmutable $end) => new CrconPresence([new CrconPlayer('Ortega.M', ORTEGA_ID)], $start, $end, $end);
    $down = fn () => throw new CaptureSourceUnavailable('crcon: unreachable');
    app()->instance(CaptureSources::class, new CaptureSources([], fn (Game $game) => $game->id === $hll ? [
        new CaptureServer(1, 'Down', [new CaptureSource('crcon', 'crcon:1', $down)]),
        new CaptureServer(2, 'Twin', [new CaptureSource('crcon', 'crcon:2', $down), new CaptureSource('battlemetrics', 'battlemetrics:2', $answer)]),
    ] : []));

    $result = autoLinkRun();

    expect(TrooperGameIdentity::query()->where('trooper_id', $this->ortega->id)->sole()->platform_id)->toBe(ORTEGA_ID)
        ->and($result->failures)->toHaveCount(1)
        ->and($result->failures[0])->toStartWith('Hell Let Loose (WW2) server Down:');
});

it('reads Nightwatch only within its 48 hours', function () {
    $spans = new ArrayObject;
    $hll = game('hll')->id;
    app()->instance(CaptureSources::class, new CaptureSources([], fn (Game $game) => $game->id === $hll ? [
        new CaptureServer(1, 'WARDOGS', [new CaptureSource('nightwatch', 'nightwatch:1', function (DateTimeImmutable $start, DateTimeImmutable $end) use ($spans) {
            $spans[] = intdiv($end->getTimestamp() - $start->getTimestamp(), 3600);

            return new CrconPresence([], $start, $end, $end);
        })]),
    ] : []));

    autoLinkRun();

    expect($spans->getArrayCopy())->toBe([23, 23]);
});
