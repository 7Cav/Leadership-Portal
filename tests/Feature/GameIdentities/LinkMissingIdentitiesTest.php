<?php

use App\Commands\Capture\CaptureServer;
use App\Commands\Capture\CaptureSource;
use App\Commands\Capture\CaptureSources;
use App\Commands\Capture\CaptureSourceUnavailable;
use App\Commands\GameIdentities\AutoLink\LinkMissingIdentitiesHandler;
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

it('names a server it could not read and links nobody on it, and still records the run', function () {
    autoLinkServers(fn () => throw new CaptureSourceUnavailable('crcon: unreachable'));

    $result = autoLinkRun();

    expect(TrooperGameIdentity::query()->count())->toBe(0)
        ->and($result->failures)->toBe(['Hell Let Loose (WW2) server HLL Training']);
    $run = SyncRun::query()->where('source', SyncRun::SOURCE_GAME_IDENTITIES)->sole();
    expect($run->errored)->toBe(1)->and($run->error)->toContain('HLL Training');
});

it('never links a BattleMetrics player number', function () {
    autoLinkSeen($this->thisWeek, 'Ortega.M', '1234567', 'battlemetrics');
    autoLinkSeen($this->lastWeek, 'Ortega.M', '1234567', 'battlemetrics');

    $result = autoLinkRun();

    expect(TrooperGameIdentity::query()->count())->toBe(0)->and($result->doubtful[0]['reason'])->toContain('not a game ID');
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
